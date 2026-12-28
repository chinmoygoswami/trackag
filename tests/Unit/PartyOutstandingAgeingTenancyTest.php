<?php

namespace Tests\Unit;

use App\Http\Controllers\Api\PartyOutstandingReportController;
use App\Http\Controllers\PartyOutstandingAgeingController;
use App\Http\Middleware\TenantAuthenticate;
use App\Http\Middleware\EnsureTenantDatabase;
use App\Models\Tenant;
use App\Models\User;
use App\Providers\RouteServiceProvider;
use App\Services\PartyOutstandingAgeing;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\Schema\MySqlBuilder;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\TestCase;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Symfony\Component\HttpKernel\Exception\HttpException;

class PartyOutstandingAgeingTenancyTest extends TestCase
{
    private $app;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app = require __DIR__.'/../../bootstrap/app.php';
        $this->app->make(Kernel::class)->bootstrap();
        restore_error_handler();
        restore_exception_handler();
        DB::extend('ageing-test', fn ($config, $name) => new class(null, $config['database'], '', ['name' => $name]) extends MySqlConnection
        {
            public function getSchemaBuilder()
            {
                return new class($this) extends MySqlBuilder
                {
                    public function hasTable($table) { return $table === 'tally_invoice_outstandings'; }
                    public function hasColumn($table, $column) { return $column === 'master_id'; }
                };
            }

            public function select($query, $bindings = [], $useReadPdo = true)
            {
                $db = $this->getDatabaseName();
                $row = match (true) {
                    str_contains($query, 'reporting_to') => ['id' => 2],
                    str_contains($query, 'from `customers`') && in_array('web', $bindings, true) && ! in_array('mobile', $bindings, true) => ['id' => 1, 'user_id' => 2, 'party_code' => '007', 'agro_name' => $db.' party', 'state_id' => 3],
                    str_contains($query, 'from `users`') => ['id' => 2, 'name' => $db.' employee', 'state_id' => 3],
                    str_contains($query, 'from `states`') => ['id' => 3, 'name' => $db.' state'],
                    default => throw new \RuntimeException($query),
                };

                return [(object) $row];
            }

            public function cursor($query, $bindings = [], $useReadPdo = true)
            {
                yield (object) ['financial_year' => '2026-27', 'master_id' => '007', 'party_name' => 'Old name',
                    'invoice_date' => today()->subDays(31)->toDateString(), 'pending_amount' => $this->getDatabaseName() === 'company_a' ? '10.00' : '30.00'];
            }
        });
        foreach (['mysql', 'tenant'] as $name) {
            DB::purge($name);
            config(['database.connections.'.$name => ['driver' => 'ageing-test', 'database' => 'central']]);
        }
    }

    protected function tearDown(): void
    {
        tenancy()->tenant = null;
        DB::purge('tenant');
        DB::purge('mysql');
        HandleExceptions::forgetApp();
        $this->app->flush();
        parent::tearDown();
    }

    public function test_tenant_route_requires_domain_database_and_order_permission(): void
    {
        $provider = $this->app->getProvider(RouteServiceProvider::class);
        (new \ReflectionMethod($provider, 'mapTenantRoutes'))->invoke($provider);
        $route = $this->app['router']->getRoutes()->match(Request::create('http://company.example/admin/party-outstanding-report'));
        self::assertSame(['GET', 'HEAD'], $route->methods());
        foreach ([EnsureTenantDatabase::class, PreventAccessFromCentralDomains::class, 'admin', 'permission:view_order'] as $middleware) {
            self::assertContains($middleware, $route->gatherMiddleware());
        }
    }

    private function requestFor(string $database): Request
    {
        $request = Request::create('http://company.example/admin/party-outstanding-report');
        $request->setLaravelSession(new Store('test', new ArraySessionHandler(60)));
        $request->session()->put('logged_in_tenant_id', $database);
        $user = new class extends User {
            public function hasAnyRole(...$roles): bool { return false; }
        };
        $user->forceFill(['id' => 1]);
        $request->setUserResolver(fn () => $user);
        tenancy()->tenant = (new Tenant)->forceFill(['id' => $database, 'tenancy_db_name' => $database]);
        config(['database.default' => 'tenant', 'database.connections.tenant.database' => $database]);
        DB::purge('tenant');

        return $request;
    }

    public function test_mobile_report_route_and_filtered_tenant_results(): void
    {
        $route = $this->app['router']->getRoutes()->match(Request::create('/api/admin/party-outstanding-report', 'POST'));
        self::assertContains(TenantAuthenticate::class, $route->gatherMiddleware());
        self::assertContains('permission:view_order', $route->gatherMiddleware());
        $controller = new PartyOutstandingReportController;
        foreach (['company_a' => '10.00', 'company_b' => '30.00'] as $db => $expected) {
            $request = $this->requestFor($db);
            $request->merge(['state_id' => 3, 'user_id' => 2, 'party_id' => 1, 'search' => 'PARTY', 'financial_year' => '2026-27']);
            $data = $controller($request, new PartyOutstandingAgeing)->getData(true)['data'];
            self::assertSame($db.' party', $data['records'][0]['party_name']);
            self::assertSame('007', $data['records'][0]['master_id']);
            self::assertSame($expected, $data['records'][0]['days_31_60']);
            self::assertSame($expected, $data['grand_total']['pending_amount']);
            $request->merge(['user_id' => 999]);
            $empty = $controller($request, new PartyOutstandingAgeing)->getData(true)['data'];
            self::assertSame([], $empty['records']);
            self::assertSame('0.00', $empty['grand_total']['pending_amount']);
        }
    }

    public function test_mobile_totals_cover_all_filtered_pages(): void
    {
        $request = $this->requestFor('company_a');
        $request->merge(['page' => 2, 'per_page' => 1, 'state_id' => 3]);
        $report = $this->createMock(PartyOutstandingAgeing::class);
        $row = ['year' => '2026-27', 'master_id' => '007', 'party_id' => 1, 'party' => 'ABC',
            'employee_id' => 2, 'employee' => 'Sales', 'state_id' => 3, 'state' => 'Gujarat',
            'pending' => 100, 'buckets' => [100, 0, 0, 0, 0, 0, 0]];
        $report->method('forUser')->willReturn([$row, ['pending' => -5, 'buckets' => [-5, 0, 0, 0, 0, 0, 0]] + $row, ['state_id' => 4] + $row]);
        $data = (new PartyOutstandingReportController)($request, $report)->getData(true)['data'];
        self::assertSame(2, $data['pagination']['total']);
        self::assertSame(2, $data['records'][0]['sr_no']);
        self::assertSame('-0.05', $data['records'][0]['pending_amount']);
        self::assertSame('0.95', $data['grand_total']['days_1_30']);
    }

    public function test_mobile_report_rejects_mismatched_database(): void
    {
        $request = $this->requestFor('company_a');
        config(['database.connections.tenant.database' => 'company_b']);
        $this->expectException(HttpException::class);
        (new PartyOutstandingReportController)($request, new PartyOutstandingAgeing);
    }

    public function test_same_ids_on_separate_databases_never_mix(): void
    {
        $report = new PartyOutstandingAgeing;
        foreach (['company_a', 'company_b', 'company_a'] as $db) {
            $rows = (new PartyOutstandingAgeingController)($this->requestFor($db), $report)->getData()['rows'];
            self::assertCount(1, $rows);
            self::assertSame($db.' party', $rows[0]['party']);
            self::assertSame($db.' employee', $rows[0]['employee']);
            self::assertSame($db.' state', $rows[0]['state']);
            self::assertSame($db === 'company_a' ? 1000 : 3000, $rows[0]['buckets'][1]);
        }
    }

    public function test_central_request_uses_central_data_and_rejects_residual_tenancy(): void
    {
        $request = $this->requestFor('company_a');
        $request->headers->set('host', 'localhost');
        $tenant = tenancy()->tenant;
        tenancy()->tenant = null;
        config(['database.default' => 'mysql']);
        $controller = new PartyOutstandingAgeingController;
        $rows = $controller($request, new PartyOutstandingAgeing)->getData()['rows'];
        self::assertSame('central party', $rows[0]['party']);
        tenancy()->tenant = $tenant;
        $this->expectException(HttpException::class);
        $controller($request, new PartyOutstandingAgeing);
    }

    public function test_inconsistent_tenant_context_is_rejected(): void
    {
        foreach (['session', 'database', 'default'] as $mismatch) {
            $request = $this->requestFor('company_a');
            match ($mismatch) {
                'session' => $request->session()->put('logged_in_tenant_id', 'company_b'),
                'database' => config(['database.connections.tenant.database' => 'company_b']),
                'default' => config(['database.default' => 'mysql']),
            };
            try {
                (new PartyOutstandingAgeingController)($request, new PartyOutstandingAgeing);
                self::fail('Unexpected access with mismatched '.$mismatch);
            } catch (HttpException $exception) {
                self::assertSame(403, $exception->getStatusCode());
            }
        }
    }
}
