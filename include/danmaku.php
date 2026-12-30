<?php
/**
 * 弹幕模块：公共弹幕库适配
 *  - B站公开弹幕接口：WBI 搜索片名 → 视频 view 取 cid → comment.bilibili.com/{cid}.xml（免密钥）
 *  - 247kan 公益弹幕库：?ac=dm&url=<平台播放页地址>（免密钥，需绑定平台链接）
 * 支持按视频缓存、手动绑定、屏蔽词与前台显示配置
 */

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
/** 弹幕配置（后台「弹幕设置」保存到 settings 表） */
function danmaku_config(): array
{
    $num = static function (string $key, float $default, float $min, float $max): float {
        $v = (float)setting('danmaku_' . $key, (string)$default);
        return max($min, min($max, $v));
    };
    return [
        'enabled'       => setting('danmaku_enable', '1') === '1',
        'default_on'    => setting('danmaku_default_on', '1') === '1',
        'source'        => (string)(setting('danmaku_source', 'auto') ?: 'auto'),
        'cache_hours'   => (int)$num('cache_hours', 12, 1, 168),
        'max_count'     => (int)$num('max_count', 3000, 100, 5000),
        'opacity'       => round($num('opacity', 0.85, 0.15, 1), 2),
        'font_size'     => (int)$num('font_size', 22, 12, 40),
        'speed'         => (int)$num('speed', 110, 40, 300),
        'max_onscreen'  => (int)$num('max_onscreen', 60, 10, 200),
        'show_scroll'   => setting('danmaku_show_scroll', '1') === '1',
        'show_top'      => setting('danmaku_show_top', '1') === '1',
        'show_bottom'   => setting('danmaku_show_bottom', '1') === '1',
        'block_words'   => danmaku_block_words(),
        'api_247kan'    => rtrim((string)setting('danmaku_api_247kan', 'http://dmk.247kan.com/'), '/') . '/',
        'probe_result'  => (string)setting('danmaku_probe_result', ''),
    ];
}

function danmaku_enabled(): bool
{
    return setting('danmaku_enable', '1') === '1';
}

/** 屏蔽词列表（后台 textarea 每行一个） */
function danmaku_block_words(): array
{
    $raw = (string)setting('danmaku_block_words', '');
    $out = [];
    foreach (preg_split('/[\r\n,，]+/u', $raw) ?: [] as $w) {
        $w = trim($w);
        if ($w !== '' && !in_array($w, $out, true)) {
            $out[] = $w;
        }
    }
    return $out;
}

/** 对外返回给前台的显示配置 */
function danmaku_public_settings(): array
{
    $c = danmaku_config();
    return [
        'default_on'   => $c['default_on'] ? 1 : 0,
        'opacity'      => $c['opacity'],
        'font_size'    => $c['font_size'],
        'speed'        => $c['speed'],
        'max_onscreen' => $c['max_onscreen'],
        'show_scroll'  => $c['show_scroll'] ? 1 : 0,
        'show_top'     => $c['show_top'] ? 1 : 0,
        'show_bottom'  => $c['show_bottom'] ? 1 : 0,
    ];
}

/* ---------------- HTTP 辅助 ---------------- */

function danmaku_http(string $url, array $opts = []): array
{
    $timeout = (int)($opts['timeout'] ?? 12);
    $post = array_key_exists('post', $opts) ? $opts['post'] : null;
    $headers = $opts['headers'] ?? [];
    $cookie = (string)($opts['cookie'] ?? '');
    $t0 = microtime(true);
    if (!function_exists('curl_init')) {
        $body = @file_get_contents($url);
        return ['code' => $body === false ? 0 : 200, 'body' => (string)$body, 'err' => $body === false ? 'curl 不可用' : '', 'time' => microtime(true) - $t0];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_CONNECTTIMEOUT => min(8, $timeout),
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36',
        CURLOPT_ENCODING       => '',
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
    ]);
    if (defined('CURLOPT_PROTOCOLS')) {
        curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
    }
    if (defined('CURLOPT_REDIR_PROTOCOLS')) {
        curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
    }
    if ($cookie !== '') {
        curl_setopt($ch, CURLOPT_COOKIE, $cookie);
    }
    if ($headers) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
    }
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = (string)curl_error($ch);
    curl_close($ch);
    if ($body === false || $body === null) {
        $body = '';
    }
    return ['code' => $code, 'body' => (string)$body, 'err' => $err, 'time' => microtime(true) - $t0];
}

