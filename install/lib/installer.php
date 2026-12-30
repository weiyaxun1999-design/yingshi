<?php
/**
 * 影视采集系统 · 安装程序核心函数（位于安装包 FaBu/install/lib/ 内，安装时随包上传到站点根目录）
 */
declare(strict_types=1);

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
const YS_INSTALL_PRESET_SOURCES = [
    ['name' => '量子m3u8', 'url' => 'http://23.224.101.30/api.php/provide/vod/from/lzm3u8/at/xml/'],
    ['name' => '芒果资源', 'url' => 'https://caiji.mgzyapi.com/api.php/provide/vod/at/xml/'],
    ['name' => '吉吉资源', 'url' => 'https://caiji.jjzyapi.com/api.php/provide/vod/at/xml/'],
    ['name' => '天涯资源', 'url' => 'https://ty.tyyszy5.com/api.php/provide/vod/at/xml/'],
    ['name' => '无尽资源', 'url' => 'https://api.wujinapi.com/api.php/provide/vod/from/wjm3u8/'],
];

function ys_h($str): string
{
    return htmlspecialchars((string)$str, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function ys_root(): string
{
    // install/lib/installer.php 位于 站点根/install/lib，向上两级是站点根目录
    return dirname(__DIR__, 2);
}

/** 环境检测项 */
function ys_env_checks(): array
{
    $root = ys_root();
    $items = [];
    $reqPhp = '7.4.0';
    $items[] = [
        'group' => '运行环境',
        'name'  => 'PHP 版本',
        'need'  => '>= 7.4（推荐 8.0 ~ 8.2）',
        'cur'   => PHP_VERSION,
        'ok'    => version_compare(PHP_VERSION, $reqPhp, '>='),
        'warn'  => version_compare(PHP_VERSION, '8.0.0', '<'),
        'note'  => version_compare(PHP_VERSION, '8.3.0', '>=') ? 'PHP 8.3+ 未充分测试，如遇兼容问题请切换 8.0~8.2' : '',
    ];
    $items[] = [
        'group' => '运行环境',
        'name'  => 'Web 服务器',
        'need'  => 'Nginx / Apache / IIS',
        'cur'   => (string)($_SERVER['SERVER_SOFTWARE'] ?? '未知'),
        'ok'    => true,
        'warn'  => false,
        'note'  => '',
    ];
    $exts = [
        ['pdo', 'PDO 数据库抽象层', true],
        ['pdo_mysql', 'MySQL 数据库驱动', true],
        ['mbstring', '多字节字符串（中文处理）', true],
        ['curl', 'HTTP 请求（采集相关站）', true],
        ['openssl', 'HTTPS 支持', true],
        ['dom', 'XML / HTML 解析（采集）', true],
        ['simplexml', 'XML 解析（采集）', true],
        ['json', 'JSON 编解码', true],
        ['session', '会话支持（后台登录）', true],
        ['fileinfo', '文件类型识别', false],
        ['iconv', '字符集转换', false],
    ];
    foreach ($exts as [$ext, $label, $required]) {
        $loaded = extension_loaded($ext);
        $items[] = [
            'group' => 'PHP 扩展',
            'name'  => $ext . ' <small>' . $label . '</small>',
            'need'  => $required ? '必须' : '可选',
            'cur'   => $loaded ? '已安装' : '未安装',
            'ok'    => $loaded || !$required,
            'warn'  => !$loaded && !$required,
            'note'  => '',
        ];
    }
    // 目录可写
    $dirs = [
        [$root . '/include', 'include 目录（写入数据库配置）'],
        [$root . '/assets', 'assets 目录（上传 Logo 等）'],
        [$root, '站点根目录'],
    ];
    foreach ($dirs as [$dir, $label]) {
        $exists = is_dir($dir);
        $writable = $exists && is_writable($dir);
        $items[] = [
            'group' => '目录权限',
            'name'  => $label,
            'need'  => '可写',
            'cur'   => $exists ? ($writable ? '可写' : '不可写') : '目录不存在',
            'ok'    => $exists && $writable,
            'warn'  => false,
            'note'  => $exists ? '' : '请确认已上传完整站点程序',
        ];
    }
    $cfgFile = $root . '/include/dbconfig.php';
    if (is_file($cfgFile)) {
        $items[] = [
            'group' => '目录权限',
            'name'  => 'include/dbconfig.php',
            'need'  => '可写',
            'cur'   => is_writable($cfgFile) ? '可写' : '不可写',
            'ok'    => is_writable($cfgFile),
            'warn'  => false,
            'note'  => '安装时会写入数据库连接信息',
        ];
    }
    // 关键程序文件
    foreach (['include/db.php', 'include/functions.php', 'include/collector.php', 'admin/login.php'] as $f) {
        $ok = is_file($root . '/' . $f);
        $items[] = [
            'group' => '程序文件',
            'name'  => $f,
            'need'  => '存在',
            'cur'   => $ok ? '已上传' : '缺失',
            'ok'    => $ok,
            'warn'  => false,
            'note'  => $ok ? '' : '请把完整站点源码上传到服务器根目录后再运行安装程序',
        ];
    }
    // 数据库客户端能力
    $items[] = [
        'group' => '运行环境',
        'name'  => 'pdo_mysql 可用',
        'need'  => '可用',
        'cur'   => (extension_loaded('pdo') && in_array('mysql', PDO::getAvailableDrivers(), true)) ? '可用' : '不可用',
        'ok'    => (extension_loaded('pdo') && in_array('mysql', PDO::getAvailableDrivers(), true)),
        'warn'  => false,
        'note'  => '',
    ];
    return $items;
}

function ys_env_has_fail(array $items): bool
{
    foreach ($items as $it) {
        if (!$it['ok']) {
            return true;
        }
    }
    return false;
}

function ys_db_defaults(): array
{
    return ['host' => '127.0.0.1', 'port' => '3306', 'name' => '', 'user' => '', 'pass' => '', 'charset' => 'utf8mb4'];
}

function ys_db_from_post(array $post): array
{
    return [
        'host'    => trim((string)($post['db_host'] ?? '')) ?: '127.0.0.1',
        'port'    => (string)max(1, min(65535, (int)($post['db_port'] ?? 3306))),
        'name'    => trim((string)($post['db_name'] ?? '')),
        'user'    => trim((string)($post['db_user'] ?? '')),
        'pass'    => (string)($post['db_pass'] ?? ''),
        'charset' => 'utf8mb4',
    ];
}

function ys_db_connect(array $db): PDO
{
    $dsn = 'mysql:host=' . $db['host'] . ';port=' . $db['port'] . ';dbname=' . $db['name'] . ';charset=utf8mb4';
    return new PDO($dsn, $db['user'], $db['pass'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_TIMEOUT            => 6,
    ]);
}

/** 测试数据库连接与权限 */
function ys_test_db(array $db): array
{
    if ($db['name'] === '') {
        return ['ok' => false, 'msg' => '请填写数据库名'];
    }
    if ($db['user'] === '') {
        return ['ok' => false, 'msg' => '请填写数据库用户名'];
    }
    try {
        $pdo = ys_db_connect($db);
        $ver = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
        // 建表权限检测
        try {
            $pdo->exec('CREATE TABLE IF NOT EXISTS `ys_install_probe` (`id` INT NOT NULL) ENGINE=InnoDB');
            $pdo->exec('DROP TABLE IF EXISTS `ys_install_probe`');
        } catch (Throwable $e) {
            return ['ok' => false, 'msg' => '连接成功，但当前账号没有建表权限（需要 CREATE / ALTER / INSERT 等权限）：' . $e->getMessage()];
        }
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $majorOk = true;
        $maria = stripos($ver, 'mariadb') !== false;
        if ($maria) {
            if (preg_match('/(\d+)\.(\d+)/', $ver, $m) && ((int)$m[1] < 10 || ((int)$m[1] === 10 && (int)$m[2] < 2))) {
                $majorOk = false;
            }
        } elseif (preg_match('/^(\d+)\.(\d+)/', $ver, $m) && ((int)$m[1] < 5 || ((int)$m[1] === 5 && (int)$m[2] < 7))) {
            $majorOk = false;
        }
        if (!$majorOk) {
            return ['ok' => false, 'msg' => 'MySQL/MariaDB 版本过低（' . $ver . '），需要 MySQL 5.7+ 或 MariaDB 10.2+'];
        }
        return [
            'ok'    => true,
            'msg'   => '数据库连接成功，权限校验通过',
            'ver'   => $ver,
            'tables'=> count($tables),
        ];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => '连接失败：' . $e->getMessage()];
    }
}

/** 写入 include/dbconfig.php */
function ys_write_dbconfig(array $db): void
{
    $target = ys_root() . '/include/dbconfig.php';
    $php = "<?php\n/**\n * 数据库连接配置（由安装程序自动生成 " . date('Y-m-d H:i:s') . "）\n */\ndeclare(strict_types=1);\n\nreturn [\n"
        . "    'host'    => " . var_export($db['host'], true) . ",\n"
        . "    'port'    => " . (int)$db['port'] . ",\n"
        . "    'name'    => " . var_export($db['name'], true) . ",\n"
        . "    'user'    => " . var_export($db['user'], true) . ",\n"
        . "    'pass'    => " . var_export($db['pass'], true) . ",\n"
        . "    'charset' => 'utf8mb4',\n];\n";
    $tmp = $target . '.tmp' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, $php, LOCK_EX) === false) {
        throw new RuntimeException('无法写入 include/dbconfig.php，请检查 include 目录写权限');
    }
    @chmod($tmp, 0644);
    if (!@rename($tmp, $target)) {
        @unlink($tmp);
        throw new RuntimeException('替换 include/dbconfig.php 失败，请检查目录权限');
    }
    @chmod($target, 0644);
}

