<?php
/** 后台：用户管理（含邀请码二级弹窗管理） */
require __DIR__ . '/inc.php';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = input_str('action');
    $id = input_int('id');
    // 邀请码管理（二级弹窗）：增 / 启停 / 删
    if (in_array($action, ['invite_add', 'invite_toggle', 'invite_delete', 'invite_set_group'], true)) {
        if ($action === 'invite_add') {
            $code = strtoupper(preg_replace('/[^A-Za-z0-9_\-]/', '', input_str('code')));
            $remark = clean_text(input_str('remark'), 100);
            $maxUses = max(0, input_int('max_uses', 0));
            $groupId = max(0, input_int('group_id', 0));
            if ($groupId > 0) {
                $gchk = $pdo->prepare('SELECT id FROM user_groups WHERE id = ? AND is_guest = 0 LIMIT 1');
                $gchk->execute([$groupId]);
                if (!$gchk->fetchColumn()) {
                    $groupId = 0;
                }
            }
            if ($groupId === 0) {
                $groupId = (int)$pdo->query('SELECT id FROM user_groups WHERE is_guest = 0 ORDER BY is_default DESC, id ASC LIMIT 1')->fetchColumn();
            }
            if ($code === '') {
                $code = invite_generate_code(8);
            }
            if (strlen($code) < 3 || strlen($code) > 30) {
                flash('err', '邀请码长度需为 3~30 位（字母、数字、短横线、下划线）');
            } elseif (invite_find($code)) {
                flash('err', '邀请码已存在：' . $code);
            } else {
                $pdo->prepare('INSERT INTO invite_codes(code, remark, max_uses, used_count, status, group_id, created_at) VALUES(?,?,?,0,1,?,?)')
                    ->execute([$code, $remark, $maxUses, $groupId, time()]);
                $gname = '';
                if ($groupId > 0) {
                    $gn = $pdo->prepare('SELECT name FROM user_groups WHERE id = ? LIMIT 1');
                    $gn->execute([$groupId]);
                    $gname = (string)$gn->fetchColumn();
                }
                flash('ok', '邀请码已添加：' . $code . ($maxUses > 0 ? "（最多可用 {$maxUses} 次）" : '（不限使用次数）') . ($gname !== '' ? '，注册用户组：' . $gname : ''));
            }
        } elseif ($action === 'invite_toggle' && $id > 0) {
            $pdo->prepare('UPDATE invite_codes SET status = 1 - status WHERE id = ?')->execute([$id]);
            flash('ok', '邀请码状态已切换');
        } elseif ($action === 'invite_set_group' && $id > 0) {
            $groupId = max(0, input_int('group_id', 0));
            $gchk = $pdo->prepare('SELECT id FROM user_groups WHERE id = ? AND is_guest = 0 LIMIT 1');
            $gchk->execute([$groupId]);
            if ($groupId <= 0 || !$gchk->fetchColumn()) {
                flash('err', '请选择有效的用户组');
            } else {
                $pdo->prepare('UPDATE invite_codes SET group_id = ? WHERE id = ?')->execute([$groupId, $id]);
                flash('ok', '邀请码的注册用户组已修改');
            }
        } elseif ($action === 'invite_delete' && $id > 0) {
            $pdo->prepare('DELETE FROM invite_codes WHERE id = ?')->execute([$id]);
            flash('ok', '邀请码已删除（已注册用户不受影响）');
        }
        redirect(admin_url('users.php') . '?invites=1');
    }
    if ($action === 'delete' && $id > 0) {
        $pdo->prepare('DELETE FROM user_play_history WHERE user_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
        flash('ok', '用户已删除');
    } elseif ($action === 'toggle' && $id > 0) {
        $u = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $u->execute([$id]);
        $row = $u->fetch();
        if ($row) {
            $new = (int)$row['status'] === 1 ? 0 : 1;
            $pdo->prepare('UPDATE users SET status = ?, updated_at = ? WHERE id = ?')->execute([$new, time(), $id]);
            if ($new === 0) {
                user_kick($id);
                flash('ok', '用户「' . $row['username'] . '」已停用，并已强制下线');
            } else {
                flash('ok', '用户「' . $row['username'] . '」已启用');
            }
        }
    } elseif ($action === 'kick' && $id > 0) {
        user_kick($id);
        flash('ok', '已强制该用户下线（原设备登录立即失效）');
    } elseif ($action === 'session_kick' && $id > 0) {
        // 强制下线弹窗：单设备下线（session_id > 0）或全部下线（session_id = 0）
        $sid = input_int('session_id', 0);
        if ($sid > 0) {
            $st = $pdo->prepare('DELETE FROM user_sessions WHERE id = ? AND user_id = ?');
            $st->execute([$sid, $id]);
            $msg = $st->rowCount() > 0 ? '该设备已下线' : '该设备已下线或不存在';
        } else {
            user_kick($id);
            $msg = '已强制该用户所有设备下线';
        }
        if (is_ajax_request()) {
            json_out(['ok' => true, 'msg' => $msg]);
        }
        flash('ok', $msg);
    }
    redirect(admin_url('users.php'));
}

