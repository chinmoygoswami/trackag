<?php

namespace Tests\Unit;

use App\Http\Controllers\Api\PaymentCollectionPlanController;
use App\Models\User;
use App\Services\PaymentCollectionDateRange;
use App\Services\PaymentCollectionDrafts;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\MySqlConnection;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PaymentCollectionPlanApiTest extends TestCase
{
    private $app;

    public static array $queries;

    public static bool $owned;

    public static bool $writable;

    public static object $plan;

    private string $draftDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app = require __DIR__.'/../../bootstrap/app.php';
        $this->app->make(Kernel::class)->bootstrap();
        restore_error_handler();
        restore_exception_handler();
        CarbonImmutable::setTestNow('2026-11-27');
        self::$queries = [];
        $this->draftDirectory = sys_get_temp_dir().'/collection-drafts-test-'.bin2hex(random_bytes(8));
        $this->app->instance(PaymentCollectionDrafts::class, new PaymentCollectionDrafts($this->draftDirectory));
        self::$owned = self::$writable = true;
        self::$plan = (object) [
            'id' => 7, 'customer_id' => 42, 'collection_month' => '2026-12-01',
            'planned_amount' => '0.00', 'pending_amount' => '25000.00',
            'outstanding_at_planning' => '50000.00', 'previous_month_end_outstanding' => null,
            'approved_at' => null, 'next_reviewer_id' => null, 'submitted_by' => null,
        ];
        DB::extend('collection-test', fn () => new class(null, 'test') extends MySqlConnection
        {
            public function transaction(\Closure $callback, $attempts = 1)
            {
                return $callback($this);
            }

            public function select($query, $bindings = [], $useReadPdo = true)
            {
                PaymentCollectionPlanApiTest::$queries[] = [$query, $bindings];
                if (str_contains($query, 'from `payment_collection_plans`')) {
                    return [clone PaymentCollectionPlanApiTest::$plan];
                }
                if (str_contains($query, 'from `customers`')) {
                    return PaymentCollectionPlanApiTest::$owned && ($bindings[0] ?? null) !== 999 ? [(object) ['id' => 42, 'party_code' => 'P42', 'agro_name' => 'Party']] : [];
                }
                throw new \RuntimeException('Unexpected query: '.$query);
            }

            public function affectingStatement($query, $bindings = [])
            {
                PaymentCollectionPlanApiTest::$queries[] = [$query, $bindings];

                return PaymentCollectionPlanApiTest::$writable ? 1 : 0;
            }
        });
        DB::purge('mysql');
        config(['database.connections.mysql' => ['driver' => 'collection-test', 'database' => 'test']]);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->draftDirectory);
        CarbonImmutable::setTestNow();
        DB::purge('mysql');
        HandleExceptions::forgetApp();
        $this->app->flush();
        parent::tearDown();
    }

    private function submit(array $input = [])
    {
        $request = Request::create('/api/payment-collection-plans', 'POST', array_replace([
            'customer_id' => 42, 'collection_month' => '2026-12', 'planned_amount' => '25000.00',
        ], $input));
        $request->headers->set('Accept', 'application/json');
        $user = new User;
        $user->forceFill(['id' => 10]);
        $request->setUserResolver(fn () => $user);
        // Schema readiness is independent of the workflow under test. No real database is used.
        $controller = new class extends PaymentCollectionPlanController
        {
            protected function draftStorageAvailable(): bool
            {
                return false;
            }

            protected function planStorageAvailable(): bool
            {
                return true;
            }
        };

        return $controller->store($request);
    }

    public function test_submission_uses_locked_ownership_and_returns_pending_snapshot(): void
    {
        $response = $this->submit();
        self::assertSame(200, $response->getStatusCode());
        $data = $response->getData(true)['data'];
        self::assertSame('pending', $data['status']);
        self::assertSame('0.00', $data['planned_amount']);
        self::assertSame('50000.00', $data['outstanding_at_planning']);
        [$sql, $bindings] = self::$queries[0];
        self::assertStringContainsString('`user_id` = ?', $sql);
        self::assertStringContainsString('for update', $sql);
        self::assertSame([42, 10, 'web', 1], $bindings);
        $update = array_values(array_filter(self::$queries, fn ($q) => str_starts_with($q[0], 'update')))[0];
        self::assertStringContainsString('`approved_at` is null', $update[0]);
        self::assertContains('25000.00', $update[1]);
        self::assertContains('50000.00', $update[1]);
    }

    public function test_other_users_or_inactive_parties_cannot_be_submitted(): void
    {
        self::$owned = false;
        $this->expectException(NotFoundHttpException::class);
        try {
            $this->submit();
        } finally {
            self::assertCount(1, self::$queries);
        }
    }

    public function test_current_month_is_rejected_before_any_database_write(): void
    {
        $this->expectException(ValidationException::class);
        try {
            $this->submit(['collection_month' => '2026-11']);
        } finally {
            self::assertSame([], self::$queries);
        }
    }

    public function test_negative_and_over_precision_amounts_are_rejected(): void
    {
        foreach (['-1', '1.123', '10000000000000', '1e3'] as $amount) {
            try {
                $this->submit(['planned_amount' => $amount]);
                self::fail('Invalid amount accepted: '.$amount);
            } catch (ValidationException $exception) {
                self::assertArrayHasKey('planned_amount', $exception->errors());
            }
        }
        self::assertSame([], self::$queries);
    }

    public function test_approved_and_forwarded_submissions_remain_locked(): void
    {
        self::$writable = false;
        foreach ([true, false] as $approved) {
            self::$plan->approved_at = $approved ? '2026-11-26 12:00:00' : null;
            try {
                $this->submit();
                self::fail('Locked plan accepted.');
            } catch (ValidationException $exception) {
                self::assertStringContainsString($approved ? 'already approved' : 'next approver', $exception->errors()['planned_amount'][0]);
            }
        }
    }

    private function review(bool $bulk = false)
    {
        self::$plan->submitted_by = 10;
        $request = Request::create('/api/payment-collection-plans/7/review', 'PATCH', $bulk
            ? ['plans' => [7 => '11111111-1111-4111-8111-111111111111']]
            : ['submission_version' => '11111111-1111-4111-8111-111111111111', 'planned_amount' => '25000.00', 'decision' => 'approve']);
        $user = new class extends User
        {
            public function hasRole($roles, ?string $guard = null): bool
            {
                return false;
            }
        };
        $user->forceFill(['id' => 20]);
        $request->setUserResolver(fn () => $user);
        $controller = new class extends PaymentCollectionPlanController
        {
            protected function draftStorageAvailable(): bool
            {
                return false;
            }

            protected function planStorageAvailable(): bool
            {
                return true;
            }
        };

        return $bulk ? $controller->bulkReview($request) : $controller->review($request, 7);
    }

    public function test_review_enforces_reviewer_scope_and_submission_version(): void
    {
        $result = $this->review()->getData(true);
        self::assertSame('approved', $result['data']['status']);
        [$sql, $bindings] = self::$queries[0];
        self::assertStringContainsString('`payment_collection_plans`.`next_reviewer_id` = ?', $sql);
        self::assertStringContainsString('`customers`.`user_id` = `payment_collection_plans`.`submitted_by`', $sql);
        self::assertContains(20, $bindings);
        $update = array_values(array_filter(self::$queries, fn ($q) => str_starts_with($q[0], 'update')))[0];
        self::assertStringContainsString('`submission_version` = ?', $update[0]);
        self::assertContains('11111111-1111-4111-8111-111111111111', $update[1]);
    }

    public function test_stale_review_is_rejected_and_bulk_reports_skipped(): void
    {
        self::$writable = false;
        try {
            $this->review();
            self::fail('Stale version accepted.');
        } catch (ValidationException $exception) {
            self::assertStringContainsString('submission has changed', $exception->errors()['planned_amount'][0]);
        }
        $result = $this->review(true)->getData(true);
        self::assertSame(0, $result['data']['approved']);
        self::assertSame(1, $result['data']['skipped']);
    }

    public function test_report_serializes_months_permissions_and_review_versions(): void
    {
        $request = Request::create('/api/payment-collection-plans');
        $controller = new class extends PaymentCollectionPlanController
        {
            protected function draftStorageAvailable(): bool
            {
                return false;
            }

            public function present(Request $request, array $data)
            {
                return $this->reportResponse($request, $data);
            }
        };
        $version = '11111111-1111-4111-8111-111111111111';
        $row = ['id' => 42, 'can_submit' => true, 'monthly' => collect([
            '2026-12' => ['approved' => false, 'forwarded' => false],
            '2026-11' => ['approved' => false, 'forwarded' => false],
            '2027-01' => ['approved' => false, 'forwarded' => true],
        ])];
        $data = [
            'parties' => new LengthAwarePaginator(collect([42 => $row]), 1, 30),
            'reviews' => collect([42 => collect(['2026-12-01' => (object) ['id' => 7, 'pending_amount' => '25000.00', 'submission_version' => $version]])]),
            'current' => CarbonImmutable::parse('2026-11-01'), 'filters' => [], 'view' => 'party',
            'months' => collect(['2026-12' => CarbonImmutable::parse('2026-12-01')]),
            'employees' => collect([10 => 'Employee']), 'states' => collect([5 => 'State']),
            'customers' => collect(), 'totals' => [], 'groups' => collect(), 'accuracy' => null,
            'reportPartyCount' => 1, 'pendingApprovalCount' => 1, 'usesReportingManager' => false,
        ];
        $result = $controller->present($request, $data)->getData(true)['data'];
        self::assertIsList($result['items']);
        self::assertSame('2026-12', $result['months'][0]['month']);
        self::assertSame($version, $result['items'][0]['monthly']['2026-12']['review']['submission_version']);
        self::assertTrue($result['items'][0]['monthly']['2026-12']['can_edit']);
        self::assertFalse($result['items'][0]['monthly']['2026-11']['can_edit']);
        self::assertFalse($result['items'][0]['monthly']['2027-01']['can_edit']);
        self::assertSame(1, $result['pagination']['total']);
        self::assertSame(10, $result['employees'][0]['id']);
    }

    private function dashboardData(string $search = '', int $page = 1, bool $withDraft = false, array $dateFilters = []): array
    {
        $request = Request::create('/api/payment-collection-plans/dashboard', 'GET', array_replace(['month' => '2026-12', 'search' => $search, 'page' => $page], $dateFilters));
        $request->attributes->set('collection_dashboard', true);
        $controller = new class extends PaymentCollectionPlanController
        {
            protected function draftStorageAvailable(): bool
            {
                return false;
            }

            public bool $withDraft = false;

            protected function visibleDrafts(Request $request, Collection $ids, ?CarbonImmutable $from, ?CarbonImmutable $to): Collection
            {
                return $this->withDraft ? collect(['1/2026-12' => (object) ['planned_amount' => '25000.00', 'updated_at' => '2026-11-28 09:00:00']]) : collect();
            }

            public function present(Request $request, array $data)
            {
                return $this->reportResponse($request, $data);
            }

            protected function partyCities(Collection $ids): Collection
            {
                return $ids->mapWithKeys(fn ($id) => [$id => 'Indore']);
            }
        };
        $controller->withDraft = $withDraft;
        $months = collect(['2026-12', '2026-11', '2026-10'])->mapWithKeys(fn ($key) => [$key => CarbonImmutable::parse($key.'-01')]);
        if ($dateFilters) {
            $range = app(PaymentCollectionDateRange::class)->resolve($request, true);
            $request->attributes->set('collection_date_range', $range);
            $request->attributes->set('collection_selected_month', $range['selected_month']);
            $months = collect();
            for ($month = CarbonImmutable::parse($range['to_month'].'-01'); $month->format('Y-m') >= $range['from_month']; $month = $month->subMonth()) {
                $months->put($month->format('Y-m'), $month);
            }
        }
        $rows = collect(range(1, 32))->map(fn ($id) => [
            'id' => $id, 'name' => $id === 32 ? 'Unique Agro' : 'Party '.$id, 'code' => 'P'.$id,
            'can_submit' => true, 'employee' => 'Employee', 'state' => 'State', 'closing' => '200.00',
            'monthly' => $months->map(fn () => [
                'monthly_outstanding' => '180.00', 'outstanding' => '200.00', 'planned' => $withDraft ? '0.00' : '100.00', 'actual' => $withDraft ? 0 : 150,
                'approved' => ! $withDraft, 'forwarded' => false, 'pending' => false, 'forwarded_amount' => null,
                'pending_approver' => 'Manager', 'own_pending_amount' => null,
            ]),
        ]);

        return $controller->present($request, [
            'parties' => new LengthAwarePaginator($rows->take(30), 32, 30),
            'rows' => $rows, 'detailRows' => $rows, 'to' => $months->first(), 'months' => $months,
            'reviews' => collect(), 'current' => CarbonImmutable::parse('2026-11-01'),
            'filters' => [], 'view' => 'party', 'employees' => collect(), 'states' => collect(), 'customers' => collect(),
            'totals' => [], 'groups' => collect(), 'accuracy' => null, 'reportPartyCount' => 32,
            'pendingApprovalCount' => 0, 'usesReportingManager' => false,
        ])->getData(true)['data'];
    }

    public function test_dashboard_totals_cover_all_pages_and_do_not_cap_achievement(): void
    {
        $data = $this->dashboardData('', 2);
        self::assertCount(2, $data['parties']);
        self::assertSame(6400, $data['summary']['total_outstanding']);
        self::assertSame(3200, $data['summary']['collection_target']);
        self::assertSame(4800, $data['summary']['collected_amount']);
        self::assertSame(0, $data['summary']['pending_collection']);
        self::assertSame(150, $data['summary']['achievement_percent']);
        self::assertSame('2026-10', $data['monthly_trend'][0]['month']);
        self::assertSame(6400, $data['footer_totals']['outstanding_amount']);
        self::assertSame(5760, $data['footer_totals']['monthly_outstanding']);
        self::assertSame('Indore', $data['parties'][0]['city']);
        self::assertFalse($data['parties'][0]['can_edit']);
    }

    public function test_dashboard_search_runs_before_pagination_and_filters_totals(): void
    {
        $data = $this->dashboardData('unique');
        self::assertSame(1, $data['pagination']['total']);
        self::assertSame(32, $data['parties'][0]['customer_id']);
        self::assertSame(100, $data['summary']['collection_target']);
        $empty = $this->dashboardData('no such party');
        self::assertSame([], $empty['parties']);
        self::assertNull($empty['summary']['monthly_outstanding']);
        self::assertNull($empty['summary']['achievement_percent']);
        self::assertSame(0, $empty['summary']['collection_target']);
    }

    public function test_bulk_save_uses_existing_submission_workflow_and_reports_partial_failure(): void
    {
        $request = Request::create('/api/payment-collection-plans/bulk-store', 'POST');
        $request->headers->set('Content-Type', 'application/json');
        $request->setJson(new InputBag(['plans' => [
            ['customer_id' => 42, 'collection_month' => '2026-12', 'planned_amount' => '25000.00'],
            ['customer_id' => 999, 'collection_month' => '2026-12', 'planned_amount' => '10.00'],
        ]]));
        $user = new User;
        $user->forceFill(['id' => 10]);
        $request->setUserResolver(fn () => $user);
        $controller = new class extends PaymentCollectionPlanController
        {
            protected function draftStorageAvailable(): bool
            {
                return false;
            }

            protected function planStorageAvailable(): bool
            {
                return true;
            }
        };
        $data = $controller->bulkStore($request)->getData(true)['data'];
        self::assertSame(1, $data['saved']);
        self::assertSame(1, $data['failed']);
        self::assertSame('pending', $data['results'][0]['data']['status']);
        self::assertSame(404, $data['results'][1]['status']);
    }

    private function savedDrafts(): array
    {
        $user = new User;
        $user->forceFill(['id' => 10]);

        return app(PaymentCollectionDrafts::class)->owned($user)->values()->all();
    }

    private function draftController(): PaymentCollectionPlanController
    {
        return new class extends PaymentCollectionPlanController
        {
            protected function planStorageAvailable(): bool
            {
                return true;
            }

            protected function draftStorageAvailable(): bool
            {
                return true;
            }
        };
    }

    private function draftRequest(array $input = [], int $userId = 10): Request
    {
        $request = Request::create('/api/payment-collection-plans', 'POST', array_replace([
            'customer_id' => 42, 'collection_month' => '2026-12', 'planned_amount' => '25000.00', 'save_as' => 'draft',
        ], $input));
        $user = new User;
        $user->forceFill(['id' => $userId]);
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    public function test_draft_save_is_private_and_never_writes_submitted_plans_or_snapshots(): void
    {
        $controller = $this->draftController();
        $data = $controller->store($this->draftRequest())->getData(true)['data'];
        self::assertSame('draft', $data['status']);
        self::assertSame('25000.00', $data['planned_amount']);
        $controller->store($this->draftRequest(['planned_amount' => '0']));
        self::assertCount(1, $this->savedDrafts());
        self::assertSame('0.00', $this->savedDrafts()[0]->planned_amount);
        self::assertFalse(collect(self::$queries)->contains(fn ($q) => str_starts_with($q[0], 'insert') || str_starts_with($q[0], 'update')));
        self::assertSame('0.00', self::$plan->planned_amount);
    }

    public function test_final_save_uses_existing_submission_and_removes_matching_private_draft(): void
    {
        $controller = $this->draftController();
        $controller->store($this->draftRequest());
        $result = $controller->store($this->draftRequest(['save_as' => 'final']))->getData(true);
        self::assertSame('pending', $result['data']['status']);
        self::assertSame('50000.00', $result['data']['outstanding_at_planning']);
        self::assertSame([], $this->savedDrafts());
        self::assertTrue(collect(self::$queries)->contains(fn ($q) => str_starts_with($q[0], 'update `payment_collection_plans`')));
    }

    public function test_final_with_a_different_amount_retains_a_newer_draft(): void
    {
        $controller = $this->draftController();
        $controller->store($this->draftRequest(['planned_amount' => '26000.00']));
        $controller->store($this->draftRequest(['save_as' => 'final']));
        self::assertCount(1, $this->savedDrafts());
        self::assertSame('26000.00', $this->savedDrafts()[0]->planned_amount);
    }

    public function test_draft_list_enforces_user_and_current_party_ownership_scope(): void
    {
        $controller = $this->draftController();
        $controller->store($this->draftRequest());
        $request = $this->draftRequest();
        $request->replace([]);
        $result = $controller->drafts($request)->getData(true)['data'];
        self::assertCount(1, $result['items']);
        $queries = array_filter(self::$queries, fn ($q) => str_contains($q[0], 'from `customers`') && ! str_contains($q[0], 'for update'));
        $sql = array_values($queries)[0][0];
        self::assertStringContainsString('`user_id` = ?', $sql);
        self::assertStringContainsString('`id` in (?)', $sql);
        self::assertStringContainsString('`is_active` = ?', $sql);
        $other = $this->draftRequest([], 20);
        $other->replace([]);
        self::assertSame([], $controller->drafts($other)->getData(true)['data']['items']);
    }

    public function test_locked_plans_and_past_months_reject_drafts_without_writes(): void
    {
        $controller = $this->draftController();
        foreach (['past', 'approved', 'forwarded'] as $case) {
            self::$plan->approved_at = $case === 'approved' ? '2026-11-27' : null;
            self::$plan->next_reviewer_id = $case === 'forwarded' ? 20 : null;
            self::$plan->submitted_by = $case === 'forwarded' ? 10 : null;
            try {
                $controller->store($this->draftRequest($case === 'past' ? ['collection_month' => '2026-11'] : []));
                self::fail('Locked draft accepted.');
            } catch (ValidationException $exception) {
                self::assertNotEmpty($exception->errors());
            }
        }
        self::assertSame([], $this->savedDrafts());
    }

    public function test_unowned_party_cannot_be_saved_as_draft(): void
    {
        self::$owned = false;
        $this->expectException(NotFoundHttpException::class);
        try {
            $this->draftController()->store($this->draftRequest());
        } finally {
            self::assertSame([], $this->savedDrafts());
        }
    }

    public function test_failed_final_keeps_saved_draft(): void
    {
        $controller = $this->draftController();
        $controller->store($this->draftRequest());
        self::$writable = false;
        $this->expectException(ValidationException::class);
        try {
            $controller->store($this->draftRequest(['save_as' => 'final']));
        } finally {
            self::assertCount(1, $this->savedDrafts());
        }
    }

    public function test_dashboard_prefills_private_drafts_without_changing_approved_totals(): void
    {
        $data = $this->dashboardData('', 1, true);
        self::assertSame('draft', $data['parties'][0]['status']);
        self::assertSame('not_planned', $data['parties'][0]['submission_status']);
        self::assertNull($data['parties'][0]['submitted_amount']);
        self::assertSame('25000.00', $data['parties'][0]['input_amount']);
        self::assertTrue($data['parties'][0]['has_draft']);
        self::assertTrue($data['parties'][0]['can_edit']);
        self::assertSame(0, $data['summary']['collection_target']);
        self::assertSame(0, $data['summary']['collected_amount']);
        self::assertSame(0, $data['footer_totals']['collection_plan']);
        self::assertNull($data['parties'][1]['draft_amount']);
    }

    public function test_bulk_drafts_use_private_storage_and_report_row_failures(): void
    {
        $request = $this->draftRequest();
        $request->replace(['save_as' => 'draft', 'plans' => [
            ['customer_id' => 42, 'collection_month' => '2026-12', 'planned_amount' => '25000.00'],
            ['customer_id' => 999, 'collection_month' => '2026-12', 'planned_amount' => '100.00'],
        ]]);
        $data = $this->draftController()->bulkStore($request)->getData(true)['data'];
        self::assertSame(1, $data['saved']);
        self::assertSame(1, $data['failed']);
        self::assertSame('draft', $data['results'][0]['data']['status']);
        self::assertSame(404, $data['results'][1]['status']);
        self::assertFalse(collect(self::$queries)->contains(fn ($q) => str_starts_with($q[0], 'update `payment_collection_plans`')));
    }

    public function test_draft_save_reports_unavailable_storage_without_running_submission(): void
    {
        $controller = new class extends PaymentCollectionPlanController
        {
            protected function planStorageAvailable(): bool
            {
                return true;
            }

            protected function draftStorageAvailable(): bool
            {
                return false;
            }
        };
        try {
            $controller->store($this->draftRequest());
            self::fail('Unavailable draft file storage accepted.');
        } catch (HttpResponseException $exception) {
            self::assertSame(503, $exception->getResponse()->getStatusCode());
        }
        self::assertSame([], self::$queries);
    }

    public function test_file_drafts_survive_service_restart_and_are_isolated_between_tenants(): void
    {
        $this->draftController()->store($this->draftRequest());
        $user = new User;
        $user->forceFill(['id' => 10]);
        $restarted = new PaymentCollectionDrafts($this->draftDirectory);
        self::assertSame('25000.00', $restarted->owned($user)->first()->planned_amount);
        $otherTenant = new class($this->draftDirectory) extends PaymentCollectionDrafts
        {
            public function connection(): ConnectionInterface
            {
                return new MySqlConnection(null, 'other_company');
            }
        };
        self::assertTrue($otherTenant->owned($user)->isEmpty());
        self::assertCount(1, glob($this->draftDirectory.'/*.json'));
    }

    public function test_dashboard_range_totals_are_additive_and_preserve_monthly_cards(): void
    {
        $data = $this->dashboardData('', 1, false, ['date_filter' => 'last_6_months']);
        self::assertCount(6, $data['monthly_trend']);
        self::assertSame('2026-07', $data['date_range']['from_month']);
        self::assertSame('last_6_months', $data['filters']['date_filter']);
        self::assertSame(19200, $data['range_summary']['collection_target']);
        self::assertSame(3200, $data['summary']['collection_target']);
        self::assertSame(600, $data['parties'][0]['range_totals']['collection_target']);
        self::assertSame('2026-12', $data['selected_month']);
    }

    public function test_custom_dashboard_range_keeps_selected_month_inside_range(): void
    {
        $data = $this->dashboardData('', 1, false, [
            'date_filter' => 'custom', 'start_date' => '2026-10-15', 'end_date' => '2026-11-10',
        ]);
        self::assertCount(2, $data['monthly_trend']);
        self::assertSame('2026-10-01', $data['date_range']['start_date']);
        self::assertSame('2026-11-30', $data['date_range']['end_date']);
        self::assertSame('2026-11', $data['selected_month']);
        self::assertSame('November 2026', $data['month_label']);
        self::assertSame(6400, $data['range_summary']['collection_target']);
    }
}
