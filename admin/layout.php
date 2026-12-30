<?php
/** 页面布局：首页推荐位 / 顶部导航 / 首页模块显示与顺序 */
require __DIR__ . '/inc.php';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = input_str('action');
    if ($action === 'save_layout') {
        $rawItems = (array)($_POST['items'] ?? []);
        $showKeys = array_map('strval', (array)($_POST['show'] ?? []));
        $layout = home_layout_build($rawItems, $showKeys);
        save_settings(['home_layout' => json_encode($layout, JSON_UNESCAPED_UNICODE)]);
        flash('ok', '首页模块显示与顺序已保存，前台首页立即生效');
        redirect(admin_url('layout.php'));
    } elseif ($action === 'app_lock') {
        // 微信 / QQ / 支付宝应用内打开拦截开关（默认开启，可手动关闭）
        $on = input_str('app_lock_enable') === '1' ? '1' : '0';
        save_settings(['app_lock_enable' => $on]);
        flash('ok', '应用内打开拦截已' . ($on === '1' ? '开启' : '关闭') . ($on === '1' ? '：微信 / QQ / 支付宝内打开将显示拦截页' : ''));
        redirect(admin_url('layout.php') . '#layout-applock');
    } elseif ($action === 'search_ads') {
        // 搜索框下拉广告：最多 5 条，自定义显示文字 + 绑定真实搜索词
        $labels = (array)($_POST['ad_label'] ?? []);
        $wds = (array)($_POST['ad_wd'] ?? []);
        $ads = [];
        $partial = false;
        for ($i = 0; $i < 5; $i++) {
            $label = clean_text((string)($labels[$i] ?? ''), 40);
            $wd = clean_text((string)($wds[$i] ?? ''), 40);
            if ($label === '' && $wd === '') {
                continue;
            }
            if ($label === '' || $wd === '') {
                $partial = true;
                continue;
            }
            $ads[] = ['label' => $label, 'wd' => $wd];
        }
        save_settings(['search_ads' => json_encode($ads, JSON_UNESCAPED_UNICODE)]);
        $tip = '搜索框下拉广告已保存' . ($ads ? '（共 ' . count($ads) . ' 条，前台点击搜索框即显示下拉）' : '（已清空，不显示下拉）');
        if ($partial) {
            $tip .= '；未填写完整的行已忽略';
        }
        flash('ok', $tip);
        redirect(admin_url('layout.php') . '#layout-search-ads');
    } elseif ($action === 'play_notices') {
        // 播放页播放器下方公告：最多 3 条
        $rawList = (array)($_POST['play_notice'] ?? []);
        $notices = [];
        for ($i = 0; $i < 3; $i++) {
            $txt = clean_text((string)($rawList[$i] ?? ''), 200);
            if ($txt !== '') {
                $notices[] = $txt;
            }
        }
        save_settings(['play_notices' => json_encode($notices, JSON_UNESCAPED_UNICODE)]);
        flash('ok', '播放器下方公告已保存' . ($notices ? '（共 ' . count($notices) . ' 条）' : '（已清空，播放页不显示公告）'));
        redirect(admin_url('layout.php') . '#layout-playnotice');
    } elseif ($action === 'announcement') {
        // 导航栏公告（原系统设置中的公告功能移至页面布局）
        save_settings(['site_announcement' => clean_text(input_str('site_announcement'), 200)]);
        flash('ok', '导航栏公告已保存');
        redirect(admin_url('layout.php') . '#layout-announce');
    } elseif ($action === 'home_popup') {
        // 首页弹窗公告：开关 + 富文本内容
        $on = input_str('home_popup_enable') === '1' ? '1' : '0';
        $content = sanitize_popup_html((string)($_POST['home_popup_content'] ?? ''));
        if (trim(str_replace(['&nbsp;', ' '], '', strip_tags($content))) === '' && stripos($content, '<img') === false) {
            $content = '';
        }
        save_settings(['home_popup_enable' => $on, 'home_popup_content' => $content]);
        $tip = '首页弹窗公告已保存';
        if ($on === '1') {
            $tip .= $content !== '' ? '，前台首页将弹出公告' : '（内容为空，首页暂不弹出）';
        } else {
            $tip .= '（已关闭，首页不再弹出）';
        }
        flash('ok', $tip);
        redirect(admin_url('layout.php') . '#layout-popup');
    }
}

