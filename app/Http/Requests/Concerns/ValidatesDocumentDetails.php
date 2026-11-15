<?php

namespace App\Http\Requests\Concerns;

use App\Enums\DetailType;
use App\Enums\TaxCategory;
use App\Models\Customer;
use App\Models\Product;
use App\Services\AmountCalculator;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

/**
 * 伝票明細（見積明細・受注明細）の入力検証（design.html S3「明細の区分」・「値引き」）。
 *
 * 見積の新規・編集と受注の新規・編集の4つのFormRequestが同じ規則を必要とするため、
 * ここへ集約する（CLAUDE.mdの重複防止方針。4箇所へ写すと区分ごとの分岐が散る）。
 *
 * 区分（商品／値引き／備考）によって必須項目と値の範囲が変わる。存在と型・選択肢の範囲は
 * rules() 側で、区分ごとの数値の範囲と伝票全体の整合は after() 側で検証する
 * （条件付きの数値範囲はルール文字列で表せないため）。
 *
 * @mixin \Illuminate\Foundation\Http\FormRequest
 */
trait ValidatesDocumentDetails
{
    /**
     * 明細の検証ルール。
     *
     * $allowedDetailIds はこの伝票に属する既存明細のID。新規作成時は空配列を渡し、
     * IDが送られてきたら弾く（他の伝票の明細を書き換えさせないため）。
     *
     * @param  array<int, int>  $allowedDetailIds
     * @return array<string, mixed>
     */
    protected function detailRules(array $allowedDetailIds = []): array
    {
        $product = DetailType::Product->value;
        $discount = DetailType::Discount->value;

        return [
            'details' => ['required', 'array', 'min:1'],
            'details.*.id' => ['nullable', 'integer', Rule::in($allowedDetailIds)],
            'details.*.detail_type' => ['required', 'integer', Rule::in(DetailType::values())],
            // 商品行のみ必須。選択肢は画面のセレクトボックスと同じ範囲に揃える（002のレビューRQ-2）。
            'details.*.product_id' => [
                'nullable',
                'integer',
                "required_if:details.*.detail_type,{$product}",
                Rule::in($this->selectableProductIds()),
            ],
            // 商品行は商品マスタから写すため送信しない。値引き行・備考行は任意（空のまま保存する。2026-11-01 ユーザー判断）。
            'details.*.product_name' => ['nullable', 'string', 'max:200'],
            // 税区分は入力しない。商品行は商品マスタから写し、値引き行は税率ごとに按分する（2026-11-01 ユーザー判断。D2）。
            // 数量・単価は列（DECIMAL(15,2)）に合わせて小数2桁まで。3桁目以降を送ると、計算は送った値で行い
            // DB は丸めて保存するため、金額と保存値がずれる（2026-11-01 ユーザー判断。画面の吹き出しで止めない代わり）。
            // 数値でない値に小数の桁のエラーを重ねないよう bail にする。
            'details.*.quantity' => [
                'bail',
                'nullable',
                'numeric',
                'decimal:0,2',
                "required_if:details.*.detail_type,{$product}",
            ],
            'details.*.unit_price' => [
                'bail',
                'nullable',
                'numeric',
                'decimal:0,2',
                "required_if:details.*.detail_type,{$product}",
                "required_if:details.*.detail_type,{$discount}",
            ],
            // 行値引きは1円単位の整数だけ受け付ける。DB は小数2桁のまま、入力だけ制限する（2026-10-15 ユーザー判断）。
            // 符号はマイナス（0以下）で持つ。範囲は validateProductRow() が見る（2026-11-01 ユーザー判断）。
            'details.*.discount_amount' => ['nullable', 'integer'],
        ];
    }

    /**
     * 明細の各項目の日本語の表示名（003 review RQ-7）。
     *
     * 各FormRequestの attributes() へ取り込む。見積・受注の新規・編集の4つが同じ明細規則を使うため、
     * 表示名も明細規則と同じこのトレイトで1箇所に持つ。ワイルドカードのキーで全行に効く。
     * 明細のエラーは画面で行ごとに表示するため（DocumentForm::rowErrors()）、行番号は名前に含めない。
     *
     * @return array<string, string>
     */
    protected function detailAttributes(): array
    {
        return [
            'details.*.id' => '明細',
            'details.*.detail_type' => '区分',
            'details.*.product_id' => '商品',
            'details.*.product_name' => '品名',
            'details.*.quantity' => '数量',
            'details.*.unit_price' => '単価',
            'details.*.discount_amount' => '行値引き',
        ];
    }

