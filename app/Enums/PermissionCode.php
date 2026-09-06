<?php

namespace App\Enums;

/**
 * 権限コードの一覧。命名規則は `{リソース}.{操作}`。
 *
 * ここではコード側を正とし、PermissionSeederでpermissionsテーブルへ同期する。
 * 002以降で使う権限コードは、各グループの実装時にこのenumへ追加する
 * （001の時点では先回りして定義しない）。
 */
enum PermissionCode: string
{
    case UserView = 'user.view';
    case UserCreate = 'user.create';
    case UserUpdate = 'user.update';
    case UserDelete = 'user.delete';

    case RoleView = 'role.view';
    case RoleCreate = 'role.create';
    case RoleUpdate = 'role.update';
    case RoleDelete = 'role.delete';

    case PermissionView = 'permission.view';

    public function description(): string
    {
        return match ($this) {
            self::UserView => 'ユーザーの参照',
            self::UserCreate => 'ユーザーの新規作成',
            self::UserUpdate => 'ユーザーの更新',
            self::UserDelete => 'ユーザーの削除',
            self::RoleView => 'ロールの参照',
            self::RoleCreate => 'ロールの新規作成',
            self::RoleUpdate => 'ロールの更新',
            self::RoleDelete => 'ロールの削除',
            self::PermissionView => '権限一覧の参照',
        };
    }
}