// 当前首页推荐位影片
$slots = [1 => null, 2 => null, 3 => null];
$slotRows = $pdo->query("SELECT v.*, c.name AS cat_name FROM videos v LEFT JOIN categories c ON c.id = v.category_id WHERE v.recommend IN (1, 2, 3) ORDER BY v.recommend ASC")->fetchAll();
foreach ($slotRows as $row) {
    $n = (int)$row['recommend'];
    if (array_key_exists($n, $slots) && $slots[$n] === null) {
        $slots[$n] = $row;
    }
}
$slotMeta = [
    1 => ['title' => '推荐位 1', 'desc' => '左侧 2×2 大图'],
    2 => ['title' => '推荐位 2', 'desc' => '右上 2×1 宽图'],
    3 => ['title' => '推荐位 3', 'desc' => '右下 1×1 小图'],
];

// 分类树（顶部导航开关 + 首页布局模块用）
$flatCats = [];
$walkCats = function (array $nodes, int $depth) use (&$walkCats, &$flatCats) {
    foreach ($nodes as $c) {
        $flatCats[] = ['cat' => $c, 'depth' => $depth];
        if (!empty($c['children'])) {
            $walkCats($c['children'], $depth + 1);
        }
    }
};
$walkCats(category_tree(), 0);

$modules = home_layout_get();
$searchAds = search_ads();
$playNotices = play_notices();
$popupEnabled = setting('home_popup_enable', '1') === '1';
$popupContent = sanitize_popup_html(setting('home_popup_content', ''));
$moduleKey = function (array $item): string {
    return $item['type'] === 'category' ? 'cat:' . (int)($item['id'] ?? 0) : (string)$item['type'];
};
$moduleKind = function (array $item): string {
    if ($item['type'] === 'category') {
        return '分类模块';
    }
    if ($item['type'] === 'hero') {
        return '推荐位';
    }
    return '通用模块';
};

