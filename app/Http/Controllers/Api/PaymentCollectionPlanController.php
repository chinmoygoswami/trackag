<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\PaymentCollectionPlanController as WebPaymentCollectionPlanController;
use App\Models\Customer;
use App\Models\PaymentCollectionPlan;
use App\Models\User;
use App\Services\PaymentCollectionDateRange;
use App\Services\PaymentCollectionDrafts;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** JSON transport for the existing collection planning workflow. */
class PaymentCollectionPlanController extends WebPaymentCollectionPlanController
{
    public function callAction($method, $parameters)
    {
        // Validation and authorization failures must also be JSON for mobile clients.
        request()->headers->set('Accept', 'application/json');

        return parent::callAction($method, $parameters);
    }

    public function index(Request $request)
    {
        $range = app(PaymentCollectionDateRange::class)->resolve($request);
        $query = $request->duplicate([...$request->query(),
            'from_month' => $range['from_month'], 'to_month' => $range['to_month'],
        ]);
        $query->attributes->set('collection_date_range', $range);

        return parent::index($query);
    }

    protected function planStorageAvailable(): bool
    {
        if (! parent::planStorageAvailable()) {
            throw new HttpResponseException(response()->json([
                'message' => 'Payment collection planning is unavailable. Complete the payment collection plan migration for this tenant.',
            ], 503));
        }

        return true;
    }

    protected function reportResponse(Request $request, array $data)
    {
        if ($request->attributes->get('collection_dashboard')) {
            return $this->dashboardResponse($request, $data);
        }

        $parties = $data['parties'];
        $drafts = $this->visibleDrafts($request, collect($parties->items())->where('can_submit', true)->pluck('id'), $data['from'] ?? null, $data['to'] ?? null);
        $items = collect($parties->items())->values()->map(function (array $row) use ($data, $drafts) {
            $row['monthly'] = $row['monthly']->map(function (array $month, string $key) use ($row, $data, $drafts) {
                $review = $data['reviews']->get($row['id'])?->get($key.'-01');

                $draft = $drafts->get($row['id'].'/'.$key);

                return [...$month,
                    'draft_amount' => $draft?->planned_amount,
                    'draft_updated_at' => $draft?->updated_at,
                    'can_edit' => $row['can_submit'] && $key > $data['current']->format('Y-m')
                        && ! $month['approved'] && ! $month['forwarded'],
                    'review' => $review ? [
                        'id' => $review->id,
                        'pending_amount' => $review->pending_amount,
                        'submission_version' => $review->submission_version,
                        'can_change_amount' => $key > $data['current']->format('Y-m'),
                    ] : null,
                ];
            });

            return $row;
        });
        $options = fn ($values) => $values->map(fn ($name, $id) => ['id' => (int) $id, 'name' => $name])->values();

        return response()->json(['message' => 'Payment collection plans retrieved.', 'data' => [
            'date_range' => $request->attributes->get('collection_date_range'),
            'range_summary' => $this->rangeTotals(collect($data['totals']['monthly'] ?? [])),
            'current_month' => $data['current']->format('Y-m'),
            'filters' => $data['filters'],
            'view' => $data['view'],
            'months' => $data['months']->map(fn ($month, $key) => ['month' => $key, 'label' => $month->format('F Y')])->values(),
            'employees' => $options($data['employees']),
            'states' => $options($data['states']),
            'customers' => $data['customers']->map(fn ($party) => [
                'id' => $party->id, 'name' => $party->agro_name, 'code' => $party->party_code,
                'employee_id' => $party->user_id, 'state_id' => $party->state_id,
                'can_submit' => (int) $party->user_id === (int) $request->user()->id,
            ])->values(),
            'items' => $items,
            'totals' => $data['totals'],
            'groups' => $data['groups']->values(),
            'accuracy' => $data['accuracy'],
            'report_party_count' => $data['reportPartyCount'],
            'pending_approval_count' => $data['pendingApprovalCount'],
            'uses_reporting_manager' => (bool) $data['usesReportingManager'],
            'pagination' => [
                'current_page' => $parties->currentPage(), 'per_page' => $parties->perPage(),
                'total' => $parties->total(), 'last_page' => $parties->lastPage(),
            ],
        ]]);
    }

