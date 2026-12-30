<?php
/** 404 */
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
http_response_code(404);
$pageTitle = '页面不存在 - ' . $siteName;
$navActive = '';
include __DIR__ . '/header.php';
?>
<div class="container">
  <div class="empty-state" style="padding: 90px 20px;">
    <h1 style="font-size: 56px; margin: 0 0 10px; color: #ff5c38;">404</h1>
    <p>你访问的影片或页面不存在，可能已被删除或下架。</p>
    <p><a class="btn btn-primary" href="/">返回首页</a></p>
  </div>
</div>
<?php include __DIR__ . '/footer.php'; ?>
