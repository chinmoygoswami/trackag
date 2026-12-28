<?php
use App\Http\Controllers\Api\ApiAuthController;
use App\Http\Controllers\Api\ApiTripController;
use App\Http\Controllers\Api\BudgetApiController;
use App\Http\Controllers\Api\MobileSalesBillController;
use App\Http\Controllers\Api\CommanController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\AdminTaDaReportController;
use App\Http\Controllers\Api\AdminExpenseReportController;
use App\Http\Controllers\Api\AdminFarmerListController;
use App\Http\Controllers\Api\AdminFarmVisitReportController;
use App\Http\Controllers\Api\AdminPartyVisitReportController;
use App\Http\Controllers\Api\AdminOrderReportController;
use App\Http\Controllers\Api\MasterDataController;
use App\Http\Controllers\Api\FailedJobController;
use App\Http\Controllers\Api\FarmerController;
use App\Http\Controllers\Api\LocationApiController;
use App\Http\Controllers\Api\PartyController;
use App\Http\Controllers\Api\PartyPaymentController;
use App\Http\Controllers\Api\PartyPerformanceController;
use App\Http\Controllers\Api\FarmVisitController;
use App\Http\Controllers\Api\MonthlyPlanApiController;
use App\Http\Controllers\Api\MonthlyPlanReportController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\OrderImageController;
use App\Http\Controllers\Api\FarmerOrderController;
use App\Http\Controllers\Api\StockController;
use App\Http\Controllers\Api\TallyAuthController;
use App\Http\Controllers\Api\AdminReportController;
use App\Http\Controllers\Api\AdminUnifiedReportController;
use App\Http\Controllers\Api\TallyController;
use App\Http\Middleware\EnsureTallyAccessToken;
use Illuminate\Support\Facades\Route;
use App\Http\Middleware\TenantAuthenticate;

// Existing Auth API routes
Route::post('/login', [ApiAuthController::class, 'login']);
Route::post('/login_new', [ApiAuthController::class, 'login_new']);
Route::get('locations', [LocationApiController::class, 'index']);
Route::post('/failedJobs', [FailedJobController::class, 'store']);
Route::get('/apk-list', [ApiAuthController::class, 'getApklist']);

