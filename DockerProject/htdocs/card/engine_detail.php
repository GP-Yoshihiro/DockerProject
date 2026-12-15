<?php
// 音動機の詳細: ステータス・効果、強化アイテム（チューニングパーツ）でレベルアップ、進化、装備
require_once __DIR__ . '/../../lib/engine_lib.php';

$user_id = GAME_USER_ID;
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$engine = $id ? fetch_user_engine($pdo, $user_id, $id) : null;
if (!$engine) {
    header('Location: engine_list.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = $_POST['action'] ?? '';
        if ($action === 'exp') {
            $r = use_engine_exp_item($pdo, $user_id, $id,
                filter_input(INPUT_POST, 'item_id', FILTER_VALIDATE_INT) ?: 0,
                filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT) ?: 0);
            $msg = "経験値 {$r['gained']} を獲得しました（Lv{$r['level_before']} → Lv{$r['level_after']}）。";
            if ($r['wasted'] > 0) {
                $msg .= "レベル上限のため、経験値 {$r['wasted']} は使われませんでした。";
            }
            flash_set('notice', $msg);
        } elseif ($action === 'evolve') {
            $r = evolve_engine($pdo, $user_id, $id);
            flash_set('notice', "{$r['name']} が進化しました！ レベル上限が {$r['level_cap']} になりました。");
        } elseif ($action === 'equip') {
            $card_id = filter_input(INPUT_POST, 'user_card_id', FILTER_VALIDATE_INT) ?: null;
            equip_engine($pdo, $user_id, $id, $card_id);
            flash_set('notice', $card_id ? '装備しました。' : '装備を外しました。');
        }
    } catch (GameException $e) {
        flash_set('error', $e->getMessage());
    }
    header('Location: engine_detail.php?id=' . $id);
    exit;
}

$items = fetch_user_items($pdo, $user_id);
$exp_items = array_filter(fetch_item_master($pdo), fn ($i) => $i['category'] === 'engine_exp');
$evo = engine_evolution_requirement($engine);
$lb = (int)$engine['limit_break'];
$at_cap = (int)$engine['level'] >= $engine['level_cap'];
$cards = fetch_user_card_list($pdo, $user_id);

$evolution = (int)$engine['evolution'];
$rarity = (int)$engine['rarity'];
$tier = $rarity >= 4 ? 's' : ($rarity >= 2 ? 'a' : 'b');
$effect_label = ENGINE_EFFECT_LABELS[$engine['effect_type']] ?? '効果';
// 専用キャラ（いれば、アイコンと、持っていれば詳細へのリンク）
$signature = null;
if ($engine['signature_card_id']) {
    $stmt = $pdo->prepare("SELECT * FROM cards WHERE id = ?");
    $stmt->execute([$engine['signature_card_id']]);
    if ($row = $stmt->fetch()) {
        $owned = array_values(array_filter($cards, fn ($c) => (int)$c['card_id'] === (int)$row['id']));
        $signature = ['name' => $row['name'], 'icon' => card_icon_url($row), 'user_card_id' => $owned ? (int)$owned[0]['user_card_id'] : null];
    }
}
$equipped_card = null;
foreach ($cards as $c) {
    if ((int)$c['user_card_id'] === (int)$engine['equipped_user_card_id']) {
        $equipped_card = $c;
    }
}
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
    <?php render_game_head($engine['name'], false); ?>
    <link rel="stylesheet" href="/css/card.css">
    <?php render_theme_head(); ?>