admin_header('页面布局', 'layout.php');
?>
<section class="panel-card">
  <div class="panel-card-head">
    <h2>首页推荐位</h2>
    <span class="muted">首页顶部 3 个图片推荐位 · 每个位置仅保留一部影片，设置新影片后原影片自动取消</span>
  </div>
  <div class="slot-grid">
    <?php foreach ([1, 2, 3] as $n): $v = $slots[$n]; $sm = $slotMeta[$n]; ?>
      <div class="slot-card <?= $v ? 'has-video' : '' ?>" data-slot="<?= $n ?>">
        <div class="slot-card-head">
          <span class="slot-title"><?= e($sm['title']) ?></span>
          <span class="muted small"><?= e($sm['desc']) ?></span>
        </div>
        <div class="slot-body">
          <div class="slot-poster">
            <?php if ($v): ?>
              <img src="<?= e(poster_url((string)$v['pic'])) ?>" alt="" referrerpolicy="no-referrer" onerror="this.onerror=null;this.src='<?= asset('img/poster.svg') ?>'">
            <?php else: ?>
              <span class="slot-poster-empty">待设置</span>
            <?php endif; ?>
          </div>
          <div class="slot-info">
            <?php if ($v): ?>
              <strong class="slot-video-name"><?= e($v['name']) ?></strong>
              <span class="slot-video-meta muted small"><?= e(implode(' · ', array_filter([(string)($v['cat_name'] ?? ''), (string)$v['year'], (string)$v['remarks']]))) ?></span>
            <?php else: ?>
              <strong class="slot-video-name muted">未设置推荐影片</strong>
              <span class="slot-video-meta muted small">前台会临时用最新影片补齐，建议手动选择</span>
            <?php endif; ?>
          </div>
        </div>
        <div class="slot-actions">
          <button type="button" class="btn btn-primary btn-sm js-slot-pick" data-slot="<?= $n ?>"><?= $v ? '更换影片' : '选择影片' ?></button>
          <button type="button" class="btn btn-ghost btn-sm js-slot-clear" data-slot="<?= $n ?>" <?= $v ? '' : 'hidden' ?>>清除</button>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<section class="panel-card section-gap" id="layout-home">
  <div class="panel-card-head">
    <h2>首页模块显示与顺序</h2>
    <button type="button" class="btn btn-primary btn-sm" id="btn-home-add">＋ 添加分类</button>
  </div>
  <p class="layout-tip muted">系统自带的「顶部推荐位 / 热门推荐 / 最近更新」可勾选显示并用 ↑ ↓ 调整顺序；分类模块通过右上角「添加分类」加入，每条后方可 ↑ ↓ 调整顺序或点击「删除」移除。排序保存后前台首页立即生效。</p>
  <form method="post" action="<?= e(admin_url('layout.php')) ?>" id="home-layout-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_layout">
    <div class="layout-rows" id="layout-rows">
      <?php foreach ($modules as $item):
          $key = $moduleKey($item);
          if ($item['type'] === 'category' && (int)$item['show'] !== 1) { continue; }
      ?>
        <div class="layout-row <?= $item['type'] === 'category' ? 'layout-row-cat' : 'layout-row-core' ?>" data-key="<?= e($key) ?>" data-type="<?= e($item['type']) ?>">
          <span class="layout-name">
            <strong><?= e(home_module_label($item)) ?></strong>
            <span class="pill <?= $item['type'] === 'category' ? 'pill-blue' : 'pill-gray' ?>"><?= e($moduleKind($item)) ?></span>
          </span>
          <?php if ($item['type'] === 'category'): ?>
            <input type="hidden" name="show[]" value="<?= e($key) ?>">
            <span class="layout-cat-actions">
              <span class="layout-move">
                <button type="button" class="btn btn-ghost btn-xs js-layout-up" title="上移" aria-label="上移">↑</button>
                <button type="button" class="btn btn-ghost btn-xs js-layout-down" title="下移" aria-label="下移">↓</button>
              </span>
              <button type="button" class="btn btn-danger btn-xs js-layout-remove" data-id="<?= (int)($item['id'] ?? 0) ?>" data-name="<?= e(home_module_label($item)) ?>">删除</button>
            </span>
          <?php else: ?>
            <label class="layout-show">
              <input type="checkbox" name="show[]" value="<?= e($key) ?>" <?= (int)$item['show'] === 1 ? 'checked' : '' ?>>
              <span>显示</span>
            </label>
            <span class="layout-move">
              <button type="button" class="btn btn-ghost btn-xs js-layout-up" title="上移" aria-label="上移">↑</button>
              <button type="button" class="btn btn-ghost btn-xs js-layout-down" title="下移" aria-label="下移">↓</button>
            </span>
          <?php endif; ?>
          <input type="hidden" name="items[]" value="<?= e($key) ?>">
        </div>
      <?php endforeach; ?>
    </div>
    <div class="layout-rows-empty" id="home-cats-empty" <?= count(array_filter($modules, fn($m) => $m['type'] === 'category' && (int)$m['show'] === 1)) > 0 ? 'hidden' : '' ?>>暂未添加分类模块，点击右上角「＋ 添加分类」选择首页要显示的分类（顶级分类）。</div>
    <div class="form-actions">
      <button type="submit" class="btn btn-primary">保存布局</button>
      <span class="muted small" id="home-layout-status">添加 / 删除 / 调整顺序 / 切换显示会自动保存</span>
    </div>
  </form>
