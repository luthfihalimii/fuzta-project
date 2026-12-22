<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Auth\LoginController;
use App\Modules\Approvals\Http\Controllers\ApprovalController;
use App\Modules\Audit\Http\Controllers\AuditLogController;
use App\Modules\Branches\Http\Controllers\BranchController;
use App\Modules\Catalog\Http\Controllers\CategoryController;
use App\Modules\Catalog\Http\Controllers\ModifierGroupController;
use App\Modules\Catalog\Http\Controllers\ProductController;
use App\Modules\Delivery\Http\Controllers\RetryShipmentController;
use App\Modules\Identity\Enums\Role;
use App\Modules\Inventory\Http\Controllers\IngredientController;
use App\Modules\Inventory\Http\Controllers\ProductionController;
use App\Modules\Inventory\Http\Controllers\RecipeController;
use App\Modules\Inventory\Http\Controllers\StockCountController;
use App\Modules\Inventory\Http\Controllers\StockMovementController;
use App\Modules\Inventory\Http\Controllers\StockTransferController;
use App\Modules\Inventory\Http\Controllers\UnitConversionController;
use App\Modules\Kitchen\Http\Controllers\KitchenController;
use App\Modules\Ordering\Http\Controllers\OrderController;
use App\Modules\Ordering\Http\Controllers\PosController;
use App\Modules\Payments\Http\Controllers\PaymentController;
use App\Modules\Payments\Http\Controllers\RefundController;
use App\Modules\Purchasing\Http\Controllers\PurchaseController;
use App\Modules\Purchasing\Http\Controllers\PurchaseOrderController;
use App\Modules\Purchasing\Http\Controllers\SupplierController;
use App\Modules\Purchasing\Http\Controllers\SupplierPriceHistoryController;
use App\Modules\Reporting\Http\Controllers\FinanceController;
use App\Modules\Reporting\Http\Controllers\ReportController;
use App\Modules\Shifts\Http\Controllers\AdminShiftController;
use App\Modules\Shifts\Http\Controllers\PosShiftController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json(['status' => 'ok']));

Route::get('/', function () {
    $user = auth()->user();

    if (! $user) {
        return redirect('/login');
    }

    return redirect(match ($user->role()) {
        Role::Owner => '/admin',
        Role::Cashier => '/pos',
        Role::Kitchen => '/kitchen',
    });
})->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');
});

Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware(['auth', 'role:cashier,owner'])->group(function () {
    Route::get('/pos', [PosController::class, 'index'])->name('pos.index');
    Route::post('/pos/shift/open', [PosShiftController::class, 'open'])->middleware('throttle:shifts')->name('pos.shift.open');
    Route::post('/pos/shift/close', [PosShiftController::class, 'close'])->middleware('throttle:shifts')->name('pos.shift.close');
    Route::post('/pos/shifts/{shift}/reconcile', [PosShiftController::class, 'reconcile'])->middleware('throttle:shifts')->name('pos.shifts.reconcile');
    Route::post('/pos/orders', [PosController::class, 'store'])->middleware('throttle:orders')->name('pos.orders.store');
    Route::get('/pos/orders', [OrderController::class, 'index'])->name('pos.orders.index');

    Route::get('/pos/purchases', [PurchaseController::class, 'posCreate'])->name('pos.purchases.create');
    Route::post('/pos/purchases', [PurchaseController::class, 'store'])->middleware('throttle:purchases')->name('pos.purchases.store');

    Route::get('/orders/{order}/receipt', [PaymentController::class, 'receipt'])->name('orders.receipt');
    Route::post('/orders/{order}/pay', [PaymentController::class, 'store'])->middleware('throttle:payments')->name('orders.pay');
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->middleware('throttle:payments')->name('orders.cancel');
    Route::post('/orders/{order}/void', [OrderController::class, 'void'])->middleware('throttle:payments')->name('orders.void');
});

