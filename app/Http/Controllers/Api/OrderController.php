<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductPacking;
use App\Models\State;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class OrderController extends Controller
{
    public function dispatchData(Request $request, $id)
    {
        $user = $request->user();
        $query = Order::query();

        if (!$user->hasAnyRole(['master_admin', 'sub_admin'])) {
            $query->where('user_id', $user->id);
        }

        $order = $query->find($id);
        if (!$order) {
            return response()->json(['status' => false, 'message' => 'Order not found'], 404);
        }

        return app(\App\Http\Controllers\OrderController::class)->getDispatchData($order);
    }

    public function getProductList(Request $request)
    {
        $request->validate([
            'order_type' => 'required|in:cash,debit'
        ]);

        $user = Auth::user();
        $stateId = $user->state_id;
        $orderType = $request->order_type;

        $products = Product::where('status', 1)
            ->whereHas('productStates', function ($q) use ($stateId, $orderType) {

                $q->where('state_id', $stateId);

                if ($orderType == 'cash') {
                    $q->where('is_ncr', 1);
                }

                if ($orderType == 'debit') {
                    $q->where('is_rpl', 1);
                }
            })
            ->select('id', 'product_name')
            ->get();

        return response()->json([
            'status' => true,
            'data' => $products
        ]);
    }

    public function getProductPackings(Request $request)
    {
        $request->validate([
            'product_id' => 'required',
            'order_type' => 'required|in:cash,debit'
        ]);

        $user = Auth::user();
        $stateId = $user->state_id;
        $orderType = $request->order_type;

        $packings = ProductPacking::where('product_id', $request->product_id)
            ->where('status', 1)
            ->whereHas('packingStates', function ($q) use ($stateId, $orderType) {
                $q->where('state_id', $stateId);
            })
            ->select('id','packing_value','packing_size')
            ->get();

        return response()->json([
            'status' => true,
            'data' => $packings
        ]);
    }

    public function getPackingDetails(Request $request)
    {
        $request->validate([
            'packing_id' => 'required',
            'order_type' => 'required|in:cash,debit',
            'qty' => 'required|numeric|min:1',
        ]);

        $user = Auth::user();
        $stateId = $user->state_id;
        $orderType = $request->order_type;
        $qty = $request->qty;

        $packing = ProductPacking::with([
                'product:id,product_name,gst',
                'prices' => function ($q) use ($stateId) {
                    $q->where('state_id', $stateId);
                }
            ])
            ->where('id', $request->packing_id)
            ->where('status', 1)
            ->firstOrFail();

        $priceData = $packing->prices->first();

        $unitPrice = $orderType == 'cash'
            ? optional($priceData)->cash_price ?? 0
            : optional($priceData)->credit_price ?? 0;

        $totalPrice = $qty * $packing->unit_in_shipper * $unitPrice;

        $gstPercent = optional($packing->product)->gst ?? 0;

        $gstAmount = ($totalPrice * $gstPercent) / 100;

        $grandTotal = $totalPrice + $gstAmount;

        return response()->json([
            'status' => true,
            'data' => [
                'product_name' => optional($packing->product)->product_name,
                'packing_id' => $packing->id,
                'packing_value' => $packing->packing_value,
                'packing_size' => $packing->packing_size,
                'shipper_type' => $packing->shipper_type,
                'shipper_size' => (string) $packing->shipper_size,
                'unit_in_shipper' => $packing->unit_in_shipper,
                'qty' => $qty,
                'gst_percent' => $gstPercent,
                'gst_amount' => $gstAmount,
                'unit_price' => $unitPrice,
                'total_price' => $totalPrice,
                'grand_total' => $grandTotal
            ]
        ]);
    }

    public function index()
    {
        $orders = Order::with([
            'customer:id,agro_name',
            'items.product:id,product_name',
            'items.packing:id,packing_value,packing_size',
            'items.dispatches'
        ])
        ->where('user_id', auth()->id())
        ->latest()
        ->get();

        $data = $orders->map(function ($order) {

            return [
                'order_id' => $order->id,
                'order_no' => $order->order_no,
                'party_id' => $order->party_id,
                'party_name' => $order->customer->agro_name ?? null,  // 🔥 Agro Name

                'order_type' => $order->order_type,
                'depo_id' => $order->depo_id,
                'delivery_place' => $order->delivery_place,
                'preferred_transport' => $order->preferred_transport,
                'remark' => $order->remark,
                'status' => $order->status,
                'created_at' => $order->created_at->format('d-m-Y'),

                'products' => $order->items->map(function ($item) {
                    $dispatched_qty = $item->dispatches->sum('dispatch_qty');
                    $pending_qty = $item->qty - $dispatched_qty;
                    return [
                        'product_id' => $item->product_id,
                        'packing_id' => $item->packing_id,
                        'product_name' => $item->product->product_name ?? null,
                        'packing_value' => $item->packing->packing_value ?? null,
                        'packing_size' => $item->packing->packing_size ?? null,
                        'shipper_size' => $item->shipper_size,
                        'price' => $item->price,
                        'total_price' => $item->total_price,
                        'gst' => $item->gst,
                        'discount' => $item->discount,
                        'grand_total' => $item->grand_total,
                        'qty' => $item->qty,
                        'dispatched_qty' => $dispatched_qty,
                        'pending_qty' => $pending_qty
                    ];
                })
            ];
        });

        return response()->json([
            'status' => true,
            'data' => $data
        ]);
    }
        
    public function store(Request $request)
    {
        $request->validate([
            'party_id' => 'required',
            'order_type' => 'required|in:cash,debit',
            'products' => 'required|array|min:1',
        ]);

        $user = Auth::user();

        // 🔹 Get State Code
        $state = State::find($user->state_id); 
        $stateCode = $state ? $state->state_code : 'ORD';


        // 🔹 Get Last Order
        $lastOrder = Order::where('order_no', 'like', $stateCode . '-%')
            ->latest()
            ->first();


        $nextNumber = 1;

        if ($lastOrder) {
            $lastNumber = (int) substr($lastOrder->order_no, -4);
            $nextNumber = $lastNumber + 1;
        }

        // 🔹 Generate Order Number
        $orderNo = $stateCode . '-ORD-' . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);


        // 🔹 Create Order
        $order = Order::create([
            'order_no' => $orderNo,
            'user_id' => $user->id,
            'party_id' => $request->party_id,
            'order_type' => $request->order_type,
            'depo_id' => $request->depo_id,
            'delivery_place' => $request->delivery_place,
            'preferred_transport' => $request->preferred_transport,
            'remark' => $request->remark,
            'status' => 'pending'
        ]);


        // 🔹 Store Products
        foreach ($request->products as $item) {


            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $item['product_id'],
                'packing_id' => $item['packing_id'] ?? null,
                'shipper_size' => $item['shipper_size'] ?? null,
                'price' => $item['price'],
                'total_price' => $item['total_price'],
                'gst' => $item['gst'] ?? 0,
                'discount' => $item['discount'] ?? 0,
                'grand_total' => $item['grand_total'],
                'qty' => $item['qty'] ?? 1
            ]);
        }

        return response()->json([
            'status' => true,
            'message' => 'Order Created Successfully',
            'order_id' => $order->id,
            'order_no' => $orderNo
        ]);
    }
    public function update(Request $request, $id)
    {
        $request->validate([
            'party_id' => 'required',
            'order_type' => 'required|in:cash,debit',
            'products' => 'required|array|min:1',
        ]);

        $order = Order::findOrFail($id);

        // 🔹 Update Order Main Details
        $order->update([
            'party_id' => $request->party_id,
            'order_type' => $request->order_type,
            'depo_id' => $request->depo_id,
            'delivery_place' => $request->delivery_place,
            'preferred_transport' => $request->preferred_transport,
            'remark' => $request->remark,
        ]);

        // 🔹 Delete Old Order Items
        OrderItem::where('order_id', $order->id)->delete();

        // 🔹 Insert New Order Items
        foreach ($request->products as $item) {

            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $item['product_id'],
                'packing_id' => $item['packing_id'] ?? null,
                'shipper_size' => $item['shipper_size'] ?? null,
                'price' => $item['price'],
                'total_price' => $item['total_price'],
                'gst' => $item['gst'] ?? 0,
                'discount' => $item['discount'] ?? 0,
                'grand_total' => $item['grand_total'],
                'qty' => $item['qty'] ?? 1
            ]);
        }

        return response()->json([
            'status' => true,
            'message' => 'Order Updated Successfully',
            'order_id' => $order->id
        ]);
    }
    public function destroy($id)
    {
        $order = Order::where('id', $id)
            // ->where('user_id', auth()->id())
            ->first();

        if (!$order) {
            return response()->json([
                'status' => false,
                'message' => 'Order not found'
            ], 404);
        }

        // delete order items first
        $order->items()->delete();

        // delete order
        $order->delete();

        return response()->json([
            'status' => true,
            'message' => 'Order deleted successfully'
        ]);
    }

    public function orderDetails(Request $request, $id)
    {

        $order = Order::with([
            'customer',
            'items.product',
            'items.packing',
            'items.dispatches.detail'
        ])->where('user_id', auth()->id())->find($id);

        if (!$order) {
            return response()->json([
                'status' => false,
                'message' => 'Order not found',
            ], 404);
        }

        $dispatchInfo = $this->getOrderDispatchInfo($order);
        $items = $this->getOrderPdfItems($order);
        $grandTotal = collect($items)->sum('total_price');
        $companyLogoPath = $this->getCompanyLogoPath($request);

        $pdf = Pdf::loadView('api.order.pdf', compact('order', 'dispatchInfo', 'items', 'grandTotal', 'companyLogoPath'))
            ->setPaper('a4', 'portrait');

        $fileName = 'order_'.$order->id.'_'.time().'.pdf';
        $path = 'order_pdfs/'.$fileName;

        Storage::disk('public')->put($path, $pdf->output());
        $pdfUrl = $request->getSchemeAndHttpHost() . '/storage/' . $path;

        return response()->json([
            'status' => true,
            'message' => 'Order PDF generated successfully',
            'data' => [
                'order_id' => $order->id,
                'order_no' => $order->order_no,
                'pdf_url' => $pdfUrl,
            ],
        ]);
    }

    private function getOrderDispatchInfo(Order $order): array
    {
        foreach ($order->items as $item) {
            foreach ($item->dispatches as $dispatch) {
                if ($dispatch->detail) {
                    return [
                        'transport_name' => $dispatch->detail->transport_name,
                        'lr_number' => $dispatch->detail->lr_number,
                        'vehicle_no' => $dispatch->detail->vehicle_no,
                        'dispatch_date' => $dispatch->detail->dispatch_date,
                    ];
                }
            }
        }

        return [
            'transport_name' => $order->transport_name,
            'lr_number' => $order->lr_number,
            'vehicle_no' => null,
            'dispatch_date' => $order->dispatch_date,
        ];
    }

    private function getOrderPdfItems(Order $order): array
    {
        return $order->items->map(function ($item) {
            $dispatchQty = $item->dispatches->sum('dispatch_qty');
            $qty = $dispatchQty > 0 ? $dispatchQty : ($item->qty ?? 0);
            $gstPercent = $item->product->gst ?? $item->gst ?? 0;
            $price = (float) ($item->price ?? 0);
            $totalBeforeGst = $price * $qty;
            $totalPrice = $totalBeforeGst + (($totalBeforeGst * $gstPercent) / 100);

            return [
                'product_name' => $item->product->product_name ?? '-',
                'packing' => trim(($item->packing->packing_value ?? '') . ' ' . ($item->packing->packing_size ?? '')) ?: '-',
                'price' => $price,
                'dispatch_qty' => $qty,
                'gst_percent' => $gstPercent,
                'total_price' => round($totalPrice, 2),
            ];
        })->toArray();
    }

    private function getCompanyLogoPath(Request $request): ?string
    {
        $companyCode = $request->header('X-Company-Code');

        if (!$companyCode) {
            return null;
        }

        $centralConnection = config('tenancy.database.central_connection', 'mysql');
        $company = DB::connection($centralConnection)
            ->table('companies')
            ->where('code', $companyCode)
            ->first();

        if (!$company || empty($company->logo)) {
            return null;
        }

        $publicLogoPath = public_path('storage/' . $company->logo);
        if (file_exists($publicLogoPath)) {
            return $publicLogoPath;
        }

        $storageLogoPath = base_path('storage/app/public/' . $company->logo);
        return file_exists($storageLogoPath) ? $storageLogoPath : null;
    }
}
