<?php
/** 安装完成 */
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
$logs = $installResult['logs'] ?? [];
$collect = $installResult['collect'] ?? ['added' => 0, 'updated' => 0, 'skipped' => 0, 'sources' => 0];
$adminName = $savedAdmin ?? ($lockInfo['admin'] ?? 'admin');
$adminEntry = $savedAdminEntry ?? ($lockInfo['admin_entry'] ?? 'admin');
?>
<section class="card">
  <div class="done-hero">
    <span class="done-icon" aria-hidden="true">✓</span>
    <h1>安装完成！</h1>
    <p>影视采集系统已成功安装，管理员账号：<b><?= ys_h($adminName) ?></b></p>
    <div class="done-stats">
      <div><strong><?= (int)$collect['added'] ?></strong><span>当天新增影片</span></div>
      <div><strong><?= (int)$collect['updated'] ?></strong><span>更新影片</span></div>
      <div><strong><?= (int)$collect['sources'] ?></strong><span>已采集源</span></div>
    </div>
  </div>

  <div class="danger-banner">
    <strong>⚠ 重要：请立即删除安装入口文件 <code>install.php</code>！</strong>
    <p>安装程序已生成 <code>include/install.lock</code> 锁定自身，但为了站点安全，请通过宝塔文件管理或 FTP 删除站点根目录下的安装入口文件 <code>install.php</code>（如需彻底清理，可把 <code>install</code> 安装目录一并删除）。删除入口文件后不影响已安装的系统。</p>
  </div>

  <div class="done-links">
    <a class="btn btn-primary" href="<?= ys_h($adminEntry) ?>/login.php" target="_blank" rel="noopener">进入后台管理 ↗</a>
    <a class="btn btn-ghost" href="./" target="_blank" rel="noopener">打开前台首页 ↗</a>
  </div>
  <p class="muted-note">后台入口为 <code>/<?= ys_h($adminEntry) ?>/</code>（后台完整地址：<code>/<?= ys_h($adminEntry) ?>/</code>，稍后可在后台「系统设置 → 后台入口」修改）；前台首页、分类、搜索与影视详情未登录也可浏览，进入播放页会弹出登录/注册弹窗，注册需填写邀请码，邀请码请在后台「用户管理 → 邀请码管理」中自行添加。</p>
  <p class="muted-note">伪静态：系统默认开启全局伪静态。Nginx 服务器请在宝塔「网站 → 设置 → 伪静态」中粘贴后台「系统设置 → 伪静态设置」提供的规则并保存（Apache 已自带 .htaccess）；未配置规则前可先到后台关闭伪静态。</p>

  <?php if ($logs): ?>
    <h2 class="sec-title" style="margin-top:22px">安装日志</h2>
    <div class="log-list">
      <?php foreach ($logs as $lg): ?>
        <div class="log-line log-<?= ys_h($lg['type']) ?>"><?= ys_h($lg['msg']) ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
