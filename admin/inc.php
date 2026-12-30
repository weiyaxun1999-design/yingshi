<?php
/**
 * 后台公共：登录校验与页面框架
 */
declare(strict_types=1);

// 直接访问后台公共文件时拒绝（后台入口改名后旧 Nginx 规则可能不生效，这里做兜底）
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/../include/bootstrap.php';

$self = basename($_SERVER['SCRIPT_NAME'] ?? '');
if ($self !== 'login.php') {
    require_admin($self === 'api.php');
}
$adminUser = current_admin();

function admin_icon(string $name): string
{
    $paths = [
        'dashboard' => '<rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/>',
        'source'    => '<path d="M4 7h16M4 12h16M4 17h10"/><circle cx="18" cy="17" r="2"/>',
        'collect'   => '<path d="M12 3v12"/><path d="M7 10l5 5 5-5"/><path d="M4 19h16"/>',
        'video'     => '<rect x="3" y="5" width="14" height="14" rx="3"/><path d="M17 10l4-2v8l-4-2"/>',
        'category'  => '<path d="M4 6h6l2 2h8v10a2 2 0 0 1-2 2H4z"/>',
        'play'      => '<circle cx="12" cy="12" r="9"/><path d="M10 8l6 4-6 4z"/>',
        'log'       => '<path d="M6 3h9l3 3v15H6z"/><path d="M9 11h6M9 15h6"/>',
        'settings'  => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2"/>',
        'site'      => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18"/>',
        'logout'    => '<path d="M10 4H5v16h5"/><path d="M15 8l4 4-4 4"/><path d="M19 12H9"/>',
        'users'     => '<circle cx="9" cy="8" r="3.5"/><path d="M3 20a6 6 0 0 1 12 0"/><path d="M16 5a3 3 0 0 1 0 6"/><path d="M17 14a5 5 0 0 1 4 5"/>',
        'key'       => '<circle cx="8" cy="15" r="4"/><path d="M11 12l9-9"/><path d="M17 6l2 2"/><path d="M14 9l2 2"/>',
        'layout'    => '<rect x="3" y="4" width="18" height="6" rx="2"/><rect x="3" y="13" width="8" height="7" rx="2"/><rect x="14" y="13" width="7" height="7" rx="2"/>',
        'danmaku'   => '<path d="M21 12a8 8 0 0 1-8 8H7l-4 3V12a8 8 0 0 1 8-8h2a8 8 0 0 1 8 8z"/><path d="M8 11h8M8 15h5"/>',
    ];
    $p = $paths[$name] ?? $paths['dashboard'];
    return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $p . '</svg>';
}

function admin_nav_items(): array
{
    return [
        ['index.php', 'dashboard', '控制台'],
        ['sources.php', 'source', '采集源'],
        ['collect.php', 'collect', '采集中心'],
        ['videos.php', 'video', '视频库'],
        ['categories.php', 'category', '分类管理'],
        ['layout.php', 'layout', '页面布局'],
        ['playsources.php', 'play', '播放器管理'],
        ['danmaku.php', 'danmaku', '弹幕设置'],
        ['logs.php', 'log', '采集日志'],
        ['users.php', 'users', '用户管理'],
        ['groups.php', 'users', '用户组'],
        ['settings.php', 'settings', '系统设置'],
    ];
}

function admin_header(string $title, string $active = ''): void
{
    global $adminUser;
    $siteName = setting('site_name', '影视大全');
    $adminTitle = setting('admin_title', '影视采集系统');
    ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e($adminTitle) ?></title>
<link rel="icon" href="<?= e(site_logo()) ?>">
<link rel="shortcut icon" href="<?= e(site_logo()) ?>">
<link rel="apple-touch-icon" href="<?= e(site_logo()) ?>">
<link rel="stylesheet" href="<?= asset('css/admin.css') ?>">
</head>
<body class="admin-body">
<div class="admin-shell">
  <aside class="admin-side">
    <a class="admin-brand" href="<?= e(admin_url('index.php')) ?>">
      <img src="<?= e(site_logo()) ?>" alt="" width="36" height="36" style="object-fit:contain;border-radius:10px">
      <div><strong><?= e($adminTitle) ?></strong><span><?= e($siteName) ?></span></div>
    </a>
    <nav class="admin-nav" aria-label="后台导航">
      <?php foreach (admin_nav_items() as [$file, $icon, $label]): ?>
        <a class="<?= $active === $file ? 'active' : '' ?>" href="<?= e(admin_url($file)) ?>">
          <?= admin_icon($icon) ?><span><?= e($label) ?></span>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="admin-side-foot">
      <a class="side-link" href="/" target="_blank" rel="noopener"><?= admin_icon('site') ?><span>访问前台</span></a>
      <a class="side-link" href="<?= e(admin_url('logout.php')) ?>"><?= admin_icon('logout') ?><span>退出登录</span></a>
    </div>
  </aside>
  <div class="admin-main">
    <header class="admin-top">
      <div>
        <h1><?= e($title) ?></h1>
        <p class="admin-top-sub">当前管理员：<?= e($adminUser['username'] ?? 'admin') ?></p>
      </div>
      <a class="btn btn-ghost btn-sm" href="/" target="_blank" rel="noopener">打开前台 ↗</a>
    </header>
    <div class="admin-content">
      <?= flash_render() ?>
    <?php
}

function admin_footer(): void
{
    ?>
    </div>
  </div>
</div>
<footer class="admin-foot"><?= e(APP_BRAND . ' ' . app_version_label()) ?></footer>
<script>window.__ADMIN_CSRF__ = <?= json_encode(csrf_token()) ?>;window.__ADMIN_BASE__ = <?= json_encode('/' . admin_entry() . '/') ?>;</script>
<script src="<?= asset('js/admin.js') ?>"></script>
<?php if (!empty($GLOBALS['admin_stale_stats'])): ?>
<script>
(function () {
  var keys = <?= json_encode(array_keys($GLOBALS['admin_stale_stats'])) ?>;
  keys.forEach(function (k) {
    fetch(<?= json_encode(admin_url('api.php')) ?> + '?action=stats_refresh&key=' + encodeURIComponent(k), {
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
    }).catch(function () {});
  });
})();
</script>
<?php endif; ?>
</body>
</html>
    <?php
}
