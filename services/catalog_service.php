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
