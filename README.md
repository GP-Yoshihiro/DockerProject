# DockerProject

3,4限　サーバープログラム

Docker Compose で PHP (Apache) と MySQL の環境を作り、ガチャ・カード・チーム編成・対戦ランキングと、
それらをもとにしたステージ攻略型の RPG を作っています。

## ドキュメント

| ファイル | 内容 |
| --- | --- |
| [`DockerProject/docs/game_spec.md`](DockerProject/docs/game_spec.md) | ゲーム仕様書 |
| [`DockerProject/docs/report_20261124.md`](DockerProject/docs/report_20261124.md) | 作業レポート（2026-11-24） |
| [`DockerProject/htdocs/images/enemies/README.md`](DockerProject/htdocs/images/enemies/README.md) | 敵キャラの画像のファイル名 |

## 構成

`DockerProject/docker-compose.yml` で次の3つのコンテナを起動します。

| サービス | イメージ | 役割 | ホスト側のポート |
| --- | --- | --- | --- |
| `web` | `php:8.1-apache`（`DockerProject/Dockerfile`） | Web サーバー。cron で対戦ランキングを1分ごとに集計 | `8080` |
| `mng` | `ubuntu:24.04`（`DockerProject/mng/Dockerfile`） | 管理用。cron でガチャ結果ファイルを1分ごとに `storage/` へ移動 | なし |
| `mysql` | `mysql:8.0` | データベース `soshage_db` | `3307` |

`DockerProject/php/`・`DockerProject/mysql/`・`DockerProject/working/` は初期設定のときのもので、今の `docker-compose.yml` では使っていません。

## ディレクトリ構成

```
DockerProject/
├── docker-compose.yml
├── Dockerfile            # web コンテナ
├── cron/battle-cron      # web コンテナの cron（ランキング集計）
├── docs/                 # 仕様書・作業レポート
├── htdocs/               # 公開フォルダ（web の /var/www/html）
│   ├── game/             # ゲーム（ステージ・対戦・ショップ・登録画面など）
│   ├── gacha/            # ガチャ（ピックアップガチャ・資料03〜05 のガチャ）
│   ├── box_gacha/        # ボックスガチャ
│   ├── card/             # 所持カード・音動機
│   ├── team/             # チーム編成
│   ├── battle/           # 対戦ランキング（資料06）
│   ├── batch/            # cron やコマンドで実行するバッチ
│   ├── css/ js/ images/
│   └── index.html        # トップページ（各画面へのリンク）
├── lib/                  # 共通処理（web の /var/www/lib。ブラウザからは見えない）
├── mng/                  # mng コンテナ
└── sql/                  # DB の初期化（mysql の /docker-entrypoint-initdb.d）
    ├── initialize.sql        # テーブルと初期データ
    ├── registered_data.sql   # 登録画面で登録したキャラ・音動機・敵・ステージなど
    └── sample_data.sql       # テストユーザーの初期カード・対戦相手のチームなど（登録したキャラを使う）
```

次のディレクトリは起動時に作られます（Git には含めません）。

| ホスト側 | 用途 |
| --- | --- |
| `DockerProject/output/` | ガチャ結果の JSON / CSV の出力先（web と mng で共有） |
| `DockerProject/storage/` | mng が移動したガチャ結果の保存先 |

DB のデータは名前付きボリューム `mysql_data` に保存されます。

## 使い方

### 起動

```bash
cd DockerProject
docker compose up -d --build
```

| URL | 内容 |
| --- | --- |
| http://localhost:8080/ | トップページ |
| http://localhost:8080/game/ | ゲームのホーム |
| http://localhost:8080/game/admin.php | 登録画面（キャラ・音動機・ピックアップ） |
| http://localhost:8080/game/admin_enemies.php | 登録画面（敵・ステージ） |

### 停止

```bash
docker compose down
```

DB のデータも消して作り直す場合は `-v` を付けます。次に起動したとき、`sql/` の `*.sql` がファイル名の順（`initialize.sql` → `registered_data.sql` → `sample_data.sql`）に実行されます。

```bash
docker compose down -v
```

### MySQL に接続する

```bash
docker compose exec mysql mysql -uroot -p soshage_db
```

パスワードは `docker-compose.yml` の `MYSQL_ROOT_PASSWORD` です。ホストから接続するときはポート `3307` を使います。

### 登録データ（キャラ・音動機・敵・ステージ）

登録画面で保存すると `sql/registered_data.sql` に自動で書き出されます。このファイルを commit・push しておくと、クローンや `git pull` をした環境でも、続きから編集できます（詳しくは仕様書の 13章）。

- DB が空のとき（初回起動・`docker compose down -v` の後）: MySQL が `initialize.sql` → `registered_data.sql` → `sample_data.sql` の順に実行します
- DB が前からあるとき: web コンテナの起動時に、ファイルが変わっていれば自動で読み込みます

`Dockerfile` を変えたので、この仕組みを入れたあとの最初の1回は `--build` を付けて起動してください。

```bash
docker compose up -d --build
```

手動で書き出す・読み込むときは次のコマンドを使います。

```bash
docker compose exec web php /var/www/html/batch/export_registered_data.php
```

```bash
docker compose exec web php /var/www/html/batch/import_registered_data.php
```

起動時の読み込みの結果は次のコマンドで見られます。

```bash
docker compose logs web
```

### ログを見る

```bash
docker compose exec web tail -f /var/log/cron.log
```

```bash
docker compose logs -f mng
```

## 注意

- `docker-compose.yml` の `MYSQL_ROOT_PASSWORD` は学習用の値です。公開する環境では変更してください。
- カード画像（`htdocs/images/cards/*.png`）は各自の PC に置き、GitHub には上げません。
