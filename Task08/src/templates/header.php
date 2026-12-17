<?php
/** @var string $pageTitle */
$flash = pullFlash();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= escape($pageTitle) ?> - Станция технического обслуживания</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<header>
    <nav>
        <a href="index.php">Главная</a>
        <a href="employee_form.php">Новый сотрудник</a>
        <a href="schedule_form.php">График работы</a>
        <a href="appointment_form.php">Запись к мастеру</a>
    </nav>
</header>
<main>
    <h1><?= escape($pageTitle) ?></h1>
    <?php if ($flash !== null): ?>
        <p class="message message-<?= escape($flash['type']) ?>"><?= escape($flash['message']) ?></p>
    <?php endif; ?>
