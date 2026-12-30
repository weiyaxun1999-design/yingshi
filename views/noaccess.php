<?php
/** 无权限访问（用户组限制了该分类） */
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
http_response_code(403);
$denyTitle = $denyTitle ?? '无权观看';
$denyMsg = $denyMsg ?? '当前账号所属用户组无权观看该分类下的视频，如需观看请联系管理员调整用户组权限。';
$pageTitle = $denyTitle . ' - ' . $siteName;
$navActive = '';
include __DIR__ . '/header.php';
?>
<div class="container">
  <div class="empty-state noaccess-state">
    <div class="noaccess-icon" aria-hidden="true">
      <svg viewBox="0 0 24 24" width="34" height="34" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
    </div>
    <h1><?= e($denyTitle) ?></h1>
    <p><?= e($denyMsg) ?></p>
    <p><a class="btn btn-primary" href="/">返回首页</a></p>
  </div>
</div>
<?php include __DIR__ . '/footer.php'; ?>
