<?php

namespace App\Services;

use App\Exceptions\WebsiteProvisioningException;
use App\Http\Middleware\TenantConnection;
use App\Models\Website;
use App\Models\WebsiteDatabaseConnection;
use App\Tenancy\Bootstrappers\WebsiteDatabaseTenancyBootstrapper;
use Closure;
use Exception;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PDO;
use PDOException;
use Throwable;

class WebsiteProvisioningService
{
    /**
     * Required tenant tables to verify when connecting an existing database.
     *
     * @var list<string>
     */
    public const REQUIRED_TENANT_TABLES = ['pages', 'media'];

    /**
     * Custom PDO factory for testing / mock injection.
     *
     * @var (Closure(string, string, int, ?string, string, ?string): PDO)|null
     */
    protected ?Closure $pdoFactory = null;

    public function __construct(
        protected ?DatabaseDriverManager $driverManager = null,
        protected ?WebsiteDatabaseTenancyBootstrapper $bootstrapper = null
    ) {
        $this->driverManager ??= app(DatabaseDriverManager::class);
        $this->bootstrapper ??= app(WebsiteDatabaseTenancyBootstrapper::class);
    }

    /**
     * Set a custom PDO factory (useful for tests and mocking server interactions).
     *
     * @param  (Closure(string, string, int, ?string, string, ?string): PDO)|null  $factory
     */
    public function setPdoFactory(?Closure $factory): void
    {
        $this->pdoFactory = $factory;
    }

    /**
     * Test connection credentials before creating or connecting a database.
     *
     * @param  array<string, mixed>  $config
     * @return array{
     *     success: bool,
     *     message: string,
     *     database_exists?: bool,
     *     tables_exist?: bool,
     *     missing_tables?: list<string>
     * }
     */
    public function testConnection(array $config, string $mode = 'create'): array
    {
        $driver = $this->driverManager->normalizeDriver($config['driver'] ?? null);
        $host = (string) ($config['host'] ?? '127.0.0.1');
        $port = (int) ($config['port'] ?? $this->driverManager->defaultPort($driver));
        $database = isset($config['database']) && trim((string) $config['database']) !== '' ? trim((string) $config['database']) : null;
        $username = (string) ($config['username'] ?? 'root');
        $password = (string) ($config['password'] ?? '');

        try {
            $serverPdo = $this->createPdo($driver, $host, $port, null, $username, $password);
            $isSqlite = $this->isSqlite($serverPdo, $driver);

            if ($database !== null && ! $this->isValidDatabaseName($database, $isSqlite)) {
                return [
                    'success' => false,
                    'message' => 'The database name may only contain alphanumeric characters and underscores (max 64 characters).',
                ];
            }

            if ($mode === 'create') {
                if ($database !== null) {
                    $resolvedDb = $this->resolveDatabaseTarget($database, $driver, $serverPdo);
                    $exists = $this->databaseExists($serverPdo, $resolvedDb, $driver);
                    if ($exists) {
                        return [
                            'success' => false,
                            'message' => "Database '{$database}' already exists on host '{$host}'. Choose a different name or use 'Connect Existing Database'.",
                            'database_exists' => true,
                        ];
                    }

                    return [
                        'success' => true,
                        'message' => "Connection successful. Database '{$database}' is available to be created.",
                        'database_exists' => false,
                    ];
                }

                return [
                    'success' => true,
                    'message' => 'Connection to server successful. A unique database name will be generated automatically.',
                ];
            }

            // Mode: connect
            if ($database === null) {
                return [
                    'success' => false,
                    'message' => 'A database name is required to connect to an existing database.',
                ];
            }

            $resolvedDb = $this->resolveDatabaseTarget($database, $driver, $serverPdo);
            $exists = $this->databaseExists($serverPdo, $resolvedDb, $driver);
            if (! $exists) {
                return [
                    'success' => false,
                    'message' => "Database '{$database}' does not exist on host '{$host}'.",
                    'database_exists' => false,
                ];
            }

            $dbPdo = $this->createPdo($driver, $host, $port, $resolvedDb, $username, $password);
            $this->verifyUserPermissions($dbPdo, $driver);

            $existingTables = $this->getExistingTables($dbPdo, $resolvedDb, $driver);
            $missingTables = array_values(array_diff(self::REQUIRED_TENANT_TABLES, $existingTables));

            if (empty($missingTables)) {
                return [
                    'success' => true,
                    'message' => "Connection verified. Database '{$database}' exists and contains all required tenant tables.",
                    'database_exists' => true,
                    'tables_exist' => true,
                    'missing_tables' => [],
                ];
            }

            return [
                'success' => true,
                'message' => 'Connection verified. Database exists, but missing tables: '.implode(', ', $missingTables).'. Migrations can be safely applied.',
                'database_exists' => true,
                'tables_exist' => false,
                'missing_tables' => $missingTables,
            ];
        } catch (PDOException $e) {
            return [
                'success' => false,
                'message' => $this->sanitizeErrorMessage($e->getMessage(), $password),
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => $this->sanitizeErrorMessage($e->getMessage(), $password),
            ];
        }
    }

