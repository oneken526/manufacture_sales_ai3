<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsSearchConditions;
use App\Enums\PermissionCode;
use App\Enums\QuotationStatus;
use App\Http\Requests\Quotation\StoreQuotationRequest;
use App\Http\Requests\Quotation\UpdateQuotationRequest;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use App\Services\DocumentDetailBuilder;
use App\Services\DocumentDetailSync;
use App\Support\ListPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class QuotationController extends Controller
{
    use ReadsSearchConditions;

    public function __construct(
        private readonly DocumentDetailBuilder $detailBuilder,
        private readonly DocumentDetailSync $detailSync,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::QuotationView->value);

        // 自社への絞り込みはBelongsToCompanyのグローバルスコープが自動で行う。
        $query = Quotation::query()->with(['customer', 'staff']);

        if ($number = trim((string) $request->query('quotation_no'))) {
            // 前方一致。中間一致はインデックスが効かないため使わない（design.html S8）。
            $query->where('quotation_no', 'like', $number.'%');
        }

        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->query('customer_id'));
        }

        if ($from = $request->query('quotation_date_from')) {
            $query->whereDate('quotation_date', '>=', $from);
        }

        if ($to = $request->query('quotation_date_to')) {
            $query->whereDate('quotation_date', '<=', $to);
        }

        $statuses = $this->checkedValues($request, 'status', $this->defaultStatuses());

        if ($statuses !== []) {
            $query->whereIn('status', $statuses);
        }

        if ($request->filled('staff_id')) {
            $query->where('staff_id', $request->query('staff_id'));
        }

        if ($this->isChecked($request, 'expired')) {
            // 有効期限が本日より前 かつ 受注確定以外（確定済みの見積は期限切れの扱いにしない）。
            $query->whereDate('valid_until', '<', Carbon::today())
                ->where('status', '!=', QuotationStatus::Ordered->value);
        }

        // ORDER BYには必ず一意列（id）を含める。ページ間で行が重複・欠落しないようにするため。
        $quotations = $query->orderByDesc('quotation_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        // 覚えたページが削除などで最後のページを超えたら、最後のページを出す（design.html S8）。
        if ($redirect = ListPage::redirectIfBeyondLast($quotations, $request)) {
            return $redirect;
        }

        return view('quotations.index', [
            'quotations' => $quotations,
            // 検索条件の選択肢は入力フォームと違い無効化されたものも含める。過去の見積を探すには
            // 無効化済みの得意先・担当者も条件に選べる必要があるため（design_quotation.html）。
            // 得意先はコンボボックスで「コード 名称」を表示し、削除済みに印を付けるためモデルで渡す。
            'customerOptions' => Customer::withTrashed()->orderBy('code')->get(),
            'staffOptions' => User::where('is_staff', true)->orderBy('name')->pluck('name', 'id')->all(),
            'defaultStatuses' => $this->defaultStatuses(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize(PermissionCode::QuotationCreate->value);

        $quotation = new Quotation();
        $quotation->quotation_date = Carbon::today();
        // 有効期限の既定値は見積日＋30日。
        $quotation->valid_until = Carbon::today()->addDays(30);
        // 担当者の既定値はログインユーザー（担当者でなければ未選択）。
        $quotation->staff_id = Auth::user()->is_staff ? Auth::id() : null;

        return view('quotations.form', $this->formViewData($quotation));
    }

    public function store(StoreQuotationRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $customer = Customer::findOrFail($data['customer_id']);
        $prepared = $this->detailBuilder->build($data['details'], $customer->rounding_method);

        // 1項目ずつ明示代入する（fillは使わない。001・002のパターン）。
        $quotation = new Quotation();
        $quotation->company_id = Auth::user()->company_id;
        $quotation->customer_id = $customer->getKey();
        $quotation->staff_id = $data['staff_id'];
        $quotation->quotation_date = $data['quotation_date'];
        $quotation->valid_until = $data['valid_until'];
        $quotation->status = QuotationStatus::Draft;
        $quotation->subtotal_amount = $prepared['amounts']['subtotal'];
        $quotation->tax_amount = $prepared['amounts']['tax'];
        $quotation->total_amount = $prepared['amounts']['total'];
        $quotation->revision_no = 0;
        $quotation->version = 1;

        // 採番とヘッダ・明細の保存を同一トランザクションで行う。番号が重複した場合は
        // 採番からやり直して1回だけリトライする（design.html S2）。
        $saved = $quotation->saveWithDocumentNumber(
            Carbon::parse($data['quotation_date']),
            fn (Quotation $saved) => $this->detailSync->sync($saved->details(), $prepared['rows'])
        );

        if (! $saved) {
            return redirect()->route('quotations.create')
                ->withInput()
                ->with('error', '見積番号の採番が他の登録と重複しました。もう一度保存してください。');
        }

        return redirect()->route('quotations.show', $quotation)->with('status', '見積を登録しました。');
    }

    public function show(Quotation $quotation): View
    {
        Gate::authorize(PermissionCode::QuotationView->value);

        $quotation->load(['customer', 'staff', 'details.product']);

        return view('quotations.show', [
            'quotation' => $quotation,
            // 税率ごとの内訳は保存済みの明細から集計する。金額の3列は保存された値をそのまま表示し、
            // 参照のたびに再計算しない（design_quotation.html「表示項目（金額サマリ）」）。
            'breakdown' => $this->detailBuilder->breakdownOf($quotation->details, $quotation->customer->rounding_method),
            // この見積を変換元とする受注（1見積→1受注のため最大1件。D9）。
            'convertedOrder' => Order::where('quotation_id', $quotation->getKey())->first(),
        ]);
    }

    public function edit(Quotation $quotation): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::QuotationUpdate->value);

        if (! $quotation->isEditable()) {
            // 作成中へ戻せるのは提示済だけ（受注確定は戻せず、失注は取り消すと提示済になる）。そのため提示済のときだけ
            // 直し方を添え、受注の文言にそろえる（2026-11-03 ユーザー判断）。
            $message = sprintf('「%s」の見積は編集できません。', $quotation->status->label());

            if ($quotation->status === QuotationStatus::Presented) {
                $message .= '内容を変更するには作成中へ戻してください。';
            }

            return redirect()->route('quotations.show', $quotation)->with('error', $message);
        }

        $quotation->load(['details.product']);

        return view('quotations.form', $this->formViewData($quotation));
    }

    public function update(UpdateQuotationRequest $request, Quotation $quotation): RedirectResponse
    {
        $data = $request->validated();
        $customer = Customer::findOrFail($data['customer_id']);
        $prepared = $this->detailBuilder->build($data['details'], $customer->rounding_method);

        $updated = DB::transaction(function () use ($quotation, $data, $customer, $prepared): bool {
            // 競合の確認と更新を1文のUPDATEで行う（design.html S6）。
            $applied = $quotation->updateWithVersion([
                'customer_id' => $customer->getKey(),
                'staff_id' => $data['staff_id'],
                'quotation_date' => $data['quotation_date'],
                'valid_until' => $data['valid_until'],
                // 金額の3列は新規と同じ方法で必ず計算し直す。
                'subtotal_amount' => $prepared['amounts']['subtotal'],
                'tax_amount' => $prepared['amounts']['tax'],
                'total_amount' => $prepared['amounts']['total'],
            ], (int) $data['version']);

            if (! $applied) {
                return false;
            }

            // 明細は全削除して作り直さず差分更新する（design.html S6）。
            $this->detailSync->sync($quotation->details(), $prepared['rows']);

            return true;
        });

        if (! $updated) {
            // 競合時は入力値を復元しない。古い前提で作られた入力を戻すと、競合に気づかないまま
            // 再送信しかねないため（design.html S6）。
            return redirect()->route('quotations.show', $quotation)->with(
                'error',
                '他のユーザーがこの伝票を更新しました。最新の内容を確認してから操作し直してください。'
            );
        }

        return redirect()->route('quotations.show', $quotation)->with('status', '見積を更新しました。');
    }

    public function destroy(Quotation $quotation): RedirectResponse
    {
        Gate::authorize(PermissionCode::QuotationDelete->value);

        if (! $quotation->isDeletable()) {
            // 受注へ変換済みの見積は受注から参照されているため削除できない。
            return redirect()->route('quotations.show', $quotation)->with(
                'error',
                '受注へ変換済みの見積は削除できません。'
            );
        }

        // 明細は残したままヘッダの削除で追従させる（design_quotation.html「操作と処理」）。
        $quotation->delete();

        return redirect()->route('quotations.index')->with('status', '見積を削除しました。');
    }

    /**
     * 見積の複製（design_quotation.html「見積の複製」）。
     *
     * ステータスを問わず実行できる。「前回と同じ内容で出す」「類似案件の見積を作る」が主目的で、
     * 1つの見積を分割して受注する場合の手段にもなる（D9）。元の見積はどのカラムも更新しない。
     */
    public function duplicate(Quotation $quotation): RedirectResponse
    {
        Gate::authorize(PermissionCode::QuotationCreate->value);

        $copy = new Quotation();
        $copy->company_id = $quotation->company_id;
        $copy->customer_id = $quotation->customer_id;
        $copy->staff_id = $quotation->staff_id;
        $copy->quotation_date = Carbon::today();
        $copy->valid_until = Carbon::today()->addDays(30);
        $copy->status = QuotationStatus::Draft;
        // 明細をそのままコピーするため、金額は計算し直しても同じ値になる。
        $copy->subtotal_amount = $quotation->subtotal_amount;
        $copy->tax_amount = $quotation->tax_amount;
        $copy->total_amount = $quotation->total_amount;
        $copy->presented_date = null;
        $copy->revision_no = 0;
        $copy->lost_reason = null;
        $copy->lost_note = null;
        $copy->version = 1;

        $saved = $copy->saveWithDocumentNumber(
            Carbon::today(),
            function (Quotation $saved) use ($quotation): void {
                foreach ($quotation->details as $detail) {
                    // 単価も税率も取り直さない。複製直後にコピー元と金額が合わなくなるのを防ぐため。
                    // 区分もそのまま引き継ぐので、値引き行・備考行も同じ形で残る（D13）。
                    $copyDetail = $saved->details()->make();
                    $copyDetail->forceFill([
                        'line_no' => $detail->line_no,
                        'detail_type' => $detail->detail_type,
                        'product_id' => $detail->product_id,
                        'product_name' => $detail->product_name,
                        'unit' => $detail->unit,
                        'quantity' => $detail->quantity,
                        'unit_price' => $detail->unit_price,
                        'discount_amount' => $detail->discount_amount,
                        'amount' => $detail->amount,
                        'tax_category' => $detail->tax_category,
                        'tax_rate' => $detail->tax_rate,
                    ]);
                    $copyDetail->save();
                }
            }
        );

        if (! $saved) {
            return redirect()->route('quotations.show', $quotation)->with(
                'error',
                '見積番号の採番が他の登録と重複しました。もう一度複製してください。'
            );
        }

        return redirect()->route('quotations.edit', $copy)->with(
            'status',
            '見積を複製しました。内容を確認してください。'
        );
    }

    /**
     * 入力フォームへ渡す選択肢。画面のセレクトボックスとFormRequestの検証を同じ範囲に揃える
     * （002のレビューRQ-2で、画面は絞っているのに検証が全件を許容していた不整合が見つかっている）。
     *
     * @return array<string, mixed>
     */
    private function formViewData(Quotation $quotation): array
    {
        $currentProductIds = $quotation->exists
            ? $quotation->details()->whereNotNull('product_id')->pluck('product_id')->all()
            : [];

        return [
            'quotation' => $quotation,
            'customerOptions' => Customer::selectable($quotation->customer_id)->orderBy('code')->get(),
            // usersにコード列が無いため担当者の並び順は氏名順になる（他マスタはコード順）。
            'staffOptions' => User::selectableStaff($quotation->staff_id)->orderBy('name')->get(),
            // サーバー側の検証（ValidatesDocumentDetails）と同じスコープで範囲を決める。
            'productOptions' => Product::selectableIncluding($currentProductIds)->orderBy('code')->get(),
        ];
    }

    /**
     * 既定で絞り込むステータス。終了状態（失注）を除外する（design.html S8）。
     *
     * @return array<int, int>
     */
    private function defaultStatuses(): array
    {
        return [
            QuotationStatus::Draft->value,
            QuotationStatus::Presented->value,
            QuotationStatus::Ordered->value,
        ];
    }
}
