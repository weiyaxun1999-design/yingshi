<?php
/**
 * 前台入口
 */
declare(strict_types=1);
require_once __DIR__ . '/include/bootstrap.php';

// 微信 / QQ / 支付宝等应用内浏览器访问拦截（后台「页面布局 → 应用内打开拦截」控制，默认开启）
if (app_lock_enabled() && ($blockedApp = app_in_app_browser()) !== '') {
    include __DIR__ . '/views/app_blocked.php';
    exit;
}

$p = input_str('p', 'home');
$siteName = setting('site_name', '影视大全');
$siteSub = setting('site_sub', '');

// 未登录访客：默认可浏览首页、分类、搜索与影视详情，播放页在 route_play.php 中校验登录并弹出登录弹窗；
// 若后台游客用户组取消勾选「允许游客访问除播放页外的内容」，则未登录访问内容页统一跳转登录页
if (!current_user() && !guest_browse_allowed()) {
    $contentRoutes = ['home', 'category', 'detail', 'search'];
    $nonContentRoutes = ['login', 'register', 'logout', 'account', 'history', 'history_progress', 'history_delete', 'play', 'danmaku'];
    if (in_array($p, $contentRoutes, true) || !in_array($p, $nonContentRoutes, true)) {
        $target = (string)($_SERVER['REQUEST_URI'] ?? '/');
        redirect('/index.php?p=login&redirect=' . rawurlencode($target));
    }
}

switch ($p) {
    case 'login':
        require __DIR__ . '/views/route_login.php';
        break;
    case 'register':
        require __DIR__ . '/views/route_register.php';
        break;
    case 'logout':
        user_logout_session();
        flash('ok', '已退出登录');
        redirect('/index.php?p=login');
        break;
    case 'account':
        require __DIR__ . '/views/route_account.php';
        break;
    case 'history':
    case 'history_progress':
    case 'history_delete':
        require __DIR__ . '/views/route_history.php';
        break;
    case 'category':
        require __DIR__ . '/views/route_category.php';
        break;
    case 'detail':
        require __DIR__ . '/views/route_detail.php';
        break;
    case 'play':
        require __DIR__ . '/views/route_play.php';
        break;
    case 'danmaku':
        require __DIR__ . '/views/route_danmaku.php';
        break;
    case 'search':
        require __DIR__ . '/views/route_search.php';
        break;
    case 'home':
    default:
        require __DIR__ . '/views/route_home.php';
        break;
}
