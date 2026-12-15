<?php
// カード詳細: ステータス・スキル・凸効果、経験値アイテムの使用、進化
require_once __DIR__ . '/../../lib/engine_lib.php';

$user_id = GAME_USER_ID;
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$card = $id ? fetch_user_card($pdo, $user_id, $id) : null;
if (!$card) {
    header('Location: card_list.php');
    exit;
}

// POST → 処理 → このページを GET で開き直す（リロードで二重に実行されないように）
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = $_POST['action'] ?? '';
        if ($action === 'exp') {
            $item_id = filter_input(INPUT_POST, 'item_id', FILTER_VALIDATE_INT) ?: 0;
            $quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT) ?: 0;
            $r = use_exp_item($pdo, $user_id, $id, $item_id, $quantity);
            $msg = "経験値 {$r['gained']} を獲得しました（Lv{$r['level_before']} → Lv{$r['level_after']}）。";
            if ($r['wasted'] > 0) {
                $msg .= "レベル上限のため、経験値 {$r['wasted']} は使われませんでした。";
            }
            flash_set('notice', $msg);
        } elseif ($action === 'equip') {
            $engine_id = filter_input(INPUT_POST, 'user_engine_id', FILTER_VALIDATE_INT) ?: 0;
            if (!$engine_id) {
                throw new GameException('装備する音動機を選んでください。');
            }
            equip_engine($pdo, $user_id, $engine_id, $id);
            $equipped = fetch_user_engine($pdo, $user_id, $engine_id);
            flash_set('notice', "{$equipped['name']} を装備しました。");
        } elseif ($action === 'unequip') {
            if ($card['engine_user_id']) {
                equip_engine($pdo, $user_id, (int)$card['engine_user_id'], null);
                flash_set('notice', '音動機を外しました。');
            }
        } elseif ($action === 'evolve') {
            $r = evolve_card($pdo, $user_id, $id);
            flash_set('notice', "{$r['name']} が進化しました！ レベル上限が {$r['level_cap']} になりました。");
        }
    } catch (GameException $e) {
        flash_set('error', $e->getMessage());
    }
    header('Location: card_detail.php?id=' . $id);
    exit;
}

$items = fetch_user_items($pdo, $user_id);
$master = fetch_item_master($pdo);
$exp_items = array_filter($master, fn ($i) => $i['category'] === 'exp');
$evo = evolution_requirement($card);
$lb = (int)$card['limit_break'];
$at_cap = (int)$card['level'] >= $card['level_cap'];
$engines = fetch_user_engine_list($pdo, $user_id);
$equipped = $card['engine_user_id'] ? fetch_user_engine($pdo, $user_id, (int)$card['engine_user_id']) : null;

