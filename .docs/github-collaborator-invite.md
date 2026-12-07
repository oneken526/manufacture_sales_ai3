# GitHub リポジトリへの共同作業者の招待手順（manufacture_sales_ai3）

作成日：2026-12-07

## この文書の目的

GitHub のアカウント **oneyamakengo** を、リポジトリ **oneken526/manufacture_sales_ai3** の共同作業者（Collaborator）に加えてください。加えると、oneyamakengo からこのリポジトリへ push できるようになります。

- いま oneyamakengo で push すると、次のエラーで断られます。
  `remote: Permission to oneken526/manufacture_sales_ai3.git denied to oneyamakengo.`（403）
- 原因は、oneyamakengo にこのリポジトリへ書き込む権限が無いことです。GitHub では、書き込めるのは持ち主と、持ち主が招いた人だけです。
- 作業は2段階です。
  1. 持ち主（oneken526）が招待を送る
  2. oneyamakengo が招待を承認する

## 手順1：持ち主（oneken526）が招待を送る

oneken526 で GitHub にログインした状態で行ってください。

1. ブラウザで https://github.com/oneken526/manufacture_sales_ai3 を開く
2. リポジトリ名の下に並ぶタブから **Settings**（歯車の絵）を押す
3. 左のメニューの「Access」の下にある **Collaborators** を押す
   - パスワードや2段階認証の確認を求められたら、入力する
4. **Add people** を押す
5. 入力欄に **oneyamakengo** と入れ、候補に出たアカウントを選ぶ
6. **Add oneyamakengo to this repository** を押す

一覧に oneyamakengo が「Pending Invite（承認待ち）」と出ていれば、招待は送れています。

## 手順2：招かれる側（oneyamakengo）が招待を承認する

招待は次の2か所に届きます。どちらからでも承認できます。

- oneyamakengo に登録しているメールアドレスへのメール
- GitHub の画面右上のお知らせ（ベルの絵）

1. 届いた招待を開く。oneyamakengo でログインした状態で https://github.com/oneken526/manufacture_sales_ai3/invitations を開いてもよい
2. **Accept invitation** を押す

招待の期限は7日間です。過ぎたら、持ち主に送り直してもらってください。

## 承認した後と補足

承認した後は、oneyamakengo のパソコンの設定を変えずに、もう一度 push すれば通ります。

| 項目 | 内容 |
|---|---|
| 付く権限 | 読む・書く（push）。個人のアカウントのリポジトリでは固定で、リポジトリの削除や設定の変更はできない |
| 費用 | 公開・非公開のどちらでも、無料のプランのまま加えられる |
| 招待の期限 | 7日間。過ぎたら送り直す |
| 外したいとき | 持ち主が同じ Collaborators の画面で、oneyamakengo の行の削除のボタンを押す |

oneken526 が個人ではなく組織（Organization）のアカウントの場合は、手順1の画面の名前が **Collaborators and teams** に変わり、招くときに役割（Write など）を選びます。手順1の3で「Collaborators」が見つからなければ、こちらに当たります。
