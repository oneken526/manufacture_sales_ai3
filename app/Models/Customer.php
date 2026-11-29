<?php

namespace App\Models;

use App\Enums\RoundingMethod;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasActiveFlag;
use App\Models\Concerns\HasHistoryLog;
use App\Models\Concerns\HasMasterCode;
use App\Models\Concerns\ReferencedByDocuments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 得意先マスタ。すべての伝票（見積・受注・出荷・請求）が「誰に対する取引か」を表すために参照する。
 *
 * 得意先名・住所を変更しても既存の伝票の内容には影響させない（伝票側で発生時点の値を
 * スナップショットとして保持する。000のS3・S6）。
 */
class Customer extends Model
{
    use BelongsToCompany, HasActiveFlag, HasHistoryLog, HasMasterCode, ReferencedByDocuments, SoftDeletes;

    // company_id・closing_day・rounding_method・各フラグは意図的にfillableへ含めない。
    // 既定の出荷倉庫（default_warehouse_id。004b）も、選択肢を検証してからコントローラーが明示代入する。
    protected $fillable = [
        'code',
        'name',
        'address',
        'credit_limit',
        'payment_terms',
    ];

    protected function casts(): array
    {
        return [
            'credit_limit' => 'decimal:2',
            'closing_day' => 'integer',
            'rounding_method' => RoundingMethod::class,
            'is_group_company' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public static function masterCodePrefix(): string
    {
        return 'C';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * 既定の出荷倉庫（004b design.html S3）。受注の出荷倉庫の初期値。無効・削除した倉庫も表示できるよう withTrashed。
     */
    public function defaultWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'default_warehouse_id')->withTrashed();
    }

    /**
     * 受注の出荷倉庫の初期値に使う既定の出荷倉庫のID（004b design.html S3）。
     *
     * 得意先に保存したあとで倉庫を無効にした・削除した場合は、新しい受注の初期値に入れない（null）。
     * 受注の入力（画面の初期値）と見積→受注の変換が同じ判定を使う。
     */
    public function defaultShippingWarehouseId(): ?int
    {
        if ($this->default_warehouse_id === null) {
            return null;
        }

        $usable = Warehouse::query()->shippable()->where('is_active', true)->whereKey($this->default_warehouse_id)->exists();

        return $usable ? (int) $this->default_warehouse_id : null;
    }

    /**
     * 納品先。1得意先に対して複数持てる（本社で請求し各店舗へ納品するケース等）。
     *
     * customer_delivery_addressesはcompany_id列を持たないため、納品先は必ずこの関連を経由して
     * 取得すること。直接CustomerDeliveryAddressから引くと他社のデータに届いてしまう。
     */
    public function deliveryAddresses(): HasMany
    {
        return $this->hasMany(CustomerDeliveryAddress::class);
    }

    /**
     * この得意先向けに登録した個別価格。
     *
     * `customer_id` がNULLの全得意先共通価格はこの関連に含まれない（得意先を削除しても
     * 共通価格は残すため、これが正しい）。
     */
    /**
     * この得意先の見積（003で追加）。
     */
    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class);
    }

    /**
     * この得意先の受注（003で追加）。
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * この得意先を参照している伝票（design.html S9①）。削除の拒否とコード変更の制限で使う。
     * 削除済みの伝票も記録として残り参照し続けるため、withTrashed()で数える。
     *
     * @return array<string, \Illuminate\Contracts\Database\Query\Builder>
     */
    public function documentReferences(): array
    {
        return [
            '見積' => $this->quotations()->withTrashed(),
            '受注' => $this->orders()->withTrashed(),
        ];
    }

    public function prices(): HasMany
    {
        return $this->hasMany(Price::class);
    }

    protected function historyTable(): string
    {
        return 'h_customers';
    }

    protected function historyForeignKey(): array
    {
        return ['customer_id' => $this->getKey()];
    }

    protected function historySnapshot(): array
    {
        return [
            'company_id' => $this->company_id,
            'code' => $this->code,
            'name' => $this->name,
            'address' => $this->address,
            'credit_limit' => $this->credit_limit,
            'closing_day' => $this->closing_day,
            'payment_terms' => $this->payment_terms,
            'rounding_method' => $this->rounding_method?->value,
            'default_warehouse_id' => $this->default_warehouse_id,
            'is_group_company' => $this->is_group_company,
            'is_active' => $this->is_active,
        ];
    }
}
