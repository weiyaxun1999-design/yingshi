<?php
/**
 * 通用函数库
 */
declare(strict_types=1);

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
/* ---------------- 基础输出 / 跳转 ---------------- */

function e($str): string
{
    return htmlspecialchars((string)$str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = '', array $params = []): string
{
    $base = '/' . ltrim($path, '/');
    if ($params) {
        $base .= (strpos($base, '?') === false ? '?' : '&') . http_build_query($params);
    }
    return $base;
}

function asset(string $path): string
{
    $path = ltrim($path, '/');
    // 用文件修改时间做版本号，修改 JS/CSS 后手机端不会被旧缓存卡住
    $file = APP_ROOT . '/assets/' . $path;
    $ver = is_file($file) ? (string)filemtime($file) : APP_VERSION;
    return '/assets/' . $path . '?v=' . $ver;
}

function site_logo(): string
{
    $logo = trim(setting('site_logo', ''));
    if ($logo !== '' && (strpos($logo, '/') === 0 || preg_match('#^https?://#i', $logo))) {
        return $logo;
    }
    return asset('img/logo.svg');
}

function cron_url(int $sourceId, int $hours = 24, int $pages = 2): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . '/cron.php?token=' . rawurlencode(setting('cron_token', '')) . '&source=' . $sourceId . '&hours=' . $hours . '&pages=' . $pages;
}

function redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

function json_out($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function input_str(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    if (is_array($v)) {
        return $default;
    }
    return trim((string)$v);
}

function input_int(string $key, int $default = 0): int
{
    $v = $_POST[$key] ?? $_GET[$key] ?? null;
    return $v === null || $v === '' ? $default : (int)$v;
}

/* ---------------- 页脚版权 / 版本 ---------------- */

/** 系统版本标签（版本号只在 include/bootstrap.php 的 APP_VERSION 维护，全局自动生效，后台不可修改） */
function app_version_label(): string
{
    return 'V' . APP_VERSION;
}

/** 页脚版权文案：支持 {year} 年份、{site} 站点名称、{brand} 程序品牌占位符，后台「系统设置 → 页脚版权信息」可改 */
function footer_copyright_text(): string
{
    $tpl = setting('footer_copyright', '© {year} {site} · Powered by ' . APP_BRAND);
    return str_replace(
        ['{year}', '{site}', '{brand}'],
        [date('Y'), setting('site_name', '影视大全'), APP_BRAND],
        $tpl
    );
}

/* ---------------- 设置 ---------------- */

function &settings_cache(): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (db()->query('SELECT k, v FROM settings') as $row) {
            $cache[$row['k']] = $row['v'];
        }
    }
    return $cache;
}

function setting(string $key, string $default = ''): string
{
    $cache = &settings_cache();
    return isset($cache[$key]) && $cache[$key] !== '' ? $cache[$key] : $default;
}

function save_settings(array $kv): void
{
    $st = db()->prepare('INSERT INTO settings(k, v) VALUES(?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    foreach ($kv as $k => $v) {
        $st->execute([$k, (string)$v]);
    }
    $cache = &settings_cache();
    foreach ($kv as $k => $v) {
        $cache[$k] = (string)$v;
    }
}

/* ---------------- 会话 / CSRF / 闪存 ---------------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

function csrf_check(): bool
{
    $token = $_POST['_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    return is_string($token) && $token !== '' && hash_equals(csrf_token(), $token);
}

function require_csrf(): void
{
    if (!csrf_check()) {
        if (is_ajax_request()) {
            json_out(['ok' => false, 'msg' => '页面令牌已过期，请刷新后重试'], 419);
        }
        http_response_code(419);
        exit('页面令牌已过期，请返回刷新后重试。');
    }
}

function is_ajax_request(): bool
{
    return strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
        || strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
}

function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function flash_pull(): array
{
    $list = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $list;
}

function flash_render(): string
{
    $html = '';
    foreach (flash_pull() as $f) {
        $cls = in_array($f['type'], ['ok', 'success'], true) ? 'ok' : ($f['type'] === 'warn' ? 'warn' : 'err');
        $html .= '<div class="alert alert-' . $cls . '">' . e($f['msg']) . '</div>';
    }
    return $html;
}

/* ---------------- 管理员 ---------------- */

function admin_logged_in(): bool
{
    return !empty($_SESSION['admin_id']);
}

function current_admin(): ?array
{
    if (!admin_logged_in()) {
        return null;
    }
    static $admin = null;
    if ($admin === null) {
        $st = db()->prepare('SELECT id, username FROM admins WHERE id = ?');
        $st->execute([(int)$_SESSION['admin_id']]);
        $admin = $st->fetch() ?: null;
    }
    return $admin ?: null;
}

function require_admin(bool $json = false): void
{
    if (admin_logged_in()) {
        return;
    }
    if ($json) {
        json_out(['ok' => false, 'msg' => '登录已失效，请重新登录'], 401);
    }
    redirect(admin_url('login.php'));
}

/* ---------------- 后台采集任务（进程独立于页面） ---------------- */

/** 当前站点根地址（兼容子目录部署；api.php 位于后台目录内） */
function task_current_base_url(): string
{
    $scheme = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) ? 'https' : 'http';
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    $adminDir = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/admin/api.php')));
    $basePath = rtrim(str_replace('\\', '/', dirname($adminDir)), '/');
    if ($basePath === '/' || $basePath === '.' || $basePath === '\\') {
        $basePath = '';
    }
    return $scheme . '://' . $host . $basePath;
}

/** 后台采集任务执行器 URL */
function task_worker_url(int $taskId, string $baseUrl = ''): string
{
    $base = rtrim($baseUrl !== '' ? $baseUrl : task_current_base_url(), '/');
    return $base . '/task_worker.php?token=' . rawurlencode((string)setting('task_token', '')) . '&id=' . $taskId;
}

/** 触发后台采集任务时间片（内部 HTTP 请求；执行器会立即返回 ok 并在后台继续运行） */
function task_worker_trigger(string $url): bool
{
    if (!function_exists('curl_init')) {
        return false;
    }
    for ($try = 0; $try < 3; $try++) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT        => 6,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 2,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_USERAGENT      => 'QianzhuliuwangCMS-TaskWorker/1.0',
        ]);
        if (defined('CURLOPT_PROTOCOLS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        }
        if (defined('CURLOPT_REDIR_PROTOCOLS')) {
            curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        }
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code === 200 && trim((string)$body) === 'ok') {
            return true;
        }
        usleep(250000);
    }
    return false;
}

/* ---------------- 后台入口 ---------------- */

/** 系统保留名称，不能作为后台入口目录名（避免与根目录已有文件/目录冲突） */
function admin_entry_reserved(): array
{
    return ['assets', 'include', 'views', 'data', 'fabu', 'install', 'index.php', 'api.php', 'cron.php', 'install.php', '404.html', 'readme.md', 'favicon.ico', 'robots.txt', 'uploads'];
}

/** 当前后台入口目录名（默认 admin，后台「系统设置 → 后台入口」可修改，安装时也可指定） */
function admin_entry(): string
{
    $entry = trim(setting('admin_entry', 'admin'));
    if ($entry === '' || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{1,19}$/', $entry) || in_array(strtolower($entry), admin_entry_reserved(), true)) {
        return 'admin';
    }
    return $entry;
}

/** 校验后台入口名称：合法返回空字符串，否则返回错误提示 */
function admin_entry_error(string $entry): string
{
    $entry = trim($entry);
    if ($entry === '') {
        return '后台入口不能为空';
    }
    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{1,19}$/', $entry)) {
        return '后台入口需为 2~20 位，只能包含字母、数字、下划线、短横线，且以字母或数字开头';
    }
    if (in_array(strtolower($entry), admin_entry_reserved(), true)) {
        return '后台入口「' . $entry . '」为系统保留名称，请换一个';
    }
    return '';
}

