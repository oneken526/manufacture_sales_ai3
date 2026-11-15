<?php

namespace App\Http\Controllers;

use App\Enums\PermissionCode;
use App\Models\Permission;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PermissionController extends Controller
{
    /**
     * 参照専用。UIからの新規作成・編集・削除は行わない。
     */
    public function index(): View
    {
        Gate::authorize(PermissionCode::PermissionView->value);

        $permissions = Permission::with('roles')->orderBy('name')->get();

        return view('permissions.index', ['permissions' => $permissions]);
    }
}
