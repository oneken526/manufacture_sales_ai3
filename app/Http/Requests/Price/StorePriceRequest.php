<?php

namespace App\Http\Requests\Price;

use App\Enums\PermissionCode;
use App\Models\Customer;
use App\Models\Price;
use App\Models\Product;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 価格の新規登録（1件ずつ。2026-11-07 ユーザー判断で改訂）。
 *
 * 適用終了日は受け取らず、無期限で登録する（同じ得意先・商品の価格は1本の流れで、終了日は自動。Price::chainValidTo）。
 * すでに価格がある得意先・商品は、新規登録では止める。価格を足すときは、その価格の編集画面で行を追加する。
 */
class StorePriceRequest extends FormRequest
{
    /** 価格を足すときの案内（新規登録の画面で、既存の価格の編集画面へのリンクと一緒に出す）。 */
    public const EXISTS_MESSAGE = 'この得意先・商品の価格はすでにあります。価格を足すときは、価格の編集画面で行を追加してください。';

    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::PriceCreate->value);
    }

    /**
     * 空欄で送られた得意先は null（全得意先共通価格）として扱う。
     */
    protected function prepareForValidation(): void
    {
        if ($this->input('customer_id') === '') {
            $this->merge(['customer_id' => null]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // 画面のセレクトボックスと同じ条件（自社かつ有効）で検証する。
            // グローバルスコープで自社に限定され、selectable()で無効なレコードが除かれる。
            'customer_id' => ['nullable', Rule::in(Customer::selectable()->pluck('id')->all())],
            'product_id' => ['required', Rule::in(Product::selectable()->pluck('id')->all())],
            // 単価は列（DECIMAL(15,2)）に合わせて小数2桁まで（まとめての編集と同じ）。数値でない値に重ねてエラーを出さないよう bail にする。
            'unit_price' => ['bail', 'required', 'numeric', 'min:0', 'decimal:0,2', 'max:9999999999999.99'],
            // 日付の欄は常に Y-m-d で送る（まとめての編集と同じ形にそろえる）。
            'valid_from' => ['required', 'date_format:Y-m-d'],
        ];
    }

    /**
     * すでに価格（削除済みを除く）がある得意先・商品は止める。全得意先共通は「得意先が空」どうしで判定する。
     */
    public function withValidator(Validator $validator): void
    {
        $validator->setCustomMessages([
            'unit_price.decimal' => '単価は小数2桁までで入力してください。',
        ]);

        $validator->after(function (Validator $validator) {
            if ($validator->errors()->hasAny(['customer_id', 'product_id'])) {
                return;
            }

            $customerId = $this->input('customer_id') === null ? null : (int) $this->input('customer_id');

            if (Price::query()->forTarget($customerId, (int) $this->input('product_id'))->exists()) {
                $validator->errors()->add('product_id', self::EXISTS_MESSAGE);
            }
        });
    }
}
