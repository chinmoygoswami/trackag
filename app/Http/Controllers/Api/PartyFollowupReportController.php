<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PartyVisit;
use App\Models\User;
use App\Models\State;
use Carbon\Carbon;
use Illuminate\Http\Request;

class PartyFollowupReportController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user(), 401);
        $filters = $request->validate([
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d|after_or_equal:start_date',
            'employee_id' => 'nullable|integer', 'state_id' => 'nullable|integer',
            'status' => 'nullable|in:overdue,today,tomorrow,upcoming',
            'visit_status' => 'nullable|in:done,pending',
            'search' => 'nullable|string|max:100',
        ]);
        $today = Carbon::today();
        $start = $filters['start_date'] ?? $today->copy()->startOfMonth()->toDateString();
        $end = $filters['end_date'] ?? $today->copy()->endOfMonth()->toDateString();
        abort_if($start > $end || Carbon::parse($start)->diffInDays(Carbon::parse($end)) > 366, 422, 'Choose a date range of at most 366 days.');
        $missing = $this->missingReportColumns();
        if ($missing) {
            return response()->json(['success' => true, 'data' => [
                'available' => false, 'missing_fields' => $missing,
                'generated_at' => now()->toIso8601String(), 'start_date' => $start, 'end_date' => $end,
                'summary' => array_fill_keys(['total', 'unique_parties', 'done', 'pending', 'overdue_pending', 'today', 'tomorrow', 'this_week', 'this_month'], 0),
                'items' => [], 'groups' => [], 'dates' => [], 'states' => [], 'employees' => [],
            ]]);
        }
        $user = $request->user();
        $visible = $user->hasAnyRole(['master_admin', 'sub_admin']) ? null : User::query()
            ->where('reporting_to', $user->id)->pluck('id')->push($user->id)->unique()->all();
        $visits = PartyVisit::query()->with(['customer.state', 'user'])
            ->whereNotNull('followup_date')->whereBetween('followup_date', [$start, $end])
            ->when($visible !== null, fn ($q) => $q->whereIn('user_id', $visible))
            ->when($filters['employee_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($filters['state_id'] ?? null, fn ($q, $id) => $q->whereHas('customer', fn ($c) => $c->where('state_id', $id)))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->whereHas('customer', fn ($c) => $c->where(function ($c) use ($search) {
                $c->where('agro_name', 'like', '%'.$search.'%')->orWhere('party_code', 'like', '%'.$search.'%');
            })))
            ->orderBy('followup_date')->orderBy('id')->get();
        // A follow-up is a dated commitment recorded on a visit. A completed visit
        // by that employee to that party on the due date marks it done.
        $completed = $visits->isEmpty() ? collect() : PartyVisit::query()->whereBetween('visited_date', [$start, $end])
            ->whereNotNull('check_out_time')
            ->whereIn('customer_id', $visits->pluck('customer_id')->unique())
            ->whereIn('user_id', $visits->pluck('user_id')->unique())
            ->get(['customer_id', 'user_id', 'visited_date'])
            ->mapWithKeys(fn ($v) => [$v->customer_id.':'.$v->user_id.':'.$v->visited_date->toDateString() => true]);
        $items = $visits->map(function ($visit) use ($today, $completed) {
            $date = $visit->followup_date->toDateString();
            return ['id' => $visit->id, 'followup_date' => $date,
                'party_id' => $visit->customer_id, 'party_name' => $visit->customer?->agro_name,
                'party_code' => $visit->customer?->party_code, 'city' => $visit->customer?->city,
                'state' => $visit->customer?->state?->name,
                'remarks' => $visit->remarks, 'party_phone' => $visit->customer?->phone, 'employee_id' => $visit->user_id,
                'employee_name' => $visit->user?->name, 'last_visit_date' => $visit->visited_date?->toDateString(),
                'status' => $date < $today->toDateString() ? 'overdue' : ($date === $today->toDateString() ? 'today' : ($date === $today->copy()->addDay()->toDateString() ? 'tomorrow' : 'upcoming')),
                'visit_status' => isset($completed[$visit->customer_id.':'.$visit->user_id.':'.$date]) ? 'done' : 'pending'];
        })->when($filters['status'] ?? null, fn ($rows, $status) => $rows->where('status', $status))->when($filters['visit_status'] ?? null, fn ($rows, $status) => $rows->where('visit_status', $status))->values();
        // Current/future dates first (nearest first), then past dates (recent first).
        $items = $items->sort(function ($a, $b) use ($today) {
            $cutoff = $today->toDateString();
            $aPast = $a['followup_date'] < $cutoff;
            $bPast = $b['followup_date'] < $cutoff;
            if ($aPast !== $bPast) {
                return $aPast ? 1 : -1;
            }
            $dateOrder = $aPast
                ? strcmp($b['followup_date'], $a['followup_date'])
                : strcmp($a['followup_date'], $b['followup_date']);
            return $dateOrder ?: ($a['id'] <=> $b['id']);
        })->values();
        $counts = $items->countBy('followup_date');
        return response()->json(['success' => true, 'data' => [
            'available' => true, 'missing_fields' => [],
            'generated_at' => now()->toIso8601String(), 'start_date' => $start, 'end_date' => $end,
            'summary' => ['total' => $items->count(),
                'unique_parties' => $items->pluck('party_id')->unique()->count(),
                'done' => $items->where('visit_status', 'done')->count(),
                'pending' => $items->where('visit_status', 'pending')->count(),
                'overdue_pending' => $items->where('status', 'overdue')->where('visit_status', 'pending')->count(), 'today' => $items->where('status', 'today')->count(),
                'tomorrow' => $items->where('status', 'tomorrow')->count(),
                'this_week' => $items->filter(fn ($r) => Carbon::parse($r['followup_date'])->betweenIncluded($today->copy()->startOfWeek(), $today->copy()->endOfWeek()))->count(),
                'this_month' => $items->filter(fn ($r) => substr($r['followup_date'], 0, 7) === $today->format('Y-m'))->count()],
            'items' => $items, 'dates' => $counts, 'groups' => $items->groupBy('followup_date'),
            'states' => State::query()->whereIn('id', PartyVisit::query()
                ->join('customers', 'customers.id', '=', 'party_visits.customer_id')
                ->whereNotNull('party_visits.followup_date')
                ->when($visible !== null, fn ($q) => $q->whereIn('party_visits.user_id', $visible))
                ->select('customers.state_id'))->orderBy('name')->get(['id', 'name']),
            'employees' => User::query()->when($visible !== null, fn ($q) => $q->whereIn('id', $visible))->orderBy('name')->get(['id', 'name']),
        ]]);
    }

    protected function missingReportColumns(): array
    {
        $missing = [];
        $models = [
            [new PartyVisit, ['id', 'customer_id', 'user_id', 'followup_date', 'visited_date', 'check_out_time', 'remarks']],
            [new \App\Models\Customer, ['id', 'state_id', 'agro_name', 'party_code', 'city', 'phone']],
            [new User, ['id', 'name', 'reporting_to']],
            [new State, ['id', 'name']],
        ];
        foreach ($models as [$model, $required]) {
            $columns = $model->getConnection()->getSchemaBuilder()->getColumnListing($model->getTable());
            foreach (array_diff($required, $columns) as $column) {
                $missing[] = $model->getTable().'.'.$column;
            }
        }
        return $missing;
    }

    public function page(Request $request)
    {
        $data = $this->index($request)->getData(true)['data'];
        if ($request->query('export') === 'csv' && ($data['available'] ?? true)) {
            return response()->streamDownload(function () use ($data) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['Due date', 'Party', 'Code', 'City', 'State', 'Employee', 'Source visit', 'Follow-up status', 'Visit status', 'Remarks']);
                foreach ($data['items'] as $row) {
                    $values = array_map(function ($value) {
                        $value = (string) ($value ?? '');
                        return preg_match('/^[\s]*[=+@-]/u', $value) ? "'".$value : $value;
                    }, array_map(fn ($key) => $row[$key] ?? '', ['followup_date', 'party_name', 'party_code', 'city', 'state', 'employee_name', 'last_visit_date', 'status', 'visit_status', 'remarks']));
                    fputcsv($out, $values);
                }
                fclose($out);
            }, 'party-followups.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }
        return view('admin.reports.party-followups', compact('data'));
    }
}
