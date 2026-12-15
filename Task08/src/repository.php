<?php

declare(strict_types=1);

const POSITION_MASTER = 'мастер';
const POSITION_ADMINISTRATOR = 'администратор';
const STATUS_PLANNED = 'запланирована';

const FULL_NAME_SQL = "e.last_name || ' ' || e.first_name || COALESCE(' ' || e.middle_name, '')";

/** @return array<int, array{id: int, name: string, duration_min: int, price: float}> */
function fetchServices(PDO $pdo): array
{
    $statement = $pdo->prepare('SELECT id, name, duration_min, price FROM services ORDER BY name');
    $statement->execute();

    return $statement->fetchAll();
}

/** @return array{id: int, name: string, duration_min: int, price: float}|null */
function fetchService(PDO $pdo, int $serviceId): ?array
{
    $statement = $pdo->prepare('SELECT id, name, duration_min, price FROM services WHERE id = :id');
    $statement->execute(['id' => $serviceId]);
    $service = $statement->fetch();

    return $service === false ? null : $service;
}

/**
 * Masters who are currently working (not dismissed).
 *
 * @return array<int, array{id: int, full_name: string}>
 */
function fetchActiveMasters(PDO $pdo): array
{
    $statement = $pdo->prepare(
        'SELECT e.id, ' . FULL_NAME_SQL . ' AS full_name
         FROM employees e
         WHERE e.position = :position AND e.dismissal_date IS NULL
         ORDER BY e.last_name, e.first_name'
    );
    $statement->execute(['position' => POSITION_MASTER]);

    return $statement->fetchAll();
}

/**
 * Working masters who perform the given service.
 *
 * @return array<int, array{id: int, full_name: string}>
 */
function fetchMastersByService(PDO $pdo, int $serviceId): array
{
    $statement = $pdo->prepare(
        'SELECT e.id, ' . FULL_NAME_SQL . ' AS full_name
         FROM employees e
         JOIN master_services ms ON ms.employee_id = e.id
         WHERE ms.service_id = :service_id
           AND e.position = :position
           AND e.dismissal_date IS NULL
         ORDER BY e.last_name, e.first_name'
    );
    $statement->execute(['service_id' => $serviceId, 'position' => POSITION_MASTER]);

    return $statement->fetchAll();
}

/**
 * All employees with the list of services they can perform.
 *
 * @return array<int, array{id: int, full_name: string, position: string, phone: string, dismissal_date: ?string, services: string}>
 */
function fetchEmployeesWithServices(PDO $pdo): array
{
    $statement = $pdo->prepare(
        'SELECT e.id, ' . FULL_NAME_SQL . " AS full_name, e.position, e.phone, e.dismissal_date,
                COALESCE(GROUP_CONCAT(s.name, ', '), '') AS services
         FROM employees e
         LEFT JOIN master_services ms ON ms.employee_id = e.id
         LEFT JOIN services s ON s.id = ms.service_id
         GROUP BY e.id
         ORDER BY e.last_name, e.first_name"
    );
    $statement->execute();

    return $statement->fetchAll();
}

function employeePhoneExists(PDO $pdo, string $phone): bool
{
    $statement = $pdo->prepare('SELECT 1 FROM employees WHERE phone = :phone');
    $statement->execute(['phone' => $phone]);

    return $statement->fetchColumn() !== false;
}

/**
 * Saves an employee together with the services he can perform in one transaction.
 *
 * @param array{last_name: string, first_name: string, middle_name: ?string, phone: string, position: string, hire_date: string, revenue_percent: float} $employee
 * @param int[] $serviceIds
 */
