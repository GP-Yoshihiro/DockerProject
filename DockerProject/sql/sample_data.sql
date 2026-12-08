-- サンプルデータ（テストユーザーの初期カード・対戦相手のチーム・旧ガチャのラインナップ）
-- 登録データ（registered_data.sql）のキャラを使うので、その後に実行する
--   DB が空のとき（初回起動・docker compose down -v の後）: MySQL がファイル名の順に実行する（initialize.sql → registered_data.sql → この順）
--   登録データを読み込んだとき（起動時の自動読み込み・登録画面の「ファイルから読み込む」）: 続けて実行する
-- 何度実行しても同じ結果になる: まだ何も入っていないところにだけ入れる（所持カードが1枚も無いユーザー・メンバーがいないチーム・ラインナップが空のガチャ）
-- 登録画面でキャラを削除してもエラーにならないよう、登録されていないキャラは飛ばす
-- 1行で終わる文は「;」で終わる。文の途中の行は「;」で終わらせない（読み込むときに行末の ; で文を分けるため）

SET NAMES utf8mb4;

-- 所持カード
--   テストユーザー: エレン・蒼角・アンビー・南宮 羽・フィオニー
--   takahasi（強い）: レミエール Lv40・ライカン Lv35・ノルムー Lv35 / yamada: ビリー・アンビー・カリン / azuma: 南宮 羽・フィオニー・蒼角
INSERT INTO user_cards (user_id, card_id, level, exp, evolution, limit_break)
SELECT s.user_id, s.card_id, s.level, 0, s.evolution, s.limit_break
FROM (
    SELECT 1 AS user_id, 18 AS card_id, 1 AS level, 0 AS evolution, 0 AS limit_break
    UNION ALL SELECT 1, 28, 1, 0, 0
    UNION ALL SELECT 1, 12, 1, 0, 0
    UNION ALL SELECT 1, 32, 1, 0, 0
    UNION ALL SELECT 1, 25, 1, 0, 0
    UNION ALL SELECT 2, 20, 40, 2, 2
    UNION ALL SELECT 2, 21, 35, 2, 0
    UNION ALL SELECT 2, 24, 35, 2, 1
    UNION ALL SELECT 3, 16, 15, 0, 1
    UNION ALL SELECT 3, 12, 18, 0, 0
    UNION ALL SELECT 3, 19, 12, 0, 0
    UNION ALL SELECT 4, 32, 10, 0, 0
    UNION ALL SELECT 4, 25, 8, 0, 0
    UNION ALL SELECT 4, 28, 10, 0, 0
) s
JOIN users u ON u.id = s.user_id
JOIN cards c ON c.id = s.card_id
WHERE NOT EXISTS (SELECT 1 FROM user_cards uc WHERE uc.user_id = s.user_id);

-- チームのメンバー
--   テストユーザーのチーム1: 南宮 羽・エレン・フィオニー
--   対戦相手のチーム: takahasi（ノルムー・レミエール・ライカン）/ yamada（ビリー・アンビー・カリン）/ azuma（南宮 羽・蒼角・フィオニー）
INSERT INTO user_team_members (team_id, position, user_card_id)
SELECT s.team_id, s.position, MIN(uc.id)
FROM (
    SELECT 1 AS team_id, 1 AS position, 32 AS card_id
    UNION ALL SELECT 1, 2, 18
    UNION ALL SELECT 1, 3, 25
    UNION ALL SELECT 4, 1, 24
    UNION ALL SELECT 4, 2, 20
    UNION ALL SELECT 4, 3, 21
    UNION ALL SELECT 5, 1, 16
    UNION ALL SELECT 5, 2, 12
    UNION ALL SELECT 5, 3, 19
    UNION ALL SELECT 6, 1, 32
    UNION ALL SELECT 6, 2, 28
    UNION ALL SELECT 6, 3, 25
) s
JOIN user_teams t ON t.id = s.team_id
JOIN user_cards uc ON uc.user_id = t.user_id AND uc.card_id = s.card_id
WHERE NOT EXISTS (SELECT 1 FROM user_team_members m WHERE m.team_id = s.team_id)
GROUP BY s.team_id, s.position;

-- 旧ガチャ（ガチャシミュレーション・ボックスガチャ）のラインナップ（重みの合計はどれも 100 = 排出率(%)）
--   重みの小さい順: レミエール / エレン・ライカン / 蒼角・ビリー・ノルムー / アンビー・フィオニー / 南宮 羽・カリン
INSERT INTO gacha_items (gacha_id, card_id, weight)
SELECT s.gacha_id, s.card_id, s.weight
FROM (
    -- 通常ガチャ
    SELECT 1 AS gacha_id, 20 AS card_id, 1 AS weight
    UNION ALL SELECT 1, 18, 2
    UNION ALL SELECT 1, 21, 2
    UNION ALL SELECT 1, 28, 5
    UNION ALL SELECT 1, 16, 5
    UNION ALL SELECT 1, 24, 5
    UNION ALL SELECT 1, 12, 15
    UNION ALL SELECT 1, 25, 15
    UNION ALL SELECT 1, 32, 25
    UNION ALL SELECT 1, 19, 25
    -- 期間限定ガチャ
    UNION ALL SELECT 2, 20, 5
    UNION ALL SELECT 2, 18, 5
    UNION ALL SELECT 2, 21, 5
    UNION ALL SELECT 2, 28, 5
    UNION ALL SELECT 2, 16, 5
    UNION ALL SELECT 2, 24, 5
    UNION ALL SELECT 2, 12, 15
    UNION ALL SELECT 2, 25, 15
    UNION ALL SELECT 2, 32, 20
    UNION ALL SELECT 2, 19, 20
    -- 終了済みガチャ
    UNION ALL SELECT 3, 20, 1
    UNION ALL SELECT 3, 18, 2
    UNION ALL SELECT 3, 21, 2
    UNION ALL SELECT 3, 28, 5
    UNION ALL SELECT 3, 16, 5
    UNION ALL SELECT 3, 24, 5
    UNION ALL SELECT 3, 12, 15
    UNION ALL SELECT 3, 25, 15
    UNION ALL SELECT 3, 32, 25
    UNION ALL SELECT 3, 19, 25
    -- ボックスガチャ（箱の中身: 合計100個）
    UNION ALL SELECT 4, 20, 1
    UNION ALL SELECT 4, 18, 2
    UNION ALL SELECT 4, 21, 1
    UNION ALL SELECT 4, 28, 4
    UNION ALL SELECT 4, 16, 3
    UNION ALL SELECT 4, 24, 3
    UNION ALL SELECT 4, 12, 13
    UNION ALL SELECT 4, 25, 13
    UNION ALL SELECT 4, 32, 30
    UNION ALL SELECT 4, 19, 30
) s
JOIN gachas g ON g.id = s.gacha_id
JOIN cards c ON c.id = s.card_id
WHERE NOT EXISTS (SELECT 1 FROM gacha_items gi WHERE gi.gacha_id = s.gacha_id);
