<x-app-layout title="ホーム">

    <div class="mb-6">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">認証・権限基盤 ／ ホーム</p>
        <h1 class="text-[22px] font-bold tracking-tight">ようこそ、{{ auth()->user()->name }} さん</h1>
    </div>

    <div class="rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-4 text-[15px] font-bold">ログイン情報</p>

        <div class="grid grid-cols-2 gap-x-4 gap-y-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">氏名</p>
                <p class="text-sm">{{ auth()->user()->name }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">メールアドレス</p>
                <p class="text-sm">{{ auth()->user()->email }}</p>
            </div>
        </div>
    </div>
</x-app-layout>
