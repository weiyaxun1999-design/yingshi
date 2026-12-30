<?php
/** 第 3 步：管理员账号 + 默认采集源 */
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
$adminUser = (string)($state['admin']['username'] ?? '');
$adminEntry = (string)($state['admin']['entry'] ?? 'admin');
$picked = array_map('intval', (array)($state['sources'] ?? array_keys(YS_INSTALL_PRESET_SOURCES)));
?>
<section class="card">
  <div class="card-head">
    <div>
      <h1>管理员账号与默认采集源</h1>
      <p>数据库：<b><?= ys_h($state['db']['name'] ?? '') ?></b> @ <?= ys_h($state['db']['host'] ?? '') ?>:<?= ys_h($state['db']['port'] ?? '') ?>。设置后台管理员账号，并勾选需要预置的采集源。</p>
    </div>
  </div>

  <form method="post" action="install.php" class="form" id="admin-form" autocomplete="off">
    <input type="hidden" name="action" value="next_admin">

    <h2 class="sec-title">后台管理员账号</h2>
    <div class="form-grid">
      <label class="field">
        <span>管理员账号</span>
        <input type="text" name="admin_user" value="<?= ys_h($adminUser) ?>" placeholder="请自行设置管理员账号（3~20 位字母/数字/下划线）" maxlength="20" required>
      </label>
      <label class="field">
        <span>管理员密码</span>
        <input type="password" name="admin_pass" placeholder="请自行设置管理员密码（至少 6 位）" maxlength="64" autocomplete="new-password" required>
      </label>
      <label class="field">
        <span>确认密码</span>
        <input type="password" name="admin_pass2" placeholder="再次输入管理员密码" maxlength="64" autocomplete="new-password" required>
      </label>
    </div>
    <div class="form-grid" style="margin-top:12px">
      <label class="field">
        <span>后台入口（默认 admin）</span>
        <input type="text" name="admin_entry" value="<?= ys_h($adminEntry) ?>" placeholder="例如：admin 或自定义入口" maxlength="20" pattern="[A-Za-z0-9][A-Za-z0-9_\-]{1,19}" autocomplete="off" required>
        <small class="muted-note">安装时会自动把后台目录 admin 改为这里填写的名称，访问地址为 <code>/填写的入口/</code>；只能包含字母、数字、下划线、短横线（2~20 位），不能使用 assets、include、views、data、FaBu、install 等保留名称。安装后也可在后台「系统设置 → 后台入口」修改。</small>
      </label>
    </div>

    <h2 class="sec-title">系统自带采集源 <small>（勾选的采集源安装完成后会自动建立分类并采集当天更新，不包含任何测试影片数据）</small></h2>
    <div class="source-list">
      <?php foreach (YS_INSTALL_PRESET_SOURCES as $i => $src): ?>
        <label class="source-item">
          <input type="checkbox" name="sources[]" value="<?= $i ?>" <?= in_array($i, $picked, true) ? 'checked' : '' ?>>
          <span class="source-body">
            <strong><?= ys_h($src['name']) ?></strong>
            <small><?= ys_h($src['url']) ?></small>
          </span>
        </label>
      <?php endforeach; ?>
    </div>
    <p class="muted-note">安装完成后会自动采集选中采集源「最近 24 小时」的更新数据（每个源最多 2 页）；未勾选也可以在后台「采集源」里随时添加。</p>

    <div class="actions">
      <a class="btn btn-ghost" href="#" onclick="event.preventDefault(); document.getElementById('back3').submit();">← 上一步</a>
      <button class="btn btn-primary" type="submit">下一步：确认安装 →</button>
    </div>
  </form>
  <form method="post" action="install.php" id="back3" hidden>
    <input type="hidden" name="action" value="goto">
    <input type="hidden" name="to" value="2">
  </form>
</section>
