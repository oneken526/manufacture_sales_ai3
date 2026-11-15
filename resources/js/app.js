import Alpine from 'alpinejs';
import sort from '@alpinejs/sort';
import combobox from './combobox';
import priceRows from './price-rows';
import searchPanel from './search-panel';

/*
 * Alpine.jsの起動（design.html D10）。
 *
 * 明細行の動的な追加・削除と、行金額・小計の即時表示に使う。
 * 画面上の自動計算は表示プレビューに限定し、税率ごとの集計・消費税・端数処理を含む
 * 正式な金額は必ずサーバー側（App\Services\AmountCalculator）が計算して保存する。
 * JS側に計算ロジックを複製しない（000のS5）。
 *
 * 既存のインラインスクリプト2件（サイドメニューの開閉・コードの自動採番）は動作確認済みのため
 * 移植しない。新規に書く動的処理からAlpineで統一する。
 */
window.Alpine = Alpine;

// 明細の行をハンドルのドラッグで並べ替える（x-sort。2026-11-02 ユーザー依頼）。Alpine 公式のプラグインで、
// 中で SortableJS を使う。自前でドラッグ＆ドロップを書くより短く、タッチ操作にも対応する。
Alpine.plugin(sort);

// 得意先・商品など件数の多い選択肢を、コード・名称の一部で絞り込んで選ぶ入力欄（x-combobox）。
Alpine.data('combobox', combobox);

// 一覧の検索パネルの「クリア」（画面の入力だけを初期の値に戻す。x-search-panel）。
Alpine.data('searchPanel', searchPanel);

// 価格のまとめての編集の行（prices/edit）。
Alpine.data('priceRows', priceRows);

Alpine.start();
