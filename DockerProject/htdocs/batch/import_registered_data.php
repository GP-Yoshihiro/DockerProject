<?php
/**
 * sql/registered_data.sql（登録データ）を今の DB に読み込む
 *
 * 使い方（コマンドラインのみ）:
 *   docker compose exec web php /var/www/html/batch/import_registered_data.php          … ファイルが変わっていれば読み込む
 *   docker compose exec web php /var/www/html/batch/import_registered_data.php --force  … 変わっていなくても読み込む
 *
 * web コンテナの起動時にも --wait 付きで実行される（Dockerfile の CMD）。
 *   git pull・クローンでファイルが変わっていれば、DB が前からあっても続きから編集できるように読み込む。
 *   --wait: MySQL の起動を待つ（最大 WAIT_SECONDS 秒）
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

const WAIT_SECONDS = 180;

// ログの時刻を日本時間にする（lib を読み込む前にもログを出すため）
date_default_timezone_set('Asia/Tokyo');

$force = in_array('--force', $argv, true);
$wait = in_array('--wait', $argv, true);

function log_line(string $message): void
{
    echo '[' . date('Y-m-d H:i:s') . "] [import_registered_data] {$message}" . PHP_EOL;
}

// lib/db.php は接続できないと例外を投げるので、起動直後は MySQL が使えるようになるまで待つ
// （初回起動では MySQL が initialize.sql などを実行し終わるまで接続できない）
$deadline = time() + ($wait ? WAIT_SECONDS : 0);
while (true) {
    try {
        // db.php は変数を作るだけなので、つながるまで何度読み込んでもよい（require_once だと2回目以降は読み込まれない）
        require __DIR__ . '/../../lib/db.php';
        // テーブルができているか（初回の初期化が終わっているか）
        $pdo->query("SELECT 1 FROM stages LIMIT 1");
        break;
    } catch (Throwable $e) {
        if (time() >= $deadline) {
            log_line('ERROR DB に接続できません: ' . $e->getMessage());
            exit(1);
        }
        unset($pdo);
        sleep(3);
    }
}
// 接続できた $pdo をそのまま使う（admin_lib.php の中の require_once 'db.php' は、もう読み込み済みなので実行されない）
require_once __DIR__ . '/../../lib/admin_lib.php';

try {
    if (!is_file(registered_data_path())) {
        log_line('sql/' . REGISTERED_DATA_FILE . ' が無いので、何もしません');
        exit(0);
    }
    if (!$force && !registered_data_file_changed($pdo)) {
        log_line('sql/' . REGISTERED_DATA_FILE . ' は DB と同じなので、読み込みません');
        exit(0);
    }
    $counts = import_registered_data($pdo);
    log_line('読み込みました: ' . implode(' / ', array_map(fn ($k, $v) => "{$k} {$v}件", array_keys($counts), $counts)));
} catch (Throwable $e) {
    log_line('ERROR ' . $e->getMessage());
    exit(1);
}
