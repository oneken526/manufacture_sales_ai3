<?php

namespace App\Http\Controllers;

use App\Enums\PermissionCode;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Models\Office;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Support\ListPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::UserView->value);

        // 自社への絞り込みはBelongsToCompanyのグローバルスコープが自動で行う。
        $query = User::query()->with('roles');

        if ($name = trim((string) $request->query('name'))) {
            $query->where('name', 'like', "%{$name}%");
        }

        if ($email = trim((string) $request->query('email'))) {
            $query->where('email', 'like', "%{$email}%");
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->query('is_active') === '1');
        }

        $users = $query->orderBy('id')->paginate(20)->withQueryString();

        // 覚えたページが削除などで最後のページを超えたら、最後のページを出す（design.html S8）。
        if ($redirect = ListPage::redirectIfBeyondLast($users, $request)) {
            return $redirect;
        }

        return view('users.index', ['users' => $users]);
    }

    public function create(): View
    {
        Gate::authorize(PermissionCode::UserCreate->value);

        return view('users.form', [
            'user' => new User(),
            'roles' => $this->availableRoles(),
            'selectedRoleIds' => [],
            'offices' => Office::selectable()->orderBy('code')->get(),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $user = new User();
        $user->name = $data['name'];
        $user->email = $data['email'];
        $user->password = $data['password'];
        $user->company_id = Auth::user()->company_id;
        $user->is_active = ! $request->boolean('is_retired');
        $user->is_staff = $request->boolean('is_staff');
        $user->office_id = $data['office_id'] ?? null;
        $user->save();

        $this->syncRoles($user, $data['role_ids'] ?? []);

        return redirect()->route('users.show', $user)->with('status', 'ユーザーを登録しました。');
    }

    /**
     * 参照専用の詳細画面。更新権限が無いユーザーはこちらだけを見る。
     */
    public function show(User $user): View
    {
        Gate::authorize(PermissionCode::UserView->value);

        return view('users.show', [
            'user' => $user,
            'roleNames' => $user->roles()->orderBy('name')->pluck('roles.name')->all(),
        ]);
    }

    public function edit(User $user): View
    {
        Gate::authorize(PermissionCode::UserUpdate->value);

        return view('users.form', [
            'user' => $user,
            'roles' => $this->availableRoles(),
            'selectedRoleIds' => $user->roles()->pluck('roles.id')->all(),
            'offices' => Office::selectable($user->office_id)->orderBy('code')->get(),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();

        // 自分を退職扱いにするとログインできなくなり、UIからの復旧手段が無い
        // （is_active=falseはパスワードリセットも拒否され、シーダー再実行もemail重複で失敗する）。
        if ($user->is($request->user()) && $request->boolean('is_retired')) {
            return redirect()->route('users.edit', $user)
                ->with('error', '自分自身を退職扱いにはできません。ログインできなくなるため、他の管理者に操作を依頼してください。')
                ->withInput();
        }

        $user->name = $data['name'];
        $user->email = $data['email'];
        $user->is_active = ! $request->boolean('is_retired');
        $user->is_staff = $request->boolean('is_staff');
        $user->office_id = $data['office_id'] ?? null;

        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }

        $user->save();

        $this->syncRoles($user, $data['role_ids'] ?? []);

        return redirect()->route('users.show', $user)->with('status', 'ユーザーを更新しました。');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        Gate::authorize(PermissionCode::UserDelete->value);

        // 自分を削除するとログインできなくなり、UIからの復旧手段が無い（update()のコメント参照）。
        if ($user->is($request->user())) {
            return redirect()->route('users.show', $user)
                ->with('error', '自分自身は削除できません。ログインできなくなるため、他の管理者に操作を依頼してください。');
        }

        $user->delete();

        return redirect()->route('users.index')->with('status', 'ユーザーを削除しました。');
    }

    /**
     * @return \Illuminate\Support\Collection<int, Role>
     */
    private function availableRoles()
    {
        return Role::orderBy('name')->get();
    }

    /**
     * @param  array<int, int|string>  $roleIds
     */
    private function syncRoles(User $user, array $roleIds): void
    {
        $roleIds = array_map('intval', $roleIds);
        $current = $user->roles()->pluck('roles.id')->all();

        foreach (array_diff($roleIds, $current) as $roleId) {
            UserRole::grant($user->id, $roleId);
        }

        foreach (array_diff($current, $roleIds) as $roleId) {
            UserRole::revoke($user->id, $roleId);
        }
    }
}
