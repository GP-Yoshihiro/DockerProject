<?php
// 登録画面（/game/admin.php）: htdocs/images/zzz/ の画像を使って、キャラ・音動機を登録する
require_once __DIR__ . '/banner_gacha_lib.php';

/** 画像フォルダ（htdocs/images/ から） */
const IMAGE_DIR_ICON   = 'zzz/icon';
const IMAGE_DIR_STAND  = 'zzz/standing pose';
const IMAGE_DIR_ENGINE = 'zzz/sound engine';

const POOL_LABELS = ['standard' => '常設', 'limited' => '限定（ピックアップのみ）'];

/** スキルの効果の表示名と、レア度ごとの標準値 [effect => [S級, A級, CT, 持続]] */
const SKILL_TEMPLATES = [
    'damage_single' => ['label' => '敵単体にダメージ',       'S' => 280, 'A' => 240, 'cooldown' => 3, 'duration' => 0],
    'damage_all'    => ['label' => '敵全体にダメージ',       'S' => 160, 'A' => 130, 'cooldown' => 4, 'duration' => 0],
    'heal_single'   => ['label' => '味方単体を回復',         'S' => 280, 'A' => 250, 'cooldown' => 3, 'duration' => 0],
    'heal_all'      => ['label' => '味方全体を回復',         'S' => 150, 'A' => 120, 'cooldown' => 4, 'duration' => 0],
    'taunt'         => ['label' => '挑発＋ダメージ軽減',     'S' => 40,  'A' => 30,  'cooldown' => 4, 'duration' => 2],
    'buff_atk'      => ['label' => '味方全体の攻撃アップ',   'S' => 30,  'A' => 25,  'cooldown' => 4, 'duration' => 3],
    'debuff_def'    => ['label' => '敵全体の防御ダウン',     'S' => 30,  'A' => 25,  'cooldown' => 4, 'duration' => 2],
];

/** タイプごとのおすすめスキル */
const ROLE_DEFAULT_SKILL = ['attacker' => 'damage_single', 'tank' => 'taunt', 'healer' => 'heal_all', 'support' => 'buff_atk'];

/** レベル1の基礎値（レア度ごと）と、タイプによる補正 */
const BASE_STATS = [CARD_RARITY_S => ['hp' => 840, 'atk' => 170, 'def' => 76], CARD_RARITY_A => ['hp' => 640, 'atk' => 125, 'def' => 58]];
const ROLE_STAT_RATES = [
    'attacker' => ['hp' => 0.9, 'atk' => 1.2,  'def' => 0.9, 'spd' => 110],
    'tank'     => ['hp' => 1.3, 'atk' => 0.8,  'def' => 1.4, 'spd' => 85],
    'healer'   => ['hp' => 1.1, 'atk' => 0.85, 'def' => 1.0, 'spd' => 95],
    'support'  => ['hp' => 1.0, 'atk' => 0.95, 'def' => 1.1, 'spd' => 105],
];

/** 専用音動機の標準値（タイプごとのサブステータス・効果） */
const SIGNATURE_ENGINE_TEMPLATES = [
    'attacker' => ['sub_stat' => 'atk', 'effect_type' => 'skill_dmg'],
    'tank'     => ['sub_stat' => 'def', 'effect_type' => 'def_pct'],
    'healer'   => ['sub_stat' => 'hp',  'effect_type' => 'heal'],
    'support'  => ['sub_stat' => 'atk', 'effect_type' => 'atk_pct'],
];
/** 音動機のレア度ごとの標準値 [base_atk, sub_value, effect_value, signature_value] */
const ENGINE_RARITY_DEFAULTS = [
    ENGINE_RARITY_S => ['base_atk' => 48, 'sub_value' => 12, 'effect_value' => 15, 'signature_value' => 30],
    ENGINE_RARITY_A => ['base_atk' => 40, 'sub_value' => 10, 'effect_value' => 12, 'signature_value' => 20],
    ENGINE_RARITY_B => ['base_atk' => 32, 'sub_value' => 8,  'effect_value' => 10, 'signature_value' => 0],
];

// ---------------------------------------------------------------
// 画像ファイル
// ---------------------------------------------------------------

function images_root(): string
{
    $docroot = $_SERVER['DOCUMENT_ROOT'] ?? '';
    return ($docroot !== '' ? $docroot : dirname(__DIR__) . '/htdocs') . '/images/';
}

/**
 * フォルダの中の画像ファイル（htdocs/images/ からのパス）の一覧
 */
