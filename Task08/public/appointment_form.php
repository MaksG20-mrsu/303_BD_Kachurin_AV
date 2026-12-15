<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

const MAX_BOOKING_DATES = 30;

$pageTitle = 'Предварительная запись к мастеру';
$today = date('Y-m-d');
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$errors = [];
$fatalError = null;

$services = [];
$masters = [];
$dates = [];
$slots = [];
$serviceId = null;
$masterId = null;
$date = null;
$client = ['last_name' => '', 'first_name' => '', 'phone' => '', 'plate' => '', 'model' => '', 'time' => ''];

// Selection steps come from the query string (GET) or from the final form (POST).
$read = static fn(string $key): string => $isPost ? postString($key) : queryString($key);

try {
    $pdo = createConnection();
    $services = fetchServices($pdo);

    // Step 1: service.
    $serviceIds = array_map(static fn(array $service): int => (int) $service['id'], $services);
    if (isPositiveIntString($read('service_id')) && in_array((int) $read('service_id'), $serviceIds, true)) {
        $serviceId = (int) $read('service_id');
    }

    // Step 2: only masters who perform the chosen service.
    if ($serviceId !== null) {
        $masters = fetchMastersByService($pdo, $serviceId);
        $masterIds = array_map(static fn(array $master): int => (int) $master['id'], $masters);
        if (isPositiveIntString($read('master_id')) && in_array((int) $read('master_id'), $masterIds, true)) {
            $masterId = (int) $read('master_id');
        }
    }

    // Step 3: dates when this master works.
    if ($masterId !== null) {
        $dates = fetchWorkingDates($pdo, $masterId, $today, MAX_BOOKING_DATES);
        if (in_array($read('date'), $dates, true)) {
            $date = $read('date');
        }
    }

    // Step 4: free time of the master for this service on this date.
    if ($serviceId !== null && $masterId !== null && $date !== null) {
        $slots = buildFreeSlots($pdo, $masterId, $serviceId, $date);
    }

    if ($isPost) {
        foreach (array_keys($client) as $field) {
            $client[$field] = postString($field);
        }

        if (!isValidCsrfToken(postString('csrf_token'))) {
            $errors[] = 'Время действия формы истекло. Обновите страницу и повторите ввод.';
        }
        if ($serviceId === null || $masterId === null || $date === null) {
            $errors[] = 'Выбор услуги, мастера или даты не подтвердился. Выберите их заново.';
        } elseif (!in_array($client['time'], $slots, true)) {
            $errors[] = 'Выберите время из списка свободного времени.';
        }
        if (!isValidPersonName($client['last_name'])) {
            $errors[] = 'Фамилия обязательна: только буквы, пробел, дефис и апостроф, не длиннее 40 символов.';
        }
        if (!isValidPersonName($client['first_name'])) {
            $errors[] = 'Имя обязательно: только буквы, пробел, дефис и апостроф, не длиннее 40 символов.';
        }

        $phone = normalizePhone($client['phone']);
        if ($phone === null) {
            $errors[] = 'Телефон указан неверно. Пример: +7 900 123-45-67.';
        }

        $plate = normalizePlate($client['plate']);
        if ($plate === null) {
            $errors[] = 'Госномер должен состоять из 6-12 букв и цифр, например А123ВС13.';
        }
        if ($client['model'] === '' || mb_strlen($client['model']) > 50) {
            $errors[] = 'Укажите марку и модель автомобиля (не длиннее 50 символов).';
        }

        if ($errors === [] && $phone !== null && $plate !== null) {
            try {
                createAppointment($pdo, [
                    'service_id' => $serviceId,
                    'master_id' => $masterId,
                    'date' => $date,
                    'time' => $client['time'],
                    'last_name' => $client['last_name'],
                    'first_name' => $client['first_name'],
                    'phone' => $phone,
                    'plate' => $plate,
                    'model' => $client['model'],
                ]);

                $serviceName = '';
                foreach ($services as $service) {
                    if ((int) $service['id'] === $serviceId) {
                        $serviceName = $service['name'];
                    }
                }
                $masterName = '';
                foreach ($masters as $master) {
                    if ((int) $master['id'] === $masterId) {
                        $masterName = $master['full_name'];
                    }
                }
                setFlash('success', 'Вы записаны: ' . $date . ' в ' . $client['time'] . ', услуга «' . $serviceName . '», мастер ' . $masterName . '.');
                redirect('appointment_form.php');
            } catch (DomainException $exception) {
                $errors[] = $exception->getMessage();
                $slots = buildFreeSlots($pdo, $masterId, $serviceId, $date);
            } catch (PDOException $exception) {
                $errors[] = 'Не удалось сохранить запись. Повторите попытку.';
            }
        }
    }
} catch (PDOException $exception) {
    http_response_code(500);
    $fatalError = 'Не удалось выполнить запрос к базе данных.';
}

