-- Email portal schema (SQLite). Safe to run multiple times.

CREATE TABLE IF NOT EXISTS domains (
    id             INTEGER PRIMARY KEY,
    domain         TEXT    NOT NULL UNIQUE COLLATE NOCASE,
    max_storage_mb INTEGER NOT NULL CHECK (max_storage_mb > 0),
    created_at     TEXT    NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS hr_users (
    id            INTEGER PRIMARY KEY,
    email         TEXT    NOT NULL UNIQUE COLLATE NOCASE,
    name          TEXT    NOT NULL,
    password_hash TEXT    NOT NULL,
    domain_id     INTEGER NOT NULL REFERENCES domains(id) ON DELETE CASCADE,
    is_active     INTEGER NOT NULL DEFAULT 1,
    last_login_at TEXT,
    created_at    TEXT    NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS login_attempts (
    id           INTEGER PRIMARY KEY,
    email        TEXT NOT NULL,
    ip           TEXT NOT NULL,
    attempted_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_login_attempts_ip ON login_attempts (ip, attempted_at);

-- actor is free text so CLI/cron actions can be logged too. Never log passwords.
CREATE TABLE IF NOT EXISTS audit_log (
    id         INTEGER PRIMARY KEY,
    domain_id  INTEGER NOT NULL REFERENCES domains(id) ON DELETE CASCADE,
    actor      TEXT    NOT NULL,
    action     TEXT    NOT NULL,
    target     TEXT    NOT NULL,
    detail     TEXT,
    ip         TEXT,
    created_at TEXT    NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_audit_domain ON audit_log (domain_id, id);

-- One row per domain per day (written by bin/snapshot.php). Basis for invoicing.
CREATE TABLE IF NOT EXISTS usage_snapshots (
    id             INTEGER PRIMARY KEY,
    domain_id      INTEGER NOT NULL REFERENCES domains(id) ON DELETE CASCADE,
    snapshot_date  TEXT    NOT NULL,
    used_bytes     INTEGER NOT NULL,
    allocated_mb   INTEGER NOT NULL,
    max_storage_mb INTEGER NOT NULL,
    account_count  INTEGER NOT NULL,
    active_count   INTEGER NOT NULL,
    UNIQUE (domain_id, snapshot_date)
);
