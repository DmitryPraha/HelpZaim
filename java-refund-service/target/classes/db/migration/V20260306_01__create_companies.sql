CREATE TABLE IF NOT EXISTS companies
(
    id              BIGSERIAL PRIMARY KEY,
    name            VARCHAR(255) NOT NULL,
    normalized_name VARCHAR(255) NOT NULL,
    inn             VARCHAR(12),
    address         VARCHAR(1024),
    type            VARCHAR(32)  NOT NULL,
    created_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    updated_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_companies_inn ON companies (inn);
CREATE INDEX IF NOT EXISTS idx_companies_type ON companies (type);
CREATE INDEX IF NOT EXISTS idx_companies_normalized_name ON companies (normalized_name);

INSERT INTO companies (name, normalized_name, inn, address, type)
VALUES
    ('ООО МКК «Академическая»', 'ооо мкк академическая', '5407973316', 'г. Новосибирск, ул. Коммунистическая, д. 50', 'MFO'),
    ('ООО «Альфа Партнер»', 'ооо альфа партнер', '5407965273', 'г. Новосибирск, ул. Фрунзе, д. 88', 'AGENT'),
    ('САО «ВСК»', 'сао вск', '7710026574', 'г. Москва, ул. Островная, д. 4', 'INSURER'),
    ('АО «Д2 Страхование»', 'ао д2 страхование', NULL, 'г. Новосибирск, ул. Коммунистическая, д. 16', 'INSURER'),
    ('ООО «ЕЮС»', 'ооо еюс', NULL, 'г. Москва, Багратионовский проезд, д. 7', 'SERVICE'),
    ('ООО «Цифромарс»', 'ооо цифромарс', NULL, 'г. Казань, ул. Краснококшайская, д. 189а', 'SERVICE')
ON CONFLICT DO NOTHING;
