<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BranchController;
use App\Http\Controllers\Api\V1\CurrencyController;
use App\Http\Controllers\Api\V1\ExchangeRateController;
use App\Http\Controllers\Api\V1\FinancialYearController;
use App\Http\Controllers\Api\V1\CompanyProfileController;
use App\Http\Controllers\Api\V1\WarehouseController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\MasterDataController;
use App\Http\Controllers\Api\V1\CommercialMasterDataController;
use App\Http\Controllers\Api\V1\SalesOrderController;
use App\Http\Controllers\Api\V1\PurchaseOrderController;
use App\Http\Controllers\Api\V1\WorkflowController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\InventoryController;
use App\Http\Controllers\Api\V1\InventoryTrackingController;
use App\Http\Controllers\Api\V1\StockReservationController;
use App\Http\Controllers\Api\V1\DeliveryOrderController;
use App\Http\Controllers\Api\V1\GoodsReceiptController;
use App\Http\Controllers\Api\V1\StockTransferController;
use App\Http\Controllers\Api\V1\ChartOfAccountController;
use App\Http\Controllers\Api\V1\JournalEntryController;
use App\Http\Controllers\Api\V1\GeneralLedgerController;
use App\Http\Controllers\Api\V1\TrialBalanceController;
use App\Http\Controllers\Api\V1\FinanceCashBankController;
use App\Http\Controllers\Api\V1\ReceiptPaymentController;
use App\Http\Controllers\Api\V1\PaymentAllocationController;
use App\Http\Controllers\Api\V1\PurchaseInvoiceMatchingController;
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
    Route::post('/users', [UserController::class, 'store'])->name('users.store')->middleware('idempotency');
    Route::get('/users/{user}', [UserController::class, 'show'])->whereNumber('user')->name('users.show');
    Route::patch('/users/{user}', [UserController::class, 'update'])->whereNumber('user')->name('users.update')->middleware('idempotency');
    Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
    Route::post('/roles', [RoleController::class, 'store'])->name('roles.store')->middleware('idempotency');
    Route::get('/permissions', [RoleController::class, 'permissions'])->name('permissions.index');
    Route::patch('/roles/{role}', [RoleController::class, 'update'])->whereNumber('role')->name('roles.update')->middleware('idempotency');
});

