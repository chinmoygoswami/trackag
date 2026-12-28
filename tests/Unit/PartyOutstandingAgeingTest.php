<?php

namespace Tests\Unit;

use App\Services\PartyOutstandingAgeing;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class PartyOutstandingAgeingTest extends TestCase
{
    private function invoice(int $days, string $amount = '1.00', array $fields = []): object
    {
        return (object) ($fields + [
            'master_id' => '007', 'party_name' => 'Previous name', 'financial_year' => '2026-2027',
            'pending_amount' => $amount,
            'invoice_date' => CarbonImmutable::parse('2026-12-01')->subDays($days)->toDateString(),
        ]);
    }

    private function customer(int $id = 7): object
    {
        return (object) [
            'id' => $id, 'party_code' => '00'.$id, 'agro_name' => 'ABC Agro Center',
            'user_id' => $id, 'user' => (object) ['name' => 'Chinmoy'], 'state' => (object) ['name' => 'Gujarat'],
        ];
    }

    private function rows(array $invoices, array $customers, ?array $ids = null): array
    {
        return (new PartyOutstandingAgeing)->rows($invoices, $customers, $ids, CarbonImmutable::parse('2026-12-01'));
    }

    public function test_master_id_maps_renamed_party_and_reconciles_example_in_paise(): void
    {
        $rows = $this->rows([
            $this->invoice(30, '50000.00'), $this->invoice(61, '25000.00'),
            $this->invoice(150, '300000.00'), $this->invoice(181, '125000.00'),
        ], [$this->customer()], [7]);
        self::assertCount(1, $rows);
        self::assertSame('ABC Agro Center', $rows[0]['party']);
        self::assertSame('Chinmoy', $rows[0]['employee']);
        self::assertSame('Gujarat', $rows[0]['state']);
        self::assertSame(50000000, $rows[0]['pending']);
        self::assertSame([5000000, 0, 2500000, 0, 30000000, 0, 12500000], $rows[0]['buckets']);
    }

    public function test_new_party_without_code_uses_unique_name_and_assigned_employee(): void
    {
        $party = $this->customer();
        $party->party_code = null;
        $invoice = $this->invoice(31, '22.50', ['party_name' => ' abc   agro center ']);
        $rows = $this->rows([$invoice], [$party], [7]);
        self::assertSame('ABC Agro Center', $rows[0]['party']);
        self::assertSame('Chinmoy', $rows[0]['employee']);
        self::assertSame(2250, $rows[0]['pending']);
        self::assertSame([], $this->rows([$invoice], [$party], [8]));
        self::assertSame([], $this->rows([$invoice], [$party, $this->customer(8)], [7]));
    }

    public function test_boundaries_and_years(): void
    {
        $invoices = array_map(fn ($days) => $this->invoice($days), [0,30,31,60,61,90,91,120,121,150,151,180,181]);
        $invoices[] = $this->invoice(1, '2.00', ['financial_year' => '2025-2026']);
        $rows = $this->rows($invoices, [$this->customer()]);
        self::assertCount(2, $rows);
        self::assertSame([200,200,200,200,200,200,100], $rows[0]['buckets']);
    }

    public function test_invoice_date_controls_age_even_with_conflicting_due_dates_and_overdue_days(): void
    {
        $rows = $this->rows([
            $this->invoice(61, '-0.25', ['overdue_by' => 0, 'due_on' => '2026-12-10']), $this->invoice(1, '1.50', ['overdue_by' => 181, 'due_on' => '2026-01-01']),
            $this->invoice(-1, '0.10'),
        ], []);
        self::assertSame([160,0,-25,0,0,0,0], $rows[0]['buckets']);
        self::assertSame(135, $rows[0]['pending']);
        self::assertFalse($rows[0]['mapped']);
    }

    public function test_only_unique_legacy_names_match_and_employee_scope_is_respected(): void
    {
        $legacy = $this->invoice(1, '2.00', ['master_id' => null, 'party_name' => 'abc agro center']);
        $other = $this->invoice(1, '3.00', ['master_id' => '008', 'party_name' => 'ABC Agro Center']);
        self::assertCount(1, $this->rows([$legacy], [$this->customer()], [7]));
        self::assertSame([], $this->rows([$other], [$this->customer()], [7]));
        self::assertSame([], $this->rows([$legacy, $other], [$this->customer(), $this->customer(8)], [7]));
    }
}
