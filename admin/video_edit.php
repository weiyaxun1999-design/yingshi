<?php
/** 编辑视频 */
require __DIR__ . '/inc.php';
$id = input_int('id');
$v = find_video($id);
if (!$v) {
    flash('err', '影片不存在');
    redirect(admin_url('videos.php'));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $data = [
        'name'        => clean_text(input_str('name'), 120),
        'category_id' => input_int('category_id'),
        'pic'         => trim(input_str('pic')),
        'remarks'     => clean_text(input_str('remarks'), 60),
        'serial'      => clean_text(input_str('serial'), 20),
        'actor'       => clean_text(input_str('actor'), 200),
        'director'    => clean_text(input_str('director'), 120),
        'year'        => clean_text(input_str('year'), 10),
        'area'        => clean_text(input_str('area'), 20),
        'lang'        => clean_text(input_str('lang'), 20),
        'content'     => clean_multi(input_str('content')),
        'status'      => input_int('status', 1) ? 1 : 0,
        'is_lock'     => input_int('lock', 0) ? 1 : 0,
    ];
    if ($data['name'] === '') {
        flash('err', '影片名称不能为空');
    } else {
        // 首页推荐位已移至「页面布局」管理，此处保存不再改动 recommend 字段
        $st = db()->prepare('UPDATE videos SET name=?, category_id=?, pic=?, remarks=?, serial=?, actor=?, director=?, year=?, area=?, lang=?, content=?, status=?, is_lock=?, time_update=? WHERE id=?');
        $st->execute([$data['name'], $data['category_id'], $data['pic'], $data['remarks'], $data['serial'], $data['actor'], $data['director'], $data['year'], $data['area'], $data['lang'], $data['content'], $data['status'], $data['is_lock'], time(), $id]);
        flash('ok', '影片已保存');
        redirect(admin_url('video_edit.php') . '?id=' . $id);
    }
}
$lines = video_play_lines($v);
$cats = all_categories();
admin_header('编辑影片', 'videos.php');
?>
<div class="bento bento-2col">
  <section class="panel-card">
    <div class="panel-card-head">
      <h2>编辑《<?= e($v['name']) ?>》</h2>
      <a class="link" href="<?= e(admin_url('videos.php')) ?>">返回视频库</a>
    </div>
    <form method="post" action="" class="form-grid">
      <?= csrf_field() ?>
      <div class="form-row-2">
        <label class="field"><span>影片名称</span><input type="text" name="name" value="<?= e($v['name']) ?>" required maxlength="120"></label>
        <label class="field"><span>所属分类</span>
          <select name="category_id">
            <?= category_options_html((int)$v['category_id']) ?>
          </select>
        </label>
      </div>
      <label class="field"><span>封面图地址（仅保存外链，不下载到本地）</span><input type="text" name="pic" value="<?= e($v['pic']) ?>" placeholder="https://..."></label>
      <div class="form-row-3">
        <label class="field"><span>状态备注</span><input type="text" name="remarks" value="<?= e($v['remarks']) ?>" maxlength="60"></label>
        <label class="field"><span>连载集数</span><input type="text" name="serial" value="<?= e($v['serial']) ?>" maxlength="20"></label>
        <label class="field"><span>上映年份</span><input type="text" name="year" value="<?= e($v['year']) ?>" maxlength="10"></label>
      </div>
      <div class="form-row-3">
        <label class="field"><span>地区</span><input type="text" name="area" value="<?= e($v['area']) ?>" maxlength="20"></label>
        <label class="field"><span>语言</span><input type="text" name="lang" value="<?= e($v['lang']) ?>" maxlength="20"></label>
        <label class="field"><span>发布状态</span>
          <select name="status">
            <option value="1" <?= (int)$v['status'] === 1 ? 'selected' : '' ?>>已发布</option>
            <option value="0" <?= (int)$v['status'] === 0 ? 'selected' : '' ?>>已下架</option>
          </select>
        </label>
      </div>
      <label class="field"><span>主演</span><input type="text" name="actor" value="<?= e($v['actor']) ?>" maxlength="200"></label>
      <label class="field"><span>导演</span><input type="text" name="director" value="<?= e($v['director']) ?>" maxlength="120"></label>
      <label class="field"><span>剧情简介</span><textarea name="content" rows="7"><?= e($v['content']) ?></textarea></label>
      <label class="check-line"><input type="checkbox" name="lock" value="1" <?= (int)$v['is_lock'] === 1 ? 'checked' : '' ?>> <span>锁定影片（采集更新时跳过，不覆盖任何字段）</span></label>
      <div class="form-actions">
        <button class="btn btn-primary" type="submit">保存修改</button>
        <a class="btn btn-ghost" href="<?= e(front_url('detail', ['id' => $id])) ?>" target="_blank" rel="noopener">前台查看</a>
      </div>
    </form>
  </section>

  <section class="panel-card">
    <div class="panel-card-head"><h2>播放线路</h2><span class="muted">来自采集接口，自动合并</span></div>
    <?php if ($lines): ?>
      <div class="line-info-list">
        <?php foreach ($lines as $line): ?>
          <div class="line-info-card">
            <div class="line-info-head">
              <strong><?= e($line['name']) ?></strong>
              <code class="mono"><?= e($line['code']) ?></code>
              <span class="pill pill-blue"><?= count($line['episodes']) ?> 集</span>
            </div>
            <div class="line-info-eps">
              <?php foreach (array_slice($line['episodes'], 0, 12) as $ep): ?>
                <span class="ep-chip" title="<?= e($ep['url']) ?>"><?= e($ep['name']) ?></span>
              <?php endforeach; ?>
              <?php if (count($line['episodes']) > 12): ?><span class="ep-chip muted">…共 <?= count($line['episodes']) ?> 集</span><?php endif; ?>
            </div>
            <div class="line-info-url mono"><?= e(mb_substr($line['episodes'][0]['url'] ?? '', 0, 80)) ?><?= mb_strlen($line['episodes'][0]['url'] ?? '') > 80 ? '…' : '' ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="empty-box"><p>该影片暂无播放地址，重新采集该影片所属分类即可补全。</p></div>
    <?php endif; ?>
    <div class="meta-kv">
      <div><span>来源采集源</span><strong><?= e((int)$v['source_id'] > 0 ? (find_source((int)$v['source_id'])['name'] ?? '已删除') : '手动添加') ?></strong></div>
      <div><span>远程 ID</span><strong class="mono"><?= e($v['remote_id'] ?: '-') ?></strong></div>
      <div><span>入库时间</span><strong><?= e(fmt_time((int)$v['time_add'])) ?></strong></div>
      <div><span>播放次数</span><strong><?= (int)$v['hits'] ?></strong></div>
    </div>
  </section>
</div>
<?php admin_footer(); ?>