function list_image_files(string $dir): array
{
    $files = [];
    foreach (glob(images_root() . $dir . '/*') ?: [] as $path) {
        if (is_file($path) && preg_match('/\.(png|jpe?g|gif|webp|svg)$/i', $path)) {
            $files[] = $dir . '/' . basename($path);
        }
    }
    sort($files, SORT_NATURAL | SORT_FLAG_CASE);
    return $files;
}

/**
 * 画像の「名前」（ファイル名から拡張子を除き、小文字にしたもの）。アイコン・立ち絵・音動機の対応付けに使う
 */
function image_key(?string $path): string
{
    if ($path === null || $path === '') {
        return '';
    }
    return mb_strtolower(pathinfo($path, PATHINFO_FILENAME));
}

/**
 * 同じ名前のファイルを探す。完全に同じものが無ければ、1〜2文字違い（打ち間違い）のものを候補にする
 */
function find_matching_image(string $key, array $files): ?string
{
    if ($key === '') {
        return null;
    }
    $best = null;
    $best_distance = 3;
    foreach ($files as $f) {
        $k = image_key($f);
        if ($k === $key) {
            return $f;
        }
        $d = levenshtein($k, $key);
        if ($d < $best_distance) {
            $best = $f;
            $best_distance = $d;
        }
    }
    return $best;
}

// ---------------------------------------------------------------
// 登録
// ---------------------------------------------------------------

function default_card_stats(int $rarity, string $role): array
{
    $base = BASE_STATS[$rarity] ?? BASE_STATS[CARD_RARITY_A];
    $r = ROLE_STAT_RATES[$role];
    return [
        'hp'  => (int)round($base['hp'] * $r['hp']),
        'atk' => (int)round($base['atk'] * $r['atk']),
        'def' => (int)round($base['def'] * $r['def']),
        'spd' => $r['spd'],
    ];
}

function default_skill(string $effect, int $rarity): array
{
    $t = SKILL_TEMPLATES[$effect];
    return [
        'power'    => $rarity === CARD_RARITY_S ? $t['S'] : $t['A'],
        'cooldown' => $t['cooldown'],
        'duration' => $t['duration'],
    ];
}

/**
 * 入力値の確認（不正なら GameException）
 */
function admin_validate_card(array $in, array $icon_files, array $stand_files): array
{
    $name = trim((string)($in['name'] ?? ''));
    $skill_name = trim((string)($in['skill_name'] ?? ''));
    if ($name === '' || mb_strlen($name) > 50) {
        throw new GameException('名前を50文字以内で入力してください。');
    }
    if ($skill_name === '' || mb_strlen($skill_name) > 50) {
        throw new GameException('スキル名を50文字以内で入力してください。');
    }
    $rarity = (int)($in['rarity'] ?? 0);
    if (!in_array($rarity, [CARD_RARITY_S, CARD_RARITY_A], true)) {
        throw new GameException('レア度は S か A です。');
    }
    foreach (['attribute' => ATTRIBUTES, 'role' => ROLES, 'pool' => POOL_LABELS, 'skill_effect' => SKILL_TEMPLATES] as $key => $allowed) {
        if (!isset($allowed[$in[$key] ?? ''])) {
            throw new GameException("{$key} が正しくありません。");
        }
    }
    $icon = ($in['icon_image'] ?? '') ?: null;
    $stand = ($in['stand_image'] ?? '') ?: null;
    if ($icon !== null && !in_array($icon, $icon_files, true)) {
        throw new GameException('アイコンの画像が見つかりません。');
    }
    if ($stand !== null && !in_array($stand, $stand_files, true)) {
        throw new GameException('立ち絵の画像が見つかりません。');
    }
    return [
        'name' => $name, 'rarity' => $rarity, 'attribute' => $in['attribute'], 'role' => $in['role'], 'pool' => $in['pool'],
        'is_active' => !empty($in['is_active']), 'icon_image' => $icon, 'stand_image' => $stand,
        'skill_name' => $skill_name, 'skill_effect' => $in['skill_effect'],
    ];
}

/**
 * キャラを新しく登録する（スキルも作る）。呼び出し側でトランザクションを開始しておくこと。戻り値はキャラの ID
 * ステータス・スキルの数値は、レア度とタイプから標準値で決める
 */
