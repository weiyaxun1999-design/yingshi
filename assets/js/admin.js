/* 后台交互脚本：复制订阅链接 / 分类绑定 / 自动匹配 / 采集控制台 / 实时日志 */
(function () {
  'use strict';

  var pageCsrf = window.__ADMIN_CSRF__ || '';
  var adminBase = window.__ADMIN_BASE__ || '/admin/';

  /* ======================= 后台全局：原生表单提交后恢复滚动位置/锚点 ======================= */
  var ADMIN_SCROLL_KEY = 'ys_admin_scroll_pos';
  var rememberAdminScroll = function () {
    try {
      sessionStorage.setItem(ADMIN_SCROLL_KEY, JSON.stringify({ path: location.pathname, y: window.scrollY, t: Date.now() }));
    } catch (e) {}
  };
  window.rememberAdminScroll = rememberAdminScroll;
  // 冒泡阶段记录：仅原生 POST 表单提交（会整页跳转）才记录；AJAX 表单已 preventDefault 不记录，避免残留旧位置
  window.addEventListener('submit', function (e) {
    if (e.defaultPrevented) return;
    var f = e.target;
    if (!f || f.tagName !== 'FORM') return;
    var method = (f.getAttribute('method') || 'get').toLowerCase();
    if (method !== 'post') return;
    rememberAdminScroll();
  }, false);
  // 页面重新加载后，如果仍停留在同一后台页面，恢复到之前的滚动位置（避免删除/启停/保存后跳回顶部）
  (function () {
    try {
      if ('scrollRestoration' in history) { history.scrollRestoration = 'manual'; }
      var raw = sessionStorage.getItem(ADMIN_SCROLL_KEY);
      if (!raw) return;
      var data = JSON.parse(raw);
      sessionStorage.removeItem(ADMIN_SCROLL_KEY);
      if (!data || data.path !== location.pathname || (Date.now() - data.t) > 60000 || !(data.y > 0)) return;
      var apply = function () { try { window.scrollTo(0, data.y); } catch (e) {} };
      apply();
      window.addEventListener('load', apply);
      setTimeout(apply, 60);
    } catch (e) {}
  })();
  if (adminBase.charAt(adminBase.length - 1) !== '/') { adminBase += '/'; }
  var app = document.getElementById('collect-app');
  var csrf = (app && app.dataset.csrf) || pageCsrf;

  function post(action, payload) {
    var body = new URLSearchParams();
    body.append('action', action);
    Object.keys(payload || {}).forEach(function (k) {
      body.append(k, payload[k] == null ? '' : payload[k]);
    });
    return fetch(adminBase + 'api.php?action=' + encodeURIComponent(action), {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-CSRF-Token': csrf,
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      },
      body: body.toString()
    }).then(function (res) {
      return res.text().then(function (text) {
        var data;
        try { data = JSON.parse(text); } catch (e) { throw new Error('服务器返回异常：' + text.slice(0, 80)); }
        if (!res.ok && data && data.msg) { throw new Error(data.msg); }
        return data;
      });
    });
  }

  var toastTimer = null;
  function showToast(msg, ok) {
    var el = document.querySelector('.toast');
    if (!el) {
      el = document.createElement('div');
      el.className = 'toast';
      document.body.appendChild(el);
    }
    el.textContent = msg;
    el.className = 'toast show ' + (ok ? 'ok' : 'err');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { el.className = 'toast ' + (ok ? 'ok' : 'err'); }, 4200);
  }

  /* 复制文本（支持 http 环境） */
  window.copyText = function (text, okMsg) {
    function done() { showToast('✔ ' + (okMsg || '已复制订阅链接：打开宝塔「计划任务」→ 任务类型选「访问URL」→ 粘贴保存即可'), true); }
    function fallback() {
      var ta = document.createElement('textarea');
      ta.value = text;
      ta.setAttribute('readonly', '');
      ta.style.position = 'fixed';
      ta.style.left = '-9999px';
      document.body.appendChild(ta);
      ta.select();
      var ok = false;
      try { ok = document.execCommand('copy'); } catch (e) {}
      document.body.removeChild(ta);
      if (ok) done(); else showToast('复制失败，请手动选中输入框中的链接复制', false);
    }
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(done).catch(fallback);
    } else {
      fallback();
    }
  };

  /* 全选本页 */
  var checkAll = document.getElementById('check-all');
  if (checkAll) {
    checkAll.addEventListener('change', function () {
      document.querySelectorAll('.row-check').forEach(function (cb) { cb.checked = checkAll.checked; });
    });
  }
  /* ======================= HTML 确认 / 提示弹窗（替代浏览器原生 confirm/alert） ======================= */
  var ysDlg = { modal: null, ok: null, cancel: null, title: null, msg: null, card: null, resolve: null, alertOnly: false };
  function ysDlgEnsure() {
    if (ysDlg.modal) return;
    var mask = document.createElement('div');
    mask.className = 'modal-mask';
    mask.id = 'ys-dialog-mask';
    mask.hidden = true;
    mask.innerHTML = '<div class="modal-card ys-dialog-card" role="alertdialog" aria-modal="true" aria-labelledby="ys-dialog-title">'
      + '<div class="ys-dialog-head"><span class="ys-dialog-icon" id="ys-dialog-icon">!</span><h3 id="ys-dialog-title">请确认</h3></div>'
      + '<p class="ys-dialog-msg" id="ys-dialog-msg"></p>'
      + '<div class="modal-actions"><button type="button" class="btn btn-ghost" id="ys-dialog-cancel">取消</button>'
      + '<button type="button" class="btn btn-primary" id="ys-dialog-ok">确定</button></div></div>';
    document.body.appendChild(mask);
    ysDlg.modal = mask;
    ysDlg.card = mask.querySelector('.ys-dialog-card');
    ysDlg.ok = document.getElementById('ys-dialog-ok');
    ysDlg.cancel = document.getElementById('ys-dialog-cancel');
    ysDlg.title = document.getElementById('ys-dialog-title');
    ysDlg.msg = document.getElementById('ys-dialog-msg');
    ysDlg.ok.addEventListener('click', function () { ysDlgClose(true); });
    ysDlg.cancel.addEventListener('click', function () { ysDlgClose(false); });
    mask.addEventListener('click', function (e) { if (e.target === mask) ysDlgClose(ysDlg.alertOnly ? true : false); });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && ysDlg.modal && !ysDlg.modal.hidden) {
        e.stopPropagation();
        ysDlgClose(ysDlg.alertOnly ? true : false);
      }
    }, true);
  }
  function ysDlgClose(result) {
    if (!ysDlg.modal) return;
    ysDlg.modal.hidden = true;
    var r = ysDlg.resolve;
    ysDlg.resolve = null;
    if (r) { r(result); }
  }
  function ysDialogShow(msg, opts, alertOnly) {
    ysDlgEnsure();
    opts = opts || {};
    ysDlg.alertOnly = !!alertOnly;
    ysDlg.title.textContent = opts.title || (alertOnly ? '提示' : '请确认');
    ysDlg.msg.textContent = String(msg || '');
    ysDlg.ok.textContent = opts.confirmText || (alertOnly ? '知道了' : '确定');
    ysDlg.cancel.hidden = !!alertOnly;
    var danger = opts.danger === true;
    ysDlg.card.classList.toggle('is-danger', danger);
    ysDlg.ok.className = 'btn ' + (danger ? 'btn-danger' : 'btn-primary');
    ysDlg.modal.hidden = false;
    setTimeout(function () { try { ysDlg.ok.focus(); } catch (e) {} }, 30);
    return new Promise(function (resolve) { ysDlg.resolve = resolve; });
  }
  window.ysConfirm = function (msg, opts) { return ysDialogShow(msg, opts, false); };
  window.ysAlert = function (msg, opts) { return ysDialogShow(msg, opts || { title: '提示' }, true); };
  // 原生 confirm 全部替换为 HTML 弹窗：带 data-confirm 的表单提交先弹确认框，确认后再提交
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f || f.tagName !== 'FORM') return;
    if (f.dataset.confirmed === '1') { delete f.dataset.confirmed; return; }
    var msg = f.dataset.confirm || '';
    if (!msg) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    ysConfirm(msg, {
      title: f.dataset.confirmTitle || '请确认',
      confirmText: f.dataset.confirmOk || '确定',
      danger: f.dataset.confirmDanger === '1'
    }).then(function (ok) {
      if (!ok) return;
      f.dataset.confirmed = '1';
      if (typeof f.requestSubmit === 'function') { f.requestSubmit(); } else { f.submit(); }
    });
  }, true);
  // 视频库批量操作（切换状态 / 删除所选）确认改为 HTML 弹窗
  var videoBatchForm = document.getElementById('video-batch-form');
  if (videoBatchForm) {
    videoBatchForm.addEventListener('submit', function (e) {
      if (videoBatchForm.dataset.batchConfirmed === '1') { delete videoBatchForm.dataset.batchConfirmed; return; }
      var n = videoBatchForm.querySelectorAll('.row-check:checked').length;
      var submitter = e.submitter || document.activeElement;
      var msg = (submitter && submitter.dataset && submitter.dataset.confirmMsg) ? submitter.dataset.confirmMsg : '';
      if (!n) {
        e.preventDefault();
        ysAlert('请先勾选要操作的影片', { title: '提示' });
        return;
      }
      if (!msg) return;
      e.preventDefault();
      ysConfirm(msg + '（已选 ' + n + ' 项）', { title: '批量操作确认', confirmText: '确定', danger: msg.indexOf('删除') >= 0 }).then(function (ok) {
        if (!ok) return;
        videoBatchForm.dataset.batchConfirmed = '1';
        if (typeof videoBatchForm.requestSubmit === 'function' && submitter && submitter.name) {
          videoBatchForm.requestSubmit(submitter);
        } else {
          videoBatchForm.submit();
        }
      });
    });
  }

  /* 采集源：示例快速填充 */
  document.querySelectorAll('.chip-btn[data-url]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var nameEl = document.getElementById('src-name');
      var urlEl = document.getElementById('src-url');
      if (nameEl) nameEl.value = btn.dataset.name || '';
      if (urlEl) urlEl.value = btn.dataset.url || '';
      showToast('已填充示例：' + (btn.dataset.name || ''), true);
    });
  });

  /* 测试连接 */
  window.testSource = function (id, btn) {
    if (!btn) return;
    var old = btn.textContent;
    btn.disabled = true;
    btn.textContent = '测试中…';
    post('test', { source_id: id }).then(function (r) {
      showToast(r.ok ? '✔ ' + r.msg : '✖ ' + (r.msg || '连接失败'), !!r.ok);
    }).catch(function (e) {
      showToast('✖ 测试失败：' + e.message, false);
    }).finally(function () {
      btn.disabled = false;
      btn.textContent = old;
    });
  };

  /* 分类绑定（采集中心 / 编辑采集源通用）：绑定成功后原地更新行、下拉框与状态徽章 */
  function applyBindSuccess(row, sel, r) {
    if (r.local_category_id && sel) {
      var targetVal = String(r.local_category_id);
      // 绑定成功后显示真实分类名称：移除「★ 推荐匹配：xxx（相似度 xx%）」占位项，选中真实分类选项
      Array.prototype.slice.call(sel.options).forEach(function (o) {
        if (o.dataset && o.dataset.rec === '1') { sel.removeChild(o); }
      });
      var targetOpt = null;
      Array.prototype.forEach.call(sel.options, function (o) {
        if (o.value === targetVal) { targetOpt = o; }
      });
      if (!targetOpt) {
        targetOpt = document.createElement('option');
        targetOpt.value = targetVal;
        sel.appendChild(targetOpt);
      }
      targetOpt.textContent = r.local_name || targetOpt.textContent;
      sel.value = targetVal;
    }
    if (row) {
      row.dataset.bound = '1';
      var pill = row.querySelector('.bind-pill');
      if (pill) {
        pill.textContent = r.local_name || '已绑定';
        var isBtn = pill.classList.contains('js-bind-modal');
        pill.className = (isBtn ? 'pill bind-pill js-bind-modal pill-toggle pill-green' : 'pill bind-pill pill-green');
        pill.dataset.localId = String(r.local_category_id || '');
      }
      var cbtn = row.querySelector('.js-bind-confirm');
      if (cbtn) cbtn.remove();
      var collectBtn = row.querySelector('.js-collect-cat');
      if (collectBtn) {
        collectBtn.classList.remove('is-unbound');
        if (app && app.dataset.sourceStatus === '1' && app.dataset.running !== '1') { collectBtn.disabled = false; }
        collectBtn.textContent = '采集此分类';
        collectBtn.title = '';
      }
      // 编辑采集源「分类绑定」：绑定成功后补上「去采集」和「解绑」按钮
      if (!row.closest('#cat-table')) {
        var opsBox = row.querySelector('.ops');
        if (opsBox) {
          var sid = (sel && sel.dataset.sourceId) || (app ? app.dataset.sourceId : '');
          var localName = r.local_name || '';
          if (!opsBox.querySelector('.js-collect-link')) {
            var goA = document.createElement('a');
            goA.className = 'btn btn-ghost btn-xs js-collect-link';
            goA.href = adminBase + 'collect.php?source_id=' + encodeURIComponent(sid);
            goA.textContent = '去采集';
            opsBox.appendChild(goA);
          }
          if (!opsBox.querySelector('.js-unbind')) {
            var ub = document.createElement('button');
            ub.type = 'button';
            ub.className = 'btn btn-ghost btn-xs js-unbind';
            ub.dataset.sourceId = sid;
            ub.dataset.remoteId = (sel && sel.dataset.remoteId) || row.dataset.remoteId || '';
            ub.dataset.remoteName = (sel && sel.dataset.remoteName) || row.dataset.remoteName || '';
            ub.dataset.localName = localName;
            ub.title = '解除该远程分类与本地分类的绑定，解绑后不再采集';
            ub.textContent = '解绑';
            opsBox.appendChild(ub);
          }
        }
      }
    }
  }
  window.applyBindSuccess = applyBindSuccess;

  function bindRemote(sel, btn) {
    var sourceId = sel.dataset.sourceId || (app ? app.dataset.sourceId : '');
    var row = sel.closest('tr');
    sel.disabled = true;
    if (btn) btn.disabled = true;
    post('bind', {
      source_id: sourceId,
      remote_type_id: sel.dataset.remoteId,
      remote_type_name: sel.dataset.remoteName,
      local_category_id: sel.value
    }).then(function (r) {
      if (!r.ok) { showToast('✖ ' + (r.msg || '绑定失败'), false); return; }
      applyBindSuccess(row, sel, r);
      showToast('✔ ' + r.msg, true);
    }).catch(function (e) {
      showToast('✖ ' + e.message, false);
    }).finally(function () {
      sel.disabled = false;
      if (btn) btn.disabled = false;
    });
  }
  var catOptionsHtml = window.__YS_CAT_OPTIONS__ || '';
  document.querySelectorAll('.bind-select').forEach(function (sel) {
    var populate = function () {
      if (sel.dataset.populated === '1' || !catOptionsHtml) return;
      var cur = sel.value;
      sel.innerHTML = catOptionsHtml;
      if (cur !== '') sel.value = cur;
      sel.dataset.populated = '1';
    };
    sel.addEventListener('focus', populate);
    sel.addEventListener('mousedown', populate);
    sel.addEventListener('touchstart', populate, { passive: true });
    sel.addEventListener('change', function () { populate(); bindRemote(sel, null); });
  });
  document.querySelectorAll('.js-bind-confirm').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var row = btn.closest('tr');
      var sel = row ? row.querySelector('.bind-select') : null;
      if (sel) bindRemote(sel, btn);
    });
  });

  /* 自动匹配未绑定分类 */
  var autoBtn = document.getElementById('btn-automatch');
  if (autoBtn) {
    autoBtn.addEventListener('click', function () {
      var sid = autoBtn.dataset.sourceId || (app ? app.dataset.sourceId : '');
      var old = autoBtn.textContent;
      autoBtn.disabled = true;
      autoBtn.textContent = '匹配中…';
      post('automatch', { source_id: sid }).then(function (r) {
        showToast((r.ok ? '✔ ' : '✖ ') + r.msg, !!r.ok);
        if (r.ok) setTimeout(function () { location.reload(); }, 1000);
      }).catch(function (e) {
        showToast('✖ ' + e.message, false);
      }).finally(function () {
        autoBtn.disabled = false;
        autoBtn.textContent = old;
      });
    });
  }

  /* 采集源列表页测试按钮（onclick 调用 testSource） */


  /* ======================= 采集中心：点击绑定状态徽章打开修改分类绑定弹窗 ======================= */
  var bindModal = document.getElementById('bind-modal');
  if (bindModal) {
    var bmForm = document.getElementById('bind-modal-form');
    var bmSelect = document.getElementById('bind-modal-select');
    var bmRemote = document.getElementById('bind-modal-remote');
    var bmRemoteId = document.getElementById('bind-modal-remote-id');
    var bmNewOpt = document.getElementById('bind-modal-new-opt');
    var bmSave = document.getElementById('bind-modal-save');
    var bmClose = document.getElementById('bind-modal-close');
    var bmCancel = document.getElementById('bind-modal-cancel');
    var bmRow = null;
    var bmOpen = function (btn) {
      bmRow = btn.closest('tr');
      var rid = btn.dataset.remoteId || '';
      var rname = btn.dataset.remoteName || '';
      bmRemote.textContent = rname + ' #' + rid;
      bmRemoteId.value = rid;
      if (bmNewOpt) { bmNewOpt.textContent = '＋ 新建分类「' + rname + '」并绑定'; }
      var localId = btn.dataset.localId || '0';
      var recId = btn.dataset.recId || '0';
      bmSelect.value = (localId !== '0') ? localId : (recId !== '0' ? recId : '0');
      if (bmSelect.selectedIndex < 0) { bmSelect.value = '0'; }
      bindModal.hidden = false;
      setTimeout(function () { try { bmSelect.focus(); } catch (e) {} }, 40);
    };
    var bmCloseFn = function () { bindModal.hidden = true; bmRow = null; };
    document.addEventListener('click', function (e) {
      var btn = e.target && e.target.closest ? e.target.closest('.js-bind-modal') : null;
      if (!btn) return;
      e.preventDefault();
      bmOpen(btn);
    });
    if (bmClose) bmClose.addEventListener('click', bmCloseFn);
    if (bmCancel) bmCancel.addEventListener('click', bmCloseFn);
    bindModal.addEventListener('click', function (e) { if (e.target === bindModal) bmCloseFn(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !bindModal.hidden) bmCloseFn(); });
    if (bmForm) {
      bmForm.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!bmRow) return;
        var btn = bmOpen._btn || null;
        var sid = (app && app.dataset.sourceId) || '';
        var oldLabel = bmSave.textContent;
        bmSave.disabled = true;
        bmSave.textContent = '保存中…';
        post('bind', {
          source_id: sid,
          remote_type_id: bmRemoteId.value,
          remote_type_name: bmRow.dataset.remoteName || '',
          local_category_id: bmSelect.value
        }).then(function (r) {
          if (!r.ok) { showToast('✖ ' + (r.msg || '绑定失败'), false); return; }
          var rowSel = bmRow.querySelector('.bind-select');
          applyBindSuccess(bmRow, rowSel, r);
          bmCloseFn();
          showToast('✔ ' + r.msg, true);
        }).catch(function (err) {
          showToast('✖ ' + err.message, false);
        }).finally(function () {
          bmSave.disabled = false;
          bmSave.textContent = oldLabel;
        });
      });
    }
  }

  /* 编辑采集源：分类解绑（事件委托，绑定后动态出现的解绑按钮同样生效） */
  document.addEventListener('click', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('.js-unbind') : null;
    if (!btn) return;
    e.preventDefault();
    if (btn.disabled) return;
    var name = btn.dataset.remoteName || '';
    var local = btn.dataset.localName || '';
    ysConfirm('确定解绑远程分类「' + name + '」与本地分类「' + local + '」？\n解绑后该分类不会被采集，直到重新绑定。', { title: '解绑分类', confirmText: '确认解绑', danger: true }).then(function (ok) {
      if (!ok) return;
      var oldText = btn.textContent;
      btn.disabled = true;
      btn.textContent = '解绑中…';
      post('unbind', { source_id: btn.dataset.sourceId, remote_type_id: btn.dataset.remoteId }).then(function (r) {
        if (!r.ok) {
          showToast('✖ ' + (r.msg || '解绑失败'), false);
          btn.disabled = false;
          btn.textContent = oldText;
          return;
        }
        showToast('✔ ' + r.msg, true);
        setTimeout(function () { location.reload(); }, 500);
      }).catch(function (err) {
        showToast('✖ ' + err.message, false);
        btn.disabled = false;
        btn.textContent = oldText;
      });
    });
  });

  /* ======================= 采集中心控制台 ======================= */
  if (app) {
    var sourceId = app.dataset.sourceId;
    var logEl = document.getElementById('console-log');
    var stateEl = document.getElementById('console-state');
    var statEls = {
      added: document.getElementById('stat-added'),
      updated: document.getElementById('stat-updated'),
      skipped: document.getElementById('stat-skipped')
    };
    var btnToday = document.getElementById('btn-collect-today');
    var btnAll = document.getElementById('btn-collect-all-cats');
    var btnStop = document.getElementById('btn-stop');
    var pagesEl = document.getElementById('collect-pages');
    var running = false;
    var stopFlag = false;
    var totals = { added: 0, updated: 0, skipped: 0 };
    var curHours = 24;
    var curRangeLabel = '最近 24 小时';

    var log = function (msg, cls) {
      if (!logEl) return;
      var d = document.createElement('div');
      d.className = 'log-line ' + (cls || '');
      d.textContent = msg;
      logEl.appendChild(d);
      if (logEl.children.length > 400) logEl.removeChild(logEl.firstChild);
      // 仅在采集运行中实时滚到底部；任务已结束（已完成/已停止/失败）时不再自动滚动
      if (running) { logEl.scrollTop = logEl.scrollHeight; }
    };
    var paintCounters = function () {
      if (statEls.added) statEls.added.textContent = totals.added;
      if (statEls.updated) statEls.updated.textContent = totals.updated;
      if (statEls.skipped) statEls.skipped.textContent = totals.skipped;
    };
    var setRunning = function (v, stateText) {
      running = v;
      if (app) { app.dataset.running = v ? '1' : '0'; }
      [btnToday, btnAll, btnStop].forEach(function (b) {
        if (!b) return;
        if (b === btnStop) b.disabled = !v;
        else b.disabled = v || b.dataset.locked === '1';
      });
      document.querySelectorAll('.js-collect-cat').forEach(function (b) {
        b.disabled = v || b.dataset.locked === '1' || b.classList.contains('is-unbound') || (b.closest('tr') && b.closest('tr').dataset.bound === '0');
      });
      if (stateEl) {
        stateEl.textContent = stateText || (v ? '采集运行中…' : '空闲');
        stateEl.classList.toggle('running', v);
        stateEl.classList.toggle('done', !v && stateText === '已完成');
      }
    };
    var getMaxPages = function () {
      var n = parseInt(pagesEl ? pagesEl.value : '2', 10);
      if (isNaN(n) || n < 0) n = 0;
      return n;
    };

    var collectLoop = async function (mode, t, maxPages, label) {
      var pg = 1;
      log('▶ ' + label + '（' + (maxPages > 0 ? '最多 ' + maxPages + ' 页' : '采集全部分页') + '）', 'head');
      while (true) {
        if (stopFlag) { log('⏹ 已手动停止', 'warn'); break; }
        var r;
        var hours = curHours || 24;
        try {
          r = await post('collect', { source_id: sourceId, mode: mode, t: t || '', pg: pg, h: hours });
        } catch (e) {
          log('✖ 第 ' + pg + ' 页请求失败：' + e.message, 'err');
          break;
        }
        if (!r.ok) { log('✖ 第 ' + pg + ' 页失败：' + (r.msg || '未知错误'), 'err'); break; }
        totals.added += r.stats.added;
        totals.updated += r.stats.updated;
        totals.skipped += r.stats.skipped;
        paintCounters();
        var pc = (r.page && r.page.pagecount) || 1;
        log('第 ' + pg + '/' + pc + ' 页 · 新增 ' + r.stats.added + ' · 更新 ' + r.stats.updated + ' · 跳过 ' + r.stats.skipped + '（接口共 ' + ((r.page && r.page.total) || 0) + ' 条）', 'ok');
        var msgs = r.msgs || [];
        msgs.slice(0, 3).forEach(function (m) { log('   · ' + m, 'sub'); });
        var rest = (r.msgs_total || msgs.length) - Math.min(3, msgs.length);
        if (rest > 0) log('   · 其余 ' + rest + ' 条明细已省略', 'sub');
        if (pg >= pc) { log('✔ 「' + label + '」采集完成', 'done'); break; }
        if (maxPages > 0 && pg >= maxPages) { log('已采集 ' + pg + ' 页，达到页数上限，停止该类目', 'warn'); break; }
        pg++;
      }
    };

    var resetRun = function () {
      totals = { added: 0, updated: 0, skipped: 0 };
      stopFlag = false;
      paintCounters();
      if (logEl) logEl.innerHTML = '';
    };
    var finishRun = function () {
      setRunning(false, '已完成');
      log('— 本次合计：新增 ' + totals.added + ' · 更新 ' + totals.updated + ' · 跳过 ' + totals.skipped + ' —', 'head');
    };

    var runToday = async function (hours) {
      if (running) return;
      curHours = parseInt(hours, 10) || 168;
      curRangeLabel = curHours === 168 ? '最近 7 天' : (curHours === 720 ? '最近 30 天' : (curHours === 8760 ? '最近 1 年' : '最近 ' + curHours + ' 小时'));
      resetRun();
      setRunning(true);
      log('采集源 #' + sourceId + ' · 手动更新部分（' + curRangeLabel + '）', 'sub');
      await collectLoop('today', '', getMaxPages(), '手动更新部分（' + curRangeLabel + '）');
      finishRun();
    };
    var runCategory = async function (t, name, btn) {
      if (running) return;
      var row = btn && btn.closest ? btn.closest('tr') : null;
      if (row && row.dataset.bound !== '1') {
        showToast('该远程分类未绑定本地分类，不采集；请先绑定', false);
        return;
      }
      resetRun();
      setRunning(true);
      await collectLoop('category', t, getMaxPages(), '分类：' + name);
      finishRun();
    };
    /* ---------- 后台任务：一键采集全部（独立进程，关闭页面继续，重新打开显示实时进度） ---------- */
    var bgTask = null;
    var bgLogAfter = 0;
    var bgPolling = false;
    var bgPollTimer = null;
    var bgHadActive = false;
    var bgPrevStatus = '';
    var selSwitch = document.getElementById('source-switch');

    var updateRunningSources = function (ids) {
      if (!selSwitch) return;
      Array.prototype.forEach.call(selSwitch.options, function (o) {
        if (!o.dataset.base) { o.dataset.base = o.textContent.replace(/ · 采集中$/, ''); }
        var on = (ids || []).indexOf(parseInt(o.value, 10)) >= 0;
        var txt = o.dataset.base + (on ? ' · 采集中' : '');
        if (o.textContent !== txt) { o.textContent = txt; }
      });
    };

    var appendBgLogs = function (logs) {
      (logs || []).forEach(function (it) {
        if (it && it.id && it.id > bgLogAfter) {
          log(it.line, it.cls || '');
          bgLogAfter = it.id;
        }
      });
    };
    var snapToBottom = function () {
      if (logEl) { logEl.scrollTop = logEl.scrollHeight; }
    };

    var applyBgTask = function (t) {
      if (!t) return;
      var wasActive = bgHadActive;
      var prev = bgPrevStatus;
      totals.added = t.added;
      totals.updated = t.updated;
      totals.skipped = t.skipped;
      paintCounters();
      if (t.status === 'running') {
        bgHadActive = true;
        setRunning(true, '采集运行中…');
      } else if (t.status === 'stopping') {
        bgHadActive = true;
        setRunning(true, '正在停止…');
      } else if (t.status === 'completed') {
        setRunning(false, '已完成');
        if (wasActive && (prev === 'running' || prev === 'stopping')) { showToast('✔ 后台「一键采集全部」任务已完成', true); }
        bgHadActive = false;
      } else if (t.status === 'stopped') {
        setRunning(false, '已停止');
        if (wasActive && (prev === 'running' || prev === 'stopping')) { showToast('⏹ 后台采集任务已手动停止', true); }
        bgHadActive = false;
      } else {
        setRunning(false, '采集失败');
        if (wasActive && (prev === 'running' || prev === 'stopping')) { showToast('✖ 后台采集任务执行失败', false); }
        bgHadActive = false;
      }
      bgPrevStatus = t.status;
    };

    var pollTask = function (isInitial) {
      if (bgPolling) return;
      bgPolling = true;
      var after = isInitial ? 0 : bgLogAfter;
      fetch(adminBase + 'api.php?action=task_status&source_id=' + encodeURIComponent(sourceId) + '&after_id=' + after, {
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
      }).then(function (res) { return res.json(); }).then(function (data) {
        if (!data || !data.ok) return;
        updateRunningSources(data.running_sources || []);
        if (!data.task) {
          applyBgTask(null);
          return;
        }
        var t = data.task;
        // 首次加载（after=0）或切换到新任务：重置控制台并回放日志
        var isNewTask = !bgTask || bgTask.id !== t.id;
        if (isInitial || (after === 0 && (isNewTask || bgLogAfter === 0))) {
          if (isInitial || isNewTask || bgLogAfter === 0) {
            if (logEl) { logEl.innerHTML = ''; }
            bgLogAfter = 0;
          }
        }
        bgTask = t;
        applyBgTask(t);
        appendBgLogs(data.logs || []);
        var active = (t.status === 'running' || t.status === 'stopping');
        clearTimeout(bgPollTimer);
        if (active) {
          bgPollTimer = setTimeout(function () { pollTask(false); }, 900);
        } else {
          // 任务已结束：一次性定位到最新日志底部，不再循环滚动
          snapToBottom();
        }
      }).catch(function () {
        clearTimeout(bgPollTimer);
        if (bgHadActive || (bgTask && (bgTask.status === 'running' || bgTask.status === 'stopping'))) {
          bgPollTimer = setTimeout(function () { pollTask(false); }, 1500);
        }
      }).finally(function () {
        bgPolling = false;
      });
    };

    var runAllCategories = function () {
      if (running) { showToast('当前有采集任务正在运行，请等待完成或点击停止', false); return; }
      resetRun();
      setRunning(true, '正在启动…');
      post('start_collect_all', { source_id: sourceId }).then(function (r) {
        if (!r.ok) {
          setRunning(false, '空闲');
          showToast('✖ ' + (r.msg || '启动失败'), false);
          return;
        }
        showToast('✔ ' + (r.msg || '已下达后台采集任务'), true);
        bgTask = { id: r.task_id, status: r.status || 'running' };
        bgLogAfter = 0;
        bgHadActive = true;
        bgPrevStatus = '';
        pollTask(true);
      }).catch(function (e) {
        setRunning(false, '空闲');
        showToast('✖ ' + e.message, false);
      });
    };

    /* 手动更新部分：二级弹窗选择采集时间范围（7 天 / 30 天 / 1 年） */
    var cuModal = document.getElementById('cu-modal');
    var cuRange = document.getElementById('cu-range');
    var cuStart = document.getElementById('cu-start');
    var cuCloseFn = function () { if (cuModal) { cuModal.hidden = true; } document.body.classList.remove('modal-open'); };
    var cuOpenFn = function () {
      if (!cuModal || running) return;
      if (cuRange) { cuRange.value = '168'; }
      cuModal.hidden = false;
      document.body.classList.add('modal-open');
    };
    if (btnToday && cuModal) {
      btnToday.addEventListener('click', cuOpenFn);
    } else if (btnToday) {
      btnToday.addEventListener('click', function () { runToday(168); });
    }
    if (cuModal) {
      if (document.getElementById('cu-close')) { document.getElementById('cu-close').addEventListener('click', cuCloseFn); }
      if (document.getElementById('cu-cancel')) { document.getElementById('cu-cancel').addEventListener('click', cuCloseFn); }
      cuModal.addEventListener('click', function (e) { if (e.target === cuModal) { cuCloseFn(); } });
      document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !cuModal.hidden) { cuCloseFn(); } });
      if (cuStart) {
        cuStart.addEventListener('click', function () {
          var h = cuRange ? parseInt(cuRange.value, 10) || 168 : 168;
          cuCloseFn();
          runToday(h);
        });
      }
    }
    if (btnAll) btnAll.addEventListener('click', runAllCategories);
    if (btnStop) btnStop.addEventListener('click', function () {
      if (bgTask && bgHadActive && (bgTask.status === 'running' || bgTask.status === 'stopping')) {
        if (bgTask.status === 'stopping') return;
        btnStop.disabled = true;
        log('⏳ 正在发送停止指令…', 'warn');
        post('stop_task', { source_id: sourceId, task_id: bgTask.id }).then(function (r) {
          if (r.ok) {
            showToast('✔ ' + r.msg, true);
            if (bgTask) { bgTask.status = 'stopping'; }
            setRunning(true, '正在停止…');
            pollTask(false);
          } else {
            showToast('✖ ' + (r.msg || '停止失败'), false);
            btnStop.disabled = false;
          }
        }).catch(function (e) {
          showToast('✖ ' + e.message, false);
          btnStop.disabled = false;
        });
        return;
      }
      if (running) { stopFlag = true; log('正在停止，请等待当前页完成…', 'warn'); }
    });
    document.querySelectorAll('.js-collect-cat').forEach(function (btn) {
      btn.addEventListener('click', function () {
        runCategory(btn.dataset.t, btn.dataset.name || btn.dataset.t, btn);
      });
    });
    var btnTest = document.getElementById('btn-test-source');
    if (btnTest) {
      btnTest.addEventListener('click', function () { window.testSource(sourceId, btnTest); });
    }
    // 页面加载/切换采集源后，立即恢复该源的后台采集任务实时进度（若后台任务运行中则继续轮询）
    pollTask(true);
  }

  /* ======================= 采集日志实时刷新 ======================= */
  var logsApp = document.getElementById('logs-app');
  if (logsApp) {
    var tbody = document.getElementById('logs-tbody');
    var maxId = parseInt(logsApp.dataset.afterId || '0', 10) || 0;
    var liveTime = document.getElementById('live-time');
    var totalEl = document.getElementById('logs-total');
    var polling = false;
    var esc = function (s) {
      return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
      });
    };
    var rowHtml = function (it) {
      return '<tr data-log-id="' + it.id + '" class="log-new">'
        + '<td class="nowrap mono">' + esc(it.time) + '</td>'
        + '<td>' + esc(it.source_name) + '</td>'
        + '<td><span class="pill pill-gray">' + esc(it.action_label) + '</span></td>'
        + '<td>第 ' + it.page + ' 页</td>'
        + '<td>' + it.remote_total + '</td>'
        + '<td><span class="pill pill-green">+' + it.added + '</span></td>'
        + '<td><span class="pill pill-blue">~' + it.updated + '</span></td>'
        + '<td>' + it.skipped + '</td>'
        + '<td class="cell-msg">' + esc(it.message) + '</td></tr>';
    };
    var pollLogs = function () {
      if (polling || !tbody) return;
      polling = true;
      fetch(adminBase + 'api.php?action=logs&after_id=' + maxId + '&limit=20', {
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
      }).then(function (res) { return res.json(); }).then(function (data) {
        if (!data || !data.ok) return;
        if (liveTime) liveTime.textContent = '最近刷新：' + (data.server_time || '');
        var items = data.items || [];
        if (!items.length) return;
        var empty = document.getElementById('logs-empty');
        if (empty) empty.remove();
        var fresh = items.filter(function (it) { return it.id > maxId; });
        if (!fresh.length) return;
        fresh.sort(function (a, b) { return b.id - a.id; });
        fresh.forEach(function (it) { tbody.insertAdjacentHTML('afterbegin', rowHtml(it)); });
        fresh.forEach(function (it) { if (it.id > maxId) maxId = it.id; });
        logsApp.dataset.afterId = maxId;
        if (totalEl) {
          var m = totalEl.textContent.match(/\d+/);
          if (m) totalEl.textContent = '共 ' + (parseInt(m[0], 10) + fresh.length) + ' 条';
        }
      }).catch(function () {}).finally(function () { polling = false; });
    };
    setInterval(pollLogs, 3000);
  }

  /* ======================= 删除采集源二次确认弹窗 ======================= */
  var delModal = document.getElementById('del-source-modal');
  if (delModal) {
    var delForms = document.querySelectorAll('.js-del-source-form');
    var delNameEl = document.getElementById('del-source-name');
    var delCountEl = document.getElementById('del-source-count');
    var delCheck = document.getElementById('del-source-data');
    var delCancel = document.getElementById('del-source-cancel');
    var delConfirm = document.getElementById('del-source-confirm');
    var pendingForm = null;
    var closeDelModal = function () { delModal.hidden = true; pendingForm = null; };
    delForms.forEach(function (form) {
      form.addEventListener('submit', function (e) {
        if (form.dataset.confirmed === '1') return;
        e.preventDefault();
        pendingForm = form;
        if (delNameEl) delNameEl.textContent = form.dataset.name || '';
        if (delCountEl) delCountEl.textContent = form.dataset.videos || '0';
        if (delCheck) delCheck.checked = false;
        delModal.hidden = false;
      });
    });
    if (delCancel) delCancel.addEventListener('click', closeDelModal);
    delModal.addEventListener('click', function (e) { if (e.target === delModal) closeDelModal(); });
    if (delConfirm) {
      delConfirm.addEventListener('click', function () {
        if (!pendingForm) return;
        var flag = pendingForm.querySelector('input[name="delete_videos"]');
        if (flag) flag.value = (delCheck && delCheck.checked) ? '1' : '0';
        pendingForm.dataset.confirmed = '1';
        var f = pendingForm;
        delModal.hidden = true;
        rememberAdminScroll();
        f.submit();
      });
    }
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !delModal.hidden) closeDelModal(); });
  }

  /* ======================= 播放源：导入播放器文件自动识别填写 ======================= */
  var importBtn = document.getElementById('player-import-btn');
  var importFile = document.getElementById('player-import-file');
  if (importBtn && importFile) {
    var importLabel = importBtn.textContent || '导入';
    var importing = false;
    importBtn.addEventListener('click', function (e) {
      e.preventDefault();
      if (importing) return;
      importFile.click();
    });
    importFile.addEventListener('change', function () {
      if (importing) return;
      if (!importFile.files || !importFile.files.length) return;
      var file = importFile.files[0];
      var formEl = importBtn.closest('form') || document;
      var fd = new FormData();
      fd.append('action', 'import_player');
      fd.append('file', file);
      importing = true;
      importBtn.disabled = true;
      importBtn.textContent = '识别中…';
      fetch(adminBase + 'playsources.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'X-CSRF-Token': csrf, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
        body: fd
      }).then(function (r) { return r.text().then(function (t) { try { return JSON.parse(t); } catch (e) { throw new Error('服务器返回异常：' + t.slice(0, 80)); } }); })
        .then(function (r) {
          if (!r || !r.ok) { showToast('✖ ' + ((r && r.msg) || '识别失败'), false); return; }
          var f = r.fields || {};
          var setVal = function (sel, val) {
            var el = formEl.querySelector(sel);
            if (el) { el.value = val; el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); }
          };
          setVal('input[name="code"]', f.code || '');
          setVal('input[name="name"]', f.name || '');
          setVal('input[name="sort"]', f.sort == null ? '50' : String(f.sort));
          if (f.status != null) { setVal('select[name="status"]', String(f.status)); }
          var extra = [];
          if (r.extra) { Object.keys(r.extra).forEach(function (k) { extra.push(k + '：' + r.extra[k]); }); }
          showToast('✔ ' + r.msg + ' → 编码 ' + f.code + ' / 名称 ' + f.name + ' / 排序 ' + f.sort + (extra.length ? '（' + extra.join('；') + '）' : '') + (r.warn ? '。' + r.warn : '。请点击保存'), true);
        })
        .catch(function (err) { showToast('✖ 导入失败：' + err.message, false); })
        .finally(function () {
          importing = false;
          importBtn.disabled = false;
          importBtn.textContent = importLabel;
          importFile.value = '';
        });
    });
  }

  /* ======================= 分类管理：点击状态徽章切换顶部导航（无刷新、保持滚动位置） ======================= */
  document.addEventListener('click', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('.js-toggle-nav') : null;
    if (!btn || btn.disabled) return;
    e.preventDefault();
    var oldCls = btn.className;
    btn.disabled = true;
    post('toggle_nav', { id: btn.dataset.id }).then(function (r) {
      if (!r.ok) {
        showToast('✖ ' + (r.msg || '切换失败'), false);
        btn.className = oldCls;
        btn.disabled = false;
        return;
      }
      var on = String(r.is_nav) === '1';
      btn.dataset.nav = on ? '1' : '0';
      btn.textContent = on ? '顶部导航' : '不显示';
      btn.className = 'pill pill-toggle js-toggle-nav ' + (on ? 'pill-green' : 'pill-gray');
      btn.disabled = false;
      showToast('✔ ' + r.msg, true);
    }).catch(function (err) {
      showToast('✖ ' + err.message, false);
      btn.className = oldCls;
      btn.disabled = false;
    });
  });

  /* ======================= 分类管理：编辑分类二级弹窗 ======================= */
  var catEditModal = document.getElementById('cat-edit-modal');
  if (catEditModal) {
    var ceForm = document.getElementById('cat-edit-form');
    var ceId = document.getElementById('cat-edit-id');
    var ceName = document.getElementById('cat-edit-name');
    var ceParent = document.getElementById('cat-edit-parent');
    var ceSort = document.getElementById('cat-edit-sort');
    var ceNav = document.getElementById('cat-edit-nav');
    var ceClose = document.getElementById('cat-edit-close');
    var ceCancel = document.getElementById('cat-edit-cancel');

    /* 父级分类：既能下拉又能搜索、输入实时过滤的 combobox（增强原生 select，表单提交仍读取 select.value） */
    var cePicker = null, cePickInput = null, cePickPanel = null, cePickList = null, cePickEmpty = null;
    var cePickQuery = '';
    var cePickIndex = -1;
    var ceRepeat = function (ch, n) { var s = ''; for (var i = 0; i < n; i++) { s += ch; } return s; };
    var ceOptLabel = function (o) {
      return (o.dataset && o.dataset.name) || String(o.textContent || '').replace(/^[　\s└]+/, '');
    };
    var ceOptDepth = function (o) {
      var m = String(o.textContent || '').match(/^[　]*/);
      return m ? m[0].length : 0;
    };
    var cePickRender = function () {
      if (!cePickList) return;
      var q = cePickQuery.trim().toLowerCase();
      cePickList.textContent = '';
      cePickIndex = -1;
      var shown = 0;
      Array.prototype.forEach.call(ceParent.options, function (o) {
        var label = ceOptLabel(o);
        if (q !== '' && label.toLowerCase().indexOf(q) === -1) return;
        var depth = ceOptDepth(o);
        var item = document.createElement('div');
        item.className = 'cp-opt' + (String(o.value) === '0' ? ' is-top' : '') + (o.disabled ? ' is-disabled' : '') + (String(o.value) === String(ceParent.value) ? ' is-selected' : '');
        item.setAttribute('role', 'option');
        item.dataset.value = o.value;
        item.style.paddingLeft = (12 + depth * 16) + 'px';
        if (depth > 0) {
          var br = document.createElement('span');
          br.className = 'cp-branch';
          br.textContent = '└ ';
          item.appendChild(br);
        }
        var tx = document.createElement('span');
        tx.className = 'cp-opt-text';
        tx.textContent = label;
        item.appendChild(tx);
        cePickList.appendChild(item);
        shown++;
      });
      if (cePickEmpty) cePickEmpty.hidden = shown > 0;
    };
    var cePickShow = function () {
      if (!cePickPanel) return;
      cePickPanel.hidden = false;
      if (cePicker) cePicker.classList.add('is-open');
      if (cePickInput) cePickInput.setAttribute('aria-expanded', 'true');
    };
    var cePickHide = function () {
      if (!cePickPanel) return;
      cePickPanel.hidden = true;
      if (cePicker) cePicker.classList.remove('is-open');
      if (cePickInput) cePickInput.setAttribute('aria-expanded', 'false');
      cePickQuery = '';
    };
    var cePickSyncText = function () {
      if (!cePickInput) return;
      var o = ceParent.options[ceParent.selectedIndex];
      cePickInput.value = o ? ceOptLabel(o) : '顶级分类';
    };
    var cePickChoose = function (val) {
      Array.prototype.forEach.call(ceParent.options, function (o) {
        if (String(o.value) === String(val) && !o.disabled) { ceParent.value = o.value; }
      });
      cePickSyncText();
      cePickHide();
    };
    (function initCeParentPicker() {
      if (!ceParent || !ceParent.parentNode) return;
      cePicker = document.createElement('div');
      cePicker.className = 'cp';
      cePicker.id = 'cat-edit-parent-cp';
      cePickInput = document.createElement('input');
      cePickInput.type = 'text';
      cePickInput.className = 'cp-text';
      cePickInput.placeholder = '点击选择或输入关键词搜索';
      cePickInput.autocomplete = 'off';
      cePickInput.setAttribute('role', 'combobox');
      cePickInput.setAttribute('aria-expanded', 'false');
      var caret = document.createElement('span');
      caret.className = 'cp-caret';
      caret.innerHTML = '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';
      cePickPanel = document.createElement('div');
      cePickPanel.className = 'cp-panel';
      cePickPanel.hidden = true;
      cePickList = document.createElement('div');
      cePickList.className = 'cp-list';
      cePickList.setAttribute('role', 'listbox');
      cePickEmpty = document.createElement('div');
      cePickEmpty.className = 'cp-empty';
      cePickEmpty.textContent = '没有匹配的分类';
      cePickEmpty.hidden = true;
      cePickPanel.appendChild(cePickList);
      cePickPanel.appendChild(cePickEmpty);
      cePicker.appendChild(cePickInput);
      cePicker.appendChild(caret);
      cePicker.appendChild(cePickPanel);
      ceParent.parentNode.insertBefore(cePicker, ceParent.nextSibling);
      ceParent.style.display = 'none';
      ceParent.setAttribute('tabindex', '-1');
      ceParent.setAttribute('aria-hidden', 'true');

      cePickInput.addEventListener('focus', function () {
        cePickQuery = '';
        cePickRender();
        cePickShow();
      });
      cePickInput.addEventListener('click', function () {
        if (cePickPanel.hidden) { cePickQuery = ''; cePickRender(); cePickShow(); }
      });
      cePickInput.addEventListener('input', function () {
        cePickQuery = cePickInput.value || '';
        cePickRender();
        cePickShow();
      });
      cePickInput.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
          if (!cePickPanel.hidden) { e.stopPropagation(); cePickHide(); cePickSyncText(); }
          return;
        }
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
          e.preventDefault();
          if (cePickPanel.hidden) { cePickQuery = ''; cePickRender(); cePickShow(); return; }
          var opts = Array.prototype.slice.call(cePickList.querySelectorAll('.cp-opt:not(.is-disabled)'));
          if (!opts.length) return;
          if (cePickIndex >= 0 && opts[cePickIndex]) opts[cePickIndex].classList.remove('is-active');
          cePickIndex = e.key === 'ArrowDown' ? cePickIndex + 1 : cePickIndex - 1;
          if (cePickIndex < 0) cePickIndex = opts.length - 1;
          if (cePickIndex >= opts.length) cePickIndex = 0;
          var cur = opts[cePickIndex];
          cur.classList.add('is-active');
          try { cur.scrollIntoView({ block: 'nearest' }); } catch (ex) {}
          return;
        }
        if (e.key === 'Enter') {
          if (cePickPanel.hidden) return;
          e.preventDefault();
          var act = cePickList.querySelector('.cp-opt.is-active') || cePickList.querySelector('.cp-opt:not(.is-disabled)');
          if (act) cePickChoose(act.dataset.value);
        }
      });
      cePickList.addEventListener('mousedown', function (e) {
        // 用 mousedown 选中，避免输入框 blur 先隐藏面板导致点选失效
        var item = e.target && e.target.closest ? e.target.closest('.cp-opt') : null;
        if (!item || item.classList.contains('is-disabled')) return;
        e.preventDefault();
        cePickChoose(item.dataset.value);
      });
      cePickInput.addEventListener('blur', function () {
        setTimeout(function () {
          if (!cePickPanel.hidden) { cePickHide(); cePickSyncText(); }
        }, 120);
      });
      document.addEventListener('click', function (e) {
        if (cePicker && !cePicker.contains(e.target) && !cePickPanel.hidden) { cePickHide(); cePickSyncText(); }
      });
    })();

    var ceDisableTree = function (selfId) {
      var parentMap = {};
      Array.prototype.forEach.call(ceParent.options, function (o) {
        parentMap[o.value] = o.dataset.parent || '0';
      });
      var isSelfOrChild = function (id) {
        var cur = String(id);
        var guard = 0;
        while (cur && cur !== '0' && guard++ < 100) {
          if (cur === String(selfId)) { return true; }
          cur = parentMap[cur] || '0';
        }
        return false;
      };
      Array.prototype.forEach.call(ceParent.options, function (o) {
        var v = o.value;
        o.disabled = (v !== '0' && isSelfOrChild(v));
      });
      if (cePickPanel && !cePickPanel.hidden) { cePickRender(); }
    };
    // 用最新分类列表重建父级下拉：保留当前选择；原选择若已不存在/不可选则回退「顶级分类」
    var ceApplyFreshCats = function (list) {
      var selfId = parseInt(ceId.value || '0', 10) || 0;
      var curVal = String(ceParent.value || '0');
      ceParent.textContent = '';
      var o0 = document.createElement('option');
      o0.value = '0';
      o0.dataset.parent = '0';
      o0.dataset.name = '顶级分类';
      o0.textContent = '顶级分类';
      ceParent.appendChild(o0);
      (list || []).forEach(function (it) {
        var o = document.createElement('option');
        o.value = String(it.id);
        o.dataset.parent = String(it.parent_id || 0);
        o.dataset.name = String(it.name || '');
        o.textContent = (it.depth > 0 ? ceRepeat('　', it.depth) + '└ ' : '') + it.name;
        ceParent.appendChild(o);
      });
      ceDisableTree(selfId);
      var keep = null;
      Array.prototype.forEach.call(ceParent.options, function (o) {
        if (String(o.value) === curVal && !o.disabled) { keep = o.value; }
      });
      ceParent.value = keep == null ? '0' : keep;
      cePickSyncText();
    };
    var ceOpenSeq = 0;
    var ceOpen = function (btn) {
      var ds = btn.dataset;
      ceForm.reset();
      ceId.value = ds.id || '0';
      ceName.value = ds.name || '';
      ceSort.value = ds.sort == null ? '0' : ds.sort;
      if (ceNav) { ceNav.checked = ds.isNav === '1'; }
      ceDisableTree(ds.id || '0');
      ceParent.value = ds.parent || '0';
      if (ceParent.value !== (ds.parent || '0')) { ceParent.value = '0'; }
      cePickSyncText();
      cePickHide();
      catEditModal.hidden = false;
      document.body.classList.add('modal-open');
      // 每次打开弹窗都向后端拉取最新分类树：连续编辑多个分类时，父级下拉里的层级始终是最新的
      var seq = ++ceOpenSeq;
      post('cat_list', {}).then(function (j) {
        if (seq !== ceOpenSeq || catEditModal.hidden) return;
        if (j && j.ok && j.list) { ceApplyFreshCats(j.list); }
      }).catch(function () {});
      setTimeout(function () { try { ceName.focus(); } catch (e) {} }, 40);
    };
    var ceCloseFn = function () {
      catEditModal.hidden = true;
      document.body.classList.remove('modal-open');
      cePickHide();
      if (cePickInput) { try { cePickInput.blur(); } catch (e) {} }
    };
    // 事件委托：列表 tbody 原地刷新后，新行的「编辑」按钮依然可用
    document.addEventListener('click', function (e) {
      var btn = e.target && e.target.closest ? e.target.closest('.js-cat-edit') : null;
      if (btn) { ceOpen(btn); }
    });
    if (ceClose) ceClose.addEventListener('click', ceCloseFn);
    if (ceCancel) ceCancel.addEventListener('click', ceCloseFn);
    catEditModal.addEventListener('click', function (e) { if (e.target === catEditModal) ceCloseFn(); });
    // 编辑保存：AJAX 原地更新列表行，不刷新页面、保持滚动位置/锚点
    if (ceForm) {
      ceForm.addEventListener('submit', function (e) {
        e.preventDefault();
        var submitBtn = ceForm.querySelector('button[type="submit"]');
        var oldLabel = submitBtn ? submitBtn.textContent : '';
        if (submitBtn) { submitBtn.disabled = true; submitBtn.textContent = '保存中…'; }
        var body = new URLSearchParams();
        body.append('_token', (ceForm.querySelector('input[name="_token"]') || {}).value || pageCsrf);
        body.append('action', 'save');
        body.append('id', ceId.value || '0');
        body.append('name', ceName.value);
        body.append('parent_id', ceParent.value);
        body.append('sort', ceSort.value || '0');
        if (ceNav && ceNav.checked) { body.append('is_nav', '1'); }
        fetch(ceForm.getAttribute('action') || window.location.pathname, {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            'X-CSRF-Token': pageCsrf,
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json'
          },
          body: body.toString()
        }).then(function (res) {
          return res.text().then(function (text) {
            var data;
            try { data = JSON.parse(text); } catch (ex) { throw new Error('服务器返回异常：' + text.slice(0, 80)); }
            if (!res.ok && data && data.msg) { throw new Error(data.msg); }
            return data;
          });
        }).then(function (r) {
          if (!r || !r.ok || !r.cat) {
            showToast('✖ ' + ((r && r.msg) || '保存失败'), false);
            return;
          }
          var c = r.cat;
          // 编辑保存后与服务端保持一致：重新拉取当前列表 HTML 原地替换 tbody（行位置、父级名称、影片数、折叠箭头全部同步），
          // 不改地址、不重载页面，滚动位置/锚点保持不变
          var findCatBody = function (root) {
            var bodies = root.querySelectorAll('table.table tbody');
            for (var i = 0; i < bodies.length; i++) {
              if (bodies[i].querySelector('tr[data-cat-id]')) { return bodies[i]; }
            }
            return null;
          };
          var curBody = findCatBody(document);
          var expandedOpen = {};
          if (curBody) {
            Array.prototype.forEach.call(curBody.querySelectorAll('.js-cat-toggle[aria-expanded="true"]'), function (b) {
              if (b.dataset.id) { expandedOpen[b.dataset.id] = true; }
            });
          }
          var scrollY = window.scrollY;
          fetch(window.location.href, {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
          }).then(function (res) {
            if (!res.ok) { throw new Error('列表刷新失败'); }
            return res.text();
          }).then(function (html) {
            var doc = new DOMParser().parseFromString(html, 'text/html');
            var newBody = findCatBody(doc);
            var bodyNow = findCatBody(document);
            if (!newBody || !bodyNow) { throw new Error('列表刷新失败'); }
            bodyNow.innerHTML = newBody.innerHTML;
            // 恢复刷新前已展开的分类
            Object.keys(expandedOpen).forEach(function (id) {
              var tgl = bodyNow.querySelector('.js-cat-toggle[data-id="' + id + '"]');
              if (tgl) { tgl.setAttribute('aria-expanded', 'true'); tgl.setAttribute('aria-label', '收起子分类'); }
            });
            // 自动展开被编辑分类的新父级链路，确保移动后的行可见
            var rowNow = bodyNow.querySelector('tr[data-cat-id="' + c.id + '"]');
            if (rowNow) {
              var pid = rowNow.dataset.parentId || '0';
              var guard = 0;
              while (pid && pid !== '0' && guard++ < 100) {
                var ptgl = bodyNow.querySelector('.js-cat-toggle[data-id="' + pid + '"]');
                if (ptgl) { ptgl.setAttribute('aria-expanded', 'true'); ptgl.setAttribute('aria-label', '收起子分类'); }
                var prow = bodyNow.querySelector('tr[data-cat-id="' + pid + '"]');
                pid = prow ? (prow.dataset.parentId || '0') : '0';
              }
            }
            var newTotal = doc.querySelector('#cat-total');
            var curTotal = document.querySelector('#cat-total');
            if (newTotal && curTotal) { curTotal.textContent = newTotal.textContent; }
            if (window.ysApplyCatTree) { window.ysApplyCatTree(); }
            if (window.ysApplyCatColors) { window.ysApplyCatColors(); }
            // 保持页面锚点/滚动位置不变
            if (typeof scrollY === 'number') { try { window.scrollTo(0, scrollY); } catch (e) {} }
            ceCloseFn();
            showToast('✔ ' + (r.msg || '分类已更新'), true);
          }).catch(function (err) {
            // 服务端已保存成功，只是原地刷新列表失败：记录滚动位置后整页重载兜底
            try { if (window.rememberAdminScroll) { window.rememberAdminScroll(); } } catch (e) {}
            showToast('✖ ' + ((err && err.message) || '列表刷新失败，正在重新加载'), false);
            ceCloseFn();
            setTimeout(function () { location.reload(); }, 700);
          });
        }).catch(function (err) {
          showToast('✖ ' + err.message, false);
        }).finally(function () {
          if (submitBtn) { submitBtn.disabled = false; submitBtn.textContent = oldLabel; }
        });
      });
    }
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !catEditModal.hidden) ceCloseFn();
    });
    // 兼容旧链接 ?edit=ID：自动打开对应编辑弹窗
    try {
      var editParam = new URLSearchParams(window.location.search).get('edit') || '';
      if (editParam) {
        var targetBtn = document.querySelector('.js-cat-edit[data-id="' + editParam + '"]');
        if (targetBtn) ceOpen(targetBtn);
      }
    } catch (e) {}
  }

  /* ======================= 删除分类：二选一弹窗 ======================= */
  var catDelModal = document.getElementById('cat-del-modal');
  if (catDelModal) {
    var cdForm = document.getElementById('cat-del-form');
    var cdName = document.getElementById('cat-del-name');
    var cdId = document.getElementById('cat-del-id');
    var cdMode = document.getElementById('cat-del-mode');
    var cdTarget = document.getElementById('cat-del-target');
    var cdTargetSel = document.getElementById('cat-del-target-select');
    var cdVideosMove = document.getElementById('cat-del-videos-move');
    var cdVideosPurge = document.getElementById('cat-del-videos-purge');
    var cdBindMove = document.getElementById('cat-del-bind-move');
    var cdBindPurge = document.getElementById('cat-del-bind-purge');
    var cdConfirm = document.getElementById('cat-del-confirm');
    var cdCancel = document.getElementById('cat-del-cancel');
    var cdBlockers = document.getElementById('cat-del-blockers');
    var cdRadios = Array.prototype.slice.call(catDelModal.querySelectorAll('input[name="cat_del_pick"]'));
    var cdOptions = Array.prototype.slice.call(catDelModal.querySelectorAll('.del-option'));
    var cdCur = null;

    function cdPick() {
      var picked = null;
      cdRadios.forEach(function (r) { if (r.checked) picked = r.value; });
      return picked;
    }
    function cdSync() {
      var mode = cdPick();
      cdOptions.forEach(function (o) { o.classList.toggle('is-picked', o.dataset.mode === mode); });
      cdTargetSel.disabled = (mode !== 'move');
      if (mode !== 'move') { cdTargetSel.value = ''; }
      var children = cdCur ? parseInt(cdCur.children || '0', 10) : 0;
      var targetOk = mode !== 'move' || (cdTargetSel.value !== '' && cdTargetSel.value !== (cdCur ? cdCur.id : ''));
      cdConfirm.disabled = !(mode && children === 0 && targetOk);
    }
    function cdOpen(btn) {
      cdForm.reset();
      var ds = btn.dataset;
      cdCur = { id: ds.id || '0', name: ds.name || '', videos: ds.videos || '0', bindings: ds.bindings || '0', children: ds.children || '0' };
      cdName.textContent = cdCur.name || '';
      cdId.value = cdCur.id || '0';
      cdMode.value = '';
      cdTarget.value = '';
      if (cdVideosMove) cdVideosMove.textContent = cdCur.videos || '0';
      if (cdVideosPurge) cdVideosPurge.textContent = cdCur.videos || '0';
      if (cdBindMove) cdBindMove.textContent = cdCur.bindings || '0';
      if (cdBindPurge) cdBindPurge.textContent = cdCur.bindings || '0';
      cdRadios.forEach(function (r) { r.checked = false; r.disabled = parseInt(cdCur.children || '0', 10) > 0; });
      // 目标分类里禁用当前分类本身
      Array.prototype.forEach.call(cdTargetSel.options, function (opt) {
        if (opt.value !== '') opt.disabled = (opt.value === cdCur.id);
      });
      cdTargetSel.value = '';
      var children = parseInt(cdCur.children || '0', 10);
      if (children > 0) {
        cdBlockers.textContent = '该分类下还有 ' + children + ' 个子分类，请先删除或迁移子分类后再删除本分类。';
        cdBlockers.hidden = false;
      } else {
        cdBlockers.hidden = true;
        cdBlockers.textContent = '';
      }
      cdSync();
      catDelModal.hidden = false;
    }
    function cdClose() { catDelModal.hidden = true; cdCur = null; }

    // 事件委托：列表 tbody 原地刷新后，新行的「删除」按钮依然可用
    document.addEventListener('click', function (e) {
      var btn = e.target && e.target.closest ? e.target.closest('.js-cat-del') : null;
      if (btn) { cdOpen(btn); }
    });
    cdRadios.forEach(function (r) { r.addEventListener('change', cdSync); });
    cdTargetSel.addEventListener('change', cdSync);
    cdCancel.addEventListener('click', cdClose);
    catDelModal.addEventListener('click', function (e) { if (e.target === catDelModal) cdClose(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !catDelModal.hidden) cdClose(); });
    cdForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var mode = cdPick();
      if (!mode) { showToast('请先选择一种删除方式', false); return; }
      if (mode === 'move') {
        if (!cdTargetSel.value || (cdCur && cdTargetSel.value === cdCur.id)) {
          showToast('请选择要迁移到的目标分类', false); return;
        }
        cdMode.value = 'move';
        cdTarget.value = cdTargetSel.value;
      } else {
        cdMode.value = 'purge';
        cdTarget.value = '';
      }
      cdConfirm.disabled = true;
      // AJAX 删除：成功后原地移除行并更新统计，不刷新页面、保持当前滚动位置/锚点
      var tokenInput = cdForm.querySelector('input[name="_token"]');
      var body = new URLSearchParams();
      body.append('_token', tokenInput ? tokenInput.value : pageCsrf);
      body.append('action', 'delete');
      body.append('id', cdId.value);
      body.append('mode', mode);
      body.append('target_id', cdTarget.value);
      fetch(cdForm.getAttribute('action') || window.location.pathname, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
          'X-CSRF-Token': pageCsrf,
          'X-Requested-With': 'XMLHttpRequest',
          'Accept': 'application/json'
        },
        body: body.toString()
      }).then(function (res) {
        return res.text().then(function (text) {
          var data;
          try { data = JSON.parse(text); } catch (ex) { throw new Error('服务器返回异常：' + text.slice(0, 80)); }
          if (!res.ok && data && data.msg) { throw new Error(data.msg); }
          return data;
        });
      }).then(function (r) {
        if (!r || !r.ok) {
          showToast('✖ ' + ((r && r.msg) || '删除失败'), false);
          cdConfirm.disabled = false;
          return;
        }
        var delBtn = document.querySelector('.js-cat-del[data-id="' + r.id + '"]');
        var delRow = delBtn ? delBtn.closest('tr') : null;
        if (delRow && delRow.parentNode) { delRow.parentNode.removeChild(delRow); }
        if (r.counts) {
          Object.keys(r.counts).forEach(function (cid) {
            var tr = document.querySelector('tr[data-cat-id="' + cid + '"]');
            if (!tr) return;
            if (tr.children[4]) { tr.children[4].textContent = r.counts[cid]; }
            var db = tr.querySelector('.js-cat-del');
            if (db) {
              var dv = (r.direct_counts && r.direct_counts[cid] !== undefined) ? r.direct_counts[cid] : r.counts[cid];
              db.dataset.videos = String(dv);
            }
          });
        }
        if (r.mode === 'move' && r.target_id) {
          var tBtn2 = document.querySelector('.js-cat-del[data-id="' + r.target_id + '"]');
          if (tBtn2) {
            tBtn2.dataset.bindings = String((parseInt(tBtn2.dataset.bindings || '0', 10) || 0) + (parseInt(r.rebound || 0, 10) || 0));
          }
        }
        if (r.parent_id) {
          var pBtn = document.querySelector('.js-cat-del[data-id="' + r.parent_id + '"]');
          if (pBtn) {
            var leftCh = Math.max(0, (parseInt(pBtn.dataset.children || '0', 10) || 0) - 1);
            pBtn.dataset.children = String(leftCh);
            if (leftCh === 0) {
              var pRow = pBtn.closest('tr');
              var pToggle = pRow ? pRow.querySelector('.js-cat-toggle') : null;
              if (pToggle) {
                var sp = document.createElement('span');
                sp.className = 'cat-toggle-space';
                sp.setAttribute('aria-hidden', 'true');
                pToggle.parentNode.replaceChild(sp, pToggle);
              }
            }
          }
        }
        if (window.ysApplyCatTree) { window.ysApplyCatTree(); }
        if (window.ysApplyCatColors) { window.ysApplyCatColors(); }
        var totalEl = document.getElementById('cat-total');
        if (totalEl) {
          var m = (totalEl.textContent || '').match(/\d+/);
          if (m) { totalEl.textContent = '共 ' + Math.max(0, parseInt(m[0], 10) - 1) + ' 个'; }
        }
        cdClose();
        showToast('✔ ' + r.msg, true);
      }).catch(function (err) {
        showToast('✖ ' + err.message, false);
        cdConfirm.disabled = false;
      });
    });
  }


  /* ======================= 用户管理：邀请码二级弹窗 ======================= */
  var invitesModal = document.getElementById('invites-modal');
  if (invitesModal) {
    var inviteBtn = document.getElementById('btn-invites');
    var inviteClose = document.getElementById('invites-close');
    var inviteCloseBtn = document.getElementById('invites-close-btn');
    var inviteFlash = invitesModal.querySelector('.invites-flash');
    var syncInviteFlash = function () {
      if (!inviteFlash) return;
      document.querySelectorAll('.admin-content > .alert').forEach(function (al) {
        inviteFlash.appendChild(al);
      });
    };
    var openInvites = function () {
      syncInviteFlash();
      invitesModal.hidden = false;
      document.body.classList.add('modal-open');
      var first = invitesModal.querySelector('input[name="code"]');
      if (first) { setTimeout(function () { first.focus(); }, 40); }
    };
    var closeInvites = function () {
      invitesModal.hidden = true;
      document.body.classList.remove('modal-open');
      if (window.history && window.history.replaceState) {
        try {
          var u = new URL(window.location.href);
          if (u.searchParams.has('invites')) {
            u.searchParams.delete('invites');
            window.history.replaceState(null, '', u.pathname + (u.search ? u.search : '') + (u.hash || ''));
          }
        } catch (e) {}
      }
    };
    if (inviteBtn) inviteBtn.addEventListener('click', openInvites);
    if (inviteClose) inviteClose.addEventListener('click', closeInvites);
    if (inviteCloseBtn) inviteCloseBtn.addEventListener('click', closeInvites);
    invitesModal.addEventListener('click', function (e) { if (e.target === invitesModal) closeInvites(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !invitesModal.hidden) closeInvites(); });
    var invParam = '';
    try { invParam = new URLSearchParams(window.location.search).get('invites') || ''; } catch (e) {}
    if (invParam === '1' || window.location.hash === '#invites') { openInvites(); }
  }

  /* ======================= 用户组：分类权限全选 / 全不选 ======================= */
  document.querySelectorAll('.js-cats-all, .js-cats-none').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var form = btn.closest('form') || document;
      var isAll = btn.classList.contains('js-cats-all');
      form.querySelectorAll('.cat-check-grid input[type=checkbox]').forEach(function (cb) { cb.checked = isAll; });
    });
  });

  /* ======================= 站点设置：Logo 上传（HTML 样式按钮 + 文件名 + 预览） ======================= */
  var logoFile = document.getElementById('logo-file');
  if (logoFile) {
    var logoName = document.getElementById('logo-file-name');
    var logoPreview = document.getElementById('logo-preview-img');
    var logoBtn = document.getElementById('logo-upload-btn');
    var logoPrevUrl = null;
    logoFile.addEventListener('change', function () {
      var f = logoFile.files && logoFile.files[0];
      if (!f) {
        if (logoName) logoName.textContent = '未选择文件';
        if (logoBtn) logoBtn.textContent = '选择图片';
        return;
      }
      if (logoName) logoName.textContent = f.name + '（' + (f.size >= 1048576 ? (f.size / 1048576).toFixed(2) + ' MB' : Math.max(1, Math.round(f.size / 1024)) + ' KB') + '）';
      if (logoBtn) logoBtn.textContent = '重新选择';
      if (logoPreview && window.URL && URL.createObjectURL) {
        if (logoPrevUrl) { try { URL.revokeObjectURL(logoPrevUrl); } catch (e) {} }
        logoPrevUrl = URL.createObjectURL(f);
        logoPreview.src = logoPrevUrl;
      }
    });
  }

  /* ======================= 页面布局：首页推荐位 / 模块显示与顺序 ======================= */
  /* 模块顺序上下移动 */
  document.addEventListener('click', function (e) {
    var up = e.target && e.target.closest ? e.target.closest('.js-layout-up') : null;
    var down = e.target && e.target.closest ? e.target.closest('.js-layout-down') : null;
    if (!up && !down) return;
    e.preventDefault();
    var btn = up || down;
    var row = btn.closest('.layout-row');
    if (!row || !row.parentNode) return;
    if (up) {
      var prev = row.previousElementSibling;
      if (prev && prev.classList.contains('layout-row')) { row.parentNode.insertBefore(row, prev); }
    } else {
      var next = row.nextElementSibling;
      if (next && next.classList.contains('layout-row')) { row.parentNode.insertBefore(next, row); }
    }
    var rows = row.parentNode.querySelectorAll('.layout-row');
    Array.prototype.forEach.call(rows, function (r, i) {
      var u = r.querySelector('.js-layout-up');
      var d = r.querySelector('.js-layout-down');
      if (u) u.disabled = (i === 0);
      if (d) d.disabled = (i === rows.length - 1);
    });
    if (window.__layoutAutoSave) { window.__layoutAutoSave(); }
  });
  (function initLayoutMoveState() {
    var rows = document.querySelectorAll('#layout-rows .layout-row');
    Array.prototype.forEach.call(rows, function (r, i) {
      var u = r.querySelector('.js-layout-up');
      var d = r.querySelector('.js-layout-down');
      if (u) u.disabled = (i === 0);
      if (d) d.disabled = (i === rows.length - 1);
    });
  })();

  /* 首页推荐位选择弹窗 */
  var slotModal = document.getElementById('slot-modal');
  if (slotModal) {
    var slotTitle = document.getElementById('slot-modal-title');
    var slotInput = document.getElementById('slot-search-input');
    var slotSearchBtn = document.getElementById('slot-search-btn');
    var slotResults = document.getElementById('slot-results');
    var slotClose = document.getElementById('slot-modal-close');
    var currentSlot = 0;
    var slotSearchSeq = 0;

    var escHtml = function (str) {
      var d = document.createElement('div');
      d.textContent = str == null ? '' : String(str);
      return d.innerHTML;
    };
    var updateSlotCard = function (slot, video) {
      var card = document.querySelector('.slot-card[data-slot="' + slot + '"]');
      if (!card) return;
      var has = !!video;
      card.classList.toggle('has-video', has);
      var poster = card.querySelector('.slot-poster');
      if (poster) {
        poster.innerHTML = has
          ? '<img src="' + escHtml(video.pic) + '" alt="" referrerpolicy="no-referrer">'
          : '<span class="slot-poster-empty">待设置</span>';
        var img = poster.querySelector('img');
        if (img) { img.onerror = function () { this.onerror = null; this.src = '/assets/img/poster.svg'; }; }
      }
      var info = card.querySelector('.slot-info');
      if (info) {
        if (has) {
          info.innerHTML = '<strong class="slot-video-name">' + escHtml(video.name) + '</strong>'
            + '<span class="slot-video-meta muted small">' + escHtml(video.meta || '') + '</span>';
        } else {
          info.innerHTML = '<strong class="slot-video-name muted">未设置推荐影片</strong>'
            + '<span class="slot-video-meta muted small">前台会临时用最新影片补齐，建议手动选择</span>';
        }
      }
      var pick = card.querySelector('.js-slot-pick');
      if (pick) pick.textContent = has ? '更换影片' : '选择影片';
      var clear = card.querySelector('.js-slot-clear');
      if (clear) clear.hidden = !has;
    };
    var closeSlotModal = function () {
      slotModal.hidden = true;
      document.body.classList.remove('modal-open');
    };
    var assignSlot = function (videoId) {
      var slot = currentSlot;
      slotResults.style.pointerEvents = 'none';
      post('layout_slot', { slot: slot, video_id: videoId }).then(function (r) {
        slotResults.style.pointerEvents = '';
        if (!r.ok) { showToast('✖ ' + (r.msg || '操作失败'), false); return; }
        updateSlotCard(slot, r.video || null);
        closeSlotModal();
        showToast('✔ ' + r.msg, true);
      }).catch(function (err) {
        slotResults.style.pointerEvents = '';
        showToast('✖ ' + err.message, false);
      });
    };
    var renderSlotResults = function (items) {
      if (!items || !items.length) {
        slotResults.innerHTML = '<div class="slot-results-empty muted">没有找到匹配的影片，换个关键词试试</div>';
        return;
      }
      var html = '';
      items.forEach(function (it) {
        var meta = [];
        if (it.cat_name) meta.push(it.cat_name);
        if (it.year) meta.push(it.year);
        if (it.remarks) meta.push(it.remarks);
        var pill = it.recommend > 0 ? '<span class="pill pill-amber">已占推荐位 ' + it.recommend + '</span>' : '';
        html += '<button type="button" class="layout-video-item" data-id="' + it.id + '">'
          + '<span class="layout-video-poster"><img src="' + escHtml(it.pic) + '" alt="" loading="lazy" referrerpolicy="no-referrer"></span>'
          + '<span class="layout-video-info"><strong>' + escHtml(it.name) + '</strong>'
          + '<span class="muted small">' + escHtml(meta.join(' · ') || ('#' + it.id)) + '</span></span>'
          + pill
          + '<span class="layout-video-pick">选择</span>'
          + '</button>';
      });
      slotResults.innerHTML = html;
      var imgs = slotResults.querySelectorAll('img');
      Array.prototype.forEach.call(imgs, function (img) {
        img.onerror = function () { this.onerror = null; this.src = '/assets/img/poster.svg'; };
      });
    };
    var searchVideos = function (wd) {
      var seq = ++slotSearchSeq;
      slotResults.innerHTML = '<div class="slot-results-empty muted">正在搜索…</div>';
      post('video_search', { wd: wd || '' }).then(function (r) {
        if (seq !== slotSearchSeq) return;
        if (!r.ok) {
          slotResults.innerHTML = '<div class="slot-results-empty muted">' + escHtml(r.msg || '搜索失败') + '</div>';
          return;
        }
        renderSlotResults(r.items || []);
      }).catch(function (err) {
        if (seq !== slotSearchSeq) return;
        slotResults.innerHTML = '<div class="slot-results-empty muted">' + escHtml(err.message) + '</div>';
      });
    };
    document.querySelectorAll('.js-slot-pick').forEach(function (btn) {
      btn.addEventListener('click', function () {
        currentSlot = parseInt(btn.dataset.slot || '0', 10) || 0;
        if (slotTitle) slotTitle.textContent = '选择推荐影片 · 推荐位 ' + currentSlot;
        if (slotInput) slotInput.value = '';
        slotModal.hidden = false;
        document.body.classList.add('modal-open');
        searchVideos('');
        setTimeout(function () { try { slotInput.focus(); } catch (e) {} }, 60);
      });
    });
    document.querySelectorAll('.js-slot-clear').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var slot = parseInt(btn.dataset.slot || '0', 10) || 0;
        post('layout_slot', { slot: slot, video_id: 0 }).then(function (r) {
          if (!r.ok) { showToast('✖ ' + (r.msg || '清除失败'), false); return; }
          updateSlotCard(slot, null);
          showToast('✔ ' + r.msg, true);
        }).catch(function (err) { showToast('✖ ' + err.message, false); });
      });
    });
    slotResults.addEventListener('click', function (e) {
      var item = e.target && e.target.closest ? e.target.closest('.layout-video-item') : null;
      if (!item) return;
      var vid = parseInt(item.dataset.id || '0', 10) || 0;
      if (vid > 0) assignSlot(vid);
    });
    if (slotClose) slotClose.addEventListener('click', closeSlotModal);
    slotModal.addEventListener('click', function (e) { if (e.target === slotModal) closeSlotModal(); });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !slotModal.hidden) closeSlotModal();
    });
    if (slotSearchBtn) slotSearchBtn.addEventListener('click', function () { searchVideos(slotInput ? slotInput.value.trim() : ''); });
    if (slotInput) slotInput.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); searchVideos(slotInput.value.trim()); }
    });
  }

  /* ======================= 页面布局：首页弹窗公告富文本编辑器 ======================= */
  var popupEditor = document.getElementById('popup-editor');
  if (popupEditor) {
    var popupForm = document.getElementById('popup-form');
    var popupInput = document.getElementById('popup-content-input');
    var popupToolbar = document.getElementById('popup-toolbar');
    var popupSize = document.getElementById('popup-size');
    var popupFore = document.getElementById('popup-fore-color');
    var popupBg = document.getElementById('popup-bg-color');
    var popupSavedRange = null;
    var popupSaveRange = function () {
      try {
        var sel = window.getSelection();
        if (sel && sel.rangeCount && popupEditor.contains(sel.anchorNode)) {
          popupSavedRange = sel.getRangeAt(0).cloneRange();
        }
      } catch (e) {}
    };
    var popupRestoreRange = function () {
      if (!popupSavedRange) return;
      try {
        var sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(popupSavedRange);
      } catch (e) {}
    };
    var popupExec = function (cmd, val) {
      popupEditor.focus();
      popupRestoreRange();
      try { document.execCommand(cmd, false, val === undefined ? null : val); } catch (e) {}
      popupSaveRange();
    };
    ['keyup', 'mouseup', 'touchend', 'blur'].forEach(function (ev) {
      popupEditor.addEventListener(ev, popupSaveRange);
    });
    if (popupToolbar) {
      popupToolbar.querySelectorAll('.rte-btn').forEach(function (btn) {
        btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
        btn.addEventListener('click', function () { popupExec(btn.dataset.cmd); });
      });
      if (popupSize) {
        popupSize.addEventListener('change', function () {
          if (popupSize.value) { popupExec('fontSize', popupSize.value); }
          popupSize.value = '';
        });
      }
      if (popupFore) {
        popupFore.addEventListener('input', function () { popupExec('foreColor', popupFore.value); });
      }
      if (popupBg) {
        popupBg.addEventListener('input', function () {
          popupEditor.focus();
          popupRestoreRange();
          var ok = false;
          try { ok = document.execCommand('hiliteColor', false, popupBg.value); } catch (e) {}
          if (!ok) { try { document.execCommand('backColor', false, popupBg.value); } catch (e2) {} }
          popupSaveRange();
        });
      }
    }
    popupEditor.addEventListener('paste', function (e) {
      var txt = '';
      if (e.clipboardData && e.clipboardData.getData) { txt = e.clipboardData.getData('text/plain'); }
      e.preventDefault();
      if (txt) { try { document.execCommand('insertText', false, txt); } catch (err) {} }
    });
    var popupSync = function () {
      var html = popupEditor.innerHTML.trim();
      var text = (popupEditor.textContent || '').replace(/\u00a0/g, ' ').trim();
      if (html === '<br>' || (text === '' && !/<img/i.test(html))) { html = ''; }
      if (popupInput) { popupInput.value = html; }
      return html;
    };
    popupEditor.addEventListener('blur', popupSync);
    if (popupForm) {
      popupForm.addEventListener('submit', function () { popupSync(); });
    }
    var pvModal = document.getElementById('popup-preview-modal');
    var pvBody = document.getElementById('popup-preview-body');
    var pvBtn = document.getElementById('popup-preview-btn');
    var pvClose = function () {
      if (!pvModal) return;
      pvModal.hidden = true;
      document.body.classList.remove('modal-open');
    };
    if (pvBtn && pvModal) {
      pvBtn.addEventListener('click', function () {
        var html = popupSync();
        if (pvBody) {
          if (html) {
            pvBody.innerHTML = html;
          } else {
            pvBody.innerHTML = '<span class="muted">公告内容为空，首页不会弹出公告。</span>';
          }
        }
        pvModal.hidden = false;
        document.body.classList.add('modal-open');
      });
    }
    if (pvModal) {
      pvModal.addEventListener('click', function (e) { if (e.target === pvModal) pvClose(); });
      document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !pvModal.hidden) pvClose(); });
    }
    var pvCloseBtn = document.getElementById('popup-preview-close');
    var pvOk = document.getElementById('popup-preview-ok');
    if (pvCloseBtn) pvCloseBtn.addEventListener('click', pvClose);
    if (pvOk) pvOk.addEventListener('click', pvClose);
  }

  /* ======================= 页面布局：顶部导航卡片（添加弹窗 / × 移除） ======================= */
  var navAddModal = document.getElementById('nav-add-modal');
  if (navAddModal) {
    var navAddSelect = document.getElementById('nav-add-select');
    var navAddForm = document.getElementById('nav-add-form');
    var navAddCloseBtn = document.getElementById('nav-add-close');
    var navAddCancelBtn = document.getElementById('nav-add-cancel');
    var navAddSaveBtn = document.getElementById('nav-add-save');
    var navCards = document.getElementById('nav-cards');
    var navEmpty = document.getElementById('nav-empty');
    var navAddOpen = function () {
      if (navAddSelect) { navAddSelect.value = '0'; }
      navAddModal.hidden = false;
      document.body.classList.add('modal-open');
      setTimeout(function () { try { navAddSelect.focus(); } catch (e) {} }, 40);
    };
    var navAddClose = function () {
      navAddModal.hidden = true;
      document.body.classList.remove('modal-open');
    };
    var navSyncEmpty = function () {
      if (!navEmpty || !navCards) return;
      navEmpty.hidden = navCards.querySelectorAll('.nav-card').length > 0;
    };
    var navOptionOf = function (id) {
      if (!navAddSelect) return null;
      var found = null;
      Array.prototype.forEach.call(navAddSelect.options, function (o) { if (o.value === String(id)) { found = o; } });
      return found;
    };
    var navAddBtn = document.getElementById('btn-nav-add');
    if (navAddBtn) navAddBtn.addEventListener('click', navAddOpen);
    if (navAddCloseBtn) navAddCloseBtn.addEventListener('click', navAddClose);
    if (navAddCancelBtn) navAddCancelBtn.addEventListener('click', navAddClose);
    navAddModal.addEventListener('click', function (e) { if (e.target === navAddModal) navAddClose(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !navAddModal.hidden) navAddClose(); });
    var navMk = function (tag, cls, txt) {
      var el = document.createElement(tag);
      if (cls) el.className = cls;
      if (txt !== undefined && txt !== null) el.textContent = txt;
      return el;
    };
    var navInsertCard = function (id, name, sort, depth) {
      if (!navCards) return;
      var card = navMk('div', 'nav-card');
      card.dataset.id = String(id);
      card.dataset.sort = String(sort);
      card.appendChild(navMk('span', 'nav-card-name', (parseInt(depth, 10) > 0 ? '└ ' : '') + name));
      card.appendChild(navMk('span', 'nav-card-sort', '排序 ' + sort));
      var x = navMk('button', 'nav-card-x js-nav-remove', '×');
      x.type = 'button';
      x.dataset.id = String(id);
      x.title = '从顶部导航移除';
      x.setAttribute('aria-label', '移除 ' + name);
      card.appendChild(x);
      var before = null;
      var cards = navCards.querySelectorAll('.nav-card');
      var newSort = parseInt(sort, 10) || 0;
      Array.prototype.forEach.call(cards, function (c) {
        if (before) return;
        var cs = parseInt(c.dataset.sort || '0', 10) || 0;
        if (cs > newSort || (cs === newSort && (parseInt(c.dataset.id || '0', 10) || 0) > (parseInt(id, 10) || 0))) {
          before = c;
        }
      });
      if (before) { navCards.insertBefore(card, before); } else { navCards.appendChild(card); }
      navSyncEmpty();
    };
    if (navAddForm) {
      navAddForm.addEventListener('submit', function (e) {
        e.preventDefault();
        var id = parseInt((navAddSelect && navAddSelect.value) || '0', 10) || 0;
        if (id <= 0) { showToast('请选择要添加的分类', false); return; }
        var opt = navOptionOf(id);
        if (opt && opt.disabled) { showToast('该分类已在顶部导航中', false); return; }
        var oldLabel = navAddSaveBtn ? navAddSaveBtn.textContent : '';
        if (navAddSaveBtn) { navAddSaveBtn.disabled = true; navAddSaveBtn.textContent = '添加中…'; }
        post('set_nav', { id: id, nav: 1 }).then(function (r) {
          if (!r.ok) { showToast('✖ ' + (r.msg || '添加失败'), false); return; }
          if (navCards && !navCards.querySelector('.nav-card[data-id="' + id + '"]')) {
            navInsertCard(id, r.name || (opt ? opt.dataset.name : ''), r.sort || 0, opt ? opt.dataset.depth : 0);
          }
          if (opt) {
            opt.disabled = true;
            opt.textContent = (opt.dataset.label || opt.dataset.name || '') + '（已在导航）';
          }
          navAddClose();
          showToast('✔ ' + r.msg, true);
        }).catch(function (err) {
          showToast('✖ ' + err.message, false);
        }).finally(function () {
          if (navAddSaveBtn) { navAddSaveBtn.disabled = false; navAddSaveBtn.textContent = oldLabel; }
        });
      });
    }
    document.addEventListener('click', function (e) {
      var btn = e.target && e.target.closest ? e.target.closest('.js-nav-remove') : null;
      if (!btn || btn.disabled) return;
      e.preventDefault();
      var card = btn.closest('.nav-card');
      if (!card) return;
      var id = parseInt(card.dataset.id || btn.dataset.id || '0', 10) || 0;
      if (id <= 0) return;
      btn.disabled = true;
      post('set_nav', { id: id, nav: 0 }).then(function (r) {
        if (!r.ok) {
          showToast('✖ ' + (r.msg || '移除失败'), false);
          btn.disabled = false;
          return;
        }
        if (card.parentNode) { card.parentNode.removeChild(card); }
        var opt = navOptionOf(id);
        if (opt) {
          opt.disabled = false;
          opt.textContent = opt.dataset.label || opt.dataset.name || '';
        }
        navSyncEmpty();
        showToast('✔ ' + r.msg, true);
      }).catch(function (err) {
        showToast('✖ ' + err.message, false);
        btn.disabled = false;
      });
    });
  }

  /* ======================= 页面布局：首页分类模块（添加弹窗 / 删除 / 自动保存） ======================= */
  var homeLayoutRows = document.getElementById('layout-rows');
  if (homeLayoutRows) {
    var homeStatusEl = document.getElementById('home-layout-status');
    var homeSyncRows = function () {
      var rows = homeLayoutRows.querySelectorAll('.layout-row');
      Array.prototype.forEach.call(rows, function (r, i) {
        var u = r.querySelector('.js-layout-up');
        var d = r.querySelector('.js-layout-down');
        if (u) u.disabled = (i === 0);
        if (d) d.disabled = (i === rows.length - 1);
      });
      var emptyEl = document.getElementById('home-cats-empty');
      if (emptyEl) { emptyEl.hidden = homeLayoutRows.querySelectorAll('.layout-row-cat').length > 0; }
    };
    var homeSave = function () {
      var rows = Array.prototype.slice.call(homeLayoutRows.querySelectorAll('.layout-row'));
      var items = rows.map(function (r) { return r.dataset.key; });
      var show = [];
      rows.forEach(function (r) {
        if (r.classList.contains('layout-row-cat')) {
          show.push(r.dataset.key);
        } else {
          var cb = r.querySelector('input[name="show[]"]');
          if (cb && cb.checked) { show.push(r.dataset.key); }
        }
      });
      if (homeStatusEl) { homeStatusEl.textContent = '保存中…'; }
      return post('layout_home_save', { items: JSON.stringify(items), show: JSON.stringify(show) }).then(function (r) {
        if (!r || !r.ok) {
          showToast('✖ ' + ((r && r.msg) || '保存失败'), false);
          if (homeStatusEl) { homeStatusEl.textContent = '保存失败，请重试'; }
          return;
        }
        if (homeStatusEl) { homeStatusEl.textContent = '已自动保存 · 前台首页已生效'; }
      }).catch(function (err) {
        showToast('✖ ' + err.message, false);
        if (homeStatusEl) { homeStatusEl.textContent = '保存失败，请重试'; }
      });
    };
    window.__layoutAutoSave = homeSave;
    homeLayoutRows.addEventListener('change', function (e) {
      var t = e.target;
      if (t && t.matches && t.matches('input[type="checkbox"][name="show[]"]')) { homeSave(); }
    });
    var homeAddModal = document.getElementById('home-add-modal');
    if (homeAddModal) {
      var homeAddSelect = document.getElementById('home-add-select');
      var homeAddForm = document.getElementById('home-add-form');
      var homeAddBtn = document.getElementById('btn-home-add');
      var homeAddCloseBtn = document.getElementById('home-add-close');
      var homeAddCancelBtn = document.getElementById('home-add-cancel');
      var homeAddSaveBtn = document.getElementById('home-add-save');
      var homeAddOpen = function () {
        if (homeAddSelect) { homeAddSelect.value = '0'; }
        homeAddModal.hidden = false;
        document.body.classList.add('modal-open');
        setTimeout(function () { try { homeAddSelect.focus(); } catch (e) {} }, 40);
      };
      var homeAddClose = function () {
        homeAddModal.hidden = true;
        document.body.classList.remove('modal-open');
      };
      var homeOptOf = function (id) {
        if (!homeAddSelect) return null;
        var found = null;
        Array.prototype.forEach.call(homeAddSelect.options, function (o) { if (o.value === String(id)) { found = o; } });
        return found;
      };
      if (homeAddBtn) homeAddBtn.addEventListener('click', homeAddOpen);
      if (homeAddCloseBtn) homeAddCloseBtn.addEventListener('click', homeAddClose);
      if (homeAddCancelBtn) homeAddCancelBtn.addEventListener('click', homeAddClose);
      homeAddModal.addEventListener('click', function (e) { if (e.target === homeAddModal) homeAddClose(); });
      document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !homeAddModal.hidden) homeAddClose(); });
      var homeMk = function (tag, cls, txt) {
        var el = document.createElement(tag);
        if (cls) el.className = cls;
        if (txt !== undefined && txt !== null) el.textContent = txt;
        return el;
      };
      var homeAppendRow = function (id, name) {
        var key = 'cat:' + id;
        var row = homeMk('div', 'layout-row layout-row-cat');
        row.dataset.key = key;
        row.dataset.type = 'category';
        var nameWrap = homeMk('span', 'layout-name');
        nameWrap.appendChild(homeMk('strong', null, name));
        nameWrap.appendChild(homeMk('span', 'pill pill-blue', '分类模块'));
        row.appendChild(nameWrap);
        var showHidden = document.createElement('input');
        showHidden.type = 'hidden'; showHidden.name = 'show[]'; showHidden.value = key;
        row.appendChild(showHidden);
        var acts = homeMk('span', 'layout-cat-actions');
        var move = homeMk('span', 'layout-move');
        var up = homeMk('button', 'btn btn-ghost btn-xs js-layout-up', '↑'); up.type = 'button'; up.title = '上移'; up.setAttribute('aria-label', '上移');
        var down = homeMk('button', 'btn btn-ghost btn-xs js-layout-down', '↓'); down.type = 'button'; down.title = '下移'; down.setAttribute('aria-label', '下移');
        move.appendChild(up); move.appendChild(down);
        acts.appendChild(move);
        var del = homeMk('button', 'btn btn-danger btn-xs js-layout-remove', '删除'); del.type = 'button'; del.dataset.id = String(id); del.dataset.name = name;
        acts.appendChild(del);
        row.appendChild(acts);
        var itemHidden = document.createElement('input');
        itemHidden.type = 'hidden'; itemHidden.name = 'items[]'; itemHidden.value = key;
        row.appendChild(itemHidden);
        homeLayoutRows.appendChild(row);
      };
      if (homeAddForm) {
        homeAddForm.addEventListener('submit', function (e) {
          e.preventDefault();
          var id = parseInt((homeAddSelect && homeAddSelect.value) || '0', 10) || 0;
          if (id <= 0) { showToast('请选择要添加的分类', false); return; }
          var opt = homeOptOf(id);
          if (opt && opt.disabled) { showToast('该分类已在首页显示中', false); return; }
          if (homeLayoutRows.querySelector('.layout-row[data-key="cat:' + id + '"]')) { showToast('该分类已在首页显示中', false); return; }
          var name = (opt && opt.dataset.name) || '';
          var oldLabel = homeAddSaveBtn ? homeAddSaveBtn.textContent : '';
          if (homeAddSaveBtn) { homeAddSaveBtn.disabled = true; homeAddSaveBtn.textContent = '添加中…'; }
          homeAppendRow(id, name);
          if (opt) { opt.disabled = true; opt.textContent = name + '（已在首页显示）'; }
          homeSyncRows();
          homeSave().then(function () {
            showToast('✔ 已添加首页分类模块：' + name, true);
            homeAddClose();
            if (homeAddSaveBtn) { homeAddSaveBtn.disabled = false; homeAddSaveBtn.textContent = oldLabel; }
          });
        });
      }
      document.addEventListener('click', function (e) {
        var btn = e.target && e.target.closest ? e.target.closest('.js-layout-remove') : null;
        if (!btn || !homeLayoutRows.contains(btn) || btn.disabled) return;
        e.preventDefault();
        var row = btn.closest('.layout-row');
        if (!row) return;
        var id = parseInt((row.dataset.key || '').replace('cat:', ''), 10) || 0;
        var name = btn.dataset.name || '';
        btn.disabled = true;
        if (row.parentNode) { row.parentNode.removeChild(row); }
        var opt = homeOptOf(id);
        if (opt) { opt.disabled = false; opt.textContent = opt.dataset.name || name || opt.textContent; }
        homeSyncRows();
        homeSave().then(function () {
          showToast('✔ 已从首页移除分类模块：' + name, true);
        });
      });
    }
    homeSyncRows();
  }
})();

