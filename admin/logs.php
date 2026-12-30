<?php
/** 采集日志（支持实时自动刷新） */
require __DIR__ . '/inc.php';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if (input_str('action') === 'clear') {
        $pdo->exec('DELETE FROM collect_logs');
        flash('ok', '采集日志已清空');
    }
    redirect(admin_url('logs.php'));
}

$per = 30;
$page = max(1, input_int('page', 1));
$total = (int)$pdo->query('SELECT COUNT(*) FROM collect_logs')->fetchColumn();
$pagecount = max(1, (int)ceil($total / $per));
if ($page > $pagecount) {
    $page = $pagecount;
}
$offset = ($page - 1) * $per;
$logs = $pdo->query("SELECT l.*, s.name AS source_name FROM collect_logs l LEFT JOIN sources s ON s.id = l.source_id ORDER BY l.id DESC LIMIT $per OFFSET $offset")->fetchAll();
$maxId = (int)$pdo->query('SELECT COALESCE(MAX(id), 0) FROM collect_logs')->fetchColumn();
$actionLabels = ['category' => '分类采集', 'today' => '今日更新', 'all' => '全量采集', 'cron' => '自动采集', '' => '采集'];
admin_header('采集日志', 'logs.php');
?>
<section class="panel-card" id="logs-app" data-after-id="<?= $maxId ?>">
  <div class="panel-card-head">
    <h2>采集日志 <span class="muted" id="logs-total">共 <?= $total ?> 条</span>
      <span class="live-flag" id="live-flag"><i></i>实时更新中</span>
    </h2>
    <div class="head-tools">
      <span class="muted small" id="live-time">最近刷新：<?= date('H:i:s') ?></span>
      <form method="post" action="<?= e(admin_url('logs.php')) ?>" class="inline-form" data-confirm="确定清空全部采集日志？" data-confirm-title="清空采集日志" data-confirm-ok="确认清空" data-confirm-danger="1">
        <?= csrf_field() ?><input type="hidden" name="action" value="clear">
        <button class="btn btn-ghost btn-sm" type="submit">清空日志</button>
      </form>
    </div>
  </div>
  <div class="table-wrap">
    <table class="table" id="logs-table">
      <thead><tr><th>时间</th><th>采集源</th><th>动作</th><th>页码</th><th>接口总数</th><th>新增</th><th>更新</th><th>跳过</th><th>说明</th></tr></thead>
      <tbody id="logs-tbody">
      <?php if ($logs): ?>
        <?php foreach ($logs as $log): ?>
        <tr data-log-id="<?= (int)$log['id'] ?>">
          <td class="nowrap mono"><?= e(date('m-d H:i:s', (int)$log['created_at'])) ?></td>
          <td><?= e($log['source_name'] ?: '已删除') ?></td>
          <td><span class="pill pill-gray"><?= e($actionLabels[$log['action']] ?? $log['action']) ?></span></td>
          <td>第 <?= (int)$log['page'] ?> 页</td>
          <td><?= (int)$log['remote_total'] ?></td>
          <td><span class="pill pill-green">+<?= (int)$log['added'] ?></span></td>
          <td><span class="pill pill-blue">~<?= (int)$log['updated'] ?></span></td>
          <td><?= (int)$log['skipped'] ?></td>
          <td class="cell-msg"><?= e($log['message']) ?></td>
        </tr>
        <?php endforeach; ?>
      <?php else: ?>
        <tr id="logs-empty"><td colspan="9" class="muted" style="text-align:center;padding:30px">暂无采集日志。手动采集或宝塔计划任务自动采集后，记录会实时出现在这里。</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= pagination_html($page, $pagecount, [], admin_url('logs.php')) ?>
  <p class="hint" style="margin-top:8px">本页每 3 秒自动检测新日志：在后台其它页面手动采集、或宝塔计划任务触发 <code>cron.php</code> 自动采集时，新记录会直接插入到表格顶部，无需刷新页面。</p>
</section>
<?php admin_footer(); ?>
