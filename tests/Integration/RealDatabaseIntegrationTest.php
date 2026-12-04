<?php

namespace Tests\Integration;

use App\Exceptions\WebsiteProvisioningException;
use App\Models\Website;
use App\Services\DatabaseDriverManager;
use App\Services\WebsiteProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PDO;
use Tests\TestCase;
use Throwable;

class RealDatabaseIntegrationTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $createdDatabases = [];

    /** @var list<string> */
    private array $createdUsers = [];

    private string $host = '127.0.0.1';

    private int $port = 3306;

    private string $adminUser = 'root';

    private string $adminPassword = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->host = (string) env('CBH_INTEG_MYSQL_HOST', '127.0.0.1');
        $this->port = (int) env('CBH_INTEG_MYSQL_PORT', 3306);
        $this->adminUser = (string) env('CBH_INTEG_MYSQL_USER', 'root');
        $this->adminPassword = (string) env('CBH_INTEG_MYSQL_PASSWORD', '');
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        DB::purge('tenant');

        try {
            $pdo = $this->openAdminMysqlPdo();
            if ($pdo !== null) {
                foreach ($this->createdUsers as $user) {
                    $escUser = str_replace("'", "''", $user);
                    $pdo->exec("DROP USER IF EXISTS '{$escUser}'@'127.0.0.1'");
                    $pdo->exec("DROP USER IF EXISTS '{$escUser}'@'localhost'");
                    $pdo->exec("DROP USER IF EXISTS '{$escUser}'@'%'");
                }
                foreach ($this->createdDatabases as $db) {
                    $safeDb = str_replace('`', '``', $db);
                    $pdo->exec("DROP DATABASE IF EXISTS `{$safeDb}`");
                }
            }
        } catch (Throwable) {
            // Best-effort cleanup
        }

        parent::tearDown();
    }

    private function openAdminMysqlPdo(): ?PDO
    {
        if (! extension_loaded('pdo_mysql')) {
            return null;
        }

        try {
            return new PDO(
                "mysql:host={$this->host};port={$this->port};charset=utf8mb4",
                $this->adminUser,
                $this->adminPassword,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_TIMEOUT => 3,
                ]
            );
        } catch (Throwable) {
            return null;
        }
    }

    public function test_real_mysql_and_mariadb_provisioning_update_rotation_switching_and_cleanup(): void
    {
        $adminPdo = $this->openAdminMysqlPdo();
        if ($adminPdo === null) {
            $this->markTestSkipped('Local MySQL/MariaDB server is not reachable in this environment.');
        }

        $serverVersion = (string) $adminPdo->query('SELECT VERSION()')->fetchColumn();
        $this->assertNotSame('', $serverVersion);

        $service = app(WebsiteProvisioningService::class);
        $suffix = Str::lower(Str::random(6));
        $dbA = "cbh_integ_a_{$suffix}";
        $dbB = "cbh_integ_b_{$suffix}";
        $this->createdDatabases[] = $dbA;
        $this->createdDatabases[] = $dbB;

        $websiteA = Website::factory()->create(['website_name' => 'Integration Site A', 'domain' => "integ-a-{$suffix}.test"]);
        $websiteB = Website::factory()->create(['website_name' => 'Integration Site B', 'domain' => "integ-b-{$suffix}.test"]);

        // 1. Provision two real tenant databases (MySQL & MariaDB drivers)
        $connA = $service->provisionNewDatabase($websiteA, [
            'driver' => 'mysql',
            'host' => $this->host,
            'port' => $this->port,
            'database' => $dbA,
            'username' => $this->adminUser,
            'password' => $this->adminPassword,
        ]);

        $connB = $service->provisionNewDatabase($websiteB, [
            'driver' => 'mariadb',
            'host' => $this->host,
            'port' => $this->port,
            'database' => $dbB,
            'username' => $this->adminUser,
            'password' => $this->adminPassword,
        ]);

        $this->assertSame('provisioned', $websiteA->fresh()->provisioning_status);
        $this->assertSame('provisioned', $websiteB->fresh()->provisioning_status);
        $this->assertSame('verified', $connA->last_test_status);
        $this->assertSame('verified', $connB->last_test_status);

        // 2. Independent connection test against real server
        $testResult = $service->testStoredConnection($websiteA);
        $this->assertTrue($testResult['success']);

        // 3. Create restricted test user & verify credential update
        $restrictedUser = "cbh_rst_{$suffix}";
        $restrictedPass = 'RstPass!234';
        $this->createdUsers[] = $restrictedUser;

        $adminPdo->exec("CREATE USER IF NOT EXISTS '{$restrictedUser}'@'{$this->host}' IDENTIFIED BY '{$restrictedPass}'");
        $adminPdo->exec("GRANT ALL PRIVILEGES ON `{$dbA}`.* TO '{$restrictedUser}'@'{$this->host}'");
        $adminPdo->exec('FLUSH PRIVILEGES');

        $updateResult = $service->updateCredentials($websiteA, [
            'driver' => 'mysql',
            'host' => $this->host,
            'port' => $this->port,
            'database' => $dbA,
            'username' => $restrictedUser,
            'password' => $restrictedPass,
        ]);
        $this->assertTrue($updateResult['success']);
        $this->assertSame($restrictedUser, $websiteA->databaseConnection()->firstOrFail()->username);

        // 4. Credential rotation using privileged credentials to rotate restricted user
        $rotatedUser = "cbh_rot_{$suffix}";
        $this->createdUsers[] = $rotatedUser;

        $rotateResult = $service->rotateCredentials($websiteA, [
            'new_username' => $rotatedUser,
            'admin_username' => $this->adminUser,
            'admin_password' => $this->adminPassword,
            'drop_previous_user' => true,
        ]);
        $this->assertTrue($rotateResult['success'], $rotateResult['message']);

        $rotatedConn = $websiteA->databaseConnection()->firstOrFail();
        $this->assertSame($rotatedUser, $rotatedConn->username);
        $this->assertSame('verified', $rotatedConn->last_test_status);

        // 5. Real tenant switching & isolation across both real databases
        tenancy()->initialize($websiteA);
        $this->assertTrue(Schema::hasTable('pages'));
        DB::table('pages')->insert([
            'title' => 'Real MySQL Tenant A',
            'slug' => 'home-a',
            'page_type' => 'landing',
            'is_homepage' => 1,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        tenancy()->initialize($websiteB);
        $this->assertTrue(Schema::hasTable('pages'));
        $this->assertNull(DB::table('pages')->where('slug', 'home-a')->first());

        // 6. Connection cleanup restores central connection
        tenancy()->end();
        $this->assertFalse(tenancy()->initialized);
        $this->assertNull(Config::get('database.connections.tenant'));
        $this->assertArrayNotHasKey('tenant', DB::getConnections());
    }

    public function test_unavailable_postgresql_and_sqlsrv_extensions_are_reported_clearly(): void
    {
        $driverManager = app(DatabaseDriverManager::class);
        $service = app(WebsiteProvisioningService::class);

        if (! $driverManager->isExtensionLoaded('pgsql')) {
            try {
                $service->createPdo('pgsql', '127.0.0.1', 5432, 'postgres', 'postgres', '');
                $this->fail('Expected missing pdo_pgsql extension exception.');
            } catch (WebsiteProvisioningException $e) {
                $this->assertStringContainsString('pdo_pgsql', $e->getMessage());
            }
        } else {
            $this->assertTrue($driverManager->isExtensionLoaded('pgsql'));
        }

        if (! $driverManager->isExtensionLoaded('sqlsrv')) {
            try {
                $service->createPdo('sqlsrv', '127.0.0.1', 1433, 'master', 'sa', '');
                $this->fail('Expected missing pdo_sqlsrv extension exception.');
            } catch (WebsiteProvisioningException $e) {
                $this->assertStringContainsString('pdo_sqlsrv', $e->getMessage());
            }
        } else {
            $this->assertTrue($driverManager->isExtensionLoaded('sqlsrv'));
        }
    }
}
