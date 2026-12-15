<?php
// 所持アイテム一覧（倉庫）
//   上: 通貨（ガチャ石・ゴールド・メダル）と、今すぐ進化できるキャラ・音動機
//   下: 素材を種類ごとのタイルで並べる。進化素材は「残りの進化に必要な数」と比べたメーター、経験値アイテムは合計の経験値を出す
//   各タイルに、入手先（ステージ・対戦・ショップ）と使う画面へのリンクを付ける
require_once __DIR__ . '/../../lib/engine_lib.php';
require_once __DIR__ . '/../../lib/team_lib.php';
require_once __DIR__ . '/../../lib/gacha_lib.php';
require_once __DIR__ . '/../../lib/game_battle_lib.php';

$user_id = GAME_USER_ID;
$items = fetch_user_items($pdo, $user_id);
$master = fetch_item_master($pdo);
$have = fn (int $id) => $items[$id] ?? 0;

$cards = fetch_user_cards($pdo, $user_id);
$engines = fetch_user_engine_list($pdo, $user_id);

// ---- 残りの進化に必要な素材（所持しているキャラ・音動機を全部最終進化させるまで） ----
$need = [ITEM_GOLD => 0, ITEM_ENGINE_CORE => 0];
foreach (CRYSTAL_ITEM_IDS as $crystal_id) {
    $need[$crystal_id] = 0;
}
$attr_members = array_fill_keys(array_keys(ATTRIBUTES), 0);
foreach ($cards as $c) {
    $attr_members[$c['attribute']] = ($attr_members[$c['attribute']] ?? 0) + 1;
    for ($e = (int)$c['evolution'] + 1; $e <= MAX_EVOLUTION; $e++) {
        $need[CRYSTAL_ITEM_IDS[$c['attribute']]] += EVOLUTION_COSTS[$e]['crystal'];
        $need[ITEM_GOLD] += EVOLUTION_COSTS[$e]['gold'];
    }
}
foreach ($engines as $w) {
    for ($e = (int)$w['evolution'] + 1; $e <= MAX_EVOLUTION; $e++) {
        $need[ITEM_ENGINE_CORE] += ENGINE_EVOLUTION_CORES[$e];
        $need[ITEM_GOLD] += EVOLUTION_COSTS[$e]['gold'];
    }
}

// ---- レベル条件を満たして、次の進化を待っているキャラ・音動機 ----
$ready = [];
foreach ($cards as $c) {
    $req = evolution_requirement($c);
    if ($req && $req['ready']) {
        $ready[] = [
            'url' => '/card/card_detail.php?id=' . (int)$c['user_card_id'], 'name' => $c['name'], 'icon' => $c['icon_url'],
            'ok' => $have($req['crystal_item_id']) >= $req['crystal'] && $have(ITEM_GOLD) >= $req['gold'],
            'kind' => 'キャラ', 'next' => $req['next'],
        ];
    }
}
foreach ($engines as $w) {
    $req = engine_evolution_requirement($w);
    if ($req && $req['ready']) {
        $ready[] = [
            'url' => '/card/engine_detail.php?id=' . (int)$w['user_engine_id'], 'name' => $w['name'], 'icon' => $w['image_url'],
            'ok' => $have(ITEM_ENGINE_CORE) >= $req['core'] && $have(ITEM_GOLD) >= $req['gold'],
            'kind' => '音動機', 'next' => $req['next'],
        ];
    }
}
usort($ready, fn ($a, $b) => $b['ok'] <=> $a['ok']);
$ready_ok = count(array_filter($ready, fn ($r) => $r['ok']));

// ---- 入手先（ステージの報酬・対戦の報酬・ショップ・ガチャ） ----
$sources = [];
foreach ($pdo->query("SELECT DISTINCT item_id FROM stage_rewards") as $row) {
    $sources[(int)$row['item_id']][] = ['ステージ', '/game/stages.php'];
}
foreach (PVP_REWARDS as $reward) {
    foreach (array_keys($reward['items']) as $id) {
        $sources[$id]['pvp'] = ['対戦', '/game/pvp.php'];
    }
}
foreach ($pdo->query("SELECT item_id, MIN(price) AS price FROM shop_items GROUP BY item_id") as $row) {
    $sources[(int)$row['item_id']][] = ['ショップ', '/game/shop.php'];
}
$sources[ITEM_MEDAL][] = ['ガチャ（完凸後の重複）', '/gacha/gacha_form.php'];

