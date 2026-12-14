-- 登録データ（登録画面・一括登録・一括編集・敵とステージの登録画面で保存した内容）
-- 書き出し日時: 2026-12-15 08:34:51
-- このファイルは登録画面の「登録データを書き出す」で作り直されます（手で編集しなくてよい）
-- DB が空のとき（初回起動・docker compose down -v の後）に、initialize.sql の後で自動で実行されます
-- ファイルが DB の内容と違うとき（git pull した後など）は、web コンテナの起動時にも自動で読み込みます
-- 今の DB に入れるとき: docker compose exec web php /var/www/html/batch/import_registered_data.php

SET NAMES utf8mb4;

-- 削除したキャラ・音動機・敵を消す（このファイルに無いもの。所持カード・所持音動機・ガチャのラインナップからも消える）
DELETE FROM stage_waves;
DELETE FROM user_w_engines WHERE w_engine_id NOT IN (11, 12, 13, 14, 15, 16, 17, 21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 31, 32, 33, 34, 35, 36, 37, 38, 39, 40, 41, 42, 43, 44, 45, 46, 47, 48, 49, 50, 51, 52, 53, 54, 55, 56, 57, 58, 59, 60, 61);
UPDATE banners SET pickup_engine_id = NULL WHERE pickup_engine_id NOT IN (11, 12, 13, 14, 15, 16, 17, 21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 31, 32, 33, 34, 35, 36, 37, 38, 39, 40, 41, 42, 43, 44, 45, 46, 47, 48, 49, 50, 51, 52, 53, 54, 55, 56, 57, 58, 59, 60, 61);
DELETE FROM w_engines WHERE id NOT IN (11, 12, 13, 14, 15, 16, 17, 21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 31, 32, 33, 34, 35, 36, 37, 38, 39, 40, 41, 42, 43, 44, 45, 46, 47, 48, 49, 50, 51, 52, 53, 54, 55, 56, 57, 58, 59, 60, 61);
DELETE FROM user_box_items WHERE card_id NOT IN (11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 31, 32, 33, 34, 35);
DELETE FROM gacha_items WHERE card_id NOT IN (11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 31, 32, 33, 34, 35);
DELETE FROM gacha_histories WHERE card_id NOT IN (11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 31, 32, 33, 34, 35);
DELETE FROM user_cards WHERE card_id NOT IN (11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 31, 32, 33, 34, 35);
UPDATE w_engines SET signature_card_id = NULL WHERE signature_card_id NOT IN (11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 31, 32, 33, 34, 35);
UPDATE banners SET pickup_card_id = NULL WHERE pickup_card_id NOT IN (11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 31, 32, 33, 34, 35);
DELETE FROM cards WHERE id NOT IN (11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 31, 32, 33, 34, 35);
DELETE FROM enemies WHERE id NOT IN (1, 2, 3, 4, 5, 6, 7, 8, 9);

-- スキル（skills）: 29件
INSERT INTO skills (id, name, effect, power, cooldown, duration) VALUES
('101', '地響き', 'damage_all', '90', '3', '0'),
('102', '雷撃', 'damage_single', '180', '3', '0'),
('103', '虚無の息吹', 'damage_all', '140', '3', '0'),
('104', '凍える吐息', 'damage_all', '80', '4', '0'),
('105', '降る星のフィナーレ', 'damage_all', '160', '4', '0'),
('106', 'オーバードライブエンジン', 'damage_single', '240', '3', '0'),
('107', '元気満タン100パーセント！', 'damage_single', '280', '3', '0'),
('108', '震天動地', 'damage_single', '280', '3', '0'),
('109', 'ぜんぶ！ぶっ叩いたれ！', 'buff_atk', '30', '4', '3'),
('110', 'スターライト、ここに輝く！', 'damage_single', '240', '3', '0'),
('111', 'あんたはサービス停止です！', 'buff_atk', '30', '4', '3'),
('112', '終わりなき冬の狂宴', 'damage_single', '280', '3', '0'),
('113', 'も、申し訳ございません！', 'damage_single', '240', '3', '0'),
('114', '繚乱のフィナーレ', 'damage_all', '160', '4', '0'),
('115', '使命を果たす', 'damage_single', '280', '3', '0'),
('116', 'なごり雪', 'damage_all', '160', '4', '0'),
('117', 'クロースマッシュ', 'damage_single', '280', '3', '0'),
('118', '優勢火力ドクトリン', 'buff_atk', '30', '4', '3'),
('119', '万死に甦生を', 'heal_all', '150', '4', '0'),
('120', '磔刑、罪凍つるまで', 'damage_single', '280', '3', '0'),
('121', '雲雷よ慄け', 'damage_all', '160', '4', '0'),
('122', 'カツ・モツ・斬！大盛り！', 'taunt', '30', '4', '2'),
('123', '風の咆哮を聞いて', 'damage_all', '160', '4', '0'),
('124', '鳥鳴讃歌', 'buff_atk', '30', '4', '3'),
('125', '雷影天華', 'debuff_def', '30', '4', '2'),
('126', '流星ハンマー雨あられ', 'debuff_def', '30', '4', '2'),
('127', '残心', 'debuff_def', '30', '4', '2'),
('128', 'トリック・オア・ギブ', 'damage_all', '160', '4', '0'),
('129', 'ウサちゃん乱れ斬り', 'buff_atk', '30', '4', '3')
ON DUPLICATE KEY UPDATE name = VALUES(name), effect = VALUES(effect), power = VALUES(power), cooldown = VALUES(cooldown), duration = VALUES(duration);

