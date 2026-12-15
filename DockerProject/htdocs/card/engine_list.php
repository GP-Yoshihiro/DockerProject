<?php
// 所持音動機の一覧（図鑑）: 音動機の大きな画像のカードで並べる。持っていない音動機も暗く表示する
// レア度・効果の種類で絞り込み、レア度・攻撃力・レベル・名前で並べ替え（js/dex.js。JavaScript が無いときは全部をレア度順に表示）
require_once __DIR__ . '/../../lib/engine_lib.php';

$user_id = GAME_USER_ID;
$owned = array_column(fetch_user_engine_list($pdo, $user_id), null, 'w_engine_id');
$all = $pdo->query("
    SELECT we.*, c.name AS signature_card_name FROM w_engines we LEFT JOIN cards c ON c.id = we.signature_card_id
    ORDER BY we.rarity DESC, we.id
")->fetchAll();

// キャラのアイコン（専用キャラ・装備中のキャラに使う）
$card_icons = [];
foreach ($pdo->query("SELECT * FROM cards")->fetchAll() as $c) {
    $card_icons[(int)$c['id']] = card_icon_url($c);
}
$tier_of = fn (int $r) => $r >= 4 ? 's' : ($r >= 2 ? 'a' : 'b');

$total = count($all);
$owned_count = count($owned);
$s_total = count(array_filter($all, fn ($w) => (int)$w['rarity'] >= 4));
$s_owned = count(array_filter($owned, fn ($o) => (int)$o['rarity'] >= 4));
$equipped = count(array_filter($owned, fn ($o) => $o['equipped_user_card_id']));
$maxed = count(array_filter($owned, fn ($o) => (int)$o['limit_break'] >= MAX_ENGINE_LIMIT_BREAK));
// 絞り込みのボタンは、実際にある効果の種類だけ
$effect_types = array_values(array_unique(array_column($all, 'effect_type')));
$effect_types = array_values(array_filter(array_keys(ENGINE_EFFECT_LABELS), fn ($t) => in_array($t, $effect_types, true)));
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <?php render_game_head('音動機', false); ?>
    <link rel="stylesheet" href="/css/card.css">
    <?php render_theme_head(); ?>
</head>
<body>
    <?php render_game_header($pdo, $user_id); ?>
    <h1>音動機</h1>

    <section class="dex-summary">
        <div class="dex-progress">
            <p><span>収集率</span><strong><?= $owned_count ?></strong><span>/ <?= $total ?></span></p>
            <div class="meter"><span style="width: <?= $total ? $owned_count / $total * 100 : 0 ?>%"></span></div>
        </div>
        <ul class="dex-counts">
            <li><span>S級</span><strong><?= $s_owned ?></strong><small>/ <?= $s_total ?></small></li>
            <li><span>装備中</span><strong><?= $equipped ?></strong></li>
            <li><span>完凸</span><strong><?= $maxed ?></strong></li>
        </ul>
        <p class="dex-links"><a href="card_list.php" class="btn-link">キャラの一覧へ</a></p>
    </section>
    <p class="muted dex-note">音動機はキャラに1つ装備でき、攻撃力・サブステータス・効果でキャラを強化します。★のついた専用音動機は、そのキャラが装備するとスキルがさらに強くなります。</p>

    <div class="dex-tools" hidden>
        <div class="dex-chips" data-filter="tier" role="group" aria-label="レア度で絞り込み">
            <button type="button" class="chip is-on" data-value="">すべて</button>
            <button type="button" class="chip chip-tier tier-dot-s" data-value="s">S級</button>
            <button type="button" class="chip chip-tier tier-dot-a" data-value="a">A級</button>
            <button type="button" class="chip chip-tier tier-dot-b" data-value="b">B級</button>
        </div>
        <div class="dex-chips" data-filter="effect" role="group" aria-label="効果の種類で絞り込み">
            <button type="button" class="chip is-on" data-value="">すべての効果</button>
            <?php foreach ($effect_types as $t): ?>
                <button type="button" class="chip" data-value="<?= htmlspecialchars($t) ?>"><?= htmlspecialchars(ENGINE_EFFECT_LABELS[$t]) ?></button>
            <?php endforeach; ?>
        </div>
        <div class="dex-options">
            <label class="dex-check"><input type="checkbox" id="dex-owned"> 所持のみ</label>
            <label>並び順
                <select id="dex-sort">
                    <option value="rarity">レア度</option>
                    <option value="power">攻撃力</option>
                    <option value="level">レベル</option>
                    <option value="name">名前</option>
                </select>
            </label>
            <span class="dex-count muted" id="dex-count" aria-live="polite"></span>
        </div>
    </div>

    <div class="dex-grid engine-grid" id="dex-grid" data-key="dexEngineView" data-unit="種類">
        <?php foreach ($all as $i => $w): ?>
            <?php
            $o = $owned[$w['id']] ?? null;
            $rarity = (int)$w['rarity'];
            $tier = $tier_of($rarity);
            $lb = $o ? (int)$o['limit_break'] : 0;
            $tag = $o ? 'a' : 'div';
            $sig_id = (int)$w['signature_card_id'];
            ?>
            <<?= $tag ?> class="dex-card engine-card tier-<?= $tier ?><?= $o ? '' : ' not-owned' ?><?= $lb >= MAX_ENGINE_LIMIT_BREAK ? ' maxed' : '' ?>"
                <?= $o ? 'href="engine_detail.php?id=' . (int)$o['user_engine_id'] . '"' : '' ?>
                data-tier="<?= $tier ?>" data-effect="<?= htmlspecialchars($w['effect_type']) ?>"
                data-owned="<?= $o ? 1 : 0 ?>" data-rarity="<?= $rarity ?>" data-power="<?= $o ? (int)$o['values']['atk'] : (int)$w['base_atk'] ?>"
                data-level="<?= $o ? (int)$o['level'] : 0 ?>" data-name="<?= htmlspecialchars($w['name']) ?>" data-order="<?= $i ?>">
                <span class="engine-card-art">
                    <img src="<?= htmlspecialchars(engine_image_url($w['image'])) ?>" alt="" loading="lazy">
                </span>
                <span class="dex-top">
                    <span class="rarity-badge rarity-<?= $rarity ?>"><?= rarity_label($rarity) ?></span>
                    <?php if ($w['effect_attribute']): ?><?= attribute_badge($w['effect_attribute']) ?><?php endif; ?>
                </span>
                <?php if ($o && $o['equipped_card_id']): ?>
                    <span class="dex-engine engine-owner-icon" title="装備中: <?= htmlspecialchars($o['equipped_card_name']) ?>">
                        <img src="<?= htmlspecialchars($card_icons[(int)$o['equipped_card_id']] ?? '') ?>" alt="装備中: <?= htmlspecialchars($o['equipped_card_name']) ?>">
                    </span>
                <?php endif; ?>
                <span class="dex-info">
                    <span class="dex-name"><?= htmlspecialchars($w['name']) ?></span>
                    <?php if ($o): ?>
                        <span class="dex-line">
                            <span class="dex-lv">Lv<strong><?= (int)$o['level'] ?></strong>/<?= (int)$o['level_cap'] ?></span>
                            <span class="dex-power"><small>攻撃力</small>+<?= number_format($o['values']['atk']) ?></span>
                        </span>
                        <span class="dex-lb" aria-label="<?= $lb ?>凸">
                            <?php for ($n = 1; $n <= MAX_ENGINE_LIMIT_BREAK; $n++): ?><i class="<?= $n <= $lb ? 'on' : '' ?>"></i><?php endfor; ?>
                        </span>
                    <?php endif; ?>
                    <span class="engine-card-effect">
                        <span class="engine-card-kind"><?= htmlspecialchars(ENGINE_EFFECT_LABELS[$w['effect_type']] ?? '効果') ?></span>
                        <?= htmlspecialchars($o ? $o['effect_text'] : engine_effect_description($w)) ?>
                    </span>
                    <?php if ($w['signature_card_name']): ?>
                        <span class="engine-card-sig">
                            <?php if (isset($card_icons[$sig_id])): ?><img src="<?= htmlspecialchars($card_icons[$sig_id]) ?>" alt=""><?php endif; ?>
                            ★<?= htmlspecialchars($w['signature_card_name']) ?>専用
                        </span>
                    <?php endif; ?>
                    <?php if (!$o): ?><span class="dex-locked">未所持（ガチャで入手）</span><?php endif; ?>
                </span>
            </<?= $tag ?>>
        <?php endforeach; ?>
    </div>
    <p class="dex-empty muted" id="dex-empty" hidden>条件に合う音動機がありません。</p>

    <p class="links"><a href="/game/">ゲームのホームに戻る</a> <a href="card_list.php">所持キャラ</a></p>
    <script src="/js/dex.js" defer></script>
</body>
</html>
