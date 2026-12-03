<?php
declare(strict_types=1);

function getDashboardStats(PDO $pdo): array
{
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $pdo->beginTransaction();
    try {
        $row = $pdo->query(
            'SELECT
                (SELECT COUNT(*) FROM students) AS total_students,
                (SELECT COUNT(*) FROM classes) AS total_classes,
                (SELECT COUNT(*) FROM majors) AS total_majors,
                (SELECT COUNT(*) FROM subjects) AS total_subjects,
                (SELECT COUNT(*) FROM grades WHERE score >= 5) AS passed_count,
                (SELECT COUNT(*) FROM grades WHERE score < 5) AS failed_count'
        )->fetch(PDO::FETCH_ASSOC);
        $stats = array_map('intval', $row);

        // Rank students with recorded grades, not individual grade rows.
        $rankingSql = 'SELECT s.student_id, s.full_name, c.class_code,
                              COUNT(g.subject_id) AS grade_count,
                              AVG(g.score) AS average_score
                       FROM students s
                       JOIN classes c ON c.class_id = s.class_id
                       JOIN grades g ON g.student_id = s.student_id
                       GROUP BY s.student_id, s.full_name, c.class_code
                       ORDER BY average_score ';
        $stats['top_students'] = $pdo->query(
            $rankingSql . 'DESC, s.student_id ASC LIMIT 5'
        )->fetchAll(PDO::FETCH_ASSOC);
        $stats['bottom_students'] = $pdo->query(
            $rankingSql . 'ASC, s.student_id ASC LIMIT 5'
        )->fetchAll(PDO::FETCH_ASSOC);
        $pdo->commit();
        return $stats;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}