    /**
     * Test a website's stored database connection safely without modifying the database or active tenant.
     *
     * @return array{success: bool, message: string}
     */
    public function testStoredConnection(Website $website): array
    {
        $connection = $website->databaseConnection;
        if (! $connection instanceof WebsiteDatabaseConnection) {
            return [
                'success' => false,
                'message' => 'No tenant database connection is configured for this website.',
            ];
        }

        $rawPassword = (string) ($connection->password ?? '');

        try {
            $this->bootstrapper->testTemporaryConnection($connection, $this->pdoFactory);

            $message = "Connection verified for '{$connection->database}' ({$connection->driver}).";
            $connection->update([
                'last_tested_at' => now(),
                'last_test_status' => 'verified',
                'last_test_message' => $message,
            ]);

            return [
                'success' => true,
                'message' => $message,
            ];
        } catch (Throwable $e) {
            $sanitized = $this->sanitizeErrorMessage($e->getMessage(), $rawPassword);

            $connection->update([
                'last_tested_at' => now(),
                'last_test_status' => 'failed',
                'last_test_message' => $sanitized,
            ]);

            Log::warning('Stored tenant database connection test failed', [
                'website_id' => $website->id,
                'driver' => $connection->driver,
                'error' => $sanitized,
            ]);

            return [
                'success' => false,
                'message' => $sanitized,
            ];
        }
    }

    /**
     * Safely test and update a website's database connection credentials, preserving old credentials on failure.
     *
     * @param  array<string, mixed>  $input
     * @return array{success: bool, message: string}
     */
    public function updateCredentials(Website $website, array $input): array
    {
        $connection = $website->databaseConnection;
        if (! $connection instanceof WebsiteDatabaseConnection) {
            return [
                'success' => false,
                'message' => 'No tenant database connection exists for this website. Provision or connect a database first.',
            ];
        }

        $driver = $this->driverManager->normalizeDriver($input['driver'] ?? $connection->driver);
        $host = trim((string) ($input['host'] ?? $connection->host));
        $port = (int) ($input['port'] ?? $connection->port);
        $database = trim((string) ($input['database'] ?? $connection->database));
        $username = trim((string) ($input['username'] ?? $connection->username));

        $submittedPassword = $input['password'] ?? null;
        $password = ($submittedPassword !== null && $submittedPassword !== '')
            ? (string) $submittedPassword
            : (string) ($connection->password ?? '');

        $candidate = [
            'driver' => $driver,
            'host' => $host,
            'port' => $port,
            'database' => $database,
            'username' => $username,
            'password' => $password,
        ];

        try {
            // Confirm new credentials work before overwriting stored configuration
            $this->bootstrapper->testTemporaryConnection($candidate, $this->pdoFactory);
        } catch (Throwable $e) {
            $sanitized = $this->sanitizeErrorMessage($e->getMessage(), $password);

            Log::warning('Database credential update rejected because connection test failed', [
                'website_id' => $website->id,
                'driver' => $driver,
                'error' => $sanitized,
            ]);

            return [
                'success' => false,
                'message' => "Connection test failed; existing credentials were preserved. ({$sanitized})",
            ];
        }

        $message = "Database credentials updated and verified for '{$database}'.";

        DB::transaction(function () use ($connection, $driver, $host, $port, $database, $username, $password, $message): void {
            $connection->update([
                'driver' => $driver,
                'host' => $host,
                'port' => $port,
                'database' => $database,
                'username' => $username,
                'password' => $password,
                'last_tested_at' => now(),
                'last_test_status' => 'verified',
                'last_test_message' => $message,
            ]);
        });

        $this->bootstrapper->clearCachedTenantConnection($website->id);

        return [
            'success' => true,
            'message' => $message,
        ];
    }