// 使う画面
$use_link = fn (int $id): ?array => match (true) {
    $id === ITEM_STONE                     => ['ガチャを引く', '/gacha/gacha_form.php'],
    $id === ITEM_MEDAL                     => ['ショップで交換', '/game/shop.php'],
    in_array($id, CRYSTAL_ITEM_IDS, true),
    $master[$id]['category'] === 'exp'     => ['キャラに使う', '/card/card_list.php'],
    $master[$id]['category'] === 'engine_exp',
    $id === ITEM_ENGINE_CORE               => ['音動機に使う', '/card/engine_list.php'],
    default                                => null,
};

// 経験値アイテムの合計
$exp_total = fn (string $category) => array_sum(array_map(
    fn ($item) => $item['category'] === $category ? (int)$item['exp_value'] * $have((int)$item['id']) : 0,
    $master
));

$sections = [
    'evolution'        => ['キャラの進化素材', 'CRYSTAL', 'キャラの属性と同じ結晶を使います。メーターは、所持キャラ全員を最終進化させるのに必要な数です。'],
    'exp'              => ['キャラの経験値', 'EXP / CHARACTER', 'キャラ詳細の画面で、まとめて使えます。'],
    'engine_exp'       => ['音動機の強化', 'EXP / W-ENGINE', '音動機詳細の画面で、まとめて使えます。'],
    'engine_evolution' => ['音動機の進化素材', 'CORE', 'メーターは、所持している音動機を全部最終進化させるのに必要な数です。'],
];
// 経験値アイテムは小・中・大で光り方を変える
$size_tier = fn (int $id) => ['b', 'a', 's'][min(2, max(0, $id % 10 - 1))];

