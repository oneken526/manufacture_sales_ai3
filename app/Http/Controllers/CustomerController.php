<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RejectsDeletionWhenReferenced;
use App\Enums\PermissionCode;
use App\Http\Requests\Customer\StoreCustomerRequest;
use App\Http\Requests\Customer\UpdateCustomerRequest;
use App\Models\Customer;
use App\Models\Warehouse;
use App\Support\ListPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CustomerController extends Controller
{
    use RejectsDeletionWhenReferenced;

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::CustomerView->value);

        // 自社への絞り込みはBelongsToCompanyのグローバルスコープが自動で行う。
        $query = Customer::query();

        if ($code = trim((string) $request->query('code'))) {
            $query->where('code', 'like', "%{$code}%");
        }

        if ($name = trim((string) $request->query('name'))) {
            $query->where('name', 'like', "%{$name}%");
        }

        if ($request->filled('is_group_company')) {
            $query->where('is_group_company', $request->query('is_group_company') === '1');
        }

        $query->activeStatus($request->query('status'));

        $customers = $query->orderBy('code')->paginate(20)->withQueryString();

        // 覚えたページが削除などで最後のページを超えたら、最後のページを出す（design.html S8）。
        if ($redirect = ListPage::redirectIfBeyondLast($customers, $request)) {
            return $redirect;
        }

        return view('customers.index', ['customers' => $customers]);
    }

    public function create(): View
    {
        Gate::authorize(PermissionCode::CustomerCreate->value);

        return view('customers.form', $this->formViewData(new Customer()));
    }

    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        $customer = new Customer();
        $this->fillFromRequest($customer, $request);
        $customer->company_id = Auth::user()->company_id;
        $customer->save();

        return redirect()->route('customers.show', $customer)->with('status', '得意先を登録しました。');
    }

    public function show(Customer $customer): View
    {
        Gate::authorize(PermissionCode::CustomerView->value);

        $customer->load('defaultWarehouse');

        return view('customers.show', [
            'customer' => $customer,
            // 納品先は必ず親の得意先を経由して取得する（このテーブルはcompany_idを持たないため）。
            // 並びは登録した順だけにする。既定を切り替えても並びが変わらないようにするため
            // （どれが既定かはバッジで示す。2026-10-13 ユーザー判断）。受注の入力フォーム・変換画面の
            // 選択肢は、選びやすさのため既定を先頭にしたまま。
            'deliveryAddresses' => $customer->deliveryAddresses()
                ->orderBy('id')
                ->get(),
        ]);
    }

    public function edit(Customer $customer): View
    {
        Gate::authorize(PermissionCode::CustomerUpdate->value);

        return view('customers.form', $this->formViewData($customer));
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): RedirectResponse
    {
        $this->fillFromRequest($customer, $request);
        $customer->save();

        return redirect()->route('customers.show', $customer)->with('status', '得意先を更新しました。');
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        Gate::authorize(PermissionCode::CustomerDelete->value);

        // 伝票から参照されている得意先は削除できない（003 design.html S9①）。取引を終える場合は
        // 無効化を案内する（商品フォームの案内と同じ形の文面にそろえる）。
        $referenced = $this->referencedDeletionMessage(
            'この得意先',
            $customer->documentReferences(),
            '取引を終了する場合は削除ではなく「無効にする」を使ってください。'
        );

        if ($referenced !== null) {
            return redirect()->route('customers.show', $customer)->with('error', $referenced);
        }

        DB::transaction(function () use ($customer) {
            // 配下の納品先も併せてソフトデリートする。一括updateではモデルイベントが発火せず
            // 履歴が残らないため、1件ずつdelete()を呼ぶ。
            foreach ($customer->deliveryAddresses as $deliveryAddress) {
                $deliveryAddress->delete();
            }

            // この得意先向けの個別価格も併せてソフトデリートする（issues D13 / review RQ-7）。
            // 価格レコードを指す外部キーを持つテーブルは存在せず（伝票は単価を数値としてコピーする）、
            // 残しても参照されないまま画面から辿れなくなるため、削除を拒否せず一緒に消す。
            // customer_idがNULLの全得意先共通価格はこの関連に含まれないため対象外。
            // 履歴（h_prices）を残すため、ここも一括削除せず1件ずつdelete()を呼ぶ。
            foreach ($customer->prices as $price) {
                $price->delete();
            }

            $customer->delete();
        });

        return redirect()->route('customers.index')->with('status', '得意先を削除しました。');
    }

    /**
     * 入力フォームへ渡す値。既定の出荷倉庫の選択肢は FormRequest の検証と同じ範囲（有効な通常の倉庫＋保存済みの値）。
     *
     * @return array<string, mixed>
     */
    private function formViewData(Customer $customer): array
    {
        return [
            'customer' => $customer,
            'warehouseOptions' => Warehouse::query()->shippable()->selectable($customer->default_warehouse_id)->orderBy('code')->get(),
        ];
    }

    /**
     * 入力値をモデルへ移す。company_idはここでは触らない（新規作成時のみ呼び出し側で設定する）。
     * fillは使わず1項目ずつ明示代入する（リクエスト由来の一括代入を避けるため）。
     */
    private function fillFromRequest(Customer $customer, StoreCustomerRequest|UpdateCustomerRequest $request): void
    {
        $data = $request->validated();

        $customer->code = $data['code'];
        $customer->name = $data['name'];
        $customer->address = $data['address'] ?? null;
        $customer->credit_limit = $data['credit_limit'] ?? null;
        $customer->closing_day = $data['closing_day'] ?? null;
        $customer->payment_terms = $data['payment_terms'] ?? null;
        $customer->rounding_method = $data['rounding_method'];
        // 選択肢の範囲（有効な通常の倉庫＋保存済みの値）は FormRequest が確かめる（004b design.html S3）。
        $customer->default_warehouse_id = $data['default_warehouse_id'] ?? null;
        $customer->is_group_company = $request->boolean('is_group_company');
        $customer->is_active = ! $request->boolean('is_inactive');
    }
}
