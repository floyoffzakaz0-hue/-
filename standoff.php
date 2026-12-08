<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);   // ошибки не показываем посетителям (утечка путей/SQL), пишем в лог
ini_set('log_errors', 1);
session_start();

// Возврат в Roblox после входа. Самодостаточный блок: без внешних файлов и функций.
// Вошёл, начав с Roblox (cookie aw_return=roblox) -> обратно в /roblox/. Гость на Standoff -> метку сбрасываем.
if (!empty($_SESSION['user_id']) || !empty($_SESSION['hash'])) {
    if (isset($_COOKIE['aw_return']) && $_COOKIE['aw_return'] === 'roblox') {
        setcookie('aw_return', '', time() - 86400, '/');
        header('Location: /roblox/');
        exit;
    }
} elseif (isset($_COOKIE['aw_return'])) {
    setcookie('aw_return', '', time() - 86400, '/');
}

require_once('system/config.php');
require_once(__DIR__ . '/include/freecase.php');
aw_fc_capture($pdo, 'standoff');
require_once('include/header.php');

$sid = $sid ?? ($_SESSION['hash'] ?? null);
$user = null;
if ($sid) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE hash = ?");
    $stmt->execute([$sid]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
}
$user_balance = $user['balance'] ?? 0;

echo '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">';
global $pdo;

$all_sum_bonuses = $all_sum_bonuses ?? 100;
$sid = $_SESSION['hash'] ?? null;
?>
<style id="aw-index">
/* ==========================================================================
   AURAWIN · STANDOFF — главная
   Минимализм в стиле хедера и нижней панели: тёмные панели, тонкие границы,
   один золотой акцент. Свечение карточек берёт цвет редкости кейса.
   Ценники (.case-price / .promo-price-row) — форма и цвета без изменений.
   ========================================================================== */
:root{
  --aw-bg:#0b0b10;
  --aw-panel:#13131a;
  --aw-card:#16161e;
  --aw-field:#1a1a24;
  --aw-line:rgba(255,255,255,.07);
  --aw-line2:rgba(255,255,255,.14);
  --aw-accent:#e9a23b;
  --aw-accent-soft:rgba(233,162,59,.10);
  --aw-accent-line:rgba(233,162,59,.42);
  --aw-gold:#efb94f;
  --aw-green:#39e69c;
  --aw-text:#f2f3f8;
  --aw-muted:#868a99;
  --aw-ease:cubic-bezier(.22,1,.36,1);
}
html{scroll-behavior:smooth;-webkit-text-size-adjust:100%}
html,body{
  margin:0;padding:0;color:var(--aw-text);
  background:
    radial-gradient(900px 420px at 30% 0,rgba(233,162,59,.055),transparent 70%),
    radial-gradient(700px 400px at 100% 30%,rgba(255,255,255,.02),transparent 70%),
    var(--aw-bg) !important;
  background-repeat:no-repeat !important;
}
body{overflow-x:hidden}
#contentpage{position:relative;background:transparent !important}
::selection{background:rgba(233,162,59,.3);color:#fff}
*{scrollbar-width:thin;scrollbar-color:rgba(255,255,255,.18) transparent}
::-webkit-scrollbar{width:10px;height:10px}
::-webkit-scrollbar-track{background:transparent}
::-webkit-scrollbar-thumb{background:rgba(255,255,255,.14);border:2px solid transparent;border-radius:10px;background-clip:padding-box}
::-webkit-scrollbar-thumb:hover{background:rgba(233,162,59,.55);background-clip:padding-box}
a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible{outline:2px solid var(--aw-accent);outline-offset:3px;border-radius:10px}
img{-webkit-user-drag:none}

/* прелоадер: прячется сразу, как только готов HTML */
.loading-page{position:fixed;inset:0;z-index:99999;background:var(--aw-bg);display:flex;align-items:center;justify-content:center;animation:awLoaderFailsafe .25s ease .8s forwards}
@keyframes awLoaderFailsafe{to{opacity:0;visibility:hidden;pointer-events:none}}

/* ==========================================================================
   HERO
   ========================================================================== */
.hero-section{width:100%;box-sizing:border-box;padding:18px 22px 6px}
.hero-flex{display:flex;gap:14px;max-width:1900px;margin:0 auto;align-items:stretch}

.hero-main,.hero-side{
  position:relative;overflow:hidden;isolation:isolate;
  border-radius:24px;background:#101017;
  border:1px solid var(--aw-line);
  box-shadow:0 24px 48px -26px rgba(0,0,0,.85);
}
.hero-main{flex:1 1 76%;min-width:0;aspect-ratio:4.4/1}
.hero-side{flex:0 0 24%;max-width:24%}

.hero-slide,.hero-side-slide{
  position:absolute;inset:0;opacity:0;visibility:hidden;pointer-events:none;
  transition:opacity .6s ease,visibility .6s ease;
}
.hero-slide{display:flex;align-items:flex-end}
.hero-slide.active,.hero-side-slide.active{opacity:1;visibility:visible;z-index:2;pointer-events:auto}
.hero-slide picture,.hero-side-slide picture{position:absolute;inset:0;display:block}
.hero-slide img,.hero-side-slide img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:0}
.hero-slide-link{position:absolute;inset:0;z-index:7;display:block;cursor:pointer}