/* 页面布局：搜索广告 / 播放器公告行默认只显示一条，底部展开按钮切换 */
document.addEventListener('click', function (e) {
  var btn = e.target && e.target.closest ? e.target.closest('.layout-expand-toggle') : null;
  if (!btn) return;
  var rows = document.getElementById(btn.getAttribute('data-target') || '');
  if (!rows) return;
  var ex = rows.classList.toggle('expanded');
  btn.classList.toggle('expanded', ex);
  btn.setAttribute('aria-expanded', ex ? 'true' : 'false');
});

/* 分类管理：全部分类列表树形折叠（支持多层折叠/展开，默认只显示顶级分类） */
(function () {
  var tables = document.querySelectorAll('table.table');
  var tbody = null;
  for (var i = 0; i < tables.length; i++) {
    var tb = tables[i].querySelector('tbody');
    if (tb && tb.querySelector('tr[data-cat-id]')) { tbody = tb; break; }
  }
  if (!tbody) return;
  var apply = function () {
    var rows = Array.prototype.slice.call(tbody.querySelectorAll('tr[data-cat-id]'));
    var expanded = {};
    var rowById = {};
    rows.forEach(function (r) {
      var b = r.querySelector('.js-cat-toggle');
      expanded[r.dataset.catId] = !!(b && b.getAttribute('aria-expanded') === 'true');
      rowById[r.dataset.catId] = r;
    });
    rows.forEach(function (r) {
      var pid = r.dataset.parentId || '0';
      var hidden = false;
      var guard = 0;
      while (pid && pid !== '0' && guard++ < 100) {
        if (!expanded[pid]) { hidden = true; break; }
        var prow = rowById[pid];
        if (!prow) break;
        pid = prow.dataset.parentId || '0';
      }
      r.classList.toggle('is-row-hidden', hidden);
    });
  };
  tbody.addEventListener('click', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('.js-cat-toggle') : null;
    if (!btn || !tbody.contains(btn)) return;
    e.preventDefault();
    var ex = btn.getAttribute('aria-expanded') === 'true';
    btn.setAttribute('aria-expanded', ex ? 'false' : 'true');
    btn.setAttribute('aria-label', ex ? '展开子分类' : '收起子分类');
    apply();
  });
  var applyColors = function () {
    var rows = Array.prototype.slice.call(tbody.querySelectorAll('tr[data-cat-id]'));
    var byId = {};
    var childrenMap = {};
    var roots = [];
    rows.forEach(function (r) {
      byId[r.dataset.catId] = r;
      for (var t = 1; t <= 5; t++) { r.classList.remove('cat-tone-' + t); }
      for (var d = 0; d <= 6; d++) { r.classList.remove('cat-d' + d); }
      r.classList.remove('cat-alt');
      r.classList.add('cat-row');
    });
    rows.forEach(function (r) {
      var pid = r.dataset.parentId || '0';
      if (!pid || pid === '0' || !byId[pid]) {
        roots.push(r);
      } else {
        if (!childrenMap[pid]) { childrenMap[pid] = []; }
        childrenMap[pid].push(r);
      }
    });
    var walk = function (r, tone, depth) {
      r.classList.add('cat-tone-' + tone, 'cat-d' + Math.min(depth, 6));
      (childrenMap[r.dataset.catId] || []).forEach(function (ch) {
        walk(ch, tone, depth + 1);
      });
    };
    roots.forEach(function (r, idx) {
      walk(r, (idx % 5) + 1, 0);
    });
  };
  window.ysApplyCatColors = applyColors;
  window.ysApplyCatTree = apply;
  apply();
  applyColors();
})();

