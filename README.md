# 販売管理アプリ（manufacture_sales_ai3）

製造業の販売管理（見積・受注・在庫・出荷・請求など）を学習のためにゼロから作るアプリです。

- 開発の進め方と、今どこまで進んでいるか：[.work/roadmap.html](.work/roadmap.html)
- 仕様書の一覧：[docs/spec/index.html](docs/spec/index.html)
- DB 設計書：[docs/db/index.html](docs/db/index.html)
- 販売管理の学習資料（販売管理2）：[docs/learning_materials/sales_management_roadmap.html](docs/learning_materials/sales_management_roadmap.html)

使っているもの：Laravel 13・Blade・Tailwind CSS・Alpine.js・MariaDB 12。テストは PHPUnit（SQLite のメモリ上の DB）、画面のテストは Laravel Dusk（Chrome）です。

---

# 環境の作り方（Windows）

新しいパソコンで開発を続けるための手順です。コマンドはすべて **PowerShell** で実行します。どのコマンドも、書き換えずにそのまま貼れます（自分の名前・メールアドレスを入れる `git config` だけは書き換えます）。

## 全体の流れ

| 段階 | する人 | 内容 |
|---|---|---|
| A. 前のパソコンで運ぶものを用意する | 人（Claude Code に頼んでもよい） | DB の書き出し・`.env`・Claude Code のメモリを USB メモリなどへ |
| B. 新しいパソコンの準備 | **人** | アプリのインストール・GitHub へのログイン・プロジェクトの取得・運んだものを置く |
| C. 環境を作って確かめる | **Claude Code に任せられる** | パッケージ・DB の読み込み・ChromeDriver・テストと Dusk |

**B を終えてから Claude Code を開きます。** Claude Code のメモリには、この開発の決まり（DB を消すコマンドは人が実行する・コミットは指示があるまでしない など）が入っているため、メモリを置く前に作業を頼まないでください。

