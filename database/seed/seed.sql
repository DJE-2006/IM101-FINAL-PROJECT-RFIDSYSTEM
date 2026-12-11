-- =====================================================================
-- Sample data (at least 10 rows in every main table)
-- Passwords: admins = admin123, instructors = instructor123 (bcrypt)
-- itinstructor (user 11) is the IT demo instructor: handles all 11 subjects
-- =====================================================================
SET time_zone = '+08:00';

INSERT INTO app_user (username, password, role, instructor_name) VALUES
('admin',     '$2y$12$SP2qHNNjN4cps7irFEtLkej25rxlySKhc/FIWAArJA3x.T3BnP.V6', 'admin',      'System Administrator'),
('registrar', '$2y$12$SP2qHNNjN4cps7irFEtLkej25rxlySKhc/FIWAArJA3x.T3BnP.V6', 'admin',      'Registrar Office'),
('mreyes',    '$2y$12$E29WhzKp5Mpp22iGm4d7eumIxoglcLYvRbZNeStnARGDU6ilJCgL.', 'instructor', 'Maria L. Reyes'),
('jsantos',   '$2y$12$E29WhzKp5Mpp22iGm4d7eumIxoglcLYvRbZNeStnARGDU6ilJCgL.', 'instructor', 'Jose P. Santos'),
('agarcia',   '$2y$12$E29WhzKp5Mpp22iGm4d7eumIxoglcLYvRbZNeStnARGDU6ilJCgL.', 'instructor', 'Ana C. Garcia'),
('rcruz',     '$2y$12$E29WhzKp5Mpp22iGm4d7eumIxoglcLYvRbZNeStnARGDU6ilJCgL.', 'instructor', 'Ramon D. Cruz'),
('lmendoza',  '$2y$12$E29WhzKp5Mpp22iGm4d7eumIxoglcLYvRbZNeStnARGDU6ilJCgL.', 'instructor', 'Liza M. Mendoza'),
('fvillanueva','$2y$12$E29WhzKp5Mpp22iGm4d7eumIxoglcLYvRbZNeStnARGDU6ilJCgL.', 'instructor', 'Felix R. Villanueva'),
('cbautista', '$2y$12$E29WhzKp5Mpp22iGm4d7eumIxoglcLYvRbZNeStnARGDU6ilJCgL.', 'instructor', 'Carmela S. Bautista'),
('edelacruz', '$2y$12$E29WhzKp5Mpp22iGm4d7eumIxoglcLYvRbZNeStnARGDU6ilJCgL.', 'instructor', 'Eduardo T. Dela Cruz'),
('itinstructor','$2y$12$E29WhzKp5Mpp22iGm4d7eumIxoglcLYvRbZNeStnARGDU6ilJCgL.', 'instructor', 'IT Instructor');

INSERT INTO student (student_id, student_name, rfid_uid) VALUES
(59842517, 'Dhruv Jae E. Guboc',            'A1B2C3D4'),
(59841389, 'Joshua Ralph D. Tamparong',    'B2C3D4E5'),
(59838395, 'Paulo Gabriel O. Limit',       'C3D4E5F6'),
(59838652, 'Cesar John Loyd E. Cuito',     'D4E5F6A7'),
(59840101, 'Andrea Mae P. Lopez',          'E5F6A7B8'),
(59840102, 'Bryan Kyle S. Navarro',        'F6A7B8C9'),
(59840103, 'Christine Joy A. Ramos',       '0A1B2C3D'),
(59840104, 'Daniel Luis M. Torres',        '1B2C3D4E'),
(59840105, 'Erika Faith D. Aquino',        '2C3D4E5F'),
(59840106, 'Francis Miguel R. Castillo',   '3D4E5F60'),
(59840107, 'Gwyneth Anne L. Flores',       '4E5F6071'),
(59840108, 'Harold James B. Morales',      '5F607182');

-- the 12 sample students form one block, BSIT 2A (at most 45 per section)
INSERT INTO section (section_name, program, year_level) VALUES ('BSIT 2A', 'BSIT', 2);
-- (the section id is looked up first: MariaDB does not let the section-limit
--  trigger lock table section while the same statement reads it)
SET @bsit2a = (SELECT section_id FROM section WHERE section_name = 'BSIT 2A');
UPDATE student SET section_id = @bsit2a;