/* 用户管理：播放历史二级弹窗 */
(function () {
  var modal = document.getElementById('user-history-modal');
  if (!modal) return;
  var body = document.getElementById('user-history-body');
  var sub = document.getElementById('user-history-sub');
  var foot = document.getElementById('user-history-foot');
  var closeBtns = [document.getElementById('user-history-close'), document.getElementById('user-history-close-btn')];
  var base = window.__ADMIN_BASE__ || '/admin/';
  if (base.charAt(base.length - 1) !== '/') { base += '/'; }
  var close = function () {
    modal.hidden = true;
    document.body.classList.remove('modal-open');
  };
  var showEmpty = function (text) {
    body.textContent = '';
    var el = document.createElement('div');
    el.className = 'uh-empty';
    el.textContent = text;
    body.appendChild(el);
  };
  var open = function (btn) {
    var uid = btn.getAttribute('data-id') || '';
    var uname = btn.getAttribute('data-name') || '';
    sub.textContent = '用户「' + uname + '」的播放历史';
    foot.textContent = '';
    showEmpty('加载中…');
    modal.hidden = false;
    document.body.classList.add('modal-open');
    fetch(base + 'api.php?action=user_history&user_id=' + encodeURIComponent(uid), {
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
    }).then(function (res) { return res.json(); }).then(function (j) {
      if (!j || !j.ok) {
        showEmpty((j && j.msg) || '加载失败');
        return;
      }
      if (!j.list || !j.list.length) {
        showEmpty('该用户暂无播放历史');
        foot.textContent = '共 0 条记录';
        return;
      }
      body.textContent = '';
      var wrap = document.createElement('div');
      wrap.className = 'uh-list';
      j.list.forEach(function (it) {
        var row = document.createElement('div');
        row.className = 'uh-item';
        var cover = document.createElement('div');
        cover.className = 'uh-cover';
        if (it.pic) {
          var img = document.createElement('img');
          img.src = it.pic;
          img.alt = '';
          img.loading = 'lazy';
          img.setAttribute('referrerpolicy', 'no-referrer');
          cover.appendChild(img);
        } else {
          cover.textContent = '无封面';
        }
        row.appendChild(cover);
        var info = document.createElement('div');
        info.className = 'uh-info';
        var title = document.createElement('div');
        title.className = 'uh-name';
        if (it.detail_url) {
          var a = document.createElement('a');
          a.href = it.detail_url;
          a.target = '_blank';
          a.rel = 'noopener';
          a.textContent = it.video_name;
          title.appendChild(a);
        } else {
          title.textContent = it.video_name;
        }
        info.appendChild(title);
        var meta = document.createElement('div');
        meta.className = 'uh-meta';
        if (it.ep_name) {
          var sp = document.createElement('span');
          sp.className = 'uh-pill';
          sp.textContent = '看到：' + it.ep_name;
          meta.appendChild(sp);
        }
        if (it.play_from) {
          var sp2 = document.createElement('span');
          sp2.className = 'uh-pill';
          sp2.textContent = '线路：' + it.play_from;
          meta.appendChild(sp2);
        }
        if (it.remarks) {
          var sp3 = document.createElement('span');
          sp3.className = 'uh-remarks';
          sp3.textContent = it.remarks;
          meta.appendChild(sp3);
        }
        info.appendChild(meta);
        row.appendChild(info);
        var time = document.createElement('div');
        time.className = 'uh-time';
        time.textContent = it.time_text || '';
        row.appendChild(time);
        wrap.appendChild(row);
      });
      body.appendChild(wrap);
      foot.textContent = '共 ' + j.total + ' 条记录' + (j.total > j.shown ? '，显示最近 ' + j.shown + ' 条' : '');
    }).catch(function () {
      showEmpty('网络异常，加载失败');
    });
  };
  document.addEventListener('click', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('.js-user-history') : null;
    if (btn) { open(btn); }
  });
  closeBtns.forEach(function (b) { if (b) { b.addEventListener('click', close); } });
  modal.addEventListener('click', function (e) { if (e.target === modal) { close(); } });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !modal.hidden) { close(); } });
})();

