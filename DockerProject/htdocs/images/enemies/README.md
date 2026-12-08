# 敵キャラの画像

このフォルダに、次のファイル名で敵キャラの画像（PNG）を置いてください。
画像が無いときは、代わりの画像（`/images/cards/no_image.svg`）が表示されます。
※ サーバー（Linux）では大文字・小文字が区別されるので、ファイル名は正確に合わせてください。

| ファイル名 | 敵 | 出現ステージ |
|---|---|---|
| slime.png | 電離体・ドッペルゲンガー | 1 ホロウ外縁部 |
| ice_bat.png | ホーネット | 2 廃線トンネル |
| frost_wolf.png | ハティアルファ・蓄エネ型 | 2 廃線トンネル |
| scrap_drone.png | ブラストスパイダー | 3 旧工業区画 |
| iron_golem.png | アーマーハティ | 3 旧工業区画 |
| volt_spirit.png | アルラウネ | 4 侵蝕の庭園 |
| thunder_knight.png | タナトス | 4 侵蝕の庭園 |
| shadow.png | デュラハン | 5 マリオネット・ツインズ |
| void_dragon.png | マリオネット・ツインズ | 5 マリオネット・ツインズ（ボス） |

表は初期データ（`sql/initialize.sql`）の敵です。敵の追加・編集・削除と、ステージに出てくる敵の変更は、登録画面（`/game/admin_enemies.php`）でできます。
画面では、このフォルダにある画像を好きなファイル名のまま選べます。
ファイル名は最初に決めた敵（スライムなど）のときのままです。

## アップロードした画像と敵の名前

アップロードした画像（`bos00.png`・`bos01.png`・`enemy00.png`〜`enemy22.png`）のうち、9枚を上の表のファイル名に変えて使っています。

| 元のファイル名 | 敵の名前 | 今のファイル名 |
|---|---|---|
| bos00.png | 相利共生型エーテリアス群・コード：ニネヴェ | |
| bos01.png | マリオネット・ツインズ | void_dragon.png |
| enemy00.png | ミアズマラヴェジャー・アヴァルス | |
| enemy01.png | マリオネット・ブラックベール | |
| enemy02.png | ミミック蟹 | |
| enemy03.png | タナトス | thunder_knight.png |
| enemy04.png | デュラハン | shadow.png |
| enemy05.png | アルラウネ | volt_spirit.png |
| enemy06.png | アーマーハティ | iron_golem.png |
| enemy07.png | ハティ | |
| enemy08.png | ハティアルファ・蓄エネ型 | frost_wolf.png |
| enemy09.png | ミアズマの歩者・アカヴォル | |
| enemy10.png | ハスクロン | |
| enemy11.png | 電離体・ドッペルゲンガー | slime.png |
| enemy12.png | ヒッチスパイカー | |
| enemy13.png | 電離体・ナセリア | |
| enemy14.png | ホーネット | ice_bat.png |
| enemy15.png | ソルデドゥス | |
| enemy16.png | エンジンビホルダー | |
| enemy17.png | アフリマン | |
| enemy18.png | ブラストスパイダー | scrap_drone.png |
| enemy19.png | ブラストスパイダー・蓄エネ型 | |
| enemy20.png | サテュロス | |
| enemy21.png | アルペカ(寄主形態) | |
| enemy22.png | ティルヴィング | |

今のファイル名が空欄の画像は、初期データの敵には使っていません。登録画面の「使っていない画像」から選ぶと、その画像で敵を追加できます。
画像はリポジトリに含めて管理しています（`.gitignore` の対象外）。

追加キャラのカード画像は `htdocs/images/cards/` に置きます:
`aoi.png`（アオイ）/ `ren.png`（レン）/ `tsubasa.png`（ツバサ）/ `shion.png`（シオン）/ `yuzuha.png`（ユズハ）
