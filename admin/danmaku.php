<?php
/**
 * 弹幕设置：总开关 / 显示设置
 */
require __DIR__ . '/inc.php';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = input_str('action');

    if ($action === 'toggle_enable') {
        $next = input_int('enable', 0) ? '1' : '0';
        save_settings(['danmaku_enable' => $next]);
        flash('ok', $next === '1' ? '弹幕总开关已开启' : '弹幕总开关已关闭（前台播放页不再加载和显示弹幕）');
        redirect(admin_url('danmaku.php') . '#dm-master');
    }

    if ($action === 'save') {
        $rawWords = (string)($_POST['block_words'] ?? '');
        $words = [];
        foreach (preg_split('/[\r\n]+/u', $rawWords) ?: [] as $w) {
            $w = trim($w);
            if ($w !== '') {
                $words[] = $w;
            }
        }
        $words = array_slice(array_values(array_unique($words)), 0, 200);
        $source = input_str('source', 'auto');
        if (!in_array($source, ['auto', 'bilibili', '247kan'], true)) {
            $source = 'auto';
        }
        $api247 = trim(input_str('api_247kan'));
        if ($api247 !== '' && !http_url_allowed($api247)) {
            $api247 = '';
        }
        save_settings([
            'danmaku_default_on'   => input_int('default_on', 0) ? '1' : '0',
            'danmaku_source'       => $source,
            'danmaku_cache_hours'  => (string)max(1, min(168, input_int('cache_hours', 12))),
            'danmaku_max_count'    => (string)max(100, min(5000, input_int('max_count', 3000))),
            'danmaku_opacity'      => (string)round(max(0.15, min(1, (float)input_str('opacity', '0.85'))), 2),
            'danmaku_font_size'    => (string)max(12, min(40, input_int('font_size', 22))),
            'danmaku_speed'        => (string)max(40, min(300, input_int('speed', 110))),
            'danmaku_max_onscreen' => (string)max(10, min(200, input_int('max_onscreen', 60))),
            'danmaku_show_scroll'  => input_int('show_scroll', 0) ? '1' : '0',
            'danmaku_show_top'     => input_int('show_top', 0) ? '1' : '0',
            'danmaku_show_bottom'  => input_int('show_bottom', 0) ? '1' : '0',
            'danmaku_block_words'  => implode("\n", $words),
            'danmaku_api_247kan'   => $api247 !== '' ? $api247 : 'http://dmk.247kan.com/',
        ]);
        flash('ok', '弹幕设置已保存');
        redirect(admin_url('danmaku.php') . '#dm-settings');
    }
    redirect(admin_url('danmaku.php'));
}

$cfg = danmaku_config();
admin_header('弹幕设置', 'danmaku.php');
?>
<section class="panel-card dm-master-card" id="dm-master">
  <div class="dm-master-row">
    <div class="dm-master-text">
      <h2>弹幕总开关 <span class="pill <?= $cfg['enabled'] ? 'pill-green' : 'pill-gray' ?>"><?= $cfg['enabled'] ? '已开启' : '已关闭' ?></span></h2>
    </div>
    <form method="post" action="<?= e(admin_url('danmaku.php')) ?>#dm-master" class="inline-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="toggle_enable">
      <input type="hidden" name="enable" value="<?= $cfg['enabled'] ? '0' : '1' ?>">
      <button type="submit" class="pill <?= $cfg['enabled'] ? 'pill-green' : 'pill-gray' ?> pill-toggle dm-master-btn" aria-pressed="<?= $cfg['enabled'] ? 'true' : 'false' ?>" title="点击切换弹幕总开关">
        <span class="dm-master-dot"></span>弹幕总开关：<?= $cfg['enabled'] ? '已开启' : '已关闭' ?>
      </button>
    </form>
  </div>
</section>

