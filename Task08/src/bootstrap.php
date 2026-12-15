<?php

declare(strict_types=1);

// Common initialization for all pages: timezone, session, shared functions.
date_default_timezone_set('Europe/Moscow');
session_start();

require __DIR__ . '/database.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/repository.php';
require __DIR__ . '/availability.php';
