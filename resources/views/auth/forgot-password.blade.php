<x-guest-layout>
    <h1 class="text-xl font-semibold mb-4 text-center text-gray-800">パスワードをお忘れの方</h1>

    <p class="text-sm text-gray-600 mb-6">
        登録済みのメールアドレスを入力してください。パスワード再設定用のリンクを送信します。
    </p>

    @if (session('status'))
        <div class="mb-4 text-sm text-green-600">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
        @csrf

        <div>
            <label for="email" class="block text-sm font-medium text-gray-700">メールアドレス</label>
            <input id="email" type="text" inputmode="email" autocomplete="email" name="email" value="{{ old('email') }}" autofocus
                class="mt-1 block w-full rounded border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
            @error('email')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit" class="w-full bg-blue-600 text-white py-2 rounded hover:bg-blue-700">
            リセットリンクを送信
        </button>

        <div class="text-center">
            <a href="{{ route('login') }}" class="text-sm text-blue-600 hover:underline">ログイン画面に戻る</a>
        </div>
    </form>
</x-guest-layout>
