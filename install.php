<?php
/**
 * 影视采集系统 · 安装入口（install.php）
 * 访问地址：http://你的域名/install.php（未安装时首次访问站点会自动跳转到此文件）
 * 安装完成后请务必删除本安装入口文件 install.php
 */
declare(strict_types=1);
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', '0');

if (session_status() !== PHP_SESSION_ACTIVE) {
    $ysHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    @ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'secure'   => $ysHttps,
        'samesite' => 'Lax',
    ]);
    session_start();
}
require __DIR__ . '/install/lib/installer.php';

$root = ys_root();
$lockFile = $root . '/include/install.lock';
$installed = is_file($lockFile);
if (!isset($_SESSION['ys_install']) || !is_array($_SESSION['ys_install'])) {
    $_SESSION['ys_install'] = [
        'db'        => ys_db_defaults(),
        'db_tested' => false,
        'admin'     => ['username' => '', 'entry' => 'admin'],
        'sources'   => array_keys(YS_INSTALL_PRESET_SOURCES),
        'step'      => 1,
    ];
}
$state = &$_SESSION['ys_install'];

$action = (string)($_POST['action'] ?? $_GET['action'] ?? '');

/* ---------- 接口：测试数据库连接 ---------- */
if ($action === 'test_db') {
    header('Content-Type: application/json; charset=utf-8');
    if ($installed) {
        echo json_encode(['ok' => false, 'msg' => '系统已安装，安装程序已锁定'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $db = ys_db_from_post($_POST);
    $r = ys_test_db($db);
    if (!empty($r['ok'])) {
        $state['db'] = $db;
        $state['db_tested'] = true;
    } else {
        $state['db_tested'] = false;
    }
    echo json_encode($r, JSON_UNESCAPED_UNICODE);
    exit;
}

$view = 'step1';
$errors = [];
$env = [];
$installResult = null;
$lockInfo = null;

if ($installed) {
    $lockInfo = json_decode((string)@file_get_contents($lockFile), true) ?: [];
    $view = 'installed';
    if ($action === 'install') {
        $view = 'installed';
    }
} else {
    switch ($action) {
        case 'next_db':
            $db = ys_db_from_post($_POST);
            $r = ys_test_db($db);
            if (empty($r['ok'])) {
                $state['db'] = $db;
                $state['db_tested'] = false;
                $errors[] = $r['msg'];
                $view = 'step2';
            } else {
                $state['db'] = $db;
                $state['db_tested'] = true;
                $state['db_ver'] = $r['ver'] ?? '';
                $state['db_tables'] = (int)($r['tables'] ?? 0);
                $state['step'] = 3;
                $view = 'step3';
            }
            break;

        case 'next_admin':
            $u = trim((string)($_POST['admin_user'] ?? ''));
            $p = (string)($_POST['admin_pass'] ?? '');
            $p2 = (string)($_POST['admin_pass2'] ?? '');
            $entry = trim((string)($_POST['admin_entry'] ?? 'admin'));
            if ($entry === '') {
                $entry = 'admin';
            }
            $keys = array_values(array_unique(array_map('intval', (array)($_POST['sources'] ?? []))));
            $err = ys_validate_admin($u, $p, $p2);
            $state['admin'] = ['username' => $u, 'entry' => $entry];
            $state['sources'] = $keys;
            $entryErr = ys_validate_admin_entry($entry);
            if ($entryErr === '' && $entry !== 'admin') {
                if (!is_dir(ys_root() . '/admin')) {
                    $entryErr = '未找到后台目录 admin/，无法设置自定义后台入口，请确认程序文件上传完整';
                } elseif (file_exists(ys_root() . '/' . $entry)) {
                    $entryErr = '后台入口「' . $entry . '」已被根目录已有文件或目录占用，请换一个名称';
                }
            }
            if ($err === '') {
                $err = $entryErr;
            }
            if ($err !== '') {
                $errors[] = $err;
                $view = 'step3';
            } elseif (empty($state['db_tested'])) {
                $errors[] = '请先完成数据库配置并测试连接';
                $view = 'step2';
            } else {
                $state['admin'] = ['username' => $u, 'password' => $p, 'entry' => $entry];
                $state['step'] = 4;
                $view = 'step4';
            }
            break;

        case 'install':
            if (empty($state['db_tested']) || empty($state['db']['name'])) {
                $errors[] = '数据库尚未配置或测试未通过，请返回第 2 步';
                $view = 'step2';
                break;
            }
            $admin = $state['admin'] ?? [];
            if (empty($admin['username']) || empty($admin['password'])) {
                $errors[] = '管理员账号尚未设置，请返回第 3 步';
                $view = 'step3';
                break;
            }
            $keys = array_values(array_unique(array_map('intval', (array)($_POST['sources'] ?? $state['sources'] ?? []))));
            $fresh = (string)($_POST['fresh'] ?? '0') === '1';
            $adminEntry = trim((string)($admin['entry'] ?? 'admin'));
            if ($adminEntry === '') {
                $adminEntry = 'admin';
            }
            $installResult = ys_run_install($state['db'], (string)$admin['username'], (string)$admin['password'], $keys, $fresh, $adminEntry, true);
            if (!empty($installResult['ok'])) {
                $installed = true;
                $lockInfo = ['installed_at' => date('Y-m-d H:i:s'), 'admin' => $admin['username'], 'admin_entry' => $installResult['admin_entry'] ?? $adminEntry, 'db' => $state['db']['name']];
                $view = 'done';
                $savedAdmin = $admin['username'];
                $savedAdminEntry = $lockInfo['admin_entry'];
                unset($_SESSION['ys_install']);
                $state = ['db' => ys_db_defaults(), 'db_tested' => false, 'admin' => ['username' => '', 'entry' => 'admin'], 'sources' => array_keys(YS_INSTALL_PRESET_SOURCES), 'step' => 1];
            } else {
                $view = 'step4';
            }
            break;

        case 'goto':
            $to = max(1, min(4, (int)($_POST['to'] ?? 1)));
            if ($to >= 3 && empty($state['db_tested'])) {
                $errors[] = '请先完成数据库配置并测试连接';
                $to = 2;
            }
            if ($to >= 4 && empty($state['admin']['password'])) {
                $to = 3;
            }
            $state['step'] = $to;
            $view = 'step' . $to;
            break;

        default:
            $step = max(1, min(4, (int)($state['step'] ?? 1)));
            if ($step >= 3 && empty($state['db_tested'])) {
                $step = 2;
            }
            if ($step >= 4 && empty($state['admin']['password'])) {
                $step = 3;
            }
            $view = 'step' . $step;
    }
}

$env = ys_env_checks();
$envFail = ys_env_has_fail($env);
$stepNow = 0;
if (preg_match('/^step(\d)$/', $view, $m)) {
    $stepNow = (int)$m[1];
}
$isDone = in_array($view, ['done', 'installed'], true);
if ($isDone && $stepNow === 0) {
    $stepNow = 4;
}
include __DIR__ . '/install/views/header.php';
include __DIR__ . '/install/views/' . $view . '.php';
include __DIR__ . '/install/views/footer.php';
