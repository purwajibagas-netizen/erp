<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BranchController;
use App\Http\Controllers\Api\V1\CurrencyController;
use App\Http\Controllers\Api\V1\ExchangeRateController;
use App\Http\Controllers\Api\V1\FinancialYearController;
use App\Http\Controllers\Api\V1\DocumentSequenceController;
use App\Http\Controllers\Api\V1\CompanyProfileController;
use App\Http\Controllers\Api\V1\WarehouseController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\MasterDataController;
use App\Http\Controllers\Api\V1\CommercialMasterDataController;
use App\Http\Controllers\Api\V1\SalesOrderController;
use App\Http\Controllers\Api\V1\PurchaseOrderController;
use App\Http\Controllers\Api\V1\PurchaseRequestController;
use App\Http\Controllers\Api\V1\RfqController;
use App\Http\Controllers\Api\V1\SupplierQuotationController;
use App\Http\Controllers\Api\V1\QuotationComparisonController;
use App\Http\Controllers\Api\V1\WorkflowController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\InventoryController;
use App\Http\Controllers\Api\V1\InventoryTrackingController;
use App\Http\Controllers\Api\V1\StockReservationController;
use App\Http\Controllers\Api\V1\DeliveryOrderController;
use App\Http\Controllers\Api\V1\GoodsReceiptController;
use App\Http\Controllers\Api\V1\PurchaseInvoiceController;
use App\Http\Controllers\Api\V1\StockTransferController;
use App\Http\Controllers\Api\V1\StockOpnameController;
use App\Http\Controllers\Api\V1\ChartOfAccountController;
use App\Http\Controllers\Api\V1\JournalEntryController;
use App\Http\Controllers\Api\V1\AccountPostingMappingController;
use Illuminate\Support\Facades\Route;

Route::get('/status', function () {
    return response()->json([
        'success' => true,
        'data' => [
            'application' => config('app.name'),
            'status' => 'ok',
            'version' => '1',
        ],
        'meta' => [
            'timestamp' => now()->toISOString(),
        ],
    ]);
})->name('api.status');

Route::prefix('auth')->name('api.auth.')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/me', [AuthController::class, 'me'])->name('me');
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    });
});

Route::middleware('auth:sanctum')->prefix('identity')->name('api.identity.')->group(function (): void {
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/scopes', [UserController::class, 'scopes'])->name('scopes.index');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::get('/users/{user}', [UserController::class, 'show'])->whereNumber('user')->name('users.show');
    Route::patch('/users/{user}', [UserController::class, 'update'])->whereNumber('user')->name('users.update');
    Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
    Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
    Route::get('/permissions', [RoleController::class, 'permissions'])->name('permissions.index');
    Route::patch('/roles/{role}', [RoleController::class, 'update'])->whereNumber('role')->name('roles.update');
});

