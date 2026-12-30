<?php
/**
 * 对外提供采集接口（兼容苹果CMS v10 XML / JSON 采集协议）
 * 访问示例：
 *   /api.php/provide/vod/?ac=list
 *   /api.php/provide/vod/?ac=videolist&pg=1
 *   /api.php/provide/vod/at/xml/?ac=list
 */
declare(strict_types=1);
require_once __DIR__ . '/include/bootstrap.php';

if (setting('api_open', '1') !== '1') {
    header('Content-Type: text/plain; charset=utf-8');
    exit('closed');
}

$ac = input_str('ac', 'list');
$at = strtolower(input_str('at', ''));
if ($at === '') {
    // 兼容 /api.php/provide/vod/at/xml/ 这种把 at 写在路径里的写法
    $reqPath = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if (preg_match('~/at/xml/?$~i', $reqPath)) {
        $at = 'xml';
    }
}
$t = input_str('t');
$pg = max(1, input_int('pg', 1));
$h = input_int('h', 0);
$wd = mb_substr(input_str('wd'), 0, 60);
$ids = input_str('ids');
$from = mb_substr(input_str('from'), 0, 30);
$pagesize = input_int('limit', (int)setting('api_pagesize', '20'));
$pagesize = max(1, min(50, $pagesize));
$detail = in_array($ac, ['videolist', 'detail'], true);

$pdo = db();
$where = ['status = 1'];
$args = [];

if ($ids !== '') {
    $idArr = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', $ids))))), 0, 100);
    if ($idArr) {
        $where[] = 'id IN (' . implode(',', array_fill(0, count($idArr), '?')) . ')';
        $args = array_merge($args, $idArr);
    }
}
if ($t !== '') {
    $tid = max(0, (int)$t);
    $catIds = $tid > 0 ? category_with_children_ids($tid) : [];
    if (!$catIds) {
        $catIds = [0];
    }
    $where[] = 'category_id IN (' . implode(',', array_fill(0, count($catIds), '?')) . ')';
    $args = array_merge($args, $catIds);
}
if ($h > 0) {
    $where[] = 'time_update >= ?';
    $args[] = time() - $h * 3600;
}
if ($wd !== '') {
    $sw = video_search_sql($wd);
    $where[] = $sw['sql'];
    $args = array_merge($args, $sw['params']);
}
if ($from !== '') {
    $where[] = 'play_from LIKE ?';
    $args[] = '%' . $from . '%';
}
$whereSql = implode(' AND ', $where);

$st = $pdo->prepare("SELECT COUNT(*) FROM videos WHERE $whereSql");
$st->execute($args);
$total = (int)$st->fetchColumn();
$pagecount = max(1, (int)ceil($total / $pagesize));
if ($pg > $pagecount) {
    $pg = $pagecount;
}
$offset = ($pg - 1) * $pagesize;
$st = $pdo->prepare("SELECT * FROM videos WHERE $whereSql ORDER BY time_update DESC, id DESC LIMIT $pagesize OFFSET $offset");
$st->execute($args);
$rows = $st->fetchAll();

$catMap = category_map();
$list = [];
foreach ($rows as $r) {
    $typeId = (int)$r['category_id'];
    $typeName = $catMap[$typeId]['name'] ?? '';
    $brief = [
        'vod_id'         => (int)$r['id'],
        'vod_name'       => $r['name'],
        'type_id'        => $typeId,
        'type_name'      => $typeName,
        'vod_en'         => $r['en'],
        'vod_time'       => date('Y-m-d H:i:s', (int)$r['time_update']),
        'vod_remarks'    => $r['remarks'],
        'vod_play_from'  => str_replace('$$$', ',', $r['play_from']),
    ];
    if ($detail) {
        $full = [
            'vod_id'         => (int)$r['id'],
            'type_id'        => $typeId,
            'type_id_1'      => (int)($catMap[$typeId]['parent_id'] ?? 0),
            'vod_name'       => $r['name'],
            'vod_sub'        => $r['sub'],
            'vod_en'         => $r['en'],
            'vod_letter'     => $r['letter'],
            'vod_pic'        => $r['pic'],
            'vod_actor'      => $r['actor'],
            'vod_director'   => $r['director'],
            'vod_writer'     => $r['writer'],
            'vod_blurb'      => $r['blurb'],
            'vod_remarks'    => $r['remarks'],
            'vod_total'      => (int)$r['total'],
            'vod_serial'     => $r['serial'],
            'vod_area'       => $r['area'],
            'vod_lang'       => $r['lang'],
            'vod_year'       => $r['year'],
            'vod_version'    => $r['version'],
            'vod_state'      => $r['state'],
            'vod_isend'      => (int)$r['isend'],
            'vod_content'    => $r['content'],
            'vod_play_from'  => $r['play_from'],
            'vod_play_server'=> $r['play_server'],
            'vod_play_note'  => $r['play_note'],
            'vod_play_url'   => $r['play_url'],
            'vod_time'       => date('Y-m-d H:i:s', (int)$r['time_update']),
            'vod_hits'       => (int)$r['hits'],
            'vod_score'      => (float)$r['score'],
            'type_name'      => $typeName,
        ];
        $list[] = $full;
    } else {
        $list[] = $brief;
    }
}

