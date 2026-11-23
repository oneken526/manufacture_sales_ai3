<?php

namespace App\Http\Controllers;

use App\Enums\PermissionCode;
use App\Http\Requests\Stocktake\ChangeStocktakeStatusRequest;
use App\Models\Inventory;
use App\Models\Stocktake;
use App\Services\Inventory\StockLine;
use App\Services\Inventory\StocktakeRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * 棚卸の差の確認・確定（004a design_stocktake.html「差の確認・確定」）。開けるのは実施中のときだけ。
 * ここで初めて帳簿の数と差を出す。
 */
class StocktakeReviewController extends Controller
{
    public function __construct(private readonly StocktakeRecorder $recorder) {}

    public function show(Stocktake $stocktake): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::InventoryUpdate->value);

        if (! $stocktake->isInProgress()) {
            return redirect()->route('stocktakes.show', $stocktake)->with('error', 'この棚卸は実施中ではないため、差の確認はできません。');
        }

        $stocktake->load(['warehouse', 'details.product', 'details.lot']);

        // 確定後の実在庫（数えた数）が引当残数を下回る行に警告を出すため、在庫の行の引当残数を引く（S8）。
        $allocated = Inventory::query()
            ->where('warehouse_id', $stocktake->warehouse_id)
            ->whereIn('product_id', $stocktake->details->pluck('product_id')->unique()->all())
            ->get()
            ->mapWithKeys(fn (Inventory $inventory) => [
                StockLine::keyOf($inventory->warehouse_id, $inventory->product_id, $inventory->lot_id) => (string) $inventory->allocated_quantity,
            ])
            ->all();

        return view('stocktakes.review', ['stocktake' => $stocktake, 'allocated' => $allocated]);
    }

    public function confirm(ChangeStocktakeStatusRequest $request, Stocktake $stocktake): RedirectResponse
    {
        $differences = null;
        $error = $this->recorder->confirm($stocktake, (int) $request->validated('version'), Auth::id(), $differences);

        if ($error === Stocktake::CONFLICT_MESSAGE) {
            return redirect()->route('stocktakes.show', $stocktake)->with('error', $error);
        }

        if ($error !== null) {
            return redirect()->route('stocktakes.review', $stocktake)->with('error', $error);
        }

        return redirect()->route('stocktakes.show', $stocktake)
            ->with('status', sprintf('棚卸を確定しました。差のあった %d 行を在庫に反映しました。', $differences));
    }
}
