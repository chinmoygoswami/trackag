<?php

namespace App\Http\Controllers;

use App\Models\TallyInvoiceOutstanding;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PartyOutstandingController extends Controller
{
    public function index(): View
    {
        $model = new TallyInvoiceOutstanding;
        $records = $model->getConnection()->getSchemaBuilder()->hasTable($model->getTable())
            ? $model->newQuery()->orderByDesc('id')->get()
            : collect();

        return view('admin.order.party_outstanding', compact('records'));
    }

    public function bulkDelete(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'required|integer|min:1|distinct',
        ]);

        $deleted = TallyInvoiceOutstanding::whereIn('id', $data['ids'])->delete();

        return response()->json(['success' => true, 'deleted' => $deleted]);
    }
}
