<?php
/**
 * Settings and secrets come from a .env file that lives OUTSIDE the web root.
 *
 * The file is looked for, in this order:
 *   1. the path in the GYMTRACK_ENV environment variable
 *   2. next to the site folder      (site in /var/www/gymtrack    -> /var/www/.env)
 *   3. one folder higher than that  (site in C:\xampp\htdocs\gymtrack -> C:\xampp\.env)
 *
 * A file inside the web root is refused, because the web server could hand it out.
 * A real environment variable always wins over the same name in the file.
 *
 * Use:  env('DB_HOST', 'localhost')   env_bool('DEBUG', false)   env_required('DB_USER')
 */

function env_inside_web_root(string $file): bool
{
    $root = $_SERVER['DOCUMENT_ROOT'] ?? '';
    if ($root === '') return false;                      // command line: no web root

    $rootReal = realpath($root);
    $fileReal = realpath($file);
    if ($rootReal === false || $fileReal === false) return false;

    $rootReal = rtrim(str_replace('\\', '/', $rootReal), '/') . '/';
    $fileReal = str_replace('\\', '/', $fileReal);
    return strncasecmp($fileReal, $rootReal, strlen($rootReal)) === 0;
}

function env_parse_file(string $file): array
{
    $values = [];
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;

        [$name, $value] = explode('=', $line, 2);
        $name  = preg_replace('/^export\s+/', '', trim($name));
        $value = trim($value);
        if ($name === '') continue;

        $first = $value[0] ?? '';
        $close = ($first === '"' || $first === "'") ? strpos($value, $first, 1) : false;
        if ($close !== false) {
            $value = substr($value, 1, $close - 1);          // "quoted value", anything after the closing quote is ignored
        } else {
            $value = trim(preg_replace('/\s+#.*$/', '', $value));   // unquoted: drop a trailing " # comment"
        }
        $values[$name] = $value;
    }
    return $values;
}

function env_values(): array
{
    static $values = null;
    if ($values !== null) return $values;
    $values = [];

    $candidates = [];
    $explicit = getenv('GYMTRACK_ENV');
    if ($explicit !== false && $explicit !== '') $candidates[] = $explicit;
    $candidates[] = dirname(__DIR__, 2) . '/.env';
    $candidates[] = dirname(__DIR__, 3) . '/.env';

    foreach ($candidates as $file) {
        if (!is_file($file) || !is_readable($file)) continue;
        if (env_inside_web_root($file)) {
            error_log('GymTrack: refusing to read ' . $file . ' because it is inside the web root. Move it one folder up.');
            continue;
        }
        $values = env_parse_file($file);
        break;
    }
    return $values;
}

// The value, or $default when the setting does not exist
function env(string $name, ?string $default = null): ?string
{
    $real = getenv($name);
    if ($real !== false) return $real;
    $values = env_values();
    return array_key_exists($name, $values) ? $values[$name] : $default;
}

function env_bool(string $name, bool $default = false): bool
{
    $value = env($name);
    if ($value === null || $value === '') return $default;
    return in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true);
}

// A setting that must exist. An empty value is fine (DB_PASS= for a database with no password).
function env_required(string $name): string
{
    $value = env($name);
    if ($value === null) {
        throw new RuntimeException('Missing setting ' . $name . '. Create the .env file outside the web root (see .env.example).');
    }
    return $value;
}