<?php
/**
 * 公共引导文件：加载配置、数据库与核心函数
 */
declare(strict_types=1);
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}

define('APP_ROOT', dirname(__DIR__));
define('DATA_PATH', APP_ROOT . '/data');
define('APP_VERSION', '1.0');      // 系统版本号：只在此处维护，随程序更新自动显示到全站
define('APP_BRAND', 'QianzhuliuwangCMS');

// 首次访问引导：尚未安装（无 include/install.lock）且存在安装入口时，自动跳转到安装程序
if (PHP_SAPI !== 'cli') {
    $ysScript = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $ysBase = rtrim(str_replace('\\', '/', dirname($ysScript)), '/');
    $ysInInstaller = (basename($ysScript) === 'install.php') || (strpos($ysScript, '/FaBu/') === 0);
    if (!$ysInInstaller && !is_file(APP_ROOT . '/include/install.lock')) {
        if (is_file(APP_ROOT . '/install.php')) {
            header('Location: ' . $ysBase . '/install.php');
            exit;
        }
        if (is_file(APP_ROOT . '/FaBu/index.php')) {
            header('Location: ' . $ysBase . '/FaBu/');
            exit;
        }
    }
}

if (!is_dir(DATA_PATH)) {
    @mkdir(DATA_PATH, 0775, true);
}

date_default_timezone_set('Asia/Shanghai');
mb_internal_encoding('UTF-8');

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

if (PHP_SAPI !== 'cli') {
    // 安全响应头（所有动态页面统一输出）
    if (!headers_sent()) {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    }
    if (session_status() !== PHP_SESSION_ACTIVE) {
        $ysHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);
        @ini_set('session.use_strict_mode', '1');
        @ini_set('session.use_only_cookies', '1');
        @ini_set('session.cookie_httponly', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,
            'secure'   => $ysHttps,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/users.php';
require_once __DIR__ . '/collector.php';
require_once __DIR__ . '/danmaku.php';

db_init();
