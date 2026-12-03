<?php

declare(strict_types=1);

require_once __DIR__ . '/version_service.php';

function listCatalog(PDO $pdo, string $type): array
{
    switch ($type) {
        case 'majors':
            $sql = '
                SELECT major_id, major_code, major_name
                FROM majors
                ORDER BY major_code ASC
            ';
            break;

        case 'classes':
            $sql = '
                SELECT
                    c.class_id,
                    c.class_code,
                    c.class_name,
                    m.major_id,
                    m.major_code,
                    m.major_name
                FROM classes c
                INNER JOIN majors m
                    ON c.major_id = m.major_id
                ORDER BY c.class_code ASC
            ';
            break;

        case 'subjects':
            $sql = '
                SELECT subject_id, subject_code, subject_name
                FROM subjects
                ORDER BY subject_code ASC
            ';
            break;

        default:
            throw new DomainException(
                'Invalid catalog type.',
                422
            );
    }

    $ownsTransaction = !$pdo->inTransaction();

    if ($ownsTransaction) {
        $pdo->exec(
            'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ'
        );

        $pdo->beginTransaction();
    }

    try {
        $version = currentVersion($pdo);

        $statement = $pdo->query($sql);
        $rows = $statement->fetchAll();

        foreach ($rows as &$row) {
            foreach (
                ['major_id', 'class_id', 'subject_id']
                as $key
            ) {
                if (isset($row[$key])) {
                    $row[$key] = (int) $row[$key];
                }
            }
        }

        unset($row);

        if ($ownsTransaction) {
            $pdo->commit();
        }

        return [
            'version' => $version,
            'data' => $rows
        ];
    } catch (Throwable $error) {
        if ($ownsTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $error;
    }
}


function catalogPrefix(string $type): string
{
    return match ($type) {
        'majors' => 'major',
        'classes' => 'class',
        'subjects' => 'subject',
        default => throw new DomainException(
            'Invalid catalog type.',
            422
        )
    };
}

function validateCatalogId(mixed $value): int
{
    if (!is_int($value) && !is_string($value)) {
        throw new DomainException('Invalid ID.', 422);
    }

    $id = filter_var($value, FILTER_VALIDATE_INT, [
        'options' => [
            'min_range' => 1,
            'max_range' => 4294967295
        ]
    ]);

    if ($id === false) {
        throw new DomainException('Invalid ID.', 422);
    }

    return $id;
}

function validateCatalogCode(mixed $value): string
{
    if (!is_string($value)) {
        throw new DomainException('Invalid code.', 422);
    }

    $code = strtoupper(trim($value));

    if (!preg_match('/\A[A-Z0-9_-]{1,20}\z/', $code)) {
        throw new DomainException('Invalid code.', 422);
    }

    return $code;
}

function validateCatalogName(mixed $value, int $max): string
{
    if (!is_string($value)) {
        throw new DomainException('Invalid name.', 422);
    }

    $name = trim($value);

    if (!preg_match('/\A.{1,' . $max . '}\z/us', $name)) {
        throw new DomainException('Invalid name length.', 422);
    }

    return $name;
}

function getCatalogItem(PDO $pdo, string $type, int $id): array
{
    $prefix = catalogPrefix($type);
    $idColumn = $prefix . '_id';

    if ($type === 'classes') {
        $sql = 'SELECT c.class_id, c.class_code, c.class_name,
                       c.major_id, m.major_code, m.major_name
                FROM classes c
                JOIN majors m ON c.major_id = m.major_id
                WHERE c.class_id = ?';
    } else {
        $sql = "SELECT * FROM $type WHERE $idColumn = ?";
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id]);

    $item = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$item) {
        throw new DomainException('Record not found.', 404);
    }

    $item[$idColumn] = (int) $item[$idColumn];

    if (isset($item['major_id'])) {
        $item['major_id'] = (int) $item['major_id'];
    }

    return $item;
}

function saveCatalog(
    PDO $pdo,
    string $type,
    string $action,
    array $input
): array {
    $prefix = catalogPrefix($type);

    if (!in_array($action, ['create', 'update'], true)) {
        throw new DomainException('Invalid action.', 422);
    }

    $idColumn = $prefix . '_id';
    $codeColumn = $prefix . '_code';
    $nameColumn = $prefix . '_name';

    $name = validateCatalogName(
        $input[$nameColumn] ?? null,
        $type === 'subjects' ? 120 : 100
    );

    $majorId = null;

    if ($type === 'classes') {
        $majorId = validateCatalogId(
            $input['major_id'] ?? null
        );
    }

    $pdo->beginTransaction();

    try {
        if ($action === 'create') {
            $code = validateCatalogCode(
                $input[$codeColumn] ?? null
            );

            if ($type === 'classes') {
                $sql = "INSERT INTO $type
                        ($codeColumn, $nameColumn, major_id)
                        VALUES (?, ?, ?)";

                $params = [$code, $name, $majorId];
            } else {
                $sql = "INSERT INTO $type
                        ($codeColumn, $nameColumn)
                        VALUES (?, ?)";

                $params = [$code, $name];
            }

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            $id = (int) $pdo->lastInsertId();

        } else {
            $id = validateCatalogId(
                $input[$idColumn] ?? null
            );

            $stmt = $pdo->prepare(
                "SELECT $codeColumn
                 FROM $type
                 WHERE $idColumn = ?
                 FOR UPDATE"
            );

            $stmt->execute([$id]);

            $oldCode = $stmt->fetchColumn();

            if ($oldCode === false) {
                throw new DomainException(
                    'Record not found.',
                    404
                );
            }

            if (array_key_exists($codeColumn, $input)) {
                $newCode = validateCatalogCode(
                    $input[$codeColumn]
                );

                if ($newCode !== $oldCode) {
                    throw new DomainException(
                        'Code cannot be changed.',
                        422
                    );
                }
            }

            if ($type === 'classes') {
                $sql = "UPDATE $type
                        SET $nameColumn = ?, major_id = ?
                        WHERE $idColumn = ?";

                $params = [$name, $majorId, $id];
            } else {
                $sql = "UPDATE $type
                        SET $nameColumn = ?
                        WHERE $idColumn = ?";

                $params = [$name, $id];
            }

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
        }

        bumpVersion($pdo);

        $item = getCatalogItem($pdo, $type, $id);

        $pdo->commit();

        return $item;

    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($error instanceof PDOException) {
            $driverCode = (int) ($error->errorInfo[1] ?? 0);

            if ($driverCode === 1062) {
                throw new DomainException(
                    'Code already exists.',
                    409
                );
            }

            if ($driverCode === 1452) {
                throw new DomainException(
                    'Referenced record does not exist.',
                    422
                );
            }
        }

        throw $error;
    }
}

function deleteCatalog(
    PDO $pdo,
    string $type,
    int $id
): void {
    $prefix = catalogPrefix($type);
    $idColumn = $prefix . '_id';

    validateCatalogId($id);

    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare(
            "DELETE FROM $type WHERE $idColumn = ?"
        );

        $stmt->execute([$id]);

        if ($stmt->rowCount() !== 1) {
            throw new DomainException(
                'Record not found.',
                404
            );
        }

        bumpVersion($pdo);

        $pdo->commit();

    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($error instanceof PDOException) {
            $driverCode = (int) ($error->errorInfo[1] ?? 0);

            if ($driverCode === 1451) {
                throw new DomainException(
                    'Cannot delete a record that is in use.',
                    409
                );
            }
        }

        throw $error;
    }
}