Route::middleware('auth:sanctum')->prefix('master-data')->name('api.master-data.')->group(function (): void {
    Route::get('/customer-groups', [CommercialMasterDataController::class, 'customerGroups']);
    Route::post('/customer-groups', [CommercialMasterDataController::class, 'storeCustomerGroup']);
    Route::patch('/customer-groups/{group}', [CommercialMasterDataController::class, 'updateCustomerGroup'])->whereNumber('group');
    Route::get('/customers', [CommercialMasterDataController::class, 'customers']);
    Route::post('/customers', [CommercialMasterDataController::class, 'storeCustomer']);
    Route::patch('/customers/{customer}', [CommercialMasterDataController::class, 'updateCustomer'])->whereNumber('customer');
    Route::get('/supplier-groups', [CommercialMasterDataController::class, 'supplierGroups']);
    Route::post('/supplier-groups', [CommercialMasterDataController::class, 'storeSupplierGroup']);
    Route::patch('/supplier-groups/{group}', [CommercialMasterDataController::class, 'updateSupplierGroup'])->whereNumber('group');
    Route::get('/suppliers', [CommercialMasterDataController::class, 'suppliers']);
    Route::post('/suppliers', [CommercialMasterDataController::class, 'storeSupplier']);
    Route::patch('/suppliers/{supplier}', [CommercialMasterDataController::class, 'updateSupplier'])->whereNumber('supplier');
    Route::get('/supplier-products', [CommercialMasterDataController::class, 'supplierProducts']);
    Route::post('/supplier-products', [CommercialMasterDataController::class, 'storeSupplierProduct']);
    Route::patch('/supplier-products/{supplierProduct}', [CommercialMasterDataController::class, 'updateSupplierProduct'])->whereNumber('supplierProduct');
    Route::get('/price-lists', [CommercialMasterDataController::class, 'priceLists']);
    Route::get('/price-lists/{priceList}/items', [CommercialMasterDataController::class, 'priceListItems'])->whereNumber('priceList');
    Route::post('/price-lists', [CommercialMasterDataController::class, 'storePriceList']);
    Route::patch('/price-lists/{priceList}', [CommercialMasterDataController::class, 'updatePriceList'])->whereNumber('priceList');
    Route::post('/price-lists/{priceList}/items', [CommercialMasterDataController::class, 'storePriceListItem'])->whereNumber('priceList');
    Route::patch('/price-lists/{priceList}/items/{item}', [CommercialMasterDataController::class, 'updatePriceListItem'])->whereNumber('priceList')->whereNumber('item');
    Route::get('/categories', [MasterDataController::class, 'categories']);
    Route::post('/categories', [MasterDataController::class, 'storeCategory']);
    Route::patch('/categories/{category}', [MasterDataController::class, 'updateCategory'])->whereNumber('category');
    Route::get('/brands', [MasterDataController::class, 'brands']);
    Route::post('/brands', [MasterDataController::class, 'storeBrand']);
    Route::patch('/brands/{brand}', [MasterDataController::class, 'updateBrand'])->whereNumber('brand');
    Route::get('/units', [MasterDataController::class, 'units']);
    Route::post('/units', [MasterDataController::class, 'storeUnit']);
    Route::patch('/units/{unit}', [MasterDataController::class, 'updateUnit'])->whereNumber('unit');
    Route::get('/unit-conversions', [MasterDataController::class, 'conversions']);
    Route::post('/unit-conversions', [MasterDataController::class, 'storeConversion']);
    Route::get('/products', [MasterDataController::class, 'products']);
    Route::get('/variants', [MasterDataController::class, 'variants']);
    Route::get('/barcodes', [MasterDataController::class, 'barcodes']);
    Route::get('/batch-configs', [MasterDataController::class, 'batchConfigs']);
    Route::post('/products', [MasterDataController::class, 'storeProduct']);
    Route::patch('/products/{product}', [MasterDataController::class, 'updateProduct'])->whereNumber('product');
    Route::post('/products/{product}/variants', [MasterDataController::class, 'storeVariant'])->whereNumber('product');
    Route::post('/products/{product}/barcodes', [MasterDataController::class, 'storeProductBarcode'])->whereNumber('product');
    Route::post('/products/{product}/uom-conversions', [MasterDataController::class, 'storeProductConversion'])->whereNumber('product');
    Route::put('/products/{product}/batch-config', [MasterDataController::class, 'updateBatchConfig'])->whereNumber('product');
});

Route::middleware('auth:sanctum')->prefix('sales')->name('api.sales.')->group(function (): void {
    Route::get('/orders', [SalesOrderController::class, 'salesOrders']);
    Route::get('/orders/{salesOrder}', [SalesOrderController::class, 'showSalesOrder'])->whereNumber('salesOrder');
    Route::put('/orders/{salesOrder}', [SalesOrderController::class, 'updateSalesOrder'])->whereNumber('salesOrder')->middleware('idempotency');
    Route::post('/orders', [SalesOrderController::class, 'storeSalesOrder'])->middleware('idempotency');
    Route::post('/orders/{salesOrder}/reserve', [StockReservationController::class, 'reserveSalesOrder'])->whereNumber('salesOrder')->middleware('idempotency')->name('orders.reserve');
    Route::get('/delivery-orders', [DeliveryOrderController::class, 'index'])->name('delivery-orders.index');
    Route::post('/delivery-orders', [DeliveryOrderController::class, 'store'])->middleware('idempotency')->name('delivery-orders.store');
    Route::get('/delivery-orders/{deliveryOrder}', [DeliveryOrderController::class, 'show'])->whereNumber('deliveryOrder')->name('delivery-orders.show');
    Route::post('/delivery-orders/{deliveryOrder}/post', [DeliveryOrderController::class, 'post'])->whereNumber('deliveryOrder')->middleware('idempotency')->name('delivery-orders.post');
});

