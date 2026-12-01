<?php
/**
 * 登録データ（スキル・キャラ・音動機・ピックアップ）を sql/registered_data.sql に書き出す
 *
 * 使い方（コマンドラインのみ）:
 *   docker compose exec web php /var/www/html/batch/export_registered_data.php
 * 登録画面（/game/admin.php）の「登録データを書き出す」と同じ処理
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}
require_once __DIR__ . '/../../lib/admin_lib.php';

try {
    $counts = save_registered_data($pdo);
    echo '書き出しました: ' . registered_data_path() . PHP_EOL;
    foreach ($counts as $label => $n) {
        echo "  {$label}: {$n}件" . PHP_EOL;
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'ERROR ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