-- キャラ（cards）: 25件
INSERT INTO cards (id, name, hp, atk, def, spd, rarity, attribute, role, skill_id, image, cutin_image, icon_image, stand_image, pool, is_active) VALUES
('11', 'アリス', '756', '204', '68', '110', '5', 'physical', 'attacker', '105', NULL, NULL, 'zzz/icon/Alice.png', 'zzz/standing pose/Alice.png', 'limited', '1'),
('12', 'アンビー', '576', '150', '52', '110', '3', 'electric', 'attacker', '106', NULL, NULL, 'zzz/icon/Ambie.png', 'zzz/standing pose/Anbie.png', 'standard', '1'),
('13', 'アリア', '756', '204', '68', '110', '5', 'ether', 'attacker', '107', NULL, NULL, 'zzz/icon/Aria.png', 'zzz/standing pose/Aria.png', 'standard', '1'),
('14', 'バンガク', '756', '204', '68', '110', '5', 'fire', 'attacker', '108', NULL, NULL, 'zzz/icon/Bangaku.png', 'zzz/standing pose/Bangaku.png', 'limited', '1'),
('15', '千夏', '756', '204', '68', '110', '5', 'physical', 'attacker', '109', NULL, NULL, 'zzz/icon/Chinatsu.png', 'zzz/standing pose/Chinatsh.png', 'limited', '1'),
('16', 'ビリー', '576', '150', '52', '110', '3', 'physical', 'attacker', '110', NULL, NULL, 'zzz/icon/Billy.png', 'zzz/standing pose/Billy.png', 'standard', '1'),
('17', 'ダイアリン', '756', '204', '68', '110', '5', 'physical', 'attacker', '111', NULL, NULL, 'zzz/icon/Dialin.png', 'zzz/standing pose/Dialin.png', 'standard', '1'),
('18', 'エレン', '756', '204', '68', '110', '5', 'physical', 'attacker', '112', NULL, NULL, 'zzz/icon/Eren.png', 'zzz/standing pose/Erren.png', 'standard', '1'),
('19', 'カリン', '576', '150', '52', '110', '3', 'physical', 'attacker', '113', NULL, NULL, 'zzz/icon/karin.png', 'zzz/standing pose/Karin.png', 'standard', '1'),
('20', 'レミエール', '756', '204', '68', '110', '5', 'ether', 'attacker', '114', NULL, NULL, 'zzz/icon/Lemière.png', 'zzz/standing pose/Lemière.png', 'limited', '1'),
('21', 'ライカン', '756', '204', '68', '110', '5', 'ice', 'attacker', '115', NULL, NULL, 'zzz/icon/Lycan.png', 'zzz/standing pose/Lycan.png', 'standard', '1'),
('22', '雅', '756', '204', '68', '110', '5', 'ice', 'attacker', '116', NULL, NULL, 'zzz/icon/Miyabi.png', 'zzz/standing pose/Miyabi.png', 'limited', '1'),
('23', '猫又', '756', '204', '68', '110', '5', 'physical', 'attacker', '117', NULL, NULL, 'zzz/icon/nekomata.png', 'zzz/standing pose/Nekomata.png', 'standard', '1'),
('24', 'ノルムー', '840', '162', '84', '105', '5', 'fire', 'support', '118', NULL, NULL, 'zzz/icon/Normu.png', 'zzz/standing pose/Normu.png', 'standard', '1'),
('25', 'フィオニー', '924', '145', '76', '95', '5', 'fire', 'healer', '119', NULL, NULL, 'zzz/icon/Phiony.png', 'zzz/standing pose/Pjiony.png', 'standard', '1'),
('26', 'プロメイア', '756', '204', '68', '110', '5', 'ice', 'attacker', '120', NULL, NULL, 'zzz/icon/Promeia.png', 'zzz/standing pose/Promeia.png', 'standard', '1'),
('27', '葉 瞬光', '756', '204', '68', '110', '5', 'physical', 'attacker', '121', NULL, NULL, 'zzz/icon/Shunko.png', 'zzz/standing pose/Shunko.png', 'standard', '1'),
('28', '蒼角', '640', '119', '64', '105', '3', 'ice', 'support', '122', NULL, NULL, 'zzz/icon/Soukaku.png', 'zzz/standing pose/Soukaku.png', 'standard', '1'),
('29', 'ヴェリナ', '840', '162', '84', '105', '5', 'ether', 'support', '123', NULL, NULL, 'zzz/icon/Velina.png', 'zzz/standing pose/Velins.png', 'standard', '1'),
('30', 'ビビアン', '840', '162', '84', '105', '5', 'ether', 'support', '124', NULL, NULL, 'zzz/icon/Vivian.png', 'zzz/standing pose/Vivian.png', 'standard', '1'),
('31', '柳', '840', '162', '84', '105', '5', 'electric', 'support', '125', NULL, NULL, 'zzz/icon/Yanagi.png', 'zzz/standing pose/Yanagi.png', 'standard', '1'),
('32', '南宮 羽', '1092', '136', '106', '85', '5', 'ether', 'tank', '126', NULL, NULL, 'zzz/icon/Yu.png', 'zzz/standing pose/Yu.png', 'standard', '1'),
('33', '悠真', '756', '204', '68', '110', '5', 'physical', 'attacker', '127', NULL, NULL, 'zzz/icon/Yuma.png', 'zzz/standing pose/Yuma.png', 'standard', '1'),
('34', '柚葉', '840', '162', '84', '105', '5', 'physical', 'support', '128', NULL, NULL, 'zzz/icon/Yuzuha.png', 'zzz/standing pose/yuzuha.png', 'standard', '1'),
('35', '照', '840', '162', '84', '105', '5', 'ice', 'support', '129', NULL, NULL, 'zzz/icon/Zao.png', 'zzz/standing pose/Zao.png', 'standard', '1')
ON DUPLICATE KEY UPDATE name = VALUES(name), hp = VALUES(hp), atk = VALUES(atk), def = VALUES(def), spd = VALUES(spd), rarity = VALUES(rarity), attribute = VALUES(attribute), role = VALUES(role), skill_id = VALUES(skill_id), image = VALUES(image), cutin_image = VALUES(cutin_image), icon_image = VALUES(icon_image), stand_image = VALUES(stand_image), pool = VALUES(pool), is_active = VALUES(is_active);

