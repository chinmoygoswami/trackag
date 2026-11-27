<?php

namespace Tests\Unit;

use App\Http\Controllers\Api\PartyPerformanceController;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\MySqlConnection;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\TestCase;

class PartyPerformanceAccessTest extends TestCase
{
    private $app;
    public static array $queries = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->app = require __DIR__.'/../../bootstrap/app.php';
        $this->app->make(Kernel::class)->bootstrap();
        restore_error_handler();
        restore_exception_handler();
        self::$queries = [];
        DB::extend('performance-access-test', fn ($config) => new class(null, 'test') extends MySqlConnection {
            public function select($query, $bindings = [], $useReadPdo = true)
            {
                PartyPerformanceAccessTest::$queries[] = [$query, $bindings];
                if (str_contains($query, 'select `id` from `users`')) {
                    return [(object) ['id' => 20]];
                }
                return [];
            }
        });
        DB::purge('mysql');
        config(['database.connections.mysql' => ['driver' => 'performance-access-test', 'database' => 'test']]);
    }

    protected function tearDown(): void
    {
        DB::purge('mysql');
        HandleExceptions::forgetApp();
        $this->app->flush();
        parent::tearDown();
    }

    private function runReport(bool $admin, array $filters = []): array
    {
        $user = new class extends User {
            public bool $admin = false;
            public function hasAnyRole(...$roles): bool { return $this->admin; }
        };
        $user->forceFill(['id' => 10, 'state_id' => 5]);
        $user->admin = $admin;
        $request = Request::create('/api/admin/party-performance', 'GET', $filters);
        $request->setUserResolver(fn () => $user);
        return (new PartyPerformanceController)->index($request)->getData(true);
    }

    public function test_own_and_direct_report_scope_applies_to_items_and_dropdowns(): void
    {
        $result = $this->runReport(false);
        self::assertNull($result['data']['selected_filters']['employee_id']);
        self::assertNull($result['data']['selected_filters']['state_id']);
        $customers = array_values(array_filter(self::$queries, fn ($q) => str_contains($q[0], 'from `customers`')));
        self::assertCount(2, $customers);
        foreach ($customers as [$sql, $bindings]) {
            self::assertStringContainsString('`user_id` in (?, ?)', $sql);
            self::assertSame([20, 10], $bindings);
        }
        $reportQuery = self::$queries[0];
        self::assertStringContainsString('`reporting_to` = ?', $reportQuery[0]);
        self::assertSame([10], $reportQuery[1]);
        $states = array_values(array_filter(self::$queries, fn ($q) => str_contains($q[0], 'from `states`')))[0];
        self::assertStringContainsString('select `state_id` from `users`', $states[0]);
        self::assertSame([1, 20, 10], $states[1]);
    }

    public function test_requested_employee_cannot_bypass_team_scope(): void
    {
        $this->runReport(false, ['employee_id' => 999, 'state_id' => 8]);
        foreach (self::$queries as [$sql, $bindings]) {
            if (str_contains($sql, 'from `customers`')) {
                self::assertStringContainsString('`user_id` in (?, ?)', $sql);
                self::assertStringContainsString('`user_id` = ?', $sql);
                self::assertSame([20, 10, 8, 999], $bindings);
            }
        }
    }

    public function test_admin_keeps_unrestricted_access(): void
    {
        $this->runReport(true);
        foreach (self::$queries as [$sql, $bindings]) {
            if (str_contains($sql, 'from `customers`')) {
                self::assertStringNotContainsString('`user_id` in', $sql);
                self::assertSame([], $bindings);
            }
        }
    }
}
