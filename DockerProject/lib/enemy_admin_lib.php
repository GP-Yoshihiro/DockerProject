<?php
// 敵・ステージの登録画面（/game/admin_enemies.php）: 敵の追加・編集・削除と、ステージの名前・説明・ウェーブの編集
require_once __DIR__ . '/admin_lib.php';
require_once __DIR__ . '/game_battle_lib.php';

/** 敵の画像フォルダ（htdocs/images/ から）。enemies.image にはファイル名だけを入れる */
const IMAGE_DIR_ENEMY = 'enemies';

/** ステージの1ウェーブに出せる敵の数・ウェーブの数 */
const STAGE_MAX_WAVES = 3;
const STAGE_MAX_WAVE_ENEMIES = 3;

/** 入力できる数値の範囲 [最小, 最大] */
const ENEMY_STAT_RANGES = ['hp' => [1, 999999], 'atk' => [0, 99999], 'def' => [0, 99999], 'spd' => [1, 999]];
const ENEMY_SKILL_RANGES = ['power' => [1, 1000], 'cooldown' => [1, 10], 'duration' => [0, 10]];
const STAGE_RANGES = ['recommended_level' => [1, 60], 'target_turns' => [1, BATTLE_MAX_TURNS], 'exp' => [0, 100000]];

/** 敵が使うスキルの効果の表示名（敵から見た書き方。「相手」はプレイヤーのチーム） */
const ENEMY_SKILL_LABELS = [
    'damage_single' => '相手1人にダメージ',
    'damage_all'    => '相手全員にダメージ',
    'heal_single'   => '敵の仲間1体を回復',
    'heal_all'      => '敵の仲間全員を回復',
    'taunt'         => '受けるダメージを軽減',
    'buff_atk'      => '敵の仲間全員の攻撃アップ',
    'debuff_def'    => '相手全員の防御ダウン',
];

/** 新しく敵を作るときの初期値 */
const ENEMY_DEFAULTS = [
    'name' => '', 'hp' => 1000, 'atk' => 150, 'def' => 60, 'spd' => 100, 'weakness' => null, 'resistance' => null, 'image' => null,
    'skill_id' => null, 'skill_name' => '', 'skill_effect' => '', 'skill_power' => 100, 'skill_cooldown' => 3, 'skill_duration' => 0,
];

/**
 * 敵の画像ファイル名の一覧
 */
function list_enemy_image_files(): array
{
    return array_map('basename', list_image_files(IMAGE_DIR_ENEMY));
}

/**
 * 敵の一覧（スキルと、出てくるステージ付き）
 */
