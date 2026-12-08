<?php
session_start();

// Public, presentation-only endpoint. Payment handlers remain unchanged.
if (isset($_GET['deposit_country_api'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    $manual = strtoupper((string)($_COOKIE['aw_payment_country'] ?? ''));
    if (in_array($manual, ['RU', 'UA'], true)) {
        echo json_encode(['country' => $manual, 'source' => 'manual']);
        exit;
    }
    // Use REMOTE_ADDR only: forwarded IP headers require trusted proxy setup.
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $cached = $_SESSION['aw_country_geo'] ?? null;
    if (is_array($cached) && ($cached['ip'] ?? '') === $ip && ($cached['expires'] ?? 0) > time()) {
        echo json_encode(['country' => $cached['country'], 'source' => 'ip']);
        exit;
    }
    
    $country = null;
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) && function_exists('curl_init')) {
        $ch = curl_init('https://ipwho.is/' . rawurlencode($ip));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 3, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $geo = is_string($body) ? json_decode($body, true) : null;
        if ($status === 200 && is_array($geo) && ($geo['success'] ?? false) === true) {
            $code = strtoupper((string)($geo['country_code'] ?? ''));
            if (in_array($code, ['RU', 'UA'], true)) $country = $code;
        }
    }
    $_SESSION['aw_country_geo'] = ['ip' => $ip, 'country' => $country, 'expires' => time() + ($country ? 21600 : 300)];
    echo json_encode(['country' => $country, 'source' => $country ? 'ip' : 'unknown']);
    exit;
}

require_once(__DIR__ . '/system/config.php');
$starsCfg = [];
try {
    $qStars = $pdo->query("SELECT name, value FROM settings WHERE name IN ('telegram_stars_enabled','telegram_stars_gold_per_star','telegram_stars_min_gold')");
    foreach ($qStars->fetchAll(PDO::FETCH_ASSOC) as $rStars) $starsCfg[$rStars['name']] = $rStars['value'];
} catch (Throwable $e) { error_log('[Standoff Stars settings] '.$e->getMessage()); }
$starsEnabled = (string)($starsCfg['telegram_stars_enabled'] ?? '0') === '1';
$starsGoldPerStar = max(0.0001, (float)($starsCfg['telegram_stars_gold_per_star'] ?? '0.76'));
$starsMinGold = max(1, (int)($starsCfg['telegram_stars_min_gold'] ?? '200'));
// Минимум для карты UA меняется в админке (Настройки → Карта Украины)
$uaMinGold = 200;
try {
    $uaMinRaw = $pdo->query("SELECT value FROM settings WHERE name = 'ua_card_min_gold' LIMIT 1")->fetchColumn();
    if ($uaMinRaw !== false && (int)$uaMinRaw > 0) $uaMinGold = (int)$uaMinRaw;
} catch (Throwable $e) { error_log('[UA card settings] ' . $e->getMessage()); }
require_once(__DIR__ . '/include/header.php');
?>

<style>
/* ═══════════════════════════════════════════════════════════
   DEPOSIT PAGE — минимализм в стиле сайта
   Тёмные панели, тонкие границы, единый золотой акцент
   (как кнопка «+» в хедере и нижняя панель).
═══════════════════════════════════════════════════════════ */
:root{
  --dp-bg:#0c0c11;
  --dp-panel:#13131a;
  --dp-field:#0f0f15;
  --dp-card:#17171f;
  --dp-card2:#1d1d26;
  --dp-line:rgba(255,255,255,.07);
  --dp-line2:rgba(255,255,255,.13);
  --dp-text:#ececf2;
  --dp-muted:#868a99;
  --dp-accent:#e9a23b;
  --dp-accent-soft:rgba(233,162,59,.10);
  --dp-accent-line:rgba(233,162,59,.45);
  --dp-ok:#4ade80;
  --dp-err:#f06a7d;
  --dp-ease:cubic-bezier(.22,1,.36,1);
}
html,body{background:radial-gradient(900px 420px at 40% 0,rgba(233,162,59,.045),transparent 70%),var(--dp-bg)!important;background-repeat:no-repeat!important;background-attachment:fixed!important}
.dep-page{background:transparent!important}

.dep-page{max-width:1180px;margin:0 auto;padding:26px 24px 64px;color:var(--dp-text)}

