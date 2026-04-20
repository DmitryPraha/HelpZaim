# Production Security Architecture (Legal-Tech / Fintech Grade)

## 1) Threat Model

Primary adversarial scenarios:

- volumetric DDoS on public pages and upload endpoint
- credential stuffing / brute-force against privileged interfaces
- application-layer abuse (mass uploads, parser stress, token probing)
- file-based attacks (malformed PDF/DOCX/image payloads)
- data exfiltration attempts (PII, generated documents, audit trail)
- dependency supply-chain vulnerabilities

Primary assets:

- personal data (FIO, passport data, contacts, sender payloads)
- uploaded contracts
- generated statements/instructions
- signing artifacts
- internal API tokens and infrastructure secrets

## 2) Target Infrastructure Topology

```
Cloudflare (DNS + CDN + DDoS + WAF + Bot Mgmt)
  -> L7 Load Balancer / Reverse Proxy (TLS termination)
    -> Laravel App Nodes (public subnet, stateless)
      -> Queue Workers (isolated security group)
      -> Document Analysis/OCR Workers (separate isolated pool)
        -> Private Object Storage (uploads/generated, SSE enabled)
        -> Private Database (no public ingress)
        -> Centralized Logs / SIEM
```

Network policy:

- database: private subnet only, inbound only from app/worker SG
- object storage: private bucket/container, deny public ACL/listing
- OCR/parser workers: isolated from web nodes where possible

## 3) Edge Security (Cloudflare / WAF)

Mandatory controls at edge:

- DDoS protection (L3/L4/L7)
- WAF managed rules: SQLi, XSS, RCE, protocol anomalies
- bot management + challenge mode on abusive signatures
- IP reputation filtering / geo policy where applicable
- per-path rate policies:
  - `/upload` strict
  - `/upload/*/download/*` strict
  - `/java-cases/*` strict

## 4) Application Security Controls (Laravel)

Implemented in-app baseline:

- route-level throttling for upload flow and java-cases
- one-time download token + signed links + receipt audit
- upload access token (hashed, TTL/rotation)
- encrypted model casts for sensitive fields
- no-store/private cache headers on sensitive views/downloads
- security event audit log
- retention purge command scheduled hourly

Additional hardening included now:

- global security headers middleware
- upload anti-abuse gate:
  - required personal-data consent
  - honeypot field
  - abnormal form timing detection
- upload intake validation service:
  - extension + MIME consistency
  - magic signature validation
  - optional ClamAV scan (configurable fail-open/fail-closed)
- protected `/java-cases` routes via optional internal API token middleware

## 5) Data Protection Strategy

- encryption in transit: HTTPS/TLS everywhere
- encryption at rest:
  - DB disk encryption
  - object-storage server-side encryption
  - field-level encryption for sensitive columns
- data minimization:
  - purge original uploads by TTL
  - purge stale payloads/artifacts by TTL
  - retain only minimal summary needed for legal UX

## 6) Access Control / Admin Security

- RBAC enforced (`user`, `operator`, `admin`)
- internal routes restricted by auth + role middleware
- recommended for production:
  - MFA for privileged users
  - separate admin subdomain + IP allowlist/VPN
  - break-glass procedure and session revocation playbook

## 7) Logging, Monitoring, Alerting

Security telemetry must include:

- blocked anti-abuse submissions
- repeated token failures
- suspicious download attempts
- unusual request volume spikes
- retention purge failures

Do not log raw PII or document payloads.

## 8) Backup / Recovery

- encrypted daily DB backups + point-in-time recovery
- immutable backup policy (WORM where available)
- quarterly restoration drills with RTO/RPO targets

## 9) DevSecOps Controls

- SAST + dependency vulnerability scan in CI
- lockfile and package update policy
- mandatory code review on security-sensitive code paths
- production config drift checks

## 10) Rollout Checklist

1. Put Cloudflare in front of production domain.
2. Enable WAF managed rules and strict per-path rate policies.
3. Move private files to object storage with SSE + private ACL.
4. Ensure DB has no public endpoint.
5. Enable scheduler (`security:purge-sensitive-data`) and alerting.
6. Configure internal API token if `/java-cases` is exposed.
7. Decide ClamAV mode:
   - fail-open for availability-first
   - fail-closed for security-first

