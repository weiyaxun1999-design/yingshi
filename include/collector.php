<?php
/**
 * 第三方采集核心：兼容苹果CMS v10 的 JSON / XML 采集接口
 */
declare(strict_types=1);

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
/* ---------------- HTTP ---------------- */

/** 仅允许抓取公网 http/https 地址，阻断内网 / 回环 / 保留地址（防 SSRF） */
function http_url_allowed(string $url): bool
{
    $parts = @parse_url($url);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return false;
    }
    $scheme = strtolower((string)$parts['scheme']);
    if ($scheme !== 'http' && $scheme !== 'https') {
        return false;
    }
    $host = strtolower(trim((string)$parts['host'], '[]'));
    if ($host === '' || $host === 'localhost' || substr($host, -6) === '.local' || substr($host, -10) === '.internal') {
        return false;
    }
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        return (bool)filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }
    return true;
}

function http_get(string $url, int $timeout = 25): array
{
    if (!http_url_allowed($url)) {
        return ['body' => '', 'code' => 0, 'err' => '地址不合法或指向内网，已拒绝访问'];
    }
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36',
        CURLOPT_ENCODING       => '',
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
    ];
    if (defined('CURLOPT_PROTOCOLS')) {
        $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
    }
    if (defined('CURLOPT_REDIR_PROTOCOLS')) {
        $opts[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
    }
    curl_setopt_array($ch, $opts);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === false) {
        $body = '';
    }
    return ['body' => (string)$body, 'code' => $code, 'err' => $err];
}

function build_source_url(array $source, array $query): string
{
    $base = trim((string)$source['base_url']);
    $param = trim((string)($source['param'] ?? ''));
    $qs = http_build_query($query);
    if ($param !== '') {
        $param = ltrim($param, '?&');
        $qs = $qs === '' ? $param : $qs . '&' . $param;
    }
    if ($qs === '') {
        return $base;
    }
    $sep = strpos($base, '?') === false ? '?' : '&';
    return $base . $sep . $qs;
}

/* ---------------- 拉取 + 解析 ---------------- */

/**
 * 拉取一页数据并解析
 * @param array $source sources 表的一行
 * @param array $query  ac/pg/t/h/ids/wd
 */
function fetch_source_page(array $source, array $query): array
{
    $url = build_source_url($source, $query);
    $resp = http_get($url, 25);
    $body = ltrim($resp['body'], "\xEF\xBB\xBF \t\r\n");
    if ($body === '') {
        $msg = $resp['err'] !== '' ? $resp['err'] : ('HTTP ' . $resp['code'] . ' 无响应');
        return ['ok' => false, 'msg' => '接口请求失败：' . $msg, 'url' => $url, 'page' => [], 'items' => [], 'classes' => []];
    }
    if (stripos($body, '<html') !== false && stripos($body, '<rss') === false) {
        return ['ok' => false, 'msg' => '接口返回了网页而不是数据，请检查采集地址是否正确', 'url' => $url, 'page' => [], 'items' => [], 'classes' => []];
    }
    if ($body[0] === '<') {
        $res = parse_xml_response($body, $url);
    } else {
        $res = parse_json_response($body, $url);
    }
    $res['url'] = $url;
    return $res;
}

