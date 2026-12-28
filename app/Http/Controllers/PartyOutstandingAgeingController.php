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
        $model = new TallyInvoiceOutstanding;
        if (! in_array($request->getHost(), config('tenancy.central_domains'), true)) {
            // Capture the domain middleware's selection before model resolution can switch connections.
            $database = config('database.connections.tenant.database');
            abort_unless(config('database.default') === 'tenant' && $database && $database !== 'default_tenant_db', 403);
            // Reject stale context before the shared model trait can reconfigure the tenant connection.
            abort_if(tenancy()->tenant && tenancy()->tenant->getDatabaseName() !== $database, 403);
            $connection = $model->getConnection();
            $tenant = tenancy()->tenant;
            abort_unless($tenant && $tenant->getDatabaseName() === $database
                && $connection->getName() === 'tenant' && $connection->getDatabaseName() === $database
                && $request->hasSession() && $request->session()->get('logged_in_tenant_id') === $tenant->id, 403);
        } else {
            abort_if(tenancy()->tenant !== null || $model->getConnectionName() !== 'mysql', 403);
        }

        $user = $request->user();
        $employeeIds = $user->hasAnyRole(['master_admin', 'sub_admin']) ? null
            : User::where('reporting_to', $user->id)->pluck('id')->push($user->id)->all();

        $customers = Customer::with(['user:id,name,state_id', 'user.state:id,name', 'state:id,name'])
            ->where('type', 'mobile')->where('is_active', 1)
            ->get(['id', 'party_code', 'agro_name', 'user_id', 'state_id']);

        $schema = $model->getConnection()->getSchemaBuilder();
        $today = CarbonImmutable::today();
        $rows = [];
        if ($schema->hasTable($model->getTable())) {
            $invoices = $model->newQuery()
                ->select(['financial_year', 'party_name', 'invoice_date', 'pending_amount'])
                ->selectRaw($schema->hasColumn($model->getTable(), 'master_id') ? 'master_id' : 'NULL as master_id')
                ->orderByDesc('id')->cursor();
            $rows = $report->rows($invoices, $customers, $employeeIds, $today);
        }

        return view('admin.party.outstanding-ageing', [
            'rows' => $rows,
            'today' => $today,
            'buckets' => PartyOutstandingAgeing::BUCKETS,
        ]);
    }
}
