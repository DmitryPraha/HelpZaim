# Anti-Abuse Architecture

## Goal

Protect upload and processing pipeline from sabotage:

- mass file uploads
- scripted bot traffic
- fake-account abuse
- queue pressure attacks

## 1) Abuse scoring model

Every request is evaluated for both:

- IP subject (`ip:<hash>`)
- user subject (`user:<hash>`, when authenticated)

Score signals:

- suspicious user-agent match (`curl`, `sqlmap`, `nikto`, `headlesschrome`, etc.)
- high request frequency within rolling window
- repeated action bursts (`upload.store`, `upload.show`, etc.)
- prior block history

Decision:

- score >= `ANTI_ABUSE_BLOCK_THRESHOLD` => request blocked
- score >= `ANTI_ABUSE_WARNING_THRESHOLD` => warning audit event

Score decay:

- successful uploads reduce score (`ANTI_ABUSE_DECAY_ON_SUCCESS`)

## 2) Upload throttling

Dedicated upload limits, independent of route throttles:

- per IP: `ANTI_ABUSE_IP_UPLOADS_PER_MINUTE`
- per authenticated user: `ANTI_ABUSE_USER_UPLOADS_PER_HOUR`

If exceeded:

- upload rejected
- abuse penalty applied
- security audit event recorded

## 3) Queue guard

Before accepting upload:

- check analysis queue depth (`document-analysis`)
- if depth >= `ANTI_ABUSE_ANALYSIS_QUEUE_MAX_DEPTH`, block new upload temporarily

Supported queue depth backends:

- database queue (`jobs` table count by queue name)
- redis queue (`LLEN queues:<name>`)

## 4) Progressive trust

Trust tiers:

- `new` (authenticated users without reputation)
- `trusted` (enough successful uploads + low abuse score)
- `guest`

New-user controls:

- optional captcha requirement (`ANTI_ABUSE_CAPTCHA_REQUIRED_FOR_NEW_USERS=true`)
- optional provider verification (Cloudflare Turnstile)

Promotion:

- user becomes trusted after `ANTI_ABUSE_TRUSTED_AFTER_SUCCESSFUL_UPLOADS` successful uploads
- trusted only if score <= `ANTI_ABUSE_TRUSTED_MAX_SCORE`

## 5) Middleware enforcement

`EnforceAntiAbuse` middleware:

- computes abuse score
- applies queue guard
- enforces upload throttles
- enforces progressive trust captcha
- blocks and logs suspicious traffic

Applied on:

- upload public flow routes
- internal service endpoints (in addition to token auth)

## 6) Threat mitigation mapping

- DDoS/L7 bursts: edge + route rate limits + score model
- mass uploads: upload throttling + queue guard
- scripted scanners: suspicious UA penalties + block threshold
- fake account farming: progressive trust + captcha for new users
- queue starvation: queue depth guard + temporary ingress backpressure
- captcha widget: Cloudflare Turnstile rendered on `/upload` when captcha is required by progressive trust

## 7) Operational notes

- keep anti-abuse state in cache backend with expiration
- monitor `abuse_blocked` and `abuse_warning` events
- tune thresholds per traffic baseline and false-positive rate
- combine with Cloudflare WAF/Bot protection for edge filtering
- keep `TURNSTILE_SITE_KEY`/`TURNSTILE_SECRET_KEY` configured in production and rotate keys periodically

## 8) Monitoring and alerts integration

`security:anti-abuse-metrics` now exports:

- `score_blocks`
- `queue_guard_hits`
- `trust_tier_distribution`
- `trust_tier_new_ratio`

Export channels:

- alert webhook (`ANTI_ABUSE_ALERT_WEBHOOK_URL`) on threshold trigger
- metrics webhook (`ANTI_ABUSE_METRICS_WEBHOOK_URL`) every run
- optional StatsD gauges (`ANTI_ABUSE_METRICS_STATSD_*`) every run

Recommended schedule (already configured):

- run every 5 minutes via Laravel scheduler
- keep `ANTI_ABUSE_ALERTING_ENABLED=true` in production

Incident response steps are documented in:
`docs/anti-abuse-alert-runbook.md`.
