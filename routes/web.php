<?php

use App\Http\Controllers\CodeNumberingController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerDeliveryAddressController;
use App\Http\Controllers\DocumentTotalsController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\OfficeController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderStatusController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\PriceController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\QuotationConversionController;
use App\Http\Controllers\QuotationStatusController;
use App\Http\Controllers\RoleController;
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

    // 在庫の数量を動かすのは004の担当のため、002では編集・更新アクションを持たない。
    Route::resource('inventories', InventoryController::class)
        ->only(['index', 'create', 'store', 'show', 'destroy'])
        ->middlewareFor('index', RememberListQuery::class);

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

    // 伝票共通の単価取得（明細行で商品を選んだときの自動セット）。
    Route::get('unit-price', UnitPriceController::class)->name('unit-price');

    // 伝票共通の金額の試算（入力中の明細から、保存と同じ計算で消費税額・税込合計を求める。保存はしない）。
    Route::post('document-totals', DocumentTotalsController::class)->name('document-totals');

    // マスタ共通のコード自動採番（候補取得）。
    Route::get('code-numbering', CodeNumberingController::class)->name('code-numbering');
});

require __DIR__.'/auth.php';
