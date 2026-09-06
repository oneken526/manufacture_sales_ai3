<?php

namespace App\Models;

use App\Models\Concerns\HasHistoryLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Permission extends Model
{
    use HasHistoryLog, SoftDeletes;

    // permissionsは全社共通のマスタ（company_idを持たない）のため、company_idスコープは適用しない。

    protected $fillable = [
        'name',
        'description',
    ];

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_permissions')
            ->using(RolePermission::class);
    }

    protected function historyTable(): string
    {
        return 'h_permissions';
    }

    protected function historyForeignKey(): array
    {
        return ['permission_id' => $this->getKey()];
    }

    protected function historySnapshot(): array
    {
        return [
            'name' => $this->name,
            'description' => $this->description,
        ];
    }
}
