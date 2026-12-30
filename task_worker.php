<?php
/**
 * 后台采集任务执行器（时间片自续跑）
 * - 后台上报「一键采集全部」后由服务端启动；每个时间片独立运行（约 40 秒），结束后自动发起下一段继续执行，
 *   关闭网站页面 / 退出登录 / 离开后台都不会停止；
 * - 只有全部采集完成，或管理员在采集中心点击「停止」按钮（任务状态置为 stopping）才会停止；
 * - 每个时间片结束前把进度写入 collect_tasks，任何页面重新打开可实时看到进度与日志；
 * - 支持多个采集源同时各自运行一个后台任务。
 *
 * 访问方式：
 *   1) HTTP（内部调度）：/task_worker.php?token=任务密钥&id=任务ID
 *   2) CLI（可选）：php task_worker.php <任务ID>
 */
declare(strict_types=1);

require __DIR__ . '/include/bootstrap.php';

@set_time_limit(0);
@ignore_user_abort(true);

$taskId = 0;
if (PHP_SAPI === 'cli') {
    $taskId = (int)($argv[1] ?? 0);
} else {
    $token = input_str('token');
    $expect = (string)setting('task_token', '');
    if ($expect === '' || $token === '' || !hash_equals($expect, $token)) {
        http_response_code(403);
        exit('forbidden');
    }
    $taskId = input_int('id');
    http_response_code(200);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'ok';
    // 立即结束 HTTP 响应，让调度请求返回；PHP 脚本在后台继续执行当前时间片
    if (function_exists('fastcgi_finish_request')) {
        @fastcgi_finish_request();
    } else {
        @flush();
    }
}
if ($taskId <= 0) {
    exit(0);
}

$pdo = db();
$st = $pdo->prepare('SELECT * FROM collect_tasks WHERE id = ?');
$st->execute([$taskId]);
$task = $st->fetch();
if (!$task) {
    exit(0);
}
if (!in_array((string)$task['status'], ['running', 'stopping'], true)) {
    exit(0);
}

