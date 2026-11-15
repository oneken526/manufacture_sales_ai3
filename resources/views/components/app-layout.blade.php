@php
    $currentUser = auth()->user();
    $roleNames = $currentUser?->roles->pluck('name')->implode('、');
    $menuGroups = \App\Support\SideMenu::groups();
@endphp

<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? config('app.name', 'Laravel') }}</title>

    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        {{-- app.jsはAlpine.jsを起動する（003で導入。design.html D10）。明細行の動的な追加・削除に使う。 --}}
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif

    @include('partials.form-controls-style')

    <style>
        /* ヘッダーの高さ。ヘッダー・サイドメニューの固定位置・本文の最低の高さが同じ値を使うため1か所で持つ。 */
        :root {
            --app-header-height: 49px;
        }

        /* Alpine.jsのx-cloak。初期化が終わるまで要素を隠し、非表示にしたい要素が一瞬見えるのを防ぐ
           （Alpineがこの属性を外した時点で表示される。003で導入）。 */
        [x-cloak] {
            display: none !important;
        }

        /* サイドメニューの開閉。summaryの既定マーカーを消し、自前の三角形で開閉状態を示す。 */
        .side-menu-group > summary {
            list-style: none;
            cursor: pointer;
        }

        .side-menu-group > summary::-webkit-details-marker {
            display: none;
        }

        .side-menu-group > summary .side-menu-caret {
            transition: transform 0.15s ease;
        }

        .side-menu-group[open] > summary .side-menu-caret {
            transform: rotate(90deg);
        }
    </style>
</head>
<body class="min-h-screen bg-[#f5f6f8] text-[#1a1d23]">
    {{-- 画面をスクロールしてもログイン情報とログアウトを見失わないよう、上部に固定する。
         重なり順はコンボボックスの候補リスト（z-50）より下にする。 --}}
    <header class="sticky top-0 z-40 flex h-[var(--app-header-height)] items-center justify-between border-b border-[#c0c4cc] bg-white px-10">
        <a href="{{ route('home') }}" class="text-sm font-semibold">{{ config('app.name', 'Laravel') }}</a>
        <div class="flex items-center gap-4">
            {{-- 業務メニューはすべてサイドメニューに置く。ヘッダーはログイン情報とログアウトのみ。 --}}
            <p class="m-0 text-sm text-[#565d6b]">
                {{ $currentUser?->name }}@if ($roleNames)（{{ $roleNames }}）@endif
            </p>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="text-sm text-[#565d6b] hover:underline">ログアウト</button>
            </form>
        </div>
    </header>

    <div class="flex min-h-[calc(100vh-var(--app-header-height))] items-stretch">
        {{-- サイドメニューもスクロールしても残るよう、ヘッダーの直下に固定する。高さを画面に合わせ、
             メニューが画面に収まらない場合はメニューの中だけをスクロールさせる。 --}}
        <aside class="sticky top-[var(--app-header-height)] h-[calc(100vh-var(--app-header-height))] w-[220px] shrink-0 self-start overflow-y-auto border-r border-[#c0c4cc] bg-white py-5">
            <nav class="flex flex-col gap-1">
                @foreach ($menuGroups as $group)
                    <details class="side-menu-group" data-side-menu-group="{{ $group['label'] }}"
                        @if ($group['expanded']) open data-side-menu-active="1" @endif>
                        <summary class="flex items-center gap-1.5 px-5 py-2 text-[13px] font-semibold text-[#565d6b]">
                            <span class="side-menu-caret text-[10px] text-[#8a90a0]">▶</span>
                            {{ $group['label'] }}
                        </summary>
                        <div class="flex flex-col">
                            @foreach ($group['items'] as $item)
                                <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif
                                    @class([
                                        'block py-2 pl-10 pr-5 text-sm',
                                        'bg-[#2563eb]/8 font-semibold text-[#2563eb]' => $item['active'],
                                        'text-[#1a1d23] hover:bg-[#f5f6f8]' => ! $item['active'],
                                    ])>{{ $item['label'] }}</a>
                            @endforeach
                        </div>
                    </details>
                @endforeach
            </nav>
        </aside>

        <main class="min-w-0 flex-1">
            {{-- コンテンツの最大幅は全画面 1280px（.claude/design-standards.md）。左寄せで、左を右より広く空ける。
                 幅はここだけで持ち、各画面には書かない（2026-10-12 ユーザー判断で全画面を統一）。
                 入力欄の少ない入力フォームは :narrow="true" を渡し、本文を 860px に抑える（入力欄が横に間延びしないように）。 --}}
            <div class="max-w-[1280px] pt-8 pr-6 pb-16 pl-10">
                @if ($narrow ?? false)
                    <div class="max-w-[860px]">
                        {{ $slot }}
                    </div>
                @else
                    {{ $slot }}
                @endif
            </div>
        </main>
    </div>

    {{--
        グループの開閉状態をブラウザに保存する。現在表示中の画面を含むグループは
        サーバー側で開いた状態にしているため、その分は保存値より優先する。
    --}}
    <script>
        (function () {
            const storageKey = 'side-menu-collapsed-groups';

            function readCollapsed() {
                try {
                    return JSON.parse(window.localStorage.getItem(storageKey)) || [];
                } catch (e) {
                    return [];
                }
            }

            const collapsed = readCollapsed();

            document.querySelectorAll('[data-side-menu-group]').forEach(function (group) {
                const label = group.dataset.sideMenuGroup;

                // 現在表示中の画面を含むグループは常に開いたままにする（保存値より優先）。
                // それ以外は「閉じた」と記録されていなければ開く（初回訪問時は全て開いた状態）。
                if (group.dataset.sideMenuActive !== '1') {
                    group.open = collapsed.indexOf(label) === -1;
                }

                group.addEventListener('toggle', function () {
                    const current = readCollapsed();
                    const index = current.indexOf(label);

                    if (group.open && index !== -1) {
                        current.splice(index, 1);
                    } else if (! group.open && index === -1) {
                        current.push(label);
                    }

                    try {
                        window.localStorage.setItem(storageKey, JSON.stringify(current));
                    } catch (e) {
                        // プライベートモード等で保存できない場合は開閉状態を保持しないだけとする。
                    }
                });
            });

            // メニューが画面に収まらずメニューの中がスクロールする場合も、表示中の画面の項目が見えるようにする
            // （サイドメニューは画面に固定しているため、下の方の項目は開いた時点では隠れている）。
            const current = document.querySelector('aside [aria-current="page"]');

            if (current) {
                const aside = current.closest('aside');
                const overflow = current.getBoundingClientRect().bottom - aside.getBoundingClientRect().bottom;

                if (overflow > 0) {
                    aside.scrollTop += overflow + 20;
                }
            }
        })();
    </script>
</body>
</html>
