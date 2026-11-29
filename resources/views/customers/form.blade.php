<x-app-layout :title="$customer->exists ? '得意先編集' : '得意先新規登録'" :narrow="true">

    <a href="{{ $customer->exists ? route('customers.show', $customer) : route('customers.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; {{ $customer->exists ? '得意先詳細に戻る' : '得意先一覧に戻る' }}</a>

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">マスタ管理 ／ 得意先マスタ</p>
            <h1 class="text-[22px] font-bold tracking-tight">{{ $customer->exists ? '得意先編集' : '得意先新規登録' }}</h1>
        </div>
        @if ($customer->exists)
            @if ($customer->is_active)
                <x-badge tone="teal">有効</x-badge>
            @else
                <x-badge tone="muted">無効</x-badge>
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
        @if ($customer->exists)
            得意先コードはあらゆる伝票・集計から参照される中心的な識別子です。変更すると影響範囲が非常に広いため、安易に変更しないでください。
        @else
            所属会社はログイン中のユーザーの会社が自動で設定されます。納品先は登録後、得意先詳細画面から追加できます。
        @endif
    </div>

    <form method="POST" action="{{ $customer->exists ? route('customers.update', $customer) : route('customers.store') }}">
        @csrf
        @if ($customer->exists)
            @method('PUT')
        @endif

        <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <p class="mb-4 text-[15px] font-bold">基本情報</p>

            <div class="mb-4 grid grid-cols-2 gap-4">
                <x-code-field resource="customer" label="得意先コード" :value="$customer->code" />
                <div>
                    <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">得意先名 <span class="text-[#b91c1c]">*</span></label>
                    <input type="text" name="name" value="{{ old('name', $customer->name) }}"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('name')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>

            <div>
                <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">住所（請求先住所）</label>
                <input type="text" name="address" value="{{ old('address', $customer->address) }}"
                    class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                @error('address')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <p class="mb-1 text-[15px] font-bold">取引条件</p>
            <p class="mb-4 text-xs text-[#8a90a0]">与信限度額は受注時の与信チェック、締め日・支払条件は請求書の発行タイミングと回収予定日の算出に使います。</p>

            <div class="mb-4 grid grid-cols-2 gap-4">
                {{-- ブラウザの吹き出しで止めないよう step="any" にし、min は付けない（0以上・小数2桁まではサーバーで確かめる）。 --}}
                <div>
                    <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">与信限度額</label>
                    <input type="number" name="credit_limit" step="any" value="{{ old('credit_limit', $customer->credit_limit) }}"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('credit_limit')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">締め日</label>
                    <select name="closing_day" class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                        <option value="">（未設定）</option>
                        @foreach (\App\Enums\ClosingDay::options() as $value => $label)
                            <option value="{{ $value }}" @selected((string) old('closing_day', $customer->closing_day) === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('closing_day')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">支払条件</label>
                    <input type="text" name="payment_terms" value="{{ old('payment_terms', $customer->payment_terms) }}" placeholder="例：翌月末現金"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('payment_terms')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">端数処理方式 <span class="text-[#b91c1c]">*</span></label>
                    <select name="rounding_method" class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                        @foreach (\App\Enums\RoundingMethod::options() as $value => $label)
                            <option value="{{ $value }}" @selected((string) old('rounding_method', $customer->rounding_method?->value ?? \App\Enums\RoundingMethod::Round->value) === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1.5 text-xs text-[#8a90a0]">消費税額の計算で、税率ごとの合計に対して1回だけ適用します。</p>
                    @error('rounding_method')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>

            {{-- 既定の出荷倉庫（004b design.html S3）。受注の入力で得意先を選ぶと、受注の出荷倉庫の初期値に入る。
                 選択肢は有効な通常の倉庫（不良品の倉庫は出さない）。保存済みの倉庫を無効にした場合はそれも残す。 --}}
            <div class="mt-4 grid grid-cols-2 gap-4">
                <div>
                    <label for="default-warehouse-id" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">既定の出荷倉庫</label>
                    <select id="default-warehouse-id" name="default_warehouse_id" class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                        <option value="">（指定しない）</option>
                        @foreach ($warehouseOptions as $warehouse)
                            <option value="{{ $warehouse->id }}" @selected((string) old('default_warehouse_id', $customer->default_warehouse_id) === (string) $warehouse->id)>{{ \App\Support\OptionLabel::of($warehouse) }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1.5 text-xs text-[#8a90a0]">受注の入力で、出荷倉庫の初期値として入ります。</p>
                    @error('default_warehouse_id')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <div class="mb-6 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <p class="mb-2 text-[13px] font-semibold text-[#565d6b]">区分</p>
            <div class="flex flex-wrap gap-4">
                <x-checkbox-field name="is_group_company" :checked="(bool) old('is_group_company', $customer->is_group_company)">グループ会社として扱う</x-checkbox-field>
                <x-checkbox-field name="is_inactive" :checked="$customer->exists ? ! $customer->is_active : false">無効にする</x-checkbox-field>
            </div>
            <p class="mt-2 text-xs text-[#8a90a0]">グループ会社として扱う得意先との取引は、会社間取引（内部取引）の判定対象になります。</p>
        </div>

        {{-- 削除は得意先詳細画面に集約している（操作の入口を1箇所にするため）。 --}}
        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#b91c1c] px-4 text-sm font-semibold text-white">保存する</button>
            <a href="{{ $customer->exists ? route('customers.show', $customer) : route('customers.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">キャンセル</a>
        </div>
    </form>
</x-app-layout>