function ys_validate_admin(string $username, string $password, string $password2): string
{
    if ($username === '') {
        return '管理员账号不能为空';
    }
    $len = strlen($username);
    if ($len < 3 || $len > 20) {
        return '管理员账号长度需为 3~20 位';
    }
    if (!preg_match('/^[A-Za-z0-9_\-]+$/', $username)) {
        return '管理员账号只能包含字母、数字、下划线、短横线';
    }
    if (strlen($password) < 6) {
        return '管理员密码至少 6 位';
    }
    if (strlen($password) > 64) {
        return '管理员密码不能超过 64 位';
    }
    if ($password !== $password2) {
        return '两次输入的管理员密码不一致';
    }
    return '';
}

/** 校验后台入口名称（与系统内 admin_entry_error 保持一致） */
function ys_validate_admin_entry(string $entry): string
{
    $entry = trim($entry);
    if ($entry === '') {
        return '后台入口不能为空';
    }
    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{1,19}$/', $entry)) {
        return '后台入口需为 2~20 位，只能包含字母、数字、下划线、短横线，且以字母或数字开头';
    }
    $reserved = ['assets', 'include', 'views', 'data', 'fabu', 'install', 'index.php', 'api.php', 'cron.php', 'install.php', '404.html', 'readme.md', 'favicon.ico', 'robots.txt', 'uploads'];
    if (in_array(strtolower($entry), $reserved, true)) {
        return '后台入口「' . $entry . '」为系统保留名称，请换一个';
    }
    return '';
}

