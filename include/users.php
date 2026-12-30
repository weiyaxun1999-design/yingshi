<?php
/**
 * 前台用户体系：注册 / 登录 / 单设备会话 / 用户组分类权限
 * 与后台管理员完全隔离：后台使用 PHP Session 的 admin_id，前台用户使用独立 Cookie ys_user + 数据库令牌
 */
declare(strict_types=1);

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
function user_login_days(): int
{
    $d = (int)setting('user_login_days', '30');
    return ($d >= 1 && $d <= 365) ? $d : 30;
}

function user_is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function user_client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 60);
}

/* ---------------- 密码明文（后台用户编辑页查看 / 修改用） ---------------- */

/** 明文加密密钥：首次使用时随机生成并保存到 data/secret.key（web 不可直接访问） */
function user_secret_key(): string
{
    static $key = null;
    if ($key !== null) {
        return $key;
    }
    $file = DATA_PATH . '/secret.key';
    $raw = is_file($file) ? trim((string)@file_get_contents($file)) : '';
    if (strlen($raw) < 32) {
        if (!is_dir(DATA_PATH)) {
            @mkdir(DATA_PATH, 0755, true);
        }
        $raw = bin2hex(random_bytes(32));
        @file_put_contents($file, $raw, LOCK_EX);
        @chmod($file, 0600);
    }
    $key = hash('sha256', $raw, true);
    return $key;
}

/** 保存密码明文：AES-256-GCM 加密后入库，返回待写入 password_plain 的字符串 */
function user_password_plain_store(string $plain): string
{
    if ($plain === '' || !function_exists('openssl_encrypt')) {
        return '';
    }
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', user_secret_key(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) {
        return '';
    }
    return 'enc1:' . base64_encode($iv . $tag . $cipher);
}

/** 读取密码明文：旧数据未记录或解密失败返回空串 */
function user_password_plain_read(string $stored): string
{
    if (strpos($stored, 'enc1:') !== 0 || !function_exists('openssl_decrypt')) {
        return '';
    }
    $bin = base64_decode(substr($stored, 5), true);
    if ($bin === false || strlen($bin) < 28) {
        return '';
    }
    $iv = substr($bin, 0, 12);
    $tag = substr($bin, 12, 16);
    $cipher = substr($bin, 28);
    $plain = openssl_decrypt($cipher, 'aes-256-gcm', user_secret_key(), OPENSSL_RAW_DATA, $iv, $tag);
    return $plain === false ? '' : $plain;
}

/* ---------------- 用户组 ---------------- */

function user_groups(bool $refresh = false): array
{
    static $rows = null;
    if ($rows === null || $refresh) {
        $rows = db()->query('SELECT * FROM user_groups ORDER BY is_guest DESC, id ASC')->fetchAll();
    }
    return $rows;
}

function user_group_find(int $id): ?array
{
    foreach (user_groups(true) as $g) {
        if ((int)$g['id'] === $id) {
            return $g;
        }
    }
    return null;
}

function default_user_group(): ?array
{
    foreach (user_groups() as $g) {
        if ((int)($g['is_guest'] ?? 0) === 1) {
            continue;
        }
        if ((int)$g['is_default'] === 1) {
            return $g;
        }
    }
    foreach (user_groups() as $g) {
        if ((int)($g['is_guest'] ?? 0) !== 1) {
            return $g;
        }
    }
    return null;
}

/** 用户组允许的分类集合：null 表示全部分类；数组表示允许的分类 ID 列表 */
function group_allowed_set(?array $group): ?array
{
    if (!$group) {
        return [];
    }
    $raw = trim((string)($group['allowed_cats'] ?? ''));
    if ($raw === '' || $raw === '*') {
        return null;
    }
    $ids = [];
    foreach (explode(',', $raw) as $x) {
        $x = (int)trim($x);
        if ($x > 0) {
            $ids[$x] = $x;
        }
    }
    return array_values($ids);
}