$wd = clean_text(input_str('wd'), 40);
$per = 20;
$page = max(1, input_int('page', 1));
$where = '';
$params = [];
if ($wd !== '') {
    $where = ' WHERE u.username LIKE ? OR u.invite_code LIKE ?';
    $like = '%' . str_replace(['%', '_'], [' ', ' '], $wd) . '%';
    $params = [$like, $like];
}
$st = $pdo->prepare('SELECT COUNT(*) FROM users u' . $where);
$st->execute($params);
$total = (int)$st->fetchColumn();
$pagecount = max(1, (int)ceil($total / $per));
if ($page > $pagecount) {
    $page = $pagecount;
}
$offset = ($page - 1) * $per;
$st = $pdo->prepare('SELECT u.*, g.name AS group_name FROM users u LEFT JOIN user_groups g ON g.id = u.group_id' . $where . ' ORDER BY u.id DESC LIMIT ' . $per . ' OFFSET ' . $offset);
$st->execute($params);
$users = $st->fetchAll();
$activeSessions = [];
foreach ($pdo->query('SELECT user_id, COUNT(*) AS n FROM user_sessions WHERE expires_at > ' . time() . ' GROUP BY user_id') as $r) {
    $activeSessions[(int)$r['user_id']] = (int)$r['n'];
}
// 在线统计改为按会话表统计
$onlineCount = array_sum($activeSessions);

