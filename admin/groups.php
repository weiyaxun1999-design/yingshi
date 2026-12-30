<?php
/** 后台：用户组管理（列表 + 添加/编辑二级弹窗 + 删除迁移弹窗） */
require __DIR__ . '/inc.php';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = input_str('action');
    if ($action === 'save') {
        $id = input_int('id');
        $cur = $id > 0 ? user_group_find($id) : null;
        $isGuest = $cur && (int)($cur['is_guest'] ?? 0) === 1;
        $name = clean_text(input_str('name'), 40);
        $isDefault = input_str('is_default') === '1' ? 1 : 0;
        $guestBrowse = 0;
        if ($isGuest) {
            // 访客组为系统自带用户组：名称固定、不可设为默认注册用户组，只允许修改可观看分类与访客浏览开关
            $name = (string)$cur['name'];
            $isDefault = 0;
            $guestBrowse = input_str('guest_browse') === '1' ? 1 : 0;
        }
        $allCats = all_categories(true);
        $allIds = array_map(static fn($c) => (int)$c['id'], $allCats);
        $picked = [];
        foreach ((array)($_POST['cats'] ?? []) as $cid) {
            $cid = (int)$cid;
            if (in_array($cid, $allIds, true)) {
                $picked[$cid] = $cid;
            }
        }
        $picked = array_values($picked);
        if ($name === '') {
            flash('err', '用户组名称不能为空');
            redirect(admin_url('groups.php') . ($id > 0 ? '?edit=' . $id : '?add=1'));
        }
        if ($allIds && count($picked) >= count($allIds)) {
            $allowed = '*';
        } elseif (!$picked) {
            $allowed = '0';
        } else {
            $allowed = implode(',', $picked);
        }
        // 默认用户组只能有一个，且必须保留一个；访客组不可设为默认注册用户组
        if ($cur && (int)$cur['is_default'] === 1) {
            $isDefault = 1; // 默认组不允许取消默认
        }
        if ($isGuest) {
            $isDefault = 0;
        }
        if ($isDefault === 1) {
            $pdo->prepare('UPDATE user_groups SET is_default = 0 WHERE id <> ? AND is_guest = 0')->execute([$id]);
        }
        if ($id > 0) {
            if ($isGuest) {
                $pdo->prepare('UPDATE user_groups SET name = ?, allowed_cats = ?, is_default = ?, guest_browse = ? WHERE id = ?')
                    ->execute([$name, $allowed, $isDefault, $guestBrowse, $id]);
            } else {
                $pdo->prepare('UPDATE user_groups SET name = ?, allowed_cats = ?, is_default = ? WHERE id = ?')
                    ->execute([$name, $allowed, $isDefault, $id]);
            }
            flash('ok', '用户组已更新');
        } else {
            $pdo->prepare('INSERT INTO user_groups(name, allowed_cats, is_default, is_guest, guest_browse, is_system, created_at) VALUES(?,?,?,0,1,0,?)')
                ->execute([$name, $allowed, $isDefault, time()]);
            flash('ok', '用户组已添加');
        }
        if ((int)$pdo->query('SELECT COUNT(*) FROM user_groups WHERE is_default = 1 AND is_guest = 0')->fetchColumn() === 0) {
            $first = (int)$pdo->query('SELECT id FROM user_groups WHERE is_guest = 0 ORDER BY id ASC LIMIT 1')->fetchColumn();
            if ($first > 0) {
                $pdo->prepare('UPDATE user_groups SET is_default = 1 WHERE id = ?')->execute([$first]);
            }
        }
        user_groups(true);
        redirect(admin_url('groups.php'));
    } elseif ($action === 'delete') {
        $id = input_int('id');
        $g = user_group_find($id);
        if (!$g) {
            flash('err', '用户组不存在');
        } elseif ((int)($g['is_guest'] ?? 0) === 1 || (int)($g['is_system'] ?? 0) === 1) {
            flash('err', '系统自带用户组不可删除');
        } elseif ((int)$g['is_default'] === 1) {
            flash('err', '默认用户组不能删除，请先将其他用户组设为默认');
        } else {
            $st = $pdo->prepare('SELECT COUNT(*) FROM users WHERE group_id = ?');
            $st->execute([$id]);
            $cnt = (int)$st->fetchColumn();
            $target = null;
            $targetId = input_int('move_to', 0);
            if ($cnt > 0) {
                $cand = $targetId > 0 ? user_group_find($targetId) : null;
                if (!$cand || $targetId === $id || (int)($cand['is_guest'] ?? 0) === 1) {
                    flash('err', '请选择要迁移到的用户组');
                    redirect(admin_url('groups.php'));
                }
                $target = $cand;
            }
            try {
                $pdo->beginTransaction();
                $moved = 0;
                if ($target) {
                    $up = $pdo->prepare('UPDATE users SET group_id = ?, updated_at = ? WHERE group_id = ?');
                    $up->execute([(int)$target['id'], time(), $id]);
                    $moved = $up->rowCount();
                }
                $pdo->prepare('DELETE FROM user_groups WHERE id = ?')->execute([$id]);
                $pdo->commit();
                flash('ok', '用户组已删除' . ($moved > 0 ? "，{$moved} 个用户已迁移到「{$target['name']}」" : ''));
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('[groups/delete] ' . $e->getMessage());
                flash('err', '删除用户组失败，请稍后重试');
            }
        }
        user_groups(true);
        redirect(admin_url('groups.php'));
    }
    redirect(admin_url('groups.php'));
}