function parse_xml_response(string $body, string $url): array
{
    $prev = libxml_use_internal_errors(true);
    libxml_clear_errors();
    $dom = new DOMDocument();
    $ok = $dom->loadXML($body, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if (!$ok) {
        return ['ok' => false, 'msg' => 'XML 解析失败（接口数据格式异常）', 'page' => [], 'items' => [], 'classes' => []];
    }
    $listNode = $dom->getElementsByTagName('list')->item(0);
    if (!$listNode) {
        return ['ok' => false, 'msg' => 'XML 中未找到 list 节点', 'page' => [], 'items' => [], 'classes' => []];
    }
    $page = [
        'page'        => (int)$listNode->getAttribute('page'),
        'pagecount'   => (int)$listNode->getAttribute('pagecount'),
        'pagesize'    => (int)$listNode->getAttribute('pagesize'),
        'total'       => (int)$listNode->getAttribute('recordcount'),
    ];
    if ($page['page'] <= 0) {
        $page['page'] = 1;
    }
    if ($page['pagecount'] <= 0) {
        $page['pagecount'] = 1;
    }

    $items = [];
    foreach ($listNode->getElementsByTagName('video') as $video) {
        $item = [
            'remote_id'   => xml_child_text($video, 'id'),
            'type_id'     => xml_child_text($video, 'tid'),
            'type_name'   => xml_child_text($video, 'type'),
            'name'        => xml_child_text($video, 'name'),
            'sub'         => xml_child_text($video, 'subname'),
            'remarks'     => xml_child_text($video, 'note'),
            'pic'         => xml_child_text($video, 'pic'),
            'lang'        => xml_child_text($video, 'lang'),
            'area'        => xml_child_text($video, 'area'),
            'year'        => xml_child_text($video, 'year'),
            'serial'      => xml_child_text($video, 'state'),
            'actor'       => xml_child_text($video, 'actor'),
            'director'    => xml_child_text($video, 'director'),
            'content'     => xml_child_text($video, 'des'),
            'remote_time' => xml_child_text($video, 'last'),
            'play'        => [],
        ];
        $dl = null;
        foreach ($video->childNodes as $child) {
            if ($child instanceof DOMElement && strtolower($child->nodeName) === 'dl') {
                $dl = $child;
                break;
            }
        }
        if ($dl) {
            foreach ($dl->childNodes as $dd) {
                if (!($dd instanceof DOMElement) || strtolower($dd->nodeName) !== 'dd') {
                    continue;
                }
                $flag = trim($dd->getAttribute('flag'));
                $u = trim($dd->textContent);
                if ($flag === '' || $u === '') {
                    continue;
                }
                $item['play'][] = ['from' => $flag, 'url' => $u, 'server' => 'no', 'note' => ''];
            }
        }
        $items[] = $item;
    }

    $classes = parse_xml_classes($dom);

    return ['ok' => true, 'msg' => 'xml', 'page' => $page, 'items' => $items, 'classes' => $classes];
}

function xml_child_text(DOMElement $parent, string $tag): string
{
    foreach ($parent->childNodes as $child) {
        if ($child instanceof DOMElement && strtolower($child->nodeName) === strtolower($tag)) {
            return trim($child->textContent);
        }
    }
    return '';
}

function parse_xml_classes(DOMDocument $dom): array
{
    $classes = [];
    foreach ($dom->getElementsByTagName('class') as $classNode) {
        foreach ($classNode->childNodes as $ty) {
            if ($ty instanceof DOMElement && strtolower($ty->nodeName) === 'ty') {
                $id = trim($ty->getAttribute('id'));
                $name = clean_text($ty->textContent);
                if ($id !== '' && $name !== '') {
                    $classes[] = ['id' => $id, 'name' => $name, 'pid' => ''];
                }
            }
        }
        break;
    }
    return $classes;
}

function parse_json_response(string $body, string $url): array
{
    $json = json_decode($body, true);
    if (!is_array($json)) {
        return ['ok' => false, 'msg' => 'JSON 解析失败（接口返回内容不是有效 JSON）', 'page' => [], 'items' => [], 'classes' => []];
    }
    $list = $json['list'] ?? [];
    if (!is_array($list)) {
        $list = [];
    }
    $page = [
        'page'      => max(1, (int)($json['page'] ?? 1)),
        'pagecount' => max(1, (int)($json['pagecount'] ?? 1)),
        'pagesize'  => (int)($json['limit'] ?? $json['pagesize'] ?? 20),
        'total'     => (int)($json['total'] ?? $json['recordcount'] ?? 0),
    ];

    $items = [];
    foreach ($list as $row) {
        if (!is_array($row)) {
            continue;
        }
        $item = [
            'remote_id'   => (string)($row['vod_id'] ?? ''),
            'type_id'     => (string)($row['type_id'] ?? ''),
            'type_name'   => (string)($row['type_name'] ?? ''),
            'name'        => (string)($row['vod_name'] ?? ''),
            'sub'         => (string)($row['vod_sub'] ?? ''),
            'remarks'     => (string)($row['vod_remarks'] ?? ''),
            'pic'         => (string)($row['vod_pic'] ?? ''),
            'lang'        => (string)($row['vod_lang'] ?? ''),
            'area'        => (string)($row['vod_area'] ?? ''),
            'year'        => (string)($row['vod_year'] ?? ''),
            'serial'      => (string)($row['vod_serial'] ?? ''),
            'actor'       => (string)($row['vod_actor'] ?? ''),
            'director'    => (string)($row['vod_director'] ?? ''),
            'content'     => (string)($row['vod_content'] ?? ''),
            'remote_time' => (string)($row['vod_time'] ?? ''),
            'play'        => [],
        ];
        if (!empty($row['vod_play_from']) && !empty($row['vod_play_url'])) {
            $groups = split_play_fields(
                (string)$row['vod_play_from'],
                (string)$row['vod_play_url'],
                (string)($row['vod_play_server'] ?? ''),
                (string)($row['vod_play_note'] ?? '')
            );
            foreach ($groups as $g) {
                $item['play'][] = ['from' => $g['from'], 'url' => $g['url'], 'server' => $g['server'] ?: 'no', 'note' => $g['note']];
            }
        } elseif (!empty($row['dl']) && is_array($row['dl'])) {
            foreach ($row['dl'] as $flag => $u) {
                $item['play'][] = ['from' => (string)$flag, 'url' => (string)$u, 'server' => 'no', 'note' => ''];
            }
        }
        $items[] = $item;
    }

    $classes = [];
    if (!empty($json['class']) && is_array($json['class'])) {
        foreach ($json['class'] as $c) {
            if (!is_array($c)) {
                continue;
            }
            $id = trim((string)($c['type_id'] ?? ''));
            $name = clean_text((string)($c['type_name'] ?? ''));
            if ($id === '' || $name === '') {
                continue;
            }
            $classes[] = ['id' => $id, 'name' => $name, 'pid' => trim((string)($c['type_pid'] ?? ''))];
        }
    }

    return ['ok' => true, 'msg' => 'json', 'page' => $page, 'items' => $items, 'classes' => $classes];
}

/* ---------------- 分类同步 / 自动建分类 ---------------- */

function guess_json_base(string $base): ?string
{
    $base = trim($base);
    if (preg_match('~/at/xml/?$~i', $base)) {
        return preg_replace('~/at/xml/?$~i', '/', $base);
    }
    if (preg_match('~/at/xml(?=\?|$)~i', $base)) {
        return preg_replace('~/at/xml(?=\?|$)~i', '/', $base);
    }
    return null;
}

/**
 * 获取采集源的远程分类列表（优先从 JSON 接口拿带层级的分类）
 * @return array{ok:bool,msg:string,classes:array<int,array{id:string,name:string,pid:string}>,via:string}
 */
function fetch_source_classes(array $source): array
{
    $base = trim((string)$source['base_url']);
    if ($base === '') {
        return ['ok' => false, 'msg' => '采集地址为空', 'classes' => [], 'via' => ''];
    }
    $jsonBase = guess_json_base($base);

    // 1) 尝试 JSON 接口（含 type_pid 层级）
    $tryJson = $jsonBase ?? (stripos($base, 'xml') === false ? $base : null);
    if ($tryJson !== null) {
        $tmp = $source;
        $tmp['base_url'] = $tryJson;
        $res = fetch_source_page($tmp, ['ac' => 'list', 'pg' => 1]);
        if ($res['ok'] && !empty($res['classes'])) {
            return ['ok' => true, 'msg' => 'ok', 'classes' => $res['classes'], 'via' => 'json'];
        }
    }

    // 2) 用原始地址（可能是 XML）获取分类
    $res = fetch_source_page($source, ['ac' => 'list', 'pg' => 1]);
    if ($res['ok'] && !empty($res['classes'])) {
        return ['ok' => true, 'msg' => 'ok', 'classes' => $res['classes'], 'via' => 'xml'];
    }
    $msg = $res['ok'] ? '接口未返回分类数据' : $res['msg'];
    return ['ok' => false, 'msg' => $msg, 'classes' => [], 'via' => ''];
}

function find_or_create_category(string $name, int $parentId = 0): int
{
    $name = clean_text($name, 60);
    if ($name === '') {
        return 0;
    }
    $pdo = db();
    $st = $pdo->prepare('SELECT id FROM categories WHERE name = ? ORDER BY id ASC LIMIT 1');
    $st->execute([$name]);
    $id = (int)$st->fetchColumn();
    if ($id > 0) {
        return $id;
    }
    $sort = (int)$pdo->query('SELECT COALESCE(MAX(sort), 0) FROM categories')->fetchColumn() + 1;
    $isNav = $parentId === 0 ? 1 : 0;
    $st = $pdo->prepare('INSERT INTO categories(name, parent_id, is_nav, sort, created_at) VALUES(?, ?, ?, ?, ?)');
    $st->execute([$name, $parentId, $isNav, $sort, time()]);
    $id = (int)$pdo->lastInsertId();
    category_append_to_restricted_groups($id);
    all_categories(true);
    return $id;
}

/** 分类名标准化：去空白与装饰符号、去常见后缀 */
function category_name_normalize(string $name): string
{
    $n = clean_text($name, 60);
    $n = str_replace([' ', '　', '·', '-', '_', '|', '/', '（', '）', '(', ')'], '', $n);
    $n = preg_replace('/(频道|栏目|专区)$/u', '', $n);
    return (string)$n;
}

/** 分类别名归一：把常见不同叫法归到同一语义 */
function category_canonical(string $name): string
{
    static $map = null;
    if ($map === null) {
        $map = [
            '电影片' => '电影', '电影大全' => '电影', '电影区' => '电影', '4K电影' => '电影', 'Netflix电影' => '电影',
            '连续剧' => '电视剧', '剧集' => '电视剧', '电视剧大全' => '电视剧',
            '综艺片' => '综艺', '综艺节目' => '综艺',
            '动漫片' => '动漫', '动画片' => '动漫', '番剧' => '动漫',
            '大陆剧' => '国产剧', '内地剧' => '国产剧', '国产电视剧' => '国产剧',
            '日剧' => '日本剧', '韩剧' => '韩国剧', '港剧' => '香港剧', '台剧' => '台湾剧', '泰剧' => '泰国剧',
            '美剧' => '欧美剧', '欧美电视剧' => '欧美剧',
            '记录片' => '纪录片', '纪录剧' => '纪录片',
            '短剧' => '短剧', '爽文短剧' => '短剧', '微短剧' => '短剧', '短剧大全' => '短剧',
            'ai漫剧' => 'AI漫剧', '漫剧' => 'AI漫剧',
            '解说' => '电影解说', '影视解说' => '电影解说',
            '大陆综艺' => '大陆综艺', '内地综艺' => '大陆综艺', '国产综艺' => '大陆综艺',
            '国产动漫' => '国产动漫', '国漫' => '国产动漫',
            '日韩动漫' => '日韩动漫', '日漫' => '日韩动漫',
            '欧美动漫' => '欧美动漫', '海外动漫' => '海外动漫', '港台动漫' => '港台动漫',
            '体育' => '体育', '体育赛事' => '体育', '足球' => '足球', '篮球' => '篮球', 'NBA' => '篮球', '网球' => '网球', '斯诺克' => '斯诺克',
            '演员' => '演员', '明星' => '演员', '资讯' => '资讯', '新闻' => '资讯', '头条' => '资讯',
        ];
    }
    $n = category_name_normalize($name);
    $lower = mb_strtolower($n);
    foreach ($map as $k => $v) {
        if (mb_strtolower($k) === $lower) {
            return $v;
        }
    }
    return $n;
}

/**
 * 为远程分类推荐一个最相似的本地分类
 * @return array{id:int,name:string,score:int}|null
 */
function recommend_local_category(string $remoteName): ?array
{
    static $cands = null;
    static $memo = [];
    if (array_key_exists($remoteName, $memo)) {
        return $memo[$remoteName];
    }
    $target = category_name_normalize($remoteName);
    if ($target === '') {
        $memo[$remoteName] = null;
        return null;
    }
    if ($cands === null) {
        $cands = [];
        foreach (all_categories() as $c) {
            $cand = category_name_normalize((string)$c['name']);
            if ($cand === '') {
                continue;
            }
            $canon = category_canonical($cand);
            $chars = $canon === '' ? [] : preg_split('//u', $canon, -1, PREG_SPLIT_NO_EMPTY);
            $cands[] = [
                'id'    => (int)$c['id'],
                'name'  => (string)$c['name'],
                'norm'  => $cand,
                'canon' => $canon,
                'chars' => $chars ?: [],
                'len'   => mb_strlen($cand),
                'clen'  => mb_strlen($canon),
            ];
        }
    }
    $targetCanon = category_canonical($target);
    $targetLen = mb_strlen($target);
    $targetCanonLen = mb_strlen($targetCanon);
    $best = null;
    $bestScore = 0;
    foreach ($cands as $c) {
        $score = 0;
        if ($c['norm'] === $target) {
            $score = 100;
        } elseif ($c['canon'] !== '' && $c['canon'] === $targetCanon) {
            $score = 94;
        } else {
            $short = $targetLen <= $c['len'] ? $target : $c['norm'];
            $long = $targetLen <= $c['len'] ? $c['norm'] : $target;
            if (mb_strlen($short) >= 2 && mb_strpos($long, $short) !== false) {
                $score = 84;
            } elseif ($targetCanonLen > 0 && $c['clen'] > 0) {
                $common = 0;
                foreach ($c['chars'] as $ch) {
                    if (mb_strpos($targetCanon, $ch, 0, 'UTF-8') !== false) {
                        $common++;
                    }
                }
                $ratio = (2 * $common) / ($targetCanonLen + $c['clen']);
                $score = $ratio >= 0.6 ? (int)round($ratio * 90) : 0;
            }
        }
        if ($score > $bestScore) {
            $bestScore = $score;
            $best = ['id' => $c['id'], 'name' => $c['name'], 'score' => $bestScore];
            if ($bestScore === 100) {
                break;
            }
        }
    }
    if (!$best || $bestScore < 60) {
        $best = null;
    }
    $memo[$remoteName] = $best;
    return $best;
}

/** 写入/更新一条远程分类与本地分类的绑定 */
function bind_source_category(int $sourceId, string $remoteId, string $remoteName, int $localId, string $remoteParentId = ''): void
{
    db()->prepare("INSERT INTO source_categories(source_id, remote_type_id, remote_type_name, remote_parent_id, local_category_id)
                   VALUES(?, ?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE remote_type_name = VALUES(remote_type_name), local_category_id = VALUES(local_category_id)")
        ->execute([$sourceId, $remoteId, $remoteName, $remoteParentId, $localId]);
}

/**
 * 新增/同步采集源时：不自动新建分类，而是自动匹配已有本地分类
 * 规则：同名（100）/ 别名同义（94）/ 包含关系（84）自动绑定；其余留空待手动绑定
 * @return array{matched:int,unmatched:int,total:int,created:int}
 */
function auto_match_source_categories(int $sourceId, array $classes): array
{
    $pdo = db();
    $matched = 0;
    $unmatched = 0;
    $total = 0;
    foreach ($classes as $c) {
        $rid = trim((string)($c['id'] ?? ''));
        $rname = clean_text((string)($c['name'] ?? ''), 80);
        if ($rid === '' || $rname === '') {
            continue;
        }
        $total++;
        $rpid = trim((string)($c['pid'] ?? ''));
        // 已手动绑定且有效 → 保持不动
        $st = $pdo->prepare('SELECT local_category_id FROM source_categories WHERE source_id = ? AND remote_type_id = ?');
        $st->execute([$sourceId, $rid]);
        $cur = (int)$st->fetchColumn();
        if ($cur > 0 && isset(category_map()[$cur])) {
            $matched++;
            continue;
        }
        $rec = recommend_local_category($rname);
        if ($rec && $rec['score'] >= 80) {
            bind_source_category($sourceId, $rid, $rname, (int)$rec['id'], $rpid);
            $matched++;
        } else {
            bind_source_category($sourceId, $rid, $rname, 0, $rpid);
            $unmatched++;
        }
    }
    all_categories(true);
    return ['matched' => $matched, 'unmatched' => $unmatched, 'total' => $total, 'created' => 0];
}

/**
 * 首次添加采集源时：根据远程分类自动新建本地分类并完成绑定（保留兼容）
 * @return array{created:int,bound:int,total:int}
 */
function auto_create_categories(int $sourceId, array $classes, bool $bindOnlyMissing = false): array
{
    $pdo = db();
    $before = (int)$pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();

    $byId = [];
    foreach ($classes as $c) {
        $cid = trim((string)($c['id'] ?? ''));
        if ($cid === '') {
            continue;
        }
        $byId[$cid] = ['id' => $cid, 'name' => clean_text((string)($c['name'] ?? ''), 60), 'pid' => trim((string)($c['pid'] ?? ''))];
    }

    $done = [];      // remote id => local id
    $pending = array_values($byId);
    $guard = 0;
    $insertedBindings = 0;

    while ($pending && $guard++ < 12) {
        $next = [];
        foreach ($pending as $c) {
            $pid = $c['pid'];
            if ($pid !== '' && $pid !== '0' && isset($byId[$pid]) && !isset($done[$pid])) {
                $next[] = $c;
                continue;
            }
            $parentLocal = 0;
            if ($pid !== '' && $pid !== '0' && isset($done[$pid])) {
                $parentLocal = $done[$pid];
            }
            $localId = find_or_create_category($c['name'], $parentLocal);
            if ($localId <= 0) {
                continue;
            }
            $done[$c['id']] = $localId;

            $st = $pdo->prepare('SELECT id, local_category_id FROM source_categories WHERE source_id = ? AND remote_type_id = ?');
            $st->execute([$sourceId, $c['id']]);
            $row = $st->fetch();
            if ($row) {
                if ((int)$row['local_category_id'] === 0 && !$bindOnlyMissing) {
                    $pdo->prepare('UPDATE source_categories SET local_category_id = ?, remote_type_name = ?, remote_parent_id = ? WHERE id = ?')
                        ->execute([$localId, $c['name'], $pid, (int)$row['id']]);
                    $insertedBindings++;
                } elseif ((int)$row['local_category_id'] === 0) {
                    $insertedBindings++;
                }
            } else {
                $pdo->prepare('INSERT IGNORE INTO source_categories(source_id, remote_type_id, remote_type_name, remote_parent_id, local_category_id) VALUES(?, ?, ?, ?, ?)')
                    ->execute([$sourceId, $c['id'], $c['name'], $pid, $localId]);
                $insertedBindings++;
            }
        }
        if (count($next) === count($pending)) {
            // 父级对不上（脏数据），全部按顶级分类处理
            foreach ($pending as $c) {
                $localId = find_or_create_category($c['name'], 0);
                if ($localId <= 0) {
                    continue;
                }
                $done[$c['id']] = $localId;
                $st = $pdo->prepare('SELECT id FROM source_categories WHERE source_id = ? AND remote_type_id = ?');
                $st->execute([$sourceId, $c['id']]);
                if ($st->fetchColumn()) {
                    $pdo->prepare('UPDATE source_categories SET local_category_id = ?, remote_type_name = ? WHERE source_id = ? AND remote_type_id = ?')
                        ->execute([$localId, $c['name'], $sourceId, $c['id']]);
                } else {
                    $pdo->prepare('INSERT IGNORE INTO source_categories(source_id, remote_type_id, remote_type_name, remote_parent_id, local_category_id) VALUES(?, ?, ?, ?, ?)')
                        ->execute([$sourceId, $c['id'], $c['name'], '', $localId]);
                }
                $insertedBindings++;
            }
            break;
        }
        $pending = $next;
    }

    $after = (int)$pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
    all_categories(true);
    return ['created' => max(0, $after - $before), 'bound' => $insertedBindings, 'total' => count($done)];
}

/** 取远程分类已绑定的本地分类 ID；未绑定返回 0（不再自动新建） */
function ensure_remote_category(array $source, string $remoteTypeId, string $typeName): int
{
    $remoteTypeId = trim($remoteTypeId);
    if ($remoteTypeId === '') {
        return 0;
    }
    $st = db()->prepare('SELECT local_category_id FROM source_categories WHERE source_id = ? AND remote_type_id = ?');
    $st->execute([(int)$source['id'], $remoteTypeId]);
    $localId = (int)$st->fetchColumn();
    if ($localId > 0 && isset(category_map()[$localId])) {
        return $localId;
    }
    return 0;
}

/* ---------------- 网页播放地址解析（如 豪华云 play/xxx 页面里的 m3u8 直链） ---------------- */

/** 从网页播放页 HTML 中提取直链媒体地址（m3u8 / mp4 / flv / mkv） */
function extract_media_url_from_page(string $html): string
{
    if ($html === '') {
        return '';
    }
    if (preg_match('#https?://[^\s"\'<>\\\\]+?\.(?:m3u8|mp4|flv|mkv)(?:\?[^\s"\'<>\\\\]*)?#i', $html, $m)) {
        $u = html_entity_decode($m[0], ENT_QUOTES | ENT_HTML5);
        $u = str_replace('\\/', '/', $u);
        return trim($u);
    }
    return '';
}

/** 并发抓取若干个页面 HTML，返回 [url => html] */
function fetch_pages_concurrent(array $urls, string $ua = ''): array
{
    $out = [];
    foreach ($urls as $u) {
        $out[$u] = '';
    }
    if (!$urls) {
        return $out;
    }
    if (!function_exists('curl_multi_init')) {
        foreach ($urls as $u) {
            $r = http_get($u, 8);
            $out[$u] = (string)$r['body'];
        }
        return $out;
    }
    $ua = $ua !== '' ? $ua : 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36';
    $mh = curl_multi_init();
    $handles = [];
    foreach ($urls as $u) {
        if (!http_url_allowed((string)$u)) {
            continue;
        }
        $ch = curl_init($u);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_USERAGENT      => $ua,
            CURLOPT_ENCODING       => '',
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
        ];
        if (defined('CURLOPT_PROTOCOLS')) {
            $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }
        if (defined('CURLOPT_REDIR_PROTOCOLS')) {
            $opts[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }
        curl_setopt_array($ch, $opts);
        curl_multi_add_handle($mh, $ch);
        $handles[$u] = $ch;
    }
    do {
        $status = curl_multi_exec($mh, $active);
        if ($active) {
            curl_multi_select($mh, 0.3);
        }
    } while ($active && $status === CURLM_OK);
    foreach ($handles as $u => $ch) {
        $out[$u] = (string)curl_multi_getcontent($ch);
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
    curl_multi_close($mh);
    return $out;
}

/**
 * 批量把“网页播放地址”（如 https://play.hhuus.com/play/xxxx）解析成页面里真实的 m3u8/mp4 直链
 * 同一域名只要探测出一个地址呈现「页面地址 + 固定后缀」的规律（如 +/index.m3u8），同域名其余地址直接换算，不再重复请求
 * @param string[] $urls
 * @return array<string,string> 原地址 => 直链（解析失败为空串）
 */
function resolve_media_urls(array $urls): array
{
    $out = [];
    $queue = [];
    foreach ($urls as $u) {
        $u = trim((string)$u);
        if ($u === '' || isset($out[$u])) {
            continue;
        }
        $out[$u] = '';
        if (preg_match('#^https?://#i', $u)) {
            $queue[$u] = strtolower((string)parse_url($u, PHP_URL_HOST));
        }
    }
    $rules = [];
    $guard = 0;
    while ($queue && $guard++ < 200) {
        foreach ($queue as $u => $host) {
            if ($host !== '' && isset($rules[$host])) {
                $out[$u] = $u . $rules[$host];
                unset($queue[$u]);
            }
        }
        if (!$queue) {
            break;
        }
        // 每个未探测域名先取 1 个地址并发探测（最多 8 个）
        $batch = [];
        $seenHosts = [];
        foreach ($queue as $u => $host) {
            $key = $host !== '' ? $host : $u;
            if (isset($seenHosts[$key])) {
                continue;
            }
            $seenHosts[$key] = true;
            $batch[$u] = $host;
            if (count($batch) >= 8) {
                break;
            }
        }
        $pages = fetch_pages_concurrent(array_keys($batch));
        foreach ($batch as $u => $host) {
            unset($queue[$u]);
            $media = extract_media_url_from_page((string)($pages[$u] ?? ''));
            if ($media !== '' && $host !== '' && strpos($media, $u . '/') === 0) {
                // 学到「页面地址 + 固定后缀」规律（如豪华云 +/index.m3u8）：本地址可用，同域名其余地址直接换算
                $out[$u] = $media;
                $rules[$host] = substr($media, strlen($u));
            } else {
                // 解析不出直链，或直链没有固定规律（如巨量的 jlplayer 每集地址不同且已有 jlm3u8 直连线路）：
                // 该域名其余地址不再逐个探测，整条跳过，避免每集都请求一次拖慢采集
                foreach ($queue as $qu => $qh) {
                    if ($qh === $host) {
                        unset($queue[$qu]);
                    }
                }
            }
        }
    }
    return $out;
}

/* ---------------- 入库（新增 / 合并更新） ---------------- */

/**
 * @return array{ok:bool,stats:array{added:int,updated:int,skipped:int},msgs:string[],msg?:string}
 */
function import_items(array $source, array $items): array
{
    $pdo = db();
    $stats = ['added' => 0, 'updated' => 0, 'skipped' => 0];
    $msgs = [];
    $filterWords = array_values(array_filter(array_map('trim', preg_split('/[,，\n]+/u', (string)($source['filter_words'] ?? '')))));
    $opt = (int)($source['opt'] ?? 0);
    $sourceId = (int)$source['id'];

    // 预解析：把“网页播放地址”（如豪华云 https://play.hhuus.com/play/xxxx）解析成页面里真实的 m3u8/mp4 直链
    $pageUrls = [];
    foreach ($items as $it) {
        foreach (($it['play'] ?? []) as $p) {
            $raw = trim((string)($p['url'] ?? ''));
            if ($raw === '') {
                continue;
            }
            $norm = rtrim(str_replace('||', '//', $raw), '#');
            if (preg_match('/\.(m3u8|mp4|flv|mkv)(\?|#|$)/i', $norm)) {
                continue;
            }
            foreach (parse_episodes($norm) as $ep) {
                $eu = trim((string)$ep['url']);
                if ($eu !== '' && preg_match('#^https?://#i', $eu) && !preg_match('/\.(m3u8|mp4|flv|mkv)(\?|#|$)/i', $eu)) {
                    $pageUrls[$eu] = true;
                }
            }
        }
    }
    $resolvedMedia = $pageUrls ? resolve_media_urls(array_keys($pageUrls)) : [];

    $pdo->beginTransaction();
    try {
        foreach ($items as $item) {
            $name = clean_text($item['name'] ?? '', 120);
            if ($name === '') {
                $stats['skipped']++;
                continue;
            }
            $hitWord = '';
            foreach ($filterWords as $w) {
                if ($w !== '' && mb_stripos($name, $w) !== false) {
                    $hitWord = $w;
                    break;
                }
            }
            if ($hitWord !== '') {
                $stats['skipped']++;
                $msgs[] = "跳过《{$name}》：命中过滤词「{$hitWord}」";
                continue;
            }

            $remoteId = trim((string)($item['remote_id'] ?? ''));
            $typeName = (string)($item['type_name'] ?? '');
            $catId = ensure_remote_category($source, (string)($item['type_id'] ?? ''), $typeName);
            if ($catId <= 0) {
                $stats['skipped']++;
                $msgs[] = "跳过《{$name}》：分类未绑定（远程分类：{$typeName}）";
                continue;
            }

            // 播放源处理
            $incoming = [];
            foreach (($item['play'] ?? []) as $p) {
                $from = preg_replace('/[^A-Za-z0-9_\-]/', '', (string)($p['from'] ?? ''));
                $u = trim((string)($p['url'] ?? ''));
                if ($from === '' || $u === '') {
                    continue;
                }
                $u = str_replace('||', '//', $u);
                $u = rtrim($u, '#');
                if ($u === '') {
                    continue;
                }
                // 只保留可直接播放的媒体地址（m3u8/mp4/flv/mkv）；网页播放地址（如豪华云 play/xxx）优先用预解析出的直链重建分集串，解析不到才过滤
                if (!preg_match('/\.(m3u8|mp4|flv|mkv)(\?|#|$)/i', $u)) {
                    $rebuilt = [];
                    foreach (parse_episodes($u) as $ep) {
                        $eu = trim((string)$ep['url']);
                        $mu = '';
                        if ($eu !== '' && preg_match('/\.(m3u8|mp4|flv|mkv)(\?|#|$)/i', $eu)) {
                            $mu = $eu;
                        } elseif ($eu !== '' && !empty($resolvedMedia[$eu])) {
                            $mu = (string)$resolvedMedia[$eu];
                        }
                        if ($mu !== '' && preg_match('/\.(m3u8|mp4|flv|mkv)(\?|$)/i', $mu)) {
                            $rebuilt[] = $ep['name'] . '$' . $mu;
                        }
                    }
                    if (!$rebuilt) {
                        continue;
                    }
                    $u = implode('#', $rebuilt);
                }
                ensure_play_source($from);
                $incoming[] = [
                    'from'   => $from,
                    'url'    => $u,
                    'server' => trim((string)($p['server'] ?? 'no')) ?: 'no',
                    'note'   => trim((string)($p['note'] ?? '')),
                ];
            }

            $now = time();
            $pic = trim((string)($item['pic'] ?? ''));
            $pic = preg_match('#^(https?:)?//#i', $pic) ? $pic : '';
            $content = clean_multi($item['content'] ?? '');
            $remarks = clean_text($item['remarks'] ?? '', 60);
            $serial = clean_text($item['serial'] ?? '', 20);
            $isend = (mb_strpos($remarks, '完结') !== false || mb_strpos($remarks, '全') !== false || $serial === '') ? 1 : 0;

            // 查找已有视频：先按 source_id+remote_id 映射，再按 名称+分类
            $existing = null;
            if ($remoteId !== '') {
                $st = $pdo->prepare('SELECT video_id FROM video_map WHERE source_id = ? AND remote_id = ?');
                $st->execute([$sourceId, $remoteId]);
                $vid = (int)$st->fetchColumn();
                if ($vid > 0) {
                    $existing = find_video($vid);
                }
            }
            if (!$existing) {
                $st = $pdo->prepare('SELECT * FROM videos WHERE name = ? AND category_id = ? ORDER BY id ASC LIMIT 1');
                $st->execute([$name, $catId]);
                $existing = $st->fetch() ?: null;
            }

            if (!$existing) {
                if ($opt === 2) { // 仅更新
                    $stats['skipped']++;
                    $msgs[] = "跳过《{$name}》：当前规则为仅更新";
                    continue;
                }
                if (!$incoming) {
                    $stats['skipped']++;
                    $msgs[] = "跳过《{$name}》：没有可用播放地址";
                    continue;
                }
                $joined = join_play_fields($incoming);
                $score = round(mt_rand(72, 98) / 10, 1);
                $scoreNum = mt_rand(30, 800);
                $data = [
                    'category_id' => $catId,
                    'name'        => $name,
                    'sub'         => clean_text($item['sub'] ?? '', 120),
                    'en'          => '',
                    'letter'      => first_letter($name),
                    'pic'         => $pic,
                    'actor'       => clean_text($item['actor'] ?? '', 200),
                    'director'    => clean_text($item['director'] ?? '', 120),
                    'remarks'     => $remarks,
                    'serial'      => $serial,
                    'area'        => clean_text($item['area'] ?? '', 20),
                    'lang'        => clean_text($item['lang'] ?? '', 20),
                    'year'        => clean_text($item['year'] ?? '', 10),
                    'isend'       => $isend,
                    'content'     => $content,
                    'blurb'       => $content !== '' ? mb_substr(str_replace("\n", ' ', $content), 0, 100) : '',
                    'play_from'   => $joined['from'],
                    'play_url'    => $joined['url'],
                    'play_server' => $joined['server'],
                    'play_note'   => $joined['note'],
                    'hits'        => mt_rand(60, 1800),
                    'hits_day'    => mt_rand(10, 260),
                    'hits_week'   => mt_rand(60, 900),
                    'hits_month'  => mt_rand(150, 2600),
                    'score'       => $score,
                    'score_num'   => $scoreNum,
                    'score_all'   => (int)round($score * $scoreNum),
                    'status'      => 1,
                    'is_lock'     => 0,
                    'time_add'    => $now,
                    'time_update' => $now,
                    'source_id'   => $sourceId,
                    'remote_id'   => $remoteId,
                    'remote_time' => clean_text($item['remote_time'] ?? '', 30),
                ];
                $cols = array_keys($data);
                $sql = 'INSERT INTO videos(' . implode(',', $cols) . ') VALUES(' . implode(',', array_fill(0, count($cols), '?')) . ')';
                $pdo->prepare($sql)->execute(array_values($data));
                $newId = (int)$pdo->lastInsertId();
                if ($remoteId !== '') {
                    $pdo->prepare('REPLACE INTO video_map(source_id, remote_id, video_id) VALUES(?, ?, ?)')->execute([$sourceId, $remoteId, $newId]);
                }
                $stats['added']++;
                $msgs[] = "新增《{$name}》";
                continue;
            }

            // 已存在 → 更新
            ensure_play_source_ready($incoming);
            if ((int)$existing['is_lock'] === 1) {
                $stats['skipped']++;
                $msgs[] = "跳过《{$name}》：已锁定";
                continue;
            }
            if ($opt === 1) { // 仅新增
                $stats['skipped']++;
                continue;
            }

            // 合并播放组
            $oldGroups = split_play_fields((string)$existing['play_from'], (string)$existing['play_url'], (string)$existing['play_server'], (string)$existing['play_note']);
            $merged = merge_play_groups($oldGroups, $incoming);
            $joined = join_play_fields($merged);
            $changes = [];
            if ($joined['from'] !== $existing['play_from'] || $joined['url'] !== $existing['play_url']
                || $joined['server'] !== $existing['play_server'] || $joined['note'] !== $existing['play_note']) {
                $changes['play_from'] = $joined['from'];
                $changes['play_url'] = $joined['url'];
                $changes['play_server'] = $joined['server'];
                $changes['play_note'] = $joined['note'];
            }

            $textCompare = [
                'sub'      => clean_text($item['sub'] ?? '', 120),
                'remarks'  => $remarks,
                'serial'   => $serial,
                'actor'    => clean_text($item['actor'] ?? '', 200),
                'director' => clean_text($item['director'] ?? '', 120),
                'area'     => clean_text($item['area'] ?? '', 20),
                'lang'     => clean_text($item['lang'] ?? '', 20),
                'year'     => clean_text($item['year'] ?? '', 10),
                'content'  => $content,
            ];
            foreach ($textCompare as $k => $v) {
                if ($v !== '' && $v !== (string)$existing[$k]) {
                    $changes[$k] = $v;
                }
            }
            if ($pic !== '' && $pic !== (string)$existing['pic']) {
                $changes['pic'] = $pic;
            }
            if ($isend !== (int)$existing['isend'] && $remarks !== '') {
                $changes['isend'] = $isend;
            }
            if ($content !== '' && ($existing['blurb'] === '' || !isset($changes['blurb']))) {
                $newBlurb = mb_substr(str_replace("\n", ' ', $content), 0, 100);
                if ($newBlurb !== $existing['blurb']) {
                    $changes['blurb'] = $newBlurb;
                }
            }

            // 补一条映射
            if ($remoteId !== '') {
                $pdo->prepare('INSERT IGNORE INTO video_map(source_id, remote_id, video_id) VALUES(?, ?, ?)')->execute([$sourceId, $remoteId, (int)$existing['id']]);
            }

            if ($changes) {
                $changes['time_update'] = $now;
                $changes['remote_time'] = clean_text($item['remote_time'] ?? '', 30);
                $sets = implode(',', array_map(static fn($k) => $k . ' = ?', array_keys($changes)));
                $vals = array_values($changes);
                $vals[] = (int)$existing['id'];
                $pdo->prepare("UPDATE videos SET {$sets} WHERE id = ?")->execute($vals);
                $stats['updated']++;
                $msgs[] = "更新《{$name}》";
            } else {
                $stats['skipped']++;
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'msg' => '入库失败：' . $e->getMessage(), 'stats' => $stats, 'msgs' => $msgs];
    }

    return ['ok' => true, 'stats' => $stats, 'msgs' => $msgs];
}

function ensure_play_source_ready(array $incoming): void
{
    foreach ($incoming as $p) {
        ensure_play_source($p['from']);
    }
}

/**
 * 合并播放组：同一 from 覆盖地址，新 from 追加
 * @param array<int,array{from:string,url:string,server?:string,note?:string}> $old
 * @param array<int,array{from:string,url:string,server?:string,note?:string}> $new
 */
function merge_play_groups(array $old, array $new): array
{
    $out = [];
    $index = [];
    foreach ($old as $g) {
        if (($g['from'] ?? '') === '') {
            continue;
        }
        $index[$g['from']] = count($out);
        $out[] = [
            'from'   => $g['from'],
            'url'    => (string)($g['url'] ?? ''),
            'server' => (string)($g['server'] ?? 'no'),
            'note'   => (string)($g['note'] ?? ''),
        ];
    }
    foreach ($new as $g) {
        $f = $g['from'] ?? '';
        if ($f === '') {
            continue;
        }
        if (isset($index[$f])) {
            $i = $index[$f];
            if (($g['url'] ?? '') !== '' && $g['url'] !== $out[$i]['url']) {
                $out[$i]['url'] = $g['url'];
            }
            if (!empty($g['server'])) {
                $out[$i]['server'] = $g['server'];
            }
            if (!empty($g['note'])) {
                $out[$i]['note'] = $g['note'];
            }
        } else {
            $index[$f] = count($out);
            $out[] = [
                'from'   => $f,
                'url'    => (string)($g['url'] ?? ''),
                'server' => (string)($g['server'] ?? 'no'),
                'note'   => (string)($g['note'] ?? ''),
            ];
        }
    }
    return $out;
}

/* ---------------- 单页采集执行（采集中心 / 定时任务共用） ---------------- */

/**
 * @param array $params ac/pg/t/h/ids/wd
 * @param string $action 日志标签
 */
function collect_run(array $source, array $params, string $action = ''): array
{
    @set_time_limit(120);
    $params['ac'] = $params['ac'] ?? 'videolist';
    $res = fetch_source_page($source, $params);
    if (!$res['ok']) {
        $pdo = db();
        $pdo->prepare('INSERT INTO collect_logs(source_id, action, page, remote_total, added, updated, skipped, message, created_at) VALUES(?,?,?,?,?,?,?,?,?)')
            ->execute([(int)$source['id'], $action, (int)($params['pg'] ?? 1), 0, 0, 0, 0, mb_substr($res['msg'], 0, 250), time()]);
        return ['ok' => false, 'msg' => $res['msg'], 'page' => [], 'stats' => ['added' => 0, 'updated' => 0, 'skipped' => 0], 'msgs' => []];
    }
    $imp = import_items($source, $res['items']);
    if (!$imp['ok']) {
        return ['ok' => false, 'msg' => $imp['msg'] ?? '入库失败', 'page' => $res['page'], 'stats' => $imp['stats'], 'msgs' => $imp['msgs']];
    }
    $pdo = db();
    $pdo->prepare('INSERT INTO collect_logs(source_id, action, page, remote_total, added, updated, skipped, message, created_at) VALUES(?,?,?,?,?,?,?,?,?)')
        ->execute([
            (int)$source['id'], $action, (int)$res['page']['page'], (int)$res['page']['total'],
            $imp['stats']['added'], $imp['stats']['updated'], $imp['stats']['skipped'],
            mb_substr(implode('；', array_slice($imp['msgs'], 0, 5)), 0, 250), time(),
        ]);
    $pdo->prepare('UPDATE sources SET last_collect_at = ? WHERE id = ?')->execute([time(), (int)$source['id']]);
    return [
        'ok'    => true,
        'page'  => $res['page'],
        'stats' => $imp['stats'],
        'msgs'  => array_slice($imp['msgs'], 0, 30),
        'msgs_total' => count($imp['msgs']),
    ];
}
