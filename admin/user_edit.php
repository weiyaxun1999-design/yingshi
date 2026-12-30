<?php
/** 后台：添加 / 编辑用户 */
require __DIR__ . '/inc.php';
$pdo = db();
$id = input_int('id', 0);
$user = null;
if ($id > 0) {
    $st = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$id]);
    $user = $st->fetch() ?: null;
    if (!$user) {
        flash('err', '用户不存在');
        redirect(admin_url('users.php'));
    }
}
$groups = array_values(array_filter(user_groups(true), static fn($g) => (int)($g['is_guest'] ?? 0) !== 1));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = input_str('action');

    // 二级弹窗：修改用户名（仅编辑已有用户）
    if ($action === 'rename' && $user) {
        $newName = trim((string)($_POST['username'] ?? ''));
        $err = validate_username($newName);
        if ($err === '' && $newName === (string)$user['username']) {
            $err = '新用户名与原用户名相同';
        }
        if ($err === '' && user_username_taken($newName, $id)) {
            $err = '该用户名已被占用';
        }
        if ($err !== '') {
            flash('err', $err);
            redirect(admin_url('user_edit.php') . '?id=' . $id . '&modal=rename');
        }
        $pdo->prepare('UPDATE users SET username = ?, updated_at = ? WHERE id = ?')->execute([$newName, time(), $id]);
        flash('ok', '用户名已修改为「' . $newName . '」');
        redirect(admin_url('user_edit.php') . '?id=' . $id);
    }

    // 二级弹窗：修改密码（仅编辑已有用户）
    if ($action === 'password' && $user) {
        $newPass = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        $err = validate_password($newPass);
        if ($err === '' && $confirm !== $newPass) {
            $err = '两次输入的密码不一致';
        }
        if ($err !== '') {
            flash('err', $err);
            redirect(admin_url('user_edit.php') . '?id=' . $id . '&modal=password');
        }
        $pdo->prepare('UPDATE users SET password_hash = ?, password_plain = ?, updated_at = ? WHERE id = ?')
            ->execute([password_hash($newPass, PASSWORD_DEFAULT), user_password_plain_store($newPass), time(), $id]);
        user_kick($id);
        flash('ok', '密码已修改，该用户原登录设备已全部下线');
        redirect(admin_url('user_edit.php') . '?id=' . $id);
    }

    // 快捷操作：账号到期时间 添加 1 年 / 立即到期（AJAX 或普通提交，立即生效）
    if (($action === 'extend_year' || $action === 'expire_now') && $user) {
        if ($action === 'extend_year') {
            $base = max(time(), (int)($user['expires_at'] ?? 0));
            $newTs = $base + 31536000;
            $pdo->prepare('UPDATE users SET expires_at = ?, updated_at = ? WHERE id = ?')->execute([$newTs, time(), $id]);
            $msg = '账号有效期已增加 1 年，新到期时间：' . date('Y-m-d H:i', $newTs);
            $metaText = date('Y-m-d H:i', $newTs);
        } else {
            $newTs = time();
            $pdo->prepare('UPDATE users SET expires_at = ?, updated_at = ? WHERE id = ?')->execute([$newTs, time(), $id]);
            user_kick($id);
            $msg = '账号已设为立即到期，该用户所有设备已下线';
            $metaText = date('Y-m-d H:i', $newTs) . '（已到期）';
        }
        if (is_ajax_request()) {
            json_out([
                'ok'            => true,
                'msg'           => $msg,
                'expires_value' => date('Y-m-d\TH:i', $newTs),
                'meta_text'     => $metaText,
                'kicked'        => $action === 'expire_now',
            ]);
        }
        flash('ok', $msg);
        redirect(admin_url('user_edit.php') . '?id=' . $id);
    }

    // 主表单保存：编辑时用户名 / 密码不在主表单内（改由二级弹窗修改）
    $username = $user ? (string)$user['username'] : trim((string)($_POST['username'] ?? ''));
    $password = $user ? '' : (string)($_POST['password'] ?? '');
    $groupId = input_int('group_id', (int)(default_user_group()['id'] ?? 0));
    $status = input_int('status', 1) ? 1 : 0;
    $maxDevices = max(1, min(50, input_int('max_devices', 2)));
    $inviteCode = $user ? (string)($user['invite_code'] ?? '') : '';
    $kick = input_str('kick') === '1';
    // 账号到期时间（默认一年后；编辑时留空保持原到期时间，新用户留空给一年）
    $expiresRaw = trim((string)($_POST['expires_at'] ?? ''));
    if ($expiresRaw !== '') {
        $expiresTs = strtotime(str_replace('T', ' ', $expiresRaw));
        $expiresAt = $expiresTs !== false ? (int)$expiresTs : -1;
    } else {
        $expiresAt = $user ? (int)($user['expires_at'] ?? 0) : 0;
        if ($expiresAt <= 0) {
            $expiresAt = user_expiry_default();
        }
    }

    $err = '';
    if (($e1 = validate_username($username)) !== '') {
        $err = $e1;
    } elseif ($user && $password === '') {
        // 编辑时密码留空表示不修改
    } elseif (($e2 = validate_password($password)) !== '') {
        $err = $e2;
    } elseif (!$user && user_username_taken($username, $id)) {
        $err = '该用户名已被占用';
    }
    if ($err === '' && $expiresAt <= 0) {
        $err = '到期时间格式不正确，请重新选择';
    }
    if ($err === '') {
        $gsel = user_group_find($groupId);
        if (!$gsel || (int)($gsel['is_guest'] ?? 0) === 1) {
            $groupId = (int)(default_user_group()['id'] ?? 0);
        }
    }
    if ($err !== '') {
        flash('err', $err);
    } else {
        if ($user) {
            $sql = 'UPDATE users SET group_id = ?, status = ?, expires_at = ?, max_devices = ?, updated_at = ?';
            $params = [$groupId, $status, $expiresAt, $maxDevices, time()];
            $sql .= ' WHERE id = ?';
            $params[] = $id;
            $pdo->prepare($sql)->execute($params);
            if ($status === 0 || $kick) {
                user_kick($id);
            } else {
                // 调小最大设备数时，立即按新上限清理多余的旧会话
                $st = $pdo->prepare('SELECT id FROM user_sessions WHERE user_id = ? AND expires_at > ? ORDER BY created_at ASC, id ASC');
                $st->execute([$id, time()]);
                $active = $st->fetchAll(PDO::FETCH_COLUMN);
                $needRemove = count($active) - $maxDevices;
                if ($needRemove > 0) {
                    $remove = array_map('intval', array_slice($active, 0, $needRemove));
                    $ph = implode(',', array_fill(0, count($remove), '?'));
                    $pdo->prepare("DELETE FROM user_sessions WHERE id IN ($ph)")->execute($remove);
                }
            }
            flash('ok', '用户已更新' . ($status === 0 || $kick ? '，原登录已失效' : ''));
        } else {
            $pdo->prepare('INSERT INTO users(username, password_hash, password_plain, group_id, status, expires_at, max_devices, invite_code, created_at, updated_at) VALUES(?,?,?,?,?,?,?,?,?,?)')
                ->execute([$username, password_hash($password, PASSWORD_DEFAULT), user_password_plain_store($password), $groupId, $status, $expiresAt, $maxDevices, $inviteCode, time(), time()]);
            flash('ok', '用户已添加');
        }
        redirect(admin_url('users.php'));
    }
}

