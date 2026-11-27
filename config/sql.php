<?php
declare(strict_types=1);

function bmtSqlConfig(): array
{
    $config = [
        'host' => getenv('BMT_SQL_HOST') ?: '127.0.0.1',
        'port' => getenv('BMT_SQL_PORT') ?: '3306',
        'database' => getenv('BMT_SQL_DATABASE') ?: 'bookmyticket_sync_v2',
        'username' => getenv('BMT_SQL_USER') ?: 'root',
        'password' => getenv('BMT_SQL_PASSWORD') === false ? '' : (string) getenv('BMT_SQL_PASSWORD'),
    ];

    $localConfigFile = __DIR__ . '/sql.local.php';
    if (is_file($localConfigFile)) {
        $localConfig = require $localConfigFile;
        if (is_array($localConfig)) {
            $config = array_merge($config, $localConfig);
        }
    }

    return $config;
}

function bmtSqlConnection(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = bmtSqlConfig();
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $config['host'],
        $config['port'],
        $config['database']
    );

    $pdo = new PDO($dsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

function bmtIsLocalRequest(): bool
{
    $remoteAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return in_array($remoteAddress, ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true);
}
