<?php

namespace Database\Seeders;

use App\Models\Office;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * 組織系マスタ（拠点・倉庫）の初期データを作成する。
 *
 * 会社そのものはDatabaseSeederがrawインサートで作る（最初の管理者ユーザーとの相互依存があるため）。
 * ここはAuth::setUser()済みであることを前提とし、Eloquent経由で作成して履歴を自動記録させる。
 *
 * 得意先・商品・価格・在庫は業務データのためシーダーでは作らない（画面から登録する）。
 */
class OrganizationSeeder extends Seeder
{
    public function run(): void
    {
        $office = $this->office('OF0001', '本社');

        $this->warehouse('WH0001', '本社倉庫', $office);
    }

    /**
     * 拠点を冪等に作成する。
     *
     * company_idはOfficeの$fillableに含めていない（他社IDの一括代入を防ぐため）ので、
     * firstOrCreate等の一括代入ではなく明示的に代入する。
     */
    private function office(string $code, string $name): Office
    {
        $office = Office::where('code', $code)->first() ?? new Office();

        $office->company_id = Auth::user()->company_id;
        $office->code = $code;
        $office->name = $name;
        $office->is_active = true;
        $office->save();

        return $office;
    }

    private function warehouse(string $code, string $name, Office $office): Warehouse
    {
        $warehouse = Warehouse::where('code', $code)->first() ?? new Warehouse();

        $warehouse->company_id = Auth::user()->company_id;
        $warehouse->office_id = $office->id;
        $warehouse->code = $code;
        $warehouse->name = $name;
        $warehouse->is_active = true;
        $warehouse->save();

        return $warehouse;
    }
}
