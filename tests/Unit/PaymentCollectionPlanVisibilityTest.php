<?php

namespace Tests\Unit;

use App\Http\Controllers\PaymentCollectionPlanController;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\MySqlConnection;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\TestCase;

class PaymentCollectionPlanVisibilityTest extends TestCase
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
        DB::extend('collection-visibility-test', fn () => new class(null, 'test') extends MySqlConnection
        {
            public function select($query, $bindings = [], $useReadPdo = true)
            {
                PaymentCollectionPlanVisibilityTest::$queries[] = [$query, $bindings];
                if (str_contains($query, 'from `payment_collection_plans`')) {
                    return str_contains($query, 'count(*)') ? [(object) ['aggregate' => 0]] : [];
                }
                if (str_contains($query, 'from `users`')) {
                    $users = [
                        (object) ['id' => 10, 'name' => 'Own employee', 'reporting_to' => null, 'company_id' => 1],
                        (object) ['id' => 99, 'name' => 'Other employee', 'reporting_to' => null, 'company_id' => 1],
                    ];

                    return str_contains($query, '`reporting_to` = ?') ? [$users[0]] : $users;
                }
                if (str_contains($query, 'from `customers`')) {
                    $customers = array_map(fn ($id, $owner) => (object) [
                        'id' => $id, 'agro_name' => 'Party '.$id, 'party_code' => 'P'.$id,
                        'user_id' => $owner, 'state_id' => 5,
                    ], [42, 43, 44], [10, 99, null]);

                    return str_contains($query, '`user_id` in') ? [$customers[0]] : $customers;
                }
                if (str_contains($query, 'from `tally_party_syncs`')) {
                    return array_map(fn ($id) => (object) ['master_id' => 'P'.$id, 'party_name' => 'Ledger '.$id], [42, 43, 44]);
                }
                if (str_contains($query, 'from `tally_opening_closings`')) {
                    return array_map(fn ($id, $amount) => (object) ['party_name' => 'Ledger '.$id, 'date' => '2026-11-27', 'closing_balance_amt' => $amount], [42, 43, 44], ['100.00', '200.00', '300.00']);
                }
                if (str_contains($query, 'from `states`')) {
                    return [(object) ['id' => 5, 'name' => 'State']];
                }

                return [];
            }
        });
        DB::purge('mysql');
        config(['database.connections.mysql' => ['driver' => 'collection-visibility-test', 'database' => 'test']]);
    }

    protected function tearDown(): void
    {
        DB::purge('mysql');
        HandleExceptions::forgetApp();
        $this->app->flush();
        parent::tearDown();
    }

    private function report(bool $subAdmin, array $filters = []): array
    {
        $user = new class extends User
        {
            public bool $subAdmin = false;

            public function hasRole($roles, ?string $guard = null): bool
            {
                return $this->subAdmin;
            }
        };
        $user->forceFill(['id' => 10, 'company_id' => 1]);
        $user->subAdmin = $subAdmin;
        $request = Request::create('/admin/payment-collection-plan', 'GET', $filters);
        $request->setUserResolver(fn () => $user);
        $controller = new class extends PaymentCollectionPlanController
        {
            protected function planStorageAvailable(): bool
            {
                return true;
            }

            protected function reportResponse(Request $request, array $data)
            {
                return $data;
            }
        };

        return $controller->index($request);
    }

    public function test_sub_admin_sees_all_active_parties_including_other_employees_and_unassigned(): void
    {
        $data = $this->report(true);
        self::assertSame([42, 43, 44], $data['customers']->modelKeys());
        self::assertSame([42, 43, 44], $data['parties']->getCollection()->pluck('id')->all());
        self::assertSame(3, $data['reportPartyCount']);
        self::assertEquals(600, $data['totals']['closing']);
        self::assertEqualsCanonicalizing([0, 10, 99], $data['employees']->keys()->all());
        self::assertSame('Unassigned', $data['employees'][0]);
        self::assertTrue($data['rows'][42]['can_submit']);
        self::assertFalse($data['rows'][43]['can_submit']);
        self::assertFalse($data['rows'][44]['can_submit']);
        foreach (self::$queries as [$sql, $bindings]) {
            if (str_contains($sql, 'from `customers`') && ! str_contains($sql, 'from `payment_collection_plans`')) {
                self::assertStringNotContainsString('`user_id` in', $sql);
                self::assertSame(['web', 1], $bindings);
            }
        }
    }

    public function test_regular_user_keeps_own_and_direct_report_scope(): void
    {
        $data = $this->report(false);
        self::assertSame([42], $data['customers']->modelKeys());
        self::assertSame(1, $data['reportPartyCount']);
        self::assertEquals(100, $data['totals']['closing']);
        foreach (self::$queries as [$sql, $bindings]) {
            if (str_contains($sql, 'from `customers`') && ! str_contains($sql, 'from `payment_collection_plans`')) {
                self::assertStringContainsString('`user_id` in (?)', $sql);
            }
        }
    }

    public function test_sub_admin_filters_and_groups_use_the_expanded_party_scope(): void
    {
        $data = $this->report(true, ['employee' => 99, 'view' => 'employee']);
        self::assertSame([43], $data['rows']->keys()->all());
        self::assertSame(1, $data['reportPartyCount']);
        self::assertSame('Other employee', $data['groups']->first()['name']);
        self::assertSame(1, $data['groups']->first()['count']);
    }

    public function test_sub_admin_can_filter_unassigned_parties(): void
    {
        $data = $this->report(true, ['employee' => 0]);
        self::assertSame([44], $data['rows']->keys()->all());
        self::assertSame(1, $data['reportPartyCount']);
        self::assertFalse($data['rows'][44]['can_submit']);
    }
}
