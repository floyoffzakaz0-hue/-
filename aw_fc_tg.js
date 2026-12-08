/*!
 * AURAWIN Standoff — бесплатный кейс внутри Telegram Mini App.
 * Файл: public_html/aw_fc_tg.js  (подключён в include/header.php)
 *
 * 1) В Telegram в блоке условий вместо «ссылка + КОПИРОВАТЬ» — кнопка «ПРИГЛАСИТЬ ДРУЗЕЙ».
 *    Она открывает нативное окно Telegram «Отправить сообщение» (карточка скина + текст + кнопка).
 * 2) Если Mini App открыт по ссылке друга (startapp=fc_...), один раз переводит на этот же кейс
 *    с ?ref=КОД, чтобы реферал засчитался.
 * На сайте (вне Telegram) скрипт ничего не делает.
 */
(function () {
  'use strict';

  var API = window.AW_FC_SHARE_URL || '/api/freecase_share.php';
  var tg = window.Telegram && window.Telegram.WebApp;
  var IS_TG = !!(tg && tg.initData);

  // Заглушки, чтобы страница кейса не падала, если где-то остались вызовы.
  window.AwFcTg = {
    isTg: function () { return IS_TG; },
    openPrize: function () {},
    decorateConditions: function () { if (IS_TG) patch(); }
  };
  if (!IS_TG) return;

  /* ---------- 0. Реф-код для входа через Google ----------
   * Google открывается во внешнем браузере, куки из Telegram там нет.
   * Поэтому запоминаем код приглашения и дописываем его в ссылку auth_google.php?fc_ref=КОД */
  var REF_KEY = 'aw_fc_ref_code';
  function getRef() {
    try {
      var r = JSON.parse(localStorage.getItem(REF_KEY) || 'null');
      if (r && r.c && Date.now() - r.t < 30 * 24 * 3600 * 1000) return r.c;
    } catch (e) {}
    return '';
  }
  function setRef(code) {
    try { localStorage.setItem(REF_KEY, JSON.stringify({ c: code, t: Date.now() })); } catch (e) {}
  }
  function withRef(url) {
    var code = getRef();
    if (!code || typeof url !== 'string' || url.indexOf('auth_google.php') === -1 || /[?&]fc_ref=/.test(url)) return url;
    return url + (url.indexOf('?') === -1 ? '?' : '&') + 'fc_ref=' + encodeURIComponent(code);
  }
  // Свой ?ref= в адресе (переход по ссылке друга) — тоже запоминаем.
  (function () {
    var m = /[?&]ref=([A-Za-z0-9]{4,32})/.exec(location.search);
    if (m) setRef(m[1].toUpperCase());
  })();
  // Telegram.WebApp.openLink / window.open / обычные ссылки на auth_google.php
  try {
    var origOpenLink = tg.openLink && tg.openLink.bind(tg);
    if (origOpenLink) tg.openLink = function (url, opts) { return origOpenLink(withRef(url), opts); };
  } catch (e) {}
  try {
    var origWinOpen = window.open;
    window.open = function (url) { var a = Array.prototype.slice.call(arguments); a[0] = withRef(url); return origWinOpen.apply(window, a); };
  } catch (e) {}
  document.addEventListener('click', function (e) {
    var a = e.target && e.target.closest ? e.target.closest('a[href*="auth_google.php"]') : null;
    if (a) a.href = withRef(a.href);
  }, true);

  /* ---------- 1. Переход по реф-ссылке друга ---------- */
  var sp = '';
  try { sp = String((tg.initDataUnsafe && tg.initDataUnsafe.start_param) || ''); } catch (e) {}
  if (sp.indexOf('fc_') === 0) {
    try {
      var b = sp.slice(3).replace(/-/g, '+').replace(/_/g, '/');
      while (b.length % 4) b += '=';
      var path = atob(b);
      var rm = /[?&]ref=([A-Za-z0-9]{4,32})/.exec(path);
      if (rm) setRef(rm[1].toUpperCase());
      if (sessionStorage.getItem('aw_fc_sp') !== sp) {
        sessionStorage.setItem('aw_fc_sp', sp);
        if (/^\/(?!\/)[A-Za-z0-9_\-\/.]*(\?[A-Za-z0-9_\-=&%.]*)?$/.test(path) &&
            (location.pathname + location.search) !== path) {
          location.replace(path);
          return;
        }
      }
    } catch (e) {}
  }

  /* ---------- 2. Кнопка «ПРИГЛАСИТЬ ДРУЗЕЙ» ---------- */
  var ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/></svg>';

  function addCss() {
    if (document.getElementById('awFcTgCss')) return;
    var css = document.createElement('style');
    css.id = 'awFcTgCss';
    css.textContent =
      '.fc-ref.fc-tg-share{display:block!important;width:100%}' +
      '.fc-tg-share .fc-tg-btn{display:flex;align-items:center;justify-content:center;gap:10px;width:100%;min-width:0;height:54px;font-size:14px}' +
      '.fc-tg-share .fc-tg-btn svg{width:20px;height:20px}' +
      '.fc-tg-share .fc-tg-btn:disabled{opacity:.6;cursor:default}';
    (document.head || document.documentElement).appendChild(css);
  }

  function fallbackShare(d) {
    if (!d || !d.link) return false;
    tg.openTelegramLink('https://t.me/share/url?url=' + encodeURIComponent(d.link) + '&text=' + encodeURIComponent(d.text || ''));
    return true;
  }

  function share(btn) {
    if (btn.disabled) return;
    btn.disabled = true;
    try { tg.HapticFeedback && tg.HapticFeedback.impactOccurred('light'); } catch (e) {}
    fetch(API, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ initData: tg.initData, page: location.pathname })
    })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d || !d.ok) throw new Error((d && d.error) || 'Не удалось подготовить сообщение');
        var native = d.id && typeof tg.shareMessage === 'function' && tg.isVersionAtLeast && tg.isVersionAtLeast('8.0');
        if (native) tg.shareMessage(d.id);
        else if (!fallbackShare(d)) throw new Error('Не удалось открыть окно отправки');
      })
      .catch(function (e) {
        try { tg.showAlert(e.message || 'Ошибка'); } catch (_) { alert(e.message || 'Ошибка'); }
      })
      .then(function () { btn.disabled = false; });
  }

  function patch() {
    var refs = document.querySelectorAll('.aw-fc-native-conditions:not(.is-done) .fc-ref:not(.fc-tg-share), .aw-fc-conditions:not(.is-done) .fc-ref:not(.fc-tg-share)');
    if (!refs.length) return;
    addCss();
    for (var i = 0; i < refs.length; i++) {
      refs[i].classList.add('fc-tg-share');
      refs[i].innerHTML = '<button type="button" class="fc-copy fc-tg-btn">' + ICON + '<span>ПРИГЛАСИТЬ ДРУЗЕЙ</span></button>';
      refs[i].querySelector('button').addEventListener('click', function () { share(this); });
    }
  }

  // Страница перерисовывает блок условий (после открытия кейса и по таймеру) — подхватываем каждый раз.
  function start() {
    new MutationObserver(patch).observe(document.body, { childList: true, subtree: true });
    patch();
  }
  if (document.body) start(); else document.addEventListener('DOMContentLoaded', start);
})();