/* ---------------- 搜索框下拉广告 ---------------- */

/** 搜索框下拉广告列表（最多 5 条，后台「页面布局 → 搜索框下拉广告」设置） */
function search_ads(): array
{
    $raw = setting('search_ads', '');
    if ($raw === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return [];
    }
    $out = [];
    foreach ($data as $it) {
        if (!is_array($it)) {
            continue;
        }
        $label = trim((string)($it['label'] ?? ''));
        $wd = trim((string)($it['wd'] ?? ''));
        if ($label === '' || $wd === '') {
            continue;
        }
        $out[] = ['label' => $label, 'wd' => $wd];
        if (count($out) >= 5) {
            break;
        }
    }
    return $out;
}

/* ---------------- 播放页播放器下方公告 ---------------- */

/** 播放器下方公告列表（最多 3 条，后台「页面布局 → 播放页公告」设置） */
function play_notices(): array
{
    $raw = setting('play_notices', '');
    if ($raw === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return [];
    }
    $out = [];
    foreach ($data as $it) {
        $txt = trim((string)$it);
        if ($txt === '') {
            continue;
        }
        $out[] = $txt;
        if (count($out) >= 3) {
            break;
        }
    }
    return $out;
}

/* ---------------- 首页弹窗公告 ---------------- */

/** 过滤内联样式：只保留白名单属性与安全值 */
function sanitize_inline_css(string $val): string
{
    $safe = [];
    foreach (explode(';', $val) as $decl) {
        if (strpos($decl, ':') === false) {
            continue;
        }
        $parts = explode(':', $decl, 2);
        $prop = strtolower(trim($parts[0]));
        $v = trim($parts[1]);
        $allowProps = ['color', 'background-color', 'font-size', 'font-weight', 'font-style', 'text-align', 'text-decoration', 'line-height', 'margin', 'margin-top', 'margin-bottom', 'margin-left', 'margin-right', 'padding', 'padding-top', 'padding-bottom', 'padding-left', 'padding-right', 'border', 'border-radius', 'width', 'max-width', 'height', 'max-height'];
        if (!in_array($prop, $allowProps, true) || $v === '') {
            continue;
        }
        if (preg_match('/url\s*\(|expression|javascript|vbscript|@import|behavior|binding|\/\*|\*\//i', $v)) {
            continue;
        }
        if (!preg_match('/^[#%(),.\-\sa-z0-9]+$/i', $v)) {
            continue;
        }
        $safe[] = $prop . ':' . $v;
    }
    return implode(';', $safe);
}

/** 过滤首页弹窗公告富文本（DOM 白名单解析）：仅保留基础格式标签，移除脚本/事件/危险链接与样式 */
function sanitize_popup_html(string $html): string
{
    $html = trim($html);
    if ($html === '') {
        return '';
    }
    if (stripos($html, '<') === false) {
        return nl2br(e($html));
    }
    if (!class_exists('DOMDocument')) {
        return e(strip_tags($html));
    }
    $prev = libxml_use_internal_errors(true);
    $doc = new DOMDocument('1.0', 'UTF-8');
    $wrapped = '<?xml encoding="UTF-8"><div id="ys-popup-root">' . $html . '</div>';
    $loaded = $doc->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if (!$loaded) {
        return e(strip_tags($html));
    }
    $xpath = new DOMXPath($doc);
    $root = $xpath->query('//div[@id="ys-popup-root"]')->item(0);
    if (!$root) {
        return '';
    }
    $allowed = ['p', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'strike', 'span', 'div', 'font', 'ul', 'ol', 'li', 'a', 'h2', 'h3', 'h4', 'blockquote'];
    $dropTags = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'form', 'input', 'button', 'textarea', 'select', 'option', 'link', 'meta', 'base', 'noscript', 'template'];
    $walk = function (DOMNode $node) use (&$walk, $allowed, $dropTags) {
        $child = $node->firstChild;
        while ($child) {
            $next = $child->nextSibling;
            if ($child->nodeType === XML_ELEMENT_NODE) {
                $tag = strtolower($child->nodeName);
                if (in_array($tag, $dropTags, true)) {
                    $node->removeChild($child);
                } elseif (!in_array($tag, $allowed, true)) {
                    // 未知标签：先递归清理子节点，再去掉标签保留内容
                    $walk($child);
                    while ($child->firstChild) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);
                } else {
                    $attrNames = [];
                    foreach ($child->attributes as $a) {
                        $attrNames[] = $a->nodeName;
                    }
                    foreach ($attrNames as $an) {
                        $lname = strtolower($an);
                        $val = $child->getAttribute($an);
                        if (strpos($lname, 'on') === 0 || in_array($lname, ['id', 'class', 'contenteditable', 'srcset', 'formaction'], true)) {
                            $child->removeAttribute($an);
                            continue;
                        }
                        if ($lname === 'href') {
                            $u = trim(html_entity_decode($val, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                            $u = preg_replace('/[\x00-\x20]+/', '', $u);
                            $ok = $u !== ''
                                && !preg_match('/^(javascript|data|vbscript|file):/i', $u)
                                && (preg_match('#^(https?://|mailto:|tel:)#i', $u) || $u[0] === '#' || $u[0] === '/' || preg_match('#^[a-z0-9\-._~]+(/|\?|$)#i', $u));
                            if (!$ok) {
                                $child->setAttribute('href', '#');
                            } else {
                                $child->setAttribute('href', $u);
                            }
                            $child->setAttribute('rel', 'noopener noreferrer nofollow');
                        } elseif ($lname === 'target') {
                            if ($val !== '_blank') {
                                $child->removeAttribute($an);
                            } else {
                                $child->setAttribute('rel', 'noopener noreferrer nofollow');
                            }
                        } elseif ($lname === 'style') {
                            $safeCss = sanitize_inline_css($val);
                            if ($safeCss === '') {
                                $child->removeAttribute($an);
                            } else {
                                $child->setAttribute('style', $safeCss);
                            }
                        } elseif (!in_array($lname, ['title', 'color', 'size', 'face', 'align'], true)) {
                            $child->removeAttribute($an);
                        }
                    }
                    $walk($child);
                }
            } elseif ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE) {
                $node->removeChild($child);
            }
            $child = $next;
        }
    };
    $walk($root);
    $out = '';
    foreach ($root->childNodes as $c) {
        $out .= $doc->saveHTML($c);
    }
    return trim($out);
}

/* ---------------- 微信 / QQ / 支付宝 应用内打开拦截 ---------------- */

/** 应用内打开拦截是否开启（默认开启，后台「页面布局」可关闭） */
function app_lock_enabled(): bool
{
    return setting('app_lock_enable', '1') === '1';
}

/** 识别当前 UA 是否来自 微信 / QQ / 支付宝 内置浏览器，返回应用名称或空字符串 */
function app_in_app_browser(): string
{
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    if ($ua === '') {
        return '';
    }
    if (stripos($ua, 'MicroMessenger') !== false) {
        return '微信';
    }
    if (stripos($ua, 'AlipayClient') !== false) {
        return '支付宝';
    }
    if (preg_match('/\bQQ\//i', $ua) || stripos($ua, 'V1_AND_SQ') !== false) {
        return 'QQ';
    }
    return '';
}

/** 站点首页完整地址（兼容子目录部署） */
function site_home_url(): string
{
    $scheme = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) ? 'https' : 'http';
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    $base = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/index.php')));
    if ($base === '/' || $base === '.' || $base === '\\') {
        $base = '';
    }
    return $scheme . '://' . $host . rtrim($base, '/') . '/';
}