function admin_save_card_in_transaction(PDO $pdo, array $v): int
{
    $stats = default_card_stats($v['rarity'], $v['role']);
    $skill = default_skill($v['skill_effect'], $v['rarity']);

    // 同じアイコンのキャラを二重に登録しない（一括登録を2回送信したときなど）
    if ($v['icon_image'] !== null) {
        $stmt = $pdo->prepare("SELECT name FROM cards WHERE icon_image = ? FOR UPDATE");
        $stmt->execute([$v['icon_image']]);
        if ($name = $stmt->fetchColumn()) {
            throw new GameException("このアイコンは「{$name}」で登録済みです。");
        }
    }
    $stmt = $pdo->prepare("INSERT INTO skills (name, effect, power, cooldown, duration) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$v['skill_name'], $v['skill_effect'], $skill['power'], $skill['cooldown'], $skill['duration']]);
    $skill_id = (int)$pdo->lastInsertId();
    $stmt = $pdo->prepare("
        INSERT INTO cards (name, hp, atk, def, spd, rarity, attribute, role, skill_id, icon_image, stand_image, pool, is_active)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$v['name'], $stats['hp'], $stats['atk'], $stats['def'], $stats['spd'], $v['rarity'], $v['attribute'], $v['role'],
        $skill_id, $v['icon_image'], $v['stand_image'], $v['pool'], (int)$v['is_active']]);
    return (int)$pdo->lastInsertId();
}

/**
 * キャラを登録する（$card_id があれば更新）。戻り値はキャラの ID
 */
