<?php

namespace Database\Seeders\CheckPattern;

use App\Enums\RoundingMethod;
use App\Enums\TaxCategory;
use App\Services\AmountCalculator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * 003 見積・受注管理の動作確認用パターンデータ（開発DB専用）。
 *
 * パターン定義書: docs/spec/003_quotation_order/changes/001_20261004/001_8_pattern_003_quotation_order.md
 * テストケース:   docs/spec/003_quotation_order/changes/001_20261004/001_7_dusk_testcase_003_quotation_order.md
 *
 * 投入:   php artisan db:seed --class="Database\Seeders\CheckPattern\QuotationOrderPatternSeeder"
 * 後始末: php artisan db:seed --class="Database\Seeders\CheckPattern\QuotationOrderPatternCleanupSeeder"
 *
 * 検証用データは名称に「ZZ検証」、コードに「ZZ」の接頭辞、ユーザーのメールに「zz-verify-qo」を付ける。
 * 見積・受注の番号は「ZZQ」「ZZSO」で始め、正規の採番（Q / SO＋年月＋連番）と衝突させない。
 * 番号の続きはテストケースの番号にそろえる（例: ZZQA14-3 は A-14 の3件目）。
 *
 * 004b（2026-11-25）：受注確定に区分1の全行の出荷倉庫が必須になったため、検証用の出荷倉庫 ZZWS01（ZZ検証出荷倉庫）を作り、
 * 共通マスタの得意先 ZZC001〜ZZC007 の既定の出荷倉庫にした。DB へ直接入れる受注も、ヘッダと区分1の行にその得意先の既定の
 * 出荷倉庫を入れる（Dusk の QuotationOrderVerificationData と同じ考え方。コードは Dusk の後始末の ZZW3… とぶつからない形にした）。
 * 後始末には、受注にぶら下がる 004b の返品・出荷・引当の行・打ち切りの記録も足した。
 *
 * 冪等: 投入の前に、上の印が付いたデータだけを物理削除してから作り直す。既存の実データには触れない。
 * 伝票の金額3列は本物の金額計算クラスで計算する（画面から登録した場合と同じ値にするため）。
 */
class QuotationOrderPatternSeeder extends Seeder
{
    public const MARK = 'ZZ検証';

    public const MARK_EMAIL = 'zz-verify-qo';

    public const CODE_PREFIX = 'ZZ';

    /** A-24 で使う一時トリガーの名前（後始末で必ず削除する）。 */
    public const TRIGGER = 'zz_verify_block_conversion';

    private const COMPANY_ID = 1;

    /** @var array<string, int> */
    private array $ids = [];

    private ?int $adminId = null;

    public function run(): void
    {
        $this->guardEnvironment();
        $this->dropTrigger();

        DB::transaction(function (): void {
            $this->purgeRecords();

            $this->adminId = DB::table('users')->where('email', 'admin@example.com')->value('id');

            $this->seedMasters();
            $this->seedQuotationOrderPatterns();
            $this->seedSearchPatterns();
            $this->seedListMasters();
            $this->seedDeletionPatterns();
        });

        $this->command?->info('003 見積・受注管理の検証用データを投入しました（印: '.self::MARK.'）。');
    }

    // ─────────────────────────────── 共通マスタ ───────────────────────────────

