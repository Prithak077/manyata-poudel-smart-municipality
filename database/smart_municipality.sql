-- =====================================================================
--  Smart Municipality - Online Municipality Service Portal (Nepal)
--  Database schema and setup data
--  Author: Manyata Poudel
--  Engine: MySQL 5.7+ / MariaDB 10.3+ (XAMPP), InnoDB, utf8mb4
--
--  Import in phpMyAdmin (Import tab) or from the command line:
--      mysql -u root < smart_municipality.sql
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP DATABASE IF EXISTS smart_municipality;
CREATE DATABASE smart_municipality CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE smart_municipality;

-- ---------------------------------------------------------------------
-- users: one login account per person. role decides which profile
-- table (citizens or administrators) holds the person's details.
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email         VARCHAR(150) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('citizen','admin') NOT NULL,
    is_active     TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at DATETIME NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role (role)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- administrators: municipality staff who verify and decide applications
-- ---------------------------------------------------------------------
CREATE TABLE administrators (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    full_name   VARCHAR(120) NOT NULL,
    designation VARCHAR(100) NOT NULL,
    phone       VARCHAR(15) NULL,
    is_super    TINYINT(1) NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_admin_user (user_id),
    CONSTRAINT fk_admin_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- citizens: registered residents who apply for services
-- ---------------------------------------------------------------------
CREATE TABLE citizens (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id        INT UNSIGNED NOT NULL,
    full_name      VARCHAR(120) NOT NULL,
    gender         ENUM('Male','Female','Other') NOT NULL,
    date_of_birth  DATE NOT NULL,
    phone          VARCHAR(15) NOT NULL,
    citizenship_no VARCHAR(30) NOT NULL,
    district       VARCHAR(60) NOT NULL,
    municipality   VARCHAR(100) NOT NULL,
    ward_no        TINYINT UNSIGNED NOT NULL,
    tole           VARCHAR(100) NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_citizen_user (user_id),
    UNIQUE KEY uq_citizen_phone (phone),
    UNIQUE KEY uq_citizen_ctz (citizenship_no),
    CONSTRAINT fk_citizen_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- services: what the municipality offers online
-- ---------------------------------------------------------------------
CREATE TABLE services (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code            VARCHAR(20) NOT NULL,
    name            VARCHAR(100) NOT NULL,
    description     TEXT NOT NULL,
    fee             DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    processing_days TINYINT UNSIGNED NOT NULL DEFAULT 7,
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    UNIQUE KEY uq_service_code (code)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- document_types: which documents each service asks for
-- ---------------------------------------------------------------------
CREATE TABLE document_types (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    service_id  INT UNSIGNED NOT NULL,
    name        VARCHAR(120) NOT NULL,
    is_required TINYINT(1) NOT NULL DEFAULT 1,
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    KEY idx_doctype_service (service_id),
    CONSTRAINT fk_doctype_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- applications: one row per request a citizen submits
-- duplicate_key: hash of the identifying fields, used to stop the same
-- event (birth, death, request) being registered twice.
-- ---------------------------------------------------------------------
CREATE TABLE applications (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference_no     VARCHAR(30) NOT NULL,
    citizen_id       INT UNSIGNED NOT NULL,
    service_id       INT UNSIGNED NOT NULL,
    status           ENUM('pending','under_review','documents_required','approved','rejected') NOT NULL DEFAULT 'pending',
    duplicate_key    CHAR(40) NOT NULL,
    citizen_remarks  TEXT NULL,
    admin_remarks    TEXT NULL,
    rejection_reason TEXT NULL,
    certificate_no   VARCHAR(40) NULL,
    processed_by     INT UNSIGNED NULL,
    submitted_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    decided_at       DATETIME NULL,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_app_ref (reference_no),
    UNIQUE KEY uq_app_cert (certificate_no),
    KEY idx_app_status (status),
    KEY idx_app_dupkey (duplicate_key),
    KEY idx_app_submitted (submitted_at),
    CONSTRAINT fk_app_citizen FOREIGN KEY (citizen_id) REFERENCES citizens(id) ON DELETE RESTRICT,
    CONSTRAINT fk_app_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE RESTRICT,
    CONSTRAINT fk_app_admin   FOREIGN KEY (processed_by) REFERENCES administrators(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Service-specific details (1:1 with applications) -----------------------
CREATE TABLE birth_details (
    application_id   INT UNSIGNED PRIMARY KEY,
    child_name       VARCHAR(120) NOT NULL,
    gender           ENUM('Male','Female','Other') NOT NULL,
    date_of_birth    DATE NOT NULL,
    place_of_birth   VARCHAR(150) NOT NULL,
    father_name      VARCHAR(120) NOT NULL,
    mother_name      VARCHAR(120) NOT NULL,
    grandfather_name VARCHAR(120) NULL,
    ward_no          TINYINT UNSIGNED NOT NULL,
    permanent_address VARCHAR(200) NOT NULL,
    KEY idx_birth_child (child_name, date_of_birth),
    CONSTRAINT fk_birth_app FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE death_details (
    application_id      INT UNSIGNED PRIMARY KEY,
    deceased_name       VARCHAR(120) NOT NULL,
    gender              ENUM('Male','Female','Other') NOT NULL,
    deceased_citizenship_no VARCHAR(30) NULL,
    date_of_death       DATE NOT NULL,
    place_of_death      VARCHAR(150) NOT NULL,
    cause_of_death      VARCHAR(200) NOT NULL,
    age_at_death        TINYINT UNSIGNED NOT NULL,
    informant_relation  VARCHAR(60) NOT NULL,
    ward_no             TINYINT UNSIGNED NOT NULL,
    KEY idx_death_name (deceased_name, date_of_death),
    KEY idx_death_ctz (deceased_citizenship_no),
    CONSTRAINT fk_death_app FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE recommendation_details (
    application_id      INT UNSIGNED PRIMARY KEY,
    recommendation_type VARCHAR(80) NOT NULL,
    purpose             VARCHAR(200) NOT NULL,
    addressed_to        VARCHAR(150) NOT NULL,
    details             TEXT NOT NULL,
    CONSTRAINT fk_rec_app FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- documents: files uploaded with an application. Files live in /uploads
-- under a random name; sha256 lets admins spot a file reused elsewhere.
-- ---------------------------------------------------------------------
CREATE TABLE documents (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    application_id   INT UNSIGNED NOT NULL,
    document_type_id INT UNSIGNED NULL,
    original_name    VARCHAR(255) NOT NULL,
    stored_name      VARCHAR(80) NOT NULL,
    mime_type        VARCHAR(60) NOT NULL,
    file_size        INT UNSIGNED NOT NULL,
    sha256           CHAR(64) NOT NULL,
    status           ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
    remarks          VARCHAR(255) NULL,
    verified_by      INT UNSIGNED NULL,
    verified_at      DATETIME NULL,
    uploaded_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_doc_stored (stored_name),
    KEY idx_doc_app (application_id),
    KEY idx_doc_sha (sha256),
    CONSTRAINT fk_doc_app   FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE CASCADE,
    CONSTRAINT fk_doc_type  FOREIGN KEY (document_type_id) REFERENCES document_types(id) ON DELETE SET NULL,
    CONSTRAINT fk_doc_admin FOREIGN KEY (verified_by) REFERENCES administrators(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- status_history: every status change, who made it and why
-- ---------------------------------------------------------------------
CREATE TABLE status_history (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    application_id INT UNSIGNED NOT NULL,
    old_status     VARCHAR(30) NULL,
    new_status     VARCHAR(30) NOT NULL,
    remarks        TEXT NULL,
    changed_by     INT UNSIGNED NULL,
    changed_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_hist_app (application_id),
    CONSTRAINT fk_hist_app  FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE CASCADE,
    CONSTRAINT fk_hist_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- notifications: in-app messages for citizens and admins
-- ---------------------------------------------------------------------
CREATE TABLE notifications (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    title      VARCHAR(150) NOT NULL,
    message    TEXT NOT NULL,
    link       VARCHAR(255) NULL,
    is_read    TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_notif_user (user_id, is_read),
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- login_attempts: failed logins, used to slow down password guessing
-- ---------------------------------------------------------------------
CREATE TABLE login_attempts (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email        VARCHAR(150) NOT NULL,
    ip_address   VARCHAR(45) NOT NULL,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_attempt_lookup (email, ip_address, attempted_at)
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
-- Setup data (configuration, not sample records)
-- =====================================================================

-- The three online services
INSERT INTO services (id, code, name, description, fee, processing_days) VALUES
(1, 'BIRTH', 'Birth Certificate',
 'Register a birth and receive a birth registration certificate. Apply within 35 days of the birth for free registration.',
 0.00, 3),
(2, 'DEATH', 'Death Certificate',
 'Register a death in the family and receive a death registration certificate for legal and property matters.',
 0.00, 3),
(3, 'RECOMMEND', 'Recommendation Letter',
 'Request a ward recommendation letter, for example for citizenship, residence, relationship, income or a bank account.',
 200.00, 2);

-- Documents each service asks for
INSERT INTO document_types (service_id, name, is_required) VALUES
(1, 'Hospital birth record or health post report', 1),
(1, 'Father''s citizenship certificate', 1),
(1, 'Mother''s citizenship certificate', 1),
(1, 'Marriage registration certificate', 0),
(2, 'Hospital death record or doctor''s report', 1),
(2, 'Citizenship certificate of the deceased', 1),
(2, 'Informant''s citizenship certificate', 1),
(3, 'Applicant''s citizenship certificate', 1),
(3, 'Land ownership certificate or rental agreement', 0),
(3, 'Latest tax payment receipt', 0);

-- First administrator account. CHANGE THIS PASSWORD after the first login.
--   Email:    admin@smartmunicipality.gov.np
--   Password: Admin@12345
INSERT INTO users (id, email, password_hash, role) VALUES
(1, 'admin@smartmunicipality.gov.np', '$2y$10$s.9Z6NXARglBRXfk/Kvh4.8P6D3WNfsoyWd4SYoaa25qJmS8ZAVRi', 'admin');
INSERT INTO administrators (user_id, full_name, designation, is_super) VALUES
(1, 'System Administrator', 'Chief Administrative Officer', 1);