</head>
<body>
    <?php render_game_header($pdo, $user_id); ?>
    <?php render_flash(); ?>

    <section class="char-hero engine-hero tier-<?= $tier ?><?= $lb >= MAX_ENGINE_LIMIT_BREAK ? ' maxed' : '' ?>" data-word="W-ENGINE">
        <div class="engine-stage" aria-hidden="true">
            <span class="char-rings"><i></i><i></i><i></i></span>
            <span class="engine-glow"></span>
            <img src="<?= htmlspecialchars($engine['image_url']) ?>" alt="">
            <span class="char-floor"></span>
        </div>

        <div class="char-profile">
            <p class="char-tags">
                <span class="rarity-badge rarity-<?= $rarity ?>"><?= rarity_label($rarity) ?></span>
                <span class="role-badge">音動機</span>
                <?php if ($engine['effect_attribute']): ?><?= attribute_badge($engine['effect_attribute']) ?><?php endif; ?>
            </p>
            <h1 class="char-name"><?= htmlspecialchars($engine['name']) ?></h1>
            <p class="char-lb" aria-label="<?= $lb ?>凸<?= $lb >= MAX_ENGINE_LIMIT_BREAK ? '（完凸）' : '' ?>">
                <span class="char-lb-pips" aria-hidden="true">
                    <?php for ($i = 1; $i <= MAX_ENGINE_LIMIT_BREAK; $i++): ?><i class="<?= $i <= $lb ? 'on' : '' ?>"></i><?php endfor; ?>
                </span>
                <span><?= $lb ?>凸<?= $lb >= MAX_ENGINE_LIMIT_BREAK ? '（完凸）' : '' ?></span>
            </p>

            <div class="char-level">
                <p class="char-lv"><span>Lv</span><strong><?= (int)$engine['level'] ?></strong><span>/ <?= (int)$engine['level_cap'] ?></span></p>
                <p class="char-evo" aria-label="進化 <?= $evolution ?>/<?= MAX_EVOLUTION ?>">
                    <span>進化</span>
                    <?php for ($i = 1; $i <= MAX_EVOLUTION; $i++): ?><i class="<?= $i <= $evolution ? 'on' : '' ?>" aria-hidden="true">★</i><?php endfor; ?>
                </p>
                <?php if (!$at_cap): ?>
                    <div class="exp-bar"><span style="width: <?= min(100, (int)$engine['exp'] / $engine['exp_next'] * 100) ?>%"></span></div>
                    <p class="muted char-exp">次のレベルまで <?= (int)$engine['exp_next'] - (int)$engine['exp'] ?>（<?= (int)$engine['exp'] ?> / <?= (int)$engine['exp_next'] ?>）</p>
                <?php else: ?>
                    <p class="muted char-exp">レベル上限です。<?= $evo ? '進化するとレベル上限が上がります。' : '' ?></p>
                <?php endif; ?>
            </div>

            <div class="char-power"><span>攻撃力</span><strong>+<?= number_format($engine['values']['atk']) ?></strong></div>
            <dl class="char-stats engine-sub">
                <div class="stat-sub"><dt><i aria-hidden="true"></i>サブステータス</dt><dd><?= htmlspecialchars($engine['sub_text']) ?></dd></div>
            </dl>

            <div class="char-skill engine-effect">
                <p class="char-skill-head"><span class="char-skill-kind"><?= htmlspecialchars($effect_label) ?></span><span class="muted">効果</span></p>
                <p><?= htmlspecialchars($engine['effect_text']) ?></p>
            </div>
            <?php if ($engine['signature_text']): ?>
                <div class="engine-signature<?= $equipped_card && $signature && (int)$equipped_card['card_id'] === (int)$engine['signature_card_id'] ? ' is-active' : '' ?>">
                    <?php if ($signature): ?>
                        <img src="<?= htmlspecialchars($signature['icon']) ?>" alt="">
                    <?php endif; ?>
                    <div>
                        <p class="engine-signature-head">★ 専用効果<?= $signature ? '（' . htmlspecialchars($signature['name']) . '）' : '' ?></p>
                        <p><?= htmlspecialchars($engine['signature_text']) ?></p>
                    </div>
                </div>
            <?php endif; ?>

            <div class="engine-owner">
                <span class="muted">装備中</span>
                <?php if ($equipped_card): ?>
                    <a href="card_detail.php?id=<?= (int)$equipped_card['user_card_id'] ?>">
                        <img src="<?= htmlspecialchars($equipped_card['icon_url']) ?>" alt="">
                        <strong><?= htmlspecialchars($equipped_card['name']) ?></strong> Lv<?= (int)$equipped_card['level'] ?>
                    </a>
                <?php else: ?>
                    <span>なし</span>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="panel">
        <h2>装備するキャラ</h2>
        <form method="post" class="equip-form">
            <input type="hidden" name="id" value="<?= (int)$id ?>">
            <input type="hidden" name="action" value="equip">
            <div class="equip-options" role="radiogroup" aria-label="装備するキャラ">
                <?php foreach ($cards as $c): ?>
                    <?php
                    $is_current = (int)$engine['equipped_user_card_id'] === (int)$c['user_card_id'];
                    $is_sig = (int)$engine['signature_card_id'] === (int)$c['card_id'];
                    $swap = $c['engine_name'] && (int)$c['engine_user_id'] !== (int)$id ? $c['engine_name'] : null;
                    $inactive = $engine['effect_type'] === 'attr_dmg' && $engine['effect_attribute'] !== $c['attribute'];
                    ?>
                    <label class="equip-option<?= $is_current ? ' current' : '' ?><?= $is_sig ? ' sig-match' : '' ?>">
                        <input type="radio" name="user_card_id" value="<?= (int)$c['user_card_id'] ?>" required <?= $is_current ? 'checked' : '' ?>>
                        <img src="<?= htmlspecialchars($c['icon_url']) ?>" alt="">
                        <span class="equip-option-body">
                            <span class="equip-option-name"><?= htmlspecialchars($c['name']) ?> <small>Lv<?= (int)$c['level'] ?></small></span>
                            <span class="equip-option-tags">
                                <?= attribute_badge($c['attribute']) ?>
                                <?php if ($is_sig): ?><span class="tag tag-sig">★専用</span><?php endif; ?>
                                <?php if ($is_current): ?><span class="tag tag-current">装備中</span><?php endif; ?>
                                <?php if ($inactive): ?><span class="tag tag-warn">効果なし</span><?php endif; ?>
                            </span>
                            <?php if ($swap): ?><span class="equip-option-swap"><?= htmlspecialchars($swap) ?> と入れ替え</span><?php endif; ?>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
            <div class="exp-submit">
                <button type="submit">装備する</button>
            </div>
        </form>
        <?php if ($engine['equipped_user_card_id']): ?>
            <form method="post" class="exp-submit">
                <input type="hidden" name="id" value="<?= (int)$id ?>">
                <input type="hidden" name="action" value="equip">
                <input type="hidden" name="user_card_id" value="">
                <button type="submit" class="btn-sub">装備を外す</button>
            </form>
        <?php endif; ?>
    </section>

    <section class="panel char-grow">
        <h2>レベルアップ（チューニングパーツ）</h2>
        <?php if ($at_cap): ?>
            <p class="muted">レベル上限のため使えません。</p>
        <?php else: ?>
            <form method="post" class="exp-form">
                <input type="hidden" name="id" value="<?= (int)$id ?>">
                <input type="hidden" name="action" value="exp">
                <div class="exp-items" role="radiogroup" aria-label="チューニングパーツ">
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
            <p>最終進化済みです。</p>
        <?php else: ?>
            <?php $cores = $items[ITEM_ENGINE_CORE] ?? 0; $gold = $items[ITEM_GOLD] ?? 0; ?>
            <p>進化<?= $evo['next'] ?>: レベル上限 <?= (int)$engine['level_cap'] ?> → <strong><?= $evo['new_cap'] ?></strong>（サブステータスもアップ）</p>
            <ul class="evo-reqs">
                <li class="<?= $evo['ready'] ? 'ok' : 'ng' ?>">
                    <span class="evo-lv">Lv</span>
                    <span>レベル <?= $evo['need_level'] ?><small>今 Lv<?= (int)$engine['level'] ?></small></span>
                </li>
                <li class="<?= $cores >= $evo['core'] ? 'ok' : 'ng' ?>">
                    <?= item_icon(ITEM_ENGINE_CORE) ?>
                    <span>チューニングコア ×<?= $evo['core'] ?><small>所持 <?= $cores ?></small></span>
                </li>
                <li class="<?= $gold >= $evo['gold'] ? 'ok' : 'ng' ?>">
                    <?= item_icon(ITEM_GOLD) ?>
                    <span>ゴールド <?= number_format($evo['gold']) ?><small>所持 <?= number_format($gold) ?></small></span>
                </li>
            </ul>
            <form method="post">
                <input type="hidden" name="id" value="<?= (int)$id ?>">
                <input type="hidden" name="action" value="evolve">
                <button type="submit" class="btn-evolve" <?= $evo['ready'] && $cores >= $evo['core'] && $gold >= $evo['gold'] ? '' : 'disabled' ?>>進化する</button>
            </form>
        <?php endif; ?>
    </section>

    <section class="panel">
        <h2>凸の効果</h2>
        <p class="muted">ガチャで同じ音動機が出ると自動で凸します（最大<?= MAX_ENGINE_LIMIT_BREAK ?>凸）。</p>
        <ol class="lb-track lb-five">
            <?php foreach (engine_limit_break_effects() as $n => $text): ?>
                <li class="<?= $lb >= $n ? 'done' : '' ?><?= $n === $lb + 1 ? ' next' : '' ?><?= $n === MAX_ENGINE_LIMIT_BREAK ? ' final' : '' ?>">
                    <span class="lb-node"><?= $n ?>凸</span>
                    <span class="lb-text"><?= htmlspecialchars($text) ?></span>
                    <span class="lb-state"><?= $lb >= $n ? '達成' : ($n === $lb + 1 ? '次' : '') ?></span>
                </li>
            <?php endforeach; ?>
        </ol>
    </section>

    <p class="links"><a href="engine_list.php">音動機一覧に戻る</a> <a href="card_list.php">所持キャラ</a></p>
    <script src="/js/submit-once.js" defer></script>
</body>
</html>
