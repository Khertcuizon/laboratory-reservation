-- ============================================================
--  Lab Reservation System — Database Schema
--  Compatible with XAMPP / MySQL 5.7+
-- ============================================================

CREATE DATABASE IF NOT EXISTS lab_reservation
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE lab_reservation;

-- ── Laboratories ────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS laboratories (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(100)  NOT NULL,
  building    VARCHAR(100)  NOT NULL,
  room_number VARCHAR(20)   NOT NULL,
  capacity    INT           NOT NULL DEFAULT 30,
  equipment   TEXT,
  status      ENUM('available','maintenance','inactive') NOT NULL DEFAULT 'available',
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ── Users ────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS users (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  name       VARCHAR(100) NOT NULL,
  email      VARCHAR(150) NOT NULL UNIQUE,
  role       ENUM('student','faculty','admin') NOT NULL DEFAULT 'student',
  department VARCHAR(100),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ── Reservations ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS reservations (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  user_id      INT          NOT NULL,
  lab_id       INT          NOT NULL,
  purpose      VARCHAR(255) NOT NULL,
  date         DATE         NOT NULL,
  time_start   TIME         NOT NULL,
  time_end     TIME         NOT NULL,
  group_size   INT          NOT NULL DEFAULT 1,
  notes        TEXT,
  status       ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
  created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id)  ON DELETE CASCADE,
  FOREIGN KEY (lab_id)  REFERENCES laboratories(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ── Seed: Laboratories ────────────────────────────────────────
INSERT INTO laboratories (name, building, room_number, capacity, equipment, status) VALUES
('Computer Lab A',  'Science Building',      'SB-101', 40, 'Desktop PCs, Projector, Whiteboard', 'available'),
('Computer Lab B',  'Science Building',      'SB-102', 35, 'iMacs, 3D Printer, Projector',       'available'),
('Physics Lab',     'Engineering Building',  'EB-201', 25, 'Oscilloscopes, Function Generators',  'available'),
('Chemistry Lab',   'Engineering Building',  'EB-301', 20, 'Fume Hood, Safety Cabinet',           'available'),
('Network Lab',     'IT Building',           'IT-101', 30, 'Cisco Routers, Patch Panels',         'available'),
('Design Studio',   'Arts Building',         'AB-105', 20, 'Drawing Tables, Plotters',            'maintenance');

-- ── Seed: Users ───────────────────────────────────────────────
INSERT INTO users (name, email, role, department) VALUES
('Admin User',       'admin@school.edu',        'admin',   'IT Department'),
('Dr. Maria Santos', 'msantos@school.edu',       'faculty', 'Computer Science'),
('Juan dela Cruz',   'juan.delacruz@school.edu', 'student', 'BSIT'),
('Ana Reyes',        'ana.reyes@school.edu',     'student', 'BSCS'),
('Prof. Jose Rizal', 'jrizal@school.edu',        'faculty', 'Engineering');

-- ── Seed: Sample Reservations ─────────────────────────────────
INSERT INTO reservations (user_id, lab_id, purpose, date, time_start, time_end, group_size, notes, status) VALUES
(2, 1, 'Database Systems Lab',      CURDATE(),              '08:00:00', '10:00:00', 35, 'Midterm practical exam', 'approved'),
(3, 2, 'Thesis Project Research',   DATE_ADD(CURDATE(),INTERVAL 1 DAY), '13:00:00', '17:00:00', 3,  'Capstone project work',  'pending'),
(4, 5, 'Networking Practice',       DATE_ADD(CURDATE(),INTERVAL 2 DAY), '10:00:00', '12:00:00', 10, 'CCNA practice exercises', 'pending'),
(5, 3, 'Physics Experiment',        DATE_ADD(CURDATE(),INTERVAL 3 DAY), '14:00:00', '16:00:00', 20, 'Wave measurement lab',   'approved');
