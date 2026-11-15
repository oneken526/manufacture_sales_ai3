<?php

namespace App\Models;

use App\Enums\LostReason;
use App\Enums\QuotationStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasDocumentNumber;
use App\Models\Concerns\HasOptimisticLock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * 見積（ヘッダ）。明細はquotation_detailsが持つ。
 *
 * 伝票はh_*履歴テーブルを持たない（000のS6の対象は001・002のマスタ系12テーブル）。
 * 見積の追跡は提示日（presented_date）・提示版数（revision_no）・失注理由（lost_reason）の
 * 列が担う（design.html S4 / D6）。
 *
 * 金額の3列は保存のたびに明細から計算し直した値を入れ、参照時には再計算しない（D1）。
 * 計算はApp\Services\AmountCalculatorが行い、モデルやコントローラーには書かない。
 */
class Quotation extends Model
{
    use BelongsToCompany, HasDocumentNumber, HasOptimisticLock, SoftDeletes;

    /*
     * company_id・quotation_no・status・金額3列・presented_date・revision_no・lost_reason・
     * lost_note・versionは意図的にfillableへ含めない。いずれも画面からの入力ではなく
     * サーバーが決めて書き込む値のため（design_quotation.html「保存時に更新するカラム」）。
     */
    protected $fillable = [
        'customer_id',
        'staff_id',
        'quotation_date',
        'valid_until',
    ];

    protected function casts(): array
    {
        return [
            'quotation_date' => 'date',
            'valid_until' => 'date',
            'presented_date' => 'date',
            'status' => QuotationStatus::class,
            'lost_reason' => LostReason::class,
            // decimalキャストは文字列を返す。floatへ通すと丸め誤差が混入するためそのまま扱う（S3）。
            'subtotal_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'revision_no' => 'integer',
            'version' => 'integer',
        ];
    }

    /**
     * 伝票番号の接頭辞（design.html S2 / D5）。
     */
    public static function documentNumberPrefix(): string
    {
        return 'Q';
    }

    /**
     * 伝票番号を保持するカラム名。
     */
    public static function documentNumberColumn(): string
    {
        return 'quotation_no';
    }

    /**
     * 楽観ロックの1文UPDATEで書き込みを許可するカラム（003 review RQ-2）。
     *
     * 呼び出し経路は2つで、どちらもこの範囲に収まる。
     *   編集保存（QuotationController::update）   … 得意先・担当者・見積日・有効期限・金額3列
     *   ステータス変更（QuotationStatusService） … status・presented_date・revision_no・lost_reason・lost_note
     *                                            （見積→受注変換も同じサービスを経由する）
     * company_id・quotation_no・version は含めない（採番・会社・楽観ロックはサーバーが別に決める）。
     *
     * @return array<int, string>
     */
    protected function updatableWithVersion(): array
    {
        return [
            'customer_id',
            'staff_id',
            'quotation_date',
            'valid_until',
            'subtotal_amount',
            'tax_amount',
            'total_amount',
            'status',
            'presented_date',
            'revision_no',
            'lost_reason',
            'lost_note',
        ];
    }

    /**
     * 編集できるか。作成中のときだけ（提示済・受注確定・失注では編集させない）。
     *
     * 提示済も編集させないのは、得意先に提示した内容（第◯版）と画面の中身を一致させるため。直すときは
     * 作成中へ戻して編集し、再提示して版を上げる（受注確定後の受注を作成中へ戻してから直すのと同じ考え方）。
     * 期限切れの見積を、編集で有効期限だけ延ばして再提示なしに受注へ変換できる抜け道もふさぐ（2026-11-03 ユーザー判断）。
     *
     * 詳細画面のボタンの出し分けとサーバー側の拒否で同じ判定を使うため、条件をここへ置く。
     * 画面とサーバーで条件が食い違うことを防ぐのが目的（design_quotation.html「操作と処理」）。
     */
    public function isEditable(): bool
    {
        return $this->status === QuotationStatus::Draft;
    }

    /**
     * 削除できるか。受注へ変換済み（受注確定）の見積は受注から参照されているため削除できない。
     */
    public function isDeletable(): bool
    {
        return $this->status !== QuotationStatus::Ordered;
    }

    /**
     * 有効期限が切れているか（本日より前）。
     */
    public function isExpired(): bool
    {
        return $this->valid_until !== null && $this->valid_until->lt(Carbon::today());
    }

    /**
     * 受注へ変換できるか。提示済かつ有効期限が本日以降のときのみ（design.html S5）。
     */
    public function isConvertible(): bool
    {
        return $this->status === QuotationStatus::Presented && ! $this->isExpired();
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * 担当者（usersのうちis_staffがtrueの行）。
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    /**
     * 見積明細。表示順（line_no）で並べる。
     *
     * 明細はcompany_id列を持たないため、必ずこのリレーション経由で取得する（横断注意）。
     */
    public function details(): HasMany
    {
        return $this->hasMany(QuotationDetail::class)->orderBy('line_no');
    }
}
