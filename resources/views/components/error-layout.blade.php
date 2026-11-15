{{-- エラーページ共通の枠。各ステータスのビューは見出しと本文だけを渡す。
     未ログインでも表示されるため、app-layout（ヘッダー付き）ではなく独立した最小構成にしている。 --}}
@props(['code', 'title'])

<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $code }} {{ $title }}</title>

    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css'])
    @endif

    @include('partials.form-controls-style')
</head>
<body class="min-h-screen bg-[#f5f6f8] text-[#1a1d23]">
    <div class="max-w-[860px] pt-8 pr-6 pb-16 pl-10">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">ERROR {{ $code }}</p>
        <h1 class="mb-4 text-[22px] font-bold tracking-tight">{{ $title }}</h1>

        <div class="mb-6 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <p class="text-sm text-[#565d6b]">{{ $slot }}</p>
        </div>

        <a href="{{ url('/') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">トップへ戻る</a>
    </div>
</body>
</html>
