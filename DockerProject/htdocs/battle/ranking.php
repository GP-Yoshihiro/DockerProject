<?php
// 資料06: 対戦ランキング
// ここでは集計しない。crontab のバッチ（batch/summarize_battles.php）が1分ごとに作った結果を表示するだけ
//   上: 最終集計の時刻と、自分の順位（1つ上の人との勝率の差）
//   表彰台: 上位3人。チームのリーダー（1人目）の立ち絵と、勝率のリング
//   一覧: 全員を1行ずつ。チームのアイコン・戦力・勝敗の割合のバー・勝率
require_once __DIR__ . '/../../lib/battle_lib.php';
require_once __DIR__ . '/../../lib/game_lib.php'; // ゲームのヘッダー・テーマ
require_once __DIR__ . '/../../lib/game_battle_lib.php'; // チームのキャラ（アイコン・立ち絵・戦力）

$user_id = GAME_USER_ID;
$ranking = fetch_battle_ranking($pdo);
$updated_at = fetch_ranking_updated_at($pdo);
$pending = count_unsummarized_battles($pdo, $updated_at);
// 何分前か（集計の時刻はバッチが PHP の時計（Asia/Tokyo）で書くので、PHP の時計と比べる）
$ago = $updated_at === null ? null : time() - strtotime($updated_at);
$ago_text = match (true) {
    $ago === null, $ago < 0 => '',
    $ago < 60       => 'たった今',
    $ago < 3600     => intdiv($ago, 60) . '分前',
    $ago < 86400    => intdiv($ago, 3600) . '時間前',
    default         => intdiv($ago, 86400) . '日前',
};

