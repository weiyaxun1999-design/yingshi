<?php
/**
 * 自动采集入口（供宝塔计划任务「访问URL」定时调用）
 * 订阅链接示例：/cron.php?token=xxxx&source=1&hours=24&pages=2
 * 也支持 source=all 对所有启用的采集源执行
 */
declare(strict_types=1);
require_once __DIR__ . '/include/bootstrap.php';

@set_time_limit(0);
@ignore_user_abort(true);

$token = input_str('token');
$expect = setting('cron_token', '');
if ($expect === '' || $token === '' || !hash_equals($expect, $token)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('token error');
}

$sourceParam = input_str('source', 'all');
$hours = max(1, min(720, input_int('hours', 24)));
$pages = max(1, min(300, input_int('pages', 2)));
$mode = input_str('mode', 'today'); // today | all | cat
$cat = input_str('t', '');
$format = input_str('format', 'html');

$pdo = db();
if ($sourceParam === 'all' || $sourceParam === '0') {
    $sources = $pdo->query('SELECT * FROM sources WHERE status = 1 ORDER BY id ASC')->fetchAll();
} else {
    $one = find_source((int)$sourceParam);
    $sources = $one ? [$one] : [];
}

$lines = [];
$sum = ['added' => 0, 'updated' => 0, 'skipped' => 0, 'pages' => 0];
$started = microtime(true);
$lines[] = '[自动采集] 开始时间 ' . date('Y-m-d H:i:s') . ' · 采集源 ' . count($sources) . ' 个 · 每源最多 ' . $pages . ' 页';

foreach ($sources as $source) {
    if ((int)$source['status'] !== 1) {
        $lines[] = "任务 {$source['name']}：已停用，跳过";
        continue;
    }
    if ($mode === 'cat' && $cat !== '') {
        $bindSt = $pdo->prepare('SELECT local_category_id FROM source_categories WHERE source_id = ? AND remote_type_id = ? LIMIT 1');
        $bindSt->execute([(int)$source['id'], $cat]);
        $boundLocal = (int)$bindSt->fetchColumn();
        if ($boundLocal <= 0 || !isset(category_map()[$boundLocal])) {
            $lines[] = "任务 {$source['name']}：远程分类 {$cat} 未绑定本地分类，已跳过不采集";
            continue;
        }
    }
    $lines[] = "任务 {$source['name']}（{$source['base_url']}）开始执行";
    for ($pg = 1; $pg <= $pages; $pg++) {
        $params = ['ac' => 'videolist', 'pg' => $pg];
        if ($mode === 'today') {
            $params['h'] = $hours;
        } elseif ($mode === 'cat' && $cat !== '') {
            $params['t'] = $cat;
        }
        $res = collect_run($source, $params, 'cron');
        $sum['pages']++;
        if (!$res['ok']) {
            $lines[] = "  第 {$pg} 页失败：{$res['msg']}";
            break;
        }
        $sum['added'] += $res['stats']['added'];
        $sum['updated'] += $res['stats']['updated'];
        $sum['skipped'] += $res['stats']['skipped'];
        $pc = (int)($res['page']['pagecount'] ?? 1);
        $lines[] = sprintf(
            '  第 %d/%d 页：新增 %d · 更新 %d · 跳过 %d（接口共 %d 条）',
            $pg, $pc, $res['stats']['added'], $res['stats']['updated'], $res['stats']['skipped'], (int)($res['page']['total'] ?? 0)
        );
        foreach (array_slice($res['msgs'] ?? [], 0, 3) as $m) {
            $lines[] = '      · ' . $m;
        }
        if ($pg >= $pc) {
            break;
        }
    }
    $lines[] = "任务 {$source['name']} 完成";
}

$lines[] = sprintf(
    '[自动采集] 结束：共处理 %d 页，新增 %d，更新 %d，跳过 %d，耗时 %.1f 秒',
    $sum['pages'], $sum['added'], $sum['updated'], $sum['skipped'], microtime(true) - $started
);

if ($format === 'json') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'sum' => $sum, 'lines' => $lines], JSON_UNESCAPED_UNICODE);
    exit;
}
header('Content-Type: text/html; charset=utf-8');
echo '<!doctype html><html><head><meta charset="utf-8"><title>自动采集任务</title><style>body{font:13px/1.9 ui-monospace,Menlo,Consolas,monospace;background:#0f1115;color:#e4e4e7;padding:24px;}pre{white-space:pre-wrap;word-break:break-all;margin:0;}b{color:#93c5fd}</style></head><body><pre>';
foreach ($lines as $line) {
    echo htmlspecialchars($line, ENT_QUOTES, 'UTF-8'), "\n";
}
echo '</pre></body></html>';
