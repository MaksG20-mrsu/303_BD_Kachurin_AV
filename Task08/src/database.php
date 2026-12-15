<?php

declare(strict_types=1);

const DATABASE_PATH = __DIR__ . '/../data/service_station.db';

/**
 * Creates a PDO connection to the service station database.
 * Foreign keys are off by default in SQLite, so they are enabled for every connection.
 *
 * @throws PDOException when the database file is missing or cannot be opened
 */
function createConnection(): PDO
{
    if (!is_file(DATABASE_PATH)) {
        throw new PDOException('Database file not found.');
    }

    $pdo = new PDO('sqlite:' . DATABASE_PATH, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 3000');

    return $pdo;
}
