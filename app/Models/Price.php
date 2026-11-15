<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasHistoryLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * 価格マスタ。商品の標準単価を、得意先別・期間別の条件で上書きする。
 *
 * 同一の得意先×商品で適用期間が重なるレコードの併存を許容する（キャンペーン価格など）。
 * そのため対象日で一意に定まらない場合があり、resolveUnitPrice()の並び順で必ず1件に確定させる。
 *
 * is_active列は持たない。無効化は適用期間（valid_to）で表現する（issues D6）。
 */
class Price extends Model
{
    use BelongsToCompany, HasHistoryLog, SoftDeletes;

    /** 得意先を指定した個別価格の優先順位。 */
    public const PRIORITY_CUSTOMER = 10;

    /** 全得意先共通価格の優先順位。 */
    public const PRIORITY_SHARED = 0;

    /*
     * 5〜9は得意先グループ価格用の予約枠。得意先グループの概念自体が未実装のため002では使わない
     * （別用途で使わないこと。spec S5 / issues D7）。
     */

    // company_id・customer_id・product_id・priorityは意図的にfillableへ含めない。
    protected $fillable = [
        'unit_price',
        'valid_from',
        'valid_to',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'valid_from' => 'date',
            'valid_to' => 'date',
            'priority' => 'integer',
        ];
    }

    /**
     * 得意先の指定有無から優先順位を決める。画面から入力させない。
     */
    public static function priorityFor(?int $customerId): int
    {
        return $customerId === null ? self::PRIORITY_SHARED : self::PRIORITY_CUSTOMER;
    }

    /**
     * 対象日に有効なレコードに絞る。valid_toがNULLなら無期限として扱う。
     */
    public function scopeEffectiveOn(Builder $query, Carbon|string $date): Builder
    {
        $target = Carbon::parse($date)->toDateString();

        return $query->whereDate('valid_from', '<=', $target)
            ->where(function (Builder $inner) use ($target) {
                $inner->whereNull('valid_to')->orWhereDate('valid_to', '>=', $target);
            });
    }

    /**
     * 対象の得意先に適用され得るレコードに絞る。
     * 得意先を指定した個別価格と、全得意先共通価格（customer_idがNULL）の両方が対象になる。
     */
    public function scopeForCustomer(Builder $query, ?int $customerId): Builder
    {
        return $query->where(function (Builder $inner) use ($customerId) {
            $inner->whereNull('customer_id');

            if ($customerId !== null) {
                $inner->orWhere('customer_id', $customerId);
            }
        });
    }

    /**
     * 指定した価格と同じ得意先（全得意先共通なら共通どうし）・同じ商品のレコード（価格のまとまり）に絞る。
     * 詳細・まとめての編集で使う。
     */
    public function scopeSameTargetAs(Builder $query, Price $price): Builder
    {
        return $query->forTarget($price->customer_id, (int) $price->product_id);
    }

    /**
     * 得意先・商品で価格のまとまりに絞る。全得意先共通は「得意先が空」どうしで1つのまとまり。
     * 新規登録で「すでに価格がある得意先・商品」を見つけるのにも使う。
     */
    public function scopeForTarget(Builder $query, ?int $customerId, int $productId): Builder
    {
        return $query->where('product_id', $productId)
            ->when(
                $customerId === null,
                fn (Builder $inner) => $inner->whereNull('customer_id'),
                fn (Builder $inner) => $inner->where('customer_id', $customerId)
            );
    }

    /**
     * 価格のまとまりの適用終了日を、適用開始日から決める（2026-11-07 ユーザー判断。002 design.html 価格マスタ）。
     *
     * 同じ得意先・商品の価格は、期間に隙間も重なりも無い1本の流れにする。適用開始日の新しい順に並べ、
     * いちばん新しい価格は無期限（null）、それ以外は1つ新しい価格の開始日の前日を終了日にする。
     * 終了日は画面から受け取らず、保存のたびにここで決める。同じ開始日の価格はまとまりの中に置かない
     * （置くと終了日が開始日より前になるため、入力チェックで止める）。
     *
     * @param  array<array-key, string>  $validFroms  行のキー => 適用開始日（Y-m-d）
     * @return array<array-key, string|null> 行のキー => 適用終了日（Y-m-d。無期限は null）
     */
    public static function chainValidTo(array $validFroms): array
    {
        $keys = array_keys($validFroms);
        // 開始日の新しい順。
        usort($keys, fn ($a, $b) => strcmp((string) $validFroms[$b], (string) $validFroms[$a]));

        $validTos = [];
        $newerFrom = null;

        foreach ($keys as $key) {
            $validTos[$key] = $newerFrom === null ? null : Carbon::parse($newerFrom)->subDay()->toDateString();
            $newerFrom = $validFroms[$key];
        }

        return $validTos;
    }

    /**
     * 対象日・対象得意先における商品の単価を決定する（spec S5）。
     *
     * 1. 対象日に有効な価格レコードを抽出する
     * 2. 得意先一致（priority=10）と全得意先共通（priority=0）を対象に priority の大きい順に並べる
     * 3. 同じ priority 内で複数該当した場合は、適用開始日が新しい順 → IDが大きい順で1件に確定させる
     * 4. 該当が無ければ商品マスタの標準単価を使う
     *
     * 実際にこの単価を伝票へ反映する処理は003（見積・受注）で実装する。
     * 002の画面自体はこのメソッドを使わないが、003がそのまま呼べる形でここに置いている。
     */
    public static function resolveUnitPrice(Product $product, ?Customer $customer = null, Carbon|string|null $date = null): ?string
    {
        $price = static::query()
            ->where('product_id', $product->getKey())
            ->forCustomer($customer?->getKey())
            ->effectiveOn($date ?? Carbon::today())
            ->orderByDesc('priority')
            ->orderByDesc('valid_from')
            ->orderByDesc('id')
            ->first();

        return $price?->unit_price ?? $product->standard_price;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * NULLなら全得意先共通価格。
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    protected function historyTable(): string
    {
        return 'h_prices';
    }

    protected function historyForeignKey(): array
    {
        return ['price_id' => $this->getKey()];
    }

    protected function historySnapshot(): array
    {
        return [
            'company_id' => $this->company_id,
            'customer_id' => $this->customer_id,
            'product_id' => $this->product_id,
            'unit_price' => $this->unit_price,
            'valid_from' => $this->valid_from?->toDateString(),
            'valid_to' => $this->valid_to?->toDateString(),
            'priority' => $this->priority,
        ];
    }
}
