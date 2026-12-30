<?php
/** 播放器管理 */
require __DIR__ . '/inc.php';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = input_str('action');
    if ($action === 'import_player') {
        $raw = '';
        if (!empty($_FILES['file']) && isset($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
            if ((int)$_FILES['file']['error'] !== UPLOAD_ERR_OK) {
                json_out(['ok' => false, 'msg' => '文件上传失败（错误码 ' . (int)$_FILES['file']['error'] . '）'], 400);
            }
            if ((int)$_FILES['file']['size'] > 1024 * 1024) {
                json_out(['ok' => false, 'msg' => '文件不能超过 1MB'], 400);
            }
            $raw = (string)file_get_contents($_FILES['file']['tmp_name']);
        } elseif (trim(input_str('content')) !== '') {
            $raw = (string)input_str('content');
        }
        if (trim($raw) === '') {
            json_out(['ok' => false, 'msg' => '请选择要导入的播放器文件'], 400);
        }
        $parsed = player_export_parse($raw);
        if (!empty($parsed['ok'])) {
            // 检查编码是否已存在，给出提示（不阻止填写）
            $code = $parsed['fields']['code'];
            $dup = $pdo->prepare('SELECT name FROM play_sources WHERE code = ?');
            $dup->execute([$code]);
            $exists = $dup->fetchColumn();
            if ($exists !== false) {
                $parsed['warn'] = "播放器编码 {$code} 已存在（{$exists}），保存时会覆盖更新该播放器";
            }
        }
        json_out($parsed, !empty($parsed['ok']) ? 200 : 400);
    }
    if ($action === 'save') {
        $ajax = is_ajax_request();
        $id = input_int('id');
        $code = preg_replace('/[^A-Za-z0-9_\-]/', '', input_str('code'));
        $name = clean_text(input_str('name'), 40);
        $sort = input_int('sort', 50);
        $status = input_int('status', 1) ? 1 : 0;
        $saveFail = function (string $msg) use ($ajax) {
            if ($ajax) {
                json_out(['ok' => false, 'msg' => $msg]);
            }
            flash('err', $msg);
        };
        if ($code === '' || $name === '') {
            $saveFail('播放器编码和名称不能为空');
        } else {
            $dup = $pdo->prepare('SELECT id FROM play_sources WHERE code = ? AND id <> ?');
            $dup->execute([$code, $id]);
            if ($dup->fetchColumn()) {
                $saveFail('播放器编码已存在：' . $code);
            } elseif ($id > 0) {
                $pdo->prepare('UPDATE play_sources SET code=?, name=?, sort=?, status=? WHERE id=?')->execute([$code, $name, $sort, $status, $id]);
                play_source_map(true);
                if ($ajax) {
                    json_out(['ok' => true, 'msg' => '播放器已更新', 'player' => ['id' => $id, 'code' => $code, 'name' => $name, 'sort' => $sort, 'status' => $status]]);
                }
                flash('ok', '播放器已更新');
            } else {
                $pdo->prepare('INSERT INTO play_sources(code, name, sort, status) VALUES(?,?,?,?)')->execute([$code, $name, $sort, $status]);
                $newPid = (int)$pdo->lastInsertId();
                play_source_map(true);
                if ($ajax) {
                    json_out(['ok' => true, 'msg' => '播放器已添加', 'player' => ['id' => $newPid, 'code' => $code, 'name' => $name, 'sort' => $sort, 'status' => $status]]);
                }
                flash('ok', '播放器已添加');
            }
        }
        if ($ajax) {
            json_out(['ok' => false, 'msg' => '保存失败']);
        }
    } elseif ($action === 'delete') {
        $id = input_int('id');
        $pdo->prepare('DELETE FROM play_sources WHERE id = ?')->execute([$id]);
        flash('ok', '播放器已删除（已入库影片中的线路不受影响）');
    }
    play_source_map(true);
    redirect(admin_url('playsources.php'));
}