$evolution = (int)$card['evolution'];
$has_stand = !str_ends_with($card['stand_url'], CARD_NO_IMAGE);
$skill_kind = match (true) {
    str_starts_with($card['skill']['effect'], 'damage') => ['attack', '攻撃'],
    str_starts_with($card['skill']['effect'], 'heal') => ['heal', '回復'],
    str_starts_with($card['skill']['effect'], 'debuff') => ['debuff', '弱体'],
    default => ['buff', '強化'],
};
$stat_rows = [
    ['hp', 'HP', $card['stats']['hp']],
    ['atk', '攻撃', $card['stats']['atk']],
    ['def', '防御', $card['stats']['def']],
    ['spd', '素早さ', $card['stats']['spd']],
];
$first_exp_item = null;
foreach ($exp_items as $item_id => $item) {
    if (!empty($items[$item_id])) {
        $first_exp_item = $item_id;
        break;
    }
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <?php render_game_head($card['name'], false); ?>
    <link rel="stylesheet" href="/css/card.css">
    <?php render_theme_head(); ?>
    <noscript><style>.char-stand img.stand-cutout:not(.cut) { opacity: 1; animation: none; }</style></noscript>
</head>
<body>
    <?php render_game_header($pdo, $user_id); ?>
    <?php render_flash(); ?>

    <section class="char-hero attr-<?= htmlspecialchars($card['attribute']) ?> rarity-<?= (int)$card['rarity'] ?><?= $lb >= MAX_LIMIT_BREAK ? ' maxed' : '' ?>"
             data-word="<?= htmlspecialchars(strtoupper($card['attribute'])) ?>">
        <div class="char-stand" aria-hidden="true">
            <span class="char-rings"><i></i><i></i><i></i></span>
            <img src="<?= htmlspecialchars($card['stand_url']) ?>" alt="" class="<?= $has_stand ? 'stand-cutout' : 'fallback' ?>"<?= $has_stand ? stand_frame_attr($card['stand_url']) : '' ?>>
            <span class="char-floor"></span>
        </div>

        <div class="char-profile">
            <p class="char-tags">
                <span class="rarity-badge rarity-<?= (int)$card['rarity'] ?>"><?= rarity_label((int)$card['rarity']) ?></span>
                <?= attribute_badge($card['attribute']) ?>
                <span class="role-badge"><?= htmlspecialchars(role_label($card['role'])) ?></span>
            </p>
            <h1 class="char-name"><?= htmlspecialchars($card['name']) ?></h1>
            <p class="char-lb" aria-label="<?= $lb ?>凸<?= $lb >= MAX_LIMIT_BREAK ? '（完凸）' : '' ?>">
                <span class="char-lb-pips" aria-hidden="true">
                    <?php for ($i = 1; $i <= MAX_LIMIT_BREAK; $i++): ?><i class="<?= $i <= $lb ? 'on' : '' ?>"></i><?php endfor; ?>
                </span>
                <span><?= $lb ?>凸<?= $lb >= MAX_LIMIT_BREAK ? '（完凸）' : '' ?></span>
            </p>

            <div class="char-level">
                <p class="char-lv"><span>Lv</span><strong><?= (int)$card['level'] ?></strong><span>/ <?= (int)$card['level_cap'] ?></span></p>
                <p class="char-evo" aria-label="進化 <?= $evolution ?>/<?= MAX_EVOLUTION ?>">
                    <span>進化</span>
                    <?php for ($i = 1; $i <= MAX_EVOLUTION; $i++): ?><i class="<?= $i <= $evolution ? 'on' : '' ?>" aria-hidden="true">★</i><?php endfor; ?>
                </p>
                <?php if (!$at_cap): ?>
                    <div class="exp-bar"><span style="width: <?= min(100, (int)$card['exp'] / $card['exp_next'] * 100) ?>%"></span></div>
                    <p class="muted char-exp">次のレベルまで <?= (int)$card['exp_next'] - (int)$card['exp'] ?>（<?= (int)$card['exp'] ?> / <?= (int)$card['exp_next'] ?>）</p>
                <?php else: ?>
                    <p class="muted char-exp">レベル上限です。<?= $evo ? '進化するとレベル上限が上がります。' : ($lb < 5 ? '3凸・5凸でレベル上限が上がります。' : '') ?></p>
                <?php endif; ?>
            </div>

            <div class="char-power"><span>戦力</span><strong><?= number_format($card['power']) ?></strong></div>
            <dl class="char-stats">
                <?php foreach ($stat_rows as [$key, $label, $value]): ?>
                    <div class="stat-<?= $key ?>"><dt><i aria-hidden="true"></i><?= $label ?></dt><dd><?= number_format($value) ?></dd></div>
                <?php endforeach; ?>
            </dl>

            <div class="char-skill skill-<?= $skill_kind[0] ?>">
                <p class="char-skill-head"><span class="char-skill-kind"><?= $skill_kind[1] ?></span><span class="muted">スキル</span></p>
                <h2><?= htmlspecialchars($card['skill']['name']) ?></h2>
                <p><?= htmlspecialchars(skill_description($card['skill'])) ?></p>
                <?php if ($card['engine_bonus']['signature'] > 0): ?>
                    <p class="sig">専用音動機の効果で、スキルの効果量 +<?= $card['engine_bonus']['signature'] ?>%（上の数値に反映済み）</p>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <div class="char-columns">
    <section class="panel">
        <h2>音動機（装備）</h2>
        <?php if ($equipped): ?>
            <div class="engine-slot">
                <img src="<?= htmlspecialchars($equipped['image_url']) ?>" alt="">
                <div>
                    <p><span class="rarity-badge rarity-<?= (int)$equipped['rarity'] ?>"><?= rarity_label((int)$equipped['rarity']) ?></span>
                        <a href="engine_detail.php?id=<?= (int)$equipped['user_engine_id'] ?>"><strong><?= htmlspecialchars($equipped['name']) ?></strong></a>
                        Lv<?= (int)$equipped['level'] ?> ／ <?= (int)$equipped['limit_break'] ?>凸</p>
                    <p class="muted">攻撃力 +<?= $equipped['values']['atk'] ?> ／ <?= htmlspecialchars($equipped['sub_text']) ?> ／ <?= htmlspecialchars($equipped['effect_text']) ?>
                        <?php if ($equipped['effect_type'] === 'attr_dmg' && $equipped['effect_attribute'] !== $card['attribute']): ?>
                            <span class="error-text">（属性が違うので無効）</span>
                        <?php endif; ?>
                    </p>
                    <?php if ($equipped['signature_text']): ?>
                        <p class="<?= (int)$equipped['signature_card_id'] === (int)$card['card_id'] ? 'sig' : 'muted' ?>"><?= htmlspecialchars($equipped['signature_text']) ?></p>
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <p class="muted">装備していません。</p>
        <?php endif; ?>
        <div class="engine-actions">
            <!-- JavaScript が無くても #engine-drawer へのリンクで開く（:target） -->
            <a href="#engine-drawer" class="btn-link" id="open-engine-drawer" aria-controls="engine-drawer"><?= $equipped ? '音動機を変更' : '音動機を装備' ?></a>
            <?php if ($equipped): ?>
                <form method="post">
                    <input type="hidden" name="id" value="<?= (int)$id ?>">
                    <input type="hidden" name="action" value="unequip">
                    <button type="submit" class="btn-sub">外す</button>
                </form>
            <?php endif; ?>
            <a href="engine_list.php" class="muted">音動機一覧（レベルアップ・進化）</a>
        </div>
    </section>

    <!-- 音動機の選択（サイドからスライドして開くウィンドウ） -->
    <div class="drawer-backdrop" id="engine-drawer-backdrop" hidden></div>
    <aside class="drawer" id="engine-drawer" aria-label="音動機を選ぶ" tabindex="-1">
        <header class="drawer-header">
            <h2>音動機を選ぶ</h2>
            <a href="#" class="drawer-close" data-drawer-close aria-label="閉じる">×</a>
        </header>
        <?php if (!$engines): ?>
            <p class="drawer-empty">音動機を持っていません。ガチャで手に入ります（<a href="/gacha/gacha_form.php">ガチャ</a>）。</p>
        <?php else: ?>
            <form method="post" class="drawer-form" id="engine-drawer-form">
                <input type="hidden" name="id" value="<?= (int)$id ?>">
                <input type="hidden" name="action" value="equip">
                <div class="engine-options" role="radiogroup" aria-label="音動機">
                    <?php foreach ($engines as $e): ?>
                        <?php
                        $is_current = (int)$card['engine_user_id'] === (int)$e['user_engine_id'];
                        $is_signature = (int)$e['signature_card_id'] === (int)$card['card_id'];
                        $other = $e['equipped_card_name'] && !$is_current ? $e['equipped_card_name'] : null;
                        $inactive = $e['effect_type'] === 'attr_dmg' && $e['effect_attribute'] !== $card['attribute'];
                        ?>
                        <label class="engine-option rarity-<?= (int)$e['rarity'] ?><?= $is_current ? ' current' : '' ?>"
                               data-name="<?= htmlspecialchars($e['name']) ?>"
                               data-effect="<?= htmlspecialchars($e['effect_text']) ?>"
                               data-other="<?= htmlspecialchars($other ?? '') ?>">
                            <input type="radio" name="user_engine_id" value="<?= (int)$e['user_engine_id'] ?>" required <?= $is_current ? 'disabled' : '' ?>>
                            <img src="<?= htmlspecialchars($e['image_url']) ?>" alt="">
                            <span class="engine-option-body">
                                <span class="engine-option-name">
                                    <span class="rarity-badge rarity-<?= (int)$e['rarity'] ?>"><?= rarity_label((int)$e['rarity']) ?></span>
                                    <?= htmlspecialchars($e['name']) ?>
                                </span>
                                <span class="engine-option-sub">Lv<?= (int)$e['level'] ?> ／ <?= (int)$e['limit_break'] ?>凸 ／ 攻撃 +<?= $e['values']['atk'] ?></span>
                                <span class="engine-option-sub<?= $inactive ? ' inactive' : '' ?>"><?= htmlspecialchars($e['effect_text']) ?><?= $inactive ? '（属性が違うので無効）' : '' ?></span>
                                <span class="engine-option-tags">
                                    <?php if ($is_signature): ?><span class="tag tag-sig">★専用</span><?php endif; ?>
                                    <?php if ($is_current): ?><span class="tag tag-current">装備中</span><?php endif; ?>
                                    <?php if ($other): ?><span class="tag"><?= htmlspecialchars($other) ?>が装備中</span><?php endif; ?>
                                </span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <footer class="drawer-footer">
                    <p class="drawer-selected" id="engine-drawer-selected" aria-live="polite">音動機を選んでください</p>
                    <button type="submit" id="engine-drawer-equip">装備する</button>
                </footer>
            </form>
        <?php endif; ?>
    </aside>

    <section class="panel char-grow">
        <h2>レベルアップ（経験値アイテム）</h2>
        <?php if ($at_cap): ?>
            <p class="muted">レベル上限のため使えません。</p>
        <?php else: ?>
            <form method="post" class="exp-form">
                <input type="hidden" name="id" value="<?= (int)$id ?>">
                <input type="hidden" name="action" value="exp">
                <div class="exp-items" role="radiogroup" aria-label="経験値アイテム">
                    <?php foreach ($exp_items as $item_id => $item): ?>
                        <?php $have = $items[$item_id] ?? 0; ?>
                        <label class="exp-item<?= $have ? '' : ' is-empty' ?>">
                            <input type="radio" name="item_id" value="<?= $item_id ?>" required <?= $have ? '' : 'disabled' ?> <?= $item_id === $first_exp_item ? 'checked' : '' ?>>
                            <?= item_icon($item_id, 'big') ?>
                            <span class="exp-item-name"><?= htmlspecialchars($item['name']) ?></span>
                            <span class="exp-item-sub">経験値 +<?= (int)$item['exp_value'] ?></span>
                            <span class="exp-item-have">所持 <?= $have ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div class="exp-submit">
                    <label>個数 <input type="number" name="quantity" value="1" min="1" max="99"></label>
                    <button type="submit" <?= $first_exp_item === null ? 'disabled' : '' ?>>使う</button>
                </div>
            </form>
        <?php endif; ?>

        <h2>進化</h2>
        <ol class="evo-track" aria-label="進化の段階">
            <?php foreach (LEVEL_CAPS as $stage => $cap): ?>
                <li class="<?= $stage < $evolution ? 'done' : ($stage === $evolution ? 'now' : '') ?>">
                    <span class="evo-node"><?= $stage === 0 ? '初期' : "進化{$stage}" ?></span>
                    <span class="evo-cap">上限 Lv<?= $cap ?></span>
                </li>
            <?php endforeach; ?>
        </ol>
        <?php if ($evo === null): ?>
            <p>最終進化済みです。<?= $lb < 5 ? '3凸・5凸でレベル上限がさらに上がります（最大60）。' : '' ?></p>
        <?php else: ?>
            <?php $crystals = $items[$evo['crystal_item_id']] ?? 0; $gold = $items[ITEM_GOLD] ?? 0; ?>
            <p>進化<?= $evo['next'] ?>: レベル上限 <?= (int)$card['level_cap'] ?> → <strong><?= $evo['new_cap'] ?></strong></p>
            <ul class="evo-reqs">
                <li class="<?= $evo['ready'] ? 'ok' : 'ng' ?>">
                    <span class="evo-lv">Lv</span>
                    <span>レベル <?= $evo['need_level'] ?><small>今 Lv<?= (int)$card['level'] ?></small></span>
                </li>
                <li class="<?= $crystals >= $evo['crystal'] ? 'ok' : 'ng' ?>">
                    <?= item_icon($evo['crystal_item_id']) ?>
                    <span><?= htmlspecialchars(item_name($pdo, $evo['crystal_item_id'])) ?> ×<?= $evo['crystal'] ?><small>所持 <?= $crystals ?></small></span>
                </li>
                <li class="<?= $gold >= $evo['gold'] ? 'ok' : 'ng' ?>">
                    <?= item_icon(ITEM_GOLD) ?>
                    <span>ゴールド <?= number_format($evo['gold']) ?><small>所持 <?= number_format($gold) ?></small></span>
                </li>
            </ul>
            <form method="post">
                <input type="hidden" name="id" value="<?= (int)$id ?>">
                <input type="hidden" name="action" value="evolve">
                <button type="submit" class="btn-evolve" <?= $evo['ready'] && $crystals >= $evo['crystal'] && $gold >= $evo['gold'] ? '' : 'disabled' ?>>進化する</button>
            </form>
        <?php endif; ?>
    </section>
    </div>

    <section class="panel">
        <h2>凸の効果（<?= htmlspecialchars(role_label($card['role'])) ?>）</h2>
        <p class="muted">ガチャで同じカードが出ると自動で凸します。</p>
        <ol class="lb-track">
            <?php foreach (limit_break_effects($card['role']) as $n => $text): ?>
                <li class="<?= $lb >= $n ? 'done' : '' ?><?= $n === $lb + 1 ? ' next' : '' ?><?= $n === MAX_LIMIT_BREAK ? ' final' : '' ?>">
                    <span class="lb-node"><?= $n ?>凸</span>
                    <span class="lb-text"><?= htmlspecialchars($text) ?></span>
                    <span class="lb-state"><?= $lb >= $n ? '達成' : ($n === $lb + 1 ? '次' : '') ?></span>
                </li>
            <?php endforeach; ?>
        </ol>
    </section>

    <p class="links"><a href="card_list.php">所持カード一覧に戻る</a> <a href="/team/team_list.php">チーム編成</a></p>
    <script src="/js/stand_cutout.js" defer></script>
    <script src="/js/engine_drawer.js" defer></script>
    <script src="/js/submit-once.js" defer></script>
</body>
</html>
