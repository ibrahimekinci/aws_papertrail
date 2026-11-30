<?php

declare(strict_types=1);

/**
 * Reads an environment variable as a trimmed string, returning $default when unset.
 */
function env_str(string $key, string $default = ''): string
{
    $value = getenv($key);
    return $value === false ? $default : trim($value);
}

/**
 * Reads an environment variable as a boolean, falling back to $default if unset or unrecognized.
 */
function env_bool(string $key, bool $default = false): bool
{
    $raw = getenv($key);
    if ($raw === false) {
        return $default;
    }

    $normalized = strtolower(trim($raw));
    if (in_array($normalized, ['true', '1', 'yes', 'on'], true)) {
        return true;
    }
    if (in_array($normalized, ['false', '0', 'no', 'off'], true)) {
        return false;
    }

    return $default;
}

/**
 * Returns database connection settings sourced from environment variables.
 *
 * @return array{host:string, port:int, name:string, user:string, password:string, ssl_ca:string, ssl_verify:bool}
 */
function getDbConfig(): array
{
    $portRaw = env_str('DB_PORT', '3306');
    $port = filter_var($portRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    if ($port === false) {
        $port = 3306;
    }

    $passwordRaw = getenv('DB_PASSWORD');
    $sslCa = env_str('DB_SSL_CA', '');

    return [
        'host' => env_str('DB_HOST', 'localhost'),
        'port' => $port,
        'name' => env_str('DB_NAME', 'papertrail_books'),
        'user' => env_str('DB_USER', 'root'),
        'password' => $passwordRaw === false ? '' : $passwordRaw,
        'ssl_ca' => $sslCa,
        'ssl_verify' => env_bool('DB_SSL_VERIFY', true),
    ];
}

/**
 * Opens a mysqli connection using environment config and optional RDS TLS verification.
 */
function openMysqliConnection(?string $database = null, int $timeoutSeconds = 5, bool $useConfiguredDb = true): mysqli
{
    $cfg = getDbConfig();
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    $mysqli = mysqli_init();
    if ($mysqli === false) {
        throw new RuntimeException('Failed to initialize mysqli.');
    }

    $mysqli->options(MYSQLI_OPT_CONNECT_TIMEOUT, $timeoutSeconds);

    $targetDb = $useConfiguredDb ? ($database ?? $cfg['name']) : null;
    $flags = 0;

    if ($cfg['ssl_ca'] !== '') {
        if (!is_readable($cfg['ssl_ca'])) {
            throw new RuntimeException('Configured DB_SSL_CA file is not readable.');
        }

        $mysqli->ssl_set(null, null, $cfg['ssl_ca'], null, null);
        if ($cfg['ssl_verify']) {
            $mysqli->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, true);
            $flags = MYSQLI_CLIENT_SSL;
        } else {
            $mysqli->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, false);
            $flags = MYSQLI_CLIENT_SSL | MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT;
        }
    }

    $mysqli->real_connect(
        $cfg['host'],
        $cfg['user'],
        $cfg['password'],
        $targetDb,
        $cfg['port'],
        null,
        $flags
    );
    $mysqli->set_charset('utf8mb4');

    return $mysqli;
}
