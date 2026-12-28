<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\TallyInvoiceOutstanding;
use App\Models\User;
use Carbon\CarbonImmutable;

class PartyOutstandingAgeing
{
    public const BUCKETS = ['1–30', '31–60', '61–90', '91–120', '121–150', '151–180', '>180'];

    public function forUser(User $user, CarbonImmutable $today): array
    {
        $model = new TallyInvoiceOutstanding;
        $employeeIds = $user->hasAnyRole(['master_admin', 'sub_admin']) ? null
            : User::where('reporting_to', $user->id)->pluck('id')->push($user->id)->all();

        $customers = Customer::with(['user:id,name,state_id', 'user.state:id,name', 'state:id,name'])
            ->where('type', 'web')->where('is_active', 1)
            ->get(['id', 'party_code', 'agro_name', 'user_id', 'state_id']);

        $schema = $model->getConnection()->getSchemaBuilder();
        $rows = [];
        if ($schema->hasTable($model->getTable())) {
            $invoices = $model->newQuery()
                ->select(['financial_year', 'party_name', 'invoice_date', 'pending_amount'])
                ->selectRaw($schema->hasColumn($model->getTable(), 'master_id') ? 'master_id' : 'NULL as master_id')
                ->orderByDesc('id')->cursor();
            $rows = $this->rows($invoices, $customers, $employeeIds, $today);
        }

        return $rows;
    }

    public function rows(iterable $invoices, iterable $customers, ?array $employeeIds, CarbonImmutable $today): array
    {
        // Resolve ambiguity before applying employee visibility, even across teams.
        $codes = $names = [];
        foreach ($customers as $customer) {
            $code = trim((string) $customer->party_code);
            $name = $this->normalize((string) $customer->agro_name);
            if ($code !== '') {
                $codes[$code] = array_key_exists($code, $codes) ? null : $customer;
            }
            if ($name !== '') {
                $names[$name] = array_key_exists($name, $names) ? null : $customer;
            }
        }

        $rows = [];
        foreach ($invoices as $invoice) {
            $code = trim((string) $invoice->master_id);
            $name = $this->normalize($invoice->party_name);
            // Customers can have an assigned employee but no Tally code.
            $customer = $names[$name] ?? null;
            if ($code !== '' && array_key_exists($code, $codes)) {
                $customer = $codes[$code];
            } elseif ($code !== '' && trim((string) $customer?->party_code) !== '') {
                $customer = null;
            }
            if ($employeeIds !== null && (! $customer || ! in_array($customer->user_id, $employeeIds))) {
                continue;
            }

            $party = $customer ? 'customer:'.$customer->id : ($code !== '' ? 'code:'.$code : 'name:'.$name);
            $key = $invoice->financial_year.'|'.$party;
            $rows[$key] ??= [
                'year' => $invoice->financial_year,
                'party' => $customer?->agro_name ?: $invoice->party_name,
                'party_id' => $customer?->id,
                'master_id' => $code !== '' ? $code : ($customer?->party_code ?? null),
                'employee_id' => $customer?->user_id,
                'state_id' => $customer?->state?->id ?? $customer?->user?->state?->id ?? null,
                'mapped' => (bool) $customer,
                'employee' => $customer?->user?->name ?: 'Unassigned',
                'state' => $customer?->state?->name ?: ($customer?->user?->state?->name ?: 'Unassigned'),
                'pending' => 0,
                'buckets' => array_fill(0, count(self::BUCKETS), 0),
            ];

            $days = CarbonImmutable::parse($invoice->invoice_date, $today->timezone)->startOfDay()
                ->diffInDays($today, false);
            $bucket = min(6, intdiv(max(0, (int) $days - 1), 30));
            // The source decimal has two places. Sum integer paise to preserve credits and cents.
            $amount = (int) str_replace('.', '', $invoice->pending_amount);
            $rows[$key]['pending'] += $amount;
            $rows[$key]['buckets'][$bucket] += $amount;
        }

        return collect($rows)->sortBy([['year', 'desc'], ['party', 'asc']])->values()->all();
    }

    private function normalize(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name)));
    }
}