function group_allows_category(?array $group, int $catId): bool
{
    $set = group_allowed_set($group);
    if ($set === null) {
        return true;
    }
    return in_array($catId, $set, true);
}

/* ---------------- 游客用户组（未登录访客） ---------------- */

/** 游客用户组（is_guest = 1）：未登录访客按此组的可观看分类判断播放是否需要登录 */
function guest_user_group(): ?array
{
    static $guest = false;
    if ($guest === false) {
        $guest = null;
        foreach (user_groups() as $g) {
            if ((int)($g['is_guest'] ?? 0) === 1) {
                $guest = $g;
                break;
            }
        }
    }
    return $guest;
}

/** 是否允许游客访问除播放页外的内容（首页 / 分类 / 搜索 / 详情）；关闭后未登录访问任何内容都需先登录 */
function guest_browse_allowed(): bool
{
    $group = guest_user_group();
    if (!$group) {
        return true;
    }
    return (int)($group['guest_browse'] ?? 1) === 1;
}

/** 未登录访客是否可直接观看指定分类：需允许游客浏览，且游客组勾选了该分类或其上级分类，否则需要登录 */
function guest_can_watch_category(int $catId): bool
{
    if ($catId <= 0) {
        return false;
    }
    $group = guest_user_group();
    if (!$group || !guest_browse_allowed()) {
        return false;
    }
    $set = group_allowed_set($group);
    if ($set === null) {
        return true;
    }
    if (!$set) {
        return false;
    }
    if (in_array($catId, $set, true)) {
        return true;
    }
    $cur = $catId;
    for ($i = 0; $i < 20 && $cur > 0; $i++) {
        $c = find_category($cur);
        if (!$c) {
            break;
        }
        $cur = (int)$c['parent_id'];
        if ($cur > 0 && in_array($cur, $set, true)) {
            return true;
        }
    }
    return false;
}

/* ---------------- 当前登录用户 ---------------- */

function user_cache_reset(): void
{
    unset($GLOBALS['__ys_user']);
    unset($GLOBALS['__ys_user_loaded']);
}

/** 校验前台用户账号密码并返回登录结果（不写会话）：['ok'=>bool,'error'=>string,'user'=>?array] */
function user_authenticate(string $username, string $password): array
{
    $username = trim($username);
    if ($username === '' || $password === '') {
        return ['ok' => false, 'error' => '请输入用户名和密码', 'user' => null];
    }
    $st = db()->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
    $st->execute([$username]);
    $u = $st->fetch();
    if (!$u || !password_verify($password, (string)$u['password_hash'])) {
        return ['ok' => false, 'error' => '用户名或密码错误', 'user' => null];
    }
    if ((int)$u['status'] !== 1) {
        return ['ok' => false, 'error' => '该账号已被禁用，请联系管理员', 'user' => null];
    }
    if (user_is_expired($u)) {
        return ['ok' => false, 'error' => '该账号已到期，请联系管理员续期', 'user' => null];
    }
    return ['ok' => true, 'error' => '', 'user' => $u];
}

/** 新用户默认账号到期时间：一年后（按自然年） */
function user_expiry_default(): int
{
    return (int)strtotime('+1 year');
}

/** 账号是否已到期（expires_at = 0 视为不限制） */
function user_is_expired(array $u): bool
{
    $exp = (int)($u['expires_at'] ?? 0);
    return $exp > 0 && $exp <= time();
}