/* ---------------- 首页模块布局 ---------------- */

/** 首页默认模块顺序：顶部推荐位 → 热门推荐 → 最近更新 → 各顶级分类 */
function home_layout_default(): array
{
    $items = [
        ['type' => 'hero', 'show' => 1],
        ['type' => 'hot', 'show' => 1],
        ['type' => 'latest', 'show' => 1],
    ];
    foreach (category_tree() as $c) {
        $items[] = ['type' => 'category', 'id' => (int)$c['id'], 'show' => 1];
    }
    return $items;
}

/** 读取首页布局（含显示开关与顺序）；新建分类自动追加到末尾并默认显示 */
function home_layout_get(): array
{
    $saved = [];
    $raw = setting('home_layout', '');
    if ($raw === '') {
        return home_layout_default();
    }
    if ($raw !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            foreach ($decoded as $it) {
                if (!is_array($it) || empty($it['type'])) {
                    continue;
                }
                $type = (string)$it['type'];
                if (in_array($type, ['hero', 'hot', 'latest'], true)) {
                    $saved[] = ['type' => $type, 'show' => !empty($it['show']) ? 1 : 0];
                } elseif ($type === 'category') {
                    $id = (int)($it['id'] ?? 0);
                    if ($id > 0) {
                        $saved[] = ['type' => 'category', 'id' => $id, 'show' => !empty($it['show']) ? 1 : 0];
                    }
                }
            }
        }
    }
    $topCats = [];
    foreach (category_tree() as $c) {
        $topCats[(int)$c['id']] = true;
    }
    $result = [];
    $seenCore = [];
    $seenCats = [];
    foreach ($saved as $it) {
        if ($it['type'] === 'category') {
            $id = (int)$it['id'];
            if (!isset($topCats[$id]) || isset($seenCats[$id])) {
                continue;
            }
            $seenCats[$id] = true;
            $result[] = $it;
        } else {
            if (isset($seenCore[$it['type']])) {
                continue;
            }
            $seenCore[$it['type']] = true;
            $result[] = $it;
        }
    }
    // 历史/异常数据缺少基础模块时补回（默认显示）
    $prepend = [];
    foreach (['hero', 'hot', 'latest'] as $type) {
        if (!isset($seenCore[$type])) {
            $prepend[] = ['type' => $type, 'show' => 1];
        }
    }
    if ($prepend) {
        $result = array_merge($prepend, $result);
    }
    // 已保存过布局时，分类模块只显示显式添加的（未添加的需在后台「页面布局」用添加按钮加入）
    return $result;
}

/** 根据提交的模块 key 顺序与显示 key 生成标准首页布局数组 */
function home_layout_build(array $rawItems, array $showKeys): array
{
    $cores = ['hero', 'hot', 'latest'];
    $topIds = [];
    foreach (category_tree() as $c) {
        $topIds[(int)$c['id']] = true;
    }
    $layout = [];
    $seen = [];
    foreach ($rawItems as $key) {
        $key = (string)$key;
        if (in_array($key, $cores, true)) {
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $layout[] = ['type' => $key, 'show' => in_array($key, $showKeys, true) ? 1 : 0];
        } elseif (preg_match('/^cat:(\d+)$/', $key, $m)) {
            $id = (int)$m[1];
            if (!isset($topIds[$id]) || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $layout[] = ['type' => 'category', 'id' => $id, 'show' => in_array($key, $showKeys, true) ? 1 : 0];
        }
    }
    foreach ($cores as $type) {
        if (!isset($seen[$type])) {
            $layout[] = ['type' => $type, 'show' => in_array($type, $showKeys, true) ? 1 : 0];
        }
    }
    foreach (array_keys($topIds) as $id) {
        $key = 'cat:' . $id;
        if (!isset($seen[$key])) {
            $layout[] = ['type' => 'category', 'id' => $id, 'show' => in_array($key, $showKeys, true) ? 1 : 0];
        }
    }
    return $layout;
}

/** 首页模块显示名称 */
function home_module_label(array $item): string
{
    switch ((string)$item['type']) {
        case 'hero':
            return '顶部推荐位';
        case 'hot':
            return '热门推荐';
        case 'latest':
            return '最近更新';
        case 'category':
            return category_name((int)($item['id'] ?? 0)) ?: ('分类 #' . (int)($item['id'] ?? 0));
    }
    return '未知模块';
}

/* ---------------- 文本清洗 ---------------- */

function clean_text($str, int $max = 0): string
{
    $s = (string)$str;
    $s = strip_tags($s);
    $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $s = str_replace(["\r", "\n", "\t"], ' ', $s);
    $s = preg_replace('/\s+/u', ' ', $s);
    $s = trim($s);
    if ($max > 0 && mb_strlen($s) > $max) {
        $s = mb_substr($s, 0, $max);
    }
    return $s;
}

function clean_multi($str): string
{
    $s = (string)$str;
    // 保留段落换行的纯文本简介
    $s = preg_replace('#<\s*(script|style)[^>]*>.*?<\s*/\s*\1\s*>#is', '', $s);
    $s = str_ireplace(['<br>', '<br/>', '<br />', '</p>', '</div>'], "\n", $s);
    $s = strip_tags($s);
    $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $s = str_replace(["\r\n", "\r"], "\n", $s);
    $s = preg_replace('/[ \t]+/u', ' ', $s);
    $s = preg_replace('/\n{3,}/', "\n\n", $s);
    return trim($s);
}

function first_letter(string $name): string
{
    $first = mb_substr(trim($name), 0, 1);
    if ($first === '') {
        return '#';
    }
    $ord = mb_ord($first, 'UTF-8');
    if ($ord === false) {
        return '#';
    }
    if ($ord < 128) {
        $c = strtoupper($first);
        return preg_match('/[A-Z0-9]/', $c) ? $c : '#';
    }
    return '#';
}

function time_ago(int $ts): string
{
    if ($ts <= 0) {
        return '未知';
    }
    $diff = time() - $ts;
    if ($diff < 60) {
        return '刚刚';
    }
    if ($diff < 3600) {
        return floor($diff / 60) . ' 分钟前';
    }
    if ($diff < 86400) {
        return floor($diff / 3600) . ' 小时前';
    }
    if ($diff < 86400 * 30) {
        return floor($diff / 86400) . ' 天前';
    }
    return date('Y-m-d', $ts);
}

function fmt_time(int $ts): string
{
    return $ts > 0 ? date('Y-m-d H:i', $ts) : '-';
}

/* ---------------- 分类 ---------------- */

function all_categories(bool $refresh = false): array
{
    static $cats = null;
    if ($cats === null || $refresh) {
        $cats = db()->query('SELECT * FROM categories ORDER BY sort ASC, id ASC')->fetchAll();
    }
    return $cats;
}

/**
 * 输出阶梯式分类 <option> 列表：按父子层级深度缩进（全角空格 + └），用于后台所有分类下拉框
 * @param int    $selected      当前选中分类 ID
 * @param string $emptyLabel    首项文字（如「全部分类」「顶级分类」），为空则不输出首项
 * @param bool   $emptySelected 首项是否选中
 * @param int    $excludeId     排除的分类 ID（连同其子分类一起跳过，用于父级选择）
 */
function category_options_html(int $selected = 0, string $emptyLabel = '', bool $emptySelected = false, int $excludeId = 0): string
{
    $html = '';
    if ($emptyLabel !== '') {
        $html .= '<option value="0"' . ($emptySelected ? ' selected' : '') . '>' . e($emptyLabel) . '</option>';
    }
    $walk = function (array $nodes, int $depth) use (&$walk, &$html, $selected, $excludeId) {
        foreach ($nodes as $c) {
            $cid = (int)$c['id'];
            if ($excludeId > 0 && $cid === $excludeId) {
                continue; // 排除自身及其子分类
            }
            $prefix = $depth > 0 ? str_repeat('　', $depth) . '└ ' : '';
            $html .= '<option value="' . $cid . '"' . ($cid === $selected ? ' selected' : '') . '>' . $prefix . e($c['name']) . '</option>';
            if (!empty($c['children'])) {
                $walk($c['children'], $depth + 1);
            }
        }
    };
    $walk(category_tree(), 0);
    return $html;
}

function category_map(): array
{
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (all_categories() as $c) {
            $map[(int)$c['id']] = $c;
        }
    }
    return $map;
}

