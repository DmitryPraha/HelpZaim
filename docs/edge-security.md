# Edge Security Layer

## Goal

Stop 80-90% of abusive traffic at edge before it reaches Laravel, queue, and workers.

Target path:

`Cloudflare Edge -> API -> Queue -> Workers -> Private DB/Object Storage`

## 1) Edge topology

```mermaid
flowchart LR
    A["Internet"] --> B["Cloudflare Edge<br/>DDoS + WAF + Bot Mgmt + Rate Limits"]
    B --> C["Origin API / Reverse Proxy"]
    C --> D["Laravel Public API (stateless)"]
    D --> E["Redis Queue"]
    E --> F["Analysis Workers"]
    E --> G["Generation Workers"]
    F --> H["Private DB"]
    G --> H
    F --> I["Private Object Storage (R2/S3)"]
    G --> I
```

## 2) Cloudflare baseline controls

### Mandatory

- Proxy mode enabled for production zone.
- Managed WAF rules enabled.
- Bot protection enabled.
- L7 rate limits enabled for `/upload` and `/api/*`.

### Recommended custom WAF rules

- Managed challenge for suspicious bot score on `/upload`.
- Block/challenge known exploit probes (`wp-admin`, `.env`, `/vendor/phpunit`, etc.).
- Managed challenge for high threat score on `/api/*`.

Ready-to-use examples:

- [deploy/cloudflare/waf-rules.example.json](/Users/tuckyoy/PhpstormProjects/helpzaim/deploy/cloudflare/waf-rules.example.json)
- [deploy/cloudflare/rate-limits.example.json](/Users/tuckyoy/PhpstormProjects/helpzaim/deploy/cloudflare/rate-limits.example.json)

## 3) Turnstile in upload flow

Upload page already supports real Turnstile widget and server-side verification:

- UI widget + token wiring: [resources/views/pages/upload.blade.php](/Users/tuckyoy/PhpstormProjects/helpzaim/resources/views/pages/upload.blade.php)
- verifier service: [app/Services/AntiAbuse/CaptchaVerifierService.php](/Users/tuckyoy/PhpstormProjects/helpzaim/app/Services/AntiAbuse/CaptchaVerifierService.php)
- middleware enforcement: [app/Http/Middleware/EnforceAntiAbuse.php](/Users/tuckyoy/PhpstormProjects/helpzaim/app/Http/Middleware/EnforceAntiAbuse.php)

Production requirements:

- `ANTI_ABUSE_CAPTCHA_ENABLED=true`
- `ANTI_ABUSE_CAPTCHA_PROVIDER=turnstile`
- `TURNSTILE_SITE_KEY` and `TURNSTILE_SECRET_KEY` must be set

## 4) Edge rate limiting profile

### `/upload`

- `POST /upload`: strict (for example 5 requests / 60s / IP, action `managed_challenge`)
- `GET /upload*`: moderate to suppress scraping bursts

### `/api/*`

- strict limits on write endpoints (`POST`/`PUT`)
- higher but bounded limits on read endpoints (`GET`)
- action escalation path: `log -> managed_challenge -> block`

## 5) Trusted proxy handling

To preserve real client IP behind Cloudflare/LB:

- `TRUSTED_PROXIES=*` in production (only if origin is firewall-restricted to Cloudflare/LB)
- middleware: [app/Http/Middleware/TrustProxies.php](/Users/tuckyoy/PhpstormProjects/helpzaim/app/Http/Middleware/TrustProxies.php)

Without trusted proxies, anti-abuse/rate-limit signals degrade because requests appear from edge IPs.

## 6) Object storage (R2 / S3)

Private upload/generated artifacts should be stored outside app containers:

- `PRIVATE_UPLOADS_DRIVER=s3`
- `PRIVATE_GENERATED_DRIVER=s3`
- `PRIVATE_*_BUCKET`, `PRIVATE_*_PREFIX` configured
- SSE enabled (`S3_SERVER_SIDE_ENCRYPTION=AES256`)

For R2:

- `AWS_DEFAULT_REGION=auto`
- `AWS_ENDPOINT=https://<account-id>.r2.cloudflarestorage.com`

For AWS S3:

- `AWS_DEFAULT_REGION=<region>`
- `AWS_ENDPOINT=` (empty unless custom endpoint)

## 7) Production checklist

1. Enable Cloudflare proxy + WAF + bot management.
2. Apply edge rate limits for `/upload` and `/api/*`.
3. Set Turnstile keys and keep captcha enabled.
4. Keep `ANTI_ABUSE_ALERTING_ENABLED=true`.
5. Keep DB and object storage private-only (no public ingress).
6. Confirm trusted proxy configuration and real client IP in logs.
7. Validate scheduler is running for anti-abuse metrics snapshots.
8. Run `php artisan security:production-readiness --strict` in production environment before go-live.

## 8) Alert correlation

When edge rules fire and app anti-abuse also spikes:

- use [docs/anti-abuse-alert-runbook.md](/Users/tuckyoy/PhpstormProjects/helpzaim/docs/anti-abuse-alert-runbook.md)
- correlate Cloudflare events with `security_audit_events` and queue depth.
