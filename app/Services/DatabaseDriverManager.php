<?php

namespace App\Services;

use App\Exceptions\WebsiteProvisioningException;
use PDO;
use Throwable;

class DatabaseDriverManager
{
    /**
     * Drivers exposed to administrators in the UI and Form Requests.
     *
     * @var list<string>
     */
    public const SUPPORTED_UI_DRIVERS = ['mysql', 'mariadb', 'pgsql', 'sqlsrv'];

    /**
     * All drivers supported internally by tenant connection bootstrapping.
     *
     * @var list<string>
     */
    public const SUPPORTED_DRIVERS = ['mysql', 'mariadb', 'pgsql', 'sqlsrv', 'sqlite'];

    /**
     * Privileged database usernames that must never be dropped or overwritten in-place.
     *
     * @var list<string>
     */
    public const PROTECTED_ADMIN_USERS = ['root', 'postgres', 'sa', 'admin'];

    /**
     * Driver metadata map.
     *
     * @var array<string, array{label: string, default_port: int, pdo_extension: string, supports_provisioning: bool, supports_rotation: bool}>
     */
    private const DRIVER_METADATA = [
        'mysql' => [
            'label' => 'MySQL',
            'default_port' => 3306,
            'pdo_extension' => 'pdo_mysql',
            'supports_provisioning' => true,
            'supports_rotation' => true,
        ],
        'mariadb' => [
            'label' => 'MariaDB',
            'default_port' => 3306,
            'pdo_extension' => 'pdo_mysql',
            'supports_provisioning' => true,
            'supports_rotation' => true,
        ],
        'pgsql' => [
            'label' => 'PostgreSQL',
            'default_port' => 5432,
            'pdo_extension' => 'pdo_pgsql',
            'supports_provisioning' => true,
            'supports_rotation' => true,
        ],
        'sqlsrv' => [
            'label' => 'SQL Server',
            'default_port' => 1433,
            'pdo_extension' => 'pdo_sqlsrv',
            'supports_provisioning' => true,
            'supports_rotation' => true,
        ],
        'sqlite' => [
            'label' => 'SQLite',
            'default_port' => 0,
            'pdo_extension' => 'pdo_sqlite',
            'supports_provisioning' => true,
            'supports_rotation' => false,
        ],
    ];

    /**
     * Normalize driver identifier.
     */
    public function normalizeDriver(?string $driver): string
    {
        return strtolower(trim((string) ($driver ?: config('database.default', 'mysql'))));
    }

    /**
     * Determine whether a driver is in the supported allowlist.
     */
    public function isSupported(string $driver): bool
    {
        return array_key_exists($this->normalizeDriver($driver), self::DRIVER_METADATA);
    }

    /**
     * Determine whether the required PHP PDO extension is loaded for a driver.
     */
    public function isExtensionLoaded(string $driver): bool
    {
        $normalized = $this->normalizeDriver($driver);
        $ext = self::DRIVER_METADATA[$normalized]['pdo_extension'] ?? null;

        return $ext !== null && extension_loaded($ext);
    }

    /**
     * Get the required PHP PDO extension name for a driver.
     */
    public function requiredExtension(string $driver): ?string
    {
        $normalized = $this->normalizeDriver($driver);

        return self::DRIVER_METADATA[$normalized]['pdo_extension'] ?? null;
    }

    /**
     * Get the default port for a driver.
     */
    public function defaultPort(string $driver): int
    {
        $normalized = $this->normalizeDriver($driver);

        return self::DRIVER_METADATA[$normalized]['default_port'] ?? 3306;
    }

    /**
     * Determine whether credential rotation is supported for a driver.
     */
    public function supportsRotation(string $driver): bool
    {
        $normalized = $this->normalizeDriver($driver);

        return self::DRIVER_METADATA[$normalized]['supports_rotation'] ?? false;
    }