function category_name(int $id): string
{
    $map = category_map();
    return $map[$id]['name'] ?? '未分类';
}

function category_tree(): array
{
    $cats = all_categories();
    $byId = [];
    foreach ($cats as $c) {
        $c['children'] = [];
        $byId[(int)$c['id']] = $c;
    }
    $roots = [];
    foreach ($byId as $id => &$c) {
        $pid = (int)$c['parent_id'];
        if ($pid > 0 && isset($byId[$pid])) {
            $byId[$pid]['children'][] = &$c;
        } else {
            $roots[] = &$c;
        }
    }
    unset($c);
    return $roots;
}

/** 顶部导航分类：后台分类管理中勾选“顶部导航”的顶级分类 */
function nav_categories(): array
{
    $out = [];
    foreach (all_categories() as $c) {
        // 顶级分类与子分类均可显示在顶部导航（后台分类管理点击状态徽章切换）
        if ((int)($c['is_nav'] ?? 1) === 1) {
            $out[] = $c;
        }
    }
    return $out;
}

function category_with_children_ids(int $id): array
{
    $ids = [$id];
    foreach (all_categories() as $c) {
        if ((int)$c['parent_id'] === $id) {
            $ids[] = (int)$c['id'];
        }
    }
    return $ids;
}

/** 新建分类后，把该分类追加到所有限制分类权限的用户组（allowed_cats 为明确列表的组），避免普通会员默认看不到新分类 */
function category_append_to_restricted_groups(int $catId): void
{
    if ($catId <= 0) {
        return;
    }
    try {
        $pdo = db();
        $rows = $pdo->query('SELECT id, allowed_cats, is_guest FROM user_groups')->fetchAll();
        $st = $pdo->prepare('UPDATE user_groups SET allowed_cats = ? WHERE id = ?');
        foreach ($rows as $g) {
            // 游客组不自动追加新建分类：默认无权限即需登录观看，去留由管理员在用户组中手动勾选
            if ((int)($g['is_guest'] ?? 0) === 1) {
                continue;
            }
            $raw = trim((string)($g['allowed_cats'] ?? ''));
            if ($raw === '*' || $raw === '') {
                continue;
            }
            $ids = array_values(array_filter(array_map('intval', explode(',', $raw))));
            if (in_array($catId, $ids, true)) {
                continue;
            }
            $ids[] = $catId;
            $st->execute([implode(',', $ids), (int)$g['id']]);
        }
    } catch (Throwable $e) {
        // 忽略
    }
}

/** 分类自身 + 所有子孙分类 ID（递归，深度优先） */
function category_subtree_ids(int $id): array
{
    $byParent = [];
    foreach (all_categories() as $c) {
        $pid = (int)$c['parent_id'];
        $byParent[$pid][] = (int)$c['id'];
    }
    $out = [$id];
    $stack = [$id];
    $guard = 0;
    while ($stack && $guard++ < 500) {
        $cur = array_pop($stack);
        foreach ($byParent[$cur] ?? [] as $childId) {
            if (!in_array($childId, $out, true)) {
                $out[] = $childId;
                $stack[] = $childId;
            }
        }
    }
    return $out;
}

/** 各分类直接归属的影片数（按 videos.category_id 精确统计） */
function category_video_direct_counts(): array
{
    $out = [];
    try {
        foreach (db()->query('SELECT category_id, COUNT(*) AS n FROM videos FORCE INDEX (idx_cat_status_time) GROUP BY category_id') as $r) {
            $cid = (int)$r['category_id'];
            if ($cid > 0) {
                $out[$cid] = (int)$r['n'];
            }
        }
    } catch (Throwable $e) {
        // 忽略统计失败
    }
    return $out;
}

/** 各分类影片数（含自身 + 所有子孙分类的影片数汇总） */
function category_video_counts_inclusive(?array $direct = null): array
{
    if ($direct === null) {
        $direct = category_video_direct_counts();
    }
    $cats = all_categories();
    $byParent = [];
    foreach ($cats as $c) {
        $byParent[(int)$c['parent_id']][] = (int)$c['id'];
    }
    $memo = [];
    $calc = function (int $id) use (&$calc, &$memo, $direct, $byParent): int {
        if (isset($memo[$id])) {
            return $memo[$id];
        }
        $sum = (int)($direct[$id] ?? 0);
        $guard = 0;
        foreach ($byParent[$id] ?? [] as $childId) {
            if ($guard++ > 5000) {
                break;
            }
            $sum += $calc($childId);
        }
        return $memo[$id] = $sum;
    };
    $out = [];
    foreach ($cats as $c) {
        $cid = (int)$c['id'];
        $out[$cid] = $calc($cid);
    }
    return $out;
}

/**
 * 分批删除影片及其播放映射（video_map）
 * 大采集源可能有十万级影片，一次性 DELETE ... WHERE id IN (?,?...) 会占位符超限 / 内存暴涨 / 执行超时导致 500；
 * 这里按 500 条一批循环删除，调用方负责外层事务。
 */
function delete_videos_by_ids(PDO $pdo, array $ids, int $chunkSize = 500): int
{
    $n = 0;
    $chunkSize = max(1, $chunkSize);
    foreach (array_chunk($ids, $chunkSize) as $chunk) {
        $chunk = array_map('intval', $chunk);
        $ph = implode(',', array_fill(0, count($chunk), '?'));
        $pdo->prepare("DELETE FROM videos WHERE id IN ($ph)")->execute($chunk);
        $pdo->prepare("DELETE FROM video_map WHERE video_id IN ($ph)")->execute($chunk);
        $n += count($chunk);
    }
    return $n;
}

function categories_with_counts(): array
{
    $counts = [];
    foreach (db()->query('SELECT category_id, COUNT(*) AS n FROM videos WHERE status = 1 GROUP BY category_id') as $row) {
        $counts[(int)$row['category_id']] = (int)$row['n'];
    }
    $out = [];
    foreach (all_categories() as $c) {
        $cid = (int)$c['id'];
        $c['count'] = $counts[$cid] ?? 0;
        $out[] = $c;
    }
    return $out;
}

/* ---------------- 播放地址解析 ---------------- */

/**
 * 把 MacCMS 风格的 play_from/play_url 字符串拆成数组
 * @return array<int, array{from:string,url:string,server:string,note:string}>
 */
function split_play_fields(string $from, string $url, string $server = '', string $note = ''): array
{
    $froms = $from === '' ? [] : explode('$$$', $from);
    $urls = $url === '' ? [] : explode('$$$', $url);
    $servers = $server === '' ? [] : explode('$$$', $server);
    $notes = $note === '' ? [] : explode('$$$', $note);
    $out = [];
    foreach ($froms as $i => $f) {
        $f = trim($f);
        if ($f === '') {
            continue;
        }
        $out[] = [
            'from'   => $f,
            'url'    => (string)($urls[$i] ?? ''),
            'server' => (string)($servers[$i] ?? 'no'),
            'note'   => (string)($notes[$i] ?? ''),
        ];
    }
    return $out;
}

