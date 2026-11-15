<?php

namespace App\Http\Requests\Price;

use App\Enums\PermissionCode;
use App\Models\Price;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 価格のまとめての編集（同じ会社・得意先・商品の価格を表の行で直す。2026-11-07 ユーザー判断。002 design.html 価格マスタ）。
 *
 * prices の各行は id（既存の価格。新しい行は空）・unit_price・valid_from を持つ。
 * 得意先・商品は編集の入口にした価格のまとまりで決まるため、画面から受け取らない。
 * 適用終了日も受け取らない。保存のときに開始日から自動で決める（Price::chainValidTo。2026-11-07 ユーザー判断）。
 *
 * 権限：保存は price.update。行を足すには price.create、既存の行を消すには price.delete も要る
 * （一覧の新規登録・詳細の削除と同じ権限を、まとめての編集でも求める。持っていない利用者には画面でもボタンを出さない）。
 */
class UpdatePriceRequest extends FormRequest
{
    /** @var array<int, int>|null このまとまり（同じ会社・得意先・商品）の価格の ID */
    private ?array $groupIds = null;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::PriceUpdate->value);
    }

    /**
     * 行が1つも送られてこない（すべての行を消して保存した）ときは空の配列として扱う。
     */
    protected function prepareForValidation(): void
    {
        if (! is_array($this->input('prices'))) {
            $this->merge(['prices' => []]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'prices' => ['present', 'array'],
            // このまとまりの価格だけを受け付ける（他の得意先・商品・会社の価格を書き換えさせない）。同じ行の二重送信も止める。
            'prices.*.id' => ['nullable', 'integer', 'distinct', Rule::in($this->groupIds())],
            // 単価は列（DECIMAL(15,2)）に合わせて小数2桁まで。数値でない値に重ねてエラーを出さないよう bail にする。
            'prices.*.unit_price' => ['bail', 'required', 'numeric', 'min:0', 'decimal:0,2', 'max:9999999999999.99'],
            // 同じ開始日の行が2つあると、終了日（1つ新しい行の開始日の前日）が開始日より前になるため止める。
            // 日付の欄は常に Y-m-d で送る。形をそろえて、終了日を決めるときの並び（文字列の比較）がずれないようにする。
            'prices.*.valid_from' => ['required', 'date_format:Y-m-d', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'prices.*.id' => '価格',
            'prices.*.unit_price' => '単価',
            'prices.*.valid_from' => '適用開始日',
        ];
    }

    /**
     * 行の追加・削除の権限を確かめる。権限の無い操作は保存しない。
     */
    public function withValidator(Validator $validator): void
    {
        $validator->setCustomMessages([
            'prices.*.unit_price.decimal' => '単価は小数2桁までで入力してください。',
            'prices.*.valid_from.distinct' => '同じ適用開始日の価格が2つあります。',
        ]);

        $validator->after(function (Validator $validator) {
            $rows = array_filter((array) $this->input('prices'), 'is_array');
            $sentIds = array_map('intval', array_filter(array_column($rows, 'id'), fn ($id) => $id !== null && $id !== ''));
            $hasNewRow = count($sentIds) < count($rows);
            $removesRows = array_diff($this->groupIds(), $sentIds) !== [];

            if ($hasNewRow && ! $this->user()?->can(PermissionCode::PriceCreate->value)) {
                $validator->errors()->add('prices', '価格を追加する権限がありません。');
            }

            if ($removesRows && ! $this->user()?->can(PermissionCode::PriceDelete->value)) {
                $validator->errors()->add('prices', '価格を削除する権限がありません。');
            }
        });
    }

    /**
     * 編集の入口にした価格と同じ会社・得意先・商品の価格の ID（会社による自動の絞り込みが効く）。
     *
     * @return array<int, int>
     */
    public function groupIds(): array
    {
        if ($this->groupIds === null) {
            /** @var Price $price */
            $price = $this->route('price');
            $this->groupIds = Price::query()->sameTargetAs($price)->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        return $this->groupIds;
    }
}
