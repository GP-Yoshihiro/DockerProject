<?php
// 所持アイテム一覧
require_once __DIR__ . '/../../lib/game_lib.php';

$user_id = GAME_USER_ID;
$items = fetch_user_items($pdo, $user_id);
$master = fetch_item_master($pdo);
$categories = ['currency' => '通貨', 'evolution' => 'キャラの進化素材', 'exp' => 'キャラの経験値アイテム',
               'engine_exp' => '音動機の強化アイテム', 'engine_evolution' => '音動機の進化素材'];
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <?php render_game_head('アイテム'); ?>
</head>
<body>
    <?php render_game_header($pdo, $user_id); ?>
    <h1>アイテム</h1>
    <?php foreach ($categories as $category => $label): ?>
        <h2><?= $label ?></h2>
        <ul class="inventory">
            <?php foreach ($master as $id => $item): ?>
                <?php if ($item['category'] !== $category) { continue; } ?>
                <?php $have = $items[$id] ?? 0; ?>
                <li class="inv-item<?= $have > 0 ? '' : ' empty' ?>">
                    <span class="inv-icon"><?= item_icon((int)$id, 'big') ?><b class="inv-count"><?= number_format($have) ?></b></span>
                    <span class="inv-body">
                        <strong><?= htmlspecialchars($item['name']) ?></strong>
                        <span class="muted"><?= htmlspecialchars($item['description']) ?></span>
                    </span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endforeach; ?>
    <p class="muted">経験値アイテムは、キャラ詳細の画面で使えます（<a href="/card/card_list.php">所持キャラ</a>）。チューニングパーツ・コアは<a href="/card/engine_list.php">音動機</a>の画面で使えます。</p>
</body>
</html>
