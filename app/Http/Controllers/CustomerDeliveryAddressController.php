<?php

namespace App\Http\Controllers;

use App\Enums\PermissionCode;
use App\Http\Requests\CustomerDeliveryAddress\StoreCustomerDeliveryAddressRequest;
use App\Http\Requests\CustomerDeliveryAddress\UpdateCustomerDeliveryAddressRequest;
use App\Models\Customer;
use App\Models\CustomerDeliveryAddress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * 得意先の納品先。得意先配下のネストしたリソースとして扱う。
 *
 * customer_delivery_addressesはcompany_id列を持たずBelongsToCompanyが効かないため、
 * ルート側でscopeBindings()を使い、必ず親の得意先を経由して解決させている。
 * 他社の得意先配下のIDを指定された場合は404になる。
 *
 * 一覧・詳細は独立した画面を持たず、得意先の詳細画面に表示する。
 * 権限は得意先のもの（customer.*）で判定する。
 */
class CustomerDeliveryAddressController extends Controller
{
    public function create(Customer $customer): View
    {
        Gate::authorize(PermissionCode::CustomerUpdate->value);

        return view('customers.delivery_addresses.form', [
            'customer' => $customer,
            'deliveryAddress' => new CustomerDeliveryAddress(),
        ]);
    }

    public function store(StoreCustomerDeliveryAddressRequest $request, Customer $customer): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($customer, $data, $request) {
            $deliveryAddress = new CustomerDeliveryAddress();
            $deliveryAddress->customer_id = $customer->getKey();
            $deliveryAddress->name = $data['name'];
            $deliveryAddress->address = $data['address'];
            $deliveryAddress->is_default = $request->boolean('is_default');
            $deliveryAddress->save();

            $this->keepSingleDefault($customer, $deliveryAddress);
        });

        return redirect()->route('customers.show', $customer)->with('status', '納品先を登録しました。');
    }

    public function edit(Customer $customer, CustomerDeliveryAddress $deliveryAddress): View
    {
        Gate::authorize(PermissionCode::CustomerUpdate->value);

        return view('customers.delivery_addresses.form', [
            'customer' => $customer,
            'deliveryAddress' => $deliveryAddress,
        ]);
    }

    public function update(
        UpdateCustomerDeliveryAddressRequest $request,
        Customer $customer,
        CustomerDeliveryAddress $deliveryAddress
    ): RedirectResponse {
        $data = $request->validated();

        DB::transaction(function () use ($customer, $deliveryAddress, $data, $request) {
            $deliveryAddress->name = $data['name'];
            $deliveryAddress->address = $data['address'];
            $deliveryAddress->is_default = $request->boolean('is_default');
            $deliveryAddress->save();

            $this->keepSingleDefault($customer, $deliveryAddress);
        });

        return redirect()->route('customers.show', $customer)->with('status', '納品先を更新しました。');
    }

    public function destroy(Customer $customer, CustomerDeliveryAddress $deliveryAddress): RedirectResponse
    {
        Gate::authorize(PermissionCode::CustomerDelete->value);

        $deliveryAddress->delete();

        return redirect()->route('customers.show', $customer)->with('status', '納品先を削除しました。');
    }

    /**
     * 既定納品先を同一得意先内で常に1件に保つ。
     *
     * DB制約では担保できないため業務ロジック側で行う（DB設計書の業務ルール）。
     * 一括updateではモデルイベントが発火せずh_customer_delivery_addressesに記録されないため、
     * 1件ずつ取得してsave()する。
     */
    private function keepSingleDefault(Customer $customer, CustomerDeliveryAddress $current): void
    {
        if (! $current->is_default) {
            return;
        }

        $others = $customer->deliveryAddresses()
            ->where('id', '!=', $current->getKey())
            ->where('is_default', true)
            ->get();

        foreach ($others as $other) {
            $other->is_default = false;
            $other->save();
        }
    }
}
