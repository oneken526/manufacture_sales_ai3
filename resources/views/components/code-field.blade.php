@props([
    'resource',
    'label',
    'value' => null,
    'name' => 'code',
    'canGenerate' => true,
])

@php
    $inputId = $resource.'-'.$name.'-input';
@endphp

<div>
    <label for="{{ $inputId }}" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">{{ $label }} <span class="text-[#b91c1c]">*</span></label>
    <div class="flex gap-2">
        <input type="text" id="{{ $inputId }}" name="{{ $name }}" value="{{ old($name, $value) }}"
            class="h-9 flex-1 rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
        @if ($canGenerate)
            <button type="button"
                data-code-generate
                data-code-resource="{{ $resource }}"
                data-code-target="{{ $inputId }}"
                class="inline-flex h-9 shrink-0 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">自動採番</button>
        @endif
    </div>
    @error($name)<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
</div>

{{--
    採番ボタンの共通スクリプト。イベント委譲で全ての採番ボタンを1つのハンドラで扱うため、
    コンポーネントが何個置かれても出力は1回でよい（@once）。

    ここで取得するのはあくまで候補値で、保存時に使われるのは入力欄の値。
    採番後にユーザーが手で書き換えてもよく、候補が他のユーザーと重複した場合は
    保存時にバリデーションエラーとなる。
--}}
@once
    <script>
        document.addEventListener('click', function (event) {
            const button = event.target.closest('[data-code-generate]');

            if (! button) {
                return;
            }

            const input = document.getElementById(button.dataset.codeTarget);

            if (! input) {
                return;
            }

            button.disabled = true;

            fetch('{{ route('code-numbering') }}?resource=' + encodeURIComponent(button.dataset.codeResource), {
                headers: { 'Accept': 'application/json' },
            })
                .then(function (response) {
                    if (! response.ok) {
                        throw new Error('採番に失敗しました。');
                    }

                    return response.json();
                })
                .then(function (data) {
                    input.value = data.code;
                    input.focus();
                })
                .catch(function () {
                    window.alert('コードの自動採番に失敗しました。時間をおいて再度お試しください。');
                })
                .finally(function () {
                    button.disabled = false;
                });
        });
    </script>
@endonce
