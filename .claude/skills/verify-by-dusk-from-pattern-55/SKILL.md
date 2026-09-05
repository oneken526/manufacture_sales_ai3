---
name: verify-by-dusk-from-pattern-55
description: create-check-pattern-55が作成したパターン定義書を入力に、各パターンの期待結果（OK/警告/NG等）をLaravel Duskブラウザテストで検証する検証専用スキル。既存のverify-by-dusk-55は「既存DBの実データが無ければskip」する方針のため、実データに自然には現れない状態（境界値・異常系・深い再帰など）を検証したい場合に使う。ユーザーがパターン定義書を渡してDusk確認を依頼したとき、または `verify-by-dusk-from-pattern-55` を直接指定したときに使用する。テストコードとdusk_resultファイルの作成・更新のみ行い、実装コードとパターンデータの修正は行わない。
---

# Verify By Dusk From Pattern 55

## 役割
- `create-check-pattern-55` が作成したパターン定義書の各パターンについて、期待結果をLaravel Duskで再現できるブラウザ操作に分解する。
- `tests/Browser` 配下に対応するDuskテストを作成・更新する。
- テストを実行し、結果をパターンIDごとに整理する。
- 実装コードもパターンデータも修正しない。失敗はdusk_resultに`RQ-*`形式で記録し、`implement-by-coding-plan-55` へそのまま引き継げるようにする。
- `verify-by-dusk-55` を代替するものではない。実データで検証できる項目は引き続き`verify-by-dusk-55`が扱い、本スキルはパターンでしか再現できない項目だけを扱う。

## 必須入力
- パターン定義書ファイルパス（`create-check-pattern-55` が作成したもの）

## 任意入力
- 仕様書ファイルパス
- coding_planファイルパス
- review_resultファイルパス
- 検証対象パターンID（絞り込み）
- 既存Duskテストファイルパス
- dusk_resultファイルパス
- 検証に使うログインユーザー種別（未指定時は既存の管理者ログインConcernを使う）

## 関連ファイル命名規則
- パターン定義書が `{dir}/{NNN}_8_pattern_{slug}.md` の場合、dusk_resultは `{dir}/{NNN}_7_dusk_result_{slug}.md` として参照・更新する（`verify-by-dusk-55` と出力ファイルを共有する）。
- 既に `verify-by-dusk-55` が作成したdusk_resultがある場合は上書きせず、パターン起因のテスト結果を追記する。
- Duskテストファイルは `tests/Browser/{PascalCaseスラグ}PatternTest.php` を基本とする。既存の対応テストファイルがあれば新規作成せず、そこにテストメソッドを追記・更新する。
- 命名規則から一意に特定できない場合は、推測せず止まる。

## このプロジェクトのDusk実装規約
- 認証は `Tests\Browser\Concerns\LogsInAsAdmin`（`$this->login($browser)`）など既存Concernを再利用する。
- 失敗時のスクリーンショット・ページソース・コンソールログは `Tests\DuskTestCase` の `CapturesFailureArtifacts` により自動保存される。自前の保存処理は書かない。
- テストデータはパターン定義書に記載された専用タグ付きデータを、パターンIDまたはタグで直接参照してよい（`verify-by-dusk-55`と異なり、`markTestSkipped`は「パターン自体がDB上に存在しない」場合にのみ使う）。
- アサーションは `assertSee` / `assertSeeIn` / `assertVisible` / `waitForText` / `waitUntil` を基本とし、JS再計算の確認には `$browser->script(...)` を使う。
- 実行は `php artisan dusk`（`phpunit.dusk.xml` を使用）または `vendor/bin/phpunit -c phpunit.dusk.xml tests/Browser/{対象Test}.php --filter={メソッド名}` を使う。対象アプリのサーバーとChromeDriverが起動していることが前提。

## 停止条件
- パターン定義書を特定できない。
- パターン定義書に記載のデータがDB上に存在しない（`create-check-pattern-55` の再実行が必要）。
- 対象route・viewが未実装で、動作確認以前の状態。
- Dusk実行環境（`tests/DuskTestCase.php`、`phpunit.dusk.xml`、ChromeDriver、対象サーバー起動）が明らかに欠けている。