require __DIR__ . '/../src/templates/header.php';
?>
    <?php if ($fatalError !== null): ?>
        <p class="message message-error"><?= escape($fatalError) ?></p>
    <?php else: ?>
        <?php if ($errors !== []): ?>
            <ul class="errors">
                <?php foreach ($errors as $error): ?>
                    <li><?= escape($error) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <form method="get" action="appointment_form.php">
            <label for="service_id">1. Услуга</label>
            <select id="service_id" name="service_id" onchange="this.form.submit()">
                <option value="">- выберите услугу -</option>
                <?php foreach ($services as $service): ?>
                    <option value="<?= escape((string) $service['id']) ?>"<?= $serviceId === (int) $service['id'] ? ' selected' : '' ?>>
                        <?= escape($service['name']) ?> (<?= escape((string) $service['duration_min']) ?> мин, <?= escape(number_format((float) $service['price'], 0, '.', ' ')) ?> руб.)
                    </option>
                <?php endforeach; ?>
            </select>

            <?php if ($serviceId !== null): ?>
                <label for="master_id">2. Мастер</label>
                <?php if ($masters === []): ?>
                    <p>Сейчас нет мастеров, которые выполняют эту услугу.</p>
                <?php else: ?>
                    <select id="master_id" name="master_id" onchange="this.form.submit()">
                        <option value="">- выберите мастера -</option>
                        <?php foreach ($masters as $master): ?>
                            <option value="<?= escape((string) $master['id']) ?>"<?= $masterId === (int) $master['id'] ? ' selected' : '' ?>><?= escape($master['full_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($masterId !== null): ?>
                <label for="date">3. Дата</label>
                <?php if ($dates === []): ?>
                    <p>У этого мастера пока нет рабочих смен. Добавьте их в разделе «График работы».</p>
                <?php else: ?>
                    <select id="date" name="date" onchange="this.form.submit()">
                        <option value="">- выберите дату -</option>
                        <?php foreach ($dates as $workDate): ?>
                            <option value="<?= escape($workDate) ?>"<?= $date === $workDate ? ' selected' : '' ?>><?= escape($workDate) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            <?php endif; ?>

            <noscript><div><button type="submit">Далее</button></div></noscript>
        </form>

        <?php if ($date !== null): ?>
            <?php if ($slots === []): ?>
                <p class="message message-error">На эту дату свободного времени у мастера нет. Выберите другую дату.</p>
            <?php else: ?>
                <form method="post" action="appointment_form.php">
                    <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">
                    <input type="hidden" name="service_id" value="<?= escape((string) $serviceId) ?>">
                    <input type="hidden" name="master_id" value="<?= escape((string) $masterId) ?>">
                    <input type="hidden" name="date" value="<?= escape($date) ?>">

                    <label for="time">4. Свободное время</label>
                    <select id="time" name="time" required>
                        <option value="">- выберите время -</option>
                        <?php foreach ($slots as $slot): ?>
                            <option value="<?= escape($slot) ?>"<?= $client['time'] === $slot ? ' selected' : '' ?>><?= escape($slot) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <fieldset>
                        <legend>Данные клиента и автомобиля</legend>

                        <label for="last_name">Фамилия</label>
                        <input type="text" id="last_name" name="last_name" maxlength="40" required value="<?= escape($client['last_name']) ?>">

                        <label for="first_name">Имя</label>
                        <input type="text" id="first_name" name="first_name" maxlength="40" required value="<?= escape($client['first_name']) ?>">

                        <label for="phone">Телефон</label>
                        <input type="tel" id="phone" name="phone" required placeholder="+7 900 123-45-67" value="<?= escape($client['phone']) ?>">

                        <label for="plate">Госномер автомобиля</label>
                        <input type="text" id="plate" name="plate" maxlength="15" required placeholder="А123ВС13" value="<?= escape($client['plate']) ?>">

                        <label for="model">Марка и модель</label>
                        <input type="text" id="model" name="model" maxlength="50" required placeholder="Lada Vesta" value="<?= escape($client['model']) ?>">
                    </fieldset>

                    <button type="submit">Записаться</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
<?php require __DIR__ . '/../src/templates/footer.php'; ?>