$groups = user_groups(true);
$cats = all_categories(true);

// 按主分类分组（每个主分类与其全部子孙分类放进同一个卡片）
$catById = [];
foreach ($cats as $c) {
    $catById[(int)$c['id']] = $c;
}
$catChildren = [];
$catTops = [];
foreach ($cats as $c) {
    $pid = (int)$c['parent_id'];
    if ($pid === 0 || !isset($catById[$pid])) {
        $catTops[] = $c;
    } else {
        $catChildren[$pid][] = $c;
    }
}

$userCounts = [];
foreach ($pdo->query('SELECT group_id, COUNT(*) n FROM users GROUP BY group_id') as $r) {
    $userCounts[(int)$r['group_id']] = (int)$r['n'];
}

$editId = input_int('edit', 0);
$adding = input_int('add', 0) === 1 && $editId <= 0;
$editing = $editId > 0 ? user_group_find($editId) : null;
if ($editId > 0 && !$editing) {
    $editId = 0;
}
$modalOpen = $adding || (bool)$editing;
$isGuestEdit = $editing && (int)($editing['is_guest'] ?? 0) === 1;
$isDefaultEdit = $editing && (int)$editing['is_default'] === 1;

if ($editing) {
    $raw = trim((string)$editing['allowed_cats']);
    $allowedAll = ($raw === '*' || $raw === '');
    $allowedIds = $allowedAll ? [] : array_map('intval', array_filter(explode(',', $raw), 'strlen'));
} else {
    $allowedAll = true;
    $allowedIds = [];
}
$renderCatTree = function (array $cat, int $depth) use (&$renderCatTree, $catChildren, $allowedAll, $allowedIds): void {
    $cid = (int)$cat['id'];
    $checked = $allowedAll || in_array($cid, $allowedIds, true);
    if ($depth === 0) {
        echo '<label class="cat-check cat-root">'
            . '<input type="checkbox" name="cats[]" value="' . $cid . '"' . ($checked ? ' checked' : '') . '>'
            . '<span>' . e($cat['name']) . '</span>'
            . '</label>';
        $kids = $catChildren[$cid] ?? [];
        if ($kids) {
            echo '<div class="cat-group-children">';
            foreach ($kids as $kid) {
                $renderCatTree($kid, 1);
            }
            echo '</div>';
        }
        return;
    }
    $pad = 6 + max(0, $depth - 1) * 12;
    echo '<label class="cat-check is-child" style="padding-left:' . $pad . 'px">'
        . '<input type="checkbox" name="cats[]" value="' . $cid . '"' . ($checked ? ' checked' : '') . '>'
        . '<span>' . e($cat['name']) . '</span>'
        . '</label>';
    foreach ($catChildren[$cid] ?? [] as $kid) {
        $renderCatTree($kid, $depth + 1);
    }
};

$deleteTargets = [];
foreach ($groups as $g) {
    if ((int)($g['is_guest'] ?? 0) !== 1) {
        $deleteTargets[] = $g;
    }
}

