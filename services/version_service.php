<?php

declare(strict_types=1);

function currentVersion(PDO $pdo): string
{
    $statement = $pdo->query(
        'SELECT version FROM data_versions WHERE id = 1'
    );

    $version = $statement->fetchColumn();

    if ($version === false) {
        throw new RuntimeException(
            'Data version record not found.'
        );
    }

    return (string) $version;
}

function bumpVersion(PDO $pdo): void
{
    if (!$pdo->inTransaction()) {
        throw new LogicException(
            'Version update requires an active transaction.'
        );
    }

    $statement = $pdo->prepare(
        'UPDATE data_versions
         SET version = version + 1
         WHERE id = 1'
    );

    $statement->execute();

    if ($statement->rowCount() !== 1) {
        throw new RuntimeException(
            'Failed to update data version.'
        );
    }
}