Route::middleware('auth:sanctum')->prefix('master-data')->name('api.master-data.')->group(function (): void {
    Route::get('/customer-groups', [CommercialMasterDataController::class, 'customerGroups']);
    Route::post('/customer-groups', [CommercialMasterDataController::class, 'storeCustomerGroup'])->middleware('idempotency');
    Route::patch('/customer-groups/{group}', [CommercialMasterDataController::class, 'updateCustomerGroup'])->whereNumber('group')->middleware('idempotency');
    Route::get('/customers', [CommercialMasterDataController::class, 'customers']);
    Route::post('/customers', [CommercialMasterDataController::class, 'storeCustomer'])->middleware('idempotency');
    Route::patch('/customers/{customer}', [CommercialMasterDataController::class, 'updateCustomer'])->whereNumber('customer')->middleware('idempotency');
    Route::get('/supplier-groups', [CommercialMasterDataController::class, 'supplierGroups']);
    Route::post('/supplier-groups', [CommercialMasterDataController::class, 'storeSupplierGroup'])->middleware('idempotency');
    Route::patch('/supplier-groups/{group}', [CommercialMasterDataController::class, 'updateSupplierGroup'])->whereNumber('group')->middleware('idempotency');
    Route::get('/suppliers', [CommercialMasterDataController::class, 'suppliers']);
    Route::post('/suppliers', [CommercialMasterDataController::class, 'storeSupplier'])->middleware('idempotency');
    Route::patch('/suppliers/{supplier}', [CommercialMasterDataController::class, 'updateSupplier'])->whereNumber('supplier')->middleware('idempotency');
    Route::get('/supplier-products', [CommercialMasterDataController::class, 'supplierProducts']);
    Route::post('/supplier-products', [CommercialMasterDataController::class, 'storeSupplierProduct'])->middleware('idempotency');
    Route::patch('/supplier-products/{supplierProduct}', [CommercialMasterDataController::class, 'updateSupplierProduct'])->whereNumber('supplierProduct')->middleware('idempotency');
    Route::get('/price-lists', [CommercialMasterDataController::class, 'priceLists']);
    Route::get('/price-lists/{priceList}/items', [CommercialMasterDataController::class, 'priceListItems'])->whereNumber('priceList');
    Route::post('/price-lists', [CommercialMasterDataController::class, 'storePriceList'])->middleware('idempotency');
    Route::patch('/price-lists/{priceList}', [CommercialMasterDataController::class, 'updatePriceList'])->whereNumber('priceList')->middleware('idempotency');
    Route::post('/price-lists/{priceList}/items', [CommercialMasterDataController::class, 'storePriceListItem'])->whereNumber('priceList')->middleware('idempotency');
    Route::patch('/price-lists/{priceList}/items/{item}', [CommercialMasterDataController::class, 'updatePriceListItem'])->whereNumber('priceList')->whereNumber('item')->middleware('idempotency');
    Route::get('/categories', [MasterDataController::class, 'categories']);
    Route::post('/categories', [MasterDataController::class, 'storeCategory'])->middleware('idempotency');
    Route::patch('/categories/{category}', [MasterDataController::class, 'updateCategory'])->whereNumber('category')->middleware('idempotency');
    Route::get('/brands', [MasterDataController::class, 'brands']);
    Route::post('/brands', [MasterDataController::class, 'storeBrand'])->middleware('idempotency');
    Route::patch('/brands/{brand}', [MasterDataController::class, 'updateBrand'])->whereNumber('brand')->middleware('idempotency');
    Route::get('/units', [MasterDataController::class, 'units']);
    Route::post('/units', [MasterDataController::class, 'storeUnit'])->middleware('idempotency');
    Route::patch('/units/{unit}', [MasterDataController::class, 'updateUnit'])->whereNumber('unit')->middleware('idempotency');
    Route::get('/unit-conversions', [MasterDataController::class, 'conversions']);
    Route::post('/unit-conversions', [MasterDataController::class, 'storeConversion'])->middleware('idempotency');
    Route::get('/products', [MasterDataController::class, 'products']);
    Route::get('/variants', [MasterDataController::class, 'variants']);
    Route::get('/barcodes', [MasterDataController::class, 'barcodes']);
    Route::get('/batch-configs', [MasterDataController::class, 'batchConfigs']);
    Route::post('/products', [MasterDataController::class, 'storeProduct'])->middleware('idempotency');
    Route::patch('/products/{product}', [MasterDataController::class, 'updateProduct'])->whereNumber('product')->middleware('idempotency');
    Route::post('/products/{product}/variants', [MasterDataController::class, 'storeVariant'])->whereNumber('product')->middleware('idempotency');
    Route::post('/products/{product}/barcodes', [MasterDataController::class, 'storeProductBarcode'])->whereNumber('product')->middleware('idempotency');
    Route::post('/products/{product}/uom-conversions', [MasterDataController::class, 'storeProductConversion'])->whereNumber('product')->middleware('idempotency');
    Route::put('/products/{product}/batch-config', [MasterDataController::class, 'updateBatchConfig'])->whereNumber('product')->middleware('idempotency');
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
    Route::get('/goods-receipts', [GoodsReceiptController::class, 'index'])->name('goods-receipts.index');
    Route::post('/goods-receipts', [GoodsReceiptController::class, 'store'])->middleware('idempotency')->name('goods-receipts.store');
    Route::get('/orders', [PurchaseOrderController::class, 'purchaseOrders']);
    Route::get('/orders/{purchaseOrder}', [PurchaseOrderController::class, 'showPurchaseOrder'])->whereNumber('purchaseOrder');
    Route::put('/orders/{purchaseOrder}', [PurchaseOrderController::class, 'updatePurchaseOrder'])->whereNumber('purchaseOrder')->middleware('idempotency');
    Route::post('/orders', [PurchaseOrderController::class, 'storePurchaseOrder'])->middleware('idempotency');
});

Route::middleware('auth:sanctum')->prefix('purchasing')->name('api.purchasing.')->group(function (): void {
    Route::get('/invoices', [PurchaseInvoiceMatchingController::class, 'index'])->name('invoices.index');
    Route::get('/invoices/{purchaseInvoice}', [PurchaseInvoiceMatchingController::class, 'show'])->whereNumber('purchaseInvoice')->name('invoices.show');
    Route::post('/invoices/{purchaseInvoice}/match-allocations', [PurchaseInvoiceMatchingController::class, 'allocate'])->whereNumber('purchaseInvoice')->middleware('idempotency')->name('invoices.match-allocations.store');
    Route::post('/invoices/{purchaseInvoice}/disputes', [PurchaseInvoiceMatchingController::class, 'openDispute'])->whereNumber('purchaseInvoice')->middleware('idempotency')->name('invoices.disputes.store');
});
Route::middleware('auth:sanctum')->prefix('workflow')->name('api.workflow.')->group(function (): void {
    Route::get('/definitions', [WorkflowController::class, 'definitions'])->name('definitions.index');
    Route::post('/definitions', [WorkflowController::class, 'storeDefinition'])->middleware('idempotency')->name('definitions.store');
    Route::post('/definitions/{workflowDefinition}/versions', [WorkflowController::class, 'createVersion'])->middleware('idempotency')->name('versions.store');
    Route::post('/versions/{workflowVersion}/publish', [WorkflowController::class, 'publishVersion'])->name('versions.publish')->middleware('idempotency');
    Route::post('/approval-requests', [WorkflowController::class, 'submit'])->middleware('idempotency')->name('requests.submit');
    Route::post('/approval-requests/{approvalRequest}/resubmit', [WorkflowController::class, 'resubmit'])->middleware('idempotency')->name('requests.resubmit');
    Route::get('/approval-inbox', [WorkflowController::class, 'inbox'])->name('inbox');
    Route::post('/approval-requests/{approvalRequest}/approve', [WorkflowController::class, 'approve'])->name('requests.approve')->middleware('idempotency');
    Route::post('/approval-requests/{approvalRequest}/reject', [WorkflowController::class, 'reject'])->name('requests.reject')->middleware('idempotency');
    Route::post('/approval-requests/{approvalRequest}/request-changes', [WorkflowController::class, 'requestChanges'])->name('requests.request-changes')->middleware('idempotency');
});

