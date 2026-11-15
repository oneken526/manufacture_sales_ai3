<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasDocumentNumber;
use App\Models\Concerns\HasOptimisticLock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 受注（ヘッダ）。明細はorder_detailsが持つ。
 *
 * 伝票はh_*履歴テーブルを持たない。受注の追跡はorder_status_historiesが担い、ステータスを
 * 変える経路をApp\Services\OrderStatusServiceの1つに集約して記録漏れを防ぐ（design.html S4）。
 *
 * 確定済みの受注を編集するには、いったん「作成中へ戻す」を経由させる（D12）。受注確定のまま
 * 内容を書き換えられる設計にしないのは、変更履歴が残らず、与信チェックも通らなくなるため。
 */
class Order extends Model
{
    use BelongsToCompany, HasDocumentNumber, HasOptimisticLock, SoftDeletes;

    /*
     * company_id・order_no・quotation_id・status・金額3列・credit_exceeded_amount・versionは
     * 意図的にfillableへ含めない。いずれも画面からの入力ではなくサーバーが決めて書き込む値のため。
     */
    protected $fillable = [
        'customer_id',
        'staff_id',
        'order_date',
        'delivery_date',
        'delivery_address_id',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'delivery_date' => 'date',
            'status' => OrderStatus::class,
            // decimalキャストは文字列を返す。floatへ通すと丸め誤差が混入するためそのまま扱う（S3）。
            'subtotal_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'credit_exceeded_amount' => 'decimal:2',
            'version' => 'integer',
        ];
    }

    /**
     * 伝票番号の接頭辞（design.html S2 / D5）。
     */
    public static function documentNumberPrefix(): string
    {
        return 'SO';
    }

    /**
     * 伝票番号を保持するカラム名。
     */
    public static function documentNumberColumn(): string
    {
        return 'order_no';
    }

    /**
     * 楽観ロックの1文UPDATEで書き込みを許可するカラム（003 review RQ-2）。
     *
     * 呼び出し経路は2つで、どちらもこの範囲に収まる。
     *   編集保存（OrderController::update）     … 得意先・担当者・受注日・納期・納品先・金額3列
     *   ステータス変更（OrderStatusService）   … status・credit_exceeded_amount（受注確定時の与信超過額）
     * company_id・order_no・quotation_id・version は含めない。004以降で在庫引当・出荷に伴って
     * 更新したい列が増える場合は、ここへ意図して足すこと。
     *
     * @return array<int, string>
     */
    protected function updatableWithVersion(): array
    {
        return [
            'customer_id',
            'staff_id',
            'order_date',
            'delivery_date',
            'delivery_address_id',
            'subtotal_amount',
            'tax_amount',
            'total_amount',
            'status',
            'credit_exceeded_amount',
        ];
    }

    /**
     * 編集できるか。作成中のときだけ（D12）。
     *
     * 受注確定のときは編集ボタンを出さず「内容を変更するには作成中へ戻してください」と案内する。
     * 詳細画面の出し分けとサーバー側の拒否で同じ判定を使うため、条件をここへ置く。
     */
    public function isEditable(): bool
    {
        return $this->status === OrderStatus::Draft;
    }

    /**
     * 削除できるか。作成中のときだけ。確定後は削除ではなくキャンセルを使う（伝票として残すため）。
     */
    public function isDeletable(): bool
    {
        return $this->status === OrderStatus::Draft;
    }

    /**
     * 与信限度額を超えて確定されたか。一覧の警告バッジと「与信超過のみ」の抽出に使う（D8）。
     */
    public function hasCreditExceeded(): bool
    {
        return $this->credit_exceeded_amount !== null;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * 変換元の見積。直接受注はNULL。
     */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * 納品先。customer_delivery_addressesはcompany_idを持たないため、選択肢の取得と検証は
     * 必ず親の得意先を経由する（002の納品先と同じ扱い）。
     */
    public function deliveryAddress(): BelongsTo
    {
        return $this->belongsTo(CustomerDeliveryAddress::class, 'delivery_address_id');
    }

    /**
     * 担当者（usersのうちis_staffがtrueの行）。
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    /**
     * 受注明細。表示順（line_no）で並べる。
     */
    public function details(): HasMany
    {
        return $this->hasMany(OrderDetail::class)->orderBy('line_no');
    }

    /**
     * ステータス変更履歴。画面では変更日時の降順で見せる（追記のみ・更新しない）。
     */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderByDesc('changed_at')->orderByDesc('id');
    }
}
