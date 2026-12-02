<?php
declare(strict_types=1);

const STUDENT_ALLOWED_PAGE_SIZES = [10, 25, 50, 100];

const STUDENT_SORT_COLUMNS = [
    'student_id' => 's.student_id',
    'full_name'  => 's.full_name',
    'email'      => 's.email',
    'class_code' => 'c.class_code',
    'major_code' => 'm.major_code',
    'gpa'        => 'gpa',
    'created_at' => 's.created_at',
];

function getStudentFilterOptions(PDO $pdo): array
{
    $majors = $pdo->query(
        'SELECT major_id, major_code, major_name
         FROM majors
         ORDER BY major_code ASC'
    )->fetchAll();

    $classes = $pdo->query(
        'SELECT c.class_id, c.class_code, c.class_name, c.major_id, m.major_code
         FROM classes c
         INNER JOIN majors m ON m.major_id = c.major_id
         ORDER BY c.class_code ASC'
    )->fetchAll();

    return [
        'majors'  => $majors,
        'classes' => $classes,
    ];
}

function normalizeStudentFilters(array $input): array
{
    $search = trim((string) ($input['search'] ?? ''));
    if (mb_strlen($search) > 100) {
        $search = mb_substr($search, 0, 100);
    }

    $rawMajorId = (string) ($input['major_id'] ?? '');
    $majorId = (ctype_digit($rawMajorId) && (int) $rawMajorId > 0) ? (int) $rawMajorId : null;

    $rawClassId = (string) ($input['class_id'] ?? '');
    $classId = (ctype_digit($rawClassId) && (int) $rawClassId > 0) ? (int) $rawClassId : null;

    $rawSort = (string) ($input['sort'] ?? 'student_id');
    $sort = array_key_exists($rawSort, STUDENT_SORT_COLUMNS) ? $rawSort : 'student_id';

    $rawOrder = strtolower((string) ($input['order'] ?? 'asc'));
    $order = ($rawOrder === 'desc') ? 'desc' : 'asc';

    $rawPage = (string) ($input['page'] ?? '1');
    $page = (ctype_digit($rawPage) && (int) $rawPage >= 1) ? (int) $rawPage : 1;

    $rawPageSize = (string) ($input['page_size'] ?? '10');
    $pageSize = (ctype_digit($rawPageSize) && in_array((int) $rawPageSize, STUDENT_ALLOWED_PAGE_SIZES, true))
        ? (int) $rawPageSize
        : 10;

    return [
        'search'    => $search,
        'major_id'  => $majorId,
        'class_id'  => $classId,
        'sort'      => $sort,
        'order'     => $order,
        'page'      => $page,
        'page_size' => $pageSize,
    ];
}

function escapeLikePattern(string $value): string
{
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
}