    /**
     * Rotate tenant database user credentials safely, verifying new credentials before replacing stored ones.
     *
     * @param  array<string, mixed>  $input
     * @return array{success: bool, message: string}
     */
    public function rotateCredentials(Website $website, array $input = []): array
    {
        $connection = $website->databaseConnection;
        if (! $connection instanceof WebsiteDatabaseConnection) {
            return [
                'success' => false,
                'message' => 'No tenant database connection is configured for this website.',
            ];
        }

        $driver = $this->driverManager->normalizeDriver($connection->driver);
        if (! $this->driverManager->supportsRotation($driver)) {
            return [
                'success' => false,
                'message' => "Credential rotation is not supported for driver '{$driver}'.",
            ];
        }

        $host = (string) $connection->host;
        $port = (int) $connection->port;
        $database = (string) $connection->database;
        $previousUsername = (string) $connection->username;
        $previousPassword = (string) ($connection->password ?? '');

        $explicitAdmin = isset($input['admin_username']) && trim((string) $input['admin_username']) !== ''
            ? trim((string) $input['admin_username'])
            : null;
        $adminUsername = $explicitAdmin ?? $previousUsername;
        $adminPassword = $explicitAdmin !== null
            ? (string) ($input['admin_password'] ?? '')
            : ((isset($input['admin_password']) && $input['admin_password'] !== '')
                ? (string) $input['admin_password']
                : $previousPassword);

        $newUsername = isset($input['new_username']) && trim((string) $input['new_username']) !== ''
            ? trim((string) $input['new_username'])
            : substr("cbh_u_{$website->id}_".Str::lower(Str::random(6)), 0, 32);

        $newPassword = (isset($input['new_password']) && $input['new_password'] !== '')
            ? (string) $input['new_password']
            : Str::random(14).'A9!';

        $statements = $this->driverManager->buildRotatedUserStatements(
            $driver,
            $database,
            $newUsername,
            $newPassword,
            $host
        );

        try {
            $serverPdo = $this->createPdo($driver, $host, $port, null, $adminUsername, $adminPassword);
            foreach ($statements['server_statements'] as $sql) {
                $serverPdo->exec($sql);
            }

            if (! empty($statements['database_statements'])) {
                $dbPdo = $this->createPdo($driver, $host, $port, $database, $adminUsername, $adminPassword);
                foreach ($statements['database_statements'] as $sql) {
                    $dbPdo->exec($sql);
                }
            }
        } catch (Throwable $e) {
            $sanitized = $this->sanitizeErrorMessage($e->getMessage(), $adminPassword);
            $sanitized = $this->sanitizeErrorMessage($sanitized, $newPassword);

            Log::warning('Database credential rotation failed during user creation/grant', [
                'website_id' => $website->id,
                'driver' => $driver,
                'error' => $sanitized,
            ]);

            return [
                'success' => false,
                'message' => "Credential rotation failed; existing credentials were preserved. ({$sanitized})",
            ];
        }

        // Verify the new credentials BEFORE activating or saving them
        $candidate = [
            'driver' => $driver,
            'host' => $host,
            'port' => $port,
            'database' => $database,
            'username' => $newUsername,
            'password' => $newPassword,
        ];

        try {
            $this->bootstrapper->testTemporaryConnection($candidate, $this->pdoFactory);
        } catch (Throwable $e) {
            $sanitized = $this->sanitizeErrorMessage($e->getMessage(), $newPassword);
            $this->bestEffortDropUser($driver, $newUsername, $database, $host, $port, $adminUsername, $adminPassword);

            return [
                'success' => false,
                'message' => "New credentials could not connect; existing credentials were preserved. ({$sanitized})",
            ];
        }

        $message = "Database credentials rotated successfully for user '{$newUsername}'.";

        DB::transaction(function () use ($connection, $newUsername, $newPassword, $message): void {
            $connection->update([
                'username' => $newUsername,
                'password' => $newPassword,
                'last_tested_at' => now(),
                'last_test_status' => 'verified',
                'last_test_message' => $message,
            ]);
        });

        // Clear cached tenant configuration and verify reconnection with stored encrypted credentials
        $this->bootstrapper->clearCachedTenantConnection($website->id);
        try {
            $this->bootstrapper->testTemporaryConnection($connection->fresh(), $this->pdoFactory);
        } catch (Throwable $e) {
            // Roll back stored credentials to previous working pair
            $connection->update([
                'username' => $previousUsername,
                'password' => $previousPassword,
                'last_test_status' => 'failed',
            ]);
            $this->bootstrapper->clearCachedTenantConnection($website->id);

            $sanitized = $this->sanitizeErrorMessage($e->getMessage(), $newPassword);

            return [
                'success' => false,
                'message' => "Reconnection after credential rotation failed; previous credentials restored. ({$sanitized})",
            ];
        }

        // Only drop the previous non-admin user after verifying reconnection with the new user
        $shouldDropOld = (bool) ($input['drop_previous_user'] ?? true);
        if (
            $shouldDropOld
            && $previousUsername !== ''
            && $previousUsername !== $newUsername
            && ($explicitAdmin === null || $previousUsername !== $explicitAdmin)
            && ! in_array(strtolower($previousUsername), DatabaseDriverManager::PROTECTED_ADMIN_USERS, true)
        ) {
            $this->bestEffortDropUser($driver, $previousUsername, $database, $host, $port, $adminUsername, $adminPassword);
        }

        return [
            'success' => true,
            'message' => $message,
        ];
    }

