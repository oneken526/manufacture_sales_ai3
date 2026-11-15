<?php

namespace App\Http\Controllers;

use App\Enums\PermissionCode;
use App\Http\Requests\Inventory\StoreInventoryRequest;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Warehouse;
use App\Support\ListPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * 在庫。002では「商品×倉庫の在庫レコードを用意して数量を確認する」ところまでを扱う。
 *
 * 数量を動かす処理（入庫・出庫・引当・引当解除・棚卸調整）は004の担当のため、
 * 編集画面も更新アクションも持たない。したがって000のS4が定める悲観ロックも002では不要。
 */
class InventoryController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::InventoryView->value);

        // 自社への絞り込みはBelongsToCompanyのグローバルスコープが自動で行う。
        $query = Inventory::query()->with(['product', 'warehouse']);

        if ($request->filled('product_id')) {
            $query->where('product_id', $request->query('product_id'));
        }

        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->query('warehouse_id'));
        }

        // 有効在庫数は列として保持していないため、実在庫数と引当残数の差で絞り込む。
        if ($request->query('stock') === 'in_stock') {
            $query->whereRaw('actual_quantity - allocated_quantity > 0');
        } elseif ($request->query('stock') === 'out_of_stock') {
            $query->whereRaw('actual_quantity - allocated_quantity <= 0');
        }

        $inventories = $query
            ->orderBy('product_id')
            ->orderBy('warehouse_id')
            ->paginate(20)
            ->withQueryString();

        // 覚えたページが削除などで最後のページを超えたら、最後のページを出す（design.html S8）。
        if ($redirect = ListPage::redirectIfBeyondLast($inventories, $request)) {
            return $redirect;
        }

        return view('inventories.index', [
            'inventories' => $inventories,
            'products' => Product::orderBy('code')->get(),
            'warehouses' => Warehouse::orderBy('code')->get(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize(PermissionCode::InventoryCreate->value);

        return view('inventories.form', [
            'inventory' => new Inventory(),
            'products' => Product::selectable()->orderBy('code')->get(),
            'warehouses' => Warehouse::selectable()->orderBy('code')->get(),
        ]);
    }

    /**
     * 在庫レコードを数量0で作成する。数量は画面から入力させない。
     *
     * 同じ商品×倉庫の削除済みレコードが残っている場合は、新しい行を作らず既存の行を復活させる。
     * DBの複合ユニーク制約は削除済みの行も対象に含むため、素直に新規作成すると重複キーエラーになり、
     * 一度削除した組み合わせを二度と登録できなくなるため（issues D11 / review RQ-4）。
     *
     * 制約自体は外さない。外すと同時リクエストで生きた重複が2本でき、004の入庫処理が
     * 1件しか拾えず在庫数が合わなくなる。
     */
    public function store(StoreInventoryRequest $request): RedirectResponse
    {
        $data = $request->validated();

        // 生きている重複はFormRequestが弾くため、ここで拾えるのは削除済みのレコードだけ。
        $trashed = Inventory::onlyTrashed()
            ->where('product_id', $data['product_id'])
            ->where('warehouse_id', $data['warehouse_id'])
            ->first();

        if ($trashed !== null) {
            // 復活させた行の数量は0に戻す。削除前の数量をそのまま引き継ぐと、
            // 実物のない在庫が復活してしまうため。
            // restore()がsave()を呼ぶので、ここで変更した数量も同じ更新で永続化される。
            $trashed->actual_quantity = 0;
            $trashed->allocated_quantity = 0;
            $trashed->restore();

            return redirect()->route('inventories.show', $trashed)
                ->with('status', '削除済みだった在庫レコードを復活させました。数量は0にリセットしています。');
        }

        $inventory = new Inventory();
        $inventory->company_id = Auth::user()->company_id;
        $inventory->product_id = $data['product_id'];
        $inventory->warehouse_id = $data['warehouse_id'];
        $inventory->actual_quantity = 0;
        $inventory->allocated_quantity = 0;
        $inventory->save();

        return redirect()->route('inventories.show', $inventory)
            ->with('status', '在庫レコードを作成しました。数量は入出庫・引当の処理で更新されます。');
    }

    public function show(Inventory $inventory): View
    {
        Gate::authorize(PermissionCode::InventoryView->value);

        return view('inventories.show', [
            'inventory' => $inventory->load(['product', 'warehouse']),
            // 入出庫履歴は必ず在庫レコード経由で取得する（company_id列を持たないため）。
            'transactions' => $inventory->transactions()
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->limit(50)
                ->get(),
        ]);
    }

    public function destroy(Inventory $inventory): RedirectResponse
    {
        Gate::authorize(PermissionCode::InventoryDelete->value);

        // 数量が残っている在庫レコードを消すと、その分の在庫が帳簿から消えてしまうため拒否する。
        if (! $inventory->isEmpty()) {
            return redirect()->route('inventories.show', $inventory)->with(
                'error',
                '実在庫数・引当残数がいずれも0の在庫レコードのみ削除できます。'
            );
        }

        $inventory->delete();

        return redirect()->route('inventories.index')->with('status', '在庫レコードを削除しました。');
    }
}