</section>
<section class="panel-card section-gap" id="layout-nav">
  <div class="panel-card-head">
    <h2>顶部导航</h2>
    <button type="button" class="btn btn-primary btn-sm" id="btn-nav-add">＋ 添加分类</button>
  </div>
  <p class="layout-tip muted">控制前台顶部导航栏显示哪些分类（顶级分类与子分类均可）。点击右上角「添加分类」从阶梯下拉框中选择分类加入导航；导航卡片右上角 × 可移除；导航顺序由分类的排序值决定（数值越小越靠前，可在「分类管理」修改）。</p>
  <?php
  $navCards = array_values(array_filter($flatCats, function ($rowC) {
      return (int)($rowC['cat']['is_nav'] ?? 1) === 1;
  }));
  ?>
  <div class="nav-cards" id="nav-cards">
    <?php foreach ($navCards as $rowC): $c = $rowC['cat']; $cd = (int)$rowC['depth']; $cid = (int)$c['id']; ?>
      <div class="nav-card" data-id="<?= $cid ?>" data-sort="<?= (int)$c['sort'] ?>">
        <span class="nav-card-name"><?= $cd > 0 ? '└ ' : '' ?><?= e($c['name']) ?></span>
        <span class="nav-card-sort">排序 <?= (int)$c['sort'] ?></span>
        <button type="button" class="nav-card-x js-nav-remove" data-id="<?= $cid ?>" aria-label="移除 <?= e($c['name']) ?>" title="从顶部导航移除">×</button>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="nav-cards-empty" id="nav-empty" <?= $navCards ? 'hidden' : '' ?>>还没有添加到顶部导航的分类，点击右上角「＋ 添加分类」选择分类。</div>
</section>
<section class="panel-card section-gap" id="layout-search-ads">
  <div class="panel-card-head">
    <h2>搜索框下拉广告</h2>
    <span class="muted">最多 5 条 · 当前 <?= count($searchAds) ?> 条</span>
  </div>
  <p class="layout-tip muted">设置后，访客点击或聚焦前台搜索框会弹出下拉菜单：左侧「下拉显示文字」是自定义展示文案，右侧「绑定真实搜索词」是点击后实际搜索的关键词。例如显示文字填 <code>AAA</code>、绑定搜索词填 <code>DDD</code>，访客点击 <code>AAA</code> 即搜索 <code>DDD</code>。留空的行不生效，最多 5 条。</p>
  <form method="post" action="<?= e(admin_url('layout.php')) ?>#layout-search-ads" class="form-grid">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="search_ads">
    <div class="search-ad-rows" id="search-ads-rows">
      <?php for ($i = 0; $i < 5; $i++): $ad = $searchAds[$i] ?? ['label' => '', 'wd' => '']; ?>
        <div class="search-ad-row<?= $i > 0 ? ' ad-row-extra' : '' ?>">
          <span class="search-ad-idx"><?= $i + 1 ?></span>
          <label class="field">
            <span>下拉显示文字</span>
            <input type="text" name="ad_label[]" value="<?= e($ad['label']) ?>" maxlength="40" placeholder="例如：热门电影">
          </label>
          <label class="field">
            <span>绑定真实搜索词</span>
            <input type="text" name="ad_wd[]" value="<?= e($ad['wd']) ?>" maxlength="40" placeholder="例如：电影">
          </label>
        </div>
      <?php endfor; ?>
    </div>
    <button type="button" class="layout-expand-toggle" data-target="search-ads-rows" aria-expanded="false" aria-label="展开全部">
      <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
    </button>
    <div class="form-actions"><button class="btn btn-primary btn-sm" type="submit">保存搜索框广告</button></div>
  </form>
</section>

<section class="panel-card section-gap" id="layout-announce">
  <div class="panel-card-head">
    <h2>导航栏公告</h2>
    <span class="muted">显示在顶部导航下方，单行自动滚动</span>
  </div>
  <p class="layout-tip muted">公告文字会显示在前台顶部导航栏下方（全站页面可见，手机端同步），内容较长时自动单行滚动；留空则不显示。</p>
  <form method="post" action="<?= e(admin_url('layout.php')) ?>#layout-announce" class="form-grid">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="announcement">
    <label class="field"><span>公告文字</span>
      <input type="text" name="site_announcement" value="<?= e(setting('site_announcement')) ?>" maxlength="200" placeholder="例如：本站资源实时更新，欢迎收藏本站">
    </label>
    <div class="form-actions"><button class="btn btn-primary btn-sm" type="submit">保存导航栏公告</button></div>
  </form>
