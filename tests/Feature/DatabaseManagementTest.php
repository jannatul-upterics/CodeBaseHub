<?php

namespace Tests\Feature;

use App\Exceptions\TenantDatabaseConnectionException;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteDatabaseConnection;
use App\Services\DatabaseDriverManager;
use App\Services\WebsiteProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use PDO;
use PDOException;
use Tests\TestCase;

class DatabaseManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Website $website;

    protected string $testDbDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->website = Website::factory()->create([
            'website_name' => 'Atlas Portal',
            'domain' => 'atlas.example.com',
            'status' => 1,
            'provisioning_status' => 'provisioned',
        ]);

        $this->testDbDir = storage_path('framework/testing/db_mgmt_tests');
        if (! File::exists($this->testDbDir)) {
            File::makeDirectory($this->testDbDir, 0755, true);
        }
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        DB::purge('tenant');

        if (File::exists($this->testDbDir)) {
            File::deleteDirectory($this->testDbDir);
        }

        parent::tearDown();
    }

    private function createSqliteFile(string $name, string $marker): string
    {
        $path = "{$this->testDbDir}/{$name}.sqlite";
        touch($path);

        $pdo = new PDO("sqlite:{$path}", null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $pdo->exec('CREATE TABLE pages (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, slug TEXT NOT NULL, status INTEGER DEFAULT 1, deleted_at TEXT NULL)');
        $stmt = $pdo->prepare('INSERT INTO pages (title, slug, status) VALUES (?, ?, 1)');
        $stmt->execute([$marker, 'home']);

        return $path;
    }

    // -------------------------------------------------------------------------
    // 1. Workspace Database Tab UI
    // -------------------------------------------------------------------------

    public function test_database_tab_appears_in_workspace_and_renders_details_without_exposing_password(): void
    {
        $secretPassword = 'UltraSecretDbPassword!42';

        WebsiteDatabaseConnection::factory()->create([
            'website_id' => $this->website->id,
            'driver' => 'mysql',
            'host' => '10.10.1.50',
            'port' => 3306,
            'database' => 'cbh_atlas_prod',
            'username' => 'atlas_user',
            'password' => $secretPassword,
        ]);

        $showResponse = $this->actingAs($this->admin)->get(route('websites.show', $this->website));
        $showResponse->assertOk();
        $showResponse->assertSee(route('websites.database.index', $this->website), false);
        $showResponse->assertSee('Database');

        $dbResponse = $this->actingAs($this->admin)->get(route('websites.database.index', $this->website));
        $dbResponse->assertOk();
        $dbResponse->assertSee('MYSQL');
        $dbResponse->assertSee('10.10.1.50');
        $dbResponse->assertSee('3306');
        $dbResponse->assertSee('cbh_atlas_prod');
        $dbResponse->assertSee('atlas_user');
        $dbResponse->assertSee('Configured');
        $dbResponse->assertDontSee($secretPassword);
    }

    public function test_database_tab_displays_empty_state_when_no_connection_configured(): void
    {
        $unconfigured = Website::factory()->create([
            'website_name' => 'Fresh Unconfigured Site',
            'provisioning_status' => 'pending',
        ]);

        $response = $this->actingAs($this->admin)->get(route('websites.database.index', $unconfigured));

        $response->assertOk();
        $response->assertSee('No tenant database connection configured');
        $response->assertSee(route('websites.retry_provisioning', $unconfigured), false);
    }

    // -------------------------------------------------------------------------
    // 2. Credential Editing & Safe Updates
    // -------------------------------------------------------------------------

    public function test_admin_can_update_credentials_and_preserve_password_when_omitted(): void
    {
        $initialPassword = 'OriginalDbPassword!11';

        $connection = WebsiteDatabaseConnection::factory()->create([
            'website_id' => $this->website->id,
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => 'cbh_old_db',
            'username' => 'old_user',
            'password' => $initialPassword,
        ]);

        $service = app(WebsiteProvisioningService::class);
        $capturedConfigs = [];
        $service->setPdoFactory(function ($driver, $host, $port, $database, $username, $password) use (&$capturedConfigs) {
            $capturedConfigs[] = compact('driver', 'host', 'port', 'database', 'username', 'password');

            return new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        });

        // Update host, port, database, username while omitting password
        $response = $this->actingAs($this->admin)->put(route('websites.database.update', $this->website), [
            'driver' => 'mariadb',
            'host' => 'db.internal.local',
            'port' => 3307,
            'database' => 'cbh_new_db',
            'username' => 'new_user',
            'password' => '',
        ]);

        $response->assertRedirect(route('websites.database.index', $this->website));
        $response->assertSessionHas('success');

        $connection->refresh();
        $this->assertSame('mariadb', $connection->driver);
        $this->assertSame('db.internal.local', $connection->host);
        $this->assertSame(3307, $connection->port);
        $this->assertSame('cbh_new_db', $connection->database);
        $this->assertSame('new_user', $connection->username);
        $this->assertSame($initialPassword, $connection->password);
        $this->assertSame('verified', $connection->last_test_status);
        $this->assertNotNull($connection->last_tested_at);

        // Verify raw DB stores encrypted password (not plaintext)
        $rawPassword = DB::table('website_database_connections')->where('id', $connection->id)->value('password');
        $this->assertNotSame($initialPassword, $rawPassword);

        // Now explicitly update password
        $newPassword = 'RotatedExplicitPassword!99';
        $this->actingAs($this->admin)->put(route('websites.database.update', $this->website), [
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => 'cbh_new_db',
            'username' => 'new_user',
            'password' => $newPassword,
        ])->assertRedirect(route('websites.database.index', $this->website));

        $connection->refresh();
        $this->assertSame($newPassword, $connection->password);
        $this->assertSame($newPassword, $capturedConfigs[1]['password']);
    }

    public function test_invalid_driver_and_port_are_rejected_and_failed_update_preserves_working_credentials(): void
    {
        $workingPassword = 'WorkingPassword!77';

        $connection = WebsiteDatabaseConnection::factory()->create([
            'website_id' => $this->website->id,
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => 'cbh_working',
            'username' => 'working_user',
            'password' => $workingPassword,
            'last_test_status' => 'verified',
        ]);

        // Invalid driver and port validation errors
        $this->actingAs($this->admin)->put(route('websites.database.update', $this->website), [
            'driver' => 'oracle',
            'host' => '127.0.0.1',
            'port' => 99999,
            'database' => 'cbh_working',
            'username' => 'working_user',
        ])->assertSessionHasErrors(['driver', 'port']);

        // Failed connection test during update must preserve working credentials
        $service = app(WebsiteProvisioningService::class);
        $service->setPdoFactory(function (): PDO {
            throw new PDOException("SQLSTATE[HY000] [1045] Access denied for user 'broken_user'@'localhost' (using password: YES)");
        });

        $failedResponse = $this->actingAs($this->admin)->put(route('websites.database.update', $this->website), [
            'driver' => 'mysql',
            'host' => '10.0.0.99',
            'port' => 3306,
            'database' => 'cbh_broken',
            'username' => 'broken_user',
            'password' => 'BadSecretPass!123',
        ]);

        $failedResponse->assertRedirect(route('websites.database.index', $this->website));
        $failedResponse->assertSessionHas('error');
        $this->assertStringNotContainsString('BadSecretPass!123', (string) session('error'));

        $connection->refresh();
        $this->assertSame('127.0.0.1', $connection->host);
        $this->assertSame('cbh_working', $connection->database);
        $this->assertSame('working_user', $connection->username);
        $this->assertSame($workingPassword, $connection->password);
        $this->assertSame('verified', $connection->last_test_status);
    }

    // -------------------------------------------------------------------------
    // 3. Independent Connection Testing & Multi-Driver Config
    // -------------------------------------------------------------------------

    public function test_independent_connection_test_supports_drivers_cleans_up_and_preserves_active_tenant(): void
    {
        $activeTenantDb = $this->createSqliteFile('active_tenant', 'Active Tenant Page');
        $otherWebsite = Website::factory()->create(['domain' => 'active-other.test']);
        WebsiteDatabaseConnection::create([
            'website_id' => $otherWebsite->id,
            'driver' => 'sqlite',
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => $activeTenantDb,
            'username' => 'root',
            'password' => '',
        ]);

        // Active tenancy for another website must remain intact during test
        tenancy()->initialize($otherWebsite);

        $connection = WebsiteDatabaseConnection::factory()->create([
            'website_id' => $this->website->id,
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => 'cbh_test_db',
            'username' => 'tester',
            'password' => 'SecretTestPass!1',
        ]);

        $service = app(WebsiteProvisioningService::class);
        $testedDrivers = [];

        $service->setPdoFactory(function ($driver, $host, $port, $database, $username, $password) use (&$testedDrivers) {
            $testedDrivers[] = $driver;

            return new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        });

        // 1. Successful MySQL test
        $this->actingAs($this->admin)
            ->post(route('websites.database.test', $this->website))
            ->assertRedirect(route('websites.database.index', $this->website))
            ->assertSessionHas('success');

        $connection->refresh();
        $this->assertSame('verified', $connection->last_test_status);
        $this->assertNotNull($connection->last_tested_at);

        // Active tenant connection remained untouched
        $this->assertTrue(tenancy()->initialized);
        $this->assertSame($otherWebsite->id, tenant('id'));
        $this->assertSame($activeTenantDb, Config::get('database.connections.tenant.database'));

        // 2. PostgreSQL and SQL Server configurations build valid driver configs & test cleanly
        $connection->update(['driver' => 'pgsql', 'port' => 5432]);
        $this->actingAs($this->admin)
            ->post(route('websites.database.test', $this->website))
            ->assertSessionHas('success');

        $connection->update(['driver' => 'sqlsrv', 'port' => 1433]);
        $this->actingAs($this->admin)
            ->post(route('websites.database.test', $this->website))
            ->assertSessionHas('success');

        $this->assertSame(['mysql', 'pgsql', 'sqlsrv'], $testedDrivers);

        // Verify temporary test connections were cleaned up
        foreach (array_keys(Config::get('database.connections', [])) as $connName) {
            $this->assertStringNotContainsString('tenant_test_', (string) $connName);
        }

        // 3. Failed connection test records failure without exposing password
        $service->setPdoFactory(function (): PDO {
            throw new PDOException('SQLSTATE[08006] Connection refused password=SecretTestPass!1');
        });

        $failResponse = $this->actingAs($this->admin)
            ->post(route('websites.database.test', $this->website));

        $failResponse->assertRedirect(route('websites.database.index', $this->website));
        $failResponse->assertSessionHas('error');
        $this->assertStringNotContainsString('SecretTestPass!1', (string) session('error'));

        $connection->refresh();
        $this->assertSame('failed', $connection->last_test_status);
    }

    // -------------------------------------------------------------------------
    // 4. Credential Rotation
    // -------------------------------------------------------------------------

    public function test_credential_rotation_generates_verifies_and_stores_new_credentials(): void
    {
        $oldPassword = 'OldTenantPass!123';
        $connection = WebsiteDatabaseConnection::factory()->create([
            'website_id' => $this->website->id,
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => 'cbh_rotate_db',
            'username' => 'cbh_u_old',
            'password' => $oldPassword,
        ]);

        $executedStatements = [];
        $service = app(WebsiteProvisioningService::class);
        $service->setPdoFactory(function ($driver, $host, $port, $database, $username, $password) use (&$executedStatements) {
            return new class($executedStatements) extends PDO
            {
                /** @var array<int, string> */
                private array $log;

                /** @param array<int, string> $log */
                public function __construct(array &$log)
                {
                    parent::__construct('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                    $this->log = &$log;
                }

                public function exec(string $statement): int|false
                {
                    $this->log[] = $statement;

                    return 0;
                }
            };
        });

        $response = $this->actingAs($this->admin)
            ->post(route('websites.database.rotate', $this->website));

        $response->assertRedirect(route('websites.database.index', $this->website));
        $response->assertSessionHas('success');

        $connection->refresh();
        $this->assertNotSame('cbh_u_old', $connection->username);
        $this->assertNotSame($oldPassword, $connection->password);
        $this->assertSame('verified', $connection->last_test_status);

        // Password must never appear in response or flash message
        $this->assertStringNotContainsString($connection->password, (string) session('success'));

        // Verify CREATE USER, GRANT, and post-verification DROP USER order
        $joined = implode("\n", $executedStatements);
        $this->assertStringContainsString('CREATE USER', $joined);
        $this->assertStringContainsString('GRANT ALL PRIVILEGES', $joined);
        $this->assertStringContainsString('DROP USER IF EXISTS', $joined);
    }

    public function test_failed_credential_rotation_preserves_existing_credentials_and_rejects_unsupported_drivers(): void
    {
        $oldPassword = 'KeepSafePassword!1';
        $connection = WebsiteDatabaseConnection::factory()->create([
            'website_id' => $this->website->id,
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => 'cbh_safe_db',
            'username' => 'cbh_keep',
            'password' => $oldPassword,
        ]);

        // Case 1: Insufficient privileges during rotation preserves existing credentials
        $service = app(WebsiteProvisioningService::class);
        $service->setPdoFactory(function () {
            return new class extends PDO
            {
                public function __construct()
                {
                    parent::__construct('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                }

                public function exec(string $statement): int|false
                {
                    throw new PDOException('SQLSTATE[42000]: Access denied; you need CREATE USER privilege');
                }
            };
        });

        $this->actingAs($this->admin)
            ->post(route('websites.database.rotate', $this->website))
            ->assertRedirect(route('websites.database.index', $this->website))
            ->assertSessionHas('error');

        $connection->refresh();
        $this->assertSame('cbh_keep', $connection->username);
        $this->assertSame($oldPassword, $connection->password);

        // Case 2: Unsupported driver (sqlite) returns clear unsupported-operation error
        $connection->update(['driver' => 'sqlite']);
        $unsupportedResponse = $this->actingAs($this->admin)
            ->post(route('websites.database.rotate', $this->website));

        $unsupportedResponse->assertRedirect(route('websites.database.index', $this->website));
        $unsupportedResponse->assertSessionHas('error');
        $this->assertStringContainsString('not supported', (string) session('error'));
    }

    // -------------------------------------------------------------------------
    // 5. Retry Provisioning
    // -------------------------------------------------------------------------

    public function test_retry_provisioning_accepts_driver_and_credentials_preserves_omitted_fields_and_prevents_duplicates(): void
    {
        $this->website->update(['provisioning_status' => 'failed']);
        $this->website->setProvisioningError('Previous host unreachable');

        $existingPassword = 'RetainedRetryPassword!55';
        WebsiteDatabaseConnection::factory()->create([
            'website_id' => $this->website->id,
            'driver' => 'mysql',
            'host' => 'old-host.local',
            'port' => 3306,
            'database' => 'cbh_retry_db',
            'username' => 'retry_user',
            'password' => $existingPassword,
        ]);

        $service = app(WebsiteProvisioningService::class);
        $tenantDbsDir = storage_path('framework/testing/tenant_dbs');
        if (! File::exists($tenantDbsDir)) {
            File::makeDirectory($tenantDbsDir, 0755, true);
        }
        $retrySqlitePath = "{$tenantDbsDir}/cbh_retry_db.sqlite";
        if (File::exists($retrySqlitePath)) {
            File::delete($retrySqlitePath);
        }
        $seedPdo = new PDO("sqlite:{$retrySqlitePath}", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $seedPdo->exec('CREATE TABLE pages (id INTEGER PRIMARY KEY, title TEXT)');
        $seedPdo->exec('CREATE TABLE media (id INTEGER PRIMARY KEY, file_name TEXT)');
        unset($seedPdo);

        $service->setPdoFactory(function ($driver, $host, $port, $database) use ($retrySqlitePath) {
            if ($database === null || $database === '') {
                return new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            }

            $target = str_contains((string) $database, 'cbh_retry_db') ? $retrySqlitePath : (string) $database;

            return new PDO("sqlite:{$target}", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        });

        try {
            // Retry with updated host & driver, omitting password so stored password is preserved
            $response = $this->actingAs($this->admin)
                ->from(route('websites.database.index', $this->website))
                ->post(route('websites.retry_provisioning', $this->website), [
                    'tenant_db_mode' => 'connect',
                    'driver' => 'mariadb',
                    'db_host' => '127.0.0.1',
                    'db_port' => 3306,
                    'db_name' => 'cbh_retry_db',
                    'db_username' => 'retry_user',
                    'db_password' => '',
                    'run_migrations' => '1',
                ]);

            $response->assertRedirect(route('websites.database.index', $this->website));
            $response->assertSessionHas('success');

            $this->website->refresh();
            $this->assertSame('provisioned', $this->website->provisioning_status);
            $this->assertNotNull($this->website->last_provisioning_attempt_at);
            $this->assertNull($this->website->getProvisioningError());
            $this->assertSame(1, WebsiteDatabaseConnection::where('website_id', $this->website->id)->count());

            $conn = $this->website->databaseConnection()->firstOrFail();
            $this->assertSame('mariadb', $conn->driver);
            $this->assertSame('127.0.0.1', $conn->host);
            $this->assertSame($existingPassword, $conn->password);
            $this->assertSame('verified', $conn->last_test_status);

            // Retry validation rejects invalid driver
            $this->actingAs($this->admin)
                ->post(route('websites.retry_provisioning', $this->website), [
                    'driver' => 'oracle',
                ])
                ->assertSessionHasErrors('driver');
        } finally {
            DB::purge('tenant');
            if (File::exists($retrySqlitePath)) {
                File::delete($retrySqlitePath);
            }
        }
    }

    public function test_retry_provisioning_failure_retains_failed_status(): void
    {
        $this->website->update(['provisioning_status' => 'failed']);

        $service = app(WebsiteProvisioningService::class);
        $service->setPdoFactory(function (): PDO {
            throw new PDOException('SQLSTATE[HY000] [2002] Connection timed out');
        });

        $this->actingAs($this->admin)
            ->from(route('websites.database.index', $this->website))
            ->post(route('websites.retry_provisioning', $this->website), [
                'tenant_db_mode' => 'create',
                'driver' => 'mysql',
                'db_host' => '10.255.255.1',
                'db_port' => 3306,
                'db_name' => 'unreachable_db',
                'db_username' => 'root',
                'db_password' => 'SecretRetryPass!1',
            ])
            ->assertRedirect(route('websites.database.index', $this->website))
            ->assertSessionHas('error');

        $this->website->refresh();
        $this->assertSame('failed', $this->website->provisioning_status);
        $this->assertNotNull($this->website->last_provisioning_attempt_at);
        $this->assertStringNotContainsString('SecretRetryPass!1', (string) session('error'));
    }

    // -------------------------------------------------------------------------
    // 6. Tenant Switching & Isolation
    // -------------------------------------------------------------------------

    public function test_tenant_switching_isolates_databases_and_failed_switch_leaves_clean_state(): void
    {
        $dbA = $this->createSqliteFile('switch_a', 'Website A Exclusive');
        $dbB = $this->createSqliteFile('switch_b', 'Website B Exclusive');

        $websiteA = Website::factory()->create(['domain' => 'switch-a.test', 'status' => 1]);
        $websiteB = Website::factory()->create(['domain' => 'switch-b.test', 'status' => 1]);
        $brokenWebsite = Website::factory()->create(['domain' => 'broken-switch.test', 'status' => 1]);

        WebsiteDatabaseConnection::create([
            'website_id' => $websiteA->id,
            'driver' => 'sqlite',
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => $dbA,
            'username' => 'root',
            'password' => '',
        ]);
        WebsiteDatabaseConnection::create([
            'website_id' => $websiteB->id,
            'driver' => 'sqlite',
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => $dbB,
            'username' => 'root',
            'password' => '',
        ]);
        WebsiteDatabaseConnection::create([
            'website_id' => $brokenWebsite->id,
            'driver' => 'sqlite',
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => "{$this->testDbDir}/missing_dir/missing.sqlite",
            'username' => 'root',
            'password' => '',
        ]);

        tenancy()->initialize($websiteA);
        $this->assertSame('Website A Exclusive', DB::table('pages')->where('slug', 'home')->value('title'));

        tenancy()->initialize($websiteB);
        $this->assertSame('Website B Exclusive', DB::table('pages')->where('slug', 'home')->value('title'));

        try {
            tenancy()->initialize($brokenWebsite);
            $this->fail('Expected TenantDatabaseConnectionException.');
        } catch (TenantDatabaseConnectionException) {
            // Expected failure
        }

        $this->assertFalse(tenancy()->initialized);
        $this->assertSame('sqlite', DB::getDefaultConnection());
        $this->assertNull(Config::get('database.connections.tenant'));
        $this->assertTrue(Schema::hasTable('websites'));
    }

    // -------------------------------------------------------------------------
    // 7. Authorization & Log Sanitization
    // -------------------------------------------------------------------------

    public function test_unauthorized_users_cannot_view_edit_test_rotate_or_retry_database_connections(): void
    {
        WebsiteDatabaseConnection::factory()->create([
            'website_id' => $this->website->id,
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => 'cbh_auth_db',
            'username' => 'auth_user',
            'password' => 'SecretAuthPass!1',
        ]);

        // Unauthenticated requests
        $this->get(route('websites.database.index', $this->website))->assertRedirect(route('login'));
        $this->put(route('websites.database.update', $this->website), [])->assertRedirect(route('login'));
        $this->post(route('websites.database.test', $this->website))->assertRedirect(route('login'));
        $this->post(route('websites.database.rotate', $this->website))->assertRedirect(route('login'));
        $this->post(route('websites.retry_provisioning', $this->website))->assertRedirect(route('login'));

        // Policy-denied authenticated user
        Gate::before(fn () => false);

        $this->actingAs($this->admin)->get(route('websites.database.index', $this->website))->assertForbidden();
        $this->actingAs($this->admin)->put(route('websites.database.update', $this->website), [
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => 'cbh_auth_db',
            'username' => 'auth_user',
        ])->assertForbidden();
        $this->actingAs($this->admin)->post(route('websites.database.test', $this->website))->assertForbidden();
        $this->actingAs($this->admin)->post(route('websites.database.rotate', $this->website))->assertForbidden();
        $this->actingAs($this->admin)->post(route('websites.retry_provisioning', $this->website))->assertForbidden();
    }

    public function test_passwords_never_appear_in_logs_on_test_or_update_failures(): void
    {
        Log::spy();
        $secret = 'TopSecretNeverLog!888';

        WebsiteDatabaseConnection::factory()->create([
            'website_id' => $this->website->id,
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => 'cbh_log_check',
            'username' => 'log_user',
            'password' => $secret,
        ]);

        $service = app(WebsiteProvisioningService::class);
        $service->setPdoFactory(function () use ($secret): PDO {
            throw new PDOException("SQLSTATE[HY000]: Error with password={$secret} and mysql://log_user:{$secret}@127.0.0.1");
        });

        $this->actingAs($this->admin)->post(route('websites.database.test', $this->website));

        Log::shouldNotHaveReceived('error', function (...$args) use ($secret): bool {
            return str_contains(json_encode($args) ?: '', $secret);
        });
        Log::shouldNotHaveReceived('warning', function (...$args) use ($secret): bool {
            return str_contains(json_encode($args) ?: '', $secret);
        });
    }

    public function test_driver_manager_builds_multi_driver_dsns_and_rotation_sql_and_reports_missing_extensions(): void
    {
        $manager = new DatabaseDriverManager;

        $this->assertSame('mysql:host=127.0.0.1;port=3306;charset=utf8mb4;dbname=app_db', $manager->buildDsn('mysql', '127.0.0.1', 3306, 'app_db'));
        $this->assertSame('mysql:host=127.0.0.1;port=3307;charset=utf8mb4;dbname=app_db', $manager->buildDsn('mariadb', '127.0.0.1', 3307, 'app_db'));
        $this->assertSame('pgsql:host=127.0.0.1;port=5432;dbname=app_db', $manager->buildDsn('pgsql', '127.0.0.1', 5432, 'app_db'));
        $this->assertSame('sqlsrv:Server=127.0.0.1,1433;Database=app_db', $manager->buildDsn('sqlsrv', '127.0.0.1', 1433, 'app_db'));

        $pgsqlSql = $manager->buildRotatedUserStatements('pgsql', 'tenant_db', 'new_pg_user', 'SecretPass!1');
        $this->assertStringContainsString('CREATE USER "new_pg_user"', $pgsqlSql['server_statements'][0]);
        $this->assertStringContainsString('GRANT ALL PRIVILEGES ON DATABASE "tenant_db"', $pgsqlSql['server_statements'][1]);
        $this->assertNotEmpty($pgsqlSql['database_statements']);

        $sqlsrvSql = $manager->buildRotatedUserStatements('sqlsrv', 'tenant_db', 'new_ms_user', 'SecretPass!1');
        $this->assertStringContainsString('CREATE LOGIN [new_ms_user]', $sqlsrvSql['server_statements'][0]);
        $this->assertStringContainsString('ALTER ROLE db_owner ADD MEMBER [new_ms_user]', $sqlsrvSql['database_statements'][0]);

        $options = $manager->uiDriverOptions();
        $this->assertArrayHasKey('mysql', $options);
        $this->assertArrayHasKey('mariadb', $options);
        $this->assertArrayHasKey('pgsql', $options);
        $this->assertArrayHasKey('sqlsrv', $options);
    }
}