    /**
     * 区分の値（1・2・3）をエラー文で区分名（商品・値引き・備考）として表示させる（003 review RQ-7）。
     *
     * required_if の :value には条件にした項目の実際の値が入るため、そのままでは「区分が2の場合」と出る。
     * 値の表示名は項目名ごとに登録する仕組みでワイルドカードが効かないため、送られてきた行の数だけ
     * details.{行}.detail_type を登録する。FormRequest が検証の前に呼ぶフック。
     */
    public function withValidator(Validator $validator): void
    {
        // 小数の桁のエラー文。既定の文（「小数点以下0-2桁で指定してください。」）は分かりにくいため差し替える。
        $validator->setCustomMessages([
            'details.*.quantity.decimal' => '数量は小数2桁までで入力してください。',
            'details.*.unit_price.decimal' => '単価は小数2桁までで入力してください。',
        ]);

        $details = $this->input('details');

        if (! is_array($details)) {
            return;
        }

        $names = [];

        foreach (array_keys($details) as $index) {
            $names["details.{$index}.detail_type"] = DetailType::options();
        }

        $validator->addCustomValues($names);
    }

    /**
     * 区分ごとの数値の範囲と、伝票全体の整合を検証する。
     *
     * rules() を通った後に呼ぶ（型が数値であることが前提のため）。既にエラーが付いている行は
     * 二重にエラーを出さないよう、また数値でない値をBCMathへ渡さないよう、行単位の検証を飛ばす。
     *
     * 商品行の件数は区分だけで数える（003 review RQ-9）。数量・単価などに項目エラーがあっても
     * 商品行は入力されているため、「商品の明細行が1行以上必要です。」を重ねて出さない。
     * 項目エラーのある行が残っている間は伝票全体の合計を計算できないため、合計の確認は行わない
     * （項目エラーを直して送り直したときに確認される）。
     */
    protected function validateDetailBusinessRules(Validator $validator): void
    {
        $details = $this->input('details');

        if (! is_array($details)) {
            return;
        }

        $productRows = 0;
        $hasRowErrors = false;
        $soldByWeight = $this->soldByWeightByProductId($details);

        foreach ($details as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            // 区分そのものにエラーがある行は、どの区分の行か決められないため数えない。
            if ($validator->errors()->has("details.{$index}.detail_type")) {
                $hasRowErrors = true;

                continue;
            }

            $type = DetailType::tryFrom((int) ($row['detail_type'] ?? 0));

            if ($type === null) {
                continue;
            }

            if ($type === DetailType::Product) {
                $productRows++;
            }

            if ($validator->errors()->hasAny([
                "details.{$index}.quantity",
                "details.{$index}.unit_price",
                "details.{$index}.discount_amount",
            ])) {
                $hasRowErrors = true;

                continue;
            }

            if ($type === DetailType::Product) {
                // 商品が見つからない行（商品の項目エラーが出ている）は、量り売りとみなして整数の判定をしない。
                $productId = (int) ($row['product_id'] ?? 0);
                $this->validateProductRow($validator, $index, $row, $soldByWeight[$productId] ?? true);

                continue;
            }

            if ($type === DetailType::Discount) {
                $this->validateDiscountRow($validator, $index, $row);
            }
        }

        if ($productRows === 0) {
            // 値引き行・備考行だけの伝票は保存できない（design.html S3）。
            $validator->errors()->add('details', '商品の明細行が1行以上必要です。');

            return;
        }

        if ($hasRowErrors) {
            // 数値でない値が残っていると合計を計算できない（BCMathが例外になり500になる）。
            return;
        }

        $this->validateDocumentTotal($validator, $details);
    }

    /**
     * 商品行の商品が量り売りかどうか（商品IDごと）。行ごとに読まないよう、商品行の商品をまとめて1回で読み込む。
     *
     * 削除済みの商品も対象にする（既存の明細が参照している商品を編集で残せるようにするため。保存処理と同じ）。
     *
     * @param  array<array-key, mixed>  $details
     * @return array<int, bool>
     */
    private function soldByWeightByProductId(array $details): array
    {
        $ids = [];

        foreach ($details as $row) {
            if (is_array($row)
                && (int) ($row['detail_type'] ?? 0) === DetailType::Product->value
                && ctype_digit((string) ($row['product_id'] ?? ''))) {
                $ids[] = (int) $row['product_id'];
            }
        }

        if ($ids === []) {
            return [];
        }

        return Product::withTrashed()
            ->whereIn('id', array_unique($ids))
            ->pluck('is_sold_by_weight', 'id')
            ->map(fn (mixed $value): bool => (bool) $value)
            ->all();
    }

