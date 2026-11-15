{{-- ボタン・チェックボックス・ラジオボタンの共通スタイル。app-layout/guest-layoutの両方から読み込む。
     docs/mock-common.cssと同じ見た目に揃える（.claude/design-standards.md参照）。 --}}
<style>
    button {
        cursor: pointer;
    }

    /* チェックボックス・ラジオボタンを包む<label>もクリック領域なのでポインターカーソルにする */
    label:has(> input[type="checkbox"]),
    label:has(> input[type="radio"]) {
        cursor: pointer;
    }

    input[type="checkbox"],
    input[type="radio"] {
        appearance: none;
        -webkit-appearance: none;
        box-sizing: border-box;
        flex-shrink: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 20px;
        height: 20px;
        margin: 0;
        border: 2px solid #c0c4cc;
        background-color: #ffffff;
        cursor: pointer;
        transition: background-color 0.15s, border-color 0.15s;
    }

    input[type="checkbox"] {
        border-radius: 5px;
    }

    input[type="checkbox"]:checked {
        background-color: #2563eb;
        border-color: #2563eb;
        /* チェックマークはSVGで描画する（回転させたborderでの手作りは中心がずれやすいため使わない） */
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='none' stroke='%23ffffff' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='3.5 8.5 6.5 11.5 12.5 4.5'/%3E%3C/svg%3E");
        background-repeat: no-repeat;
        background-position: center;
        background-size: 13px 13px;
    }

    input[type="radio"] {
        border-radius: 999px;
    }

    input[type="radio"]:checked {
        border-color: #2563eb;
    }

    input[type="radio"]:checked::after {
        content: "";
        width: 10px;
        height: 10px;
        border-radius: 999px;
        background-color: #2563eb;
    }
</style>