-- instructor_id = the instructor who handles the subject: the IT demo instructor (user 11)
INSERT INTO schedule (subject_name, day, start_time, end_time, room, instructor_id) VALUES
('CC105 Information Management',          'Monday',    '08:00', '09:30', 'Room 301', 11),
('IM101 Advanced Database Systems',       'Monday',    '10:00', '11:30', 'CL-2',     11),
('IT211 Data Structures and Algorithms',  'Tuesday',   '08:00', '09:30', 'CL-1',     11),
('IT212 Object-Oriented Programming',     'Tuesday',   '13:00', '14:30', 'CL-3',     11),
('NET201 Networking 1',                   'Wednesday', '08:00', '09:30', 'Net Lab',  11),
('WEB201 Web Systems and Technologies',   'Wednesday', '13:00', '14:30', 'CL-2',     11),
('GE105 Purposive Communication',         'Thursday',  '09:00', '10:30', 'Room 204', 11),
('PE3 Physical Education 3',              'Thursday',  '15:00', '17:00', 'Gym',      11),
('IT213 Discrete Mathematics',            'Friday',    '08:00', '09:30', 'Room 305', 11),
('RE103 Christian Morality',              'Friday',    '10:00', '11:30', 'Room 210', 11),
('IT214 Human Computer Interaction',      'Saturday',  '08:00', '11:00', 'CL-4',     11);

-- every student takes schedules 1-10; the first six also take schedule 11
INSERT INTO student_schedule (student_id, schedule_id)
SELECT s.student_id, sch.schedule_id
  FROM student s CROSS JOIN schedule sch
 WHERE sch.schedule_id <= 10;
INSERT INTO student_schedule (student_id, schedule_id)
SELECT student_id, 11 FROM student ORDER BY student_id LIMIT 6;

-- past class sessions (opened, attendance taken, then closed)
INSERT INTO class_session (schedule_id, session_date, instructor_id, status) VALUES
(1,  '2026-11-23', 3,  'open'),
(1,  '2026-11-30', 3,  'open'),
(2,  '2026-11-23', 4,  'open'),
(2,  '2026-11-30', 4,  'open'),
(3,  '2026-11-24', 5,  'open'),
(3,  '2026-12-01', 5,  'open'),
(5,  '2026-12-02', 6,  'open'),
(6,  '2026-12-02', 7,  'open'),
(7,  '2026-12-03', 8,  'open'),
(9,  '2026-12-04', 9,  'open'),
(10, '2026-12-04', 10, 'open');

-- taps: most students tap between 5 min early and 19 min late;
-- trg_attendance_before_insert sets date and Present/Late automatically
INSERT INTO attendance (student_id, session_id, time_in, time_out)
SELECT ss.student_id, cs.session_id,
       ADDTIME(sch.start_time, SEC_TO_TIME((((ss.student_id * 7 + cs.session_id * 3) % 25) - 5) * 60)),
       sch.end_time
  FROM class_session cs
  JOIN schedule sch        ON sch.schedule_id = cs.schedule_id
  JOIN student_schedule ss ON ss.schedule_id = cs.schedule_id
 WHERE (ss.student_id + cs.session_id) % 6 <> 0;

-- everybody else is absent
INSERT INTO attendance (student_id, session_id, time_in)
SELECT ss.student_id, cs.session_id, NULL
  FROM class_session cs
  JOIN student_schedule ss ON ss.schedule_id = cs.schedule_id
 WHERE NOT EXISTS (SELECT 1 FROM attendance a
                    WHERE a.session_id = cs.session_id AND a.student_id = ss.student_id);

UPDATE class_session SET status = 'closed';

INSERT INTO audit_log (table_name, action, details) VALUES
('app_user', 'SEED', 'Initial users loaded'),
('student',  'SEED', 'Initial students loaded'),
('section',  'SEED', 'Section BSIT 2A loaded with the 12 sample students'),
('schedule', 'SEED', 'Initial schedules loaded'),
('class_session', 'SEED', 'Past sessions loaded and closed');
