<?php

namespace Database\Seeders;

use App\Enums\LostReason;
use App\Enums\OrderStatus;
use App\Enums\QuotationStatus;
use App\Enums\ReturnCondition;
use App\Enums\ReturnReason;
use App\Models\Shipment;
use App\Models\Warehouse;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Price;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use App\Services\CreditChecker;
use App\Services\DocumentDetailBuilder;
use App\Services\DocumentDetailSync;
use App\Services\Fulfillment\OrderAllocator;
use App\Services\Fulfillment\ReturnRecorder;
use App\Services\Fulfillment\ShipmentConfirmer;
use App\Services\Fulfillment\ShipmentInstructor;
use App\Services\OrderStatusService;
use App\Services\QuotationConverter;
use App\Services\QuotationStatusService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * 見積・受注のサンプル（003）。DevSampleDataSeeder の最後から呼ばれる。
 *
 * 過去3か月ほどの取引の流れとして、見積と受注を画面と同じ処理（明細の組み立て・採番・ステータス変更・
 * 見積からの変換・与信チェック）で作る。番号・金額・提示版数・ステータス履歴は本物と同じ形になる。
 * 日付は固定する（2026-10-13 を「現在」とみなし、その日から何日前かで決める。投入した日には左右されない）。
 * いつ入れ直しても見積日・伝票番号が同じになり、学習ガイドに正確な日付と番号を書けるようにするため（2026-10-13 ユーザー判断）。
 * 操作した日時は Carbon::setTestNow で再現する（提示日・ステータス履歴の日時・登録日時がその日になる）。
 * 学習ガイドで「期限内」として変換などに使う見積は、時間が経っても期限切れにならないよう、有効期限を
 * VALID_UNTIL_FOR_LEARNING（2027-03-31）にする。期限切れとして使う見積は過去の日付で期限が切れたまま。
 *
 * 学習ガイド（docs/spec/003_quotation_order/learning_guide.html）の
 * 各ステップで使う状態（提示済・期限切れ・受注確定・失注・作成中、受注の作成中・確定・キャンセル・与信超過）を含める。
 * 一覧のページ送りを確かめられるよう、見積は既定の検索条件（失注を除く）で20件を超える数にする。
 *
 * 再実行で伝票が二重にならないよう、見積・受注が1件でもあれば何もしない（DBを作り直してから投入する前提）。
 * 次の得意先には伝票を作らない（学習ガイドで「伝票の無い状態」から操作するため）:
 *   C0005 イプシロン商会（参照の無い得意先）、C0007 イータ工業（与信の再判定）、
 *   C0008 シータ商店は提示済の見積1件だけ（与信超過の変換）。
 */
class SalesDocumentSampleSeeder extends Seeder
{
    /** @var array<string, Customer> */
    private array $customers = [];

    /** @var array<string, Product> */
    private array $products = [];

    /** @var array<string, User> */
    private array $staff = [];

    /** サンプルの「現在」。伝票の日付はこの日から何日前かで決める。 */
    private const BASE_DATE = '2026-10-13';

    /** 学習ガイドで「期限内」として使う見積の有効期限。この日までは受注へ変換できる。 */
    private const VALID_UNTIL_FOR_LEARNING = '2027-03-31';

    private Carbon $today;

    public function __construct(
        private readonly DocumentDetailBuilder $detailBuilder,
        private readonly DocumentDetailSync $detailSync,
        private readonly QuotationStatusService $quotationStatus,
        private readonly OrderStatusService $orderStatus,
        private readonly QuotationConverter $converter,
        private readonly CreditChecker $creditChecker,
        private readonly OrderAllocator $allocator,
        private readonly ShipmentInstructor $instructor,
        private readonly ShipmentConfirmer $confirmer,
        private readonly ReturnRecorder $returns,
    ) {}