.hero-slide-content{
  position:absolute;inset:0;z-index:10;pointer-events:none;box-sizing:border-box;
  display:flex;flex-direction:column;justify-content:flex-end;
  padding:30px 34px;
  background:linear-gradient(0deg,rgba(8,8,12,.66),rgba(8,8,12,0) 60%);
}
.hero-slide-title{max-width:46%;font-size:30px;font-weight:800;line-height:1.12;letter-spacing:-.02em;color:#fff;text-shadow:0 2px 16px rgba(0,0,0,.45)}
.hero-slide-subtitle{max-width:420px;margin-top:8px;font-size:14px;line-height:1.5;color:#d9dae4}

/* кнопка баннера — поверх ссылки, остаётся кликабельной */
.hero-slide-btn{
  position:absolute;left:50%;bottom:22px;transform:translateX(-50%);z-index:12;pointer-events:auto;
  display:inline-flex;align-items:center;justify-content:center;gap:9px;
  min-width:210px;min-height:46px;box-sizing:border-box;padding:11px 24px;
  border-radius:13px;color:#1a1206;text-decoration:none;white-space:nowrap;cursor:pointer;
  font-size:12px;font-weight:900;letter-spacing:.6px;text-transform:uppercase;
  background:linear-gradient(180deg,#f2b34e,#e0932a);
  box-shadow:0 14px 28px -10px rgba(233,162,59,.55);
  transition:transform .25s var(--aw-ease),filter .2s ease,box-shadow .2s ease;
}
.hero-slide-btn:hover{transform:translateX(-50%) translateY(-2px);filter:brightness(1.06);box-shadow:0 18px 32px -10px rgba(233,162,59,.65)}
.hero-slide-btn:active{transform:translateX(-50%) scale(.98)}
.hero-btn-arrow{transition:transform .2s ease}
.hero-slide-btn:hover .hero-btn-arrow{transform:translateX(4px)}

.hero-side-content{position:absolute;left:0;right:0;bottom:0;z-index:5;padding:22px;pointer-events:none;background:linear-gradient(0deg,rgba(8,8,12,.74),transparent)}
.hero-side-title{font-size:16px;font-weight:800;color:#fff}
.hero-side-subtitle{margin-top:4px;font-size:12px;color:#c9cad6}

.hero-arrow{
  position:absolute;top:50%;transform:translateY(-50%);z-index:20;
  width:40px;height:40px;border:1px solid var(--aw-line2);border-radius:50%;cursor:pointer;
  display:flex;align-items:center;justify-content:center;font-size:13px;color:#fff;
  background:rgba(11,11,16,.6);transition:background .2s,color .2s,border-color .2s,opacity .2s;
  -webkit-tap-highlight-color:transparent;
}
.hero-arrow:hover{background:var(--aw-accent);border-color:transparent;color:#1a1206}
.hero-arrow-prev{left:16px}.hero-arrow-next{right:16px}
@media(hover:hover){
  .hero-arrow{opacity:0}
  .hero-main:hover .hero-arrow{opacity:1}
}
.hero-dots{position:absolute;bottom:18px;right:20px;z-index:20;display:flex;gap:6px}
.hero-dot{width:8px;height:8px;border-radius:50%;background:rgba(255,255,255,.4);cursor:pointer;transition:width .25s,background .25s}
.hero-dot.active{width:24px;border-radius:5px;background:var(--aw-accent)}

/* ==========================================================================
   БЫСТРЫЕ ССЫЛКИ (только ПК; на телефоне это уже есть в нижней панели)
   ========================================================================== */
.aw-quick{
  display:grid;grid-template-columns:repeat(4,1fr);gap:12px;
  max-width:1900px;margin:14px auto 0;padding:0 22px;box-sizing:border-box;
}
.aw-quick-item{
  display:flex;align-items:center;gap:14px;padding:14px 16px;border-radius:18px;
  background:var(--aw-panel);border:1px solid var(--aw-line);
  color:inherit;text-decoration:none;
  transition:border-color .2s,background .2s,transform .25s var(--aw-ease);
}
.aw-quick-icon{
  flex:0 0 auto;width:42px;height:42px;border-radius:13px;
  display:flex;align-items:center;justify-content:center;font-size:16px;
  color:var(--aw-accent);background:var(--aw-accent-soft);border:1px solid rgba(233,162,59,.2);
}
.aw-quick-copy{display:flex;flex-direction:column;gap:2px;min-width:0}
.aw-quick-title{font-size:14px;font-weight:800;color:#fff}
.aw-quick-sub{font-size:12px;color:var(--aw-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.aw-quick-arrow{margin-left:auto;font-size:12px;color:#4b4f5e;transition:color .2s,transform .25s var(--aw-ease)}
@media(hover:hover){
  .aw-quick-item:hover{border-color:var(--aw-accent-line);background:#16161e;transform:translateY(-2px)}
  .aw-quick-item:hover .aw-quick-arrow{color:var(--aw-accent);transform:translateX(3px)}
}
@media(max-width:1097px){.aw-quick{display:none}}

/* ==========================================================================
   ЧИПЫ КАТЕГОРИЙ
   ========================================================================== */
.aw-chips{
  display:flex;gap:8px;max-width:1900px;margin:0 auto;padding:16px 22px 0;box-sizing:border-box;
  overflow-x:auto;scrollbar-width:none;-webkit-overflow-scrolling:touch;
}
.aw-chips::-webkit-scrollbar{display:none}
.aw-chip{
  flex:0 0 auto;display:inline-flex;align-items:center;gap:8px;height:40px;padding:0 16px;border-radius:999px;
  background:var(--aw-panel);border:1px solid var(--aw-line);color:#aeb1c0;
  font-family:inherit;font-size:13px;font-weight:700;white-space:nowrap;cursor:pointer;
  transition:background .2s,border-color .2s,color .2s;
  -webkit-tap-highlight-color:transparent;
}
.aw-chip i{font-size:12px;color:var(--aw-muted);transition:color .2s}
.aw-chip:hover{color:#fff;border-color:var(--aw-line2)}
.aw-chip.active{color:#fff;background:var(--aw-accent-soft);border-color:var(--aw-accent-line)}
.aw-chip.active i{color:var(--aw-accent)}
.aw-chip-free i{color:var(--aw-green)}
.aw-chip-promo i{color:var(--aw-gold)}

/* ==========================================================================
   ПАНЕЛЬ ФИЛЬТРОВ
   ========================================================================== */
.switch{position:relative;display:inline-block;width:44px;height:24px;flex:0 0 auto}
.switch input{opacity:0;width:0;height:0}
.slider{position:absolute;inset:0;cursor:pointer;background:#2a2a38;border-radius:24px;transition:background .25s}
.slider:before{content:"";position:absolute;left:3px;bottom:3px;width:18px;height:18px;border-radius:50%;background:#fff;transition:transform .25s var(--aw-ease)}
input:checked + .slider{background:var(--aw-accent)}
input:checked + .slider:before{transform:translateX(20px)}

.sticky-bar{position:-webkit-sticky;position:sticky;top:0;z-index:40;width:100%;box-sizing:border-box;padding:12px 22px 14px}
.main-control-bar{
  display:flex;align-items:center;justify-content:space-between;gap:10px;
  max-width:1856px;width:100%;margin:0 auto;box-sizing:border-box;padding:10px;
  background:rgba(19,19,26,.96);border:1px solid var(--aw-line);border-radius:16px;
  transition:box-shadow .2s;
}
.main-control-bar.is-sticky{box-shadow:0 16px 32px -16px rgba(0,0,0,.9)}
.control-item{
  flex:0 0 auto;display:flex;align-items:center;gap:8px;box-sizing:border-box;
  padding:10px 14px;border-radius:11px;border:1px solid transparent;
  background:var(--aw-field);color:#fff;font-family:inherit;font-size:14px;text-decoration:none;cursor:pointer;
  transition:background .2s,border-color .2s;
}
.control-item:hover{background:#20202c}
.control-item:focus-within{border-color:var(--aw-accent-line)}
.control-item i{color:var(--aw-muted)}
.main-control-bar .control-item:has(.search-input){flex:1 1 240px}
select.control-item,select.main-select{background-color:var(--aw-field) !important;color:#fff !important;border:1px solid transparent !important;border-radius:11px !important}
.search-input{width:100%;background:transparent;border:0;outline:0;color:#fff;font-family:inherit}
.search-input::placeholder{color:#666a7a}

.mobile-only{display:none !important}
body.menu-open #sticky-bar-mobile{display:none !important}
@media(min-width:768px){.pc-only{display:block !important}.mobile-only{display:none !important}}
@media(max-width:767px){
  .pc-only{display:none !important}
  .mobile-only{display:block !important}
  .sticky-bar.mobile-only{padding:8px 12px 12px}
  .mobile-filter-header{display:flex;align-items:center;gap:8px;padding:10px;width:100%;box-sizing:border-box;background:rgba(19,19,26,.96);border:1px solid var(--aw-line);border-radius:16px;transition:box-shadow .2s}
  .mobile-filter-header.is-sticky{box-shadow:0 16px 32px -16px rgba(0,0,0,.9)}
  .mobile-menu{width:100%;box-sizing:border-box;margin-top:6px;padding:12px;background:var(--aw-panel);border:1px solid var(--aw-line);border-radius:16px}
  .icon-btn{width:42px;height:42px;flex-shrink:0;display:flex;align-items:center;justify-content:center;border:0;border-radius:11px;background:var(--aw-field);color:#fff;cursor:pointer}
  .main-select{flex:1 1 auto;min-width:0;height:42px;box-sizing:border-box;padding:0 12px}
}
/* нижняя плавающая панель сайта — оставляем под неё место */
@media(max-width:1097px){#contentpage{padding-bottom:104px}}

/* ==========================================================================
   ГРУППЫ КЕЙСОВ
   ========================================================================== */
.cases-section{
  max-width:1900px;margin:0 auto;box-sizing:border-box;padding:30px 22px 8px;
  content-visibility:auto;contain-intrinsic-size:auto 640px;
  scroll-margin-top:84px;
}
.cases-section-header{display:flex;align-items:center;gap:16px;margin-bottom:22px}
.cases-section-title{
  order:0;display:flex;align-items:center;gap:12px;flex:0 1 auto;min-width:0;
  font-size:24px;font-weight:800;letter-spacing:-.015em;color:#fff;text-wrap:balance;
}
.cases-section-title::before{content:"";flex:0 0 auto;width:4px;height:22px;border-radius:4px;background:var(--aw-accent)}
.cases-count{
  order:1;flex:0 0 auto;min-width:26px;padding:3px 9px;border-radius:999px;text-align:center;
  font-size:11px;font-weight:800;letter-spacing:.3px;color:var(--aw-muted);
  background:rgba(255,255,255,.05);border:1px solid var(--aw-line);
}
.cases-section-header::after{content:"";order:2;flex:1 1 auto;height:1px;background:linear-gradient(90deg,rgba(255,255,255,.12),transparent)}
.btn-collapse{
  order:3;flex:0 0 auto;display:flex;align-items:center;gap:8px;padding:7px 14px;border-radius:10px;
  border:0;background:rgba(255,255,255,.05);color:#b9bccb;font-family:inherit;font-size:11px;font-weight:800;letter-spacing:.5px;cursor:pointer;
  transition:background .2s,color .2s;
}
.btn-collapse:hover{background:rgba(255,255,255,.1);color:#fff}
.btn-collapse i{font-size:10px;transition:transform .25s}
.cases-section.collapsed .btn-collapse i{transform:rotate(180deg)}
.cases-section.collapsed .cases-grid{display:none}

/* вложенные группы: скромнее, акцент нейтральный */
.cases-section-child{padding-top:18px}
.cases-section-child .cases-section-title{font-size:20px}
.cases-section-child .cases-section-title::before{height:18px;background:rgba(255,255,255,.3)}
.case-group-parent-label{display:block;margin-top:3px;font-size:10px;font-weight:800;letter-spacing:.12em;color:var(--aw-muted)}
.cases-section-heading-only{padding-bottom:0}
.cases-section-heading-only .cases-section-header{margin-bottom:0}

/* призовые кейсы */
.free-cases-section .cases-section-title{color:#d8ffee}
.free-cases-section .cases-section-title::before{background:var(--aw-green)}
.free-cases-section .cases-section-title i{color:var(--aw-green)}

/* акции: мягкая золотая подложка */
.promo-section{
  width:calc(100% - 44px);max-width:1856px;margin:24px auto 8px;padding:26px 26px 30px;
  border-radius:26px;border:1px solid rgba(239,185,79,.12);
  background:
    radial-gradient(600px 220px at 0 0,rgba(239,185,79,.12),transparent 70%),
    linear-gradient(160deg,rgba(239,185,79,.06),rgba(239,185,79,.012) 60%,transparent);
}
.promo-section .cases-section-title{color:#ffe7b0}
.promo-section .cases-section-title::before{display:none}
.promo-section .cases-section-title i{color:var(--aw-gold)}
.promo-section .cases-section-header::after{background:linear-gradient(90deg,rgba(239,185,79,.28),transparent)}

/* ==========================================================================
   СЕТКА И КАРТОЧКИ
   ========================================================================== */
.cases-grid{--cols:6;--gap:16px;display:flex;flex-wrap:wrap;justify-content:center;gap:var(--gap)}
.case-card,.promo-card{width:calc((100% - var(--gap) * (var(--cols) - 1)) / var(--cols));max-width:300px}
.promo-card.card-large{width:calc(2 * (100% - var(--gap) * (var(--cols) - 1)) / var(--cols) + var(--gap));max-width:620px}

.case-card,.promo-card{
  --rc:#e9a23b;                       /* цвет свечения; меняется по редкости ниже */
  position:relative;display:flex;flex-direction:column;align-items:center;min-width:0;box-sizing:border-box;
  padding:10px 10px 14px;text-decoration:none;color:inherit;outline:0;
  background:linear-gradient(180deg,rgba(255,255,255,.03),rgba(255,255,255,.008));
  border:1px solid var(--aw-line);border-radius:22px;
  transition:border-color .25s ease,background .25s ease,transform .3s var(--aw-ease),box-shadow .3s ease;
  -webkit-tap-highlight-color:transparent;
}
.case-card[data-rarity="common"],.promo-card[data-rarity="common"]{--rc:#4b69ff}
.case-card[data-rarity="rare"],.promo-card[data-rarity="rare"]{--rc:#29c46a}
.case-card[data-rarity="mythical"],.promo-card[data-rarity="mythical"]{--rc:#ff3fa4}
.case-card[data-rarity="legendary"],.promo-card[data-rarity="legendary"]{--rc:#eb4b4b}
.case-card[data-rarity="exotic"],.promo-card[data-rarity="exotic"]{--rc:#ffd24a}

.case-card-image{position:relative;width:100%;padding-top:88%}
.promo-card.card-large .case-card-image{padding-top:56%}
/* свечение за кейсом цвета редкости: статичный градиент, меняется только прозрачность */
.case-card-image::before{
  content:"";position:absolute;inset:4% 6% 12%;border-radius:50%;pointer-events:none;
  background:radial-gradient(circle,rgba(233,162,59,.24),transparent 68%);
  opacity:.55;transition:opacity .3s ease,transform .4s var(--aw-ease);
}
@supports (background:color-mix(in srgb,red 50%,blue)){
  .case-card-image::before{background:radial-gradient(circle,color-mix(in srgb,var(--rc) 34%,transparent),transparent 68%)}
}
.case-card-image img{
  position:absolute;inset:0;width:100%;height:100%;object-fit:contain;z-index:1;
  transition:transform .35s var(--aw-ease);
}
@media(hover:hover){
  .case-card:hover,.promo-card:hover{
    transform:translateY(-5px);border-color:var(--aw-line2);
    background:linear-gradient(180deg,rgba(255,255,255,.05),rgba(255,255,255,.015));
    box-shadow:0 22px 40px -22px rgba(0,0,0,.9);
  }
  .case-card:hover .case-card-image::before,.promo-card:hover .case-card-image::before{opacity:1;transform:scale(1.08)}
  .case-card:hover .case-card-image img,.promo-card:hover .case-card-image img{transform:scale(1.06)}
  .case-card:hover .case-name,.promo-card:hover .case-name{color:#fff}
  .case-card:hover .case-rarity-bar,.promo-card:hover .case-rarity-bar{opacity:1}
}
.case-card:active,.promo-card:active{transform:scale(.985)}

/* ---------- ЦЕННИК КЕЙСА (форма и цвета — как были) ---------- */
.case-price{
  position:absolute;bottom:14px;left:50%;transform:translateX(-50%);z-index:5;
  display:inline-flex;align-items:center;justify-content:center;gap:5px;
  background-color:#ffb77d;color:#1a1208;
  padding:8px 20px;font-weight:800;font-size:16px;
  clip-path:polygon(0 0,100% 0,100% 70%,85% 100%,0 100%);
  white-space:nowrap;overflow:hidden;
  transition:transform .28s ease,box-shadow .28s ease,filter .2s ease;
}
.case-price svg{width:20px;height:20px}
.case-card:hover .case-price,.case-card:active .case-price{
  transform:translateX(-50%) translateY(-2px) scale(1.04);
  box-shadow:0 6px 16px rgba(245,169,107,.35);filter:brightness(1.03);
}
/* блик проходит один раз при наведении */
.case-price::after{
  content:"";position:absolute;top:-40%;bottom:-40%;left:-35px;width:18px;transform:skewX(-20deg);
  background:linear-gradient(90deg,transparent,rgba(255,255,255,.42),transparent);pointer-events:none;opacity:0;
}
@media(hover:hover){.case-card:hover .case-price::after{animation:awPriceSheen .8s ease-out}}
@keyframes awPriceSheen{0%{left:-35px;opacity:.9}100%{left:calc(100% + 35px);opacity:0}}
.case-price.case-price-free{background-color:#39e69c;color:#08331f}
.aw-native-freecase-card .case-price-free{background:linear-gradient(100deg,#7845d8,#b78cff);color:#fff;font-weight:900}
.aw-fc-card-placeholder{position:absolute;inset:0;display:grid;place-items:center;background:radial-gradient(circle at 50% 35%,#48316b,#171329 70%);color:#d4b5ff;font-size:54px;border-radius:18px}

.case-name{width:100%;margin-top:12px;font-size:15px;font-weight:700;text-align:center;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;color:#eceef6;transition:color .2s}
.case-rarity-bar{display:flex;width:64%;height:4px;margin-top:10px;gap:3px;opacity:.85;transition:opacity .2s}
.case-rarity-bar span{flex:1;border-radius:3px;background:rgba(255,255,255,.09)}
.case-rarity-bar span.active-common{background:#4b69ff}
.case-rarity-bar span.active-rare{background:#009900}
.case-rarity-bar span.active-mythical{background:#ff1493}
.case-rarity-bar span.active-legendary{background:#eb4b4b}
.case-rarity-bar span.active-exotic{background:#ffd700}

/* ---------- АКЦИОННЫЕ КАРТОЧКИ ---------- */
.promo-card{cursor:pointer;border-color:rgba(239,185,79,.12)}
.promo-badge-sale{
  position:absolute;top:6px;left:6px;z-index:6;padding:5px 10px;border-radius:8px 8px 8px 2px;
  background:#e5384f;color:#fff;
  font-size:10px;font-weight:800;letter-spacing:.4px;text-transform:uppercase;
  box-shadow:0 8px 18px -6px rgba(229,56,79,.5);
}
.promo-price-row{
  position:absolute;bottom:14px;left:50%;transform:translateX(-50%);z-index:5;
  display:flex;align-items:center;gap:8px;padding:7px 18px;
  background:#101016;border:1px solid rgba(239,185,79,.18);border-radius:0;
  clip-path:polygon(0 0,100% 0,100% 70%,85% 100%,0 100%);
  white-space:nowrap;transition:transform .28s ease,box-shadow .28s ease;
}
.promo-card:hover .promo-price-row,.promo-card:active .promo-price-row{transform:translateX(-50%) translateY(-2px) scale(1.04);box-shadow:0 6px 16px rgba(239,185,79,.3)}
.promo-price-old{font-size:12px;font-weight:600;text-decoration:line-through;color:#626574}
.promo-price-new{display:flex;align-items:center;gap:4px;font-size:16px;font-weight:800;color:var(--aw-gold)}
.promo-card.card-large .promo-price-new{font-size:19px}
.promo-buy-btn{
  width:100%;margin-top:14px;padding:11px 0;border:0;border-radius:12px;cursor:pointer;
  background:linear-gradient(180deg,#f2b34e,#e0932a);color:#1a1206;font-family:inherit;
  font-size:12px;font-weight:800;letter-spacing:.4px;text-transform:uppercase;
  transition:filter .15s,transform .15s;
}
.promo-buy-btn:hover{filter:brightness(1.07);transform:translateY(-1px)}
.promo-buy-btn:disabled{opacity:.55;cursor:default;transform:none}

/* ==========================================================================
   АДАПТИВ
   ========================================================================== */
@media(max-width:1600px){.cases-grid{--cols:5}}
@media(max-width:1300px){.cases-grid{--cols:4}}
@media(max-width:1000px){
  .cases-grid{--cols:3;--gap:14px}
  .cases-section{padding:26px 20px 6px}
  .cases-section-title{font-size:21px}
  .promo-section{width:calc(100% - 40px);padding:22px 20px 26px}
  .aw-chips{padding:14px 20px 0}
}
@media(max-width:900px){
  .hero-section{padding:12px 12px 4px}
  .hero-flex{flex-direction:column;gap:8px}
  .hero-main{flex:1 1 auto;max-width:none;width:100%;aspect-ratio:16/9;border-radius:22px}
  .hero-side{flex:1 1 auto;max-width:none;width:100%;aspect-ratio:3.3/1;border-radius:22px}
}
@media(max-width:700px){
  .hero-main{aspect-ratio:.98/1}
  .hero-side{aspect-ratio:2.8/1}
  .hero-slide-content{padding:20px 20px 78px}
  .hero-slide-title{max-width:100%;font-size:22px}
  .hero-slide-subtitle{font-size:13px}
  .hero-slide-btn{bottom:16px;min-width:190px;min-height:44px;padding:10px 18px;font-size:11px;border-radius:12px}
  .hero-dots{right:12px;bottom:18px}
  .hero-arrow{width:34px;height:34px}

  .aw-chips{padding:12px 12px 0;gap:6px}
  .aw-chip{height:38px;padding:0 14px;font-size:12.5px}

  .cases-section{padding:22px 12px 4px;scroll-margin-top:72px}
  .cases-section-header{gap:10px;margin-bottom:14px}
  .cases-section-title{font-size:18px;gap:10px}
  .cases-section-title::before{height:18px}
  .cases-section-child .cases-section-title{font-size:16px}
  .btn-collapse{width:34px;height:34px;padding:0;border-radius:50%;justify-content:center}
  .btn-collapse .btn-collapse-text{display:none}
  .btn-collapse i{font-size:12px}

  .cases-grid{--cols:2;--gap:10px}
  .promo-card.card-large{width:calc((100% - var(--gap)) / 2);max-width:none}
  .case-card,.promo-card{max-width:none;padding:7px 7px 11px;border-radius:18px}
  .promo-card.card-large .case-card-image{padding-top:88%}
  .promo-card.card-large .promo-price-new{font-size:14px}
  .promo-section{width:calc(100% - 20px);margin-top:18px;padding:18px 10px 20px;border-radius:22px}

  .case-price,.promo-price-row{font-size:14px;padding:7px 20px;bottom:12px}
  .case-price svg{width:17px;height:17px}
  .promo-price-row{padding:7px 14px;gap:6px}
  .promo-price-old{font-size:11px}
  .promo-price-new{font-size:14px}
  .case-name{font-size:14px;margin-top:10px}
  .case-rarity-bar{margin-top:8px;height:3px}
}
@media(max-width:380px){
  .cases-grid{--gap:8px}
  .case-price,.promo-price-row{font-size:12px;padding:5px 14px}
  .promo-price-old{font-size:10px}
  .promo-price-new{font-size:12px}
  .hero-main{aspect-ratio:.9/1}
  .hero-slide-btn{min-width:150px}
}
@media(hover:none) and (pointer:coarse){.hero-slide-btn:hover{transform:translateX(-50%)}}
@media(prefers-reduced-motion:reduce){
  html{scroll-behavior:auto}
  *,*::before,*::after{animation:none !important;transition:none !important}
}
</style>

<div class="loading-page"><div class="loader"></div></div>
<div id="contentpage">

    <?php
    // ── баннеры главного экрана (карусель) ──────────────────────────
    // Управляются через /admin/hero_banners.php, картинки хранятся в
    // media/hero/ и подгружаются в таблицу hero_banners. Если админ
    // ещё ничего не добавил — используем старую статичную картинку,
    // чтобы сайт не остался без баннера.
    $heroMain = [];
    $heroSide = [];
    try {
        $heroMain = $pdo->query("
            SELECT * FROM hero_banners
            WHERE position = 'main' AND is_active = 1
            ORDER BY sort_order ASC, id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
        $heroSide = $pdo->query("
            SELECT * FROM hero_banners
            WHERE position = 'side' AND is_active = 1
            ORDER BY sort_order ASC, id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        // таблицы ещё нет — не роняем главную страницу, просто покажем fallback
    }
    if (!$heroMain) {
        $heroMain = [[
            'image' => $is_logged ? 'media/banner_auth.jpg' : 'media/main_banner_image.png',
            'title' => null, 'subtitle' => null, 'button_text' => null, 'link' => null,
        ]];
    }
    ?>
    <div class="hero-section">
        <div class="hero-flex">
            <div class="hero-main" id="heroMain">
                <?php foreach ($heroMain as $i => $b): ?>
                <div class="hero-slide<?= $i === 0 ? ' active' : '' ?>" data-index="<?= $i ?>">
                    <?php if (!empty($b['link'])): ?><a class="hero-slide-link" href="<?= htmlspecialchars($b['link']) ?>"></a><?php endif; ?>
<?php
$desktopImage = $b['image'] ?? '';
$mobileImage  = $b['image_mobile'] ?? '';

$desktopOptimized = $desktopImage;
$mobileOptimized  = $mobileImage;

/* Оптимизируем только локальные изображения */
if (
    $desktopImage !== '' &&
    strpos($desktopImage, 'http://') !== 0 &&
    strpos($desktopImage, 'https://') !== 0 &&
    strpos($desktopImage, '//') !== 0
) {
    $desktopOptimized =
        '/image.php?src=' . rawurlencode('/' . ltrim($desktopImage, '/')) . '&w=1200';
}

if (
    $mobileImage !== '' &&
    strpos($mobileImage, 'http://') !== 0 &&
    strpos($mobileImage, 'https://') !== 0 &&
    strpos($mobileImage, '//') !== 0
) {
    $mobileOptimized =
        '/image.php?src=' . rawurlencode('/' . ltrim($mobileImage, '/')) . '&w=600';
}
?>

<picture>

    <?php if ($mobileOptimized !== ''): ?>
        <source
            media="(max-width:900px)"
            srcset="<?= htmlspecialchars($mobileOptimized, ENT_QUOTES, 'UTF-8') ?>">
    <?php endif; ?>

    <img
        src="<?= htmlspecialchars($desktopOptimized, ENT_QUOTES, 'UTF-8') ?>"
        alt="<?= htmlspecialchars($b['title'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
        loading="<?= $i === 0 ? 'eager' : 'lazy' ?>"
        <?= $i === 0 ? 'fetchpriority="high"' : 'fetchpriority="low"' ?>
        <?= $i === 0 ? 'decoding="sync"' : 'decoding="async"' ?>>

</picture>
                    <?php if (!empty($b['title']) || !empty($b['subtitle']) || !empty($b['button_text'])): ?>
                    <div class="hero-slide-content">
                        <?php if (!empty($b['title'])): ?><div class="hero-slide-title"><?= htmlspecialchars($b['title']) ?></div><?php endif; ?>
                        <?php if (!empty($b['subtitle'])): ?><div class="hero-slide-subtitle"><?= htmlspecialchars($b['subtitle']) ?></div><?php endif; ?>
                        <?php if (!empty($b['button_text'])): ?>
                        <?php if (!empty($b['link'])): ?>
                        <a class="hero-slide-btn" href="<?= htmlspecialchars($b['link']) ?>">
                            <span><?= htmlspecialchars($b['button_text']) ?></span>
                            <i class="fa-solid fa-arrow-right hero-btn-arrow"></i>
                        </a>
                        <?php else: ?>
                        <div class="hero-slide-btn">
                            <span><?= htmlspecialchars($b['button_text']) ?></span>
                        </div>
                        <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>

                <?php if (count($heroMain) > 1): ?>
                <button class="hero-arrow hero-arrow-prev" onclick="heroSlide(-1)" aria-label="Назад"><i class="fa-solid fa-chevron-left"></i></button>
                <button class="hero-arrow hero-arrow-next" onclick="heroSlide(1)" aria-label="Вперёд"><i class="fa-solid fa-chevron-right"></i></button>
                <div class="hero-dots">
                    <?php foreach ($heroMain as $i => $b): ?>
                    <span class="hero-dot<?= $i === 0 ? ' active' : '' ?>" onclick="heroGoTo(<?= $i ?>)"></span>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

            <?php if ($heroSide): ?>
            <div class="hero-side" id="heroSide">
                <?php foreach ($heroSide as $i => $b): ?>
                <div class="hero-side-slide<?= $i === 0 ? ' active' : '' ?>" data-index="<?= $i ?>">
                    <?php if (!empty($b['link'])): ?><a class="hero-slide-link side-link" href="<?= htmlspecialchars($b['link']) ?>"></a><?php endif; ?>
                    <picture>
                        <?php if (!empty($b['image_mobile'])): ?>
                        <source media="(max-width:900px)" srcset="<?= htmlspecialchars($b['image_mobile']) ?>">
                        <?php endif; ?>
                        <img src="<?= htmlspecialchars($b['image']) ?>" alt="<?= htmlspecialchars($b['title'] ?? '') ?>" loading="lazy">
                    </picture>
                    <?php if (!empty($b['title']) || !empty($b['subtitle'])): ?>
                    <div class="hero-side-content">
                        <?php if (!empty($b['title'])): ?><div class="hero-side-title"><?= htmlspecialchars($b['title']) ?></div><?php endif; ?>
                        <?php if (!empty($b['subtitle'])): ?><div class="hero-side-subtitle"><?= htmlspecialchars($b['subtitle']) ?></div><?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Быстрые ссылки (на телефоне скрыты — там нижняя панель) -->
    <div class="aw-quick">
        <a href="/bonus.php" class="aw-quick-item">
            <span class="aw-quick-icon"><i class="fa-solid fa-gift"></i></span>
            <span class="aw-quick-copy"><span class="aw-quick-title">Бонусы</span><span class="aw-quick-sub">Забирай награды</span></span>
            <i class="fa-solid fa-chevron-right aw-quick-arrow"></i>
        </a>
        <a href="/daily-pass" class="aw-quick-item">
            <span class="aw-quick-icon"><i class="fa-solid fa-calendar-check"></i></span>
            <span class="aw-quick-copy"><span class="aw-quick-title">Daily Pass</span><span class="aw-quick-sub">Награда каждый день</span></span>
            <i class="fa-solid fa-chevron-right aw-quick-arrow"></i>
        </a>
        <a href="/upgrade" class="aw-quick-item">
            <span class="aw-quick-icon"><i class="fa-solid fa-arrow-trend-up"></i></span>
            <span class="aw-quick-copy"><span class="aw-quick-title">Апгрейд</span><span class="aw-quick-sub">Улучши свой предмет</span></span>
            <i class="fa-solid fa-chevron-right aw-quick-arrow"></i>
        </a>
        <?php if (!empty($is_logged)): ?>
        <a href="/deposit.php" class="aw-quick-item">
            <span class="aw-quick-icon"><i class="fa-solid fa-wallet"></i></span>
            <span class="aw-quick-copy"><span class="aw-quick-title">Пополнить</span><span class="aw-quick-sub">Выбрать способ оплаты</span></span>
            <i class="fa-solid fa-chevron-right aw-quick-arrow"></i>
        </a>
        <?php else: ?>
        <a href="#" class="aw-quick-item" data-bs-toggle="modal" data-bs-target="#modalLogin">
            <span class="aw-quick-icon"><i class="fa-solid fa-right-to-bracket"></i></span>
            <span class="aw-quick-copy"><span class="aw-quick-title">Войти</span><span class="aw-quick-sub">Google или Telegram</span></span>
            <i class="fa-solid fa-chevron-right aw-quick-arrow"></i>
        </a>
        <?php endif; ?>
    </div>

    <?php
    // Группы и кейсы грузим двумя запросами (раньше — отдельный запрос на каждую группу).
    $allGroups = $pdo->query("SELECT g.*, p.name AS parent_name,
        CASE WHEN g.parent_id > 0 THEN COALESCE(p.sort_order,g.sort_order) ELSE g.sort_order END AS display_parent_order
        FROM case_groups g LEFT JOIN case_groups p ON p.id = g.parent_id
        ORDER BY display_parent_order ASC, CASE WHEN g.parent_id > 0 THEN 1 ELSE 0 END ASC, g.sort_order ASC, g.id ASC")->fetchAll(PDO::FETCH_ASSOC);

    $casesByGroup = [];
    $caseRows = $pdo->query("SELECT * FROM cases WHERE is_visible = 'visible' ORDER BY price ASC")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($caseRows as $cr) { $casesByGroup[(int)$cr['group_id']][] = $cr; }
    unset($caseRows);

    // Список категорий для фильтра — в прежнем порядке (sort_order, id)
    $catOptions = $allGroups;
    usort($catOptions, function ($a, $b) {
        return [(int)$a['sort_order'], (int)$a['id']] <=> [(int)$b['sort_order'], (int)$b['id']];
    });

    // Родительские группы, у которых есть подгруппы, показываем заголовком, даже если своих кейсов нет
    $parentIds = [];
    foreach ($allGroups as $g) { if (!empty($g['parent_id'])) $parentIds[(int)$g['parent_id']] = true; }
    ?>

<?php
    // Данные для блока «Призовые кейсы» и чипов нужны выше самих секций — готовим здесь.
    $userId = (int)($_SESSION['user_id'] ?? 0);
    $freeCases = [];
    if (!empty($is_logged) && $userId) {
        $stmtFreeCases = $pdo->prepare("SELECT c.* FROM free_case_spins fcs JOIN cases c ON c.id=fcs.case_id WHERE fcs.user_id=? AND fcs.status='available' AND c.is_visible='visible' GROUP BY c.id ORDER BY fcs.id ASC");
        $stmtFreeCases->execute([$userId]);
        $freeCases = $stmtFreeCases->fetchAll(PDO::FETCH_ASSOC);
    }
    $awFcCfg = $pdo->query("SELECT * FROM aw_standoff_freecase_settings WHERE id=1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $awFcState = null;
    $awFcShow = !empty($awFcCfg['enabled']);
    if ($awFcShow && !empty($is_logged) && $userId) {
        $awFcState = aw_fc_get_state($pdo, 'standoff', $userId, true);
        if (($awFcState['status'] ?? '') === 'completed') $awFcShow = false;
    }

    // Акции: активные кейсы и скины со скидкой
    $promoCases = [];
    $promoSkins = [];
    try {
        $promoCases = $pdo->query("
            SELECT p.old_price, p.promo_price, p.card_size, c.*
            FROM promotions p
            JOIN cases c ON c.id = p.item_id
            WHERE p.item_type = 'case' AND p.is_active = 1 AND c.is_visible = 'visible'
            ORDER BY p.sort_order ASC, p.created_at DESC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $promoSkins = $pdo->query("
            SELECT p.old_price, p.promo_price, p.card_size, i.*
            FROM promotions p
            JOIN items i ON i.id = p.item_id
            WHERE p.item_type = 'skin' AND p.is_active = 1
            ORDER BY p.sort_order ASC, p.created_at DESC
        ")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        // таблица promotions ещё не создана — просто пропускаем блок
    }

    $hasFreeSection  = (!empty($freeCases) || $awFcShow);
    $hasPromoSection = (!empty($promoCases) || !empty($promoSkins));
?>
    <!-- Быстрая навигация по категориям -->
    <div class="aw-chips" id="awChips" role="tablist" aria-label="Категории кейсов">
        <button type="button" class="aw-chip active" data-target="all" onclick="awChip(this)"><i class="fa-solid fa-border-all"></i> Все</button>
        <?php if ($hasFreeSection): ?><button type="button" class="aw-chip aw-chip-free" data-target="free" onclick="awChip(this)"><i class="fa-solid fa-gift"></i> Призовые</button><?php endif; ?>
        <?php if ($hasPromoSection): ?><button type="button" class="aw-chip aw-chip-promo" data-target="promo" onclick="awChip(this)"><i class="fa-solid fa-fire"></i> Акции</button><?php endif; ?>
        <?php foreach ($allGroups as $cg):
            if (empty($casesByGroup[(int)$cg['id']])) continue; ?>
        <button type="button" class="aw-chip" data-target="<?= (int)$cg['id'] ?>" onclick="awChip(this)"><?= htmlspecialchars($cg['name']) ?></button>
        <?php endforeach; ?>
    </div>

    <div id="sticky-bar" class="sticky-bar pc-only">
        <div class="main-control-bar">
            <a href="/" class="control-item"><i class="fa-solid fa-house"></i></a>
            <select class="control-item" id="filter-category" onchange="applyFilters()">
                <option value="0">Все категории</option>
                <?php foreach ($catOptions as $co) echo '<option value="' . (int)$co['id'] . '">' . htmlspecialchars($co['name']) . '</option>'; ?>
            </select>
            <div class="control-item">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input class="search-input" id="search-text" placeholder="Название..." onkeyup="applyFilters()">
            </div>
            <div class="control-item">
                <input type="number" id="price-min" placeholder="От" style="width:50px;background:transparent;border:none;color:#fff;outline:none" onchange="applyFilters()">
                <span style="color:#555">—</span>
                <input type="number" id="price-max" placeholder="До" style="width:50px;background:transparent;border:none;color:#fff;outline:none" onchange="applyFilters()">
            </div>
            <div class="control-item" style="gap:10px">
                <label class="switch">
                    <input type="checkbox" id="filter-balance" onchange="applyFilters()">
                    <span class="slider"></span>
                </label>
                <span style="color:#8b8b9a;font-size:13px">Хватает баланс</span>
            </div>
            <button class="control-item" onclick="resetFilters()">
                <i class="fa-solid fa-eraser"></i> Сброс
            </button>
        </div>
    </div>
    <div id="sticky-bar-mobile" class="sticky-bar mobile-only">
        <div class="mobile-filter-header">
            <a href="/" class="icon-btn"><i class="fa-solid fa-house"></i></a>
            <select class="main-select" id="filter-category-mobile" onchange="applyFilters()">
                <option value="0">Все категории</option>
                <?php foreach ($catOptions as $co) echo '<option value="' . (int)$co['id'] . '">' . htmlspecialchars($co['name']) . '</option>'; ?>
            </select>
            <button class="icon-btn" onclick="toggleMobileMenu()">
                <i class="fa-solid fa-sliders"></i>
            </button>
        </div>
        <div id="mobile-menu" class="mobile-menu" style="display:none">
            <input class="search-input" id="search-text-mobile" placeholder="Название..." onkeyup="applyFilters()"
                style="background:#1e1e28;border:1px solid rgba(255,255,255,.08);padding:10px;border-radius:10px;width:100%;color:#fff;margin-bottom:10px">
            <div style="display:flex;align-items:center;gap:10px;color:#8b8b9a;font-size:14px">
                <label class="switch">
                    <input type="checkbox" id="filter-balance-mobile" onchange="applyFilters()">
                    <span class="slider"></span>
                </label>
                Хватает баланс
            </div>
        </div>
    </div>

    <?php
function safe_img($src, $alt, $width = 400) {
    if (empty($src)) {
        return '';
    }

    $src = trim((string)$src);
    $alt = (string)$alt;

    $width = (int)$width;

    if ($width < 100) {
        $width = 100;
    }

    if ($width > 1200) {
        $width = 1200;
    }

    /*
     * Только локальные изображения сайта
     * отправляем через оптимизатор.
     */
    if (
        substr($src, 0, 1) === '/' &&
        substr($src, 0, 2) !== '//'
    ) {
        $imageSrc = '/image.php?src='
            . rawurlencode($src)
            . '&w='
            . $width;
    } else {
        $imageSrc = $src;
    }

    return '<img'
        . ' src="' . htmlspecialchars($imageSrc, ENT_QUOTES, 'UTF-8') . '"'
        . ' alt="' . htmlspecialchars($alt, ENT_QUOTES, 'UTF-8') . '"'
        . ' loading="lazy"'
        . ' decoding="async"'
        . '>';
}

    function rarity_bar($rarity) {
        $rarity  = strtolower(trim((string)$rarity));
        $known   = ['common', 'rare', 'mythical', 'legendary', 'exotic'];
        $html    = '<div class="case-rarity-bar">';
        for ($i = 0; $i < 4; $i++) {
            $pos = array_search($rarity, $known);
            $cls = ($pos !== false && $i === $pos) ? 'active-' . $rarity : '';
            $html .= '<span class="' . $cls . '"></span>';
        }
        $html .= '</div>';
        return $html;
    }

    // Цвет свечения карточки берётся из редкости (только известные значения)
    function rarity_attr($rarity) {
        $rarity = strtolower(trim((string)$rarity));
        return in_array($rarity, ['common', 'rare', 'mythical', 'legendary', 'exotic'], true)
            ? ' data-rarity="' . $rarity . '"' : '';
    }
    ?>
    <?php if ($hasFreeSection): ?>
    <section class="cases-section free-cases-section" id="section-free">
        <div class="cases-section-header">
            <div class="cases-section-title"><i class="fa-solid fa-gift"></i> Призовые кейсы</div>
            <button class="btn-collapse" onclick="toggleSection('section-free', this)"><span class="btn-collapse-text">СВЕРНУТЬ</span><i class="fa-solid fa-chevron-up"></i></button>
        </div>
        <div class="cases-grid">
            <?php if ($awFcShow): ?>
            <a href="/free-case.php" class="case-card aw-native-freecase-card" data-rarity="legendary" data-price="0" data-name="<?= htmlspecialchars(mb_strtolower($awFcCfg['title'] ?: 'бесплатный кейс')) ?>" data-group="free">
                <div class="case-card-image">
                    <?php if (!empty($awFcCfg['image'])): ?><?= safe_img($awFcCfg['image'], $awFcCfg['title'] ?: 'Бесплатный кейс') ?><?php else: ?><div class="aw-fc-card-placeholder"><i class="fa-solid fa-gift"></i></div><?php endif; ?>
                    <div class="case-price case-price-free">БЕСПЛАТНО</div>
                </div>
                <?= rarity_bar('legendary') ?>
                <div class="case-name"><?= htmlspecialchars($awFcCfg['title'] ?: 'Бесплатный кейс') ?></div>
            </a>
            <?php endif; ?>
            <?php foreach ($freeCases as $c): ?>
            <a href="/case/<?= (int)$c['id'] ?>" class="case-card"<?= rarity_attr($c['rarity'] ?? '') ?> data-price="0" data-name="<?= htmlspecialchars(mb_strtolower($c['name'])) ?>" data-group="free">
                <div class="case-card-image"><?= safe_img($c['image'] ?? '', $c['name']) ?><div class="case-price case-price-free">ПРИЗОВОЙ</div></div>
                <?= rarity_bar($c['rarity'] ?? '') ?>
                <div class="case-name"><?= htmlspecialchars($c['name']) ?></div>
            </a>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <?php
    // Блок акций выводится ниже, сразу после первой группы кейсов (см. $groupIndex в цикле групп).
    function render_promo_section($promoCases, $promoSkins, $safe_img_fn, $rarity_bar_fn) {
        if (empty($promoCases) && empty($promoSkins)) return;
        ?>
    <section class="cases-section promo-section" id="section-promo">
        <div class="cases-section-header">
            <div class="cases-section-title">
                <i class="fa-solid fa-fire"></i>
                Акции
            </div>
            <button class="btn-collapse" onclick="toggleSection('section-promo', this)">
                <span class="btn-collapse-text">СВЕРНУТЬ</span>
                <i class="fa-solid fa-chevron-up"></i>
            </button>
        </div>
        <div class="cases-grid promo-grid">
            <?php foreach ($promoCases as $c): ?>
            <a href="/case/<?= (int)$c['id'] ?>" class="promo-card <?= $c['card_size'] === 'large' ? 'card-large' : '' ?>"<?= rarity_attr($c['rarity'] ?? '') ?>
               data-price="<?= (float)$c['promo_price'] ?>"
               data-name="<?= htmlspecialchars(mb_strtolower($c['name'])) ?>"
               data-group="promo">
                <div class="case-card-image">
                    <div class="promo-badge-sale">Акция</div>
                    <?= safe_img($c['image'] ?? '', $c['name']) ?>
                    <div class="promo-price-row">
                        <span class="promo-price-old"><?= (int)$c['old_price'] ?></span>
                        <span class="promo-price-new"><?= (int)$c['promo_price'] ?> <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-credits"><path stroke="none" d="M0 0h24v24H0z" fill="none" /><path d="M3 14a6 2 0 1 0 12 0a6 2 0 1 0 -12 0" /><path d="M3 14v5c0 1.105 2.686 2 6 2s6 -.895 6 -2v-5" /><path d="M9 5a6 2 0 1 0 12 0a6 2 0 1 0 -12 0" /><path d="M9 5v3" /><path d="M18.365 11.656c1.59 -.36 2.635 -.966 2.635 -1.656v-5" /></svg></span>
                    </div>
                </div>
                <?= rarity_bar($c['rarity'] ?? '') ?>
                <div class="case-name"><?= htmlspecialchars($c['name']) ?></div>
            </a>
            <?php endforeach; ?>

            <?php foreach ($promoSkins as $it): ?>
            <div class="promo-card <?= $it['card_size'] === 'large' ? 'card-large' : '' ?>"<?= rarity_attr($it['rarity'] ?? '') ?>
                 data-price="<?= (float)$it['promo_price'] ?>"
                 data-name="<?= htmlspecialchars(mb_strtolower($it['name'])) ?>"
                 data-group="promo">
                <div class="case-card-image">
                    <div class="promo-badge-sale">Акция</div>
                    <?= safe_img($it['image'] ?? '', $it['name']) ?>
                    <div class="promo-price-row">
                        <span class="promo-price-old"><?= (int)$it['old_price'] ?></span>
                        <span class="promo-price-new"><?= (int)$it['promo_price'] ?> <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-credits"><path stroke="none" d="M0 0h24v24H0z" fill="none" /><path d="M3 14a6 2 0 1 0 12 0a6 2 0 1 0 -12 0" /><path d="M3 14v5c0 1.105 2.686 2 6 2s6 -.895 6 -2v-5" /><path d="M9 5a6 2 0 1 0 12 0a6 2 0 1 0 -12 0" /><path d="M9 5v3" /><path d="M18.365 11.656c1.59 -.36 2.635 -.966 2.635 -1.656v-5" /></svg></span>
                    </div>
                </div>
                <?= rarity_bar($it['rarity'] ?? '') ?>
                <div class="case-name"><?= htmlspecialchars($it['name']) ?></div>
                <button type="button" class="promo-buy-btn" onclick="buyPromoSkin(<?= (int)$it['id'] ?>, this)">Купить</button>
            </div>
            <?php endforeach; ?>
        </div>
    </section>
        <?php
    }
    ?>


    <?php
    $groupIndex = 0;
    foreach ($allGroups as $group):
        $group_id   = (int)$group['id'];
        $groupCases = $casesByGroup[$group_id] ?? [];
        $hasCases   = !empty($groupCases);
        if (!$hasCases && empty($parentIds[$group_id])) continue;   // пустые группы без подгрупп не показываем
        $groupIndex++;
    ?>
    <section class="cases-section<?= !empty($group['parent_id']) ? ' cases-section-child' : '' ?><?= $hasCases ? '' : ' cases-section-heading-only' ?>" id="section-<?= $group_id ?>">
        <div class="cases-section-header">
            <div class="cases-section-title"><?= htmlspecialchars($group['name']) ?><?php if (!empty($group['parent_name'])): ?><small class="case-group-parent-label"></small><?php endif; ?></div>
            <?php if ($hasCases): ?>
            <span class="cases-count"><?= count($groupCases) ?></span>
            <button class="btn-collapse" onclick="toggleSection('section-<?= $group_id ?>', this)">
                <span class="btn-collapse-text">СВЕРНУТЬ</span>
                <i class="fa-solid fa-chevron-up"></i>
            </button>
            <?php endif; ?>
        </div>
        <?php if ($hasCases): ?>
        <div class="cases-grid">
            <?php foreach ($groupCases as $c): ?>
            <a href="/case/<?= (int)$c['id'] ?>" class="case-card"<?= rarity_attr($c['rarity'] ?? '') ?>
               data-price="<?= (float)($c['price'] ?? 0) ?>"
               data-name="<?= htmlspecialchars(mb_strtolower($c['name'])) ?>"
               data-group="<?= $group_id ?>">
                <div class="case-card-image">
                    <?= safe_img($c['image'] ?? '', $c['name']) ?>
                    <div class="case-price"><?= (int)($c['price'] ?? 0) ?> <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-credits"><path stroke="none" d="M0 0h24v24H0z" fill="none" /><path d="M3 14a6 2 0 1 0 12 0a6 2 0 1 0 -12 0" /><path d="M3 14v5c0 1.105 2.686 2 6 2s6 -.895 6 -2v-5" /><path d="M9 5a6 2 0 1 0 12 0a6 2 0 1 0 -12 0" /><path d="M9 5v3" /><path d="M18.365 11.656c1.59 -.36 2.635 -.966 2.635 -1.656v-5" /></svg></div>
                </div>
                <?= rarity_bar($c['rarity'] ?? '') ?>
                <div class="case-name"><?= htmlspecialchars($c['name']) ?></div>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>
    <?php if ($groupIndex === 1) { render_promo_section($promoCases, $promoSkins, 'safe_img', 'rarity_bar'); } ?>
    <?php endforeach; ?>

    <?php if (!empty($is_logged) && $awFcShow): ?>
    <script>(function(){var card=document.querySelector('.aw-native-freecase-card');if(!card)return;setInterval(function(){if(document.hidden)return;fetch('/api/freecase.php?action=state',{credentials:'same-origin',headers:{'Accept':'application/json'}}).then(function(r){return r.json();}).then(function(d){if(d.status==='ok'&&d.state&&(!d.state.enabled||d.state.status==='completed')){card.remove();var section=document.getElementById('section-free');if(section&&!section.querySelector('.case-card'))section.remove();}}).catch(function(){});},10000);})();</script>
    <?php endif; ?>
    <?php require('include/footer.php'); ?>
</div>


<script>
(function(){
    function hideLoader(){
        var l=document.querySelector('.loading-page');
        if(l){l.style.transition='opacity .2s';l.style.opacity='0';l.style.pointerEvents='none';
              setTimeout(function(){l.style.display='none';},220);}
    }
    if(document.readyState==='loading') document.addEventListener('DOMContentLoaded',hideLoader); else hideLoader();
    setTimeout(hideLoader,1500);
})();

/* ── карусель главного баннера ── */
var heroSlides = document.querySelectorAll('#heroMain .hero-slide');
var heroDots   = document.querySelectorAll('#heroMain .hero-dot');
var heroMainEl = document.getElementById('heroMain');
var heroIndex  = 0;
var heroTimer  = null;
var heroTouchRestartTimer = null;

/* Баннер держится 10 секунд */
var HERO_INTERVAL = 10000;

function heroShow(i) {
    if (!heroSlides.length) return;

    heroIndex = (i + heroSlides.length) % heroSlides.length;

    heroSlides.forEach(function(slide, idx) {
        slide.classList.toggle('active', idx === heroIndex);
    });

    heroDots.forEach(function(dot, idx) {
        dot.classList.toggle('active', idx === heroIndex);
    });
}

function heroStopTimer() {
    if (heroTimer) {
        clearInterval(heroTimer);
        heroTimer = null;
    }
}

function heroStartTimer() {
    heroStopTimer();

    if (heroSlides.length > 1) {
        heroTimer = setInterval(function() {
            heroShow(heroIndex + 1);
        }, HERO_INTERVAL);
    }
}

function resetHeroTimer() {
    heroStartTimer();
}

function heroSlide(dir) {
    heroShow(heroIndex + dir);
    resetHeroTimer();
}

function heroGoTo(i) {
    heroShow(i);
    resetHeroTimer();
}

/* На ПК не переключаем, пока курсор находится на баннере */
if (heroMainEl) {
    heroMainEl.addEventListener('mouseenter', function() {
        heroStopTimer();
    });

    heroMainEl.addEventListener('mouseleave', function() {
        heroStartTimer();
    });

    /* На телефоне во время взаимодействия тоже останавливаем */
    heroMainEl.addEventListener('touchstart', function() {
        heroStopTimer();

        if (heroTouchRestartTimer) {
            clearTimeout(heroTouchRestartTimer);
        }
    }, { passive: true });

    heroMainEl.addEventListener('touchend', function() {
        if (heroTouchRestartTimer) {
            clearTimeout(heroTouchRestartTimer);
        }

        heroTouchRestartTimer = setTimeout(function() {
            heroStartTimer();
        }, 2500);
    }, { passive: true });
}

heroShow(0);
heroStartTimer();

/* ── карусель бокового баннера — 12 секунд ── */
var heroSideEl = document.getElementById('heroSide');
var sideSlides = document.querySelectorAll('#heroSide .hero-side-slide');
var sideIndex  = 0;
var sideTimer  = null;
var SIDE_INTERVAL = 12000;

function sideShow(i) {
    if (!sideSlides.length) return;

    sideIndex = (i + sideSlides.length) % sideSlides.length;

    sideSlides.forEach(function(slide, idx) {
        slide.classList.toggle('active', idx === sideIndex);
    });
}

function sideStopTimer() {
    if (sideTimer) {
        clearInterval(sideTimer);
        sideTimer = null;
    }
}

function sideStartTimer() {
    sideStopTimer();

    if (sideSlides.length > 1) {
        sideTimer = setInterval(function() {
            sideShow(sideIndex + 1);
        }, SIDE_INTERVAL);
    }
}

if (heroSideEl) {
    heroSideEl.addEventListener('mouseenter', sideStopTimer);
    heroSideEl.addEventListener('mouseleave', sideStartTimer);

    heroSideEl.addEventListener('touchstart', sideStopTimer, { passive: true });
    heroSideEl.addEventListener('touchend', function() {
        setTimeout(sideStartTimer, 2500);
    }, { passive: true });
}

sideShow(0);
sideStartTimer();

/* Не крутим карусель в фоне */
document.addEventListener('visibilitychange', function() {
    if (document.hidden) {
        heroStopTimer();
        sideStopTimer();
    } else {
        heroStartTimer();
        sideStartTimer();
    }
});

function toggleSection(id, btn) {
    var section    = document.getElementById(id);
    var collapsed  = section.classList.toggle('collapsed');
    btn.innerHTML  =
        '<span class="btn-collapse-text">' + (collapsed ? 'РАЗВЕРНУТЬ' : 'СВЕРНУТЬ') + '</span> ' +
        '<i class="fa-solid ' + (collapsed ? 'fa-chevron-down' : 'fa-chevron-up') + '"></i>';
}
(function(){
    var bar=document.querySelector('#sticky-bar .main-control-bar');
    var barM=document.querySelector('#sticky-bar-mobile .mobile-filter-header');
    var hero=document.querySelector('.hero-section');
    if(!hero||(!bar&&!barM)) return;
    var h=hero.offsetHeight, ticking=false;
    window.addEventListener('resize',function(){h=hero.offsetHeight;},{passive:true});
    window.addEventListener('scroll',function(){
        if(ticking) return; ticking=true;
        requestAnimationFrame(function(){
            var on=window.scrollY>h;
            if(bar) bar.classList.toggle('is-sticky',on);
            if(barM) barM.classList.toggle('is-sticky',on);
            ticking=false;
        });
    },{passive:true});
})();
function toggleMobileMenu() {
    var m = document.getElementById('mobile-menu');
    m.style.display = (m.style.display === 'none') ? 'block' : 'none';
}
var USER_BALANCE = <?= (float)($user['balance'] ?? 0) ?>;

function applyFilters() {
    var isMobile   = window.innerWidth < 768;
    var catEl      = document.getElementById(isMobile ? 'filter-category-mobile' : 'filter-category');
    var searchEl   = document.getElementById(isMobile ? 'search-text-mobile'     : 'search-text');
    var balanceEl  = document.getElementById(isMobile ? 'filter-balance-mobile'  : 'filter-balance');
    var priceMinEl = document.getElementById('price-min');
    var priceMaxEl = document.getElementById('price-max');

    var selCat    = catEl     ? parseInt(catEl.value)          : 0;
    var search    = searchEl  ? searchEl.value.toLowerCase()   : '';
    var onlyFit   = balanceEl ? balanceEl.checked              : false;
    var priceMin  = priceMinEl && priceMinEl.value ? parseFloat(priceMinEl.value) : 0;
    var priceMax  = priceMaxEl && priceMaxEl.value ? parseFloat(priceMaxEl.value) : Infinity;

    document.querySelectorAll('.cases-section').forEach(function(section){
        var rawId      = section.id.replace('section-', '');
        var isFree     = (rawId === 'free');
        var isPromo    = (rawId === 'promo');
        var groupId    = (isFree || isPromo) ? null : parseInt(rawId);
        var catMatch   = (isFree || isPromo) ? true : (selCat === 0 || groupId === selCat);
        var anyVisible = false;

        section.querySelectorAll('.case-card').forEach(function(card){
            var price  = parseFloat(card.dataset.price) || 0;
            var name   = card.dataset.name || '';
            var show   =
                catMatch &&
                name.includes(search) &&
                price >= priceMin &&
                price <= priceMax &&
                (!onlyFit || price <= USER_BALANCE);

            card.style.display = show ? 'flex' : 'none';
            if (show) anyVisible = true;
        });

        section.style.display = anyVisible ? 'block' : 'none';
    });

    awSyncChips(selCat);
}

function resetFilters() {
    ['filter-category','filter-category-mobile'].forEach(function(id){
        var el = document.getElementById(id); if (el) el.value = 0;
    });
    ['search-text','search-text-mobile'].forEach(function(id){
        var el = document.getElementById(id); if (el) el.value = '';
    });
    ['filter-balance','filter-balance-mobile'].forEach(function(id){
        var el = document.getElementById(id); if (el) el.checked = false;
    });
    var mn = document.getElementById('price-min'); if (mn) mn.value = '';
    var mx = document.getElementById('price-max'); if (mx) mx.value = '';
    applyFilters();
}

/* ── Чипы категорий: быстрый выбор группы и переход к ней ── */
function awSyncChips(selCat) {
    var chips = document.querySelectorAll('#awChips .aw-chip');
    chips.forEach(function(chip){
        var t = chip.dataset.target;
        var on = (t === 'all' && selCat === 0) || (t === String(selCat) && selCat !== 0);
        chip.classList.toggle('active', on);
    });
}

function awChip(chip) {
    var t = chip.dataset.target;
    function setCat(v) {
        ['filter-category','filter-category-mobile'].forEach(function(id){
            var el = document.getElementById(id); if (el) el.value = v;
        });
        applyFilters();
    }
    function goTo(el) {
        if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    if (t === 'all') {
        setCat(0);
        goTo(document.querySelector('.cases-section'));
    } else if (t === 'free' || t === 'promo') {
        setCat(0);
        goTo(document.getElementById('section-' + t));
    } else {
        setCat(parseInt(t, 10) || 0);
        goTo(document.getElementById('section-' + t));
    }
    /* активный чип остаётся в видимой части ленты */
    if (chip.scrollIntoView) chip.scrollIntoView({ inline: 'center', block: 'nearest', behavior: 'smooth' });
}

/* ── Покупка скина по акции — реально списывает баланс через
   /api/promo_buy.php, который сам заново проверяет активную акцию
   и цену на сервере (клиентской цене не доверяем). ── */
function buyPromoSkin(itemId, btn) {
    if (btn.disabled) return;
    var originalText = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Покупка...';

    fetch('/api/promo_buy.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({ item_id: itemId })
    })
    .then(function(r){ return r.json().then(function(data){ return {ok: r.ok, data: data}; }); })
    .then(function(res){
        if (!res.ok || res.data.error) {
            throw new Error(res.data.error || 'Не удалось купить предмет');
        }
        showPromoToast(false, 'Куплено!', res.data.item.name + ' добавлен в инвентарь');
        btn.textContent = 'Куплено ✓';
        setTimeout(function(){
            btn.disabled = false;
            btn.textContent = originalText;
        }, 900);
    })
    .catch(function(e){
        showPromoToast(true, 'Не удалось купить', e.message);
        btn.disabled = false;
        btn.textContent = originalText;
    });
}

var promoToastTimer = null;
function showPromoToast(isError, title, sub) {
    var toast = document.getElementById('promoToast');
    if (!toast) {
        toast = document.createElement('div');
        toast.id = 'promoToast';
        toast.style.cssText = 'position:fixed;top:20px;right:20px;z-index:2147483000;display:flex;align-items:center;gap:12px;' +
            'background:#16161d;border:1px solid rgba(233,162,59,.4);border-radius:14px;' +
            'padding:14px 18px 14px 14px;box-shadow:0 20px 40px -14px rgba(0,0,0,.55);' +
            'transform:translateX(120%);opacity:0;transition:transform .38s cubic-bezier(.22,1,.36,1),opacity .38s;max-width:340px;';
        toast.innerHTML =
            '<div id="promoToastIcon" style="width:36px;height:36px;min-width:36px;border-radius:50%;background:rgba(233,162,59,.14);' +
            'border:1px solid rgba(233,162,59,.35);display:flex;align-items:center;justify-content:center;color:#e9a23b;"></div>' +
            '<div><div id="promoToastTitle" style="font-size:13.5px;font-weight:800;color:#fff;"></div>' +
            '<div id="promoToastSub" style="font-size:12px;color:#9a9aaa;margin-top:2px;"></div></div>';
        document.body.appendChild(toast);
    }
    document.getElementById('promoToastTitle').textContent = title;
    document.getElementById('promoToastSub').textContent = sub || '';
    document.getElementById('promoToastIcon').innerHTML = isError
        ? '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>'
        : '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
    toast.style.borderColor = isError ? 'rgba(235,75,75,.4)' : 'rgba(233,162,59,.4)';
    toast.style.transform = 'translateX(0)';
    toast.style.opacity = '1';
    clearTimeout(promoToastTimer);
    promoToastTimer = setTimeout(function(){
        toast.style.transform = 'translateX(120%)';
        toast.style.opacity = '0';
    }, 4000);
}
</script>
