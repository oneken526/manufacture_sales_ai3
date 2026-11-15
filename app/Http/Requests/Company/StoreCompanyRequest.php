<?php

namespace App\Http\Requests\Company;

use App\Enums\PermissionCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCompanyRequest extends FormRequest
{
    /**
     * 会社の新規作成は自社スコープに存在しない操作のため、全社管理権限を持つ場合のみ許可する。
     */
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::CompanyManageAll->value);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'code' => '会社コード',
            'name' => '会社名',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // 会社コードはシステム全体で一意。削除済みの行も含めて重複を許さない
            // （コードを再利用すると過去の伝票が指すコードと衝突するため）。
            'code' => ['required', 'string', 'max:20', Rule::unique('companies', 'code')],
            'name' => ['required', 'string', 'max:100'],
            'is_group_company' => ['boolean'],
            // 画面が送るのは「無効にする」チェックボックス（is_inactive）。
            'is_inactive' => ['boolean'],
        ];
    }
}