function current_user(): ?array
{
    if (!empty($GLOBALS['__ys_user_loaded'])) {
        return $GLOBALS['__ys_user'] ?? null;
    }
    $GLOBALS['__ys_user_loaded'] = true;
    $GLOBALS['__ys_user'] = null;

    $raw = $_COOKIE['ys_user'] ?? '';
    if (!is_string($raw) || strpos($raw, ':') === false) {
        return null;
    }
    [$id, $token] = explode(':', $raw, 2);
    $id = (int)$id;
    $token = trim($token);
    if ($id <= 0 || strlen($token) < 32) {
        return null;
    }
    $hash = hash('sha256', $token);
    // 会话表校验：令牌被移除（超出设备数被顶掉 / 退出 / 强制下线）即失效
    $st = db()->prepare('SELECT * FROM user_sessions WHERE token_hash = ? AND user_id = ? AND expires_at > ? LIMIT 1');
    $st->execute([$hash, $id, time()]);
    $sess = $st->fetch();
    if (!$sess) {
        return null;
    }
    $st = db()->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row || (int)$row['status'] !== 1 || user_is_expired($row)) {
        return null;
    }
    $row['session_id'] = (int)$sess['id'];
    $row['session_expires'] = (int)$sess['expires_at'];
    $group = user_group_find((int)$row['group_id']) ?: default_user_group();
    $row['group'] = $group;
    $row['group_name'] = (string)($group['name'] ?? '普通用户');
    $GLOBALS['__ys_user'] = $row;
    return $row;
}

function user_set_auth_cookie(string $value, int $expires): void
{
    if (PHP_VERSION_ID >= 70300) {
        setcookie('ys_user', $value, [
            'expires'  => $expires,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => user_is_https(),
        ]);
    } else {
        setcookie('ys_user', $value, $expires, '/', '', user_is_https(), true);
    }
}

/** 用户当前有效登录设备数 */
function user_active_session_count(int $userId): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM user_sessions WHERE user_id = ? AND expires_at > ?');
    $st->execute([$userId, time()]);
    return (int)$st->fetchColumn();
}

/**
 * 登录：创建新会话，并按用户「最大登录设备数」淘汰最早登录的会话（默认 2 台）
 * 例如上限 1 时，新设备登录后原设备立即失效；上限 2 时最多保留最新的 2 台设备。
 */
function user_login_session(array $user): void
{
    $pdo = db();
    $uid = (int)$user['id'];
    $token = bin2hex(random_bytes(32));
    $expires = time() + user_login_days() * 86400;

    // 清理该用户已过期会话
    $pdo->prepare('DELETE FROM user_sessions WHERE user_id = ? AND expires_at <= ?')->execute([$uid, time()]);

    $st = $pdo->prepare('SELECT max_devices FROM users WHERE id = ?');
    $st->execute([$uid]);
    $maxDevices = (int)$st->fetchColumn();
    if ($maxDevices < 1) {
        $maxDevices = 1;
    }

    // 超出上限时，从最早登录的会话开始移除，保留最新的 $maxDevices-1 个 + 本次新会话
    $st = $pdo->prepare('SELECT id FROM user_sessions WHERE user_id = ? AND expires_at > ? ORDER BY created_at ASC, id ASC');
    $st->execute([$uid, time()]);
    $active = $st->fetchAll(PDO::FETCH_COLUMN);
    $needRemove = count($active) - ($maxDevices - 1);
    if ($needRemove > 0) {
        $remove = array_slice($active, 0, $needRemove);
        $ph = implode(',', array_fill(0, count($remove), '?'));
        $pdo->prepare("DELETE FROM user_sessions WHERE id IN ($ph)")->execute(array_map('intval', $remove));
    }

    $pdo->prepare('INSERT INTO user_sessions(user_id, token_hash, ip, ua, created_at, expires_at) VALUES(?,?,?,?,?,?)')
        ->execute([$uid, hash('sha256', $token), user_client_ip(), mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 240), time(), $expires]);

    // 兼容旧字段记录最近一次登录信息，并清空历史单令牌字段
    $pdo->prepare('UPDATE users SET token_hash = "", token_expires = 0, last_login_at = ?, last_login_ip = ?, last_login_ua = ?, updated_at = ? WHERE id = ?')
        ->execute([time(), user_client_ip(), mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 240), time(), $uid]);

    user_set_auth_cookie($uid . ':' . $token, $expires);
    $_COOKIE['ys_user'] = $uid . ':' . $token;
    user_cache_reset();
}