Route::middleware('auth:sanctum')->prefix('accounting')->name('api.accounting.')->group(function (): void {
    Route::get('/chart-of-accounts', [ChartOfAccountController::class, 'index'])->name('chart-of-accounts.index');
    Route::post('/chart-of-accounts', [ChartOfAccountController::class, 'store'])->name('chart-of-accounts.store')->middleware('idempotency');
    Route::patch('/chart-of-accounts/{chartOfAccount}', [ChartOfAccountController::class, 'update'])->whereNumber('chartOfAccount')->name('chart-of-accounts.update')->middleware('idempotency');
});

Route::middleware('auth:sanctum')->prefix('accounting')->name('api.accounting.')->group(function (): void {
    Route::get('/general-ledger', [GeneralLedgerController::class, 'show'])->name('general-ledger.show');
    Route::get('/trial-balance', [TrialBalanceController::class, 'index'])->name('trial-balance.index');
});

Route::middleware('auth:sanctum')->prefix('accounting')->name('api.accounting.')->group(function (): void {
    Route::get('/journals', [JournalEntryController::class, 'index'])->name('journals.index');
    Route::post('/journals', [JournalEntryController::class, 'store'])->name('journals.store')->middleware('idempotency');
    Route::post('/journals/{journalEntry}/post', [JournalEntryController::class, 'post'])->whereNumber('journalEntry')->name('journals.post')->middleware('idempotency');
    Route::post('/journals/{journalEntry}/reverse', [JournalEntryController::class, 'reverse'])->whereNumber('journalEntry')->name('journals.reverse')->middleware('idempotency');
});

Route::middleware('auth:sanctum')->prefix('finance')->name('api.finance.')->group(function (): void {
    Route::get('/cash-bank/accounts', [FinanceCashBankController::class, 'accounts'])->name('cash-bank.accounts.index');
    Route::post('/cash-bank/accounts', [FinanceCashBankController::class, 'storeAccount'])->name('cash-bank.accounts.store')->middleware('idempotency');
    Route::get('/cash-bank/transactions', [FinanceCashBankController::class, 'transactions'])->name('cash-bank.transactions.index');
    Route::post('/cash-bank/transactions', [FinanceCashBankController::class, 'storeTransaction'])->middleware('idempotency')->name('cash-bank.transactions.store');
    Route::get('/bank-transfers', [FinanceCashBankController::class, 'transfers'])->name('bank-transfers.index');
    Route::post('/bank-transfers', [FinanceCashBankController::class, 'storeTransfer'])->middleware('idempotency')->name('bank-transfers.store');
    Route::get('/bank-reconciliations', [FinanceCashBankController::class, 'reconciliations'])->name('bank-reconciliations.index');
    Route::post('/bank-reconciliations', [FinanceCashBankController::class, 'storeReconciliation'])->middleware('idempotency')->name('bank-reconciliations.store');
    Route::patch('/bank-reconciliation-lines/{line}/match', [FinanceCashBankController::class, 'matchLine'])->whereNumber('line')->name('bank-reconciliation-lines.match')->middleware('idempotency');
});

