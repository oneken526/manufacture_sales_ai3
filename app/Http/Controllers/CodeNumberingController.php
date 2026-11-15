<?php

namespace App\Http\Controllers;

use App\Enums\PermissionCode;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Office;
use App\Models\Product;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * マスタの業務コードの「自動採番」ボタンが呼ぶエンドポイント。
 *
 * 5つのマスタで同じ仕組みを使うため、マスタごとにコントローラーを作らず1箇所へ集約する
 * （coding_plan フェーズ1の注意点）。フェーズ2以降のマスタは下のマップへ1行足すだけでよい。
 *
 * 返すのはあくまで候補値であり、保存時に使われるのは画面の入力値。一意性の最終的な担保は
 * DBの複合ユニーク制約とバリデーションで行う。
 */
class CodeNumberingController extends Controller
{
    /**
     * 採番できるマスタのホワイトリスト。
     * リクエストの文字列からクラスを組み立てず、この定義にあるものだけを扱う。
     *
     * @return array<string, array{class: class-string, permission: PermissionCode}>
     */
    private function resources(): array
    {
        return [
            'company' => ['class' => Company::class, 'permission' => PermissionCode::CompanyManageAll],
            'office' => ['class' => Office::class, 'permission' => PermissionCode::OfficeCreate],
            'warehouse' => ['class' => Warehouse::class, 'permission' => PermissionCode::WarehouseCreate],
            'customer' => ['class' => Customer::class, 'permission' => PermissionCode::CustomerCreate],
            'product' => ['class' => Product::class, 'permission' => PermissionCode::ProductCreate],
        ];
    }

    public function __invoke(Request $request): JsonResponse
    {
        $resources = $this->resources();
        $key = (string) $request->query('resource');

        if (! isset($resources[$key])) {
            abort(404);
        }

        // 採番候補を取得できるのは、そのマスタを作成できる権限を持つユーザーだけ。
        Gate::authorize($resources[$key]['permission']->value);

        /** @var class-string<\Illuminate\Database\Eloquent\Model> $modelClass */
        $modelClass = $resources[$key]['class'];

        return response()->json(['code' => $modelClass::generateNextCode()]);
    }
}
