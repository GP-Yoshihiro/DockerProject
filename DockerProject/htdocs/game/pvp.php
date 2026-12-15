<?php
// 対戦（PvP）: 他のユーザーのチームとオートバトル。結果は対戦履歴に入り、cron のランキングに反映される
//   上: 出撃するチームを選ぶ（全部の相手で共通。js/pvp.js が各相手のフォームと戦力の比較を切り替える）と、勝敗ごとの報酬
//   相手ごとのカード: 相手の3人の立ち絵を並べた「VS」の場面、順位・成績・あなたとの対戦成績、戦力の比較と形勢（優勢 / 互角 / 劣勢）
//   下: 最近の対戦（結果とリプレイへのリンク）
//   JavaScript が無いときは、相手ごとのフォームにある選択欄でチームを選ぶ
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
$ready_teams = array_values(array_filter($teams, fn ($t) => $t['cards']));
$default_team = $ready_teams[0] ?? null;

// あなたとの対戦成績（相手ごと）と、最近の対戦
$h2h = [];
$stmt = $pdo->prepare("SELECT opponent_user_id, result, COUNT(*) AS n FROM game_battles WHERE user_id = ? AND mode = 'pvp' GROUP BY opponent_user_id, result");
$stmt->execute([$user_id]);
foreach ($stmt->fetchAll() as $row) {
    $h2h[(int)$row['opponent_user_id']][$row['result']] = (int)$row['n'];
}
$stmt = $pdo->prepare("
    SELECT g.id, g.result, g.turns, g.created_at, u.name AS opponent_name, t.name AS team_name
    FROM game_battles g JOIN users u ON u.id = g.opponent_user_id LEFT JOIN user_teams t ON t.id = g.team_id
    WHERE g.user_id = ? AND g.mode = 'pvp' ORDER BY g.id DESC LIMIT 5
");
$stmt->execute([$user_id]);
$recent = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT rank_no, win_rate FROM battle_rankings WHERE user_id = ?");
$stmt->execute([$user_id]);
$my_rank = $stmt->fetch() ?: null;

/** 戦力の比から形勢 */
$verdict = function (int $mine, int $theirs): array {
    $ratio = $theirs > 0 ? $mine / $theirs : 2;
    return match (true) {
        $ratio >= 1.15 => ['adv', '優勢'],
        $ratio <= 0.87 => ['dis', '劣勢'],
        default        => ['even', '互角'],
    };
};
$result_labels = ['win' => 'WIN', 'lose' => 'LOSE', 'draw' => 'DRAW'];

/** チームの3人のアイコン */
$team_icons = function (array $cards): string {
    $html = '';
    foreach ($cards as $c) {
        $html .= sprintf('<img src="%s" alt="%s" title="%s">', htmlspecialchars($c['icon_url']), htmlspecialchars($c['name']), htmlspecialchars($c['name']));
    }
    return $html;
};
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <?php render_game_head('対戦'); ?>
</head>
<body>
    <?php render_game_header($pdo, $user_id); ?>
    <header class="storage-head">
        <p class="storage-eyebrow">VERSUS</p>
        <h1>対戦</h1>
    </header>
    <?php render_flash(); ?>

    <div class="pvp-top">
        <section class="pvp-picker">
            <h2>出撃するチーム
                <?php if ($my_rank): ?>
                    <a class="pvp-myrank" href="/battle/ranking.php">あなたは <b><?= (int)$my_rank['rank_no'] ?></b>位・勝率 <?= htmlspecialchars($my_rank['win_rate']) ?>%</a>
                <?php else: ?>
                    <a class="pvp-myrank" href="/battle/ranking.php">ランキング未登録</a>
                <?php endif; ?>
            </h2>
            <?php if (!$ready_teams): ?>
                <p class="error">メンバーのいるチームがありません。<a href="/team/team_list.php">チーム編成</a>で3人を選んでください。</p>
            <?php endif; ?>
            <div class="pvp-teams" role="radiogroup" aria-label="出撃するチーム">
                <?php foreach ($teams as $t): ?>
                    <label class="pvp-team<?= $t['cards'] ? '' : ' is-empty' ?>">
                        <input type="radio" name="pick_team" value="<?= (int)$t['id'] ?>" data-power="<?= (int)$t['power'] ?>"
                            <?= $t['cards'] ? '' : 'disabled' ?> <?= $default_team && (int)$default_team['id'] === (int)$t['id'] ? 'checked' : '' ?>>
                        <span class="pvp-team-icons"><?= $t['cards'] ? $team_icons($t['cards']) : '<i>メンバーなし</i>' ?></span>
                        <span class="pvp-team-name"><?= htmlspecialchars($t['name']) ?></span>
                        <span class="pvp-team-power">戦力 <b><?= number_format($t['power']) ?></b></span>
                    </label>
                    <template id="team-icons-<?= (int)$t['id'] ?>"><?= $team_icons($t['cards']) ?></template>
                <?php endforeach; ?>
            </div>
        </section>
        <section class="pvp-reward-box">
            <h2>報酬</h2>
            <ul class="pvp-rewards">
                <li class="win"><b>勝ち</b><?= item_icon(ITEM_STONE) ?><?= PVP_REWARDS['win']['items'][ITEM_STONE] ?> <?= item_icon(ITEM_GOLD) ?><?= PVP_REWARDS['win']['items'][ITEM_GOLD] ?> <span>EXP <?= PVP_REWARDS['win']['exp'] ?></span></li>
                <li><b>引き分け</b><?= item_icon(ITEM_GOLD) ?><?= PVP_REWARDS['draw']['items'][ITEM_GOLD] ?> <span>EXP <?= PVP_REWARDS['draw']['exp'] ?></span></li>
                <li class="lose"><b>負け</b><span>EXP <?= PVP_REWARDS['lose']['exp'] ?></span></li>
            </ul>
            <p class="muted pvp-rule">相手は CPU が操作します。属性の補正はなく、30ターンで決着しなければ引き分け。結果は<a href="/battle/ranking.php">ランキング</a>に1分ごとに反映されます。</p>
        </section>
    </div>

    <h2 class="pvp-list-title">対戦相手 <small><?= count($opponents) ?>人</small></h2>
    <?php foreach ($opponents as $o): ?>
        <?php
        $oid = (int)$o['id'];
        $my_power = $default_team['power'] ?? 0;
        $total = max(1, $my_power + $o['power']);
        [$v_class, $v_label] = $verdict($my_power, (int)$o['power']);
        $rec = $h2h[$oid] ?? [];
        ?>
        <section class="vs-card" data-rival-power="<?= (int)$o['power'] ?>">
            <header class="vs-head">
                <?php if ($o['rank_no'] !== null): ?>
                    <span class="rank-badge rank-<?= (int)$o['rank_no'] ?>"><?= (int)$o['rank_no'] ?><small>位</small></span>
                <?php else: ?>
                    <span class="rank-badge">—</span>
                <?php endif; ?>
                <div class="vs-who">
                    <h3><?= htmlspecialchars($o['name']) ?></h3>
                    <p>
                        <?php if ($o['rank_no'] !== null): ?>
                            <?= (int)$o['wins'] ?>勝 <?= (int)$o['losses'] ?>敗 <?= (int)$o['draws'] ?>分・勝率 <b><?= htmlspecialchars($o['win_rate']) ?>%</b>
                        <?php else: ?>
                            ランキング集計前
                        <?php endif; ?>
                    </p>
                </div>
                <p class="vs-h2h<?= $rec ? '' : ' is-none' ?>">
                    <span>あなたとの対戦</span>
                    <?php if ($rec): ?>
                        <span class="vs-h2h-rec"><b class="w"><?= $rec['win'] ?? 0 ?></b>勝 <b class="l"><?= $rec['lose'] ?? 0 ?></b>敗 <b class="d"><?= $rec['draw'] ?? 0 ?></b>分</span>
                    <?php else: ?>
                        <b>初対戦</b>
                    <?php endif; ?>
                </p>
            </header>

            <div class="vs-stage">
                <div class="vs-mine">
                    <span class="vs-side-label">YOU</span>
                    <span class="vs-mine-icons"><?= $default_team ? $team_icons($default_team['cards']) : '' ?></span>
                </div>
                <span class="vs-mark" aria-hidden="true">VS</span>
                <div class="vs-rivals">
                    <?php foreach ($o['cards'] as $k => $c): ?>
                        <figure class="vs-rival tone-<?= htmlspecialchars($c['attribute']) ?>" style="--k: <?= $k ?>">
                            <?php if ($c['stand_url']): ?>
                                <img class="stand-cutout" data-cutout-size="360"<?= stand_frame_attr($c['stand_url']) ?> src="<?= htmlspecialchars($c['stand_url']) ?>" alt="<?= htmlspecialchars($c['name']) ?>" loading="lazy">
                            <?php else: ?>
                                <img class="is-icon" src="<?= htmlspecialchars($c['icon_url']) ?>" alt="<?= htmlspecialchars($c['name']) ?>" loading="lazy">
                            <?php endif; ?>
                        </figure>
                    <?php endforeach; ?>
                </div>
            </div>

            <ul class="vs-members">
                <?php foreach ($o['cards'] as $c): ?>
                    <li class="rarity-<?= (int)$c['rarity'] ?>">
                        <img src="<?= htmlspecialchars($c['icon_url']) ?>" alt="">
                        <span class="vs-m-body">
                            <strong><?= htmlspecialchars($c['name']) ?></strong>
                            <span><?= attribute_badge($c['attribute']) ?> <?= htmlspecialchars(role_label($c['role'])) ?> · Lv<?= (int)$c['level'] ?></span>
                            <span>戦力 <b><?= number_format($c['power']) ?></b><?php if ($c['engine_name']): ?> · <?= htmlspecialchars($c['engine_name']) ?><?php endif; ?></span>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>

            <div class="vs-foot">
                <div class="power-compare" aria-label="戦力の比較">
                    <span class="pc-label">あなた <b class="pc-mine"><?= number_format($my_power) ?></b></span>
                    <div class="pc-bar"><span style="width: <?= round($my_power / $total * 100) ?>%"></span></div>
                    <span class="pc-label rival-side"><b><?= number_format($o['power']) ?></b> 相手</span>
                </div>
                <span class="vs-verdict v-<?= $v_class ?>"><?= $v_label ?></span>
                <form method="post" class="vs-form">
                    <input type="hidden" name="opponent_id" value="<?= $oid ?>">
                    <label class="vs-fallback">
                        <span>出撃するチーム</span>
                        <select name="team_id">
                            <?php foreach ($teams as $t): ?>
                                <option value="<?= (int)$t['id'] ?>" <?= $t['cards'] ? '' : 'disabled' ?> <?= $default_team && (int)$default_team['id'] === (int)$t['id'] ? 'selected' : '' ?>><?= htmlspecialchars($t['name']) ?>（戦力 <?= number_format($t['power']) ?>）</option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button type="submit" class="btn-battle" <?= $ready_teams ? '' : 'disabled' ?>>対戦する</button>
                </form>
            </div>
        </section>
    <?php endforeach; ?>

    <?php if ($recent): ?>
        <section class="pvp-recent">
            <h2>最近の対戦</h2>
            <ol>
                <?php foreach ($recent as $r): ?>
                    <li class="res-<?= $r['result'] ?>">
                        <span class="res-stamp"><?= $result_labels[$r['result']] ?></span>
                        <span class="res-body">
                            <strong>vs <?= htmlspecialchars($r['opponent_name']) ?></strong>
                            <span><?= htmlspecialchars($r['team_name'] ?? '') ?> · <?= (int)$r['turns'] ?>ターン · <?= htmlspecialchars(substr($r['created_at'], 5, 11)) ?></span>
                        </span>
                        <a href="battle_view.php?id=<?= (int)$r['id'] ?>" class="res-replay">リプレイ ▶</a>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>
    <?php endif; ?>

    <script src="/js/stand_cutout.js" defer></script>
    <script src="/js/pvp.js" defer></script>
    <script src="/js/submit-once.js" defer></script>
</body>
</html>
