<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\TallyInvoiceOutstanding;
use App\Models\User;
use App\Services\PartyOutstandingAgeing;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PartyOutstandingAgeingController extends Controller
{
    public function __invoke(Request $request, PartyOutstandingAgeing $report): View
    {
        $user = $request->user();
        $employeeIds = $user->hasAnyRole(['master_admin', 'sub_admin']) ? null
            : User::where('reporting_to', $user->id)->pluck('id')->push($user->id)->all();

        $customers = Customer::with(['user:id,name,state_id', 'user.state:id,name', 'state:id,name'])
            ->where('type', 'web')->where('is_active', 1)
            ->get(['id', 'party_code', 'agro_name', 'user_id', 'state_id']);

        $model = new TallyInvoiceOutstanding;
        $schema = $model->getConnection()->getSchemaBuilder();
        $rows = [];
        if ($schema->hasTable($model->getTable())) {
            $invoices = $model->newQuery()
                ->select(['financial_year', 'party_name', 'invoice_date', 'pending_amount', 'due_on', 'overdue_by'])
                ->selectRaw($schema->hasColumn($model->getTable(), 'master_id') ? 'master_id' : 'NULL as master_id')
                ->orderByDesc('id')->cursor();
            $rows = $report->rows($invoices, $customers, $employeeIds, CarbonImmutable::today());
        }

        return view('admin.party.outstanding-ageing', [
            'rows' => $rows,
            'buckets' => PartyOutstandingAgeing::BUCKETS,
        ]);
    }
}