    /**
     * 商品行の数値の範囲。行値引きは「数量 × 単価」以下でなければならない（行金額を負にしない）。
     *
     * 量り売りでない商品は、数量を整数に限る（2026-11-01 ユーザー判断。design.html S3）。
     * 量り売りの商品は今までどおり小数2桁まで入れられる。
     */
    private function validateProductRow(Validator $validator, int|string $index, array $row, bool $isSoldByWeight): void
    {
        $quantity = (string) ($row['quantity'] ?? '0');
        $unitPrice = (string) ($row['unit_price'] ?? '0');
        $discount = (string) ($row['discount_amount'] ?? '0');

        if (bccomp($quantity, '0', 4) <= 0) {
            $validator->errors()->add("details.{$index}.quantity", '数量は0より大きい値を入力してください。');
        } elseif (! $isSoldByWeight && bccomp($quantity, bcadd($quantity, '0', 0), 4) !== 0) {
            // 小数部を切り捨てた値と比べて、小数があるかを BCMath で判定する（float を通さない）。
            $validator->errors()->add("details.{$index}.quantity", '量り売りでない商品の数量は整数で入力してください。');
        }

        if (bccomp($unitPrice, '0', 4) < 0) {
            $validator->errors()->add("details.{$index}.unit_price", '商品行の単価は0以上で入力してください。値引きは区分を「値引き」にした行で入力してください。');
        }

        // 行値引きは値引き行の単価と同じくマイナスで入力する（2026-11-01 ユーザー判断）。空と0は値引きなし。
        if ($discount === '' || bccomp($discount, '0', 4) === 0) {
            return;
        }

        if (bccomp($discount, '0', 4) > 0) {
            $validator->errors()->add("details.{$index}.discount_amount", '行値引きはマイナスの金額で入力してください。');

            return;
        }

        // 「数量 × 単価 ＋ 行値引き」がマイナスになる（−行値引き ＞ 数量 × 単価）なら止める。
        $gross = bcmul($quantity, $unitPrice, 4);

        if (bccomp(bcadd($gross, $discount, 4), '0', 4) < 0) {
            $validator->errors()->add(
                "details.{$index}.discount_amount",
                '行値引きは「数量 × 単価」を超えない額で入力してください（行の金額がマイナスになります）。'
            );
        }
    }

    /**
     * 値引き行の数値の範囲。単価はマイナスのみ。行値引きとの併用は認めない。
     */
    private function validateDiscountRow(Validator $validator, int|string $index, array $row): void
    {
        $unitPrice = (string) ($row['unit_price'] ?? '0');

        if ($unitPrice === '' || bccomp($unitPrice, '0', 4) >= 0) {
            $validator->errors()->add("details.{$index}.unit_price", '値引き行の単価はマイナスの金額で入力してください。');
        }

        $discount = (string) ($row['discount_amount'] ?? '0');

        if ($discount !== '' && bccomp($discount, '0', 4) !== 0) {
            $validator->errors()->add("details.{$index}.discount_amount", '値引き行には行値引きを入力できません。');
        }
    }

    /**
     * 伝票の税抜合計がマイナスになる伝票は保存できない（design.html S3）。
     *
     * 値引き行の合計が商品行の合計を超えていないかの確認。行金額の丸め方が得意先の端数処理方式に
     * よるため、サーバー側の計算と同じ方法（AmountCalculator）で判定する。
     *
     * @param  array<array-key, mixed>  $details
     */
    private function validateDocumentTotal(Validator $validator, array $details): void
    {
        $customer = Customer::find($this->input('customer_id'));

        if ($customer === null || $validator->errors()->has('details')) {
            // 得意先が決まらない場合は他のエラーが出ているため、ここでは何も言わない。
            return;
        }

        $lines = [];

        foreach ($details as $row) {
            if (! is_array($row)) {
                continue;
            }

            $type = DetailType::tryFrom((int) ($row['detail_type'] ?? 0));

            // 備考行は金額計算の対象外のため渡さない（計算クラスは区分を見ない。design.html S3）。
            if ($type === null || ! $type->isTaxable()) {
                continue;
            }

            $lines[] = [
                'quantity' => $type === DetailType::Discount ? '1' : (string) ($row['quantity'] ?? '0'),
                'unit_price' => (string) ($row['unit_price'] ?? '0'),
                // キー自体が無い場合も0として扱う（003 review RQ-8。?? が無いと未定義キーの例外で500になる）。
                'discount_amount' => $type === DetailType::Discount ? '0' : (string) (($row['discount_amount'] ?? '') ?: '0'),
                // 税率は金額の正負の判定に影響しないため、商品行は税区分の既定値で代表させる。
                // 値引き行は保存と同じく税区分・税率を持たせない（按分する値引きとして計算させる）。
                'tax_category' => $type === DetailType::Discount ? null : TaxCategory::Standard->value,
                'tax_rate' => $type === DetailType::Discount ? null : '0',
            ];
        }

        if ($lines === []) {
            return;
        }

        $amounts = app(AmountCalculator::class)->calculate($lines, $customer->rounding_method);

        if (bccomp($amounts['subtotal'], '0', 2) < 0) {
            $validator->errors()->add(
                'details',
                '値引きの合計が商品の合計を超えています。伝票の税抜合計がマイナスになる内容は保存できません。'
            );
        }
    }

    /**
     * 明細の商品セレクトに出している範囲。画面の選択肢とサーバー側の検証を同じ範囲に揃える。
     *
     * 編集時に無効化された現在値も残すため、既存明細が参照している商品のIDを加える。
     *
     * @return array<int, int>
     */
    protected function selectableProductIds(): array
    {
        // 画面の商品セレクト（見積・受注のコントローラー）と同じスコープで範囲を決める。
        return Product::selectableIncluding($this->currentDetailProductIds())->pluck('id')->all();
    }

    /**
     * 既存明細が参照している商品のID。新規作成時は空配列。
     *
     * @return array<int, int>
     */
    abstract protected function currentDetailProductIds(): array;
}