</section>
<section class="panel-card section-gap" id="layout-playnotice">
  <div class="panel-card-head">
    <h2>播放页播放器下方公告</h2>
    <span class="muted">最多 3 条 · 当前 <?= count($playNotices) ?> 条</span>
  </div>
  <p class="layout-tip muted">公告显示在播放页视频播放器正下方，宽度跟随播放器自适应缩放；多条公告会依次展示，一行显示不全时自动从左到右滚动轮播。留空的行不生效，最多 3 条。</p>
  <form method="post" action="<?= e(admin_url('layout.php')) ?>#layout-playnotice" class="form-grid">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="play_notices">
    <div class="search-ad-rows" id="play-notices-rows">
      <?php for ($i = 0; $i < 3; $i++): ?>
        <div class="search-ad-row<?= $i > 0 ? ' ad-row-extra' : '' ?>" style="grid-template-columns:26px 1fr">
          <span class="search-ad-idx"><?= $i + 1 ?></span>
          <label class="field">
            <span>公告 <?= $i + 1 ?>（留空不显示）</span>
            <input type="text" name="play_notice[]" value="<?= e($playNotices[$i] ?? '') ?>" maxlength="200" placeholder="例如：播放线路失效请切换其他线路，感谢支持">
          </label>
        </div>
      <?php endfor; ?>
    </div>
    <button type="button" class="layout-expand-toggle" data-target="play-notices-rows" aria-expanded="false" aria-label="展开全部">
      <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
    </button>
    <div class="form-actions"><button class="btn btn-primary btn-sm" type="submit">保存播放器下方公告</button></div>
  </form>
</section>

<section class="panel-card section-gap" id="layout-popup">
  <div class="panel-card-head">
    <h2>首页弹窗公告</h2>
    <span class="pill <?= $popupEnabled ? 'pill-green' : 'pill-gray' ?>">当前：<?= $popupEnabled ? '已开启' : '已关闭' ?></span>
  </div>
  <p class="layout-tip muted">开启后，客户访问网站首页时会自动弹出公告。支持加粗、斜体、下划线、字号、文字颜色、背景色、对齐方式等基础排版；内容留空时首页不会弹出。可随时手动关闭。</p>
  <form method="post" action="<?= e(admin_url('layout.php')) ?>#layout-popup" class="form-grid" id="popup-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="home_popup">
    <input type="hidden" name="home_popup_enable" value="0">
    <label class="applock-switch popup-switch">
      <input type="checkbox" name="home_popup_enable" value="1" <?= $popupEnabled ? 'checked' : '' ?>>
      <span>开启访问首页弹窗公告（默认开启）</span>
    </label>
    <div class="rte-wrap">
      <div class="rte-toolbar" id="popup-toolbar">
        <button type="button" class="rte-btn" data-cmd="bold" title="加粗"><b>B</b></button>
        <button type="button" class="rte-btn" data-cmd="italic" title="斜体"><i>I</i></button>
        <button type="button" class="rte-btn" data-cmd="underline" title="下划线"><u>U</u></button>
        <button type="button" class="rte-btn" data-cmd="strikeThrough" title="删除线"><s>S</s></button>
        <span class="rte-sep"></span>
        <select id="popup-size" class="rte-select" title="字号">
          <option value="">字号</option>
          <option value="2">小号</option>
          <option value="3">正常</option>
          <option value="4">稍大</option>
          <option value="5">大号</option>
          <option value="6">特大</option>
        </select>
        <label class="rte-color" title="文字颜色"><span>文字色</span><input type="color" id="popup-fore-color" value="#18181b"></label>
        <label class="rte-color" title="背景色"><span>背景色</span><input type="color" id="popup-bg-color" value="#fff3bf"></label>
        <span class="rte-sep"></span>
        <button type="button" class="rte-btn" data-cmd="justifyLeft" title="左对齐">左</button>
        <button type="button" class="rte-btn" data-cmd="justifyCenter" title="居中">中</button>
        <button type="button" class="rte-btn" data-cmd="justifyRight" title="右对齐">右</button>
        <button type="button" class="rte-btn" data-cmd="removeFormat" title="清除所选内容的格式">清除格式</button>
      </div>
      <div class="rte-editor" id="popup-editor" contenteditable="true" data-placeholder="输入弹窗公告内容，例如：欢迎访问本站，资源每日更新…"><?= $popupContent ?></div>
      <textarea name="home_popup_content" id="popup-content-input" hidden><?= e($popupContent) ?></textarea>
    </div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit">保存弹窗公告</button>
      <button class="btn btn-ghost" type="button" id="popup-preview-btn">预览弹窗效果</button>
    </div>
  </form>