$isEdit = (bool)$user;
$val = function (string $k, string $d = '') use ($user) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST[$k])) {
        return (string)$_POST[$k];
    }
    return $user ? (string)($user[$k] ?? $d) : $d;
};
$curGroup = (int)$val('group_id', (string)(default_user_group()['id'] ?? 0));
$groupAllowedId = 0;
foreach ($groups as $g) {
    if ((int)$g['id'] === $curGroup) {
        $groupAllowedId = $curGroup;
        break;
    }
}
if ($groupAllowedId === 0) {
    $curGroup = (int)(default_user_group()['id'] ?? 0);
}
$expiresValTs = 0;
$expiresRawVal = $val('expires_at', '');
if ($expiresRawVal !== '') {
    $expiresValTs = (int)strtotime(str_replace('T', ' ', $expiresRawVal));
}
if ($expiresValTs <= 0) {
    $expiresValTs = ($isEdit && (int)($user['expires_at'] ?? 0) > 0) ? (int)$user['expires_at'] : user_expiry_default();
}
$expiresVal = date('Y-m-d\TH:i', $expiresValTs);
$plainPwd = $isEdit ? user_password_plain_read((string)($user['password_plain'] ?? '')) : '';
admin_header($isEdit ? '编辑用户' : '添加用户', 'users.php');
?>
<section class="panel-card" style="max-width:760px">
  <div class="panel-card-head">
    <h2><?= $isEdit ? '编辑用户「' . e($user['username']) . '」' : '添加用户' ?></h2>
    <a class="link" href="<?= e(admin_url('users.php')) ?>">返回用户列表</a>
  </div>
  <form method="post" action="<?= e(admin_url('user_edit.php')) ?><?= $isEdit ? '?id=' . (int)$id : '' ?>" class="form-grid" id="ue-main-form">
    <?= csrf_field() ?>
    <div class="form-row-2">
      <?php if ($isEdit): ?>
      <div class="field">
        <span>用户名</span>
        <div class="field-lock">
          <input type="text" value="<?= e($user['username']) ?>" readonly tabindex="-1" aria-label="用户名">
          <button type="button" class="btn btn-ghost btn-sm" id="btn-edit-username">修改</button>
        </div>
      </div>
      <div class="field">
        <span>密码</span>
        <div class="field-lock">
          <input type="text" value="<?= e($plainPwd) ?>" placeholder="<?= $plainPwd === '' ? '旧账号无明文记录' : '' ?>" readonly tabindex="-1" aria-label="密码明文" autocomplete="off">
          <button type="button" class="btn btn-ghost btn-sm" id="btn-edit-password">修改</button>
        </div>
      </div>
      <?php else: ?>
      <label class="field">
        <span>用户名</span>
        <input type="text" name="username" value="<?= e($val('username', '')) ?>" maxlength="10" required>
        <small class="hint">3~10 位，支持中文、字母、数字、下划线、短横线</small>
      </label>
      <label class="field">
        <span>密码</span>
        <input type="text" name="password" value="" maxlength="64" autocomplete="off" placeholder="至少 6 位，任意组合" required>
        <small class="hint">至少 6 位，字母 / 数字 / 符号任意组合</small>
      </label>
      <?php endif; ?>
    </div>
    <div class="form-row-2">
      <label class="field">
        <span>用户组</span>
        <select name="group_id">
          <?php foreach ($groups as $g): ?>
            <option value="<?= (int)$g['id'] ?>" <?= $curGroup === (int)$g['id'] ? 'selected' : '' ?>><?= e($g['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field">
        <span>状态</span>
        <select name="status">
          <option value="1" <?= $val('status', '1') === '1' ? 'selected' : '' ?>>启用</option>
          <option value="0" <?= $val('status', '1') === '0' ? 'selected' : '' ?>>停用（禁止登录）</option>
        </select>
      </label>
    </div>
    <div class="form-row-3">
      <div class="field">
        <span>账号到期时间</span>
        <input type="datetime-local" name="expires_at" id="ue-expires" value="<?= e($expiresVal) ?>" required>
        <?php if ($isEdit): ?>
        <div class="exp-tools">
          <button type="button" class="btn btn-ghost btn-xs" id="btn-exp-extend">添加1年</button>
          <button type="button" class="btn btn-ghost btn-xs exp-now-btn" id="btn-exp-now">立即到期</button>
        </div>
        <?php endif; ?>
      </div>
      <label class="field">
        <span>最大登录设备数</span>
        <input type="number" name="max_devices" value="<?= e($val('max_devices', '2')) ?>" min="1" max="50" required>
      </label>
      <div class="field">
        <span>当前在线设备</span>
        <div class="rec-status">
          <?php if ($isEdit): ?>
            <span class="pill pill-blue" id="ue-online-pill"><?= user_active_session_count((int)$user['id']) ?> 台在线</span>
            <span class="muted small">上限 <?= (int)($user['max_devices'] ?? 2) ?> 台</span>
          <?php else: ?>
            <span class="muted small">新用户默认 2 台设备</span>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php if ($isEdit): ?>
      <label class="check-line"><input type="checkbox" name="kick" value="1"> <span>保存后强制该用户下线（原设备登录立即失效）</span></label>
      <div class="user-meta-grid">
        <div><span>注册时间</span><strong><?= (int)$user['created_at'] > 0 ? e(date('Y-m-d H:i:s', (int)$user['created_at'])) : '-' ?></strong></div>
        <div><span>最近登录</span><strong><?= (int)$user['last_login_at'] > 0 ? e(date('Y-m-d H:i:s', (int)$user['last_login_at'])) : '从未登录' ?></strong></div>
        <div><span>最近登录 IP</span><strong class="mono"><?= e($user['last_login_ip'] ?: '-') ?></strong></div>
        <div><span>登录到期</span><strong><?= (int)$user['token_expires'] > time() ? e(date('Y-m-d H:i:s', (int)$user['token_expires'])) : '未登录 / 已失效' ?></strong></div>
        <div><span>账号到期</span><strong id="ue-meta-expires"><?= (int)($user['expires_at'] ?? 0) > 0 ? e(date('Y-m-d H:i', (int)$user['expires_at'])) . (user_is_expired($user) ? '（已到期）' : '') : '永久' ?></strong></div>
        <div class="wide"><span>最近登录设备（UA）</span><strong class="small"><?= e($user['last_login_ua'] ?: '-') ?></strong></div>
      </div>
    <?php endif; ?>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit"><?= $isEdit ? '保存修改' : '添加用户' ?></button>
      <a class="btn btn-ghost" href="<?= e(admin_url('users.php')) ?>">取消</a>
    </div>
  </form>
</section>

<?php if ($isEdit): ?>
<!-- 修改用户名：二级弹窗 -->
<div class="modal-mask" id="ue-rename-modal" role="dialog" aria-modal="true" aria-labelledby="ue-rename-title" hidden>
  <div class="modal-card">
    <div class="modal-head">
      <div>
        <h3 id="ue-rename-title">修改用户名</h3>
        <p class="modal-sub">当前用户名：<?= e($user['username']) ?></p>
      </div>
      <button type="button" class="modal-x" data-ue-close aria-label="关闭弹窗">×</button>
    </div>
    <form method="post" action="<?= e(admin_url('user_edit.php')) ?>?id=<?= (int)$id ?>" class="form-grid">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="rename">
      <label class="field">
        <span>新用户名</span>
        <input type="text" name="username" value="" maxlength="10" required autocomplete="off" placeholder="请输入新用户名">
        <small class="hint">3~10 位，支持中文、字母、数字、下划线、短横线</small>
      </label>
      <div class="form-actions">
        <button type="submit" class="btn btn-primary">保存用户名</button>
        <button type="button" class="btn btn-ghost" data-ue-close>取消</button>
      </div>
    </form>
  </div>
</div>

<!-- 修改密码：二级弹窗 -->
<div class="modal-mask" id="ue-pwd-modal" role="dialog" aria-modal="true" aria-labelledby="ue-pwd-title" hidden>
  <div class="modal-card">
    <div class="modal-head">
      <div>
        <h3 id="ue-pwd-title">修改密码</h3>
        <p class="modal-sub">用户「<?= e($user['username']) ?>」· 修改后该用户所有登录设备立即失效</p>
      </div>
      <button type="button" class="modal-x" data-ue-close aria-label="关闭弹窗">×</button>
    </div>
    <form method="post" action="<?= e(admin_url('user_edit.php')) ?>?id=<?= (int)$id ?>" class="form-grid">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="password">
      <label class="field">
        <span>新密码</span>
        <input type="text" name="new_password" value="" maxlength="64" required autocomplete="off" placeholder="至少 6 位">
        <small class="hint">至少 6 位，字母 / 数字 / 符号任意组合</small>
      </label>
      <label class="field">
        <span>确认新密码</span>
        <input type="text" name="confirm_password" value="" maxlength="64" required autocomplete="off" placeholder="再次输入新密码">
      </label>
      <div class="form-actions">
        <button type="submit" class="btn btn-primary">保存密码</button>
        <button type="button" class="btn btn-ghost" data-ue-close>取消</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>
<?php admin_footer(); ?>
