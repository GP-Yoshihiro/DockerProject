<?php
// 資料06: 対戦ランキング
// ここでは集計しない。crontab のバッチ（batch/summarize_battles.php）が1分ごとに作った結果を表示するだけ
require_once __DIR__ . '/../../lib/battle_lib.php';
require_once __DIR__ . '/../../lib/game_lib.php'; // ゲームのヘッダー・テーマ

$ranking = fetch_battle_ranking($pdo);
$updated_at = fetch_ranking_updated_at($pdo);
$pending = count_unsummarized_battles($pdo, $updated_at);
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <?php render_game_head('対戦ランキング'); ?>
</head>
<body>
    <?php render_game_header($pdo, GAME_USER_ID); ?>
    <h1>対戦ランキング</h1>

    <?php if ($updated_at === null): ?>
        <p class="notice">ランキングがありません（まだ集計されていないか、対戦履歴がありません）。crontab のバッチが1分ごとに集計します。</p>
    <?php else: ?>
        <p>最終更新日時: <?= htmlspecialchars($updated_at) ?></p>
        <?php if ($pending > 0): ?>
            <p class="json-note">最終更新後の対戦が <?= $pending ?> 件あります（次回の集計で反映されます）。</p>
        <?php endif; ?>

        <?php $podium = array_slice($ranking, 0, 3); ?>
        <?php if ($podium): ?>
            <ol class="podium">
                <?php foreach ($podium as $row): ?>
                    <li class="podium-<?= (int)$row['rank_no'] ?>">
                        <span class="rank-badge rank-<?= (int)$row['rank_no'] ?>"><?= (int)$row['rank_no'] ?><small>位</small></span>
                        <strong><?= htmlspecialchars($row['name']) ?></strong>
                        <span class="podium-rate"><?= htmlspecialchars($row['win_rate']) ?><small>%</small></span>
                        <span class="muted"><?= (int)$row['wins'] ?>勝 <?= (int)$row['losses'] ?>敗 <?= (int)$row['draws'] ?>分</span>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>

        <div class="table-scroll">
        <table class="ranking">
            <thead>
                <tr>
                    <th>順位</th>
                    <th>ユーザー名</th>
                    <th>勝ち</th>
                    <th>負け</th>
                    <th>引き分け</th>
                    <th>勝率 (%)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($ranking as $row): ?>
                    <tr class="rank-<?= (int)$row['rank_no'] ?>">
                        <td class="num"><?= (int)$row['rank_no'] ?></td>
                        <td><?= htmlspecialchars($row['name']) ?></td>
                        <td class="num"><?= (int)$row['wins'] ?></td>
                        <td class="num"><?= (int)$row['losses'] ?></td>
                        <td class="num"><?= (int)$row['draws'] ?></td>
                        <td class="num"><?= htmlspecialchars($row['win_rate']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>

    <p class="links">
        <a href="/game/pvp.php">対戦する</a>
        <a href="battle.php">テスト用の対戦（資料06・勝敗ランダム）</a>
        <a href="/">メニューに戻る</a>
    </p>
</body>
</html>
