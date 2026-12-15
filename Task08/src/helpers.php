<?php

declare(strict_types=1);

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/** Stores a one-time message that is shown on the next page load. */
function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

/** @return array{type: string, message: string}|null */
function pullFlash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return is_array($flash) ? $flash : null;
}

function csrfToken(): string
{
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
    }

    return $_SESSION['csrf_token'];
}

function isValidCsrfToken(string $token): bool
{
    return hash_equals(csrfToken(), $token);
}

/** Reads a trimmed string from $_POST; arrays and missing values become ''. */
function postString(string $key): string
{
    $value = $_POST[$key] ?? '';

    return is_string($value) ? trim($value) : '';
}

/** Reads a trimmed string from $_GET; arrays and missing values become ''. */
function queryString(string $key): string
{
    $value = $_GET[$key] ?? '';

    return is_string($value) ? trim($value) : '';
}

/**
 * Reads a list of positive integers from $_POST (for checkbox groups).
 *
 * @return int[]
 */
function postIntList(string $key): array
{
    $raw = $_POST[$key] ?? [];
    if (!is_array($raw)) {
        return [];
    }

    $result = [];
    foreach ($raw as $item) {
        if (is_string($item) && ctype_digit($item)) {
            $result[] = (int) $item;
        }
    }

    return array_values(array_unique($result));
}

function isPositiveIntString(string $value): bool
{
    return ctype_digit($value) && (int) $value > 0;
}

function isValidDate(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

    return $date !== false && $date->format('Y-m-d') === $value;
}

function isValidTime(string $value): bool
{
    return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1;
}

function minutesFromTime(string $time): int
{
    [$hours, $minutes] = explode(':', $time);

    return (int) $hours * 60 + (int) $minutes;
}

function timeFromMinutes(int $minutes): string
{
    return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
}

function isValidPersonName(string $value): bool
{
    return mb_strlen($value) >= 1
        && mb_strlen($value) <= 40
        && preg_match('/^\p{L}[\p{L}\s\'\-]*$/u', $value) === 1;
}

/** Brings a phone number to the form +7XXXXXXXXXX (or +<digits> for foreign numbers). */
function normalizePhone(string $raw): ?string
{
    $cleaned = preg_replace('/[\s()\-]/u', '', $raw) ?? '';

    if (preg_match('/^(?:\+7|8|7)(\d{10})$/', $cleaned, $matches) === 1) {
        return '+7' . $matches[1];
    }
    if (preg_match('/^\+\d{11,15}$/', $cleaned) === 1) {
        return $cleaned;
    }

    return null;
}

/** Normalizes a car plate: upper case, no spaces. Returns null when the format is wrong. */
function normalizePlate(string $raw): ?string
{
    $plate = mb_strtoupper(preg_replace('/\s+/u', '', $raw) ?? '');

    return preg_match('/^[\p{L}\d]{6,12}$/u', $plate) === 1 ? $plate : null;
}

/** Parses a percentage from 0 to 100 ("35", "35.5" and "35,5" are accepted). */
function parsePercent(string $raw): ?float
{
    $normalized = str_replace(',', '.', $raw);
    if (!is_numeric($normalized)) {
        return null;
    }

    $value = round((float) $normalized, 2);

    return ($value >= 0 && $value <= 100) ? $value : null;
}
