<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script can only be executed from the command line.\n");
}

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/version_service.php';

$options = getopt('', ['students:', 'reset']);
$rawStudents = $options['students'] ?? null;
$isReset = array_key_exists('reset', $options);

$allowedCounts = [100, 1000, 10000];
if ($rawStudents === null || !ctype_digit((string) $rawStudents) || !in_array((int) $rawStudents, $allowedCounts, true)) {
    fwrite(STDERR, "Usage: php database/generate_data.php --students=100|1000|10000 [--reset]\n");
    exit(1);
}

$targetCount = (int) $rawStudents;

$expectedMajors = [
    1 => 'CS',
    2 => 'SE',
    3 => 'IS',
];

$expectedClasses = [
    1 => '24CS01',
    2 => '24CS02',
    3 => '24SE01',
    4 => '24SE02',
    5 => '24IS01',
    6 => '24IS02',
];

$expectedSubjects = [
    1 => 'WEB',
    2 => 'DB',
    3 => 'SE',
    4 => 'OS',
    5 => 'ML',
];

function verifyCatalog(PDO $pdo, array $expectedMajors, array $expectedClasses, array $expectedSubjects): void
{
    $majors = $pdo->query('SELECT major_id, major_code FROM majors ORDER BY major_id ASC')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($expectedMajors as $id => $code) {
        if (!isset($majors[$id]) || $majors[$id] !== $code) {
            throw new RuntimeException("Catalog verification failed: major_id={$id} must have major_code='{$code}'.");
        }
    }

    $classes = $pdo->query('SELECT class_id, class_code FROM classes ORDER BY class_id ASC')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($expectedClasses as $id => $code) {
        if (!isset($classes[$id]) || $classes[$id] !== $code) {
            throw new RuntimeException("Catalog verification failed: class_id={$id} must have class_code='{$code}'.");
        }
    }

    $subjects = $pdo->query('SELECT subject_id, subject_code FROM subjects ORDER BY subject_id ASC')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($expectedSubjects as $id => $code) {
        if (!isset($subjects[$id]) || $subjects[$id] !== $code) {
            throw new RuntimeException("Catalog verification failed: subject_id={$id} must have subject_code='{$code}'.");
        }
    }
}

function buildDeterministicName(int $index): string
{
    static $lastNames = ['Nguyen', 'Tran', 'Le', 'Pham', 'Hoang', 'Phan', 'Vu', 'Dang', 'Bui', 'Do'];
    static $middleNames = ['Van', 'Thi', 'Minh', 'Quoc', 'Gia', 'Thanh', 'Ngoc', 'Duc', 'Bao', 'Anh', 'Hoang'];
    static $firstNames = [
        'An', 'Binh', 'Chau', 'Dung', 'Giang', 'Hai', 'Hung', 'Khanh', 'Linh', 'Long',
        'Minh', 'Nam', 'Phuc', 'Quan', 'Thao', 'Trang', 'Tuan', 'Vy', 'Yen'
    ];

    $zeroBased = $index - 1;
    $last = $lastNames[$zeroBased % count($lastNames)];
    $middle = $middleNames[$zeroBased % count($middleNames)];
    $first = $firstNames[$zeroBased % count($firstNames)];

    return "{$last} {$middle} {$first}";
}

try {
    $pdo = db();
    verifyCatalog($pdo, $expectedMajors, $expectedClasses, $expectedSubjects);

    $existingStudents = (int) $pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
    if ($existingStudents > 0 && !$isReset) {
        fwrite(STDERR, "Refused: database already contains {$existingStudents} students. Pass --reset to replace existing student and grade records.\n");
        exit(1);
    }

    $pdo->beginTransaction();

    if ($isReset) {
        $pdo->exec('DELETE FROM grades');
        $pdo->exec('DELETE FROM students');
    }

    $batchSize = 500;
    $studentValues = [];
    $studentParams = [];

    for ($i = 1; $i <= $targetCount; $i++) {
        $studentId = sprintf('SV%05d', $i);
        $fullName = buildDeterministicName($i);
        $email = sprintf('sv%05d@example.test', $i);
        $classId = (($i - 1) % 6) + 1;

        $studentValues[] = '(?, ?, ?, ?)';
        $studentParams[] = $studentId;
        $studentParams[] = $fullName;
        $studentParams[] = $email;
        $studentParams[] = $classId;

        if (count($studentValues) === $batchSize || $i === $targetCount) {
            $sql = 'INSERT INTO students (student_id, full_name, email, class_id) VALUES ' . implode(', ', $studentValues);
            $stmt = $pdo->prepare($sql);
            $stmt->execute($studentParams);
            $studentValues = [];
            $studentParams = [];
        }
    }

    $gradeValues = [];
    $gradeParams = [];

    for ($i = 1; $i <= $targetCount; $i++) {
        $studentId = sprintf('SV%05d', $i);
        for ($subjectId = 1; $subjectId <= 3; $subjectId++) {
            $score = (($i * 17 + $subjectId * 13) % 101) / 10;
            $formattedScore = number_format($score, 2, '.', '');

            $gradeValues[] = '(?, ?, ?)';
            $gradeParams[] = $studentId;
            $gradeParams[] = $subjectId;
            $gradeParams[] = $formattedScore;

            if (count($gradeValues) === $batchSize || ($i === $targetCount && $subjectId === 3)) {
                $sql = 'INSERT INTO grades (student_id, subject_id, score) VALUES ' . implode(', ', $gradeValues);
                $stmt = $pdo->prepare($sql);
                $stmt->execute($gradeParams);
                $gradeValues = [];
                $gradeParams = [];
            }
        }
    }

    bumpVersion($pdo);
    $pdo->commit();

    $finalStudents = (int) $pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
    $finalGrades = (int) $pdo->query('SELECT COUNT(*) FROM grades')->fetchColumn();
    $newVersion = currentVersion($pdo);

    fwrite(STDOUT, "Generated {$finalStudents} students and {$finalGrades} grades successfully. Current data version: {$newVersion}\n");
    exit(0);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Error generating data: ' . $e->getMessage() . "\n");
    exit(1);
}