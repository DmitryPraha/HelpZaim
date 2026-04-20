# Security Hardening Checklist

This repository now enforces:

- guest access tokens with TTL and rotation
- encrypted storage for sensitive fields
- one-time download tokens + signed URLs
- no-store/private headers on sensitive pages and downloads
- hourly retention purge
- audit logging for security-sensitive flows
- anti-abuse upload gate (consent + honeypot + timing checks)
- upload intake validation (MIME + magic signature, optional ClamAV)
- global security response headers middleware
- optional token protection for `/java-cases/*`
- route-level rate limits for upload and java-case pipelines

## Required production operations

1. Enable scheduler

Run `php artisan schedule:run` every minute via cron/systemd so retention jobs execute on time.

2. Put a real edge in front (Cloudflare / WAF)

Enable DDoS mitigation, bot protection, managed WAF rules, and per-path rate policies.

3. Protect secrets

Store `APP_KEY`, DB credentials, object-storage keys, and API tokens in a secret manager. Never store production secrets in git.

4. Enforce TLS end-to-end

Use modern TLS and enable HSTS in production. Keep private pages and downloads uncached at every proxy layer.

5. Keep DB and private storage off the public internet

Only application/worker security groups may access these resources.

6. Restrict internal interfaces

Require RBAC + MFA for operator/admin routes. Add IP allowlist or VPN for internal surfaces.

7. Keep logs clean

Do not log raw contracts, passport fields, signatures, sender payloads, or access tokens.

8. Security scanning in CI/CD

Run dependency and static security scans on every merge/deploy.

9. Validate production security flags before release

Run `php artisan security:production-readiness --strict` in production environment (or release pipeline).

For full target architecture and control mapping, see:
`docs/security-production-architecture.md`.

For deployment topology (edge, gateway, queue worker pools, private network), see:
`docs/production-architecture.md`.

For public/internal runtime split and internal API boundaries, see:
`docs/split-architecture.md`.

For scoring, progressive trust, queue backpressure and anti-bot controls, see:
`docs/anti-abuse-architecture.md`.

For Cloudflare edge controls (WAF/Bot/Rate limits), see:
`docs/edge-security.md`.

For incident handling and anti-abuse response procedures, see:
`docs/anti-abuse-alert-runbook.md`.