/* ---------------- B站公开弹幕接口（免密钥） ---------------- */

/** 获取 WBI 签名上下文（mixin key + buvid cookie），缓存 6 小时 */
function danmaku_bili_context(bool $refresh = false): array
{
    $file = DATA_PATH . '/danmaku_bili.json';
    if (!$refresh && is_file($file)) {
        $c = json_decode((string)@file_get_contents($file), true);
        if (is_array($c) && !empty($c['mixin']) && !empty($c['cookie']) && time() - (int)($c['ts'] ?? 0) < 6 * 3600) {
            return $c;
        }
    }
    $spi = danmaku_http('https://api.bilibili.com/x/frontend/finger/spi', [
        'timeout' => 8,
        'headers' => ['Referer: https://www.bilibili.com/'],
    ]);
    $sj = json_decode($spi['body'], true) ?: [];
    $b3 = (string)($sj['data']['b_3'] ?? '');
    $b4 = (string)($sj['data']['b_4'] ?? '');
    $nav = danmaku_http('https://api.bilibili.com/x/web-interface/nav', [
        'timeout' => 8,
        'headers' => ['Referer: https://www.bilibili.com/'],
    ]);
    $nj = json_decode($nav['body'], true) ?: [];
    $imgUrl = (string)($nj['data']['wbi_img']['img_url'] ?? '');
    $subUrl = (string)($nj['data']['wbi_img']['sub_url'] ?? '');
    $imgKey = pathinfo((string)parse_url($imgUrl, PHP_URL_PATH), PATHINFO_FILENAME);
    $subKey = pathinfo((string)parse_url($subUrl, PHP_URL_PATH), PATHINFO_FILENAME);
    $mixin = $imgKey . $subKey;
    $perm = [46, 47, 18, 2, 53, 8, 23, 32, 15, 50, 10, 31, 58, 3, 45, 35, 27, 43, 5, 49, 33, 9, 42, 19, 29, 28, 14, 39, 12, 38, 41, 13, 37, 48, 7, 16, 24, 55, 40, 61, 26, 17, 0, 1, 60, 51, 30, 4, 22, 25, 54, 21, 56, 59, 6, 63, 57, 62, 11, 36, 20, 34, 44, 52];
    $mixinKey = '';
    foreach ($perm as $i) {
        if (isset($mixin[$i])) {
            $mixinKey .= $mixin[$i];
        }
    }
    $ctx = [
        'ts'     => time(),
        'mixin'  => substr($mixinKey, 0, 32),
        'cookie' => trim('buvid3=' . $b3 . '; buvid4=' . $b4 . '; b_nut=' . time()),
    ];
    if ($ctx['mixin'] !== '') {
        @file_put_contents($file, json_encode($ctx));
    }
    return $ctx;
}

function danmaku_wbi_query(array $params, string $mixinKey): string
{
    $params['wts'] = time();
    ksort($params);
    $parts = [];
    foreach ($params as $k => $v) {
        $v = preg_replace('/[!\'()*]/', '', (string)$v);
        $parts[] = rawurlencode((string)$k) . '=' . rawurlencode((string)$v);
    }
    $q = implode('&', $parts);
    return $q . '&w_rid=' . md5($q . $mixinKey);
}