/* 用户管理：强制下线 → 登录设备列表二级弹窗（可单个设备下线 / 全部下线） */
(function () {
  var modal = document.getElementById('user-sessions-modal');
  if (!modal) return;
  var body = document.getElementById('user-sessions-body');
  var sub = document.getElementById('user-sessions-sub');
  var foot = document.getElementById('user-sessions-foot');
  var kickAllBtn = document.getElementById('user-sessions-kick-all');
  var base = window.__ADMIN_BASE__ || '/admin/';
  if (base.charAt(base.length - 1) !== '/') { base += '/'; }
  var csrf = window.__ADMIN_CSRF__ || '';
  var curUser = null;
  var toastTimer = null;
  var toast = function (msg, ok) {
    var el = document.querySelector('.toast');
    if (!el) { el = document.createElement('div'); document.body.appendChild(el); }
    el.textContent = msg;
    el.className = 'toast show ' + (ok ? 'ok' : 'err');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { el.classList.remove('show'); }, 2600);
  };
  var close = function () { modal.hidden = true; document.body.classList.remove('modal-open'); };
  var showEmpty = function (text) {
    body.textContent = '';
    var el = document.createElement('div');
    el.className = 'uh-empty';
    el.textContent = text;
    body.appendChild(el);
  };
  var postKick = function (sid) {
    var fd = new URLSearchParams();
    fd.append('_token', csrf);
    fd.append('action', 'session_kick');
    fd.append('id', String(curUser.id));
    fd.append('session_id', String(sid));
    return fetch(base + 'users.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-CSRF-Token': csrf,
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      },
      body: fd.toString()
    }).then(function (res) { return res.json(); });
  };
  // 强制下线后刷新列表（登录设备数 / 登录到期 / 顶部当前在线）
  var refreshUserList = function () {
    fetch(location.href, {
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (res) { return res.ok ? res.text() : ''; }).then(function (html) {
      if (!html) return;
      var doc = new DOMParser().parseFromString(html, 'text/html');
      var curTable = document.querySelector('.table-wrap tbody');
      var newTable = doc.querySelector('.table-wrap tbody');
      if (curTable && newTable) { curTable.innerHTML = newTable.innerHTML; }
      var curBento = document.querySelector('.bento-dash');
      var newBento = doc.querySelector('.bento-dash');
      if (curBento && newBento) { curBento.innerHTML = newBento.innerHTML; }
      var curHead = document.querySelector('.panel-card-head h2 .muted');
      var newHead = doc.querySelector('.panel-card-head h2 .muted');
      if (curHead && newHead) { curHead.textContent = newHead.textContent; }
    }).catch(function () {});
  };
  var loadSessions = function () {
    if (!curUser) return;
    showEmpty('加载中…');
    fetch(base + 'api.php?action=user_sessions&user_id=' + encodeURIComponent(curUser.id), {
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
    }).then(function (res) { return res.json(); }).then(function (j) {
      if (!j || !j.ok) {
        showEmpty((j && j.msg) || '加载失败');
        foot.textContent = '';
        if (kickAllBtn) { kickAllBtn.disabled = true; }
        return;
      }
      if (!j.list || !j.list.length) {
        showEmpty('该用户当前没有在线设备');
        foot.textContent = '共 0 台设备在线';
        if (kickAllBtn) { kickAllBtn.disabled = true; }
        return;
      }
      if (kickAllBtn) { kickAllBtn.disabled = false; }
      body.textContent = '';
      var wrap = document.createElement('div');
      wrap.className = 'us-list';
      j.list.forEach(function (it) {
        var row = document.createElement('div');
        row.className = 'us-item';
        var type = document.createElement('span');
        type.className = 'us-type' + (it.device_type === '手机' ? ' is-phone' : (it.device_type === '平板' ? ' is-pad' : (it.device_type === '电脑' ? ' is-pc' : '')));
        type.textContent = it.device_type || '设备';
        row.appendChild(type);
        var info = document.createElement('div');
        info.className = 'us-info';
        var name = document.createElement('div');
        name.className = 'us-name';
        name.textContent = it.device_label || '未知设备';
        info.appendChild(name);
        var meta = document.createElement('div');
        meta.className = 'us-meta';
        meta.textContent = 'IP：' + (it.ip || '-') + ' · 登录 ' + it.created_text + ' · 到期 ' + it.expires_text;
        info.appendChild(meta);
        row.appendChild(info);
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-danger btn-xs';
        btn.textContent = '下线';
        btn.addEventListener('click', function () {
          btn.disabled = true;
          btn.textContent = '下线中…';
          postKick(it.id).then(function (r) {
            if (r && r.ok) {
              toast('✔ ' + (r.msg || '该设备已下线'), true);
              loadSessions();
              refreshUserList();
            } else {
              toast('✖ ' + ((r && r.msg) || '下线失败'), false);
              btn.disabled = false;
              btn.textContent = '下线';
            }
          }).catch(function () {
            toast('✖ 网络异常，下线失败', false);
            btn.disabled = false;
            btn.textContent = '下线';
          });
        });
        row.appendChild(btn);
        wrap.appendChild(row);
      });
      body.appendChild(wrap);
      foot.textContent = '共 ' + j.count + ' 台设备在线';
    }).catch(function () {
      showEmpty('网络异常，加载失败');
    });
  };
  document.addEventListener('click', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('.js-user-sessions') : null;
    if (!btn) return;
    curUser = { id: btn.getAttribute('data-id') || '', name: btn.getAttribute('data-name') || '' };
    sub.textContent = '用户「' + curUser.name + '」当前在线的设备，可对单个设备下线（立即失效）';
    if (kickAllBtn) { kickAllBtn.disabled = false; }
    modal.hidden = false;
    document.body.classList.add('modal-open');
    loadSessions();
  });
  if (kickAllBtn) {
    kickAllBtn.addEventListener('click', function () {
      if (!curUser) return;
      kickAllBtn.disabled = true;
      postKick(0).then(function (r) {
        if (r && r.ok) {
          toast('✔ ' + (r.msg || '已全部下线'), true);
          loadSessions();
          refreshUserList();
        } else {
          kickAllBtn.disabled = false;
          toast('✖ ' + ((r && r.msg) || '操作失败'), false);
        }
      }).catch(function () {
        kickAllBtn.disabled = false;
        toast('✖ 网络异常，操作失败', false);
      });
    });
  }
  [document.getElementById('user-sessions-close'), document.getElementById('user-sessions-close-btn')].forEach(function (b) {
    if (b) { b.addEventListener('click', close); }
  });
  modal.addEventListener('click', function (e) { if (e.target === modal) { close(); } });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !modal.hidden) { close(); } });
})();

