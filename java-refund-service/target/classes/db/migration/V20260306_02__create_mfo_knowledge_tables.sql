CREATE TABLE IF NOT EXISTS mfo_companies
(
    id              BIGSERIAL PRIMARY KEY,
    company_domain  VARCHAR(255) NOT NULL,
    company_name    VARCHAR(255),
    normalized_name VARCHAR(255),
    inn             VARCHAR(12),
    loan_amount     NUMERIC(18, 2),
    insurance_amount NUMERIC(18, 2),
    refund_success  BOOLEAN,
    source_file     VARCHAR(255),
    created_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    updated_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_mfo_companies_domain ON mfo_companies (company_domain);
CREATE INDEX IF NOT EXISTS idx_mfo_companies_inn ON mfo_companies (inn);
CREATE INDEX IF NOT EXISTS idx_mfo_companies_normalized_name ON mfo_companies (normalized_name);
CREATE INDEX IF NOT EXISTS idx_mfo_companies_source_file ON mfo_companies (source_file);

CREATE TABLE IF NOT EXISTS refund_statistics
(
    id              BIGSERIAL PRIMARY KEY,
    company_domain  VARCHAR(255) NOT NULL UNIQUE,
    avg_loan        NUMERIC(18, 2) NOT NULL DEFAULT 0,
    avg_insurance   NUMERIC(18, 2) NOT NULL DEFAULT 0,
    success_rate    NUMERIC(5, 4) NOT NULL DEFAULT 0,
    created_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    updated_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_refund_statistics_domain ON refund_statistics (company_domain);