admin_header('用户组', 'groups.php');
?>
<section class="panel-card">
  <div class="panel-card-head">
    <h2>全部用户组</h2>
    <div class="head-tools">
      <a class="btn btn-primary btn-sm" href="<?= e(admin_url('groups.php')) ?>?add=1">＋ 添加用户组</a>
      <span class="muted">共 <?= count($groups) ?> 个</span>
    </div>
  </div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>ID</th><th>用户组名称</th><th>可观看分类</th><th>用户数</th><th class="th-actions">操作</th></tr></thead>
      <tbody>
      <?php foreach ($groups as $g): ?>
        <?php
        $raw = trim((string)$g['allowed_cats']);
        if ($raw === '*' || $raw === '') {
            $catLabel = '<span class="pill pill-green">全部分类</span>';
        } else {
            $ids = array_filter(array_map('intval', explode(',', $raw)));
            if (!$ids) {
                $catLabel = '<span class="pill pill-red">无分类（禁止观看）</span>';
            } else {
                $names = [];
                foreach ($ids as $cid) {
                    $names[] = category_name($cid) ?: ('#' . $cid);
                }
                $catLabel = '<span class="pill pill-blue">' . count($ids) . ' 个分类</span> <span class="muted small" title="' . e(implode('、', $names)) . '">' . e(mb_strimwidth(implode('、', $names), 0, 46, '…')) . '</span>';
            }
        }
        $gIsGuest = (int)($g['is_guest'] ?? 0) === 1;
        $gIsSystem = (int)($g['is_system'] ?? 0) === 1;
        $gIsDefault = (int)$g['is_default'] === 1;
        $gCount = (int)($userCounts[(int)$g['id']] ?? 0);
        ?>
        <tr>
          <td class="mono"><?= (int)$g['id'] ?></td>
          <td><strong><?= e($g['name']) ?></strong></td>
          <td><?= $catLabel ?></td>
          <td><?= $gIsGuest ? '<span class="muted">未登录访客</span>' : $gCount ?></td>
          <td class="td-actions"><div class="ops">
            <a class="btn btn-ghost btn-xs" href="<?= e(admin_url('groups.php')) ?>?edit=<?= (int)$g['id'] ?>">编辑</a>
            <?php if (!$gIsGuest && !$gIsSystem && !$gIsDefault): ?>
            <button type="button" class="btn btn-danger btn-xs js-group-delete" data-id="<?= (int)$g['id'] ?>" data-name="<?= e($g['name']) ?>" data-count="<?= $gCount ?>">删除</button>
            <?php endif; ?>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- 添加 / 编辑用户组：二级弹窗 -->
<div class="modal-mask" id="group-modal" role="dialog" aria-modal="true" aria-labelledby="group-modal-title"<?= $modalOpen ? '' : ' hidden' ?>>
  <div class="modal-card modal-card-xl group-modal-card">
    <div class="modal-head">
      <div>
        <h3 id="group-modal-title"><?= $editing ? '编辑用户组「' . e($editing['name']) . '」' : '添加用户组' ?><?php if ($isGuestEdit): ?><span class="pill pill-purple group-title-tag">访客</span><?php elseif ($isDefaultEdit): ?><span class="pill pill-amber group-title-tag">默认用户组</span><?php endif; ?></h3>
      </div>
      <a class="modal-x" href="<?= e(admin_url('groups.php')) ?>" aria-label="关闭弹窗">×</a>
    </div>
    <form method="post" action="<?= e(admin_url('groups.php')) ?>" class="form-grid" id="group-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= $editing ? (int)$editing['id'] : 0 ?>">
      <label class="field">
        <span>用户组名称</span>
        <input type="text" name="name" value="<?= e($editing['name'] ?? '') ?>" placeholder="例如：普通会员、VIP 会员" maxlength="40" <?= $isGuestEdit ? 'readonly title="访客用户组为系统自带用户组，名称不可修改"' : 'required' ?>>
      </label>
      <?php if ($isGuestEdit): ?>
      <div class="field">
        <label class="check-line">
          <input type="checkbox" name="guest_browse" value="1" <?= (int)($editing['guest_browse'] ?? 1) === 1 ? 'checked' : '' ?>>
          <span>允许游客访问除播放页外的内容</span>
        </label>
        <small class="hint">勾选：未登录可浏览首页、分类、搜索、详情页；取消勾选：未登录访问内容页需先登录。</small>
      </div>
      <?php else: ?>
      <label class="check-line">
        <input type="checkbox" name="is_default" value="1" <?= $editing && $isDefaultEdit ? 'checked' : '' ?> <?= $editing && $isDefaultEdit ? 'disabled' : '' ?>>
        <span>设为默认用户组</span>
      </label>
      <?php if ($editing && $isDefaultEdit): ?><input type="hidden" name="is_default" value="1"><?php endif; ?>
      <?php endif; ?>
      <?php if ($editing): ?>
      <div class="field">
        <div class="perm-head">
          <span>可观看的视频分类</span>
          <div class="perm-tools">
            <button type="button" class="btn btn-ghost btn-xs js-cats-all">全选</button>
            <button type="button" class="btn btn-ghost btn-xs js-cats-none">全不选</button>
          </div>
        </div>
        <div class="cat-check-grid">
          <?php if ($catTops): ?>
            <?php foreach ($catTops as $gi => $top): ?>
              <section class="cat-group cat-tone-<?= ($gi % 5) + 1 ?>">
                <?php $renderCatTree($top, 0); ?>
              </section>
            <?php endforeach; ?>
          <?php else: ?>
            <p class="muted small">还没有视频分类。</p>
          <?php endif; ?>
        </div>
        <?php if ($isGuestEdit): ?>
        <small class="hint">访客即未登录用户。勾选分类：未登录可直接播放该分类（含子分类）的影片；未勾选分类：进入播放页需先登录。访客组为系统自带用户组，不可删除，也不能设为默认注册用户组。</small>
        <?php else: ?>
        <small class="hint">默认全部勾选。取消勾选某个分类后，该用户组下的用户不可观看这个分类下的视频（首页 / 分类 / 搜索 / 详情 / 播放均会被过滤或拒绝）。</small>
        <?php endif; ?>
      </div>
      <?php endif; ?>
      <div class="form-actions">
        <button class="btn btn-primary" type="submit"><?= $editing ? '保存修改' : '添加用户组' ?></button>
        <a class="btn btn-ghost" href="<?= e(admin_url('groups.php')) ?>">取消</a>
      </div>
    </form>
  </div>