$stats = [
    'total' => (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'active' => (int)$pdo->query('SELECT COUNT(*) FROM users WHERE status = 1')->fetchColumn(),
    'online' => $onlineCount,
    'groups' => (int)$pdo->query('SELECT COUNT(*) FROM user_groups')->fetchColumn(),
];

// 邀请码数据（弹窗内展示）
$invites = $pdo->query('SELECT * FROM invite_codes ORDER BY id DESC')->fetchAll();
$userGroups = $pdo->query('SELECT id, name, is_default FROM user_groups WHERE is_guest = 0 ORDER BY is_default DESC, id ASC')->fetchAll();
$defaultGroupId = 0;
foreach ($userGroups as $g) {
    if ((int)$g['is_default'] === 1) {
        $defaultGroupId = (int)$g['id'];
        break;
    }
}
if ($defaultGroupId === 0 && $userGroups) {
    $defaultGroupId = (int)$userGroups[0]['id'];
}
$regByCode = [];
foreach ($pdo->query('SELECT invite_code, COUNT(*) n FROM users WHERE invite_code <> "" GROUP BY invite_code') as $r) {
    $regByCode[(string)$r['invite_code']] = (int)$r['n'];
}
$inviteTotal = count($invites);

admin_header('用户管理', 'users.php');
?>
<div class="bento bento-dash section-gap" style="margin-bottom:18px">
  <div class="panel-card metric-card"><span class="metric-label">全部用户</span><div class="metric-num"><?= $stats['total'] ?></div></div>
  <div class="panel-card metric-card"><span class="metric-label">启用中</span><div class="metric-num"><?= $stats['active'] ?></div></div>
  <div class="panel-card metric-card"><span class="metric-label">当前在线（有效登录）</span><div class="metric-num"><?= $stats['online'] ?></div></div>
  <div class="panel-card metric-card"><span class="metric-label">用户组</span><div class="metric-num"><?= $stats['groups'] ?></div></div>
</div>

<section class="panel-card">
  <div class="panel-card-head">
    <h2>用户列表 <span class="muted">共 <?= $total ?> 个</span></h2>
    <div class="head-tools">
      <form method="get" action="<?= e(admin_url('users.php')) ?>" class="inline-form search-inline">
        <input type="text" name="wd" value="<?= e($wd) ?>" placeholder="搜索用户名 / 邀请码" maxlength="40">
        <button class="btn btn-ghost btn-sm" type="submit">搜索</button>
      </form>
      <button class="btn btn-ghost btn-sm" type="button" id="btn-invites">邀请码管理 <span class="pill pill-blue"><?= $inviteTotal ?></span></button>
      <a class="btn btn-primary btn-sm" href="<?= e(admin_url('user_edit.php')) ?>">＋ 添加用户</a>
    </div>
  </div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>ID</th><th>用户名</th><th>用户组</th><th>状态</th><th>账号到期</th><th>登录设备</th><th>邀请码</th><th>注册时间</th><th>最近登录</th><th>登录到期</th><th class="th-actions">操作</th></tr></thead>
      <tbody>
      <?php if ($users): ?>
        <?php foreach ($users as $u): ?>
        <tr>
          <td class="mono"><?= (int)$u['id'] ?></td>
          <td><strong><?= e($u['username']) ?></strong></td>
          <td><span class="pill pill-blue"><?= e($u['group_name'] ?: '未分组') ?></span></td>
          <td><span class="pill <?= (int)$u['status'] === 1 ? 'pill-green' : 'pill-gray' ?>"><?= (int)$u['status'] === 1 ? '启用' : '停用' ?></span></td>
          <td class="nowrap"><?php $expTs = (int)($u['expires_at'] ?? 0); ?><?php if ($expTs > 0 && $expTs <= time()): ?><span class="pill pill-red">已到期 <?= e(date('Y-m-d', $expTs)) ?></span><?php else: ?><?= $expTs > 0 ? e(date('Y-m-d', $expTs)) : '永久' ?><?php endif; ?></td>
          <td class="nowrap"><span class="pill <?= ((int)($activeSessions[(int)$u['id']] ?? 0)) >= (int)($u['max_devices'] ?? 2) ? 'pill-amber' : 'pill-blue' ?>"><?= (int)($activeSessions[(int)$u['id']] ?? 0) ?> / <?= (int)($u['max_devices'] ?? 2) ?></span></td>
          <td class="mono"><?= e($u['invite_code'] ?: '-') ?></td>
          <td class="nowrap"><?= (int)$u['created_at'] > 0 ? e(date('Y-m-d H:i', (int)$u['created_at'])) : '-' ?></td>
          <td class="nowrap"><?= (int)$u['last_login_at'] > 0 ? e(date('m-d H:i', (int)$u['last_login_at'])) . '<span class="muted small"> · ' . e($u['last_login_ip']) . '</span>' : '<span class="muted">从未登录</span>' ?></td>
          <td class="nowrap"><?php
            $expTxt = '';
            if ((int)($activeSessions[(int)$u['id']] ?? 0) > 0) {
                $ste = $pdo->prepare('SELECT MAX(expires_at) FROM user_sessions WHERE user_id = ? AND expires_at > ?');
                $ste->execute([(int)$u['id'], time()]);
                $expTxt = date('Y-m-d H:i', (int)$ste->fetchColumn());
            }
            echo $expTxt !== '' ? e($expTxt) : '<span class="muted">未登录/已失效</span>';
          ?></td>
          <td class="td-actions"><div class="ops">
            <a class="btn btn-ghost btn-xs" href="<?= e(admin_url('user_edit.php')) ?>?id=<?= (int)$u['id'] ?>">编辑</a>
            <button type="button" class="btn btn-ghost btn-xs js-user-sessions" data-id="<?= (int)$u['id'] ?>" data-name="<?= e($u['username']) ?>" title="查看登录设备，可对单个设备下线">强制下线</button>
            <form method="post" action="<?= e(admin_url('users.php')) ?>" class="inline-form">
              <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
              <button class="btn btn-ghost btn-xs" type="submit"><?= (int)$u['status'] === 1 ? '停用' : '启用' ?></button>
            </form>
            <form method="post" action="<?= e(admin_url('users.php')) ?>" class="inline-form" data-confirm="确定删除用户「<?= e($u['username']) ?>」？删除后该用户将无法再登录，历史数据不保留。" data-confirm-title="删除用户" data-confirm-ok="确认删除" data-confirm-danger="1">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
              <button class="btn btn-danger btn-xs" type="submit">删除</button>
            </form>
            <button type="button" class="btn btn-ghost btn-xs js-user-history" data-id="<?= (int)$u['id'] ?>" data-name="<?= e($u['username']) ?>">播放历史</button>
          </div></td>
        </tr>
        <?php endforeach; ?>
      <?php else: ?>
        <tr><td colspan="11" class="muted" style="text-align:center;padding:28px"><?= $wd !== '' ? '没有找到匹配的用户' : '还没有注册用户，可点击右上角「添加用户」手动创建，或让用户凭邀请码在前台注册。' ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= pagination_html($page, $pagecount, ['wd' => $wd !== '' ? $wd : null], admin_url('users.php')) ?>
</section>

<!-- 邀请码管理：二级弹窗 -->
<div class="modal-mask" id="invites-modal" hidden>
  <div class="modal-card modal-card-xl" role="dialog" aria-modal="true" aria-labelledby="invites-modal-title">
    <div class="modal-head">
      <div>
        <h3 id="invites-modal-title">邀请码管理</h3>
        <p class="modal-sub">前台注册必须填写有效邀请码；可用次数填 0 表示不限次数，达到上限或停用后自动失效。</p>
      </div>
      <button type="button" class="modal-x" id="invites-close" aria-label="关闭弹窗">×</button>
    </div>
    <div class="invites-flash"></div>
    <form method="post" action="<?= e(admin_url('users.php')) ?>" class="invite-add-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="invite_add">
      <label class="field"><span>邀请码（留空自动生成）</span><input type="text" name="code" placeholder="留空自动生成，或自行输入" maxlength="30"></label>
      <label class="field"><span>可用次数（0 = 不限）</span><input type="number" name="max_uses" value="0" min="0" max="100000"></label>
      <label class="field"><span>注册用户组</span>
        <select name="group_id">
          <?php foreach ($userGroups as $g): ?>
            <option value="<?= (int)$g['id'] ?>" <?= (int)$g['id'] === $defaultGroupId ? 'selected' : '' ?>><?= e($g['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><span>备注（可选）</span><input type="text" name="remark" placeholder="例如：给某某的邀请码 / 活动赠送" maxlength="100"></label>
      <button class="btn btn-primary btn-sm" type="submit">添加邀请码</button>
    </form>
    <div class="table-wrap invite-table-wrap">
      <table class="table">
        <thead><tr><th>邀请码</th><th>注册用户组</th><th>备注</th><th>使用情况</th><th>状态</th><th>创建时间</th><th class="th-actions">操作</th></tr></thead>
        <tbody>
        <?php if ($invites): ?>
          <?php foreach ($invites as $ic): $used = (int)$ic['used_count']; $max = (int)$ic['max_uses']; $icGid = (int)($ic['group_id'] ?? 0); ?>
          <tr>
            <td><span class="invite-code mono"><?= e($ic['code']) ?></span> <button type="button" class="btn btn-ghost btn-xs" onclick="copyText('<?= e($ic['code']) ?>', '已复制邀请码：<?= e($ic['code']) ?>')">复制</button></td>
            <td>
              <form method="post" action="<?= e(admin_url('users.php')) ?>" class="inline-form" title="修改该邀请码注册后的用户组">
                <?= csrf_field() ?><input type="hidden" name="action" value="invite_set_group"><input type="hidden" name="id" value="<?= (int)$ic['id'] ?>">
                <?php $icSel = $icGid > 0 ? $icGid : $defaultGroupId; ?>
                <select name="group_id" class="invite-group-select" onchange="this.form.submit()">
                  <?php foreach ($userGroups as $g): ?>
                    <option value="<?= (int)$g['id'] ?>" <?= $icSel === (int)$g['id'] ? 'selected' : '' ?>><?= e($g['name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </form>
            </td>
            <td><?= e($ic['remark'] !== '' ? $ic['remark'] : '-') ?></td>
            <td><?= $used ?> / <?= $max > 0 ? $max : '不限' ?> <span class="muted small">（注册 <?= (int)($regByCode[(string)$ic['code']] ?? 0) ?> 人）</span></td>
            <td><span class="pill <?= (int)$ic['status'] === 1 ? 'pill-green' : 'pill-gray' ?>"><?= (int)$ic['status'] === 1 ? '可用' : '停用' ?></span></td>
            <td class="nowrap"><?= e(date('Y-m-d H:i', (int)$ic['created_at'])) ?></td>
            <td class="td-actions"><div class="ops">
              <form method="post" action="<?= e(admin_url('users.php')) ?>" class="inline-form">
                <?= csrf_field() ?><input type="hidden" name="action" value="invite_toggle"><input type="hidden" name="id" value="<?= (int)$ic['id'] ?>">
                <button class="btn btn-ghost btn-xs" type="submit"><?= (int)$ic['status'] === 1 ? '停用' : '启用' ?></button>
              </form>
              <form method="post" action="<?= e(admin_url('users.php')) ?>" class="inline-form" data-confirm="确定删除邀请码「<?= e($ic['code']) ?>」？删除后无法再用它注册。" data-confirm-title="删除邀请码" data-confirm-ok="确认删除" data-confirm-danger="1">
                <?= csrf_field() ?><input type="hidden" name="action" value="invite_delete"><input type="hidden" name="id" value="<?= (int)$ic['id'] ?>">
                <button class="btn btn-danger btn-xs" type="submit">删除</button>
              </form>
            </div></td>
          </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr><td colspan="7" class="muted" style="text-align:center;padding:24px">还没有邀请码，添加一个后用户才能在前台注册。</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
    <div class="modal-foot">
      <span class="muted">共 <?= $inviteTotal ?> 个邀请码</span>
      <button class="btn btn-ghost btn-sm" type="button" id="invites-close-btn">关闭</button>
    </div>
  </div>
</div>
<!-- 强制下线：登录设备二级弹窗 -->
<div class="modal-mask" id="user-sessions-modal" hidden>
  <div class="modal-card modal-card-xl" role="dialog" aria-modal="true" aria-labelledby="user-sessions-title">
    <div class="modal-head">
      <div>
        <h3 id="user-sessions-title">登录设备</h3>
        <p class="modal-sub" id="user-sessions-sub">查看该用户当前在线的设备，可对单个设备下线</p>
      </div>
      <button type="button" class="modal-x" id="user-sessions-close" aria-label="关闭弹窗">×</button>
    </div>
    <div class="user-history-body" id="user-sessions-body"></div>
    <div class="modal-foot">
      <span class="muted" id="user-sessions-foot"></span>
      <div class="ops">
        <button type="button" class="btn btn-danger btn-sm" id="user-sessions-kick-all">全部下线</button>
        <button type="button" class="btn btn-ghost btn-sm" id="user-sessions-close-btn">关闭</button>
      </div>
    </div>
  </div>
</div>

<!-- 播放历史：二级弹窗 -->
<div class="modal-mask" id="user-history-modal" hidden>
  <div class="modal-card modal-card-xl" role="dialog" aria-modal="true" aria-labelledby="user-history-title">
    <div class="modal-head">
      <div>
        <h3 id="user-history-title">播放历史</h3>
        <p class="modal-sub" id="user-history-sub">查看该用户最近观看过的影片</p>
      </div>
      <button type="button" class="modal-x" id="user-history-close" aria-label="关闭弹窗">×</button>
    </div>
    <div class="user-history-body" id="user-history-body"></div>
    <div class="modal-foot">
      <span class="muted" id="user-history-foot"></span>
      <button type="button" class="btn btn-ghost btn-sm" id="user-history-close-btn">关闭</button>
    </div>
  </div>
</div>
<?php admin_footer(); ?>
