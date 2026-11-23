<x-guest-layout>
    <h1 class="text-xl font-semibold mb-6 text-center text-gray-800">ログイン</h1>

    @if (session('status'))
        <div class="mb-4 text-sm text-green-600">{{ session('status') }}</div>
    @endif

    {{-- 退職扱いになってセッションが無効化された場合などの通知（EnsureUserIsActive参照）。 --}}
    @if (session('error'))
        <div class="mb-4 text-sm text-red-600">{{ session('error') }}</div>
    @endif

    <form method="POST" action="{{ route('login.store') }}" class="space-y-4">
        @csrf

        <div>
            <label for="email" class="block text-sm font-medium text-gray-700">メールアドレス</label>
            <input id="email" type="text" inputmode="email" autocomplete="email" name="email" value="{{ old('email') }}" autofocus
                class="mt-1 block w-full rounded border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
            @error('email')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password" class="block text-sm font-medium text-gray-700">パスワード</label>
            <input id="password" type="password" name="password"
                class="mt-1 block w-full rounded border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
            @error('password')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex items-center justify-between">
            <label class="flex items-center gap-2 text-sm text-gray-600">
                <input type="checkbox" name="remember">
                ログイン状態を保持する
            </label>
            <a href="{{ route('password.request') }}" class="text-sm text-blue-600 hover:underline">
                パスワードをお忘れですか？
            </a>
        </div>

        <button type="submit" class="w-full bg-blue-600 text-white py-2 rounded hover:bg-blue-700">
            ログイン
        </button>
    </form>
</x-guest-layout>
