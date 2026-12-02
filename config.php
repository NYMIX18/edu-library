<?php
declare(strict_types=1);

$localConfigPath = __DIR__ . '/config.local.php';
$localConfig = is_file($localConfigPath) ? require $localConfigPath : [];
if (!is_array($localConfig)) {
    throw new RuntimeException('config.local.php must return an array.');
}

function app_setting(string $name, string $default = ''): string
{
    global $localConfig;
    $value = getenv($name);
    if ($value !== false && $value !== '') {
        return $value;
    }
    return isset($localConfig[$name]) ? (string) $localConfig[$name] : $default;
}

function db(): PDO
{
    static $pdo;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    try {
        $pdo = new PDO(
            'mysql:host=' . app_setting('DB_HOST', '127.0.0.1') . ';dbname=' . app_setting('DB_NAME', 'edu_library') . ';charset=utf8mb4',
            app_setting('DB_USER', 'root'),
            app_setting('DB_PASSWORD'),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    } catch (PDOException $exception) {
        error_log('Edu Library database connection failed: ' . $exception->getMessage());
        http_response_code(503);
        exit('The library database is not available. Check the setup instructions and try again.');
    }

    return $pdo;
}