function listStudents(PDO $pdo, array $rawFilters = []): array
{
    $filters = normalizeStudentFilters($rawFilters);

    $conditions = [];
    $params = [];

    if ($filters['search'] !== '') {
        $pattern = '%' . escapeLikePattern($filters['search']) . '%';
        $conditions[] = '(s.student_id LIKE ? OR s.full_name LIKE ? OR s.email LIKE ?)';
        $params[] = $pattern;
        $params[] = $pattern;
        $params[] = $pattern;
    }

    if ($filters['major_id'] !== null) {
        $conditions[] = 'c.major_id = ?';
        $params[] = $filters['major_id'];
    }

    if ($filters['class_id'] !== null) {
        $conditions[] = 's.class_id = ?';
        $params[] = $filters['class_id'];
    }

    $whereSql = $conditions ? ('WHERE ' . implode(' AND ', $conditions)) : '';

    $countSql = "SELECT COUNT(*)
                 FROM students s
                 INNER JOIN classes c ON c.class_id = s.class_id
                 INNER JOIN majors m ON m.major_id = c.major_id
                 {$whereSql}";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $totalItems = (int) $countStmt->fetchColumn();

    $pageSize = $filters['page_size'];
    $totalPages = max(1, (int) ceil($totalItems / $pageSize));
    $page = min($filters['page'], $totalPages);
    $filters['page'] = $page;
    $offset = ($page - 1) * $pageSize;

    $sortExpr = STUDENT_SORT_COLUMNS[$filters['sort']];
    $direction = strtoupper($filters['order']);
    $tieBreaker = ($filters['sort'] === 'student_id') ? '' : ', s.student_id ASC';

    $dataSql = "SELECT
                    s.student_id,
                    s.full_name,
                    s.email,
                    s.class_id,
                    s.created_at,
                    s.updated_at,
                    c.class_code,
                    c.class_name,
                    m.major_id,
                    m.major_code,
                    m.major_name,
                    ROUND(AVG(g.score), 2) AS gpa,
                    COUNT(g.subject_id) AS subject_count
                FROM students s
                INNER JOIN classes c ON c.class_id = s.class_id
                INNER JOIN majors m ON m.major_id = c.major_id
                LEFT JOIN grades g ON g.student_id = s.student_id
                {$whereSql}
                GROUP BY
                    s.student_id,
                    s.full_name,
                    s.email,
                    s.class_id,
                    s.created_at,
                    s.updated_at,
                    c.class_code,
                    c.class_name,
                    m.major_id,
                    m.major_code,
                    m.major_name
                ORDER BY {$sortExpr} {$direction}{$tieBreaker}
                LIMIT ? OFFSET ?";

    $stmt = $pdo->prepare($dataSql);
    $paramIndex = 1;
    foreach ($params as $value) {
        if (is_int($value)) {
            $stmt->bindValue($paramIndex++, $value, PDO::PARAM_INT);
        } else {
            $stmt->bindValue($paramIndex++, (string) $value, PDO::PARAM_STR);
        }
    }
    $stmt->bindValue($paramIndex++, $pageSize, PDO::PARAM_INT);
    $stmt->bindValue($paramIndex, $offset, PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        $row['class_id'] = (int) $row['class_id'];
        $row['major_id'] = (int) $row['major_id'];
        $row['subject_count'] = (int) $row['subject_count'];
        $row['gpa'] = ($row['gpa'] !== null) ? (float) $row['gpa'] : null;
    }
    unset($row);

    return [
        'items'      => $rows,
        'pagination' => [
            'page'        => $page,
            'page_size'   => $pageSize,
            'total_items' => $totalItems,
            'total_pages' => $totalPages,
        ],
        'filters'    => $filters,
    ];
}

function findStudentById(PDO $pdo, string $studentId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT
            s.student_id,
            s.full_name,
            s.email,
            s.class_id,
            s.created_at,
            s.updated_at,
            c.class_code,
            c.class_name,
            m.major_id,
            m.major_code,
            m.major_name,
            ROUND(AVG(g.score), 2) AS gpa,
            COUNT(g.subject_id) AS subject_count
         FROM students s
         INNER JOIN classes c ON c.class_id = s.class_id
         INNER JOIN majors m ON m.major_id = c.major_id
         LEFT JOIN grades g ON g.student_id = s.student_id
         WHERE s.student_id = ?
         GROUP BY
            s.student_id,
            s.full_name,
            s.email,
            s.class_id,
            s.created_at,
            s.updated_at,
            c.class_code,
            c.class_name,
            m.major_id,
            m.major_code,
            m.major_name'
    );
    $stmt->execute([strtoupper(trim($studentId))]);
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }

    $row['class_id'] = (int) $row['class_id'];
    $row['major_id'] = (int) $row['major_id'];
    $row['subject_count'] = (int) $row['subject_count'];
    $row['gpa'] = ($row['gpa'] !== null) ? (float) $row['gpa'] : null;

    return $row;
}