    public function run(): void
    {
        if (Auth::user() === null) {
            throw new RuntimeException('実行者（Auth::user）が設定されていません。DevSampleDataSeeder から呼んでください。');
        }

        if (Quotation::withTrashed()->exists() || Order::withTrashed()->exists()) {
            $this->command?->warn('見積・受注が既にあるため、伝票のサンプルは作りません（DBを作り直してから投入してください）。');

            return;
        }

        $this->customers = Customer::all()->keyBy('code')->all();
        $this->products = Product::all()->keyBy('code')->all();
        $this->staff = [
            'yamada' => User::where('email', 'yamada@example.com')->firstOrFail(),
            'sato' => User::where('email', 'sato@example.com')->firstOrFail(),
        ];
        $this->today = Carbon::parse(self::BASE_DATE)->startOfDay();

        try {
            $this->seedHistory();
            $this->seedRecent();
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
     * 2〜3か月前の取引。一覧のページ送りと、受注確定・失注・期限切れが混ざった一覧を作る。
     */
    private function seedHistory(): void
    {
        // [何日前に作成, 得意先, 担当, 明細[[商品, 数量]], 結果, 失注理由]
        $history = [
            [95, 'C0001', 'yamada', [['P0001', '200'], ['P0004', '300']], 'ordered', null],
            [93, 'C0002', 'sato', [['P0003', '20']], 'ordered', null],
            [91, 'C0006', 'yamada', [['P0001', '500'], ['P0002', '300']], 'ordered', null],
            [89, 'C0003', 'yamada', [['P0005', '4']], 'lost', LostReason::Price],
            [87, 'C0001', 'yamada', [['P0010', '6']], 'ordered', null],
            [85, 'C0002', 'sato', [['P0007', '30'], ['P0008', '10']], 'lost', LostReason::DeliveryDate],
            [83, 'C0003', 'yamada', [['P0003', '10'], ['P0004', '200']], 'expired', null],
            [80, 'C0006', 'sato', [['P0006', '2'], ['P0005', '2']], 'ordered', null],
            [78, 'C0001', 'yamada', [['P0005', '10']], 'lost', LostReason::Competitor],
            [76, 'C0002', 'sato', [['P0003', '15'], ['P0007', '20']], 'ordered', null],
            [74, 'C0003', 'yamada', [['P0001', '100']], 'draft', null],
            [72, 'C0001', 'yamada', [['P0006', '5']], 'lost', LostReason::Specification],
            [70, 'C0002', 'sato', [['P0008', '12']], 'expired', null],
            [68, 'C0006', 'yamada', [['P0010', '3']], 'ordered', null],
            [66, 'C0003', 'yamada', [['P0007', '10']], 'lost', LostReason::ProjectCancelled],
            [63, 'C0001', 'yamada', [['P0003', '30'], ['P0001', '100']], 'ordered', null],
            [61, 'C0002', 'sato', [['P0004', '500']], 'expired', null],
            [59, 'C0006', 'sato', [['P0005', '6']], 'lost', LostReason::Price],
            [57, 'C0003', 'yamada', [['P0002', '200']], 'expired', null],
            [55, 'C0001', 'yamada', [['P0007', '15']], 'draft', null],
        ];

        foreach ($history as [$daysAgo, $customerCode, $staff, $lines, $outcome, $lostReason]) {
            $quotation = $this->quotation($daysAgo, $customerCode, $staff, $lines);

            if ($outcome === 'draft') {
                continue;
            }

            // 作成の翌日に提示する。
            $this->present($quotation, $daysAgo - 1);

            if ($outcome === 'ordered') {
                // 提示の5日後に受注へ変換し、その日のうちに確定する。
                $order = $this->convert($quotation, $daysAgo - 6, $daysAgo - 20);
                $this->confirm($order, $daysAgo - 6);
            } elseif ($outcome === 'lost') {
                $this->lose($quotation, $daysAgo - 10, $lostReason);
            }
            // expired は提示済のまま有効期限（作成日＋30日）を過ぎる。
        }
    }

    /**
     * 直近の取引。学習ガイドの各ステップで開く伝票。
     *
     * 番号は登録した順に振られるため、実際の業務と同じく日付の古い順に登録する
     * （順番を崩すと、番号の大小と日付の前後が食い違う）。
     */
    private function seedRecent(): void
    {
        // 45日前：期限切れになる提示済（有効期限が昨日以前）
        $expired = $this->quotation(45, 'C0003', 'yamada', [['P0005', '3'], ['P0006', '3']]);
        $this->present($expired, 44);

        // 40日前：受注まで済んだ見積（受注確定の見積・確定した受注の例。大阪支店へ納品）
        $ordered = $this->quotation(40, 'C0001', 'yamada', [['P0001', '300'], ['P0003', '10']]);
        $this->present($ordered, 39);
        $order = $this->convert($ordered, 35, 25, '株式会社アルファ商事 大阪支店');
        $this->confirm($order, 35);

        // 30日前：失注（理由「価格」）
        $lostByPrice = $this->quotation(30, 'C0006', 'sato', [['P0003', '50']]);
        $this->present($lostByPrice, 29);
        $this->lose($lostByPrice, 20, LostReason::Price);

        // 20日前：失注（理由「その他」と補足）。失注にできるのは提示済の見積だけ（作成中からは不可。2026-10-25 ユーザー判断）
        $lostOther = $this->quotation(20, 'C0002', 'sato', [['P0008', '20'], ['P0007', '10']]);
        $this->present($lostOther, 19);
        $this->lose($lostOther, 15, LostReason::Other, '先方の予算が凍結されたため、来期に再検討');

        // 18日前：確定した後でキャンセルした直接受注
        $cancelledOrder = $this->directOrder(18, 'C0002', 'sato', [['P0008', '30']], 10);
        $this->confirm($cancelledOrder, 17);
        $this->cancel($cancelledOrder, 16);

        // 14日前：確定した直接受注（西日本センターへ納品）
        $confirmedOrder = $this->directOrder(14, 'C0002', 'sato', [['P0007', '50']], 21, 'ベータ流通 西日本センター');
        $this->confirm($confirmedOrder, 14);

        // 12日前：提示済（期限内）。受注へ変換できる見積
        $presented = $this->quotation(12, 'C0002', 'sato', [['P0003', '25'], ['P0007', '40']], self::VALID_UNTIL_FOR_LEARNING);
        $this->present($presented, 12);

        // 10日前：一度提示してから作成中へ戻した見積（提示版数1・提示日が残っている）
        $reverted = $this->quotation(10, 'C0001', 'yamada', [['P0005', '5']], self::VALID_UNTIL_FOR_LEARNING);
        $this->present($reverted, 10);
        $this->revert($reverted, 8);

        // 8日前：提示済（期限内）
        $presented2 = $this->quotation(8, 'C0006', 'yamada', [['P0001', '400'], ['P0004', '500']], self::VALID_UNTIL_FOR_LEARNING);
        $this->present($presented2, 7);

        // 6日前：与信限度額（200万円）を超えて確定した大口の直接受注
        $largeOrder = $this->directOrder(6, 'C0003', 'yamada', [['P0006', '70']], 24);
        $this->confirm($largeOrder, 6);

        // 5日前〜3日前：004b の見本（引当済・一部出荷・完了＋返品）。受注番号が日付順になるよう、ここで作る。
        $this->seedFulfillment();

        // 3日前・2日前：作成中（2日前の見積は明細3行。編集・削除・複製の操作に使う）
        $this->quotation(3, 'C0003', 'yamada', [['P0004', '400']], self::VALID_UNTIL_FOR_LEARNING);
        $this->quotation(2, 'C0001', 'yamada', [['P0001', '50'], ['P0003', '5'], ['P0007', '10']], self::VALID_UNTIL_FOR_LEARNING);

        // 1日前：与信限度額10万円の販売店への提示済（税込100,320円。変換すると与信超過の警告が出る）
        $credit = $this->quotation(1, 'C0008', 'sato', [['P0006', '3']], self::VALID_UNTIL_FOR_LEARNING);
        $this->present($credit, 1);

        // 1日前：作成中の直接受注
        $this->directOrder(1, 'C0001', 'yamada', [['P0003', '20'], ['P0004', '100']], 10);
    }

    // ─────────────────────────────── 画面と同じ処理で伝票を作る ───────────────────────────────

    /**
     * 見積を作成中で登録する（QuotationController::store と同じ組み立て）。
     *
     * @param  array<int, array{0: string, 1: string}>  $lines
     */
    private function quotation(int $daysAgo, string $customerCode, string $staff, array $lines, ?string $validUntil = null): Quotation
    {
        $date = $this->at($daysAgo);
        $customer = $this->customers[$customerCode];
        $prepared = $this->detailBuilder->build($this->inputs($customer, $lines, $date), $customer->rounding_method);

        $quotation = new Quotation();
        $quotation->company_id = Auth::user()->company_id;
        $quotation->customer_id = $customer->getKey();
        $quotation->staff_id = $this->staff[$staff]->getKey();
        $quotation->quotation_date = $date->toDateString();
        // 有効期限の既定は見積日＋30日（画面の初期値と同じ）。
        $quotation->valid_until = $validUntil ?? $date->copy()->addDays(30)->toDateString();
        $quotation->status = QuotationStatus::Draft;
        $quotation->subtotal_amount = $prepared['amounts']['subtotal'];
        $quotation->tax_amount = $prepared['amounts']['tax'];
        $quotation->total_amount = $prepared['amounts']['total'];
        $quotation->revision_no = 0;
        $quotation->version = 1;

        $saved = $quotation->saveWithDocumentNumber(
            $date,
            fn (Quotation $saved) => $this->detailSync->sync($saved->details(), $prepared['rows'])
        );

        if (! $saved) {
            throw new RuntimeException('見積の採番に失敗しました。');
        }

        return $quotation;
    }

    /**
     * 受注を作成中で登録する（OrderController::store と同じ組み立て。見積を経ない直接受注）。
     *
     * @param  array<int, array{0: string, 1: string}>  $lines
     */
    private function directOrder(int $daysAgo, string $customerCode, string $staff, array $lines, int $deliveryInDays, ?string $deliveryAddressName = null): Order
    {
        $date = $this->at($daysAgo);
        $customer = $this->customers[$customerCode];
        $inputs = array_map(fn (array $input) => $input + ['warehouse_id' => $customer->defaultShippingWarehouseId()], $this->inputs($customer, $lines, $date));
        $prepared = $this->detailBuilder->build($inputs, $customer->rounding_method, withWarehouse: true);

        $order = new Order();
        $order->company_id = Auth::user()->company_id;
        $order->quotation_id = null;
        $order->customer_id = $customer->getKey();
        $order->staff_id = $this->staff[$staff]->getKey();
        $order->order_date = $date->toDateString();
        $order->delivery_date = $date->copy()->addDays($deliveryInDays)->toDateString();
        $order->delivery_address_id = $this->deliveryAddressId($customer, $deliveryAddressName);
        // 004b：得意先の既定の出荷倉庫（受注の入力の初期値と同じ。区分1の行にも入れる。design.html S3）。
        $order->warehouse_id = $customer->defaultShippingWarehouseId();
        $order->status = OrderStatus::Draft;
        $order->subtotal_amount = $prepared['amounts']['subtotal'];
        $order->tax_amount = $prepared['amounts']['tax'];
        $order->total_amount = $prepared['amounts']['total'];
        $order->credit_exceeded_amount = null;
        $order->version = 1;

        $saved = $order->saveWithDocumentNumber($date, function (Order $saved) use ($prepared): void {
            $this->detailSync->sync($saved->details(), $prepared['rows']);
            $this->orderStatus->recordInitial($saved);
        });

        if (! $saved) {
            throw new RuntimeException('受注の採番に失敗しました。');
        }

        return $order;
    }

    /**
     * 004b の見本（design.html S15「開発データ」）：引当済の受注・一部出荷の受注・完了の受注・返品のある出荷を1件ずつ。
     * どれも画面と同じサービス（引当・出荷指示・出荷確定・返品）で作る。在庫は DevSampleDataSeeder の入庫（2026-08-01）の分を使う。
     */
    private function seedFulfillment(): void
    {
        // 5日前：引当済の受注（ゼータ商事。ボールペン・コピー用紙を本社倉庫から引き当て、まだ出荷指示を出していない）。
        $allocated = $this->directOrder(5, 'C0006', 'yamada', [['P0001', '100'], ['P0003', '5']], 7);
        $this->confirm($allocated, 5);
        $this->allocate($allocated);

        // 4日前：一部出荷の受注（アルファ商事。トナー10個のうち6個を出荷し、残り4個は引当のまま）。
        $partial = $this->directOrder(4, 'C0001', 'yamada', [['P0010', '10'], ['P0005', '2']], 10);
        $this->confirm($partial, 4);
        $this->allocate($partial);
        // 出荷予定日は確定する日（3日前）。前日に指示を出し、予定どおりの日に出荷した形にする。
        $shipment = $this->instruct($partial, 4, 3);
        $quantities = $shipment->details()->with('orderDetail')->get()
            ->mapWithKeys(fn ($detail) => [$detail->id => ['quantity' => $detail->orderDetail->product_id === $this->products['P0010']->getKey() ? '6' : (string) $detail->instructed_quantity]])
            ->all();
        // 出荷確定は翌日（3日前）。at() で操作の日時（確定日時・在庫の履歴の発生日時）をその日に合わせ、出荷日にも同じ日を入れる。
        $this->confirmer->confirm($shipment, $quantities, $this->at(3)->toDateString(), (int) $shipment->refresh()->version, Auth::id());

        // 3日前：完了の受注（ベータ流通。大阪倉庫のミネラルウォーターを全部出荷）→ 2日前に一部が返品（良品1・破損1）。
        $completed = $this->directOrder(3, 'C0002', 'sato', [['P0007', '20']], 5);
        $this->confirm($completed, 3);
        $this->allocate($completed);
        // 当日に指示を出し、その日のうちに出荷した形（出荷予定日＝出荷日）。
        $delivered = $this->instruct($completed, 3, 3);
        $this->confirmer->confirm($delivered, null, $this->at(3)->toDateString(), null, Auth::id());

        // 返品は出荷明細ごとに1行のため、良品と破損を別の返品にする（どちらも元のロットに戻る）。
        $date = $this->at(2);
        $detail = $delivered->details()->firstOrFail();
        $defective = Warehouse::where('code', 'WH0004')->first();

        // 良品1：数え間違いで多く届いた分を、大阪倉庫（元の出荷倉庫）へ戻す。
        $this->returns->register($delivered->refresh(), [
            'return_date' => $date->toDateString(),
            'reason' => ReturnReason::WrongQuantity->value,
            'note' => null,
            'lines' => [$detail->id => ['quantity' => '1', 'condition' => ReturnCondition::Good->value, 'warehouse_id' => $delivered->warehouse_id]],
        ], Auth::id());

        // 破損1：外箱がつぶれていた分を、本社不良品倉庫へ入れる（不良品の倉庫が無ければ良品として大阪倉庫へ）。
        $this->returns->register($delivered->refresh(), [
            'return_date' => $date->toDateString(),
            'reason' => ReturnReason::Defective->value,
            'note' => '外箱がつぶれていた分を引き取り',
            'lines' => [$detail->id => $defective === null
                ? ['quantity' => '1', 'condition' => ReturnCondition::Good->value, 'warehouse_id' => $delivered->warehouse_id]
                : ['quantity' => '1', 'condition' => ReturnCondition::Defective->value, 'warehouse_id' => $defective->getKey()]],
        ], Auth::id());
    }

    private function allocate(Order $order): void
    {
        $order->refresh();
        $this->allocator->allocate($order, (int) $order->version);
    }

    /**
     * 受注の、得意先の既定の出荷倉庫の引当をすべて指示した出荷指示を作る（一括作成と同じ処理）。
     * 出荷予定日は $plannedDaysAgo 日前（見本では確定する日にそろえ、予定日が出荷日より後にならないようにする）。
     */
    private function instruct(Order $order, int $daysAgo, int $plannedDaysAgo): Shipment
    {
        $this->at($daysAgo);
        $order->refresh();
        $planned = $this->today->copy()->subDays($plannedDaysAgo)->toDateString();
        $result = $this->instructor->bulkCreate([$order->getKey()], (int) $order->warehouse_id, $planned, Auth::id());

        if ($result['created'] === []) {
            throw new RuntimeException("受注 {$order->order_no} の出荷指示を作れませんでした: ".($result['failed'][0]['message'] ?? ''));
        }

        return Shipment::where('shipment_no', $result['created'][0])->firstOrFail();
    }

    private function present(Quotation $quotation, int $daysAgo): void
    {
        $this->at($daysAgo);
        $this->changeQuotation($quotation, QuotationStatus::Presented);
    }

    private function revert(Quotation $quotation, int $daysAgo): void
    {
        $this->at($daysAgo);
        $this->changeQuotation($quotation, QuotationStatus::Draft);
    }

    private function lose(Quotation $quotation, int $daysAgo, LostReason $reason, ?string $note = null): void
    {
        $this->at($daysAgo);
        $this->changeQuotation($quotation, QuotationStatus::Lost, $reason, $note);
    }

    /**
     * 見積から受注へ変換する（QuotationConverter をそのまま使う。与信チェックも同じ）。
     */
    private function convert(Quotation $quotation, int $daysAgo, int $deliveryDaysAgo, ?string $deliveryAddressName = null): Order
    {
        $date = $this->at($daysAgo);
        $quotation->refresh();
        $customer = $quotation->customer;

        $result = $this->converter->convert($quotation, [
            'order_date' => $date->toDateString(),
            'delivery_date' => $this->today->copy()->subDays($deliveryDaysAgo)->toDateString(),
            'delivery_address_id' => $this->deliveryAddressId($customer, $deliveryAddressName),
        ], (int) $quotation->version);

        if ($result['error'] !== null) {
            throw new RuntimeException('見積の変換に失敗しました: '.$result['error']);
        }

        return $result['order'];
    }

    /**
     * 受注確定（OrderStatusController::update と同じく、確定のときに与信チェックを通す）。
     */
    private function confirm(Order $order, int $daysAgo): void
    {
        $this->at($daysAgo);
        $order->refresh();
        $extra = ['credit_exceeded_amount' => $this->creditChecker->exceededAmount($order->customer, (string) $order->total_amount)];
        $this->changeOrder($order, OrderStatus::Confirmed, $extra);
    }

    private function cancel(Order $order, int $daysAgo): void
    {
        $this->at($daysAgo);
        $this->changeOrder($order, OrderStatus::Cancelled);
    }

    private function changeQuotation(Quotation $quotation, QuotationStatus $to, ?LostReason $reason = null, ?string $note = null): void
    {
        $quotation->refresh();
        $error = $this->quotationStatus->change($quotation, $to, (int) $quotation->version, $reason, $note);

        if ($error !== null) {
            throw new RuntimeException("見積 {$quotation->quotation_no} のステータス変更に失敗しました: {$error}");
        }
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function changeOrder(Order $order, OrderStatus $to, array $extra = []): void
    {
        $order->refresh();
        $error = $this->orderStatus->change($order, $to, (int) $order->version, $extra);

        if ($error !== null) {
            throw new RuntimeException("受注 {$order->order_no} のステータス変更に失敗しました: {$error}");
        }
    }

    // ─────────────────────────────── 部品 ───────────────────────────────

    /**
     * 明細の入力値。単価は画面と同じく、その日の価格マスタから決める（得意先別 → 共通 → 標準単価）。
     *
     * @param  array<int, array{0: string, 1: string}>  $lines
     * @return array<int, array<string, mixed>>
     */
    private function inputs(Customer $customer, array $lines, Carbon $date): array
    {
        $inputs = [];

        foreach ($lines as [$productCode, $quantity]) {
            $product = $this->products[$productCode];
            $unitPrice = Price::resolveUnitPrice($product, $customer, $date->toDateString())
                ?? throw new RuntimeException("{$productCode} の単価が決まりません。");

            $inputs[] = [
                'detail_type' => 1,
                'product_id' => $product->getKey(),
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'discount_amount' => '0',
            ];
        }

        return $inputs;
    }

    private function deliveryAddressId(Customer $customer, ?string $name): ?int
    {
        $query = $customer->deliveryAddresses();

        $address = $name === null
            ? $query->where('is_default', true)->first()
            : $query->where('name', $name)->first();

        return $address?->getKey();
    }

    /**
     * 「◯日前の業務時間中」に時刻を合わせる。提示日・履歴の日時・登録日時がその日になる。
     */
    private function at(int $daysAgo): Carbon
    {
        $moment = $this->today->copy()->subDays($daysAgo)->setTime(10, 0);
        Carbon::setTestNow($moment);

        return $moment->copy()->startOfDay();
    }
}
