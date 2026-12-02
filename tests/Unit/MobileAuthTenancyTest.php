<?php

namespace Tests\Unit;

use App\Http\Controllers\Api\ApiAuthController;
use App\Http\Middleware\TenantAuthenticate;
use App\Models\Company;
use App\Models\Tenant;
use App\Models\User;
use App\Services\MobileAuthTenancy;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\MySqlConnection;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\TestCase;

class MobileAuthTenancyTest extends TestCase
{
    private $app;
    public static array $queries = [];
    public static ?object $company = null;
    public static ?object $user = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app = require __DIR__.'/../../bootstrap/app.php';
        $this->app->make(Kernel::class)->bootstrap();
        restore_error_handler();
        restore_exception_handler();
        self::$queries = [];
        self::$user = null;
        self::$company = (object) ['id' => 1, 'code' => 'agrina', 'is_active' => 1,
            'validity_upto' => null, 'tenant_id' => 'tenant-a'];
        DB::extend('mobile-auth-test', function ($config) {
            return new class(null, $config['database']) extends MySqlConnection {
                public function select($query, $bindings = [], $useReadPdo = true)
                {
                    MobileAuthTenancyTest::$queries[] = [$this->getDatabaseName(), $query, $bindings];
                    if (str_contains($query, 'from `companies`')) {
                        return MobileAuthTenancyTest::$company ? [MobileAuthTenancyTest::$company] : [];
                    }
                    if (str_contains($query, 'from `tenants`')) {
                        return [(object) ['id' => 'tenant-a', 'data' => '{"tenancy_db_name":"tenant_agrina"}']];
                    }
                    if (str_contains($query, 'from `users`')) {
                        return MobileAuthTenancyTest::$user ? [MobileAuthTenancyTest::$user] : [];
                    }
                    return [];
                }

                public function insert($query, $bindings = [], $sequence = null)
                {
                    MobileAuthTenancyTest::$queries[] = [$this->getDatabaseName(), $query, $bindings];
                    return true;
                }

                public function getLastInsertId() { return 42; }

                public function affectingStatement($query, $bindings = [])
                {
                    MobileAuthTenancyTest::$queries[] = [$this->getDatabaseName(), $query, $bindings];
                    return 1;
                }
            };
        });
        config(['tenancy.database.central_connection' => 'auth-central',
            'database.connections.auth-central' => ['driver' => 'mobile-auth-test', 'database' => 'central'],
            'database.connections.tenant' => ['driver' => 'mobile-auth-test', 'database' => 'tenant_other']]);
        $this->app->instance('request', Request::create('https://other.trackag.in/api/login_new', 'POST', [
            'company_code' => 'agrina', 'company_mobile' => '1234567890', 'password' => 'test-password',
        ]));
        tenancy()->tenant = (new Tenant)->forceFill(['id' => 'other', 'tenancy_db_name' => 'tenant_other']);
    }

    protected function tearDown(): void
    {
        DB::purge('auth-central');
        DB::purge('tenant');
        tenancy()->tenant = null;
        HandleExceptions::forgetApp();
        $this->app->flush();
        parent::tearDown();
    }

    public function test_company_and_tenant_lookups_stay_central_on_another_tenant_hostname(): void
    {
        $service = new MobileAuthTenancy;
        $company = $service->company('agrina');
        $tenant = $service->tenant($company);
        self::assertSame('agrina', $company->code);
        self::assertSame('tenant_agrina', $tenant->tenancy_db_name);
        self::assertCount(2, self::$queries);
        self::assertSame(['central', 'central'], array_column(self::$queries, 0));
        self::assertSame('tenant_other', config('database.connections.tenant.database'));
    }

    public function test_explicit_and_initialized_tenant_models_reuse_the_existing_connection(): void
    {
        $connection = DB::connection('tenant');
        self::assertSame('tenant', (new User)->setConnection('tenant')->getConnectionName());
        self::assertSame('tenant', (new Company)->getConnectionName());
        self::assertSame('auth-central', (new \App\Models\CentralAuthCompany)->getConnectionName());
        self::assertSame($connection, DB::connection('tenant'));
    }

    public function test_mobile_login_preserves_company_rejections_and_response_contract(): void
    {
        self::$company->is_active = 0;
        $response = (new ApiAuthController)->login_new(request());
        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['success' => false, 'message' => 'Your company account has been deactivated.'], $response->getData(true));
        self::assertSame('central', self::$queries[0][0]);
    }

    public function test_expired_company_is_still_rejected_before_tenant_initialization(): void
    {
        self::$company->validity_upto = '2000-01-01';
        $response = (new ApiAuthController)->login_new(request());
        self::assertFalse($response->getData(true)['success']);
        self::assertStringContainsString('subscription has expired', $response->getData(true)['message']);
        self::assertCount(1, self::$queries);
    }

    public function test_middleware_uses_central_company_status_even_in_tenant_context(): void
    {
        self::$company->is_active = 0;
        request()->headers->set('X-Company-Code', 'agrina');
        $response = (new TenantAuthenticate)->handle(request(), function () {
            self::fail('An inactive company must not reach business endpoints.');
        });
        self::assertSame(403, $response->getStatusCode());
        self::assertSame('central', self::$queries[0][0]);
    }
    private function enableTenantBootstrap(): void
    {
        $this->app->instance('env', 'testing');
        config([
            'tenancy.bootstrappers' => [\Stancl\Tenancy\Bootstrappers\DatabaseTenancyBootstrapper::class],
            'tenancy.database.managers.mobile-auth-test' => \Stancl\Tenancy\TenantDatabaseManagers\MySQLDatabaseManager::class,
        ]);
    }

    public function test_successful_login_uses_selected_tenant_for_users_tokens_and_saves(): void
    {
        $this->enableTenantBootstrap();
        self::$user = (object) ['id' => 7, 'mobile' => '1234567890',
            'password' => password_hash('test-password', PASSWORD_BCRYPT), 'is_active' => 1];
        $response = (new ApiAuthController)->login_new(request());
        $body = $response->getData(true);
        self::assertSame(200, $response->getStatusCode());
        self::assertTrue($body['success']);
        self::assertStringStartsWith('42|', $body['data']['token']);
        self::assertSame(7, $body['data']['user']['id']);
        self::assertArrayNotHasKey('password', $body['data']['user']);
        self::assertArrayHasKey('role', $body['data']);
        self::assertSame('agrina', $body['data']['company']['code']);
        $tenantQueries = array_slice(self::$queries, 2);
        self::assertNotEmpty($tenantQueries);
        foreach ($tenantQueries as [$database]) {
            self::assertSame('tenant_agrina', $database);
        }
        self::assertTrue((bool) array_filter($tenantQueries, fn ($q) => str_starts_with($q[1], 'insert into `personal_access_tokens`')));
        self::assertTrue((bool) array_filter($tenantQueries, fn ($q) => str_starts_with($q[1], 'update `users`')));
    }

    public function test_wrong_password_does_not_revoke_tokens_or_update_user(): void
    {
        $this->enableTenantBootstrap();
        self::$user = (object) ['id' => 7, 'mobile' => '1234567890',
            'password' => password_hash('different-password', PASSWORD_BCRYPT), 'is_active' => 1];
        $body = (new ApiAuthController)->login_new(request())->getData(true);
        self::assertSame(['success' => false, 'message' => 'Invalid Mobile or Password.'], $body);
        foreach (self::$queries as [$database, $sql]) {
            self::assertStringStartsWith('select ', $sql);
        }
    }

}
