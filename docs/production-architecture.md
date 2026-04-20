# Production Architecture (Fintech-Grade Legal-Tech)

## 1) Target topology

```mermaid
flowchart LR
    A["Internet"] --> B["Cloudflare (DDoS, WAF, Bot Protection, CDN)"]
    B --> C["API Gateway / Reverse Proxy"]
    C --> D["Laravel App (stateless)"]
    D --> E["Redis Queue"]
    E --> F["Document Analysis Worker Pool"]
    E --> G["Document Generation Worker Pool"]
    D --> H["Private Network"]
    F --> H
    G --> H
    H --> I["PostgreSQL (private only)"]
    H --> J["Object Storage (S3 / R2, private buckets)"]
    H --> K["ClamAV service"]
```

Split-layer design details and internal API boundaries are documented in:
`docs/split-architecture.md`.

Cloudflare edge controls and ready-to-apply rule templates are documented in:
`docs/edge-security.md`.

Java OCR / analysis worker deployment is documented in:
`docs/java-analysis-production-service.md`.

## 2) Security boundaries

- Edge boundary: Cloudflare terminates volumetric abuse and filters L7 attacks before traffic reaches origin.
- App boundary: API gateway passes traffic only to Laravel app nodes; no direct internet access to workers/DB/storage.
- Data boundary: DB and object storage are private-only resources, reachable from app/workers over private network.
- Processing boundary: upload analysis is queue-driven and isolated in worker pool.

## 3) Network segmentation

- `edge` network: API gateway ingress only.
- `app` network: Laravel app + queue workers + Java analysis worker.
- `private` network: Redis, DB, object storage, antivirus; no published public ports.

Rules:

- Deny all inbound to DB and object storage from internet.
- Allow DB ingress only from Laravel app/workers security group.
- Allow object storage operations only via IAM-scoped keys.
- Block egress from workers except required internal services.

## 4) Queue architecture

Current queues:

- `document-analysis` — heavy OCR + contract extraction (`ProcessUpload`).
- `document-generation` — package rendering (`PrepareDocumentPackage`).

Flow:

1. User uploads file.
2. Laravel stores file in private storage and enqueues `document-analysis`.
3. Analysis worker processes OCR/extraction, stores normalized result.
4. After review, Laravel enqueues `document-generation`.
5. Generation worker builds artifacts and persists to private object storage.

## 5) Stateless backend requirements

- No user/session state on local disk.
- Session/cache on Redis or DB.
- Uploaded/generated files are not persisted to application container filesystem.
- Containers can be replaced at any moment without data loss.

## 6) Object storage strategy

Private disks are configurable per environment:

- `private_uploads` (`PRIVATE_UPLOADS_DRIVER`)
- `private_generated` (`PRIVATE_GENERATED_DRIVER`)

For `s3`/R2:

- private ACL only
- server-side encryption (`AES256` or provider-managed KMS)
- scoped prefixes (`PRIVATE_UPLOADS_PREFIX`, `PRIVATE_GENERATED_PREFIX`)

Implementation note:

- OCR needs local filesystem paths for PDF/image tools.
- Service copies remote upload to a temporary local processing file, then deletes it after extraction.

## 7) Worker pool architecture

- Analysis workers run as dedicated queue consumers.
- Generation workers run as dedicated queue consumers.
- Scale each pool independently based on queue depth and latency SLO.

Recommended SLO:

- P95 upload-to-analysis-ready: < 45s for <20MB files.
- P95 review-to-package-ready: < 20s.

## 8) Production hardening settings

Mandatory in production:

- `JAVA_CASES_REQUIRE_TOKEN=true`
- `SECURITY_HEADER_HSTS_ENABLED=true`
- `SECURITY_HEADER_HSTS_PRELOAD=true`
- `CLAMAV_ENABLED=true`
- `CLAMAV_FAIL_OPEN=false`
- `APP_DEBUG=false`
- `QUEUE_CONNECTION=redis`

## 9) Resilience against abuse

- DDoS mitigation and bot challenges at edge.
- Strict per-route rate limiting for upload/java-case/download routes.
- Upload anti-abuse gates (honeypot + timing + consent).
- Upload file intake verification (MIME + signature + antivirus).
- One-time download token and access token rotation for case links.

## 10) Deployment checklist

1. Put Cloudflare in front of origin (proxied mode, WAF managed rules on).
2. Deploy API gateway and app/worker pools in separate autoscaling groups.
3. Enable Redis queue and run separate analysis/generation workers.
4. Move private files to S3/R2 (`PRIVATE_*_DRIVER=s3`).
5. Keep DB and storage endpoints private-only (no public ingress).
6. Enable scheduler (`security:purge-sensitive-data`) and operational alerts.
