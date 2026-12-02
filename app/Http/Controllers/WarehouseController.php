<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RejectsDeletionWhenReferenced;
use App\Enums\PermissionCode;
use App\Enums\WarehouseType;
use App\Http\Requests\Warehouse\StoreWarehouseRequest;
use App\Http\Requests\Warehouse\UpdateWarehouseRequest;
use App\Models\Customer;
use App\Models\Office;
use App\Models\Warehouse;
use App\Support\ListPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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

        if ($request->filled('warehouse_type')) {
            $query->where('warehouse_type', $request->query('warehouse_type'));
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
            'typeLocked' => false,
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
        $warehouse->warehouse_type = WarehouseType::from((int) $data['warehouse_type']);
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
            // 在庫の記録がある倉庫は区分を変えられない（UpdateWarehouseRequest でも確かめる）。
            'typeLocked' => $warehouse->hasInventoryRecords(),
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

        // 移動中の移動（移動元・移動先）がある倉庫・実施中の棚卸がある倉庫も無効にできない（004a design.html S9）。
        if ($request->boolean('is_inactive') && $warehouse->is_active
            && ($warehouse->hasTransfersInTransit() || $warehouse->inProgressStocktake() !== null)) {
            return redirect()->route('warehouses.edit', $warehouse)
                ->with('error', 'この倉庫には移動中の在庫（または実施中の棚卸）があるため無効にできません。')
                ->withInput();
        }

        $warehouse->code = $data['code'];
        $warehouse->name = $data['name'];
        $warehouse->office_id = $data['office_id'] ?? null;
        $warehouse->warehouse_type = WarehouseType::from((int) $data['warehouse_type']);
        $warehouse->is_active = ! $request->boolean('is_inactive');
        $warehouse->save();

        return redirect()->route('warehouses.show', $warehouse)->with('status', '倉庫を更新しました。');
    }

    public function destroy(Warehouse $warehouse): RedirectResponse
    {
        Gate::authorize(PermissionCode::WarehouseDelete->value);

        // 伝票（入庫・在庫調整・移動・棚卸・受注・出荷・返品）から参照されている倉庫は削除できない（004a design.html S9・004b design.html S12）。
        // 在庫の行（数0の行・002 で削除された行も含む）がある倉庫も削除できない。004a で在庫の行は消せなくなった
        // （004a D12）ため、どちらの場合も「無効にする」へ同じ文で案内する。伝票の参照を先に判定する（商品と同じ順）。
        $guidance = '使わなくなった倉庫は削除ではなく「無効にする」を使ってください。';
        $referenced = $this->referencedDeletionMessage('この倉庫', $warehouse->documentReferences(), $guidance)
            ?? $this->referencedDeletionMessage('この倉庫', [
                '在庫レコード' => $warehouse->inventories()->withTrashed(),
            ], $guidance);

        if ($referenced !== null) {
            return redirect()->route('warehouses.show', $warehouse)->with('error', $referenced);
        }

        DB::transaction(function () use ($warehouse) {
            // 得意先の既定の出荷倉庫はマスタどうしの参照のため削除の拒否に数えず、倉庫を削除したら空にする（004b design.html S12）。
            // 倉庫は論理削除で FK の nullOnDelete が働かないため、ここで空にする。変更の履歴（h_customers）を残すため1件ずつ保存する。
            foreach (Customer::query()->where('default_warehouse_id', $warehouse->getKey())->get() as $customer) {
                $customer->default_warehouse_id = null;
                $customer->save();
            }

            $warehouse->delete();
        });

        return redirect()->route('warehouses.index')->with('status', '倉庫を削除しました。');
    }

}
