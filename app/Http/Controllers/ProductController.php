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

        // 在庫レコードが残っている商品は削除できない（review RQ-8）。
        // 削除を許すと在庫一覧に商品名の無い行が残り、さらにその在庫レコードがあるせいで
        // 倉庫まで削除できない状態になる。
        // 価格と違い在庫はカスケード削除しない。数量という実体を持ち、勝手に消すと帳簿上の在庫が
        // 失われるうえ、「在庫レコードの削除は数量が0のときのみ」というS5の制限を迂回してしまう。
        // 価格のカスケード削除より先に判定し、拒否した場合は価格も削除しない。
        // 伝票から参照されている商品は削除できない（003 design.html S9①）。在庫レコードより先に判定する。
        // 両方に該当する場合に「在庫レコードを削除してください」と案内すると、消した後でまた伝票で
        // 拒否されるため、最終的に取るべき操作（無効化）を先に示す。文面は商品フォームの案内と揃える。
        $referenced = $this->referencedDeletionMessage(
            'この商品',
            $product->documentReferences(),
            '販売を終了する場合は削除ではなく「無効にする」を使ってください。'
        ) ?? $this->referencedDeletionMessage('この商品', [
            '在庫レコード' => $product->inventories(),
        ], '先に在庫レコードを削除してください。');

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
        $product->category = $data['category'] ?? null;
        $product->is_active = ! $request->boolean('is_inactive');
    }
}