-- 音動機（w_engines）: 48件
INSERT INTO w_engines (id, name, rarity, image, base_atk, sub_stat, sub_value, effect_type, effect_attribute, effect_value, signature_card_id, signature_value, pool, is_active) VALUES
('11', 'エーテル増幅器', '2', 'zzz/sound engine/A01.png', '40', 'atk', '10', 'attr_dmg', 'ether', '15', NULL, '0', 'standard', '1'),
('12', '炎熱増幅器', '2', 'zzz/sound engine/A02.png', '40', 'atk', '10', 'attr_dmg', 'fire', '15', NULL, '0', 'standard', '1'),
('13', '氷結増幅器', '2', 'zzz/sound engine/A03.png', '40', 'atk', '10', 'attr_dmg', 'ice', '15', NULL, '0', 'standard', '1'),
('14', '衝撃増幅器', '2', 'zzz/sound engine/A04.png', '40', 'atk', '10', 'attr_dmg', 'physical', '15', NULL, '0', 'standard', '1'),
('15', '雷電増幅器', '2', 'zzz/sound engine/A05.png', '40', 'atk', '10', 'attr_dmg', 'electric', '15', NULL, '0', 'standard', '1'),
('16', '技巧の音叉', '2', 'zzz/sound engine/A06.png', '40', 'atk', '10', 'skill_dmg', NULL, '15', NULL, '0', 'standard', '1'),
('17', '慈愛の音叉', '2', 'zzz/sound engine/A07.png', '38', 'hp', '10', 'heal', NULL, '15', NULL, '0', 'standard', '1'),
('21', 'エーテル共振器', '1', 'zzz/sound engine/B01.png', '32', 'atk', '8', 'attr_dmg', 'ether', '10', NULL, '0', 'standard', '1'),
('22', '炎熱共振器', '1', 'zzz/sound engine/B02.png', '32', 'atk', '8', 'attr_dmg', 'fire', '10', NULL, '0', 'standard', '1'),
('23', '氷結共振器', '1', 'zzz/sound engine/B03.png', '32', 'atk', '8', 'attr_dmg', 'ice', '10', NULL, '0', 'standard', '1'),
('24', '衝撃共振器', '1', 'zzz/sound engine/B04.png', '32', 'atk', '8', 'attr_dmg', 'physical', '10', NULL, '0', 'standard', '1'),
('25', '雷電共振器', '1', 'zzz/sound engine/B05.png', '32', 'atk', '8', 'attr_dmg', 'electric', '10', NULL, '0', 'standard', '1'),
('26', '攻撃の歯車', '1', 'zzz/sound engine/B06.png', '32', 'atk', '8', 'atk_pct', NULL, '8', NULL, '0', 'standard', '1'),
('27', '生命の歯車', '1', 'zzz/sound engine/B07.png', '32', 'hp', '8', 'hp_pct', NULL, '10', NULL, '0', 'standard', '1'),
('28', '守護の歯車', '1', 'zzz/sound engine/B08.png', '32', 'def', '8', 'def_pct', NULL, '10', NULL, '0', 'standard', '1'),
('29', '技巧の歯車', '1', 'zzz/sound engine/B09.png', '32', 'atk', '8', 'skill_dmg', NULL, '10', NULL, '0', 'standard', '1'),
('30', '治癒の歯車', '1', 'zzz/sound engine/B10.png', '32', 'hp', '8', 'heal', NULL, '10', NULL, '0', 'standard', '1'),
('31', '疾風の歯車', '1', 'zzz/sound engine/B11.png', '32', 'atk', '8', 'spd', NULL, '5', NULL, '0', 'standard', '1'),
('32', '攻撃のバネ', '1', 'zzz/sound engine/B12.png', '32', 'hp', '8', 'atk_pct', NULL, '6', NULL, '0', 'standard', '1'),
('33', '生命のバネ', '1', 'zzz/sound engine/B13.png', '32', 'def', '8', 'hp_pct', NULL, '8', NULL, '0', 'standard', '1'),
('34', '守護のバネ', '1', 'zzz/sound engine/B14.png', '32', 'hp', '8', 'def_pct', NULL, '8', NULL, '0', 'standard', '1'),
('35', '技巧のバネ', '1', 'zzz/sound engine/B15.png', '32', 'def', '8', 'skill_dmg', NULL, '8', NULL, '0', 'standard', '1'),
('36', '疾風のバネ', '1', 'zzz/sound engine/B16.png', '32', 'hp', '8', 'spd', NULL, '4', NULL, '0', 'standard', '1'),
('37', '十面百錬の星', '4', 'zzz/sound engine/Alice.png', '48', 'atk', '12', 'skill_dmg', NULL, '15', '11', '30', 'standard', '1'),
('38', 'デマラ式電池Ⅱ型', '2', 'zzz/sound engine/Ambie.png', '40', 'atk', '10', 'skill_dmg', NULL, '12', '12', '20', 'standard', '1'),
('39', '殻の中の魂', '4', 'zzz/sound engine/Aria.png', '48', 'atk', '12', 'skill_dmg', NULL, '15', '13', '30', 'standard', '1'),
('40', '金剛不壊怒髪衝冠', '4', 'zzz/sound engine/Bangaku.png', '48', 'atk', '12', 'skill_dmg', NULL, '15', '14', '30', 'limited', '1'),
('41', '想いが織りなす歌', '4', 'zzz/sound engine/Chinatsu.png', '48', 'atk', '12', 'skill_dmg', NULL, '15', '15', '30', 'limited', '1'),
('42', 'なんちゃってスターライトエンジン', '2', 'zzz/sound engine/Billy.png', '40', 'atk', '10', 'skill_dmg', NULL, '12', '16', '20', 'standard', '1'),
('43', '昨夜からの着信', '4', 'zzz/sound engine/Dialin.png', '48', 'atk', '12', 'skill_dmg', NULL, '15', '17', '30', 'standard', '1'),
('44', 'ディープシー・ビジター', '4', 'zzz/sound engine/Eren.png', '48', 'atk', '12', 'skill_dmg', NULL, '15', '18', '30', 'standard', '1'),
('45', 'ハウスキーパー', '2', 'zzz/sound engine/Karin.png', '40', 'atk', '10', 'skill_dmg', NULL, '12', '19', '20', 'standard', '1'),
('46', '目覚めし翼の聖歌', '4', 'zzz/sound engine/Lemière.png', '48', 'atk', '12', 'skill_dmg', NULL, '18', '20', '30', 'limited', '1'),
('47', '拘縛されし者', '4', 'zzz/sound engine/Lycan.png', '48', 'atk', '12', 'skill_dmg', NULL, '12', '21', '20', 'standard', '1'),
('48', 'あられ落つ星殿', '4', 'zzz/sound engine/Miyabi.png', '48', 'atk', '12', 'skill_dmg', NULL, '12', '22', '20', 'standard', '1'),
('49', '鋼の肉球', '4', 'zzz/sound engine/Nekomata.png', '48', 'atk', '12', 'skill_dmg', NULL, '12', '23', '20', 'standard', '1'),
('50', 'エースのオトモ', '4', 'zzz/sound engine/Normu.png', '48', 'atk', '12', 'skill_dmg', NULL, '12', '24', '20', 'standard', '1'),
('51', '転生の炎翼', '4', 'zzz/sound engine/Phiony.png', '48', 'hp', '12', 'heal', NULL, '12', '25', '20', 'standard', '1'),
('52', 'フロスト・クレセント', '4', 'zzz/sound engine/Promeia.png', '48', 'atk', '12', 'skill_dmg', NULL, '12', '26', '20', 'standard', '1'),
('53', '孤光彩雲', '4', 'zzz/sound engine/shunko.png', '48', 'atk', '12', 'skill_dmg', NULL, '12', '27', '20', 'standard', '1'),
('54', '恥じらう悪面', '2', 'zzz/sound engine/soukaku.png', '40', 'atk', '10', 'skill_dmg', NULL, '12', '28', '20', 'standard', '1'),
('55', '金襴の心', '4', 'zzz/sound engine/Velina.png', '48', 'atk', '12', 'skill_dmg', NULL, '12', '29', '20', 'standard', '1'),
('56', '鳥は夢へと羽ばたいて', '4', 'zzz/sound engine/Vivian.png', '48', 'atk', '12', 'skill_dmg', NULL, '12', '30', '20', 'standard', '1'),
('57', '「衰耗」1重につき、今回の攻撃による氷属性ダメージと炎属性ダメージの会心ダメージ+1.5%、該当効果', '4', 'zzz/sound engine/Yanagi.png', '48', 'atk', '12', 'skill_dmg', NULL, '12', '31', '20', 'standard', '1'),
('58', '妄想ディスコテック', '4', 'zzz/sound engine/Yu.png', '48', 'atk', '12', 'skill_dmg', NULL, '12', '32', '20', 'standard', '1'),
('59', '残心の青籠', '4', 'zzz/sound engine/Yuma.png', '48', 'atk', '12', 'skill_dmg', NULL, '12', '33', '20', 'standard', '1'),
('60', '狸の七変化', '4', 'zzz/sound engine/Yuzuha.png', '48', 'atk', '12', 'skill_dmg', NULL, '12', '34', '20', 'standard', '1'),
('61', '甘さ控えめ雪うさぎ', '4', 'zzz/sound engine/Zao.png', '48', 'atk', '12', 'skill_dmg', NULL, '12', '35', '20', 'standard', '1')
ON DUPLICATE KEY UPDATE name = VALUES(name), rarity = VALUES(rarity), image = VALUES(image), base_atk = VALUES(base_atk), sub_stat = VALUES(sub_stat), sub_value = VALUES(sub_value), effect_type = VALUES(effect_type), effect_attribute = VALUES(effect_attribute), effect_value = VALUES(effect_value), signature_card_id = VALUES(signature_card_id), signature_value = VALUES(signature_value), pool = VALUES(pool), is_active = VALUES(is_active);

