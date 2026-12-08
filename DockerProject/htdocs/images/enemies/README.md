# 敵キャラの画像

このフォルダに、次のファイル名で敵キャラの画像（PNG）を置いてください。
画像が無いときは、代わりの画像（`/images/cards/no_image.svg`）が表示されます。
※ サーバー（Linux）では大文字・小文字が区別されるので、ファイル名は正確に合わせてください。

| ファイル名 | 敵 | 出現ステージ |
|---|---|---|
| slime.png | 電離体・ドッペルゲンガー | 1 始まりの草原 |
| ice_bat.png | ホーネット | 2 凍てつく洞窟 |
| frost_wolf.png | ミアズマの歩者・アカヴォル | 2 凍てつく洞窟 |
| scrap_drone.png | ブラストスパイダー | 3 廃工場 |
| iron_golem.png | アーマーハティ | 3 廃工場 |
| volt_spirit.png | アルラウネ | 4 雷鳴の塔 |
| thunder_knight.png | タナトス | 4 雷鳴の塔 |
| shadow.png | デュラハン | 5 虚無の竜 |
| void_dragon.png | マリオネット・ツインズ | 5 虚無の竜（ボス） |

ファイル名・敵の名前は敵マスタ（`sql/initialize.sql` の `enemies.image` / `enemies.name`）で決めています。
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
| enemy08.png | ミアズマの歩者・アカヴォル | frost_wolf.png |
| enemy09.png | ハスクロン？（enemy10 とどちらかは未確認） | |
| enemy10.png | ハスクロン？（enemy09 とどちらかは未確認） | |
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

今のファイル名が空欄の画像は、どの敵にも使っていません。敵の画像を入れ替えるときは、使いたい画像を上の表のファイル名にしてください。
画像はリポジトリに含めて管理しています（`.gitignore` の対象外）。

追加キャラのカード画像は `htdocs/images/cards/` に置きます:
`aoi.png`（アオイ）/ `ren.png`（レン）/ `tsubasa.png`（ツバサ）/ `shion.png`（シオン）/ `yuzuha.png`（ユズハ）
