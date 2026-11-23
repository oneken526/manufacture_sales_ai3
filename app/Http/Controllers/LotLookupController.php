<?php

namespace App\Http\Controllers;

use App\Enums\PermissionCode;
use App\Services\Inventory\LotResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * 入庫の明細で入力したロット番号が、その商品に登録済みかを調べる取得口（004a design_receipt.html「画面項目（明細行）」）。
 *
 * 画面に「登録済みのロットに足します（期限 …）」と出すためだけの参考で、決めるのは保存のときのサーバー。
 * ロットの会社による絞り込みが効くため、他社のロットは見つからない。
 */
class LotLookupController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        Gate::authorize(PermissionCode::InventoryUpdate->value);

        $productId = (int) $request->query('product_id');
        $lotNo = trim((string) $request->query('lot_no'));

        $lot = $productId > 0 && $lotNo !== '' ? LotResolver::existingLot($productId, $lotNo) : null;

        return response()->json([
            'found' => $lot !== null,
            'expiry_date' => $lot?->expiry_date?->format('Y-m-d'),
            'manufactured_date' => $lot?->manufactured_date?->format('Y-m-d'),
        ]);
    }
}
