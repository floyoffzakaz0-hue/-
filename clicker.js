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
  var emote = document.getElementById('ckEmote');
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
  var emoteTimer = null;
  var requestQueue = Promise.resolve();
  var lastRequestAt = 0;
  var emotions = ['😄', '😎', '🤖', '✨', '💛', '🚀'];

  if (!scene || !wrap) return;

  function fmt(value) {
    var n = Number(value || 0);
    return n.toLocaleString('ru-RU', {minimumFractionDigits: 2, maximumFractionDigits: 2});
  }
  function setState(data) {
    if (!data) return;
    if (balance && typeof data.balance !== 'undefined') balance.textContent = fmt(data.balance);
    if (total && typeof data.total_clicks !== 'undefined') total.textContent = Number(data.total_clicks).toLocaleString('ru-RU');
    if (today && typeof data.daily_clicks !== 'undefined') {
      today.textContent = Number(data.daily_clicks).toLocaleString('ru-RU');
      var pct = Math.min(100, Math.round(Number(data.daily_clicks) / 30 * 100));
      if (progressBar) progressBar.style.width = pct + '%';
      if (progressText) progressText.textContent = pct + '%';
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
  function spawnCoin(x, y) {
    if (!fx) return;
    var el = document.createElement('div');
    el.className = 'ck-float-reward';
    el.textContent = '+0.01 G';
    el.style.left = x + 'px';
    el.style.top = y + 'px';
    fx.appendChild(el);
    window.setTimeout(function () { if (el.parentNode) el.parentNode.removeChild(el); }, 1000);
  }
  function burst(x, y) {
    if (!fx) return;
    for (var i = 0; i < 9; i++) {
      var p = document.createElement('i');
      p.className = 'ck-particle';
      var angle = (Math.PI * 2 * i / 9) + Math.random() * .35;
      var distance = 30 + Math.random() * 58;
      p.style.setProperty('--dx', Math.cos(angle) * distance + 'px');
      p.style.setProperty('--dy', Math.sin(angle) * distance + 'px');
      p.style.left = x + 'px';
      p.style.top = y + 'px';
      fx.appendChild(p);
      window.setTimeout(function (node) {
        return function () { if (node.parentNode) node.parentNode.removeChild(node); };
      }(p), 650);
    }
  }
  function showEmotion() {
    if (!emote) return;
    emote.textContent = emotions[Math.floor(Math.random() * emotions.length)];
    emote.classList.remove('is-visible');
    void emote.offsetWidth;
    emote.classList.add('is-visible');
    if (emoteTimer) window.clearTimeout(emoteTimer);
    emoteTimer = window.setTimeout(function () { emote.classList.remove('is-visible'); }, 950);
  }
  function showCombo() {
    if (!combo) return;
    comboCount = Math.min(9, comboCount + 1);
    var label = combo.querySelector('b');
    if (label) label.textContent = 'x' + comboCount;
    combo.classList.add('is-hot');
    if (comboTimer) window.clearTimeout(comboTimer);
    comboTimer = window.setTimeout(function () {
      comboCount = 1;
      if (label) label.textContent = 'x1';
      combo.classList.remove('is-hot');
    }, 1200);
  }
  function animateTap(event) {
    var rect = scene.getBoundingClientRect();
    var x = event && typeof event.clientX === 'number' ? event.clientX - rect.left : rect.width / 2;
    var y = event && typeof event.clientY === 'number' ? event.clientY - rect.top : rect.height * .45;
    x = Math.max(18, Math.min(rect.width - 18, x));
    y = Math.max(22, Math.min(rect.height - 25, y));
    spawnCoin(x, y - 14);
    burst(x, y);
    showEmotion();
    wrap.classList.remove('is-dashing');
    if (flash) flash.classList.remove('is-active');
    void wrap.offsetWidth;
    wrap.classList.add('is-dashing');
    if (flash) flash.classList.add('is-active');
    scene.classList.add('is-hit');
    window.setTimeout(function () {
      wrap.classList.remove('is-dashing');
      if (flash) flash.classList.remove('is-active');
      scene.classList.remove('is-hit');
    }, 560);
    if (hint) hint.classList.add('is-hidden');
  }
  function showError(message) {
    var toast = document.getElementById('ckToast');
    if (!toast) {
      toast = document.createElement('div');
      toast.id = 'ckToast';
      toast.className = 'ck-toast';
      toast.setAttribute('role', 'status');
      root.appendChild(toast);
    }
    toast.textContent = message;
    toast.classList.add('is-visible');
    window.setTimeout(function () { toast.classList.remove('is-visible'); }, 2600);
  }
  function enqueueClick() {
    requestQueue = requestQueue.then(function () {
      var wait = Math.max(0, 230 - (Date.now() - lastRequestAt));
      return new Promise(function (resolve) { window.setTimeout(resolve, wait); });
    }).then(function () {
      lastRequestAt = Date.now();
      return request('click');
    }).then(setState).catch(function (error) {
      showError(error.message || 'Не удалось начислить награду');
    });
  }
  function tap(event) {
    var now = Date.now();
    if (now - lastTap < 85) return;
    lastTap = now;
    animateTap(event);
    showCombo();
    sessionCount++;
    if (sessionClicks) sessionClicks.textContent = String(sessionCount);
    enqueueClick();
  }

  scene.addEventListener('click', function (event) {
    if (event.target.closest && event.target.closest('#ckRobotWrap')) tap(event);
  });
  wrap.addEventListener('keydown', function (event) {
    if (event.key === 'Enter' || event.key === ' ') {
      event.preventDefault();
      tap(null);
    }
  });
  if (robot) {
    robot.addEventListener('error', function () {
      showError('Не удалось загрузить robot.png. Проверь, что изображение лежит рядом с index.php.');
    });
  }

  request('state').then(setState).catch(function (error) {
    showError(error.message || 'Не удалось загрузить баланс');
  });
})();
