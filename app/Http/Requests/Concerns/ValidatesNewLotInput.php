<?php

namespace App\Http\Requests\Concerns;

use App\Models\Lot;
use App\Models\Product;
use App\Services\Inventory\LotResolver;
use Illuminate\Contracts\Validation\Validator;

/**
 * ロット番号・賞味期限・製造日を入力して新しいロットを作れる行の検証（004a design.html S5）。
 * 入庫の明細と、棚卸で足した行（既存のロットを選ばなかった行）で同じ規則のため、ここに置く。
 *
 * - 登録済みのロット番号：入力した賞味期限・製造日が登録済みの値と違えば入力エラー（空欄なら登録済みの値を使う）
 * - 新しいロット（番号が空・未登録の番号）：期限の必須の商品は賞味期限が必要。製造日は賞味期限より後にできない
 *
 * 書式（ロット番号の文字・長さ、日付）は各 FormRequest の rules() で先に確かめる（LotResolver の定数を使う）。
 *
 * @mixin \Illuminate\Foundation\Http\FormRequest
 */
trait ValidatesNewLotInput
{
    /**
     * 1行分を確かめ、ロット番号が登録済みならそのロットを返す（重複の確認などに使う）。登録済みでなければ null。
     *
     * $prefix はエラーのキーの頭（details.3 / added.0 など）。
     *
     * @param  array<string, mixed>  $row
     */
    protected function validateNewLotRow(Validator $validator, string $prefix, array $row, Product $product): ?Lot
    {
        if ($validator->errors()->hasAny(["{$prefix}.lot_no", "{$prefix}.expiry_date", "{$prefix}.manufactured_date"])) {
            return null;
        }

        $lotNo = $row['lot_no'] ?? null;
        $expiry = $row['expiry_date'] ?? null;
        $manufactured = $row['manufactured_date'] ?? null;
        $existing = is_string($lotNo) && $lotNo !== '' ? LotResolver::existingLot($product->getKey(), $lotNo) : null;

        if ($existing !== null) {
            if ($expiry !== null && $existing->expiry_date?->format('Y-m-d') !== date('Y-m-d', strtotime($expiry))) {
                $validator->errors()->add("{$prefix}.expiry_date", sprintf(
                    'ロット %s は賞味期限 %s で登録済みです。',
                    $existing->lot_no,
                    $existing->expiry_date?->format('Y-m-d') ?? '（なし）'
                ));
            }

            if ($manufactured !== null && $existing->manufactured_date?->format('Y-m-d') !== date('Y-m-d', strtotime($manufactured))) {
                $validator->errors()->add("{$prefix}.manufactured_date", sprintf(
                    'ロット %s は製造日 %s で登録済みです。',
                    $existing->lot_no,
                    $existing->manufactured_date?->format('Y-m-d') ?? '（なし）'
                ));
            }

            return $existing;
        }

        if ($product->expiry_required && $expiry === null) {
            $validator->errors()->add("{$prefix}.expiry_date", 'この商品は賞味期限の入力が必要です。');
        }

        if ($expiry !== null && $manufactured !== null && strtotime($manufactured) > strtotime($expiry)) {
            $validator->errors()->add("{$prefix}.manufactured_date", '製造日は賞味期限より後にできません。');
        }

        return null;
    }

    /**
     * 行の入力（lot_no・expiry_date・manufactured_date）を整える：ロット番号の前後の空白を取り、空欄は null にする。
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected static function normalizeNewLotInput(array $row): array
    {
        if (array_key_exists('lot_no', $row) && is_string($row['lot_no'])) {
            $row['lot_no'] = trim($row['lot_no']);
        }

        foreach (['lot_no', 'expiry_date', 'manufactured_date'] as $key) {
            if (($row[$key] ?? null) === '') {
                $row[$key] = null;
            }
        }

        return $row;
    }
}
