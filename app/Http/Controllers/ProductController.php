<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RejectsDeletionWhenReferenced;
use App\Enums\PermissionCode;
use App\Enums\TaxCategory;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Models\Product;
use App\Support\ListPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ProductController extends Controller
{
    use RejectsDeletionWhenReferenced;

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::ProductView->value);

        // 自社への絞り込みはBelongsToCompanyのグローバルスコープが自動で行う。
        $query = Product::query();

        if ($code = trim((string) $request->query('code'))) {
            $query->where('code', 'like', "%{$code}%");
        }

        if ($name = trim((string) $request->query('name'))) {
            $query->where('name', 'like', "%{$name}%");
        }

        if ($category = trim((string) $request->query('category'))) {
            $query->where('category', $category);
        }

        if ($request->filled('tax_category')) {
            $query->where('tax_category', $request->query('tax_category'));
        }

        $query->activeStatus($request->query('status'));

        $products = $query->orderBy('code')->paginate(20)->withQueryString();

        // 覚えたページが削除などで最後のページを超えたら、最後のページを出す（design.html S8）。
        if ($redirect = ListPage::redirectIfBeyondLast($products, $request)) {
            return $redirect;
        }

        return view('products.index', [
            'products' => $products,
            'categoryOptions' => Product::categoryOptions(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize(PermissionCode::ProductCreate->value);

        return view('products.form', [
            'product' => new Product(),
            'categoryOptions' => Product::categoryOptions(),
            'lotSettingLocked' => false,
        ]);
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        $product = new Product();
        $this->fillFromRequest($product, $request);
        $product->company_id = Auth::user()->company_id;
        $product->save();

        return redirect()->route('products.show', $product)->with('status', '商品を登録しました。');
    }

    public function show(Product $product): View
    {
        Gate::authorize(PermissionCode::ProductView->value);

        return view('products.show', ['product' => $product]);
    }

    public function edit(Product $product): View
    {
        Gate::authorize(PermissionCode::ProductUpdate->value);

        return view('products.form', [
            'product' => $product,
            'categoryOptions' => Product::categoryOptions(),
            // 在庫の記録がある商品はロット管理を切り替えられない（UpdateProductRequest でも確かめる）。
            'lotSettingLocked' => $product->hasInventoryRecords(),
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $this->fillFromRequest($product, $request);
        $product->save();

        return redirect()->route('products.show', $product)->with('status', '商品を更新しました。');
    }

    public function destroy(Product $product): RedirectResponse
    {
        Gate::authorize(PermissionCode::ProductDelete->value);

        // 伝票（見積・受注、004a の入庫・在庫調整・移動・棚卸の明細）から参照されている商品は削除できない
        // （003 design.html S9①・004a design.html S9）。在庫の行より先に判定する（003 で決めた順番）。
        // 在庫の行（数0の行・002 で削除された行も含む）がある商品も削除できない。004a で在庫の行は消せなくなった
        // （004a D12）ため、どちらの場合も最終的に取るべき操作（無効化）へ同じ文で案内する。
        // 価格のカスケード削除より先に判定し、拒否した場合は価格も削除しない。
        $guidance = '販売を終了する場合は削除ではなく「無効にする」を使ってください。';
        $referenced = $this->referencedDeletionMessage('この商品', $product->documentReferences(), $guidance)
            ?? $this->referencedDeletionMessage('この商品', [
                '在庫レコード' => $product->inventories()->withTrashed(),
            ], $guidance);

        if ($referenced !== null) {
            return redirect()->route('products.show', $product)->with('error', $referenced);
        }

        DB::transaction(function () use ($product) {
            // この商品に設定された価格も併せてソフトデリートする（issues D13 / review RQ-7）。
            // 価格レコードを指す外部キーを持つテーブルは存在しないため、削除を拒否せず一緒に消す。
            // 得意先別価格に加えて全得意先共通価格（customer_idがNULL）も対象になる。
            // 履歴（h_prices）を残すため、一括削除せず1件ずつdelete()を呼ぶ。
            foreach ($product->prices as $price) {
                $price->delete();
            }

            $product->delete();
        });

        return redirect()->route('products.index')->with('status', '商品を削除しました。');
    }

    /**
     * 入力値をモデルへ移す。fillは使わず1項目ずつ明示代入する。
     */
    private function fillFromRequest(Product $product, StoreProductRequest|UpdateProductRequest $request): void
    {
        $data = $request->validated();

        $product->code = $data['code'];
        $product->name = $data['name'];
        $product->spec = $data['spec'] ?? null;
        $product->unit = $data['unit'];
        $product->standard_price = $data['standard_price'] ?? null;
        $product->cost_price = $data['cost_price'] ?? null;
        $product->tax_category = TaxCategory::from($data['tax_category']);
        $product->is_sold_by_weight = $request->boolean('is_sold_by_weight');
        // ロット管理しない商品は、期限の必須・間近の日数を持たない（004a design_inventory.html）。
        $product->is_lot_managed = $request->boolean('is_lot_managed');
        $product->expiry_required = $product->is_lot_managed && $request->boolean('expiry_required');
        $product->expiry_warning_days = $product->is_lot_managed ? ($data['expiry_warning_days'] ?? null) : null;
        $product->category = $data['category'] ?? null;
        $product->is_active = ! $request->boolean('is_inactive');
    }
}
