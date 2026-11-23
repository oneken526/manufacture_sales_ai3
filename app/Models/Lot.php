<?php

namespace App\Models;

use App\Enums\LotExpiryStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasHistoryLog;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * ロット（004a design.html S5 / D3）。ロット管理する商品の在庫は「商品×倉庫×ロット」で持つ。
 *
 * ロットができるのは入庫と、棚卸で帳簿に無いロットを数えたときだけ。在庫の行・伝票の明細から
 * 参照され続けるため削除しない（SoftDeletes を使わない）。ロット番号・商品は変えられず、
 * 賞味期限・製造日だけを訂正できる。作成と訂正は HasHistoryLog で h_lots に残る。
 *
 * 期限の状態（期限切れ・期限間近）の判定はこのモデルの1か所だけに置き、在庫一覧・ロット一覧・
 * 004b の引当が同じものを使う（S5「期限の状態」）。
 */
class Lot extends Model
{
    use BelongsToCompany, HasHistoryLog;

    /**
     * 商品の「期限間近とする日数」が空のときに使う日数（S5）。
     */
    public const DEFAULT_EXPIRY_WARNING_DAYS = 30;

    // すべて呼び出し側で1項目ずつ明示代入する（company_id・product_id・lot_no は画面から受け取らない）。
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'expiry_date' => 'date',
            'manufactured_date' => 'date',
            'first_received_date' => 'date',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * 商品。ロットのある商品は削除できない（在庫の行が参照する）が、無効にはできるため withTrashed で引く。
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * このロットの在庫の行（倉庫ごと）。
     */
    public function inventories(): HasMany
    {
        return $this->hasMany(Inventory::class);
    }

    /**
     * 変更の履歴（h_lots）。h_lots の company_id は変更時点の写しで、履歴のモデルは会社のスコープを持たないため、必ずこの関連を経由して取得する。
     */
    public function histories(): HasMany
    {
        return $this->hasMany(LotHistory::class);
    }

    /**
     * 表示用の名前（番号と、期限があれば「期限 2027-03-31」）。選択肢・メッセージで使う。
     */
    public function displayLabel(): string
    {
        return $this->expiry_date === null
            ? $this->lot_no
            : sprintf('%s（期限 %s）', $this->lot_no, $this->expiry_date->format('Y-m-d'));
    }

    /**
     * 期限の状態（S5「期限の状態」）。列には持たず、呼ぶたびに今日で判定する。
     *
     * 期限切れ：賞味期限 < 今日
     * 期限間近：今日 ≦ 賞味期限 ≦ 今日 ＋ 間近の日数（商品の expiry_warning_days。空なら30日）
     * 期限内：上のどちらでもない、または賞味期限が空
     *
     * 商品の関連を読むため、一覧で使うときは product を先に読み込んでおく（with('lot.product')）。
     */
    public function expiryStatus(?CarbonInterface $today = null): LotExpiryStatus
    {
        if ($this->expiry_date === null) {
            return LotExpiryStatus::Valid;
        }

        [$todayDate, $nearLimit] = self::expiryBoundaries($this->product?->expiry_warning_days, $today);
        $expiry = $this->expiry_date->format('Y-m-d');

        if ($expiry < $todayDate) {
            return LotExpiryStatus::Expired;
        }

        return $expiry <= $nearLimit ? LotExpiryStatus::NearExpiry : LotExpiryStatus::Valid;
    }

