(function () {
  'use strict';
  var root = document.getElementById('awClicker');
  if (!root) return;

  var api = root.getAttribute('data-api');
  var csrf = root.getAttribute('data-csrf');
  var scene = document.getElementById('ckScene');
  var robot = document.getElementById('ckRobot');
  var wrap = document.getElementById('ckRobotWrap');
  var fx = document.getElementById('ckFxLayer');
  var flash = document.getElementById('ckHitFlash');
  var hint = document.getElementById('ckHint');
  var balance = document.getElementById('ckBalance');
  var total = document.getElementById('ckTotal');
  var today = document.getElementById('ckToday');
  var sessionClicks = document.getElementById('ckSessionClicks');
  var progressBar = document.getElementById('ckProgressBar');
  var progressText = document.getElementById('ckProgressText');
  var combo = document.getElementById('ckCombo');
  var sessionCount = 0;
  var lastTap = 0;
  var comboCount = 1;
  var comboTimer = null;
  var busy = false;

  function fmt(value) {
    var n = Number(value || 0);
    return n.toLocaleString('ru-RU', {minimumFractionDigits: 2, maximumFractionDigits: 2});
  }
  function setState(data) {
    if (typeof data.balance !== 'undefined') balance.textContent = fmt(data.balance);
    if (typeof data.total_clicks !== 'undefined') total.textContent = Number(data.total_clicks).toLocaleString('ru-RU');
    if (typeof data.daily_clicks !== 'undefined') {
      today.textContent = Number(data.daily_clicks).toLocaleString('ru-RU');
      var pct = Math.min(100, Math.round(Number(data.daily_clicks) / 30 * 100));
      progressBar.style.width = pct + '%';
      progressText.textContent = pct + '%';
    }
  }
  function request(action) {
    return fetch(api, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
      body: JSON.stringify({action: action, csrf: csrf})
    }).then(function (response) {
      return response.json().then(function (data) {
        if (!response.ok || !data.ok) throw new Error(data.error || 'Ошибка запроса');
        return data;
      });
    });
  }
  function spawnCoin(x, y, text) {
    var el = document.createElement('div');
    el.className = 'ck-float-reward';
    el.textContent = text || '+0.01 G';
    el.style.left = x + 'px';
    el.style.top = y + 'px';
    fx.appendChild(el);
    window.setTimeout(function () { if (el.parentNode) el.parentNode.removeChild(el); }, 1000);
  }
  function burst(x, y) {
    for (var i = 0; i < 7; i++) {
      var p = document.createElement('i');
      p.className = 'ck-particle';
      var angle = (Math.PI * 2 * i / 7) + Math.random() * .35;
      var distance = 34 + Math.random() * 54;
      p.style.setProperty('--dx', Math.cos(angle) * distance + 'px');
      p.style.setProperty('--dy', Math.sin(angle) * distance + 'px');
      p.style.left = x + 'px';
      p.style.top = y + 'px';
      fx.appendChild(p);
      (function (node) {
        window.setTimeout(function () { if (node.parentNode) node.parentNode.removeChild(node); }, 650);
      })(p);
    }
  }
  function showCombo() {
    comboCount = Math.min(9, comboCount + 1);
    combo.querySelector('b').textContent = 'x' + comboCount;
    combo.classList.add('is-hot');
    if (comboTimer) window.clearTimeout(comboTimer);
    comboTimer = window.setTimeout(function () {
      comboCount = 1;
      combo.querySelector('b').textContent = 'x1';
      combo.classList.remove('is-hot');
    }, 1200);
  }
  function animateTap(event) {
    var rect = scene.getBoundingClientRect();
    var x = event && typeof event.clientX === 'number' ? event.clientX - rect.left : rect.width / 2;
    var y = event && typeof event.clientY === 'number' ? event.clientY - rect.top : rect.height * .46;
    spawnCoin(x, y - 16, '+0.01 G');
    burst(x, y);
    wrap.classList.remove('is-dashing');
    flash.classList.remove('is-active');
    void wrap.offsetWidth;
    wrap.classList.add('is-dashing');
    flash.classList.add('is-active');
    scene.classList.add('is-hit');
    window.setTimeout(function () {
      wrap.classList.remove('is-dashing');
      flash.classList.remove('is-active');
      scene.classList.remove('is-hit');
    }, 520);
    if (hint) hint.classList.add('is-hidden');
  }
  function showError(message) {
    var toast = document.getElementById('ckToast');
    if (!toast) {
      toast = document.createElement('div');
      toast.id = 'ckToast';
      toast.className = 'ck-toast';
      root.appendChild(toast);
    }
    toast.textContent = message;
    toast.classList.add('is-visible');
    window.setTimeout(function () { toast.classList.remove('is-visible'); }, 2200);
  }
  function tap(event) {
    var now = Date.now();
    if (busy || now - lastTap < 225) return;
    lastTap = now;
    busy = true;
    animateTap(event);
    showCombo();
    sessionCount++;
    sessionClicks.textContent = String(sessionCount);
    request('click').then(function (data) {
      setState(data);
    }).catch(function (error) {
      showError(error.message || 'Не удалось начислить награду');
    }).finally(function () {
      busy = false;
    });
  }

  scene.addEventListener('click', function (event) {
    if (event.target.closest && event.target.closest('.ck-click-hint')) {
      tap(event);
      return;
    }
    if (event.target === robot || event.target === wrap || (event.target.closest && event.target.closest('#ckRobotWrap'))) {
      tap(event);
    }
  });
  scene.addEventListener('touchstart', function (event) {
    if (event.target.closest && event.target.closest('#ckRobotWrap')) {
      // На мобильных сохраняем нативное касание, а клик обработает браузер.
      wrap.classList.add('is-touched');
      window.setTimeout(function () { wrap.classList.remove('is-touched'); }, 160);
    }
  }, {passive: true});
  robot.addEventListener('error', function () {
    robot.classList.add('ck-image-error');
  });

  request('state').then(setState).catch(function (error) {
    showError(error.message || 'Не удалось загрузить баланс');
  });
})();