/** 退出当前设备（只移除本设备的会话，其他设备不受影响） */
function user_logout_session(): void
{
    $raw = $_COOKIE['ys_user'] ?? '';
    if (is_string($raw) && strpos($raw, ':') !== false) {
        [, $token] = explode(':', $raw, 2);
        $token = trim($token);
        if ($token !== '') {
            db()->prepare('DELETE FROM user_sessions WHERE token_hash = ?')->execute([hash('sha256', $token)]);
        }
    }
    user_set_auth_cookie('', time() - 86400);
    unset($_COOKIE['ys_user']);
    user_cache_reset();
}

/** 强制下线某个用户的所有设备 */
function user_kick(int $userId): void
{
    db()->prepare('DELETE FROM user_sessions WHERE user_id = ?')->execute([$userId]);
    db()->prepare('UPDATE users SET token_hash = "", token_expires = 0, updated_at = ? WHERE id = ?')
        ->execute([time(), $userId]);
}

/**
 * 解析 User-Agent 得到设备类型 / 系统 / 浏览器，用于后台「登录设备」展示
 * 返回 ['type' => 手机|平板|电脑|未知设备, 'os' => ..., 'browser' => ..., 'label' => '电脑 · Windows 10/11 · Chrome']
 */
function user_device_info(string $ua): array
{
    $ua = trim($ua);
    $type = '未知设备';
    $os = '';
    $browser = '';
    if ($ua !== '') {
        if (preg_match('/HarmonyOS|OpenHarmony/i', $ua)) {
            $type = '手机';
            $os = 'HarmonyOS';
        } elseif (preg_match('/iPad/i', $ua)) {
            $type = '平板';
            $os = 'iPadOS';
        } elseif (preg_match('/iPhone/i', $ua)) {
            $type = '手机';
            $os = 'iOS';
        } elseif (preg_match('/Android/i', $ua)) {
            $type = preg_match('/Mobile/i', $ua) ? '手机' : '平板';
            $os = 'Android';
        } elseif (preg_match('/Windows NT 10/i', $ua)) {
            $type = '电脑';
            $os = 'Windows 10/11';
        } elseif (preg_match('/Windows NT 6\.3/i', $ua)) {
            $type = '电脑';
            $os = 'Windows 8.1';
        } elseif (preg_match('/Windows NT 6\.1/i', $ua)) {
            $type = '电脑';
            $os = 'Windows 7';
        } elseif (preg_match('/Windows/i', $ua)) {
            $type = '电脑';
            $os = 'Windows';
        } elseif (preg_match('/Macintosh|Mac OS X/i', $ua)) {
            $type = '电脑';
            $os = 'macOS';
        } elseif (preg_match('/Linux/i', $ua)) {
            $type = '电脑';
            $os = 'Linux';
        }
        // 浏览器：内置浏览器 UA 普遍同时带 Chrome / Safari，需先匹配
        if (preg_match('/MicroMessenger/i', $ua)) {
            $browser = '微信';
        } elseif (preg_match('/QQ\//i', $ua)) {
            $browser = 'QQ';
        } elseif (preg_match('/UCBrowser/i', $ua)) {
            $browser = 'UC浏览器';
        } elseif (preg_match('/Quark/i', $ua)) {
            $browser = '夸克';
        } elseif (preg_match('/Edg\//i', $ua) || preg_match('/Edge\//i', $ua)) {
            $browser = 'Edge';
        } elseif (preg_match('/OPR\/|Opera/i', $ua)) {
            $browser = 'Opera';
        } elseif (preg_match('/Firefox/i', $ua)) {
            $browser = 'Firefox';
        } elseif (preg_match('/Chrome\//i', $ua)) {
            $browser = 'Chrome';
        } elseif (preg_match('/Safari/i', $ua)) {
            $browser = 'Safari';
        } elseif (preg_match('/MSIE|Trident/i', $ua)) {
            $browser = 'IE';
        }
    }
    $parts = array_values(array_filter([$type, $os, $browser], static fn($s) => $s !== ''));
    return ['type' => $type, 'os' => $os, 'browser' => $browser, 'label' => implode(' · ', $parts)];
}