/* 采集中心：搜索当前采集源影片 → 二级弹窗，结果可手动采集添加 */
(function () {
  var modal = document.getElementById('rs-modal');
  if (!modal) return;
  var app = document.getElementById('collect-app');
  var sourceId = app ? (app.getAttribute('data-source-id') || '0') : '0';
  var form = document.getElementById('rs-form');
  var wdInput = document.getElementById('rs-wd');
  var goBtn = document.getElementById('rs-go');
  var openBtn = document.getElementById('btn-remote-search');
  var statusEl = document.getElementById('rs-status');
  var body = document.getElementById('rs-body');
  var pager = document.getElementById('rs-pager');
  var prevBtn = document.getElementById('rs-prev');
  var nextBtn = document.getElementById('rs-next');
  var pageInfo = document.getElementById('rs-page-info');
  var base = window.__ADMIN_BASE__ || '/admin/';
  if (base.charAt(base.length - 1) !== '/') { base += '/'; }
  var csrf = window.__ADMIN_CSRF__ || '';
  var state = { wd: '', page: 1, pagecount: 1, busy: false };
  var toastTimer = null;
  var toast = function (msg, ok) {
    var el = document.querySelector('.toast');
    if (!el) { el = document.createElement('div'); document.body.appendChild(el); }
    el.textContent = msg;
    el.className = 'toast show ' + (ok ? 'ok' : 'err');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { el.classList.remove('show'); }, 2600);
  };
  var postApi = function (action, payload) {
    var fd = new URLSearchParams();
    fd.append('action', action);
    fd.append('_token', csrf);
    Object.keys(payload || {}).forEach(function (k) { fd.append(k, payload[k] == null ? '' : payload[k]); });
    return fetch(base + 'api.php?action=' + encodeURIComponent(action), {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-CSRF-Token': csrf,
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      },
      body: fd.toString()
    }).then(function (res) {
      return res.text().then(function (text) {
        var data;
        try { data = JSON.parse(text); } catch (e) { throw new Error('服务器返回异常：' + text.slice(0, 80)); }
        if (!res.ok && data && data.msg) { throw new Error(data.msg); }
        return data;
      });
    });
  };
  var openModal = function () {
    modal.hidden = false;
    document.body.classList.add('modal-open');
    setTimeout(function () { try { wdInput.focus(); } catch (e) {} }, 50);
  };
  var closeModal = function () {
    modal.hidden = true;
    document.body.classList.remove('modal-open');
  };
  var closeBtns = [document.getElementById('rs-close'), document.getElementById('rs-close-btn')];
  if (openBtn) openBtn.addEventListener('click', openModal);
  closeBtns.forEach(function (b) { if (b) b.addEventListener('click', closeModal); });
  modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !modal.hidden) closeModal(); });

  var bumpStat = function (id, n) {
    var el = document.getElementById(id);
    if (!el || !n) return;
    var cur = parseInt(el.textContent || '0', 10) || 0;
    el.textContent = String(cur + n);
  };
  var setRowLibrary = function (row, videoId) {
    var st = row.querySelector('.rs-lib');
    if (st) { st.className = 'rs-lib pill pill-green'; st.textContent = '已入库'; }
    var btn = row.querySelector('.rs-add');
    if (btn && !btn.disabled) { btn.textContent = '更新采集'; btn.dataset.label = '更新采集'; }
  };
  var doCollect = function (btn, it, row) {
    if (btn.disabled) return;
    var oldLabel = btn.textContent;
    btn.disabled = true;
    btn.textContent = '采集中…';
    postApi('remote_collect', { source_id: sourceId, remote_id: it.remote_id }).then(function (r) {
      if (!r || !r.ok) {
        toast('✖ ' + ((r && r.msg) || '采集失败'), false);
        btn.disabled = false;
        btn.textContent = oldLabel;
        return;
      }
      toast('✔ ' + (r.msg || '采集成功'), true);
      it.in_library = true;
      setRowLibrary(row, it.video_id);
      bumpStat('stat-added', r.added);
      bumpStat('stat-updated', r.updated);
      btn.disabled = false;
      btn.textContent = '更新采集';
    }).catch(function (err) {
      toast('✖ ' + (err && err.message ? err.message : '采集失败'), false);
      btn.disabled = false;
      btn.textContent = oldLabel;
    });
  };
  var render = function (j) {
    body.textContent = '';
    var items = (j && j.items) || [];
    if (!items.length) {
      var empty = document.createElement('div');
      empty.className = 'rs-empty';
      empty.textContent = '没有搜索到相关影片，换个关键字试试';
      body.appendChild(empty);
      return;
    }
    var wrap = document.createElement('div');
    wrap.className = 'rs-list';
    items.forEach(function (it) {
      var row = document.createElement('div');
      row.className = 'rs-item';
      var cover = document.createElement('div');
      cover.className = 'rs-cover';
      if (it.pic) {
        var img = document.createElement('img');
        img.src = it.pic;
        img.alt = '';
        img.loading = 'lazy';
        img.setAttribute('referrerpolicy', 'no-referrer');
        cover.appendChild(img);
      } else {
        cover.textContent = '无封面';
      }
      row.appendChild(cover);
      var info = document.createElement('div');
      info.className = 'rs-info';
      var name = document.createElement('div');
      name.className = 'rs-name';
      name.textContent = it.name;
      info.appendChild(name);
      var meta = document.createElement('div');
      meta.className = 'rs-meta';
      var chips = [];
      if (it.type_name) { chips.push('分类：' + it.type_name); }
      if (it.year) { chips.push(it.year); }
      if (it.remarks) { chips.push(it.remarks); }
      chips.forEach(function (t) {
        var sp = document.createElement('span');
        sp.className = 'rs-chip';
        sp.textContent = t;
        meta.appendChild(sp);
      });
      if (it.bound) {
        var lb = document.createElement('span');
        lb.className = 'rs-chip is-ok';
        lb.textContent = '→ 本地分类：' + (it.local_category || '已绑定');
        meta.appendChild(lb);
      } else {
        var ub = document.createElement('span');
        ub.className = 'rs-chip is-warn';
        ub.textContent = '未绑定本地分类，请先绑定后再采集';
        meta.appendChild(ub);
      }
      info.appendChild(meta);
      row.appendChild(info);
      var lib = document.createElement('span');
      lib.className = 'rs-lib pill ' + (it.in_library ? 'pill-green' : 'pill-gray');
      lib.textContent = it.in_library ? '已入库' : '未入库';
      row.appendChild(lib);
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn btn-primary btn-xs rs-add';
      btn.textContent = it.in_library ? '更新采集' : '采集添加';
      if (!it.bound) {
        btn.disabled = true;
        btn.title = '该影片的远程分类尚未绑定本地分类，请先在下方列表绑定';
        btn.textContent = '未绑定分类';
        btn.className = 'btn btn-ghost btn-xs rs-add';
      }
      btn.addEventListener('click', function () { doCollect(btn, it, row); });
      row.appendChild(btn);
      wrap.appendChild(row);
    });
    body.appendChild(wrap);
  };
  var doSearch = function (page) {
    var wd = (wdInput.value || '').trim();
    if (wd === '') {
      statusEl.textContent = '请输入要搜索的关键字';
      wdInput.focus();
      return;
    }
    if (state.busy) return;
    state.busy = true;
    state.wd = wd;
    state.page = page || 1;
    goBtn.disabled = true;
    goBtn.textContent = '搜索中…';
    statusEl.textContent = '正在搜索「' + wd + '」…';
    body.textContent = '';
    pager.hidden = true;
    postApi('remote_search', { source_id: sourceId, wd: wd, pg: state.page }).then(function (j) {
      state.busy = false;
      goBtn.disabled = false;
      goBtn.textContent = '搜索';
      if (!j || !j.ok) {
        statusEl.textContent = (j && j.msg) || '搜索失败';
        return;
      }
      state.page = j.page || 1;
      state.pagecount = j.pagecount || 1;
      statusEl.textContent = '关键字「' + j.wd + '」共找到约 ' + (j.total || 0) + ' 条结果，第 ' + state.page + ' / ' + state.pagecount + ' 页';
      render(j);
      if (state.pagecount > 1) {
        pager.hidden = false;
        prevBtn.disabled = state.page <= 1;
        nextBtn.disabled = state.page >= state.pagecount;
        pageInfo.textContent = '第 ' + state.page + ' / ' + state.pagecount + ' 页';
      } else {
        pager.hidden = true;
      }
    }).catch(function (err) {
      state.busy = false;
      goBtn.disabled = false;
      goBtn.textContent = '搜索';
      statusEl.textContent = (err && err.message) ? err.message : '搜索失败，请稍后重试';
    });
  };
  if (form) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      doSearch(1);
    });
  }
  if (prevBtn) prevBtn.addEventListener('click', function () { if (state.page > 1) doSearch(state.page - 1); });
  if (nextBtn) nextBtn.addEventListener('click', function () { if (state.page < state.pagecount) doSearch(state.page + 1); });
})();

