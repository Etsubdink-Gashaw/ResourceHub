
CREATE DATABASE IF NOT EXISTS resourcehub
  DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE resourcehub;


CREATE TABLE IF NOT EXISTS login (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL,
  password VARCHAR(255) NOT NULL,
  role ENUM('student','contributor','admin') NOT NULL DEFAULT 'student',
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS books_table (
  id INT AUTO_INCREMENT PRIMARY KEY,
  file_name VARCHAR(255) NOT NULL,
  file_path TEXT NOT NULL,
  year INT NOT NULL,
  course_name VARCHAR(150) NOT NULL,
  chapter INT DEFAULT NULL,
  file_size DOUBLE DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  submitted_by INT DEFAULT NULL,
  download_count INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS handouts_table (
  id INT AUTO_INCREMENT PRIMARY KEY,
  file_name VARCHAR(255) NOT NULL,
  file_path TEXT NOT NULL,
  year INT NOT NULL,
  course_name VARCHAR(150) NOT NULL,
  chapter INT DEFAULT NULL,
  file_size DOUBLE DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  submitted_by INT DEFAULT NULL,
  download_count INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


CREATE TABLE IF NOT EXISTS departments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS courses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  department_id INT NOT NULL,
  name VARCHAR(150) NOT NULL,
  year TINYINT NOT NULL,
  semester TINYINT NOT NULL,
  UNIQUE KEY uq_course (department_id, year, semester, name),
  CONSTRAINT fk_courses_department FOREIGN KEY (department_id) REFERENCES departments(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


CREATE TABLE IF NOT EXISTS submissions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  resource_type ENUM('book','handout') NOT NULL,
  resource_id INT NOT NULL,
  contributor_id INT NOT NULL,
  submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  UNIQUE KEY uq_open_submission (resource_type, resource_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS approval_decisions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  submission_id INT NOT NULL,
  reviewer_id INT NOT NULL,
  decision ENUM('approved','rejected') NOT NULL,
  rejection_reason VARCHAR(500) DEFAULT NULL,
  decided_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_decision_submission FOREIGN KEY (submission_id) REFERENCES submissions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;



CREATE TABLE IF NOT EXISTS notifications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT DEFAULT NULL,
  message VARCHAR(500) NOT NULL,
  type VARCHAR(50) DEFAULT NULL,
  title VARCHAR(255) DEFAULT NULL,
  link_url VARCHAR(500) DEFAULT NULL,
  target_type VARCHAR(10) DEFAULT NULL,
  target_year TINYINT DEFAULT NULL,
  resource_kind VARCHAR(20) DEFAULT NULL,
  resource_id INT DEFAULT NULL,
  created_by INT DEFAULT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_user_read (user_id, is_read),
  INDEX idx_resource (resource_kind, resource_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS notification_recipients (
  id INT AUTO_INCREMENT PRIMARY KEY,
  notification_id INT NOT NULL,
  user_id INT NOT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  read_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_notification_user (notification_id, user_id),
  INDEX idx_user_read (user_id, is_read)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

DROP PROCEDURE IF EXISTS rh_ensure_column;
DROP PROCEDURE IF EXISTS rh_ensure_index;

DELIMITER //

CREATE PROCEDURE rh_ensure_column(IN tbl VARCHAR(64), IN col VARCHAR(64), IN col_ddl VARCHAR(500))
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = tbl AND COLUMN_NAME = col
  ) THEN
    SET @sql = CONCAT('ALTER TABLE `', tbl, '` ADD COLUMN `', col, '` ', col_ddl);
    PREPARE stmt FROM @sql;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;
  END IF;
END//

CREATE PROCEDURE rh_ensure_index(IN tbl VARCHAR(64), IN idx VARCHAR(64), IN idx_ddl VARCHAR(500))
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = tbl AND INDEX_NAME = idx
  ) THEN
    SET @sql = CONCAT('ALTER TABLE `', tbl, '` ADD ', idx_ddl);
    PREPARE stmt FROM @sql;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;
  END IF;
END//

DELIMITER ;

-- Identity & Access: username uniqueness (AC 4.4)
CALL rh_ensure_index('login', 'uq_username', 'UNIQUE KEY `uq_username` (`username`)');

-- Resource Management: publication state, contributor reference, download counts
CALL rh_ensure_column('books_table', 'chapter', 'INT DEFAULT NULL');
CALL rh_ensure_column('books_table', 'status', 'ENUM(''pending'',''approved'',''rejected'') NOT NULL DEFAULT ''pending''');
CALL rh_ensure_column('books_table', 'submitted_by', 'INT DEFAULT NULL');
CALL rh_ensure_column('books_table', 'download_count', 'INT NOT NULL DEFAULT 0');
CALL rh_ensure_index('books_table', 'idx_status_year', 'INDEX `idx_status_year` (`status`, `year`)');

CALL rh_ensure_column('handouts_table', 'chapter', 'INT DEFAULT NULL');
CALL rh_ensure_column('handouts_table', 'status', 'ENUM(''pending'',''approved'',''rejected'') NOT NULL DEFAULT ''pending''');
CALL rh_ensure_column('handouts_table', 'submitted_by', 'INT DEFAULT NULL');
CALL rh_ensure_column('handouts_table', 'download_count', 'INT NOT NULL DEFAULT 0');
CALL rh_ensure_index('handouts_table', 'idx_status_year', 'INDEX `idx_status_year` (`status`, `year`)');


ALTER TABLE books_table MODIFY COLUMN file_size DOUBLE DEFAULT NULL;
ALTER TABLE handouts_table MODIFY COLUMN file_size DOUBLE DEFAULT NULL;


CALL rh_ensure_column('submissions', 'status', 'ENUM(''pending'',''approved'',''rejected'') NOT NULL DEFAULT ''pending''');

DROP PROCEDURE IF EXISTS rh_ensure_column;
DROP PROCEDURE IF EXISTS rh_ensure_index;
