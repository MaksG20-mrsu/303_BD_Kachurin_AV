<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$pageTitle = 'График работы мастеров';
$today = date('Y-m-d');
$maxDate = date('Y-m-d', strtotime('+1 year'));
$errors = [];
$fatalError = null;
$masters = [];
$upcomingShifts = [];
$values = ['master_id' => '', 'work_date' => $today, 'start_time' => '09:00', 'end_time' => '18:00'];

try {
    $pdo = createConnection();
    $masters = fetchActiveMasters($pdo);
    $masterIds = array_map(static fn(array $master): int => (int) $master['id'], $masters);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        foreach (array_keys($values) as $field) {
            $values[$field] = postString($field);
        }

        if (!isValidCsrfToken(postString('csrf_token'))) {
            $errors[] = 'Время действия формы истекло. Обновите страницу и повторите ввод.';
        }
        if (!isPositiveIntString($values['master_id']) || !in_array((int) $values['master_id'], $masterIds, true)) {
            $errors[] = 'Выберите мастера из списка.';
        }
        if (!isValidDate($values['work_date'])) {
            $errors[] = 'Укажите корректную дату.';
        } elseif ($values['work_date'] < $today) {
            $errors[] = 'Нельзя задать смену на прошедшую дату.';
        } elseif ($values['work_date'] > $maxDate) {
            $errors[] = 'Смену можно задать не более чем на год вперёд.';
        }

        $timesAreValid = isValidTime($values['start_time']) && isValidTime($values['end_time']);
        if (!$timesAreValid) {
            $errors[] = 'Время начала и окончания указывается в формате ЧЧ:ММ.';
        } elseif (minutesFromTime($values['end_time']) <= minutesFromTime($values['start_time'])) {
            $errors[] = 'Окончание смены должно быть позже начала.';
        }

        if ($errors === []) {
            $masterId = (int) $values['master_id'];
            $start = minutesFromTime($values['start_time']);
            $end = minutesFromTime($values['end_time']);
            foreach (fetchBusyIntervals($pdo, $masterId, $values['work_date']) as $busy) {
                if ($busy['start'] < $start || $busy['end'] > $end) {
                    $errors[] = 'На эту дату у мастера есть записи вне нового времени работы. Сначала измените или отмените их.';
                    break;
                }
            }
        }

        if ($errors === []) {
            try {
                saveShift($pdo, (int) $values['master_id'], $values['work_date'], $values['start_time'], $values['end_time']);
                setFlash('success', 'Смена сохранена: ' . $values['work_date'] . ', ' . $values['start_time'] . '-' . $values['end_time'] . '.');
                redirect('schedule_form.php');
            } catch (PDOException $exception) {
                $errors[] = 'Не удалось сохранить смену. Повторите попытку.';
            }
        }
    }

    $upcomingShifts = fetchUpcomingShifts($pdo, $today, 15);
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

        <form method="post" action="schedule_form.php">
            <input type="hidden" name="csrf_token" value="<?= escape(csrfToken()) ?>">

            <label for="master_id">Мастер</label>
            <select id="master_id" name="master_id" required>
                <option value="">- выберите мастера -</option>
                <?php foreach ($masters as $master): ?>
                    <option value="<?= escape((string) $master['id']) ?>"<?= $values['master_id'] === (string) $master['id'] ? ' selected' : '' ?>><?= escape($master['full_name']) ?></option>
                <?php endforeach; ?>
            </select>

            <label for="work_date">Дата</label>
            <input type="date" id="work_date" name="work_date" required min="<?= escape($today) ?>" max="<?= escape($maxDate) ?>" value="<?= escape($values['work_date']) ?>">

            <label for="start_time">Начало смены</label>
            <input type="time" id="start_time" name="start_time" required value="<?= escape($values['start_time']) ?>">

            <label for="end_time">Окончание смены</label>
            <input type="time" id="end_time" name="end_time" required value="<?= escape($values['end_time']) ?>">
            <span class="hint">Если на эту дату у мастера уже есть смена, она будет заменена.</span>

            <button type="submit">Сохранить смену</button>
        </form>

        <h2>Ближайшие смены</h2>
        <?php if ($upcomingShifts === []): ?>
            <p>Предстоящих смен нет.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr><th>Дата</th><th>Мастер</th><th>Начало</th><th>Окончание</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($upcomingShifts as $shift): ?>
                        <tr>
                            <td><?= escape($shift['work_date']) ?></td>
                            <td><?= escape($shift['full_name']) ?></td>
                            <td><?= escape($shift['start_time']) ?></td>
                            <td><?= escape($shift['end_time']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    <?php endif; ?>
<?php require __DIR__ . '/../src/templates/footer.php'; ?>