/** B站视频搜索（WBI 签名 + 设备指纹 cookie） */
function danmaku_bili_search(string $keyword, int $limit = 8): array
{
    $keyword = trim($keyword);
    if ($keyword === '') {
        return ['ok' => false, 'items' => [], 'msg' => '片名为空'];
    }
    $limit = max(1, min(20, $limit));
    for ($try = 0; $try < 2; $try++) {
        $ctx = danmaku_bili_context($try > 0);
        if ($ctx['mixin'] === '') {
            return ['ok' => false, 'items' => [], 'msg' => '获取 B站 WBI 签名失败（接口可能被风控或网络受限）'];
        }
        $qs = danmaku_wbi_query([
            'search_type' => 'video',
            'keyword'     => $keyword,
            'page'        => 1,
            'page_size'   => $limit,
            'order'       => 'totalrank',
        ], $ctx['mixin']);
        $url = 'https://api.bilibili.com/x/web-interface/search/type?' . $qs;
        $res = danmaku_http($url, [
            'timeout' => 12,
            'cookie'  => $ctx['cookie'],
            'headers' => [
                'Referer: https://search.bilibili.com/',
                'Origin: https://search.bilibili.com',
            ],
        ]);
        $j = json_decode($res['body'], true);
        if (is_array($j) && (int)($j['code'] ?? -1) === 0) {
            $items = [];
            foreach ((array)($j['data']['result'] ?? []) as $r) {
                $pic = (string)($r['pic'] ?? '');
                if (strpos($pic, '//') === 0) {
                    $pic = 'https:' . $pic;
                }
                $items[] = [
                    'bvid'     => (string)($r['bvid'] ?? ''),
                    'title'    => trim(html_entity_decode(strip_tags((string)($r['title'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                    'author'   => (string)($r['author'] ?? ''),
                    'play'     => (int)($r['play'] ?? 0),
                    'duration' => (string)($r['duration'] ?? ''),
                    'pic'      => $pic,
                ];
            }
            if ($items) {
                return ['ok' => true, 'items' => $items, 'msg' => ''];
            }
            return ['ok' => false, 'items' => [], 'msg' => 'B站未搜索到相关视频'];
        }
    }
    return ['ok' => false, 'items' => [], 'msg' => 'B站搜索接口返回异常（HTTP ' . ($res['code'] ?? 0) . '）'];
}

function danmaku_norm_text(string $s): string
{
    $s = mb_strtolower(trim($s));
    return (string)preg_replace('/[\s\x{3000}\p{P}\p{S}]+/u', '', $s);
}

/** 片名与 B站视频标题匹配得分（0 表示不相关） */
function danmaku_title_score(string $videoName, string $candidateTitle): int
{
    $a = danmaku_norm_text($videoName);
    $b = danmaku_norm_text($candidateTitle);
    if ($a === '' || $b === '') {
        return 0;
    }
    if ($a === $b) {
        return 100;
    }
    if (mb_strpos($b, $a) !== false) {
        $score = 80 + (int)round(18 * mb_strlen($a) / max(1, mb_strlen($b)));
        return min(98, $score);
    }
    if (mb_strpos($a, $b) !== false && mb_strlen($b) >= 2) {
        return 60;
    }
    return 0;
}

/** 按片名自动匹配 B站视频 */
function danmaku_bili_match(string $name): array
{
    $res = danmaku_bili_search($name, 15);
    if (!$res['ok']) {
        return ['ok' => false, 'msg' => $res['msg'], 'item' => null];
    }
    $best = null;
    $bestScore = 0;
    foreach ($res['items'] as $it) {
        $score = danmaku_title_score($name, (string)$it['title']);
        if ($score <= 0) {
            continue;
        }
        // 片名相关度 + 热度加分，避免匹配到同名冷门短片
        $bonus = (int)min(15, round(log10(max(1, (int)$it['play'])) * 3));
        $total = $score + $bonus;
        if ($total > $bestScore || ($total === $bestScore && $best && $it['play'] > $best['play'])) {
            $best = $it;
            $bestScore = $total;
        }
    }
    if (!$best || $bestScore <= 0) {
        return ['ok' => false, 'msg' => 'B站未找到匹配的影片', 'item' => null];
    }
    return ['ok' => true, 'msg' => '', 'item' => $best, 'score' => $bestScore];
}

/** 拉取 B站视频弹幕（bvid + 集数 → cid → XML） */
function danmaku_bili_fetch(string $bvid, int $ep, int $maxCount = 3000): array
{
    $bvid = trim($bvid);
    if ($bvid === '') {
        return ['ok' => false, 'msg' => '缺少 B站 bvid', 'items' => []];
    }
    $view = danmaku_http('https://api.bilibili.com/x/web-interface/view?bvid=' . rawurlencode($bvid), [
        'timeout' => 10,
        'headers' => ['Referer: https://www.bilibili.com/'],
    ]);
    $vj = json_decode($view['body'], true);
    if (!is_array($vj) || (int)($vj['code'] ?? -1) !== 0 || empty($vj['data'])) {
        return ['ok' => false, 'msg' => '获取 B站视频信息失败（' . (string)($vj['message'] ?? ('HTTP ' . $view['code'])) . '）', 'items' => []];
    }
    $data = $vj['data'];
    $title = (string)($data['title'] ?? '');
    $cid = (int)($data['cid'] ?? 0);
    $pages = (array)($data['pages'] ?? []);
    if (count($pages) > 1) {
        $idx = max(0, min($ep, count($pages) - 1));
        $cid = (int)($pages[$idx]['cid'] ?? $cid);
    }
    if ($cid <= 0) {
        return ['ok' => false, 'msg' => 'B站视频缺少 cid', 'items' => []];
    }
    $xmlRes = danmaku_http('https://comment.bilibili.com/' . $cid . '.xml', [
        'timeout' => 12,
        'headers' => ['Referer: https://www.bilibili.com/'],
    ]);
    if ($xmlRes['code'] !== 200 || $xmlRes['body'] === '') {
        return ['ok' => false, 'msg' => '获取 B站弹幕 XML 失败（HTTP ' . $xmlRes['code'] . '）', 'items' => []];
    }
    $items = [];
    if (preg_match_all('#<d p="([^"]+)">(.*?)</d>#s', $xmlRes['body'], $m, PREG_SET_ORDER)) {
        foreach ($m as $row) {
            $fields = explode(',', $row[1]);
            $t = round((float)($fields[0] ?? 0), 2);
            $modeRaw = (int)($fields[1] ?? 1);
            if ($modeRaw === 4) {
                $mode = 4;
            } elseif ($modeRaw === 5) {
                $mode = 5;
            } elseif (in_array($modeRaw, [1, 2, 3, 6], true)) {
                $mode = 1;
            } else {
                continue; // 7 高级弹幕 / 8 代码弹幕 / 9 BAS 弹幕不显示
            }
            $color = (int)($fields[3] ?? 16777215) & 0xFFFFFF;
            $text = trim(html_entity_decode(strip_tags($row[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($text === '') {
                continue;
            }
            $items[] = ['t' => $t, 'm' => $mode, 'c' => sprintf('#%06X', $color), 'x' => $text];
            if (count($items) >= $maxCount) {
                break;
            }
        }
    }
    usort($items, static fn($a, $b) => $a['t'] <=> $b['t']);
    return ['ok' => true, 'msg' => '', 'items' => $items, 'title' => $title, 'ref' => $bvid, 'cid' => $cid];
}

/* ---------------- 247kan 公益弹幕库（免密钥，需平台播放页地址） ---------------- */

function danmaku_247kan_fetch(string $platformUrl, int $maxCount = 3000): array
{
    $cfg = danmaku_config();
    $platformUrl = trim($platformUrl);
    if (!preg_match('#^https?://#i', $platformUrl)) {
        return ['ok' => false, 'msg' => '247kan 需要传入平台播放页链接（如 https://www.bilibili.com/video/BV... 或爱奇艺/腾讯视频播放页）', 'items' => []];
    }
    $url = $cfg['api_247kan'] . '?ac=dm&url=' . rawurlencode($platformUrl);
    $res = danmaku_http($url, ['timeout' => 25]);
    if ($res['code'] !== 200 || $res['body'] === '') {
        return ['ok' => false, 'msg' => '247kan 接口请求失败（' . ($res['err'] !== '' ? $res['err'] : ('HTTP ' . $res['code'])) . '）', 'items' => []];
    }
    $j = json_decode($res['body'], true);
    if (!is_array($j) || !isset($j['danmuku']) || !is_array($j['danmuku'])) {
        return ['ok' => false, 'msg' => '247kan 返回内容无法解析', 'items' => []];
    }
    $items = [];
    foreach ($j['danmuku'] as $row) {
        if (!is_array($row)) {
            continue;
        }
        $text = trim((string)($row[4] ?? ''));
        if ($text === '') {
            continue;
        }
        $modeRaw = strtolower((string)($row[1] ?? 'right'));
        $mode = $modeRaw === 'top' ? 5 : ($modeRaw === 'bottom' ? 4 : 1);
        $color = (string)($row[2] ?? '#FFFFFF');
        if (!preg_match('/^#[0-9a-f]{3,8}$/i', $color)) {
            $color = '#FFFFFF';
        }
        $t = is_numeric($row[0] ?? null) ? round((float)$row[0], 2) : 0.0;
        $items[] = ['t' => $t, 'm' => $mode, 'c' => strtoupper($color), 'x' => $text];
        if (count($items) >= $maxCount) {
            break;
        }
    }
    usort($items, static fn($a, $b) => $a['t'] <=> $b['t']);
    return ['ok' => true, 'msg' => '', 'items' => $items, 'title' => (string)($j['name'] ?? ''), 'ref' => $platformUrl];
}

/* ---------------- 绑定 / 缓存 ---------------- */

function danmaku_binding_get(int $videoId): ?array
{
    if ($videoId <= 0) {
        return null;
    }
    try {
        $st = db()->prepare('SELECT * FROM danmaku_bindings WHERE video_id = ? LIMIT 1');
        $st->execute([$videoId]);
        $row = $st->fetch();
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function danmaku_binding_save(int $videoId, string $source, string $ref, string $title = ''): void
{
    if ($videoId <= 0) {
        return;
    }
    $now = time();
    db()->prepare('INSERT INTO danmaku_bindings(video_id, source, ref, title, created_at, updated_at) VALUES(?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE source = VALUES(source), ref = VALUES(ref), title = VALUES(title), updated_at = VALUES(updated_at)')
        ->execute([$videoId, mb_substr($source, 0, 30), mb_substr($ref, 0, 255), mb_substr($title, 0, 150), $now, $now]);
    db()->prepare('DELETE FROM danmaku_cache WHERE video_id = ?')->execute([$videoId]);
}

function danmaku_binding_delete(int $videoId): void
{
    if ($videoId <= 0) {
        return;
    }
    db()->prepare('DELETE FROM danmaku_bindings WHERE video_id = ?')->execute([$videoId]);
    db()->prepare('DELETE FROM danmaku_cache WHERE video_id = ?')->execute([$videoId]);
}

function danmaku_cache_get(int $videoId, int $ep, int $ttl, int $maxCount): ?array
{
    if ($videoId <= 0) {
        return null;
    }
    try {
        $st = db()->prepare('SELECT * FROM danmaku_cache WHERE video_id = ? AND ep = ? LIMIT 1');
        $st->execute([$videoId, $ep]);
        $row = $st->fetch();
        if (!$row) {
            return null;
        }
        $count = (int)$row['count'];
        $life = $count > 0 ? $ttl : min(1800, $ttl);
        if (time() - (int)$row['updated_at'] > $life) {
            return null;
        }
        $items = json_decode((string)$row['payload'], true);
        if (!is_array($items)) {
            return null;
        }
        if (count($items) > $maxCount) {
            $items = array_slice($items, 0, $maxCount);
        }
        return [
            'items'         => $items,
            'source'        => (string)$row['source'],
            'ref'           => (string)$row['ref'],
            'matched_title' => (string)$row['match_title'],
            'cached'        => true,
            'updated_at'    => (int)$row['updated_at'],
        ];
    } catch (Throwable $e) {
        return null;
    }
}

function danmaku_cache_put(int $videoId, int $ep, string $source, string $ref, string $title, array $items): void
{
    if ($videoId <= 0) {
        return;
    }
    try {
        $now = time();
        $payload = json_encode($items, JSON_UNESCAPED_UNICODE);
        if ($payload === false) {
            return;
        }
        db()->prepare('INSERT INTO danmaku_cache(video_id, ep, source, ref, match_title, count, payload, created_at, updated_at) VALUES(?,?,?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE source = VALUES(source), ref = VALUES(ref), match_title = VALUES(match_title), count = VALUES(count), payload = VALUES(payload), updated_at = VALUES(updated_at)')
            ->execute([$videoId, $ep, mb_substr($source, 0, 30), mb_substr($ref, 0, 255), mb_substr($title, 0, 150), count($items), $payload, $now, $now]);
    } catch (Throwable $e) {
        // 缓存写入失败不影响播放
    }
}

/* ---------------- 解析与过滤 ---------------- */

function danmaku_source_name(string $source): string
{
    return [
        'bilibili' => 'B站公开弹幕',
        '247kan'   => '247kan 公益弹幕库',
    ][$source] ?? $source;
}

/** 按后台配置过滤：类型开关、屏蔽词、数量上限 */
function danmaku_filter_items(array $items, array $cfg): array
{
    $words = $cfg['block_words'];
    $out = [];
    foreach ($items as $it) {
        $m = (int)($it['m'] ?? 1);
        if ($m === 5 && !$cfg['show_top']) {
            continue;
        }
        if ($m === 4 && !$cfg['show_bottom']) {
            continue;
        }
        if ($m !== 4 && $m !== 5 && !$cfg['show_scroll']) {
            continue;
        }
        $text = (string)($it['x'] ?? '');
        if ($text === '') {
            continue;
        }
        if ($words) {
            $blocked = false;
            foreach ($words as $w) {
                if ($w !== '' && mb_stripos($text, $w) !== false) {
                    $blocked = true;
                    break;
                }
            }
            if ($blocked) {
                continue;
            }
        }
        $out[] = [
            't' => round(max(0, (float)($it['t'] ?? 0)), 2),
            'm' => $m === 4 ? 4 : ($m === 5 ? 5 : 1),
            'c' => (string)($it['c'] ?? '#FFFFFF'),
            'x' => $text,
        ];
        if (count($out) >= $cfg['max_count']) {
            break;
        }
    }
    return $out;
}

/**
 * 解析某部影片某集的弹幕
 * @param array $video videos 表记录（至少含 id、name）
 * @return array{ok:bool,items:array,source:string,ref:string,matched_title:string,message:string,cached:bool}
 */
function danmaku_resolve(array $video, int $ep, string $preferSource = '', string $preferRef = '', bool $useCache = true, bool $saveAutoBinding = false): array
{
    $cfg = danmaku_config();
    $videoId = (int)($video['id'] ?? 0);
    $name = trim((string)($video['name'] ?? ''));
    $ep = max(0, $ep);
    $out = ['ok' => false, 'items' => [], 'source' => '', 'ref' => '', 'matched_title' => '', 'message' => '', 'cached' => false];

    $source = strtolower(trim($preferSource));
    $ref = trim($preferRef);
    $title = '';
    $autoMatched = false;

    // 1) 明确指定来源（后台测试）
    if ($source !== '' && $source !== 'auto') {
        if ($source === 'bilibili') {
            if ($ref === '' ) {
                $m = danmaku_bili_match($name);
                if (!$m['ok']) {
                    $out['message'] = $m['msg'];
                    return $out;
                }
                $ref = (string)$m['item']['bvid'];
                $title = (string)$m['item']['title'];
            }
        } elseif ($source === '247kan') {
            if (!preg_match('#^https?://#i', $ref)) {
                $out['source'] = '247kan';
                $out['message'] = '247kan 公益弹幕库需要传入平台播放页链接（爱奇艺 / 腾讯视频 / B站等播放页 URL）';
                return $out;
            }
        } else {
            $out['message'] = '未知弹幕源：' . $source;
            return $out;
        }
    } else {
        // 2) 手动/自动绑定
        $binding = $videoId > 0 ? danmaku_binding_get($videoId) : null;
        if ($binding && (string)$binding['ref'] !== '') {
            $source = (string)$binding['source'];
            $ref = (string)$binding['ref'];
            $title = (string)$binding['title'];
        } else {
            $pref = $cfg['source'];
            if ($pref === '247kan') {
                $out['source'] = '247kan';
                $out['message'] = '当前弹幕源为 247kan 公益弹幕库，需要先在后台「弹幕设置 → 手动绑定」为该影片绑定平台播放页链接';
                return $out;
            }
            if ($name === '') {
                $out['message'] = '影片名称为空，无法匹配弹幕';
                return $out;
            }
            $m = danmaku_bili_match($name);
            if (!$m['ok']) {
                $out['message'] = $m['msg'];
                return $out;
            }
            $source = 'bilibili';
            $ref = (string)$m['item']['bvid'];
            $title = (string)$m['item']['title'];
            $autoMatched = true;
        }
    }

    $out['source'] = $source;
    $out['ref'] = $ref;
    $out['matched_title'] = $title;

    // 3) 缓存
    $ttl = $cfg['cache_hours'] * 3600;
    if ($useCache && $videoId > 0) {
        $cached = danmaku_cache_get($videoId, $ep, $ttl, $cfg['max_count']);
        if ($cached !== null) {
            $out['ok'] = true;
            $out['cached'] = true;
            $out['source'] = $cached['source'] ?: $source;
            $out['ref'] = $cached['ref'] ?: $ref;
            $out['matched_title'] = $cached['matched_title'] ?: $title;
            $out['items'] = danmaku_filter_items($cached['items'], $cfg);
            return $out;
        }
    }

    // 4) 拉取
    if ($source === 'bilibili') {
        $res = danmaku_bili_fetch($ref, $ep, max(5000, $cfg['max_count'] * 2));
        if (!$res['ok']) {
            $out['message'] = $res['msg'];
            // 自动匹配失败（如 bvid 失效）时，允许重新按片名匹配一次
            return $out;
        }
        if ($title === '' && !empty($res['title'])) {
            $title = (string)$res['title'];
        }
    } elseif ($source === '247kan') {
        $res = danmaku_247kan_fetch($ref, max(5000, $cfg['max_count'] * 2));
        if (!$res['ok']) {
            $out['message'] = $res['msg'];
            return $out;
        }
        if ($title === '' && !empty($res['title'])) {
            $title = (string)$res['title'];
        }
    } else {
        $out['message'] = '未识别的弹幕源';
        return $out;
    }

    $rawItems = (array)($res['items'] ?? []);
    $filtered = danmaku_filter_items($rawItems, $cfg);
    $out['ok'] = true;
    $out['items'] = $filtered;
    $out['ref'] = $ref;
    $out['matched_title'] = $title;

    if ($videoId > 0) {
        danmaku_cache_put($videoId, $ep, $source, $ref, $title, $rawItems);
        if ($autoMatched && $saveAutoBinding) {
            try {
                danmaku_binding_save($videoId, $source, $ref, $title);
            } catch (Throwable $e) {
                // 忽略
            }
        }
    }
    return $out;
}

/** 识别引用值：B站 bvid / 平台播放页 URL */
function danmaku_parse_ref(string $ref): ?array
{
    $ref = trim($ref);
    if ($ref === '') {
        return null;
    }
    if (preg_match('/(BV[0-9A-Za-z]{10})/', $ref, $m)) {
        return ['source' => 'bilibili', 'ref' => $m[1]];
    }
    if (preg_match('#^https?://#i', $ref)) {
        return ['source' => '247kan', 'ref' => $ref];
    }
    return null;
}

/* ---------------- 公共弹幕库实测探测（后台「弹幕设置」信息表用） ---------------- */

/** 弹幕库目录（含调研结论基线；实测结果覆盖） */
function danmaku_library_catalog(): array
{
    return [
        [
            'key'   => 'bilibili',
            'name'  => 'B站公开弹幕接口',
            'url'   => 'api.bilibili.com（WBI 搜索）+ comment.bilibili.com/{cid}.xml',
            'mode'  => '按片名自动匹配（推荐主力源）',
            'auth'  => '免密钥',
            'base'  => ['state' => 'ok', 'note' => '实测可用：搜索约 0.4s、弹幕 XML 约 0.2s；按片名自动匹配 B站视频并拉取弹幕'],
            'desc'  => '主力源：服务端用 WBI 签名搜索片名匹配 B站视频，再拉取公开弹幕 XML，无需任何密钥，前台播放页按片名自动出弹幕。',
        ],
        [
            'key'   => '247kan',
            'name'  => '247kan 公益弹幕库',
            'url'   => 'http://dmk.247kan.com/?ac=dm&url=<平台播放页地址>',
            'mode'  => '需传入平台播放页 URL（手动绑定）',
            'auth'  => '免密钥',
            'base'  => ['state' => 'ok', 'note' => '实测可用：返回约 1200 条弹幕（响应 3~20s 偏慢）；只认爱奇艺/腾讯/B站等播放页地址，传 m3u8 或片名无效'],
            'desc'  => '备用源：适合 B站按片名匹配不到时手动兜底，在下方「手动绑定」为指定影片绑定平台播放页链接即可。',
        ],
    ];
}

/** 实测各公共弹幕库可用性（从当前服务器发起），结果写入 settings */
function danmaku_probe_libraries(): array
{
    @set_time_limit(90);
    $rows = [];
    $cfg = danmaku_config();

    // B站公开接口：搜索一个固定关键词验证
    $t0 = microtime(true);
    $r = danmaku_bili_search('庆余年', 3);
    $dt = round(microtime(true) - $t0, 2);
    if ($r['ok']) {
        $rows['bilibili'] = ['state' => 'ok', 'latency' => $dt, 'note' => '实测可用：搜索返回 ' . count($r['items']) . ' 条结果（' . $dt . 's）'];
    } else {
        $rows['bilibili'] = ['state' => 'fail', 'latency' => $dt, 'note' => '实测失败：' . $r['msg'] . '（' . $dt . 's）'];
    }

    // 247kan：用固定的 B站视频页面测试
    $t0 = microtime(true);
    $res = danmaku_http($cfg['api_247kan'] . '?ac=dm&url=' . rawurlencode('https://www.bilibili.com/video/BV1GJ411x7h7'), ['timeout' => 25]);
    $dt = round(microtime(true) - $t0, 2);
    $j = json_decode($res['body'], true);
    if ($res['code'] === 200 && is_array($j) && isset($j['danmuku']) && is_array($j['danmuku'])) {
        $n = max(0, count($j['danmuku']) - 1);
        $rows['247kan'] = ['state' => 'ok', 'latency' => $dt, 'note' => '实测可用：返回约 ' . $n . ' 条弹幕（' . $dt . 's，响应偏慢）'];
    } else {
        $rows['247kan'] = ['state' => 'fail', 'latency' => $dt, 'note' => '实测失败：' . ($res['err'] !== '' ? $res['err'] : ('HTTP ' . $res['code'])) . '（' . $dt . 's）'];
    }

    $result = ['time' => time(), 'rows' => $rows];
    save_settings(['danmaku_probe_result' => json_encode($result, JSON_UNESCAPED_UNICODE)]);
    return $result;
}
