<?php
/** 视频库管理 */
require __DIR__ . '/inc.php';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = input_str('action');
    $ids = $_POST['ids'] ?? [];
    if (!is_array($ids)) {
        $ids = [];
    }
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if ($action === 'delete' && $ids) {
        $deletedN = delete_videos_by_ids($pdo, $ids);
        flash('ok', '已删除 ' . $deletedN . ' 部影片');
    } elseif ($action === 'toggle' && $ids) {
        foreach ($ids as $vid) {
            $pdo->prepare('UPDATE videos SET status = 1 - status WHERE id = ?')->execute([$vid]);
        }
        flash('ok', '已切换 ' . count($ids) . ' 部影片的发布状态');
    } elseif ($action === 'one_delete' && input_int('id') > 0) {
        $vid = input_int('id');
        $pdo->prepare('DELETE FROM videos WHERE id = ?')->execute([$vid]);
        $pdo->prepare('DELETE FROM video_map WHERE video_id = ?')->execute([$vid]);
        flash('ok', '影片已删除');
    } elseif ($action === 'one_toggle' && input_int('id') > 0) {
        $pdo->prepare('UPDATE videos SET status = 1 - status WHERE id = ?')->execute([input_int('id')]);
        flash('ok', '发布状态已切换');
    }
    $back = is_string($_POST['back'] ?? null) ? safe_local_path((string)$_POST['back'], admin_url('videos.php')) : admin_url('videos.php');
    redirect($back);
}

$wd = input_str('wd');
$cat = input_int('cat');
$src = input_int('src');
$pf = preg_replace('/[^A-Za-z0-9_\-]/', '', input_str('pf'));
$where = ['1 = 1'];
$args = [];
if ($wd !== '') {
    $where[] = 'v.name LIKE ?';
    $args[] = '%' . $wd . '%';
}
if ($cat > 0) {
    $ids = category_with_children_ids($cat);
    $where[] = 'v.category_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
    $args = array_merge($args, $ids);
}
if ($src > 0) {
    $where[] = 'v.source_id = ?';
    $args[] = $src;
}
if ($pf !== '') {
    $where[] = 'FIND_IN_SET(?, REPLACE(v.play_from, \'$$$\', \',\')) > 0';
    $args[] = $pf;
}
$whereSql = implode(' AND ', $where);
$per = 20;
$page = max(1, input_int('page', 1));
$st = $pdo->prepare("SELECT COUNT(*) FROM videos v WHERE $whereSql");
$st->execute($args);
$total = (int)$st->fetchColumn();
$pagecount = max(1, (int)ceil($total / $per));
if ($page > $pagecount) {
    $page = $pagecount;
}
$offset = ($page - 1) * $per;
$st = $pdo->prepare("SELECT v.*, s.name AS source_name FROM videos v LEFT JOIN sources s ON s.id = v.source_id WHERE $whereSql ORDER BY v.id DESC LIMIT $per OFFSET $offset");
$st->execute($args);
$list = $st->fetchAll();