    /**
     * Return driver options and local extension readiness for UI rendering.
     *
     * @return array<string, array{label: string, default_port: int, pdo_extension: string, extension_loaded: bool, supports_provisioning: bool, supports_rotation: bool}>
     */
    public function uiDriverOptions(): array
    {
        $options = [];
        foreach (self::SUPPORTED_UI_DRIVERS as $driver) {
            $meta = self::DRIVER_METADATA[$driver];
            $options[$driver] = [
                'label' => $meta['label'],
                'default_port' => $meta['default_port'],
                'pdo_extension' => $meta['pdo_extension'],
                'extension_loaded' => extension_loaded($meta['pdo_extension']),
                'supports_provisioning' => $meta['supports_provisioning'],
                'supports_rotation' => $meta['supports_rotation'],
            ];
        }

        return $options;
    }

    /**
     * Build a PDO DSN string for the given driver and connection parameters.
     */
    public function buildDsn(string $driver, string $host, int $port, ?string $database): string
    {
        $normalized = $this->normalizeDriver($driver);

        if ($normalized === 'sqlite') {
            $dbPath = $database !== null && $database !== '' ? $database : ':memory:';

            return "sqlite:{$dbPath}";
        }

        if ($normalized === 'pgsql') {
            $targetDb = $database !== null && $database !== '' ? $database : 'postgres';

            return "pgsql:host={$host};port={$port};dbname={$targetDb}";
        }

        if ($normalized === 'sqlsrv') {
            $dsn = "sqlsrv:Server={$host},{$port}";
            if ($database !== null && $database !== '') {
                $dsn .= ";Database={$database}";
            }

            return $dsn;
        }

        // MySQL and MariaDB both use PDO MySQL DSN
        $dsn = "mysql:host={$host};port={$port};charset=utf8mb4";
        if ($database !== null && $database !== '') {
            $dsn .= ";dbname={$database}";
        }

        return $dsn;
    }

    /**
     * Assert that the driver is supported and its PDO extension is loaded (for live PDO calls).
     *
     * @throws WebsiteProvisioningException
     */
    public function assertLivePdoReady(string $driver): void
    {
        $normalized = $this->normalizeDriver($driver);
        if (! $this->isSupported($normalized)) {
            throw new WebsiteProvisioningException("Unsupported database driver '{$driver}'.");
        }

        if (! $this->isExtensionLoaded($normalized)) {
            $ext = $this->requiredExtension($normalized);

            throw new WebsiteProvisioningException(
                "Required PHP PDO extension ({$ext}) for driver '{$normalized}' is not installed on this server."
            );
        }
    }

    /**
     * Check whether a database exists on the server.
     */
    public function databaseExists(PDO $pdo, string $database, string $driver): bool
    {
        if ($this->isSqlite($pdo, $driver)) {
            return $database === ':memory:' || file_exists($database);
        }

        $normalized = $this->normalizeDriver($driver);

        if ($normalized === 'pgsql') {
            $stmt = $pdo->prepare('SELECT 1 FROM pg_database WHERE datname = ?');
            $stmt->execute([$database]);

            return (bool) $stmt->fetchColumn();
        }

        if ($normalized === 'sqlsrv') {
            $stmt = $pdo->prepare('SELECT name FROM sys.databases WHERE name = ?');
            $stmt->execute([$database]);

            return (bool) $stmt->fetchColumn();
        }

        $stmt = $pdo->prepare('SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?');
        $stmt->execute([$database]);

        return (bool) $stmt->fetchColumn();
    }

