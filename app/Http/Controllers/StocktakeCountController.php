<?php

namespace App\Http\Controllers;

use App\Enums\PermissionCode;
use App\Http\Requests\Stocktake\UpdateStocktakeCountRequest;
use App\Models\Product;
use App\Models\Stocktake;
use App\Services\Inventory\StocktakeRecorder;
use App\Support\Decimal;
use App\Support\StockDocumentForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * 棚卸の実数の入力（004a design_stocktake.html「実数の入力」）。開けるのは実施中のときだけ。
 *
 * 数える人が帳簿の数につられないよう、画面に帳簿の数を出さない（HTML の hidden にも入れない。design.html D9）。
 * そのため画面へ渡す行の項目に book_quantity を含めない。
 */
class StocktakeCountController extends Controller
{
    public function __construct(private readonly StocktakeRecorder $recorder) {}

    public function edit(Stocktake $stocktake): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::InventoryUpdate->value);

        if (! $stocktake->isInProgress()) {
            return redirect()->route('stocktakes.show', $stocktake)->with('error', 'この棚卸は実施中ではないため、実数を入力できません。');
        }

        $stocktake->load(['warehouse', 'details.product', 'details.lot', 'details.countedBy']);
        $products = Product::query()->orderBy('code')->get();

        return view('stocktakes.count', [
            'stocktake' => $stocktake,
            // 帳簿の数（book_quantity）は渡さない。
            'rows' => $stocktake->details->map(fn ($detail) => [
                'id' => $detail->id,
                'lineNo' => $detail->line_no,
                'productId' => $detail->product_id,
                'product' => trim(($detail->product?->code ?? '').' '.($detail->product?->name ?? '')),
                'lot' => $detail->lot === null ? null : $detail->lot->lot_no.'（期限 '.($detail->lot->expiry_date?->format('Y-m-d') ?? 'なし').'）',
                'unit' => $detail->product?->unit,
                'counted' => $detail->counted_quantity === null ? '' : Decimal::trimTrailingZeros((string) $detail->counted_quantity),
                'countedBy' => $detail->countedBy?->name,
                // 保存済みの実数があるか。「未入力の行だけ」の絞り込みは、入力中の値ではなく開いた時点の保存済みの値で決める
                // （入力中の値で決めると、1文字目を打った時点で行が隠れ、入力欄が無効になって送られないため。2026-11-23）。
                'isCounted' => $detail->counted_quantity !== null,
                'isAdded' => $detail->is_added,
            ])->values()->all(),
            'products' => StockDocumentForm::productOptions($products),
            'lotOptions' => StockDocumentForm::lotOptions($products),
        ]);
    }

    public function update(UpdateStocktakeCountRequest $request, Stocktake $stocktake): RedirectResponse
    {
        $error = $this->recorder->saveCounts($stocktake, $request->validated(), Auth::id());

        if ($error !== null) {
            return redirect()->route('stocktakes.show', $stocktake)->with('error', $error);
        }

        $total = $stocktake->details()->count();
        $counted = $stocktake->details()->whereNotNull('counted_quantity')->count();

        return redirect()->route('stocktakes.count', $stocktake)
            ->with('status', sprintf('保存しました（入力済 %d / 全 %d 行）。', $counted, $total));
    }
}