Route::middleware('auth:sanctum')->prefix('finance')->name('api.finance.')->group(function (): void {
    Route::get('/payment-methods', [ReceiptPaymentController::class, 'paymentMethods'])->name('payment-methods.index');
    Route::post('/payment-methods', [ReceiptPaymentController::class, 'storePaymentMethod'])->name('payment-methods.store')->middleware('idempotency');
    Route::get('/customer-receipts', [ReceiptPaymentController::class, 'receipts'])->name('customer-receipts.index');
    Route::post('/customer-receipts', [ReceiptPaymentController::class, 'storeReceipt'])->middleware('idempotency')->name('customer-receipts.store');
    Route::get('/supplier-payments', [ReceiptPaymentController::class, 'payments'])->name('supplier-payments.index');
    Route::post('/supplier-payments', [ReceiptPaymentController::class, 'storePayment'])->middleware('idempotency')->name('supplier-payments.store');
    Route::get('/ar/outstanding', [PaymentAllocationController::class, 'salesOutstanding'])->name('ar.outstanding.index');
    Route::get('/ap/outstanding', [PaymentAllocationController::class, 'purchaseOutstanding'])->name('ap.outstanding.index');
    Route::get('/customer-receipts/{customerReceipt}/allocations', [PaymentAllocationController::class, 'customerReceiptAllocations'])->whereNumber('customerReceipt')->name('customer-receipts.allocations.index');
    Route::post('/customer-receipts/{customerReceipt}/allocations', [PaymentAllocationController::class, 'allocateCustomerReceipt'])->whereNumber('customerReceipt')->middleware('idempotency')->name('customer-receipts.allocations.store');
    Route::get('/supplier-payments/{supplierPayment}/allocations', [PaymentAllocationController::class, 'supplierPaymentAllocations'])->whereNumber('supplierPayment')->name('supplier-payments.allocations.index');
    Route::post('/supplier-payments/{supplierPayment}/allocations', [PaymentAllocationController::class, 'allocateSupplierPayment'])->whereNumber('supplierPayment')->middleware('idempotency')->name('supplier-payments.allocations.store');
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
    Route::get('/transfers', [StockTransferController::class, 'index'])->name('transfers.index');
    Route::post('/transfers', [StockTransferController::class, 'store'])->middleware('idempotency')->name('transfers.store');
    Route::post('/transfers/{stockTransfer}/dispatch', [StockTransferController::class, 'dispatch'])->whereNumber('stockTransfer')->middleware('idempotency')->name('transfers.dispatch');
    Route::post('/transfers/{stockTransfer}/receive', [StockTransferController::class, 'receive'])->whereNumber('stockTransfer')->middleware('idempotency')->name('transfers.receive');
});

Route::middleware('auth:sanctum')->prefix('notifications')->name('api.notifications.')->group(function (): void {
    Route::get('/', [NotificationController::class, 'index'])->name('index');
    Route::patch('/{notification}/read', [NotificationController::class, 'markRead'])->whereNumber('notification')->name('read')->middleware('idempotency');
});

Route::middleware('auth:sanctum')->prefix('organization')->name('api.organization.')->group(function (): void {
    Route::get('/profile', [CompanyProfileController::class, 'show'])->name('profile.show');
    Route::put('/profile', [CompanyProfileController::class, 'update'])->name('profile.update')->middleware('idempotency');

    Route::get('/branches', [BranchController::class, 'index'])->name('branches.index');
    Route::post('/branches', [BranchController::class, 'store'])->name('branches.store')->middleware('idempotency');
    Route::get('/branches/{branch}', [BranchController::class, 'show'])->whereNumber('branch')->name('branches.show');
    Route::patch('/branches/{branch}', [BranchController::class, 'update'])->whereNumber('branch')->name('branches.update')->middleware('idempotency');

    Route::get('/warehouses', [WarehouseController::class, 'index'])->name('warehouses.index');
    Route::post('/warehouses', [WarehouseController::class, 'store'])->name('warehouses.store')->middleware('idempotency');
    Route::get('/warehouses/{warehouse}', [WarehouseController::class, 'show'])->whereNumber('warehouse')->name('warehouses.show');
    Route::patch('/warehouses/{warehouse}', [WarehouseController::class, 'update'])->whereNumber('warehouse')->name('warehouses.update')->middleware('idempotency');

    Route::get('/currencies', [CurrencyController::class, 'index'])->name('currencies.index');
    Route::post('/currencies', [CurrencyController::class, 'store'])->name('currencies.store')->middleware('idempotency');
    Route::patch('/currencies/{currency}', [CurrencyController::class, 'update'])->whereNumber('currency')->name('currencies.update')->middleware('idempotency');

    Route::get('/exchange-rates', [ExchangeRateController::class, 'index'])->name('exchange-rates.index');
    Route::post('/exchange-rates', [ExchangeRateController::class, 'store'])->name('exchange-rates.store')->middleware('idempotency');

    Route::get('/financial-years', [FinancialYearController::class, 'index'])->name('financial-years.index');
    Route::post('/financial-years', [FinancialYearController::class, 'store'])->name('financial-years.store')->middleware('idempotency');
    Route::get('/financial-years/{financialYear}/periods', [FinancialYearController::class, 'periods'])->whereNumber('financialYear')->name('financial-years.periods.index');
    Route::post('/financial-years/{financialYear}/periods', [FinancialYearController::class, 'storePeriod'])->whereNumber('financialYear')->name('financial-years.periods.store')->middleware('idempotency');
});