/* ───────── Заголовок + шаги ───────── */
.dep-top{display:flex;align-items:center;justify-content:space-between;gap:18px;flex-wrap:wrap;margin-bottom:20px}
.dep-heading{display:flex;align-items:center;gap:14px}
.dep-heading-icon{
  width:48px;height:48px;border-radius:15px;flex-shrink:0;
  display:flex;align-items:center;justify-content:center;
  background:var(--dp-accent-soft);border:1px solid rgba(233,162,59,.22);
}
.dep-heading-icon svg{width:22px;height:22px;color:var(--dp-accent)}
.dep-heading-title{font-size:24px;font-weight:800;color:#fff;line-height:1.15;letter-spacing:-.3px}
.dep-heading-sub{font-size:13px;color:var(--dp-muted);margin-top:4px}

.dep-steps{display:flex;align-items:center;gap:6px;margin:0;padding:0;list-style:none}
.dep-steps li{
  display:flex;align-items:center;gap:8px;padding:6px 12px 6px 6px;border-radius:999px;
  background:var(--dp-panel);border:1px solid var(--dp-line);
  font-size:12px;font-weight:700;color:var(--dp-muted);
  transition:color .2s,border-color .2s,background .2s;
}
.dep-steps i{
  width:22px;height:22px;border-radius:50%;flex-shrink:0;
  display:flex;align-items:center;justify-content:center;
  font-style:normal;font-size:11px;font-weight:800;
  background:var(--dp-card2);color:var(--dp-muted);transition:background .2s,color .2s;
}
.dep-steps li.active{color:#fff;border-color:var(--dp-accent-line)}
.dep-steps li.active i{background:var(--dp-accent);color:#1a1206}
.dep-steps li.done{color:#c9ccd6}
.dep-steps li.done i{background:rgba(74,222,128,.16);color:var(--dp-ok);font-size:0}
.dep-steps li.done i::after{
  content:"";width:9px;height:5px;margin-top:-2px;
  border-left:2px solid currentColor;border-bottom:2px solid currentColor;transform:rotate(-45deg);
}

/* ───────── Раскладка ───────── */
.dep-layout{display:grid;grid-template-columns:minmax(0,1fr) 410px;gap:16px;align-items:start}
.dep-left,.dep-right{display:flex;flex-direction:column;gap:12px;min-width:0}
#depositLayout[hidden]{display:none!important}
#depositLayout.method-chosen{grid-template-columns:minmax(0,600px);justify-content:center}
.country-loading #methodsGrid,.country-loading #depositPaymentForm{visibility:hidden}
#paymentMethodPicker[hidden]{display:none!important}
#paymentMethodPicker,#depositPaymentForm{scroll-margin-top:90px}

/* ───────── Панели ───────── */
.dep-panel{
  background:var(--dp-panel);
  border:1px solid var(--dp-line);
  border-radius:18px;
  padding:18px;
}
.dep-panel-title{
  display:flex;align-items:center;gap:8px;margin:0 0 14px;
  font-size:11px;font-weight:800;letter-spacing:1.1px;color:var(--dp-muted);text-transform:uppercase;
}

/* ───────── Страна ───────── */
.dep-country-panel{margin-bottom:12px;padding:0;overflow:visible}
.country-dropdown{position:relative}
.country-summary{
  list-style:none;display:flex;align-items:center;gap:14px;
  padding:16px 18px;border-radius:18px;cursor:pointer;user-select:none;
  transition:background .15s;
}
.country-summary::-webkit-details-marker{display:none}
.country-summary:hover{background:rgba(255,255,255,.02)}
.country-summary:focus-visible,.country-choice:focus-visible,.dep-method-card:focus-visible,
.dep-filter-btn:focus-visible,.preset-btn:focus-visible,.dep-submit:focus-visible,.promo-btn:focus-visible{
  outline:2px solid var(--dp-accent);outline-offset:3px;
}
.country-current-flag{
  display:flex;align-items:center;justify-content:center;
  width:40px;height:29px;border-radius:7px;overflow:hidden;flex-shrink:0;color:var(--dp-muted);
  box-shadow:0 0 0 1px rgba(255,255,255,.08);
}
.country-current-flag svg{display:block;width:100%;height:100%}
.country-current-copy{display:flex;flex-direction:column;gap:4px;min-width:0}
.country-eyebrow{font-size:10.5px;font-weight:800;letter-spacing:1px;color:var(--dp-muted)}
#countryCurrentName{font-size:16px;font-weight:700;color:#fff;line-height:1.25}
.country-change-label{margin-left:auto;font-size:12px;font-weight:600;color:var(--dp-muted)}
.country-chevron{width:18px;height:18px;flex-shrink:0;color:var(--dp-muted);transition:transform .25s var(--dp-ease),color .2s}
.country-dropdown[open] .country-chevron{transform:rotate(180deg);color:var(--dp-accent)}

.country-choices{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;padding:2px 14px 14px;animation:depFade .2s var(--dp-ease)}
.country-choice{
  display:flex;align-items:center;gap:12px;min-height:64px;padding:12px 14px;
  border:1px solid var(--dp-line);border-radius:14px;background:var(--dp-card);
  color:#fff;font:inherit;text-align:left;cursor:pointer;
  transition:border-color .15s,background .15s;-webkit-tap-highlight-color:transparent;
}
.country-choice[aria-pressed="true"]{border-color:var(--dp-accent-line);background:var(--dp-accent-soft)}
.country-flag{display:block;width:36px;height:26px;border-radius:6px;overflow:hidden;flex-shrink:0}
.country-flag svg{display:block;width:100%;height:100%}
.country-copy{display:flex;flex-direction:column;gap:4px;min-width:0}
.country-title{font-size:14px;font-weight:700;line-height:1.1;color:#fff}
.country-detail{font-size:11px;color:var(--dp-muted)}
.country-tick{
  display:flex;align-items:center;justify-content:center;
  width:20px;height:20px;margin-left:auto;border-radius:50%;flex-shrink:0;
  border:1px solid var(--dp-line2);color:transparent;transition:.15s;
}
.country-tick svg{width:13px;height:13px}
.country-choice[aria-pressed="true"] .country-tick{background:var(--dp-accent);border-color:var(--dp-accent);color:#1a1206}
#paymentCountryHint{padding:0 18px 14px;font-size:12px;line-height:1.5;color:#6f7484}
#paymentCountry{display:none}
@media(hover:hover){.country-choice:hover{border-color:var(--dp-line2)}}

/* ───────── Фильтры ───────── */
.dep-filters-panel{padding:8px}
.dep-filters{display:flex;gap:4px;flex-wrap:wrap}
.dep-filter-btn{
  display:flex;align-items:center;justify-content:center;gap:7px;
  min-height:40px;padding:0 16px;border-radius:12px;
  border:1px solid transparent;background:transparent;
  color:var(--dp-muted);font:inherit;font-size:12.5px;font-weight:700;letter-spacing:.3px;
  white-space:nowrap;cursor:pointer;transition:background .15s,color .15s,border-color .15s;
}
.dep-filter-btn svg{width:15px;height:15px;flex-shrink:0}
.dep-filter-btn:hover{color:#fff;background:rgba(255,255,255,.04)}
.dep-filter-btn.active{color:#fff;background:var(--dp-card);border-color:var(--dp-line2)}
.dep-filter-btn.active svg{color:var(--dp-accent)}

/* ───────── Методы ───────── */
.dep-methods-panel{padding:12px}
.dep-methods-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px}
.dep-method-card{
  position:relative;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:10px;
  min-height:112px;padding:18px 10px 14px;
  background:var(--dp-card);border:1px solid var(--dp-line);border-radius:15px;
  cursor:pointer;-webkit-tap-highlight-color:transparent;
  transition:border-color .2s,background .2s,transform .25s var(--dp-ease);
}
.dep-method-card.hidden-by-filter,.dep-method-card.hidden-by-country{display:none!important}
.dep-method-card.selected{border-color:var(--dp-accent-line);background:var(--dp-accent-soft)}
.dep-method-card:active{transform:scale(.98)}
.method-badge{
  position:absolute;top:9px;right:9px;
  font-size:9.5px;font-weight:800;letter-spacing:.4px;color:var(--dp-muted);
  background:rgba(255,255,255,.06);border-radius:6px;padding:2px 6px;
}
.dep-method-card.selected .method-badge{color:var(--dp-accent);background:rgba(233,162,59,.14)}
.method-check{
  position:absolute;top:9px;left:9px;width:18px;height:18px;border-radius:50%;
  background:var(--dp-accent);display:none;align-items:center;justify-content:center;
}
.method-check svg{width:10px;height:10px;color:#1a1206}
.dep-method-card.selected .method-check{display:flex}
.coin-icon{
  width:46px;height:46px;border-radius:14px;flex-shrink:0;overflow:hidden;
  display:flex;align-items:center;justify-content:center;font-size:22px;background:var(--dp-card2);
}
.coin-icon img{width:46px;height:46px;border-radius:14px;object-fit:cover}
.method-label{font-size:12px;font-weight:700;color:#c3c5d0;text-align:center}
.dep-method-card.selected .method-label{color:#fff}
@media(hover:hover){
  .dep-method-card:hover{border-color:var(--dp-line2);transform:translateY(-2px)}
  .dep-method-card.selected:hover{border-color:var(--dp-accent)}
}

/* ───────── Промокод ───────── */
.promo-active-banner{
  display:none;position:relative;align-items:center;justify-content:space-between;gap:14px;
  margin-bottom:12px;padding:14px 16px;border-radius:14px;
  background:linear-gradient(135deg,rgba(233,162,59,.13),rgba(233,162,59,.04));
  border:1px solid rgba(233,162,59,.28);
}
.promo-active-banner.show{display:flex;animation:depFade .25s var(--dp-ease)}
.promo-active-info{display:flex;flex-direction:column;gap:4px;min-width:0}
.promo-active-name{font-size:15px;font-weight:800;color:#fff;letter-spacing:.4px;text-transform:uppercase;overflow-wrap:anywhere}
.promo-active-bonus{font-size:12px;font-weight:700;color:var(--dp-accent);letter-spacing:.2px}
.promo-active-icon{width:46px;height:46px;flex-shrink:0;display:flex;align-items:center;justify-content:center;margin-right:22px}
.promo-active-icon svg{width:44px;height:44px}
.promo-active-remove{
  position:absolute;top:7px;right:7px;width:24px;height:24px;border-radius:7px;
  display:flex;align-items:center;justify-content:center;
  background:rgba(255,255,255,.06);border:0;color:var(--dp-muted);font-size:12px;cursor:pointer;
  transition:background .15s,color .15s;
}
.promo-active-remove:hover{background:rgba(240,106,125,.2);color:#ff9aa8}

.promo-row{display:flex;gap:8px}
.promo-wrap{
  flex:1;min-width:0;display:flex;align-items:center;gap:10px;min-height:48px;padding:0 14px;
  background:var(--dp-field);border:1px solid var(--dp-line);border-radius:12px;
  transition:border-color .15s;
}
.promo-wrap:focus-within{border-color:rgba(255,255,255,.22)}
.promo-wrap.has-code{border-color:var(--dp-accent-line)}
.promo-wrap svg{width:17px;height:17px;color:var(--dp-muted);flex-shrink:0}
.promo-wrap input{
  width:100%;background:transparent;border:0;outline:0;
  color:#fff;font:inherit;font-size:14px;text-transform:uppercase;
}
.promo-wrap input::placeholder{color:var(--dp-muted);text-transform:none}
.promo-btn{
  min-height:48px;padding:0 18px;border-radius:12px;
  background:var(--dp-card);border:1px solid var(--dp-line2);
  color:#fff;font:inherit;font-size:12.5px;font-weight:700;letter-spacing:.3px;white-space:nowrap;
  cursor:pointer;transition:background .15s,border-color .15s;
}
.promo-btn:hover{background:var(--dp-card2)}
.promo-btn.activated{background:var(--dp-accent);border-color:transparent;color:#1a1206}
.promo-btn:disabled{opacity:.65;cursor:not-allowed}

/* ───────── Выбранный метод ───────── */
.sel-method-row{display:flex;align-items:center;justify-content:space-between;gap:12px}
.sel-method-info{display:flex;flex-direction:column;gap:4px;min-width:0}
.sel-method-lbl{font-size:10.5px;font-weight:800;letter-spacing:1px;color:var(--dp-muted);text-transform:uppercase}
.sel-method-name{font-size:19px;font-weight:800;color:#fff}
.dep-change-method{
  align-self:flex-start;padding:4px 0;margin-top:2px;border:0;background:transparent;
  color:var(--dp-muted);font:inherit;font-size:12.5px;text-decoration:underline;text-underline-offset:3px;cursor:pointer;
  transition:color .15s;
}
.dep-change-method:hover{color:var(--dp-accent)}
.dep-change-method:focus-visible{outline:2px solid var(--dp-accent);outline-offset:3px;border-radius:3px}
.sel-method-logo{
  width:54px;height:54px;border-radius:15px;flex-shrink:0;overflow:hidden;
  display:flex;align-items:center;justify-content:center;background:var(--dp-card);border:1px solid var(--dp-line);
  font-size:24px;
}
.sel-method-logo img{width:54px;height:54px;object-fit:cover}

/* ───────── Сумма ───────── */
.amount-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:12px}
.amount-lbl{font-size:10.5px;font-weight:800;letter-spacing:1px;color:var(--dp-muted)}
.amount-min{font-size:12px;color:var(--dp-muted)}
.amount-min b{color:#fff}
.presets-row{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px}
.preset-btn{
  min-height:40px;padding:0 15px;border-radius:11px;
  background:var(--dp-field);border:1px solid var(--dp-line);
  color:#9a9eac;font:inherit;font-size:13px;font-weight:700;white-space:nowrap;
  cursor:pointer;transition:border-color .15s,color .15s,background .15s;
}
.preset-btn:hover{color:#fff;border-color:var(--dp-line2)}
.preset-btn.sel{color:#fff;border-color:var(--dp-accent-line);background:var(--dp-accent-soft)}
.amount-input-wrap{
  display:flex;align-items:center;gap:12px;min-height:64px;margin-bottom:12px;padding:0 16px;
  background:var(--dp-field);border:1px solid var(--dp-line);border-radius:14px;
  transition:border-color .15s;
}
.amount-input-wrap:focus-within{border-color:var(--dp-accent-line)}
.g-coin{
  width:30px;height:30px;border-radius:50%;flex-shrink:0;
  background:radial-gradient(circle at 35% 30%,#ffe09d,#e5a442 55%,#bd7626);
}
.amount-input-wrap input{
  width:100%;background:transparent;border:0;outline:0;
  color:#fff;font:inherit;font-size:26px;font-weight:800;letter-spacing:-.3px;
  -moz-appearance:textfield;appearance:textfield;
}
.amount-input-wrap input::-webkit-inner-spin-button,
.amount-input-wrap input::-webkit-outer-spin-button{-webkit-appearance:none;margin:0}

/* итог */
.sum-box{
  margin-bottom:16px;padding:4px 14px;border-radius:14px;
  background:rgba(255,255,255,.02);border:1px dashed var(--dp-line2);
}
.sum-row{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 0;font-size:13px;color:var(--dp-muted)}
.sum-row b{color:#fff;font-weight:700;font-variant-numeric:tabular-nums}
.sum-row + .sum-row{border-top:1px solid var(--dp-line)}
.sum-bonus b{color:var(--dp-ok)}
.sum-total{color:var(--dp-text);font-weight:700}
.sum-total b{font-size:18px;font-weight:800;color:var(--dp-accent)}

#casheraEmailRow label{display:block;margin-bottom:8px;color:var(--dp-muted);font-size:13px}
#casheraEmail{
  width:100%;box-sizing:border-box;padding:14px;border-radius:12px;
  background:var(--dp-field);border:1px solid var(--dp-line);color:#fff;font:inherit;outline:0;
  transition:border-color .15s;
}
#casheraEmail:focus{border-color:var(--dp-accent-line)}

/* ───────── Условия ───────── */
.terms-row{display:flex;align-items:center;gap:12px;margin-bottom:14px}
.toggle-wrap{
  width:44px;height:24px;border-radius:999px;flex-shrink:0;position:relative;cursor:pointer;
  background:var(--dp-card2);border:1px solid var(--dp-line2);transition:background .2s,border-color .2s;
}
.toggle-wrap::after{
  content:'';position:absolute;top:3px;left:3px;width:16px;height:16px;border-radius:50%;
  background:#7d8191;transition:left .25s var(--dp-ease),background .2s;
}
.toggle-wrap.on{background:var(--dp-accent-soft);border-color:var(--dp-accent-line)}
.toggle-wrap.on::after{left:23px;background:var(--dp-accent)}
.terms-text{font-size:12.5px;color:var(--dp-muted);line-height:1.45}
.terms-text a{color:var(--dp-accent);text-decoration:none}
.terms-text a:hover{text-decoration:underline}

/* ───────── Кнопка ───────── */
.dep-submit{
  width:100%;min-height:58px;padding:0 16px;border-radius:15px;
  display:flex;align-items:center;justify-content:center;gap:10px;
  background:var(--dp-card);border:1px solid var(--dp-line);color:#6f7381;
  font:inherit;font-size:14.5px;font-weight:800;letter-spacing:.6px;text-transform:uppercase;
  cursor:not-allowed;transition:background .2s,color .2s,box-shadow .2s,filter .15s,transform .15s var(--dp-ease);
}
.dep-submit svg{width:18px;height:18px}
.dep-submit.ready{
  cursor:pointer;color:#1a1206;border-color:transparent;
  background:linear-gradient(180deg,#f2b34e,#e0932a);
  box-shadow:0 12px 28px -8px rgba(233,162,59,.45);
}
.dep-submit.ready:hover{filter:brightness(1.06)}
.dep-submit.ready:active{transform:scale(.985)}
.dep-note{margin:12px 0 0;text-align:center;font-size:11.5px;line-height:1.5;color:#646879}

/* ───────── Тосты ───────── */
.dep-toast-container{
  position:fixed;bottom:24px;left:50%;transform:translateX(-50%);z-index:2147483000;
  display:flex;flex-direction:column-reverse;align-items:center;gap:10px;
  width:100%;padding:0 16px;pointer-events:none;box-sizing:border-box;
}
.dep-toast{
  display:flex;align-items:center;gap:12px;max-width:420px;padding:13px 18px;border-radius:14px;
  background:#16161d;border:1px solid var(--dp-line2);box-shadow:0 14px 34px rgba(0,0,0,.5);
  color:#fff;font-size:13.5px;font-weight:600;pointer-events:auto;
  opacity:0;transform:translateY(12px);transition:opacity .22s,transform .22s;
}
.dep-toast.show{opacity:1;transform:none}
.dep-toast.error{border-color:rgba(240,106,125,.45)}
.dep-toast.success{border-color:rgba(74,222,128,.4)}
.dep-toast.info{border-color:var(--dp-accent-line)}
.dep-toast-icon{width:22px;height:22px;border-radius:50%;flex-shrink:0;display:flex;align-items:center;justify-content:center}
.dep-toast.error .dep-toast-icon{background:rgba(240,106,125,.15);color:var(--dp-err)}
.dep-toast.success .dep-toast-icon{background:rgba(74,222,128,.15);color:var(--dp-ok)}
.dep-toast.info .dep-toast-icon{background:var(--dp-accent-soft);color:var(--dp-accent)}
.dep-toast-icon svg{width:13px;height:13px}

@keyframes depFade{from{opacity:0;transform:translateY(-4px)}to{opacity:1;transform:none}}

/* ───────── Планшет / ПК ───────── */
@media(min-width:961px) and (min-height:780px){
  .dep-right{position:sticky;top:84px}
}
@media(max-width:960px){
  .dep-layout{grid-template-columns:1fr;gap:12px}
  #depositLayout.method-chosen{grid-template-columns:1fr}
}

/* ───────── Телефон / планшет с нижней панелью ───────── */
@media(max-width:1097px){
  .dep-page{padding-bottom:130px}
  .dep-toast-container{bottom:calc(92px + env(safe-area-inset-bottom,0px))}
  .dep-submit{position:sticky;bottom:calc(84px + env(safe-area-inset-bottom,0px));z-index:10}
}
@media(max-width:600px){
  .dep-page{padding:14px 12px 130px}
  .dep-top{gap:12px;margin-bottom:14px}
  .dep-heading{gap:12px}
  .dep-heading-icon{width:42px;height:42px;border-radius:13px}
  .dep-heading-icon svg{width:19px;height:19px}
  .dep-heading-title{font-size:20px}
  .dep-heading-sub{font-size:12px}
  .dep-steps{width:100%;justify-content:space-between;gap:4px}
  .dep-steps li{flex:1;justify-content:center;padding:6px 6px;font-size:11px;gap:6px}
  .dep-steps i{width:20px;height:20px;font-size:10px}

  .dep-panel{padding:14px;border-radius:16px}
  .country-summary{padding:13px 14px;gap:11px}
  .country-current-flag{width:36px;height:26px}
  #countryCurrentName{font-size:14.5px}
  .country-change-label{display:none}
  .country-chevron{margin-left:auto}
  .country-choices{gap:8px;padding:0 10px 10px}
  .country-choice{min-height:60px;padding:10px;gap:9px;border-radius:13px}
  .country-flag{width:30px;height:22px}
  .country-title{font-size:13px}
  .country-detail{font-size:10.5px}
  .country-tick{width:18px;height:18px}
  .country-tick svg{width:12px;height:12px}
  #paymentCountryHint{padding:0 14px 12px}

  .dep-filters-panel{padding:6px}
  .dep-filters{display:grid;grid-template-columns:repeat(4,1fr);gap:4px}
  .dep-filter-btn{padding:0 6px;font-size:11px;gap:5px}
  .dep-filter-btn svg{width:14px;height:14px}

  .dep-methods-panel{padding:10px}
  .dep-methods-grid{grid-template-columns:repeat(2,1fr);gap:8px}
  .dep-method-card{min-height:100px;border-radius:14px}
  .dep-method-card:active{transform:scale(.97)}
  .coin-icon,.coin-icon img{width:42px;height:42px;border-radius:12px}

  .promo-row{flex-direction:column}
  .promo-btn{width:100%}
  .promo-wrap input,.amount-input-wrap input,#casheraEmail{font-size:16px}
  .promo-active-name{font-size:14px}
  .promo-active-icon{width:40px;height:40px;margin-right:20px}
  .promo-active-icon svg{width:38px;height:38px}

  .sel-method-name{font-size:17px}
  .sel-method-logo,.sel-method-logo img{width:46px;height:46px}

  .presets-row{display:grid;grid-template-columns:1fr 1fr;gap:6px}
  .preset-btn{width:100%;padding:0 8px}
  .amount-input-wrap{min-height:58px}
  .amount-input-wrap input{font-size:22px}
}
@media(max-width:380px){
  .dep-filter-btn span{font-size:10px}
  .method-label{font-size:11px}
  .preset-btn{font-size:12px}
  .country-tick{display:none}
  .dep-steps li span{font-size:10px}
}
@media(prefers-reduced-motion:reduce){
  *,*::before,*::after{animation:none!important;transition:none!important}
}
</style>

<div class="dep-page">
  <div class="dep-top">
    <div class="dep-heading">
      <div class="dep-heading-icon">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/></svg>
      </div>
      <div>
        <div class="dep-heading-title">Пополнение баланса</div>
        <div class="dep-heading-sub">Выберите способ оплаты и сумму</div>
      </div>
    </div>
    <ol class="dep-steps" id="depSteps" aria-label="Шаги пополнения">
      <li data-step="1" class="active"><i>1</i><span>Страна</span></li>
      <li data-step="2"><i>2</i><span>Способ</span></li>
      <li data-step="3"><i>3</i><span>Сумма</span></li>
    </ol>
  </div>

  <div class="dep-panel dep-country-panel">
    <details class="country-dropdown" id="countryDropdown">
      <summary class="country-summary">
        <span class="country-current-flag" id="countryCurrentFlag" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="9"/><ellipse cx="12" cy="12" rx="4" ry="9"/><path d="M3 12h18"/></svg></span>
        <span class="country-current-copy"><span class="country-eyebrow">СТРАНА ОПЛАТЫ</span><span id="countryCurrentName">Определяем страну…</span></span>
        <span class="country-change-label">Изменить</span>
        <svg class="country-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m7 10 5 5 5-5"/></svg>
      </summary>
      <div class="country-choices" role="group" aria-label="Страна оплаты">
        <button type="button" class="country-choice" data-country="RU" aria-pressed="false" onclick="choosePaymentCountry('RU')">
          <span class="country-flag" aria-hidden="true"><svg viewBox="0 0 36 26" fill="none"><path fill="#fff" d="M0 0h36v9H0z"/><path fill="#2459d3" d="M0 9h36v8H0z"/><path fill="#e33c50" d="M0 17h36v9H0z"/></svg></span>
          <span class="country-copy"><span class="country-title">Россия</span><span class="country-detail">СБП · Крипта</span></span>
          <span class="country-tick" aria-hidden="true"><svg viewBox="0 0 16 16" fill="none"><path d="m4 8 2.5 2.5L12 5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
        </button>
        <button type="button" class="country-choice" data-country="UA" aria-pressed="false" onclick="choosePaymentCountry('UA')">
          <span class="country-flag" aria-hidden="true"><svg viewBox="0 0 36 26" fill="none"><path fill="#2674dc" d="M0 0h36v13H0z"/><path fill="#ffd34e" d="M0 13h36v13H0z"/></svg></span>
          <span class="country-copy"><span class="country-title">Украина</span><span class="country-detail">Карта · Крипта</span></span>
          <span class="country-tick" aria-hidden="true"><svg viewBox="0 0 16 16" fill="none"><path d="m4 8 2.5 2.5L12 5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
        </button>
      </div>
    </details>
    <select id="paymentCountry" aria-label="Страна оплаты" hidden><option value="">Определяем страну…</option><option value="RU">Россия</option><option value="UA">Украина</option></select>
    <div id="paymentCountryHint" role="status">Можно изменить вручную</div>
  </div>

  <div class="dep-layout country-loading" id="depositLayout" hidden>
    <div class="dep-left" id="paymentMethodPicker">

      <!-- Фильтры -->
      <div class="dep-panel dep-filters-panel">
        <div class="dep-filters">
          <button class="dep-filter-btn active" data-f="all" onclick="filterMethods('all',this)">
            <svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="9"/></svg>
            <span>ВСЕ</span>
          </button>
          <button class="dep-filter-btn" data-f="crypto" onclick="filterMethods('crypto',this)">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M9.5 8.5h3a1.5 1.5 0 0 1 0 3h-3m0 0h3.5a1.5 1.5 0 0 1 0 3h-3.5m0-6V7m0 9v-1"/></svg>
            <span>КРИПТА</span>
          </button>
          <button class="dep-filter-btn" data-f="card" onclick="filterMethods('card',this)">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
            <span>КАРТА</span>
          </button>
          <?php if ($starsEnabled): ?>
          <button class="dep-filter-btn" data-f="stars" onclick="filterMethods('stars',this)">
            <span style="color:#f4c95d">⭐</span><span>TELEGRAM STARS</span>
          </button>
          <?php endif; ?>
          <button class="dep-filter-btn" data-f="gold" onclick="window.location.href='/gold_deposit.php'">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M15.5 8.5a5 5 0 1 0 0 7"/><path d="M12 12h4"/></svg>
            <span>G GOLD</span>
          </button>
        </div>
      </div>

      <!-- Методы -->
      <div class="dep-panel dep-methods-panel">
        <div class="dep-methods-grid" id="methodsGrid">

          <!-- СБП: Cashera -->
          <div class="dep-method-card" role="button" tabindex="0"
               data-method="CASHERA" data-name="СБП · Cashera" data-provider="cashera" data-f="card"
               onclick="selectMethod(this)">
            <span class="method-badge">RUB</span>
            <div class="coin-icon">
              <img src="/media/payments/Sbplay.png" alt="СБП" onerror="this.style.display='none';this.parentElement.textContent='💳'">
            </div>
            <div class="method-label">СБП</div>
            <div class="method-check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg></div>
          </div>

          <!-- Карта UA -->
          <div class="dep-method-card" role="button" tabindex="0"
               data-method="UA" data-name="КАРТА UA" data-provider="ua" data-f="card"
               onclick="selectMethod(this)">
            <span class="method-badge">UAH</span>
            <div class="coin-icon">
              <img src="/media/payments/ua.png" alt="Карта UA" onerror="this.style.display='none';this.parentElement.textContent='🇺🇦'">
            </div>
            <div class="method-label">КАРТА UA</div>
            <div class="method-check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg></div>
          </div>

          <!-- G Gold — отдельный сценарий пополнения игровой валютой -->
          <div class="dep-method-card" role="link" tabindex="0"
               data-method="GGOLD" data-name="G GOLD" data-provider="gold" data-f="gold"
               onclick="window.location.href='/gold_deposit.php'">
            <span class="method-badge">SO2</span>
            <div class="coin-icon" style="background:linear-gradient(135deg,#be6853,#f0a35a);color:#1d1006;font-weight:900;font-size:20px">G</div>
            <div class="method-label">G GOLD</div>
            <div class="method-check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg></div>
          </div>

          <?php if ($starsEnabled): ?>
          <!-- Telegram Stars: отдельный платёж через официальный Telegram Bot Payments API -->
          <div class="dep-method-card" role="button" tabindex="0"
               data-method="STARS" data-name="TELEGRAM STARS" data-provider="telegram_stars" data-f="stars"
               onclick="selectMethod(this)">
            <span class="method-badge">XTR</span>
            <div class="coin-icon" style="font-size:25px;color:#f4c95d">⭐</div>
            <div class="method-label">TELEGRAM STARS</div>
            <div class="method-check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg></div>
          </div>
          <?php endif; ?>

          <!-- TRC-20 -->
          <div class="dep-method-card selected" role="button" tabindex="0"
               data-method="TRC20" data-name="TETHER (TRC-20)" data-provider="trybit" data-f="crypto"
               onclick="selectMethod(this)">
            <span class="method-badge">TRC-20</span>
            <div class="coin-icon">
              <img src="/media/payments/tether_trc20.png" alt="USDT" onerror="this.style.display='none';this.parentElement.textContent='💚'">
            </div>
            <div class="method-label">USDT TRC-20</div>
            <div class="method-check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg></div>
          </div>

          <!-- TON -->
          <div class="dep-method-card" role="button" tabindex="0"
               data-method="TON" data-name="TETHER (TON)" data-provider="trybit" data-f="crypto"
               onclick="selectMethod(this)">
            <span class="method-badge">TON</span>
            <div class="coin-icon">
              <img src="/media/payments/ton.png" alt="TON" onerror="this.style.display='none';this.parentElement.textContent='💙'">
            </div>
            <div class="method-label">USDT TON</div>
            <div class="method-check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg></div>
          </div>

          <!-- BSC BEP-20 -->
          <div class="dep-method-card" role="button" tabindex="0"
               data-method="BEP20" data-name="TETHER (BSC)" data-provider="trybit" data-f="crypto"
               onclick="selectMethod(this)">
            <span class="method-badge">BSC</span>
            <div class="coin-icon" style="background:#f0b90b">
              <img src="/media/payments/tether_bep20.png" alt="BNB" onerror="this.style.display='none';this.parentElement.innerHTML='🟡'">
            </div>
            <div class="method-label">USDT BEP-20</div>
            <div class="method-check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg></div>
          </div>

          <!-- ERC-20 -->
          <div class="dep-method-card" role="button" tabindex="0"
               data-method="ERC20" data-name="TETHER (ERC-20)" data-provider="trybit" data-f="crypto"
               onclick="selectMethod(this)">
            <span class="method-badge">ERC-20</span>
            <div class="coin-icon" style="background:#627eea">
              <img src="/media/payments/tether_erc20.png" alt="ETH" onerror="this.style.display='none';this.parentElement.innerHTML='🔷'">
            </div>
            <div class="method-label">USDT ERC-20</div>
            <div class="method-check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg></div>
          </div>

        </div>
      </div>
    </div>

    <div class="dep-right" id="depositPaymentForm">
      <div class="dep-panel">
        <div class="dep-panel-title">Промокод</div>
        <div class="promo-active-banner" id="promoActiveBanner">
          <button type="button" class="promo-active-remove" onclick="removePromo()" title="Убрать промокод" aria-label="Убрать промокод">✕</button>
          <div class="promo-active-info">
            <div class="promo-active-name" id="promoActiveName"></div>
            <div class="promo-active-bonus" id="promoActiveBonus"></div>
          </div>
          <div class="promo-active-icon">
            <svg viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
              <rect x="6" y="22" width="52" height="32" rx="4" fill="#8a5a26"/>
              <rect x="6" y="22" width="52" height="10" fill="#a8702f"/>
              <rect x="4" y="18" width="56" height="8" rx="2" fill="#6b431b"/>
              <circle cx="32" cy="40" r="9" fill="#d99a4e" stroke="#fff" stroke-width="2.5"/>
              <circle cx="28" cy="37" r="2" fill="#fff"/>
              <circle cx="36" cy="43" r="2" fill="#fff"/>
              <line x1="27" y1="44" x2="37" y2="34" stroke="#fff" stroke-width="2.2" stroke-linecap="round"/>
            </svg>
          </div>
        </div>
        <div class="promo-row">
          <label class="promo-wrap" id="promoWrap">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
            <input type="text" id="promoInput" placeholder="Введите промокод" autocomplete="off">
          </label>
          <button type="button" class="promo-btn" id="promoBtn" onclick="applyPromo()">ПРИМЕНИТЬ</button>
        </div>
      </div>

      <div class="dep-panel">
        <div class="sel-method-row">
          <div class="sel-method-info">
            <div class="sel-method-lbl">Выбранный метод оплаты</div>
            <div class="sel-method-name" id="selName">TETHER (TRC-20)</div>
            <button type="button" class="dep-change-method" id="changePaymentMethod" aria-controls="paymentMethodPicker" aria-expanded="true" onclick="showPaymentMethods()">Изменить способ оплаты</button>
          </div>
          <div class="sel-method-logo" id="selLogo">
            <img src="/media/payments/tether_trc20.png" alt="" id="selLogoImg">
          </div>
        </div>
      </div>

      <div class="dep-panel">
        <div class="amount-head">
          <div class="amount-lbl">СУММА ПОПОЛНЕНИЯ</div>
          <div class="amount-min">МИНИМУМ: <b id="amountMinLabel">200 G</b></div>
        </div>

        <div class="presets-row">
          <button type="button" class="preset-btn" id="preset200" data-amt="200" onclick="setAmt(200,this)">200 G</button>
          <button type="button" class="preset-btn sel" data-amt="500" onclick="setAmt(500,this)">500 G</button>
          <button type="button" class="preset-btn" data-amt="1000" onclick="setAmt(1000,this)">🔥 1 000 G</button>
          <button type="button" class="preset-btn" data-amt="2000" onclick="setAmt(2000,this)">2 000 G</button>
        </div>

        <div class="amount-input-wrap">
          <div class="g-coin"></div>
          <input type="number" id="amtInput" inputmode="numeric" value="500" min="200" oninput="onAmtInput(this.value)" onblur="updateMinAmount(); checkReady();" aria-label="Сумма пополнения в G">
        </div>

        <div class="sum-box" aria-live="polite">
          <div class="sum-row"><span>Сумма</span><b id="sumBase">500 G</b></div>
          <div class="sum-row sum-bonus" id="sumBonusRow" style="display:none"><span>Бонус по промокоду</span><b id="sumBonus">+0 G</b></div>
          <div class="sum-row sum-total"><span>На баланс поступит</span><b id="amtResult">500 G</b></div>
        </div>

        <div id="casheraEmailRow" style="display:none;margin:0 0 16px">
          <label for="casheraEmail">Email для платежа</label>
          <input type="email" id="casheraEmail" autocomplete="email" maxlength="254" placeholder="Ваш email">
        </div>

        <div class="terms-row">
          <div class="toggle-wrap" id="termsToggle" role="switch" tabindex="0" aria-checked="false" aria-label="Принять условия" onclick="toggleTerms()"></div>
          <div class="terms-text">Я принимаю условия <a href="/terms.php">Пользовательского соглашения</a></div>
        </div>

        <button type="button" class="dep-submit" id="submitBtn" onclick="proceedPayment()">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/></svg>
          ПОПОЛНИТЬ
        </button>
        <p class="dep-note">После нажатия вы перейдёте на страницу оплаты выбранного способа</p>
      </div>

    </div>
  </div>
</div>

<!-- Контейнер для тостов вместо alert() -->
<div class="dep-toast-container" id="depToastContainer"></div>

<script>
/* Тост вместо alert() */
function showDepToast(message, type) {
    type = type || 'error';
    var container = document.getElementById('depToastContainer');
    var toast = document.createElement('div');
    toast.className = 'dep-toast ' + type;

    var iconSvg;
    if (type === 'success') {
        iconSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
    } else if (type === 'info') {
        iconSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="11" x2="12" y2="16"/><line x1="12" y1="7.5" x2="12" y2="7.51"/></svg>';
    } else {
        iconSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>';
    }

    var textEl = document.createElement('span');
    textEl.textContent = message;

    var iconEl = document.createElement('span');
    iconEl.className = 'dep-toast-icon';
    iconEl.innerHTML = iconSvg;

    toast.appendChild(iconEl);
    toast.appendChild(textEl);
    container.appendChild(toast);

    requestAnimationFrame(function(){ toast.classList.add('show'); });

    setTimeout(function(){
        toast.classList.remove('show');
        setTimeout(function(){ toast.remove(); }, 250);
    }, 4000);
}

/* Для ошибки "не авторизован" открываем окно входа */
function openLoginModal() {
    try {
        var el = document.getElementById('modalLogin');
        if (el && window.bootstrap) {
            new bootstrap.Modal(el).show();
            return true;
        }
    } catch (e) {}
    return false;
}

var state = {
    country: null,
    filter: 'all',
    provider: 'trybit',
    network: 'TRC20',
    amount: 500,
    minAmount: 200,
    terms: false,
    promo: '',
    promoBonusPct: 0
};
var casheraNeedsEmail = false;
var methods = {
    CASHERA: { name: 'СБП · Cashera', img: '/media/payments/Sbplay.png' },
    UA:      { name: 'КАРТА UA',      img: '/media/payments/ua.png' },
    TRC20:   { name: 'TETHER (TRC-20)', img: '/media/payments/tether_trc20.png' },
    TON:     { name: 'TETHER (TON)',    img: '/media/payments/ton.png' },
    BEP20:   { name: 'TETHER (BSC)',    img: '/media/payments/tether_bep20.png' },
    ERC20:   { name: 'TETHER (ERC-20)', img: '/media/payments/tether_erc20.png' },
    STARS:   { name: 'TELEGRAM STARS', img: '' }
};

/* Шаги вверху страницы: страна → способ → сумма */
function updateSteps() {
    var box = document.getElementById('depSteps');
    if (!box) return;
    var layout = document.getElementById('depositLayout');
    var submit = document.getElementById('submitBtn');
    var done = [
        !!state.country,
        !!state.country && !!layout && layout.classList.contains('method-chosen'),
        !!submit && submit.classList.contains('ready')
    ];
    var activeSet = false;
    box.querySelectorAll('li').forEach(function(li, i) {
        li.classList.remove('done', 'active');
        if (done[i]) li.classList.add('done');
        else if (!activeSet) { li.classList.add('active'); activeSet = true; }
    });
}

function choosePaymentCountry(country) {
    var select = document.getElementById('paymentCountry');
    select.value = country;
    select.dispatchEvent(new Event('change', {bubbles:true}));
}

function applyPaymentCountry(country, manual) {
    state.country = ['RU', 'UA'].includes(country) ? country : null;
    var select = document.getElementById('paymentCountry');
    select.options[0].textContent = 'Выберите страну';
    select.value = state.country || '';
    document.querySelectorAll('.country-choice').forEach(function(button) {
        button.setAttribute('aria-pressed', button.dataset.country === state.country ? 'true' : 'false');
    });
    var dropdown = document.getElementById('countryDropdown');
    var currentName = document.getElementById('countryCurrentName');
    var currentFlag = document.getElementById('countryCurrentFlag');
    currentName.textContent = state.country === 'RU' ? 'Россия' : state.country === 'UA' ? 'Украина' : 'Выберите страну, с которой будете делать оплату';
    var selectedCountryButton = document.querySelector('.country-choice[data-country="' + state.country + '"] .country-flag');
    if (selectedCountryButton) currentFlag.innerHTML = selectedCountryButton.innerHTML;
    document.getElementById('depositLayout').hidden = !state.country;
    if (state.country) dropdown.open = false;

    var order = state.country === 'RU'
        ? ['CASHERA','STARS','TRC20','TON','BEP20','ERC20','GGOLD']
        : state.country === 'UA'
        ? ['UA','STARS','TRC20','TON','BEP20','ERC20','GGOLD']
        : ['STARS','TRC20','TON','BEP20','ERC20','GGOLD'];
    var grid = document.getElementById('methodsGrid');
    var cards = Array.from(grid.querySelectorAll('.dep-method-card'));
    cards.forEach(function(card) {
        card.classList.toggle('hidden-by-country', !order.includes(card.dataset.method));
    });
    order.forEach(function(method) {
        var card = cards.find(function(c) { return c.dataset.method === method; });
        if (card) grid.appendChild(card);
    });

    // Смена страны сбрасывает категорию и выбирает первый доступный метод.
    var allButton = document.querySelector('.dep-filter-btn[data-f="all"]');
    filterMethods('all', allButton);
    var first = Array.from(grid.children).find(function(c) {
        return !c.classList.contains('hidden-by-country') && c.dataset.provider !== 'gold';
    });
    if (first && state.country) selectMethod(first, false);
    if (!state.country) { state.network = null; checkReady(); }
    document.getElementById('depositLayout').classList.remove('country-loading');
    document.getElementById('paymentCountryHint').textContent = state.country
        ? 'Способы оплаты для выбранной страны · можно изменить'
        : 'Способы оплаты появятся после выбора страны';
    if (manual && state.country) {
        document.cookie = 'aw_payment_country=' + state.country + '; Max-Age=31536000; Path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
        try { localStorage.setItem('aw_payment_country', state.country); } catch(e) {}
    }
    updateSteps();
}

async function initPaymentCountry() {
    var manuallyChanged = false;
    document.getElementById('paymentCountry').addEventListener('change', function() {
        if (!['RU','UA'].includes(this.value)) return;
        manuallyChanged = true;
        applyPaymentCountry(this.value, true);
        document.getElementById('paymentMethodPicker').hidden = false;
        document.getElementById('depositLayout').classList.remove('method-chosen');
        document.getElementById('changePaymentMethod').setAttribute('aria-expanded', 'true');
        updateSteps();
    });
    var saved = '';
    try { saved = localStorage.getItem('aw_payment_country'); } catch(e) {}
    if (['RU','UA'].includes(saved)) { applyPaymentCountry(saved, true); return; }
    var controller = new AbortController();
    var timer = setTimeout(function() { controller.abort(); }, 5000);
    try {
        var url = new URL(location.href);
        url.search = '?deposit_country_api=1';
        var response = await fetch(url.toString(), {credentials:'same-origin', cache:'no-store', signal:controller.signal});
        if (!response.ok) throw new Error('country');
        var data = await response.json();
        if (!manuallyChanged) applyPaymentCountry(data.country, false);
    } catch(e) {
        if (!manuallyChanged) applyPaymentCountry(null, false);
    } finally { clearTimeout(timer); }
}

// ---- ФУНКЦИИ ----
function scrollDepositSection(section) {
    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    section.scrollIntoView({ behavior: reduced ? 'auto' : 'smooth', block: 'start' });
}

function showPaymentMethods() {
    var picker = document.getElementById('paymentMethodPicker');
    picker.hidden = false;
    document.getElementById('depositLayout').classList.remove('method-chosen');
    document.getElementById('changePaymentMethod').setAttribute('aria-expanded', 'true');
    updateSteps();
    scrollDepositSection(picker);
}

function selectMethod(card, collapsePicker) {
    if (card.classList.contains('hidden-by-country') || card.dataset.provider === 'gold') return;
    document.querySelectorAll('.dep-method-card').forEach(function(c){ c.classList.remove('selected'); });
    card.classList.add('selected');
    state.network  = card.dataset.method;
    state.provider = card.dataset.provider;
    var m = methods[state.network];
    document.getElementById('selName').textContent = m.name;
    var selImg = document.getElementById('selLogoImg');
    if (state.provider === 'telegram_stars') { selImg.style.display = 'none'; selImg.parentElement.textContent = '⭐'; } else { selImg.style.display = ''; selImg.parentElement.innerHTML = '<img id="selLogoImg" src="' + m.img + '" alt="">'; }
    updateMinAmount();
    checkReady();
    // Автовыбор при фильтрации/смене страны не должен сворачивать список.
    if (collapsePicker !== false) {
        document.getElementById('paymentMethodPicker').hidden = true;
        document.getElementById('depositLayout').classList.add('method-chosen');
        var changeButton = document.getElementById('changePaymentMethod');
        changeButton.setAttribute('aria-expanded', 'false');
        changeButton.focus({ preventScroll: true });
        scrollDepositSection(document.getElementById('depositPaymentForm'));
    }
    updateSteps();
}

/* СБП: минимум 500 G; карта UA и Stars: из настроек; остальные: 200 G. */
function updateMinAmount() {
    document.getElementById('casheraEmailRow').style.display = state.provider === 'cashera' && casheraNeedsEmail ? 'block' : 'none';
    state.minAmount = state.provider === 'cashera' ? 500 : (state.provider === 'telegram_stars' ? <?= (int)$starsMinGold ?> : (state.provider === 'ua' ? <?= (int)$uaMinGold ?> : 200));
    document.getElementById('amtInput').min = state.minAmount;

    var minLabel = document.getElementById('amountMinLabel');
    if (minLabel) minLabel.textContent = state.minAmount + ' G';

    // Скрываем пресеты меньше текущего минимума
    document.querySelectorAll('.preset-btn').forEach(function(btn) {
        var amt = parseInt(btn.dataset.amt, 10);
        btn.style.display = (amt < state.minAmount) ? 'none' : '';
    });

    // Если сумма меньше нового минимума — поднимаем до минимума
    if (state.amount < state.minAmount) {
        var target = state.minAmount;
        var targetBtn = document.querySelector('.preset-btn[data-amt="' + target + '"]');
        if (targetBtn) {
            setAmt(target, targetBtn);
        } else {
            state.amount = target;
            document.getElementById('amtInput').value = target;
            updateAmountResult();
        }
    }
}

function filterMethods(type, btn) {
    state.filter = type;
    document.querySelectorAll('.dep-filter-btn').forEach(function(b){ b.classList.remove('active'); });
    btn.classList.add('active');

    var cards = document.querySelectorAll('.dep-method-card');
    var visibleCards = [];
    cards.forEach(function(c) {
        var show = !c.classList.contains('hidden-by-country') && ((type === 'all') || (c.dataset.f === type));
        c.classList.toggle('hidden-by-filter', !show);
        if (show) visibleCards.push(c);
    });

    var selected = document.querySelector('.dep-method-card.selected');
    if (selected && selected.classList.contains('hidden-by-filter') && visibleCards.length) {
        var firstPayable = visibleCards.find(function(c){ return c.dataset.provider !== 'gold'; });
        if (firstPayable) selectMethod(firstPayable, false);
    }
}

function setAmt(amount, btn) {
    state.amount = amount;
    document.getElementById('amtInput').value = amount;
    updateAmountResult();
    document.querySelectorAll('.preset-btn').forEach(function(b){ b.classList.remove('sel'); });
    btn.classList.add('sel');
    checkReady();
}

function onAmtInput(val) {
    state.amount = parseInt(val, 10) || 0;
    document.querySelectorAll('.preset-btn').forEach(function(b){
        b.classList.toggle('sel', parseInt(b.dataset.amt, 10) === state.amount);
    });
    updateAmountResult();
    checkReady();
}

/* Итог: сумма, бонус по промокоду (если есть) и сколько поступит на баланс */
function updateAmountResult() {
    var base = state.amount || 0;
    var bonus = state.promoBonusPct ? Math.round(base * state.promoBonusPct / 100) : 0;
    var total = base + bonus;

    document.getElementById('sumBase').textContent = base.toLocaleString('ru') + ' G';
    document.getElementById('sumBonusRow').style.display = bonus > 0 ? 'flex' : 'none';
    document.getElementById('sumBonus').textContent = '+' + bonus.toLocaleString('ru') + ' G';
    document.getElementById('amtResult').textContent = total.toLocaleString('ru') + ' G';
}

function toggleTerms() {
    state.terms = !state.terms;
    var t = document.getElementById('termsToggle');
    t.classList.toggle('on', state.terms);
    t.setAttribute('aria-checked', state.terms ? 'true' : 'false');
    checkReady();
}

function checkReady() {
    var submitBtn = document.getElementById('submitBtn');
    if (!submitBtn) return;
    var ok = (state.provider === 'telegram_stars' || state.country) && state.network && state.amount >= state.minAmount && state.terms;
    submitBtn.classList.toggle('ready', !!ok);
    updateSteps();
}

async function applyPromo() {
    var btn = document.getElementById('promoBtn');
    var input = document.getElementById('promoInput');
    var wrap = document.getElementById('promoWrap');
    var code = input.value.trim();
    if (!code) return;

    btn.disabled = true;
    btn.textContent = '...';

    try {
        var response = await fetch('./check_promo.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ code: code })
        });

        var text = await response.text();
        if (!text) throw new Error("Сервер вернул пустой ответ");

        var data = JSON.parse(text);

        if (data.status === 'success') {
            state.promo = code;
            state.promoBonusPct = data.bonus_percent || 0;

            document.getElementById('promoActiveName').textContent = code.toUpperCase();
            document.getElementById('promoActiveBonus').textContent =
                '+' + state.promoBonusPct + '% ПРИ ПОПОЛНЕНИИ';
            document.getElementById('promoActiveBanner').classList.add('show');

            wrap.classList.add('has-code');
            input.disabled = true;
            btn.textContent = 'АКТИВИРОВАН';
            btn.classList.add('activated');

            updateAmountResult();
            showDepToast('Промокод «' + code.toUpperCase() + '» активирован', 'success');
        } else {
            showDepToast(data.message || 'Ошибка активации промокода', 'error');
            btn.disabled = false;
            btn.textContent = 'ПРИМЕНИТЬ';
        }
    } catch(e) {
        console.error("Ошибка:", e);
        showDepToast('Не удалось проверить промокод. Попробуйте ещё раз', 'error');
        btn.disabled = false;
        btn.textContent = 'ПРИМЕНИТЬ';
    }
}

function removePromo() {
    state.promo = '';
    state.promoBonusPct = 0;

    document.getElementById('promoActiveBanner').classList.remove('show');

    var input = document.getElementById('promoInput');
    var btn = document.getElementById('promoBtn');
    var wrap = document.getElementById('promoWrap');

    input.value = '';
    input.disabled = false;
    btn.disabled = false;
    btn.textContent = 'ПРИМЕНИТЬ';
    btn.classList.remove('activated');
    wrap.classList.remove('has-code');

    updateAmountResult();
}

/* Провайдер 'ua' отвечает иначе, чем крипта/СБП: не {result:{link}}
   для редиректа, а {type:'card_transfer', payment_id, ...} — переходим
   на отдельную страницу с реквизитами. */
async function proceedPayment() {
    var btn = document.getElementById('submitBtn');
    if (state.provider === 'cashera' && state.amount < 500) {
        showDepToast('Минимальная сумма пополнения через СБП — 500 G', 'error');
        return;
    }
    if (state.provider === 'ua' && state.amount < <?= (int)$uaMinGold ?>) {
        showDepToast('Минимальная сумма пополнения картой: <?= number_format($uaMinGold, 0, '', ' ') ?> G', 'error');
        return;
    }
    if (!btn.classList.contains('ready') || document.getElementById('depositLayout').classList.contains('country-loading')) return;

    var endpoint;
    var payload = { amount: state.amount, promo: state.promo };

    if (state.provider === 'telegram_stars') {
        btn.textContent = 'СОЗДАНИЕ СЧЁТА…';
        // openInvoice работает только внутри Mini App (там есть initData). В обычном браузере
        // объект Telegram.WebApp тоже может существовать, но метод падает с WebAppMethodUnsupported.
        var inTg = false;
        try {
            var tgw = window.Telegram && Telegram.WebApp;
            inTg = !!(tgw && tgw.initData && typeof tgw.openInvoice === 'function' && (typeof tgw.isVersionAtLeast !== 'function' || tgw.isVersionAtLeast('6.1')));
        } catch (e) { inTg = false; }
        // Вкладку для счёта открываем сразу по клику, пока браузер не считает это всплывающим окном
        var starsWin = null;
        if (!inTg) { try { starsWin = window.open('about:blank', '_blank'); } catch (e) { starsWin = null; } }
        try {
            var starsResponse = await fetch('/api/create_stars.php', {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            var starsData = await starsResponse.json();
            if (!starsResponse.ok || starsData.status !== 'success' || !starsData.invoice_url || !/^https:\/\//i.test(starsData.invoice_url)) {
                throw new Error(starsData.error || 'Не удалось создать счёт Telegram Stars');
            }
            var statusUrl = '/successful-payment.php?order_id=' + encodeURIComponent(starsData.order_id || '');
            var opened = false;
            if (inTg) {
                try {
                    Telegram.WebApp.openInvoice(starsData.invoice_url, function(status) {
                        if (status === 'paid') { window.location.href = statusUrl; return; }
                        btn.textContent = 'ПОПОЛНИТЬ';
                        if (status === 'cancelled') showDepToast('Оплата отменена. Вы можете попробовать ещё раз.', 'error');
                        else if (status === 'failed') showDepToast('Telegram не завершил оплату. Попробуйте ещё раз.', 'error');
                    });
                    opened = true;
                } catch (e) { opened = false; }
            }
            if (!opened) {
                // Браузер: счёт открывается в новой вкладке, эта вкладка переходит на страницу статуса.
                // Ссылку запоминаем, чтобы на странице статуса её можно было открыть повторно.
                try { sessionStorage.setItem('sos_stars_link_' + starsData.order_id, starsData.invoice_url); } catch (e) {}
                if (starsWin) { starsWin.location.href = starsData.invoice_url; }
                else { try { window.open(starsData.invoice_url, '_blank', 'noopener'); } catch (e) {} }
                window.location.href = statusUrl;
            }
        } catch (e) {
            if (starsWin && !starsWin.closed) { try { starsWin.close(); } catch (x) {} }
            showDepToast(e.message || 'Ошибка создания счёта Stars', 'error');
            btn.textContent = 'ПОПОЛНИТЬ';
        }
        return;
    }

    if (state.provider === 'cashera') {
        endpoint = '/api_handler_cashera.php';
        var emailInput = document.getElementById('casheraEmail');
        if (casheraNeedsEmail && (!emailInput.value.trim() || !emailInput.checkValidity())) {
            showDepToast('Укажите корректный email для платежа', 'error');
            emailInput.focus();
            return;
        }
        if (emailInput.value.trim()) payload.email = emailInput.value.trim();
    } else if (state.provider === 'ua') {
        endpoint = '/api_handler_ua.php';
    } else {
        endpoint = '/api_handler.php';
        payload.network = state.network;
    }

    btn.textContent = 'Генерация...';
    // СБП: оплату открываем отдельно, а эта вкладка остаётся ждать статус платежа
    var sbpTg = null, sbpWin = null;
    if (state.provider === 'cashera') {
        try {
            var wa = window.Telegram && Telegram.WebApp;
            if (wa && wa.initData && typeof wa.openLink === 'function') sbpTg = wa;
        } catch (e) { sbpTg = null; }
        // вкладку открываем сразу по клику, иначе браузер сочтёт её всплывающим окном
        if (!sbpTg) { try { sbpWin = window.open('about:blank', '_blank'); } catch (e) { sbpWin = null; } }
    }
    try {
        var response = await fetch(endpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        var data = await response.json();

        if (data.status === 'success' && data.type === 'card_transfer') {
            window.location.href = '/ua_pay.php?payment_id=' + data.payment_id;
        } else if (data.status === 'success' && state.provider === 'cashera' && (sbpTg || sbpWin) && data.order_id) {
            try { sessionStorage.setItem('sos_stars_link_' + data.order_id, data.result.link); } catch (e) {}
            if (sbpTg) sbpTg.openLink(data.result.link);
            else { sbpWin.opener = null; sbpWin.location.href = data.result.link; }
            window.location.href = '/successful-payment.php?order_id=' + encodeURIComponent(data.order_id);
        } else if (data.status === 'success') {
            window.location.href = data.result.link;
        } else {
            if (sbpWin) sbpWin.close();
            if (data.code === 'email_required' && state.provider === 'cashera') {
                casheraNeedsEmail = true;
                document.getElementById('casheraEmailRow').style.display = 'block';
                document.getElementById('casheraEmail').focus();
                showDepToast(data.error || 'Укажите email для платежа', 'error');
            } else if (data.code === 'auth_required') {
                showDepToast(data.error || 'Чтобы пополнить баланс, сначала войдите в аккаунт', 'error');
                openLoginModal();
            } else {
                showDepToast(data.error || 'Не удалось создать счёт', 'error');
            }
            btn.textContent = 'ПОПОЛНИТЬ';
        }
    } catch(e) {
        console.error(e);
        if (sbpWin && !sbpWin.closed) sbpWin.close();
        showDepToast('Ошибка соединения с сервером. Попробуйте ещё раз', 'error');
        btn.textContent = 'ПОПОЛНИТЬ';
    }
}

/* Клавиатура: Enter/Space на карточках методов и переключателе условий */
document.addEventListener('keydown', function(e) {
    if (e.key !== 'Enter' && e.key !== ' ') return;
    var t = e.target;
    if (t.classList && (t.classList.contains('dep-method-card') || t.id === 'termsToggle')) {
        e.preventDefault();
        t.click();
    }
});

document.addEventListener('DOMContentLoaded', function() {
    updateMinAmount();
    updateAmountResult();
    initPaymentCountry();
    updateSteps();
});
</script>


<?php require_once(__DIR__ . '/include/footer.php'); ?>