/* 用户编辑：用户名 / 密码 二级弹窗修改 */
(function () {
  var renameModal = document.getElementById('ue-rename-modal');
  var pwdModal = document.getElementById('ue-pwd-modal');
  if (!renameModal && !pwdModal) return;
  var open = function (m) {
    if (!m) return;
    m.hidden = false;
    document.body.classList.add('modal-open');
  };
  var closeAll = function () {
    [renameModal, pwdModal].forEach(function (m) { if (m) { m.hidden = true; } });
    document.body.classList.remove('modal-open');
    if (/[?&]modal=(rename|password)/.test(location.search)) {
      try {
        var id = new URLSearchParams(location.search).get('id');
        history.replaceState(null, '', location.pathname + (id ? '?id=' + encodeURIComponent(id) : ''));
      } catch (e) {}
    }
  };
  var btnName = document.getElementById('btn-edit-username');
  if (btnName) {
    btnName.addEventListener('click', function () {
      open(renameModal);
      var input = renameModal.querySelector('input[name=username]');
      if (input) {
        input.value = '';
        setTimeout(function () { try { input.focus(); } catch (e) {} }, 40);
      }
    });
  }
  var btnPwd = document.getElementById('btn-edit-password');
  if (btnPwd) {
    btnPwd.addEventListener('click', function () {
      open(pwdModal);
      var input = pwdModal.querySelector('input[name=new_password]');
      if (input) {
        input.value = '';
        setTimeout(function () { try { input.focus(); } catch (e) {} }, 40);
      }
    });
  }
  document.querySelectorAll('[data-ue-close]').forEach(function (b) { b.addEventListener('click', closeAll); });
  [renameModal, pwdModal].forEach(function (m) {
    if (!m) return;
    m.addEventListener('click', function (e) { if (e.target === m) closeAll(); });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && ((renameModal && !renameModal.hidden) || (pwdModal && !pwdModal.hidden))) closeAll();
  });
  // 校验失败回跳时自动重新打开对应弹窗
  var m = /[?&]modal=(rename|password)/.exec(location.search);
  if (m) { open(m[1] === 'rename' ? renameModal : pwdModal); }
})();

