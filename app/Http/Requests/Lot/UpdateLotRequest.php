<?php

namespace App\Http\Requests\Lot;

use App\Enums\PermissionCode;
use App\Models\Lot;
use Illuminate\Foundation\Http\FormRequest;

/**
 * ロットの期限の訂正（004a design_inventory.html「ロット詳細・期限の訂正」）。
 * 商品・ロット番号は送らせず、直せない。
 */
class UpdateLotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::InventoryUpdate->value);
    }

    protected function prepareForValidation(): void
    {
        foreach (['expiry_date', 'manufactured_date'] as $key) {
            if ($this->input($key) === '') {
                $this->merge([$key => null]);
            }
        }
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'expiry_date' => '賞味期限',
            'manufactured_date' => '製造日',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $lot = $this->route('lot');
        $expiryRequired = $lot instanceof Lot && (bool) $lot->product?->expiry_required;

        $expiryRules = [$expiryRequired ? 'required' : 'nullable', 'date'];

        // 製造日は賞味期限より後にできない（design.html S5）。製造日が空のときは比べない。
        if ($this->filled('manufactured_date') && strtotime((string) $this->input('manufactured_date')) !== false) {
            $expiryRules[] = 'after_or_equal:manufactured_date';
        }

        return [
            // 商品が期限の必須なら必須（design.html S5）。
            'expiry_date' => $expiryRules,
            'manufactured_date' => ['nullable', 'date', 'before_or_equal:today'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'expiry_date.required' => 'この商品は賞味期限の入力が必要です。',
            'expiry_date.after_or_equal' => '賞味期限は製造日以降の日付にしてください。',
            'manufactured_date.before_or_equal' => '製造日は今日以前の日付にしてください。',
        ];
    }
}
