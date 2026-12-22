<?php
/**
 * EduCoach — central application bootstrap.
 *
 * Loads environment configuration, configures error handling and sessions,
 * and exposes small helpers used across the app. Include this once at the top
 * of any entry point (db_connection.php already does this for you).
 */

if (defined('EDUCOACH_BOOTSTRAPPED')) {
    return;
}
define('EDUCOACH_BOOTSTRAPPED', true);

// Start output buffering before anything else. This makes header()/redirects
// resilient to stray output (e.g. whitespace after a closing PHP tag in legacy
// includes) on servers where output_buffering is off, which breaks redirects.
if (ob_get_level() === 0) {
    ob_start();
}

define('APP_ROOT', dirname(__DIR__));

/* -------------------------------------------------------------------------
 * Environment variables
 * ---------------------------------------------------------------------- */

/**
 * Load variables from a .env file into the process environment.
 * Real environment variables (set by the host) always take precedence,
 * so the same code runs locally and in production without edits.
 */
function load_env(string $path): void
{
    if (!is_readable($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        if (!str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        // Strip optional surrounding quotes.
        if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'")) {
            $value = substr($value, 1, -1);
        }
        // Don't clobber variables provided by the hosting environment.
        if (getenv($key) === false && !isset($_ENV[$key]) && !isset($_SERVER[$key])) {
            $_ENV[$key] = $value;
            putenv("$key=$value");
        }
    }
}

load_env(APP_ROOT . '/.env');

/**
 * Read an environment variable with an optional default.
 */
function env(string $key, $default = null)
{
    $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
    if ($value === false || $value === null || $value === '') {
        return $default;
    }
    return match (strtolower((string) $value)) {
        'true'  => true,
        'false' => false,
        'null'  => null,
        default => $value,
    };
}

/* -------------------------------------------------------------------------
 * Environment / error handling
 * ---------------------------------------------------------------------- */

// APP_ENV: "production" or "development". Falls back to legacy IS_PRODUCTION.
$appEnv = env('APP_ENV');
if ($appEnv === null) {
    $appEnv = env('IS_PRODUCTION', false) || getenv('RENDER') ? 'production' : 'development';
}
define('APP_ENV', $appEnv);
define('IS_PRODUCTION', APP_ENV === 'production');

error_reporting(E_ALL);
ini_set('log_errors', '1');
// In containers, log to stderr so the platform (Render) captures it; locally, use a file.
ini_set('error_log', IS_PRODUCTION ? 'php://stderr' : APP_ROOT . '/logs/php_errors.log');
// Never leak stack traces / warnings to visitors in production.
ini_set('display_errors', IS_PRODUCTION ? '0' : '1');

date_default_timezone_set(env('APP_TIMEZONE', 'Europe/Dublin'));

/* -------------------------------------------------------------------------
 * Sessions (secure defaults)
 * ---------------------------------------------------------------------- */

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/* -------------------------------------------------------------------------
 * Security headers (safe, broadly-compatible defaults)
 * ---------------------------------------------------------------------- */

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
}

/* -------------------------------------------------------------------------
 * URL / asset helpers
 * ---------------------------------------------------------------------- */

// Base path lets the app live in a sub-directory if ever needed ("" = web root).
define('BASE_PATH', rtrim((string) env('BASE_PATH', ''), '/'));

/** Build an absolute, root-relative URL to an asset (CSS, JS, image). */
function asset(string $path): string
{
    $path = ltrim($path, '/');
    // The version changes with the file, so assets can be cached for a long time.
    $file = APP_ROOT . '/' . $path;
    $version = is_file($file) ? '?v=' . filemtime($file) : '';
    return BASE_PATH . '/' . $path . $version;
}

/* -------------------------------------------------------------------------
 * CSRF protection
 * ---------------------------------------------------------------------- */

/** Return the current CSRF token, creating one if needed. */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Hidden input markup to drop inside a <form>. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES) . '">';
}

/** Validate a submitted token against the session token. */
function verify_csrf(?string $token): bool
{
    return is_string($token)
        && !empty($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

/** Escape a string for safe HTML output. */
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/** Message that is safe to show a visitor. Database and internal errors go to the log only. */
function public_error(Throwable $e): string
{
    if ($e instanceof PDOException || !($e instanceof Exception)) {
        error_log((string) $e);
        return 'Something went wrong. Please try again.';
    }
    return $e->getMessage();
}

/* -------------------------------------------------------------------------
 * POST protection
 * ---------------------------------------------------------------------- */

/** True when a POST came from this site, or carries neither Origin nor Referer. */
function same_origin_post(array $server): bool
{
    $source = $server['HTTP_ORIGIN'] ?? $server['HTTP_REFERER'] ?? '';
    if ($source === '') {
        return true; // SameSite=Lax already keeps the session cookie off cross-site POSTs
    }
    $p = parse_url($source);
    if (empty($p['host'])) {
        return false; // includes the literal "null" origin
    }
    $host = $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    // APP_URL also counts, in case the hosting proxy passes on a different Host header.
    $app = parse_url((string) env('APP_URL', '')) ?: [];
    $app_host = ($app['host'] ?? '') . (isset($app['port']) ? ':' . $app['port'] : '');
    return strcasecmp($host, $server['HTTP_HOST'] ?? '') === 0
        || ($app_host !== '' && strcasecmp($host, $app_host) === 0);
}

/** Only a plain page name on this site, for example "session.php?id=3". */
function local_return_url(?string $url, string $fallback): string
{
    return is_string($url) && preg_match('#\A[a-z0-9_-]+\.php(\?[A-Za-z0-9_=&%.-]*)?\z#', $url) ? $url : $fallback;
}

/** Stop a form post that does not carry this visitor's token. Pass true for endpoints called by fetch. */
function require_csrf(bool $json = false): void
{
    if (verify_csrf($_POST['csrf_token'] ?? null)) {
        return;
    }
    http_response_code(403);
    $message = 'This form has expired or the upload was too large. Go back, reload the page and try again.';
    if ($json) {
        header('Content-Type: application/json');
        exit(json_encode(['success' => false, 'message' => $message]));
    }
    exit($message);
}

/** The sample accounts' password is printed in the repo, so nobody may choose it. */
function is_published_password(string $password): bool
{
    return hash_equals('Password123!', $password);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $refuse = null;
    if (!same_origin_post($_SERVER)) {
        $refuse = 'This request did not come from EduCoach.';
    } elseif (filter_var(env('DEMO_READONLY', false), FILTER_VALIDATE_BOOL)
        && basename($_SERVER['SCRIPT_NAME']) !== 'login.php') {
        $refuse = 'This demo is read only at the moment, so nothing was saved.';
    }
    if ($refuse !== null) {
        http_response_code(403);
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
            || strcasecmp($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '', 'XMLHttpRequest') === 0) {
            header('Content-Type: application/json');
            exit(json_encode(['success' => false, 'message' => $refuse]));
        }
        exit(e($refuse) . ' <a href="' . e(BASE_PATH) . '/pages/home.php">Back to EduCoach</a>');
    }
}

require_once __DIR__ . '/display_functions.php';
