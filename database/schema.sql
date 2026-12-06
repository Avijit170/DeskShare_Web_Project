-- ============================================================
-- DeskShare — Campus Study Space & Resource Reservation System
-- Metropolitan University, Sylhet
-- Schema v1.0
-- ============================================================

CREATE DATABASE IF NOT EXISTS deskshare
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE deskshare;

-- ------------------------------------------------------------
-- Table: users
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id            INT           AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(100)  NOT NULL,
    email         VARCHAR(150)  NOT NULL UNIQUE,
    password_hash VARCHAR(255)  NOT NULL,
    role          ENUM('student','admin') NOT NULL DEFAULT 'student',
    avatar        VARCHAR(255)  DEFAULT NULL,
    created_at    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: spaces
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS spaces (
    id          INT           AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(150)  NOT NULL,
    type        ENUM('desk','cube','room','equipment') NOT NULL,
    capacity    INT           NOT NULL DEFAULT 1,
    equipment   TEXT          DEFAULT NULL,
    description TEXT          DEFAULT NULL,
    image       VARCHAR(255)  DEFAULT NULL,
    status      ENUM('active','maintenance') NOT NULL DEFAULT 'active',
    created_at  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: slots
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS slots (
    id         INT  AUTO_INCREMENT PRIMARY KEY,
    start_time TIME NOT NULL,
    end_time   TIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: reservations
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS reservations (
    id           INT  AUTO_INCREMENT PRIMARY KEY,
    user_id      INT  NOT NULL,
    space_id     INT  NOT NULL,
    slot_id      INT  NOT NULL,
    booking_date DATE NOT NULL,
    status       ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY no_double_booking (space_id, slot_id, booking_date),

    CONSTRAINT fk_res_user  FOREIGN KEY (user_id)  REFERENCES users(id)  ON DELETE CASCADE,
    CONSTRAINT fk_res_space FOREIGN KEY (space_id) REFERENCES spaces(id) ON DELETE CASCADE,
    CONSTRAINT fk_res_slot  FOREIGN KEY (slot_id)  REFERENCES slots(id)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: reviews
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS reviews (
    id         INT      AUTO_INCREMENT PRIMARY KEY,
    user_id    INT      NOT NULL,
    space_id   INT      NOT NULL,
    rating     TINYINT  NOT NULL CHECK (rating BETWEEN 1 AND 5),
    comment    TEXT     DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_rev_user  FOREIGN KEY (user_id)  REFERENCES users(id)  ON DELETE CASCADE,
    CONSTRAINT fk_rev_space FOREIGN KEY (space_id) REFERENCES spaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: classrooms
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS classrooms (
    id          INT           AUTO_INCREMENT PRIMARY KEY,
    room_number VARCHAR(50)   NOT NULL UNIQUE,
    building    VARCHAR(100)  NOT NULL DEFAULT 'Main Building',
    floor       VARCHAR(30)   DEFAULT NULL,
    capacity    INT           NOT NULL DEFAULT 40,
    room_type   ENUM('lecture','lab','seminar') NOT NULL DEFAULT 'lecture',
    facilities  TEXT          DEFAULT NULL,
    status      ENUM('active','maintenance') NOT NULL DEFAULT 'active',
    created_at  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: class_routines
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS class_routines (
    id              INT          AUTO_INCREMENT PRIMARY KEY,
    classroom_id    INT          NOT NULL,
    day_of_week     ENUM('Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday') NOT NULL,
    start_time      TIME         NOT NULL,
    end_time        TIME         NOT NULL,
    department      VARCHAR(100) NOT NULL,
    batch           VARCHAR(60)  NOT NULL,
    course_code     VARCHAR(40)  NOT NULL,
    course_title    VARCHAR(150) NOT NULL,
    instructor_name VARCHAR(120) NOT NULL,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_routine_lookup (classroom_id, day_of_week, start_time, end_time),
    INDEX idx_dept_batch (department, batch),
    CONSTRAINT fk_cr_classroom FOREIGN KEY (classroom_id) REFERENCES classrooms(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: routine_imports
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS routine_imports (
    id                 INT          AUTO_INCREMENT PRIMARY KEY,
    original_filename  VARCHAR(255) NOT NULL,
    stored_filename    VARCHAR(255) NOT NULL,
    department_hint    VARCHAR(100) DEFAULT NULL,
    batch_hint         VARCHAR(60)  DEFAULT NULL,
    ai_mode            VARCHAR(40)  NOT NULL DEFAULT 'built-in',
    classrooms_created INT          NOT NULL DEFAULT 0,
    routines_merged    INT          NOT NULL DEFAULT 0,
    routines_skipped   INT          NOT NULL DEFAULT 0,
    uploaded_by        INT          DEFAULT NULL,
    created_at         TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ri_user FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- SEED DATA
-- ============================================================

-- Time slots
INSERT INTO slots (start_time, end_time) VALUES
    ('09:00:00', '11:00:00'),
    ('11:00:00', '13:00:00'),
    ('14:00:00', '16:00:00'),
    ('16:00:00', '18:00:00');

-- Spaces (10 rows)
INSERT INTO spaces (name, type, capacity, equipment, description) VALUES
    ('Quiet Desk A1',         'desk',      1,  'Power outlet, Reading lamp',
     'Individual study desk in silent zone, ground floor.'),

    ('Quiet Desk A2',         'desk',      1,  'Power outlet, Reading lamp',
     'Individual study desk in silent zone, ground floor.'),

    ('Quiet Desk B1',         'desk',      1,  'Power outlet, Whiteboard nearby',
     'Individual desk near window with natural light.'),

    ('Discussion Cube 101',   'cube',      4,  'Whiteboard, HDMI display',
     'Enclosed discussion cube for small group sessions.'),

    ('Discussion Cube 102',   'cube',      4,  'Whiteboard, HDMI display',
     'Enclosed discussion cube for small group sessions.'),

    ('Project Room 204',      'room',      8,  'Smart TV, Whiteboard, Video conferencing',
     'Spacious project room for team meetings and presentations.'),

    ('Project Room 205',      'room',     10,  'Projector, Whiteboard, 10 seats',
     'Large project room suitable for workshops.'),

    ('Arduino Kit Station',   'equipment', 1,  'Arduino Mega, breadboard kit, sensors, jumper wires',
     'Full Arduino prototyping station with components.'),

    ('Presentation Station A','equipment', 1,  'Clicker, HDMI adapter, Laser pointer, Microphone',
     'Portable presentation equipment set.'),

    ('Raspberry Pi Lab Kit',  'equipment', 1,  'Raspberry Pi 4, 7-inch touchscreen, SD card, power supply',
     'Raspberry Pi development kit for IoT projects.');

-- Seed Users (1 Admin, 2 Students)
-- Passwords hashed via PHP password_hash(..., PASSWORD_DEFAULT):
--   admin@metrouni.edu.bd            -> Admin@1234
--   ayesha@student.metrouni.edu.bd   -> Student@1234
--   rafiq@student.metrouni.edu.bd    -> Student@1234
INSERT INTO users (name, email, password_hash, role) VALUES
    ('Dr. Rahman (Admin)',  'admin@metrouni.edu.bd',          '$2y$12$wFwAHMKjTjIgeuf3ZXFLr.uCFiOvlPr/paAI6LmNhQh0SHVjn7U6K', 'admin'),
    ('Ayesha Siddiqua',     'ayesha@student.metrouni.edu.bd', '$2y$12$ibXXdxW32X35GQSg3d1CbepzE.D1WilT3e4D1i5IMw35DG.o2F4i2', 'student'),
    ('Rafiqul Islam',       'rafiq@student.metrouni.edu.bd',  '$2y$12$ibXXdxW32X35GQSg3d1CbepzE.D1WilT3e4D1i5IMw35DG.o2F4i2', 'student')
ON DUPLICATE KEY UPDATE name = VALUES(name);
