<?php
/** 第 2 步：数据库配置 */
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
$db = $state['db'] ?? ys_db_defaults();
$tested = !empty($state['db_tested']);
?>
<section class="card">
  <div class="card-head">
    <div>
      <h1>数据库配置</h1>
      <p>请先在服务器（如宝塔面板 → 数据库）创建一个空数据库和账号，然后填写下面的连接信息。需要 <b>MySQL 5.7+</b> 或 <b>MariaDB 10.2+</b>。</p>
    </div>
  </div>

  <form method="post" action="install.php" id="db-form" class="form" autocomplete="off">
    <input type="hidden" name="action" value="next_db">
    <div class="form-grid">
      <label class="field">
        <span>数据库地址</span>
        <input type="text" name="db_host" id="db_host" value="<?= ys_h($db['host']) ?>" placeholder="127.0.0.1" required>
      </label>
      <label class="field">
        <span>端口</span>
        <input type="number" name="db_port" id="db_port" value="<?= ys_h($db['port']) ?>" placeholder="3306" min="1" max="65535" required>
      </label>
      <label class="field">
        <span>数据库名</span>
        <input type="text" name="db_name" id="db_name" value="<?= ys_h($db['name']) ?>" placeholder="例如：yingshi" required>
      </label>
      <label class="field">
        <span>数据库用户名</span>
        <input type="text" name="db_user" id="db_user" value="<?= ys_h($db['user']) ?>" placeholder="例如：yingshi" required>
      </label>
      <label class="field field-wide">
        <span>数据库密码</span>
        <input type="text" name="db_pass" id="db_pass" value="<?= ys_h($db['pass']) ?>" placeholder="数据库用户密码" autocomplete="new-password">
        <small class="hint">密码会写入 <code>include/dbconfig.php</code>，请确认该文件与 include 目录可写。</small>
      </label>
    </div>

    <div class="test-row">
      <button class="btn btn-ghost" type="button" id="btn-test-db">测试数据库连接</button>
      <span class="test-result" id="db-test-result">
        <?php if ($tested): ?><span class="ok">● 上次测试已通过（可重新测试后再继续）</span><?php else: ?><span class="muted">填写完成后请先点击「测试数据库连接」</span><?php endif; ?>
      </span>
    </div>

    <div class="actions">
      <a class="btn btn-ghost" href="install.php?step=1" onclick="event.preventDefault(); document.getElementById('back-form').submit();">← 上一步</a>
      <button class="btn btn-primary" type="submit" id="btn-db-next" <?= $tested ? '' : 'disabled' ?>>连接通过，下一步：管理员与采集源 →</button>
    </div>
  </form>
  <form method="post" action="install.php" id="back-form" hidden>
    <input type="hidden" name="action" value="goto">
    <input type="hidden" name="to" value="1">
  </form>
</section>
