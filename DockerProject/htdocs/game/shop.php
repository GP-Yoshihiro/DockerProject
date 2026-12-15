<?php
// ショップ: ショップメダル（完凸したカードがガチャで出ると手に入る）でアイテムと交換
//   上: メダルの所持数と、メダルの手に入れ方（完凸後の重複でもらえる数）
//   下: 種類のタブで絞り込める商品のカード。数を −/+/最大 で選ぶと、合計のメダルと交換後の所持数がその場で変わる（js/shop.js）
//   進化の素材は「残りの進化に必要な数」に足りないとき「おすすめ」を付ける
require_once __DIR__ . '/../../lib/shop_lib.php';
require_once __DIR__ . '/../../lib/engine_lib.php';

$user_id = GAME_USER_ID;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $shop_item_id = filter_input(INPUT_POST, 'shop_item_id', FILTER_VALIDATE_INT) ?: 0;
    $count = filter_input(INPUT_POST, 'count', FILTER_VALIDATE_INT) ?: 0;
    try {
        $r = buy_shop_item($pdo, $user_id, $shop_item_id, $count);
        flash_set('notice', "{$r['name']} ×" . number_format($r['quantity']) . " と交換しました（メダル -{$r['price']}）。");
        header('Location: shop.php?got=' . $shop_item_id . '&n=' . $r['quantity'] . '#shop-' . $shop_item_id);
    } catch (GameException $e) {
        flash_set('error', $e->getMessage());
        header('Location: shop.php');
    }
    exit;
}

$shop = fetch_shop_items($pdo);
$medals = get_item_quantity($pdo, $user_id, ITEM_MEDAL);
$owned = fetch_user_items($pdo, $user_id);
$need = evolution_material_needs(fetch_user_card_list($pdo, $user_id), fetch_user_engine_list($pdo, $user_id));
$got = filter_input(INPUT_GET, 'got', FILTER_VALIDATE_INT) ?: 0;
$got_n = filter_input(INPUT_GET, 'n', FILTER_VALIDATE_INT) ?: 0;
$master = fetch_item_master($pdo);