/* 用户编辑：账号到期时间快捷操作（添加1年 / 立即到期），操作后即时反馈并立即生效 */
(function () {
  var extBtn = document.getElementById('btn-exp-extend');
  var nowBtn = document.getElementById('btn-exp-now');
  var input = document.getElementById('ue-expires');
  var mainForm = document.getElementById('ue-main-form');
  if (!extBtn || !nowBtn || !input || !mainForm) return;
  var csrf = window.__ADMIN_CSRF__ || '';
  var toastTimer = null;
  var toast = function (msg, ok) {
    var el = document.querySelector('.toast');
    if (!el) { el = document.createElement('div'); document.body.appendChild(el); }
    el.textContent = msg;
    el.className = 'toast show ' + (ok ? 'ok' : 'err');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { el.classList.remove('show'); }, 3200);
  };
  var run = function (action, btn) {
    var btn2 = action === 'extend_year' ? nowBtn : extBtn;
    btn.disabled = true; btn2.disabled = true;
    var oldText = btn.textContent;
    btn.textContent = '处理中…';
    var fd = new URLSearchParams();
    fd.append('_token', csrf);
    fd.append('action', action);
    fetch(mainForm.action, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-CSRF-Token': csrf,
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      },
      body: fd.toString()
    }).then(function (res) { return res.json(); }).then(function (j) {
      if (j && j.ok) {
        if (j.expires_value) { input.value = j.expires_value; }
        var meta = document.getElementById('ue-meta-expires');
        if (meta && j.meta_text) { meta.textContent = j.meta_text; }
        if (j.kicked) {
          var pill = document.getElementById('ue-online-pill');
          if (pill) { pill.textContent = '0 台在线'; }
        }
        toast('✔ ' + (j.msg || '操作成功'), true);
      } else {
        toast('✖ ' + ((j && j.msg) || '操作失败'), false);
      }
    }).catch(function () {
      toast('✖ 网络异常，操作失败', false);
    }).finally(function () {
      btn.disabled = false; btn2.disabled = false;
      btn.textContent = oldText;
    });
  };
  extBtn.addEventListener('click', function () { run('extend_year', extBtn); });
  nowBtn.addEventListener('click', function () { run('expire_now', nowBtn); });
})();

