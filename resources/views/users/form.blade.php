<x-app-layout :title="$user->exists ? 'ユーザー編集' : 'ユーザー新規登録'" :narrow="true">

    <a href="{{ $user->exists ? route('users.show', $user) : route('users.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; {{ $user->exists ? 'ユーザー詳細に戻る' : 'ユーザー一覧に戻る' }}</a>

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">認証・権限基盤 ／ ユーザー管理</p>
            <h1 class="text-[22px] font-bold tracking-tight">{{ $user->exists ? 'ユーザー編集' : 'ユーザー新規登録' }}</h1>
        </div>
        @if ($user->exists)
            @if ($user->is_active)
                <x-badge tone="teal">在籍</x-badge>
            @else
                <x-badge tone="muted">退職</x-badge>
            @endif
        @endif
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    <div class="mb-5 rounded-r-md border-l-2 border-[#b45309] bg-[#b45309]/10 px-3.5 py-2.5 text-[13px] text-[#565d6b]">
        @if ($user->exists)
            パスワード・パスワード（確認）は空欄のまま保存すると、現在のパスワードを変更しません。
        @else
            新規作成時はパスワード・パスワード（確認）の入力が必須です。
        @endif
    </div>

    <form method="POST" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}">
        @csrf
        @if ($user->exists)
            @method('PUT')
        @endif

        <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <p class="mb-4 text-[15px] font-bold">基本情報</p>

            <div class="mb-4 grid grid-cols-2 gap-4">
                <div>
                    <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">氏名 <span class="text-[#b91c1c]">*</span></label>
                    <input type="text" name="name" value="{{ old('name', $user->name) }}"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('name')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">メールアドレス <span class="text-[#b91c1c]">*</span></label>
                    <input type="text" name="email" value="{{ old('email', $user->email) }}"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('email')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="mb-4 grid grid-cols-2 gap-4">
                <div>
                    <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">
                        パスワード @unless ($user->exists)<span class="text-[#b91c1c]">*</span>@endunless
                    </label>
                    <input type="password" name="password" placeholder="変更する場合のみ入力"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('password')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">
                        パスワード（確認） @unless ($user->exists)<span class="text-[#b91c1c]">*</span>@endunless
                    </label>
                    <input type="password" name="password_confirmation" placeholder="変更する場合のみ入力"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                </div>
            </div>

            <div class="mb-4 grid grid-cols-2 gap-4">
                <div>
                    <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">退職フラグ</label>
                    @php $isSelf = $user->exists && $user->is(auth()->user()); @endphp
                    <x-checkbox-field name="is_retired" :checked="$user->exists ? ! $user->is_active : false" :disabled="$isSelf">退職済み</x-checkbox-field>
                    @if ($isSelf)
                        <p class="mt-1.5 text-xs text-[#8a90a0]">自分自身は退職扱いにできません（ログインできなくなるため）。</p>
                    @endif
                </div>
                <div>
                    <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">担当者としての計上</label>
                    <x-checkbox-field name="is_staff" :checked="(bool) $user->is_staff">担当者として計上する</x-checkbox-field>
                </div>
            </div>

            {{-- 所属会社は選択させない（自社のユーザーしか作成・編集できないため自動設定する）。 --}}
            <div>
                <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">所属拠点</label>
                <select name="office_id" class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    <option value="">（拠点に所属しない）</option>
                    @foreach ($offices as $office)
                        <option value="{{ $office->id }}" @selected((string) old('office_id', $user->office_id) === (string) $office->id)>
                            {{ $office->code }}：{{ $office->name }}@unless ($office->is_active)（無効）@endunless
                        </option>
                    @endforeach
                </select>
                @error('office_id')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="mb-6 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <p class="mb-4 text-[15px] font-bold">割り当てロール（複数選択可）</p>
            <div class="flex flex-wrap gap-4">
                @foreach ($roles as $role)
                    <x-checkbox-field name="role_ids[]" :value="$role->id" :checked="in_array($role->id, $selectedRoleIds)">{{ $role->name }}</x-checkbox-field>
                @endforeach
            </div>
            @error('role_ids')<p class="mt-2 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
            @error('role_ids.*')<p class="mt-2 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
        </div>

        {{-- 削除はユーザー詳細画面に集約している（操作の入口を1箇所にするため）。 --}}
        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#b91c1c] px-4 text-sm font-semibold text-white">保存する</button>
            <a href="{{ $user->exists ? route('users.show', $user) : route('users.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">キャンセル</a>
        </div>
    </form>
</x-app-layout>
