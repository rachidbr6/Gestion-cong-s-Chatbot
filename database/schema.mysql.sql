-- Schéma MySQL 8 / MariaDB 10.4+. Mêmes tables et colonnes que schema.sqlite.sql.

CREATE TABLE departments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL UNIQUE,
    head_id INT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE services (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    department_id INT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    head_id INT UNSIGNED NULL,
    UNIQUE KEY services_name (department_id, name),
    CONSTRAINT services_department FOREIGN KEY (department_id) REFERENCES departments (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    first_name VARCHAR(80) NOT NULL,
    last_name VARCHAR(80) NOT NULL,
    role VARCHAR(20) NOT NULL,
    contract VARCHAR(20) NOT NULL,
    service_id INT UNSIGNED NULL,
    hired_on DATE NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    CONSTRAINT users_role CHECK (role IN ('employe', 'chef_service', 'chef_departement', 'rh', 'directeur')),
    CONSTRAINT users_contract CHECK (contract IN ('titulaire', 'stagiaire')),
    CONSTRAINT users_service FOREIGN KEY (service_id) REFERENCES services (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE departments ADD CONSTRAINT departments_head FOREIGN KEY (head_id) REFERENCES users (id);
ALTER TABLE services ADD CONSTRAINT services_head FOREIGN KEY (head_id) REFERENCES users (id);

CREATE TABLE leave_requests (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    type VARCHAR(30) NOT NULL,
    subtype VARCHAR(30) NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    event_date DATE NULL,
    days INT NOT NULL,
    reason VARCHAR(500) NULL,
    certificate TINYINT(1) NOT NULL DEFAULT 0,
    status VARCHAR(20) NOT NULL,
    stage VARCHAR(20) NULL,
    chain VARCHAR(120) NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    decided_at DATETIME NULL,
    KEY leave_requests_user (user_id, start_date),
    KEY leave_requests_queue (status, stage),
    KEY leave_requests_period (start_date, end_date),
    CONSTRAINT leave_requests_status CHECK (status IN ('en_attente', 'approuvee', 'rejetee', 'annulee')),
    CONSTRAINT leave_requests_user_fk FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_log (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    created_at DATETIME NOT NULL,
    actor_id INT UNSIGNED NULL,
    action VARCHAR(40) NOT NULL,
    request_id INT UNSIGNED NULL,
    target_user_id INT UNSIGNED NULL,
    stage VARCHAR(20) NULL,
    comment VARCHAR(500) NULL,
    data TEXT NULL,
    KEY audit_log_request (request_id),
    KEY audit_log_created (created_at),
    CONSTRAINT audit_log_actor FOREIGN KEY (actor_id) REFERENCES users (id),
    CONSTRAINT audit_log_request_fk FOREIGN KEY (request_id) REFERENCES leave_requests (id),
    CONSTRAINT audit_log_target FOREIGN KEY (target_user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE balance_ledger (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    kind VARCHAR(20) NOT NULL,
    days DECIMAL(6, 1) NOT NULL,
    label VARCHAR(160) NOT NULL,
    request_id INT UNSIGNED NULL,
    actor_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    KEY balance_ledger_user (user_id, kind),
    CONSTRAINT balance_ledger_kind CHECK (kind IN ('annuel', 'recuperation')),
    CONSTRAINT balance_ledger_user_fk FOREIGN KEY (user_id) REFERENCES users (id),
    CONSTRAINT balance_ledger_request FOREIGN KEY (request_id) REFERENCES leave_requests (id),
    CONSTRAINT balance_ledger_actor FOREIGN KEY (actor_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    message VARCHAR(300) NOT NULL,
    request_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    read_at DATETIME NULL,
    KEY notifications_user (user_id, read_at),
    CONSTRAINT notifications_user_fk FOREIGN KEY (user_id) REFERENCES users (id),
    CONSTRAINT notifications_request FOREIGN KEY (request_id) REFERENCES leave_requests (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE holidays (
    holiday_date DATE NOT NULL PRIMARY KEY,
    label VARCHAR(120) NOT NULL,
    confirmed TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE login_attempts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(190) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    attempted_at DATETIME NOT NULL,
    KEY login_attempts_email (email, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
