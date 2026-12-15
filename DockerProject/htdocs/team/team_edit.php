<?php
require_once __DIR__ . '/../../lib/team_lib.php';

$user_id = GAME_USER_ID;

$team_id = filter_input(INPUT_GET, 'team_id', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_POST, 'team_id', FILTER_VALIDATE_INT);
$team = $team_id ? find_user_team($pdo, $user_id, $team_id) : null;
if (!$team) {
    header('Location: team_list.php');
    exit;
}

$error = null;
$slots = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 送られてきた枠ごとのカードID（未選択は null）
    $posted = $_POST['slots'] ?? [];
    if (!is_array($posted)) {
        $posted = [];
    }
    for ($pos = 1; $pos <= TEAM_SIZE; $pos++) {
        $value = $posted[$pos] ?? '';
        $slots[$pos] = $value === '' ? null : filter_var($value, FILTER_VALIDATE_INT);
    }
    try {
        if (in_array(false, $slots, true)) {
            throw new TeamException('不正なカードが指定されました。');
        }
        save_team($pdo, $user_id, $team_id, $slots);
        header('Location: team_list.php?saved=1');
        exit;
    } catch (TeamException $e) {
        $error = $e->getMessage();
    }
} else {
    foreach (fetch_team_members($pdo, $team_id) as $pos => $m) {
        $slots[$pos] = (int)$m['user_card_id'];
    }
}

$cards = fetch_user_cards($pdo, $user_id);

// 画面の演出用（立ち絵・顔アイコン・ラベル）。編成の保存はいつもどおりフォームの select で送る
$card_view = [];
foreach ($cards as $c) {
    $card_view[(int)$c['user_card_id']] = [
        'id'      => (int)$c['user_card_id'],
        'name'    => $c['name'],
        'level'   => (int)$c['level'],
        'rarity'  => (int)$c['rarity'],
        'rank'    => rarity_label((int)$c['rarity']),
        'attr'    => $c['attribute'],
        'attrLabel' => attribute_label($c['attribute']),
        'role'    => $c['role'],
        'roleLabel' => role_label($c['role']),
        'power'   => (int)$c['power'],
        'icon'    => $c['icon_url'],
        'stand'   => str_ends_with($c['stand_url'], CARD_NO_IMAGE) ? null : $c['stand_url'],
        'frame'   => stand_frame($c['stand_url']),
        'engine'  => $c['engine_name'] ?: null,
    ];
}
$team_power = array_sum(array_map(fn ($id) => $id ? ($card_view[$id]['power'] ?? 0) : 0, $slots));
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <?php render_game_head('チーム編成'); ?>
    <script>document.documentElement.classList.add('js');</script>
