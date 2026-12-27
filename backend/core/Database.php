<?php

class Database
{
    private static ?PDO $connection = null;

    public static function connect(): PDO
    {
        if (self::$connection instanceof PDO) {
            try {
                self::$connection->query('SELECT 1');
                return self::$connection;
            } catch (PDOException $e) {
                self::$connection = null;
            }
        }

        $localConfigPath = __DIR__ . '/../config/database.php';
        $config = [];
        if (is_file($localConfigPath)) {
            $loaded = require $localConfigPath;
            if (is_array($loaded)) {
                $config = $loaded;
            }
        }

        $read = static function (string $env, string $key, ?string $default = null) use ($config): ?string {
            $value = getenv($env);
            if ($value !== false && $value !== '') return (string) $value;
            if (isset($config[$key]) && $config[$key] !== '') return (string) $config[$key];
            return $default;
        };

        $host = $read('DB_HOST', 'host');
        $port = $read('DB_PORT', 'port', '3306');
        $database = $read('DB_NAME', 'database');
        $username = $read('DB_USER', 'username');
        $passwordEnv = getenv('DB_PASSWORD');
        $password = $passwordEnv !== false
            ? (string) $passwordEnv
            : (array_key_exists('password', $config) ? (string) $config['password'] : null);
        $charset = $read('DB_CHARSET', 'charset', 'utf8mb4');
        $sslCa = $read('DB_SSL_CA', 'ssl_ca');

        foreach (['DB_HOST' => $host, 'DB_NAME' => $database, 'DB_USER' => $username, 'DB_PASSWORD' => $password] as $name => $value) {
            if ($value === null || ($name !== 'DB_PASSWORD' && $value === '')) {
                error_log('Database configuration missing required setting: ' . $name);
                throw new RuntimeException('Database configuration is incomplete.');
            }
        }
        if (!preg_match('/^[a-zA-Z0-9_]+$/', (string) $charset)) {
            throw new RuntimeException('Database charset configuration is invalid.');
        }
        if (!ctype_digit((string) $port) || (int) $port < 1 || (int) $port > 65535) {
            throw new RuntimeException('Database port configuration is invalid.');
        }

        $dsn = "mysql:host={$host};port={$port};dbname={$database};charset={$charset}";
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_PERSISTENT => false,
        ];
        if ($sslCa !== null && $sslCa !== '') {
            if (!defined('PDO::MYSQL_ATTR_SSL_CA')) {
                throw new RuntimeException('PDO MySQL SSL support is unavailable.');
            }
            $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
            if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
                $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
            }
        }

        try {
            self::$connection = new PDO($dsn, $username, $password, $options);
        } catch (PDOException $e) {
            error_log('Database connection failed: ' . $e->getMessage());
            throw new RuntimeException('Database connection failed.');
        }
        return self::$connection;
    }
}
