<?php
/**
 * 前台播放记录：
 *  - p=history            GET  返回当前登录用户的播放历史列表（JSON，含单集进度与继续观看地址）
 *  - p=history_progress   POST 播放器上报单集播放进度（暂停 / 拖动 / 关闭页面等）
 * 同账号跨设备共用（记录在 user_play_history 表，按 user_id 归属）
 */
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
$hu = current_user();
if (!$hu) {
    json_out(['ok' => false, 'error' => '登录已失效，请重新登录'], 401);
}

if (($p ?? '') === 'history_delete') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_out(['ok' => false, 'error' => '只接受 POST 请求'], 405);
    }
    if (!csrf_check()) {
        json_out(['ok' => false, 'error' => '页面已过期，请刷新后重试'], 419);
    }
    $pdo = db();
    $all = input_str('all') === '1';
    // 前台删除仅对自己的列表隐藏（软删除），后台用户管理中的播放历史仍然保留
    if ($all) {
        $st = $pdo->prepare('UPDATE user_play_history SET user_deleted = 1 WHERE user_id = ? AND user_deleted = 0');
        $st->execute([(int)$hu['id']]);
        json_out(['ok' => true, 'all' => true, 'deleted' => $st->rowCount()]);
    }
    $vid = input_int('video_id', 0);
    if ($vid <= 0) {
        json_out(['ok' => false, 'error' => '缺少影片 ID']);
    }
    $st = $pdo->prepare('UPDATE user_play_history SET user_deleted = 1 WHERE user_id = ? AND video_id = ? AND user_deleted = 0');
    $st->execute([(int)$hu['id'], $vid]);
    json_out(['ok' => true, 'all' => false, 'deleted' => $st->rowCount()]);
}

if (($p ?? '') === 'history_progress') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_out(['ok' => false, 'error' => '只接受 POST 请求'], 405);
    }
    if (!csrf_check()) {
        json_out(['ok' => false, 'error' => '页面已过期，请刷新后重试'], 419);
    }
    $vid = input_int('video_id');
    $ep = max(0, min(100000, input_int('ep', 0)));
    $seconds = max(0, min(604800, input_int('time', 0)));
    $duration = max(0, min(604800, input_int('duration', 0)));
    $from = preg_replace('/[^A-Za-z0-9_\-]/', '', input_str('from'));
    $epName = clean_text(input_str('ep_name'), 100);
    if ($vid <= 0) {
        json_out(['ok' => false, 'error' => '缺少影片 ID']);
    }
    user_history_save_progress((int)$hu['id'], $vid, $from, $ep, $epName, $seconds, $duration);
    json_out(['ok' => true]);
}

$pdo = db();
$st = $pdo->prepare('SELECT h.video_id, h.play_from, h.ep, h.ep_name, h.progress, h.duration, h.updated_at,
        v.name AS video_name, v.pic, v.remarks
    FROM user_play_history h LEFT JOIN videos v ON v.id = h.video_id
    WHERE h.user_id = ? AND h.user_deleted = 0 ORDER BY h.updated_at DESC, h.id DESC LIMIT 100');
$st->execute([(int)$hu['id']]);
$playMap = play_source_map();
$fmt = static function (int $s): string {
    $s = max(0, $s);
    $h = intdiv($s, 3600);
    $m = intdiv($s % 3600, 60);
    $ss = $s % 60;
    return $h > 0 ? sprintf('%d:%02d:%02d', $h, $m, $ss) : sprintf('%02d:%02d', $m, $ss);
};
$list = [];
foreach ($st->fetchAll() as $r) {
    $vid = (int)$r['video_id'];
    if ((string)($r['video_name'] ?? '') === '') {
        continue; // 影片已被删除
    }
    $from = (string)$r['play_from'];
    $ep = max(0, (int)$r['ep']);
    $progress = max(0, (int)($r['progress'] ?? 0));
    $duration = max(0, (int)($r['duration'] ?? 0));
    if ($duration > 0 && $progress > $duration) {
        $progress = $duration;
    }
    $params = ['id' => $vid, 'from' => $from, 'ep' => $ep];
    if ($progress > 0) {
        $params['t'] = $progress;
    }
    $pct = ($duration > 0 && $progress > 0) ? min(100, (int)round($progress / $duration * 100)) : 0;
    $progText = $progress > 0
        ? ('已看 ' . $fmt($progress) . ($duration > 0 ? ' / ' . $fmt($duration) : ''))
        : '未开始播放';
    $list[] = [
        'video_id'      => $vid,
        'name'          => (string)$r['video_name'],
        'pic'           => poster_url((string)$r['pic']),
        'remarks'       => (string)$r['remarks'],
        'ep'            => $ep,
        'ep_name'       => (string)$r['ep_name'],
        'from'          => $from,
        'line_name'     => (string)($playMap[$from]['name'] ?? $from),
        'progress'      => $progress,
        'duration'      => $duration,
        'percent'       => $pct,
        'progress_text' => $progText,
        'updated_text'  => date('Y-m-d H:i', (int)$r['updated_at']),
        'continue_url'  => front_url('play', $params),
    ];
}
json_out(['ok' => true, 'list' => $list]);
