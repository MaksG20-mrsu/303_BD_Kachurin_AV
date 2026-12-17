<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$pageTitle = 'Новый сотрудник';
$errors = [];
$fatalError = null;
$services = [];
$employees = [];
$positions = [POSITION_MASTER, POSITION_ADMINISTRATOR];
$values = [
    'last_name' => '',
    'first_name' => '',
    'middle_name' => '',
    'phone' => '',
    'position' => POSITION_MASTER,
    'hire_date' => date('Y-m-d'),
    'revenue_percent' => '0',
    'service_ids' => [],
];

try {
    $pdo = createConnection();
    $services = fetchServices($pdo);
    $validServiceIds = array_map(static fn(array $service): int => (int) $service['id'], $services);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        foreach (['last_name', 'first_name', 'middle_name', 'phone', 'position', 'hire_date', 'revenue_percent'] as $field) {
            $values[$field] = postString($field);
        }
        $values['service_ids'] = postIntList('service_ids');

        if (!isValidCsrfToken(postString('csrf_token'))) {
            $errors[] = 'Время действия формы истекло. Обновите страницу и повторите ввод.';
        }
        if (!isValidPersonName($values['last_name'])) {
            $errors[] = 'Фамилия обязательна: только буквы, пробел, дефис и апостроф, не длиннее 40 символов.';
        }
        if (!isValidPersonName($values['first_name'])) {
            $errors[] = 'Имя обязательно: только буквы, пробел, дефис и апостроф, не длиннее 40 символов.';
        }
        if ($values['middle_name'] !== '' && !isValidPersonName($values['middle_name'])) {
            $errors[] = 'Отчество может содержать только буквы, пробел, дефис и апостроф, не длиннее 40 символов.';
        }

        $phone = normalizePhone($values['phone']);
        if ($phone === null) {
            $errors[] = 'Телефон указан неверно. Пример: +7 900 123-45-67.';
        } elseif (employeePhoneExists($pdo, $phone)) {
            $errors[] = 'Сотрудник с таким телефоном уже есть в базе.';
        }

        if (!in_array($values['position'], $positions, true)) {
            $errors[] = 'Выберите должность из списка.';
        }
        if (!isValidDate($values['hire_date']) || $values['hire_date'] > date('Y-m-d')) {
            $errors[] = 'Дата приёма должна быть корректной датой не позже сегодняшней.';
        }

        $percent = parsePercent($values['revenue_percent']);
        if ($percent === null) {
            $errors[] = 'Процент от выручки должен быть числом от 0 до 100.';
        }

        $isMaster = $values['position'] === POSITION_MASTER;
        if ($isMaster) {
            if ($values['service_ids'] === []) {
                $errors[] = 'Отметьте хотя бы одну услугу, которую выполняет мастер.';
            } elseif (array_diff($values['service_ids'], $validServiceIds) !== []) {
                $errors[] = 'Выбрана несуществующая услуга.';
            }
        }

        if ($errors === [] && $phone !== null && $percent !== null) {
            try {
                createEmployee($pdo, [
                    'last_name' => $values['last_name'],
                    'first_name' => $values['first_name'],
                    'middle_name' => $values['middle_name'] === '' ? null : $values['middle_name'],
                    'phone' => $phone,
                    'position' => $values['position'],
                    'hire_date' => $values['hire_date'],
                    'revenue_percent' => $isMaster ? $percent : 0.0,
                ], $isMaster ? $values['service_ids'] : []);

                setFlash('success', 'Сотрудник «' . $values['last_name'] . ' ' . $values['first_name'] . '» добавлен.');
                redirect('employee_form.php');
            } catch (PDOException $exception) {
                $errors[] = 'Не удалось сохранить сотрудника. Проверьте данные и повторите попытку.';
            }
        }
    }

    $employees = fetchEmployeesWithServices($pdo);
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

        <form method="post" action="employee_form.php">
            <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">

            <label for="last_name">Фамилия</label>
            <input type="text" id="last_name" name="last_name" maxlength="40" required value="<?= escape($values['last_name']) ?>">

            <label for="first_name">Имя</label>
            <input type="text" id="first_name" name="first_name" maxlength="40" required value="<?= escape($values['first_name']) ?>">

            <label for="middle_name">Отчество (необязательно)</label>
            <input type="text" id="middle_name" name="middle_name" maxlength="40" value="<?= escape($values['middle_name']) ?>">

            <label for="phone">Телефон</label>
            <input type="tel" id="phone" name="phone" required placeholder="+7 900 123-45-67" value="<?= escape($values['phone']) ?>">

            <label for="position">Должность</label>
            <select id="position" name="position">
                <?php foreach ($positions as $position): ?>
                    <option value="<?= escape($position) ?>"<?= $values['position'] === $position ? ' selected' : '' ?>><?= escape($position) ?></option>
                <?php endforeach; ?>
            </select>

            <label for="hire_date">Дата приёма на работу</label>
            <input type="date" id="hire_date" name="hire_date" required max="<?= escape(date('Y-m-d')) ?>" value="<?= escape($values['hire_date']) ?>">

            <label for="revenue_percent">Процент от выручки, %</label>
            <input type="text" id="revenue_percent" name="revenue_percent" value="<?= escape($values['revenue_percent']) ?>">
            <span class="hint">Для администратора всегда сохраняется 0.</span>

            <fieldset>
                <legend>Услуги, которые выполняет мастер</legend>
                <?php foreach ($services as $service): ?>
                    <label class="inline">
                        <input type="checkbox" name="service_ids[]" value="<?= escape((string) $service['id']) ?>"<?= in_array((int) $service['id'], $values['service_ids'], true) ? ' checked' : '' ?>>
                        <?= escape($service['name']) ?>
                    </label><br>
                <?php endforeach; ?>
                <span class="hint">Для администратора услуги не сохраняются.</span>
            </fieldset>

            <button type="submit">Добавить сотрудника</button>
        </form>

        <h2>Сотрудники</h2>
        <table>
            <thead>
                <tr><th>ФИО</th><th>Должность</th><th>Телефон</th><th>Статус</th><th>Услуги</th></tr>
            </thead>
            <tbody>
                <?php foreach ($employees as $employee): ?>
                    <tr<?= $employee['dismissal_date'] !== null ? ' class="dismissed"' : '' ?>>
                        <td><?= escape($employee['full_name']) ?></td>
                        <td><?= escape($employee['position']) ?></td>
                        <td><?= escape($employee['phone']) ?></td>
                        <td><?= $employee['dismissal_date'] !== null ? 'уволен ' . escape($employee['dismissal_date']) : 'работает' ?></td>
                        <td><?= escape($employee['services']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
<?php require __DIR__ . '/../src/templates/footer.php'; ?>