/**
 * 记录登录用户的播放历史：同一用户同一影片只保留一条（更新为最近播放的线路 / 集数 / 时间）
 * 记录失败不影响播放页正常打开
 */
function user_history_record(int $userId, int $videoId, string $playFrom, int $ep, string $epName): void
{
    if ($userId <= 0 || $videoId <= 0) {
        return;
    }
    try {
        $now = time();
        // 打开播放页时记录/更新当前播放的线路与集数；同一集保留已记忆的进度，换集则进度归零
        db()->prepare('INSERT INTO user_play_history(user_id, video_id, play_from, ep, ep_name, progress, duration, user_deleted, created_at, updated_at) VALUES(?,?,?,?,?,0,0,0,?,?)
            ON DUPLICATE KEY UPDATE
                progress = IF(ep = VALUES(ep), progress, 0),
                duration = IF(ep = VALUES(ep), duration, 0),
                play_from = VALUES(play_from),
                ep = VALUES(ep),
                ep_name = VALUES(ep_name),
                user_deleted = 0,
                updated_at = VALUES(updated_at)')
            ->execute([$userId, $videoId, mb_substr($playFrom, 0, 50), max(0, $ep), mb_substr($epName, 0, 100), $now, $now]);
    } catch (Throwable $e) {
        // 忽略记录失败
    }
}

/**
 * 保存当前登录用户单集播放进度（秒）：暂停 / 切进度 / 关闭页面时由播放器上报
 * 同一用户同一影片只保留一条（记录最近观看的线路、集数与进度）
 */
function user_history_save_progress(int $userId, int $videoId, string $playFrom, int $ep, string $epName, int $seconds, int $duration): void
{
    if ($userId <= 0 || $videoId <= 0) {
        return;
    }
    try {
        $now = time();
        $seconds = max(0, $seconds);
        $duration = max(0, $duration);
        if ($duration > 0 && $seconds > $duration) {
            $seconds = $duration;
        }
        db()->prepare('INSERT INTO user_play_history(user_id, video_id, play_from, ep, ep_name, progress, duration, created_at, updated_at) VALUES(?,?,?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE play_from = VALUES(play_from), ep = VALUES(ep), ep_name = VALUES(ep_name), progress = VALUES(progress), duration = VALUES(duration), updated_at = VALUES(updated_at)')
            ->execute([$userId, $videoId, mb_substr($playFrom, 0, 50), max(0, $ep), mb_substr($epName, 0, 100), $seconds, $duration, $now, $now]);
    } catch (Throwable $e) {
        // 忽略保存失败，不影响播放
    }
}

/** 前台页面必须登录后才能访问；未登录跳转登录页 */
function require_user_login(): array
{
    $u = current_user();
    if ($u) {
        return $u;
    }
    $target = $_SERVER['REQUEST_URI'] ?? '/';
    if (strpos($target, 'p=login') !== false || strpos($target, 'p=register') !== false) {
        $target = '/';
    }
    header('Location: /index.php?p=login&redirect=' . rawurlencode($target));
    exit;
}

/* ---------------- 用户组分类权限（前台过滤用） ---------------- */

/** 当前用户（或指定用户）允许的分类集合：null=全部；数组=允许的分类ID */
function user_allowed_category_set(?array $user = null): ?array
{
    $user = $user ?? current_user();
    if (!$user) {
        // 未登录访客可浏览全部分类与影片；是否需登录才可播放由「游客」用户组的可观看分类控制
        return null;
    }
    $group = $user['group'] ?? user_group_find((int)($user['group_id'] ?? 0));
    return group_allowed_set($group);
}

function user_can_view_category(int $catId, ?array $user = null): bool
{
    $set = user_allowed_category_set($user);
    if ($set === null) {
        return true;
    }
    return $catId > 0 && in_array($catId, $set, true);
}

/** 拼接分类权限过滤 SQL（如 " AND category_id IN (1,2)" / " AND 1=0" / ""） */
function user_cat_sql(string $col = 'category_id', ?array $user = null): string
{
    $set = user_allowed_category_set($user);
    if ($set === null) {
        return '';
    }
    if (!$set) {
        return ' AND 1=0';
    }
    return ' AND ' . $col . ' IN (' . implode(',', array_map('intval', $set)) . ')';
}

/** 仅返回当前用户可见的分类列表（保持原顺序） */
function user_visible_categories(?array $user = null): array
{
    $set = user_allowed_category_set($user);
    if ($set === null) {
        return all_categories();
    }
    $out = [];
    foreach (all_categories() as $c) {
        if (in_array((int)$c['id'], $set, true)) {
            $out[] = $c;
        }
    }
    return $out;
}

/* ---------------- 校验 ---------------- */

function validate_username(string $u): string
{
    if ($u === '') {
        return '用户名不能为空';
    }
    $len = mb_strlen($u, 'UTF-8');
    if ($len < 3 || $len > 10) {
        return '用户名长度需为 3~10 位（支持中文、字母、数字、下划线、短横线）';
    }
    if (!preg_match('/^[\p{Han}A-Za-z0-9_\-]+$/u', $u)) {
        return '用户名只能包含中文、字母、数字、下划线（_）或短横线（-）';
    }
    return '';
}

function validate_password(string $p): string
{
    if ($p === '') {
        return '密码不能为空';
    }
    $len = mb_strlen($p, 'UTF-8');
    if ($len < 6) {
        return '密码长度至少 6 位（字母、数字或符号任意组合均可）';
    }
    if ($len > 64) {
        return '密码长度不能超过 64 位';
    }
    return '';
}

function user_username_taken(string $username, int $exceptId = 0): bool
{
    $st = db()->prepare('SELECT id FROM users WHERE username = ? AND id <> ? LIMIT 1');
    $st->execute([$username, $exceptId]);
    return (bool)$st->fetchColumn();
}

/* ---------------- 邀请码 ---------------- */

function invite_find(string $code): ?array
{
    $st = db()->prepare('SELECT * FROM invite_codes WHERE code = ? LIMIT 1');
    $st->execute([$code]);
    $row = $st->fetch();
    return $row ?: null;
}

function invite_is_usable(array $inv): bool
{
    if ((int)$inv['status'] !== 1) {
        return false;
    }
    return (int)$inv['max_uses'] === 0 || (int)$inv['used_count'] < (int)$inv['max_uses'];
}

function invite_generate_code(int $len = 8): string
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    for ($try = 0; $try < 20; $try++) {
        $code = '';
        for ($i = 0; $i < $len; $i++) {
            $code .= $chars[random_int(0, strlen($chars) - 1)];
        }
        if (!invite_find($code)) {
            return $code;
        }
    }
    return strtoupper(substr(bin2hex(random_bytes(8)), 0, $len));
}

/** 按分类 ID 列表过滤出当前用户可见的分类 ID */
function user_filter_category_ids(array $ids, ?array $user = null): array
{
    $set = user_allowed_category_set($user);
    $ids = array_map('intval', $ids);
    if ($set === null) {
        return $ids;
    }
    return array_values(array_intersect($ids, $set));
}

/** 顶部导航分类（按用户组权限过滤） */
function user_nav_categories(?array $user = null): array
{
    $set = user_allowed_category_set($user);
    $out = [];
    foreach (nav_categories() as $c) {
        if ($set === null || in_array((int)$c['id'], $set, true)) {
            $out[] = $c;
        }
    }
    return $out;
}

/** 安全的登录后跳转地址（仅站内相对路径） */
function safe_redirect_target(string $to): string
{
    $to = trim($to);
    if ($to === '' || $to[0] !== '/' || (strlen($to) > 1 && $to[1] === '/') || strpos($to, "\\") !== false) {
        return '/';
    }
    if (strpos($to, 'p=logout') !== false) {
        return '/';
    }
    return $to;
}
