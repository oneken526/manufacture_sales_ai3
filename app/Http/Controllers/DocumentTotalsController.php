<?php

namespace App\Http\Controllers;

use App\Enums\PermissionCode;
use App\Models\Customer;
use App\Services\CreditChecker;
use App\Services\DocumentTotalsEstimator;
use App\Support\Decimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;

/**
 * 見積・受注の入力フォームで、入力中の明細の金額を試算して返す（保存はしない）。
 *
 * 保存のときと同じ計算で税抜合計・税率ごとの内訳・消費税額・税込合計を求め、詳細画面と同じ金額欄の部品
 * （x-document-totals）で描画した HTML を返す。見た目の定義と計算をそれぞれ1か所に保つため
 * （2026-10-15 ユーザー判断。design.html S3）。受注の与信の「残り／超過」も税込合計で計算して返す。
 */
class DocumentTotalsController extends Controller
{
    public function __construct(
        private readonly DocumentTotalsEstimator $estimator,
        private readonly CreditChecker $creditChecker,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        // 見積・受注の入力フォームから使うため、どちらかの作成・更新の権限があればよい（design.html S10）。
        if (! Gate::any([
            PermissionCode::QuotationCreate->value,
            PermissionCode::QuotationUpdate->value,
            PermissionCode::OrderCreate->value,
            PermissionCode::OrderUpdate->value,
        ])) {
            abort(403);
        }

        // 会社による自動の絞り込みが効くため、他社の得意先IDを渡されても見つからない（計算しない）。
        $customerId = (string) $request->input('customer_id');
        $customer = ctype_digit($customerId) ? Customer::find((int) $customerId) : null;
        $details = $request->input('details');

        $amounts = $customer === null ? null : $this->estimator->estimate($customer, is_array($details) ? $details : []);

        return response()->json([
            'html' => $amounts === null ? null : Blade::render(
                '<x-document-totals :subtotal="$subtotal" :tax="$tax" :total="$total" :breakdown="$breakdown" :note="$note" />',
                $amounts + ['note' => '保存したときと同じ計算で表示しています（まだ保存されていません）。']
            ),
            'total' => $amounts['total'] ?? null,
            // 行金額（入力の行の位置 => 円へ丸めた値）。画面の行の金額を保存と同じ値で出すため（2026-11-01）。
            // 位置が欠番になり得るため、常に JSON のオブジェクトで返す。
            'lines' => (object) ($amounts['lines'] ?? []),
            'credit' => $request->input('context') === 'order' && $customer !== null
                ? $this->credit($customer, $amounts['total'] ?? '0')
                : null,
        ]);
    }

    /**
     * 受注の与信の「残り／超過」。限度額から現在の使用額と今回の税込合計を引いた額で、確定時に記録する
     * 超過額（CreditChecker::exceededAmount）と同じ計算になる。限度額が未設定（0）の得意先は null。
     *
     * @return array{exceeded: bool, text: string}|null
     */
    private function credit(Customer $customer, string $total): ?array
    {
        $limit = $this->creditChecker->limitOf($customer);

        if ($limit === null) {
            return null;
        }

        $remaining = bcsub(bcsub($limit, $this->creditChecker->usedAmount($customer), 2), $total, 2);
        $exceeded = bccomp($remaining, '0', 2) < 0;

        return [
            'exceeded' => $exceeded,
            'text' => ($exceeded ? '超過 ' : '残り ').Decimal::formatAmount(ltrim($remaining, '-')).' 円',
        ];
    }
}
