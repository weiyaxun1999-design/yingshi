<?php
/** 分类列表页（先输出页面框架再查询列表并流式补充，避免等待查询时白屏卡顿） */
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
$id = input_int('id');
$cat = $id > 0 ? find_category($id) : null;
if (!$cat) {
    http_response_code(404);
    include __DIR__ . '/notfound.php';
    return;
}
$catId = $id;
if (!user_can_view_category($id)) {
    http_response_code(403);
    $denyTitle = '无权观看该分类';
    $denyMsg = '当前账号所属用户组无权观看「' . $cat['name'] . '」分类下的视频，请联系管理员调整用户组权限。';
    include __DIR__ . '/noaccess.php';
    return;
}
$pdo = db();
$ids = user_filter_category_ids(category_with_children_ids($id));
if (!$ids) {
    http_response_code(403);
    $denyTitle = '无权观看该分类';
    include __DIR__ . '/noaccess.php';
    return;
}
$children = [];
foreach (user_visible_categories() as $c) {
    if ((int)$c['parent_id'] === $id) {
        $children[] = $c;
    }
}
$sort = input_str('sort', 'latest');
$sortMap = [
    'latest' => 'time_update DESC, id DESC',
    'hot'    => 'hits DESC, id DESC',
    'score'  => 'score DESC, hits DESC',
];
if (!isset($sortMap[$sort])) {
    $sort = 'latest';
}
$order = $sortMap[$sort];
// 排序对应的有序索引（避免大分类全表 filesort）
$sortIndex = [
    'latest' => 'idx_cat_status_time',
    'hot'    => 'idx_status_hits',
    'score'  => 'idx_status_score',
][$sort];

$per = 24;
$page = max(1, input_int('page', 1));
$ph = implode(',', array_fill(0, count($ids), '?'));
$st = $pdo->prepare("SELECT COUNT(*) FROM videos FORCE INDEX (idx_cat_status_time) WHERE status = 1 AND category_id IN ($ph)");
$st->execute($ids);
$total = (int)$st->fetchColumn();
$pagecount = (int)ceil($total / $per);
if ($page > $pagecount && $pagecount > 0) {
    $page = $pagecount;
}
$offset = ($page - 1) * $per;

$pageTitle = $cat['name'] . ($page > 1 ? " - 第{$page}页" : '') . ' - ' . $siteName;
$navActive = 'cat';
// 关闭 Nginx FastCGI 响应缓冲，让页面框架先到达浏览器立即渲染
if (!headers_sent()) {
    header('X-Accel-Buffering: no');
}
include __DIR__ . '/header.php';
?>
<div class="container">
  <div class="page-head">
    <nav class="breadcrumb" aria-label="面包屑">
      <a href="/">首页</a><span>/</span>
      <?php if ((int)$cat['parent_id'] > 0): ?>
        <a href="<?= e(front_url('category', ['id' => (int)$cat['parent_id']])) ?>"><?= e(category_name((int)$cat['parent_id'])) ?></a><span>/</span>
      <?php endif; ?>
      <em><?= e($cat['name']) ?></em>
    </nav>
    <h1><?= e($cat['name']) ?> <small>共 <?= $total ?> 部</small></h1>
    <?php if ($children): ?>
      <div class="filter-row">
        <span class="filter-label">子分类</span>
        <div class="chips">
          <?php foreach ($children as $ch): ?>
            <a class="chip" href="<?= e(front_url('category', ['id' => (int)$ch['id']])) ?>"><?= e($ch['name']) ?></a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
    <div class="filter-row">
      <span class="filter-label">排序</span>
      <div class="chips">
        <a class="chip <?= $sort === 'latest' ? 'active' : '' ?>" href="<?= e(front_url('category', ['id' => $id, 'sort' => 'latest'])) ?>">最近更新</a>
        <a class="chip <?= $sort === 'hot' ? 'active' : '' ?>" href="<?= e(front_url('category', ['id' => $id, 'sort' => 'hot'])) ?>">最多播放</a>
        <a class="chip <?= $sort === 'score' ? 'active' : '' ?>" href="<?= e(front_url('category', ['id' => $id, 'sort' => 'score'])) ?>">评分最高</a>
      </div>
    </div>
  </div>

  <div id="cat-list">
    <div class="empty-state" id="cat-loading"><p class="muted">正在加载影片…</p></div>
<?php
// 先把页面头部、导航与分类信息发送给浏览器，列表查询结果稍后流式追加
if (ob_get_level() > 0) {
    @ob_flush();
}
flush();

$listCols = 'id, category_id, name, pic, remarks, year, area, actor, blurb, LEFT(content, 300) AS content, score, hits, play_from';
$st = $pdo->prepare("SELECT $listCols FROM videos FORCE INDEX ($sortIndex) WHERE status = 1 AND category_id IN ($ph) ORDER BY $order LIMIT $per OFFSET $offset");
$st->execute($ids);
$list = $st->fetchAll();

if ($list):
?>
    <div class="grid cards cards-5">
      <?php foreach ($list as $v) echo video_card($v); ?>
    </div>
    <?= pagination_html($page, $pagecount, ['p' => 'category', 'id' => $id, 'sort' => $sort === 'latest' ? null : $sort]) ?>
<?php else: ?>
    <div class="empty-state">
      <p>该分类下暂时没有影片。</p>
      <p class="muted">可以到后台采集中心采集该分类的数据。</p>
    </div>
<?php endif; ?>
  </div>
</div>
<script>
(function () {
  var loading = document.getElementById('cat-loading');
  if (loading) { loading.remove(); }
})();
</script>
<?php include __DIR__ . '/footer.php'; ?>