/**
 * 执行安装：写配置 → 建表 → 设置管理员 → 写入默认采集源 → 设置后台入口 → 自动采集当天更新
 * @return array{ok:bool,logs:array<int,array{type:string,msg:string}>}
 */
function ys_run_install(array $db, string $adminUser, string $adminPass, array $sourceKeys, bool $fresh, string $adminEntry = 'admin', bool $autoCollect = true): array
{
    @set_time_limit(0);
    @ignore_user_abort(true);
    $logs = [];
    $log = function (string $msg, string $type = 'info') use (&$logs) {
        $logs[] = ['type' => $type, 'msg' => $msg];
    };
    $root = ys_root();
    if (trim($adminUser) === '' || $adminPass === '') {
        $log('管理员账号和密码必须由安装者自行设置', 'err');
        return ['ok' => false, 'logs' => $logs, 'collect' => ['added' => 0, 'updated' => 0, 'skipped' => 0, 'sources' => 0], 'sources' => []];
    }
    $adminEntry = trim($adminEntry) === '' ? 'admin' : trim($adminEntry);
    $entryErr = ys_validate_admin_entry($adminEntry);
    if ($entryErr !== '') {
        $log($entryErr, 'err');
        return ['ok' => false, 'logs' => $logs, 'collect' => ['added' => 0, 'updated' => 0, 'skipped' => 0, 'sources' => 0], 'sources' => []];
    }
    try {
        $log('正在写入数据库配置 include/dbconfig.php …');
        ys_write_dbconfig($db);

        // 是否全新安装：清空已有业务数据表
        if ($fresh) {
            $log('已选择全新安装：正在清理已有数据表 …', 'warn');
            $pdoTmp = ys_db_connect($db);
            $tables = ['videos', 'video_map', 'categories', 'sources', 'source_categories', 'play_sources', 'collect_logs', 'user_sessions', 'users', 'user_groups', 'invite_codes', 'admins', 'settings'];
            $pdoTmp->exec('SET FOREIGN_KEY_CHECKS=0');
            foreach ($tables as $t) {
                try {
                    $pdoTmp->exec('DROP TABLE IF EXISTS `' . $t . '`');
                } catch (Throwable $e) {
                }
            }
            $pdoTmp->exec('SET FOREIGN_KEY_CHECKS=1');
            $pdoTmp = null;
        }

        $log('正在创建数据表与初始化数据 …');
        require_once $root . '/include/db.php';
        db_init();
        $pdo = db();

        // 设置管理员
        $pdo->exec('DELETE FROM admins');
        $pdo->prepare('INSERT INTO admins(username, password_hash, created_at) VALUES(?, ?, ?)')
            ->execute([$adminUser, password_hash($adminPass, PASSWORD_DEFAULT), time()]);
        $log('管理员账号已设置：' . $adminUser, 'ok');

        // 保存后台入口设置（物理目录在安装末尾重命名）
        $pdo->prepare("INSERT INTO settings(k, v) VALUES('admin_entry', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)")
            ->execute([$adminEntry]);

        // 写入所选采集源
        $selected = [];
        $presets = YS_INSTALL_PRESET_SOURCES;
        // 载入完整应用函数（采集函数在 collector.php 中）
        require_once $root . '/include/bootstrap.php';

        $pdo = db();
        $sourceIds = [];
        foreach ($sourceKeys as $key) {
            $key = (int)$key;
            if (!isset($presets[$key])) {
                continue;
            }
            $src = $presets[$key];
            $st = $pdo->prepare('SELECT id FROM sources WHERE base_url = ? LIMIT 1');
            $st->execute([$src['url']]);
            $sid = (int)$st->fetchColumn();
            if ($sid <= 0) {
                $pdo->prepare('INSERT INTO sources(name, base_url, api_type, opt, filter_words, param, status, created_at) VALUES(?,?,?,?,?,?,1,?)')
                    ->execute([$src['name'], $src['url'], 'auto', 0, '', '', time()]);
                $sid = (int)$pdo->lastInsertId();
            }
            $sourceIds[] = ['id' => $sid, 'name' => $src['name'], 'url' => $src['url']];
            $selected[] = $src['name'];
        }
        $log('已写入采集源：' . ($selected ? implode('、', $selected) : '未勾选任何采集源'), $selected ? 'ok' : 'warn');

        // 自动采集当天更新数据（仅采集接口实时数据，不导入任何测试数据）
        $collectSummary = ['added' => 0, 'updated' => 0, 'skipped' => 0, 'sources' => 0];
        if ($autoCollect && $sourceIds) {
            $log('开始自动采集当天（最近 24 小时）更新数据，共 ' . count($sourceIds) . ' 个采集源 …', 'info');
            foreach ($sourceIds as $s) {
                $source = find_source((int)$s['id']);
                if (!$source) {
                    continue;
                }
                $log('▶ 采集源「' . $s['name'] . '」：拉取远程分类 …');
                $cls = fetch_source_classes($source);
                if (empty($cls['ok'])) {
                    $log('  拉取分类失败：' . ($cls['msg'] ?? '接口不可用') . '，已跳过该采集源', 'warn');
                    continue;
                }
                $stat = auto_create_categories((int)$s['id'], $cls['classes']);
                $log('  已自动建立/绑定分类 ' . (int)$stat['total'] . ' 个（本地新建 ' . (int)$stat['created'] . ' 个）');
                $srcAdded = 0;
                $srcUpdated = 0;
                for ($pg = 1; $pg <= 2; $pg++) {
                    $res = collect_run($source, ['ac' => 'videolist', 'pg' => $pg, 'h' => 24], 'cron');
                    if (empty($res['ok'])) {
                        $log('  第 ' . $pg . ' 页失败：' . ($res['msg'] ?? '未知错误'), 'warn');
                        break;
                    }
                    $srcAdded += (int)$res['stats']['added'];
                    $srcUpdated += (int)$res['stats']['updated'];
                    $collectSummary['added'] += (int)$res['stats']['added'];
                    $collectSummary['updated'] += (int)$res['stats']['updated'];
                    $collectSummary['skipped'] += (int)$res['stats']['skipped'];
                    $pc = (int)($res['page']['pagecount'] ?? 1);
                    $log('  第 ' . $pg . '/' . $pc . ' 页：新增 ' . (int)$res['stats']['added'] . ' · 更新 ' . (int)$res['stats']['updated'] . ' · 跳过 ' . (int)$res['stats']['skipped']);
                    if ($pg >= $pc) {
                        break;
                    }
                }
                $collectSummary['sources']++;
                $log('✔ 采集源「' . $s['name'] . '」完成：新增 ' . $srcAdded . '，更新 ' . $srcUpdated, 'ok');
            }
            $log('自动采集完成：成功处理 ' . $collectSummary['sources'] . ' 个采集源，新增 ' . $collectSummary['added'] . ' 部、更新 ' . $collectSummary['updated'] . ' 部（仅当天更新数据）', 'ok');
        } elseif (!$sourceIds) {
            $log('未勾选采集源：安装完成后可到后台「采集源」自行添加', 'warn');
        }

        // 后台入口：自定义入口时把根目录 admin 重命名为用户填写的入口名称
        if ($adminEntry !== 'admin') {
            $oldAdminDir = $root . '/admin';
            $newAdminDir = $root . '/' . $adminEntry;
            if (!is_dir($oldAdminDir)) {
                throw new RuntimeException('未找到后台目录 admin/，无法设置自定义后台入口 /' . $adminEntry . '/');
            }
            if (file_exists($newAdminDir)) {
                throw new RuntimeException('无法设置后台入口：根目录已存在同名文件或目录 /' . $adminEntry . '/，请换一个入口名称重新安装');
            }
            if (!@rename($oldAdminDir, $newAdminDir)) {
                throw new RuntimeException('无法修改后台入口目录 admin → ' . $adminEntry . '，请检查站点根目录写权限');
            }
            $log('后台入口已设置为 /' . $adminEntry . '/（后台目录 admin 已重命名为 ' . $adminEntry . '）', 'ok');
        } else {
            $log('后台入口为 /admin/（默认）', 'ok');
        }

        // 写安装锁
        $lock = [
            'installed_at' => date('Y-m-d H:i:s'),
            'admin'        => $adminUser,
            'admin_entry'  => $adminEntry,
            'db'           => $db['name'],
            'sources'      => count($selected),
        ];
        if (@file_put_contents($root . '/include/install.lock', json_encode($lock, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) === false) {
            $log('警告：写入 include/install.lock 失败，请手动创建该文件防止重复安装', 'warn');
        } else {
            $log('已写入安装锁 include/install.lock', 'ok');
        }
        return ['ok' => true, 'logs' => $logs, 'collect' => $collectSummary, 'sources' => $selected, 'admin_entry' => $adminEntry];
    } catch (Throwable $e) {
        $log('安装失败：' . $e->getMessage(), 'err');
        return ['ok' => false, 'logs' => $logs, 'collect' => ['added' => 0, 'updated' => 0, 'skipped' => 0, 'sources' => 0], 'sources' => []];
    }
}