</div>

<!-- 删除用户组：选择迁移目标二级弹窗 -->
<div class="modal-mask" id="group-delete-modal" role="dialog" aria-modal="true" aria-labelledby="gd-title" hidden>
  <div class="modal-card modal-card-lg">
    <div class="modal-head">
      <div>
        <h3 id="gd-title">删除用户组</h3>
        <p class="modal-sub" id="gd-desc"></p>
      </div>
      <button type="button" class="modal-x" id="gd-close" aria-label="关闭弹窗">×</button>
    </div>
    <form method="post" action="<?= e(admin_url('groups.php')) ?>" class="form-grid" id="gd-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="id" value="">
      <div class="field" id="gd-move-wrap">
        <span>将该用户组下的用户迁移到</span>
        <select name="move_to" id="gd-move" required>
          <option value="">请选择要迁移到的用户组</option>
          <?php foreach ($deleteTargets as $tg): ?>
          <option value="<?= (int)$tg['id'] ?>"><?= e($tg['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <small class="hint" id="gd-hint">删除后不可恢复，组内用户将立即按新用户组的权限观看。</small>
      </div>
      <div class="form-actions">
        <button class="btn btn-danger" type="submit">确认删除</button>
        <button class="btn btn-ghost" type="button" id="gd-cancel">取消</button>
      </div>
    </form>
  </div>
</div>
<script>
(function () {
  var modal = document.getElementById('group-delete-modal');
  if (!modal) { return; }
  var desc = document.getElementById('gd-desc');
  var form = document.getElementById('gd-form');
  var idInput = form.querySelector('input[name="id"]');
  var wrap = document.getElementById('gd-move-wrap');
  var sel = document.getElementById('gd-move');
  var hint = document.getElementById('gd-hint');
  function close() { modal.hidden = true; }
  ['gd-close', 'gd-cancel'].forEach(function (id) {
    var el = document.getElementById(id);
    if (el) { el.addEventListener('click', close); }
  });
  modal.addEventListener('click', function (e) { if (e.target === modal) { close(); } });
  document.querySelectorAll('.js-group-delete').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var id = btn.getAttribute('data-id');
      var name = btn.getAttribute('data-name') || '';
      var cnt = parseInt(btn.getAttribute('data-count') || '0', 10) || 0;
      idInput.value = id;
      desc.textContent = '确定删除用户组「' + name + '」？' + (cnt > 0 ? '该用户组下有 ' + cnt + ' 个用户，删除前需要选择要迁移到的用户组。' : '该用户组下没有用户。');
      Array.prototype.forEach.call(sel.options, function (opt) {
        if (opt.value === '') { return; }
        opt.disabled = (opt.value === id);
      });
      sel.value = '';
      wrap.style.display = cnt > 0 ? '' : 'none';
      sel.required = cnt > 0;
      if (cnt > 0) {
        hint.textContent = '组内 ' + cnt + ' 个用户将迁移到你选择的用户组。';
      }
      modal.hidden = false;
      if (cnt > 0) { setTimeout(function () { try { sel.focus(); } catch (e) {} }, 30); }
    });
  });
})();
</script>
<?php admin_footer(); ?>
