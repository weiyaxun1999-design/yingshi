<?php
/** 已安装（安装锁存在） */
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
$info = $lockInfo ?? [];
$adminEntry = (string)($info['admin_entry'] ?? 'admin');
if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{1,19}$/', $adminEntry)) { $adminEntry = 'admin'; }
?>
<section class="card">
  <div class="done-hero">
    <span class="done-icon lock" aria-hidden="true">🔒</span>
    <h1>系统已安装</h1>
    <p>检测到安装锁 <code>include/install.lock</code>，安装程序已锁定，无法重复安装。</p>
    <?php if (!empty($info['installed_at'])): ?>
      <p class="muted-note">安装时间：<?= ys_h($info['installed_at']) ?><?= !empty($info['admin']) ? ' · 管理员：' . ys_h($info['admin']) : '' ?></p>
    <?php endif; ?>
  </div>

  <div class="danger-banner">
    <strong>⚠ 请删除安装入口文件 <code>install.php</code></strong>
    <p>如已完成安装，请立即通过宝塔文件管理或 FTP 删除站点根目录下的安装入口文件 <code>install.php</code>，避免安装入口留在服务器上（如需彻底清理，可把 <code>install</code> 安装目录一并删除）。若需要重新安装，请先删除 <code>include/install.lock</code> 并重新上传安装入口文件与 <code>install</code> 目录。</p>
  </div>

  <div class="done-links">
    <a class="btn btn-primary" href="<?= ys_h($adminEntry) ?>/login.php" target="_blank" rel="noopener">进入后台管理 ↗</a>
    <a class="btn btn-ghost" href="./" target="_blank" rel="noopener">打开前台首页 ↗</a>
  </div>
</section>
