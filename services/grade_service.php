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

require_once __DIR__ . '/version_service.php';

function listGrades(PDO $pdo, array $query): array
{
    $search = $query['search'] ?? '';

    if (!is_string($search)) {
        throw new InvalidArgumentException('Invalid search.', 400);
    }

    $search = trim($search);

    if (!preg_match('/\A.{0,120}\z/us', $search)) {
        throw new InvalidArgumentException('Invalid search length.', 400);
    }

    $majorId = gradeQueryInt($query, 'major_id');
    $classId = gradeQueryInt($query, 'class_id');
    $subjectId = gradeQueryInt($query, 'subject_id');

    $page = gradeQueryInt($query, 'page', 1);
    $pageSize = gradeQueryInt($query, 'page_size', 20);

    if (!in_array($pageSize, [10, 20, 50, 100], true)) {
        throw new InvalidArgumentException('Invalid page size.', 400);
    }

    $sort = $query['sort'] ?? 'student_id';
    $order = $query['order'] ?? 'asc';

    $sortColumns = [
        'student_id' => 's.student_id',
        'full_name' => 's.full_name',
        'class_code' => 'c.class_code',
        'major_code' => 'm.major_code',
        'subject_code' => 'sub.subject_code',
        'score' => 'g.score'
    ];

    if (!is_string($sort) || !isset($sortColumns[$sort])) {
        throw new InvalidArgumentException('Invalid sort column.', 400);
    }

    if (!in_array($order, ['asc', 'desc'], true)) {
        throw new InvalidArgumentException('Invalid sort order.', 400);
    }

    $from = '
        FROM grades g
        INNER JOIN students s
            ON g.student_id = s.student_id
        INNER JOIN classes c
            ON s.class_id = c.class_id
        INNER JOIN majors m
            ON c.major_id = m.major_id
        INNER JOIN subjects sub
            ON g.subject_id = sub.subject_id
    ';

    $conditions = [];
    $params = [];

    if ($search !== '') {
        $escaped = strtr($search, [
            '!' => '!!',
            '%' => '!%',
            '_' => '!_'
        ]);

        $conditions[] = "
            (s.student_id LIKE :search_id ESCAPE '!'
            OR s.full_name LIKE :search_name ESCAPE '!')
        ";

        $params['search_id'] = '%' . $escaped . '%';
        $params['search_name'] = '%' . $escaped . '%';
    }

    if ($majorId !== null) {
        $conditions[] = 'm.major_id = :major_id';
        $params['major_id'] = $majorId;
    }

    if ($classId !== null) {
        $conditions[] = 'c.class_id = :class_id';
        $params['class_id'] = $classId;
    }

    if ($subjectId !== null) {
        $conditions[] = 'sub.subject_id = :subject_id';
        $params['subject_id'] = $subjectId;
    }

    $where = $conditions
        ? ' WHERE ' . implode(' AND ', $conditions)
        : '';

    $ownsTransaction = !$pdo->inTransaction();

    if ($ownsTransaction) {
        $pdo->exec(
            'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ'
        );

        $pdo->beginTransaction();
    }

    try {
        $version = currentVersion($pdo);

        $countStatement = $pdo->prepare(
            'SELECT COUNT(*) ' . $from . $where
        );

        $countStatement->execute($params);

        $totalItems = (int) $countStatement->fetchColumn();
        $totalPages = (int) ceil($totalItems / $pageSize);

        $page = min($page, max(1, $totalPages));

        $offset = ($page - 1) * $pageSize;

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
        ' . $from . $where;

        $sql .= ' ORDER BY '
            . $sortColumns[$sort] . ' '
            . strtoupper($order)
            . ', s.student_id ASC, sub.subject_id ASC'
            . ' LIMIT :limit OFFSET :offset';

        $statement = $pdo->prepare($sql);

        foreach ($params as $key => $value) {
            $statement->bindValue(
                ':' . $key,
                $value,
                is_int($value)
                    ? PDO::PARAM_INT
                    : PDO::PARAM_STR
            );
        }

        $statement->bindValue(
            ':limit',
            $pageSize,
            PDO::PARAM_INT
        );

        $statement->bindValue(
            ':offset',
            $offset,
            PDO::PARAM_INT
        );

        $statement->execute();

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

        if ($ownsTransaction) {
            $pdo->commit();
        }

        return [
            'version' => $version,
            'data' => $grades,
            'pagination' => [
                'page' => $page,
                'page_size' => $pageSize,
                'total_items' => $totalItems,
                'total_pages' => $totalPages
            ]
        ];
    } catch (Throwable $error) {
        if ($ownsTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $error;
    }
}

function gradeQueryInt(
    array $query,
    string $key,
    ?int $default = null
): ?int {
    if (!array_key_exists($key, $query)) {
        return $default;
    }

    $value = $query[$key];

    if ($value === '' && $default === null) {
        return null;
    }

    if (!is_int($value) && !is_string($value)) {
        throw new InvalidArgumentException(
            'Invalid ' . $key . '.',
            400
        );
    }

    $number = filter_var(
        $value,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($number === false) {
        throw new InvalidArgumentException(
            'Invalid ' . $key . '.',
            400
        );
    }

    return $number;
}


function validateGradeStudentId(mixed $value): string
{
    if (!is_string($value)) {
        throw new DomainException('Invalid student ID.', 422);
    }

    $value = strtoupper(trim($value));

    if (!preg_match('/\A[A-Z0-9_-]{1,20}\z/', $value)) {
        throw new DomainException('Invalid student ID.', 422);
    }

    return $value;
}

function validateGradeSubjectId(mixed $value): int
{
    if (!is_int($value) && !is_string($value)) {
        throw new DomainException('Invalid subject ID.', 422);
    }

    $id = filter_var($value, FILTER_VALIDATE_INT, [
        'options' => [
            'min_range' => 1,
            'max_range' => 4294967295
        ]
    ]);

    if ($id === false) {
        throw new DomainException('Invalid subject ID.', 422);
    }

    return $id;
}

function validateGradeScore(mixed $value): float
{
    if (
        !is_int($value)
        && !is_float($value)
        && !is_string($value)
    ) {
        throw new DomainException('Invalid score.', 422);
    }

    if (is_string($value)) {
        $value = trim($value);

        if (!preg_match('/\A\d+(?:\.\d{1,2})?\z/', $value)) {
            throw new DomainException('Invalid score.', 422);
        }
    }

    $score = (float) $value;

    if (!is_finite($score) || $score < 0 || $score > 10) {
        throw new DomainException(
            'Score must be between 0 and 10.',
            422
        );
    }

    if (round($score, 2) !== $score) {
        throw new DomainException(
            'Score must have at most two decimal places.',
            422
        );
    }

    return $score;
}


function saveGrade(
    PDO $pdo,
    string $action,
    array $input
): array {
    if (!in_array($action, ['create', 'update'], true)) {
        throw new DomainException('Invalid action.', 422);
    }

    $studentId = validateGradeStudentId(
        $input['student_id'] ?? null
    );

    $subjectId = validateGradeSubjectId(
        $input['subject_id'] ?? null
    );

    $score = validateGradeScore(
        $input['score'] ?? null
    );

    $pdo->beginTransaction();

    try {
        if ($action === 'create') {
            $statement = $pdo->prepare(
                'INSERT INTO grades
                (student_id, subject_id, score)
                VALUES (?, ?, ?)'
            );

            $statement->execute([
                $studentId, $subjectId, $score
            ]);
        } else {
            $statement = $pdo->prepare(
                'SELECT score FROM grades
                 WHERE student_id = ?
                 AND subject_id = ?
                 FOR UPDATE'
            );

            $statement->execute([
                $studentId, $subjectId
            ]);

            if ($statement->fetchColumn() === false) {
                throw new DomainException(
                    'Grade not found.',
                    404
                );
            }

            $statement = $pdo->prepare(
                'UPDATE grades
                 SET score = ?
                 WHERE student_id = ?
                 AND subject_id = ?'
            );

            $statement->execute([
                $score, $studentId, $subjectId
            ]);
        }

        bumpVersion($pdo);

        $savedGrade = null;

        foreach (getStudentGrades($pdo, $studentId) as $grade) {
            if ($grade['subject_id'] === $subjectId) {
                $savedGrade = $grade;
                break;
            }
        }

        if ($savedGrade === null) {
            throw new RuntimeException(
                'Failed to retrieve saved grade.'
            );
        }

        $pdo->commit();

        return $savedGrade;

    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($error instanceof PDOException) {
            $code = (int) ($error->errorInfo[1] ?? 0);

            if ($code === 1062) {
                throw new DomainException(
                    'Grade already exists.',
                    409
                );
            }

            if ($code === 1452) {
                throw new DomainException(
                    'Student or subject does not exist.',
                    422
                );
            }
        }

        throw $error;
    }
}


function deleteGrade(
    PDO $pdo,
    string $studentId,
    int $subjectId
): void {
    $studentId = validateGradeStudentId($studentId);
    $subjectId = validateGradeSubjectId($subjectId);

    $pdo->beginTransaction();

    try {
        $statement = $pdo->prepare(
            'DELETE FROM grades
             WHERE student_id = ?
             AND subject_id = ?'
        );

        $statement->execute([
            $studentId, $subjectId
        ]);

        if ($statement->rowCount() !== 1) {
            throw new DomainException(
                'Grade not found.',
                404
            );
        }

        bumpVersion($pdo);

        $pdo->commit();

    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $error;
    }
}
