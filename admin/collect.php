<?php
/** 采集中心 */
require __DIR__ . '/inc.php';
$pdo = db();

$sources = $pdo->query('SELECT * FROM sources ORDER BY id DESC')->fetchAll();
if (!$sources) {
    admin_header('采集中心', 'collect.php');
    echo '<div class="panel-card"><div class="empty-box"><p>还没有采集源。</p><p class="muted">添加采集源时系统会自动拉取远程分类并新建本地视频分类。</p><a class="btn btn-primary" href="' . e(admin_url('sources.php')) . '">去添加采集源</a></div></div>';
    admin_footer();
    exit;
}
$sourceId = input_int('source_id');
$source = $sourceId > 0 ? find_source($sourceId) : null;
if (!$source) {
    $source = $sources[0];
}
$sid = (int)$source['id'];

$st = $pdo->prepare('SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN local_category_id > 0 THEN 1 ELSE 0 END), 0) AS bound FROM source_categories WHERE source_id = ?');
$st->execute([$sid]);
$catStat = $st->fetch() ?: ['total' => 0, 'bound' => 0];
$catTotal = (int)$catStat['total'];
$boundN = (int)$catStat['bound'];
admin_header('采集中心', 'collect.php');
?>
<div id="collect-app" data-source-id="<?= $sid ?>" data-source-status="<?= (int)$source['status'] ?>" data-csrf="<?= e(csrf_token()) ?>">
  <div class="collect-toolbar panel-card">
    <div class="toolbar-left">
      <label class="inline-field">
        <span>切换采集源</span>
        <select id="source-switch" onchange="location.href='<?= e(admin_url('collect.php')) ?>?source_id=' + this.value">
          <?php foreach ($sources as $s): ?>
            <option value="<?= (int)$s['id'] ?>" <?= (int)$s['id'] === $sid ? 'selected' : '' ?>><?= e($s['name']) ?>（<?= (int)$s['status'] === 1 ? '启用' : '停用' ?>）</option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="inline-field">
        <span>每类采集页数</span>
        <input type="number" id="collect-pages" value="2" min="0" max="2000" title="0 表示采集全部分页（谨慎）">
      </label>
      <button type="button" class="btn btn-accent btn-sm" id="btn-remote-search" title="用当前采集源按关键字搜索影片，结果可手动采集添加">手动搜索采集</button>
    </div>
    <div class="toolbar-actions">
      <button type="button" class="btn btn-ghost" id="btn-test-source" data-source-id="<?= $sid ?>">测试连接</button>
      <button type="button" class="btn btn-ghost" id="btn-automatch" data-source-id="<?= $sid ?>" title="只对尚未绑定的分类执行自动匹配，不会覆盖已有绑定">自动匹配未绑定</button>
      <button type="button" class="btn btn-ghost" onclick="copyText('<?= e(cron_url($sid, 24, 2)) ?>')" title="复制后粘贴到宝塔：计划任务 → 访问URL">复制订阅链接</button>
      <button type="button" class="btn btn-primary" id="btn-collect-today" data-locked="<?= (int)$source['status'] !== 1 ? '1' : '0' ?>" <?= (int)$source['status'] !== 1 ? 'disabled' : '' ?>>手动更新部分</button>
      <button type="button" class="btn btn-accent" id="btn-collect-all-cats" data-locked="<?= (int)$source['status'] !== 1 ? '1' : '0' ?>" <?= (int)$source['status'] !== 1 ? 'disabled' : '' ?> title="采集所有已绑定分类的全部分页（不限页数、不限数量）；未绑定分类不采集">一键采集全部</button>
      <button type="button" class="btn btn-danger" id="btn-stop" disabled>停止</button>
    </div>
    <div class="collect-source-stats">
      <span>分类总数 <strong><?= $catTotal ?></strong></span>
      <span>已绑定 <strong><?= $boundN ?></strong></span>
      <a class="btn btn-ghost btn-xs" href="<?= e(admin_url('source_edit.php')) ?>?id=<?= $sid ?>">查看绑定详情</a>
    </div>
  </div>

  <section class="panel-card console-card collect-console-full section-gap">
    <div class="panel-card-head">
      <h2>采集控制台</h2>
      <span class="pill pill-blue" id="console-state">空闲</span>
    </div>
    <div class="console-log" id="console-log" aria-live="polite">
      <div class="log-line sub">等待开始… 点击上方「手动更新部分」或「一键采集全部」。</div>
    </div>
    <div class="console-foot">
      <span class="muted small">提示：未绑定本地分类的远程分类一律不采集（导入时也会跳过）；分类绑定请在「采集源 → 编辑/绑定」中调整。</span>
    </div>
  </section>
</div>

<!-- 手动更新部分：采集时间范围二级弹窗 -->
<div class="modal-mask" id="cu-modal" role="dialog" aria-modal="true" aria-labelledby="cu-title" hidden>
  <div class="modal-card">
    <div class="modal-head">
      <div>
        <h3 id="cu-title">手动更新部分</h3>
      </div>
      <button type="button" class="modal-x" id="cu-close" aria-label="关闭弹窗">×</button>
    </div>
    <div class="form-grid">
      <label class="field"><span>采集时间范围</span>
        <select id="cu-range">
          <option value="168" data-label="7 天" selected>7 天</option>
          <option value="720" data-label="30 天">30 天</option>
          <option value="8760" data-label="1 年">1 年</option>
        </select>
      </label>
      <div class="modal-actions">
        <button type="button" class="btn btn-ghost" id="cu-cancel">取消</button>
        <button type="button" class="btn btn-primary" id="cu-start">开始采集</button>
      </div>
    </div>
  </div>
</div>

<!-- 搜索采集源影片：二级弹窗 -->
<div class="modal-mask" id="rs-modal" hidden>
  <div class="modal-card modal-card-xl" role="dialog" aria-modal="true" aria-labelledby="rs-title">
    <div class="modal-head">
      <div>
        <h3 id="rs-title">搜索采集源影片</h3>
        <p class="modal-sub">当前采集源：<strong><?= e($source['name']) ?></strong>　输入关键字搜索远程接口，结果可逐条手动采集添加（未绑定本地分类的分类不采集）。</p>
      </div>
      <button type="button" class="modal-x" id="rs-close" aria-label="关闭弹窗">×</button>
    </div>
    <form id="rs-form" class="rs-searchbar">
      <input type="text" id="rs-wd" placeholder="输入要搜索的影片关键字，例如：庆余年" maxlength="60" autocomplete="off">
      <button type="submit" class="btn btn-primary btn-sm" id="rs-go">搜索</button>
    </form>
    <div class="rs-status" id="rs-status">输入关键字后点击「搜索」，搜索当前采集源的远程影片</div>
    <div class="rs-body" id="rs-body"></div>
    <div class="modal-foot rs-foot">
      <div class="rs-pager" id="rs-pager" hidden>
        <button type="button" class="btn btn-ghost btn-sm" id="rs-prev">上一页</button>
        <span class="muted small" id="rs-page-info"></span>
        <button type="button" class="btn btn-ghost btn-sm" id="rs-next">下一页</button>
      </div>
      <button type="button" class="btn btn-ghost btn-sm" id="rs-close-btn">关闭</button>
    </div>
  </div>
</div>
<?php admin_footer(); ?>