Route::prefix('tally')->group(function () {
    Route::post('/login', [TallyAuthController::class, 'login']);

    Route::middleware(EnsureTallyAccessToken::class)->group(function () {
        Route::get('/party-sync', [TallyController::class, 'partySync']);
        Route::post('/party-sync', [TallyController::class, 'partySync']);
        Route::get('/sales-bill', [TallyController::class, 'salesBill']);
        Route::post('/sales-bill', [TallyController::class, 'salesBill']);
        Route::get('/opening-closing', [TallyController::class, 'openingClosing']);
        Route::post('/opening-closing', [TallyController::class, 'openingClosing']);
        Route::post('/partywise-payment-credit', [TallyController::class, 'partywisePaymentCredit']);
        Route::post('/invoice-outstanding', [TallyController::class, 'invoiceOutstanding']);
        Route::delete('/invoice-outstanding', [TallyController::class, 'deleteInvoiceOutstanding']);

    });

    // Mobile Sales Bill APIs (Authenticated via Mobile App tokens instead of Tally Desktop tokens)
    Route::middleware([\App\Http\Middleware\TenantAuthenticate::class])->group(function () {
        Route::group(['prefix' => 'sales-bill-register'], function () {
            Route::post('/states', [MobileSalesBillController::class, 'getStates']);
            Route::post('/employees', [MobileSalesBillController::class, 'getEmployees']);
            Route::post('/parties', [MobileSalesBillController::class, 'getParties']);
            Route::post('/bills', [MobileSalesBillController::class, 'getSalesBills']);
            Route::post('/bills/details', [MobileSalesBillController::class, 'getSalesBillDetails']);
        });
    });
});
Route::middleware([TenantAuthenticate::class])->group(function () {
    Route::post('/admin/party-outstanding-report', \App\Http\Controllers\Api\PartyOutstandingReportController::class)
        ->middleware('permission:view_order');
    Route::get('/admin/party-followups', [\App\Http\Controllers\Api\PartyFollowupReportController::class, 'index']);
    Route::post('/logout', [ApiAuthController::class, 'logout']);
    Route::post('/profile', [ApiAuthController::class, 'profile']);
    Route::post('/change-password', [ApiAuthController::class, 'changePassword']);

    Route::get('/trip/customers', [ApiTripController::class, 'fetchCustomer']);
    Route::get('/tourDetails', [ApiTripController::class, 'getTourDetails']);
    Route::get('/trips', [ApiTripController::class, 'index']);
    Route::post('/trips/store', [ApiTripController::class, 'storeTrip']);
    Route::post('/trips/log-point', [ApiTripController::class, 'logPoint']);
    Route::get('/trips/{tripId}/logs', [ApiTripController::class, 'logs']);
    Route::get('/trips/{tripId}/view-log', [ApiTripController::class, 'viewLog']);
    Route::get('/trips/{tripId}/view-map', [ApiTripController::class, 'viewMap']);
    Route::get('/trips/{tripId}/view-map-webview', [ApiTripController::class, 'viewMapWebview']);
    Route::post('/trips/{tripId}/complete', [ApiTripController::class, 'completeTrip']);
    Route::get('/trip/active', [ApiTripController::class, 'lastActive']);
    Route::get('/trip/punch-status', [ApiTripController::class, 'punchStatus']);
    Route::get('/trip/{tripId}/detail', [ApiTripController::class, 'showTrip']);
    Route::post('/trip/close', [ApiTripController::class, 'close']);
    Route::post('/trip/gps-store', [ApiTripController::class, 'gpsStore']);
    Route::get('/trip/my-trips', [ApiTripController::class, 'getMyTrips']);
    //expense api
    Route::get('/get-expenses', [ExpenseController::class, 'index']);
    Route::post('/expenses-store', [ExpenseController::class, 'storeOrUpdate']);
    Route::delete('/expenses-delete/{id}', [ExpenseController::class, 'destroy']);
    Route::get('/ta-da-report', [ExpenseController::class, 'taDaReport']);

    // New combined admin report API. The existing TA-DA API above is unchanged.
    Route::get('/admin/ta-da-report', [AdminTaDaReportController::class, 'index']);
    Route::get('/admin/expense-report', [AdminExpenseReportController::class, 'index']);
    Route::get('/admin/farmer-list', [AdminFarmerListController::class, 'index']);
    Route::get('/admin/farm-visit-report', [AdminFarmVisitReportController::class, 'index']);
    Route::get('/admin/party-visit-report', [AdminPartyVisitReportController::class, 'index']);
    Route::get('/admin/order-report', [AdminOrderReportController::class, 'index']);
    Route::get('/admin/order/{id}/dispatch-data', [OrderController::class, 'dispatchData'])->whereNumber('id');
    Route::get('/admin/farmer-order-report', [FarmerOrderController::class, 'adminReport']);
    Route::get('/admin/party-performance', [PartyPerformanceController::class, 'index']);
    Route::get('/admin/all-products', [MasterDataController::class, 'products']);
    Route::get('/admin/all-employees', [MasterDataController::class, 'employees']);
    Route::get('/admin/reports', [AdminReportController::class, 'index']);
    Route::get('/admin/unified-report', [AdminUnifiedReportController::class, 'index']);

    // Mobile collection planning uses the same ownership, balances and approval rules as web.
    Route::prefix('payment-collection-plans')->controller(\App\Http\Controllers\Api\PaymentCollectionPlanController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('/dashboard', 'dashboard');
        Route::get('/drafts', 'drafts');
        Route::post('/', 'store');
        Route::post('/bulk-store', 'bulkStore');
        Route::patch('/{plan}/review', 'review')->whereNumber('plan');
        Route::post('/bulk-review', 'bulkReview');
    });

    //party vist api
    Route::get('/get-party-visits', [PartyController::class, 'index']);
    Route::post('/party-visits-store', [PartyController::class, 'partyVisitsStore']);
    Route::post('/party-visit-checkout', [PartyController::class, 'partyVisitCheckout']);

    //new party api
    Route::get('/party-list', [PartyController::class, 'getPartyList']);
    Route::post('/new-party-store', [PartyController::class, 'newPartyStore']);

    Route::get('/states', [LocationApiController::class, 'getStates']);
    Route::get('/districts/{state_id}', [LocationApiController::class, 'getDistricts']);
    Route::get('/tehsils/{district_id}', [LocationApiController::class, 'getTehsils']);

    Route::get('/party-payment-list', [PartyPaymentController::class, 'index']);
    Route::post('/party-payment-store', [PartyPaymentController::class, 'store']);

    Route::get('price-list', [CommanController::class, 'priceList']);
    Route::get('brochures', [CommanController::class, 'brochures']);
    Route::get('messages', [CommanController::class, 'messages']);
    Route::get('attendance', [CommanController::class, 'myAttendance']);
    Route::get('depo-list', [CommanController::class, 'getDepoList']);

    Route::get('crop-sowing-list', [FarmerController::class, 'cropSowingList']);
    Route::get('farmer-crop-sowing/{farmer_id}', [FarmerController::class, 'farmerCropSowing']);
    Route::get('farmers-list', [FarmerController::class, 'index']);
    Route::post('farmers-store', [FarmerController::class, 'store']);
    Route::post('farmers-update/{id}', [FarmerController::class, 'update']);

    Route::get('farm-visits', [FarmVisitController::class, 'index']);
    Route::post('farm-visits-store', [FarmVisitController::class, 'store']);
    Route::post('farm-visits-update/{id}', [FarmVisitController::class, 'update']);

    Route::get('product-list', [OrderController::class, 'getProductList']);
    Route::get('product-packings', [OrderController::class, 'getProductPackings']);
    Route::get('packing-details', [OrderController::class, 'getPackingDetails']);

    Route::get('orders-list', [OrderController::class, 'index']);
    Route::get('orders-images-list/{order}', [OrderImageController::class, 'index'])->whereNumber('order')->name('api.order.images.list');
    Route::post('orders-images-store/{order}', [OrderImageController::class, 'store'])->whereNumber('order')->name('api.order.images.upload');
    Route::get('orders-images-view/{order}/{image}', [OrderImageController::class, 'show'])
        ->withoutMiddleware(TenantAuthenticate::class)->middleware(\App\Http\Middleware\ResolveOrderImageTenant::class)
        ->whereNumber(['order', 'image'])->name('api.order.images.view');
    Route::delete('orders-images-delete/{order}/{image}', [OrderImageController::class, 'destroy'])->whereNumber(['order', 'image'])->name('api.order.images.delete');
    // Keep the original attachment URLs available for callers already using them.
    Route::get('orders/{order}/images', [OrderImageController::class, 'index'])->whereNumber('order')->name('api.order.images.index');
    Route::post('orders/{order}/images', [OrderImageController::class, 'store'])->whereNumber('order')->name('api.order.images.store');
    Route::get('orders/{order}/images/{image}', [OrderImageController::class, 'show'])
        ->withoutMiddleware(TenantAuthenticate::class)->middleware(\App\Http\Middleware\ResolveOrderImageTenant::class)
        ->whereNumber(['order', 'image'])->name('api.order.images.show');
    Route::delete('orders/{order}/images/{image}', [OrderImageController::class, 'destroy'])->whereNumber(['order', 'image'])->name('api.order.images.destroy');
    Route::post('orders-store', [OrderController::class, 'store']);
    Route::post('orders-update/{id}', [OrderController::class, 'update']);
    Route::delete('orders-delete/{id}', [OrderController::class, 'destroy']);
    Route::get('order-details/{id}', [OrderController::class, 'orderDetails']);

    // Farmer orders use independent tables and endpoints; party order routes above remain unchanged.
    Route::get('farmer-order-farmers', [FarmerOrderController::class, 'farmers']);
    Route::get('farmer-order-products', [FarmerOrderController::class, 'products']);
    Route::get('farmer-order-packings', [FarmerOrderController::class, 'packings']);
    Route::get('farmer-order-packing-details', [FarmerOrderController::class, 'packingDetails']);
    Route::get('farmer-orders-list', [FarmerOrderController::class, 'index']);
    Route::post('farmer-orders-store', [FarmerOrderController::class, 'store']);
    Route::post('farmer-orders-update/{id}', [FarmerOrderController::class, 'update']);
    Route::delete('farmer-orders-delete/{id}', [FarmerOrderController::class, 'destroy']);
    Route::get('farmer-order-details/{id}', [FarmerOrderController::class, 'details']);


    Route::get('/stock/packing-list', [StockController::class, 'getProductPackingList']);
    Route::get('/stock/list', [StockController::class, 'getStockList']);
    Route::post('/stock/bulk-store', [StockController::class, 'bulkStoreStock']);
    Route::post('/stock/bulk-update', [StockController::class, 'bulkUpdateStock']);

    Route::get('/monthly-plan/packing-list', [MonthlyPlanApiController::class, 'getProductPackingList']);
    Route::get('/monthly-plan/list', [MonthlyPlanApiController::class, 'getPlanList']);
    Route::post('/monthly-plan/bulk-store', [MonthlyPlanApiController::class, 'bulkStorePlan']);
    Route::get('/monthly-plan/report', [MonthlyPlanReportController::class, 'index']);

    Route::get('/budget/annual', [BudgetApiController::class, 'annualBudget']);
    Route::post('/update-fcm-token', [ApiAuthController::class, 'updateToken']);
});
