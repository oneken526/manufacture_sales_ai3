{{-- 価格の新規登録（1件ずつ）。編集は同じ得意先・商品の価格をまとめて直す prices/edit で行う（2026-11-07 ユーザー判断）。 --}}
<x-app-layout title="価格新規登録" :narrow="true">

    <a href="{{ route('prices.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 価格一覧に戻る</a>

    <div class="mb-4">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">マスタ管理 ／ 価格マスタ</p>
        <h1 class="text-[22px] font-bold tracking-tight">価格新規登録</h1>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    <div class="mb-5 rounded-r-md border-l-2 border-[#b45309] bg-[#b45309]/10 px-3.5 py-2.5 text-[13px] text-[#565d6b]">
        得意先を選ばない場合は「全得意先共通価格」になります。新規登録の価格は無期限です。同じ得意先・商品の価格を足す（値上げ・期間限定の価格など）ときは、その価格の編集画面で行を追加してください（適用終了日は自動で決まります）。対象日の単価は「得意先別 → 全得意先共通」の順で優先されます。
    </div>

    <form method="POST" action="{{ route('prices.store') }}">
        @csrf

        <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <p class="mb-4 text-[15px] font-bold">適用対象</p>

            <div class="mb-4">
                <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">得意先</label>
                <select name="customer_id" class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    <option value="">（全得意先共通）</option>
                    @foreach ($customers as $customer)
                        @php
                            $customerLabel = $customer->code.'：'.$customer->name.($customer->is_active ? '' : '（無効）');
                        @endphp
                        <option value="{{ $customer->id }}" @selected((string) old('customer_id', $price->customer_id) === (string) $customer->id)>{{ $customerLabel }}</option>
                    @endforeach
                </select>
                @error('customer_id')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">商品 <span class="text-[#b91c1c]">*</span></label>
                <select name="product_id" class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    <option value="">（選択してください）</option>
                    @foreach ($products as $product)
                        {{-- ディレクティブを連続させるとBladeのパースが崩れるため、ラベルはここで組み立てる。 --}}
                        @php
                            $productLabel = $product->code.'：'.$product->name;

                            if ($product->standard_price !== null) {
                                $productLabel .= '（標準単価 '.number_format((float) $product->standard_price).'円）';
                            }

                            if (! $product->is_active) {
                                $productLabel .= '（販売終了）';
                            }
                        @endphp
                        <option value="{{ $product->id }}" @selected((string) old('product_id', $price->product_id) === (string) $product->id)>{{ $productLabel }}</option>
                    @endforeach
                </select>
                @error('product_id')
                    <p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>
                    {{-- すでに価格がある得意先・商品で止めたときは、その価格の編集画面へ案内する（2026-11-07 ユーザー判断）。 --}}
                    @if ($message === \App\Http\Requests\Price\StorePriceRequest::EXISTS_MESSAGE && $existingPriceId)
                        <a href="{{ route('prices.edit', $existingPriceId) }}" class="mt-1 inline-block text-xs text-[#2563eb] hover:underline">この得意先・商品の価格の編集画面を開く</a>
                    @endif
                @enderror
            </div>
        </div>

        <div class="mb-6 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <p class="mb-4 text-[15px] font-bold">単価・適用開始日</p>

            <div class="mb-4">
                <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">単価 <span class="text-[#b91c1c]">*</span></label>
                {{-- 吹き出しで止めないため step="any" で min は付けない。正しさは保存のときにサーバーが確かめる。 --}}
                <input type="number" name="unit_price" step="any" value="{{ old('unit_price', $price->unit_price) }}"
                    class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                @error('unit_price')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
            </div>

            {{-- 適用終了日の欄は持たない。新規登録は無期限（2026-11-07 ユーザー判断）。 --}}
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">適用開始日 <span class="text-[#b91c1c]">*</span></label>
                    <input type="date" name="valid_from" value="{{ old('valid_from', $price->valid_from?->format('Y-m-d')) }}"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    <p class="mt-1.5 text-xs text-[#8a90a0]">新規登録の価格は無期限です。</p>
                    @error('valid_from')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>

            {{-- 優先順位は画面から入力させず、得意先の指定有無から自動で決める（spec S5）。 --}}
            <p class="mt-4 text-xs text-[#8a90a0]">優先順位は自動で設定されます（得意先を指定した個別価格＝{{ \App\Models\Price::PRIORITY_CUSTOMER }}／全得意先共通＝{{ \App\Models\Price::PRIORITY_SHARED }}）。</p>
        </div>

        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#b91c1c] px-4 text-sm font-semibold text-white">保存する</button>
            <a href="{{ route('prices.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">キャンセル</a>
        </div>
    </form>
</x-app-layout>
