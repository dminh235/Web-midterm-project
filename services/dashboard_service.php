<?php
declare(strict_types=1);

function getDashboardSummary(PDO $pdo): array
{
    $totalStudents = (int) $pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
    $totalClasses  = (int) $pdo->query('SELECT COUNT(*) FROM classes')->fetchColumn();
    $totalMajors   = (int) $pdo->query('SELECT COUNT(*) FROM majors')->fetchColumn();
    $totalGrades   = (int) $pdo->query('SELECT COUNT(*) FROM grades')->fetchColumn();

    $overallRow = $pdo->query(
        'SELECT
            ROUND(AVG(score), 2) AS avg_gpa,
            ROUND(SUM(CASE WHEN score >= 5.0 THEN 1 ELSE 0 END) * 100.0 / NULLIF(COUNT(*), 0), 1) AS pass_rate
         FROM grades'
    )->fetch() ?: [];

    $distRow = $pdo->query(
        'SELECT
            SUM(CASE WHEN score >= 8.0 THEN 1 ELSE 0 END) AS excellent,
            SUM(CASE WHEN score >= 6.5 AND score < 8.0 THEN 1 ELSE 0 END) AS good,
            SUM(CASE WHEN score >= 5.0 AND score < 6.5 THEN 1 ELSE 0 END) AS average_band,
            SUM(CASE WHEN score < 5.0 THEN 1 ELSE 0 END) AS failed,
            COUNT(*) AS total
         FROM grades'
    )->fetch() ?: [];

    $majorStats = $pdo->query(
        'SELECT
            m.major_id,
            m.major_code,
            m.major_name,
            COUNT(DISTINCT c.class_id) AS class_count,
            COUNT(DISTINCT s.student_id) AS student_count,
            ROUND(AVG(g.score), 2) AS avg_gpa,
            ROUND(SUM(CASE WHEN g.score >= 5.0 THEN 1 ELSE 0 END) * 100.0 / NULLIF(COUNT(g.score), 0), 1) AS pass_rate
         FROM majors m
         LEFT JOIN classes c ON c.major_id = m.major_id
         LEFT JOIN students s ON s.class_id = c.class_id
         LEFT JOIN grades g ON g.student_id = s.student_id
         GROUP BY m.major_id, m.major_code, m.major_name
         ORDER BY m.major_code ASC'
    )->fetchAll();

    foreach ($majorStats as &$major) {
        $major['major_id']      = (int) $major['major_id'];
        $major['class_count']   = (int) $major['class_count'];
        $major['student_count'] = (int) $major['student_count'];
        $major['avg_gpa']       = ($major['avg_gpa'] !== null) ? (float) $major['avg_gpa'] : null;
        $major['pass_rate']     = ($major['pass_rate'] !== null) ? (float) $major['pass_rate'] : null;
    }
    unset($major);

    $topStudents = $pdo->query(
        'SELECT
            s.student_id,
            s.full_name,
            c.class_code,
            m.major_code,
            ROUND(AVG(g.score), 2) AS gpa,
            COUNT(g.subject_id) AS subject_count
         FROM students s
         INNER JOIN classes c ON c.class_id = s.class_id
         INNER JOIN majors m ON m.major_id = c.major_id
         INNER JOIN grades g ON g.student_id = s.student_id
         GROUP BY s.student_id, s.full_name, c.class_code, m.major_code
         ORDER BY gpa DESC, s.student_id ASC
         LIMIT 5'
    )->fetchAll();

    foreach ($topStudents as &$student) {
        $student['gpa']           = ($student['gpa'] !== null) ? (float) $student['gpa'] : null;
        $student['subject_count'] = (int) $student['subject_count'];
    }
    unset($student);

    $recentStudents = $pdo->query(
        'SELECT
            s.student_id,
            s.full_name,
            s.email,
            c.class_code,
            m.major_code,
            s.created_at
         FROM students s
         INNER JOIN classes c ON c.class_id = s.class_id
         INNER JOIN majors m ON m.major_id = c.major_id
         ORDER BY s.created_at DESC, s.student_id DESC
         LIMIT 5'
    )->fetchAll();

    return [
        'kpis' => [
            'total_students' => $totalStudents,
            'total_classes'  => $totalClasses,
            'total_majors'   => $totalMajors,
            'total_grades'   => $totalGrades,
            'avg_gpa'        => isset($overallRow['avg_gpa']) && $overallRow['avg_gpa'] !== null ? (float) $overallRow['avg_gpa'] : null,
            'pass_rate'      => isset($overallRow['pass_rate']) && $overallRow['pass_rate'] !== null ? (float) $overallRow['pass_rate'] : null,
        ],
        'distribution' => [
            'excellent'    => (int) ($distRow['excellent'] ?? 0),
            'good'         => (int) ($distRow['good'] ?? 0),
            'average_band' => (int) ($distRow['average_band'] ?? 0),
            'failed'       => (int) ($distRow['failed'] ?? 0),
            'total'        => (int) ($distRow['total'] ?? 0),
        ],
        'majors'          => $majorStats,
        'top_students'    => $topStudents,
        'recent_students' => $recentStudents,
    ];
}