<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PartyOutstandingAgeing;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PartyOutstandingReportController extends Controller
{
    private const AMOUNTS = [
        'pending_amount', 'days_1_30', 'days_31_60', 'days_61_90',
        'days_91_120', 'days_121_150', 'days_151_180', 'days_above_180',
    ];

    public function __invoke(Request $request, PartyOutstandingAgeing $report): JsonResponse
    {
        $tenant = tenancy()->tenant;
        abort_unless($tenant && $tenant->getDatabaseName() !== 'default_tenant_db'
            && $tenant->getDatabaseName() === DB::connection('tenant')->getDatabaseName(), 403);

        $filters = $request->validate([
            'financial_year' => 'nullable|string|max:20',
            'state_id' => 'nullable|integer|min:1',
            'user_id' => 'nullable|integer|min:1',
            'party_id' => 'nullable|integer|min:1',
            'search' => 'nullable|string|max:255',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);
        $today = CarbonImmutable::today();
        $page = (int) ($filters['page'] ?? 1);
        $size = (int) ($filters['per_page'] ?? 50);
        $search = trim($filters['search'] ?? '');
        $totals = array_fill(0, count(self::AMOUNTS), 0);
        $records = [];
        $count = 0;

        foreach ($report->forUser($request->user(), $today) as $row) {
            if ((isset($filters['financial_year']) && $row['year'] !== $filters['financial_year'])
                || (isset($filters['state_id']) && $row['state_id'] != $filters['state_id'])
                || (isset($filters['user_id']) && $row['employee_id'] != $filters['user_id'])
                || (isset($filters['party_id']) && $row['party_id'] != $filters['party_id'])
                || ($search !== '' && mb_stripos(implode(' ', [$row['party'], $row['employee'], $row['state'], $row['year']]), $search) === false)) {
                continue;
            }

            $amounts = [$row['pending'], ...$row['buckets']];
            foreach ($amounts as $index => $amount) {
                $totals[$index] += $amount;
            }
            if (intdiv($count++, $size) !== $page - 1) {
                continue;
            }
            $records[] = [
                'sr_no' => $count,
                'financial_year' => $row['year'],
                'master_id' => $row['master_id'],
                'party_id' => $row['party_id'],
                'party_name' => $row['party'],
                'employee_id' => $row['employee_id'],
                'employee_name' => $row['employee'],
                'state_id' => $row['state_id'],
                'state_name' => $row['state'],
            ] + $this->amounts($amounts);
        }

        return response()->json([
            'status' => true,
            'message' => 'Party outstanding report fetched successfully',
            'data' => [
                'as_of_date' => $today->toDateString(),
                'records' => $records,
                'grand_total' => $this->amounts($totals),
                'pagination' => [
                    'current_page' => $page, 'per_page' => $size,
                    'total' => $count, 'last_page' => max(1, (int) ceil($count / $size)),
                ],
            ],
        ]);
    }

    private function amounts(array $paise): array
    {
        return array_combine(self::AMOUNTS, array_map(static function (int $value): string {
            $digits = str_pad(ltrim((string) $value, '-'), 3, '0', STR_PAD_LEFT);

            return ($value < 0 ? '-' : '').substr($digits, 0, -2).'.'.substr($digits, -2);
        }, $paise));
    }
}
