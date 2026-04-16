-- =====================================================
-- Database: Manajemen Persampahan (MySQL / RDS)
-- =====================================================

CREATE DATABASE IF NOT EXISTS waste_mgmt
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE waste_mgmt;

-- -------------------------
-- users
-- -------------------------
CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  role ENUM('admin','staff') NOT NULL DEFAULT 'admin',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------
-- workers
-- -------------------------
CREATE TABLE IF NOT EXISTS workers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL,
  phone VARCHAR(30) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_workers_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------
-- schedules
-- Relasi: schedules.worker_id -> workers.id
-- Relasi: schedules.created_by -> users.id (opsional)
-- -------------------------
CREATE TABLE IF NOT EXISTS schedules (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  title VARCHAR(120) NOT NULL,
  area VARCHAR(120) NOT NULL DEFAULT '',
  pickup_date DATE NOT NULL,
  pickup_time TIME NOT NULL,
  status ENUM('planned','completed') NOT NULL DEFAULT 'planned',
  notes VARCHAR(1000) NULL,
  worker_id BIGINT UNSIGNED NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_schedules_date (pickup_date),
  KEY idx_schedules_worker (worker_id),
  CONSTRAINT fk_schedules_worker FOREIGN KEY (worker_id)
    REFERENCES workers (id)
    ON UPDATE CASCADE
    ON DELETE SET NULL,
  CONSTRAINT fk_schedules_user FOREIGN KEY (created_by)
    REFERENCES users (id)
    ON UPDATE CASCADE
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------
-- reports
-- Relasi: reports.reported_by -> users.id (opsional)
-- -------------------------
CREATE TABLE IF NOT EXISTS reports (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  title VARCHAR(120) NOT NULL,
  description TEXT NOT NULL,
  latitude DECIMAL(10,7) NOT NULL,
  longitude DECIMAL(10,7) NOT NULL,
  photo_key VARCHAR(255) NOT NULL,
  photo_original_name VARCHAR(255) NOT NULL,
  reported_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_reports_created_at (created_at),
  KEY idx_reports_location (latitude, longitude),
  CONSTRAINT fk_reports_user FOREIGN KEY (reported_by)
    REFERENCES users (id)
    ON UPDATE CASCADE
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- Contoh data
-- =====================================================

INSERT INTO users (name, email, role) VALUES
  ('Admin UTS', 'admin@example.com', 'admin')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO workers (name, phone, is_active) VALUES
  ('Budi Santoso', '081234567890', 1),
  ('Siti Rahma', '081298765432', 1),
  ('Agus Pratama', '081200011122', 0);

INSERT INTO schedules (title, area, pickup_date, pickup_time, status, notes, worker_id, created_by)
VALUES
  ('Pengangkutan RW 03', 'Kel. Sukamaju', CURDATE(), '08:00:00', 'planned', 'Akses lewat gerbang belakang', 1, 1),
  ('Pengangkutan Pasar', 'Pasar Induk', DATE_ADD(CURDATE(), INTERVAL 1 DAY), '06:30:00', 'planned', NULL, 2, 1),
  ('Pengangkutan Perumahan', 'Green Residence', DATE_SUB(CURDATE(), INTERVAL 1 DAY), '09:00:00', 'completed', 'Selesai tepat waktu', 1, 1);

-- Note: photo_key di bawah hanya contoh. Saat aplikasi berjalan, photo_key akan diisi dari hasil upload ke S3.
INSERT INTO reports (title, description, latitude, longitude, photo_key, photo_original_name, reported_by)
VALUES
  ('Sampah menumpuk di pinggir jalan', 'Terlihat sampah rumah tangga menumpuk dan menimbulkan bau.', -7.2504450, 112.7688450, '', '', 1),
  ('Pembuangan liar dekat sungai', 'Ada kantong plastik dan limbah campuran di tepi sungai.', -6.2000000, 106.8166660, '', '', 1);