-- ガチャのピックアップ（banners）: 3件
INSERT INTO banners (id, name, type, pickup_card_id, pickup_engine_id) VALUES
('1', 'Sキャラ ピックアップ', 'char', '20', NULL),
('2', 'モチーフ音動機 ピックアップ', 'engine', NULL, '46'),
('3', '恒常ガチャ', 'standard', NULL, NULL)
ON DUPLICATE KEY UPDATE name = VALUES(name), type = VALUES(type), pickup_card_id = VALUES(pickup_card_id), pickup_engine_id = VALUES(pickup_engine_id);

-- 敵（enemies）: 9件
INSERT INTO enemies (id, name, hp, atk, def, spd, weakness, resistance, skill_id, image) VALUES
('1', '電離体・ドッペルゲンガー', '300', '70', '20', '80', 'physical', NULL, NULL, 'slime.png'),
('2', 'ホーネット', '450', '115', '35', '120', 'fire', 'ice', NULL, 'ice_bat.png'),
('3', 'ハティアルファ・蓄エネ型', '1100', '150', '55', '100', 'fire', 'ice', '104', 'frost_wolf.png'),
('4', 'ブラストスパイダー', '650', '160', '85', '115', 'electric', 'physical', NULL, 'scrap_drone.png'),
('5', 'アーマーハティ', '2800', '200', '140', '60', 'electric', 'physical', '101', 'iron_golem.png'),
('6', 'アルラウネ', '800', '195', '80', '125', 'ice', 'electric', NULL, 'volt_spirit.png'),
('7', 'タナトス', '1800', '235', '130', '95', 'ether', 'electric', '102', 'thunder_knight.png'),
('8', 'デュラハン', '1500', '270', '125', '110', 'fire', 'ether', NULL, 'shadow.png'),
('9', 'マリオネット・ツインズ', '8000', '340', '170', '90', 'fire', 'ether', '103', 'void_dragon.png')
ON DUPLICATE KEY UPDATE name = VALUES(name), hp = VALUES(hp), atk = VALUES(atk), def = VALUES(def), spd = VALUES(spd), weakness = VALUES(weakness), resistance = VALUES(resistance), skill_id = VALUES(skill_id), image = VALUES(image);

