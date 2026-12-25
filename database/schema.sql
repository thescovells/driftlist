-- Cadence Multi-Tenant Database Schema
-- Compatible with MySQL 8.0+ / MariaDB 10.3+ and SQLite 3
-- All tables are prefixed with cadence_ to prevent cross-app collision on shared domains

CREATE TABLE IF NOT EXISTS cadence_tenants (
    id VARCHAR(36) PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    settings TEXT,
    created_at DATETIME NOT NULL
);

CREATE TABLE IF NOT EXISTS cadence_users (
    id VARCHAR(36) PRIMARY KEY,
    email VARCHAR(191) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    display_name VARCHAR(100) NOT NULL,
    avatar_color VARCHAR(20) DEFAULT '#10b981',
    created_at DATETIME NOT NULL
);

CREATE TABLE IF NOT EXISTS cadence_tenant_users (
    tenant_id VARCHAR(36) NOT NULL,
    user_id VARCHAR(36) NOT NULL,
    role VARCHAR(20) NOT NULL DEFAULT 'member',
    created_at DATETIME NOT NULL,
    PRIMARY KEY (tenant_id, user_id)
);

CREATE TABLE IF NOT EXISTS cadence_tenant_invites (
    id VARCHAR(36) PRIMARY KEY,
    tenant_id VARCHAR(36) NOT NULL,
    invite_code VARCHAR(32) NOT NULL UNIQUE,
    email VARCHAR(191) NULL,
    created_by VARCHAR(36) NOT NULL,
    expires_at DATETIME NULL,
    created_at DATETIME NOT NULL
);

CREATE TABLE IF NOT EXISTS cadence_categories (
    id VARCHAR(36) PRIMARY KEY,
    tenant_id VARCHAR(36) NOT NULL,
    name VARCHAR(50) NOT NULL,
    color VARCHAR(30) DEFAULT 'emerald',
    icon VARCHAR(50) DEFAULT 'tag',
    sort_order INT DEFAULT 0,
    created_at DATETIME NOT NULL
);

CREATE TABLE IF NOT EXISTS cadence_tasks (
    id VARCHAR(36) PRIMARY KEY,
    tenant_id VARCHAR(36) NOT NULL,
    assigned_user_id VARCHAR(36) NULL,
    category_id VARCHAR(36) NULL,
    title VARCHAR(120) NOT NULL,
    cadence_days DECIMAL(8,2) NOT NULL,
    estimated_minutes INT NOT NULL DEFAULT 15,
    importance_weight DECIMAL(3,2) NOT NULL DEFAULT 1.00,
    last_completed_at DATETIME NULL,
    last_completed_by_user_id VARCHAR(36) NULL,
    snoozed_until DATETIME NULL,
    is_archived TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
);

CREATE TABLE IF NOT EXISTS cadence_task_completions (
    id VARCHAR(36) PRIMARY KEY,
    tenant_id VARCHAR(36) NOT NULL,
    task_id VARCHAR(36) NOT NULL,
    user_id VARCHAR(36) NULL,
    completed_at DATETIME NOT NULL,
    entry_type VARCHAR(20) NOT NULL DEFAULT 'COMPLETED',
    notes VARCHAR(280) NULL,
    created_at DATETIME NOT NULL
);

CREATE TABLE IF NOT EXISTS cadence_user_sessions (
    id VARCHAR(64) PRIMARY KEY,
    user_id VARCHAR(36) NOT NULL,
    active_tenant_id VARCHAR(36) NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL
);

-- Indexes for performance & multi-tenant isolation
CREATE INDEX IF NOT EXISTS idx_cadence_tasks_tenant ON cadence_tasks(tenant_id, is_archived);
CREATE INDEX IF NOT EXISTS idx_cadence_tasks_assigned ON cadence_tasks(tenant_id, assigned_user_id);
CREATE INDEX IF NOT EXISTS idx_cadence_tasks_category ON cadence_tasks(tenant_id, category_id);
CREATE INDEX IF NOT EXISTS idx_cadence_completions_tenant_task ON cadence_task_completions(tenant_id, task_id);
CREATE INDEX IF NOT EXISTS idx_cadence_completions_user ON cadence_task_completions(tenant_id, user_id);
CREATE INDEX IF NOT EXISTS idx_cadence_completions_date ON cadence_task_completions(tenant_id, completed_at);
CREATE INDEX IF NOT EXISTS idx_cadence_tenant_users_user ON cadence_tenant_users(user_id);
CREATE INDEX IF NOT EXISTS idx_cadence_sessions_expires ON cadence_user_sessions(expires_at);
