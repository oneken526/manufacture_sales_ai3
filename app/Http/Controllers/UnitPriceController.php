<?php

namespace App\Http\Controllers;

use App\Enums\PermissionCode;
use App\Models\Customer;
use App\Models\Price;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/**
 * 伝票の明細行で商品を選んだときに単価を自動セットするためのエンドポイント。
 *
 * 単価は「対象日時点で有効な価格のうち、得意先を指定した価格を優先し、無ければ全得意先共通の価格、
 * どちらも無ければ商品の標準単価」で決まる（design.html S9 / design_quotation.html「操作と処理」）。
 * この決定ロジックは002が Price::resolveUnitPrice() に実装済みのため再実装しない。
 *
 * 得意先・対象日が画面上で変わるため事前に全組み合わせを埋め込めない。見積・受注・変換で同じ
 * 仕組みを使うので、伝票ごとにコントローラーを作らずマスタの自動採番と同じく1箇所へ集約する。
 *
 * 商品名・単位・税区分も併せて返す。明細へ写すのはサーバー側（保存時）だが、画面には選んだ時点で
 * 表示する必要があるため（design_quotation.html 明細行の「商品を選ぶと表示」）。
 */
class UnitPriceController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        // 価格を引く操作のため、価格の参照権限で判定する。
        Gate::authorize(PermissionCode::PriceView->value);

        $product = Product::find($request->query('product_id'));

        if ($product === null) {
            abort(404);
        }

        // 他社の得意先IDを渡されても会社スコープが効くため取得できない。
        $customer = $request->filled('customer_id')
            ? Customer::find($request->query('customer_id'))
            : null;

        $date = $request->filled('date')
            ? Carbon::parse($request->query('date'))
            : Carbon::today();

        return response()->json([
            // 単価が決まらなかった場合はnullを返す。画面側は0を入れず入力を促す
            // （0円での登録を防ぐため。design_quotation.html）。
            'unit_price' => Price::resolveUnitPrice($product, $customer, $date),
            'product_name' => $product->name,
            'unit' => $product->unit,
            'tax_category_label' => $product->tax_category?->label(),
        ]);
    }
}