$taskUpdate = function (array $fields) use ($pdo, $taskId): void {
    $sets = [];
    $vals = [];
    foreach ($fields as $k => $v) {
        $sets[] = '`' . $k . '` = ?';
        $vals[] = $v;
    }
    if (!array_key_exists('heartbeat_at', $fields)) {
        $sets[] = '`heartbeat_at` = ?';
        $vals[] = time();
    }
    $vals[] = $taskId;
    $pdo->prepare('UPDATE collect_tasks SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($vals);
};
$addLog = function (string $line, string $cls = '') use ($pdo, $taskId): void {
    $pdo->prepare('INSERT INTO collect_task_logs(task_id, line, cls, created_at) VALUES(?, ?, ?, ?)')
        ->execute([$taskId, mb_substr($line, 0, 560), $cls, time()]);
};
$taskState = function () use ($pdo, $taskId): string {
    $s = $pdo->prepare('SELECT status FROM collect_tasks WHERE id = ?');
    $s->execute([$taskId]);
    return (string)$s->fetchColumn();
};
$stopRequested = function () use ($taskState): bool {
    return in_array($taskState(), ['stopping', 'stopped', 'failed'], true);
};
$finishTask = function (string $status, string $message) use ($taskUpdate, $addLog): void {
    $taskUpdate([
        'status'        => $status,
        'message'       => $message,
        'current_pg'    => 0,
        'current_pages' => 0,
        'finished_at'   => time(),
        'heartbeat_at'  => time(),
    ]);
};

$sliceStart = microtime(true);
$SLICE_BUDGET = 40.0; // 每个时间片最多运行约 40 秒（远小于 PHP-FPM 100 秒超时，保证下一段能接上）

try {
    $taskUpdate(['heartbeat_at' => time()]);

    $source = find_source((int)$task['source_id']);
    if (!$source) {
        $addLog('采集源不存在或已被删除，任务终止', 'err');
        $finishTask('failed', '采集源不存在');
        exit(0);
    }
    if ((int)$source['status'] !== 1) {
        $addLog('采集源「' . $source['name'] . '」已停用，无法执行采集任务', 'err');
        $finishTask('failed', '采集源已停用');
        exit(0);
    }

    all_categories(true);
    $catMap = category_map();
    $st = $pdo->prepare('SELECT remote_type_id, remote_type_name, local_category_id FROM source_categories WHERE source_id = ? ORDER BY CAST(remote_type_id AS UNSIGNED) ASC, id ASC');
    $st->execute([(int)$source['id']]);
    $rows = $st->fetchAll();
    $bound = [];
    $unbound = 0;
    foreach ($rows as $r) {
        $lid = (int)$r['local_category_id'];
        if ($lid > 0 && isset($catMap[$lid])) {
            $bound[] = $r;
        } else {
            $unbound++;
        }
    }
    $totalCats = count($rows);
    $boundN = count($bound);
    $unboundN = $unbound;
    $done = (int)$task['done_cats'];
    $added = (int)$task['added'];
    $updated = (int)$task['updated'];
    $skipped = (int)$task['skipped'];
    $pagesDone = (int)$task['pages_done'];

    if ((int)($task['initialized'] ?? 0) === 0) {
        $taskUpdate([
            'initialized'  => 1,
            'total_cats'   => $totalCats,
            'bound_cats'   => $boundN,
            'unbound_cats' => $unboundN,
            'done_cats'    => 0,
            'current_type_id' => '',
            'current_cat'  => '',
            'current_pg'   => 0,
            'current_pages'=> 0,
            'added'        => 0,
            'updated'      => 0,
            'skipped'      => 0,
            'pages_done'   => 0,
        ]);
        $task['done_cats'] = 0;
        $task['current_type_id'] = '';
        $task['current_pg'] = 0;
        $done = 0;
        $added = $updated = $skipped = $pagesDone = 0;
        $addLog('▶ 一键采集全部：已绑定分类 ' . $boundN . ' 个' . ($unboundN > 0 ? '，未绑定分类 ' . $unboundN . ' 个已跳过（未绑定一律不采集）' : '') . '；每个分类采集全部分页，不限页数与数量', 'head');
        if ($boundN === 0) {
            $addLog('✖ 当前采集源没有已绑定本地分类的远程分类，未绑定分类一律不采集，任务结束', 'err');
            $finishTask('completed', '没有已绑定分类');
            exit(0);
        }
    } else {
        $taskUpdate(['total_cats' => $totalCats, 'bound_cats' => $boundN, 'unbound_cats' => $unboundN]);
    }

    $stopped = false;

    while ($done < $boundN) {
        if ($stopRequested()) {
            $stopped = true;
            break;
        }
        if ((microtime(true) - $sliceStart) > $SLICE_BUDGET) {
            break; // 当前时间片预算用完，保存进度后调度下一段
        }
        $b = $bound[$done];
        $tid = (string)$b['remote_type_id'];
        $tname = (string)$b['remote_type_name'];

        // 进入新的分类（或从上次中断的同一分类继续）
        if ((string)$task['current_type_id'] !== $tid) {
            $taskUpdate(['current_type_id' => $tid, 'current_cat' => $tname, 'current_pg' => 1, 'current_pages' => 0, 'done_cats' => $done]);
            $addLog('▶ 分类：' . $tname . '（全部分页，不限页数）', 'head');
            $task['current_type_id'] = $tid;
            $task['current_cat'] = $tname;
            $task['current_pg'] = 1;
        }
        $pg = max(1, (int)$task['current_pg']);

        while (true) {
            if ($stopRequested()) {
                $stopped = true;
                break 2;
            }
            if ((microtime(true) - $sliceStart) > $SLICE_BUDGET) {
                break 2;
            }
            // 先记录“正在处理 pg 页”：若时间片/进程中途结束，下一段会从同一页继续（重复采同一页是幂等的）
            $taskUpdate(['current_pg' => $pg, 'current_type_id' => $tid, 'current_cat' => $tname, 'heartbeat_at' => time()]);
            $res = collect_run($source, ['ac' => 'videolist', 'pg' => $pg, 't' => $tid], 'category');
            if (empty($res['ok'])) {
                $addLog('✖ 分类「' . $tname . '」第 ' . $pg . ' 页失败：' . (string)($res['msg'] ?? '未知错误'), 'err');
                $done++;
                $taskUpdate(['done_cats' => $done, 'current_type_id' => '', 'current_pg' => 0, 'current_pages' => 0]);
                $task['current_type_id'] = '';
                $task['current_pg'] = 0;
                break;
            }
            $stats = $res['stats'] ?? ['added' => 0, 'updated' => 0, 'skipped' => 0];
            $added += (int)$stats['added'];
            $updated += (int)$stats['updated'];
            $skipped += (int)$stats['skipped'];
            $pagesDone++;
            $page = $res['page'] ?? [];
            $pc = max(1, (int)($page['pagecount'] ?? 1));
            $addLog('第 ' . $pg . '/' . $pc . ' 页 · 新增 ' . (int)$stats['added'] . ' · 更新 ' . (int)$stats['updated'] . ' · 跳过 ' . (int)$stats['skipped'] . '（接口共 ' . (int)($page['total'] ?? 0) . ' 条）', 'ok');
            $msgs = $res['msgs'] ?? [];
            foreach (array_slice($msgs, 0, 3) as $m) {
                $addLog('   · ' . $m, 'sub');
            }
            $rest = (int)($res['msgs_total'] ?? count($msgs)) - min(3, count($msgs));
            if ($rest > 0) {
                $addLog('   · 其余 ' . $rest . ' 条明细已省略', 'sub');
            }

            if ($pg >= $pc) {
                $done++;
                $addLog('✔ 分类「' . $tname . '」采集完成', 'done');
                $taskUpdate([
                    'done_cats'     => $done,
                    'pages_done'    => $pagesDone,
                    'added'         => $added,
                    'updated'       => $updated,
                    'skipped'       => $skipped,
                    'current_type_id' => '',
                    'current_pg'    => 0,
                    'current_pages' => 0,
                    'heartbeat_at'  => time(),
                ]);
                $task['current_type_id'] = '';
                $task['current_pg'] = 0;
                break;
            }
            $pg++;
            $taskUpdate([
                'current_pg'    => $pg,
                'current_pages' => $pc,
                'pages_done'    => $pagesDone,
                'added'         => $added,
                'updated'       => $updated,
                'skipped'       => $skipped,
                'heartbeat_at'  => time(),
            ]);
            $task['current_pg'] = $pg;
        }
    }

    if ($stopped) {
        $addLog('⏹ 已手动停止', 'warn');
        $addLog('— 本次合计：新增 ' . $added . ' · 更新 ' . $updated . ' · 跳过 ' . $skipped . ' —', 'head');
        $addLog('任务已手动停止', 'done');
        $taskUpdate(['pages_done' => $pagesDone, 'added' => $added, 'updated' => $updated, 'skipped' => $skipped, 'done_cats' => $done]);
        $finishTask('stopped', '已手动停止');
        exit(0);
    }

    if ($done >= $boundN) {
        $addLog('— 本次合计：新增 ' . $added . ' · 更新 ' . $updated . ' · 跳过 ' . $skipped . ' —', 'head');
        $addLog('✔ 一键采集全部完成', 'done');
        $taskUpdate(['pages_done' => $pagesDone, 'added' => $added, 'updated' => $updated, 'skipped' => $skipped, 'done_cats' => $done]);
        $finishTask('completed', '采集完成');
        exit(0);
    }

    // 时间片预算用完：保存心跳并调度下一段继续（关闭页面不影响）
    $taskUpdate([
        'pages_done' => $pagesDone,
        'added'      => $added,
        'updated'    => $updated,
        'skipped'    => $skipped,
        'done_cats'  => $done,
        'heartbeat_at' => time(),
    ]);
    if (!task_worker_trigger(task_worker_url((int)$task['id'], (string)$task['base_url']))) {
        $addLog('✖ 后台任务续跑调度失败，任务终止，请重新点击「一键采集全部」', 'err');
        $finishTask('failed', '后台任务续跑调度失败');
    }
    exit(0);
} catch (Throwable $e) {
    try {
        $addLog('任务异常：' . $e->getMessage(), 'err');
        $finishTask('failed', mb_substr($e->getMessage(), 0, 200));
    } catch (Throwable $e2) {
    }
    exit(1);
}