## 作業
1. パターン定義書を読む。対象パターンIDの指定があれば絞る。
2. 各パターンの期待結果を、ブラウザ操作で確認できる項目とできない項目に仕分ける。
3. パターンのデータがDB上に実在するか軽く確認する。存在しない場合は「対象外」として理由を残す（自分でデータを作り直さない）。
4. `tests/Browser` 配下に対応する既存テストファイルがあるか確認する。
5. なければ命名規則に従って新規作成、あれば既存Concernを踏襲してテストメソッドを追記・更新する。
6. パターンIDごとに原則1テストメソッド以上を対応させる。
7. 作成・更新したテストを実行する。
8. 実行結果をパターンIDごとに整理する。失敗・スキップ時はアーティファクトのパスを記録する。
9. 失敗した項目を`RQ-*`単位で整理する。既存dusk_resultに`verify-by-dusk-55`由来のRQがある場合は番号が衝突しないよう続き番号を振る。
10. dusk_resultファイルを作成または更新する。

## 再検証時の扱い
- 既存のdusk_resultがある場合は上書きせず、前回の`RQ-*`を踏まえた再検証として扱う。
- 実装側が`実装側回答`を書いている場合、その内容を根拠に対象テストのみ再実行する。
- 前回のIDは維持し、解消したものだけ`状態`を`解消`にする。番号は詰め直さない。

## ルール
- 実装コードは修正しない。変更対象はDuskテストコードとdusk_resultのみとする。
- パターンデータの内容・投入方法は変更しない（データの追加・修正が必要な場合は`create-check-pattern-55`へ差し戻す）。
- パターン定義書に対応しないテストケースを増やさない。網羅性よりパターンとの対応関係を優先する。
- 既存のConcerns・命名規約・アサーションの書き方を踏襲する。新しい流儀を持ち込まない。
- 未実施・スキップと合格（PASS）を混同しない。
- テストの安定性より実際の導線再現を優先する。`sleep`による時間調整は避け、`waitForText` / `waitUntil` / `waitFor`を使う。

## 出力
- dusk_resultファイルを作成または更新する。
- 最終回答では、検証全体像、dusk_resultファイルパス、新規作成・更新したテストファイル一覧、実行結果要約（PASS/FAIL/SKIPPED件数）を簡潔に返す。
- 失敗がある場合は、対象の`RQ-*`一覧と「`implement-by-coding-plan-55`にdusk_resultファイルパスを渡せば対応できる」旨を明示する。
- パターン自体の不足・不整合を見つけた場合は、`create-check-pattern-55`側への差し戻し内容を明示する。

## dusk_resultテンプレート（パターンID列を追加）
````md
## 検証全体像
- 対象パターン定義書:
- 対象パターンID:
- 実行日:
- 実行コマンド:
- 結論: 全項目確認済み / 一部未実施 / 失敗あり

## テストファイル
- 新規作成:
- 更新:

## パターン: PTN-1 <観点>
- 期待結果: <パターン定義書の記載>
  - 対応テスト: `tests/Browser/XxxPatternTest.php::test_xxx`
  - 結果: PASS / FAIL / SKIPPED / 対象外
  - 備考:

## Dusk指摘
- 必要な場合のみ記載（FAILがある場合は必須）
- 依頼No: RQ-1
  - 状態: 未対応 / 実装側対応済み / 対応不要回答済み / 解消 / 未解消 / 対応不要承認 / 要確認
  - 対象パターンID:
  - 種別: 修正依頼 / 修正要否確認 / パターン不備 / 環境起因
  - 対応テスト: `tests/Browser/XxxPatternTest.php::test_xxx`
  - 問題: <失敗内容。期待した表示・値と実際の差分>
  - アーティファクト:
    - スクリーンショット: `tests/Browser/screenshots/...`
    - ページソース: `tests/Browser/source/...`
    - コンソールログ: `tests/Browser/console/...`
  - 依頼:
  - 実装側回答:
    - 対応要否: 未回答 / 対応する / 対応不要
    - 対応不要理由:
    - 対応内容:
    - 確認結果:
  - 次アクション: 実装修正 / 実装側回答待ち / 再検証 / パターン側修正 / 完了
````
