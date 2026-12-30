<?php
/** 第 1 步：环境检测 */
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
$groups = [];
foreach ($env as $it) {
    $groups[$it['group']][] = $it;
}
$failCount = 0;
foreach ($env as $it) {
    if (!$it['ok']) {
        $failCount++;
    }
}
?>
<section class="card">
  <div class="card-head">
    <div>
      <h1>服务器环境检测</h1>
      <p>请确认以下运行环境与 PHP 组件满足要求，<b>标红的必选项</b>不通过时无法继续安装。</p>
    </div>
    <div class="env-summary <?= $failCount ? 'bad' : 'good' ?>">
      <?= $failCount ? '存在 ' . $failCount . ' 项不兼容' : '环境检测通过' ?>
    </div>
  </div>

  <?php foreach ($groups as $gname => $items): ?>
    <div class="env-group">
      <h2><?= ys_h($gname) ?></h2>
      <div class="env-table">
        <div class="env-row env-row-head">
          <span>检测项</span><span>当前状态</span><span>要求</span><span>结果</span>
        </div>
        <?php foreach ($items as $it): ?>
          <div class="env-row <?= $it['ok'] ? ($it['warn'] ? 'is-warn' : 'is-ok') : 'is-fail' ?>">
            <span class="env-name"><?= $it['name'] ?></span>
            <span class="env-cur"><?= ys_h($it['cur']) ?></span>
            <span class="env-need"><?= ys_h($it['need']) ?></span>
            <span class="env-flag">
              <?php if (!$it['ok']): ?>✗ 不通过
              <?php elseif ($it['warn']): ?>! 建议
              <?php else: ?>✓ 通过<?php endif; ?>
            </span>
            <?php if ($it['note'] !== ''): ?><span class="env-note"><?= ys_h($it['note']) ?></span><?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endforeach; ?>

  <div class="actions">
    <span class="hint">检测时间：<?= date('Y-m-d H:i:s') ?> · PHP <?= ys_h(PHP_VERSION) ?></span>
    <?php if (!$failCount): ?>
      <form method="post" action="install.php">
        <input type="hidden" name="action" value="goto">
        <input type="hidden" name="to" value="2">
        <button class="btn btn-primary" type="submit">环境通过，下一步：配置数据库 →</button>
      </form>
    <?php else: ?>
      <button class="btn btn-primary" type="button" disabled>请先解决不通过项</button>
    <?php endif; ?>
  </div>
</section>
