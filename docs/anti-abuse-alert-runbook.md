# Anti-Abuse Alert Runbook

## Scope

This runbook covers alerts produced by:

- `security:anti-abuse-metrics`
- anti-abuse webhook pipeline
- StatsD / dashboard thresholds

Core signals:

- `score_blocks`
- `queue_guard_hits`
- `trust_tier_new_ratio`
- `trust_tier_distribution`

## Severity model

### SEV-3 (monitor)

Conditions (single window):

- `score_blocks` above threshold but below 2x threshold
- `queue_guard_hits` above threshold but analysis queue still drains

Action:

1. Confirm cloud edge is healthy (Cloudflare status, WAF logs).
2. Check `security_audit_events` for top reasons (`score_threshold`, `queue_guard`, `ip_upload_limit`).
3. Watch the next two metric windows.

### SEV-2 (active abuse suspected)

Conditions:

- `score_blocks >= 2x threshold`
- OR `queue_guard_hits` in consecutive windows
- OR `trust_tier_new_ratio > 0.95` with increasing upload volume

Action:

1. Raise Cloudflare rule sensitivity for `/upload` and `/api/*`:
   - switch to `managed_challenge`
   - lower bot score threshold for challenge
2. Temporarily reduce edge upload rate limit.
3. Tighten app-side limits:
   - decrease `ANTI_ABUSE_IP_UPLOADS_PER_MINUTE`
   - decrease `ANTI_ABUSE_USER_UPLOADS_PER_HOUR`
4. Verify queue workers are running and healthy.

### SEV-1 (service pressure / near outage)

Conditions:

- analysis queue saturation with sustained guard hits
- significant user impact (uploads rejected for legitimate traffic)

Action:

1. Enable emergency mode at edge:
   - challenge all `/upload` POST
   - block known abusive ASNs / countries if applicable
2. Raise worker pool capacity for `document-analysis`.
3. If needed, temporarily disable upload intake while processing backlog.
4. Keep status page and support channels updated.

## Investigation checklist

1. Review latest anti-abuse snapshot payload.
2. Review `security_audit_events` grouped by:
   - `event`
   - `reason`
   - `ip_hash`
   - `user_id`
3. Validate real client IP extraction (trusted proxies active).
4. Correlate with Cloudflare Security Events:
   - path
   - user-agent clusters
   - ASN / geo concentration
5. Confirm no internal worker regression (CPU/memory/queue lag).

## Containment levers

- Edge:
  - WAF custom rules
  - bot fight mode sensitivity
  - route-level rate limiting
- App:
  - anti-abuse thresholds
  - queue guard depth threshold
  - captcha enforcement (new users)
- Infra:
  - scale analysis workers
  - temporary upload gate

## Recovery criteria

Exit incident mode when all are true for 3 consecutive windows:

- `queue_guard_hits == 0`
- `score_blocks` below baseline threshold
- queue depth returning to normal operating range
- no elevated 429 rate for legitimate sessions

## Post-incident tasks

1. Document root cause and top abuse patterns.
2. Update Cloudflare custom rules if new signatures observed.
3. Tune anti-abuse thresholds to reduce false positives.
4. Add/adjust dashboard alert thresholds.
