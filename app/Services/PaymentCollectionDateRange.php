<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Resolve optional mobile date presets into the existing calendar-month filters. */
class PaymentCollectionDateRange
{
    public function resolve(Request $request, bool $dashboard = false): array
    {
        $input = $request->validate([
            'date_filter' => 'nullable|in:last_3_months,last_6_months,last_12_months,this_year,custom',
            'month' => ['nullable', 'date_format:Y-m', 'regex:/\A[1-9][0-9]{3}-(?:0[1-9]|1[0-2])\z/'],
            'from_month' => ['nullable', 'date_format:Y-m', 'regex:/\A[1-9][0-9]{3}-(?:0[1-9]|1[0-2])\z/'],
            'to_month' => ['nullable', 'date_format:Y-m', 'regex:/\A[1-9][0-9]{3}-(?:0[1-9]|1[0-2])\z/'],
            'start_date' => ['nullable', 'date_format:Y-m-d', 'regex:/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'regex:/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/'],
        ]);
        $filter = $input['date_filter'] ?? null;
        $anchor = CarbonImmutable::parse(($input['month'] ?? CarbonImmutable::now()->format('Y-m')).'-01');
        $hasDates = isset($input['start_date']) || isset($input['end_date']);
        $hasMonths = isset($input['from_month']) || isset($input['to_month']);
        if ($hasDates && $filter !== 'custom') {
            throw ValidationException::withMessages(['date_filter' => 'Use date_filter=custom with start_date and end_date.']);
        }
        if ($filter && $filter !== 'custom' && $hasMonths) {
            throw ValidationException::withMessages(['date_filter' => 'Use either a preset or an explicit month range, not both.']);
        }
        if ($filter === 'custom') {
            if ($hasDates && $hasMonths) {
                throw ValidationException::withMessages(['date_filter' => 'For a custom range, send either start_date/end_date or from_month/to_month.']);
            }
            $startField = $hasDates ? 'start_date' : 'from_month';
            $endField = $hasDates ? 'end_date' : 'to_month';
            if (! isset($input[$startField], $input[$endField])) {
                throw ValidationException::withMessages(['date_filter' => 'A custom range requires both start_date/end_date or both from_month/to_month.']);
            }
            if ($input[$endField] < $input[$startField]) {
                throw ValidationException::withMessages([$endField => 'The end of the range must be on or after its start.']);
            }
            $from = CarbonImmutable::parse(substr($input[$startField], 0, 7).'-01');
            $to = CarbonImmutable::parse(substr($input[$endField], 0, 7).'-01');
        } elseif ($filter === 'this_year') {
            $from = CarbonImmutable::now()->startOfYear();
            $to = $from->addMonths(11);
        } elseif ($filter) {
            $count = ['last_3_months' => 3, 'last_6_months' => 6, 'last_12_months' => 12][$filter];
            $to = $anchor;
            $from = $anchor->subMonths($count - 1);
        } elseif ($dashboard) {
            // Explicit month ranges are also supported without requiring a preset.
            if ($hasMonths && ! isset($input['from_month'], $input['to_month'])) {
                throw ValidationException::withMessages(['from_month' => 'Send both from_month and to_month for a dashboard range.']);
            }
            $from = $hasMonths ? CarbonImmutable::parse($input['from_month'].'-01') : $anchor->subMonths(2);
            $to = $hasMonths ? CarbonImmutable::parse($input['to_month'].'-01') : $anchor;
        } else {
            $from = CarbonImmutable::parse(($input['from_month'] ?? CarbonImmutable::now()->startOfMonth()->subMonth()->format('Y-m')).'-01');
            $to = CarbonImmutable::parse(($input['to_month'] ?? CarbonImmutable::now()->startOfMonth()->addMonth()->format('Y-m')).'-01');
        }
        if ($from->year < 1000 || $to->year > 9999 || $to->lessThan($from) || $to->greaterThan($from->addMonths(11))) {
            throw ValidationException::withMessages(['to_month' => 'Select an end month within 12 months of the start month.']);
        }

        return [
            'filter' => $filter,
            'from_month' => $from->format('Y-m'), 'to_month' => $to->format('Y-m'),
            'start_date' => $from->toDateString(), 'end_date' => $to->endOfMonth()->toDateString(),
            'granularity' => 'month',
            'selected_month' => min(max($anchor->format('Y-m'), $from->format('Y-m')), $to->format('Y-m')),
        ];
    }
}
