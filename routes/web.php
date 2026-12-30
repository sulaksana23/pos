<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\BalanceSheetController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\CashClosingController;
use App\Http\Controllers\CashierShiftController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DebtController;
use App\Http\Controllers\ExchangeController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\KasirController;
use App\Http\Controllers\KitchenController;
use App\Http\Controllers\ModifierGroupController;
use App\Http\Controllers\OpenBillController;
use App\Http\Controllers\OrderLabelController;
use App\Http\Controllers\ProductBatchController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductImportController;
use App\Http\Controllers\ProductPhotoController;
use App\Http\Controllers\ProductUnitController;
use App\Http\Controllers\PromotionController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\PurchaseReceiptController;
use App\Http\Controllers\PurchaseRefundController;
use App\Http\Controllers\PurchaseReturnController;
use App\Http\Controllers\QrisChargeController;
use App\Http\Controllers\RecipeItemController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\SelfOrderController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\StockAdjustmentController;
use App\Http\Controllers\StockCountController;
use App\Http\Controllers\StockTransferController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\TableController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VoucherController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->middleware(['admin-or-kasir', 'close-shift-first'])->name('dashboard');

    Route::get('/kasir', [KasirController::class, 'index'])->name('kasir');
    Route::post('/kasir', [KasirController::class, 'store'])->name('kasir.store');
    Route::view('/customer-display', 'customer-display')->name('customer-display');
    Route::post('/qris-charges', [QrisChargeController::class, 'store'])->name('qris-charges.store');
    Route::get('/qris-charges/{charge}', [QrisChargeController::class, 'show'])
        ->whereNumber('charge')
        ->name('qris-charges.show');
    Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions.index');
    Route::get('/transactions/{transaction}/receipt', [TransactionController::class, 'receipt'])
        ->whereNumber('transaction')
        ->name('transactions.receipt');
    Route::post('/transactions/{transaction}/print-thermal', [TransactionController::class, 'printThermal'])
        ->whereNumber('transaction')
        ->name('transactions.print-thermal');
    Route::get('/transactions/{transaction}', [TransactionController::class, 'show'])
        ->whereNumber('transaction')
        ->name('transactions.show');

    Route::get('/transactions/{transaction}/labels', [OrderLabelController::class, 'transaction'])
        ->whereNumber('transaction')
        ->name('transactions.labels');

    Route::get('/attendances', [AttendanceController::class, 'index'])->name('attendances.index');
    Route::post('/attendances', [AttendanceController::class, 'store'])->name('attendances.store');
    Route::put('/attendances/{attendance}', [AttendanceController::class, 'update'])->whereNumber('attendance')->name('attendances.update');

    Route::get('/stock-counts', [StockCountController::class, 'index'])->name('stock-counts.index');
    Route::post('/stock-counts', [StockCountController::class, 'store'])->name('stock-counts.store');
    Route::get('/stock-counts/{stockCount}', [StockCountController::class, 'show'])->whereNumber('stockCount')->name('stock-counts.show');
    Route::post('/stock-counts/{stockCount}/items', [StockCountController::class, 'record'])->whereNumber('stockCount')->name('stock-counts.items.store');
    Route::post('/stock-counts/{stockCount}/submission', [StockCountController::class, 'submit'])->whereNumber('stockCount')->name('stock-counts.submit');

    Route::get('/vouchers/check', [VoucherController::class, 'check'])->name('vouchers.check');
    Route::get('/customers/search', [CustomerController::class, 'search'])->name('customers.search');
    Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
    Route::get('/customers/{customer}', [CustomerController::class, 'show'])
        ->whereNumber('customer')
        ->name('customers.show');
    Route::get('/debts', [DebtController::class, 'index'])->name('debts.index');
    Route::post('/customers/{customer}/debt-payments', [DebtController::class, 'store'])
        ->whereNumber('customer')
        ->name('customers.debt-payments.store');

    Route::get('/stock-transfers', [StockTransferController::class, 'index'])->name('stock-transfers.index');
    Route::post('/stock-transfers/{transfer}/receive', [StockTransferController::class, 'receive'])->whereNumber('transfer')->name('stock-transfers.receive');

    Route::get('/shifts', [CashierShiftController::class, 'index'])->name('shifts.index');
    Route::post('/shifts', [CashierShiftController::class, 'store'])->name('shifts.store');
    Route::get('/shifts/{shift}', [CashierShiftController::class, 'show'])
        ->whereNumber('shift')
        ->name('shifts.show');
    Route::post('/shifts/{shift}/movements', [CashierShiftController::class, 'storeMovement'])
        ->whereNumber('shift')
        ->name('shifts.movements.store');
    Route::post('/shifts/{shift}/close', [CashierShiftController::class, 'close'])
        ->whereNumber('shift')
        ->name('shifts.close');

    Route::middleware('serves-tables')->group(function () {
        Route::post('/kasir/open-bills', [OpenBillController::class, 'store'])->name('kasir.open-bills.store');
        Route::delete('/kasir/open-bills/{openBill}', [OpenBillController::class, 'destroy'])
            ->whereNumber('openBill')
            ->name('kasir.open-bills.destroy');
        Route::post('/kasir/open-bills/{openBill}/move', [OpenBillController::class, 'move'])
            ->whereNumber('openBill')
            ->name('kasir.open-bills.move');
        Route::post('/kasir/open-bills/{openBill}/merge', [OpenBillController::class, 'merge'])
            ->whereNumber('openBill')
            ->name('kasir.open-bills.merge');
        Route::post('/kasir/open-bills/{openBill}/split', [OpenBillController::class, 'split'])
            ->whereNumber('openBill')
            ->name('kasir.open-bills.split');

        Route::get('/kitchen', [KitchenController::class, 'index'])->name('kitchen.index');
        Route::get('/kitchen/feed', [KitchenController::class, 'feed'])->name('kitchen.feed');
        Route::post('/kitchen/tickets/{kitchenTicket}/status', [KitchenController::class, 'updateStatus'])
            ->whereNumber('kitchenTicket')
            ->name('kitchen.status');
        Route::get('/kitchen/tickets/{kitchenTicket}/print', [KitchenController::class, 'printTicket'])
            ->whereNumber('kitchenTicket')
            ->name('kitchen.print');
        Route::post('/kitchen/tickets/{kitchenTicket}/print-thermal', [KitchenController::class, 'printThermal'])
            ->whereNumber('kitchenTicket')
            ->name('kitchen.print-thermal');

        Route::get('/kitchen/tickets/{kitchenTicket}/labels', [OrderLabelController::class, 'kitchenTicket'])
            ->whereNumber('kitchenTicket')
            ->name('kitchen.labels');

        Route::get('/reservations', [ReservationController::class, 'index'])->name('reservations.index');
        Route::post('/reservations', [ReservationController::class, 'store'])->name('reservations.store');
        Route::put('/reservations/{reservation}', [ReservationController::class, 'update'])
            ->whereNumber('reservation')
            ->name('reservations.update');
        Route::post('/reservations/{reservation}/seat', [ReservationController::class, 'seat'])
            ->whereNumber('reservation')
            ->name('reservations.seat');
        Route::post('/reservations/{reservation}/complete', [ReservationController::class, 'complete'])
            ->whereNumber('reservation')
            ->name('reservations.complete');
        Route::post('/reservations/{reservation}/cancel', [ReservationController::class, 'cancel'])
            ->whereNumber('reservation')
            ->name('reservations.cancel');
    });

    Route::middleware(['admin', 'close-shift-first'])->group(function () {
        Route::get('/products/import', [ProductImportController::class, 'create'])->name('products.import');
        Route::post('/products/import', [ProductImportController::class, 'store'])->name('products.import.store');
        Route::get('/products/export', [ProductImportController::class, 'export'])->name('products.export');
        Route::post('/products/{product}/units', [ProductUnitController::class, 'store'])
            ->whereNumber('product')
            ->name('products.units.store');
        Route::delete('/products/{product}/units/{unit}', [ProductUnitController::class, 'destroy'])
            ->whereNumber(['product', 'unit'])
            ->scopeBindings()
            ->name('products.units.destroy');
        Route::post('/products/{product}/recipe-items', [RecipeItemController::class, 'store'])
            ->whereNumber('product')
            ->name('products.recipe-items.store');
        Route::delete('/products/{product}/recipe-items/{recipeItem}', [RecipeItemController::class, 'destroy'])
            ->whereNumber(['product', 'recipeItem'])
            ->scopeBindings()
            ->name('products.recipe-items.destroy');
        Route::get('/products/labels', [ProductController::class, 'labels'])->name('products.labels');

        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export');
        Route::get('/reports/balance-sheet', [BalanceSheetController::class, 'index'])->name('reports.balance-sheet');
        Route::post('/reports/balance-sheet', [BalanceSheetController::class, 'store'])->name('reports.balance-sheet.store');
        Route::delete('/reports/balance-sheet/{entry}', [BalanceSheetController::class, 'destroy'])->name('reports.balance-sheet.destroy');
        Route::get('/reports/cash-flow', [ReportController::class, 'cashFlow'])->name('reports.cash-flow');

        Route::post('/transactions/{transaction}/void', [TransactionController::class, 'void'])
            ->whereNumber('transaction')
            ->name('transactions.void');

        Route::post('/transactions/{transaction}/returns', [TransactionController::class, 'storeReturn'])
            ->whereNumber('transaction')
            ->name('transactions.returns.store');

        Route::post('/transactions/{transaction}/exchange', [ExchangeController::class, 'store'])
            ->whereNumber('transaction')
            ->name('transactions.exchange');

        Route::resource('users', UserController::class)
            ->except(['show'])
            ->whereNumber('user');

        Route::get('/cash-closings', [CashClosingController::class, 'index'])->name('cash-closings.index');
        Route::post('/cash-closings', [CashClosingController::class, 'store'])->name('cash-closings.store');

        Route::get('/settings', [SettingController::class, 'edit'])->name('settings.edit');
        Route::put('/settings', [SettingController::class, 'update'])->name('settings.update');

        Route::get('/stock-adjustments', [StockAdjustmentController::class, 'index'])->name('stock-adjustments.index');
        Route::get('/stock-adjustments/create', [StockAdjustmentController::class, 'create'])->name('stock-adjustments.create');
        Route::post('/stock-adjustments', [StockAdjustmentController::class, 'store'])->name('stock-adjustments.store');
        Route::get('/stock-adjustments/export', [StockAdjustmentController::class, 'export'])->name('stock-adjustments.export');
        Route::post('/stock-adjustments/import', [StockAdjustmentController::class, 'import'])->name('stock-adjustments.import');

        Route::post('/stock-counts/{stockCount}/approval', [StockCountController::class, 'approve'])->whereNumber('stockCount')->name('stock-counts.approve');
        Route::delete('/stock-counts/{stockCount}', [StockCountController::class, 'destroy'])->whereNumber('stockCount')->name('stock-counts.destroy');

        Route::middleware('superadmin')->group(function () {
            Route::get('/branches', [BranchController::class, 'index'])->name('branches.index');
            Route::post('/branches', [BranchController::class, 'store'])->name('branches.store');
            Route::put('/branches/{branch}', [BranchController::class, 'update'])
                ->whereNumber('branch')
                ->name('branches.update');
            Route::post('/branches/{branch}/switch', [BranchController::class, 'switch'])
                ->whereNumber('branch')
                ->name('branches.switch');
        });

        Route::post('/stock-transfers', [StockTransferController::class, 'store'])->name('stock-transfers.store');
        Route::post('/stock-transfers/{transfer}/cancel', [StockTransferController::class, 'cancel'])->whereNumber('transfer')->name('stock-transfers.cancel');

        Route::get('/expiry', [ProductBatchController::class, 'index'])->name('expiry.index');
        Route::post('/expiry', [ProductBatchController::class, 'store'])->name('expiry.store');
        Route::post('/expiry/{batch}/discard', [ProductBatchController::class, 'discard'])
            ->whereNumber('batch')
            ->name('expiry.discard');
        Route::delete('/expiry/{batch}', [ProductBatchController::class, 'destroy'])
            ->whereNumber('batch')
            ->name('expiry.destroy');

        Route::resource('expenses', ExpenseController::class)
            ->except(['show'])
            ->whereNumber('expense');

        Route::get('/backups', [BackupController::class, 'index'])->name('backups.index');
        Route::post('/backups', [BackupController::class, 'store'])->name('backups.store');
        Route::get('/backups/{name}', [BackupController::class, 'download'])
            ->where('name', 'backup-[0-9]{8}-[0-9]{6}\\.json\\.gz')
            ->name('backups.download');

        Route::get('/activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');

        Route::resource('modifier-groups', ModifierGroupController::class)
            ->except(['show'])
            ->whereNumber('modifier_group');

        Route::resource('customers', CustomerController::class)
            ->only(['edit', 'update', 'destroy'])
            ->whereNumber('customer');

        Route::resource('suppliers', SupplierController::class)
            ->only(['index', 'store', 'update', 'destroy'])
            ->whereNumber('supplier');

        Route::resource('purchases', PurchaseController::class)
            ->except(['destroy'])
            ->whereNumber('purchase');
        Route::get('/purchases/{purchase}/print', [PurchaseController::class, 'print'])
            ->whereNumber('purchase')
            ->name('purchases.print');
        Route::post('/purchases/{purchase}/receipts', [PurchaseReceiptController::class, 'store'])
            ->whereNumber('purchase')
            ->name('purchases.receipts.store');
        Route::get('/purchases/{purchase}/receipts/{receipt}/print', [PurchaseReceiptController::class, 'print'])
            ->whereNumber(['purchase', 'receipt'])
            ->scopeBindings()
            ->name('purchases.receipts.print');
        Route::post('/purchases/{purchase}/returns', [PurchaseReturnController::class, 'store'])
            ->whereNumber('purchase')
            ->name('purchases.returns.store');
        Route::get('/purchases/{purchase}/returns/{return}/print', [PurchaseReturnController::class, 'print'])
            ->whereNumber(['purchase', 'return'])
            ->scopeBindings()
            ->name('purchases.returns.print');
        Route::post('/purchases/{purchase}/refunds', [PurchaseRefundController::class, 'store'])
            ->whereNumber('purchase')
            ->name('purchases.refunds.store');
        Route::post('/purchases/{purchase}/cancel', [PurchaseController::class, 'cancel'])
            ->whereNumber('purchase')
            ->name('purchases.cancel');
        Route::post('/purchases/{purchase}/payments', [PurchaseController::class, 'storePayment'])
            ->whereNumber('purchase')
            ->name('purchases.payments.store');

        Route::resource('vouchers', VoucherController::class)
            ->except(['show', 'create'])
            ->whereNumber('voucher');

        Route::resource('categories', CategoryController::class)
            ->except(['show', 'create', 'edit'])
            ->whereNumber('category');

        Route::resource('promotions', PromotionController::class)
            ->only(['index', 'store', 'update', 'destroy'])
            ->whereNumber('promotion');

        Route::middleware('serves-tables')->group(function () {
            Route::resource('tables', TableController::class)
                ->except(['show', 'create', 'edit'])
                ->whereUuid('table');
        });

    });

    Route::resource('products', ProductController::class)
        ->only(['index'])
        ->whereNumber('product');

    Route::resource('products', ProductController::class)
        ->except(['index', 'show'])
        ->middleware(['admin', 'close-shift-first'])
        ->whereNumber('product');
});

// Halaman cetak QR meja dibuka tanpa login supaya cepat ditunjukkan atau dicetak.
Route::get('/product-photos/{product}', ProductPhotoController::class)->whereNumber('product')->name('products.photo');
Route::get('/tables/{uuid}/qr', [TableController::class, 'qr'])->whereUuid('uuid')->name('tables.qr');

// Pesan mandiri pelanggan lewat QR meja (tanpa login).
Route::get('/order/{token}', [SelfOrderController::class, 'show'])->name('self-order.show');
Route::get('/order/{token}/status', [SelfOrderController::class, 'status'])->name('self-order.status');
Route::post('/order/{token}', [SelfOrderController::class, 'store'])->middleware('throttle:self-order')->name('self-order.store');
Route::post('/order/{token}/cancel', [SelfOrderController::class, 'cancel'])->middleware('throttle:self-order')->name('self-order.cancel');
Route::post('/order/{token}/pay', [SelfOrderController::class, 'pay'])->middleware('throttle:self-order')->name('self-order.pay');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');

    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:login')->name('register.store');
});

Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
