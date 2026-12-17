<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$pageTitle = 'Станция технического обслуживания';
$forms = [
    ['url' => 'employee_form.php', 'title' => 'Новый сотрудник', 'description' => 'Ввод данных мастера и выбор услуг, которые он может выполнять.'],
    ['url' => 'schedule_form.php', 'title' => 'График работы мастеров', 'description' => 'Добавление и изменение рабочих смен мастеров.'],
    ['url' => 'appointment_form.php', 'title' => 'Предварительная запись к мастеру', 'description' => 'Выбор услуги, мастера и свободного времени.'],
];

require __DIR__ . '/../src/templates/header.php';
?>
    <p>Выберите форму:</p>
    <ul>
        <?php foreach ($forms as $form): ?>
            <li>
                <a href="<?= escape($form['url']) ?>"><?= escape($form['title']) ?></a>
                <span class="hint">- <?= escape($form['description']) ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
<?php require __DIR__ . '/../src/templates/footer.php'; ?>