Route::middleware('auth:sanctum')->prefix('purchasing')->name('api.purchasing.')->group(function (): void {
    Route::get('/purchase-requests', [PurchaseRequestController::class, 'index'])->name('purchase-requests.index');
    Route::post('/purchase-requests', [PurchaseRequestController::class, 'store'])->middleware('idempotency')->name('purchase-requests.store');
    Route::get('/purchase-requests/{purchaseRequest}', [PurchaseRequestController::class, 'show'])->whereNumber('purchaseRequest')->name('purchase-requests.show');
    Route::put('/purchase-requests/{purchaseRequest}', [PurchaseRequestController::class, 'update'])->whereNumber('purchaseRequest')->middleware('idempotency')->name('purchase-requests.update');
    Route::get('/rfqs', [RfqController::class, 'index'])->name('rfqs.index');
    Route::post('/rfqs', [RfqController::class, 'store'])->middleware('idempotency')->name('rfqs.store');
    Route::get('/rfqs/{rfq}', [RfqController::class, 'show'])->whereNumber('rfq')->name('rfqs.show');
    Route::post('/rfqs/{rfq}/issue', [RfqController::class, 'issue'])->whereNumber('rfq')->middleware('idempotency')->name('rfqs.issue');
    Route::get('/quotations', [SupplierQuotationController::class, 'index'])->name('quotations.index');
    Route::post('/quotations', [SupplierQuotationController::class, 'store'])->middleware('idempotency')->name('quotations.store');
    Route::get('/quotations/{supplierQuotation}', [SupplierQuotationController::class, 'show'])->whereNumber('supplierQuotation')->name('quotations.show');
    Route::post('/quotations/{supplierQuotation}/submit', [SupplierQuotationController::class, 'submit'])->whereNumber('supplierQuotation')->middleware('idempotency')->name('quotations.submit');
    Route::get('/quotation-comparisons', [QuotationComparisonController::class, 'index'])->name('quotation-comparisons.index');
    Route::post('/quotation-comparisons', [QuotationComparisonController::class, 'store'])->middleware('idempotency')->name('quotation-comparisons.store');
    Route::get('/quotation-comparisons/{comparison}', [QuotationComparisonController::class, 'show'])->whereNumber('comparison')->name('quotation-comparisons.show');
    Route::post('/quotation-comparisons/{comparison}/award', [QuotationComparisonController::class, 'award'])->whereNumber('comparison')->middleware('idempotency')->name('quotation-comparisons.award');
    Route::post('/quotation-comparisons/{comparison}/create-purchase-orders', [QuotationComparisonController::class, 'createPurchaseOrders'])->whereNumber('comparison')->middleware('idempotency')->name('quotation-comparisons.create-purchase-orders');
    Route::get('/goods-receipts', [GoodsReceiptController::class, 'index'])->name('goods-receipts.index');
    Route::get('/purchase-invoices', [PurchaseInvoiceController::class, 'index'])->name('purchase-invoices.index');
    Route::post('/purchase-invoices', [PurchaseInvoiceController::class, 'store'])->middleware('idempotency')->name('purchase-invoices.store');
    Route::get('/purchase-invoices/{purchaseInvoice}', [PurchaseInvoiceController::class, 'show'])->whereNumber('purchaseInvoice')->name('purchase-invoices.show');
    Route::post('/purchase-invoices/{purchaseInvoice}/match', [PurchaseInvoiceController::class, 'match'])->whereNumber('purchaseInvoice')->middleware('idempotency')->name('purchase-invoices.match');
    Route::post('/goods-receipts', [GoodsReceiptController::class, 'store'])->middleware('idempotency')->name('goods-receipts.store');
    Route::get('/orders', [PurchaseOrderController::class, 'purchaseOrders']);
    Route::get('/orders/{purchaseOrder}', [PurchaseOrderController::class, 'showPurchaseOrder'])->whereNumber('purchaseOrder');
    Route::put('/orders/{purchaseOrder}', [PurchaseOrderController::class, 'updatePurchaseOrder'])->whereNumber('purchaseOrder')->middleware('idempotency');
    Route::post('/orders', [PurchaseOrderController::class, 'storePurchaseOrder'])->middleware('idempotency');
});

