<?php

use App\Http\Controllers\AllocationBatchController;
use App\Http\Controllers\CodeNumberingController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerDeliveryAddressController;
use App\Http\Controllers\DocumentTotalsController;
use App\Http\Controllers\InventoryAdjustmentController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\InventoryReceiptController;
use App\Http\Controllers\InventoryTransferArrivalController;
use App\Http\Controllers\InventoryTransferController;
use App\Http\Controllers\LotController;
use App\Http\Controllers\LotLookupController;
use App\Http\Controllers\OfficeController;
use App\Http\Controllers\OrderAllocationController;
use App\Http\Controllers\OrderClosingController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderShipmentController;
use App\Http\Controllers\OrderStatusController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\PriceController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\QuotationConversionController;
use App\Http\Controllers\QuotationStatusController;
use App\Http\Controllers\ReturnSlipController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\ShipmentBulkConfirmationController;
use App\Http\Controllers\ShipmentConfirmationCancellationController;
use App\Http\Controllers\ShipmentConfirmationController;
use App\Http\Controllers\ShipmentController;
use App\Http\Controllers\ShipmentInstructionBulkController;
use App\Http\Controllers\ShipmentReturnController;
use App\Http\Controllers\StocktakeController;
use App\Http\Controllers\StocktakeCountController;
use App\Http\Controllers\StocktakeReviewController;
use App\Http\Controllers\UnitPriceController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WarehouseController;
use App\Http\Middleware\RememberListQuery;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/home', function () {
    return view('home');
})->middleware('auth')->name('home');

