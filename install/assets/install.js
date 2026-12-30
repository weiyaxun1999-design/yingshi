/* 安装向导交互：数据库连接测试 / 安装提交提示 */
(function () {
  'use strict';

  var dbForm = document.getElementById('db-form');
  if (dbForm) {
    var btnTest = document.getElementById('btn-test-db');
    var btnNext = document.getElementById('btn-db-next');
    var resultEl = document.getElementById('db-test-result');
    var fields = ['db_host', 'db_port', 'db_name', 'db_user', 'db_pass'];
    var tested = btnNext ? !btnNext.disabled : false;

    function setResult(html) {
      if (resultEl) resultEl.innerHTML = html;
    }
    function markDirty() {
      tested = false;
      if (btnNext) btnNext.disabled = true;
      setResult('<span class="muted">配置已更改，请重新点击「测试数据库连接」</span>');
    }
    fields.forEach(function (id) {
      var el = document.getElementById(id);
      if (el) el.addEventListener('input', markDirty);
    });

    function doTest() {
      if (!btnTest) return;
      var fd = new FormData();
      fields.forEach(function (id) {
        var el = document.getElementById(id);
        if (el) fd.append(id, el.value);
      });
      btnTest.disabled = true;
      var old = btnTest.textContent;
      btnTest.textContent = '正在测试连接…';
      setResult('<span class="muted">正在连接数据库，请稍候…</span>');
      fetch('install.php?action=test_db', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (r) {
          if (r && r.ok) {
            tested = true;
            if (btnNext) btnNext.disabled = false;
            var extra = r.ver ? '（' + r.ver + (r.tables > 0 ? '，已有 ' + r.tables + ' 张表' : '，空数据库') + '）' : '';
            setResult('<span class="ok">✔ ' + (r.msg || '连接成功') + extra + '</span>');
          } else {
            tested = false;
            if (btnNext) btnNext.disabled = true;
            setResult('<span class="bad">✖ ' + ((r && r.msg) || '连接失败') + '</span>');
          }
        })
        .catch(function (e) {
          tested = false;
          if (btnNext) btnNext.disabled = true;
          setResult('<span class="bad">✖ 请求失败：' + e.message + '</span>');
        })
        .finally(function () {
          btnTest.disabled = false;
          btnTest.textContent = old;
        });
    }
    if (btnTest) btnTest.addEventListener('click', doTest);
    dbForm.addEventListener('submit', function (e) {
      if (!tested) {
        e.preventDefault();
        doTest();
      }
    });
  }

  var installForm = document.getElementById('install-form');
  if (installForm) {
    installForm.addEventListener('submit', function () {
      var btn = document.getElementById('btn-install');
      var tip = document.getElementById('install-tip');
      if (btn) { btn.disabled = true; btn.textContent = '正在安装，请勿关闭页面…'; }
      if (tip) tip.hidden = false;
    });
  }

  var adminForm = document.getElementById('admin-form');
  if (adminForm) {
    adminForm.addEventListener('submit', function (e) {
      var p1 = adminForm.querySelector('input[name="admin_pass"]');
      var p2 = adminForm.querySelector('input[name="admin_pass2"]');
      if (p1 && p2 && p1.value !== p2.value) {
        e.preventDefault();
        alert('两次输入的管理员密码不一致');
        p2.focus();
      }
    });
  }
})();