<section class="panel-card" id="dm-settings">
  <div class="panel-card-head">
    <h2>弹幕开关与显示设置</h2>
    <span class="pill <?= $cfg['enabled'] ? 'pill-green' : 'pill-gray' ?>"><?= $cfg['enabled'] ? '弹幕已开启' : '弹幕已关闭' ?></span>
  </div>
  <form method="post" action="<?= e(admin_url('danmaku.php')) ?>#dm-settings" class="form-grid form-narrow">
    <?= csrf_field() ?><input type="hidden" name="action" value="save">
    <div class="form-row-2">
      <label class="field"><span>播放页默认显示弹幕</span>
        <select name="default_on">
          <option value="1" <?= $cfg['default_on'] ? 'selected' : '' ?>>默认开启</option>
          <option value="0" <?= !$cfg['default_on'] ? 'selected' : '' ?>>默认关闭</option>
        </select>
      </label>
      <div class="field"><span>当前总开关状态</span>
        <div class="dm-master-state <?= $cfg['enabled'] ? 'is-on' : 'is-off' ?>"><?= $cfg['enabled'] ? '已开启：前台播放页加载并显示弹幕' : '已关闭：前台播放页不加载弹幕' ?></div>
      </div>
    </div>
    <div class="form-row-2">
      <label class="field"><span>弹幕库（优先来源）</span>
        <select name="source">
          <option value="auto" <?= $cfg['source'] === 'auto' ? 'selected' : '' ?>>自动：按片名匹配 B站弹幕（推荐）</option>
          <option value="bilibili" <?= $cfg['source'] === 'bilibili' ? 'selected' : '' ?>>仅 B站公开弹幕接口</option>
          <option value="247kan" <?= $cfg['source'] === '247kan' ? 'selected' : '' ?>>仅 247kan 公益弹幕库</option>
        </select>
      </label>
      <label class="field"><span>弹幕缓存时长（小时）</span>
        <input type="number" name="cache_hours" value="<?= (int)$cfg['cache_hours'] ?>" min="1" max="168">
      </label>
    </div>
    <div class="form-row-3">
      <label class="field"><span>透明度（0.15 ~ 1）</span><input type="number" name="opacity" value="<?= e((string)$cfg['opacity']) ?>" min="0.15" max="1" step="0.05"></label>
      <label class="field"><span>弹幕字号（px）</span><input type="number" name="font_size" value="<?= (int)$cfg['font_size'] ?>" min="12" max="40"></label>
      <label class="field"><span>滚动速度（px/秒）</span><input type="number" name="speed" value="<?= (int)$cfg['speed'] ?>" min="40" max="300"></label>
    </div>
    <div class="form-row-3">
      <label class="field"><span>同屏最多显示（条）</span><input type="number" name="max_onscreen" value="<?= (int)$cfg['max_onscreen'] ?>" min="10" max="200"></label>
      <label class="field"><span>单集最多拉取（条）</span><input type="number" name="max_count" value="<?= (int)$cfg['max_count'] ?>" min="100" max="5000"></label>
      <div class="field"><span>显示类型</span>
        <div class="dm-switches">
          <label><input type="checkbox" name="show_scroll" value="1" <?= $cfg['show_scroll'] ? 'checked' : '' ?>> 滚动</label>
          <label><input type="checkbox" name="show_top" value="1" <?= $cfg['show_top'] ? 'checked' : '' ?>> 顶部</label>
          <label><input type="checkbox" name="show_bottom" value="1" <?= $cfg['show_bottom'] ? 'checked' : '' ?>> 底部</label>
        </div>
      </div>
    </div>
    <label class="field"><span>屏蔽词（每行一个）</span>
      <textarea name="block_words" rows="3" placeholder="每行一个关键词"><?= e((string)setting('danmaku_block_words', '')) ?></textarea>
    </label>
    <label class="field"><span>247kan 公益弹幕库地址</span>
      <input type="text" name="api_247kan" value="<?= e(setting('danmaku_api_247kan', 'http://dmk.247kan.com/')) ?>" placeholder="http://dmk.247kan.com/">
    </label>
    <div class="form-actions"><button class="btn btn-primary" type="submit">保存弹幕设置</button></div>
  </form>
</section>
<?php admin_footer(); ?>