</section>
<section class="panel-card section-gap" id="layout-applock">
  <div class="panel-card-head">
    <h2>应用内打开拦截</h2>
    <span class="pill <?= app_lock_enabled() ? 'pill-green' : 'pill-gray' ?>">当前：<?= app_lock_enabled() ? '已开启' : '已关闭' ?></span>
  </div>
  <p class="layout-tip muted">开启后，客户通过 <strong>微信 / QQ / 支付宝</strong> 内置浏览器访问网站时，会显示拦截页并提示「该站点不支持该应用直接打开，请通过浏览器访问」及本站首页地址；使用手机自带浏览器、Chrome 等正常访问不受影响。默认开启，管理员可随时手动关闭。</p>
  <form method="post" action="<?= e(admin_url('layout.php')) ?>#layout-applock" class="applock-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="app_lock">
    <input type="hidden" name="app_lock_enable" value="0">
    <label class="applock-switch">
      <input type="checkbox" name="app_lock_enable" value="1" <?= app_lock_enabled() ? 'checked' : '' ?>>
      <span>开启微信 / QQ / 支付宝应用内打开拦截（默认开启）</span>
    </label>
    <button class="btn btn-primary btn-sm" type="submit">保存设置</button>
  </form>
</section>

<!-- 首页模块：添加分类模块二级弹窗 -->
<div class="modal-mask" id="home-add-modal" hidden>
  <div class="modal-card modal-card-lg" role="dialog" aria-modal="true" aria-labelledby="home-add-title">
    <div class="modal-head">
      <div>
        <h3 id="home-add-title">添加首页分类模块</h3>
        <p class="modal-sub">选择要在前台首页显示的分类模块（仅顶级分类可作为首页模块），添加后可调整顺序或删除。</p>
      </div>
      <button type="button" class="modal-x" id="home-add-close" aria-label="关闭弹窗">×</button>
    </div>
    <form id="home-add-form" class="form-grid">
      <label class="field"><span>选择分类</span>
        <select id="home-add-select">
          <option value="0">请选择要添加的分类模块</option>
          <?php foreach ($flatCats as $rowC): if ((int)$rowC['depth'] !== 0) { continue; } $c = $rowC['cat']; $cid = (int)$c['id']; $inHome = false; foreach ($modules as $mi) { if ($mi['type'] === 'category' && (int)($mi['id'] ?? 0) === $cid && (int)$mi['show'] === 1) { $inHome = true; break; } } ?>
            <option value="<?= $cid ?>" data-name="<?= e($c['name']) ?>" data-sort="<?= (int)$c['sort'] ?>" <?= $inHome ? 'disabled' : '' ?>><?= e($c['name']) ?><?= $inHome ? '（已在首页显示）' : '' ?></option>
          <?php endforeach; ?>
        </select>
        <small class="hint">已在首页显示的分类会标记为「已在首页显示」不可重复添加。</small>
      </label>
      <div class="modal-actions">
        <button type="button" class="btn btn-ghost" id="home-add-cancel">取消</button>
        <button type="submit" class="btn btn-primary" id="home-add-save">确认添加</button>
      </div>
    </form>
  </div>