function admin_save_card(PDO $pdo, array $v, ?int $card_id): int
{
    $stats = default_card_stats($v['rarity'], $v['role']);
    $skill = default_skill($v['skill_effect'], $v['rarity']);

    $pdo->beginTransaction();
    try {
        if ($card_id === null) {
            $card_id = admin_save_card_in_transaction($pdo, $v);
        } else {
            $stmt = $pdo->prepare("
                SELECT c.skill_id, c.rarity, c.role, s.effect AS skill_effect
                FROM cards c JOIN skills s ON s.id = c.skill_id WHERE c.id = ? FOR UPDATE
            ");
            $stmt->execute([$card_id]);
            $old = $stmt->fetch();
            if (!$old) {
                throw new GameException('キャラが見つかりません。');
            }
            // 同じアイコンを別のキャラに使わない
            if ($v['icon_image'] !== null) {
                $stmt = $pdo->prepare("SELECT name FROM cards WHERE icon_image = ? AND id <> ?");
                $stmt->execute([$v['icon_image'], $card_id]);
                if ($name = $stmt->fetchColumn()) {
                    throw new GameException("このアイコンは「{$name}」で使われています。");
                }
            }
            // スキルの数値は、効果かレア度を変えたときだけ標準値に合わせ直す（名前だけの変更では今の数値のまま）
            if ($old['skill_effect'] !== $v['skill_effect'] || (int)$old['rarity'] !== $v['rarity']) {
                $stmt = $pdo->prepare("UPDATE skills SET name = ?, effect = ?, power = ?, cooldown = ?, duration = ? WHERE id = ?");
                $stmt->execute([$v['skill_name'], $v['skill_effect'], $skill['power'], $skill['cooldown'], $skill['duration'], $old['skill_id']]);
            } else {
                $stmt = $pdo->prepare("UPDATE skills SET name = ? WHERE id = ?");
                $stmt->execute([$v['skill_name'], $old['skill_id']]);
            }
            $stmt = $pdo->prepare("
                UPDATE cards SET name = ?, rarity = ?, attribute = ?, role = ?, icon_image = ?, stand_image = ?, pool = ?, is_active = ? WHERE id = ?
            ");
            $stmt->execute([$v['name'], $v['rarity'], $v['attribute'], $v['role'], $v['icon_image'], $v['stand_image'], $v['pool'], (int)$v['is_active'], $card_id]);
            // レア度・タイプを変えたときは、ステータスも標準値に合わせ直す
            if ((int)$old['rarity'] !== $v['rarity'] || $old['role'] !== $v['role']) {
                $stmt = $pdo->prepare("UPDATE cards SET hp = ?, atk = ?, def = ?, spd = ? WHERE id = ?");
                $stmt->execute([$stats['hp'], $stats['atk'], $stats['def'], $stats['spd'], $card_id]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $card_id;
}

function admin_validate_engine(PDO $pdo, array $in, array $engine_files): array
{
    $name = trim((string)($in['name'] ?? ''));
    if ($name === '' || mb_strlen($name) > 50) {
        throw new GameException('名前を50文字以内で入力してください。');
    }
    $rarity = (int)($in['rarity'] ?? 0);
    if (!isset(ENGINE_RARITY_DEFAULTS[$rarity])) {
        throw new GameException('レア度は S・A・B のどれかです。');
    }
    if (!isset(STAT_LABELS[$in['sub_stat'] ?? '']) || ($in['sub_stat'] ?? '') === 'spd') {
        throw new GameException('サブステータスが正しくありません。');
    }
    if (!isset(ENGINE_EFFECT_LABELS[$in['effect_type'] ?? ''])) {
        throw new GameException('効果が正しくありません。');
    }
    $attribute = ($in['effect_attribute'] ?? '') ?: null;
    if ($in['effect_type'] === 'attr_dmg' && !isset(ATTRIBUTES[$attribute ?? ''])) {
        throw new GameException('属性汎用の効果には属性を選んでください。');
    }
    if ($in['effect_type'] !== 'attr_dmg') {
        $attribute = null;
    }
    $image = ($in['image'] ?? '') ?: null;
    if ($image !== null && !in_array($image, $engine_files, true)) {
        throw new GameException('音動機の画像が見つかりません。');
    }
    $signature = (int)($in['signature_card_id'] ?? 0) ?: null;
    if ($signature !== null) {
        $stmt = $pdo->prepare("SELECT id FROM cards WHERE id = ?");
        $stmt->execute([$signature]);
        if (!$stmt->fetch()) {
            throw new GameException('専用にするキャラが見つかりません。');
        }
    }
    if (!isset(POOL_LABELS[$in['pool'] ?? ''])) {
        throw new GameException('排出の種類が正しくありません。');
    }
    $d = ENGINE_RARITY_DEFAULTS[$rarity];
    $effect_value = (int)($in['effect_value'] ?? 0) ?: $d['effect_value'];
    return [
        'name' => $name, 'rarity' => $rarity, 'image' => $image, 'base_atk' => $d['base_atk'],
        'sub_stat' => $in['sub_stat'], 'sub_value' => $d['sub_value'],
        'effect_type' => $in['effect_type'], 'effect_attribute' => $attribute, 'effect_value' => max(1, min(100, $effect_value)),
        'signature_card_id' => $signature, 'signature_value' => $signature ? max($d['signature_value'], 10) : 0,
        'pool' => $in['pool'], 'is_active' => !empty($in['is_active']),
    ];
}

function admin_save_engine(PDO $pdo, array $v, ?int $engine_id): int
{
    $cols = ['name', 'rarity', 'image', 'base_atk', 'sub_stat', 'sub_value', 'effect_type', 'effect_attribute', 'effect_value',
             'signature_card_id', 'signature_value', 'pool', 'is_active'];
    $values = array_map(fn ($c) => is_bool($v[$c]) ? (int)$v[$c] : $v[$c], $cols);
    if ($engine_id === null) {
        $stmt = $pdo->prepare("INSERT INTO w_engines (" . implode(', ', $cols) . ") VALUES (" . implode(', ', array_fill(0, count($cols), '?')) . ")");
        $stmt->execute($values);
        return (int)$pdo->lastInsertId();
    }
    $stmt = $pdo->prepare("UPDATE w_engines SET " . implode(', ', array_map(fn ($c) => "$c = ?", $cols)) . " WHERE id = ?");
    $stmt->execute([...$values, $engine_id]);
    return $engine_id;
}

/**
 * キャラの専用音動機（モチーフ音動機）を、標準値で登録する
 */
function admin_create_signature_engine(PDO $pdo, int $card_id, string $name, ?string $image): int
{
    $stmt = $pdo->prepare("SELECT rarity, role, pool FROM cards WHERE id = ?");
    $stmt->execute([$card_id]);
    $card = $stmt->fetch();
    $rarity = (int)$card['rarity'] === CARD_RARITY_S ? ENGINE_RARITY_S : ENGINE_RARITY_A;
    $t = SIGNATURE_ENGINE_TEMPLATES[$card['role']];
    $d = ENGINE_RARITY_DEFAULTS[$rarity];
    return admin_save_engine($pdo, [
        'name' => $name, 'rarity' => $rarity, 'image' => $image, 'base_atk' => $d['base_atk'],
        'sub_stat' => $t['sub_stat'], 'sub_value' => $d['sub_value'], 'effect_type' => $t['effect_type'],
        'effect_attribute' => null, 'effect_value' => $d['effect_value'],
        'signature_card_id' => $card_id, 'signature_value' => $d['signature_value'],
        'pool' => $card['pool'], 'is_active' => true,
    ], null);
}

function admin_set_banner_pickups(PDO $pdo, ?int $card_id, ?int $engine_id): void
{
    if ($card_id !== null) {
        $stmt = $pdo->prepare("SELECT rarity FROM cards WHERE id = ?");
        $stmt->execute([$card_id]);
        if ((int)$stmt->fetchColumn() !== CARD_RARITY_S) {
            throw new GameException('ピックアップにできるのは S級キャラです。');
        }
    }
    if ($engine_id !== null) {
        $stmt = $pdo->prepare("SELECT rarity FROM w_engines WHERE id = ?");
        $stmt->execute([$engine_id]);
        if ((int)$stmt->fetchColumn() !== ENGINE_RARITY_S) {
            throw new GameException('ピックアップにできるのは S級音動機です。');
        }
    }
    $pdo->prepare("UPDATE banners SET pickup_card_id = ? WHERE type = 'char'")->execute([$card_id]);
    $pdo->prepare("UPDATE banners SET pickup_engine_id = ? WHERE type = 'engine'")->execute([$engine_id]);
}

// ---------------------------------------------------------------
// キャラの削除
// ---------------------------------------------------------------

/**
 * キャラを参照している行（キャラを消すときに一緒に消す・外す）
 *   delete … 行を消す（所持カードを消すと、チームからも外れ、装備していた音動機は外れる）
 *   null   … 参照を外す（専用音動機は、専用ではない音動機として残す）
 */
const CARD_REFERENCES = [
    ['delete', 'user_box_items',  'card_id'],
    ['delete', 'gacha_items',     'card_id'],
    ['delete', 'gacha_histories', 'card_id'],
    ['delete', 'user_cards',      'card_id'],
    ['null',   'w_engines',       'signature_card_id'],
    ['null',   'banners',         'pickup_card_id'],
];

/**
 * 音動機を参照している行（音動機を消すときに一緒に消す・外す）
 */
const ENGINE_REFERENCES = [
    ['delete', 'user_w_engines', 'w_engine_id'],
    ['null',   'banners',        'pickup_engine_id'],
];

/**
 * 参照している行を消す・外す SQL。$condition は「= 5」「NOT IN (1, 2)」など
 */
function reference_cleanup_sql(array $references, string $condition): array
{
    return array_map(fn ($r) => $r[0] === 'delete'
        ? "DELETE FROM {$r[1]} WHERE {$r[2]} {$condition}"
        : "UPDATE {$r[1]} SET {$r[2]} = NULL WHERE {$r[2]} {$condition}", $references);
}

function card_reference_cleanup_sql(string $condition): array
{
    return reference_cleanup_sql(CARD_REFERENCES, $condition);
}

/**
 * 音動機を削除する。戻り値は音動機の名前
 *   プレイヤーの所持している音動機からも消える（装備しているキャラからも外れる）
 *   ガチャのピックアップに設定している音動機は消せない（先にピックアップを変える）
 */
function admin_delete_engine(PDO $pdo, int $engine_id): string
{
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT name FROM w_engines WHERE id = ? FOR UPDATE");
        $stmt->execute([$engine_id]);
        $name = $stmt->fetchColumn();
        if ($name === false) {
            throw new GameException('音動機が見つかりません。');
        }
        $stmt = $pdo->prepare("SELECT name FROM banners WHERE pickup_engine_id = ?");
        $stmt->execute([$engine_id]);
        if ($banners = $stmt->fetchAll(PDO::FETCH_COLUMN)) {
            throw new GameException("「{$name}」はガチャのピックアップ（" . implode('・', $banners) . '）に設定しているので削除できません。先にピックアップを変えてください。');
        }
        foreach (reference_cleanup_sql(ENGINE_REFERENCES, '= ?') as $sql) {
            $pdo->prepare($sql)->execute([$engine_id]);
        }
        $pdo->prepare("DELETE FROM w_engines WHERE id = ?")->execute([$engine_id]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $name;
}

/**
 * キャラを削除する。戻り値はキャラの名前
 *   プレイヤーの所持カード・ガチャのラインナップと履歴からも消える。専用音動機は専用ではなくなる
 *   スキルは、ほかのキャラ・敵が使っていなければ一緒に消す
 *   ガチャのピックアップに設定しているキャラは消せない（先にピックアップを変える）
 */
function admin_delete_card(PDO $pdo, int $card_id): string
{
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT name, skill_id FROM cards WHERE id = ? FOR UPDATE");
        $stmt->execute([$card_id]);
        $card = $stmt->fetch();
        if (!$card) {
            throw new GameException('キャラが見つかりません。');
        }
        $stmt = $pdo->prepare("SELECT name FROM banners WHERE pickup_card_id = ?");
        $stmt->execute([$card_id]);
        if ($banners = $stmt->fetchAll(PDO::FETCH_COLUMN)) {
            throw new GameException("「{$card['name']}」はガチャのピックアップ（" . implode('・', $banners) . '）に設定しているので削除できません。先にピックアップを変えてください。');
        }
        foreach (card_reference_cleanup_sql('= ?') as $sql) {
            $pdo->prepare($sql)->execute([$card_id]);
        }
        $pdo->prepare("DELETE FROM cards WHERE id = ?")->execute([$card_id]);
        $stmt = $pdo->prepare("
            DELETE FROM skills WHERE id = ?
              AND NOT EXISTS (SELECT 1 FROM cards WHERE skill_id = ?)
              AND NOT EXISTS (SELECT 1 FROM enemies WHERE skill_id = ?)
        ");
        $stmt->execute([$card['skill_id'], $card['skill_id'], $card['skill_id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $card['name'];
}

// ---------------------------------------------------------------
// 登録データの書き出し（次にクローンしたとき・DB を作り直したときにも使えるように）
// ---------------------------------------------------------------

/**
 * 書き出し先: リポジトリの sql/registered_data.sql
 *   MySQL コンテナは、DB が空のとき（初回起動・docker compose down -v の後）に sql/ の *.sql を
 *   ファイル名の順に実行する。initialize.sql → registered_data.sql の順なので、
 *   初期データを作ったあとに、登録画面で登録・編集した内容が上書きで入る。
 *   web コンテナからは /var/www/sql（docker-compose.yml でマウント）に見える
 */
const REGISTERED_DATA_FILE = 'registered_data.sql';

/**
 * サンプルデータ（テストユーザーの初期カード・対戦相手のチーム・旧ガチャのラインナップ）: sql/sample_data.sql
 *   登録データのキャラを使うので、registered_data.sql の後に実行する（ファイル名の順でも後になる）
 *   まだ何も入っていないところにだけ入れるので、登録データを読み込んだあとにも毎回実行する
 *   （キャラを消して所持カード・ラインナップが空になったときに、今いるキャラで埋め直す）
 */
const SAMPLE_DATA_FILE = 'sample_data.sql';

/**
 * 書き出すテーブルと、その順番（外部キーの参照先から先に入れる）
 *   mode: upsert  … INSERT ... ON DUPLICATE KEY UPDATE（今ある行を上書き。消した行はそのまま残る）
 *         sync    … upsert に加えて、書き出した中に無い行を消す（画面から削除できるキャラ・音動機・敵と、スキル）
 *         replace … いったん全部消してから入れ直す（ステージのウェーブ。主キーが複数の列）
 *   order: 並び順（id が無いテーブルもあるため）
 */
const REGISTERED_DATA_TABLES = [
    'skills'      => ['label' => 'スキル',             'mode' => 'sync',    'order' => 'id'],
    'cards'       => ['label' => 'キャラ',             'mode' => 'sync',    'order' => 'id'],
    'w_engines'   => ['label' => '音動機',             'mode' => 'sync',    'order' => 'id'],
    'banners'     => ['label' => 'ガチャのピックアップ', 'mode' => 'upsert',  'order' => 'id'],
    'enemies'     => ['label' => '敵',                 'mode' => 'sync',    'order' => 'id'],
    'stages'      => ['label' => 'ステージ',           'mode' => 'upsert',  'order' => 'id'],
    'stage_waves' => ['label' => 'ステージの敵',       'mode' => 'replace', 'order' => 'stage_id, wave, position'],
];

function registered_data_path(string $file = REGISTERED_DATA_FILE): string
{
    return dirname(__DIR__) . '/sql/' . $file;
}

/**
 * 「$ids に無い」の条件（列名の後ろに付ける）。$ids が空なら全部の行
 */
function not_in_ids(array $ids): string
{
    return $ids ? 'NOT IN (' . implode(', ', array_map('intval', $ids)) . ')' : 'IS NOT NULL';
}

/**
 * 今の登録データ（スキル・キャラ・音動機・ピックアップ・敵・ステージ）を SQL にする
 * 何度実行しても同じ結果になり、initialize.sql の初期データ（既存のキャラ・敵など）を編集・削除した内容も反映される
 */
function export_registered_data(PDO $pdo): string
{
    $lines = [
        '-- 登録データ（登録画面・一括登録・一括編集・敵とステージの登録画面で保存した内容）',
        '-- 書き出し日時: ' . date('Y-m-d H:i:s'),
        '-- このファイルは登録画面の「登録データを書き出す」で作り直されます（手で編集しなくてよい）',
        '-- DB が空のとき（初回起動・docker compose down -v の後）に、initialize.sql の後で自動で実行されます',
        '-- ファイルが DB の内容と違うとき（git pull した後など）は、web コンテナの起動時にも自動で読み込みます',
        '-- 今の DB に入れるとき: docker compose exec web php /var/www/html/batch/import_registered_data.php',
        '',
        'SET NAMES utf8mb4;',
        '',
    ];
    $all = [];
    foreach (REGISTERED_DATA_TABLES as $table => $t) {
        $all[$table] = $pdo->query("SELECT * FROM {$table} ORDER BY {$t['order']}")->fetchAll();
    }
    $ids = fn (string $table) => array_map(fn ($r) => (int)$r['id'], $all[$table]);

    // 画面で削除したキャラ・音動機・敵を消す（このファイルに無いもの）。参照している側から先に消す
    // スキルは、キャラ・敵を入れたあと（最後）に消す（キャラ・敵が前に使っていたスキルを先に消せないため）
    $lines[] = '-- 削除したキャラ・音動機・敵を消す（このファイルに無いもの。所持カード・所持音動機・ガチャのラインナップからも消える）';
    $lines[] = 'DELETE FROM stage_waves;';
    foreach (reference_cleanup_sql(ENGINE_REFERENCES, not_in_ids($ids('w_engines'))) as $sql) {
        $lines[] = $sql . ';';
    }
    $lines[] = 'DELETE FROM w_engines WHERE id ' . not_in_ids($ids('w_engines')) . ';';
    foreach (card_reference_cleanup_sql(not_in_ids($ids('cards'))) as $sql) {
        $lines[] = $sql . ';';
    }
    $lines[] = 'DELETE FROM cards WHERE id ' . not_in_ids($ids('cards')) . ';';
    $lines[] = 'DELETE FROM enemies WHERE id ' . not_in_ids($ids('enemies')) . ';';
    $lines[] = '';

    foreach (REGISTERED_DATA_TABLES as $table => $t) {
        $rows = $all[$table];
        $lines[] = "-- {$t['label']}（{$table}）: " . count($rows) . '件';
        if (!$rows) {
            $lines[] = '';
            continue;
        }
        $cols = array_keys($rows[0]);
        $values = [];
        foreach ($rows as $row) {
            $values[] = '(' . implode(', ', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $row)) . ')';
        }
        $lines[] = "INSERT INTO {$table} (" . implode(', ', $cols) . ") VALUES";
        if ($t['mode'] === 'replace') {
            $lines[] = implode(",\n", $values) . ';';
        } else {
            $updates = implode(', ', array_map(fn ($c) => "{$c} = VALUES({$c})", array_filter($cols, fn ($c) => $c !== 'id')));
            $lines[] = implode(",\n", $values);
            $lines[] = "ON DUPLICATE KEY UPDATE {$updates};";
        }
        $lines[] = '';
    }
    $lines[] = '-- 使わなくなったスキル（このファイルに無いスキル）を消す';
    $lines[] = 'DELETE FROM skills WHERE id ' . not_in_ids($ids('skills')) . ';';
    $lines[] = '';
    return implode("\n", $lines);
}

/**
 * 登録データを sql/registered_data.sql に書き出す。戻り値は件数
 */
function save_registered_data(PDO $pdo): array
{
    $path = registered_data_path();
    $dir = dirname($path);
    if (!is_dir($dir) || !is_writable($dir)) {
        throw new GameException("書き出し先のフォルダ（{$dir}）に書き込めません。docker-compose.yml の web に ./sql:/var/www/sql があるか確認し、docker compose up -d で作り直してください。");
    }
    $sql = export_registered_data($pdo);
    // 書き込み途中のファイルを読まれないよう、一時ファイルに書いてから置き換える
    $tmp = $path . '.tmp';
    if (file_put_contents($tmp, $sql) === false || !rename($tmp, $path)) {
        @unlink($tmp);
        throw new GameException('登録データを書き出せませんでした。');
    }
    // このファイルの内容は DB と同じなので、起動時に読み込み直さなくてよい
    record_registered_data_hash($pdo, hash('sha256', $sql));
    return registered_data_counts($pdo);
}

function registered_data_counts(PDO $pdo): array
{
    $counts = [];
    foreach (REGISTERED_DATA_TABLES as $table => $t) {
        $counts[$t['label']] = (int)$pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
    }
    return $counts;
}

// ---------------------------------------------------------------
// 登録データの読み込み（git pull などでファイルが新しくなったとき）
// ---------------------------------------------------------------

/**
 * 最後に書き出した・読み込んだ sql/registered_data.sql の内容（ハッシュ）を DB に覚えておく表
 * 前から使っている DB にも作れるように、initialize.sql ではなくここで作る
 */
function ensure_registered_data_state(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS registered_data_state (
            id TINYINT UNSIGNED PRIMARY KEY,
            file_hash CHAR(64) NOT NULL,
            updated_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function record_registered_data_hash(PDO $pdo, string $hash): void
{
    ensure_registered_data_state($pdo);
    $stmt = $pdo->prepare("
        INSERT INTO registered_data_state (id, file_hash, updated_at) VALUES (1, ?, ?)
        ON DUPLICATE KEY UPDATE file_hash = VALUES(file_hash), updated_at = VALUES(updated_at)
    ");
    $stmt->execute([$hash, date('Y-m-d H:i:s')]);
}

/**
 * sql/registered_data.sql が、最後に書き出した・読み込んだときから変わっているか
 * （git pull・クローンでファイルが変わったとき true）。ファイルが無ければ false
 */
function registered_data_file_changed(PDO $pdo): bool
{
    $path = registered_data_path();
    if (!is_file($path)) {
        return false;
    }
    ensure_registered_data_state($pdo);
    $saved = $pdo->query("SELECT file_hash FROM registered_data_state WHERE id = 1")->fetchColumn();
    return $saved !== hash_file('sha256', $path);
}

/**
 * 書き出した SQL を文に分ける
 * 書き出した SQL は「1行 = 1件」で、値の中の改行は \n にエスケープされているので、
 * 行末が ; の行で文が終わる。-- で始まる行はコメント
 */
function split_registered_data_sql(string $sql): array
{
    $statements = [];
    $buffer = '';
    foreach (preg_split('/\r?\n/', $sql) as $line) {
        if ($buffer === '' && (trim($line) === '' || str_starts_with(ltrim($line), '--'))) {
            continue;
        }
        $buffer .= ($buffer === '' ? '' : "\n") . $line;
        if (str_ends_with(rtrim($line), ';')) {
            $statements[] = $buffer;
            $buffer = '';
        }
    }
    if (trim($buffer) !== '') {
        throw new GameException('登録データのファイルが途中で終わっています（最後の文に ; がありません）。');
    }
    return $statements;
}

/**
 * sql/registered_data.sql を今の DB に読み込む。続けて sql/sample_data.sql も実行する。戻り値は件数
 * 1つのトランザクションで実行するので、途中でエラーになったら何も変わらない
 */
function import_registered_data(PDO $pdo): array
{
    $path = registered_data_path();
    $sql = is_file($path) ? file_get_contents($path) : false;
    if ($sql === false) {
        throw new GameException('sql/' . REGISTERED_DATA_FILE . ' が見つかりません。');
    }
    $statements = split_registered_data_sql($sql);
    // サンプルデータ（初期カードなど）は、空になったところだけ今いるキャラで埋める
    $sample_path = registered_data_path(SAMPLE_DATA_FILE);
    if (is_file($sample_path)) {
        $statements = array_merge($statements, split_registered_data_sql((string)file_get_contents($sample_path)));
    }
    ensure_registered_data_state($pdo);

    $pdo->beginTransaction();
    try {
        foreach ($statements as $statement) {
            $pdo->exec($statement);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw new GameException('登録データを読み込めませんでした: ' . $e->getMessage());
    }
    record_registered_data_hash($pdo, hash('sha256', $sql));
    return registered_data_counts($pdo);
}

/**
 * 登録・編集のあとに、自動で sql/registered_data.sql を書き出す
 * 書き出せなくても登録・編集そのものは成功しているので、エラーにはせずメッセージだけ返す
 */
function autosave_registered_data(PDO $pdo): void
{
    try {
        save_registered_data($pdo);
        flash_set('notice', '登録データを sql/' . REGISTERED_DATA_FILE . ' に保存しました（Git でコミットすると、次のクローンでも使えます）。');
    } catch (GameException $e) {
        flash_set('error', '登録データのファイル保存に失敗しました: ' . $e->getMessage());
    }
}
