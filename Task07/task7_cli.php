<?php

declare(strict_types=1);

require __DIR__ . '/database.php';

// Make the Windows console print UTF-8 (Cyrillic and box-drawing characters).
if (PHP_OS_FAMILY === 'Windows') {
    exec('chcp 65001 > NUL');
}

/**
 * Width of the text in console cells (counts characters, not bytes).
 */
function textWidth(string $text): int
{
    return mb_strwidth($text, 'UTF-8');
}

function padCell(string $text, int $width, bool $alignRight = false): string
{
    $padding = str_repeat(' ', max(0, $width - textWidth($text)));

    return $alignRight ? $padding . $text : $text . $padding;
}

/**
 * Builds a table drawn with box-drawing characters.
 *
 * @param string[]               $headers
 * @param array<int, string[]>   $rows
 * @param int[]                  $rightAlignedColumns indexes of columns aligned to the right
 */
function renderTable(array $headers, array $rows, array $rightAlignedColumns = []): string
{
    $widths = array_map('textWidth', $headers);
    foreach ($rows as $row) {
        foreach ($row as $index => $cell) {
            $widths[$index] = max($widths[$index], textWidth($cell));
        }
    }

    $border = static function (string $left, string $middle, string $right) use ($widths): string {
        $segments = array_map(static fn(int $width): string => str_repeat('─', $width + 2), $widths);

        return $left . implode($middle, $segments) . $right . PHP_EOL;
    };

    $line = static function (array $cells, bool $isHeader) use ($widths, $rightAlignedColumns): string {
        $formatted = [];
        foreach ($cells as $index => $cell) {
            $alignRight = !$isHeader && in_array($index, $rightAlignedColumns, true);
            $formatted[] = padCell($cell, $widths[$index], $alignRight);
        }

        return '│ ' . implode(' │ ', $formatted) . ' │' . PHP_EOL;
    };

    $table = $border('┌', '┬', '┐') . $line($headers, true) . $border('├', '┼', '┤');
    foreach ($rows as $row) {
        $table .= $line($row, false);
    }

    return $table . $border('└', '┴', '┘');
}

/**
 * Asks the user for a master number until a valid one is entered.
 * Returns null when the user just presses Enter (all masters).
 *
 * @param array<int, array{id: int, full_name: string}> $masters
 */
function promptMasterId(array $masters): ?int
{
    $validIds = array_map(static fn(array $master): int => (int) $master['id'], $masters);

    while (true) {
        echo 'Введите номер мастера (Enter - показать всех): ';
        $line = fgets(STDIN);

        if ($line === false) {
            return null; // input stream closed: show everything
        }

        $input = trim($line);
        if ($input === '') {
            return null;
        }

        if (ctype_digit($input) && in_array((int) $input, $validIds, true)) {
            return (int) $input;
        }

        echo 'Ошибка: введите номер из списка выше или нажмите Enter.' . PHP_EOL;
    }
}

try {
    $pdo = createConnection();
    $masters = fetchMasters($pdo);

    echo 'Мастера станции технического обслуживания:' . PHP_EOL;
    foreach ($masters as $master) {
        echo '  ' . $master['id'] . ' - ' . $master['full_name'] . PHP_EOL;
    }
    echo PHP_EOL;

    $selectedMasterId = promptMasterId($masters);
    $works = fetchCompletedWorks($pdo, $selectedMasterId);
} catch (PDOException $exception) {
    fwrite(STDERR, 'Ошибка работы с базой данных: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}

echo PHP_EOL;

if ($works === []) {
    echo 'Оказанных услуг не найдено.' . PHP_EOL;
    exit(0);
}

$rows = [];
$totalPrice = 0.0;
foreach ($works as $work) {
    $rows[] = [
        (string) $work['master_id'],
        $work['full_name'],
        $work['work_date'],
        $work['service_name'],
        number_format((float) $work['price'], 2, '.', ' '),
    ];
    $totalPrice += (float) $work['price'];
}

echo renderTable(
    ['№ мастера', 'ФИО', 'Дата работы', 'Услуга', 'Стоимость'],
    $rows,
    [0, 4]
);
echo 'Всего услуг: ' . count($works) . ', на сумму: ' . number_format($totalPrice, 2, '.', ' ') . PHP_EOL;