$tabs = ['' => 'すべて', 'currency' => '通貨', 'card' => 'キャラ育成', 'engine' => '音動機育成'];
$tab_of = fn (string $category) => match ($category) {
    'currency'                   => 'currency',
    'engine_exp', 'engine_evolution' => 'engine',
    default                      => 'card',
};
$size_tier = fn (int $id) => ['b', 'a', 's'][min(2, max(0, $id % 10 - 1))];
$affordable_count = count(array_filter($shop, fn ($s) => $medals >= (int)$s['price']));
// メダルの手に入れ方（完凸後に重複したとき）
$medal_sources = [5 => 'Sキャラ', 4 => 'S音動機', 3 => 'Aキャラ', 2 => 'A音動機', 1 => 'B音動機'];
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <?php render_game_head('ショップ'); ?>
</head>
<body>
    <?php render_game_header($pdo, $user_id); ?>
    <header class="storage-head">
        <p class="storage-eyebrow">EXCHANGE</p>
        <h1>ショップ</h1>
    </header>
    <?php render_flash(); ?>

    <section class="shop-hero">
        <div class="shop-hero-medal">
            <?= item_icon(ITEM_MEDAL, 'huge') ?>
        </div>
        <div class="shop-hero-body">
            <h2>ショップメダル</h2>
            <p class="shop-hero-amount" id="shop-medals" data-medals="<?= $medals ?>"><?= number_format($medals) ?></p>
            <p class="shop-hero-sub">いま交換できる商品 <b><?= $affordable_count ?></b> / <?= count($shop) ?></p>
        </div>
        <div class="shop-hero-how">
            <h3>メダルの入手</h3>
            <p class="muted">完凸したキャラ・音動機がガチャでもう一度出ると、メダルに変わります。</p>
            <ul>
                <?php foreach ($medal_sources as $rarity => $label): ?>
                    <li><span><?= $label ?></span><b><?= item_icon(ITEM_MEDAL) ?><?= OVERFLOW_MEDALS[$rarity] ?></b></li>
                <?php endforeach; ?>
            </ul>
            <a class="wallet-go" href="/gacha/gacha_form.php">ガチャへ</a>
        </div>
    </section>

    <div class="dex-chips shop-tabs" role="group" aria-label="種類で絞り込み" hidden>
        <?php foreach ($tabs as $value => $label): ?>
            <button type="button" class="chip<?= $value === '' ? ' is-on' : '' ?>" data-value="<?= $value ?>"><?= $label ?></button>
        <?php endforeach; ?>
    </div>

    <ul class="shop-grid" id="shop-grid">
        <?php foreach ($shop as $s): ?>
            <?php
            $id = (int)$s['id'];
            $item_id = (int)$s['item_id'];
            $price = (int)$s['price'];
            $have = $owned[$item_id] ?? 0;
            $affordable = $medals >= $price;
            $attr = $master[$item_id]['attribute'] ?? null;
            $short = isset($need[$item_id]) ? max(0, $need[$item_id] - $have) : 0;
            $classes = ['shop-card', 'cat-' . $s['category']];
            if ($attr) {
                $classes[] = 'attr-' . $attr;
            }
            if (in_array($s['category'], ['exp', 'engine_exp'], true)) {
                $classes[] = 'tier-' . $size_tier($item_id);
            }
            if (!$affordable) {
                $classes[] = 'is-short';
            }
            if ($short > 0) {
                $classes[] = 'is-pick';
            }
            if ($got === $id) {
                $classes[] = 'just-bought';
            }
            ?>
            <li class="<?= implode(' ', $classes) ?>" id="shop-<?= $id ?>" data-tab="<?= $tab_of($s['category']) ?>"
                data-price="<?= $price ?>" data-qty="<?= (int)$s['quantity'] ?>" data-owned="<?= $have ?>">
                <div class="shop-card-art">
                    <?= item_icon($item_id, 'huge') ?>
                    <b class="shop-card-qty">×<?= number_format($s['quantity']) ?></b>
                    <?php if ($short > 0): ?>
                        <span class="shop-pick">おすすめ</span>
                    <?php endif; ?>
                    <?php if ($got === $id && $got_n > 0): ?>
                        <span class="shop-got" aria-hidden="true">+<?= number_format($got_n) ?></span>
                    <?php endif; ?>
                </div>
                <div class="shop-card-body">
                    <h3><?= htmlspecialchars($s['name']) ?></h3>
                    <p class="shop-card-desc"><?= htmlspecialchars($s['description']) ?></p>
                    <p class="shop-card-owned">
                        <span>所持</span> <b><?= number_format($have) ?></b>
                        <span class="shop-after" hidden>→ <b></b></span>
                        <?php if ($short > 0): ?>
                            <span class="shop-need">進化にあと <?= number_format($short) ?></span>
                        <?php endif; ?>
                    </p>
                    <form method="post" class="shop-buy">
                        <input type="hidden" name="shop_item_id" value="<?= $id ?>">
                        <div class="shop-stepper">
                            <button type="button" class="step" data-step="-1" aria-label="1つ減らす" hidden>−</button>
                            <label>
                                <span class="wallet-label">交換する数</span>
                                <input type="number" name="count" value="1" min="1" max="99" inputmode="numeric">
                            </label>
                            <button type="button" class="step" data-step="1" aria-label="1つ増やす" hidden>＋</button>
                            <button type="button" class="step step-max" data-step="max" hidden>最大</button>
                        </div>
                        <button type="submit" class="shop-pay" <?= $affordable ? '' : 'disabled' ?>>
                            <?= item_icon(ITEM_MEDAL) ?> <span class="shop-total"><?= number_format($price) ?></span>
                            <span class="shop-pay-label">で交換</span>
                        </button>
                    </form>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
    <p class="muted dex-empty" id="shop-empty" hidden>この種類の商品はありません。</p>
    <p class="muted">交換したアイテムは<a href="items.php">アイテム</a>の画面で確認できます。</p>
    <script src="/js/shop.js" defer></script>
    <script src="/js/submit-once.js" defer></script>
</body>
</html>
