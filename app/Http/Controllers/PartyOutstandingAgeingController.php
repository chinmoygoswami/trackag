<?php

namespace App\Http\Controllers;

use App\Models\TallyInvoiceOutstanding;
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

        $today = CarbonImmutable::today();
        return view('admin.party.outstanding-ageing', [
            'rows' => $report->forUser($request->user(), $today),
            'today' => $today,
            'buckets' => PartyOutstandingAgeing::BUCKETS,
        ]);
    }
}