    /**
     * Option 1: Create a brand new tenant database and run all tenant migrations.
     *
     * @param  array<string, mixed>  $config
     *
     * @throws WebsiteProvisioningException
     */
    public function provisionNewDatabase(Website $website, array $config = []): WebsiteDatabaseConnection
    {
        $website->update([
            'provisioning_status' => 'provisioning',
            'last_provisioning_attempt_at' => now(),
        ]);

        $driver = $this->driverManager->normalizeDriver($config['driver'] ?? null);
        $host = (string) ($config['host'] ?? config('database.connections.'.$driver.'.host', '127.0.0.1'));
        $port = (int) ($config['port'] ?? config('database.connections.'.$driver.'.port', $this->driverManager->defaultPort($driver)));
        $username = (string) ($config['username'] ?? config('database.connections.'.$driver.'.username', 'root'));
        $password = (string) ($config['password'] ?? config('database.connections.'.$driver.'.password', ''));
        $databaseInput = isset($config['database']) && trim((string) $config['database']) !== '' ? trim((string) $config['database']) : null;

        try {
            $serverPdo = $this->createPdo($driver, $host, $port, null, $username, $password);
            $isSqlite = $this->isSqlite($serverPdo, $driver);

            $database = $databaseInput ?? $this->generateUniqueDatabaseName($website, $host, $driver, $serverPdo);

            if (! $this->isValidDatabaseName($database, $isSqlite)) {
                throw new WebsiteProvisioningException("Invalid database name: '{$database}'. Must be alphanumeric and underscores only (max 64 chars).");
            }

            $resolvedDb = $this->resolveDatabaseTarget($database, $driver, $serverPdo);

            if ($this->isDatabaseNameTaken($database, $host, $driver, $serverPdo, $website->id)) {
                throw new WebsiteProvisioningException("Database '{$database}' already exists or is already assigned to another website. Choose a different name or use Connect Existing Database.");
            }

            // 1. Create the database physically on the server
            $this->createDatabase($serverPdo, $resolvedDb, $driver);

            // 2. Configure dynamic tenant connection
            $this->configureTenantConnection($driver, $host, $port, $resolvedDb, $username, $password);

            // 3. Run tenant migrations against the newly created database
            try {
                $exitCode = Artisan::call('migrate', [
                    '--path' => 'database/tenant_migrations',
                    '--database' => 'tenant',
                    '--force' => true,
                ]);

                if ($exitCode !== 0) {
                    throw new Exception('Artisan migrate returned exit code '.$exitCode.': '.Artisan::output());
                }
            } catch (Throwable $migrationError) {
                Log::error('Tenant migration failed during new database provisioning, rolling back database', [
                    'website_id' => $website->id,
                    'database' => $database,
                    'error' => $this->sanitizeErrorMessage($migrationError->getMessage(), $password),
                ]);

                try {
                    $this->dropDatabase($serverPdo, $resolvedDb, $driver);
                } catch (Throwable $dropError) {
                    Log::warning('Could not drop database on rollback', ['database' => $database, 'error' => $dropError->getMessage()]);
                }

                throw $migrationError;
            }

            // 4. Persist connection details in central table
            $connection = WebsiteDatabaseConnection::updateOrCreate(
                ['website_id' => $website->id],
                [
                    'driver' => $driver,
                    'host' => $host,
                    'port' => $port,
                    'database' => $database,
                    'username' => $username,
                    'password' => $password,
                    'last_tested_at' => now(),
                    'last_test_status' => 'verified',
                    'last_test_message' => 'Provisioned and connection verified.',
                ]
            );

            // 5. Update website status to provisioned and clear any prior error
            $website->update(['provisioning_status' => 'provisioned']);
            $website->setProvisioningError(null);

            return $connection;
        } catch (Throwable $e) {
            $sanitizedError = $this->sanitizeErrorMessage($e->getMessage(), $password);
            $website->update(['provisioning_status' => 'failed']);
            $website->setProvisioningError($sanitizedError);

            Log::error('Tenant database provisioning failed', [
                'website_id' => $website->id,
                'error' => $sanitizedError,
            ]);

            throw new WebsiteProvisioningException($sanitizedError, 0, $e);
        }
    }