/**
 * @param array<int, array{from:string,url:string,server?:string,note?:string}> $groups
 * @return array{from:string,url:string,server:string,note:string}
 */
function join_play_fields(array $groups): array
{
    $f = $u = $s = $n = [];
    foreach ($groups as $g) {
        if (($g['from'] ?? '') === '') {
            continue;
        }
        $f[] = $g['from'];
        $u[] = $g['url'] ?? '';
        $s[] = $g['server'] ?? 'no';
        $n[] = $g['note'] ?? '';
    }
    return [
        'from'   => implode('$$$', $f),
        'url'    => implode('$$$', $u),
        'server' => implode('$$$', $s),
        'note'   => implode('$$$', $n),
    ];
}

/**
 * 解析单条线路的播放地址串（第1集$url#第2集$url）
 * @return array<int, array{name:string,url:string}>
 */
function parse_episodes(string $urlStr): array
{
    $eps = [];
    $urlStr = trim($urlStr);
    if ($urlStr === '') {
        return $eps;
    }
    foreach (explode('#', $urlStr) as $part) {
        $part = trim($part);
        if ($part === '') {
            continue;
        }
        $pos = strpos($part, '$');
        if ($pos === false) {
            $eps[] = ['name' => '正片', 'url' => $part];
        } else {
            $name = trim(substr($part, 0, $pos));
            $url = trim(substr($part, $pos + 1));
            $eps[] = ['name' => $name !== '' ? $name : '正片', 'url' => $url];
        }
    }
    return $eps;
}

/** 返回某视频的全部可用播放线路（含解析后的分集） */
function video_play_lines(array $video): array
{
    $playMap = play_source_map();
    $groups = split_play_fields(
        (string)$video['play_from'],
        (string)$video['play_url'],
        (string)$video['play_server'],
        (string)$video['play_note']
    );
    $lines = [];
    foreach ($groups as $g) {
        $eps = parse_episodes($g['url']);
        if (!$eps) {
            continue;
        }
        $code = $g['from'];
        $name = $playMap[$code]['name'] ?? $code;
        $lines[] = [
            'code'     => $code,
            'name'     => $name,
            'server'   => $g['server'],
            'note'     => $g['note'],
            'episodes' => $eps,
        ];
    }
    return $lines;
}

function play_source_map(bool $refresh = false): array
{
    static $map = null;
    if ($map === null || $refresh) {
        $map = [];
        foreach (db()->query('SELECT * FROM play_sources ORDER BY sort DESC, id ASC') as $row) {
            $map[$row['code']] = $row;
        }
    }
    return $map;
}

function ensure_play_source(string $code, string $name = ''): void
{
    $map = play_source_map();
    if (isset($map[$code])) {
        return;
    }
    $st = db()->prepare('INSERT IGNORE INTO play_sources(code, name, sort, status) VALUES(?, ?, 50, 1)');
    $st->execute([$code, $name !== '' ? $name : $code]);
    play_source_map(true);
}

/* ---------------- 海报 / 占位图 ---------------- */

function poster_url(?string $pic): string
{
    $pic = trim((string)$pic);
    if ($pic === '') {
        return asset('img/poster.svg');
    }
    if (strpos($pic, 'mac://') === 0) {
        $pic = 'http://' . substr($pic, 6);
    }
    if (preg_match('#^https?://#i', $pic)) {
        return $pic;
    }
    return asset('img/poster.svg');
}

/* ---------------- 分页 ---------------- */

function pagination_html(int $page, int $pagecount, array $query = [], string $path = ''): string
{
    if ($pagecount <= 1) {
        return '';
    }
    $page = max(1, min($page, $pagecount));
    $html = '<nav class="pagination" aria-label="分页">';
    $mk = function (int $p, string $label, string $cls = '') use ($query, $path) {
        $q = $query;
        if ($path === '' && isset($q['p'])) {
            $pageName = (string)$q['p'];
            unset($q['p']);
            $q['page'] = $p;
            $url = front_url($pageName, $q);
        } else {
            $q['page'] = $p;
            $url = build_url($path, $q);
        }
        return '<a class="' . $cls . '" href="' . e($url) . '">' . $label . '</a>';
    };
    if ($page > 1) {
        $html .= $mk($page - 1, '上一页');
    } else {
        $html .= '<span class="disabled">上一页</span>';
    }
    $start = max(1, $page - 2);
    $end = min($pagecount, $page + 2);
    if ($start > 1) {
        $html .= $mk(1, '1');
        if ($start > 2) {
            $html .= '<span class="ellipsis">…</span>';
        }
    }
    for ($i = $start; $i <= $end; $i++) {
        $html .= $mk($i, (string)$i, $i === $page ? 'active' : '');
    }
    if ($end < $pagecount) {
        if ($end < $pagecount - 1) {
            $html .= '<span class="ellipsis">…</span>';
        }
        $html .= $mk($pagecount, (string)$pagecount);
    }
    if ($page < $pagecount) {
        $html .= $mk($page + 1, '下一页');
    } else {
        $html .= '<span class="disabled">下一页</span>';
    }
    $html .= '<span class="total">共 ' . $pagecount . ' 页</span></nav>';
    return $html;
}

/**
 * 构造前台 URL（基于 index.php 的参数路由）
 */
function build_url(string $path = '', array $query = []): string
{
    $query = array_filter($query, static fn($v) => $v !== null && $v !== '');
    if ($path === '' || $path === 'home') {
        return '/' . ($query ? '?' . http_build_query($query) : '');
    }
    return '/' . ltrim($path, '/') . ($query ? '?' . http_build_query($query) : '');
}

function rewrite_enabled(): bool
{
    return setting('rewrite_enable', '1') === '1';
}

/** Nginx 伪静态规则（宝塔面板：网站 → 设置 → 伪静态） */
function rewrite_rules_nginx(): string
{
    return "# QianzhuliuwangCMS 伪静态规则（宝塔：网站 → 设置 → 伪静态，整段粘贴保存）\n"
        . "rewrite ^/list/([0-9]+)(?:-([0-9]+))?\\.html$ /index.php?p=category&id=$1&page=$2 last;\n"
        . "rewrite ^/detail/([0-9]+)\\.html$ /index.php?p=detail&id=$1 last;\n"
        . "rewrite ^/play/([0-9]+)(?:-([A-Za-z0-9_-]+)-([0-9]+))?\\.html$ /index.php?p=play&id=$1&from=$2&ep=$3 last;\n"
        . "rewrite ^/search\\.html$ /index.php?p=search last;\n"
        . "rewrite ^/login\\.html$ /index.php?p=login last;\n"
        . "rewrite ^/register\\.html$ /index.php?p=register last;\n"
        . "rewrite ^/logout\\.html$ /index.php?p=logout last;";
}

/** Apache .htaccess 伪静态规则（程序根目录已自带 .htaccess） */
function rewrite_rules_apache(): string
{
    return "<IfModule mod_rewrite.c>\n"
        . "RewriteEngine On\n"
        . "RewriteBase /\n"
        . "RewriteRule ^list/([0-9]+)(?:-([0-9]+))?\\.html$ index.php?p=category&id=$1&page=$2 [L,QSA]\n"
        . "RewriteRule ^detail/([0-9]+)\\.html$ index.php?p=detail&id=$1 [L,QSA]\n"
        . "RewriteRule ^play/([0-9]+)(?:-([A-Za-z0-9_-]+)-([0-9]+))?\\.html$ index.php?p=play&id=$1&from=$2&ep=$3 [L,QSA]\n"
        . "RewriteRule ^search\\.html$ index.php?p=search [L,QSA]\n"
        . "RewriteRule ^login\\.html$ index.php?p=login [L,QSA]\n"
        . "RewriteRule ^register\\.html$ index.php?p=register [L,QSA]\n"
        . "RewriteRule ^logout\\.html$ index.php?p=logout [L,QSA]\n"
        . "</IfModule>";
}