$sources = $pdo->query('SELECT id, name FROM sources ORDER BY id DESC')->fetchAll();
$playSources = $pdo->query('SELECT code, name FROM play_sources ORDER BY sort DESC, id ASC')->fetchAll();
$queryBase = array_filter(['p' => null, 'wd' => $wd, 'cat' => $cat ?: null, 'src' => $src ?: null, 'pf' => $pf !== '' ? $pf : null]);
admin_header('视频库', 'videos.php');
?>
<section class="panel-card">
  <div class="panel-card-head">
    <h2>视频库 <span class="muted">共 <?= number_format($total) ?> 部</span></h2>
    <a class="btn btn-primary btn-sm" href="<?= e(admin_url('collect.php')) ?>">去采集</a>
  </div>
  <form class="filter-bar" method="get" action="<?= e(admin_url('videos.php')) ?>">
    <input type="search" name="wd" value="<?= e($wd) ?>" placeholder="搜索片名">
    <select name="cat">
      <?= category_options_html($cat, '全部分类', $cat === 0) ?>
    </select>
    <select name="src" class="filter-eq" title="按采集源筛选">
      <option value="0">按采集源</option>
      <?php foreach ($sources as $s): ?>
        <option value="<?= (int)$s['id'] ?>" <?= $src === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="pf" class="filter-eq" title="按播放器筛选">
      <option value="">按播放器</option>
      <?php foreach ($playSources as $ps): ?>
        <option value="<?= e($ps['code']) ?>" <?= $pf === (string)$ps['code'] ? 'selected' : '' ?>><?= e($ps['name']) ?>（<?= e($ps['code']) ?>）</option>
      <?php endforeach; ?>
    </select>
    <button class="btn btn-ghost btn-sm" type="submit">筛选</button>
    <?php if ($wd !== '' || $cat > 0 || $src > 0 || $pf !== ''): ?><a class="btn btn-ghost btn-sm" href="<?= e(admin_url('videos.php')) ?>">重置</a><?php endif; ?>
  </form>

  <?php if ($list): ?>
  <form method="post" action="<?= e(admin_url('videos.php')) ?>" id="video-batch-form">
    <?= csrf_field() ?>
    <input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? admin_url('videos.php')) ?>">
    <div class="batch-bar">
      <label class="check-line"><input type="checkbox" id="check-all"> <span>全选本页</span></label>
      <button class="btn btn-ghost btn-sm" type="submit" name="action" value="toggle" data-confirm-msg="切换所选影片的发布状态？">切换发布状态</button>
      <button class="btn btn-danger btn-sm" type="submit" name="action" value="delete" data-confirm-msg="确定删除所选影片？删除后不可恢复。">删除所选</button>
    </div>
    <div class="table-wrap">
      <table class="table video-table">
        <thead><tr><th style="width:36px"></th><th>影片</th><th>分类</th><th>播放线路</th><th>播放量</th><th>更新时间</th><th>状态</th><th class="th-actions">操作</th></tr></thead>
        <tbody>
        <?php foreach ($list as $v): ?>
          <tr>
            <td><input type="checkbox" name="ids[]" value="<?= (int)$v['id'] ?>" class="row-check"></td>
            <td>
              <div class="video-cell">
                <img class="video-thumb" src="<?= e(poster_url($v['pic'])) ?>" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.onerror=null;this.src='<?= asset('img/poster.svg') ?>'">
                <div>
                  <div class="cell-title"><?= e($v['name']) ?> <span class="muted">#<?= (int)$v['id'] ?></span></div>
                  <div class="cell-sub"><?= e(trim(($v['year'] ? $v['year'] . ' · ' : '') . ($v['area'] ? $v['area'] . ' · ' : '') . $v['remarks'], ' ·')) ?><?= $v['source_name'] ? ' · 来源：' . e($v['source_name']) : '' ?></div>
                </div>
              </div>
            </td>
            <td><span class="pill pill-blue"><?= e(category_name((int)$v['category_id'])) ?></span></td>
            <td class="cell-sub"><?= e(str_replace('$$$', ' / ', (string)$v['play_from'])) ?></td>
            <td><?= (int)$v['hits'] ?></td>
            <td class="nowrap"><?= e(fmt_time((int)$v['time_update'])) ?></td>
            <td><span class="pill <?= (int)$v['status'] === 1 ? 'pill-green' : 'pill-gray' ?>"><?= (int)$v['status'] === 1 ? '已发布' : '已下架' ?></span></td>
            <td class="td-actions">
              <div class="ops">
                <a class="btn btn-ghost btn-xs" href="<?= e(front_url('detail', ['id' => (int)$v['id']])) ?>" target="_blank" rel="noopener">查看</a>
                <a class="btn btn-ghost btn-xs" href="<?= e(admin_url('video_edit.php')) ?>?id=<?= (int)$v['id'] ?>">编辑</a>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </form>
  <?= pagination_html($page, $pagecount, $queryBase, admin_url('videos.php')) ?>
  <?php else: ?>
    <div class="empty-box">
      <p>没有找到影片。</p>
      <p class="muted"><?= $total === 0 ? '先去「采集源」添加采集源并采集数据。' : '换个筛选条件再试试。' ?></p>
    </div>
  <?php endif; ?>
</section>
<?php admin_footer(); ?>