$list = $pdo->query('SELECT * FROM play_sources ORDER BY sort DESC, id ASC')->fetchAll();
$playSourceCounts = admin_stats_cached('play_source_counts', 600);
foreach ($list as &$pRow) {
    $pRow['video_count'] = (int)($playSourceCounts[(string)$pRow['code']] ?? 0);
}
unset($pRow);
admin_header('播放器管理', 'playsources.php');
?>
<section class="panel-card">
  <div class="panel-card-head">
    <h2>全部播放器 <span class="muted" id="player-total">共 <?= count($list) ?> 个</span></h2>
    <button type="button" class="btn btn-primary btn-sm" id="btn-add-player">＋ 添加播放器</button>
  </div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>编码</th><th>显示名称</th><th>排序</th><th>关联影片</th><th>状态</th><th class="th-actions">操作</th></tr></thead>
      <tbody>
      <?php foreach ($list as $p): ?>
        <tr>
          <td class="mono"><?= e($p['code']) ?></td>
          <td><button type="button" class="cell-edit js-player-quick" data-field="name" data-id="<?= (int)$p['id'] ?>" data-code="<?= e($p['code']) ?>" data-name="<?= e($p['name']) ?>" data-sort="<?= (int)$p['sort'] ?>" data-status="<?= (int)$p['status'] ?>" title="点击快速修改显示名称"><strong><?= e($p['name']) ?></strong></button></td>
          <td><button type="button" class="cell-edit js-player-quick" data-field="sort" data-id="<?= (int)$p['id'] ?>" data-code="<?= e($p['code']) ?>" data-name="<?= e($p['name']) ?>" data-sort="<?= (int)$p['sort'] ?>" data-status="<?= (int)$p['status'] ?>" title="点击快速修改排序"><?= (int)$p['sort'] ?></button></td>
          <td><?= (int)$p['video_count'] ?></td>
          <td><span class="pill <?= (int)$p['status'] === 1 ? 'pill-green' : 'pill-gray' ?>"><?= (int)$p['status'] === 1 ? '启用' : '停用' ?></span></td>
          <td class="td-actions"><div class="ops">
            <button type="button" class="btn btn-ghost btn-xs js-player-edit" data-id="<?= (int)$p['id'] ?>" data-code="<?= e($p['code']) ?>" data-name="<?= e($p['name']) ?>" data-sort="<?= (int)$p['sort'] ?>" data-status="<?= (int)$p['status'] ?>">编辑</button>
            <form method="post" action="<?= e(admin_url('playsources.php')) ?>" class="inline-form" data-confirm="删除播放器「<?= e($p['name']) ?>」？" data-confirm-title="删除播放器" data-confirm-ok="确认删除" data-confirm-danger="1">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
              <button class="btn btn-danger btn-xs" type="submit">删除</button>
            </form>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- 播放器快速编辑（显示名称 / 排序）：二级弹窗 -->
<div class="modal-mask" id="pa-quick-modal" role="dialog" aria-modal="true" aria-labelledby="pa-quick-title" hidden>
  <div class="modal-card">
    <div class="modal-head">
      <div>
        <h3 id="pa-quick-title">快速修改</h3>
        <p class="modal-sub" id="pa-quick-sub"></p>
      </div>
      <button type="button" class="modal-x" id="pa-quick-close" aria-label="关闭弹窗">×</button>
    </div>
    <form id="pa-quick-form" method="post" action="<?= e(admin_url('playsources.php')) ?>" class="form-grid" autocomplete="off">
      <input type="hidden" id="pa-quick-id" value="0">
      <input type="hidden" id="pa-quick-field" value="">
      <input type="hidden" id="pa-quick-code" value="">
      <input type="hidden" id="pa-quick-name" value="">
      <input type="hidden" id="pa-quick-sort" value="50">
      <input type="hidden" id="pa-quick-status" value="1">
      <label class="field">
        <span id="pa-quick-label">数值</span>
        <input type="text" id="pa-quick-value" value="" maxlength="40" required>
      </label>
      <div class="modal-actions">
        <button type="button" class="btn btn-ghost" id="pa-quick-cancel">取消</button>
        <button type="submit" class="btn btn-primary" id="pa-quick-submit">保存</button>
      </div>
    </form>
  </div>
</div>

<!-- 添加 / 编辑播放器：二级弹窗 -->
<div class="modal-mask" id="player-modal" role="dialog" aria-modal="true" aria-labelledby="player-modal-title" hidden>
  <div class="modal-card modal-card-lg">
    <div class="modal-head">
      <div>
        <h3 id="player-modal-title">添加播放器</h3>
      </div>
      <button type="button" class="modal-x" id="player-modal-close" aria-label="关闭弹窗">×</button>
    </div>
    <form method="post" action="<?= e(admin_url('playsources.php')) ?>" class="form-grid" id="player-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" id="player-form-id" value="0">
      <div class="form-row-2">
        <div class="field">
          <span>播放器编码（from）</span>
          <div class="input-addon">
            <input type="text" name="code" id="player-form-code" value="" placeholder="例如：lzm3u8" required maxlength="30">
            <button type="button" class="btn btn-ghost btn-sm" id="player-import-btn" title="导入播放器文件自动填写">导入</button>
          </div>
          <input type="file" id="player-import-file" accept=".txt,.json,.dat,.php,text/plain,application/json" hidden>
        </div>
        <label class="field"><span>显示名称</span><input type="text" name="name" id="player-form-name" value="" placeholder="例如：量子m3u8" required maxlength="40"></label>
      </div>
      <div class="form-row-2">
        <label class="field"><span>排序（越大越靠前）</span><input type="number" name="sort" id="player-form-sort" value="50"></label>
        <label class="field"><span>状态</span>
          <select name="status" id="player-form-status">
            <option value="1" selected>启用</option>
            <option value="0">停用</option>
          </select>
        </label>
      </div>
      <div class="modal-actions">
        <button type="button" class="btn btn-ghost" id="player-modal-cancel">取消</button>
        <button type="submit" class="btn btn-primary" id="player-form-submit">添加播放器</button>
      </div>
    </form>
  </div>
</div>
<?php admin_footer(); ?>
