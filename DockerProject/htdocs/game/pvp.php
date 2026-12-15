<?php
// 対戦（PvP）: 他のユーザーのチームとオートバトル。結果は対戦履歴に入り、cron のランキングに反映される
require_once __DIR__ . '/../../lib/game_battle_lib.php';

$user_id = GAME_USER_ID;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $opponent_id = filter_input(INPUT_POST, 'opponent_id', FILTER_VALIDATE_INT) ?: 0;
    $team_id = filter_input(INPUT_POST, 'team_id', FILTER_VALIDATE_INT) ?: 0;
    try {
        $battle_id = run_pvp_battle($pdo, $user_id, $opponent_id, $team_id);
        header('Location: battle_view.php?id=' . $battle_id);
        exit;
    } catch (GameException $e) {
        flash_set('error', $e->getMessage());
        header('Location: pvp.php');
        exit;
    }
}

$opponents = fetch_pvp_opponents($pdo, $user_id);
$teams = fetch_teams_with_power($pdo, $user_id);
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <?php render_game_head('対戦'); ?>
</head>
<body>
    <?php render_game_header($pdo, $user_id); ?>
    <h1>対戦</h1>
    <?php render_flash(); ?>
    <p class="muted">
        相手のチームは CPU が操作します。対戦では属性の補正はありません。30ターンで決着がつかなければ引き分け。
        結果は<a href="/battle/ranking.php">対戦ランキング</a>に反映されます（1分ごとに更新）。
    </p>
    <ul class="pvp-rewards">
        <li class="win"><b>勝ち</b><?= item_icon(ITEM_STONE) ?><?= PVP_REWARDS['win']['items'][ITEM_STONE] ?> <?= item_icon(ITEM_GOLD) ?><?= PVP_REWARDS['win']['items'][ITEM_GOLD] ?> <span>経験値 <?= PVP_REWARDS['win']['exp'] ?></span></li>
        <li><b>引き分け</b><?= item_icon(ITEM_GOLD) ?><?= PVP_REWARDS['draw']['items'][ITEM_GOLD] ?> <span>経験値 <?= PVP_REWARDS['draw']['exp'] ?></span></li>
        <li class="lose"><b>負け</b><span>経験値 <?= PVP_REWARDS['lose']['exp'] ?></span></li>
    </ul>

    <?php
    // 戦力の比較に使う自分のチーム（最初にメンバーがいるチーム）
    $my_power = 0;
    foreach ($teams as $t) {
        if ($t['cards']) {
            $my_power = $t['power'];
            break;
        }
    }
    ?>
    <?php foreach ($opponents as $o): ?>
        <?php
        $total = max(1, $my_power + $o['power']);
        $mine_pct = round($my_power / $total * 100);
        ?>
        <section class="panel rival">
            <div class="rival-head">
                <?php if ($o['rank_no'] !== null): ?>
                    <span class="rank-badge rank-<?= (int)$o['rank_no'] ?>"><?= (int)$o['rank_no'] ?><small>位</small></span>
                <?php endif; ?>
                <h2><?= htmlspecialchars($o['name']) ?></h2>
                <span class="muted">
                    <?php if ($o['rank_no'] !== null): ?>
                        <?= (int)$o['wins'] ?>勝 <?= (int)$o['losses'] ?>敗 <?= (int)$o['draws'] ?>分・勝率 <?= htmlspecialchars($o['win_rate']) ?>%
                    <?php else: ?>
                        ランキング集計前
                    <?php endif; ?>
                </span>
            </div>
            <div class="team-row rival-team">
                <?php foreach ($o['cards'] as $c): ?>
                    <div class="mini-card rarity-<?= (int)$c['rarity'] ?>">
                        <img src="<?= htmlspecialchars($c['icon_url']) ?>" alt="">
                        <span class="mini-name"><?= htmlspecialchars($c['name']) ?></span>
                        <span class="mini-sub"><?= attribute_badge($c['attribute']) ?> <?= htmlspecialchars(role_label($c['role'])) ?></span>
                        <span class="mini-sub">Lv<?= (int)$c['level'] ?> / 戦力 <?= number_format($c['power']) ?></span>
                        <?php if ($c['engine_name']): ?><span class="mini-sub">音動機: <?= htmlspecialchars($c['engine_name']) ?></span><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="power-compare" aria-label="戦力の比較">
                <span class="pc-label">あなた <b><?= number_format($my_power) ?></b></span>
                <div class="pc-bar"><span style="width: <?= $mine_pct ?>%"></span></div>
                <span class="pc-label rival-side"><b><?= number_format($o['power']) ?></b> 相手</span>
            </div>
            <form method="post" class="sortie">
                <input type="hidden" name="opponent_id" value="<?= (int)$o['id'] ?>">
                <label>
                    <span>出撃するチーム</span>
                    <select name="team_id" id="pvp-team-<?= (int)$o['id'] ?>">
                        <?php foreach ($teams as $t): ?>
                            <option value="<?= (int)$t['id'] ?>" <?= $t['cards'] ? '' : 'disabled' ?>><?= htmlspecialchars($t['name']) ?>（戦力 <?= number_format($t['power']) ?>）</option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit" class="btn-battle">対戦する</button>
            </form>
        </section>
    <?php endforeach; ?>
    <script src="/js/submit-once.js" defer></script>
</body>
</html>
