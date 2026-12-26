<?php

namespace Tests\Unit;

use App\Http\Controllers\Api\TallyController;
use App\Http\Middleware\EnsureTallyAccessToken;
use App\Http\Requests\Tally\InvoiceOutstandingRequest;
use App\Models\Tenant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\MySqlConnection;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class TallyInvoiceOutstandingApiTest extends TestCase
{
    private $app;

    public static array $records = [];

    public static array $writes = [];

    public static ?int $failAt = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app = require __DIR__.'/../../bootstrap/app.php';
        $this->app->make(Kernel::class)->bootstrap();
        restore_error_handler();
        restore_exception_handler();
        self::$records = self::$writes = [];
        self::$failAt = null;
        DB::extend('invoice-outstanding-test', fn ($config) => new class(null, $config['database']) extends MySqlConnection
        {
            public function transaction(\Closure $callback, $attempts = 1)
            {
                $before = TallyInvoiceOutstandingApiTest::$records;
                try {
                    return $callback($this);
                } catch (\Throwable $exception) {
                    TallyInvoiceOutstandingApiTest::$records = $before;
                    throw $exception;
                }
            }

            public function affectingStatement($query, $bindings = [])
            {
                TallyInvoiceOutstandingApiTest::$writes[] = [$this->getDatabaseName(), $query, $bindings];
                if (TallyInvoiceOutstandingApiTest::$failAt === count(TallyInvoiceOutstandingApiTest::$writes)) {
                    throw new RuntimeException('Private database failure details');
                }
                if ($query === 'delete from `tally_invoice_outstandings`') {
                    $count = count(TallyInvoiceOutstandingApiTest::$records[$this->getDatabaseName()] ?? []);
                    TallyInvoiceOutstandingApiTest::$records[$this->getDatabaseName()] = [];

                    return $count;
                }
                if (! preg_match('/^insert into `tally_invoice_outstandings` \((.*?)\) values/', $query, $matches)) {
                    throw new RuntimeException('Unexpected table mutation: '.$query);
                }
                $columns = array_map(fn ($column) => trim($column, ' `'), explode(',', $matches[1]));
                $record = array_combine($columns, array_slice($bindings, 0, count($columns)));
                $key = json_encode([$record['financial_year'], $record['invoice_no'], $record['party_name'], $record['bill_type']]);
                $existing = TallyInvoiceOutstandingApiTest::$records[$this->getDatabaseName()][$key] ?? null;
                if ($existing) {
                    $record['created_at'] = $existing['created_at'];
                }
                TallyInvoiceOutstandingApiTest::$records[$this->getDatabaseName()][$key] = $record;

                return 1;
            }
        });
        foreach (['mysql' => 'central', 'tenant' => 'tenant_a'] as $name => $database) {
            DB::purge($name);
            config(['database.connections.'.$name => ['driver' => 'invoice-outstanding-test', 'database' => $database]]);
        }
    }

    protected function tearDown(): void
    {
        tenancy()->tenant = null;
        DB::purge('mysql');
        DB::purge('tenant');
        HandleExceptions::forgetApp();
        $this->app->flush();
        parent::tearDown();
    }

    private function row(array $replace = []): array
    {
        return array_replace([
            'sr_no' => '1', 'financial_year' => '2026-27', 'invoice_date' => '2026-11-01', 'invoice_no' => 'INV-1001',
            'party_name' => 'Example Agro', 'bill_type' => 'Sales', 'bill_amount' => '50000.00', 'credit_amount' => '20000.00',
            'pending_amount' => '30000.00', 'due_on' => '2026-12-01', 'overdue_by' => 13,
        ], $replace);
    }

    public function test_delete_all_only_clears_selected_tenant_and_returns_deleted_count(): void
    {
        foreach (['tenant_a', 'tenant_b'] as $database) {
            tenancy()->tenant = (new Tenant)->forceFill(['id' => $database, 'tenancy_db_name' => $database]);
            $this->send([$this->row(), $this->row(['invoice_no' => 'INV-1002'])]);
        }
        $response = (new TallyController)->deleteInvoiceOutstanding();
        self::assertSame(200, $response->getStatusCode());
        self::assertSame([
            'status' => true, 'success' => true, 'count' => 2,
            'message' => 'Invoice outstanding data deleted successfully', 'data' => [],
        ], $response->getData(true));
        self::assertCount(2, self::$records['tenant_a']);
        self::assertSame([], self::$records['tenant_b']);
        self::assertSame(0, (new TallyController)->deleteInvoiceOutstanding()->getData(true)['count']);
        $route = $this->app['router']->getRoutes()->match(Request::create('/api/tally/invoice-outstanding', 'DELETE'));
        self::assertContains(EnsureTallyAccessToken::class, $route->gatherMiddleware());
    }

    public function test_delete_failure_preserves_records_and_hides_database_details(): void
    {
        $this->send([$this->row()]);
        self::$failAt = count(self::$writes) + 1;
        $response = (new TallyController)->deleteInvoiceOutstanding();
        self::assertSame(500, $response->getStatusCode());
        self::assertSame(['status' => false, 'message' => 'Something went wrong'], $response->getData(true));
        self::assertCount(1, self::$records['central']);
    }

    private function send(array $rows)
    {
        $request = new class extends InvoiceOutstandingRequest
        {
            public array $payload;

            public function validated($key = null, $default = null)
            {
                return $this->payload;
            }
        };
        $request->payload = ['Data' => $rows];

        return (new TallyController)->invoiceOutstanding($request);
    }

    public function test_batch_uses_existing_response_contract_and_does_not_recalculate_values(): void
    {
        // Store upstream values as-is even when they do not form an accounting equation.
        $row = $this->row(['pending_amount' => '123.45']);
        $response = $this->send([$row]);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['status' => true, 'success' => true, 'count' => 1, 'message' => 'Data received successfully', 'data' => []], $response->getData(true));
        $record = array_values(self::$records['central'])[0];
        self::assertSame('123.45', $record['pending_amount']);
        self::assertSame($row, json_decode($record['raw_payload'], true));
    }

    public function test_party_master_id_is_optional_and_does_not_change_invoice_identity(): void
    {
        $rules = (new InvoiceOutstandingRequest)->rules();
        $row = $this->row(['master_id' => '00123']);
        $this->send(Validator::make(['Data' => [$row]], $rules)->validate()['Data']);
        self::assertSame('00123', array_values(self::$records['central'])[0]['master_id']);
        $this->send([$this->row(['master_id' => '00456'])]);
        self::assertCount(1, self::$records['central']);
        self::assertSame('00456', array_values(self::$records['central'])[0]['master_id']);
        $this->send([$this->row(['master_id' => '00456', 'invoice_no' => 'INV-1002'])]);
        self::assertCount(2, self::$records['central']);
        foreach ([123, str_repeat('a', 256)] as $invalid) {
            self::assertTrue(Validator::make(['Data' => [$this->row(['master_id' => $invalid])]], $rules)->fails());
        }
    }

    public function test_resync_updates_same_identity_but_preserves_other_parties_years_and_bill_types(): void
    {
        $this->send([$this->row()]);
        $this->send([$this->row(['sr_no' => '9', 'credit_amount' => '25000.00', 'pending_amount' => '25000.00'])]);
        self::assertCount(1, self::$records['central']);
        self::assertSame('25000.00', array_values(self::$records['central'])[0]['pending_amount']);
        $response = $this->send([
            $this->row(['party_name' => 'Another Agro']),
            $this->row(['financial_year' => '2025-26']),
            $this->row(['bill_type' => 'Debit Note']),
        ]);
        self::assertCount(4, self::$records['central']);
        self::assertSame(3, $response->getData(true)['count']);
    }

    public function test_sql_failure_rolls_back_batch_and_does_not_expose_database_details(): void
    {
        self::$failAt = 2;
        $response = $this->send([$this->row(), $this->row(['invoice_no' => 'INV-1002'])]);
        self::assertSame([], self::$records);
        self::assertSame(500, $response->getStatusCode());
        self::assertSame(['status' => false, 'message' => 'Something went wrong'], $response->getData(true));
    }

    public function test_records_are_isolated_in_initialized_tenant_connections(): void
    {
        foreach (['tenant_a', 'tenant_b'] as $database) {
            tenancy()->tenant = (new Tenant)->forceFill(['id' => $database, 'tenancy_db_name' => $database]);
            self::assertSame(200, $this->send([$this->row()])->getStatusCode());
        }
        self::assertSame(['tenant_a', 'tenant_b'], array_keys(self::$records));
        self::assertCount(1, self::$records['tenant_a']);
        self::assertCount(1, self::$records['tenant_b']);
    }

    public function test_validation_accepts_more_than_one_thousand_invoices(): void
    {
        $payload = ['Data' => array_fill(0, 1001, $this->row())];
        self::assertTrue(Validator::make($payload, (new InvoiceOutstandingRequest)->rules())->passes());
    }

    public function test_validation_rejects_invalid_rows_and_accepts_optional_empty_fields(): void
    {
        $rules = (new InvoiceOutstandingRequest)->rules();
        self::assertTrue(Validator::make(['Data' => [$this->row(['sr_no' => null, 'due_on' => null, 'overdue_by' => null])]], $rules)->passes());
        foreach ([
            ['Data' => []], ['data' => [$this->row()]],
            ['Data' => [$this->row(['invoice_no' => ''])]],
            ['Data' => [$this->row(['invoice_date' => '2026-02-30'])]],
            ['Data' => [$this->row(['due_on' => 'not-a-date'])]],
            ['Data' => [$this->row(['bill_amount' => '1.123'])]],
            ['Data' => [$this->row(['credit_amount' => '10000000000000'])]],
            ['Data' => [$this->row(['overdue_by' => -1])]],
            ['Data' => [$this->row(['unexpected_field' => 'value'])]],
        ] as $payload) {
            self::assertTrue(Validator::make($payload, $rules)->fails(), json_encode($payload));
        }
        self::assertTrue(Validator::make(['Data' => [$this->row(['bill_amount' => '-100.00', 'credit_amount' => '0', 'pending_amount' => '0'])]], $rules)->passes());
    }

    public function test_route_uses_existing_tally_token_middleware_and_legacy_success_is_unchanged(): void
    {
        $route = $this->app['router']->getRoutes()->match(Request::create('/api/tally/invoice-outstanding', 'POST'));
        self::assertContains(EnsureTallyAccessToken::class, $route->gatherMiddleware());
        $method = new \ReflectionMethod(TallyController::class, 'successResponse');
        self::assertSame(0, $method->invoke(new TallyController)->getData(true)['count']);
    }

    public function test_form_request_returns_existing_tally_validation_envelope_before_writing(): void
    {
        $request = InvoiceOutstandingRequest::create('/api/tally/invoice-outstanding', 'POST', [
            'Data' => [$this->row(), $this->row(['invoice_no' => ''])],
        ]);
        $request->setContainer($this->app)->setRedirector($this->app['redirect']);
        try {
            $request->validateResolved();
            self::fail('Invalid batch accepted.');
        } catch (HttpResponseException $exception) {
            $response = $exception->getResponse();
            self::assertSame(422, $response->getStatusCode());
            self::assertSame(false, $response->getData(true)['status']);
            self::assertSame('Validation failed', $response->getData(true)['message']);
            self::assertArrayHasKey('Data.1.invoice_no', $response->getData(true)['errors']);
        }
        self::assertSame([], self::$writes);
    }
}
