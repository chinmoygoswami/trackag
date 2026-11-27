<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PartyVisit;
use App\Models\State;
use App\Models\TallyOpeningClosing;
use App\Models\TallyPartySync;
use App\Models\TallyPartywisePaymentCredit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class PartyPerformanceController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'state_id' => 'nullable|integer',
            'employee_id' => 'nullable|integer',
            'party_id' => 'nullable|integer',
        ]);

        $user = $request->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized user.',
            ], 401);
        }

        $isAdmin = $user->hasAnyRole(['master_admin', 'sub_admin']);
        // Match the web report: own parties plus parties of direct reports.
        $visibleUserIds = $isAdmin ? null : User::query()
            ->where('reporting_to', $user->id)
            ->pluck('id')
            ->push($user->id)
            ->unique()
            ->all();
        $stateId = $validated['state_id'] ?? null;
        $employeeId = $validated['employee_id'] ?? null;

        $partiesQuery = Customer::query()
            ->with([
                'state:id,name',
                'user:id,name,state_id',
                'user.state:id,name',
            ])
            ->whereNotNull('party_code')
            ->when($visibleUserIds !== null, fn (Builder $query) => $query->whereIn('user_id', $visibleUserIds))
            ->when($stateId, function (Builder $query, int $stateId) {
                $query->whereHas('user', fn (Builder $userQuery) => $userQuery->where('state_id', $stateId));
            })
            ->when($employeeId, fn (Builder $query, int $employeeId) => $query->where('user_id', $employeeId))
            ->when($validated['party_id'] ?? null, fn (Builder $query, int $partyId) => $query->whereKey($partyId))
            ->orderBy('agro_name');

        $parties = $partiesQuery->get([
            'id',
            'user_id',
            'party_code',
            'agro_name',
            'contact_person_name',
            'address',
            'city',
            'phone',
            'mobil_no_2',
            'state_id',
            'party_active_since',
            'credit_limit',
        ]);

        $tallyParties = TallyPartySync::query()
            ->whereIn('master_id', $parties->pluck('party_code')->filter())
            ->get()
            ->keyBy('master_id');

        $partyNames = $parties->map(function (Customer $party) use ($tallyParties) {
            return $tallyParties->get($party->party_code)?->party_name ?: $party->agro_name;
        })->filter()->unique()->values();

        $balanceRecords = TallyOpeningClosing::query()
            ->whereIn('party_name', $partyNames)
            ->orderBy('date')
            ->orderBy('id')
            ->get()
            ->groupBy('party_name');

        [$financialYearStart, $financialYearEnd] = $this->currentFinancialYearDates();
        $previousFinancialYearEnd = $financialYearStart->copy()->subDay();
        $currentMonthStart = now()->startOfMonth();
        $currentMonthEnd = now()->endOfMonth();
        $partyIds = $parties->pluck('id');

        $visits = PartyVisit::query()
            ->whereIn('customer_id', $partyIds)
            ->whereBetween('visited_date', [$financialYearStart->toDateString(), $financialYearEnd->toDateString()])
            ->get(['customer_id', 'visited_date'])
            ->groupBy('customer_id');

        $orders = Order::query()
            ->whereIn('party_id', $partyIds)
            ->whereBetween('created_at', [$financialYearStart, $financialYearEnd])
            ->get(['party_id', 'created_at'])
            ->groupBy('party_id');

        $paymentKeysByParty = $parties->mapWithKeys(function (Customer $party) use ($tallyParties) {
            $partyName = $tallyParties->get($party->party_code)?->party_name ?: $party->agro_name;
            $partyCode = trim((string) $party->party_code);
            $keys = collect([$partyName]);

            if ($partyCode !== '' && strtoupper($partyCode) !== 'NA') {
                $keys->prepend($partyCode);
            }

            return [$party->id => $keys->filter()->unique()->values()];
        });

        $paymentCredits = TallyPartywisePaymentCredit::query()
            ->whereIn('party_name', $paymentKeysByParty->flatten()->unique()->values())
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->get([
                'id',
                'party_name',
                'payment_date',
                'payment_mode',
                'credit_amount',
                'voucher_no',
                'voucher_type',
            ])
            ->groupBy('party_name');

        $items = $parties->map(function (Customer $party) use (
            $tallyParties,
            $balanceRecords,
            $visits,
            $orders,
            $paymentCredits,
            $paymentKeysByParty,
            $financialYearStart,
            $financialYearEnd,
            $previousFinancialYearEnd,
            $currentMonthStart,
            $currentMonthEnd
        ) {
            $tallyParty = $tallyParties->get($party->party_code);
            $partyName = $tallyParty?->party_name ?: $party->agro_name;
            $joiningDate = $party->party_active_since ?? $tallyParty?->party_create_date;
            $partyBalances = $balanceRecords->get($partyName, collect());
            $previousClosingRecord = $partyBalances
                ->filter(fn (TallyOpeningClosing $balance) => $balance->date->lte($previousFinancialYearEnd))
                ->last();
            // Keep the API aligned with the web Party Performance page: it displays
            // the latest Tally opening/closing snapshot for the party.
            $latestBalanceRecord = $partyBalances->last();
            $partyVisits = $visits->get($party->id, collect());
            $partyOrders = $orders->get($party->id, collect());
            $partyPayments = $paymentKeysByParty->get($party->id, collect())
                ->flatMap(fn (string $key) => $paymentCredits->get($key, collect()))
                ->unique('id')
                ->sortByDesc(fn (TallyPartywisePaymentCredit $payment) => $payment->payment_date?->timestamp)
                ->values();
            return [
                'party_id' => $party->id,
                'party_code' => $party->party_code,
                'party_name' => $partyName,
                'employee_id' => $party->user_id,
                'employee_name' => $party->user?->name,
                'state_id' => $party->user?->state_id,
                'state_name' => $party->user?->state?->name ?? $party->state?->name ?? $tallyParty?->state,
                'contact_person_name' => $party->contact_person_name ?: $tallyParty?->contact_person_name,
                'address' => $party->address ?: $tallyParty?->address,
                'city' => $party->city,
                'mobile_1' => $party->phone ?: $tallyParty?->phone_1,
                'mobile_2' => $party->mobil_no_2 ?: $tallyParty?->phone_2,
                'joining_date' => $joiningDate?->format('Y-m-d'),
                'joining_year' => $joiningDate?->format('Y'),
                'update_date' => $latestBalanceRecord?->updated_at?->format('Y-m-d H:i:s'),
                'credit_limit' => (float) ($party->credit_limit ?: $tallyParty?->credit_limit ?: 0),
                'receipt' => $partyPayments->map(fn (TallyPartywisePaymentCredit $payment) => [
                    'payment_date' => $payment->payment_date?->format('Y-m-d'),
                    'payment_mode' => $payment->payment_mode,
                    'amount' => (float) $payment->credit_amount,
                    'voucher_no' => $payment->voucher_no,
                ])->values(),
                'performance' => [
                    'financial_year' => $financialYearStart->format('Y').'-'.substr($financialYearEnd->format('Y'), -2),
                    'count_type' => 'Monthly/Yearly',
                    'visit_count' => [
                        'monthly' => $partyVisits->filter(fn (PartyVisit $visit) => $visit->visited_date->betweenIncluded($currentMonthStart, $currentMonthEnd))->count(),
                        'yearly' => $partyVisits->count(),
                    ],
                    'order_count' => [
                        'monthly' => $partyOrders->filter(fn (Order $order) => $order->created_at->betweenIncluded($currentMonthStart, $currentMonthEnd))->count(),
                        'yearly' => $partyOrders->count(),
                    ],
                    'previous_year_closing' => $this->balanceValue($previousClosingRecord?->closing_balance_amt),
                    'current_year_opening' => $this->balanceValue($latestBalanceRecord?->opening_balance_amt),
                    'current_year_credit' => $this->creditValue($latestBalanceRecord?->credit_amt),
                    'current_year_debit' => $this->debitValue($latestBalanceRecord?->debit_amt),
                    'current_year_closing' => $this->balanceValue($latestBalanceRecord?->closing_balance_amt),
                ],
            ];
        })->values();

        return response()->json([
            'success' => true,
            'data' => [
                'selected_filters' => [
                    'state_id' => $stateId,
                    'employee_id' => $employeeId,
                    'party_id' => $validated['party_id'] ?? null,
                ],
                'filters' => [
                    'states' => $this->states($visibleUserIds),
                    'employees' => $this->employees($visibleUserIds, $stateId),
                    'parties' => $this->partyOptions($visibleUserIds, $stateId, $employeeId),
                ],
                'summary' => [
                    'total_parties' => $items->count(),
                ],
                'items' => $items,
            ],
        ]);
    }

    private function states(?array $visibleUserIds)
    {
        return State::query()
            ->where('status', 1)
            ->when($visibleUserIds !== null, fn (Builder $query) => $query->whereIn(
                'id', User::query()->select('state_id')->whereIn('id', $visibleUserIds)
            ))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    private function employees(?array $visibleUserIds, ?int $stateId)
    {
        return User::query()
            ->where('status', 'Active')
            ->where('is_active', 1)
            ->when($visibleUserIds !== null, fn (Builder $query) => $query->whereIn('id', $visibleUserIds))
            ->when($stateId, fn (Builder $query, int $stateId) => $query->where('state_id', $stateId))
            ->where(function (Builder $query) {
                $query->whereNull('user_level')
                    ->orWhereNotIn('user_level', ['master_admin', 'sub_admin']);
            })
            ->orderBy('name')
            ->get(['id', 'name', 'state_id']);
    }

    private function partyOptions(?array $visibleUserIds, ?int $stateId, ?int $employeeId)
    {
        return Customer::query()
            ->whereNotNull('party_code')
            ->when($visibleUserIds !== null, fn (Builder $query) => $query->whereIn('user_id', $visibleUserIds))
            ->when($stateId, function (Builder $query, int $stateId) {
                $query->whereHas('user', fn (Builder $userQuery) => $userQuery->where('state_id', $stateId));
            })
            ->when($employeeId, fn (Builder $query, int $employeeId) => $query->where('user_id', $employeeId))
            ->orderBy('agro_name')
            ->get(['id', 'agro_name', 'party_code', 'user_id']);
    }

    private function currentFinancialYearDates(): array
    {
        $now = Carbon::now();
        $startYear = $now->month >= 4 ? $now->year : $now->year - 1;

        return [
            Carbon::create($startYear, 4, 1)->startOfDay(),
            Carbon::create($startYear + 1, 3, 31)->endOfDay(),
        ];
    }

    private function balanceValue($value): array
    {
        $amount = (float) ($value ?? 0);

        return [
            'amount' => abs($amount),
            'type' => $amount < 0 ? 'Dr' : 'Cr',
            'formatted' => $this->formatAmount(abs($amount)).' '.($amount < 0 ? 'Dr' : 'Cr'),
        ];
    }

    private function creditValue($value): array
    {
        $amount = abs((float) ($value ?? 0));

        return [
            'amount' => $amount,
            'type' => 'Cr',
            'formatted' => $this->formatAmount($amount).' Cr',
        ];
    }

    private function debitValue($value): array
    {
        $amount = abs((float) ($value ?? 0));

        return [
            'amount' => $amount,
            'type' => 'Dr',
            'formatted' => $this->formatAmount($amount).' Dr',
        ];
    }

    private function formatAmount(float $amount): string
    {
        $amountStr = number_format($amount, 2, '.', '');
        $parts = explode('.', $amountStr);
        $whole = $parts[0];
        $fraction = $parts[1] ?? '00';

        $last3 = substr($whole, -3);
        $other = substr($whole, 0, -3);

        if ($other !== '') {
            $last3 = ',' . $last3;
            $other = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $other);
        }

        $formatted = $other . $last3 . '.' . $fraction;
        return preg_replace('/\.00$/', '', $formatted);
    }
}