</div>

<!-- 顶部导航：添加分类二级弹窗 -->
<div class="modal-mask" id="nav-add-modal" hidden>
  <div class="modal-card modal-card-lg" role="dialog" aria-modal="true" aria-labelledby="nav-add-title">
    <div class="modal-head">
      <div>
        <h3 id="nav-add-title">添加顶部导航分类</h3>
        <p class="modal-sub">选择要显示在前台顶部导航的分类（下拉框按层级阶梯显示），添加后自动按分类排序值排列。</p>
      </div>
      <button type="button" class="modal-x" id="nav-add-close" aria-label="关闭弹窗">×</button>
    </div>
    <form id="nav-add-form" class="form-grid">
      <label class="field"><span>选择分类（按层级阶梯显示）</span>
        <select id="nav-add-select">
          <option value="0">请选择要添加的分类</option>
          <?php foreach ($flatCats as $rowC): $c = $rowC['cat']; $cd = (int)$rowC['depth']; $on = (int)($c['is_nav'] ?? 1) === 1; $label = str_repeat('　', $cd) . ($cd > 0 ? '└ ' : '') . $c['name']; ?>
            <option value="<?= (int)$c['id'] ?>" data-label="<?= e($label) ?>" data-sort="<?= (int)$c['sort'] ?>" data-name="<?= e($c['name']) ?>" data-depth="<?= $cd ?>" <?= $on ? 'disabled' : '' ?>><?= e($label) ?><?= $on ? '（已在导航）' : '' ?></option>
          <?php endforeach; ?>
        </select>
        <small class="hint">已在导航中的分类显示为「已在导航」不可重复添加；下拉框按父子层级阶梯缩进显示。</small>
      </label>
      <div class="modal-actions">
        <button type="button" class="btn btn-ghost" id="nav-add-cancel">取消</button>
        <button type="submit" class="btn btn-primary" id="nav-add-save">确认添加</button>
      </div>
    </form>
  </div>
</div>

<!-- 选择推荐影片：二级弹窗 -->
<div class="modal-mask" id="slot-modal" hidden>
  <div class="modal-card modal-card-xl" role="dialog" aria-modal="true" aria-labelledby="slot-modal-title">
    <div class="modal-head">
      <div>
        <h3 id="slot-modal-title">选择推荐影片</h3>
        <p class="modal-sub">搜索并选择要显示在首页推荐位的影片，选择后立即生效。</p>
      </div>
      <button type="button" class="modal-x" id="slot-modal-close" aria-label="关闭弹窗">×</button>
    </div>
    <div class="slot-search-row">
      <input type="text" id="slot-search-input" placeholder="输入影片名称关键词搜索（留空显示最新影片）" maxlength="60" autocomplete="off">
      <button type="button" class="btn btn-primary btn-sm" id="slot-search-btn">搜索</button>
    </div>
    <div class="slot-results" id="slot-results">
      <div class="slot-results-empty muted">输入关键词搜索影片</div>
    </div>
  </div>
</div>
<!-- 首页弹窗公告：预览 -->
<div class="modal-mask" id="popup-preview-modal" hidden>
  <div class="modal-card popup-preview-card" role="dialog" aria-modal="true" aria-labelledby="popup-preview-title">
    <div class="modal-head">
      <div><h3 id="popup-preview-title">弹窗公告预览</h3><p class="modal-sub">前台首页弹窗实际显示效果</p></div>
      <button type="button" class="modal-x" id="popup-preview-close" aria-label="关闭预览">×</button>
    </div>
    <div class="popup-preview-body" id="popup-preview-body"></div>
    <div class="modal-actions"><button type="button" class="btn btn-primary" id="popup-preview-ok">我知道了</button></div>
  </div>
</div>
<?php admin_footer(); ?>
