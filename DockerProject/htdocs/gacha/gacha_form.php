<?php
// ゲームのガチャ: Sキャラ ピックアップ / モチーフ音動機 ピックアップ / 恒常
// 上のタブでガチャを切り替える（JavaScript が無いときは全部を縦に並べて表示）
require_once __DIR__ . '/../../lib/banner_gacha_lib.php';

$user_id = GAME_USER_ID;
$stones = get_item_quantity($pdo, $user_id, ITEM_STONE);
$banners = fetch_banners($pdo);
$pity = fetch_user_pity($pdo, $user_id);

// 表示用にまとめる
$views = [];
foreach ($banners as $b) {
    $type = $b['type'];
    $pools = fetch_banner_pools($pdo, $b);
    $pickup = $pools['pickup'];
    // S級ラインナップ: ピックアップ ＋ すり抜けで出るもの（恒常は S キャラと S 音動機）
    $lineup = match ($type) {
        'char' => $pools['s_char'],
        'engine' => $pools['s_engine'],
        default => array_merge($pools['s_char'], $pools['s_engine']),
    };
    if ($pickup) {
        $lineup = array_values(array_filter($lineup, fn ($i) => !($i['kind'] === $pickup['kind'] && $i['id'] === $pickup['id'])));
    }
    // メインビジュアル: キャラは立ち絵、音動機は画像。恒常はラインナップの先頭のキャラ
    $visual = $pickup ?? ($pools['s_char'][0] ?? null);
    $views[] = [
        'banner' => $b,
        'type' => $type,
        'rate' => BANNER_RATES[$type],
        'pity' => $pity[$type],
        'pickup' => $pickup,
        'lineup' => $lineup,
        'visual_url' => $visual ? ($visual['stand_url'] ?? null ?: $visual['image_url']) : null,
        'visual_is_stand' => $visual && !empty($visual['stand_url']),
    ];
}
$cost1 = gacha_cost(1);
$cost10 = gacha_cost(GACHA_DRAW_COUNT);
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <?php render_game_head('ガチャ'); ?>
</head>
<body>
    <?php render_game_header($pdo, $user_id); ?>
    <h1>ガチャ</h1>
    <?php render_flash(); ?>

    <nav class="gacha-tabs" role="tablist" aria-label="ガチャの種類">
        <?php foreach ($views as $v): ?>
            <?php $b = $v['banner']; $icon = $v['pickup']['icon_url'] ?? ($v['lineup'][0]['icon_url'] ?? null); ?>
            <a class="gacha-tab gacha-tab-<?= htmlspecialchars($v['type']) ?>" role="tab" href="#banner-<?= (int)$b['id'] ?>"
               aria-controls="banner-<?= (int)$b['id'] ?>" data-banner="<?= (int)$b['id'] ?>">
                <?php if ($icon): ?><img src="<?= htmlspecialchars($icon) ?>" alt=""><?php endif; ?>
                <span class="gacha-tab-text">
                    <span class="gacha-tab-type"><?= htmlspecialchars(BANNER_TYPE_LABELS[$v['type']] ?? '') ?></span>
                    <span class="gacha-tab-name"><?= htmlspecialchars($b['name']) ?></span>
                </span>
                <?php if ($v['pity']['guaranteed']): ?><span class="gacha-tab-flag">確定</span><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <?php foreach ($views as $v): ?>
        <?php
        $b = $v['banner'];
        $type = $v['type'];
        $rate = $v['rate'];
        $p = $v['pity'];
        $pickup = $v['pickup'];
        $left_s = $rate['hard'] - $p['s_count'];
        $left_a = A_GUARANTEE - $p['a_count'];
        ?>
        <section class="gacha-kv gacha-kv-<?= htmlspecialchars($type) ?>" id="banner-<?= (int)$b['id'] ?>" role="tabpanel" aria-label="<?= htmlspecialchars($b['name']) ?>">
            <div class="kv-art<?= $v['visual_is_stand'] ? ' is-stand' : '' ?>" aria-hidden="true">
                <span class="kv-word"><?= $type === 'standard' ? 'STANDARD' : 'PICK UP' ?></span>
                <span class="kv-stripes"></span>
                <?php if ($v['visual_url']): ?>
                    <img src="<?= htmlspecialchars($v['visual_url']) ?>" alt=""<?= $v['visual_is_stand'] ? ' class="stand-cutout" data-cutout-size="700"' . stand_frame_attr($v['visual_url']) : '' ?>>
                <?php endif; ?>
            </div>

            <div class="kv-body">
                <p class="kv-tag"><?= htmlspecialchars(BANNER_TYPE_LABELS[$type] ?? '') ?></p>
                <h2><?= htmlspecialchars($b['name']) ?></h2>

                <?php if ($pickup): ?>
                    <p class="kv-pickup">
                        <span class="kv-pickup-label">PICK UP</span>
                        <span class="rarity-badge rarity-<?= $pickup['tier'] ?>"><?= rarity_label($pickup['tier']) ?></span>
                        <strong><?= htmlspecialchars($pickup['name']) ?></strong>
                        <span class="kv-kind"><?= $pickup['kind'] === 'card' ? 'キャラ' : '音動機' ?></span>
                    </p>
                <?php elseif ($type !== 'standard'): ?>
                    <p class="error">ピックアップが設定されていません（<a href="/game/admin.php#banners">登録画面</a>で設定）。</p>
                <?php endif; ?>

                <ul class="kv-rates">
                    <li><span>S級</span><strong><?= $rate['s'] / 100 ?>%</strong></li>
                    <li><span>A級</span><strong><?= $rate['a'] / 100 ?>%</strong></li>
                    <li><span>天井</span><strong><?= $rate['hard'] ?>連</strong></li>
                    <?php if ($rate['pu'] !== null): ?>
                        <li><span>PU</span><strong><?= $rate['pu'] ?>%</strong></li>
                    <?php endif; ?>
                </ul>

                <div class="kv-pity">
                    <div class="kv-pity-s" style="--fill: <?= $p['s_count'] / $rate['hard'] ?>; --steps: <?= intdiv($rate['hard'], 10) ?>">
                        <div class="kv-pity-head">
                            <span>S級確定まで</span>
                            <span class="kv-pity-left">あと <strong><?= $left_s ?></strong> 連</span>
                        </div>
                        <div class="kv-gauge" role="meter" aria-label="S級の天井" aria-valuemin="0" aria-valuemax="<?= $rate['hard'] ?>" aria-valuenow="<?= $p['s_count'] ?>"><span></span></div>
                    </div>
                    <div class="kv-pity-a">
                        <span>A級以上まで あと <strong><?= $left_a ?></strong> 連</span>
                        <span class="kv-pips" aria-hidden="true">
                            <?php for ($i = 1; $i <= A_GUARANTEE; $i++): ?>
                                <i class="<?= $i <= $p['a_count'] ? 'on' : '' ?><?= $i === A_GUARANTEE ? ' last' : '' ?>"></i>
                            <?php endfor; ?>
                        </span>
                    </div>
                    <?php if ($p['guaranteed']): ?>
                        <p class="kv-guaranteed">次のS級はピックアップ確定！</p>
                    <?php endif; ?>
                </div>

                <?php if ($v['lineup']): ?>
                    <div class="kv-lineup">
                        <p class="kv-lineup-title"><?= $pickup ? 'すり抜けで出るS級' : 'S級ラインナップ' ?></p>
                        <ul>
                            <?php foreach ($v['lineup'] as $item): ?>
                                <li title="<?= htmlspecialchars($item['name']) ?>"><img src="<?= htmlspecialchars($item['icon_url']) ?>" alt="<?= htmlspecialchars($item['name']) ?>" loading="lazy"></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form class="kv-pull" action="banner_result.php" method="post">
                    <input type="hidden" name="banner_id" value="<?= (int)$b['id'] ?>">
                    <button type="submit" name="count" value="1" class="pull-btn pull-1" <?= $stones < $cost1 ? 'disabled' : '' ?>>
                        <span class="pull-n">1回</span>
                        <span class="pull-cost"><?= item_icon(ITEM_STONE) ?><span class="visually-hidden">ガチャ石</span><?= number_format($cost1) ?></span>
                    </button>
                    <button type="submit" name="count" value="<?= GACHA_DRAW_COUNT ?>" class="pull-btn pull-10" <?= $stones < $cost10 ? 'disabled' : '' ?>>
                        <span class="pull-n"><?= GACHA_DRAW_COUNT ?>回</span>
                        <span class="pull-cost"><?= item_icon(ITEM_STONE) ?><span class="visually-hidden">ガチャ石</span><?= number_format($cost10) ?></span>
                    </button>
                </form>

                <details class="kv-detail">
                    <summary>提供割合と天井のくわしい説明</summary>
                    <ul>
                        <li>S級 <?= $rate['s'] / 100 ?>%（<?= $rate['hard'] ?>連目で確定）</li>
                        <?php if ($rate['pu'] !== null): ?>
                            <li>S級のうち <?= $rate['pu'] ?>% がピックアップ。すり抜けたら次のS級はピックアップ確定（最大 <?= $rate['hard'] * 2 ?>連）</li>
                        <?php else: ?>
                            <li>S級はキャラと音動機が半々</li>
                        <?php endif; ?>
                        <li>A級 <?= $rate['a'] / 100 ?>%。10回目は必ずA級以上の<?= $type === 'char' ? 'キャラ' : ($type === 'engine' ? '音動機' : 'キャラか音動機') ?></li>
                    </ul>
                </details>
            </div>
        </section>
    <?php endforeach; ?>

    <p class="muted">
        天井のカウントはガチャの種類ごとに引き継がれます（ピックアップが変わっても0に戻りません）。
        持っているキャラ・音動機が出ると自動で凸し、完凸後はショップメダルになります。
        レア度: Sキャラ ＞ S音動機 ＞ Aキャラ ＞ A音動機 ＞ B音動機
    </p>
    <?php if ($stones < $cost1): ?>
        <p class="error">ガチャ石が足りません。ステージの初回クリアや対戦の勝利で手に入ります（<a href="/game/debug.php">デバッグで付与</a>）。</p>
    <?php endif; ?>
    <p class="links">
        <a href="/card/engine_list.php">所持音動機</a>
        <a href="/card/card_list.php">所持キャラ</a>
        <a href="gacha_classic.php">資料03〜05 のガチャ</a>
    </p>
    <script src="/js/stand_cutout.js" defer></script>
    <script src="/js/gacha_form.js" defer></script>
    <script src="/js/submit-once.js" defer></script>
</body>
</html>