    /**
     * Create a database on the server using driver-compatible SQL.
     */
    public function createDatabase(PDO $pdo, string $database, string $driver): void
    {
        if ($this->isSqlite($pdo, $driver)) {
            if ($database !== ':memory:') {
                $dir = dirname($database);
                if (! is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }
                touch($database);
            }

            return;
        }

        $normalized = $this->normalizeDriver($driver);

        if ($normalized === 'pgsql') {
            $safeName = str_replace('"', '""', $database);
            $pdo->exec("CREATE DATABASE \"{$safeName}\" ENCODING 'UTF8'");

            return;
        }

        if ($normalized === 'sqlsrv') {
            $safeName = str_replace(']', ']]', $database);
            $pdo->exec("CREATE DATABASE [{$safeName}]");

            return;
        }

        $safeName = str_replace('`', '``', $database);
        $pdo->exec("CREATE DATABASE `{$safeName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }

    /**
     * Drop a database on the server (used only for rollback on failed new provisioning).
     */
    public function dropDatabase(PDO $pdo, string $database, string $driver): void
    {
        if ($this->isSqlite($pdo, $driver)) {
            if ($database !== ':memory:' && file_exists($database)) {
                @unlink($database);
            }

            return;
        }

        $normalized = $this->normalizeDriver($driver);

        if ($normalized === 'pgsql') {
            $safeName = str_replace('"', '""', $database);
            $pdo->exec("DROP DATABASE IF EXISTS \"{$safeName}\"");

            return;
        }

        if ($normalized === 'sqlsrv') {
            $safeName = str_replace(']', ']]', $database);
            $pdo->exec("DROP DATABASE IF EXISTS [{$safeName}]");

            return;
        }

        $safeName = str_replace('`', '``', $database);
        $pdo->exec("DROP DATABASE IF EXISTS `{$safeName}`");
    }

    /**
     * Verify read and temporary table permissions using driver-compatible SQL.
     */
    public function verifyUserPermissions(PDO $pdo, string $driver): void
    {
        $pdo->query('SELECT 1');

        if ($this->isSqlite($pdo, $driver)) {
            $pdo->exec('CREATE TEMPORARY TABLE __cbh_perm_check (id INTEGER PRIMARY KEY)');
            $pdo->exec('DROP TABLE __cbh_perm_check');

            return;
        }

        $normalized = $this->normalizeDriver($driver);

        if ($normalized === 'pgsql') {
            $pdo->exec('CREATE TEMP TABLE __cbh_perm_check (id INT)');
            $pdo->exec('DROP TABLE __cbh_perm_check');

            return;
        }

        if ($normalized === 'sqlsrv') {
            $pdo->exec('CREATE TABLE #__cbh_perm_check (id INT)');
            $pdo->exec('DROP TABLE #__cbh_perm_check');

            return;
        }

        $pdo->exec('CREATE TEMPORARY TABLE __cbh_perm_check (id INT)');
        $pdo->exec('DROP TEMPORARY TABLE __cbh_perm_check');
    }

    /**
     * List existing user tables in the target database.
     *
     * @return list<string>
     */
    public function getExistingTables(PDO $pdo, string $database, string $driver): array
    {
        if ($this->isSqlite($pdo, $driver)) {
            $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'");

            return $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
        }

        $normalized = $this->normalizeDriver($driver);

        if ($normalized === 'pgsql') {
            $stmt = $pdo->query("SELECT tablename FROM pg_tables WHERE schemaname = 'public'");

            return $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
        }

        if ($normalized === 'sqlsrv') {
            $stmt = $pdo->prepare("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_TYPE = 'BASE TABLE' AND TABLE_CATALOG = ?");
            $stmt->execute([$database]);

            return $stmt->fetchAll(PDO::FETCH_COLUMN);
        }

        $stmt = $pdo->prepare('SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = ?');
        $stmt->execute([$database]);

        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Determine whether the PDO connection or driver is SQLite.
     */
    public function isSqlite(?PDO $pdo = null, string $driver = 'mysql'): bool
    {
        if ($this->normalizeDriver($driver) === 'sqlite') {
            return true;
        }

        if ($pdo !== null) {
            try {
                return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
            } catch (Throwable) {
                return false;
            }
        }

        return false;
    }

    /**
     * Build SQL statements to create a rotated database user and grant tenant database privileges.
     *
     * @return array{server_statements: list<string>, database_statements: list<string>, mysql_user_host: string}
     */
    public function buildRotatedUserStatements(
        string $driver,
        string $database,
        string $newUsername,
        string $newPassword,
        string $connectionHost = '127.0.0.1'
    ): array {
        $normalized = $this->normalizeDriver($driver);
        $mysqlUserHost = in_array($connectionHost, ['127.0.0.1', 'localhost'], true) ? $connectionHost : '%';

        if ($normalized === 'pgsql') {
            $safeUser = str_replace('"', '""', $newUsername);
            $safeDb = str_replace('"', '""', $database);
            $quotedPass = "'".str_replace("'", "''", $newPassword)."'";

            return [
                'server_statements' => [
                    "CREATE USER \"{$safeUser}\" WITH PASSWORD {$quotedPass}",
                    "GRANT ALL PRIVILEGES ON DATABASE \"{$safeDb}\" TO \"{$safeUser}\"",
                ],
                'database_statements' => [
                    "GRANT ALL ON SCHEMA public TO \"{$safeUser}\"",
                    "GRANT ALL PRIVILEGES ON ALL TABLES IN SCHEMA public TO \"{$safeUser}\"",
                    "GRANT ALL PRIVILEGES ON ALL SEQUENCES IN SCHEMA public TO \"{$safeUser}\"",
                ],
                'mysql_user_host' => $mysqlUserHost,
            ];
        }

        if ($normalized === 'sqlsrv') {
            $safeUser = str_replace(']', ']]', $newUsername);
            $safeDb = str_replace(']', ']]', $database);
            $quotedPass = "'".str_replace("'", "''", $newPassword)."'";

            return [
                'server_statements' => [
                    "CREATE LOGIN [{$safeUser}] WITH PASSWORD = {$quotedPass}",
                ],
                'database_statements' => [
                    "USE [{$safeDb}]; CREATE USER [{$safeUser}] FOR LOGIN [{$safeUser}]; ALTER ROLE db_owner ADD MEMBER [{$safeUser}];",
                ],
                'mysql_user_host' => $mysqlUserHost,
            ];
        }

        // MySQL & MariaDB
        $escUser = str_replace(["'", '\\'], ["''", '\\\\'], $newUsername);
        $escHost = str_replace(["'", '\\'], ["''", '\\\\'], $mysqlUserHost);
        $escPass = str_replace(["'", '\\'], ["''", '\\\\'], $newPassword);
        $safeDb = str_replace('`', '``', $database);

        return [
            'server_statements' => [
                "CREATE USER IF NOT EXISTS '{$escUser}'@'{$escHost}' IDENTIFIED BY '{$escPass}'",
                "GRANT ALL PRIVILEGES ON `{$safeDb}`.* TO '{$escUser}'@'{$escHost}'",
                'FLUSH PRIVILEGES',
            ],
            'database_statements' => [],
            'mysql_user_host' => $mysqlUserHost,
        ];
    }

    /**
     * Build SQL statements to safely drop an old database user after rotation succeeds.
     *
     * @return array{server_statements: list<string>, database_statements: list<string>}
     */
    public function buildDropUserStatements(
        string $driver,
        string $username,
        string $database,
        string $connectionHost = '127.0.0.1'
    ): array {
        $normalized = $this->normalizeDriver($driver);
        $mysqlUserHost = in_array($connectionHost, ['127.0.0.1', 'localhost'], true) ? $connectionHost : '%';

        if ($normalized === 'pgsql') {
            $safeUser = str_replace('"', '""', $username);

            return [
                'server_statements' => [
                    "DROP USER IF EXISTS \"{$safeUser}\"",
                ],
                'database_statements' => [],
            ];
        }

        if ($normalized === 'sqlsrv') {
            $safeUser = str_replace(']', ']]', $username);
            $safeDb = str_replace(']', ']]', $database);

            return [
                'server_statements' => [
                    "DROP LOGIN [{$safeUser}]",
                ],
                'database_statements' => [
                    "USE [{$safeDb}]; DROP USER IF EXISTS [{$safeUser}];",
                ],
            ];
        }

        $escUser = str_replace(["'", '\\'], ["''", '\\\\'], $username);
        $escHost = str_replace(["'", '\\'], ["''", '\\\\'], $mysqlUserHost);

        return [
            'server_statements' => [
                "DROP USER IF EXISTS '{$escUser}'@'{$escHost}'",
                'FLUSH PRIVILEGES',
            ],
            'database_statements' => [],
        ];
    }

    /**
     * Sanitize error messages so database passwords and credentials never leak.
     */
    public function sanitizeErrorMessage(string $message, ?string $rawPassword = null): string
    {
        if ($rawPassword !== null && $rawPassword !== '') {
            $message = str_replace($rawPassword, '••••••••', $message);
        }

        $message = (string) preg_replace('/(password|pwd)[=:]\s*([^\s;]+)/i', '$1=••••••••', $message);
        $message = (string) preg_replace('/:([^:@\/\s]+)@/', ':••••••••@', $message);

        return $message;
    }
}
