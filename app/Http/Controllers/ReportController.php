<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Carbon\Carbon;
use App\Models\TourType;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $filter = $request->input('filter', 'daily');
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        
        $employeeId = $request->validate(['employee_id' => 'nullable|integer|min:1'])['employee_id'] ?? null;
        $dailyBreakdown = $employeeId && $filter === 'custom' && $request->filled(['start_date', 'end_date']);
        $eligibleUsers = User::whereNotIn('user_level', ['master_admin', 'sub_admin', 'company_admin']);
        $query = (clone $eligibleUsers)->with([
            'reportingManager', 'state',
            'trips' => function($q) use ($filter) {
                $this->applyDateFilter($q, $filter, 'trip_date');
            },
            'partyVisits' => function($q) use ($filter) {
                $q->with('customer');
                $this->applyDateFilter($q, $filter, 'visited_date');
            },
            'customers' => function($q) use ($filter) {
                $this->applyDateFilter($q, $filter, 'created_at');
            },
            'orders' => function($q) use ($filter) {
                $q->with(['items', 'customer']);
                $this->applyDateFilter($q, $filter, 'created_at');
            },
            'partyPayments' => function($q) use ($filter) {
                $q->with('customer');
                $this->applyDateFilter($q, $filter, 'payment_date');
            },
            'farmVisits' => function($q) use ($filter) {
                $q->with(['farmer', 'crop']);
                $this->applyDateFilter($q, $filter, 'created_at');
            }
        ])
        ->when($employeeId, fn ($query) => $query->whereKey($employeeId));

        if (! $dailyBreakdown) {
            $query->whereHas('trips', function ($q) use ($filter) {
                $this->applyDateFilter($q, $filter, 'trip_date');
            });
        }

        $users = $query->get();
        $reportData = $dailyBreakdown
            ? $users->toBase()->flatMap(fn (User $user) => $this->dailyRows($user))
            : $users->map(fn (User $user) => $this->activityRow($user));

        if (request()->has('export') && request('export') == 'csv') {
            $headers = [
                "Content-type"        => "text/csv",
                "Content-Disposition" => "attachment; filename=employee_activity_report.csv",
                "Pragma"              => "no-cache",
                "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
                "Expires"             => "0"
            ];

            $columns = [
                'Date', 'State', 'Employee Name', 'Reporting To', 'Punch In', 'Punch Out', 
                'Working Hrs', 'Tour Plan', 'Travel KM', 'Visit Party Count', 'New Party Count', 
                'Order Count', 'Order Amount (Rs)', 'Payment Collection (Rs)', 'Farmer Download', 'Field Demo',
                'Visited Parties Details', 'New Parties Details', 'Orders Details', 'Payments Details', 'Field Demo Details'
            ];

            $callback = function() use($reportData, $columns) {
                $file = fopen('php://output', 'w');
                fputcsv($file, $columns);

                foreach ($reportData as $data) {
                    $visitedPartiesText = $data['visited_parties']->map(function($p) {
                        $name = $p->customer ? ($p->customer->agro_name ?: ($p->customer->name ?: ($p->customer->contact_person_name ?: 'Unnamed'))) : 'Party ID: ' . $p->customer_id;
                        $date = $p->check_in_time ? \Carbon\Carbon::parse($p->check_in_time)->format('d M Y, h:i A') : 'N/A';
                        return "$name (Check In: $date)";
                    })->implode("\n");

                    $newPartiesText = $data['new_parties']->map(function($p) {
                        $name = $p->agro_name ?: ($p->name ?: ($p->contact_person_name ?: 'Unnamed'));
                        $date = $p->created_at ? \Carbon\Carbon::parse($p->created_at)->format('d M Y, h:i A') : 'N/A';
                        return "$name (Added: $date)";
                    })->implode("\n");

                    $ordersText = $data['orders_list']->map(function($o) {
                        $name = $o->customer ? ($o->customer->agro_name ?: ($o->customer->name ?: ($o->customer->contact_person_name ?: 'Unnamed'))) : 'Party ID: ' . $o->party_id;
                        $no = $o->order_no ?: 'N/A';
                        $amt = $o->items ? $o->items->sum('grand_total') : 0;
                        return "$name (Order No: $no, Rs $amt)";
                    })->implode("\n");

                    $paymentsText = $data['payments_list']->map(function($p) {
                        $name = $p->customer ? ($p->customer->agro_name ?: ($p->customer->name ?: ($p->customer->contact_person_name ?: 'Unnamed'))) : 'Party ID: ' . $p->customer_id;
                        $mode = $p->payment_mode ?: 'N/A';
                        return "$name (Mode: $mode, Rs {$p->amount})";
                    })->implode("\n");

                    $farmVisitsText = $data['farm_visits_list']->map(function($v) {
                        $name = $v->farmer ? ($v->farmer->farmer_name ?: ($v->farmer->name ?: 'Unnamed')) : 'Farmer ID: ' . $v->farmer_id;
                        $crop = $v->crop ? $v->crop->name : 'N/A';
                        return "$name (Crop: $crop)";
                    })->implode("\n");

                    fputcsv($file, [
                        $data['date'],
                        $data['state'],
                        $data['employee_name'],
                        $data['reporting_to'],
                        $data['punch_in'],
                        $data['punch_out'],
                        $data['working_hrs'],
                        $data['tour_plan'],
                        $data['travel_km'],
                        $data['visit_party_count'],
                        $data['new_party_count'],
                        $data['order_count'],
                        $data['order_amount'],
                        $data['payment_collection'],
                        $data['farmer_download'],
                        $data['field_demo'],
                        $visitedPartiesText,
                        $newPartiesText,
                        $ordersText,
                        $paymentsText,
                        $farmVisitsText
                    ]);
                }
                fclose($file);
            };

            return response()->stream($callback, 200, $headers);
        }

        $employees = $eligibleUsers->orderBy('name')->pluck('name', 'id');

        return view('admin.reports.index', compact('employees', 'employeeId', 'reportData', 'filter', 'startDate', 'endDate'));
    }

    private function dailyRows(User $user): array
    {
        // Use the same date fields as the range query, including days without a trip.
        $byDate = [];
        $dates = [];
        foreach ([
            'trips' => 'trip_date',
            'partyVisits' => 'visited_date',
            'customers' => 'created_at',
            'orders' => 'created_at',
            'partyPayments' => 'payment_date',
            'farmVisits' => 'created_at',
        ] as $relation => $column) {
            $byDate[$relation] = $user->{$relation}->groupBy(
                fn ($record) => Carbon::parse($record->{$column})->toDateString()
            );
            foreach ($byDate[$relation]->keys() as $date) {
                $dates[$date] = true;
            }
        }

        ksort($dates);
        $rows = [];
        foreach ($dates as $date => $_) {
            $day = clone $user;
            foreach ($byDate as $relation => $groups) {
                $day->setRelation($relation, $groups->get($date, collect()));
            }
            $rows[] = $this->activityRow($day, $date);
        }

        return $rows;
    }

    private function activityRow(User $user, ?string $date = null): array
    {
        $trip = $user->trips->first();
        $workingHrs = 0;
        if ($trip && $trip->start_time && $trip->end_time) {
            $start = Carbon::parse($trip->start_time);
            $end = Carbon::parse($trip->end_time);

            // Use absolute value to prevent negative hours if start/end are parsed incorrectly
            $workingHrs = round(abs($start->diffInMinutes($end)) / 60, 2);
        }

        $activityDate = Carbon::parse($date ?? $trip?->trip_date);

        return [
            'user_id' => $user->id,
            'trip_id' => $trip ? $trip->id : null,
            'date' => $activityDate->format('d/m/Y'),
            'sort_date' => $activityDate->toDateString(),
            'state' => $user->state ? $user->state->name : 'N/A',
            'employee_name' => $user->name,
            'reporting_to' => $user->reportingManager->name ?? 'N/A',
            'punch_in' => $trip ? $trip->start_time : 'N/A',
            'punch_out' => $trip ? $trip->end_time : 'N/A',
            'working_hrs' => $workingHrs,
            'tour_plan' => $trip ? $trip->place_to_visit : 'N/A',
            'travel_km' => $user->trips->sum(function($t) { return max(0, (float) $t->end_km - (float) $t->starting_km); }),
            'visit_party_count' => $user->partyVisits->count(),
            'new_party_count' => $user->customers->count(),
            'new_parties' => $user->customers, // For the modal
            'order_count' => $user->orders->count(),
            'order_amount' => $user->orders->flatMap->items->sum('grand_total'),
            'payment_collection' => $user->partyPayments->sum('amount'),
            'farmer_download' => 0, // Placeholder
            'field_demo' => $user->farmVisits->count(),
            'visited_parties' => $user->partyVisits, // For the modal
            'orders_list' => $user->orders, // For the modal
            'payments_list' => $user->partyPayments, // For the modal
            'farm_visits_list' => $user->farmVisits // For the modal
        ];
    }

    private function applyDateFilter($query, $filter, $column)
    {
        $now = Carbon::now();
        switch ($filter) {
            case 'daily':
                $query->whereDate($column, $now->toDateString());
                break;
            case 'weekly':
                $query->whereBetween($column, [$now->startOfWeek()->toDateString(), $now->endOfWeek()->toDateString()]);
                break;
            case 'monthly':
                $query->whereMonth($column, $now->month)
                      ->whereYear($column, $now->year);
                break;
            case 'yearly':
                $query->whereYear($column, $now->year);
                break;
            case 'custom':
                if (request()->has('start_date') && request()->has('end_date') && request()->input('start_date') != '' && request()->input('end_date') != '') {
                    $start = Carbon::parse(request()->input('start_date'))->startOfDay();
                    $end = Carbon::parse(request()->input('end_date'))->endOfDay();
                    $query->whereBetween($column, [$start, $end]);
                }
                break;
        }
    }
}