    /**
     * Option 2: Connect to an existing database safely without dropping or overwriting data.
     *
     * @param  array<string, mixed>  $config
     *
     * @throws WebsiteProvisioningException
     */
    public function connectExistingDatabase(
        Website $website,
        array $config,
        bool $runMigrationsIfMissing = true
    ): WebsiteDatabaseConnection {
        $website->update([
            'provisioning_status' => 'provisioning',
            'last_provisioning_attempt_at' => now(),
        ]);

        $driver = $this->driverManager->normalizeDriver($config['driver'] ?? null);
        $host = (string) ($config['host'] ?? '127.0.0.1');
        $port = (int) ($config['port'] ?? $this->driverManager->defaultPort($driver));
        $username = (string) ($config['username'] ?? 'root');
        $password = (string) ($config['password'] ?? '');
        $database = isset($config['database']) ? trim((string) $config['database']) : '';

        try {
            $serverPdo = $this->createPdo($driver, $host, $port, null, $username, $password);
            $isSqlite = $this->isSqlite($serverPdo, $driver);

            if ($database === '' || ! $this->isValidDatabaseName($database, $isSqlite)) {
                throw new WebsiteProvisioningException('A valid database name is required to connect to an existing database.');
            }

            $resolvedDb = $this->resolveDatabaseTarget($database, $driver, $serverPdo);

            if (! $this->databaseExists($serverPdo, $resolvedDb, $driver)) {
                throw new WebsiteProvisioningException("Database '{$database}' does not exist on host '{$host}'.");
            }

            $dbPdo = $this->createPdo($driver, $host, $port, $resolvedDb, $username, $password);
            $this->verifyUserPermissions($dbPdo, $driver);

            $this->configureTenantConnection($driver, $host, $port, $resolvedDb, $username, $password);

            $existingTables = $this->getExistingTables($dbPdo, $resolvedDb, $driver);
            $missingTables = array_values(array_diff(self::REQUIRED_TENANT_TABLES, $existingTables));

            if (! empty($missingTables)) {
                if ($runMigrationsIfMissing) {
                    $exitCode = Artisan::call('migrate', [
                        '--path' => 'database/tenant_migrations',
                        '--database' => 'tenant',
                        '--force' => true,
                    ]);

                    if ($exitCode !== 0) {
                        throw new Exception('Tenant migrations on existing database failed: '.Artisan::output());
                    }
                } else {
                    throw new WebsiteProvisioningException('Required tenant tables ('.implode(', ', $missingTables).") are missing in database '{$database}'.");
                }
            }

            $connection = WebsiteDatabaseConnection::updateOrCreate(
                ['website_id' => $website->id],
                [
                    'driver' => $driver,
                    'host' => $host,
                    'port' => $port,
                    'database' => $database,
                    'username' => $username,
                    'password' => $password,
                    'last_tested_at' => now(),
                    'last_test_status' => 'verified',
                    'last_test_message' => 'Connected and verified.',
                ]
            );

            $website->update(['provisioning_status' => 'provisioned']);
            $website->setProvisioningError(null);

            return $connection;
        } catch (Throwable $e) {
            $sanitizedError = $this->sanitizeErrorMessage($e->getMessage(), $password);
            $website->update(['provisioning_status' => 'failed']);
            $website->setProvisioningError($sanitizedError);

            Log::error('Connecting existing tenant database failed', [
                'website_id' => $website->id,
                'database' => $database,
                'error' => $sanitizedError,
            ]);

            throw new WebsiteProvisioningException($sanitizedError, 0, $e);
        }
    }