/** 1つのアイテムのタイル */
$render_tile = function (int $id) use ($master, $have, $need, $sources, $use_link, $size_tier, $attr_members): void {
    $item = $master[$id];
    $count = $have($id);
    $category = $item['category'];
    $attr = $item['attribute'];
    $classes = ['item-tile', 'cat-' . $category];
    if ($attr) {
        $classes[] = 'attr-' . $attr;
    }
    if (in_array($category, ['exp', 'engine_exp'], true)) {
        $classes[] = 'tier-' . $size_tier($id);
    }
    if ($count === 0) {
        $classes[] = 'is-empty';
    }
    $required = $need[$id] ?? null;
    $link = $use_link($id);
    ?>
    <li class="<?= implode(' ', $classes) ?>">
        <div class="item-tile-icon">
            <?= item_icon($id, 'huge') ?>
            <b class="item-tile-count"><small>×</small><?= number_format($count) ?></b>
        </div>
        <div class="item-tile-body">
            <h3><?= htmlspecialchars($item['name']) ?></h3>
            <?php if ($item['exp_value']): ?>
                <p class="item-tile-exp"><b>+<?= number_format((int)$item['exp_value']) ?></b> EXP<?php if ($count > 0): ?><span>計 <?= number_format((int)$item['exp_value'] * $count) ?></span><?php endif; ?></p>
            <?php else: ?>
                <p class="item-tile-desc"><?= htmlspecialchars($item['description']) ?></p>
            <?php endif; ?>
            <?php if ($required !== null): ?>
                <?php $done = $required === 0 || $count >= $required; ?>
                <div class="item-need<?= $done ? ' is-done' : '' ?>">
                    <p>
                        <?php if ($required === 0): ?>
                            <span><?= $attr ? htmlspecialchars(ATTRIBUTES[$attr]) . 'のキャラ ' . ($attr_members[$attr] ?? 0) . '人' : '' ?></span><b>進化に使う予定なし</b>
                        <?php else: ?>
                            <span><?= $attr ? htmlspecialchars(ATTRIBUTES[$attr]) . 'のキャラ ' . $attr_members[$attr] . '人' : '残りの進化' ?></span>
                            <b><?= number_format($count) ?> / <?= number_format($required) ?></b>
                        <?php endif; ?>
                    </p>
                    <div class="meter<?= $done ? ' meter-gold' : '' ?>"><span style="width: <?= $required ? min(100, $count / $required * 100) : 100 ?>%"></span></div>
                </div>
            <?php endif; ?>
            <p class="item-tile-foot">
                <?php foreach ($sources[$id] ?? [] as [$label, $url]): ?>
                    <a class="src-chip" href="<?= $url ?>"><?= htmlspecialchars($label) ?></a>
                <?php endforeach; ?>
                <?php if ($link): ?>
                    <a class="item-use" href="<?= $link[1] ?>"><?= htmlspecialchars($link[0]) ?> →</a>
                <?php endif; ?>
            </p>
        </div>
    </li>
    <?php
};
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <?php render_game_head('アイテム'); ?>
</head>
<body>
    <?php render_game_header($pdo, $user_id); ?>
    <header class="storage-head">
        <p class="storage-eyebrow">STORAGE</p>
        <h1>アイテム</h1>
    </header>

    <section class="wallet-hero" aria-label="通貨">
        <?php $stone = $have(ITEM_STONE); ?>
        <article class="wallet-card wallet-stone">
            <?= item_icon(ITEM_STONE, 'huge') ?>
            <div>
                <h2>ガチャ石</h2>
                <p class="wallet-amount"><?= number_format($stone) ?></p>
                <p class="wallet-sub">10連 <b><?= intdiv($stone, gacha_cost(10)) ?></b> 回分 · 単発 <b><?= intdiv($stone, gacha_cost(1)) ?></b> 回分</p>
            </div>
            <a class="wallet-go" href="/gacha/gacha_form.php">ガチャへ</a>
        </article>
        <?php $gold = $have(ITEM_GOLD); ?>
        <article class="wallet-card wallet-gold">
            <?= item_icon(ITEM_GOLD, 'huge') ?>
            <div>
                <h2>ゴールド</h2>
                <p class="wallet-amount"><?= number_format($gold) ?></p>
                <p class="wallet-sub">
                    <?php if ($need[ITEM_GOLD] === 0): ?>
                        進化に使う予定はありません
                    <?php else: ?>
                        残りの進化に <b><?= number_format($need[ITEM_GOLD]) ?></b>
                    <?php endif; ?>
                </p>
                <?php if ($need[ITEM_GOLD] > 0): ?>
                    <div class="meter meter-gold"><span style="width: <?= min(100, $gold / $need[ITEM_GOLD] * 100) ?>%"></span></div>
                <?php endif; ?>
            </div>
            <a class="wallet-go" href="/game/stages.php">集める</a>
        </article>
        <?php $medal = $have(ITEM_MEDAL); ?>
        <article class="wallet-card wallet-medal">
            <?= item_icon(ITEM_MEDAL, 'huge') ?>
            <div>
                <h2>ショップメダル</h2>
                <p class="wallet-amount"><?= number_format($medal) ?></p>
                <p class="wallet-sub">完凸したキャラ・音動機がガチャで出ると手に入る</p>
            </div>
            <a class="wallet-go" href="/game/shop.php">ショップへ</a>
        </article>
    </section>

    <?php if ($ready): ?>
        <section class="ready-strip">
            <div class="ready-head">
                <h2>進化待ち</h2>
                <p>レベル上限に届いている <b><?= count($ready) ?></b>
                    <?php if ($ready_ok > 0): ?>
                        <span class="ready-ok">今すぐ進化できる <?= $ready_ok ?></span>
                    <?php else: ?>
                        <span class="muted">素材が足りません</span>
                    <?php endif; ?>
                </p>
            </div>
            <ul class="ready-list">
                <?php foreach ($ready as $r): ?>
                    <li>
                        <a href="<?= htmlspecialchars($r['url']) ?>" class="ready-item<?= $r['ok'] ? ' is-ok' : '' ?>" title="<?= htmlspecialchars($r['name']) ?>（<?= $r['kind'] ?>）">
                            <img src="<?= htmlspecialchars($r['icon']) ?>" alt="" loading="lazy">
                            <span class="ready-name"><?= htmlspecialchars($r['name']) ?></span>
                            <span class="ready-tag"><?= $r['ok'] ? '進化できる' : '素材不足' ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <nav class="storage-jump" aria-label="種類へ移動">
        <?php foreach ($sections as $category => [$label]): ?>
            <a class="chip" href="#cat-<?= $category ?>"><?= $label ?></a>
        <?php endforeach; ?>
    </nav>

    <?php foreach ($sections as $category => [$label, $word, $note]): ?>
        <?php $ids = array_keys(array_filter($master, fn ($i) => $i['category'] === $category)); ?>
        <?php if (!$ids) { continue; } ?>
        <section class="storage-section" id="cat-<?= $category ?>" data-word="<?= $word ?>">
            <header class="storage-section-head">
                <h2><?= $label ?></h2>
                <?php if (in_array($category, ['exp', 'engine_exp'], true)): ?>
                    <p class="storage-total"><span>合計</span><b><?= number_format($exp_total($category)) ?></b><span>EXP</span></p>
                <?php else: ?>
                    <p class="storage-total"><span>所持</span><b><?= count(array_filter($ids, fn ($id) => $have($id) > 0)) ?></b><span>/ <?= count($ids) ?> 種類</span></p>
                <?php endif; ?>
            </header>
            <p class="muted storage-note"><?= $note ?></p>
            <ul class="item-grid">
                <?php foreach ($ids as $id) { $render_tile((int)$id); } ?>
            </ul>
        </section>
    <?php endforeach; ?>
</body>
</html>