以下、USB メモリは `E:\` として書いています。違うドライブのときは `E:` の部分を読み替えます。

---

## A. 前のパソコンで運ぶものを用意する

プロジェクトのフォルダ（`C:\Laravel\manufacture_sales_ai3`）で実行します。**git に入っていない変更が無いこと**（`git status` が空）と、GitHub へ push 済みであることを先に確かめます。

### A-1. 開発 DB を書き出す

`.env` の DB のパスワードを読んで渡すので、パスワードの入力は要りません（画面にも出ません）。

```powershell
$mariaBin = (Get-ChildItem "C:\Program Files" -Directory -Filter "MariaDB*" | Sort-Object Name -Descending | Select-Object -First 1).FullName + "\bin"
$env:MYSQL_PWD = ((Get-Content .env | Where-Object { $_ -match '^DB_PASSWORD=' }) -replace '^DB_PASSWORD=','').Trim('"')
& "$mariaBin\mariadb-dump.exe" -u root --single-transaction --routines --triggers --default-character-set=utf8mb4 --databases manufacture_sales_ai3 --result-file="E:\manufacture_sales_ai3.sql"
Remove-Item Env:MYSQL_PWD
```

- 1行目は、入っている MariaDB の場所を探します（例：`C:\Program Files\MariaDB 12.0\bin`）。
- PowerShell の `>` で書き出さないでください（文字コードが UTF-16 になり、読み込めなくなります）。そのため `--result-file` を使っています。

### A-2. `.env` と Claude Code のメモリをコピーする

```powershell
Copy-Item .env "E:\manufacture_sales_ai3.env"
New-Item -ItemType Directory -Force "E:\claude_memory" | Out-Null
Copy-Item "$HOME\.claude\projects\c--Laravel-manufacture-sales-ai3\memory\*" "E:\claude_memory" -Recurse -Force
```

`.env` には秘密の値（`APP_KEY`・DB のパスワード）が入っています。メールや GitHub には載せないでください。

自分で作った Claude Code のコマンド・スキル・設定（`$HOME\.claude\commands\`・`skills\`・`settings.json`）も使うときは、同じようにコピーします。プロジェクトのスキル・コーディング規約（このリポジトリの `.claude\`）は git に入っているので、運ぶ必要はありません。

---

## B. 新しいパソコンの準備（人が行う）

### B-1. アプリを入れる

| もの | 版 | 入れ方・確かめ方 |
|---|---|---|
| PHP・Composer | PHP 8.4（8.3 以上） | Laravel 公式の手順（https://laravel.com/docs/installation の Windows・php.new）で入れる。`php -v`・`composer -V` で確かめる |
| Node.js | 22 | 公式サイトのインストーラー。`node -v` で確かめる |
| MariaDB | 12 | 公式サイトのインストーラー。root のパスワードは**前のパソコンと同じ**にする（`.env` をそのまま使えるように）。サービスとして起動しておく |
| Git・GitHub CLI | | Git for Windows と GitHub CLI（gh） |
| Google Chrome | | 画面のテスト（Dusk）で使う |
| VS Code・Claude Code | | Claude Code の拡張機能を入れる（まだプロジェクトでは開かない） |

PHP は `pdo_mysql`・`mbstring`・`openssl`・`fileinfo`・`zip`・`gd` の拡張が要ります（php.new で入れれば入っています）。`php -m` で確かめられます。

### B-2. GitHub にログインして、プロジェクトを取ってくる

`gh auth login` はブラウザでのログインがあるため、人が行います。

**置き場所は `C:\Laravel\manufacture_sales_ai3` にします。** Claude Code のメモリはプロジェクトの場所ごとに分かれていて、フォルダ名 `c--Laravel-manufacture-sales-ai3` はこの場所から決まります。場所が変わるとメモリが読まれません。

```powershell
gh auth login
New-Item -ItemType Directory -Force C:\Laravel | Out-Null
gh repo clone oneken526/manufacture_sales_ai3 C:\Laravel\manufacture_sales_ai3
cd C:\Laravel\manufacture_sales_ai3
git config user.name "（自分の名前）"
git config user.email "（自分のメールアドレス）"
```

### B-3. 運んだものを置く

```powershell
cd C:\Laravel\manufacture_sales_ai3
Copy-Item "E:\manufacture_sales_ai3.env" .env
Copy-Item "E:\manufacture_sales_ai3.sql" "$HOME\Desktop\manufacture_sales_ai3.sql"
New-Item -ItemType Directory -Force "$HOME\.claude\projects\c--Laravel-manufacture-sales-ai3\memory" | Out-Null
Copy-Item "E:\claude_memory\*" "$HOME\.claude\projects\c--Laravel-manufacture-sales-ai3\memory" -Recurse -Force
```

MariaDB の root のパスワードを前のパソコンと違うものにしたときは、`.env` の `DB_PASSWORD` を直します。

`.env` を運べないときは、`Copy-Item .env.example .env` で作り、`DB_PASSWORD=` に MariaDB の root のパスワードを書きます（`APP_KEY` は C-1 で作ります）。`APP_KEY` が前と変わっても、暗号化して保存している値は無いため、ログインし直しになるだけです。

ここまで終わったら、VS Code で `C:\Laravel\manufacture_sales_ai3` を開き、Claude Code を起動します。

---

## C. 環境を作って確かめる（Claude Code に任せられる）

Claude Code への頼み方の例：

> README.md の「C. 環境を作って確かめる」を、C-1 から順に進めて。結果を件数つきで報告して。

すべてプロジェクトのフォルダ（`C:\Laravel\manufacture_sales_ai3`）で実行します。

### C-1. パッケージと画面の部品を入れる

```powershell
composer install
npm install
npm run build
```

`.env` を `.env.example` から作ったときだけ、続けて `php artisan key:generate` を実行します（運んだ `.env` のときは実行しない）。

### C-2. 開発 DB を読み込む

B-3 でデスクトップに置いた書き出しを読み込みます。DB（`manufacture_sales_ai3`）は自動で作られます。

```powershell
$mariaBin = (Get-ChildItem "C:\Program Files" -Directory -Filter "MariaDB*" | Sort-Object Name -Descending | Select-Object -First 1).FullName + "\bin"
$env:MYSQL_PWD = ((Get-Content .env | Where-Object { $_ -match '^DB_PASSWORD=' }) -replace '^DB_PASSWORD=','').Trim('"')
$dump = "$HOME\Desktop\manufacture_sales_ai3.sql" -replace '\\','/'
& "$mariaBin\mariadb.exe" -u root --default-character-set=utf8mb4 -e "source $dump"
& "$mariaBin\mariadb.exe" -u root -e "SELECT COUNT(*) AS tables_count FROM information_schema.tables WHERE table_schema='manufacture_sales_ai3'"
Remove-Item Env:MYSQL_PWD
```

- `source` のあとの場所は、区切りを `/` にする必要があるため、3行目で書き換えています。PowerShell では `<` で読み込めないため、`source` を使っています。
- 最後の件数（テーブルの数）が 0 でなければ読み込めています（2026-12-02 時点で 56）。

#### 書き出しが無いとき（まっさらから作る）

前のパソコンの DB を運べないときだけ使います。**DB の中身をすべて消して作り直すコマンドなので、人が実行します**（Claude Code は実行しない）。初期データと学習用のサンプルデータが入り、前のパソコンで手で直したデータは引き継がれません。

```powershell
$mariaBin = (Get-ChildItem "C:\Program Files" -Directory -Filter "MariaDB*" | Sort-Object Name -Descending | Select-Object -First 1).FullName + "\bin"
& "$mariaBin\mariadb.exe" -u root -p -e "CREATE DATABASE manufacture_sales_ai3 CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;"
php artisan migrate:fresh --seed
php artisan db:seed --class=DevSampleDataSeeder
```

（2行目の `-p` のところで、MariaDB の root のパスワードを聞かれます。）

### C-3. テストを流す

```powershell
php artisan test
```

すべて通れば合格です（2026-12-02 時点で 111件。グループが進むと増えます）。テストは SQLite のメモリ上の DB を使うため、開発 DB は変わりません。

### C-4. 画面のテスト（Dusk）を流す

Dusk は開発 DB と `php artisan serve` を使って動きます。

1. ChromeDriver を、入っている Chrome に合わせて入れる（Chrome を更新したときもやり直す）：
   ```powershell
   php artisan dusk:chrome-driver --detect
   ```
2. 別の PowerShell で `php artisan serve` を動かしておく（Claude Code はバックグラウンドで動かす）。http://localhost:8000 で開ける状態にします。
3. Dusk を流す：
   ```powershell
   php artisan dusk
   ```

すべて通れば合格です（2026-12-02 時点で 136件）。

- Dusk は、検証用のデータ（コードが `ZZ` で始まる倉庫・得意先・商品など）を開発 DB に自分で作り、終わると消します。開発 DB には、初期データと学習用のサンプルデータが入っている必要があります（C-2 で入ります）。
- 全部流すと時間がかかります。途中でパソコンを閉じると止まります。ファイルごとに流すこともできます（例：`php artisan dusk tests/Browser/FulfillmentAllocationTest.php`）。

C-3・C-4 がすべて通れば、環境の作り直しは終わりです。デスクトップの `manufacture_sales_ai3.sql` と USB メモリの `.env`・書き出しは、終わったら消します。

---

# 動かす

```powershell
php artisan serve
```

ブラウザで http://localhost:8000 を開きます。初期の管理者は `admin@example.com`（パスワードは開発用の `password`）です。

画面の見た目（Blade・CSS・JS）を直しながら確かめるときは、別の PowerShell で `npm run dev` も動かします（直した内容がすぐ画面に出ます）。終わったら `npm run build` をしておくと、`npm run dev` を止めても同じ見た目で動きます。

# 開発 DB の控えをとる

開発 DB は入れ直さずに手で直しながら使っているため、壊すとシーダーでは元に戻せません。大きな作業の前などに、控えをとっておきます。置き場所はプロジェクトの `db_backups\` です（**git には入れない**。`.gitignore` で外してある）。ファイル名に日時が付きます。

```powershell
$mariaBin = (Get-ChildItem "C:\Program Files" -Directory -Filter "MariaDB*" | Sort-Object Name -Descending | Select-Object -First 1).FullName + "\bin"
$env:MYSQL_PWD = ((Get-Content .env | Where-Object { $_ -match '^DB_PASSWORD=' }) -replace '^DB_PASSWORD=','').Trim('"')
New-Item -ItemType Directory -Force db_backups | Out-Null
& "$mariaBin\mariadb-dump.exe" -u root --single-transaction --routines --triggers --default-character-set=utf8mb4 --databases manufacture_sales_ai3 --result-file="db_backups\manufacture_sales_ai3_$(Get-Date -Format yyyyMMdd_HHmm).sql"
Remove-Item Env:MYSQL_PWD
```

控えから戻すときは、C-2 のコマンドの `$dump` を、戻したい控えのファイルに変えて流します（今の DB の中身は控えの内容で上書きされます。**人が判断して実行する**）。パソコンが壊れたときにも備えるなら、控えを OneDrive などにもコピーしておきます。
