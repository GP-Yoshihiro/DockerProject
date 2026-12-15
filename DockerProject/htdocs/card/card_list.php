<?php
// 所持キャラ一覧（図鑑）: 立ち絵のカードで並べる。持っていないキャラも暗く表示する
// 属性・タイプで絞り込み、レア度・戦力・レベル・名前で並べ替え（js/dex.js。JavaScript が無いときは全部をレア度順に表示）
require_once __DIR__ . '/../../lib/engine_lib.php';

$user_id = GAME_USER_ID;

$owned = array_column(fetch_user_card_list($pdo, $user_id), null, 'card_id');
$all = $pdo->query("SELECT id, name, rarity, attribute, role, image, icon_image, stand_image, is_active FROM cards ORDER BY rarity DESC, id")->fetchAll();
// ガチャから出ないキャラは、持っていなければ表示しない
$all = array_values(array_filter($all, fn ($c) => isset($owned[$c['id']]) || $c['is_active']));

$total = count($all);
$owned_count = count($owned);
$s_total = count(array_filter($all, fn ($c) => (int)$c['rarity'] >= 4));
$s_owned = count(array_filter($owned, fn ($o) => (int)$o['rarity'] >= 4));
$maxed = count(array_filter($owned, fn ($o) => (int)$o['limit_break'] >= MAX_LIMIT_BREAK));
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <?php render_game_head('所持キャラ', false); ?>
    <link rel="stylesheet" href="/css/card.css">
    <?php render_theme_head(); ?>
</head>
<body>
    <?php render_game_header($pdo, $user_id); ?>
    <h1>キャラ</h1>

    <section class="dex-summary">
        <div class="dex-progress">
            <p><span>収集率</span><strong><?= $owned_count ?></strong><span>/ <?= $total ?></span></p>
            <div class="meter"><span style="width: <?= $total ? $owned_count / $total * 100 : 0 ?>%"></span></div>
        </div>
        <ul class="dex-counts">
            <li><span>S級</span><strong><?= $s_owned ?></strong><small>/ <?= $s_total ?></small></li>
            <li><span>完凸</span><strong><?= $maxed ?></strong></li>
        </ul>
        <p class="dex-links"><a href="engine_list.php" class="btn-link">音動機の一覧へ</a></p>
    </section>

    <div class="dex-tools" hidden>
        <div class="dex-chips" data-filter="attr" role="group" aria-label="属性で絞り込み">
            <button type="button" class="chip is-on" data-value="">すべて</button>
            <?php foreach (ATTRIBUTES as $key => $label): ?>
                <button type="button" class="chip chip-attr attr-dot-<?= $key ?>" data-value="<?= $key ?>"><?= htmlspecialchars($label) ?></button>
            <?php endforeach; ?>
        </div>
        <div class="dex-chips" data-filter="role" role="group" aria-label="タイプで絞り込み">
            <button type="button" class="chip is-on" data-value="">すべて</button>
            <?php foreach (ROLES as $key => $label): ?>
                <button type="button" class="chip" data-value="<?= $key ?>"><?= htmlspecialchars($label) ?></button>
            <?php endforeach; ?>
        </div>
        <div class="dex-options">
            <label class="dex-check"><input type="checkbox" id="dex-owned"> 所持のみ</label>
            <label>並び順
                <select id="dex-sort">
                    <option value="rarity">レア度</option>
                    <option value="power">戦力</option>
                    <option value="level">レベル</option>
                    <option value="name">名前</option>
                </select>
            </label>
            <span class="dex-count muted" id="dex-count" aria-live="polite"></span>
        </div>
    </div>

    <div class="dex-grid" id="dex-grid" data-key="dexView" data-unit="人">
        <?php foreach ($all as $i => $c): ?>
            <?php
            $o = $owned[$c['id']] ?? null;
            $rarity = (int)$c['rarity'];
            $stand = card_stand_url($c);
            $has_stand = !str_ends_with($stand, CARD_NO_IMAGE);
            $lb = $o ? (int)$o['limit_break'] : 0;
            $tag = $o ? 'a' : 'div';
            ?>
            <<?= $tag ?> class="dex-card attr-<?= htmlspecialchars($c['attribute']) ?> rarity-<?= $rarity ?><?= $o ? '' : ' not-owned' ?><?= $lb >= MAX_LIMIT_BREAK ? ' maxed' : '' ?>"
                <?= $o ? 'href="card_detail.php?id=' . (int)$o['user_card_id'] . '"' : '' ?>
                data-attr="<?= htmlspecialchars($c['attribute']) ?>" data-role="<?= htmlspecialchars($c['role']) ?>"
                data-owned="<?= $o ? 1 : 0 ?>" data-rarity="<?= $rarity ?>" data-power="<?= $o ? (int)$o['power'] : 0 ?>"
                data-level="<?= $o ? (int)$o['level'] : 0 ?>" data-name="<?= htmlspecialchars($c['name']) ?>" data-order="<?= $i ?>">
                <span class="dex-art">
                    <img src="<?= htmlspecialchars($has_stand ? $stand : card_icon_url($c)) ?>" alt="" loading="lazy"
                         class="<?= $has_stand ? 'stand-cutout' : 'is-icon' ?>" data-cutout-size="520"<?= $has_stand ? stand_frame_attr($stand) : '' ?>>
                </span>
                <span class="dex-top">
                    <span class="rarity-badge rarity-<?= $rarity ?>"><?= rarity_label($rarity) ?></span>
                    <?= attribute_badge($c['attribute']) ?>
                </span>
                <?php if ($o && $o['engine_image']): ?>
                    <span class="dex-engine" title="音動機: <?= htmlspecialchars($o['engine_name']) ?>">
                        <img src="<?= htmlspecialchars(engine_image_url($o['engine_image'])) ?>" alt="音動機: <?= htmlspecialchars($o['engine_name']) ?>">
                    </span>
                <?php endif; ?>
                <span class="dex-info">
                    <span class="dex-role"><?= htmlspecialchars(role_label($c['role'])) ?></span>
                    <span class="dex-name"><?= htmlspecialchars($c['name']) ?></span>
                    <?php if ($o): ?>
                        <span class="dex-line">
                            <span class="dex-lv">Lv<strong><?= (int)$o['level'] ?></strong>/<?= (int)$o['level_cap'] ?></span>
                            <span class="dex-power"><small>戦力</small><?= number_format($o['power']) ?></span>
                        </span>
                        <span class="dex-lb" aria-label="<?= $lb ?>凸">
                            <?php for ($n = 1; $n <= MAX_LIMIT_BREAK; $n++): ?><i class="<?= $n <= $lb ? 'on' : '' ?>"></i><?php endfor; ?>
                        </span>
                    <?php else: ?>
                        <span class="dex-locked">未所持（ガチャで入手）</span>
                    <?php endif; ?>
                </span>
            </<?= $tag ?>>
        <?php endforeach; ?>
    </div>
    <p class="dex-empty muted" id="dex-empty" hidden>条件に合うキャラがいません。</p>

    <p class="links"><a href="/game/">ゲームのホームに戻る</a> <a href="/team/team_list.php">チーム編成</a></p>
    <script src="/js/stand_cutout.js" defer></script>
    <script src="/js/dex.js" defer></script>
</body>
</html>
