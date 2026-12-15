<?php
// ゲームのホーム
require_once __DIR__ . '/../../lib/game_battle_lib.php';
require_once __DIR__ . '/../../lib/team_lib.php'; // TEAM_SIZE

$user_id = GAME_USER_ID;
$teams = fetch_teams_with_power($pdo, $user_id);
$stages = fetch_stage_list($pdo, $user_id);
$cleared = count(array_filter($stages, fn ($s) => (int)$s['clear_count'] > 0));
$stars = array_sum(array_column($stages, 'best_stars'));
$max_stars = count($stages) * 3;
$recent = fetch_recent_battles($pdo, $user_id);

// 出撃するチーム: メンバーがいる最初のチーム
$main_team = null;
foreach ($teams as $t) {
    if ($t['cards']) {
        $main_team = $t;
        break;
    }
}

// 次の作戦: まだクリアしていない、解放済みのステージ。全部クリアしていたら ★3 でないステージ
$next_stage = null;
foreach ($stages as $s) {
    if ($s['unlocked'] && (int)$s['clear_count'] === 0) {
        $next_stage = $s;
        break;
    }
}
if ($next_stage === null) {
    foreach ($stages as $s) {
        if ((int)$s['best_stars'] < 3) {
            $next_stage = $s;
            break;
        }
    }
}
$all_complete = $stages && $next_stage === null;

