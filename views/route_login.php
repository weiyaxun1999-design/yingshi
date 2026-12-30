<?php
/** 前台用户登录 */
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
if (current_user()) {
    redirect('/');
}
$redirect = safe_redirect_target((string)($_POST['redirect'] ?? input_str('redirect', '/')));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    if (!csrf_check()) {
        flash('err', '页面已过期，请刷新后重试');
    } elseif ($username === '' || $password === '') {
        flash('err', '请输入用户名和密码');
    } else {
        $wait = login_throttle_blocked_for('user', $username);
        if ($wait > 0) {
            flash('err', '尝试次数过多，请 ' . max(1, (int)ceil($wait / 60)) . ' 分钟后再试');
        } else {
            $res = user_authenticate($username, $password);
            if (empty($res['ok'])) {
                login_throttle_fail('user', $username);
                flash('err', (string)$res['error']);
            } else {
                $u = $res['user'];
                login_throttle_clear('user', $username);
                user_login_session($u);
                flash('ok', '登录成功，欢迎回来 ' . $u['username']);
                redirect($redirect);
            }
        }
    }
}
$pageTitle = '用户登录 - ' . $siteName;
$navActive = '';
include __DIR__ . '/header.php';
?>
<div class="container auth-wrap">
  <section class="auth-card">
    <div class="auth-head">
      <span class="auth-badge">会员登录</span>
      <h1>欢迎回来</h1>
    </div>
    <form method="post" action="<?= e(front_url('login')) ?>" class="auth-form">
      <?= csrf_field() ?>
      <input type="hidden" name="redirect" value="<?= e($redirect) ?>">
      <label class="auth-field">
        <span>用户名</span>
        <input type="text" name="username" value="<?= e((string)($_POST['username'] ?? '')) ?>" placeholder="请输入用户名" maxlength="10" autocomplete="username" required autofocus>
      </label>
      <label class="auth-field">
        <span>密码</span>
        <input type="password" name="password" placeholder="请输入密码" maxlength="64" autocomplete="current-password" required>
      </label>
      <button class="btn btn-primary btn-lg btn-block" type="submit">登录</button>
    </form>
    <p class="auth-foot">还没有账号？<a href="<?= e(front_url('register', $redirect !== '/' ? ['redirect' => $redirect] : [])) ?>">立即注册</a>（注册需填写邀请码）</p>
  </section>
</div>
<?php include __DIR__ . '/footer.php'; ?>
