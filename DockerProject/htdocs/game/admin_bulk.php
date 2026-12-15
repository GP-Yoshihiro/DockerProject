<?php
// 一括登録・一括編集画面
//   mode=new     : 未登録のアイコンを表に並べ、まとめて登録する
//   mode=cards   : 登録済みのキャラを表で編集し、変更した行だけまとめて保存する
//   mode=engines : 登録済みの音動機を表で編集し、変更した行だけまとめて保存する
// （1つずつ登録・編集するときは admin.php）
require_once __DIR__ . '/../../lib/admin_lib.php';

$user_id = GAME_USER_ID;
$icon_files = list_image_files(IMAGE_DIR_ICON);
$stand_files = list_image_files(IMAGE_DIR_STAND);
$engine_files = list_image_files(IMAGE_DIR_ENGINE);

const BULK_MODES = ['new' => '新規登録', 'cards' => 'キャラ一括編集', 'engines' => '音動機一括編集'];
$mode = $_POST['mode'] ?? $_GET['mode'] ?? 'new';
if (!isset(BULK_MODES[$mode])) {
    $mode = 'new';
}

/** 登録済みのキャラ（スキル名・効果付き）[id => 行] */
function bulk_fetch_cards(PDO $pdo): array
{
    $rows = $pdo->query("
        SELECT c.*, s.name AS skill_name, s.effect AS skill_effect
        FROM cards c JOIN skills s ON s.id = c.skill_id
        ORDER BY c.rarity DESC, c.id
    ")->fetchAll();
    return array_column($rows, null, 'id');
}

/** 登録済みの音動機 [id => 行] */
function bulk_fetch_engines(PDO $pdo): array
{
    $rows = $pdo->query("SELECT * FROM w_engines ORDER BY rarity DESC, id")->fetchAll();
    return array_column($rows, null, 'id');
}

/**
 * 送られてきた行が、今の DB の値から変わっているか
 */
function bulk_row_changed(array $current, array $row, array $fields): bool
{
    foreach ($fields as $f) {
        $now = $current[$f] ?? null;
        $new = $row[$f] ?? null;
        if ($f === 'is_active') {
            $now = (bool)$now;
            $new = !empty($new);
        } else {
            $now = $now === null ? '' : (string)$now;
            $new = $new === null ? '' : trim((string)$new);
        }
        if ($now !== $new) {
            return true;
        }
    }
    return false;
}

/**
 * 処理した結果をメッセージにして、元の画面に戻る
 */
function bulk_finish(string $mode, string $verb, array $done, array $errors): void
{
    if ($done) {
        global $pdo;
        flash_set('notice', count($done) . "件を{$verb}しました（" . implode('・', $done) . '）。');
        autosave_registered_data($pdo);
    }
    foreach ($errors as $message) {
        flash_set('error', $message);
    }
    if (!$done && !$errors) {
        flash_set('error', $mode === 'new' ? '登録する行にチェックを入れてください。' : '変更された行がありません。');
    }
    header('Location: admin_bulk.php?mode=' . $mode);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rows = $_POST['rows'] ?? [];
    $rows = is_array($rows) ? array_filter($rows, 'is_array') : [];
    $done = [];
    $errors = [];

    if ($mode === 'new') {
        foreach ($rows as $row) {
            if (empty($row['include'])) {
                continue;
            }
            $label = basename((string)($row['icon_image'] ?? ''));
            try {
                // スキル名が空なら「名前のスキル」にする
                if (trim((string)($row['skill_name'] ?? '')) === '') {
                    $row['skill_name'] = trim((string)($row['name'] ?? '')) . 'のスキル';
                }
                $v = admin_validate_card($row, $icon_files, $stand_files);
                if ($v['icon_image'] === null) {
                    throw new GameException('アイコンが選ばれていません。');
                }
                $sig_image = ($row['signature_image'] ?? '') ?: null;
                if (!empty($row['create_signature']) && $sig_image !== null && !in_array($sig_image, $engine_files, true)) {
                    throw new GameException('専用音動機の画像が見つかりません。');
                }
                // 1人分（キャラ＋専用音動機）は、途中で失敗したらまとめて取り消す
                $pdo->beginTransaction();
                try {
                    $card_id = admin_save_card_in_transaction($pdo, $v);
                    if (!empty($row['create_signature'])) {
                        admin_create_signature_engine($pdo, $card_id, mb_substr("{$v['name']}のモチーフ音動機", 0, 50), $sig_image);
                    }
                    $pdo->commit();
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    throw $e;
                }
                $done[] = $v['name'];
            } catch (GameException $e) {
                $errors[] = "{$label}: {$e->getMessage()}";
            }
        }
        bulk_finish($mode, '登録', $done, $errors);
    }

    if ($mode === 'cards') {
        $current = bulk_fetch_cards($pdo);
        $fields = ['name', 'rarity', 'attribute', 'role', 'pool', 'is_active', 'icon_image', 'stand_image', 'skill_name', 'skill_effect'];
        foreach ($rows as $row) {
            $id = (int)($row['id'] ?? 0);
            if (!isset($current[$id]) || !bulk_row_changed($current[$id], $row, $fields)) {
                continue;
            }
            try {
                $v = admin_validate_card($row, $icon_files, $stand_files);
                admin_save_card($pdo, $v, $id);
                $done[] = $v['name'];
            } catch (GameException $e) {
                $errors[] = "{$current[$id]['name']}: {$e->getMessage()}";
            }
        }
        bulk_finish($mode, '更新', $done, $errors);
    }

    if ($mode === 'engines') {
        $current = bulk_fetch_engines($pdo);
        $fields = ['name', 'rarity', 'image', 'sub_stat', 'effect_type', 'effect_attribute', 'effect_value', 'signature_card_id', 'pool', 'is_active'];
        foreach ($rows as $row) {
            $id = (int)($row['id'] ?? 0);
            if (!isset($current[$id]) || !bulk_row_changed($current[$id], $row, $fields)) {
                continue;
            }
            $cur = $current[$id];
            try {
                $v = admin_validate_engine($pdo, $row, $engine_files);
                // レア度を変えていなければ、攻撃力・サブステータスの数値は今のまま
                if ((int)$cur['rarity'] === $v['rarity']) {
                    $v['base_atk'] = (int)$cur['base_atk'];
                    $v['sub_value'] = (int)$cur['sub_value'];
                }
                // 専用にするキャラを変えていなければ、専用効果の数値も今のまま
                if ((int)$cur['signature_card_id'] === (int)$v['signature_card_id'] && $v['signature_card_id'] !== null) {
                    $v['signature_value'] = (int)$cur['signature_value'];
                }
                admin_save_engine($pdo, $v, $id);
                $done[] = $v['name'];
            } catch (GameException $e) {
                $errors[] = "{$cur['name']}: {$e->getMessage()}";
            }
        }
        bulk_finish($mode, '更新', $done, $errors);
    }
}

function bulk_options(array $options, ?string $selected): void
{
    foreach ($options as $value => $label) {
        printf('<option value="%s"%s>%s</option>', htmlspecialchars((string)$value), (string)$value === (string)$selected ? ' selected' : '', htmlspecialchars($label));
    }
}

function bulk_image_options(array $files, ?string $selected): void
{
    echo '<option value="">（なし）</option>';
    // 一覧に無いファイル（フォルダから消えた画像など）が選ばれていても、値が消えないように残す
    if ($selected !== null && $selected !== '' && !in_array($selected, $files, true)) {
        printf('<option value="%s" selected>%s（見つかりません）</option>', htmlspecialchars($selected), htmlspecialchars(basename($selected)));
    }
    foreach ($files as $f) {
        printf('<option value="%s"%s>%s</option>', htmlspecialchars($f), $f === $selected ? ' selected' : '', htmlspecialchars(basename($f)));
    }
}

$card_rarities = [CARD_RARITY_S => 'S', CARD_RARITY_A => 'A'];
$engine_rarities = [ENGINE_RARITY_S => 'S', ENGINE_RARITY_A => 'A', ENGINE_RARITY_B => 'B'];
$pools = ['standard' => '常設', 'limited' => '限定'];
$skill_labels = array_map(fn ($t) => $t['label'], SKILL_TEMPLATES);

if ($mode === 'new') {
    $used_icons = array_filter($pdo->query("SELECT icon_image FROM cards")->fetchAll(PDO::FETCH_COLUMN));
    $unregistered = array_values(array_diff($icon_files, $used_icons));
} elseif ($mode === 'cards') {
    $cards = bulk_fetch_cards($pdo);
} else {
    $engines = bulk_fetch_engines($pdo);
    $cards = bulk_fetch_cards($pdo);
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <?php render_game_head(BULK_MODES[$mode], false); ?>
</head>
<body class="wide">
    <?php render_game_header($pdo, $user_id); ?>
    <h1><?= BULK_MODES[$mode] ?></h1>
    <?php render_flash(); ?>

    <nav class="mode-tabs">
        <?php foreach (BULK_MODES as $key => $label): ?>
            <a href="admin_bulk.php?mode=<?= $key ?>" class="<?= $key === $mode ? 'active' : '' ?>"><?= $label ?></a>
        <?php endforeach; ?>
        <a href="admin.php">登録画面（1つずつ・ピックアップ）</a>
    </nav>

    <?php if ($mode === 'new'): ?>
        <p class="muted">
            <code>htdocs/images/zzz/icon/</code> にある未登録のアイコンを並べています。行ごとにレア度・属性・タイプなどを選び、
            登録する行にチェックを入れて「まとめて登録」を押してください。
            立ち絵・専用音動機は、同じ名前（1〜2文字の打ち間違いも含む）のファイルを自動で選んでいます。
            スキル名が空のときは「名前のスキル」になります。ステータスとスキルの数値は、レア度とタイプの標準値です。
        </p>
    <?php elseif ($mode === 'cards'): ?>
        <p class="muted">
            登録済みのキャラを編集できます。変更した行は色が変わり、「変更を保存」で<strong>変更した行だけ</strong>保存します。
            レア度・タイプを変えるとステータスが、スキルの効果・レア度を変えるとスキルの数値が標準値に合わせ直されます（名前などだけの変更では今の数値のまま）。
        </p>
    <?php else: ?>
        <p class="muted">
            登録済みの音動機を編集できます。変更した行は色が変わり、「変更を保存」で<strong>変更した行だけ</strong>保存します。
            レア度を変えると攻撃力・サブステータスが標準値に合わせ直されます。効果量は入力した値になります。
        </p>
    <?php endif; ?>

    <?php if ($mode === 'new' && !$unregistered): ?>
        <p class="notice">未登録のアイコンはありません。登録済みのキャラは「キャラ一括編集」で編集できます。</p>
    <?php else: ?>
        <form method="post" id="bulk-form" data-mode="<?= $mode ?>">
            <input type="hidden" name="mode" value="<?= $mode ?>">
            <div class="bulk-tools">
                <label class="check"><input type="checkbox" id="check-all" <?= $mode === 'new' ? 'checked' : '' ?>> すべて選択</label>
                <span class="muted">選んだ行をまとめて:</span>
                <?php if ($mode === 'engines'): ?>
                    <select data-bulk="rarity"><option value="">レア度…</option><?php bulk_options($engine_rarities, ''); ?></select>
                    <select data-bulk="sub_stat"><option value="">サブステータス…</option><?php bulk_options(['hp' => 'HP', 'atk' => '攻撃', 'def' => '防御'], ''); ?></select>
                    <select data-bulk="effect_type"><option value="">効果…</option><?php bulk_options(ENGINE_EFFECT_LABELS, ''); ?></select>
                    <select data-bulk="effect_attribute"><option value="">属性…</option><?php bulk_options(ATTRIBUTES, ''); ?></select>
                <?php else: ?>
                    <select data-bulk="rarity"><option value="">レア度…</option><?php bulk_options($card_rarities, ''); ?></select>
                    <select data-bulk="attribute"><option value="">属性…</option><?php bulk_options(ATTRIBUTES, ''); ?></select>
                    <select data-bulk="role"><option value="">タイプ…</option><?php bulk_options(ROLES, ''); ?></select>
                <?php endif; ?>
                <select data-bulk="pool"><option value="">排出…</option><?php bulk_options($pools, ''); ?></select>
                <?php if ($mode !== 'new'): ?>
                    <select data-bulk="is_active"><option value="">ガチャ…</option><option value="1">ガチャから出す</option><option value="0">ガチャから外す</option></select>
                <?php endif; ?>
            </div>

            <div class="bulk-scroll">
                <?php if ($mode === 'new'): ?>
                    <table class="admin-table bulk-table">
                        <thead>
                            <tr>
                                <th>登録</th><th>アイコン</th><th>名前</th><th>レア</th><th>属性</th><th>タイプ</th>
                                <th>スキル名</th><th>スキルの効果</th><th>立ち絵</th><th>専用音動機</th><th>排出</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($unregistered as $i => $icon): ?>
                                <?php
                                $key = image_key($icon);
                                $stand = find_matching_image($key, $stand_files);
                                $engine = find_matching_image($key, $engine_files);
                                ?>
                                <tr class="bulk-row">
                                    <td><input type="checkbox" name="rows[<?= $i ?>][include]" value="1" class="row-check" checked aria-label="この行を登録"></td>
                                    <td>
                                        <img class="thumb" src="<?= htmlspecialchars(image_path_url($icon) ?? '') ?>" alt="">
                                        <input type="hidden" name="rows[<?= $i ?>][icon_image]" value="<?= htmlspecialchars($icon) ?>">
                                        <input type="hidden" name="rows[<?= $i ?>][is_active]" value="1">
                                    </td>
                                    <td><input type="text" name="rows[<?= $i ?>][name]" value="<?= htmlspecialchars(pathinfo($icon, PATHINFO_FILENAME)) ?>" maxlength="50" required></td>
                                    <td><select name="rows[<?= $i ?>][rarity]" data-field="rarity"><?php bulk_options($card_rarities, (string)CARD_RARITY_A); ?></select></td>
                                    <td><select name="rows[<?= $i ?>][attribute]" data-field="attribute"><?php bulk_options(ATTRIBUTES, 'physical'); ?></select></td>
                                    <td><select name="rows[<?= $i ?>][role]" data-field="role"><?php bulk_options(ROLES, 'attacker'); ?></select></td>
                                    <td><input type="text" name="rows[<?= $i ?>][skill_name]" maxlength="50" placeholder="（空欄可）"></td>
                                    <td><select name="rows[<?= $i ?>][skill_effect]" data-field="skill_effect"><?php bulk_options($skill_labels, ROLE_DEFAULT_SKILL['attacker']); ?></select></td>
                                    <td>
                                        <select name="rows[<?= $i ?>][stand_image]"><?php bulk_image_options($stand_files, $stand); ?></select>
                                        <?php if ($stand !== null && image_key($stand) !== $key): ?><span class="hint" title="ファイル名が少し違うものを選んでいます">≈</span><?php endif; ?>
                                    </td>
                                    <td>
                                        <label class="check"><input type="checkbox" name="rows[<?= $i ?>][create_signature]" value="1" <?= $engine ? 'checked' : '' ?>> 作る</label>
                                        <select name="rows[<?= $i ?>][signature_image]"><?php bulk_image_options($engine_files, $engine); ?></select>
                                    </td>
                                    <td><select name="rows[<?= $i ?>][pool]" data-field="pool"><?php bulk_options($pools, 'standard'); ?></select></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                <?php elseif ($mode === 'cards'): ?>
                    <table class="admin-table bulk-table">
                        <thead>
                            <tr>
                                <th>選択</th><th>アイコン</th><th>名前</th><th>レア</th><th>属性</th><th>タイプ</th>
                                <th>スキル名</th><th>スキルの効果</th><th>アイコン画像</th><th>立ち絵</th><th>排出</th><th>ガチャ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_values($cards) as $i => $c): ?>
                                <tr class="bulk-row">
                                    <td>
                                        <input type="checkbox" class="row-check" aria-label="この行を選択">
                                        <input type="hidden" name="rows[<?= $i ?>][id]" value="<?= (int)$c['id'] ?>">
                                    </td>
                                    <td><img class="thumb" src="<?= htmlspecialchars(card_icon_url($c)) ?>" alt=""></td>
                                    <td><input type="text" name="rows[<?= $i ?>][name]" value="<?= htmlspecialchars($c['name']) ?>" maxlength="50" required></td>
                                    <td><select name="rows[<?= $i ?>][rarity]" data-field="rarity"><?php bulk_options($card_rarities, (string)$c['rarity']); ?></select></td>
                                    <td><select name="rows[<?= $i ?>][attribute]" data-field="attribute"><?php bulk_options(ATTRIBUTES, $c['attribute']); ?></select></td>
                                    <td><select name="rows[<?= $i ?>][role]" data-field="role"><?php bulk_options(ROLES, $c['role']); ?></select></td>
                                    <td><input type="text" name="rows[<?= $i ?>][skill_name]" value="<?= htmlspecialchars($c['skill_name']) ?>" maxlength="50" required></td>
                                    <td><select name="rows[<?= $i ?>][skill_effect]" data-field="skill_effect"><?php bulk_options($skill_labels, $c['skill_effect']); ?></select></td>
                                    <td><select name="rows[<?= $i ?>][icon_image]"><?php bulk_image_options($icon_files, $c['icon_image']); ?></select></td>
                                    <td><select name="rows[<?= $i ?>][stand_image]"><?php bulk_image_options($stand_files, $c['stand_image']); ?></select></td>
                                    <td><select name="rows[<?= $i ?>][pool]" data-field="pool"><?php bulk_options($pools, $c['pool']); ?></select></td>
                                    <td><input type="checkbox" name="rows[<?= $i ?>][is_active]" value="1" data-field="is_active" <?= $c['is_active'] ? 'checked' : '' ?> aria-label="ガチャから出す"></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                <?php else: ?>
                    <table class="admin-table bulk-table">
                        <thead>
                            <tr>
                                <th>選択</th><th>画像</th><th>名前</th><th>レア</th><th>画像ファイル</th><th>サブステータス</th>
                                <th>効果</th><th>属性</th><th>効果量</th><th>専用キャラ</th><th>排出</th><th>ガチャ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_values($engines) as $i => $e): ?>
                                <tr class="bulk-row">
                                    <td>
                                        <input type="checkbox" class="row-check" aria-label="この行を選択">
                                        <input type="hidden" name="rows[<?= $i ?>][id]" value="<?= (int)$e['id'] ?>">
                                    </td>
                                    <td><img class="thumb" src="<?= htmlspecialchars(engine_image_url($e['image'])) ?>" alt=""></td>
                                    <td><input type="text" name="rows[<?= $i ?>][name]" value="<?= htmlspecialchars($e['name']) ?>" maxlength="50" required></td>
                                    <td><select name="rows[<?= $i ?>][rarity]" data-field="rarity"><?php bulk_options($engine_rarities, (string)$e['rarity']); ?></select></td>
                                    <td><select name="rows[<?= $i ?>][image]"><?php bulk_image_options($engine_files, $e['image']); ?></select></td>
                                    <td><select name="rows[<?= $i ?>][sub_stat]" data-field="sub_stat"><?php bulk_options(['hp' => 'HP', 'atk' => '攻撃', 'def' => '防御'], $e['sub_stat']); ?></select></td>
                                    <td><select name="rows[<?= $i ?>][effect_type]" data-field="effect_type"><?php bulk_options(ENGINE_EFFECT_LABELS, $e['effect_type']); ?></select></td>
                                    <td><select name="rows[<?= $i ?>][effect_attribute]" data-field="effect_attribute"><option value="">—</option><?php bulk_options(ATTRIBUTES, $e['effect_attribute']); ?></select></td>
                                    <td><input type="number" name="rows[<?= $i ?>][effect_value]" value="<?= (int)$e['effect_value'] ?>" min="1" max="100" class="num-input"></td>
                                    <td>
                                        <select name="rows[<?= $i ?>][signature_card_id]">
                                            <option value="">（汎用）</option>
                                            <?php foreach ($cards as $c): ?>
                                                <option value="<?= (int)$c['id'] ?>" <?= (int)$e['signature_card_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td><select name="rows[<?= $i ?>][pool]" data-field="pool"><?php bulk_options($pools, $e['pool']); ?></select></td>
                                    <td><input type="checkbox" name="rows[<?= $i ?>][is_active]" value="1" data-field="is_active" <?= $e['is_active'] ? 'checked' : '' ?> aria-label="ガチャから出す"></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <p class="bulk-submit">
                <?php if ($mode === 'new'): ?>
                    <button type="submit" class="btn-battle">まとめて登録（<span id="checked-count"><?= count($unregistered) ?></span>人）</button>
                <?php else: ?>
                    <button type="submit" class="btn-battle">変更を保存（<span id="changed-count">0</span>行）</button>
                    <button type="reset" id="reset-btn">変更を元に戻す</button>
                <?php endif; ?>
            </p>
        </form>
    <?php endif; ?>

    <script>
        (function () {
            const form = document.getElementById('bulk-form');
            if (!form) {
                return;
            }
            const mode = form.dataset.mode;
            // タイプごとのおすすめスキル（タイプを変えたらスキルの効果も合わせる）
            const roleSkill = <?= json_encode(ROLE_DEFAULT_SKILL) ?>;
            const rows = [...form.querySelectorAll('.bulk-row')];
            const selected = () => rows.filter(r => r.querySelector('.row-check').checked);

            // ---- 変更の検出（編集モード）: 画面を開いたときの値と比べて、変わった行に色を付ける ----
            const valueOf = el => (el.type === 'checkbox' ? String(el.checked) : el.value);
            const fields = [...form.querySelectorAll('.bulk-row [name]')];
            fields.forEach(el => (el.dataset.initial = valueOf(el)));
            const isChanged = el => valueOf(el) !== el.dataset.initial;
            const refresh = () => {
                if (mode === 'new') {
                    document.getElementById('checked-count').textContent = selected().length;
                    return;
                }
                let n = 0;
                rows.forEach(row => {
                    const changed = [...row.querySelectorAll('[name]')].some(isChanged);
                    row.classList.toggle('changed', changed);
                    n += changed ? 1 : 0;
                });
                document.getElementById('changed-count').textContent = n;
            };

            const setValue = (row, field, value) => {
                const el = row.querySelector(`[data-field=${field}]`);
                if (!el) return;
                if (el.type === 'checkbox') {
                    el.checked = value === '1';
                } else {
                    el.value = value;
                }
                // 新規登録では、タイプを変えたらおすすめのスキル効果に切り替える
                if (field === 'role' && mode === 'new') {
                    row.querySelector('[data-field=skill_effect]').value = roleSkill[value];
                }
            };

            rows.forEach(row => {
                const role = row.querySelector('[data-field=role]');
                if (role && mode === 'new') {
                    role.addEventListener('change', e => setValue(row, 'role', e.target.value));
                }
            });
            form.addEventListener('input', refresh);
            form.addEventListener('change', refresh);
            const reset = document.getElementById('reset-btn');
            if (reset) {
                reset.addEventListener('click', () => setTimeout(refresh));
            }

            document.getElementById('check-all').addEventListener('change', e => {
                rows.forEach(r => (r.querySelector('.row-check').checked = e.target.checked));
                refresh();
            });
            // 上の「まとめて」選ぶと、チェックした行すべてに反映
            form.querySelectorAll('[data-bulk]').forEach(sel => {
                sel.addEventListener('change', () => {
                    if (!sel.value) return;
                    selected().forEach(row => setValue(row, sel.dataset.bulk, sel.value));
                    sel.value = '';
                    refresh();
                });
            });
            // 選択用のチェックは送らない（変更の判定にも使わない）
            form.querySelectorAll('.row-check').forEach(c => {
                if (mode !== 'new') c.removeAttribute('name');
            });
            refresh();
        })();
    </script>
</body>
</html>
