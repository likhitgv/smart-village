-- Smart Village: Digital Maintenance and Management System
-- MySQL 8 / MariaDB 10.4+ schema
-- Run:  mysql -u root -p < database/schema.sql

CREATE DATABASE IF NOT EXISTS smart_village
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE smart_village;

DROP TABLE IF EXISTS feedback;
DROP TABLE IF EXISTS complaint_updates;
DROP TABLE IF EXISTS complaints;
DROP TABLE IF EXISTS teams;
DROP TABLE IF EXISTS users;

CREATE TABLE users (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name          VARCHAR(100) NOT NULL,
  email         VARCHAR(150) NOT NULL,
  phone         VARCHAR(20)  NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('villager','panchayat','team') NOT NULL DEFAULT 'villager',
  ward          VARCHAR(40)  DEFAULT NULL,
  team_name     VARCHAR(100) DEFAULT NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE teams (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name        VARCHAR(100) NOT NULL,
  speciality  VARCHAR(80)  NOT NULL,
  lead_name   VARCHAR(100) NOT NULL,
  phone       VARCHAR(20)  NOT NULL,
  active      TINYINT(1) NOT NULL DEFAULT 1,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teams_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE complaints (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ticket_code        VARCHAR(20)  NOT NULL,
  user_id            INT UNSIGNED NOT NULL,
  category           ENUM('roads','water','drainage','garbage','streetlight','other') NOT NULL,
  title              VARCHAR(160) NOT NULL,
  description        TEXT         NOT NULL,
  location_text      VARCHAR(200) NOT NULL,
  ward               VARCHAR(40)  NOT NULL,
  latitude           DECIMAL(10,7) DEFAULT NULL,
  longitude          DECIMAL(10,7) DEFAULT NULL,
  photo_path         VARCHAR(255) DEFAULT NULL,
  status             ENUM('submitted','assigned','in_progress','resolved','rejected')
                       NOT NULL DEFAULT 'submitted',
  priority           ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
  assigned_team_id   INT UNSIGNED DEFAULT NULL,
  assigned_user_id   INT UNSIGNED DEFAULT NULL,
  admin_note         TEXT DEFAULT NULL,
  resolution_note    TEXT DEFAULT NULL,
  resolution_photo   VARCHAR(255) DEFAULT NULL,
  sla_due_at         DATETIME DEFAULT NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  assigned_at        DATETIME DEFAULT NULL,
  resolved_at        DATETIME DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_complaints_ticket (ticket_code),
  KEY idx_complaints_status (status),
  KEY idx_complaints_category (category),
  KEY idx_complaints_user (user_id),
  KEY idx_complaints_team (assigned_team_id),
  CONSTRAINT fk_complaints_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_complaints_team FOREIGN KEY (assigned_team_id) REFERENCES teams(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE complaint_updates (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  complaint_id INT UNSIGNED NOT NULL,
  user_id      INT UNSIGNED DEFAULT NULL,
  status       VARCHAR(30)  NOT NULL,
  note         TEXT DEFAULT NULL,
  photo_path   VARCHAR(255) DEFAULT NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_updates_complaint (complaint_id),
  CONSTRAINT fk_updates_complaint FOREIGN KEY (complaint_id) REFERENCES complaints(id) ON DELETE CASCADE,
  CONSTRAINT fk_updates_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE feedback (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id      INT UNSIGNED DEFAULT NULL,
  complaint_id INT UNSIGNED DEFAULT NULL,
  rating       TINYINT NOT NULL,
  comment      TEXT DEFAULT NULL,
  source       ENUM('app','field_visit','kiosk') NOT NULL DEFAULT 'app',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_feedback_complaint (complaint_id),
  CONSTRAINT fk_feedback_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_feedback_complaint FOREIGN KEY (complaint_id) REFERENCES complaints(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------
-- Demo accounts (password for every demo account: village@123)
-- ------------------------------------------------------------------
INSERT INTO users (name, email, phone, password_hash, role, ward, team_name) VALUES
('Sunita Devi',   'villager@example.com', '9876500001', '$2y$10$cTFhMH791Ab8DYjUsN6phec3dNLjNXzU2wuiIKlHzRTmMRbnxgZtC', 'villager',  'Ward 1', NULL),
('Ramesh Patel',  'ramesh@example.com',   '9876500002', '$2y$10$cTFhMH791Ab8DYjUsN6phec3dNLjNXzU2wuiIKlHzRTmMRbnxgZtC', 'villager',  'Ward 4', NULL),
('Anita Sharma',  'anita@example.com',    '9876500003', '$2y$10$cTFhMH791Ab8DYjUsN6phec3dNLjNXzU2wuiIKlHzRTmMRbnxgZtC', 'villager',  'Ward 2', NULL),
('Suresh Verma',  'panchayat@example.com','9876500004', '$2y$10$cTFhMH791Ab8DYjUsN6phec3dNLjNXzU2wuiIKlHzRTmMRbnxgZtC', 'panchayat','Ward 1', NULL),
('Mohan Lal',     'team@example.com',     '9876500005', '$2y$10$cTFhMH791Ab8DYjUsN6phec3dNLjNXzU2wuiIKlHzRTmMRbnxgZtC', 'team',      'Ward 3', 'Jal Shakti Crew');

INSERT INTO teams (name, speciality, lead_name, phone) VALUES
('Jal Shakti Crew',     'Water supply & handpumps',   'Mohan Lal',  '9876500011'),
('Road Maintenance Unit','Roads, potholes & drainage', 'Prakash Yadav', '9876500012'),
('Gram Lighting Team',  'Streetlights & power',        'Suresh Verma', '9876500013'),
('Sanitation Crew',     'Garbage & waste',             'Kavita Rao', '9876500014');