Route::middleware(['auth', 'role:kitchen,owner'])->group(function () {
    Route::get('/kitchen', [KitchenController::class, 'index'])->name('kitchen.index');
    Route::get('/kitchen/orders', [KitchenController::class, 'orders'])->name('kitchen.orders');
    Route::patch('/kitchen/orders/{order}/status', [KitchenController::class, 'updateStatus'])->name('kitchen.orders.status');

    Route::get('/kitchen/stock', [StockMovementController::class, 'kitchenIndex'])->name('kitchen.stock.index');
    Route::post('/kitchen/stock/waste', [StockMovementController::class, 'kitchenWaste'])->name('kitchen.stock.waste');
    Route::post('/kitchen/stock/counts', [StockCountController::class, 'kitchenStore'])->name('kitchen.stock.counts');

    Route::get('/kitchen/purchases', [PurchaseController::class, 'kitchenCreate'])->name('kitchen.purchases.create');
    Route::post('/kitchen/purchases', [PurchaseController::class, 'store'])->middleware('throttle:purchases')->name('kitchen.purchases.store');
});

Route::middleware(['auth', 'role:owner'])->prefix('admin')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('admin.dashboard');
    Route::post('/ai', [DashboardController::class, 'ai'])->middleware('throttle:10,1')->name('admin.ai');

    Route::get('/shifts', [AdminShiftController::class, 'index'])->name('admin.shifts.index');
    Route::get('/shifts/{shift}', [AdminShiftController::class, 'show'])->name('admin.shifts.show');

    Route::post('/shifts/{shift}/close', [AdminShiftController::class, 'close'])
        ->middleware('throttle:shifts')
        ->name('admin.shifts.close');

    Route::post('/shifts/{shift}/reconcile', [AdminShiftController::class, 'reconcile'])
        ->middleware('throttle:shifts')
        ->name('admin.shifts.reconcile');

    Route::post('/shifts/{shift}/cash-movements', [AdminShiftController::class, 'storeCashMovement'])
        ->middleware('throttle:shifts')
        ->name('admin.shifts.cash-movements.store');

    Route::get('/stock/production', [ProductionController::class, 'index'])->name('admin.production');
    Route::post('/stock/production', [ProductionController::class, 'store'])->middleware('throttle:purchases');
    Route::get('/finance', [FinanceController::class, 'index'])->name('admin.finance');
    Route::get('/finance.xlsx', [FinanceController::class, 'index'])->name('admin.finance.download');
    Route::post('/finance', [FinanceController::class, 'store'])->middleware('throttle:purchases');
    Route::get('/finance/{entry}/photo', [FinanceController::class, 'photo'])->name('admin.finance.photo');

    Route::prefix('reports')->name('admin.reports.')->group(function () {
        Route::get('/sales', [ReportController::class, 'sales'])->name('sales');
        Route::get('/stock', [ReportController::class, 'stock'])->name('stock');
        Route::get('/stock.csv', [ReportController::class, 'stockCsv'])->name('stock.csv');
    });

    Route::get('/audit', [AuditLogController::class, 'index'])->name('admin.audit.index');

    Route::get('/orders/{order}/refunds/{refund}/proof', [RefundController::class, 'proof'])->whereNumber('refund')->name('admin.orders.refunds.proof');
    Route::post('/orders/{order}/refunds', [RefundController::class, 'store'])
        ->middleware('throttle:payments')
        ->name('admin.orders.refunds.store');

    // Retry pengiriman Biteship manual (hanya failed); audit order.delivery_retried.
    Route::post('/orders/{order}/delivery/retry', [RetryShipmentController::class, 'retry'])
        ->middleware('throttle:payments')
        ->name('admin.orders.delivery.retry');

    Route::get('/purchases', [PurchaseController::class, 'index'])->name('admin.purchases.index');
    Route::get('/purchases/create', [PurchaseController::class, 'create'])->name('admin.purchases.create');
    Route::post('/purchases', [PurchaseController::class, 'store'])->middleware('throttle:purchases')->name('admin.purchases.store');
    Route::get('/purchases/prices', SupplierPriceHistoryController::class)->name('admin.purchases.prices');
    Route::get('/purchases/{purchase}', [PurchaseController::class, 'show'])->name('admin.purchases.show');

    Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->name('admin.purchase-orders.index');
    Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])->name('admin.purchase-orders.store');
    Route::get('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->name('admin.purchase-orders.show');
    Route::post('/purchase-orders/{purchaseOrder}/approve', [PurchaseOrderController::class, 'approve'])->name('admin.purchase-orders.approve');
    Route::post('/purchase-orders/{purchaseOrder}/receive', [PurchaseOrderController::class, 'receive'])->middleware('throttle:purchases')->name('admin.purchase-orders.receive');
    Route::post('/purchase-orders/{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel'])->name('admin.purchase-orders.cancel');

    Route::get('/approvals', [ApprovalController::class, 'index'])->name('admin.approvals.index');
    Route::post('/approvals/{approval}/approve', [ApprovalController::class, 'approve'])->name('admin.approvals.approve');
    Route::post('/approvals/{approval}/reject', [ApprovalController::class, 'reject'])->name('admin.approvals.reject');

    Route::get('/suppliers', [SupplierController::class, 'index'])->name('admin.suppliers.index');
    Route::post('/suppliers', [SupplierController::class, 'store'])->name('admin.suppliers.store');
    Route::patch('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('admin.suppliers.update');

    Route::prefix('stock')->name('admin.stock.')->group(function () {
        Route::get('/ingredients', [IngredientController::class, 'index'])->name('ingredients.index');
        Route::post('/ingredients', [IngredientController::class, 'store'])->name('ingredients.store');
        Route::get('/units', [UnitConversionController::class, 'index'])->name('units.index');
        Route::post('/units', [UnitConversionController::class, 'storeUnit'])->name('units.store');
        Route::patch('/units/{unit}', [UnitConversionController::class, 'updateUnit'])->name('units.update');
        Route::delete('/units/{unit}', [UnitConversionController::class, 'destroyUnit'])->name('units.destroy');
        Route::post('/unit-conversions', [UnitConversionController::class, 'storeConversion'])->name('unit-conversions.store');
        Route::delete('/unit-conversions/{unitConversion}', [UnitConversionController::class, 'destroyConversion'])->name('unit-conversions.destroy');
        Route::get('/recipes', [RecipeController::class, 'index'])->name('recipes.index');
        Route::post('/recipes', [RecipeController::class, 'store'])->name('recipes.store');
        Route::patch('/recipes/{recipe}', [RecipeController::class, 'update'])->name('recipes.update');
        Route::delete('/recipes/{recipe}', [RecipeController::class, 'destroy'])->name('recipes.destroy');
        Route::get('/movements', [StockMovementController::class, 'index'])->name('movements.index');
        Route::post('/movements', [StockMovementController::class, 'store'])->name('movements.store');
        Route::get('/counts', [StockCountController::class, 'index'])->name('counts.index');
        Route::post('/counts', [StockCountController::class, 'store'])->name('counts.store');
        Route::get('/transfers', [StockTransferController::class, 'index'])->name('transfers.index');
        Route::post('/transfers', [StockTransferController::class, 'store'])->name('transfers.store');
        Route::patch('/transfers/{transfer}/dispatch', [StockTransferController::class, 'dispatch'])->name('transfers.dispatch');
        Route::patch('/transfers/{transfer}/receive', [StockTransferController::class, 'receive'])->name('transfers.receive');
        Route::patch('/transfers/{transfer}/cancel', [StockTransferController::class, 'cancel'])->name('transfers.cancel');
    });

    Route::get('/staff', [StaffController::class, 'index'])->name('admin.staff.index');
    Route::post('/staff', [StaffController::class, 'store'])->name('admin.staff.store');
    Route::patch('/staff/{staff}', [StaffController::class, 'update'])->name('admin.staff.update');

    Route::get('/branches', [BranchController::class, 'index'])->name('admin.branches.index');
    Route::post('/branches', [BranchController::class, 'store'])->name('admin.branches.store');
    Route::patch('/branches/{branch}', [BranchController::class, 'update'])->name('admin.branches.update');
    Route::put('/branches/{branch}/schedule', [BranchController::class, 'saveSchedule'])->name('admin.branches.schedule.save');
    Route::delete('/branches/{branch}/schedule/{schedule}', [BranchController::class, 'deleteSchedule'])
        ->scopeBindings()->name('admin.branches.schedule.delete');

    Route::prefix('catalog')->name('admin.catalog.')->group(function () {
        Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::patch('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');

        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::patch('/products/{product}', [ProductController::class, 'update'])->name('products.update');

        Route::get('/modifier-groups', [ModifierGroupController::class, 'index'])->name('modifier-groups.index');
        Route::post('/modifier-groups', [ModifierGroupController::class, 'store'])->name('modifier-groups.store');
        Route::patch('/modifier-groups/{modifierGroup}', [ModifierGroupController::class, 'update'])->name('modifier-groups.update');
    });
});