    /**
     * Retry failed provisioning for a website using submitted overrides and/or existing stored defaults.
     *
     * @param  array<string, mixed>  $overrideConfig
     *
     * @throws WebsiteProvisioningException
     */
    public function retryProvisioning(Website $website, array $overrideConfig = []): WebsiteDatabaseConnection
    {
        $existingConnection = $website->databaseConnection;
        $mode = $overrideConfig['tenant_db_mode'] ?? ($existingConnection ? 'connect' : 'create');

        $driver = $this->driverManager->normalizeDriver(
            $overrideConfig['driver'] ?? $existingConnection?->driver ?? null
        );
        $defaultPort = $this->driverManager->defaultPort($driver);

        $passwordInput = $overrideConfig['db_password'] ?? $overrideConfig['password'] ?? null;
        $password = ($passwordInput !== null && $passwordInput !== '')
            ? (string) $passwordInput
            : (string) ($existingConnection?->password ?? '');

        $config = [
            'driver' => $driver,
            'host' => $overrideConfig['db_host'] ?? $overrideConfig['host'] ?? $existingConnection?->host ?? '127.0.0.1',
            'port' => (int) ($overrideConfig['db_port'] ?? $overrideConfig['port'] ?? $existingConnection?->port ?? $defaultPort),
            'database' => $overrideConfig['db_name'] ?? $overrideConfig['database'] ?? $existingConnection?->database ?? null,
            'username' => $overrideConfig['db_username'] ?? $overrideConfig['username'] ?? $existingConnection?->username ?? 'root',
            'password' => $password,
        ];

        $runMigrations = (bool) ($overrideConfig['run_migrations'] ?? true);

        if ($mode === 'connect') {
            return $this->connectExistingDatabase($website, $config, $runMigrations);
        }

        return $this->provisionNewDatabase($website, $config);
    }

    /**
     * Dynamically register and configure tenant connection using centralized connection management.
     */
    public function configureTenantConnection(
        string $driver,
        string $host,
        int $port,
        string $database,
        string $username,
        ?string $password
    ): void {
        TenantConnection::configureRaw($driver, $host, $port, $database, $username, $password);
    }

    /**
     * Create a PDO instance (or use injected factory if in test mode).
     *
     * @throws PDOException|WebsiteProvisioningException
     */
    public function createPdo(
        string $driver,
        string $host,
        int $port,
        ?string $database,
        string $username,
        ?string $password
    ): PDO {
        if ($this->pdoFactory !== null) {
            return ($this->pdoFactory)($driver, $host, $port, $database, $username, $password);
        }

        $normalized = $this->driverManager->normalizeDriver($driver);
        $this->driverManager->assertLivePdoReady($normalized);

        $dsn = $this->driverManager->buildDsn($normalized, $host, $port, $database);

        if ($normalized === 'sqlite') {
            return new PDO($dsn, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
        }

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ];

        if (in_array($normalized, ['mysql', 'mariadb', 'pgsql'], true)) {
            $options[PDO::ATTR_TIMEOUT] = 5;
        }

        return new PDO($dsn, $username, $password ?? '', $options);
    }

    /**
     * Check if a database exists on the server.
     */
    public function databaseExists(PDO $pdo, string $database, string $driver = 'mysql'): bool
    {
        return $this->driverManager->databaseExists($pdo, $database, $driver);
    }

    /**
     * Create a database on the server.
     */
    public function createDatabase(PDO $pdo, string $database, string $driver = 'mysql'): void
    {
        $this->driverManager->createDatabase($pdo, $database, $driver);
    }

    /**
     * Drop a database on the server (used only during rollback of brand new creation).
     */
    public function dropDatabase(PDO $pdo, string $database, string $driver = 'mysql'): void
    {
        $this->driverManager->dropDatabase($pdo, $database, $driver);
    }

    /**
     * Verify database user permissions (SELECT and table operations).
     *
     * @throws PDOException|WebsiteProvisioningException
     */
    public function verifyUserPermissions(PDO $pdo, string $driver = 'mysql'): void
    {
        $this->driverManager->verifyUserPermissions($pdo, $driver);
    }

