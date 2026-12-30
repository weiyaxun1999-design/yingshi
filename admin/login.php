<?php
/** 后台登录 */
declare(strict_types=1);
require __DIR__ . '/../include/bootstrap.php';

if (admin_logged_in()) {
    redirect(admin_url('index.php'));
}
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    if (!csrf_check()) {
        $err = '页面已过期，请刷新后重试';
    } elseif ($username === '' || $password === '') {
        $err = '请输入账号和密码';
    } else {
        $wait = login_throttle_blocked_for('admin', $username);
        if ($wait > 0) {
            $err = '尝试次数过多，请 ' . max(1, (int)ceil($wait / 60)) . ' 分钟后再试';
        } else {
            $st = db()->prepare('SELECT * FROM admins WHERE username = ?');
            $st->execute([$username]);
            $admin = $st->fetch();
            if ($admin && password_verify($password, $admin['password_hash'])) {
                login_throttle_clear('admin', $username);
                session_regenerate_id(true);
                $_SESSION['admin_id'] = (int)$admin['id'];
                redirect(admin_url('index.php'));
            }
            login_throttle_fail('admin', $username);
            $err = '账号或密码错误';
            usleep(400000);
        }
    }
}
$siteName = setting('site_name', '影视大全');
$adminTitle = setting('admin_title', '影视采集系统');
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>登录 · <?= e($adminTitle) ?></title>
<link rel="icon" href="<?= e(site_logo()) ?>">
<link rel="shortcut icon" href="<?= e(site_logo()) ?>">
<link rel="apple-touch-icon" href="<?= e(site_logo()) ?>">
<link rel="stylesheet" href="<?= asset('css/admin.css') ?>">
</head>
<body class="login-body">
<div class="login-bento">
  <section class="login-anchor">
    <div class="anchor-badge"><?= e($adminTitle) ?></div>
    <h1>把好片<br>装进你的<br>影视站</h1>
    <p>苹果CMS 风格采集协议 · 自动建分类 · 多源合并 · 一键采集更新</p>
    <div class="anchor-pills">
      <span>XML / JSON 接口</span>
      <span>自动建分类</span>
      <span>定时入库</span>
    </div>
  </section>
  <section class="login-card">
    <h2>管理员登录</h2>
    <p class="login-sub"><?= e($siteName) ?> · 后台管理</p>
    <?php if ($err !== ''): ?><div class="alert alert-err"><?= e($err) ?></div><?php endif; ?>
    <form method="post" action="" autocomplete="off">
      <?= csrf_field() ?>
      <label class="field">
        <span>管理员账号</span>
        <input type="text" name="username" value="<?= e($_POST['username'] ?? '') ?>" placeholder="请输入账号" autocomplete="username" required autofocus>
      </label>
      <label class="field">
        <span>登录密码</span>
        <input type="password" name="password" placeholder="请输入密码" autocomplete="current-password" required>
      </label>
      <button class="btn btn-primary btn-block" type="submit">进入后台</button>
    </form>
  </section>
</div>
</body>
</html>
