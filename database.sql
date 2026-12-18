CREATE DATABASE IF NOT EXISTS chronosalloc CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE chronosalloc;

CREATE TABLE IF NOT EXISTS rooms (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(30) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    category ENUM('Computer Lab', 'Lecture Hall', 'Seminar Room') NOT NULL,
    capacity INT UNSIGNED NOT NULL,
    status ENUM('Available', 'Moderate', 'High') NOT NULL DEFAULT 'Available'
);

CREATE TABLE IF NOT EXISTS lecturers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nip VARCHAR(30) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    department VARCHAR(100) NOT NULL
);

CREATE TABLE IF NOT EXISTS courses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(30) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    student_count INT UNSIGNED NOT NULL,
    duration_minutes SMALLINT UNSIGNED NOT NULL,
    preferred_category ENUM('Computer Lab', 'Lecture Hall', 'Seminar Room') NOT NULL,
    lecturer_id INT UNSIGNED NOT NULL,
    CONSTRAINT fk_courses_lecturer FOREIGN KEY (lecturer_id) REFERENCES lecturers(id)
);

CREATE TABLE IF NOT EXISTS schedules (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id INT UNSIGNED NOT NULL,
    room_id INT UNSIGNED NOT NULL,
    day_of_week ENUM('Mon', 'Tue', 'Wed', 'Thu', 'Fri') NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    status ENUM('Scheduled', 'Conflict') NOT NULL DEFAULT 'Scheduled',
    CONSTRAINT fk_schedules_course FOREIGN KEY (course_id) REFERENCES courses(id),
    CONSTRAINT fk_schedules_room FOREIGN KEY (room_id) REFERENCES rooms(id),
    INDEX idx_schedule_time (day_of_week, start_time, end_time)
);

CREATE TABLE IF NOT EXISTS allocation_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id INT UNSIGNED NOT NULL,
    priority ENUM('High', 'Normal') NOT NULL DEFAULT 'Normal',
    request_status ENUM('Pending', 'Allocated', 'Rejected') NOT NULL DEFAULT 'Pending',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_requests_course FOREIGN KEY (course_id) REFERENCES courses(id)
);

CREATE TABLE IF NOT EXISTS constraint_rules (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    rule_key VARCHAR(50) NOT NULL UNIQUE,
    label VARCHAR(100) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS conflict_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    schedule_id INT UNSIGNED NOT NULL,
    conflict_type VARCHAR(80) NOT NULL,
    description TEXT NOT NULL,
    resolved TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_conflicts_schedule FOREIGN KEY (schedule_id) REFERENCES schedules(id)
);

INSERT IGNORE INTO rooms (code, name, category, capacity, status) VALUES
('LAB-302', 'Lab 302 (CS)', 'Computer Lab', 45, 'High'),
('LH-A', 'Lecture Hall A', 'Lecture Hall', 120, 'Moderate'),
('MR-03', 'Meeting Room 3', 'Seminar Room', 15, 'Available'),
('LAB-201', 'Lab 201 (Network)', 'Computer Lab', 32, 'Moderate');

INSERT IGNORE INTO lecturers (nip, name, department) VALUES
('198701012020011001', 'Dr. Raka Aditya', 'Computer Science'),
('198802022021021002', 'Nadia Putri, M.Kom.', 'Information Systems'),
('198903032022031003', 'Fajar Hidayat, M.T.', 'Computer Engineering');

INSERT IGNORE INTO courses (code, name, student_count, duration_minutes, preferred_category, lecturer_id) VALUES
('CS-201', 'Data Structures', 42, 120, 'Computer Lab', 1),
('IF-310', 'Software Engineering', 95, 120, 'Lecture Hall', 2),
('CS-402', 'Cloud Computing', 28, 120, 'Computer Lab', 3),
('DS-205', 'Data Analytics', 110, 120, 'Lecture Hall', 1),
('UX-110', 'User Experience', 12, 120, 'Seminar Room', 2),
('CS-220', 'Computer Networks', 30, 120, 'Computer Lab', 3),
('AI-501', 'Applied Artificial Intelligence', 38, 120, 'Computer Lab', 1),
('IS-230', 'Information Systems', 28, 120, 'Lecture Hall', 2),
('CS-415', 'Distributed Systems', 30, 120, 'Computer Lab', 3);

INSERT IGNORE INTO constraint_rules (rule_key, label, is_active) VALUES
('room_cap_match', 'Kesesuaian Kapasitas Ruang', 1),
('travel_time_margin', 'Jeda Perjalanan Dosen', 1),
('no_back_to_back_labs', 'Tanpa Praktikum Berturut-turut', 0);

INSERT IGNORE INTO schedules (course_id, room_id, day_of_week, start_time, end_time, status)
SELECT c.id, r.id, 'Mon', '08:00:00', '10:00:00', 'Scheduled'
FROM courses c JOIN rooms r ON r.code = 'LAB-302' WHERE c.code = 'CS-201';
INSERT IGNORE INTO schedules (course_id, room_id, day_of_week, start_time, end_time, status)
SELECT c.id, r.id, 'Mon', '10:00:00', '12:00:00', 'Scheduled'
FROM courses c JOIN rooms r ON r.code = 'LH-A' WHERE c.code = 'IF-310';
INSERT IGNORE INTO schedules (course_id, room_id, day_of_week, start_time, end_time, status)
SELECT c.id, r.id, 'Tue', '09:00:00', '11:00:00', 'Scheduled'
FROM courses c JOIN rooms r ON r.code = 'LAB-201' WHERE c.code = 'CS-402';
INSERT IGNORE INTO schedules (course_id, room_id, day_of_week, start_time, end_time, status)
SELECT c.id, r.id, 'Wed', '13:00:00', '15:00:00', 'Scheduled'
FROM courses c JOIN rooms r ON r.code = 'LH-A' WHERE c.code = 'DS-205';
INSERT IGNORE INTO schedules (course_id, room_id, day_of_week, start_time, end_time, status)
SELECT c.id, r.id, 'Thu', '10:00:00', '12:00:00', 'Scheduled'
FROM courses c JOIN rooms r ON r.code = 'MR-03' WHERE c.code = 'UX-110';
INSERT IGNORE INTO schedules (course_id, room_id, day_of_week, start_time, end_time, status)
SELECT c.id, r.id, 'Fri', '14:00:00', '16:00:00', 'Scheduled'
FROM courses c JOIN rooms r ON r.code = 'LAB-201' WHERE c.code = 'CS-220';

INSERT INTO allocation_requests (course_id, priority, request_status)
SELECT id, 'High', 'Pending' FROM courses WHERE code = 'AI-501'
AND NOT EXISTS (SELECT 1 FROM allocation_requests ar WHERE ar.course_id = courses.id AND ar.request_status = 'Pending');
INSERT INTO allocation_requests (course_id, priority, request_status)
SELECT id, 'Normal', 'Pending' FROM courses WHERE code = 'IS-230'
AND NOT EXISTS (SELECT 1 FROM allocation_requests ar WHERE ar.course_id = courses.id AND ar.request_status = 'Pending');
INSERT INTO allocation_requests (course_id, priority, request_status)
SELECT id, 'Normal', 'Pending' FROM courses WHERE code = 'CS-415'
AND NOT EXISTS (SELECT 1 FROM allocation_requests ar WHERE ar.course_id = courses.id AND ar.request_status = 'Pending');
