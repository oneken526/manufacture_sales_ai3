<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RejectsDeletionWhenReferenced;
use App\Enums\PermissionCode;
use App\Http\Requests\Warehouse\StoreWarehouseRequest;
use App\Http\Requests\Warehouse\UpdateWarehouseRequest;
use App\Models\Office;
use App\Models\Warehouse;
use App\Support\ListPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class WarehouseController extends Controller
{
    use RejectsDeletionWhenReferenced;

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::WarehouseView->value);

        // 自社への絞り込みはBelongsToCompanyのグローバルスコープが自動で行う。
        $query = Warehouse::query()->with('office');

        if ($code = trim((string) $request->query('code'))) {
            $query->where('code', 'like', "%{$code}%");
        }

        if ($name = trim((string) $request->query('name'))) {
            $query->where('name', 'like', "%{$name}%");
        }

        if ($request->filled('office_id')) {
            $query->where('office_id', $request->query('office_id'));
        }

        $query->activeStatus($request->query('status'));

        $warehouses = $query->orderBy('code')->paginate(20)->withQueryString();

        // 覚えたページが削除などで最後のページを超えたら、最後のページを出す（design.html S8）。
        if ($redirect = ListPage::redirectIfBeyondLast($warehouses, $request)) {
            return $redirect;
        }

        return view('warehouses.index', [
            'warehouses' => $warehouses,
            'offices' => Office::orderBy('code')->get(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize(PermissionCode::WarehouseCreate->value);

        return view('warehouses.form', [
            'warehouse' => new Warehouse(),
            'offices' => Office::selectable()->orderBy('code')->get(),
        ]);
    }

    public function store(StoreWarehouseRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $warehouse = new Warehouse();
        $warehouse->code = $data['code'];
        $warehouse->name = $data['name'];
        $warehouse->company_id = Auth::user()->company_id;
        $warehouse->office_id = $data['office_id'] ?? null;
        $warehouse->is_active = ! $request->boolean('is_inactive');
        $warehouse->save();

        return redirect()->route('warehouses.show', $warehouse)->with('status', '倉庫を登録しました。');
    }

    public function show(Warehouse $warehouse): View
    {
        Gate::authorize(PermissionCode::WarehouseView->value);

        return view('warehouses.show', ['warehouse' => $warehouse->load('office')]);
    }

    public function edit(Warehouse $warehouse): View
    {
        Gate::authorize(PermissionCode::WarehouseUpdate->value);

        return view('warehouses.form', [
            'warehouse' => $warehouse,
            'offices' => Office::selectable($warehouse->office_id)->orderBy('code')->get(),
        ]);
    }

    public function update(UpdateWarehouseRequest $request, Warehouse $warehouse): RedirectResponse
    {
        $data = $request->validated();

        // 残存在庫がある倉庫を無効化すると、その在庫が受注・出荷の対象から外れてしまうため拒否する。
        if ($request->boolean('is_inactive') && $warehouse->hasRemainingStock()) {
            return redirect()->route('warehouses.edit', $warehouse)
                ->with('error', 'この倉庫には残存在庫があるため無効にできません。在庫を移動または出庫してから操作してください。')
                ->withInput();
        }

        $warehouse->code = $data['code'];
        $warehouse->name = $data['name'];
        $warehouse->office_id = $data['office_id'] ?? null;
        $warehouse->is_active = ! $request->boolean('is_inactive');
        $warehouse->save();

        return redirect()->route('warehouses.show', $warehouse)->with('status', '倉庫を更新しました。');
    }

    public function destroy(Warehouse $warehouse): RedirectResponse
    {
        Gate::authorize(PermissionCode::WarehouseDelete->value);

        // 在庫レコードが残っている倉庫は削除できない（参照先が失われるため）。
        $referenced = $this->referencedDeletionMessage('この倉庫', [
            '在庫レコード' => $warehouse->inventories(),
        ], '先に在庫レコードを削除してください。');

        if ($referenced !== null) {
            return redirect()->route('warehouses.show', $warehouse)->with('error', $referenced);
        }

        $warehouse->delete();

        return redirect()->route('warehouses.index')->with('status', '倉庫を削除しました。');
    }

}
