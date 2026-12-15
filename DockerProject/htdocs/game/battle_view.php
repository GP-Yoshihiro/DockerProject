<?php
// バトルの再生: サーバで計算済みのバトルログ（JSON）を、/js/battle_view.js が演出として再生する
// 報酬はバトルを実行した時点（POST）で付与済み。この画面は何度開いても結果は変わらない
require_once __DIR__ . '/../../lib/game_battle_lib.php';

$user_id = GAME_USER_ID;
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$battle = fetch_game_battle($pdo, $user_id, $id);
if (!$battle) {
    header('Location: index.php');
    exit;
}
$log = $battle['log'];
$rewards = $battle['rewards'];
$result = $battle['result'];
$stars = (int)$battle['stars'];

// 経験値の行に出す顔アイコン（バトルに出た味方の画像）
$ally_images = [];
foreach ($log['units'] as $u) {
    if ($u['side'] === 'ally') {
        $ally_images[$u['name']] = $u['image'];
    }
}

// 勝ったら「次のステージへ」を出す（次のステージがあるとき）
$next_stage_id = null;
if ($log['mode'] === 'stage' && $result === 'win') {
    $stmt = $pdo->prepare("SELECT id FROM stages WHERE id > ? ORDER BY id LIMIT 1");
    $stmt->execute([(int)$battle['stage_id']]);
    $next_stage_id = $stmt->fetchColumn() ?: null;
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <?php render_game_head($log['title']); ?>
    <script>document.documentElement.classList.add('js');</script>
</head>
<body class="battle-page">
    <?php render_game_header($pdo, $user_id); ?>
    <h1 class="battle-title">
        <span class="battle-mode"><?= $log['mode'] === 'stage' ? 'ステージ ' . (int)$battle['stage_id'] : '対戦' ?></span>
        <?= htmlspecialchars($log['title']) ?>
    </h1>

    <div class="battle mode-<?= htmlspecialchars($log['mode']) ?>" id="battle" data-stars="<?= $stars ?>">
        <div class="battle-info">
            <span class="battle-wave" id="battle-wave"></span>
            <span class="battle-turn" id="battle-turn"></span>
        </div>
        <div class="battle-side enemies" id="battle-enemies"></div>
        <div class="battle-banner" id="battle-banner" aria-live="polite"></div>
        <div class="battle-side allies" id="battle-allies"></div>

        <!-- スキルのカットイン（帯の上を立ち絵とスキル名が横切る） -->
        <div class="skill-cutin" id="battle-cutin" aria-hidden="true">
            <img alt="">
            <div class="skill-cutin-text"><span class="skill-cutin-name"></span><strong class="skill-cutin-skill"></strong></div>
        </div>
        <!-- 開始・ウェーブ・決着の大きな文字 -->
        <div class="battle-splash" id="battle-splash" aria-hidden="true"><span class="splash-sub"></span><strong class="splash-main"></strong></div>

        <div class="battle-controls">
            <button type="button" data-speed="1" class="speed active">等速</button>
            <button type="button" data-speed="2" class="speed">2倍速</button>
            <button type="button" data-speed="3" class="speed">3倍速</button>
            <button type="button" id="battle-skip">スキップ</button>
        </div>
    </div>

    <section class="panel result-panel result-<?= htmlspecialchars($result) ?>" id="battle-result">
        <div class="result-head">
            <h2 class="result-title"><?= BATTLE_RESULT_LABELS[$result] ?></h2>
            <?php if ($log['mode'] === 'stage' && $result === 'win'): ?>
                <p class="result-stars" aria-label="★<?= $stars ?>">
                    <?php for ($i = 1; $i <= 3; $i++): ?>
                        <span class="<?= $i <= $stars ? 'on' : 'off' ?>" style="--i: <?= $i ?>">★</span>
                    <?php endfor; ?>
                </p>
            <?php endif; ?>
            <p class="result-turns">
                <strong><?= (int)$battle['turns'] ?></strong>ターン<?= $log['mode'] === 'stage' ? "<span>目標 {$log['meta']['target_turns']}ターン</span>" : '' ?>
            </p>
            <?php if ($rewards['first_clear']): ?>
                <p class="first-clear">初回クリア</p>
            <?php endif; ?>
        </div>

        <?php if ($rewards['items']): ?>
            <h3>獲得アイテム</h3>
            <ul class="loot">
                <?php foreach ($rewards['items'] as $i => $r): ?>
                    <li class="loot-item<?= $r['first'] ? ' first' : '' ?>" style="--i: <?= $i ?>">
                        <?= item_icon((int)($r['item_id'] ?? 0), 'big') ?>
                        <span class="loot-name"><?= htmlspecialchars($r['name']) ?></span>
                        <strong class="loot-qty">×<?= number_format($r['quantity']) ?></strong>
                        <?php if ($r['first']): ?><span class="first-badge">初回</span><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <h3>経験値</h3>
        <ul class="exp-list">
            <?php foreach ($rewards['exp'] as $e): ?>
                <?php $leveled = $e['level_after'] > $e['level_before']; ?>
                <li class="exp-row<?= $leveled ? ' leveled' : '' ?>">
                    <?php if (isset($ally_images[$e['name']])): ?>
                        <img src="<?= htmlspecialchars($ally_images[$e['name']]) ?>" alt="">
                    <?php endif; ?>
                    <span class="exp-name"><?= htmlspecialchars($e['name']) ?></span>
                    <span class="exp-gain">+<?= (int)$e['gained'] ?> EXP</span>
                    <span class="exp-level">
                        <?php if ($leveled): ?>
                            Lv<?= (int)$e['level_before'] ?> → <strong>Lv<?= (int)$e['level_after'] ?></strong>
                            <span class="level-up">LEVEL UP</span>
                        <?php else: ?>
                            Lv<?= (int)$e['level_after'] ?>
                        <?php endif; ?>
                        <?php if ($e['level_after'] >= $e['level_cap']): ?>
                            <span class="muted">上限（進化で上限アップ）</span>
                        <?php endif; ?>
                    </span>
                </li>
            <?php endforeach; ?>
        </ul>

        <div class="result-actions">
            <?php if ($log['mode'] === 'stage'): ?>
                <?php if ($next_stage_id): ?>
                    <a class="btn-link" href="stages.php?team_id=<?= (int)$battle['team_id'] ?>#stage-<?= (int)$next_stage_id ?>">次のステージへ</a>
                <?php endif; ?>
                <form method="post" action="stages.php" class="inline-form">
                    <input type="hidden" name="stage_id" value="<?= (int)$battle['stage_id'] ?>">
                    <input type="hidden" name="team_id" value="<?= (int)$battle['team_id'] ?>">
                    <button type="submit" class="btn-battle">もう一度挑戦</button>
                </form>
                <a href="stages.php?team_id=<?= (int)$battle['team_id'] ?>">ステージ選択</a>
            <?php else: ?>
                <a class="btn-link" href="pvp.php">対戦相手の選択へ</a>
                <a href="/battle/ranking.php">ランキング</a>
            <?php endif; ?>
            <a href="/card/card_list.php">キャラの育成</a>
            <a href="index.php">ホーム</a>
        </div>
    </section>

    <section class="panel">
        <h2>バトルログ</h2>
        <ol class="battle-log" id="battle-log"></ol>
        <noscript><p>JavaScript を有効にすると、バトルの演出とログが表示されます。</p></noscript>
        <details>
            <summary>バトルログ（JSON）</summary>
            <pre class="json-view"><?= htmlspecialchars(json_encode($log, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></pre>
        </details>
    </section>

    <!-- 演出用のデータ（サーバで計算したバトルの経過） -->
    <script type="application/json" id="battle-data"><?= json_encode($log, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
    <script src="/js/battle_view.js" defer></script>
    <script src="/js/submit-once.js" defer></script>
</body>
</html>
