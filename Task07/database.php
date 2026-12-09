<?php

declare(strict_types=1);

const DATABASE_PATH = __DIR__ . '/service_station.db';

/**
 * Creates a PDO connection to the service station SQLite database.
 *
 * @throws PDOException when the database file cannot be opened
 */
function createConnection(): PDO
{
    if (!is_file(DATABASE_PATH)) {
        throw new PDOException('Database file not found: ' . DATABASE_PATH);
    }

    return new PDO('sqlite:' . DATABASE_PATH, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

/**
 * Returns all masters (id and full name) ordered by last name.
 * Dismissed masters are included: their work history stays in the database.
 *
 * @return array<int, array{id: int, full_name: string}>
 */
function fetchMasters(PDO $pdo): array
{
    $statement = $pdo->prepare(
        "SELECT id,
                last_name || ' ' || first_name || COALESCE(' ' || middle_name, '') AS full_name
         FROM employees
         WHERE position = :position
         ORDER BY last_name, first_name"
    );
    $statement->execute(['position' => 'мастер']);

    return $statement->fetchAll();
}

/**
 * Returns completed works sorted by master's last name and work date.
 * When $masterId is given, only that master's works are returned.
 *
 * @return array<int, array{master_id: int, full_name: string, work_date: string, service_name: string, price: float}>
 */
function fetchCompletedWorks(PDO $pdo, ?int $masterId = null): array
{
    $sql = "SELECT e.id AS master_id,
                   e.last_name || ' ' || e.first_name || COALESCE(' ' || e.middle_name, '') AS full_name,
                   w.work_date,
                   s.name AS service_name,
                   w.price
            FROM completed_works w
            JOIN employees e ON e.id = w.employee_id
            JOIN services s ON s.id = w.service_id";

    if ($masterId !== null) {
        $sql .= ' WHERE e.id = :master_id';
    }

    $sql .= ' ORDER BY e.last_name, w.work_date, s.name';

    $statement = $pdo->prepare($sql);
    if ($masterId !== null) {
        $statement->bindValue(':master_id', $masterId, PDO::PARAM_INT);
    }
    $statement->execute();

    return $statement->fetchAll();
}