    private function seedMasters(): void
    {
        $this->ids['staff'] = $this->user('staff', self::MARK.'担当', true);

        // 004b：受注確定に必要な出荷倉庫。共通マスタの得意先の既定の出荷倉庫にする（受注の入力で得意先を選ぶと入る）。
        $this->ids['warehouse'] = DB::table('warehouses')->insertGetId([
            'company_id' => self::COMPANY_ID,
            'office_id' => null,
            'code' => 'ZZWS01',
            'name' => self::MARK.'出荷倉庫',
            'warehouse_type' => 1,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $shipping = ['default_warehouse_id' => $this->ids['warehouse']];

        $this->ids['c1'] = $this->customer('ZZC001', self::MARK.'得意先_四捨五入', RoundingMethod::Round, null, $shipping);
        $this->ids['c2'] = $this->customer('ZZC002', self::MARK.'得意先_切り捨て', RoundingMethod::Floor, null, $shipping);
        $this->ids['c3'] = $this->customer('ZZC003', self::MARK.'得意先_切り上げ', RoundingMethod::Ceil, null, $shipping);
        $this->ids['c4'] = $this->customer('ZZC004', self::MARK.'得意先_与信A', RoundingMethod::Round, '1000.00', $shipping);
        $this->ids['c5'] = $this->customer('ZZC005', self::MARK.'得意先_与信B', RoundingMethod::Round, '1000.00', $shipping);
        $this->ids['c6'] = $this->customer('ZZC006', self::MARK.'得意先_参照なし', RoundingMethod::Round, null, $shipping);
        $this->ids['c7'] = $this->customer('ZZC007', self::MARK.'得意先_参照あり', RoundingMethod::Round, null, $shipping);

        $this->ids['addrA'] = $this->deliveryAddress($this->ids['c1'], self::MARK.'納品先A', true);
        $this->ids['addrB'] = $this->deliveryAddress($this->ids['c1'], self::MARK.'納品先B', false);
        $this->ids['addr4'] = $this->deliveryAddress($this->ids['c4'], self::MARK.'納品先_与信A', true);
        $this->ids['addr5'] = $this->deliveryAddress($this->ids['c5'], self::MARK.'納品先_与信B', true);

        $this->ids['pA'] = $this->product('ZZP001', self::MARK.'商品A', TaxCategory::Standard, '個', '333.33');
        $this->ids['pB'] = $this->product('ZZP002', self::MARK.'商品B', TaxCategory::Reduced, '袋', '1230.00');
        $this->ids['pC'] = $this->product('ZZP003', self::MARK.'商品C', TaxCategory::Standard, '個', '100.00');
        $this->ids['pD'] = $this->product('ZZP004', self::MARK.'商品_参照なし', TaxCategory::Standard, '個', '500.00');
        $this->ids['pE'] = $this->product('ZZP005', self::MARK.'商品_参照あり', TaxCategory::Standard, '個', '200.00');
    }

    // ─────────────────────────────── 見積・受注の状態パターン ───────────────────────────────

    private function seedQuotationOrderPatterns(): void
    {
        $today = now()->startOfDay();
        $expiredDate = $today->copy()->subDays(40)->toDateString();
        $yesterday = $today->copy()->subDay()->toDateString();
        $c1 = $this->ids['c1'];

        $cx1 = [$this->line('pC', '1')];

        // A-3 失注の登録と取り消し（提示済）
        $this->quotation('ZZQA03-1', $c1, 2, $cx1, ['presented_date' => $today->toDateString(), 'revision_no' => 1]);

        // A-4 与信超過の変換（提示済・税込1,100円・与信限度額1,000円の得意先）
        $this->quotation('ZZQA04-1', $this->ids['c4'], 2, [$this->line('pC', '10')], ['presented_date' => $today->toDateString(), 'revision_no' => 1]);

        // A-8 区分の切り替え（作成中・商品A×2と商品C×1）
        $this->quotation('ZZQA08-1', $c1, 1, [$this->line('pA', '2'), $this->line('pC', '1')]);

        // A-9 2回目の提示（過去に一度提示して作成中へ戻した状態。提示版数1・提示日は30日前）
        $this->quotation('ZZQA09-1', $c1, 1, $cx1, ['presented_date' => $today->copy()->subDays(30)->toDateString(), 'revision_no' => 1]);

        // A-10 受注の遷移と履歴（作成中・履歴1行）
        $this->order('ZZSOA10-1', $c1, [1], [$this->line('pC', '5')]);

        // A-11 許されない遷移（作成中の受注・キャンセルの受注・受注確定の見積）
        $this->order('ZZSOA11-1', $c1, [1], $cx1);
        $this->order('ZZSOA11-2', $c1, [1, 6], $cx1);
        $this->quotation('ZZQA11-1', $c1, 3, $cx1, ['presented_date' => $today->toDateString(), 'revision_no' => 1]);

        // A-13 2つの画面での同時編集（作成中）
        $this->quotation('ZZQA13-1', $c1, 1, $cx1);

        // A-14 見積のステータスごとのボタン（作成中・提示済・提示済（期限切れ）・受注確定・失注）
        $this->quotation('ZZQA14-1', $c1, 1, $cx1);
        $this->quotation('ZZQA14-2', $c1, 2, $cx1, ['presented_date' => $today->toDateString(), 'revision_no' => 1]);
        $this->quotation('ZZQA14-3', $c1, 2, $cx1, ['quotation_date' => $expiredDate, 'valid_until' => $yesterday, 'presented_date' => $expiredDate, 'revision_no' => 1]);
        $this->quotation('ZZQA14-4', $c1, 3, $cx1, ['presented_date' => $today->toDateString(), 'revision_no' => 1]);
        $this->quotation('ZZQA14-5', $c1, 4, $cx1, ['presented_date' => $today->toDateString(), 'revision_no' => 1, 'lost_reason' => 1]);

        // A-15 受注のステータスごとのボタン（作成中・受注確定・キャンセル）
        $this->order('ZZSOA15-1', $c1, [1], $cx1);
        $this->order('ZZSOA15-2', $c1, [1, 2], $cx1);
        $this->order('ZZSOA15-3', $c1, [1, 2, 6], $cx1);

        // A-16 明細の追加・削除（作成中・商品A・商品B・商品C の3行）
        $this->quotation('ZZQA16-1', $c1, 1, [$this->line('pA', '1'), $this->line('pB', '1'), $this->line('pC', '1')]);

        // A-17 複製（失注・提示版数2・失注理由「価格」・商品A 単価333.33）
        $this->quotation('ZZQA17-1', $c1, 4, [$this->line('pA', '3')], [
            'presented_date' => $today->copy()->subDays(5)->toDateString(),
            'revision_no' => 2,
            'lost_reason' => 1,
        ]);

        // A-18 削除（作成中の見積・受注確定の見積・作成中の受注・受注確定の受注）
        $this->quotation('ZZQA18-1', $c1, 1, $cx1);
        $this->quotation('ZZQA18-2', $c1, 3, $cx1, ['presented_date' => $today->toDateString(), 'revision_no' => 1]);
        $this->order('ZZSOA18-1', $c1, [1], $cx1);
        $this->order('ZZSOA18-2', $c1, [1, 2], $cx1);

        // A-21 ページ送り（見積日がすべて同じ21件）
        for ($n = 1; $n <= 21; $n++) {
            $this->quotation(sprintf('ZZQP-%02d', $n), $c1, 1, $cx1, ['quotation_date' => '2098-11-01', 'valid_until' => '2098-12-01']);
        }

        // A-22 変換できない見積（作成中・失注・期限切れ・提示済（期限内））
        $this->quotation('ZZQA22-1', $c1, 1, $cx1);
        $this->quotation('ZZQA22-2', $c1, 4, $cx1, ['presented_date' => $today->toDateString(), 'revision_no' => 1, 'lost_reason' => 3]);
        $this->quotation('ZZQA22-3', $c1, 2, $cx1, ['quotation_date' => $expiredDate, 'valid_until' => $yesterday, 'presented_date' => $expiredDate, 'revision_no' => 1]);
        $this->quotation('ZZQA22-4', $c1, 2, $cx1, ['presented_date' => $today->toDateString(), 'revision_no' => 1]);

        // A-23 変換途中の競合 / A-24 変換途中のDBエラー（どちらも提示済・期限内）
        $this->quotation('ZZQA23-1', $c1, 2, $cx1, ['presented_date' => $today->toDateString(), 'revision_no' => 1]);
        $this->quotation('ZZQA24-1', $c1, 2, $cx1, ['presented_date' => $today->toDateString(), 'revision_no' => 1]);

        // A-25 伝票が参照する得意先・商品の削除拒否（見積1件・受注1件・見積明細1件ちょうど）
        $this->quotation('ZZQA25-1', $this->ids['c7'], 1, [$this->line('pE', '1')]);
        $this->order('ZZSOA25-1', $this->ids['c7'], [1], $cx1);
    }

    /**
     * A-19・A-20 の検索用。番号の接頭辞（ZZQS / ZZSOS）で他のパターンと分けて絞り込めるようにする。
     */
    private function seedSearchPatterns(): void
    {
        $farValid = now()->addDays(30)->toDateString();
        $cx1 = [$this->line('pC', '1')];
        $c1 = $this->ids['c1'];
        $c2 = $this->ids['c2'];

        // A-19 甲・乙・丙・丁
        $this->quotation('ZZQS-1', $c1, 1, $cx1, ['quotation_date' => '2026-09-01', 'valid_until' => $farValid]);
        $this->quotation('ZZQS-2', $c2, 2, $cx1, ['quotation_date' => '2026-09-15', 'valid_until' => '2026-09-30', 'presented_date' => '2026-09-15', 'revision_no' => 1]);
        $this->quotation('ZZQS-3', $c1, 4, $cx1, ['quotation_date' => '2026-09-20', 'valid_until' => $farValid, 'presented_date' => '2026-09-20', 'revision_no' => 1, 'lost_reason' => 2]);
        $this->quotation('ZZQS-4', $c1, 3, $cx1, ['quotation_date' => '2026-09-25', 'valid_until' => '2026-09-30', 'presented_date' => '2026-09-25', 'revision_no' => 1]);

        // A-20 甲・乙・丙
        $this->order('ZZSOS-1', $c1, [1, 2], $cx1, ['order_date' => '2026-09-01', 'delivery_date' => '2026-09-10']);
        $this->order('ZZSOS-2', $c2, [1, 2], $cx1, ['order_date' => '2026-09-05', 'delivery_date' => '2026-09-30', 'credit_exceeded_amount' => '200.00']);
        $this->order('ZZSOS-3', $c1, [1, 2, 6], $cx1, ['order_date' => '2026-09-08', 'delivery_date' => '2026-09-20']);
    }

    // ─────────────────────────────── B-1〜B-9 一覧の検索用 ───────────────────────────────

    /**
     * 9画面それぞれに22件（01〜21＝有効、22＝無効）を用意する。名称の条件（「ZZ検証一覧◯◯」）で絞ると
     * 状態「有効のみ」で21件になり、2ページ目（21〜21件）を確かめられる。
     */
    private function seedListMasters(): void
    {
        $officeIds = [];
        $productIds = [];
        $password = Hash::make('password');

        for ($n = 1; $n <= 22; $n++) {
            $nn = sprintf('%02d', $n);
            $active = $n <= 21;

            // B-1 会社（01＝グループ会社、22＝無効）
            DB::table('companies')->insert([
                'code' => 'ZZCO'.$nn,
                'name' => self::MARK.'一覧会社'.$nn,
                'is_group_company' => $n === 1,
                'is_active' => $active,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // B-2 拠点
            $officeIds[$n] = DB::table('offices')->insertGetId([
                'company_id' => self::COMPANY_ID,
                'code' => 'ZZO'.$nn,
                'name' => self::MARK.'一覧拠点'.$nn,
                'is_active' => $active,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // B-4 得意先（01＝グループ会社、22＝無効）
            $this->customer('ZZK'.$nn, self::MARK.'一覧得意先'.$nn, RoundingMethod::Round, null, [
                'is_group_company' => $n === 1,
                'is_active' => $active,
            ]);

            // B-5 商品（01〜03＝カテゴリ「ZZ検証カテゴリ」、04〜06＝軽減税率、22＝無効）。B-6 の価格も付ける
            $productIds[$n] = $this->product(
                'ZZG'.$nn,
                self::MARK.'一覧商品'.$nn,
                ($n >= 4 && $n <= 6) ? TaxCategory::Reduced : TaxCategory::Standard,
                '個',
                $active ? (string) (1000 + $n).'.00' : null,
                [
                    'category' => $n <= 3 ? self::MARK.'カテゴリ' : null,
                    'is_active' => $active,
                ]
            );

            // B-8 ユーザー（22＝退職）
            DB::table('users')->insert([
                'company_id' => self::COMPANY_ID,
                'name' => self::MARK.'一覧ユーザー'.$nn,
                'email' => self::MARK_EMAIL.'-list'.$nn.'@example.com',
                'password' => $password,
                'is_active' => $active,
                'is_staff' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // B-9 ロール（自社。21件だけ）
            if ($active) {
                DB::table('roles')->insert([
                    'company_id' => self::COMPANY_ID,
                    'name' => self::MARK.'一覧ロール'.$nn,
                    'description' => '003 動作確認用',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        // B-3 倉庫（01〜05＝所属拠点「ZZ検証一覧拠点01」、22＝無効）
        $warehouseIds = [];

        for ($n = 1; $n <= 22; $n++) {
            $nn = sprintf('%02d', $n);
            $warehouseIds[$n] = DB::table('warehouses')->insertGetId([
                'company_id' => self::COMPANY_ID,
                'office_id' => $n <= 5 ? $officeIds[1] : null,
                'code' => 'ZZW'.$nn,
                'name' => self::MARK.'一覧倉庫'.$nn,
                'is_active' => $n <= 21,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // B-6 価格: 得意先「ZZ検証一覧得意先01」の個別価格（商品01）と、過去の期間だけ有効な価格（商品02）
        $this->price($productIds[1], '900.00', DB::table('customers')->where('company_id', self::COMPANY_ID)->where('code', 'ZZK01')->value('id'));
        $this->price($productIds[2], '1500.00', null, '2025-01-01', '2025-12-31');

        // B-7 在庫: 商品01〜21 × 倉庫「ZZ検証一覧倉庫01」。奇数＝有効在庫あり（実在庫10）、偶数＝有効在庫なし（0）
        for ($n = 1; $n <= 21; $n++) {
            DB::table('inventories')->insert([
                'company_id' => self::COMPANY_ID,
                'product_id' => $productIds[$n],
                'warehouse_id' => $warehouseIds[1],
                'actual_quantity' => $n % 2 === 1 ? 10 : 0,
                'allocated_quantity' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    // ─────────────────────────────── B-10 削除拒否 ───────────────────────────────

    private function seedDeletionPatterns(): void
    {
        // 会社: 拠点1件だけを持つ（ユーザー0件・倉庫0件）
        $companyId = DB::table('companies')->insertGetId([
            'code' => 'ZZCX99',
            'name' => self::MARK.'削除会社',
            'is_group_company' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('offices')->insert([
            'company_id' => $companyId,
            'code' => 'ZZOX99',
            'name' => self::MARK.'削除会社の拠点',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 拠点: ユーザー1件・倉庫1件が所属する
        $officeId = DB::table('offices')->insertGetId([
            'company_id' => self::COMPANY_ID,
            'code' => 'ZZOY99',
            'name' => self::MARK.'削除拠点',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('users')->insert([
            'company_id' => self::COMPANY_ID,
            'office_id' => $officeId,
            'name' => self::MARK.'削除拠点の所属ユーザー',
            'email' => self::MARK_EMAIL.'-office@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
            'is_staff' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 倉庫・商品: 在庫レコード1件でつながる
        $warehouseId = DB::table('warehouses')->insertGetId([
            'company_id' => self::COMPANY_ID,
            'office_id' => $officeId,
            'code' => 'ZZWY99',
            'name' => self::MARK.'削除倉庫',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $productId = $this->product('ZZPY99', self::MARK.'削除商品', TaxCategory::Standard, '個');
        DB::table('inventories')->insert([
            'company_id' => self::COMPANY_ID,
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'actual_quantity' => 5,
            'allocated_quantity' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // ─────────────────────────────── 作成の部品 ───────────────────────────────

    private function user(string $suffix, string $name, bool $isStaff): int
    {
        return DB::table('users')->insertGetId([
            'company_id' => self::COMPANY_ID,
            'name' => $name,
            'email' => self::MARK_EMAIL.'-'.$suffix.'@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
            'is_staff' => $isStaff,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function customer(string $code, string $name, RoundingMethod $rounding, ?string $creditLimit = null, array $extra = []): int
    {
        return DB::table('customers')->insertGetId(array_merge([
            'company_id' => self::COMPANY_ID,
            'code' => $code,
            'name' => $name,
            'rounding_method' => $rounding->value,
            'credit_limit' => $creditLimit,
            'is_group_company' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $extra));
    }

    private function deliveryAddress(int $customerId, string $name, bool $isDefault): int
    {
        return DB::table('customer_delivery_addresses')->insertGetId([
            'customer_id' => $customerId,
            'name' => $name,
            'address' => '東京都テスト区1-1-1',
            'is_default' => $isDefault,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * 商品を作る。$price を渡すと全得意先共通の価格も作る（明細で商品を選んだときに単価が入るようにするため）。
     *
     * @param  array<string, mixed>  $extra
     */
    private function product(string $code, string $name, TaxCategory $tax, string $unit, ?string $price = null, array $extra = []): int
    {
        $productId = DB::table('products')->insertGetId(array_merge([
            'company_id' => self::COMPANY_ID,
            'code' => $code,
            'name' => $name,
            'unit' => $unit,
            'tax_category' => $tax->value,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $extra));

        if ($price !== null) {
            $this->price($productId, $price);
        }

        return $productId;
    }

    private function price(int $productId, string $unitPrice, ?int $customerId = null, string $validFrom = '2026-01-01', ?string $validTo = null): int
    {
        return DB::table('prices')->insertGetId([
            'company_id' => self::COMPANY_ID,
            'customer_id' => $customerId,
            'product_id' => $productId,
            'unit_price' => $unitPrice,
            'valid_from' => $validFrom,
            'valid_to' => $validTo,
            'priority' => $customerId === null ? 0 : 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * 商品行1行分の値。品名・単位・税区分・税率は商品マスタの値を写す（画面から登録した場合と同じ）。
     *
     * @return array<string, mixed>
     */
    private function line(string $productKey, string $quantity): array
    {
        $product = DB::table('products')->where('id', $this->ids[$productKey])->first();
        $tax = TaxCategory::from((int) $product->tax_category);
        $unitPrice = (string) DB::table('prices')->where('product_id', $product->id)->whereNull('customer_id')->value('unit_price');

        return [
            'detail_type' => 1,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit' => $product->unit,
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'discount_amount' => '0',
            'tax_category' => $tax->value,
            'tax_rate' => $tax->rateAsString(),
        ];
    }

    /**
     * 見積をDBへ直接用意する。
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @param  array<string, mixed>  $attributes
     */
    private function quotation(string $number, int $customerId, int $status, array $lines, array $attributes = []): int
    {
        [$amounts, $lines] = $this->calculate($customerId, $lines);

        $id = DB::table('quotations')->insertGetId(array_merge([
            'company_id' => self::COMPANY_ID,
            'quotation_no' => $number,
            'customer_id' => $customerId,
            'staff_id' => $this->ids['staff'],
            'quotation_date' => now()->toDateString(),
            'valid_until' => now()->addDays(30)->toDateString(),
            'status' => $status,
            'subtotal_amount' => $amounts['subtotal'],
            'tax_amount' => $amounts['tax'],
            'total_amount' => $amounts['total'],
            'revision_no' => 0,
            'version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));

        $this->insertLines('quotation_details', 'quotation_id', $id, $lines);

        return $id;
    }

    /**
     * 受注をDBへ直接用意する。$statuses は履歴として積む遷移先の並び（例: [1, 2] なら 空→作成中→受注確定）。
     *
     * @param  array<int, int>  $statuses
     * @param  array<int, array<string, mixed>>  $lines
     * @param  array<string, mixed>  $attributes
     */
    private function order(string $number, int $customerId, array $statuses, array $lines, array $attributes = []): int
    {
        [$amounts, $lines] = $this->calculate($customerId, $lines);

        // 004b：ヘッダと区分1の行に、得意先の既定の出荷倉庫を入れる（区分2・3 の行は空のまま）。
        $warehouseId = DB::table('customers')->where('id', $customerId)->value('default_warehouse_id');
        $lines = array_map(
            fn (array $line) => $line + ['warehouse_id' => (int) $line['detail_type'] === 1 ? $warehouseId : null],
            $lines
        );

        $id = DB::table('orders')->insertGetId(array_merge([
            'company_id' => self::COMPANY_ID,
            'order_no' => $number,
            'customer_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'staff_id' => $this->ids['staff'],
            'order_date' => now()->toDateString(),
            'delivery_date' => now()->addDays(14)->toDateString(),
            'status' => end($statuses),
            'subtotal_amount' => $amounts['subtotal'],
            'tax_amount' => $amounts['tax'],
            'total_amount' => $amounts['total'],
            'version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));

        $this->insertLines('order_details', 'order_id', $id, $lines);

        $from = null;

        foreach (array_values($statuses) as $offset => $to) {
            DB::table('order_status_histories')->insert([
                'order_id' => $id,
                'from_status' => $from,
                'to_status' => $to,
                'changed_by' => $this->adminId,
                // 履歴の並び順（変更日時の降順）が積んだ順と一致するよう、古い順に1分ずつずらす。
                'changed_at' => now()->subMinutes(count($statuses) - $offset),
            ]);
            $from = $to;
        }

        return $id;
    }

    /**
     * 得意先の端数処理方式で金額3列と行金額を計算する（本物の金額計算クラスを使う）。
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return array{0: array<string, mixed>, 1: array<int, array<string, mixed>>}
     */
    private function calculate(int $customerId, array $lines): array
    {
        $rounding = RoundingMethod::from((int) DB::table('customers')->where('id', $customerId)->value('rounding_method'));
        $amounts = app(AmountCalculator::class)->calculate($lines, $rounding);

        foreach ($lines as $key => $line) {
            $lines[$key]['amount'] = $amounts['lines'][$key];
        }

        return [$amounts, $lines];
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    private function insertLines(string $table, string $foreignKey, int $headerId, array $lines): void
    {
        foreach (array_values($lines) as $index => $line) {
            DB::table($table)->insert(array_merge($line, [
                $foreignKey => $headerId,
                'line_no' => $index + 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]));
        }
    }

    // ─────────────────────────────── 後始末 ───────────────────────────────

    /**
     * 検証用データを履歴ごと物理削除する。既存の実データには触れない。
     *
     * 対象は印の付いたデータだけ: コードが ZZ で始まるマスタ、番号が ZZQ / ZZSO で始まる伝票、
     * 検証用の得意先に紐づく伝票（画面から登録した見積・受注を含む）、メールが zz-verify-qo で始まるユーザー、
     * 名称が ZZ検証 で始まるロール、A-24 の一時トリガー。
     * 外部キーの向きに合わせ、伝票（履歴 → 明細 → ヘッダ）→ マスタの履歴 → マスタの子 → 親 の順に消す。
     */
    public function purge(): void
    {
        $this->guardEnvironment();
        $this->dropTrigger();

        DB::transaction(fn () => $this->purgeRecords());
    }

    /**
     * A-24 の一時トリガーを削除する。DDLはMySQLで暗黙のコミットを起こすため、トランザクションの外で呼ぶ。
     */
    public function dropTrigger(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::TRIGGER);
    }

    private function purgeRecords(): void
    {
        $customerIds = DB::table('customers')->where('code', 'like', self::CODE_PREFIX.'%')->pluck('id')->all();
        $productIds = DB::table('products')->where('code', 'like', self::CODE_PREFIX.'%')->pluck('id')->all();

        $quotationIds = DB::table('quotations')
            ->where('quotation_no', 'like', 'ZZQ%')
            ->when($customerIds, fn ($q) => $q->orWhereIn('customer_id', $customerIds))
            ->pluck('id')->all();

        $orderIds = DB::table('orders')
            ->where('order_no', 'like', 'ZZSO%')
            ->when($customerIds, fn ($q) => $q->orWhereIn('customer_id', $customerIds))
            ->when($quotationIds, fn ($q) => $q->orWhereIn('quotation_id', $quotationIds))
            ->pluck('id')->all();

        // 004b：受注にぶら下がる返品 → 出荷 → 引当の行・打ち切りの記録を、外部キーの向きに合わせて先に消す
        // （手で確かめるときに、検証用の受注を引き当て・出荷することがあるため）。
        $orderDetailIds = $orderIds ? DB::table('order_details')->whereIn('order_id', $orderIds)->pluck('id')->all() : [];
        $shipmentIds = $orderIds ? DB::table('shipments')->whereIn('order_id', $orderIds)->pluck('id')->all() : [];
        $returnIds = $shipmentIds ? DB::table('returns')->whereIn('shipment_id', $shipmentIds)->pluck('id')->all() : [];

        $this->deleteIn('return_details', 'return_id', $returnIds);
        $this->deleteIn('returns', 'id', $returnIds);
        $this->deleteIn('shipment_details', 'shipment_id', $shipmentIds);
        $this->deleteIn('shipments', 'id', $shipmentIds);
        $this->deleteIn('inventory_allocations', 'order_detail_id', $orderDetailIds);
        $this->deleteIn('order_detail_closings', 'order_detail_id', $orderDetailIds);
        $this->deleteIn('order_status_histories', 'order_id', $orderIds);
        $this->deleteIn('order_details', 'order_id', $orderIds);
        $this->deleteIn('orders', 'id', $orderIds);
        $this->deleteIn('quotation_details', 'quotation_id', $quotationIds);
        $this->deleteIn('quotations', 'id', $quotationIds);

        $userIds = DB::table('users')->where('email', 'like', self::MARK_EMAIL.'%')->pluck('id')->all();
        $officeIds = DB::table('offices')->where('code', 'like', self::CODE_PREFIX.'%')->pluck('id')->all();
        $warehouseIds = DB::table('warehouses')->where('code', 'like', self::CODE_PREFIX.'%')->pluck('id')->all();
        $companyIds = DB::table('companies')->where('code', 'like', self::CODE_PREFIX.'%')->pluck('id')->all();
        $roleIds = DB::table('roles')->where('name', 'like', self::MARK.'%')->pluck('id')->all();

        $priceIds = DB::table('prices')
            ->where(function ($q) use ($productIds, $customerIds) {
                $q->whereIn('product_id', $productIds ?: [0])->orWhereIn('customer_id', $customerIds ?: [0]);
            })->pluck('id')->all();

        $addressIds = DB::table('customer_delivery_addresses')->whereIn('customer_id', $customerIds ?: [0])->pluck('id')->all();

        $inventoryIds = DB::table('inventories')
            ->where(function ($q) use ($productIds, $warehouseIds) {
                $q->whereIn('product_id', $productIds ?: [0])->orWhereIn('warehouse_id', $warehouseIds ?: [0]);
            })->pluck('id')->all();

        // 画面での編集・削除で記録された履歴（h_*）を先に消す。
        $this->deleteIn('h_prices', 'price_id', $priceIds);
        $this->deleteIn('h_customer_delivery_addresses', 'customer_delivery_address_id', $addressIds);
        $this->deleteIn('h_customers', 'customer_id', $customerIds);
        $this->deleteIn('h_products', 'product_id', $productIds);
        $this->deleteIn('h_warehouses', 'warehouse_id', $warehouseIds);
        $this->deleteIn('h_offices', 'office_id', $officeIds);
        $this->deleteIn('h_companies', 'company_id', $companyIds);
        $this->deleteIn('h_roles', 'role_id', $roleIds);
        $this->deleteIn('h_user_roles', 'user_id', $userIds);
        $this->deleteIn('h_users', 'user_id', $userIds);

        $this->deleteIn('inventory_transactions', 'inventory_id', $inventoryIds);
        $this->deleteIn('inventories', 'id', $inventoryIds);
        $this->deleteIn('prices', 'id', $priceIds);
        $this->deleteIn('customer_delivery_addresses', 'id', $addressIds);
        $this->deleteIn('customers', 'id', $customerIds);
        $this->deleteIn('products', 'id', $productIds);
        $this->deleteIn('warehouses', 'id', $warehouseIds);

        $this->deleteIn('user_roles', 'role_id', $roleIds);
        $this->deleteIn('role_permissions', 'role_id', $roleIds);
        $this->deleteIn('roles', 'id', $roleIds);
        $this->deleteIn('user_roles', 'user_id', $userIds);

        if ($officeIds) {
            DB::table('users')->whereIn('office_id', $officeIds)->update(['office_id' => null]);
        }

        $this->deleteIn('users', 'id', $userIds);
        $this->deleteIn('offices', 'id', $officeIds);
        $this->deleteIn('companies', 'id', $companyIds);
    }

    /**
     * @param  array<int, int>  $ids
     */
    private function deleteIn(string $table, string $column, array $ids): void
    {
        if ($ids) {
            DB::table($table)->whereIn($column, $ids)->delete();
        }
    }

    /**
     * 開発DB以外へ投入・削除しない。
     */
    private function guardEnvironment(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('003の検証用データは開発環境（APP_ENV=local）でのみ投入・削除できます。');
        }
    }
}
