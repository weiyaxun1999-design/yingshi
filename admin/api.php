<?php
/** 后台 AJAX 接口：采集 / 绑定 / 自动匹配 / 测试 / 实时日志 */
require __DIR__ . '/inc.php';

$action = input_str('action');
$actionLabels = ['category' => '分类采集', 'today' => '今日更新', 'all' => '全量采集', 'cron' => '自动采集', '' => '采集'];

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'logs') {
    $afterId = max(0, input_int('after_id', 0));
    $limit = max(1, min(50, input_int('limit', 20)));
    $pdo = db();
    if ($afterId > 0) {
        $st = $pdo->prepare("SELECT l.*, s.name AS source_name FROM collect_logs l LEFT JOIN sources s ON s.id = l.source_id WHERE l.id > ? ORDER BY l.id DESC LIMIT $limit");
        $st->execute([$afterId]);
        $rows = array_reverse($st->fetchAll());
    } else {
        $rows = $pdo->query("SELECT l.*, s.name AS source_name FROM collect_logs l LEFT JOIN sources s ON s.id = l.source_id ORDER BY l.id DESC LIMIT $limit")->fetchAll();
    }
    $maxId = (int)$pdo->query('SELECT COALESCE(MAX(id), 0) FROM collect_logs')->fetchColumn();
    $items = [];
    foreach ($rows as $log) {
        $items[] = [
            'id'           => (int)$log['id'],
            'time'         => date('m-d H:i:s', (int)$log['created_at']),
            'source_name'  => $log['source_name'] ?: '已删除',
            'action_label' => $actionLabels[$log['action']] ?? $log['action'],
            'page'         => (int)$log['page'],
            'remote_total' => (int)$log['remote_total'],
            'added'        => (int)$log['added'],
            'updated'      => (int)$log['updated'],
            'skipped'      => (int)$log['skipped'],
            'message'      => (string)$log['message'],
        ];
    }
    json_out(['ok' => true, 'items' => $items, 'max_id' => $maxId, 'server_time' => date('H:i:s')]);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'task_status') {
    $sourceId = input_int('source_id');
    $afterId = max(0, input_int('after_id', 0));
    $pdo = db();
    $task = null;
    if ($sourceId > 0) {
        // 优先返回运行中的任务，否则返回该采集源最近一次任务
        $st = $pdo->prepare("SELECT * FROM collect_tasks WHERE source_id = ? ORDER BY (status IN ('running','stopping')) DESC, id DESC LIMIT 1");
        $st->execute([$sourceId]);
        $task = $st->fetch() ?: null;
    }
    $logs = [];
    if ($task) {
        if ($afterId > 0) {
            $st = $pdo->prepare('SELECT id, line, cls FROM collect_task_logs WHERE task_id = ? AND id > ? ORDER BY id ASC LIMIT 400');
            $st->execute([(int)$task['id'], $afterId]);
        } else {
            // 首次加载只取最近 400 条（倒序取再正序返回），避免已完成任务回放上千条历史日志时控制台长时间滚动
            $st = $pdo->prepare('SELECT id, line, cls FROM (SELECT id, line, cls FROM collect_task_logs WHERE task_id = ? ORDER BY id DESC LIMIT 400) t ORDER BY id ASC');
            $st->execute([(int)$task['id']]);
        }
        foreach ($st->fetchAll() as $l) {
            $logs[] = ['id' => (int)$l['id'], 'line' => (string)$l['line'], 'cls' => (string)$l['cls']];
        }
    }
    $running = $pdo->query("SELECT DISTINCT source_id FROM collect_tasks WHERE status IN ('running','stopping')")->fetchAll(PDO::FETCH_COLUMN);
    $outTask = null;
    if ($task) {
        $outTask = [
            'id'           => (int)$task['id'],
            'source_id'    => (int)$task['source_id'],
            'source_name'  => (string)$task['source_name'],
            'status'       => (string)$task['status'],
            'total_cats'   => (int)$task['total_cats'],
            'bound_cats'   => (int)$task['bound_cats'],
            'unbound_cats' => (int)$task['unbound_cats'],
            'done_cats'    => (int)$task['done_cats'],
            'current_cat'  => (string)$task['current_cat'],
            'current_pg'   => (int)$task['current_pg'],
            'current_pages'=> (int)$task['current_pages'],
            'pages_done'   => (int)$task['pages_done'],
            'added'        => (int)$task['added'],
            'updated'      => (int)$task['updated'],
            'skipped'      => (int)$task['skipped'],
            'message'      => (string)$task['message'],
            'started_at'   => (int)$task['created_at'],
            'heartbeat_at' => (int)$task['heartbeat_at'],
            'finished_at'  => (int)$task['finished_at'],
        ];
    }
    json_out([
        'ok'              => true,
        'task'            => $outTask,
        'logs'            => $logs,
        'running_sources' => array_map('intval', $running),
        'server_time'     => date('H:i:s'),
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'user_history') {
    // 用户管理：查看某用户的播放历史（二级弹窗）
    $uid = input_int('user_id');
    $pdo = db();
    $st = $pdo->prepare('SELECT id, username FROM users WHERE id = ?');
    $st->execute([$uid]);
    $user = $st->fetch();
    if (!$user) {
        json_out(['ok' => false, 'msg' => '用户不存在或已被删除']);
    }
    $stTotal = $pdo->prepare('SELECT COUNT(*) FROM user_play_history WHERE user_id = ?');
    $stTotal->execute([$uid]);
    $total = (int)$stTotal->fetchColumn();
    $st = $pdo->prepare('SELECT h.*, v.name AS video_name, v.pic AS video_pic, v.remarks AS video_remarks
        FROM user_play_history h LEFT JOIN videos v ON v.id = h.video_id
        WHERE h.user_id = ? ORDER BY h.updated_at DESC, h.id DESC LIMIT 300');
    $st->execute([$uid]);
    $list = [];
    foreach ($st->fetchAll() as $r) {
        $vid = (int)$r['video_id'];
        $vname = (string)($r['video_name'] ?? '');
        $exists = $vname !== '';
        $list[] = [
            'video_id'     => $vid,
            'video_name'   => $exists ? $vname : '（影片已删除 #' . $vid . '）',
            'video_exists' => $exists,
            'pic'          => $exists ? poster_url((string)$r['video_pic']) : '',
            'remarks'      => $exists ? (string)$r['video_remarks'] : '',
            'ep'           => (int)$r['ep'],
            'ep_name'      => (string)$r['ep_name'],
            'play_from'    => (string)$r['play_from'],
            'updated_at'   => (int)$r['updated_at'],
            'time_text'    => date('Y-m-d H:i', (int)$r['updated_at']),
            'detail_url'   => $exists ? front_url('detail', ['id' => $vid]) : '',
        ];
    }
    json_out([
        'ok'     => true,
        'user'   => ['id' => (int)$user['id'], 'username' => (string)$user['username']],
        'total'  => $total,
        'shown'  => count($list),
        'list'   => $list,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'user_sessions') {
    // 用户管理：查看某用户的在线登录设备（强制下线二级弹窗）
    $uid = input_int('user_id');
    $pdo = db();
    $st = $pdo->prepare('SELECT id, username FROM users WHERE id = ?');
    $st->execute([$uid]);
    $user = $st->fetch();
    if (!$user) {
        json_out(['ok' => false, 'msg' => '用户不存在或已被删除']);
    }
    $st = $pdo->prepare('SELECT id, ip, ua, created_at, expires_at FROM user_sessions WHERE user_id = ? AND expires_at > ? ORDER BY created_at DESC, id DESC');
    $st->execute([$uid, time()]);
    $list = [];
    foreach ($st->fetchAll() as $r) {
        $dev = user_device_info((string)$r['ua']);
        $list[] = [
            'id'            => (int)$r['id'],
            'ip'            => (string)$r['ip'],
            'device_type'   => $dev['type'],
            'device_os'     => $dev['os'],
            'device_browser'=> $dev['browser'],
            'device_label'  => $dev['label'],
            'created_text'  => date('Y-m-d H:i', (int)$r['created_at']),
            'expires_text'  => date('Y-m-d H:i', (int)$r['expires_at']),
        ];
    }
    json_out([
        'ok'    => true,
        'user'  => ['id' => (int)$user['id'], 'username' => (string)$user['username']],
        'count' => count($list),
        'list'  => $list,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'stats_refresh') {
    $key = input_str('key');
    json_out(['ok' => admin_stats_refresh($key)]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'msg' => '只接受 POST 请求'], 405);
}
require_csrf();

try {
    if ($action === 'remote_search') {
        // 采集中心：用当前采集源按关键字搜索远程影片（ac=videolist&wd=...）
        $source = find_source(input_int('source_id'));
        if (!$source) {
            json_out(['ok' => false, 'msg' => '采集源不存在']);
        }
        $wd = clean_text(input_str('wd'), 60);
        if ($wd === '') {
            json_out(['ok' => false, 'msg' => '请输入要搜索的关键字']);
        }
        $pg = max(1, input_int('pg', 1));
        $res = fetch_source_page($source, ['ac' => 'videolist', 'wd' => $wd, 'pg' => $pg]);
        if (!$res['ok']) {
            $msg = $res['msg'];
            // 部分采集源接口不支持关键字搜索（返回纯文本如「暂不支持搜索」），给出明确提示
            if (mb_strpos($msg, 'JSON') !== false) {
                $raw = http_get(build_source_url($source, ['ac' => 'videolist', 'wd' => $wd, 'pg' => $pg]), 15);
                $txt = trim(strip_tags((string)$raw['body']));
                if ($txt !== '' && mb_strlen($txt) <= 80 && strpos($txt, '<') === false) {
                    $msg = '该采集源接口不支持关键字搜索（接口返回：' . $txt . '）';
                }
            }
            json_out(['ok' => false, 'msg' => $msg]);
        }
        $pdo = db();
        $bindStmt = $pdo->prepare('SELECT sc.local_category_id, c.name FROM source_categories sc LEFT JOIN categories c ON c.id = sc.local_category_id WHERE sc.source_id = ? AND sc.remote_type_id = ? LIMIT 1');
        $mapStmt = $pdo->prepare('SELECT video_id FROM video_map WHERE source_id = ? AND remote_id = ? LIMIT 1');
        $items = [];
        foreach ($res['items'] as $it) {
            $rid = trim((string)($it['remote_id'] ?? ''));
            $nm = trim((string)($it['name'] ?? ''));
            if ($rid === '' || $nm === '') {
                continue;
            }
            $tid = (string)($it['type_id'] ?? '');
            $bindStmt->execute([(int)$source['id'], $tid]);
            $b = $bindStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            $localId = (int)($b['local_category_id'] ?? 0);
            $mapStmt->execute([(int)$source['id'], $rid]);
            $vid = (int)$mapStmt->fetchColumn();
            $items[] = [
                'remote_id'      => $rid,
                'name'           => $nm,
                'type_id'        => $tid,
                'type_name'      => (string)($it['type_name'] ?? ''),
                'remarks'        => (string)($it['remarks'] ?? ''),
                'year'           => (string)($it['year'] ?? ''),
                'pic'            => (string)($it['pic'] ?? ''),
                'in_library'     => $vid > 0,
                'video_id'       => $vid,
                'bound'          => $localId > 0,
                'local_category' => $localId > 0 ? (string)($b['name'] ?? '') : '',
                'has_play'       => !empty($it['play']),
            ];
        }
        json_out([
            'ok'        => true,
            'wd'        => $wd,
            'page'      => max(1, (int)($res['page']['page'] ?? $pg)),
            'pagecount' => max(1, (int)($res['page']['pagecount'] ?? 1)),
            'total'     => (int)($res['page']['total'] ?? count($items)),
            'items'     => $items,
        ]);
    }

    if ($action === 'remote_collect') {
        // 采集中心搜索弹窗：手动采集单条远程影片（按 ids 拉详情后入库）
        $source = find_source(input_int('source_id'));
        if (!$source) {
            json_out(['ok' => false, 'msg' => '采集源不存在']);
        }
        if ((int)$source['status'] !== 1) {
            json_out(['ok' => false, 'msg' => '该采集源已停用，请先启用后再采集']);
        }
        $rid = trim(input_str('remote_id'));
        if ($rid === '') {
            json_out(['ok' => false, 'msg' => '缺少远程影片 ID']);
        }
        $res = fetch_source_page($source, ['ac' => 'videolist', 'ids' => $rid]);
        if (!$res['ok']) {
            json_out(['ok' => false, 'msg' => $res['msg']]);
        }
        $target = null;
        foreach ($res['items'] as $it) {
            if (trim((string)($it['remote_id'] ?? '')) === $rid) {
                $target = $it;
                break;
            }
        }
        if (!$target && count($res['items']) === 1) {
            $target = $res['items'][0];
        }
        if (!$target) {
            json_out(['ok' => false, 'msg' => '接口未返回该影片的数据，可能已下架']);
        }
        $imp = import_items($source, [$target]);
        if (empty($imp['ok'])) {
            json_out(['ok' => false, 'msg' => (string)($imp['msg'] ?? '入库失败')]);
        }
        $stats = $imp['stats'];
        $msg = '';
        if ((int)$stats['added'] > 0) {
            $msg = '采集成功，已添加《' . $target['name'] . '》到片库';
        } elseif ((int)$stats['updated'] > 0) {
            $msg = '已更新《' . $target['name'] . '》的影片数据';
        } elseif (!empty($imp['msgs'])) {
            $msg = (string)$imp['msgs'][0];
        } else {
            $msg = '未入库：无可用数据';
        }
        $pdo = db();
        $pdo->prepare('UPDATE sources SET last_collect_at = ? WHERE id = ?')->execute([time(), (int)$source['id']]);
        json_out([
            'ok'      => true,
            'added'   => (int)$stats['added'],
            'updated' => (int)$stats['updated'],
            'skipped' => (int)$stats['skipped'],
            'msg'     => $msg,
        ]);
    }

    if ($action === 'cat_list') {
        // 最新分类树形列表（分类编辑弹窗的「父级分类」下拉每次打开时实时刷新用）
        all_categories(true);
        $flat = [];
        $walkCats = function (array $nodes, int $depth) use (&$walkCats, &$flat) {
            foreach ($nodes as $c) {
                $flat[] = [
                    'id'        => (int)$c['id'],
                    'name'      => (string)$c['name'],
                    'parent_id' => (int)$c['parent_id'],
                    'depth'     => $depth,
                ];
                if (!empty($c['children'])) {
                    $walkCats($c['children'], $depth + 1);
                }
            }
        };
        $walkCats(category_tree(), 0);
        json_out(['ok' => true, 'list' => $flat]);
    }

    if ($action === 'test') {
        $source = find_source(input_int('source_id'));
        if (!$source) {
            json_out(['ok' => false, 'msg' => '采集源不存在']);
        }
        $res = fetch_source_page($source, ['ac' => 'list', 'pg' => 1]);
        if (!$res['ok']) {
            json_out(['ok' => false, 'msg' => $res['msg']]);
        }
        $names = [];
        foreach (array_slice($res['items'], 0, 3) as $it) {
            $names[] = $it['name'];
        }
        json_out([
            'ok'   => true,
            'msg'  => sprintf(
                '连接成功（%s）：共 %d 条数据 / %d 页，返回 %d 个远程分类。示例：%s',
                $res['msg'] === 'xml' ? 'XML' : 'JSON',
                $res['page']['total'], $res['page']['pagecount'], count($res['classes']), implode('、', $names)
            ),
            'page' => $res['page'],
        ]);
    }

    if ($action === 'classes') {
        $sourceId = input_int('source_id');
        $st = db()->prepare('SELECT sc.*, c.name AS local_name FROM source_categories sc LEFT JOIN categories c ON c.id = sc.local_category_id WHERE sc.source_id = ? ORDER BY CAST(sc.remote_type_id AS UNSIGNED) ASC, sc.id ASC');
        $st->execute([$sourceId]);
        $rows = $st->fetchAll();
        foreach ($rows as &$r) {
            $rec = recommend_local_category((string)$r['remote_type_name']);
            $r['recommend'] = $rec;
        }
        unset($r);
        json_out(['ok' => true, 'list' => $rows]);
    }

    if ($action === 'bind') {
        $sourceId = input_int('source_id');
        $remoteId = trim(input_str('remote_type_id'));
        $remoteName = clean_text(input_str('remote_type_name'), 60);
        $localId = input_int('local_category_id');
        $source = find_source($sourceId);
        if (!$source || $remoteId === '') {
            json_out(['ok' => false, 'msg' => '参数错误']);
        }
        if ($localId <= 0) {
            $localId = find_or_create_category($remoteName !== '' ? $remoteName : '未分类', 0);
            $msg = '已新建分类「' . category_name($localId) . '」并绑定';
        } else {
            if (!isset(category_map()[$localId])) {
                json_out(['ok' => false, 'msg' => '本地分类不存在']);
            }
            $msg = '已绑定到「' . category_name($localId) . '」';
        }
        bind_source_category($sourceId, $remoteId, $remoteName, $localId);
        json_out(['ok' => true, 'msg' => $msg, 'local_category_id' => $localId, 'local_name' => category_name($localId)]);
    }

    if ($action === 'set_nav') {
        // 页面布局：顶部导航添加/移除分类（nav=1 显示，0 不显示）
        $id = input_int('id');
        $nav = input_int('nav') ? 1 : 0;
        $st = db()->prepare('SELECT * FROM categories WHERE id = ?');
        $st->execute([$id]);
        $cat = $st->fetch();
        if (!$cat) {
            json_out(['ok' => false, 'msg' => '分类不存在']);
        }
        db()->prepare('UPDATE categories SET is_nav = ? WHERE id = ?')->execute([$nav, $id]);
        all_categories(true);
        json_out([
            'ok'     => true,
            'id'     => $id,
            'is_nav' => $nav,
            'name'   => (string)$cat['name'],
            'sort'   => (int)$cat['sort'],
            'parent_id' => (int)$cat['parent_id'],
            'msg'    => $nav === 1 ? '已添加到顶部导航：' . $cat['name'] : '已从顶部导航移除：' . $cat['name'],
        ]);
    }

    if ($action === 'toggle_nav') {
        // 分类管理：点击顶部导航状态徽章直接切换（顶级分类与子分类均可显示）
        $id = input_int('id');
        $st = db()->prepare('SELECT * FROM categories WHERE id = ?');
        $st->execute([$id]);
        $cat = $st->fetch();
        if (!$cat) {
            json_out(['ok' => false, 'msg' => '分类不存在']);
        }
        $newNav = (int)($cat['is_nav'] ?? 1) === 1 ? 0 : 1;
        db()->prepare('UPDATE categories SET is_nav = ? WHERE id = ?')->execute([$newNav, $id]);
        all_categories(true);
        json_out([
            'ok'      => true,
            'id'      => $id,
            'is_nav'  => $newNav,
            'msg'     => $newNav === 1 ? '已显示在顶部导航' : '已从顶部导航隐藏',
        ]);
    }

    if ($action === 'unbind') {
        $sourceId = input_int('source_id');
        $remoteId = trim(input_str('remote_type_id'));
        $source = find_source($sourceId);
        if (!$source || $remoteId === '') {
            json_out(['ok' => false, 'msg' => '参数错误']);
        }
        $st = db()->prepare('SELECT local_category_id FROM source_categories WHERE source_id = ? AND remote_type_id = ? LIMIT 1');
        $st->execute([$sourceId, $remoteId]);
        $row = $st->fetch();
        if (!$row) {
            json_out(['ok' => false, 'msg' => '该远程分类不存在']);
        }
        $oldLocal = (int)$row['local_category_id'];
        if ($oldLocal <= 0) {
            json_out(['ok' => false, 'msg' => '该远程分类当前未绑定本地分类']);
        }
        $oldName = category_name($oldLocal);
        db()->prepare('UPDATE source_categories SET local_category_id = 0 WHERE source_id = ? AND remote_type_id = ?')
            ->execute([$sourceId, $remoteId]);
        json_out(['ok' => true, 'msg' => '已解绑本地分类「' . $oldName . '」，该分类后续不会再被采集']);
    }

    if ($action === 'automatch') {
        $sourceId = input_int('source_id');
        $source = find_source($sourceId);
        if (!$source) {
            json_out(['ok' => false, 'msg' => '采集源不存在']);
        }
        $cls = fetch_source_classes($source);
        if (!$cls['ok']) {
            json_out(['ok' => false, 'msg' => $cls['msg']]);
        }
        $stat = auto_match_source_categories($sourceId, $cls['classes']);
        json_out(['ok' => true, 'msg' => "自动匹配完成：已匹配 {$stat['matched']} 个分类，{$stat['unmatched']} 个暂无相似分类待手动处理", 'stat' => $stat]);
    }

    if ($action === 'layout_home_save') {
        // 页面布局：首页模块显示/顺序/添加/删除自动保存
        $items = json_decode((string)input_str('items', ''), true);
        $show = json_decode((string)input_str('show', ''), true);
        $items = is_array($items) ? $items : [];
        $show = is_array($show) ? array_map('strval', $show) : [];
        $layout = home_layout_build($items, $show);
        save_settings(['home_layout' => json_encode($layout, JSON_UNESCAPED_UNICODE)]);
        json_out(['ok' => true, 'msg' => '首页布局已保存']);
    }

    if ($action === 'video_search') {
        // 页面布局：搜索影片（选择首页推荐位用）
        $wd = clean_text(input_str('wd'), 60);
        $pdo = db();
        $sql = 'SELECT v.id, v.name, v.year, v.remarks, v.pic, v.recommend, c.name AS cat_name FROM videos v LEFT JOIN categories c ON c.id = v.category_id';
        $params = [];
        if ($wd !== '') {
            $sql .= ' WHERE v.name LIKE ?';
            $params[] = '%' . $wd . '%';
        }
        $sql .= ' ORDER BY v.time_update DESC, v.id DESC LIMIT 30';
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $items = [];
        foreach ($st->fetchAll() as $row) {
            $items[] = [
                'id'        => (int)$row['id'],
                'name'      => (string)$row['name'],
                'year'      => (string)$row['year'],
                'remarks'   => (string)$row['remarks'],
                'pic'       => poster_url((string)$row['pic']),
                'cat_name'  => (string)($row['cat_name'] ?? ''),
                'recommend' => (int)$row['recommend'],
            ];
        }
        json_out(['ok' => true, 'items' => $items, 'wd' => $wd]);
    }

    if ($action === 'layout_slot') {
        // 页面布局：设置 / 清除首页推荐位（1/2/3，每个位置仅保留一部影片）
        $slot = input_int('slot');
        $videoId = input_int('video_id');
        if ($slot < 1 || $slot > 3) {
            json_out(['ok' => false, 'msg' => '推荐位参数错误']);
        }
        $pdo = db();
        if ($videoId <= 0) {
            $pdo->prepare('UPDATE videos SET recommend = 0 WHERE recommend = ?')->execute([$slot]);
            json_out(['ok' => true, 'slot' => $slot, 'video' => null, 'msg' => '已清除首页推荐位 ' . $slot]);
        }
        $st = $pdo->prepare('SELECT v.*, c.name AS cat_name FROM videos v LEFT JOIN categories c ON c.id = v.category_id WHERE v.id = ?');
        $st->execute([$videoId]);
        $v = $st->fetch();
        if (!$v) {
            json_out(['ok' => false, 'msg' => '影片不存在']);
        }
        try {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE videos SET recommend = 0 WHERE recommend = ? AND id <> ?')->execute([$slot, $videoId]);
            $pdo->prepare('UPDATE videos SET recommend = ? WHERE id = ?')->execute([$slot, $videoId]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            json_out(['ok' => false, 'msg' => '保存失败：' . $e->getMessage()]);
        }
        $meta = array_values(array_filter([(string)($v['cat_name'] ?? ''), (string)$v['year'], (string)$v['remarks']]));
        json_out([
            'ok'    => true,
            'slot'  => $slot,
            'video' => [
                'id'       => (int)$v['id'],
                'name'     => (string)$v['name'],
                'pic'      => poster_url((string)$v['pic']),
                'meta'     => implode(' · ', $meta),
                'url'      => front_url('detail', ['id' => (int)$v['id']]),
            ],
            'msg'   => '首页推荐位 ' . $slot . ' 已设为「' . $v['name'] . '」',
        ]);
    }

    if ($action === 'start_collect_all') {
        // 下达后台「一键采集全部」任务：独立进程执行，关闭页面继续；同一采集源同时只允许一个运行中任务
        $source = find_source(input_int('source_id'));
        if (!$source) {
            json_out(['ok' => false, 'msg' => '采集源不存在']);
        }
        if ((int)$source['status'] !== 1) {
            json_out(['ok' => false, 'msg' => '采集源已停用，请先在采集源列表启用']);
        }
        $pdo = db();
        $st = $pdo->prepare("SELECT * FROM collect_tasks WHERE source_id = ? AND status IN ('running','stopping') ORDER BY id DESC LIMIT 1");
        $st->execute([(int)$source['id']]);
        $active = $st->fetch();
        if ($active) {
            json_out([
                'ok'         => true,
                'task_id'    => (int)$active['id'],
                'existing'   => true,
                'status'     => (string)$active['status'],
                'msg'        => $active['status'] === 'stopping' ? '该采集源后台任务正在停止中…' : '该采集源已有后台采集任务在运行，已切换显示该任务进度',
            ]);
        }
        $baseUrl = task_current_base_url();
        $pdo->prepare("INSERT INTO collect_tasks(source_id, source_name, base_url, type, status, initialized, created_at, heartbeat_at) VALUES(?, ?, ?, 'all', 'running', 0, ?, ?)")
            ->execute([(int)$source['id'], (string)$source['name'], $baseUrl, time(), time()]);
        $taskId = (int)$pdo->lastInsertId();
        if (!task_worker_trigger(task_worker_url($taskId, $baseUrl))) {
            $pdo->prepare("UPDATE collect_tasks SET status = 'failed', message = ?, finished_at = ? WHERE id = ?")
                ->execute(['无法启动后台采集任务', time(), $taskId]);
            json_out(['ok' => false, 'msg' => '无法启动后台采集任务，请稍后重试或检查服务器内部访问是否正常']);
        }
        json_out([
            'ok'       => true,
            'task_id'  => $taskId,
            'existing' => false,
            'status'   => 'running',
            'msg'      => '已下达后台「一键采集全部」任务：关闭页面也会继续自动采集，直到采集完成或手动点击停止按钮',
        ]);
    }

    if ($action === 'stop_task') {
        $sourceId = input_int('source_id');
        $taskId = input_int('task_id');
        $pdo = db();
        if ($taskId > 0) {
            $st = $pdo->prepare('SELECT * FROM collect_tasks WHERE id = ? LIMIT 1');
            $st->execute([$taskId]);
        } else {
            $st = $pdo->prepare("SELECT * FROM collect_tasks WHERE source_id = ? AND status IN ('running','stopping') ORDER BY id DESC LIMIT 1");
            $st->execute([$sourceId]);
        }
        $task = $st->fetch();
        if (!$task) {
            json_out(['ok' => false, 'msg' => '没有正在运行的后台采集任务']);
        }
        if (!in_array($task['status'], ['running', 'stopping'], true)) {
            json_out(['ok' => true, 'msg' => '任务已结束', 'status' => (string)$task['status'], 'task_id' => (int)$task['id']]);
        }
        if ($task['status'] === 'running') {
            $pdo->prepare("UPDATE collect_tasks SET status = 'stopping', message = '正在停止…' WHERE id = ?")->execute([(int)$task['id']]);
            $pdo->prepare('INSERT INTO collect_task_logs(task_id, line, cls, created_at) VALUES(?, ?, ?, ?)')
                ->execute([(int)$task['id'], '⏳ 收到停止指令，正在停止…', 'warn', time()]);
        }
        json_out(['ok' => true, 'msg' => '正在停止后台采集任务，请稍候…', 'task_id' => (int)$task['id'], 'status' => 'stopping']);
    }

    if ($action === 'collect') {
        $source = find_source(input_int('source_id'));
        if (!$source) {
            json_out(['ok' => false, 'msg' => '采集源不存在']);
        }
        if ((int)$source['status'] !== 1) {
            json_out(['ok' => false, 'msg' => '采集源已停用，请先在采集源列表启用']);
        }
        $mode = input_str('mode', 'category');
        $pg = max(1, input_int('pg', 1));
        $t = input_str('t');
        $params = ['ac' => 'videolist', 'pg' => $pg];
        $actionLabel = '';
        if ($mode === 'today') {
            $hours = input_int('h', 24);
            $hours = max(1, min(8784, $hours));
            $params['h'] = $hours;
            $actionLabel = 'today';
        } elseif ($mode === 'category' && $t !== '') {
            // 未绑定本地分类的远程分类一律不采集
            $bindSt = db()->prepare('SELECT local_category_id FROM source_categories WHERE source_id = ? AND remote_type_id = ? LIMIT 1');
            $bindSt->execute([(int)$source['id'], $t]);
            $boundLocal = (int)$bindSt->fetchColumn();
            if ($boundLocal <= 0 || !isset(category_map()[$boundLocal])) {
                json_out(['ok' => false, 'msg' => '该远程分类未绑定本地分类，已跳过不采集（请先绑定分类）']);
            }
            $params['t'] = $t;
            $actionLabel = 'category';
        } else {
            $actionLabel = 'all';
        }
        $result = collect_run($source, $params, $actionLabel);
        json_out($result);
    }

    json_out(['ok' => false, 'msg' => '未知操作']);
} catch (Throwable $e) {
    error_log('[admin/api] ' . $e->getMessage());
    json_out(['ok' => false, 'msg' => '服务器错误，请稍后重试'], 500);
}
