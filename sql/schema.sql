-- multi-tenant-schema — a small clinical SaaS, multi-tenant by design
--
-- MySQL 8 / MariaDB 10.5+
--
-- ISOLATION STRATEGY: shared schema, tenant column.
--
-- Every tenant-owned table carries tenant_id, every query filters on it, and
-- every foreign key that crosses tables also carries the tenant through a
-- composite reference, so a visit cannot point at another tenant's patient
-- even if application code slips. The alternatives (schema-per-tenant,
-- database-per-tenant) isolate harder but multiply migration and backup work
-- by the number of tenants; for a SaaS of small clinics, the shared schema
-- with disciplined scoping is the pragmatic choice. docs/DESIGN.md discusses
-- the trade-off in full.

CREATE DATABASE IF NOT EXISTS clinic_saas
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE clinic_saas;

-- ---------------------------------------------------------------------------
-- Tenants: one row per subscribing clinic.
-- ---------------------------------------------------------------------------
CREATE TABLE tenants (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(120) NOT NULL,
    -- Short code used in URLs and support conversations ("SUN", "HRB").
    code        VARCHAR(12)  NOT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tenants_code (code)
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- Users: doctors and administrators, always owned by one tenant.
-- ---------------------------------------------------------------------------
CREATE TABLE users (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id      INT UNSIGNED NOT NULL,
    email          VARCHAR(190) NOT NULL,
    -- bcrypt via password_hash(); never a plain or reversibly encrypted value.
    password_hash  VARCHAR(255) NOT NULL,
    full_name      VARCHAR(120) NOT NULL,
    role           ENUM('doctor', 'admin') NOT NULL DEFAULT 'doctor',
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),

    -- Email is unique per tenant, not globally: two clinics may each have a
    -- user who registered the same address. Login therefore asks for the
    -- clinic code alongside the email.
    UNIQUE KEY uq_users_tenant_email (tenant_id, email),

    -- (id, tenant_id) exists so child tables can reference BOTH columns,
    -- making cross-tenant references impossible at the constraint level.
    UNIQUE KEY uq_users_id_tenant (id, tenant_id),

    CONSTRAINT fk_users_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants (id)
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- Patients, owned by one tenant.
-- ---------------------------------------------------------------------------
CREATE TABLE patients (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id      INT UNSIGNED NOT NULL,
    -- The clinic's own chart/file number, unique within the clinic only.
    record_number  VARCHAR(32)  NOT NULL,
    first_name     VARCHAR(80)  NOT NULL,
    last_name      VARCHAR(80)  NOT NULL,
    date_of_birth  DATE         NOT NULL,
    sex            ENUM('female', 'male', 'other', 'unknown') NOT NULL DEFAULT 'unknown',
    phone          VARCHAR(32)  NULL,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),

    UNIQUE KEY uq_patients_tenant_record (tenant_id, record_number),
    UNIQUE KEY uq_patients_id_tenant (id, tenant_id),

    -- The patient list is browsed alphabetically within a clinic; one
    -- composite index serves both the tenant filter and the sort.
    KEY idx_patients_tenant_name (tenant_id, last_name, first_name),

    CONSTRAINT fk_patients_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants (id)
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- ICD-10-CM reference codes.
--
-- Deliberately NOT tenant-scoped: the code set is a public standard shared by
-- everyone. Reference data and tenant data are different kinds of thing, and
-- keeping the distinction explicit is part of the design.
-- ---------------------------------------------------------------------------
CREATE TABLE icd10_codes (
    -- Codes like "E11.9", "J06.9", "M54.50" — max 8 chars including the dot.
    code         VARCHAR(8)   NOT NULL,
    description  VARCHAR(255) NOT NULL,
    PRIMARY KEY (code)
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- Visits: a patient seen by a doctor on a date.
-- ---------------------------------------------------------------------------
CREATE TABLE visits (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id   INT UNSIGNED    NOT NULL,
    patient_id  INT UNSIGNED    NOT NULL,
    doctor_id   INT UNSIGNED    NOT NULL,
    visit_date  DATE            NOT NULL,
    reason      VARCHAR(255)    NOT NULL,
    notes       TEXT            NULL,
    created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),

    UNIQUE KEY uq_visits_id_tenant (id, tenant_id),

    -- The dashboard lists a clinic's recent visits; the patient page lists
    -- one patient's visits. Two composite indexes, one per access path,
    -- each leading with the tenant. The dashboard's ORDER BY is
    -- (visit_date DESC, id DESC) — the id tiebreaker is IN the index, in the
    -- same direction, or MySQL falls back to a filesort. Verified with
    -- EXPLAIN; see docs/DESIGN.md.
    KEY idx_visits_tenant_date (tenant_id, visit_date DESC, id DESC),
    KEY idx_visits_tenant_patient (tenant_id, patient_id, visit_date DESC),

    -- Composite foreign keys: the (patient_id, tenant_id) pair must exist in
    -- patients, and the (doctor_id, tenant_id) pair in users. This is the
    -- constraint-level tenant wall — a visit whose patient belongs to clinic
    -- A and whose tenant_id says clinic B is unrepresentable.
    CONSTRAINT fk_visits_patient
        FOREIGN KEY (patient_id, tenant_id) REFERENCES patients (id, tenant_id),
    CONSTRAINT fk_visits_doctor
        FOREIGN KEY (doctor_id, tenant_id) REFERENCES users (id, tenant_id)
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- Diagnoses attached to a visit. A visit may carry several; exactly the
-- codes, since descriptions live in the reference table.
-- ---------------------------------------------------------------------------
CREATE TABLE visit_diagnoses (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id   INT UNSIGNED    NOT NULL,
    visit_id    BIGINT UNSIGNED NOT NULL,
    icd10_code  VARCHAR(8)      NOT NULL,
    is_primary  TINYINT(1)      NOT NULL DEFAULT 0,
    PRIMARY KEY (id),

    -- One diagnosis code at most once per visit.
    UNIQUE KEY uq_visit_dx (visit_id, icd10_code),

    -- "How often does this clinic see E11.9?" — reporting path.
    KEY idx_dx_tenant_code (tenant_id, icd10_code),

    CONSTRAINT fk_dx_visit
        FOREIGN KEY (visit_id, tenant_id) REFERENCES visits (id, tenant_id)
        ON DELETE CASCADE,
    CONSTRAINT fk_dx_code
        FOREIGN KEY (icd10_code) REFERENCES icd10_codes (code)
) ENGINE = InnoDB;
