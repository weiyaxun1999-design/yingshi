<?php
/** 后台控制台 */
require __DIR__ . '/inc.php';

$pdo = db();
$videoTotal = (int)$pdo->query('SELECT COUNT(*) FROM videos')->fetchColumn();
$videoPub = (int)$pdo->query('SELECT COUNT(*) FROM videos WHERE status = 1')->fetchColumn();
$catTotal = (int)$pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
$srcTotal = (int)$pdo->query('SELECT COUNT(*) FROM sources')->fetchColumn();
$srcOn = (int)$pdo->query('SELECT COUNT(*) FROM sources WHERE status = 1')->fetchColumn();
$todayStart = strtotime('today');
$st = $pdo->prepare('SELECT COUNT(*) FROM videos WHERE time_add >= ?');
$st->execute([$todayStart]);
$todayAdded = (int)$st->fetchColumn();
$st = $pdo->prepare('SELECT COUNT(*) FROM collect_logs WHERE created_at >= ?');
$st->execute([$todayStart]);
$todayLogs = (int)$st->fetchColumn();
$todayCollected = (int)$pdo->query('SELECT COALESCE(SUM(added + updated), 0) FROM collect_logs WHERE created_at >= ' . $todayStart)->fetchColumn();
$unbound = (int)$pdo->query('SELECT COUNT(*) FROM source_categories WHERE local_category_id = 0')->fetchColumn();

$recentLogs = $pdo->query('SELECT l.*, s.name AS source_name FROM collect_logs l LEFT JOIN sources s ON s.id = l.source_id ORDER BY l.id DESC LIMIT 5')->fetchAll();
$sources = $pdo->query('SELECT s.*, (SELECT COUNT(*) FROM video_map m WHERE m.source_id = s.id) AS video_count, (SELECT COUNT(*) FROM source_categories c WHERE c.source_id = s.id) AS cat_count FROM sources s ORDER BY s.id DESC LIMIT 5')->fetchAll();

admin_header('控制台', 'index.php');
?>
<div class="bento bento-dash">
  <section class="bento-tile anchor-tile b2x2">
    <div class="anchor-icon"><?= admin_icon('video') ?></div>
    <div class="tile-label">影片总量</div>
    <div class="tile-huge"><?= number_format($videoTotal) ?></div>
    <p class="anchor-desc">已发布 <?= number_format($videoPub) ?> 部 · 今日新增 <?= number_format($todayAdded) ?> 部</p>
    <div class="anchor-actions">
      <a class="btn btn-light" href="<?= e(admin_url('collect.php')) ?>">立即采集</a>
      <a class="btn btn-anchor-ghost" href="<?= e(admin_url('sources.php')) ?>">管理采集源</a>
    </div>
  </section>

  <section class="bento-tile stat-tile">
    <div class="tile-icon blue"><?= admin_icon('category') ?></div>
    <div class="tile-label">视频分类</div>
    <div class="tile-num"><?= number_format($catTotal) ?></div>
    <div class="tile-foot">自动建分类已启用</div>
  </section>

  <section class="bento-tile stat-tile">
    <div class="tile-icon violet"><?= admin_icon('source') ?></div>
    <div class="tile-label">采集源</div>
    <div class="tile-num"><?= number_format($srcOn) ?><small>/<?= number_format($srcTotal) ?></small></div>
    <div class="tile-foot"><?= $unbound > 0 ? '有 ' . $unbound . ' 个分类待绑定' : '全部分类已绑定' ?></div>
  </section>

  <section class="bento-tile gradient-tile b2x1">
    <div class="tile-label">今日采集成果</div>
    <div class="tile-huge"><?= number_format($todayCollected) ?></div>
    <p class="tile-desc">今日执行 <?= number_format($todayLogs) ?> 次采集任务，新增与更新合计</p>
    <a class="tile-link" href="<?= e(admin_url('logs.php')) ?>">查看采集日志 →</a>
  </section>

  <section class="bento-tile stat-tile accent-tile">
    <div class="tile-label">今日新增 / 更新</div>
    <div class="tile-num"><?= number_format($todayAdded) ?></div>
    <div class="tile-foot"><?= $todayAdded > 0 ? '数据正在持续增长' : '还没有今日数据，去采集一批吧' ?></div>
  </section>

  <section class="bento-tile stat-tile">
    <div class="tile-label">播放器</div>
    <div class="tile-num"><?= (int)$pdo->query('SELECT COUNT(*) FROM play_sources')->fetchColumn() ?></div>
    <div class="tile-foot">未知播放器会自动登记</div>
  </section>
</div>

<div class="bento bento-2col section-gap">
  <section class="panel-card">
    <div class="panel-card-head">
      <h2>最近采集日志</h2>
      <a class="link" href="<?= e(admin_url('logs.php')) ?>">全部日志</a>
    </div>
    <?php if ($recentLogs): ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>采集源</th><th>页码</th><th>新增</th><th>更新</th><th>跳过</th><th>时间</th></tr></thead>
          <tbody>
          <?php foreach ($recentLogs as $log): ?>
            <tr>
              <td><?= e($log['source_name'] ?: '已删除的源') ?></td>
              <td>第 <?= (int)$log['page'] ?> 页</td>
              <td><span class="pill pill-green">+<?= (int)$log['added'] ?></span></td>
              <td><span class="pill pill-blue">~<?= (int)$log['updated'] ?></span></td>
              <td><?= (int)$log['skipped'] ?></td>
              <td class="nowrap"><?= e(date('m-d H:i', (int)$log['created_at'])) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <div class="empty-box">
        <p>还没有采集记录。</p>
        <p class="muted">前往「采集源」添加资源站接口，系统会自动拉取分类并新建本地视频分类。</p>
        <a class="btn btn-primary btn-sm" href="<?= e(admin_url('sources.php')) ?>">去添加采集源</a>
      </div>
    <?php endif; ?>
  </section>

  <section class="panel-card">
    <div class="panel-card-head">
      <h2>采集源状态</h2>
      <a class="link" href="<?= e(admin_url('sources.php')) ?>">管理</a>
    </div>
    <?php if ($sources): ?>
      <div class="source-mini-list">
        <?php foreach ($sources as $s): ?>
          <div class="source-mini">
            <div class="source-mini-avatar"><?= e(mb_substr($s['name'], 0, 1)) ?></div>
            <div class="source-mini-main">
              <strong><?= e($s['name']) ?></strong>
              <span class="muted"><?= (int)$s['cat_count'] ?> 个分类 · <?= (int)$s['video_count'] ?> 条映射</span>
            </div>
            <div class="source-mini-side">
              <span class="pill <?= (int)$s['status'] === 1 ? 'pill-green' : 'pill-gray' ?>"><?= (int)$s['status'] === 1 ? '启用' : '停用' ?></span>
              <span class="muted small"><?= (int)$s['last_collect_at'] > 0 ? e(time_ago((int)$s['last_collect_at'])) : '未采集' ?></span>
            </div>
            <a class="btn btn-ghost btn-xs" href="<?= e(admin_url('collect.php')) ?>?source_id=<?= (int)$s['id'] ?>">采集</a>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="empty-box">
        <p>还没有采集源。</p>
        <p class="muted">支持苹果CMS v10 的 XML / JSON 采集接口，例如量子资源。</p>
        <a class="btn btn-primary btn-sm" href="<?= e(admin_url('sources.php')) ?>">添加第一个采集源</a>
      </div>
    <?php endif; ?>
  </section>
</div>
<?php admin_footer(); ?>