/* 分类管理：添加分类二级弹窗（AJAX 保存后原地刷新列表，保持页面锚点/滚动位置） */
(function () {
  var modal = document.getElementById('cat-add-modal');
  if (!modal) return;
  var form = document.getElementById('cat-add-form');
  var nameEl = document.getElementById('cat-add-name');
  var parentEl = document.getElementById('cat-add-parent');
  var sortEl = document.getElementById('cat-add-sort');
  var openBtn = document.getElementById('btn-add-cat');
  var closeBtn = document.getElementById('cat-add-close');
  var cancelBtn = document.getElementById('cat-add-cancel');
  var defaultSort = sortEl ? (sortEl.defaultValue || sortEl.value || '0') : '0';
  var pageCsrf = window.__ADMIN_CSRF__ || '';
  var toastTimer = null;
  var showToast = function (msg, ok) {
    var el = document.querySelector('.toast');
    if (!el) { el = document.createElement('div'); document.body.appendChild(el); }
    el.textContent = msg;
    el.className = 'toast show ' + (ok ? 'ok' : 'err');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { el.classList.remove('show'); }, 3200);
  };
  var isOpen = function () { return !modal.hidden; };
  var open = function () {
    if (form) { form.reset(); }
    if (parentEl) { parentEl.value = '0'; }
    if (sortEl) { sortEl.value = defaultSort; }
    if (form) {
      var addBtn = form.querySelector('button[type="submit"]');
      if (addBtn) { addBtn.disabled = false; addBtn.textContent = '添加分类'; }
    }
    modal.hidden = false;
    document.body.classList.add('modal-open');
    setTimeout(function () { try { if (nameEl) { nameEl.focus(); } } catch (e) {} }, 40);
  };
  var close = function () {
    modal.hidden = true;
    document.body.classList.remove('modal-open');
  };
  if (openBtn) { openBtn.addEventListener('click', open); }
  if (closeBtn) { closeBtn.addEventListener('click', close); }
  if (cancelBtn) { cancelBtn.addEventListener('click', close); }
  modal.addEventListener('click', function (e) { if (e.target === modal) { close(); } });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && isOpen()) { close(); } });
  if (!form) return;
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var nm = (nameEl && nameEl.value || '').trim();
    if (!nm) { showToast('请填写分类名称', false); if (nameEl) { nameEl.focus(); } return; }
    var submitBtn = form.querySelector('button[type="submit"]');
    var oldLabel = submitBtn ? submitBtn.textContent : '';
    if (submitBtn) { submitBtn.disabled = true; submitBtn.textContent = '添加中…'; }
    var tokenInput = form.querySelector('input[name="_token"]');
    var body = new URLSearchParams();
    body.append('_token', tokenInput ? tokenInput.value : pageCsrf);
    body.append('action', 'save');
    body.append('id', '0');
    body.append('name', nm);
    body.append('parent_id', parentEl ? parentEl.value : '0');
    body.append('sort', sortEl && sortEl.value !== '' ? sortEl.value : '0');
    var scrollY = window.scrollY;
    fetch(form.getAttribute('action') || window.location.pathname, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-CSRF-Token': pageCsrf,
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      },
      body: body.toString()
    }).then(function (res) {
      return res.text().then(function (text) {
        var data;
        try { data = JSON.parse(text); } catch (ex) { throw new Error('服务器返回异常：' + text.slice(0, 80)); }
        if (!res.ok && data && data.msg) { throw new Error(data.msg); }
        return data;
      });
    }).then(function (r) {
      if (!r || !r.ok || !r.cat) {
        showToast('✖ ' + ((r && r.msg) || '添加失败'), false);
        if (submitBtn) { submitBtn.disabled = false; submitBtn.textContent = oldLabel; }
        return;
      }
      var c = r.cat;
      var findCatBody = function (root) {
        var bodies = root.querySelectorAll('table.table tbody');
        for (var i = 0; i < bodies.length; i++) {
          if (bodies[i].querySelector('tr[data-cat-id]')) { return bodies[i]; }
        }
        return null;
      };
      var curBody = findCatBody(document);
      var expandedOpen = {};
      if (curBody) {
        Array.prototype.forEach.call(curBody.querySelectorAll('.js-cat-toggle[aria-expanded="true"]'), function (b) {
          if (b.dataset.id) { expandedOpen[b.dataset.id] = true; }
        });
      }
      fetch(window.location.href, {
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      }).then(function (res2) {
        if (!res2.ok) { throw new Error('列表刷新失败'); }
        return res2.text();
      }).then(function (html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var newBody = findCatBody(doc);
        var bodyNow = findCatBody(document);
        if (!newBody || !bodyNow) { throw new Error('列表刷新失败'); }
        bodyNow.innerHTML = newBody.innerHTML;
        Object.keys(expandedOpen).forEach(function (id) {
          var tgl = bodyNow.querySelector('.js-cat-toggle[data-id="' + id + '"]');
          if (tgl) { tgl.setAttribute('aria-expanded', 'true'); tgl.setAttribute('aria-label', '收起子分类'); }
        });
        // 自动展开新分类的父级链路，确保新行可见
        var rowNow = bodyNow.querySelector('tr[data-cat-id="' + c.id + '"]');
        if (rowNow) {
          var pid = rowNow.dataset.parentId || '0';
          var guard = 0;
          while (pid && pid !== '0' && guard++ < 100) {
            var ptgl = bodyNow.querySelector('.js-cat-toggle[data-id="' + pid + '"]');
            if (ptgl) { ptgl.setAttribute('aria-expanded', 'true'); ptgl.setAttribute('aria-label', '收起子分类'); }
            var prow = bodyNow.querySelector('tr[data-cat-id="' + pid + '"]');
            pid = prow ? (prow.dataset.parentId || '0') : '0';
          }
        }
        var newTotal = doc.querySelector('#cat-total');
        var curTotal = document.querySelector('#cat-total');
        if (newTotal && curTotal) { curTotal.textContent = newTotal.textContent; }
        if (window.ysApplyCatTree) { window.ysApplyCatTree(); }
        if (window.ysApplyCatColors) { window.ysApplyCatColors(); }
        if (typeof scrollY === 'number') { try { window.scrollTo(0, scrollY); } catch (e2) {} }
        close();
        showToast('✔ ' + (r.msg || '分类已添加'), true);
      }).catch(function (err) {
        try { if (window.rememberAdminScroll) { window.rememberAdminScroll(); } } catch (e3) {}
        showToast('✖ ' + ((err && err.message) || '列表刷新失败，正在重新加载'), false);
        close();
        setTimeout(function () { location.reload(); }, 700);
      });
    }).catch(function (err) {
      showToast('✖ ' + err.message, false);
      if (submitBtn) { submitBtn.disabled = false; submitBtn.textContent = oldLabel; }
    });
  });
})();

/* 播放器管理：添加 / 编辑播放器二级弹窗（AJAX 保存，原地刷新列表并保持页面锚点） */
(function () {
  var modal = document.getElementById('player-modal');
  if (!modal) return;
  var form = document.getElementById('player-form');
  var titleEl = document.getElementById('player-modal-title');
  var idEl = document.getElementById('player-form-id');
  var codeEl = document.getElementById('player-form-code');
  var nameEl = document.getElementById('player-form-name');
  var sortEl = document.getElementById('player-form-sort');
  var statusEl = document.getElementById('player-form-status');
  var submitEl = document.getElementById('player-form-submit');
  var openBtn = document.getElementById('btn-add-player');
  var closeBtn = document.getElementById('player-modal-close');
  var cancelBtn = document.getElementById('player-modal-cancel');
  var pageCsrf = window.__ADMIN_CSRF__ || '';
  var toastTimer = null;
  var toast = function (msg, ok) {
    var el = document.querySelector('.toast');
    if (!el) { el = document.createElement('div'); document.body.appendChild(el); }
    el.textContent = msg;
    el.className = 'toast show ' + (ok ? 'ok' : 'err');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { el.classList.remove('show'); }, 3200);
  };
  var openModal = function (data) {
    if (form) { form.reset(); }
    var isEdit = !!(data && data.id && String(data.id) !== '0');
    if (idEl) { idEl.value = isEdit ? String(data.id) : '0'; }
    if (codeEl) { codeEl.value = isEdit ? (data.code || '') : ''; }
    if (nameEl) { nameEl.value = isEdit ? (data.name || '') : ''; }
    if (sortEl) { sortEl.value = isEdit ? (data.sort == null ? '50' : String(data.sort)) : '50'; }
    if (statusEl) { statusEl.value = isEdit ? String(data.status == null ? 1 : data.status) : '1'; }
    if (titleEl) { titleEl.textContent = isEdit ? '编辑播放器' : '添加播放器'; }
    if (submitEl) { submitEl.disabled = false; submitEl.textContent = isEdit ? '保存修改' : '添加播放器'; }
    modal.hidden = false;
    document.body.classList.add('modal-open');
    setTimeout(function () { try { if (codeEl) { codeEl.focus(); } } catch (e) {} }, 40);
  };
  var closeModal = function () {
    modal.hidden = true;
    document.body.classList.remove('modal-open');
  };
  if (openBtn) { openBtn.addEventListener('click', function () { openModal(null); }); }
  document.addEventListener('click', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('.js-player-edit') : null;
    if (!btn) return;
    openModal({
      id: btn.getAttribute('data-id') || '0',
      code: btn.getAttribute('data-code') || '',
      name: btn.getAttribute('data-name') || '',
      sort: btn.getAttribute('data-sort') || '50',
      status: btn.getAttribute('data-status') || '1'
    });
  });
  if (closeBtn) { closeBtn.addEventListener('click', closeModal); }
  if (cancelBtn) { cancelBtn.addEventListener('click', closeModal); }
  modal.addEventListener('click', function (e) { if (e.target === modal) { closeModal(); } });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !modal.hidden) { closeModal(); } });
  if (!form) return;
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var code = (codeEl && codeEl.value || '').trim();
    var name = (nameEl && nameEl.value || '').trim();
    if (!code || !name) { toast('播放器编码和名称不能为空', false); return; }
    var oldLabel = submitEl ? submitEl.textContent : '';
    if (submitEl) { submitEl.disabled = true; submitEl.textContent = '保存中…'; }
    var tokenInput = form.querySelector('input[name="_token"]');
    var body = new URLSearchParams();
    body.append('_token', tokenInput ? tokenInput.value : pageCsrf);
    body.append('action', 'save');
    body.append('id', idEl ? idEl.value : '0');
    body.append('code', code);
    body.append('name', name);
    body.append('sort', sortEl && sortEl.value !== '' ? sortEl.value : '50');
    body.append('status', statusEl ? statusEl.value : '1');
    var scrollY = window.scrollY;
    var resetBtn = function () { if (submitEl) { submitEl.disabled = false; submitEl.textContent = oldLabel; } };
    fetch(form.getAttribute('action') || window.location.pathname, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-CSRF-Token': pageCsrf,
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      },
      body: body.toString()
    }).then(function (res) {
      return res.text().then(function (text) {
        var data;
        try { data = JSON.parse(text); } catch (ex) { throw new Error('服务器返回异常：' + text.slice(0, 80)); }
        if (!res.ok && data && data.msg) { throw new Error(data.msg); }
        return data;
      });
    }).then(function (r) {
      if (!r || !r.ok) {
        toast('✖ ' + ((r && r.msg) || '保存失败'), false);
        resetBtn();
        return;
      }
      // 保存成功：重新拉取当前列表 HTML 原地替换 tbody，保持滚动位置不变
      fetch(window.location.href, {
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      }).then(function (res2) {
        if (!res2.ok) { throw new Error('列表刷新失败'); }
        return res2.text();
      }).then(function (html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var newBody = doc.querySelector('table.table tbody');
        var curBody = document.querySelector('table.table tbody');
        if (newBody && curBody) { curBody.innerHTML = newBody.innerHTML; }
        var newTotal = doc.querySelector('#player-total');
        var curTotal = document.querySelector('#player-total');
        if (newTotal && curTotal) { curTotal.textContent = newTotal.textContent; }
        if (typeof scrollY === 'number') { try { window.scrollTo(0, scrollY); } catch (e2) {} }
        closeModal();
        toast('✔ ' + (r.msg || '保存成功'), true);
      }).catch(function (err) {
        try { if (window.rememberAdminScroll) { window.rememberAdminScroll(); } } catch (e3) {}
        toast('✖ ' + ((err && err.message) || '列表刷新失败，正在重新加载'), false);
        closeModal();
        setTimeout(function () { location.reload(); }, 700);
      });
    }).catch(function (err) {
      toast('✖ ' + err.message, false);
      resetBtn();
    });
  });
  // 兼容旧链接 ?edit=ID：自动打开对应编辑弹窗
  try {
    var editParam = new URLSearchParams(window.location.search).get('edit') || '';
    if (editParam) {
      var targetBtn = document.querySelector('.js-player-edit[data-id="' + editParam + '"]');
      if (targetBtn) { openModal({ id: editParam, code: targetBtn.getAttribute('data-code'), name: targetBtn.getAttribute('data-name'), sort: targetBtn.getAttribute('data-sort'), status: targetBtn.getAttribute('data-status') }); }
    }
  } catch (e) {}
})();

/* 播放器管理：显示名称 / 排序点击快速编辑（二级弹窗，保存后原地刷新列表并重新按排序从大到小排列） */
(function () {
  var modal = document.getElementById('pa-quick-modal');
  if (!modal) return;
  var form = document.getElementById('pa-quick-form');
  var titleEl = document.getElementById('pa-quick-title');
  var subEl = document.getElementById('pa-quick-sub');
  var labelEl = document.getElementById('pa-quick-label');
  var valEl = document.getElementById('pa-quick-value');
  var idEl = document.getElementById('pa-quick-id');
  var fieldEl = document.getElementById('pa-quick-field');
  var codeEl = document.getElementById('pa-quick-code');
  var nameEl = document.getElementById('pa-quick-name');
  var sortEl = document.getElementById('pa-quick-sort');
  var statusEl = document.getElementById('pa-quick-status');
  var submitEl = document.getElementById('pa-quick-submit');
  var closeBtn = document.getElementById('pa-quick-close');
  var cancelBtn = document.getElementById('pa-quick-cancel');
  var pageCsrf = window.__ADMIN_CSRF__ || '';
  var toastTimer = null;
  var toast = function (msg, ok) {
    var el = document.querySelector('.toast');
    if (!el) { el = document.createElement('div'); document.body.appendChild(el); }
    el.textContent = msg;
    el.className = 'toast show ' + (ok ? 'ok' : 'err');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { el.classList.remove('show'); }, 3200);
  };
  var close = function () { modal.hidden = true; document.body.classList.remove('modal-open'); };
  var open = function (btn) {
    var f = btn.getAttribute('data-field') || 'sort';
    if (idEl) { idEl.value = btn.getAttribute('data-id') || '0'; }
    if (fieldEl) { fieldEl.value = f; }
    if (codeEl) { codeEl.value = btn.getAttribute('data-code') || ''; }
    if (nameEl) { nameEl.value = btn.getAttribute('data-name') || ''; }
    if (sortEl) { sortEl.value = btn.getAttribute('data-sort') || '50'; }
    if (statusEl) { statusEl.value = btn.getAttribute('data-status') || '1'; }
    if (f === 'name') {
      if (titleEl) { titleEl.textContent = '修改显示名称'; }
      if (subEl) { subEl.textContent = '编码：' + (codeEl ? codeEl.value : '') + '　回车或点击保存立即生效'; }
      if (labelEl) { labelEl.textContent = '显示名称'; }
      if (valEl) { valEl.type = 'text'; valEl.value = nameEl ? nameEl.value : ''; valEl.maxLength = 40; }
    } else {
      if (titleEl) { titleEl.textContent = '修改排序'; }
      if (subEl) { subEl.textContent = '编码：' + (codeEl ? codeEl.value : '') + '　数值越大越靠前，保存后立即重新排序'; }
      if (labelEl) { labelEl.textContent = '排序（越大越靠前）'; }
      if (valEl) { valEl.type = 'number'; valEl.value = sortEl ? sortEl.value : '50'; }
    }
    if (submitEl) { submitEl.disabled = false; submitEl.textContent = '保存'; }
    modal.hidden = false;
    document.body.classList.add('modal-open');
    setTimeout(function () { try { if (valEl) { valEl.focus(); valEl.select(); } } catch (e) {} }, 40);
  };
  document.addEventListener('click', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('.js-player-quick') : null;
    if (btn) { open(btn); }
  });
  if (closeBtn) { closeBtn.addEventListener('click', close); }
  if (cancelBtn) { cancelBtn.addEventListener('click', close); }
  modal.addEventListener('click', function (e) { if (e.target === modal) { close(); } });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !modal.hidden) { close(); } });
  if (!form) return;
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var f = fieldEl ? fieldEl.value : 'sort';
    var v = (valEl && valEl.value != null) ? String(valEl.value).trim() : '';
    if (f === 'name' && !v) { toast('显示名称不能为空', false); return; }
    if (f === 'sort' && v === '') { v = '0'; }
    var newName = f === 'name' ? v : (nameEl ? nameEl.value : '');
    var newSort = f === 'sort' ? v : (sortEl ? sortEl.value : '50');
    var oldLabel = submitEl ? submitEl.textContent : '';
    if (submitEl) { submitEl.disabled = true; submitEl.textContent = '保存中…'; }
    var resetBtn = function () { if (submitEl) { submitEl.disabled = false; submitEl.textContent = oldLabel; } };
    var body = new URLSearchParams();
    body.append('_token', pageCsrf);
    body.append('action', 'save');
    body.append('id', idEl ? idEl.value : '0');
    body.append('code', codeEl ? codeEl.value : '');
    body.append('name', newName);
    body.append('sort', newSort);
    body.append('status', statusEl ? statusEl.value : '1');
    var scrollY = window.scrollY;
    fetch(form.getAttribute('action') || ((window.__ADMIN_BASE__ || '/admin/') + 'playsources.php'), {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-CSRF-Token': pageCsrf,
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      },
      body: body.toString()
    }).then(function (res) {
      return res.text().then(function (text) {
        var data;
        try { data = JSON.parse(text); } catch (ex) { throw new Error('服务器返回异常：' + text.slice(0, 80)); }
        if (!res.ok && data && data.msg) { throw new Error(data.msg); }
        return data;
      });
    }).then(function (r) {
      if (!r || !r.ok) {
        toast('✖ ' + ((r && r.msg) || '保存失败'), false);
        resetBtn();
        return;
      }
      fetch(window.location.href, {
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      }).then(function (res2) {
        if (!res2.ok) { throw new Error('列表刷新失败'); }
        return res2.text();
      }).then(function (html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var newBody = doc.querySelector('table.table tbody');
        var curBody = document.querySelector('table.table tbody');
        if (newBody && curBody) { curBody.innerHTML = newBody.innerHTML; }
        var newTotal = doc.querySelector('#player-total');
        var curTotal = document.querySelector('#player-total');
        if (newTotal && curTotal) { curTotal.textContent = newTotal.textContent; }
        if (typeof scrollY === 'number') { try { window.scrollTo(0, scrollY); } catch (e2) {} }
        close();
        toast('✔ ' + (r.msg || '已保存'), true);
      }).catch(function (err) {
        try { if (window.rememberAdminScroll) { window.rememberAdminScroll(); } } catch (e3) {}
        toast('✖ ' + ((err && err.message) || '列表刷新失败，正在重新加载'), false);
        close();
        setTimeout(function () { location.reload(); }, 700);
      });
    }).catch(function (err) {
      toast('✖ ' + err.message, false);
      resetBtn();
    });
  });
})();

/* 视频库筛选：按采集源 / 按播放器 互斥，选中一个另一个自动回到默认项 */
(function () {
  var bar = document.querySelector('.filter-bar');
  if (!bar) return;
  var src = bar.querySelector('select[name="src"]');
  var pf = bar.querySelector('select[name="pf"]');
  if (!src || !pf) return;
  src.addEventListener('change', function () { if (src.value !== '0') { pf.value = ''; } });
  pf.addEventListener('change', function () { if (pf.value !== '') { src.value = '0'; } });
})();
