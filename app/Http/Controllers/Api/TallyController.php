<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tally\OpeningClosingRequest;
use App\Http\Requests\Tally\InvoiceOutstandingRequest;
use App\Models\TallyInvoiceOutstanding;
use App\Http\Requests\Tally\PartySyncRequest;
use App\Http\Requests\Tally\SalesBillRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

class TallyController extends Controller
{
    public function partySync(PartySyncRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            $data = collect($validated['Data']);
            
            // Get all unique, non-empty master_ids from the request
            $masterIds = $data->pluck('master_id')->filter(function ($val) {
                return $val !== null && $val !== '';
            })->unique();
            
            // Fetch all existing master_ids in a single query
            $existingMasterIds = \App\Models\TallyPartySync::whereIn('master_id', $masterIds)
                ->pluck('master_id')
                ->toArray();
            
            foreach ($data as $item) {
                // Skip if this master_id already exists in the database
                if (isset($item['master_id']) && $item['master_id'] !== '' && in_array($item['master_id'], $existingMasterIds)) {
                    continue;
                }
                
                $item['raw_payload'] = $item;
                \App\Models\TallyPartySync::create($item);
            }

            return $this->successResponse();
        } catch (Throwable $exception) {
            return $this->errorResponse($exception, 'party-sync');
        }
    }

    public function salesBill(SalesBillRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            
            foreach ($validated['Data'] as $item) {
                $item['gst_amount'] = $item['gst_amount'] ?? 0;
                $item['raw_payload'] = $item;
                
                if (isset($item['invoice_no']) && $item['invoice_no'] !== '') {
                    \App\Models\TallySalesBill::updateOrCreate(
                        [
                            'invoice_no' => $item['invoice_no'],
                            'product_name_with_packing' => $item['product_name_with_packing'],
                            'financial_year' => $item['financial_year']
                        ],
                        $item
                    );
                } else {
                    \App\Models\TallySalesBill::create($item);
                }
            }

            return $this->successResponse();
        } catch (Throwable $exception) {
            return $this->errorResponse($exception, 'sales-bill');
        }
    }

    public function openingClosing(OpeningClosingRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            
            $data = collect($validated['Data']);
            
            foreach ($data as $item) {
                $item['raw_payload'] = $item;
                
                if (isset($item['master_id']) && $item['master_id'] !== '') {
                    \App\Models\TallyOpeningClosing::updateOrCreate(
                        ['master_id' => $item['master_id']],
                        $item
                    );
                } else {
                    \App\Models\TallyOpeningClosing::create($item);
                }
            }

            return $this->successResponse();
        } catch (Throwable $exception) {
            return $this->errorResponse($exception, 'opening-closing');
        }
    }

    public function partywisePaymentCredit(\App\Http\Requests\Tally\PartywisePaymentCreditRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            
            foreach ($validated['Data'] as $item) {
                $item['raw_payload'] = $item;
                
                if (isset($item['voucher_no']) && $item['voucher_no'] !== '') {
                    \App\Models\TallyPartywisePaymentCredit::updateOrCreate(
                        ['voucher_no' => $item['voucher_no']],
                        $item
                    );
                } else {
                    \App\Models\TallyPartywisePaymentCredit::create($item);
                }
            }

            return $this->successResponse();
        } catch (Throwable $exception) {
            return $this->errorResponse($exception, 'partywise-payment-credit');
        }
    }

    public function invoiceOutstanding(InvoiceOutstandingRequest $request): JsonResponse
    {
        try {
            $items = $request->validated()['Data'];
            $model = new TallyInvoiceOutstanding;
            $connection = $model->getConnection();
            $connection->transaction(function () use ($connection, $model, $items) {
                foreach ($items as $item) {
                    $timestamp = now();
                    $connection->table($model->getTable())->upsert([
                        'master_id' => $item['master_id'] ?? null,
                        'sr_no' => $item['sr_no'] ?? null,
                        'financial_year' => $item['financial_year'],
                        'invoice_date' => $item['invoice_date'],
                        'invoice_no' => $item['invoice_no'],
                        'party_name' => $item['party_name'],
                        'bill_type' => $item['bill_type'],
                        'bill_amount' => $item['bill_amount'],
                        'credit_amount' => $item['credit_amount'],
                        'pending_amount' => $item['pending_amount'],
                        'due_on' => $item['due_on'] ?? null,
                        'overdue_by' => $item['overdue_by'] ?? null,
                        'raw_payload' => json_encode($item, JSON_THROW_ON_ERROR),
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ], ['financial_year', 'invoice_no', 'party_name', 'bill_type'], [
                        'master_id', 'sr_no', 'invoice_date', 'bill_amount', 'credit_amount', 'pending_amount',
                        'due_on', 'overdue_by', 'raw_payload', 'updated_at',
                    ]);
                }
            });

            return $this->successResponse(count($items));
        } catch (Throwable $exception) {
            return $this->errorResponse($exception, 'invoice-outstanding');
        }
    }

    public function deleteInvoiceOutstanding(): JsonResponse
    {
        try {
            $model = new TallyInvoiceOutstanding;
            $connection = $model->getConnection();
            $deleted = $connection->transaction(fn () => $connection->table($model->getTable())->delete());

            return response()->json([
                'status' => true,
                'success' => true,
                'count' => $deleted,
                'message' => 'Invoice outstanding data deleted successfully',
                'data' => [],
            ]);
        } catch (Throwable $exception) {
            return $this->errorResponse($exception, 'invoice-outstanding-delete');
        }
    }

    private function successResponse(int $count = 0): JsonResponse
    {
        return response()->json([
            'status' => true,
            'success' => true,
            'count' => $count,
            'message' => 'Data received successfully',
            'data' => [],
        ]);
    }

    private function errorResponse(Throwable $exception, string $endpoint): JsonResponse
    {
        Log::error('Tally integration failed.', [
            'endpoint' => $endpoint,
            'message' => $exception->getMessage(),
            'exception' => $exception,
        ]);

        return response()->json([
            'status' => false,
            'message' => 'Something went wrong',
        ], 500);
    }
}
