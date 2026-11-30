<?php

declare(strict_types=1);

function getStudentGrades(
    PDO $pdo,
    string $studentId
): array {
    $sql = '
        SELECT
            s.student_id,
            s.full_name,
            c.class_id,
            c.class_code,
            m.major_id,
            m.major_code,
            sub.subject_id,
            sub.subject_code,
            sub.subject_name,
            g.score
        FROM grades g
        INNER JOIN students s
            ON g.student_id = s.student_id
        INNER JOIN classes c
            ON s.class_id = c.class_id
        INNER JOIN majors m
            ON c.major_id = m.major_id
        INNER JOIN subjects sub
            ON g.subject_id = sub.subject_id
        WHERE g.student_id = :student_id
        ORDER BY sub.subject_id ASC
    ';

    $statement = $pdo->prepare($sql);

    $statement->execute([
        'student_id' => $studentId
    ]);

    $grades = $statement->fetchAll();

    foreach ($grades as &$grade) {
        $grade['class_id'] = (int) $grade['class_id'];
        $grade['major_id'] = (int) $grade['major_id'];
        $grade['subject_id'] = (int) $grade['subject_id'];
        $grade['score'] = (float) $grade['score'];

        $grade['status'] = $grade['score'] >= 5
            ? 'Passed'
            : 'Failed';
    }

    unset($grade);

    return $grades;
}
