<?php
require_once __DIR__ . '/../../lib/team_lib.php';

$user_id = GAME_USER_ID;

$stmt = $pdo->prepare("SELECT id, name FROM user_teams WHERE user_id = ? ORDER BY id");
$stmt->execute([$user_id]);
$teams = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <?php render_game_head('チーム編成'); ?>
</head>
<body>
    <?php render_game_header($pdo, $user_id); ?>
    <h1>チーム編成</h1>

    <?php if (isset($_GET['saved'])): ?>
        <p class="notice">チーム編成を保存しました。</p>
    <?php endif; ?>

    <?php foreach ($teams as $team): ?>
        <?php
        $members = fetch_team_members($pdo, (int)$team['id']);
        $power = array_sum(array_column($members, 'power'));
        ?>
        <section class="panel team-panel">
            <div class="team-panel-head">
                <h2><?= htmlspecialchars($team['name']) ?></h2>
                <span class="squad-power">戦力 <strong><?= number_format($power) ?></strong></span>
            </div>
            <div class="squad squad-view">
                <?php for ($pos = 1; $pos <= TEAM_SIZE; $pos++): ?>
                    <?php if (isset($members[$pos])): ?>
                        <?php $m = $members[$pos]; $has_stand = !str_ends_with($m['stand_url'], CARD_NO_IMAGE); ?>
                        <a class="slot" href="/card/card_detail.php?id=<?= (int)$m['user_card_id'] ?>">
                            <span class="slot-no">枠<?= $pos ?></span>
                            <span class="slot-art"><img src="<?= htmlspecialchars($has_stand ? $m['stand_url'] : $m['icon_url']) ?>" alt="" class="<?= $has_stand ? 'stand-cutout' : 'is-icon' ?>" data-cutout-size="600"<?= $has_stand ? stand_frame_attr($m['stand_url']) : '' ?> loading="lazy"></span>
                            <span class="slot-info">
                                <span class="slot-badges"><span class="rank-chip rarity-<?= (int)$m['rarity'] ?>"><?= htmlspecialchars(rarity_label((int)$m['rarity'])) ?></span><?= attribute_badge($m['attribute']) ?><span class="role-badge"><?= htmlspecialchars(role_label($m['role'])) ?></span></span>
                                <strong class="slot-name"><?= htmlspecialchars($m['name']) ?></strong>
                                <span class="slot-sub">Lv<?= (int)$m['level'] ?>・戦力 <?= number_format($m['power']) ?></span>
                                <?php if ($m['engine_name']): ?><span class="slot-sub">音動機: <?= htmlspecialchars($m['engine_name']) ?></span><?php endif; ?>
                            </span>
                        </a>
                    <?php else: ?>
                        <a class="slot is-empty" href="team_edit.php?team_id=<?= (int)$team['id'] ?>">
                            <span class="slot-no">枠<?= $pos ?></span>
                            <span class="slot-art"><span class="slot-empty-text">空き</span></span>
                        </a>
                    <?php endif; ?>
                <?php endfor; ?>
            </div>
            <p class="team-panel-actions">
                <a class="btn-link" href="team_edit.php?team_id=<?= (int)$team['id'] ?>">編成する</a>
                <?php if ($members): ?>
                    <a href="/game/stages.php?team_id=<?= (int)$team['id'] ?>">このチームでステージへ</a>
                <?php endif; ?>
            </p>
        </section>
    <?php endforeach; ?>

    <p><a href="/game/">ゲームのホームに戻る</a></p>
    <script src="/js/stand_cutout.js" defer></script>
</body>
</html>
