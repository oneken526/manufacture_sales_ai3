<?php

namespace App\Support;

use App\Models\InventoryTransaction;
use Illuminate\Support\Facades\Route;

/**
 * 在庫の履歴の「関連伝票」に出す、伝票の番号と詳細画面のURL（004a design_inventory.html「入出庫履歴の列」）。
 *
 * 伝票のモデルとルート名は InventoryReferenceType が持ち、ここでは区分ごとに1回ずつ番号をまとめて引く
 * （行ごとに問い合わせない）。伝票のモデルの会社による絞り込みが効くため、他社の伝票には届かない。
 * 伝票が見つからない行（開発データのダミーの関連元など）は結果に含めず、画面が「ラベル（ID: n）」で出す。
 * 在庫詳細とロット詳細の履歴の表で使う。
 */
class InventoryReferenceLinks
{
    /**
     * @param  iterable<int, InventoryTransaction>  $transactions
     * @return array<string, array{number: string, url: string}> key() => 番号とURL
     */
    public static function resolve(iterable $transactions): array
    {
        $idsByType = [];

        foreach ($transactions as $transaction) {
            if ($transaction->reference_type !== null && $transaction->reference_id !== null) {
                $idsByType[$transaction->reference_type->value]['type'] = $transaction->reference_type;
                $idsByType[$transaction->reference_type->value]['ids'][] = $transaction->reference_id;
            }
        }

        $links = [];

        foreach ($idsByType as ['type' => $type, 'ids' => $ids]) {
            $model = $type->documentModel();
            $routeName = $type->documentRouteName();

            // 004b で受注・出荷・返品を足した。画面（ルート）がまだ無い区分は番号を引かない（「ラベル（ID: n）」で出す）。
            if ($model === null || $routeName === null || ! Route::has($routeName)) {
                continue;
            }

            $column = $model::documentNumberColumn();

            foreach ($model::query()->whereIn('id', array_unique($ids))->get(['id', $column]) as $document) {
                $links[$type->value.'-'.$document->getKey()] = [
                    'number' => (string) $document->getAttribute($column),
                    'url' => route($routeName, $document),
                ];
            }
        }

        return $links;
    }

    public static function key(InventoryTransaction $transaction): string
    {
        return ($transaction->reference_type?->value ?? 0).'-'.($transaction->reference_id ?? 0);
    }
}
