-- One row per device (browser) that turned notifications on.
-- endpoint_hash is SHA-256 of the endpoint; it keeps the unique index short.
CREATE TABLE IF NOT EXISTS push_subscriptions (
    id            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    MatriID       VARCHAR(20)   NOT NULL,
    endpoint      VARCHAR(1000) NOT NULL,
    endpoint_hash CHAR(64)      NOT NULL,
    p256dh        VARCHAR(120)  NOT NULL,
    auth          VARCHAR(40)   NOT NULL,
    user_agent    VARCHAR(255)  NOT NULL DEFAULT '',
    created_at    DATETIME      NOT NULL,
    last_seen_at  DATETIME      NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_push_endpoint (endpoint_hash),
    KEY idx_push_matri (MatriID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
