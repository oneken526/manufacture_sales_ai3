<?php

namespace App\Services;

use App\Models\Price;
use App\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * 価格マスタ一覧に表示する行を組み立てる（002 design.html 価格マスタ「一覧」）。
 *
 * 同じ得意先・商品の価格を全期間並べると、どれが今の単価か分からないため、
 * 一覧には**得意先×商品ごとに基準日の単価を1行だけ**出す（全得意先共通も1つの得意先として扱う）。
 * 過去・将来の価格は詳細画面で同じ得意先・商品の全期間を確認する。
 *
 * 1行の選び方（2026-10-12 ユーザー判断）
 *   1. 基準日に有効な価格があれば、適用開始日が新しい順 → 後から登録した順の先頭
 *      （見積・受注で単価を決める Price::resolveUnitPrice() と同じ並び）
 *   2. 無ければ、これから始まる価格の中で適用開始日がいちばん近いもの（同じ日なら後から登録したもの）
 *   3. 終わった価格しか無い得意先は出さない
 * 基準日は検索の『適用日』、未指定なら今日。『適用日』を指定したときは、その日に有効な価格だけが対象になる。
 *
 * 検索の『得意先』に特定の得意先を指定したときは、その得意先の個別価格に加えて全得意先共通の価格も対象にする
 * （その得意先が買える価格をすべて出し、見積の明細にどの単価が入るかが一覧で分かるようにする。2026-10-12 ユーザー判断）。
 * 他の得意先の個別価格は出さない。「全得意先共通のみ」（shared）は共通の価格だけ。
 *
 * 価格マスタの件数はマスタの規模のため、候補をまとめて読み込んでから1行を選ぶ。
 */
class PriceListBuilder
{
    /**
     * 表示する行がある商品を、商品コード順にページ送りして返す。各商品の prices に表示する行が入る
     * （全得意先共通を先頭、続いて得意先のコード順）。行が無い商品は含めない。
     *
     * @param  string  $customerFilter  得意先のID（その得意先＋全得意先共通）、'shared'（全得意先共通のみ）、または空文字（指定なし）
     * @return LengthAwarePaginator<int, Product>
     */
    public function paginate(string $customerFilter, ?string $productId, ?string $effectiveOn, int $perPage = 20): LengthAwarePaginator
    {
        $baseDate = $effectiveOn ? Carbon::parse($effectiveOn)->toDateString() : Carbon::today()->toDateString();

        $rowsByProduct = $this->candidates($customerFilter, $productId, $effectiveOn ? $baseDate : null, $baseDate)
            ->groupBy(fn (Price $price) => $price->product_id.'-'.($price->customer_id ?? 'shared'))
            ->map(fn (Collection $prices) => $this->pick($prices, $baseDate))
            ->groupBy('product_id')
            ->map(fn (Collection $rows) => $this->sortWithinProduct($rows));

        $products = Product::query()
            ->whereKey($rowsByProduct->keys()->all())
            ->orderBy('code')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();

        foreach ($products as $product) {
            $product->setRelation('prices', $rowsByProduct->get($product->getKey(), collect())->values());
        }

        return $products;
    }

    /**
     * 候補の価格。『適用日』の指定があればその日に有効なもの、無ければ終わっていないもの
     * （適用終了日が無い、または基準日以降）。終わった価格しか無い得意先はここで対象から外れる。
     *
     * @return Collection<int, Price>
     */
    private function candidates(string $customerFilter, ?string $productId, ?string $effectiveOn, string $baseDate): Collection
    {
        return Price::query()
            ->with('customer')
            ->when($customerFilter === 'shared', fn ($query) => $query->whereNull('customer_id'))
            // 得意先の指定は、その得意先の個別価格と全得意先共通の価格の両方（単価決定と同じ範囲）。
            ->when($customerFilter !== '' && $customerFilter !== 'shared', fn ($query) => $query->forCustomer((int) $customerFilter))
            ->when($productId !== null && $productId !== '', fn ($query) => $query->where('product_id', $productId))
            ->when(
                $effectiveOn !== null,
                fn ($query) => $query->effectiveOn($effectiveOn),
                fn ($query) => $query->where(function ($inner) use ($baseDate) {
                    $inner->whereNull('valid_to')->orWhereDate('valid_to', '>=', $baseDate);
                })
            )
            ->get();
    }

    /**
     * 同じ得意先・商品の価格（全期間）のうち、基準日に一覧へ出す1行。終わった価格しか無ければ null。
     *
     * 価格詳細で「どの行が今使われるか」を一覧と同じ決め方で示すために使う（2026-11-07 ユーザー判断）。
     *
     * @param  Collection<int, Price>  $prices
     */
    public function shownRow(Collection $prices, ?string $baseDate = null): ?Price
    {
        $baseDate ??= Carbon::today()->toDateString();
        $notEnded = $prices->filter(fn (Price $price) => $price->valid_to === null || $price->valid_to->toDateString() >= $baseDate);

        return $notEnded->isEmpty() ? null : $this->pick($notEnded, $baseDate);
    }

    /**
     * 同じ得意先・商品の候補から、一覧に出す1行を選ぶ。
     *
     * @param  Collection<int, Price>  $prices
     */
    private function pick(Collection $prices, string $baseDate): Price
    {
        $current = $prices->filter(fn (Price $price) => $price->valid_from->toDateString() <= $baseDate);

        if ($current->isNotEmpty()) {
            // 適用開始日が新しい順 → 後から登録した（IDが大きい）順。
            return $current->sort(fn (Price $a, Price $b) => [$b->valid_from->toDateString(), $b->id] <=> [$a->valid_from->toDateString(), $a->id])->first();
        }

        // これから始まる価格：適用開始日がいちばん近い順 → 後から登録した順。
        return $prices->sort(fn (Price $a, Price $b) => [$a->valid_from->toDateString(), $b->id] <=> [$b->valid_from->toDateString(), $a->id])->first();
    }

    /**
     * 商品の中の並び。全得意先共通を先頭、続いて得意先のコード順。
     *
     * @param  Collection<int, Price>  $rows
     * @return Collection<int, Price>
     */
    private function sortWithinProduct(Collection $rows): Collection
    {
        return $rows->sort(fn (Price $a, Price $b) => [$a->customer_id === null ? 0 : 1, (string) $a->customer?->code, $a->id]
            <=> [$b->customer_id === null ? 0 : 1, (string) $b->customer?->code, $b->id])->values();
    }
}