// 各ユーザーのチーム（メンバーのいる最初のチーム）
$teams = [];
$stmt = $pdo->query("
    SELECT t.user_id, MIN(t.id) AS team_id FROM user_teams t
    JOIN user_team_members tm ON tm.team_id = t.id GROUP BY t.user_id
");
foreach ($stmt->fetchAll() as $row) {
    $cards = fetch_team_cards($pdo, (int)$row['user_id'], (int)$row['team_id']);
    $teams[(int)$row['user_id']] = ['cards' => $cards, 'power' => array_sum(array_column($cards, 'power'))];
}

// 自分の順位と、1つ上の人
$me = null;
$above = null;
foreach ($ranking as $i => $row) {
    if ((int)$row['user_id'] === $user_id) {
        $me = $row;
        $above = $ranking[$i - 1] ?? null;
    }
}

$total_of = fn (array $r) => (int)$r['wins'] + (int)$r['losses'] + (int)$r['draws'];
$pct = fn (array $r, string $key) => $total_of($r) > 0 ? (int)$r[$key] / $total_of($r) * 100 : 0;

/** チームの3人のアイコン */
$render_team_icons = function (int $uid) use ($teams): void {
    $cards = $teams[$uid]['cards'] ?? [];
    if (!$cards) {
        echo '<span class="rank-team is-empty">チームなし</span>';
        return;
    }
    echo '<span class="rank-team">';
    foreach ($cards as $c) {
        printf('<img src="%s" alt="%s" title="%s" loading="lazy">', htmlspecialchars($c['icon_url']), htmlspecialchars($c['name']), htmlspecialchars($c['name']));
    }
    echo '</span>';
};

/** 勝ち・負け・引き分けの割合のバー */
$render_wld = function (array $r) use ($pct): void {
    ?>
    <span class="wld-bar" role="img" aria-label="<?= (int)$r['wins'] ?>勝 <?= (int)$r['losses'] ?>敗 <?= (int)$r['draws'] ?>分">
        <i class="w" style="--w: <?= round($pct($r, 'wins'), 2) ?>%"></i><i class="d" style="--w: <?= round($pct($r, 'draws'), 2) ?>%"></i><i class="l" style="--w: <?= round($pct($r, 'losses'), 2) ?>%"></i>
    </span>
    <?php
};
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <?php render_game_head('対戦ランキング'); ?>
</head>
<body>
    <?php render_game_header($pdo, $user_id); ?>
    <header class="storage-head rank-head">
        <div>
            <p class="storage-eyebrow">LEADERBOARD</p>
            <h1>対戦ランキング</h1>
        </div>
        <?php if ($updated_at !== null): ?>
            <p class="rank-updated<?= $ago !== null && $ago > 600 ? ' is-stale' : '' ?>">
                <span class="live-dot" aria-hidden="true"></span>
                最終集計 <time datetime="<?= htmlspecialchars(str_replace(' ', 'T', $updated_at)) ?>"><?= htmlspecialchars($updated_at) ?></time>
                <?php if ($ago_text !== ''): ?><b><?= $ago_text ?></b><?php endif; ?>
                <small>1分ごとに集計</small>
            </p>
        <?php endif; ?>
    </header>

    <?php if ($updated_at === null): ?>
        <p class="notice">ランキングがありません（まだ集計されていないか、対戦履歴がありません）。crontab のバッチが1分ごとに集計します。</p>
    <?php else: ?>
        <?php if ($pending > 0): ?>
            <p class="rank-pending">最終集計のあとの対戦が <b><?= $pending ?></b> 件あります。次の集計で反映されます。</p>
        <?php endif; ?>

        <section class="rank-me<?= $me ? '' : ' is-unranked' ?>">
            <?php $leader = $teams[$user_id]['cards'][0] ?? null; ?>
            <?php if ($leader): ?>
                <img class="rank-me-icon" src="<?= htmlspecialchars($leader['icon_url']) ?>" alt="">
            <?php endif; ?>
            <?php if ($me): ?>
                <div class="rank-me-main">
                    <p class="rank-me-label">あなたの順位</p>
                    <p class="rank-me-rank"><b><?= (int)$me['rank_no'] ?></b>位 <small>/ <?= count($ranking) ?>人</small></p>
                </div>
                <div class="rank-me-stats">
                    <p><span>勝率</span><b><?= htmlspecialchars($me['win_rate']) ?>%</b></p>
                    <p><span>成績</span><b><?= (int)$me['wins'] ?>勝 <?= (int)$me['losses'] ?>敗 <?= (int)$me['draws'] ?>分</b></p>
                    <?php if ($above && (float)$above['win_rate'] > (float)$me['win_rate']): ?>
                        <p class="rank-me-next"><?= htmlspecialchars($above['name']) ?>（<?= (int)$above['rank_no'] ?>位）まで 勝率 <b>+<?= number_format((float)$above['win_rate'] - (float)$me['win_rate'], 2) ?>%</b></p>
                    <?php elseif ((int)$me['rank_no'] === 1): ?>
                        <p class="rank-me-next is-top">トップを守っています</p>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="rank-me-main">
                    <p class="rank-me-label">あなたの順位</p>
                    <p class="rank-me-rank"><b>—</b> <small>まだランキングに入っていません</small></p>
                </div>
                <p class="muted rank-me-hint">対戦すると、次の集計でランキングに入ります。</p>
            <?php endif; ?>
            <a class="rank-me-go" href="/game/pvp.php">対戦する</a>
        </section>

        <?php $podium = array_slice($ranking, 0, 3); ?>
        <?php if ($podium): ?>
            <ol class="podium podium-stage">
                <?php foreach ($podium as $row): ?>
                    <?php
                    $n = (int)$row['rank_no'];
                    $uid = (int)$row['user_id'];
                    $lead = $teams[$uid]['cards'][0] ?? null;
                    ?>
                    <li class="podium-<?= min($n, 3) ?><?= $uid === $user_id ? ' is-me' : '' ?>">
                        <div class="podium-stand">
                            <?php if ($n === 1): ?><span class="podium-crown" aria-hidden="true"></span><?php endif; ?>
                            <?php if ($lead && $lead['stand_url']): ?>
                                <img class="stand-cutout" data-cutout-size="420"<?= stand_frame_attr($lead['stand_url']) ?> src="<?= htmlspecialchars($lead['stand_url']) ?>" alt="<?= htmlspecialchars($lead['name']) ?>">
                            <?php elseif ($lead): ?>
                                <img class="is-icon" src="<?= htmlspecialchars($lead['icon_url']) ?>" alt="<?= htmlspecialchars($lead['name']) ?>">
                            <?php endif; ?>
                        </div>
                        <div class="podium-block">
                            <span class="rank-badge rank-<?= $n ?>"><?= $n ?><small>位</small></span>
                            <strong><?= htmlspecialchars($row['name']) ?></strong>
                            <?php $rate_text = rtrim(rtrim(number_format((float)$row['win_rate'], 2, '.', ''), '0'), '.'); ?>
                            <span class="rate-ring<?= strlen($rate_text) > 3 ? ' is-long' : '' ?>" style="--rate: <?= (float)$row['win_rate'] ?>">
                                <b><?= $rate_text ?><small>%</small></b>
                            </span>
                            <span class="podium-wld"><?= (int)$row['wins'] ?>勝 <?= (int)$row['losses'] ?>敗 <?= (int)$row['draws'] ?>分</span>
                            <?php $render_team_icons($uid); ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>

        <h2 class="rank-list-title">全員の順位 <small><?= count($ranking) ?>人</small></h2>
        <ol class="rank-list">
            <?php foreach ($ranking as $i => $row): ?>
                <?php $uid = (int)$row['user_id']; $n = (int)$row['rank_no']; ?>
                <li class="rank-row rank-<?= $n ?><?= $uid === $user_id ? ' is-me' : '' ?>" style="--i: <?= $i ?>">
                    <span class="rank-badge rank-<?= $n ?>"><?= $n ?></span>
                    <span class="rank-who">
                        <strong><?= htmlspecialchars($row['name']) ?><?= $uid === $user_id ? ' <em>あなた</em>' : '' ?></strong>
                        <span class="rank-sub">
                            <?php $render_team_icons($uid); ?>
                            <?php if (isset($teams[$uid])): ?>
                                <span class="rank-power">戦力 <b><?= number_format($teams[$uid]['power']) ?></b></span>
                            <?php endif; ?>
                        </span>
                    </span>
                    <span class="rank-record">
                        <span class="rank-wld"><b class="w"><?= (int)$row['wins'] ?></b>勝 <b class="l"><?= (int)$row['losses'] ?></b>敗 <b class="d"><?= (int)$row['draws'] ?></b>分 <small><?= $total_of($row) ?>戦</small></span>
                        <?php $render_wld($row); ?>
                    </span>
                    <span class="rank-rate"><b><?= htmlspecialchars($row['win_rate']) ?></b><small>%</small></span>
                </li>
            <?php endforeach; ?>
        </ol>
        <p class="muted rank-legend"><i class="w"></i>勝ち <i class="d"></i>引き分け <i class="l"></i>負け　勝率 = 勝ち ÷ 対戦数</p>
    <?php endif; ?>

    <p class="links">
        <a href="/game/pvp.php">対戦する</a>
        <a href="battle.php">テスト用の対戦（資料06・勝敗ランダム）</a>
        <a href="/">メニューに戻る</a>
    </p>
    <script src="/js/stand_cutout.js" defer></script>
</body>
</html>
