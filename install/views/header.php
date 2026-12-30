<?php
/** 安装向导公共头部 */
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
$steps = [1 => '环境检测', 2 => '数据库配置', 3 => '管理员与采集源', 4 => '完成安装'];
$cur = (int)$stepNow;
?><!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>安装向导 · 影视采集系统</title>
<link rel="stylesheet" href="install/assets/install.css?v=1">
</head>
<body>
<div class="wrap">
  <header class="top">
    <div class="brand">
      <span class="brand-logo" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="3"/><path d="M10 9l5 3-5 3z" fill="currentColor" stroke="none"/></svg>
      </span>
      <div>
        <strong>影视采集系统</strong>
        <span>安装向导 · Installer</span>
      </div>
    </div>
    <div class="top-note">安装完成后请删除安装入口文件 <code>install.php</code></div>
  </header>

  <ol class="stepper">
    <?php foreach ($steps as $n => $label): ?>
      <?php
        $cls = '';
        if ($isDone) { $cls = 'done'; }
        elseif ($n < $cur) { $cls = 'done'; }
        elseif ($n === $cur) { $cls = 'active'; }
      ?>
      <li class="<?= $cls ?>">
        <span class="step-dot"><?= ($cls === 'done') ? '✓' : $n ?></span>
        <span class="step-label"><?= $n ?>. <?= $label ?></span>
      </li>
    <?php endforeach; ?>
  </ol>

  <?php if (!empty($errors)): ?>
    <div class="alert alert-err">
      <?php foreach ($errors as $er): ?><div><?= ys_h($er) ?></div><?php endforeach; ?>
    </div>
  <?php endif; ?>