// 次のステージに出てくる一番強い敵（最後のウェーブの先頭）をホームに大きく出す
$featured_enemy = null;
if ($next_stage && $next_stage['waves']) {
    $last_wave = end($next_stage['waves']);
    $featured_enemy = $last_wave[count($last_wave) - 1];
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <?php render_game_head('ホーム'); ?>
</head>
<body class="home-page">
    <?php render_game_header($pdo, $user_id); ?>

    <section class="hero<?= $next_stage && $next_stage['is_boss'] ? ' hero-boss' : '' ?>">
        <div class="hero-text">
            <?php if ($next_stage): ?>
                <p class="hero-kicker"><?= (int)$next_stage['clear_count'] === 0 ? '次の作戦' : '★3 を目指す' ?> ・ ステージ <?= (int)$next_stage['id'] ?></p>
                <h1 class="hero-title"><?= htmlspecialchars($next_stage['name']) ?></h1>
                <p class="hero-desc"><?= htmlspecialchars($next_stage['description']) ?></p>
                <p class="hero-meta">
                    推奨 Lv<?= (int)$next_stage['recommended_level'] ?>
                    <span>ウェーブ <?= count($next_stage['waves']) ?></span>
                    <?php if ($main_team): ?><span>戦力 <?= number_format($main_team['power']) ?></span><?php endif; ?>
                </p>
                <?php if ($main_team): ?>
                    <form method="post" action="stages.php" class="hero-actions">
                        <input type="hidden" name="stage_id" value="<?= (int)$next_stage['id'] ?>">
                        <input type="hidden" name="team_id" value="<?= (int)$main_team['id'] ?>">
                        <button type="submit" class="btn-battle btn-hero">出撃</button>
                        <a class="hero-sub" href="stages.php">ステージを選ぶ</a>
                    </form>
                <?php else: ?>
                    <p class="hero-actions"><a class="btn-link" href="/team/team_list.php">チームを編成する</a></p>
                <?php endif; ?>
            <?php elseif ($all_complete): ?>
                <p class="hero-kicker">全ステージ ★3 達成</p>
                <h1 class="hero-title">ホロウ制圧完了</h1>
                <p class="hero-desc">すべてのステージを最高評価でクリアしました。対戦でランキングの上位を目指しましょう。</p>
                <p class="hero-actions"><a class="btn-link" href="pvp.php">対戦へ</a></p>
            <?php else: ?>
                <h1 class="hero-title">ステージがありません</h1>
                <p class="hero-desc">登録画面でステージを登録すると、ここに次の作戦が表示されます。</p>
            <?php endif; ?>
        </div>

        <div class="hero-art" aria-hidden="true">
            <?php if ($featured_enemy): ?>
                <img class="hero-enemy" src="<?= htmlspecialchars($featured_enemy['image_url']) ?>" alt="">
            <?php endif; ?>
            <?php if ($main_team): ?>
                <div class="hero-squad">
                    <?php foreach ($main_team['cards'] as $i => $c): ?>
                        <img class="hero-member m<?= $i ?> stand-cutout" data-cutout-size="600"<?= stand_frame_attr($c['stand_url']) ?> src="<?= htmlspecialchars($c['stand_url']) ?>" alt="" loading="lazy">
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="hero-progress">
            <div>
                <span class="hero-progress-label">ステージ攻略</span>
                <strong><?= $cleared ?><small> / <?= count($stages) ?></small></strong>
                <div class="meter"><span style="width: <?= $stages ? $cleared / count($stages) * 100 : 0 ?>%"></span></div>
            </div>
            <div>
                <span class="hero-progress-label">獲得した ★</span>
                <strong><?= $stars ?><small> / <?= $max_stars ?></small></strong>
                <div class="meter meter-gold"><span style="width: <?= $max_stars ? $stars / $max_stars * 100 : 0 ?>%"></span></div>
            </div>
        </div>
    </section>

    <nav class="home-grid" aria-label="ゲームのメニュー">
        <a class="home-tile tile-major tile-stage" href="stages.php">
            <strong>ステージ</strong>
            <span>クリア <?= $cleared ?> / <?= count($stages) ?>・★ <?= $stars ?> / <?= $max_stars ?></span>
        </a>
        <a class="home-tile tile-major tile-pvp" href="pvp.php">
            <strong>対戦</strong>
            <span>他のユーザーのチームと戦う</span>
        </a>
        <a class="home-tile tile-major tile-gacha" href="/gacha/gacha_form.php">
            <?= item_icon(ITEM_STONE, 'big tile-icon') ?>
            <strong>ガチャ</strong>
            <span>ガチャ石でキャラと音動機を入手</span>
        </a>
        <a class="home-tile" href="/card/card_list.php"><strong>キャラ</strong><span>レベルアップ・進化・音動機の装備</span></a>
        <a class="home-tile" href="/card/engine_list.php"><strong>音動機</strong><span>キャラの装備。レベルアップ・進化</span></a>
        <a class="home-tile" href="/team/team_list.php"><strong>チーム編成</strong><span>3人で出撃</span></a>
        <a class="home-tile" href="items.php"><?= item_icon(21, 'tile-icon') ?><strong>アイテム</strong><span>所持アイテム</span></a>
        <a class="home-tile" href="shop.php"><?= item_icon(ITEM_MEDAL, 'tile-icon') ?><strong>ショップ</strong><span>メダルで交換</span></a>
        <a class="home-tile" href="/battle/ranking.php"><strong>ランキング</strong><span>対戦の勝率（1分ごとに更新）</span></a>
    </nav>

    <h2>チーム</h2>
    <div class="team-strip">
        <?php foreach ($teams as $t): ?>
            <a class="team-card" href="/team/team_edit.php?team_id=<?= (int)$t['id'] ?>">
                <span class="team-card-head">
                    <strong><?= htmlspecialchars($t['name']) ?></strong>
                    <span>戦力 <?= number_format($t['power']) ?></span>
                </span>
                <span class="team-card-faces">
                    <?php for ($i = 0; $i < TEAM_SIZE; $i++): ?>
                        <?php if (isset($t['cards'][$i])): ?>
                            <?php $c = $t['cards'][$i]; ?>
                            <span class="face rarity-<?= (int)$c['rarity'] ?>" title="<?= htmlspecialchars("{$c['name']} Lv{$c['level']}") ?>">
                                <img src="<?= htmlspecialchars($c['icon_url']) ?>" alt="<?= htmlspecialchars($c['name']) ?>" loading="lazy">
                                <span class="face-lv">Lv<?= (int)$c['level'] ?></span>
                            </span>
                        <?php else: ?>
                            <span class="face empty">空き</span>
                        <?php endif; ?>
                    <?php endfor; ?>
                </span>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if ($recent): ?>
        <h2>最近のバトル</h2>
        <ul class="recent-list">
            <?php foreach ($recent as $b): ?>
                <li class="recent result-<?= htmlspecialchars($b['result']) ?>">
                    <span class="recent-result"><?= BATTLE_RESULT_LABELS[$b['result']] ?></span>
                    <span class="recent-body">
                        <strong><?= htmlspecialchars($b['mode'] === 'stage' ? $b['stage_name'] : "対戦: {$b['opponent_name']}") ?></strong>
                        <span class="muted"><?= htmlspecialchars(date('n/j H:i', strtotime($b['created_at']))) ?>・<?= (int)$b['turns'] ?>ターン</span>
                    </span>
                    <?php if ($b['mode'] === 'stage' && $b['result'] === 'win'): ?>
                        <span class="stars" aria-label="★<?= (int)$b['stars'] ?>"><?= str_repeat('★', (int)$b['stars']) . str_repeat('☆', 3 - (int)$b['stars']) ?></span>
                    <?php endif; ?>
                    <a class="recent-replay" href="battle_view.php?id=<?= (int)$b['id'] ?>">再生</a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <p class="links dev-links">
        開発用:
        <a href="debug.php">デバッグ（アイテムの付与）</a>
        <a href="admin.php">登録画面（キャラ・音動機・ピックアップ・敵・ステージ）</a>
        <a href="/">メニューに戻る</a>
    </p>
    <script src="/js/stand_cutout.js" defer></script>
    <script src="/js/submit-once.js" defer></script>
</body>
</html>
