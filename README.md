# DockerProject

3,4限　サーバープログラム

Docker Compose で PHP (Apache) と MySQL の開発環境を立ち上げるためのプロジェクトです。

## 構成

| サービス | ベースイメージ | 役割 | 公開ポート |
| --- | --- | --- | --- |
| `php` | `php:8.2-apache` | Web サーバー (Apache + PHP) | `80` |
| `mysql` | `mysql:8.0.36-debian` | データベース | なし (コンテナ間のみ) |
| `working` | `ubuntu` | 作業用コンテナ (vim 入り) | なし |

`php` と `mysql` はロケール `ja_JP.UTF-8`、タイムゾーン `Asia/Tokyo` に設定しています。

## ディレクトリ構成

```
DockerProject/
├── docker-compose.yml   # サービス定義
├── htdocs/              # 公開する PHP ファイル (php コンテナの /var/www/html)
│   └── info.php         # phpinfo() の確認用ページ
├── mysql/
│   ├── Dockerfile
│   └── initialize.sql   # 初期化用 SQL (コンテナ内の /root/ にコピーされる)
├── php/
│   ├── Dockerfile
│   ├── php.ini          # エラー表示・ログ出力の設定
│   └── php_apache2.conf # Apache のバーチャルホスト設定
└── working/
    └── Dockerfile
```

次のディレクトリは初回起動時に自動で作られ、コンテナと共有されます。

| ホスト側 | コンテナ側 | 用途 |
| --- | --- | --- |
| `DockerProject/storage/` | `working:/storage` | 作業用ファイルの置き場 |
| `DockerProject/sql/` | `mysql:/root/sql` | SQL ファイルの置き場 |

MySQL のデータは名前付きボリューム `db_data` に保存されるため、コンテナを作り直しても残ります。

## 必要なもの

- Docker
- Docker Compose (v2 の `docker compose` コマンド)

## 使い方

### 起動

```bash
cd DockerProject
docker compose up -d --build
```

起動後、ブラウザで http://localhost/info.php を開くと PHP の情報ページが表示されます。

### 停止

```bash
docker compose down
```

データベースのデータも消す場合は `-v` を付けます。

```bash
docker compose down -v
```

### コンテナに入る

```bash
docker compose exec php bash
```

```bash
docker compose exec working bash
```

### MySQL に接続する

```bash
docker compose exec mysql mysql -u root -p
```

パスワードは `docker-compose.yml` の `MYSQL_ROOT_PASSWORD` に設定した値です。

PHP からはホスト名 `mysql` で接続できます。

```php
$pdo = new PDO('mysql:host=mysql;charset=utf8mb4', 'root', 'パスワード');
```

### 初期化用 SQL を実行する

`initialize.sql` はコンテナの `/root/initialize.sql` にコピーされますが、自動では実行されません。必要なときに手動で実行してください。

```bash
docker compose exec mysql sh -c 'mysql -u root -p < /root/initialize.sql'
```

`DockerProject/sql/` に置いた SQL ファイルも、同じ方法で `/root/sql/` から実行できます。

## PHP の設定

- `php.ini`: すべてのエラーを画面に表示し、`/var/log/apache2/php_error.log` にも記録します。
- `php_apache2.conf`: ドキュメントルートを `/var/www/html` にし、アクセスログを `php_access.log`、エラーログを `php_error.log` に出力します。

ログは次のコマンドで確認できます。

```bash
docker compose exec php tail -f /var/log/apache2/php_error.log
```

## 注意

- `docker-compose.yml` の `MYSQL_ROOT_PASSWORD` は学習用の値です。公開する環境では必ず変更してください。
- ポート 80 を別のアプリが使っていると `php` コンテナが起動しません。その場合は `docker-compose.yml` の `ports` を `"8080:80"` などに変更し、http://localhost:8080/info.php で開いてください。
