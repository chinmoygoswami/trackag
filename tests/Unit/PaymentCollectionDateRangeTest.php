<?php

namespace Tests\Unit;

use App\Services\PaymentCollectionDateRange;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\TestCase;

class PaymentCollectionDateRangeTest extends TestCase
{
    private $app;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app = require __DIR__.'/../../bootstrap/app.php';
        $this->app->make(Kernel::class)->bootstrap();
        restore_error_handler();
        restore_exception_handler();
        CarbonImmutable::setTestNow('2026-12-09');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        HandleExceptions::forgetApp();
        $this->app->flush();
        parent::tearDown();
    }

    private function resolve(array $query = [], bool $dashboard = true): array
    {
        return (new PaymentCollectionDateRange)->resolve(Request::create('/api/payment-collection-plans/dashboard', 'GET', $query), $dashboard);
    }

    public function test_presets_include_anchor_month_and_cross_years_correctly(): void
    {
        foreach ([
            ['last_3_months', '2026-10', '2026-12'],
            ['last_6_months', '2026-07', '2026-12'],
            ['last_12_months', '2026-01', '2026-12'],
        ] as [$filter, $from, $to]) {
            $range = $this->resolve(['date_filter' => $filter]);
            self::assertSame($from, $range['from_month']);
            self::assertSame($to, $range['to_month']);
        }
        $range = $this->resolve(['date_filter' => 'last_6_months', 'month' => '2026-02']);
        self::assertSame('2025-09', $range['from_month']);
        self::assertSame('2026-02-28', $range['end_date']);
        self::assertSame('2026-02', $range['selected_month']);
    }

    public function test_this_year_means_server_calendar_year_even_with_historical_anchor(): void
    {
        $range = $this->resolve(['date_filter' => 'this_year', 'month' => '2024-03']);
        self::assertSame('2026-01-01', $range['start_date']);
        self::assertSame('2026-12-31', $range['end_date']);
        self::assertSame('2026-01', $range['selected_month']);
    }

    public function test_custom_dates_use_existing_full_month_semantics_including_leap_year(): void
    {
        $range = $this->resolve(['date_filter' => 'custom', 'start_date' => '2024-02-15', 'end_date' => '2024-02-29']);
        self::assertSame('2024-02-01', $range['start_date']);
        self::assertSame('2024-02-29', $range['end_date']);
        self::assertSame('month', $range['granularity']);
        $range = $this->resolve(['date_filter' => 'custom', 'from_month' => '2025-07', 'to_month' => '2026-06']);
        self::assertSame('2025-07', $range['from_month']);
        self::assertSame('2026-06', $range['to_month']);
    }

    public function test_reset_preserves_legacy_defaults_and_explicit_report_ranges(): void
    {
        $dashboard = $this->resolve();
        self::assertSame('2026-10', $dashboard['from_month']);
        self::assertSame('2026-12', $dashboard['to_month']);
        $report = $this->resolve([], false);
        self::assertSame('2026-11', $report['from_month']);
        self::assertSame('2027-01', $report['to_month']);
        $report = $this->resolve(['from_month' => '2026-04', 'to_month' => '2026-09'], false);
        self::assertSame('2026-04', $report['from_month']);
        self::assertSame('2026-09', $report['to_month']);
    }

    public function test_report_defaults_do_not_overflow_at_month_end(): void
    {
        CarbonImmutable::setTestNow('2026-01-31');
        $range = $this->resolve([], false);
        self::assertSame('2025-12', $range['from_month']);
        self::assertSame('2026-02', $range['to_month']);
    }

    public function test_invalid_ambiguous_incomplete_and_overlong_ranges_are_rejected(): void
    {
        foreach ([
            ['date_filter' => 'unknown'],
            ['date_filter' => 'custom'],
            ['date_filter' => 'custom', 'start_date' => '2026-01-01'],
            ['date_filter' => 'custom', 'start_date' => '2026-02-30', 'end_date' => '2026-03-01'],
            ['date_filter' => 'custom', 'start_date' => '2026-06-20', 'end_date' => '2026-06-10'],
            ['date_filter' => 'custom', 'from_month' => '2025-12', 'to_month' => '2026-12'],
            ['date_filter' => 'custom', 'start_date' => '2026-01-01', 'end_date' => '2026-03-01', 'from_month' => '2026-01'],
            ['date_filter' => 'last_3_months', 'from_month' => '2026-01'],
            ['start_date' => '2026-01-01', 'end_date' => '2026-03-01'],
            ['from_month' => '2026-01'],
            ['date_filter' => 'last_12_months', 'month' => '1000-01'],
        ] as $query) {
            try {
                $this->resolve($query);
                self::fail('Invalid range accepted: '.json_encode($query));
            } catch (ValidationException $exception) {
                self::assertNotEmpty($exception->errors());
            }
        }
    }
}