    /**
     * 期限の状態で絞り込む（一覧の検索条件「期限」。expiryStatus() と同じ判定をクエリで表す）。
     *
     * 間近の日数は商品ごとに違うため、商品の expiry_warning_days を相関サブクエリで読む。
     * 判定の境界（今日・今日＋日数）は expiryStatus() と同じ expiryBoundaries() から取る。
     * 期限切れ・期限間近は賞味期限のあるロットだけが当たる（賞味期限が空のロットは選んだときは出さない）。
     *
     * @param  array<int, LotExpiryStatus>  $statuses
     */
    public function scopeExpiryStatus(Builder $query, array $statuses, ?CarbonInterface $today = null): Builder
    {
        $statuses = array_values(array_unique(array_map(fn (LotExpiryStatus $status) => $status->value, $statuses)));

        if ($statuses === []) {
            return $query;
        }

        [$todayDate] = self::expiryBoundaries(null, $today);
        $table = $query->getModel()->getTable();

        return $query->where(function (Builder $inner) use ($statuses, $todayDate, $table) {
            foreach ($statuses as $status) {
                match (LotExpiryStatus::from($status)) {
                    LotExpiryStatus::Expired => $inner->orWhere("{$table}.expiry_date", '<', $todayDate),
                    LotExpiryStatus::NearExpiry => $inner->orWhere(function (Builder $near) use ($todayDate, $table) {
                        $near->where("{$table}.expiry_date", '>=', $todayDate)
                            ->whereExists(function (QueryBuilder $product) use ($todayDate, $table) {
                                $product->selectRaw('1')
                                    ->from('products')
                                    ->whereColumn('products.id', "{$table}.product_id")
                                    ->whereRaw($table.'.expiry_date < '.self::nearLimitExclusiveSql(), [$todayDate]);
                            });
                    }),
                    LotExpiryStatus::Valid => $inner->orWhere(function (Builder $valid) use ($todayDate, $table) {
                        $valid->whereNull("{$table}.expiry_date")
                            ->orWhereExists(function (QueryBuilder $product) use ($todayDate, $table) {
                                $product->selectRaw('1')
                                    ->from('products')
                                    ->whereColumn('products.id', "{$table}.product_id")
                                    ->whereRaw($table.'.expiry_date >= '.self::nearLimitExclusiveSql(), [$todayDate]);
                            });
                    }),
                };
            }
        });
    }

    /**
     * 判定の境界：[今日, 今日＋間近の日数] を Y-m-d の文字列で返す。表示とクエリの両方がここから取る。
     *
     * @return array{0: string, 1: string}
     */
    public static function expiryBoundaries(?int $warningDays, ?CarbonInterface $today = null): array
    {
        $base = CarbonImmutable::instance($today ?? now())->startOfDay();
        $days = $warningDays ?? self::DEFAULT_EXPIRY_WARNING_DAYS;

        return [$base->format('Y-m-d'), $base->addDays($days)->format('Y-m-d')];
    }

    /**
     * 期限間近の上限の翌日（今日 ＋ 商品の間近の日数 ＋ 1日）を表す SQL。今日の日付を ? で受け取る。
     *
     * 「賞味期限 ≦ 今日＋日数」を「賞味期限 ＜ 今日＋日数＋1日」で表す。SQLite（Feature テスト）は date キャストの
     * 値を「Y-m-d 00:00:00」で保存するため、≦ で比べると境界の日が外れる。＜ 翌日なら MariaDB の DATE 型と同じ結果になる。
     * 日付に日数を足す書き方が MariaDB（開発・本番）と SQLite で違うため、ここに閉じる。
     */
    private static function nearLimitExclusiveSql(): string
    {
        $days = 'COALESCE(products.expiry_warning_days, '.self::DEFAULT_EXPIRY_WARNING_DAYS.') + 1';

        return DB::connection()->getDriverName() === 'sqlite'
            ? "date(?, '+' || ({$days}) || ' days')"
            : "DATE_ADD(?, INTERVAL ({$days}) DAY)";
    }

    protected function historyTable(): string
    {
        return 'h_lots';
    }

    protected function historyForeignKey(): array
    {
        return ['lot_id' => $this->getKey()];
    }

    protected function historySnapshot(): array
    {
        return [
            'company_id' => $this->company_id,
            'product_id' => $this->product_id,
            'lot_no' => $this->lot_no,
            'expiry_date' => $this->expiry_date?->format('Y-m-d'),
            'manufactured_date' => $this->manufactured_date?->format('Y-m-d'),
            'first_received_date' => $this->first_received_date?->format('Y-m-d'),
        ];
    }
}