-- ステージ（stages）: 5件
INSERT INTO stages (id, name, description, recommended_level, target_turns, exp, is_boss) VALUES
('1', 'ホロウ外縁部', '電離体・ドッペルゲンガーが漂うホロウの入口。まずはここで腕試し。物理攻撃がよく効く。', '1', '5', '150', '0'),
('2', '廃線トンネル', 'ホーネットの群れと、ハティアルファ・蓄エネ型が潜む廃線。炎の攻撃がよく効き、氷は効きにくい。', '5', '8', '250', '0'),
('3', '旧工業区画', 'ブラストスパイダーとアーマーハティがうろつく工場跡。電気の攻撃がよく効き、物理攻撃は効きにくい。', '15', '12', '400', '0'),
('4', '侵蝕の庭園', 'アルラウネが咲き乱れ、タナトスが待ち受ける庭園。氷とエーテルがよく効き、電気の攻撃はほとんど効かない。', '30', '15', '600', '0'),
('5', '【BOSS】マリオネット・ツインズ', 'デュラハンの群れの奥で、マリオネット・ツインズが待ち受ける。炎がよく効き、エーテルの力は通じない。', '45', '18', '1000', '1')
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), recommended_level = VALUES(recommended_level), target_turns = VALUES(target_turns), exp = VALUES(exp), is_boss = VALUES(is_boss);

-- ステージの敵（stage_waves）: 23件
INSERT INTO stage_waves (stage_id, wave, position, enemy_id) VALUES
('1', '1', '1', '1'),
('1', '1', '2', '1'),
('1', '1', '3', '1'),
('2', '1', '1', '2'),
('2', '1', '2', '2'),
('2', '2', '1', '2'),
('2', '2', '2', '3'),
('3', '1', '1', '4'),
('3', '1', '2', '4'),
('3', '1', '3', '4'),
('3', '2', '1', '5'),
('4', '1', '1', '6'),
('4', '1', '2', '6'),
('4', '2', '1', '6'),
('4', '2', '2', '7'),
('4', '3', '1', '7'),
('4', '3', '2', '7'),
('5', '1', '1', '8'),
('5', '1', '2', '8'),
('5', '2', '1', '8'),
('5', '2', '2', '8'),
('5', '2', '3', '8'),
('5', '3', '1', '9');

-- 使わなくなったスキル（このファイルに無いスキル）を消す
DELETE FROM skills WHERE id NOT IN (101, 102, 103, 104, 105, 106, 107, 108, 109, 110, 111, 112, 113, 114, 115, 116, 117, 118, 119, 120, 121, 122, 123, 124, 125, 126, 127, 128, 129);
