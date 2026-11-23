<?php

namespace App\Http\Controllers;

use App\Enums\PermissionCode;
use App\Exceptions\StockOperationException;
use App\Http\Requests\InventoryTransfer\ArriveInventoryTransferRequest;
use App\Models\InventoryTransfer;
use App\Services\Inventory\InventoryTransferRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * 移動の着荷確定（004a design_transfer.html「移動の着荷確定」）。開けるのは移動中のときだけ。
 */
class InventoryTransferArrivalController extends Controller
{
    public function __construct(private readonly InventoryTransferRecorder $recorder) {}

    public function edit(InventoryTransfer $inventoryTransfer): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::InventoryUpdate->value);

        if (! $inventoryTransfer->isInTransit()) {
            return redirect()->route('inventory-transfers.show', $inventoryTransfer)
                ->with('error', 'この移動は着荷確定できる状態ではありません。');
        }

        return view('inventory-transfers.arrival', [
            'transfer' => $inventoryTransfer->load(['fromWarehouse', 'toWarehouse', 'details.product', 'details.lot']),
        ]);
    }

    public function update(ArriveInventoryTransferRequest $request, InventoryTransfer $inventoryTransfer): RedirectResponse
    {
        try {
            $result = $this->recorder->arrive($inventoryTransfer, $request->validated(), Auth::id());
        } catch (StockOperationException $exception) {
            // 業務エラー（移動先が棚卸中・在庫調整の採番の重複）。全体を巻き戻したので、入力値を保って戻す。
            return redirect()->route('inventory-transfers.arrival', $inventoryTransfer)
                ->withInput()
                ->with('error', $exception->getMessage().' 何も更新していません。');
        }

        if ($result['error'] !== null) {
            // 競合（他の人が同じ移動を着荷確定・取り消しした）。入力値は復元しない（003 と同じ）。
            return redirect()->route('inventory-transfers.show', $inventoryTransfer)->with('error', $result['error']);
        }

        $message = '着荷を確定しました。';

        if ($result['adjustments'] !== []) {
            $message .= '差は在庫調整 '.implode('、', array_map(fn ($adjustment) => $adjustment->adjustment_no, $result['adjustments'])).' に記録しました。';
        }

        return redirect()->route('inventory-transfers.show', $inventoryTransfer)->with('status', $message);
    }
}
