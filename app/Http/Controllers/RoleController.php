<?php

namespace App\Http\Controllers;

use App\Enums\PermissionCode;
use App\Http\Requests\Role\StoreRoleRequest;
use App\Http\Requests\Role\UpdateRoleRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Support\ListPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class RoleController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::RoleView->value);

        $query = Role::query()->withCount('permissions');

        if ($name = trim((string) $request->query('name'))) {
            $query->where('name', 'like', "%{$name}%");
        }

        if ($request->query('type') === 'shared') {
            $query->whereNull('roles.company_id');
        } elseif ($request->query('type') === 'own') {
            $query->whereNotNull('roles.company_id');
        }

        $roles = $query->orderBy('name')->paginate(20)->withQueryString();

        // 覚えたページが削除などで最後のページを超えたら、最後のページを出す（design.html S8）。
        if ($redirect = ListPage::redirectIfBeyondLast($roles, $request)) {
            return $redirect;
        }

        return view('roles.index', ['roles' => $roles]);
    }

    public function create(): View
    {
        Gate::authorize(PermissionCode::RoleCreate->value);

        return view('roles.form', [
            'role' => new Role(),
            'resourceGroups' => PermissionCode::resourceGroups(),
            'checkedPermissionNames' => [],
        ]);
    }

    public function store(StoreRoleRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $role = new Role();
        $role->name = $data['name'];
        $role->description = $data['description'] ?? null;
        $role->company_id = Auth::user()->company_id;
        $role->save();

        $this->syncPermissions($role, $request);

        return redirect()->route('roles.show', $role)->with('status', 'ロールを登録しました。');
    }

    /**
     * 参照専用の詳細画面。更新権限が無いユーザーはこちらだけを見る。
     * 割り当て権限は、フォームと同じリソース単位（参照／編集）の粒度で表示する。
     */
    public function show(Role $role): View
    {
        Gate::authorize(PermissionCode::RoleView->value);

        return view('roles.show', [
            'role' => $role,
            'resourceGroups' => PermissionCode::resourceGroups(),
            'grantedPermissionNames' => $role->permissions()->pluck('permissions.name')->all(),
        ]);
    }

    public function edit(Role $role): View
    {
        Gate::authorize(PermissionCode::RoleUpdate->value);

        return view('roles.form', [
            'role' => $role,
            'resourceGroups' => PermissionCode::resourceGroups(),
            'checkedPermissionNames' => $role->permissions()->pluck('permissions.name')->all(),
        ]);
    }

    public function update(UpdateRoleRequest $request, Role $role): RedirectResponse
    {
        $data = $request->validated();

        $role->name = $data['name'];
        $role->description = $data['description'] ?? null;
        $role->save();

        $this->syncPermissions($role, $request);

        return redirect()->route('roles.show', $role)->with('status', 'ロールを更新しました。');
    }

    public function destroy(Role $role): RedirectResponse
    {
        Gate::authorize(PermissionCode::RoleDelete->value);

        // 全社共通ロール（company_id = NULL）は全社のユーザーに紐づくため、1社からの操作で
        // 他社の権限まで一斉に失われないよう削除を禁止する。権限の割り当て変更は可能なまま。
        if (is_null($role->company_id)) {
            return redirect()->route('roles.show', $role)
                ->with('error', '全社共通ロールは削除できません。権限の割り当て変更のみ可能です。');
        }

        $role->delete();

        return redirect()->route('roles.index')->with('status', 'ロールを削除しました。');
    }

    /**
     * 「参照」「編集（作成・更新・削除をまとめる）」チェックボックスの入力を、対応する権限コード群へ展開して同期する。
     * リソースキー・権限コードは PermissionCode::resourceGroups() の定義（信頼できる固定値）のみを見るため、
     * 送信された permissions 配列に未知のキーが混ざっていても無視される。
     */
    private function syncPermissions(Role $role, Request $request): void
    {
        $permissionsByName = Permission::pluck('id', 'name');

        $desiredNames = [];

        foreach (PermissionCode::resourceGroups() as $key => $group) {
            if ($request->boolean("permissions.{$key}.view")) {
                $desiredNames[] = $group['view']->value;
            }

            if ($group['manage'] !== [] && $request->boolean("permissions.{$key}.manage")) {
                foreach ($group['manage'] as $code) {
                    $desiredNames[] = $code->value;
                }
            }

            // 「全社管理」は自社の範囲を超える権限のため、「編集」とは独立したチェックボックスで扱う
            // （会社マスタのcompany.manage_allが該当）。
            $manageAll = $group['manage_all'] ?? [];

            if ($manageAll !== [] && $request->boolean("permissions.{$key}.manage_all")) {
                foreach ($manageAll as $code) {
                    $desiredNames[] = $code->value;
                }
            }
        }

        $desiredIds = collect($desiredNames)
            ->map(fn (string $name) => $permissionsByName[$name] ?? null)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $current = $role->permissions()->pluck('permissions.id')->all();

        foreach (array_diff($desiredIds, $current) as $permissionId) {
            RolePermission::grant($role->id, $permissionId);
        }

        foreach (array_diff($current, $desiredIds) as $permissionId) {
            RolePermission::revoke($role->id, $permissionId);
        }
    }
}