/**
 * 构造前台 URL：开启伪静态时输出 /detail/19.html、/play/19-lzm3u8-0.html 等静态地址；
 * 关闭时回退为 /index.php?p=... 参数路由
 */
function front_url(string $page, array $params = []): string
{
    if (rewrite_enabled()) {
        if ($page === 'home' || $page === '') {
            $qs = http_build_query($params);
            return '/' . ($qs !== '' ? '?' . $qs : '');
        }
        if ($page === 'category') {
            $id = (int)($params['id'] ?? 0);
            if ($id > 0) {
                $pageNo = max(1, (int)($params['page'] ?? 1));
                unset($params['id'], $params['page']);
                $qs = http_build_query($params);
                return '/list/' . $id . ($pageNo > 1 ? '-' . $pageNo : '') . '.html' . ($qs !== '' ? '?' . $qs : '');
            }
        } elseif ($page === 'detail') {
            $id = (int)($params['id'] ?? 0);
            if ($id > 0) {
                unset($params['id']);
                $qs = http_build_query($params);
                return '/detail/' . $id . '.html' . ($qs !== '' ? '?' . $qs : '');
            }
        } elseif ($page === 'play') {
            $id = (int)($params['id'] ?? 0);
            if ($id > 0) {
                $from = isset($params['from']) ? (string)$params['from'] : '';
                $ep = max(0, (int)($params['ep'] ?? 0));
                unset($params['id'], $params['from'], $params['ep']);
                if ($from !== '' && preg_match('/^[A-Za-z0-9_-]+$/', $from)) {
                    $qs = http_build_query($params);
                    return '/play/' . $id . '-' . $from . '-' . $ep . '.html' . ($qs !== '' ? '?' . $qs : '');
                }
                if ($ep > 0) {
                    $params['ep'] = $ep;
                }
                $qs = http_build_query($params);
                return '/play/' . $id . '.html' . ($qs !== '' ? '?' . $qs : '');
            }
        } elseif ($page === 'search') {
            $qs = http_build_query($params);
            return '/search.html' . ($qs !== '' ? '?' . $qs : '');
        } elseif (in_array($page, ['login', 'register', 'logout'], true)) {
            $qs = http_build_query($params);
            return '/' . $page . '.html' . ($qs !== '' ? '?' . $qs : '');
        }
    }
    $params = array_merge(['p' => $page], $params);
    return '/index.php?' . http_build_query($params);
}

/* ---------------- 数据读取辅助 ---------------- */

function find_video(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM videos WHERE id = ?');
    $st->execute([$id]);
    $v = $st->fetch();
    return $v ?: null;
}

function find_source(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM sources WHERE id = ?');
    $st->execute([$id]);
    $s = $st->fetch();
    return $s ?: null;
}

function find_category(int $id): ?array
{
    $map = category_map();
    return $map[$id] ?? null;
}

/* ---------------- 管理端小工具 ---------------- */

function admin_url(string $file = '', array $params = []): string
{
    $url = '/' . admin_entry() . '/' . ltrim($file, '/');
    return $params ? $url . '?' . http_build_query($params) : $url;
}

function old(string $key, string $default = ''): string
{
    return e($_POST[$key] ?? $default);
}

/* ---------------- 前台组件 ---------------- */

function video_card(array $v): string
{
    $id = (int)$v['id'];
    $name = e($v['name']);
    $pic = e(poster_url($v['pic'] ?? ''));
    $remarks = trim((string)($v['remarks'] ?? ''));
    $year = trim((string)($v['year'] ?? ''));
    $area = trim((string)($v['area'] ?? ''));
    $actor = trim((string)($v['actor'] ?? ''));
    $cat = e(category_name((int)($v['category_id'] ?? 0)));
    $score = (float)($v['score'] ?? 0);
    $hits = (int)($v['hits'] ?? 0);
    $lineCount = 0;
    if (!empty($v['play_from'])) {
        $lineCount = count(array_filter(explode('$$$', (string)$v['play_from']), static fn($x) => trim($x) !== ''));
    }

    // 简介 / 主演 / 默认文案，保证每张卡片都有内容填充
    $blurb = trim((string)($v['blurb'] ?? ''));
    if ($blurb === '') {
        $blurb = trim((string)($v['content'] ?? ''));
    }
    if ($blurb === '') {
        $blurb = $actor !== '' ? '主演：' . $actor : ('暂无简介 · ' . $cat . ($year !== '' ? ' / ' . $year : '') . ' 影片，点击查看播放线路。');
    }
    $blurb = e(mb_substr(str_replace(["\n", "\r"], ' ', $blurb), 0, 72));

    $metaBits = [];
    if ($year !== '') { $metaBits[] = $year; }
    if ($area !== '') { $metaBits[] = $area; }
    if ($remarks !== '') { $metaBits[] = $remarks; }

    $html = '<a class="card" href="' . e(front_url('detail', ['id' => $id])) . '" title="' . $name . '">';
    $html .= '<div class="card-poster">';
    $html .= '<img src="' . $pic . '" alt="' . $name . '" loading="lazy" referrerpolicy="no-referrer" onerror="this.onerror=null;this.src=\'' . asset('img/poster.svg') . '\'">';
    if ($remarks !== '') {
        $html .= '<span class="card-remarks">' . e($remarks) . '</span>';
    }
    if ($score > 0) {
        $html .= '<span class="card-score">' . e(number_format($score, 1)) . '</span>';
    }
    $html .= '<span class="card-play" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor"><path d="M8 5v14l11-7z"/></svg></span>';
    $html .= '</div>';
    $html .= '<div class="card-body">';
    $html .= '<div class="card-title">' . $name . '</div>';
    $html .= '<div class="card-meta"><span class="card-cat">' . $cat . '</span>' . ($metaBits ? '<span class="card-dot">·</span><span>' . e(implode(' · ', $metaBits)) . '</span>' : '') . '</div>';
    $html .= '<p class="card-blurb">' . $blurb . '</p>';
    $html .= '<div class="card-foot">';
    $html .= '<span class="card-hits"><svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>' . number_format($hits) . '</span>';
    if ($lineCount > 0) {
        $html .= '<span class="card-lines">' . $lineCount . ' 条线路</span>';
    }
    $html .= '<span class="card-go">查看详情 →</span>';
    $html .= '</div>';
    $html .= '</div>';
    $html .= '</a>';
    return $html;
}

function is_placeholder_pic(string $pic): bool
{
    return trim($pic) === '';
}


/**
 * 解析从采集站下载的苹果CMS播放器导出文件
 * 支持：Base64(JSON)、Base64(PHP序列化)、纯 JSON、PHP 序列化数组，以及以上内容的 URL 编码 / 1~2 层 Base64 组合
 * @return array{ok:bool,msg:string,encoding?:string,fields?:array{code:string,name:string,sort:int,status:int},extra?:array}
 */
