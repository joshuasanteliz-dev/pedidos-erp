CREATE TABLE IF NOT EXISTS orders (
    id VARCHAR(32) PRIMARY KEY,
    shop VARCHAR(64) NOT NULL,
    external_id VARCHAR(64) NOT NULL,
    body_hash CHAR(64) NOT NULL,
    payload TEXT NOT NULL,
    total_cents INTEGER NOT NULL,
    status VARCHAR(16) NOT NULL,
    erp_reference VARCHAR(64),
    attempts INTEGER NOT NULL DEFAULT 0,
    next_attempt_at INTEGER NOT NULL,
    last_error VARCHAR(255),
    UNIQUE (shop, external_id)
);