Route::middleware('auth:sanctum')->prefix('workflow')->name('api.workflow.')->group(function (): void {
    Route::get('/definitions', [WorkflowController::class, 'definitions'])->name('definitions.index');
    Route::post('/definitions', [WorkflowController::class, 'storeDefinition'])->middleware('idempotency')->name('definitions.store');
    Route::post('/definitions/{workflowDefinition}/versions', [WorkflowController::class, 'createVersion'])->middleware('idempotency')->name('versions.store');
    Route::post('/versions/{workflowVersion}/publish', [WorkflowController::class, 'publishVersion'])->name('versions.publish');
    Route::post('/approval-requests', [WorkflowController::class, 'submit'])->middleware('idempotency')->name('requests.submit');
    Route::post('/approval-requests/{approvalRequest}/resubmit', [WorkflowController::class, 'resubmit'])->middleware('idempotency')->name('requests.resubmit');
    Route::get('/approval-inbox', [WorkflowController::class, 'inbox'])->name('inbox');
    Route::post('/approval-requests/{approvalRequest}/approve', [WorkflowController::class, 'approve'])->name('requests.approve');
    Route::post('/approval-requests/{approvalRequest}/reject', [WorkflowController::class, 'reject'])->name('requests.reject');
    Route::post('/approval-requests/{approvalRequest}/request-changes', [WorkflowController::class, 'requestChanges'])->name('requests.request-changes');
});

Route::middleware('auth:sanctum')->prefix('inventory')->name('api.inventory.')->group(function (): void {
    Route::get('/locations', [InventoryTrackingController::class, 'locations'])->name('locations.index');
    Route::post('/locations', [InventoryTrackingController::class, 'storeLocation'])->middleware('idempotency')->name('locations.store');
    Route::get('/batches', [InventoryTrackingController::class, 'batches'])->name('batches.index');
    Route::post('/batches', [InventoryTrackingController::class, 'storeBatch'])->middleware('idempotency')->name('batches.store');
    Route::get('/serial-numbers', [InventoryTrackingController::class, 'serialNumbers'])->name('serial-numbers.index');
    Route::post('/serial-numbers', [InventoryTrackingController::class, 'storeSerialNumber'])->middleware('idempotency')->name('serial-numbers.store');
    Route::get('/balances', [InventoryController::class, 'balances'])->name('balances.index');
    Route::get('/ledger', [InventoryController::class, 'ledger'])->name('ledger.index');
    Route::get('/reconciliation', [InventoryController::class, 'reconciliation'])->name('reconciliation.index');
    Route::post('/adjustments', [InventoryController::class, 'adjust'])->middleware('idempotency')->name('adjustments.store');
    Route::get('/reservations', [StockReservationController::class, 'index'])->name('reservations.index');
    Route::post('/reservations', [StockReservationController::class, 'store'])->middleware('idempotency')->name('reservations.store');
    Route::post('/reservations/{reservation}/release', [StockReservationController::class, 'release'])->whereNumber('reservation')->middleware('idempotency')->name('reservations.release');
    Route::get('/stock-opnames', [StockOpnameController::class, 'index'])->name('stock-opnames.index');
    Route::post('/stock-opnames', [StockOpnameController::class, 'store'])->middleware('idempotency')->name('stock-opnames.store');
    Route::post('/stock-opnames/{stockOpname}/start', [StockOpnameController::class, 'start'])->whereNumber('stockOpname')->middleware('idempotency')->name('stock-opnames.start');
    Route::post('/stock-opnames/{stockOpname}/counts', [StockOpnameController::class, 'submitCounts'])->whereNumber('stockOpname')->middleware('idempotency')->name('stock-opnames.counts');
    Route::post('/stock-opnames/{stockOpname}/recounts', [StockOpnameController::class, 'submitRecounts'])->whereNumber('stockOpname')->middleware('idempotency')->name('stock-opnames.recounts');
    Route::get('/stock-opnames/{stockOpname}', [StockOpnameController::class, 'show'])->whereNumber('stockOpname')->name('stock-opnames.show');
    Route::get('/transfers', [StockTransferController::class, 'index'])->name('transfers.index');
    Route::post('/transfers', [StockTransferController::class, 'store'])->middleware('idempotency')->name('transfers.store');
    Route::post('/transfers/{stockTransfer}/dispatch', [StockTransferController::class, 'dispatch'])->whereNumber('stockTransfer')->middleware('idempotency')->name('transfers.dispatch');
    Route::post('/transfers/{stockTransfer}/receive', [StockTransferController::class, 'receive'])->whereNumber('stockTransfer')->middleware('idempotency')->name('transfers.receive');
});