Route::middleware('auth')->group(function () {
    // 一覧（index）の検索条件（ページ番号を含む）を覚えておき、条件を付けずに開いたら前の条件で開く。
    // サイドメニューから開いたとき（?reset=1）だけ初期化する（2026-11-03 ユーザー判断。design.html S8）。
    // 一覧の GET にだけ付けるため、resource ごとに index へ指定する。
    Route::resource('users', UserController::class)->middlewareFor('index', RememberListQuery::class);
    Route::resource('roles', RoleController::class)->middlewareFor('index', RememberListQuery::class);
    Route::get('permissions', [PermissionController::class, 'index'])->name('permissions.index')
        ->middleware(RememberListQuery::class);

    // 002 マスタ管理。権限による制御はミドルウェアではなく、コントローラーのGate::authorize()と
    // FormRequestのauthorize()が担当する（001と同じ方針）。
    Route::resource('companies', CompanyController::class)->middlewareFor('index', RememberListQuery::class);
    Route::resource('offices', OfficeController::class)->middlewareFor('index', RememberListQuery::class);
    Route::resource('warehouses', WarehouseController::class)->middlewareFor('index', RememberListQuery::class);
    Route::resource('customers', CustomerController::class)->middlewareFor('index', RememberListQuery::class);
    Route::resource('products', ProductController::class)->middlewareFor('index', RememberListQuery::class);
    // 価格は同じ得意先・商品のまとまりで編集し、行を消して保存すると削除される（2026-11-07 ユーザー判断）。
    // 1件ずつ削除する入口は持たない。
    Route::resource('prices', PriceController::class)->except(['destroy'])->middlewareFor('index', RememberListQuery::class);

    // 004a 在庫管理。在庫の行は在庫を動かす処理が自動で作り、消さない（004a D12）。
    // 002 の在庫レコードの作成・削除（create / store / destroy）はやめた。数は入庫・在庫調整・移動・棚卸で動く。
    Route::resource('inventories', InventoryController::class)
        ->only(['index', 'show'])
        ->middlewareFor('index', RememberListQuery::class);
    // 入庫の明細で入力したロット番号が登録済みかを調べる取得口（画面内の案内だけ。lots/{lot} より先に定義する）。
    Route::get('lots/lookup', LotLookupController::class)->name('lots.lookup');
    // ロットは入庫（と棚卸）で作られるため、作成・削除の入口を持たない。期限の訂正だけ（004a design_inventory.html）。
    Route::resource('lots', LotController::class)
        ->only(['index', 'show', 'edit', 'update'])
        ->middlewareFor('index', RememberListQuery::class);
    // 入庫。登録したら直さない伝票のため編集・削除を持たない。取り消しは状態で表す（004a design.html S7）。
    Route::resource('inventory-receipts', InventoryReceiptController::class)
        ->only(['index', 'create', 'store', 'show'])
        ->middlewareFor('index', RememberListQuery::class);
    Route::patch('inventory-receipts/{inventory_receipt}/cancel', [InventoryReceiptController::class, 'cancel'])
        ->name('inventory-receipts.cancel');
    // 在庫調整。入庫と同じく登録したら直さない伝票（004a design_adjustment.html）。
    Route::resource('inventory-adjustments', InventoryAdjustmentController::class)
        ->only(['index', 'create', 'store', 'show'])
        ->middlewareFor('index', RememberListQuery::class);
    Route::patch('inventory-adjustments/{inventory_adjustment}/cancel', [InventoryAdjustmentController::class, 'cancel'])
        ->name('inventory-adjustments.cancel');
    // 倉庫間移動。出庫（登録）→ 着荷確定の2段階。移動中のうちだけ取り消せる（004a design_transfer.html）。
    Route::resource('inventory-transfers', InventoryTransferController::class)
        ->only(['index', 'create', 'store', 'show'])
        ->middlewareFor('index', RememberListQuery::class);
    Route::patch('inventory-transfers/{inventory_transfer}/cancel', [InventoryTransferController::class, 'cancel'])
        ->name('inventory-transfers.cancel');
    Route::get('inventory-transfers/{inventory_transfer}/arrival', [InventoryTransferArrivalController::class, 'edit'])
        ->name('inventory-transfers.arrival');
    Route::patch('inventory-transfers/{inventory_transfer}/arrival', [InventoryTransferArrivalController::class, 'update'])
        ->name('inventory-transfers.arrival.update');
    // 実地棚卸。開始 → 実数の入力 → 差の確認 → 確定・取りやめ（004a design_stocktake.html）。
    Route::resource('stocktakes', StocktakeController::class)
        ->only(['index', 'create', 'store', 'show'])
        ->middlewareFor('index', RememberListQuery::class);
    Route::patch('stocktakes/{stocktake}/cancel', [StocktakeController::class, 'cancel'])->name('stocktakes.cancel');
    Route::get('stocktakes/{stocktake}/count', [StocktakeCountController::class, 'edit'])->name('stocktakes.count');
    Route::put('stocktakes/{stocktake}/count', [StocktakeCountController::class, 'update'])->name('stocktakes.count.update');
    Route::get('stocktakes/{stocktake}/review', [StocktakeReviewController::class, 'show'])->name('stocktakes.review');
    Route::patch('stocktakes/{stocktake}/confirm', [StocktakeReviewController::class, 'confirm'])->name('stocktakes.confirm');

    // 納品先は得意先配下のネストしたリソース。customer_delivery_addressesはcompany_id列を
    // 持たないため、scoped()（スコープ付きルートモデルバインディング）で必ず親の得意先を経由して
    // 解決させ、他社の得意先配下のIDを指定された場合に404になるようにする（spec S2）。
    // 一覧・詳細は得意先の詳細画面に表示するため、ここでは定義しない。
    Route::scopeBindings()->group(function () {
        Route::resource('customers.delivery-addresses', CustomerDeliveryAddressController::class)
            ->parameters(['delivery-addresses' => 'deliveryAddress'])
            ->only(['create', 'store', 'edit', 'update', 'destroy']);
    });

    // 003 販売管理。見積。
    Route::resource('quotations', QuotationController::class)->middlewareFor('index', RememberListQuery::class);
    // ステータスを変える経路は1本に集約する（遷移可否の確認と更新を1箇所で行うため。design.html S4）。
    Route::patch('quotations/{quotation}/status', [QuotationStatusController::class, 'update'])
        ->name('quotations.status.update');
    // 複製は専用の画面を持たず、見積詳細のボタンから実行する。
    Route::post('quotations/{quotation}/duplicate', [QuotationController::class, 'duplicate'])
        ->name('quotations.duplicate');
    // 見積→受注変換。確認画面で受注日・納期・納品先を入力してから受注を作る。
    Route::get('quotations/{quotation}/convert', [QuotationConversionController::class, 'create'])
        ->name('quotations.convert');
    Route::post('quotations/{quotation}/convert', [QuotationConversionController::class, 'store'])
        ->name('quotations.convert.store');

    // 003 販売管理。受注。
    Route::resource('orders', OrderController::class)->middlewareFor('index', RememberListQuery::class);
    // 受注確定・作成中へ戻す・キャンセルを1本に集約する。004の在庫引当・出荷、005の請求、
    // 007の承認もこの入口を経由させ、ステータス履歴の記録漏れを防ぐ（design.html S4）。
    Route::patch('orders/{order}/status', [OrderStatusController::class, 'update'])
        ->name('orders.status.update');

    // 004b 出荷・在庫引当。受注詳細の在庫引当・引当解除（ヘッダ＝受注まとめて／行ごと）。専用の画面は持たない。
    Route::post('orders/{order}/allocation', [OrderAllocationController::class, 'store'])
        ->name('orders.allocation.store');
    Route::post('orders/{order}/allocation-release', [OrderAllocationController::class, 'release'])
        ->name('orders.allocation.release');

    // 004b 出荷。出荷指示の登録は受注から（1受注×1倉庫）。修正・取り消しは出荷から。取り消した出荷指示（論理削除）は開けない。
    // まとめて行う処理（004b design.html S10）。一括引当は実行と実行履歴、出荷指示の一括作成、出荷一覧からのまとめて確定。
    Route::get('allocation-batches', [AllocationBatchController::class, 'index'])
        ->middleware(RememberListQuery::class)->name('allocation-batches.index');
    Route::post('allocation-batches', [AllocationBatchController::class, 'store'])->name('allocation-batches.store');
    Route::get('allocation-batches/{log}', [AllocationBatchController::class, 'show'])->name('allocation-batches.show');
    Route::get('shipment-instructions/bulk', [ShipmentInstructionBulkController::class, 'create'])
        ->middleware(RememberListQuery::class)->name('shipment-instructions.bulk.create');
    Route::post('shipment-instructions/bulk', [ShipmentInstructionBulkController::class, 'store'])->name('shipment-instructions.bulk.store');
    Route::post('shipments/bulk-confirmation', [ShipmentBulkConfirmationController::class, 'store'])->name('shipments.bulk-confirmation.store');

    // 打ち切り（出荷が始まった受注の受注残を閉じる。order.update）。
    Route::get('orders/{order}/closing', [OrderClosingController::class, 'create'])->name('orders.closing.create');
    Route::post('orders/{order}/closing', [OrderClosingController::class, 'store'])->name('orders.closing.store');

    Route::get('orders/{order}/shipments/create', [OrderShipmentController::class, 'create'])->name('orders.shipments.create');
    Route::post('orders/{order}/shipments', [OrderShipmentController::class, 'store'])->name('orders.shipments.store');
    Route::resource('shipments', ShipmentController::class)
        ->only(['index', 'show', 'edit', 'update', 'destroy'])
        ->middlewareFor('index', RememberListQuery::class);
    Route::get('shipments/{shipment}/confirmation', [ShipmentConfirmationController::class, 'create'])->name('shipments.confirmation.create');
    Route::post('shipments/{shipment}/confirmation', [ShipmentConfirmationController::class, 'store'])->name('shipments.confirmation.store');
    Route::post('shipments/{shipment}/confirmation-cancellation', [ShipmentConfirmationCancellationController::class, 'store'])
        ->name('shipments.confirmation-cancellation.store');

    // 004b 返品。登録は出荷から（出荷済の出荷に対して）。直さない伝票のため、取り消して登録し直す。
    Route::get('shipments/{shipment}/returns/create', [ShipmentReturnController::class, 'create'])->name('shipments.returns.create');
    Route::post('shipments/{shipment}/returns', [ShipmentReturnController::class, 'store'])->name('shipments.returns.store');
    Route::get('returns', [ReturnSlipController::class, 'index'])->middleware(RememberListQuery::class)->name('returns.index');
    Route::get('returns/{return}', [ReturnSlipController::class, 'show'])->name('returns.show');
    Route::patch('returns/{return}/cancel', [ReturnSlipController::class, 'cancel'])->name('returns.cancel');

    // 伝票共通の単価取得（明細行で商品を選んだときの自動セット）。
    Route::get('unit-price', UnitPriceController::class)->name('unit-price');

    // 伝票共通の金額の試算（入力中の明細から、保存と同じ計算で消費税額・税込合計を求める。保存はしない）。
    Route::post('document-totals', DocumentTotalsController::class)->name('document-totals');

    // マスタ共通のコード自動採番（候補取得）。
    Route::get('code-numbering', CodeNumberingController::class)->name('code-numbering');
});

require __DIR__.'/auth.php';
