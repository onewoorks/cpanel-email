<?php
declare(strict_types=1);

/** Escape for HTML output. Use on EVERY dynamic value in views. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function fmt_mb(float $mb): string
{
    if ($mb >= 1024) {
        return number_format($mb / 1024, 2) . ' GB';
    }
    return number_format($mb, $mb < 10 ? 1 : 0) . ' MB';
}

function fmt_bytes(int $bytes): string
{
    return fmt_mb($bytes / 1048576);
}

function pct(float $part, float $whole): float
{
    return $whole > 0 ? min(100.0, round($part / $whole * 100, 1)) : 0.0;
}

/** Convert a UTC 'Y-m-d H:i:s' string from SQLite into local display time. */
function fmt_time(?string $utc): string
{
    if (!$utc) {
        return '-';
    }
    $dt = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
    return $dt->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('d/m/Y H:i');
}

/**
 * Generate a strong random password with at least one upper, lower,
 * digit and symbol. Ambiguous characters (0/O, 1/l/I) are excluded.
 */
function generate_password(int $length = 16): string
{
    $sets = [
        'ABCDEFGHJKLMNPQRSTUVWXYZ',
        'abcdefghijkmnpqrstuvwxyz',
        '23456789',
        '!@#%*-_=+?',
    ];
    $all = implode('', $sets);
    $chars = [];
    foreach ($sets as $set) {
        $chars[] = $set[random_int(0, strlen($set) - 1)];
    }
    while (count($chars) < $length) {
        $chars[] = $all[random_int(0, strlen($all) - 1)];
    }
    // Fisher–Yates shuffle with a CSPRNG (str_shuffle is not cryptographically safe).
    for ($i = count($chars) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
    }
    return implode('', $chars);
}

/**
 * Build a password from a pattern. Tokens:
 *   {year}      current year, e.g. 2026
 *   {symbol}    one random symbol from $symbols (each occurrence picked separately)
 *   {digits:N}  N random digits
 * Example: 'PREFIX@{year}{symbol}{digits:5}{symbol}' -> PREFIX@2026#48213!
 */
function generate_formatted_password(string $format, string $symbols = '!@#$%&*?'): string
{
    if ($symbols === '') {
        throw new InvalidArgumentException('password_symbols must not be empty');
    }
    return preg_replace_callback('/\{(year|symbol|digits:(\d{1,2}))\}/', static function (array $m) use ($symbols): string {
        if ($m[1] === 'year') {
            return date('Y');
        }
        if ($m[1] === 'symbol') {
            return $symbols[random_int(0, strlen($symbols) - 1)];
        }
        $out = '';
        for ($i = 0, $n = (int) $m[2]; $i < $n; $i++) {
            $out .= (string) random_int(0, 9);
        }
        return $out;
    }, $format);
}

function client_ip(): string
{
    // Deliberately NOT trusting X-Forwarded-For: it is client-controlled.
    return $_SERVER['REMOTE_ADDR'] ?? 'cli';
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

function redirect(string $route): never
{
    header('Location: ?r=' . rawurlencode($route), true, 303);
    exit;
}

function flash(string $type, string $message, ?string $secret = null): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message, 'secret' => $secret];
}

function take_flashes(): array
{
    $flashes = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $flashes;
}

/** Render a view inside the layout. Variables are extracted into the view scope. */
function render(string $view, array $vars = []): void
{
    $vars['appName'] ??= app_config()['app_name'];
    $vars['user'] ??= null;
    $vars['flashes'] = take_flashes();
    extract($vars, EXTR_SKIP);

    ob_start();
    require APP_DIR . '/views/' . $view . '.php';
    $content = ob_get_clean();

    require APP_DIR . '/views/layout.php';
}