function validateStudentPayload(array $input, bool $isCreate = true): array
{
    $errors = [];

    $studentId = strtoupper(trim((string) ($input['student_id'] ?? '')));
    if ($isCreate) {
        if ($studentId === '') {
            $errors['student_id'] = 'Student ID is required.';
        } elseif (!preg_match('/^[A-Z0-9_-]{3,20}$/', $studentId)) {
            $errors['student_id'] = 'Student ID must be 3–20 characters (letters, numbers, _ or -).';
        }
    }

    $fullName = trim((string) ($input['full_name'] ?? ''));
    if ($fullName === '') {
        $errors['full_name'] = 'Full name is required.';
    } elseif (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 100) {
        $errors['full_name'] = 'Full name must be between 2 and 100 characters.';
    }

    $email = strtolower(trim((string) ($input['email'] ?? '')));
    if ($email === '') {
        $errors['email'] = 'Email is required.';
    } elseif (mb_strlen($email) > 100 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    $rawClassId = (string) ($input['class_id'] ?? '');
    $classId = (ctype_digit($rawClassId) && (int) $rawClassId > 0) ? (int) $rawClassId : 0;
    if ($classId <= 0) {
        $errors['class_id'] = 'Please select a valid class.';
    }

    return [
        'valid'  => empty($errors),
        'errors' => $errors,
        'data'   => [
            'student_id' => $studentId,
            'full_name'  => $fullName,
            'email'      => $email,
            'class_id'   => $classId,
        ],
    ];
}

function createStudent(PDO $pdo, array $input): array
{
    $validation = validateStudentPayload($input, true);
    if (!$validation['valid']) {
        throw new InvalidArgumentException(implode(' ', array_values($validation['errors'])));
    }

    $data = $validation['data'];

    $classCheck = $pdo->prepare('SELECT COUNT(*) FROM classes WHERE class_id = ?');
    $classCheck->execute([$data['class_id']]);
    if ((int) $classCheck->fetchColumn() === 0) {
        throw new InvalidArgumentException('Selected class does not exist.');
    }

    $idCheck = $pdo->prepare('SELECT COUNT(*) FROM students WHERE student_id = ?');
    $idCheck->execute([$data['student_id']]);
    if ((int) $idCheck->fetchColumn() > 0) {
        throw new InvalidArgumentException("Student ID '{$data['student_id']}' already exists.");
    }

    $emailCheck = $pdo->prepare('SELECT COUNT(*) FROM students WHERE email = ?');
    $emailCheck->execute([$data['email']]);
    if ((int) $emailCheck->fetchColumn() > 0) {
        throw new InvalidArgumentException("Email '{$data['email']}' is already assigned to another student.");
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO students (student_id, full_name, email, class_id)
             VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([
            $data['student_id'],
            $data['full_name'],
            $data['email'],
            $data['class_id'],
        ]);

        bumpVersion($pdo);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $created = findStudentById($pdo, $data['student_id']);
    if ($created === null) {
        throw new RuntimeException('Failed to load newly created student.');
    }

    return $created;
}

function updateStudent(PDO $pdo, string $studentId, array $input): array
{
    $normalizedId = strtoupper(trim($studentId));
    if ($normalizedId === '') {
        throw new InvalidArgumentException('Student ID is required.');
    }

    $existing = findStudentById($pdo, $normalizedId);
    if ($existing === null) {
        throw new RuntimeException("Student '{$normalizedId}' was not found.");
    }

    $validation = validateStudentPayload($input, false);
    if (!$validation['valid']) {
        throw new InvalidArgumentException(implode(' ', array_values($validation['errors'])));
    }

    $data = $validation['data'];

    $classCheck = $pdo->prepare('SELECT COUNT(*) FROM classes WHERE class_id = ?');
    $classCheck->execute([$data['class_id']]);
    if ((int) $classCheck->fetchColumn() === 0) {
        throw new InvalidArgumentException('Selected class does not exist.');
    }

    $emailCheck = $pdo->prepare('SELECT COUNT(*) FROM students WHERE email = ? AND student_id <> ?');
    $emailCheck->execute([$data['email'], $normalizedId]);
    if ((int) $emailCheck->fetchColumn() > 0) {
        throw new InvalidArgumentException("Email '{$data['email']}' is already assigned to another student.");
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'UPDATE students
             SET full_name = ?, email = ?, class_id = ?
             WHERE student_id = ?'
        );
        $stmt->execute([
            $data['full_name'],
            $data['email'],
            $data['class_id'],
            $normalizedId,
        ]);

        bumpVersion($pdo);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $updated = findStudentById($pdo, $normalizedId);
    if ($updated === null) {
        throw new RuntimeException('Failed to load updated student.');
    }

    return $updated;
}

function deleteStudent(PDO $pdo, string $studentId): bool
{
    $normalizedId = strtoupper(trim($studentId));
    if ($normalizedId === '') {
        throw new InvalidArgumentException('Student ID is required.');
    }

    $existing = findStudentById($pdo, $normalizedId);
    if ($existing === null) {
        throw new RuntimeException("Student '{$normalizedId}' was not found.");
    }

    $pdo->beginTransaction();
    try {
        $delGrades = $pdo->prepare('DELETE FROM grades WHERE student_id = ?');
        $delGrades->execute([$normalizedId]);

        $delStudent = $pdo->prepare('DELETE FROM students WHERE student_id = ?');
        $delStudent->execute([$normalizedId]);

        bumpVersion($pdo);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return true;
}