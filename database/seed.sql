
USE student_management;

START TRANSACTION;

-- Majors
INSERT INTO majors (major_id, major_code, major_name)
VALUES
    (1, 'CS', 'Computer Science'),
    (2, 'SE', 'Software Engineering'),
    (3, 'IS', 'Information Systems');

-- Classes
INSERT INTO classes (class_id, class_code, class_name, major_id)
VALUES
    (1, '24CS01', 'Computer Science 01', 1),
    (2, '24CS02', 'Computer Science 02', 1),
    (3, '24SE01', 'Software Engineering 01', 2),
    (4, '24SE02', 'Software Engineering 02', 2),
    (5, '24IS01', 'Information Systems 01', 3),
    (6, '24IS02', 'Information Systems 02', 3);

-- Subjects
INSERT INTO subjects (subject_id, subject_code, subject_name)
VALUES
    (1, 'WEB', 'Web Programming'),
    (2, 'DB', 'Database Systems'),
    (3, 'SE', 'Software Engineering'),
    (4, 'OS', 'Operating Systems'),
    (5, 'ML', 'Machine Learning');

COMMIT;
