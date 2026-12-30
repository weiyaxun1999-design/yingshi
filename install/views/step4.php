<?php
/** 第 4 步：确认并执行安装 */
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
$db = $state['db'] ?? ys_db_defaults();
$adminUser = (string)($state['admin']['username'] ?? '');
$adminEntry = (string)($state['admin']['entry'] ?? 'admin');
$picked = array_map('intval', (array)($state['sources'] ?? []));
$pickedNames = [];
foreach (YS_INSTALL_PRESET_SOURCES as $i => $src) {
    if (in_array($i, $picked, true)) {
        $pickedNames[] = $src['name'];
    }
}
?>
<section class="card">
  <div class="card-head">
    <div>
      <h1>确认安装信息</h1>
      <p>请核对以下配置，点击「开始安装」后系统将自动完成建库建表、写入管理员账号、建立采集源并采集当天更新数据。</p>
    </div>
  </div>

  <div class="summary-grid">
    <div class="summary-item">
      <span>数据库</span>
      <strong><?= ys_h($db['name']) ?></strong>
      <small><?= ys_h($db['host']) ?>:<?= ys_h($db['port']) ?> · 用户 <?= ys_h($db['user']) ?></small>
    </div>
    <div class="summary-item">
      <span>后台管理员</span>
      <strong><?= ys_h($adminUser) ?></strong>
      <small>安装时写入 admins 表</small>
    </div>
    <div class="summary-item">
      <span>后台入口</span>
      <strong>/<?= ys_h($adminEntry) ?>/</strong>
      <small>安装时将后台目录重命名为 <?= ys_h($adminEntry) ?>（默认 admin）</small>
    </div>
    <div class="summary-item summary-wide">
      <span>预置采集源（安装后自动采集当天更新）</span>
      <strong><?= $pickedNames ? ys_h(implode('、', $pickedNames)) : '未勾选采集源' ?></strong>
      <small>只采集接口「最近 24 小时」实时更新数据，不导入任何测试/演示影片数据</small>
    </div>
  </div>

  <form method="post" action="install.php" id="install-form" class="form">
    <input type="hidden" name="action" value="install">
    <?php foreach ($picked as $k): ?><input type="hidden" name="sources[]" value="<?= (int)$k ?>"><?php endforeach; ?>

    <label class="check-line">
      <input type="checkbox" name="fresh" value="1" id="fresh-check">
      <span>全新安装：先清空目标数据库中已有的同名数据表（仅当数据库里此前装过本系统时勾选，会删除旧数据）</span>
    </label>

    <?php if (!empty($installResult) && empty($installResult['ok'])): ?>
      <div class="alert alert-err">
        <?php foreach ($installResult['logs'] as $lg): ?>
          <?php if ($lg['type'] === 'err'): ?><div><?= ys_h($lg['msg']) ?></div><?php endif; ?>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <div class="actions">
      <a class="btn btn-ghost" href="#" onclick="event.preventDefault(); document.getElementById('back4').submit();">← 上一步</a>
      <button class="btn btn-primary btn-lg" type="submit" id="btn-install">开始安装</button>
    </div>
    <p class="muted-note" id="install-tip" hidden>正在安装并采集当天更新数据，请耐心等待，不要关闭或刷新页面…</p>
  </form>
  <form method="post" action="install.php" id="back4" hidden>
    <input type="hidden" name="action" value="goto">
    <input type="hidden" name="to" value="3">
  </form>
</section>
