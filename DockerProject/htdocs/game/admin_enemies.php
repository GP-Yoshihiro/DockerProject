<?php
// 敵・ステージの登録画面: 敵の追加・編集・削除と、ステージの名前・説明・ウェーブ（出てくる敵）の編集
// 保存すると sql/registered_data.sql にも書き出す（キャラ・音動機の登録画面と同じ）
// ※ ログイン機能が無いので、登録画面と同じく誰でも開ける（本番では管理者だけにする）
require_once __DIR__ . '/../../lib/enemy_admin_lib.php';

$user_id = GAME_USER_ID;
$image_files = list_enemy_image_files();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $back = 'admin_enemies.php';
    try {
        if ($action === 'save_enemy') {
            $enemy_id = filter_input(INPUT_POST, 'enemy_id', FILTER_VALIDATE_INT) ?: null;
            $v = admin_validate_enemy($_POST, $image_files);
            $saved_id = admin_save_enemy($pdo, $v, $enemy_id);
            flash_set('notice', "敵「{$v['name']}」を" . ($enemy_id ? '更新' : '登録') . 'しました。');
            $back .= '#enemy-' . $saved_id;
        } elseif ($action === 'delete_enemy') {
            $name = admin_delete_enemy($pdo, (int)($_POST['enemy_id'] ?? 0));
            flash_set('notice', "敵「{$name}」を削除しました。");
            $back .= '#enemies';
        } elseif ($action === 'save_stage') {
            $stage_id = (int)($_POST['stage_id'] ?? 0);
            $v = admin_validate_stage($pdo, $_POST);
            admin_save_stage($pdo, $stage_id, $v);
            flash_set('notice', "ステージ「{$v['name']}」を更新しました。");
            $back .= '#stage-' . $stage_id;
        } else {
            throw new GameException('操作が正しくありません。');
        }
        autosave_registered_data($pdo);
    } catch (GameException $e) {
        flash_set('error', $e->getMessage());
        // 編集していた画面に戻す
        if ($action === 'save_enemy') {
            $back .= ($_POST['enemy_id'] ?? '') !== '' ? '?enemy=' . (int)$_POST['enemy_id'] . '#enemy-form' : '?new=1#enemy-form';
        } elseif ($action === 'save_stage') {
            $back .= '#stage-' . (int)($_POST['stage_id'] ?? 0);
        }
    }
    header('Location: ' . $back);
    exit;
}

$enemies = fetch_enemy_list($pdo);
$stages = fetch_stage_admin_list($pdo);
$enemy_names = array_column($enemies, 'name', 'id');
$unused_images = array_values(array_diff($image_files, array_filter(array_column($enemies, 'image'))));

// ---- 編集する敵（?enemy=ID）・新しく登録する敵（?new=1 / ?new_image=ファイル名）----
$form = null;
if ($id = filter_input(INPUT_GET, 'enemy', FILTER_VALIDATE_INT)) {
    foreach ($enemies as $e) {
        if ((int)$e['id'] === $id) {
            $form = $e;
        }
    }
} elseif (isset($_GET['new']) || isset($_GET['new_image'])) {
    $form = ENEMY_DEFAULTS + ['id' => null];
    $new_image = $_GET['new_image'] ?? '';
    if (in_array($new_image, $image_files, true)) {
        $form['image'] = $new_image;
    }
}

function enemy_image_options(array $files, ?string $selected): void
{
    echo '<option value="">（なし：代わりの画像）</option>';
    foreach ($files as $f) {
        printf('<option value="%s"%s>%s</option>', htmlspecialchars($f), $f === $selected ? ' selected' : '', htmlspecialchars($f));
    }
}

function attribute_options(?string $selected, string $none_label = 'なし'): void
{
    echo '<option value="">' . htmlspecialchars($none_label) . '</option>';
    foreach (ATTRIBUTES as $k => $label) {
        printf('<option value="%s"%s>%s</option>', $k, $k === $selected ? ' selected' : '', $label);
    }
}