if ($at === 'xml') {
    header('Content-Type: application/xml; charset=utf-8');
    $cdata = static function (string $s): string {
        return '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $s) . ']]>';
    };
    $xml = '<?xml version="1.0" encoding="utf-8"?>';
    $xml .= '<rss version="5.1">';
    $xml .= '<list page="' . $pg . '" pagecount="' . $pagecount . '" pagesize="' . $pagesize . '" recordcount="' . $total . '">';
    foreach ($rows as $i => $r) {
        $item = $list[$i];
        $xml .= '<video>';
        $xml .= '<last>' . date('Y-m-d H:i:s', (int)$r['time_update']) . '</last>';
        $xml .= '<id>' . (int)$r['id'] . '</id>';
        $xml .= '<tid>' . (int)$r['category_id'] . '</tid>';
        $xml .= '<name>' . $cdata($r['name']) . '</name>';
        $xml .= '<type>' . htmlspecialchars((string)($catMap[(int)$r['category_id']]['name'] ?? ''), ENT_XML1) . '</type>';
        if ($detail) {
            $xml .= '<pic>' . htmlspecialchars($r['pic'], ENT_XML1) . '</pic>';
            $xml .= '<lang>' . htmlspecialchars($r['lang'], ENT_XML1) . '</lang>';
            $xml .= '<area>' . htmlspecialchars($r['area'], ENT_XML1) . '</area>';
            $xml .= '<year>' . htmlspecialchars($r['year'], ENT_XML1) . '</year>';
            $xml .= '<state>' . htmlspecialchars($r['serial'], ENT_XML1) . '</state>';
            $xml .= '<note>' . $cdata($r['remarks']) . '</note>';
            $xml .= '<actor>' . $cdata($r['actor']) . '</actor>';
            $xml .= '<director>' . $cdata($r['director']) . '</director>';
            $xml .= '<dl>';
            $groups = split_play_fields((string)$r['play_from'], (string)$r['play_url'], (string)$r['play_server'], (string)$r['play_note']);
            foreach ($groups as $g) {
                $xml .= '<dd flag="' . htmlspecialchars($g['from'], ENT_XML1) . '">' . $cdata($g['url']) . '</dd>';
            }
            $xml .= '</dl>';
            $xml .= '<des>' . $cdata($r['content']) . '</des>';
        } else {
            $xml .= '<dt>' . htmlspecialchars(str_replace('$$$', ',', $r['play_from']), ENT_XML1) . '</dt>';
            $xml .= '<note>' . $cdata($r['remarks']) . '</note>';
        }
        $xml .= '</video>';
    }
    $xml .= '</list>';
    if (!$detail) {
        $xml .= '<class>';
        foreach (all_categories() as $c) {
            $xml .= '<ty id="' . (int)$c['id'] . '">' . htmlspecialchars($c['name'], ENT_XML1) . '</ty>';
        }
        $xml .= '</class>';
    }
    $xml .= '</rss>';
    echo $xml;
    exit;
}

header('Content-Type: application/json; charset=utf-8');
$out = [
    'code'      => 1,
    'msg'       => '数据列表',
    'page'      => $pg,
    'pagecount' => $pagecount,
    'limit'     => (string)$pagesize,
    'total'     => $total,
    'list'      => $list,
];
if (!$detail) {
    $class = [];
    foreach (all_categories() as $c) {
        $class[] = [
            'type_id'   => (int)$c['id'],
            'type_pid'  => (int)$c['parent_id'],
            'type_name' => $c['name'],
        ];
    }
    $out['class'] = $class;
}
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
