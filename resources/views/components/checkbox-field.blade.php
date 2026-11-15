{{-- チェックボックス1つ分の共通部品。design-standards.mdの「<label>でテキストごと包む」「高さ36px」を
     この1箇所で担保し、呼び出し側では<input>のサイズ指定等を書かない。

     name: HTMLのname属性。"is_staff"（単一）・"role_ids[]"（複数選択）・"permissions[user][view]"（ネスト）に対応する。
     value: 送信値。単一のON/OFFなら既定の"1"のままでよい。複数選択では選択肢のIDを渡す。
     checked: 初回表示時にチェックを付けるか（DBの現在値）。エラー再表示時はここではなくold()を見る。 --}}
@props([
    'name',
    'value' => '1',
    'checked' => false,
    'disabled' => false,
])

@php
    // HTMLのname属性をold()用のドット記法キーへ変換する。
    //   "is_staff"                → "is_staff"
    //   "role_ids[]"              → "role_ids"
    //   "permissions[user][view]" → "permissions.user.view"
    $oldKey = str_replace(['[]', '][', '[', ']'], ['', '.', '.', ''], $name);

    // 未チェックのチェックボックスはPOSTされないため、old($key, 既定値)と書くと
    // 「利用者がOFFにした」場合まで既定値へ戻ってしまう（外したチェックが復活する）。
    // 直前の送信入力がフラッシュされているか（＝バリデーションエラー後の再表示か）を
    // session()->hasOldInput()で判定し、再表示時はold()の値だけを見る。
    if (session()->hasOldInput()) {
        $old = old($oldKey);

        $isChecked = is_array($old)
            ? in_array((string) $value, array_map('strval', $old), true)
            : (string) $old === (string) $value;
    } else {
        $isChecked = (bool) $checked;
    }
@endphp

{{-- disabled のチェックボックスはPOSTされないため、サーバー側では「OFF」として扱われる。
     UIでの無効化は誤操作を減らすための補助であり、可否の判定はコントローラー側を正とすること。 --}}
<label {{ $attributes->merge(['class' => 'flex h-9 items-center gap-2 text-sm'.($disabled ? ' cursor-not-allowed opacity-50' : '')]) }}>
    <input type="checkbox" name="{{ $name }}" value="{{ $value }}" @checked($isChecked) @disabled($disabled)>
    {{ $slot }}
</label>