?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <?php render_game_head('敵・ステージの登録', false); ?>
</head>
<body>
    <?php render_game_header($pdo, $user_id); ?>
    <h1>敵・ステージの登録</h1>
    <?php render_flash(); ?>
    <p class="muted">
        敵の画像は <code>htdocs/images/enemies/</code> に置いたファイルから選びます。
        保存すると、キャラ・音動機と同じく <code>sql/<?= REGISTERED_DATA_FILE ?></code> にも書き出されます（Git でコミットすると、次のクローンでも続きから編集できます）。
    </p>
    <nav class="links">
        <a href="admin.php">キャラ・音動機の登録画面</a>
        <a href="#enemies">敵</a>
        <a href="#stages">ステージ</a>
        <a href="admin_enemies.php?new=1#enemy-form">敵を追加</a>
    </nav>

    <?php if ($form !== null): ?>
        <section class="panel form-panel" id="enemy-form">
            <h2><?= $form['id'] ? '敵の編集: ' . htmlspecialchars($form['name']) : '敵の追加' ?></h2>
            <form method="post" class="admin-form">
                <input type="hidden" name="action" value="save_enemy">
                <input type="hidden" name="enemy_id" value="<?= (int)$form['id'] ?: '' ?>">
                <div class="form-images">
                    <figure><img id="preview-enemy" src="<?= htmlspecialchars(enemy_image_url($form['image'])) ?>" alt=""><figcaption>画像</figcaption></figure>
                </div>
                <label>名前 <input type="text" name="name" value="<?= htmlspecialchars($form['name']) ?>" maxlength="50" required></label>
                <label>画像 <select name="image" data-preview="preview-enemy"><?php enemy_image_options($image_files, $form['image']); ?></select></label>
                <?php foreach (ENEMY_STAT_RANGES as $key => [$min, $max]): ?>
                    <label><?= STAT_LABELS[$key] ?> <input type="number" name="<?= $key ?>" value="<?= (int)$form[$key] ?>" min="<?= $min ?>" max="<?= $max ?>" required></label>
                <?php endforeach; ?>
                <label>弱点（1.5倍） <select name="weakness"><?php attribute_options($form['weakness']); ?></select></label>
                <label>耐性（0.5倍） <select name="resistance"><?php attribute_options($form['resistance']); ?></select></label>
                <fieldset>
                    <legend>スキル</legend>
                    <label>効果
                        <select name="skill_effect">
                            <option value="">なし（通常攻撃だけ）</option>
                            <?php foreach (ENEMY_SKILL_LABELS as $k => $label): ?>
                                <option value="<?= $k ?>" <?= $form['skill_id'] && $form['skill_effect'] === $k ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>スキル名 <input type="text" name="skill_name" value="<?= htmlspecialchars((string)$form['skill_name']) ?>" maxlength="50"></label>
                    <label>効果量（%） <input type="number" name="skill_power" value="<?= (int)($form['skill_power'] ?? ENEMY_DEFAULTS['skill_power']) ?>" min="<?= ENEMY_SKILL_RANGES['power'][0] ?>" max="<?= ENEMY_SKILL_RANGES['power'][1] ?>"></label>
                    <label>クールタイム（ターン） <input type="number" name="skill_cooldown" value="<?= (int)($form['skill_cooldown'] ?? ENEMY_DEFAULTS['skill_cooldown']) ?>" min="<?= ENEMY_SKILL_RANGES['cooldown'][0] ?>" max="<?= ENEMY_SKILL_RANGES['cooldown'][1] ?>"></label>
                    <label>持続（ターン） <input type="number" name="skill_duration" value="<?= (int)($form['skill_duration'] ?? ENEMY_DEFAULTS['skill_duration']) ?>" min="<?= ENEMY_SKILL_RANGES['duration'][0] ?>" max="<?= ENEMY_SKILL_RANGES['duration'][1] ?>"></label>
                    <p class="muted">
                        効果量は、ダメージ・回復なら攻撃力に対する倍率（%）、ダメージ軽減なら軽減率（%）、強化・弱体化なら効果量（%）です。「相手」はプレイヤーのチームです。
                        持続は挑発・強化・弱体化のときだけ使います。
                    </p>
                </fieldset>
                <p><button type="submit"><?= $form['id'] ? '更新する' : '追加する' ?></button> <a href="admin_enemies.php#enemies">キャンセル</a></p>
            </form>
        </section>
    <?php endif; ?>

    <section class="panel" id="enemies">
        <h2>敵（<?= count($enemies) ?>）</h2>
        <table class="admin-table">
            <tr><th></th><th>名前</th><th>HP / 攻撃 / 防御 / 素早さ</th><th>弱点 / 耐性</th><th>スキル</th><th>出てくるステージ</th><th></th></tr>
            <?php foreach ($enemies as $e): ?>
                <tr id="enemy-<?= (int)$e['id'] ?>">
                    <td><img class="thumb" src="<?= htmlspecialchars($e['image_url']) ?>" alt=""></td>
                    <td><?= htmlspecialchars($e['name']) ?><br><span class="muted"><?= htmlspecialchars($e['image'] ?? '（画像なし）') ?></span></td>
                    <td><?= number_format((int)$e['hp']) ?> / <?= (int)$e['atk'] ?> / <?= (int)$e['def'] ?> / <?= (int)$e['spd'] ?></td>
                    <td><?= $e['weakness'] ? attribute_badge($e['weakness']) : '—' ?> / <?= $e['resistance'] ? attribute_badge($e['resistance']) : '—' ?></td>
                    <td><?= htmlspecialchars(enemy_skill_description($e)) ?></td>
                    <td><?= $e['stages'] ? htmlspecialchars(implode('、', $e['stages'])) : '<span class="muted">（なし）</span>' ?></td>
                    <td class="actions">
                        <a href="admin_enemies.php?enemy=<?= (int)$e['id'] ?>#enemy-form">編集</a>
                        <form method="post" onsubmit="return confirm(<?= htmlspecialchars(json_encode("「{$e['name']}」を削除しますか？", JSON_UNESCAPED_UNICODE)) ?>);">
                            <input type="hidden" name="action" value="delete_enemy">
                            <input type="hidden" name="enemy_id" value="<?= (int)$e['id'] ?>">
                            <button type="submit" class="btn-small btn-danger" <?= $e['stages'] ? 'disabled title="ステージに出てくる敵は削除できません"' : '' ?>>削除</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
        <p class="muted">ステージに出てくる敵は削除できません。先に下の「ステージ」で別の敵に変えてください。</p>

        <h3>使っていない画像（<?= count($unused_images) ?>）</h3>
        <div class="file-grid">
            <?php foreach ($unused_images as $f): ?>
                <a class="file-chip" href="admin_enemies.php?new_image=<?= rawurlencode($f) ?>#enemy-form">
                    <img src="<?= htmlspecialchars(enemy_image_url($f)) ?>" alt=""><?= htmlspecialchars(pathinfo($f, PATHINFO_FILENAME)) ?>
                </a>
            <?php endforeach; ?>
            <?php if (!$unused_images): ?><p class="muted">ありません。</p><?php endif; ?>
        </div>
        <p class="muted">画像を選ぶと、その画像で敵を追加できます。</p>
    </section>

    <section class="panel" id="stages">
        <h2>ステージ（<?= count($stages) ?>）</h2>
        <p class="muted">ウェーブは最大<?= STAGE_MAX_WAVES ?>つ、1ウェーブに敵は最大<?= STAGE_MAX_WAVE_ENEMIES ?>体です。敵を選ばなかったウェーブは無くなります。報酬は変えられません。</p>
        <?php foreach ($stages as $s): ?>
            <form method="post" class="admin-form stage-form" id="stage-<?= (int)$s['id'] ?>">
                <input type="hidden" name="action" value="save_stage">
                <input type="hidden" name="stage_id" value="<?= (int)$s['id'] ?>">
                <h3>ステージ <?= (int)$s['id'] ?></h3>
                <label>ステージ名 <input type="text" name="name" value="<?= htmlspecialchars($s['name']) ?>" maxlength="50" required></label>
                <label>推奨レベル <input type="number" name="recommended_level" value="<?= (int)$s['recommended_level'] ?>" min="<?= STAGE_RANGES['recommended_level'][0] ?>" max="<?= STAGE_RANGES['recommended_level'][1] ?>" required></label>
                <label>★3 の目標ターン <input type="number" name="target_turns" value="<?= (int)$s['target_turns'] ?>" min="<?= STAGE_RANGES['target_turns'][0] ?>" max="<?= STAGE_RANGES['target_turns'][1] ?>" required></label>
                <label>経験値（1人あたり） <input type="number" name="exp" value="<?= (int)$s['exp'] ?>" min="<?= STAGE_RANGES['exp'][0] ?>" max="<?= STAGE_RANGES['exp'][1] ?>" required></label>
                <label class="check"><input type="checkbox" name="is_boss" value="1" <?= $s['is_boss'] ? 'checked' : '' ?>> ボスステージ</label>
                <label class="wide">説明（ステージの背景） <textarea name="description" maxlength="255" rows="2"><?= htmlspecialchars($s['description']) ?></textarea></label>
                <?php for ($w = 1; $w <= STAGE_MAX_WAVES; $w++): ?>
                    <fieldset>
                        <legend>ウェーブ <?= $w ?></legend>
                        <?php for ($p = 1; $p <= STAGE_MAX_WAVE_ENEMIES; $p++): $selected = $s['wave_enemies'][$w][$p - 1] ?? 0; ?>
                            <label>敵 <?= $p ?>
                                <select name="waves[<?= $w ?>][<?= $p ?>]">
                                    <option value="">（なし）</option>
                                    <?php foreach ($enemy_names as $eid => $ename): ?>
                                        <option value="<?= (int)$eid ?>" <?= (int)$eid === $selected ? 'selected' : '' ?>><?= htmlspecialchars($ename) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        <?php endfor; ?>
                    </fieldset>
                <?php endfor; ?>
                <p><button type="submit">ステージ <?= (int)$s['id'] ?> を保存する</button></p>
            </form>
        <?php endforeach; ?>
    </section>

    <script>
        // 画像を選んだらプレビューを切り替える
        document.querySelectorAll('select[data-preview]').forEach(sel => {
            sel.addEventListener('change', () => {
                document.getElementById(sel.dataset.preview).src =
                    sel.value ? '/images/enemies/' + encodeURIComponent(sel.value) : '/images/cards/no_image.svg';
            });
        });
    </script>
    <script src="/js/submit-once.js" defer></script>
</body>
</html>