function player_export_parse(string $raw): array
{
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
    $raw = trim($raw);
    if ($raw === '') {
        return ['ok' => false, 'msg' => '文件内容为空'];
    }
    if (strlen($raw) > 512 * 1024) {
        return ['ok' => false, 'msg' => '文件过大（超过 512KB），不像播放器配置文件'];
    }

    $candidates = [['明文', $raw]];
    // URL 解码候选
    $urldec = rawurldecode($raw);
    if ($urldec !== $raw) {
        $candidates[] = ['URL 编码', $urldec];
    }
    // Base64 候选（1~2 层，兼容 URL-safe 与缺失补齐）
    $inputs = [$raw, $urldec];
    foreach ($inputs as $base) {
        $cur = $base;
        for ($depth = 1; $depth <= 2; $depth++) {
            $b = preg_replace('/\s+/', '', $cur);
            if ($b === '' || !preg_match('#^[A-Za-z0-9+/=_-]+$#', $b)) {
                break;
            }
            $b = strtr($b, '-_', '+/');
            if (strlen($b) % 4 !== 0) {
                $b .= str_repeat('=', 4 - strlen($b) % 4);
            }
            $dec = base64_decode($b, true);
            if ($dec === false || $dec === '') {
                break;
            }
            $candidates[] = [($depth === 1 ? 'Base64' : 'Base64×2'), $dec];
            $cur = $dec;
        }
    }

    $seen = [];
    foreach ($candidates as $pair) {
        [$enc, $text] = $pair;
        $text = trim($text);
        if ($text === '' || isset($seen[$text])) {
            continue;
        }
        $seen[$text] = true;
        $data = null;
        $kind = '';

        // JSON
        if ($text[0] === '{' || $text[0] === '[') {
            $j = json_decode($text, true);
            if (is_array($j)) {
                $data = $j;
                $kind = 'JSON';
            }
        }
        // PHP 序列化数组
        if ($data === null && preg_match('/^a:\d+:/', $text)) {
            $u = @unserialize($text, ['allowed_classes' => false]);
            if (is_array($u)) {
                $data = $u;
                $kind = 'PHP 序列化';
            }
        }
        if ($data === null) {
            continue;
        }
        // 有些导出把播放器数组再包一层（如 ['list'=>[...]] 或 [0=>[...]]）
        if (isset($data['list']) && is_array($data['list'])) {
            $data = $data['list'];
        }
        if (isset($data[0]) && is_array($data[0]) && !isset($data['from'])) {
            $data = $data[0];
        }

        $from = '';
        foreach (['from', 'flag', 'player', 'id', 'code'] as $key) {
            if (!isset($data[$key]) || !is_scalar($data[$key])) {
                continue;
            }
            $v = trim((string)$data[$key]);
            if ($key === 'code' && strlen($v) > 30) {
                continue; // MacPlayer.Html=... 播放器模板，不是编码
            }
            if ($key === 'id' && (ctype_digit($v) || strlen($v) < 2)) {
                continue;
            }
            if (preg_match('/^[A-Za-z0-9_\-]{2,30}$/', $v)) {
                $from = $v;
                break;
            }
        }

        $name = '';
        foreach (['show', 'name', 'title', 'tip'] as $key) {
            if (isset($data[$key]) && is_scalar($data[$key]) && trim((string)$data[$key]) !== '') {
                $name = clean_text((string)$data[$key], 40);
                break;
            }
        }
        if ($from === '' && $name === '') {
            continue;
        }
        if ($from === '') {
            $from = preg_replace('/[^A-Za-z0-9_\-]/', '', $name);
        }
        if ($from === '') {
            continue;
        }
        if ($name === '') {
            $name = $from;
        }

        $sort = 50;
        if (isset($data['sort']) && is_numeric($data['sort'])) {
            $sort = (int)$data['sort'];
            $sort = max(-9999, min(9999, $sort));
        }
        $status = 1;
        if (isset($data['status'])) {
            $st = is_string($data['status']) ? trim($data['status']) : $data['status'];
            $status = ((string)$st === '1' || $st === true) ? 1 : 0;
        }
        $extra = [];
        foreach (['des' => '描述', 'parse' => '解析地址', 'tip' => '提示'] as $k => $label) {
            if (isset($data[$k]) && is_scalar($data[$k]) && trim((string)$data[$k]) !== '') {
                $extra[$label] = clean_text((string)$data[$k], 80);
            }
        }

        $encLabel = $enc . ($enc === '明文' ? '' : ' → ') . $kind;
        return [
            'ok' => true,
            'msg' => "识别成功（编码：{$encLabel}）",
            'encoding' => $encLabel,
            'fields' => ['code' => $from, 'name' => $name, 'sort' => $sort, 'status' => $status],
            'extra' => $extra,
        ];
    }

    return ['ok' => false, 'msg' => '无法识别该文件的编码格式，请确认是从苹果CMS / 采集站下载的播放器导出文件（.txt / .json）'];
}

/* ---------------- 登录 / 注册 防爆破限流 ---------------- */

/** 限流配置：[窗口内最大失败次数, 统计窗口秒, 锁定时长秒] */
function login_throttle_conf(string $kind): array
{
    $map = [
        'admin'    => [5, 900, 900],
        'user'     => [10, 900, 600],
        'register' => [15, 3600, 1800],
    ];
    return $map[$kind] ?? [10, 900, 600];
}

/** 限流键：按来源 IP + （IP+账号）组合，避免被单一账号锁定导致拒绝服务 */
function login_throttle_keys(string $kind, string $account = ''): array
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $keys = [$kind . ':ip:' . sha1($ip)];
    $account = strtolower(trim($account));
    if ($account !== '') {
        $keys[] = $kind . ':ipacct:' . sha1($ip . '|' . $account);
    }
    return $keys;
}

/** 当前是否被限流：返回剩余锁定秒数（0 = 未锁定） */
function login_throttle_blocked_for(string $kind, string $account = ''): int
{
    try {
        $keys = login_throttle_keys($kind, $account);
        $ph = implode(',', array_fill(0, count($keys), '?'));
        $st = db()->prepare("SELECT locked_until FROM login_attempts WHERE k IN ($ph)");
        $st->execute($keys);
        $now = time();
        $wait = 0;
        foreach ($st->fetchAll() as $r) {
            $lu = (int)$r['locked_until'];
            if ($lu > $now) {
                $wait = max($wait, $lu - $now);
            }
        }
        return $wait;
    } catch (Throwable $e) {
        return 0;
    }
}

/** 记录一次失败（达到阈值后自动锁定） */
function login_throttle_fail(string $kind, string $account = ''): void
{
    try {
        [$max, $window, $lock] = login_throttle_conf($kind);
        $pdo = db();
        $now = time();
        foreach (login_throttle_keys($kind, $account) as $key) {
            $st = $pdo->prepare('SELECT attempts, first_at, locked_until FROM login_attempts WHERE k = ?');
            $st->execute([$key]);
            $r = $st->fetch();
            if ($r && (int)$r['locked_until'] <= $now && ($now - (int)$r['first_at']) > $window) {
                $pdo->prepare('DELETE FROM login_attempts WHERE k = ?')->execute([$key]);
                $r = false;
            }
            if ($r) {
                $att = (int)$r['attempts'] + 1;
                $first = (int)$r['first_at'];
                $locked = (int)$r['locked_until'];
                if ($att >= $max) {
                    $locked = $now + $lock;
                    $att = 0;
                    $first = $now;
                }
                $pdo->prepare('UPDATE login_attempts SET attempts = ?, first_at = ?, locked_until = ?, updated_at = ? WHERE k = ?')
                    ->execute([$att, $first, $locked, $now, $key]);
            } else {
                $pdo->prepare('INSERT INTO login_attempts(k, attempts, first_at, locked_until, updated_at) VALUES(?,?,?,?,?)')
                    ->execute([$key, 1, $now, 0, $now]);
            }
        }
    } catch (Throwable $e) {
        // 限流表异常不影响正常登录流程
    }
}

/** 登录成功后清除该 IP / 账号的失败记录 */
function login_throttle_clear(string $kind, string $account = ''): void
{
    try {
        $keys = login_throttle_keys($kind, $account);
        $ph = implode(',', array_fill(0, count($keys), '?'));
        db()->prepare("DELETE FROM login_attempts WHERE k IN ($ph)")->execute($keys);
    } catch (Throwable $e) {
    }
}

