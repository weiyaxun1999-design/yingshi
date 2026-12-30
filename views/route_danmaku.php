<?php
/**
 * 前台弹幕接口：GET /index.php?p=danmaku&id=<影片ID>&ep=<集数序号>
 * 返回当前影片/集数的弹幕列表（按后台弹幕设置过滤），带缓存
 */
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
$cfg = danmaku_config();
$public = danmaku_public_settings();

if (!$cfg['enabled']) {
    json_out(['ok' => true, 'enabled' => false, 'count' => 0, 'list' => [], 'settings' => $public, 'message' => '弹幕功能已关闭']);
}

$vid = input_int('id', 0);
$ep = max(0, input_int('ep', 0));
if ($vid <= 0) {
    json_out(['ok' => false, 'error' => '缺少影片 ID'], 400);
}

$pdo = db();
$st = $pdo->prepare('SELECT id, name, category_id FROM videos WHERE id = ? AND status = 1 LIMIT 1');
$st->execute([$vid]);
$video = $st->fetch();
if (!$video) {
    json_out(['ok' => false, 'error' => '影片不存在或已下架'], 404);
}

$res = danmaku_resolve($video, $ep, '', '', true, true);
if (!$res['ok']) {
    json_out([
        'ok'        => true,
        'enabled'   => true,
        'count'     => 0,
        'list'      => [],
        'source'    => $res['source'],
        'message'   => $res['message'] !== '' ? $res['message'] : '暂无弹幕',
        'settings'  => $public,
    ]);
}

json_out([
    'ok'            => true,
    'enabled'       => true,
    'count'         => count($res['items']),
    'list'          => $res['items'],
    'source'        => $res['source'],
    'source_name'   => danmaku_source_name($res['source']),
    'matched_title' => $res['matched_title'],
    'cached'        => (bool)$res['cached'],
    'message'       => count($res['items']) ? '' : '该影片暂未匹配到弹幕',
    'settings'      => $public,
]);
