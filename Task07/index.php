<?php

declare(strict_types=1);

require __DIR__ . '/database.php';

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$masters = [];
$works = [];
$selectedMasterId = null;
$errorMessage = null;
$totalPrice = 0.0;

try {
    $pdo = createConnection();
    $masters = fetchMasters($pdo);
    $masterIds = array_map(static fn(array $master): int => (int) $master['id'], $masters);

    $rawMasterId = $_GET['master_id'] ?? '';
    if (is_string($rawMasterId) && $rawMasterId !== '') {
        $candidateId = filter_var($rawMasterId, FILTER_VALIDATE_INT);
        if ($candidateId !== false && in_array($candidateId, $masterIds, true)) {
            $selectedMasterId = $candidateId;
        } else {
            $errorMessage = 'Выбран несуществующий мастер, показаны все услуги.';
        }
    } elseif (!is_string($rawMasterId)) {
        $errorMessage = 'Некорректный параметр запроса, показаны все услуги.';
    }

    $works = fetchCompletedWorks($pdo, $selectedMasterId);
    foreach ($works as $work) {
        $totalPrice += (float) $work['price'];
    }
} catch (PDOException $exception) {
    http_response_code(500);
    $errorMessage = 'Не удалось получить данные из базы данных.';
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Оказанные услуги</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 2rem; color: #222; }
        form { margin-bottom: 1.5rem; }
        select, button { font-size: 1rem; padding: 0.3rem 0.6rem; }
        table { border-collapse: collapse; min-width: 40rem; }
        th, td { border: 1px solid #999; padding: 0.4rem 0.8rem; text-align: left; }
        th { background: #eee; }
        td.number, th.number { text-align: right; }
        .error { color: #b00020; margin-bottom: 1rem; }
        .summary { margin-top: 1rem; font-weight: bold; }
    </style>
</head>
<body>
    <h1>Услуги, оказанные мастерами станции технического обслуживания</h1>

    <form method="get" action="index.php">
        <label for="master_id">Мастер:</label>
        <select name="master_id" id="master_id">
            <option value="">Все мастера</option>
            <?php foreach ($masters as $master): ?>
                <option value="<?= escape((string) $master['id']) ?>"<?= $master['id'] === $selectedMasterId ? ' selected' : '' ?>>
                    <?= escape((string) $master['id']) ?> - <?= escape($master['full_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit">Показать</button>
    </form>

    <?php if ($errorMessage !== null): ?>
        <p class="error"><?= escape($errorMessage) ?></p>
    <?php endif; ?>

    <?php if ($works === []): ?>
        <p>Оказанных услуг не найдено.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th class="number">№ мастера</th>
                    <th>ФИО</th>
                    <th>Дата работы</th>
                    <th>Услуга</th>
                    <th class="number">Стоимость</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($works as $work): ?>
                    <tr>
                        <td class="number"><?= escape((string) $work['master_id']) ?></td>
                        <td><?= escape($work['full_name']) ?></td>
                        <td><?= escape($work['work_date']) ?></td>
                        <td><?= escape($work['service_name']) ?></td>
                        <td class="number"><?= escape(number_format((float) $work['price'], 2, '.', ' ')) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <p class="summary">
            Всего услуг: <?= count($works) ?>, на сумму: <?= escape(number_format($totalPrice, 2, '.', ' ')) ?>
        </p>
    <?php endif; ?>
</body>
</html>