/** 仅允许站内相对路径跳转（防止开放重定向） */
function safe_local_path(string $path, string $fallback = '/'): string
{
    $path = trim($path);
    if ($path === '' || $path[0] !== '/' || (isset($path[1]) && $path[1] === '/') || strpos($path, '\\') !== false || preg_match('/[\r\n]/', $path)) {
        return $fallback;
    }
    return $path;
}

/* ---------------- 影片搜索条件（全文索引加速） ---------------- */

/** 检查 search 全文索引是否可用（每请求只查一次） */
function video_search_fulltext_ready(): bool
{
    static $ready = null;
    if ($ready === null) {
        try {
            $st = db()->query("SHOW INDEX FROM videos WHERE Key_name = 'ft_search'");
            $ready = (bool)$st->fetch();
        } catch (Throwable $e) {
            $ready = false;
        }
    }
    return $ready;
}

/**
 * 构造影片关键词搜索条件：
 *  - 关键词 >= 2 字且 ft_search 全文索引可用：走 MATCH ... AGAINST 布尔短语匹配（ngram，毫秒级）
 *  - 其余情况（单字 / 索引不可用）：回退 LIKE 模糊匹配
 * 返回值：['sql' => 条件 SQL（含 ? 占位符）, 'params' => 参数数组, 'mode' => 'fulltext'|'like']
 */
function video_search_sql(string $wd): array
{
    $wd = trim($wd);
    $term = preg_replace('/[+\-><()~*"@\\\\]+/u', ' ', $wd);
    $term = trim(preg_replace('/\s+/u', ' ', (string)$term));
    if ($term !== '' && mb_strlen($term, 'UTF-8') >= 2 && video_search_fulltext_ready()) {
        return [
            'sql'    => 'MATCH(name, actor, director) AGAINST (? IN BOOLEAN MODE)',
            'params' => ['"' . $term . '"'],
            'mode'   => 'fulltext',
        ];
    }
    $like = '%' . str_replace(['%', '_'], [' ', ' '], $wd) . '%';
    return [
        'sql'    => '(name LIKE ? OR actor LIKE ? OR director LIKE ?)',
        'params' => [$like, $like, $like],
        'mode'   => 'like',
    ];
}

/* ---------------- 后台统计 / 列表缓存（避免大表重复全表扫描） ---------------- */

function stats_cache_path(string $key): string
{
    return DATA_PATH . '/stats_' . preg_replace('/[^a-z0-9_]/', '', $key) . '.json';
}

function stats_cache_get(string $key): ?array
{
    $file = stats_cache_path($key);
    if (!is_file($file)) {
        return null;
    }
    $raw = @file_get_contents($file);
    if ($raw === false || $raw === '') {
        return null;
    }
    $j = json_decode($raw, true);
    return is_array($j) && array_key_exists('data', $j) ? $j : null;
}

function stats_cache_set(string $key, $data): void
{
    $file = stats_cache_path($key);
    $tmp = $file . '.' . getmypid() . '.tmp';
    $json = json_encode(['ts' => time(), 'data' => $data], JSON_UNESCAPED_UNICODE);
    if (@file_put_contents($tmp, $json, LOCK_EX) !== false) {
        @rename($tmp, $file);
    } else {
        @unlink($tmp);
    }
}

/** 计算指定的后台缓存数据（仅允许白名单 key） */
function admin_stats_compute(string $key): ?array
{
    try {
        $pdo = db();
        if ($key === 'source_video_counts') {
            $out = [];
            foreach ($pdo->query('SELECT source_id, COUNT(*) AS n FROM video_map GROUP BY source_id') as $r) {
                $out[(int)$r['source_id']] = (int)$r['n'];
            }
            return $out;
        }
        if ($key === 'category_video_direct_counts') {
            $out = [];
            foreach ($pdo->query('SELECT category_id, COUNT(*) AS n FROM videos FORCE INDEX (idx_cat_status_time) GROUP BY category_id') as $r) {
                $cid = (int)$r['category_id'];
                if ($cid > 0) {
                    $out[$cid] = (int)$r['n'];
                }
            }
            return $out;
        }
        if ($key === 'play_source_counts') {
            $codes = $pdo->query('SELECT code FROM play_sources ORDER BY sort DESC, id ASC')->fetchAll(PDO::FETCH_COLUMN);
            if (!$codes) {
                return [];
            }
            $selects = [];
            $params = [];
            foreach ($codes as $i => $code) {
                $selects[] = 'SUM(play_from LIKE ?) AS c' . $i;
                $params[] = '%' . (string)$code . '%';
            }
            $st = $pdo->prepare('SELECT ' . implode(', ', $selects) . " FROM videos WHERE play_from <> ''");
            $st->execute($params);
            $row = $st->fetch(PDO::FETCH_NUM) ?: [];
            $out = [];
            foreach ($codes as $i => $code) {
                $out[(string)$code] = (int)($row[$i] ?? 0);
            }
            return $out;
        }
        if ($key === 'dashboard') {
            $today = strtotime('today');
            $out = [];
            $out['video_total'] = (int)$pdo->query('SELECT COUNT(*) FROM videos')->fetchColumn();
            $out['video_pub'] = (int)$pdo->query('SELECT COUNT(*) FROM videos WHERE status = 1')->fetchColumn();
            $st = $pdo->prepare('SELECT COUNT(*) FROM videos WHERE time_add >= ?');
            $st->execute([$today]);
            $out['today_added'] = (int)$st->fetchColumn();
            $out['cat_total'] = (int)$pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
            $out['src_total'] = (int)$pdo->query('SELECT COUNT(*) FROM sources')->fetchColumn();
            $out['src_on'] = (int)$pdo->query('SELECT COUNT(*) FROM sources WHERE status = 1')->fetchColumn();
            $st = $pdo->prepare('SELECT COUNT(*) FROM collect_logs WHERE created_at >= ?');
            $st->execute([$today]);
            $out['today_logs'] = (int)$st->fetchColumn();
            $st = $pdo->prepare('SELECT COALESCE(SUM(added + updated), 0) FROM collect_logs WHERE created_at >= ?');
            $st->execute([$today]);
            $out['today_collected'] = (int)$st->fetchColumn();
            $out['unbound'] = (int)$pdo->query('SELECT COUNT(*) FROM source_categories WHERE local_category_id = 0')->fetchColumn();
            $out['play_sources'] = (int)$pdo->query('SELECT COUNT(*) FROM play_sources')->fetchColumn();
            return $out;
        }
    } catch (Throwable $e) {
        error_log('[admin_stats_compute] ' . $key . ': ' . $e->getMessage());
    }
    return null;
}

/** 读取后台缓存；过期时返回旧数据并标记稍后异步刷新，缓存不存在时同步计算一次 */
function admin_stats_cached(string $key, int $ttl): array
{
    $c = stats_cache_get($key);
    if ($c !== null) {
        if (time() - (int)($c['ts'] ?? 0) >= $ttl) {
            $GLOBALS['admin_stale_stats'][$key] = true;
        }
        return is_array($c['data'] ?? null) ? $c['data'] : [];
    }
    $data = admin_stats_compute($key);
    if ($data === null) {
        return [];
    }
    stats_cache_set($key, $data);
    return $data;
}

function admin_stats_refresh(string $key): bool
{
    if (!in_array($key, ['dashboard', 'source_video_counts', 'play_source_counts', 'category_video_direct_counts'], true)) {
        return false;
    }
    $data = admin_stats_compute($key);
    if ($data === null) {
        return false;
    }
    stats_cache_set($key, $data);
    return true;
}
