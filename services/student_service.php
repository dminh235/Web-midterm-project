<?php
declare(strict_types=1);

require_once __DIR__ . '/version_service.php';

const STUDENT_ALLOWED_PAGE_SIZES = [10, 20, 50, 100];

const STUDENT_SORT_COLUMNS = [
    'student_id' => 's.student_id',
    'full_name'  => 's.full_name',
    'class_code' => 'c.class_code',
    'major_code' => 'm.major_code',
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

function studentQueryInt(array $input, string $key, ?int $default = null): ?int
{
    $value = $input[$key] ?? $default;
    if ($default === null && ($value === null || $value === '')) return null;
    if ((!is_int($value) && !is_string($value)) ||
        ($number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) === false) {
        throw new InvalidArgumentException('Invalid ' . $key, 400);
    }
    return $number;
}

function normalizeStudentFilters(array $input): array
{
    $search = $input['search'] ?? '';
    if (!is_string($search) || !preg_match('/\A.{0,120}\z/us', trim($search))) {
        throw new InvalidArgumentException('Invalid search.', 400);
    }
    $sort = $input['sort'] ?? 'student_id';
    $order = $input['order'] ?? 'asc';
    $size = studentQueryInt($input, 'page_size', 20);
    if (!is_string($sort) || !isset(STUDENT_SORT_COLUMNS[$sort]) ||
        !in_array($order, ['asc', 'desc'], true) ||
        !in_array($size, STUDENT_ALLOWED_PAGE_SIZES, true)) {
        throw new InvalidArgumentException('Invalid sort, order or page size.', 400);
    }
    return [
        'search' => trim($search),
        'major_id' => studentQueryInt($input, 'major_id'),
        'class_id' => studentQueryInt($input, 'class_id'),
        'sort' => $sort, 'order' => $order,
        'page' => studentQueryInt($input, 'page', 1), 'page_size' => $size,
    ];
}

// Version, rows, count and optional options share a repeatable-read snapshot.
function studentSnapshot(PDO $pdo, callable $read): mixed
{
    $owns = !$pdo->inTransaction();
    if ($owns) {
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdo->beginTransaction();
    }
    try {
        $result = $read();
        if ($owns) $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($owns && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function listStudents(PDO $pdo, array $rawFilters = []): array
{
    return studentSnapshot($pdo, function () use ($pdo, $rawFilters) {
        $version = currentVersion($pdo);
        $result = queryStudentRows($pdo, $rawFilters);
        $result['version'] = $version;
        if (($rawFilters['include_options'] ?? '') === '1') {
            $result['options'] = getStudentFilterOptions($pdo);
        }
        return $result;
    });
}

function queryStudentRows(PDO $pdo, array $rawFilters = []): array
{
    $filters = normalizeStudentFilters($rawFilters);

    $conditions = [];
    $params = [];

    if ($filters['search'] !== '') {
        $pattern = '%' . strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $conditions[] = "(s.student_id LIKE ? ESCAPE '!' OR s.full_name LIKE ? ESCAPE '!')";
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
    $totalPages = (int) ceil($totalItems / $pageSize);
    $page = min($filters['page'], max(1, $totalPages));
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
                    m.major_name
                FROM students s
                INNER JOIN classes c ON c.class_id = s.class_id
                INNER JOIN majors m ON m.major_id = c.major_id
                {$whereSql}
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
    }
    unset($row);

    return [
        'data'       => $rows,
        'pagination' => [
            'page'        => $page,
            'page_size'   => $pageSize,
            'total_items' => $totalItems,
            'total_pages' => $totalPages,
        ],
        'filters'    => $filters,
    ];
}

function getStudent(PDO $pdo, string $studentId): ?array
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
            m.major_name
         FROM students s
         INNER JOIN classes c ON c.class_id = s.class_id
         INNER JOIN majors m ON m.major_id = c.major_id
         WHERE s.student_id = ?'
    );
    $stmt->execute([strtoupper(trim($studentId))]);
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }

    $row['class_id'] = (int) $row['class_id'];
    $row['major_id'] = (int) $row['major_id'];

    return $row;
}

function studentId(mixed $value): string
{
    if (!is_string($value) || !preg_match('/\A[A-Z0-9_-]{1,20}\z/', strtoupper(trim($value)))) {
        throw new DomainException('Invalid student ID.', 422);
    }
    return strtoupper(trim($value));
}

function studentWriteError(Throwable $error): never
{
    if ($error instanceof PDOException) {
        $driverCode = (int) ($error->errorInfo[1] ?? 0);
        if ($driverCode === 1062) throw new DomainException('Student ID or email already exists.', 409);
        if ($driverCode === 1452) throw new DomainException('Selected class does not exist.', 422);
    }
    throw $error;
}

function saveStudent(PDO $pdo, string $action, array $input): array
{
    if (!in_array($action, ['create', 'update'], true)) throw new DomainException('Invalid action.', 422);
    $id = studentId($input['student_id'] ?? null);
    $name = $input['full_name'] ?? null;
    $email = $input['email'] ?? null;
    $rawClass = $input['class_id'] ?? null;
    if (!is_string($name) || !preg_match('/\A.{1,120}\z/us', trim($name))) {
        throw new DomainException('Full name must contain 1–120 characters.', 422);
    }
    if (!is_string($email) || strlen(trim($email)) > 150 || !filter_var(trim($email), FILTER_VALIDATE_EMAIL)) {
        throw new DomainException('Invalid email.', 422);
    }
    if ((!is_int($rawClass) && !is_string($rawClass)) ||
        ($classId = filter_var($rawClass, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295]])) === false) {
        throw new DomainException('Invalid class.', 422);
    }
    $name = trim($name);
    $email = strtolower(trim($email));
    $pdo->beginTransaction();
    try {
        if ($action === 'create') {
            $stmt = $pdo->prepare('INSERT INTO students (student_id, full_name, email, class_id) VALUES (?, ?, ?, ?)');
            $stmt->execute([$id, $name, $email, $classId]);
        } else {
            $lock = $pdo->prepare('SELECT student_id FROM students WHERE student_id = ? FOR UPDATE');
            $lock->execute([$id]);
            if ($lock->fetchColumn() === false) throw new DomainException('Student not found.', 404);
            $stmt = $pdo->prepare('UPDATE students SET full_name = ?, email = ?, class_id = ? WHERE student_id = ?');
            $stmt->execute([$name, $email, $classId, $id]);
        }
        bumpVersion($pdo);
        $saved = getStudent($pdo, $id);
        if ($saved === null) throw new RuntimeException('Saved student not found.');
        $pdo->commit();
        return $saved;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        studentWriteError($error);
    }
}

function deleteStudent(PDO $pdo, string $studentId): void
{
    $id = studentId($studentId);
    $pdo->beginTransaction();
    try {
        // Foreign key ON DELETE CASCADE removes associated grade rows.
        $stmt = $pdo->prepare('DELETE FROM students WHERE student_id = ?');
        $stmt->execute([$id]);
        if ($stmt->rowCount() !== 1) throw new DomainException('Student not found.', 404);
        bumpVersion($pdo);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        studentWriteError($error);
    }
}