function fetch_enemy_list(PDO $pdo): array
{
    $enemies = $pdo->query("
        SELECT e.*, s.name AS skill_name, s.effect AS skill_effect, s.power AS skill_power,
               s.cooldown AS skill_cooldown, s.duration AS skill_duration
        FROM enemies e LEFT JOIN skills s ON s.id = e.skill_id
        ORDER BY e.id
    ")->fetchAll();
    $used = [];
    foreach ($pdo->query("
        SELECT DISTINCT sw.enemy_id, st.id, st.name FROM stage_waves sw JOIN stages st ON st.id = sw.stage_id ORDER BY st.id
    ")->fetchAll() as $row) {
        $used[(int)$row['enemy_id']][] = "{$row['id']}. {$row['name']}";
    }
    foreach ($enemies as &$e) {
        $e['image_url'] = enemy_image_url($e['image']);
        $e['stages'] = $used[(int)$e['id']] ?? [];
    }
    return $enemies;
}

function admin_int(array $in, string $key, array $range, string $label): int
{
    $value = filter_var($in[$key] ?? '', FILTER_VALIDATE_INT);
    if ($value === false || $value < $range[0] || $value > $range[1]) {
        throw new GameException("{$label}は {$range[0]}〜{$range[1]} の整数で入力してください。");
    }
    return $value;
}

/**
 * 敵のスキルの説明文（敵から見た書き方）
 */
function enemy_skill_description(array $e): string
{
    if (empty($e['skill_id'])) {
        return '—';
    }
    $p = (int)$e['skill_power'];
    $d = (int)$e['skill_duration'];
    $text = match ($e['skill_effect']) {
        'damage_single' => "相手1人に攻撃力の{$p}%のダメージ",
        'damage_all'    => "相手全員に攻撃力の{$p}%のダメージ",
        'heal_single'   => "HPの割合が一番低い仲間を、攻撃力の{$p}%回復",
        'heal_all'      => "仲間全員を、攻撃力の{$p}%回復",
        'taunt'         => "{$d}ターンの間、受けるダメージを{$p}%軽減",
        'buff_atk'      => "{$d}ターンの間、仲間全員の攻撃力を{$p}%アップ",
        'debuff_def'    => "{$d}ターンの間、相手全員の防御力を{$p}%ダウン",
        default         => '',
    };
    return "{$e['skill_name']}：{$text}（{$e['skill_cooldown']}ターンに1回）";
}

/**
 * 敵の入力値の確認（不正なら GameException）
 */
function admin_validate_enemy(array $in, array $image_files): array
{
    $name = trim((string)($in['name'] ?? ''));
    if ($name === '' || mb_strlen($name) > 50) {
        throw new GameException('名前を50文字以内で入力してください。');
    }
    $v = ['name' => $name];
    foreach (ENEMY_STAT_RANGES as $key => $range) {
        $v[$key] = admin_int($in, $key, $range, STAT_LABELS[$key]);
    }
    foreach (['weakness' => '弱点', 'resistance' => '耐性'] as $key => $label) {
        $value = ($in[$key] ?? '') ?: null;
        if ($value !== null && !isset(ATTRIBUTES[$value])) {
            throw new GameException("{$label}の属性が正しくありません。");
        }
        $v[$key] = $value;
    }
    if ($v['weakness'] !== null && $v['weakness'] === $v['resistance']) {
        throw new GameException('弱点と耐性に同じ属性は選べません。');
    }
    $image = ($in['image'] ?? '') ?: null;
    if ($image !== null && !in_array($image, $image_files, true)) {
        throw new GameException('敵の画像が見つかりません。');
    }
    $v['image'] = $image;

    // スキル（効果を「なし」にするとスキルを使わない）
    $effect = ($in['skill_effect'] ?? '') ?: null;
    $v['skill'] = null;
    if ($effect !== null) {
        if (!isset(ENEMY_SKILL_LABELS[$effect])) {
            throw new GameException('スキルの効果が正しくありません。');
        }
        $skill_name = trim((string)($in['skill_name'] ?? ''));
        if ($skill_name === '' || mb_strlen($skill_name) > 50) {
            throw new GameException('スキル名を50文字以内で入力してください。');
        }
        $v['skill'] = [
            'name' => $skill_name, 'effect' => $effect,
            'power' => admin_int($in, 'skill_power', ENEMY_SKILL_RANGES['power'], 'スキルの効果量'),
            'cooldown' => admin_int($in, 'skill_cooldown', ENEMY_SKILL_RANGES['cooldown'], 'スキルのクールタイム'),
            'duration' => admin_int($in, 'skill_duration', ENEMY_SKILL_RANGES['duration'], 'スキルの持続ターン'),
        ];
        if (in_array($effect, ['taunt', 'buff_atk', 'debuff_def'], true) && $v['skill']['duration'] < 1) {
            throw new GameException('挑発・強化・弱体化のスキルは、持続ターンを1以上にしてください。');
        }
    }
    return $v;
}

/**
 * 敵のスキルを保存する。戻り値は skills.id（スキルなしなら null）
 * このスキルを他の敵・キャラが使っていなければ書き換え、使っていれば新しく作る（他に影響しないように）
 */
function admin_save_enemy_skill(PDO $pdo, ?array $skill, ?int $current_skill_id, ?int $enemy_id): ?int
{
    if ($skill === null) {
        return null;
    }
    $shared = true;
    if ($current_skill_id !== null) {
        $stmt = $pdo->prepare("
            SELECT (SELECT COUNT(*) FROM cards WHERE skill_id = ?) + (SELECT COUNT(*) FROM enemies WHERE skill_id = ? AND id <> ?)
        ");
        $stmt->execute([$current_skill_id, $current_skill_id, $enemy_id ?? 0]);
        $shared = (int)$stmt->fetchColumn() > 0;
    }
    $values = [$skill['name'], $skill['effect'], $skill['power'], $skill['cooldown'], $skill['duration']];
    if ($current_skill_id !== null && !$shared) {
        $stmt = $pdo->prepare("UPDATE skills SET name = ?, effect = ?, power = ?, cooldown = ?, duration = ? WHERE id = ?");
        $stmt->execute([...$values, $current_skill_id]);
        return $current_skill_id;
    }
    $stmt = $pdo->prepare("INSERT INTO skills (name, effect, power, cooldown, duration) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute($values);
    return (int)$pdo->lastInsertId();
}

/**
 * 敵を登録する（$enemy_id があれば更新）。戻り値は敵の ID
 */
function admin_save_enemy(PDO $pdo, array $v, ?int $enemy_id): int
{
    $pdo->beginTransaction();
    try {
        $current_skill_id = null;
        if ($enemy_id !== null) {
            $stmt = $pdo->prepare("SELECT skill_id FROM enemies WHERE id = ? FOR UPDATE");
            $stmt->execute([$enemy_id]);
            $row = $stmt->fetch();
            if (!$row) {
                throw new GameException('敵が見つかりません。');
            }
            $current_skill_id = $row['skill_id'] !== null ? (int)$row['skill_id'] : null;
        }
        $skill_id = admin_save_enemy_skill($pdo, $v['skill'], $current_skill_id, $enemy_id);
        $values = [$v['name'], $v['hp'], $v['atk'], $v['def'], $v['spd'], $v['weakness'], $v['resistance'], $skill_id, $v['image']];

        if ($enemy_id === null) {
            // enemies.id は自動採番ではないので、今の最大 + 1 にする
            $enemy_id = (int)$pdo->query("SELECT COALESCE(MAX(id), 0) + 1 FROM enemies FOR UPDATE")->fetchColumn();
            $stmt = $pdo->prepare("
                INSERT INTO enemies (id, name, hp, atk, def, spd, weakness, resistance, skill_id, image) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$enemy_id, ...$values]);
        } else {
            $stmt = $pdo->prepare("
                UPDATE enemies SET name = ?, hp = ?, atk = ?, def = ?, spd = ?, weakness = ?, resistance = ?, skill_id = ?, image = ? WHERE id = ?
            ");
            $stmt->execute([...$values, $enemy_id]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $enemy_id;
}

/**
 * 敵を削除する。ステージに出てくる敵は、先にステージから外してもらう
 * 戻り値は削除した敵の名前
 */
function admin_delete_enemy(PDO $pdo, int $enemy_id): string
{
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT name FROM enemies WHERE id = ? FOR UPDATE");
        $stmt->execute([$enemy_id]);
        $name = $stmt->fetchColumn();
        if ($name === false) {
            throw new GameException('敵が見つかりません。');
        }
        $stmt = $pdo->prepare("
            SELECT DISTINCT st.name FROM stage_waves sw JOIN stages st ON st.id = sw.stage_id WHERE sw.enemy_id = ? ORDER BY st.id
        ");
        $stmt->execute([$enemy_id]);
        if ($stages = $stmt->fetchAll(PDO::FETCH_COLUMN)) {
            throw new GameException("「{$name}」はステージ（" . implode('・', $stages) . '）に出てくるので削除できません。先にステージの敵を変えてください。');
        }
        $pdo->prepare("DELETE FROM enemies WHERE id = ?")->execute([$enemy_id]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $name;
}

// ---------------------------------------------------------------
// ステージ
// ---------------------------------------------------------------

/**
 * ステージの一覧と、ウェーブごとの敵の ID [stage_id => [wave => [position => enemy_id]]]
 */
function fetch_stage_admin_list(PDO $pdo): array
{
    $stages = $pdo->query("SELECT * FROM stages ORDER BY id")->fetchAll();
    $waves = [];
    foreach ($pdo->query("SELECT stage_id, wave, position, enemy_id FROM stage_waves ORDER BY stage_id, wave, position")->fetchAll() as $row) {
        $waves[(int)$row['stage_id']][(int)$row['wave']][] = (int)$row['enemy_id'];
    }
    foreach ($stages as &$s) {
        $s['wave_enemies'] = $waves[(int)$s['id']] ?? [];
    }
    return $stages;
}

/**
 * ステージの入力値の確認（不正なら GameException）
 * $in['waves'][ウェーブ][枠] = 敵の ID（空欄はその枠に敵なし）。敵が1人もいないウェーブは詰める
 */
function admin_validate_stage(PDO $pdo, array $in): array
{
    $name = trim((string)($in['name'] ?? ''));
    if ($name === '' || mb_strlen($name) > 50) {
        throw new GameException('ステージ名を50文字以内で入力してください。');
    }
    $description = trim(preg_replace('/\s+/u', ' ', (string)($in['description'] ?? '')));
    if (mb_strlen($description) > 255) {
        throw new GameException('説明は255文字以内で入力してください。');
    }
    $v = ['name' => $name, 'description' => $description, 'is_boss' => !empty($in['is_boss'])];
    $labels = ['recommended_level' => '推奨レベル', 'target_turns' => '★3 の目標ターン', 'exp' => '経験値'];
    foreach (STAGE_RANGES as $key => $range) {
        $v[$key] = admin_int($in, $key, $range, $labels[$key]);
    }

    $enemy_ids = array_map('intval', $pdo->query("SELECT id FROM enemies")->fetchAll(PDO::FETCH_COLUMN));
    $waves = [];
    for ($w = 1; $w <= STAGE_MAX_WAVES; $w++) {
        $wave = [];
        for ($p = 1; $p <= STAGE_MAX_WAVE_ENEMIES; $p++) {
            $id = (int)($in['waves'][$w][$p] ?? 0);
            if ($id === 0) {
                continue;
            }
            if (!in_array($id, $enemy_ids, true)) {
                throw new GameException("ウェーブ{$w} の敵が見つかりません。");
            }
            $wave[] = $id;
        }
        if ($wave) {
            $waves[] = $wave;
        }
    }
    if (!$waves) {
        throw new GameException('敵を1体以上選んでください。');
    }
    $v['waves'] = $waves;
    return $v;
}

/**
 * ステージを更新する（名前・説明・推奨レベルなどと、ウェーブの敵）
 */
function admin_save_stage(PDO $pdo, int $stage_id, array $v): void
{
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT id FROM stages WHERE id = ? FOR UPDATE");
        $stmt->execute([$stage_id]);
        if (!$stmt->fetch()) {
            throw new GameException('ステージが見つかりません。');
        }
        $stmt = $pdo->prepare("
            UPDATE stages SET name = ?, description = ?, recommended_level = ?, target_turns = ?, exp = ?, is_boss = ? WHERE id = ?
        ");
        $stmt->execute([$v['name'], $v['description'], $v['recommended_level'], $v['target_turns'], $v['exp'], (int)$v['is_boss'], $stage_id]);

        $pdo->prepare("DELETE FROM stage_waves WHERE stage_id = ?")->execute([$stage_id]);
        $stmt = $pdo->prepare("INSERT INTO stage_waves (stage_id, wave, position, enemy_id) VALUES (?, ?, ?, ?)");
        foreach ($v['waves'] as $w => $enemies) {
            foreach ($enemies as $p => $enemy_id) {
                $stmt->execute([$stage_id, $w + 1, $p + 1, $enemy_id]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