function createEmployee(PDO $pdo, array $employee, array $serviceIds): int
{
    $pdo->beginTransaction();
    try {
        $insertEmployee = $pdo->prepare(
            'INSERT INTO employees (last_name, first_name, middle_name, phone, position, hire_date, revenue_percent)
             VALUES (:last_name, :first_name, :middle_name, :phone, :position, :hire_date, :revenue_percent)'
        );
        $insertEmployee->execute($employee);
        $employeeId = (int) $pdo->lastInsertId();

        $insertLink = $pdo->prepare(
            'INSERT INTO master_services (employee_id, service_id) VALUES (:employee_id, :service_id)'
        );
        foreach ($serviceIds as $serviceId) {
            $insertLink->execute(['employee_id' => $employeeId, 'service_id' => $serviceId]);
        }

        $pdo->commit();

        return $employeeId;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

/** @return array{start_time: string, end_time: string}|null */
function fetchShift(PDO $pdo, int $employeeId, string $date): ?array
{
    $statement = $pdo->prepare(
        'SELECT start_time, end_time FROM work_shifts WHERE employee_id = :employee_id AND work_date = :work_date'
    );
    $statement->execute(['employee_id' => $employeeId, 'work_date' => $date]);
    $shift = $statement->fetch();

    return $shift === false ? null : $shift;
}

/** Adds a shift or updates it when the master already works on this date. */
function saveShift(PDO $pdo, int $employeeId, string $date, string $startTime, string $endTime): void
{
    $statement = $pdo->prepare(
        'INSERT INTO work_shifts (employee_id, work_date, start_time, end_time)
         VALUES (:employee_id, :work_date, :start_time, :end_time)
         ON CONFLICT (employee_id, work_date)
         DO UPDATE SET start_time = excluded.start_time, end_time = excluded.end_time'
    );
    $statement->execute([
        'employee_id' => $employeeId,
        'work_date' => $date,
        'start_time' => $startTime,
        'end_time' => $endTime,
    ]);
}

/** @return array<int, array{full_name: string, work_date: string, start_time: string, end_time: string}> */
function fetchUpcomingShifts(PDO $pdo, string $today, int $limit): array
{
    $statement = $pdo->prepare(
        'SELECT ' . FULL_NAME_SQL . ' AS full_name, w.work_date, w.start_time, w.end_time
         FROM work_shifts w
         JOIN employees e ON e.id = w.employee_id
         WHERE w.work_date >= :today AND e.dismissal_date IS NULL
         ORDER BY w.work_date, e.last_name
         LIMIT :limit'
    );
    $statement->bindValue(':today', $today);
    $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
    $statement->execute();

    return $statement->fetchAll();
}

/** @return string[] dates (Y-m-d) on which the master works, starting from $today */
function fetchWorkingDates(PDO $pdo, int $employeeId, string $today, int $limit): array
{
    $statement = $pdo->prepare(
        'SELECT work_date FROM work_shifts
         WHERE employee_id = :employee_id AND work_date >= :today
         ORDER BY work_date
         LIMIT :limit'
    );
    $statement->bindValue(':employee_id', $employeeId, PDO::PARAM_INT);
    $statement->bindValue(':today', $today);
    $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
    $statement->execute();

    return $statement->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Time intervals (in minutes from midnight) occupied by planned appointments of the master.
 *
 * @return array<int, array{start: int, end: int}>
 */
function fetchBusyIntervals(PDO $pdo, int $employeeId, string $date): array
{
    $statement = $pdo->prepare(
        'SELECT a.start_at, COALESCE(SUM(s.duration_min), 30) AS duration
         FROM appointments a
         LEFT JOIN appointment_services x ON x.appointment_id = a.id
         LEFT JOIN services s ON s.id = x.service_id
         WHERE a.employee_id = :employee_id
           AND a.status = :status
           AND substr(a.start_at, 1, 10) = :work_date
         GROUP BY a.id'
    );
    $statement->execute(['employee_id' => $employeeId, 'status' => STATUS_PLANNED, 'work_date' => $date]);

    $intervals = [];
    foreach ($statement->fetchAll() as $row) {
        $start = minutesFromTime(substr((string) $row['start_at'], 11, 5));
        $intervals[] = ['start' => $start, 'end' => $start + (int) $row['duration']];
    }

    return $intervals;
}

/**
 * Creates an appointment for the chosen service. The client and the car are created
 * when they do not exist yet. Everything runs in one transaction and the chosen time
 * is checked again inside it, so two people cannot book the same slot.
 *
 * @param array{service_id: int, master_id: int, date: string, time: string, last_name: string, first_name: string, phone: string, plate: string, model: string} $data
 * @throws DomainException when the booking is not possible (the message is safe to show)
 */
function createAppointment(PDO $pdo, array $data): int
{
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        if (!in_array($data['time'], buildFreeSlots($pdo, $data['master_id'], $data['service_id'], $data['date']), true)) {
            throw new DomainException('Выбранное время уже занято. Выберите другое.');
        }

        $findClient = $pdo->prepare('SELECT id FROM clients WHERE phone = :phone');
        $findClient->execute(['phone' => $data['phone']]);
        $clientId = $findClient->fetchColumn();
        if ($clientId === false) {
            $insertClient = $pdo->prepare(
                'INSERT INTO clients (last_name, first_name, phone) VALUES (:last_name, :first_name, :phone)'
            );
            $insertClient->execute([
                'last_name' => $data['last_name'],
                'first_name' => $data['first_name'],
                'phone' => $data['phone'],
            ]);
            $clientId = (int) $pdo->lastInsertId();
        }
        $clientId = (int) $clientId;

        $findCar = $pdo->prepare('SELECT id, client_id FROM cars WHERE plate = :plate');
        $findCar->execute(['plate' => $data['plate']]);
        $car = $findCar->fetch();
        if ($car === false) {
            $insertCar = $pdo->prepare(
                'INSERT INTO cars (client_id, plate, model) VALUES (:client_id, :plate, :model)'
            );
            $insertCar->execute(['client_id' => $clientId, 'plate' => $data['plate'], 'model' => $data['model']]);
            $carId = (int) $pdo->lastInsertId();
        } elseif ((int) $car['client_id'] !== $clientId) {
            throw new DomainException('Автомобиль с таким номером уже зарегистрирован на другого клиента.');
        } else {
            $carId = (int) $car['id'];
        }

        $service = fetchService($pdo, $data['service_id']);
        if ($service === null) {
            throw new DomainException('Услуга не найдена.');
        }

        $insertAppointment = $pdo->prepare(
            'INSERT INTO appointments (employee_id, car_id, start_at) VALUES (:employee_id, :car_id, :start_at)'
        );
        $insertAppointment->execute([
            'employee_id' => $data['master_id'],
            'car_id' => $carId,
            'start_at' => $data['date'] . ' ' . $data['time'],
        ]);
        $appointmentId = (int) $pdo->lastInsertId();

        $insertService = $pdo->prepare(
            'INSERT INTO appointment_services (appointment_id, service_id, price)
             VALUES (:appointment_id, :service_id, :price)'
        );
        $insertService->execute([
            'appointment_id' => $appointmentId,
            'service_id' => $data['service_id'],
            'price' => $service['price'],
        ]);

        $pdo->exec('COMMIT');

        return $appointmentId;
    } catch (Throwable $exception) {
        $pdo->exec('ROLLBACK');
        throw $exception;
    }
}
