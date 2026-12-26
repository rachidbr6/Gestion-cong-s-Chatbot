-- Schéma SQLite (base de démonstration). Le schéma MySQL équivalent est
-- dans schema.mysql.sql : mêmes tables, mêmes colonnes.

PRAGMA foreign_keys = ON;

CREATE TABLE departments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    head_id INTEGER NULL REFERENCES users (id)
);

CREATE TABLE services (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    department_id INTEGER NOT NULL REFERENCES departments (id),
    name TEXT NOT NULL,
    head_id INTEGER NULL REFERENCES users (id),
    UNIQUE (department_id, name)
);

CREATE TABLE users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    first_name TEXT NOT NULL,
    last_name TEXT NOT NULL,
    role TEXT NOT NULL CHECK (role IN ('employe', 'chef_service', 'chef_departement', 'rh', 'directeur')),
    contract TEXT NOT NULL CHECK (contract IN ('titulaire', 'stagiaire')),
    service_id INTEGER NULL REFERENCES services (id),
    hired_on TEXT NOT NULL,
    active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL
);

CREATE TABLE leave_requests (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users (id),
    type TEXT NOT NULL,
    subtype TEXT NULL,
    start_date TEXT NOT NULL,
    end_date TEXT NOT NULL,
    event_date TEXT NULL,
    days INTEGER NOT NULL,
    reason TEXT NULL,
    certificate INTEGER NOT NULL DEFAULT 0,
    status TEXT NOT NULL CHECK (status IN ('en_attente', 'approuvee', 'rejetee', 'annulee')),
    stage TEXT NULL,
    chain TEXT NOT NULL,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL,
    decided_at TEXT NULL
);
CREATE INDEX leave_requests_user ON leave_requests (user_id, start_date);
CREATE INDEX leave_requests_queue ON leave_requests (status, stage);
CREATE INDEX leave_requests_period ON leave_requests (start_date, end_date);

CREATE TABLE audit_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    created_at TEXT NOT NULL,
    actor_id INTEGER NULL REFERENCES users (id),
    action TEXT NOT NULL,
    request_id INTEGER NULL REFERENCES leave_requests (id),
    target_user_id INTEGER NULL REFERENCES users (id),
    stage TEXT NULL,
    comment TEXT NULL,
    data TEXT NULL
);
CREATE INDEX audit_log_request ON audit_log (request_id);
CREATE INDEX audit_log_created ON audit_log (created_at);

CREATE TABLE balance_ledger (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users (id),
    kind TEXT NOT NULL CHECK (kind IN ('annuel', 'recuperation')),
    days REAL NOT NULL,
    label TEXT NOT NULL,
    request_id INTEGER NULL REFERENCES leave_requests (id),
    actor_id INTEGER NULL REFERENCES users (id),
    created_at TEXT NOT NULL
);
CREATE INDEX balance_ledger_user ON balance_ledger (user_id, kind);

CREATE TABLE notifications (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users (id),
    message TEXT NOT NULL,
    request_id INTEGER NULL REFERENCES leave_requests (id),
    created_at TEXT NOT NULL,
    read_at TEXT NULL
);
CREATE INDEX notifications_user ON notifications (user_id, read_at);

CREATE TABLE holidays (
    holiday_date TEXT PRIMARY KEY,
    label TEXT NOT NULL,
    confirmed INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE login_attempts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email TEXT NOT NULL,
    ip TEXT NOT NULL,
    attempted_at TEXT NOT NULL
);
CREATE INDEX login_attempts_email ON login_attempts (email, attempted_at);