Route::middleware('auth:sanctum')->prefix('accounting')->name('api.accounting.')->group(function (): void {
    Route::get('/chart-of-accounts', [ChartOfAccountController::class, 'index'])->name('coa.index');
    Route::post('/chart-of-accounts', [ChartOfAccountController::class, 'store'])->name('coa.store');
    Route::get('/chart-of-accounts/{chartOfAccount}', [ChartOfAccountController::class, 'show'])->whereNumber('chartOfAccount')->name('coa.show');
    Route::patch('/chart-of-accounts/{chartOfAccount}', [ChartOfAccountController::class, 'update'])->whereNumber('chartOfAccount')->name('coa.update');
    Route::get('/journal-entries/options', [JournalEntryController::class, 'options'])->name('journals.options');
    Route::get('/journal-entries', [JournalEntryController::class, 'index'])->name('journals.index');
    Route::post('/journal-entries', [JournalEntryController::class, 'store'])->name('journals.store');
    Route::get('/account-posting-mappings/options', [AccountPostingMappingController::class, 'options'])->name('mappings.options');
    Route::get('/account-posting-mappings', [AccountPostingMappingController::class, 'index'])->name('mappings.index');
    Route::post('/account-posting-mappings', [AccountPostingMappingController::class, 'store'])->name('mappings.store');
    Route::post('/account-posting-mappings/{mapping}/activate', [AccountPostingMappingController::class, 'activate'])->whereNumber('mapping')->name('mappings.activate');
    Route::post('/account-posting-mappings/preview', [AccountPostingMappingController::class, 'preview'])->name('mappings.preview');
});

Route::middleware('auth:sanctum')->prefix('notifications')->name('api.notifications.')->group(function (): void {
    Route::get('/', [NotificationController::class, 'index'])->name('index');
    Route::patch('/{notification}/read', [NotificationController::class, 'markRead'])->whereNumber('notification')->name('read');
});

Route::middleware('auth:sanctum')->prefix('organization')->name('api.organization.')->group(function (): void {
    Route::get('/profile', [CompanyProfileController::class, 'show'])->name('profile.show');
    Route::put('/profile', [CompanyProfileController::class, 'update'])->name('profile.update');

    Route::get('/branches', [BranchController::class, 'index'])->name('branches.index');
    Route::post('/branches', [BranchController::class, 'store'])->name('branches.store');
    Route::get('/branches/{branch}', [BranchController::class, 'show'])->whereNumber('branch')->name('branches.show');
    Route::patch('/branches/{branch}', [BranchController::class, 'update'])->whereNumber('branch')->name('branches.update');

    Route::get('/warehouses', [WarehouseController::class, 'index'])->name('warehouses.index');
    Route::post('/warehouses', [WarehouseController::class, 'store'])->name('warehouses.store');
    Route::get('/warehouses/{warehouse}', [WarehouseController::class, 'show'])->whereNumber('warehouse')->name('warehouses.show');
    Route::patch('/warehouses/{warehouse}', [WarehouseController::class, 'update'])->whereNumber('warehouse')->name('warehouses.update');

    Route::get('/currencies', [CurrencyController::class, 'index'])->name('currencies.index');
    Route::post('/currencies', [CurrencyController::class, 'store'])->name('currencies.store');
    Route::patch('/currencies/{currency}', [CurrencyController::class, 'update'])->whereNumber('currency')->name('currencies.update');

    Route::get('/exchange-rates', [ExchangeRateController::class, 'index'])->name('exchange-rates.index');
    Route::post('/exchange-rates', [ExchangeRateController::class, 'store'])->name('exchange-rates.store');

    Route::get('/financial-years', [FinancialYearController::class, 'index'])->name('financial-years.index');
    Route::post('/financial-years', [FinancialYearController::class, 'store'])->name('financial-years.store');
    Route::get('/financial-years/{financialYear}/periods', [FinancialYearController::class, 'periods'])->whereNumber('financialYear')->name('financial-years.periods.index');
    Route::post('/financial-years/{financialYear}/periods', [FinancialYearController::class, 'storePeriod'])->whereNumber('financialYear')->name('financial-years.periods.store');

    Route::get('/document-sequences', [DocumentSequenceController::class, 'index'])->name('document-sequences.index');
    Route::post('/document-sequences', [DocumentSequenceController::class, 'store'])->name('document-sequences.store');
    Route::get('/document-sequences/{documentSequence}', [DocumentSequenceController::class, 'show'])->whereNumber('documentSequence')->name('document-sequences.show');
    Route::patch('/document-sequences/{documentSequence}', [DocumentSequenceController::class, 'update'])->whereNumber('documentSequence')->name('document-sequences.update');
});
