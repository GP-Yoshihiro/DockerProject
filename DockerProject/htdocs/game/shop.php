<?php
// ショップ: ショップメダル（完凸したカードがガチャで出ると手に入る）でアイテムと交換
require_once __DIR__ . '/../../lib/shop_lib.php';

$user_id = GAME_USER_ID;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $shop_item_id = filter_input(INPUT_POST, 'shop_item_id', FILTER_VALIDATE_INT) ?: 0;
    $count = filter_input(INPUT_POST, 'count', FILTER_VALIDATE_INT) ?: 0;
    try {
        $r = buy_shop_item($pdo, $user_id, $shop_item_id, $count);
        flash_set('notice', "{$r['name']} ×" . number_format($r['quantity']) . " と交換しました（メダル -{$r['price']}）。");
    } catch (GameException $e) {
        flash_set('error', $e->getMessage());
    }
    header('Location: shop.php');
    exit;
}

$shop = fetch_shop_items($pdo);
$medals = get_item_quantity($pdo, $user_id, ITEM_MEDAL);
$owned = fetch_user_items($pdo, $user_id);
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <?php render_game_head('ショップ'); ?>
</head>
<body>
    <?php render_game_header($pdo, $user_id); ?>
    <h1>ショップ</h1>
    <?php render_flash(); ?>
    <div class="shop-wallet">
        <?= item_icon(ITEM_MEDAL, 'big') ?>
        <span>
            <span class="muted">ショップメダル</span>
            <strong><?= number_format($medals) ?></strong>
        </span>
        <p class="muted">完凸したキャラ・音動機がガチャで出ると、メダルに変わります。</p>
    </div>

    <ul class="shop-grid">
        <?php foreach ($shop as $s): ?>
            <?php $affordable = $medals >= (int)$s['price']; ?>
            <li class="shop-item<?= $affordable ? '' : ' short' ?>">
                <div class="shop-item-head">
                    <?= item_icon((int)$s['item_id'], 'big') ?>
                    <span class="shop-qty">×<?= number_format($s['quantity']) ?></span>
                </div>
                <strong class="shop-name"><?= htmlspecialchars($s['name']) ?></strong>
                <span class="muted shop-desc"><?= htmlspecialchars($s['description']) ?></span>
                <span class="shop-owned">所持 <?= number_format($owned[$s['item_id']] ?? 0) ?></span>
                <form method="post" class="shop-buy">
                    <input type="hidden" name="shop_item_id" value="<?= (int)$s['id'] ?>">
                    <label class="shop-count">
                        <span class="wallet-label">交換する数</span>
                        <input type="number" name="count" id="count-<?= (int)$s['id'] ?>" value="1" min="1" max="99">
                    </label>
                    <button type="submit" <?= $affordable ? '' : 'disabled' ?>>
                        <?= item_icon(ITEM_MEDAL) ?> <?= number_format($s['price']) ?>
                    </button>
                </form>
            </li>
        <?php endforeach; ?>
    </ul>
    <script src="/js/submit-once.js" defer></script>
</body>
</html>
