<?php

namespace App\Http\Requests\Company;

use App\Enums\PermissionCode;
use App\Models\Company;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCompanyRequest extends FormRequest
{
    /**
     * 自社の編集はcompany.manage、他社（＝自社以外）の編集はcompany.manage_allを要求する。
     * 全社管理権限があれば自社も編集できる。
     */
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        if ($user->can(PermissionCode::CompanyManageAll->value)) {
            return true;
        }

        $company = $this->route('company');

        return $company instanceof Company
            && $company->getKey() === $user->company_id
            && $user->can(PermissionCode::CompanyManage->value);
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
            'code' => [
                'required',
                'string',
                'max:20',
                Rule::unique('companies', 'code')->ignore($this->route('company')),
            ],
            'name' => ['required', 'string', 'max:100'],
            'is_group_company' => ['boolean'],
            // 画面が送るのは「無効にする」チェックボックス（is_inactive）。
            'is_inactive' => ['boolean'],
        ];
    }
}
