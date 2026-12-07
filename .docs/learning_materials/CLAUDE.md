# 販売管理2 プロジェクトメモ

## 学習資料の構成
- `sales_management_roadmap.html` がトップページ（ロードマップ）。
- 各フェーズの詳細学習資料は `phase1/`, `phase2/` ... のようにフェーズごとのフォルダに格納する。
- 各フェーズフォルダ内では、トピックごとにサブフォルダを作成し、本編とドリルをまとめる。
  - 本編: `phaseX/<topic_name>/index.html`
  - ドリル: `phaseX/<topic_name>/drill.html`
- 共通スタイルはルート直下の `common.css` にまとめている（CSS変数、ヘッダー、`.cards`/`.card`、
  `.points-section`、フッターなど）。新規ページ作成時は以下を `<head>` に追加し、
  ページ固有のスタイル（タイムライン/フローダイアグラム等）のみ `<style>` に書く。
  - ルート: `<link href="common.css" rel="stylesheet">`
  - phaseX/<topic_name>/ フォルダ内: `<link href="../../common.css" rel="stylesheet">`
- ロードマップ内の各カード（`.card`）から詳細資料へリンクを張る場合は、`<div class="card">` ではなく
  `<a class="card" href="...">` を使うこと。
- 画面遷移を伴うリンク（`<a class="card">` やドリルへのリンクなど）には `target="_blank"` を付け、
  別タブで開くようにする。
- `<a class="card">` を使う際は、CSS に以下のスタイルを必ず追加し、リンクの下線・文字色を打ち消すこと
  （未追加だとリンク化したカードだけ見た目が崩れる）。

```css
a.card {
  display: block;
  text-decoration: none;
  color: inherit;
  cursor: pointer;
}
```

## ドリルの作成
- 学習資料（例: `phase1/basic_business_flow/index.html`）を新規作成する際は、対応する理解度チェックドリル
  （例: `phase1/basic_business_flow/drill.html`）も同じトピックフォルダに合わせて作成する。
- ドリルは `<details class="answer">` で解答・解説を開閉できる形式（選択式・穴埋め・自由記述）とし、
  学習資料の各セクション構成に対応付ける。
- 学習資料の本文末尾に、ドリルへのリンクカード（`<a class="card" href="drill.html">`）を追加する。