    public function dashboard(Request $request)
    {
        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m', 'regex:/\A[1-9][0-9]{3}-(?:0[1-9]|1[0-2])\z/'],
            'search' => 'nullable|string|max:150',
            'employee' => 'nullable|integer|min:0',
            'state' => 'nullable|integer|min:0',
            'party' => 'nullable|integer|min:1',
            'page' => 'nullable|integer|min:1',
        ]);
        $range = app(PaymentCollectionDateRange::class)->resolve($request, true);
        $query = $request->duplicate([
            ...$request->only(['date_filter', 'start_date', 'end_date']),
            ...$filters,
            'from_month' => $range['from_month'],
            'to_month' => $range['to_month'],
            'view' => 'party',
        ]);
        $query->attributes->set('collection_date_range', $range);
        $query->attributes->set('collection_selected_month', $range['selected_month']);
        $query->attributes->set('collection_dashboard', true);

        return parent::index($query);
    }

    protected function dashboardResponse(Request $request, array $data)
    {
        $selectedMonth = $request->attributes->get('collection_selected_month', $data['to']->format('Y-m'));
        $search = Str::lower(trim((string) $request->input('search', '')));
        $matches = fn (array $row) => $search === ''
            || Str::contains(Str::lower($row['name']), $search)
            || Str::contains(Str::lower((string) $row['code']), $search);
        $rows = $data['rows']->filter($matches);
        $details = $data['detailRows']->filter($matches)->values();
        $page = min((int) $request->input('page', 1), max(1, (int) ceil($details->count() / 30)));
        $data['parties'] = new LengthAwarePaginator($details->forPage($page, 30), $details->count(), 30, $page);
        // Reuse the normal JSON serializer and its per-cell editing/review permissions.
        $plainRequest = $request->duplicate();
        $plainRequest->attributes->remove('collection_dashboard');
        $report = $this->reportResponse($plainRequest, $data)->getData(true)['data'];
        $cities = $this->partyCities(collect($report['items'])->pluck('id'));
        $items = collect($report['items'])->map(function (array $row) use ($selectedMonth, $cities) {
            $month = $row['monthly'][$selectedMonth];
            $planned = $month['planned'];
            $actual = $month['actual'];
            $submissionStatus = $month['review'] ? 'awaiting_review'
                : ($month['approved'] ? 'approved' : ($month['forwarded'] ? 'forwarded' : ($month['pending'] ? 'pending' : 'not_planned')));

            return [
                'customer_id' => $row['id'], 'name' => $row['name'], 'code' => $row['code'],
                'city' => $cities->get($row['id']), 'state' => $row['state'], 'employee' => $row['employee'],
                'latest_outstanding' => $row['closing'],
                'outstanding_amount' => $row['closing'],
                'monthly_outstanding' => $month['monthly_outstanding'],
                'outstanding_at_planning' => $month['outstanding'] ?? null,
                'collection_plan' => $planned,
                'range_totals' => $this->rangeTotals(collect($row['monthly'])),
                'input_amount' => $month['can_edit'] && $month['draft_amount'] !== null ? $month['draft_amount'] : ($month['forwarded_amount'] ?? $month['own_pending_amount'] ?? $planned),
                'draft_amount' => $month['draft_amount'],
                'draft_updated_at' => $month['draft_updated_at'],
                'has_draft' => $month['draft_amount'] !== null,
                'collected_amount' => $actual,
                'pending_collection' => $planned === null ? null : max(0, (float) $planned - (float) $actual),
                'achievement_percent' => $this->achievement($planned, $actual),
                'can_edit' => $month['can_edit'],
                'status' => $month['can_edit'] && $month['draft_amount'] !== null ? 'draft' : $submissionStatus,
                'submission_status' => $submissionStatus,
                'submitted_amount' => $month['forwarded_amount'] ?? $month['own_pending_amount'] ?? null,
                'pending_approver' => $month['pending_approver'] ?? null,
                'review' => $month['review'],
            ];
        })->values();
        $trend = $data['months']->reverse()->map(function ($month, $key) use ($rows) {
            $planned = $rows->sum(fn ($row) => $row['monthly'][$key]['planned']);
            $actual = $rows->sum(fn ($row) => $row['monthly'][$key]['actual']);

            return [
                'month' => $key, 'label' => $month->format('M Y'),
                'planned_amount' => $planned, 'collected_amount' => $actual,
                'pending_collection' => max(0, $planned - $actual),
                'achievement_percent' => $this->achievement($planned, $actual),
            ];
        })->values();
        $selected = $trend->firstWhere('month', $selectedMonth);
        $balances = $rows->map(fn ($row) => $row['monthly'][$selectedMonth]['monthly_outstanding'])
            ->filter(fn ($amount) => $amount !== null);
        $summary = [
            'total_outstanding' => $rows->sum('closing'),
            'monthly_outstanding' => $balances->isEmpty() ? null : $balances->sum(),
            'collection_target' => $selected['planned_amount'],
            'collected_amount' => $selected['collected_amount'],
            'pending_collection' => $selected['pending_collection'],
            'achievement_percent' => $selected['achievement_percent'],
            'submitted_amount_awaiting_approval' => $rows->sum(fn ($row) => $row['monthly'][$selectedMonth]['forwarded_amount'] ?? $row['monthly'][$selectedMonth]['own_pending_amount'] ?? 0),
        ];

        return response()->json(['message' => 'Payment collection dashboard retrieved.', 'data' => [
            'selected_month' => $selectedMonth,
            'month_label' => CarbonImmutable::parse($selectedMonth.'-01')->format('F Y'),
            'date_range' => $request->attributes->get('collection_date_range'),
            'range_summary' => $this->rangeTotals($trend->map(fn ($entry) => ['planned' => $entry['planned_amount'], 'actual' => $entry['collected_amount']])),
            'current_month' => $report['current_month'],
            'can_plan_selected_month' => $selectedMonth > $report['current_month'],
            'filters' => $request->only(['month', 'search', 'employee', 'state', 'party', 'page', 'date_filter', 'start_date', 'end_date', 'from_month', 'to_month']),
            'summary' => $summary,
            'monthly_trend' => $trend,
            'parties' => $items,
            'footer_totals' => [
                'outstanding_amount' => $summary['total_outstanding'],
                'monthly_outstanding' => $summary['monthly_outstanding'],
                'collection_plan' => $summary['collection_target'],
                'collected_amount' => $summary['collected_amount'],
                'achievement_percent' => $summary['achievement_percent'],
            ],
            'filter_options' => ['employees' => $report['employees'], 'states' => $report['states']],
            'pagination' => $report['pagination'],
            'pending_approval_count' => $report['pending_approval_count'],
        ]]);
    }

    private function rangeTotals(Collection $months): array
    {
        $unknown = $months->isNotEmpty() && $months->every(fn ($month) => ($month['planned'] ?? null) === null);
        $planned = $months->sum('planned');
        $actual = $months->sum('actual');

        return [
            'collection_target' => $unknown ? null : $planned,
            'collected_amount' => $unknown ? null : $actual,
            'pending_collection' => $unknown ? null : max(0, $planned - $actual),
            'achievement_percent' => $unknown ? null : $this->achievement($planned, $actual),
        ];
    }

    protected function partyCities(Collection $ids): Collection
    {
        return $ids->isEmpty() ? collect() : Customer::query()->whereKey($ids)->pluck('city', 'id');
    }

    private function achievement($planned, $actual): ?float
    {
        return $planned > 0 ? round((float) $actual / (float) $planned * 100, 2) : null;
    }

    protected function draftStorageAvailable(): bool
    {
        return app(PaymentCollectionDrafts::class)->available();
    }

    private function requireDraftStorage(): void
    {
        if (! $this->draftStorageAvailable()) {
            throw new HttpResponseException(response()->json([
                'message' => 'Collection plan drafts are unavailable. Check server file-storage permissions.',
            ], 503));
        }
    }

    protected function visibleDrafts(Request $request, Collection $ids, ?CarbonImmutable $from, ?CarbonImmutable $to): Collection
    {
        if ($ids->isEmpty() || ! $request->user() || ! $this->draftStorageAvailable()) {
            return collect();
        }
        $query = app(PaymentCollectionDrafts::class)->owned($request->user())->whereIn('customer_id', $ids);
        if ($from && $to) {
            $query->whereBetween('collection_month', [$from->toDateString(), $to->toDateString()]);
        }

        return $query->keyBy(fn ($draft) => $draft->customer_id.'/'.substr($draft->collection_month, 0, 7));
    }

    public function drafts(Request $request)
    {
        $filters = $request->validate([
            'collection_month' => ['nullable', 'date_format:Y-m', 'regex:/\A[1-9][0-9]{3}-(?:0[1-9]|1[0-2])\z/'],
            'customer_id' => 'nullable|integer|min:1',
            'page' => 'nullable|integer|min:1',
        ]);
        $this->requireDraftStorage();
        $query = app(PaymentCollectionDrafts::class)->owned($request->user());
        if (isset($filters['collection_month'])) {
            $query->where('collection_month', $filters['collection_month'].'-01');
        }
        if (isset($filters['customer_id'])) {
            $query->where('customer_id', $filters['customer_id']);
        }
        $sorted = $query->sortBy([['collection_month', 'desc'], ['customer_id', 'asc']])->values();
        $page = (int) ($filters['page'] ?? 1);
        $drafts = new LengthAwarePaginator($sorted->forPage($page, 30), $sorted->count(), 30, $page);

        return response()->json(['message' => 'Collection plan drafts retrieved.', 'data' => [
            'items' => $drafts->getCollection()->map(fn ($draft) => $this->draftData($draft))->values(),
            'pagination' => ['current_page' => $drafts->currentPage(), 'per_page' => $drafts->perPage(),
                'total' => $drafts->total(), 'last_page' => $drafts->lastPage()],
        ]]);
    }

    public function store(Request $request)
    {
        $request->validate(['save_as' => 'sometimes|required|in:draft,final']);
        if ($request->input('save_as', 'final') === 'final') {
            return parent::store($request);
        }
        $input = $request->validate([
            'customer_id' => 'required|integer|min:1',
            'collection_month' => ['required', 'date_format:Y-m', 'regex:/\A[1-9][0-9]{3}-(?:0[1-9]|1[0-2])\z/'],
            'planned_amount' => ['required', 'regex:/\A[0-9]{1,13}(?:\.[0-9]{1,2})?\z/'],
        ]);
        $this->planStorageAvailable();
        $this->requireDraftStorage();
        $draft = app(PaymentCollectionDrafts::class)->save($request->user(), $input);

        return response()->json(['message' => 'Collection plan saved as draft.', 'data' => $this->draftData($draft)]);
    }

    private function draftData(object $draft): array
    {
        return [
            'id' => $draft->id, 'customer_id' => $draft->customer_id,
            'collection_month' => substr($draft->collection_month, 0, 7),
            'planned_amount' => $draft->planned_amount, 'status' => 'draft',
            'updated_at' => $draft->updated_at,
        ];
    }

    public function bulkStore(Request $request)
    {
        $validated = $request->validate([
            'save_as' => 'sometimes|required|in:draft,final',
            'plans' => 'required|array|min:1|max:360',
            'plans.*' => 'required|array',
            'plans.*.customer_id' => 'required|integer|min:1|distinct',
            'plans.*.collection_month' => ['required', 'date_format:Y-m', 'regex:/\A[1-9][0-9]{3}-(?:0[1-9]|1[0-2])\z/'],
            'plans.*.planned_amount' => ['required', 'regex:/\A[0-9]{1,13}(?:\.[0-9]{1,2})?\z/'],
        ]);
        if (($validated['save_as'] ?? 'final') === 'draft') {
            $this->planStorageAvailable();
            $this->requireDraftStorage();
        }
        $results = [];
        foreach ($validated['plans'] as $index => $input) {
            $input['save_as'] = $validated['save_as'] ?? 'final';
            $child = Request::create($request->url(), 'POST', $input);
            $child->headers->replace($request->headers->all());
            $child->setJson(new InputBag($input));
            $child->setUserResolver($request->getUserResolver());
            try {
                $response = $this->store($child);
                $results[] = ['index' => $index, 'customer_id' => (int) $input['customer_id'], 'success' => true,
                    ...$response->getData(true)];
            } catch (ValidationException $exception) {
                $results[] = ['index' => $index, 'customer_id' => (int) $input['customer_id'], 'success' => false,
                    'status' => 422, 'message' => $exception->getMessage(), 'errors' => $exception->errors()];
            } catch (NotFoundHttpException) {
                $results[] = ['index' => $index, 'customer_id' => (int) $input['customer_id'], 'success' => false,
                    'status' => 404, 'message' => 'Party not found or unavailable for planning.'];
            }
        }
        $saved = collect($results)->where('success', true)->count();

        return response()->json(['message' => 'Collection plan submissions processed.', 'data' => [
            'saved' => $saved, 'failed' => count($results) - $saved, 'results' => $results,
        ]]);
    }

    protected function submissionResponse(Request $request, string $message)
    {
        if ($this->draftStorageAvailable()) {
            app(PaymentCollectionDrafts::class)->discardSubmitted($request->user(), $request->only(['customer_id', 'collection_month', 'planned_amount']));
        }

        $plan = PaymentCollectionPlan::query()->where('customer_id', $request->input('customer_id'))
            ->where('collection_month', $request->input('collection_month').'-01')
            ->firstOrFail();

        return response()->json(['message' => $message, 'data' => [
            'id' => $plan->id,
            'customer_id' => $plan->customer_id,
            'collection_month' => substr($plan->collection_month, 0, 7),
            'planned_amount' => $plan->planned_amount,
            'pending_amount' => $plan->pending_amount,
            'outstanding_at_planning' => $plan->outstanding_at_planning,
            'previous_month_end_outstanding' => $plan->previous_month_end_outstanding,
            'status' => 'pending',
        ]]);
    }

    protected function reviewResponse(?User $next)
    {
        return response()->json(['message' => $next
            ? 'Collection target forwarded to '.$next->name.' for approval.'
            : 'Collection target approved.', 'data' => [
                'status' => $next ? 'forwarded' : 'approved',
                'next_reviewer' => $next ? ['id' => $next->id, 'name' => $next->name] : null,
            ]]);
    }

    protected function bulkReviewResponse(int $approved, int $forwarded, int $skipped, ?string $warning)
    {
        return response()->json(['message' => 'Collection target review completed.', 'data' => [
            'approved' => $approved, 'forwarded' => $forwarded, 'skipped' => $skipped,
            'warning' => $skipped ? ($warning ?? 'They are no longer awaiting your approval.') : null,
        ]]);
    }
}
