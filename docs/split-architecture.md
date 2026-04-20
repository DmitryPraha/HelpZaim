# Split Architecture: Public Layer + Internal Services Layer

## Goal

Split runtime into two trust zones:

- **Public layer**: external user traffic only (`upload`, `status`, review interactions).
- **Internal services layer**: OCR, contract analysis, document generation, persistence.

This reduces blast radius and allows strict network controls for PII and data stores.

## Logical topology

```mermaid
flowchart LR
    U["Internet users"] --> CF["Cloudflare (DDoS/WAF/Bot)"]
    CF --> GW["API Gateway"]
    GW --> P["Public Layer: Laravel Public API (stateless)"]
    P --> IQ["Internal API (token + IP allowlist)"]
    IQ --> I["Internal Services Layer"]
    I --> Q["Redis/RabbitMQ Queue"]
    Q --> O["OCR Worker Pool"]
    Q --> A["Contract Analysis Worker Pool"]
    Q --> G["Document Generation Worker Pool"]
    I --> DB["Database (private network only)"]
    I --> S3["Object Storage (private buckets)"]
```

## Public layer responsibilities

- receive user uploads
- issue case tracking IDs and signed access links
- display status and review screens
- **no OCR/NLP/PDF-heavy processing**

Public layer must remain stateless and horizontally scalable.

## Internal services responsibilities

- consume queue jobs (`document-analysis`, `document-generation`)
- perform OCR and contract extraction
- build generated legal artifacts
- persist case state and artifacts metadata

## Internal API contract (service-to-service only)

Base path: `/api/internal/services`

Implemented endpoints:

- `POST /java-cases`
- `POST /java-cases/{caseId}/analyze`
- `GET /java-cases/{caseId}`
- `GET /java-cases/{caseId}/documents`
- `POST /java-cases/{caseId}/documents/generate`
- `GET /java-cases/{caseId}/documents/{documentId}/download`

Protection:

- `internal.service.auth` middleware
- required internal token (`INTERNAL_SERVICES_TOKEN`)
- optional source IP/CIDR allowlist (`INTERNAL_SERVICES_ALLOWED_IPS`)
- separate throttling (`java-cases-*`)

## Queue architecture

Queues:

- `document-analysis`
- `document-generation`

Flow:

1. Public API accepts upload and stores file in private object storage.
2. Public API enqueues `document-analysis`.
3. Internal workers process OCR/analysis and update case state.
4. On review confirmation, enqueue `document-generation`.
5. Internal workers generate DOCX/PDF artifacts and persist references.

## Network security groups (required policy)

| Security group | Inbound allowed from | Outbound allowed to | Notes |
|---|---|---|---|
| `sg-public-api` | Cloudflare egress ranges + gateway | `sg-internal-api`, queue endpoint | **No DB access** |
| `sg-internal-api` | `sg-public-api`, `sg-workers` | DB, object storage, queue | Internal-only endpoints |
| `sg-workers` | none (pull model) | queue, internal API, object storage, ClamAV | no public ingress |
| `sg-db` | `sg-internal-api` only | none/minimal | private subnet only |
| `sg-object-storage-endpoint` | `sg-internal-api`, `sg-workers` | none/minimal | private endpoint only |

## Database access rule

Target state:

- **Public layer must not have direct network path to DB**.
- Only internal services (`sg-internal-api` and internal worker group) can connect to DB.

## Implementation status in repository

- Internal API routes added in `routes/api.php` under `/api/internal/services/*`.
- Internal service middleware added (`EnsureInternalServiceAccess`).
- Queue separation configured (`document-analysis`, `document-generation`).
- Production env flags added for split mode and internal service auth.

## Rollout plan

1. Enable `INTERNAL_SERVICES_ENABLED=true` and set token.
2. Place internal API behind private network only.
3. Move queues to Redis/RabbitMQ and scale dedicated workers.
4. Apply SG rules so public layer has no DB ingress.
5. Validate end-to-end flow and incident runbooks.