</head>
<body class="team-edit-page">
    <?php render_game_header($pdo, $user_id); ?>
    <h1>チーム編成: <?= htmlspecialchars($team['name']) ?></h1>

    <?php if ($error !== null): ?>
        <p class="error"><?= htmlspecialchars($error) ?></p>
    <?php endif; ?>

    <form method="post" class="squad-form" id="squad-form">
        <input type="hidden" name="team_id" value="<?= htmlspecialchars($team_id) ?>">

        <div class="squad-summary">
            <span class="squad-power">戦力 <strong id="squad-power"><?= number_format($team_power) ?></strong></span>
            <ul class="squad-roles" id="squad-roles" aria-label="チームのタイプ">
                <?php foreach (ROLES as $role => $label): ?>
                    <li data-role="<?= $role ?>"><?= $label ?></li>
                <?php endforeach; ?>
            </ul>
            <span class="squad-attrs" id="squad-attrs" aria-label="チームの属性"></span>
        </div>

        <div class="squad">
            <?php for ($pos = 1; $pos <= TEAM_SIZE; $pos++): ?>
                <?php $c = isset($slots[$pos]) && $slots[$pos] ? ($card_view[$slots[$pos]] ?? null) : null; ?>
                <section class="slot<?= $c ? '' : ' is-empty' ?><?= $pos === 1 ? ' is-active' : '' ?>" data-pos="<?= $pos ?>">
                    <button type="button" class="slot-pick" aria-label="枠<?= $pos ?>を選ぶ">
                        <span class="slot-no">枠<?= $pos ?></span>
                        <span class="slot-art">
                            <?php if ($c): ?>
                                <img src="<?= htmlspecialchars($c['stand'] ?? $c['icon']) ?>" alt="" class="<?= $c['stand'] ? '' : 'is-icon' ?>">
                            <?php endif; ?>
                            <span class="slot-empty-text">キャラを選ぶ</span>
                        </span>
                        <span class="slot-info">
                            <?php if ($c): ?>
                                <span class="slot-badges"><span class="rank-chip rarity-<?= $c['rarity'] ?>"><?= htmlspecialchars($c['rank']) ?></span><?= attribute_badge($c['attr']) ?><span class="role-badge"><?= htmlspecialchars($c['roleLabel']) ?></span></span>
                                <strong class="slot-name"><?= htmlspecialchars($c['name']) ?></strong>
                                <span class="slot-sub">Lv<?= $c['level'] ?>・戦力 <?= number_format($c['power']) ?></span>
                            <?php endif; ?>
                        </span>
                    </button>
                    <div class="slot-controls">
                        <label class="slot-select">
                            <span class="wallet-label">枠<?= $pos ?>のキャラ</span>
                            <select name="slots[<?= $pos ?>]" id="slot-<?= $pos ?>">
                                <option value="">（空き）</option>
                                <?php foreach ($cards as $card): ?>
                                    <option value="<?= (int)$card['user_card_id'] ?>" <?= ($slots[$pos] ?? null) === (int)$card['user_card_id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars(sprintf('%s %s（%s / %s / Lv%d / 戦力 %s）',
                                            rarity_label((int)$card['rarity']), $card['name'], attribute_label($card['attribute']),
                                            role_label($card['role']), $card['level'], number_format($card['power']))) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <button type="button" class="slot-clear btn-sub">外す</button>
                    </div>
                </section>
            <?php endfor; ?>
        </div>

        <div class="squad-actions">
            <button type="submit" class="btn-battle">この編成で保存</button>
            <a href="team_list.php">保存せずに戻る</a>
        </div>
    </form>

    <section class="roster-panel" aria-labelledby="roster-title">
        <div class="roster-head">
            <h2 id="roster-title">所持キャラ</h2>
            <p class="muted roster-hint">枠を選んでから、入れたいキャラを押します。ほかの枠にいるキャラを選ぶと入れ替わります。</p>
            <div class="roster-filter" role="group" aria-label="タイプで絞り込む">
                <button type="button" class="chip is-on" data-filter="">すべて</button>
                <?php foreach (ROLES as $role => $label): ?>
                    <button type="button" class="chip" data-filter="<?= $role ?>"><?= $label ?></button>
                <?php endforeach; ?>
            </div>
        </div>
        <ul class="roster" id="roster">
            <?php foreach ($card_view as $c): ?>
                <li>
                    <button type="button" class="roster-card rarity-<?= $c['rarity'] ?>" data-id="<?= $c['id'] ?>" data-role="<?= htmlspecialchars($c['role']) ?>">
                        <img src="<?= htmlspecialchars($c['icon']) ?>" alt="" loading="lazy">
                        <span class="roster-slot" aria-hidden="true"></span>
                        <span class="roster-name"><?= htmlspecialchars($c['name']) ?></span>
                        <span class="roster-sub"><?= attribute_badge($c['attr']) ?> Lv<?= $c['level'] ?></span>
                        <span class="roster-sub"><?= htmlspecialchars($c['roleLabel']) ?>・<?= number_format($c['power']) ?></span>
                    </button>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if (!$card_view): ?>
            <p class="muted">キャラを持っていません。<a href="/gacha/gacha_form.php">ガチャ</a>で手に入れましょう。</p>
        <?php endif; ?>
    </section>

    <p class="muted">枠1から順に並びます。タンクは敵の攻撃を引きつけ、ヒーラーは味方を回復します。ステージの敵の弱点属性も考えて編成しましょう。</p>

    <script type="application/json" id="team-cards"><?= json_encode($card_view, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
    <script src="/js/stand_cutout.js" defer></script>
    <script src="/js/team_edit.js" defer></script>
    <script src="/js/submit-once.js" defer></script>
</body>
</html>
