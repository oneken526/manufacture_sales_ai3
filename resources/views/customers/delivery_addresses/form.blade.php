<x-app-layout :title="$deliveryAddress->exists ? '納品先編集' : '納品先新規登録'" :narrow="true">

    <a href="{{ route('customers.show', $customer) }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 得意先詳細に戻る</a>

    <div class="mb-4">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">マスタ管理 ／ 得意先マスタ ／ 納品先</p>
        <h1 class="text-[22px] font-bold tracking-tight">{{ $deliveryAddress->exists ? '納品先編集' : '納品先新規登録' }}</h1>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    <div class="mb-5 rounded-r-md border-l-2 border-[#b45309] bg-[#b45309]/10 px-3.5 py-2.5 text-[13px] text-[#565d6b]">
        得意先「{{ $customer->code }}：{{ $customer->name }}」の納品先を登録します。既定納品先は1件だけ設定でき、他の納品先を既定にすると現在の既定は自動で解除されます。
    </div>

    <form method="POST" action="{{ $deliveryAddress->exists ? route('customers.delivery-addresses.update', [$customer, $deliveryAddress]) : route('customers.delivery-addresses.store', $customer) }}">
        @csrf
        @if ($deliveryAddress->exists)
            @method('PUT')
        @endif

        <div class="mb-6 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <p class="mb-4 text-[15px] font-bold">納品先情報</p>

            <div class="mb-4">
                <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">納品先名 <span class="text-[#b91c1c]">*</span></label>
                <input type="text" name="name" value="{{ old('name', $deliveryAddress->name) }}" placeholder="例：〇〇株式会社 大阪支店"
                    class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                @error('name')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
            </div>

            <div class="mb-4">
                <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">納品先住所 <span class="text-[#b91c1c]">*</span></label>
                <input type="text" name="address" value="{{ old('address', $deliveryAddress->address) }}"
                    class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                @error('address')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
            </div>

            <div>
                <p class="mb-2 text-[13px] font-semibold text-[#565d6b]">区分</p>
                <div class="flex flex-wrap gap-4">
                    <x-checkbox-field name="is_default" :checked="(bool) old('is_default', $deliveryAddress->is_default)">既定の納品先にする</x-checkbox-field>
                </div>
            </div>
        </div>

        {{-- 削除は得意先詳細画面の納品先一覧に集約している（操作の入口を1箇所にするため）。 --}}
        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#b91c1c] px-4 text-sm font-semibold text-white">保存する</button>
            <a href="{{ route('customers.show', $customer) }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">キャンセル</a>
        </div>
    </form>
</x-app-layout>