    /**
     * Retrieve list of existing tables in the database.
     *
     * @return list<string>
     */
    public function getExistingTables(PDO $pdo, string $database, string $driver = 'mysql'): array
    {
        return $this->driverManager->getExistingTables($pdo, $database, $driver);
    }

    /**
     * Generate a unique database name for a website.
     */
    public function generateUniqueDatabaseName(
        Website $website,
        string $host,
        string $driver = 'mysql',
        ?PDO $pdo = null
    ): string {
        $source = $website->domain ?: ($website->website_name ?: 'site');
        $slug = Str::slug($source, '_');
        $slug = substr(preg_replace('/[^a-zA-Z0-9_]/', '', $slug) ?: 'site', 0, 32);

        $base = "cbh_{$slug}_{$website->id}";
        $candidate = substr($base, 0, 64);

        $counter = 1;
        while ($this->isDatabaseNameTaken($candidate, $host, $driver, $pdo, $website->id)) {
            $candidate = substr("cbh_{$slug}_{$website->id}_{$counter}", 0, 64);
            $counter++;
        }

        return $candidate;
    }

    /**
     * Check if a database name is already in use by another website or exists physically.
     */
    public function isDatabaseNameTaken(
        string $database,
        string $host,
        string $driver = 'mysql',
        ?PDO $pdo = null,
        ?int $excludeWebsiteId = null
    ): bool {
        $query = WebsiteDatabaseConnection::where('host', $host)
            ->where('database', $database);

        if ($excludeWebsiteId !== null) {
            $query->where('website_id', '!=', $excludeWebsiteId);
        }

        if ($query->exists()) {
            return true;
        }

        if ($pdo !== null) {
            try {
                $resolvedDb = $this->resolveDatabaseTarget($database, $driver, $pdo);

                return $this->databaseExists($pdo, $resolvedDb, $driver);
            } catch (Throwable) {
                // If checking fails, proceed safely
            }
        }

        return false;
    }

    /**
     * Determine if PDO connection or driver is SQLite.
     */
    public function isSqlite(?PDO $pdo = null, string $driver = 'mysql'): bool
    {
        return $this->driverManager->isSqlite($pdo, $driver);
    }

    /**
     * Validate database name formatting.
     */
    public function isValidDatabaseName(string $name, bool $isSqlite = false): bool
    {
        if ($isSqlite) {
            return strlen($name) > 0 && strlen($name) < 255;
        }

        return (bool) preg_match('/^[a-zA-Z0-9_]{1,64}$/', $name);
    }

    /**
     * Resolve database target (maps to file path if sqlite, or leaves as identifier for server DBs).
     */
    public function resolveDatabaseTarget(string $database, string $driver = 'mysql', ?PDO $pdo = null): string
    {
        if ($this->isSqlite($pdo, $driver)) {
            if ($database === ':memory:' || str_contains($database, '/') || str_contains($database, '\\')) {
                return $database;
            }

            return storage_path("framework/testing/tenant_dbs/{$database}.sqlite");
        }

        return $database;
    }

    /**
     * Sanitize error message to prevent accidental credential or password leakage.
     */
    protected function sanitizeErrorMessage(string $message, ?string $rawPassword = null): string
    {
        return $this->driverManager->sanitizeErrorMessage($message, $rawPassword);
    }

    /**
     * Attempt to drop a database user cleanly without breaking the main workflow.
     */
    protected function bestEffortDropUser(
        string $driver,
        string $username,
        string $database,
        string $host,
        int $port,
        string $adminUsername,
        string $adminPassword
    ): void {
        try {
            $drop = $this->driverManager->buildDropUserStatements($driver, $username, $database, $host);
            $serverPdo = $this->createPdo($driver, $host, $port, null, $adminUsername, $adminPassword);

            if (! empty($drop['database_statements'])) {
                $dbPdo = $this->createPdo($driver, $host, $port, $database, $adminUsername, $adminPassword);
                foreach ($drop['database_statements'] as $sql) {
                    $dbPdo->exec($sql);
                }
            }

            foreach ($drop['server_statements'] as $sql) {
                $serverPdo->exec($sql);
            }
        } catch (Throwable $e) {
            Log::warning('Could not drop database user during cleanup', [
                'driver' => $driver,
                'username' => $username,
                'error' => $this->sanitizeErrorMessage($e->getMessage(), $adminPassword),
            ]);
        }
    }
}
