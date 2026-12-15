<?php
// ステージ選択 → 挑戦（POST）→ バトル再生画面へ
require_once __DIR__ . '/../../lib/game_battle_lib.php';

$user_id = GAME_USER_ID;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $stage_id = filter_input(INPUT_POST, 'stage_id', FILTER_VALIDATE_INT) ?: 0;
    $team_id = filter_input(INPUT_POST, 'team_id', FILTER_VALIDATE_INT) ?: 0;
    try {
        $battle_id = run_stage_battle($pdo, $user_id, $stage_id, $team_id);
        header('Location: battle_view.php?id=' . $battle_id);
        exit;
    } catch (GameException $e) {
        flash_set('error', $e->getMessage());
        header('Location: stages.php?team_id=' . $team_id);
        exit;
    }
}

$stages = fetch_stage_list($pdo, $user_id);
$teams = fetch_teams_with_power($pdo, $user_id);
$selected_team = filter_input(INPUT_GET, 'team_id', FILTER_VALIDATE_INT) ?: null;
if ($selected_team === null) {
    foreach ($teams as $t) {
        if ($t['cards']) {
            $selected_team = (int)$t['id'];
            break;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <?php render_game_head('ステージ'); ?>
</head>
<body class="stages-page">
    <?php render_game_header($pdo, $user_id); ?>
    <h1>ステージ</h1>
    <?php render_flash(); ?>
    <ul class="star-rules" aria-label="クリア評価">
        <li><span class="stars">★</span>クリア</li>
        <li><span class="stars">★★</span>誰も倒れずにクリア</li>
        <li><span class="stars">★★★</span>目標ターン以内にクリア</li>
        <li class="muted">弱点属性で攻撃するとダメージ1.5倍、耐性属性だと0.5倍</li>
    </ul>

    <ol class="route">
        <?php foreach ($stages as $s): ?>
            <?php
            $weak = $resist = [];
            foreach ($s['waves'] as $enemies) {
                foreach ($enemies as $e) {
                    if ($e['weakness']) { $weak[$e['weakness']] = true; }
                    if ($e['resistance']) { $resist[$e['resistance']] = true; }
                }
            }
            $first_rewards = array_filter($s['rewards'], fn ($r) => $r['kind'] === 'first');
            $repeat_rewards = array_filter($s['rewards'], fn ($r) => $r['kind'] === 'repeat');
            $is_cleared = (int)$s['clear_count'] > 0;
            $state = !$s['unlocked'] ? 'locked' : ($is_cleared ? 'cleared' : 'next');
            ?>
            <li class="station station-<?= $state ?><?= $s['is_boss'] ? ' station-boss' : '' ?>" id="stage-<?= (int)$s['id'] ?>">
                <span class="station-node" aria-hidden="true"><?= (int)$s['id'] ?></span>
                <section class="stage-card">
                    <div class="stage-head">
                        <h2>
                            <span class="stage-no">ステージ <?= (int)$s['id'] ?><?= $s['is_boss'] ? '・ボス' : '' ?><?= $state === 'next' ? '・次の作戦' : '' ?></span>
                            <?= htmlspecialchars($s['name']) ?>
                        </h2>
                        <span class="stars" aria-label="★<?= (int)$s['best_stars'] ?>"><?= str_repeat('★', (int)$s['best_stars']) . str_repeat('☆', 3 - (int)$s['best_stars']) ?></span>
                    </div>

                    <?php if (!$s['unlocked']): ?>
                        <p class="locked-text">前のステージをクリアすると解放</p>
                    <?php else: ?>
                        <p class="stage-desc"><?= htmlspecialchars($s['description']) ?></p>
                    <?php endif; ?>

                    <div class="enemy-row">
                        <?php foreach ($s['waves'] as $wave => $enemies): ?>
                            <div class="wave">
                                <span class="wave-label">W<?= $wave ?></span>
                                <?php foreach ($enemies as $e): ?>
                                    <figure class="enemy-card<?= $s['is_boss'] && $wave === array_key_last($s['waves']) ? ' boss' : '' ?>"
                                        title="<?= $s['unlocked'] ? htmlspecialchars("{$e['name']}（HP {$e['hp']} / 攻撃 {$e['atk']} / 防御 {$e['def']}）") : '？？？' ?>">
                                        <img src="<?= htmlspecialchars($e['image_url']) ?>" alt="" loading="lazy">
                                        <figcaption><?= $s['unlocked'] ? htmlspecialchars($e['name']) : '？？？' ?></figcaption>
                                    </figure>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($s['unlocked']): ?>
                        <dl class="stage-facts">
                            <div><dt>推奨</dt><dd>Lv<?= (int)$s['recommended_level'] ?></dd></div>
                            <div><dt>ウェーブ</dt><dd><?= count($s['waves']) ?></dd></div>
                            <div><dt>★3 目標</dt><dd><?= (int)$s['target_turns'] ?>ターン</dd></div>
                            <div><dt>経験値</dt><dd><?= (int)$s['exp'] ?></dd></div>
                            <div><dt>クリア</dt><dd><?= (int)$s['clear_count'] ?>回</dd></div>
                            <div class="fact-attr">
                                <dt>弱点</dt>
                                <dd><?php foreach (array_keys($weak) as $a) { echo attribute_badge($a), ' '; } ?><?= $weak ? '' : '—' ?></dd>
                            </div>
                            <?php if ($resist): ?>
                                <div class="fact-attr">
                                    <dt>耐性</dt>
                                    <dd><?php foreach (array_keys($resist) as $a) { echo attribute_badge($a), ' '; } ?></dd>
                                </div>
                            <?php endif; ?>
                        </dl>

                        <div class="rewards">
                            <?php if (!$is_cleared && $first_rewards): ?>
                                <div class="reward-group first">
                                    <span class="reward-head">初回報酬</span>
                                    <?php foreach ($first_rewards as $r): ?>
                                        <span class="reward-chip"><?= item_icon((int)$r['item_id']) ?><?= htmlspecialchars($r['name']) ?> <b>×<?= number_format($r['quantity']) ?></b></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <div class="reward-group">
                                <span class="reward-head">毎回の報酬</span>
                                <?php foreach ($repeat_rewards as $r): ?>
                                    <span class="reward-chip"><?= item_icon((int)$r['item_id']) ?><?= htmlspecialchars($r['name']) ?> <b>×<?= number_format($r['quantity']) ?></b><?= (int)$r['probability'] < 100 ? '<small>' . (int)$r['probability'] . '%</small>' : '' ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <form method="post" class="sortie">
                            <input type="hidden" name="stage_id" value="<?= (int)$s['id'] ?>">
                            <label>
                                <span>出撃するチーム</span>
                                <select name="team_id" id="team-<?= (int)$s['id'] ?>">
                                    <?php foreach ($teams as $t): ?>
                                        <option value="<?= (int)$t['id'] ?>" <?= (int)$t['id'] === $selected_team ? 'selected' : '' ?> <?= $t['cards'] ? '' : 'disabled' ?>>
                                            <?= htmlspecialchars($t['name']) ?>（戦力 <?= number_format($t['power']) ?>）
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <button type="submit" class="btn-battle">出撃</button>
                        </form>
                    <?php endif; ?>
                </section>
            </li>
        <?php endforeach; ?>
    </ol>
    <script src="/js/submit-once.js" defer></script>
</body>
</html>
