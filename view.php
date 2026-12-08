<?php
require_once(__DIR__ . '/system/config.php');
require_once(__DIR__ . '/include/header.php');
require_once(__DIR__ . '/stattrak_helper.php');

$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM `cases` WHERE `id` = ?");
$stmt->execute([$id]);
$case = $stmt->fetch(PDO::FETCH_ASSOC);

// ── Акция на этот кейс (если активна) ─────────────────────────────
// Смотрим в ту же таблицу promotions, что использует index.php для
// карточек "Акции" (item_type = 'case', is_active = 1). Если акция
// есть — везде на странице (бейдж, цена, кнопка, расчёт баланса,
// JS-переменная casePrice) используем promo_price вместо cases.price,
// чтобы сумма, которую видит игрок, совпадала с той, что реально
// спишет case/open.php.
$isPromo    = false;
$promoOld   = 0;
$promoPrice = 0;
if ($case) {
    try {
        $stmtPromo = $pdo->prepare("
            SELECT old_price, promo_price FROM promotions
            WHERE item_type = 'case' AND item_id = ? AND is_active = 1
            LIMIT 1
        ");
        $stmtPromo->execute([$id]);
        $promoRow = $stmtPromo->fetch(PDO::FETCH_ASSOC);
        if ($promoRow) {
            $isPromo    = true;
            $promoOld   = (float)$promoRow['old_price'];
            $promoPrice = (float)$promoRow['promo_price'];
        }
    } catch (Throwable $e) {
        // таблицы promotions ещё нет — просто без акции
    }
}
// Цена, которая реально используется на странице (с учётом акции).
$effectivePrice = $isPromo ? $promoPrice : (float)($case['price'] ?? 0);

// ── Бесплатное открытие по промокоду ──────────────────────────────
// Если у текущего пользователя есть невостребованный токен именно на
// этот кейс (создаётся в apply_promo.php при активации промокода на
// бесплатный кейс, таблица free_case_spins) — даём открыть кейс без
// списания денег. case/open.php уже умеет принимать free_spin_id и
// проверяет владельца/кейс/статус токена сам — тут только UI-флаг.
$userId      = (int)($_SESSION['user_id'] ?? 0);
$hasFreeSpin = false;
$freeSpinId  = 0;
if ($is_logged && $userId && $case) {
    $stmtFree = $pdo->prepare("
        SELECT id FROM `free_case_spins`
        WHERE user_id = ? AND case_id = ? AND status = 'available'
        ORDER BY id ASC LIMIT 1
    ");
    $stmtFree->execute([$userId, $id]);
    $freeSpinRow = $stmtFree->fetch(PDO::FETCH_ASSOC);
    if ($freeSpinRow) {
        $hasFreeSpin = true;
        $freeSpinId  = (int)$freeSpinRow['id'];
    }
}

// Декоративные картинки слева/справа. Если у конкретного кейса своих
// нет (side_image_left/right = NULL в БД) — подставляем дефолтные
// файлы на весь сайт.
$sideImgLeft  = !empty($case['side_image_left'])  ? $case['side_image_left']  : '/media/decor/default_left.png';
$sideImgRight = !empty($case['side_image_right']) ? $case['side_image_right'] : '/media/decor/default_right.png';

$userBalance    = 0;
$needMoney      = 0;
$notEnoughMoney = false;

if ($is_logged) {
    $userBalance = (float)$balance;
    if ($hasFreeSpin) {
        // бесплатное открытие по токену — баланс тут не при чём
        $needMoney      = 0;
        $notEnoughMoney = false;
    } else {
        $needMoney      = max(0, $effectivePrice - $userBalance);
        $notEnoughMoney = $userBalance < $effectivePrice;
    }
}

$orderPriority = "FIELD(`rarity`, 'gold', 'red', 'pink', 'purple', 'blue', 'goluboy')";
$stmt_items = $pdo->prepare("SELECT * FROM `items` WHERE `case_id` = ? ORDER BY $orderPriority ASC, `price` DESC");
$stmt_items->execute([$id]);
$items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);
?>
<?php
$coin = '<svg class="aw-coin" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 27 27" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M3 14a6 2 0 1 0 12 0a6 2 0 1 0 -12 0"/><path d="M3 14v5c0 1.105 2.686 2 6 2s6 -.895 6 -2v-5"/><path d="M9 5a6 2 0 1 0 12 0a6 2 0 1 0 -12 0"/><path d="M9 5v3"/><path d="M18.365 11.656c1.59 -.36 2.635 -.966 2.635 -1.656v-5"/></svg>';
?>
<style id="aw-case-v10">
/* ═══════════════════════════════════════════════════════════
   AURAWIN · CASE VIEW v10
   Спокойный стиль в тон хедеру и странице бонусов:
   графитово-синий фон, плоские панели, один красный акцент.
   Без лишних свечений и анимаций — только то, что нужно.
═══════════════════════════════════════════════════════════ */
:root{
  --c-bg:#0c0d11; --c-panel:#14151b; --c-panel2:#1c1e27; --c-field:#101116;
  --c-red:#e5354a; --c-red2:#ff4a5f; --c-gold:#f5b545; --c-green:#55d991;
  --c-text:#fff; --c-muted:#8b8f9e;
  --c-line:#23252f; --c-line2:#2c2f3b;
}
html,body{background:var(--c-bg)!important}
.tape-item,.item-card,.mini-lane,.res-meta{--rc:#75bdec}
.rarity-gold{--rc:#ffd24a}.rarity-red{--rc:#eb4b4b}.rarity-pink{--rc:#ff3fa4}.rarity-purple{--rc:#a855f7}.rarity-blue{--rc:#4b69ff}.rarity-goluboy{--rc:#75bdec}

.aw-coin{width:16px;height:16px;flex-shrink:0;vertical-align:-3px}

/* ── hero ── */
.case-hero{position:relative;width:100%;z-index:0;isolation:isolate;overflow:hidden;
  background:radial-gradient(800px 340px at 50% 0,rgba(229,53,74,.07),transparent 70%),var(--c-bg)}
.case-bg-photo{position:absolute;top:0;left:0;right:0;height:400px;z-index:-1;overflow:hidden;pointer-events:none;user-select:none}
.case-bg-photo-glow{display:none}
.case-bg-photo img{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%) scale(1.3);width:100%;max-width:620px;height:auto;
  filter:blur(28px) brightness(.45) saturate(1.1);opacity:.5}
.case-bg-photo img.img-failed{display:none}
.case-bg-photo::after{content:"";position:absolute;inset:0;
  background:linear-gradient(180deg,rgba(12,13,17,.2) 0%,rgba(12,13,17,.7) 60%,var(--c-bg) 100%)}
.case-side-decor{position:absolute;top:0;bottom:8px;width:clamp(90px,15vw,260px);display:flex;align-items:flex-end;z-index:0;pointer-events:none;user-select:none}
.case-side-decor.left{left:-50px;justify-content:flex-start}
.case-side-decor.right{right:-50px;justify-content:flex-end}
.case-side-decor-img{max-width:100%;max-height:100%;object-fit:contain;object-position:bottom;opacity:.55}
@media(max-width:1180px){.case-side-decor{display:none}}

.case-view-wrapper{width:100%;max-width:1200px;margin:0 auto;padding:24px 24px;position:relative;z-index:1;box-sizing:border-box}
.case-view-wrapper.flat{padding-top:0;padding-bottom:0}

/* ── шапка кейса ── */
.case-header{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:18px}
.case-header-left{display:flex;align-items:center;gap:12px;min-width:0}
.case-header-right{display:flex;align-items:center;gap:8px;flex-shrink:0}
.back-btn,.fav-btn,.sound-toggle-btn{width:46px;height:46px;border-radius:14px;display:flex;align-items:center;justify-content:center;
  color:#b9bfce;cursor:pointer;flex-shrink:0;text-decoration:none;transition:border-color .2s,background .2s,color .2s;border:0;padding:0}
.back-btn,.fav-btn{background:var(--c-panel);border:1px solid var(--c-line)}
.back-btn:hover,.fav-btn:hover{border-color:var(--c-line2);color:#fff}
.back-btn svg,.fav-btn svg,.sound-toggle-btn svg{width:20px;height:20px}
.fav-btn.is-on{color:var(--c-red2);border-color:rgba(229,53,74,.4)}
.fav-btn.is-on svg{fill:currentColor}
.case-title{margin:0;font-size:28px;font-weight:800;letter-spacing:-.4px;color:var(--c-text);line-height:1.15;min-width:0;display:flex;align-items:center;flex-wrap:wrap;gap:10px}
.case-title-promo-badge{display:inline-flex;align-items:center;padding:5px 12px;border-radius:999px;font-size:11px;font-weight:800;letter-spacing:.5px;text-transform:uppercase;
  color:#ff9aa3;background:rgba(229,53,74,.12);border:1px solid rgba(229,53,74,.3)}

/* звук */
.sound-ctl{display:flex;align-items:center;height:46px;border-radius:14px;background:var(--c-panel);border:1px solid var(--c-line);transition:border-color .2s}
.sound-ctl:hover{border-color:var(--c-line2)}
.sound-toggle-btn{background:transparent;height:44px;width:44px;border-radius:13px}
.sound-toggle-btn:hover{color:#fff}
.sound-toggle-btn.muted{color:var(--c-red2)}
.sound-ctl .vol{-webkit-appearance:none;appearance:none;width:0;opacity:0;margin:0;height:4px;border-radius:4px;outline:none;cursor:pointer;
  background:linear-gradient(90deg,var(--c-red) var(--v,70%),rgba(255,255,255,.12) var(--v,70%));transition:width .25s,opacity .2s,margin .25s}
.sound-ctl:hover .vol,.sound-ctl:focus-within .vol{width:84px;opacity:1;margin:0 14px 0 2px}
.sound-ctl.muted .vol{filter:grayscale(1);opacity:.5}
.sound-ctl .vol::-webkit-slider-thumb{-webkit-appearance:none;width:14px;height:14px;border-radius:50%;background:#fff}
.sound-ctl .vol::-moz-range-thumb{width:14px;height:14px;border:0;border-radius:50%;background:#fff}

/* баннеры */
.free-spin-banner,.promo-case-banner{display:flex;align-items:center;gap:10px;flex-wrap:wrap;border-radius:14px;padding:13px 16px;margin-bottom:14px;font-weight:700;font-size:14px}
.free-spin-banner{background:rgba(74,222,128,.07);border:1px solid rgba(74,222,128,.25);color:var(--c-green)}
.promo-case-banner{background:rgba(234,166,63,.07);border:1px solid rgba(234,166,63,.26);color:#f1d6a4}
.free-spin-banner>svg,.promo-case-banner>svg{width:20px;height:20px;flex-shrink:0}
.promo-case-banner>svg{color:var(--c-gold)}
.promo-old{color:var(--c-muted);text-decoration:line-through;font-weight:600}
.promo-new{color:#fff;font-weight:800;display:inline-flex;align-items:center;gap:4px}

/* ── РУЛЕТКА ── */
.case-wrapper{position:relative;width:100%;height:250px;overflow:hidden;border-radius:22px;background:var(--c-panel);border:1px solid var(--c-line)}
.case-preview{position:relative;z-index:12;width:100%;height:100%;display:flex;align-items:center;justify-content:center;transition:opacity .3s,transform .3s}
.case-hero-glow{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:260px;height:260px;border-radius:50%;
  background:radial-gradient(circle,rgba(229,53,74,.14),transparent 70%);z-index:1;pointer-events:none}
.case-preview img{position:relative;z-index:2;max-width:210px;max-height:210px;filter:drop-shadow(0 18px 26px rgba(0,0,0,.5))}
.case-preview.hidden{opacity:0;transform:scale(.9);pointer-events:none}
.roulette-wrapper{position:absolute;inset:0;z-index:5}
.case-wrapper-fade-left,.case-wrapper-fade-right{position:absolute;top:0;bottom:0;width:120px;z-index:8;pointer-events:none}
.case-wrapper-fade-left{left:0;background:linear-gradient(90deg,#14151b 0%,rgba(20,21,27,.8) 40%,transparent 100%)}
.case-wrapper-fade-right{right:0;background:linear-gradient(270deg,#14151b 0%,rgba(20,21,27,.8) 40%,transparent 100%)}

.roulette-pointer-line,.mini-pointer-line{position:absolute;top:0;bottom:0;left:50%;width:2px;margin-left:-1px;z-index:19;pointer-events:none;opacity:.9;
  background:linear-gradient(180deg,rgba(229,53,74,0),var(--c-red) 18%,var(--c-red) 82%,rgba(229,53,74,0));transition:opacity .3s}
.roulette-pointer-top,.roulette-pointer-bottom,.mini-roulette-pointer-top,.mini-roulette-pointer-bottom{position:absolute;left:50%;margin-left:-9px;width:0;height:0;z-index:20;pointer-events:none;
  border-left:9px solid transparent;border-right:9px solid transparent}
.roulette-pointer-top,.mini-roulette-pointer-top{top:0;border-top:14px solid var(--c-red);transform-origin:50% 0}
.roulette-pointer-bottom,.mini-roulette-pointer-bottom{bottom:0;border-bottom:14px solid var(--c-red);transform-origin:50% 100%}
.case-preview:not(.hidden)~.roulette-pointer-line,
.case-preview:not(.hidden)~.roulette-pointer-top,
.case-preview:not(.hidden)~.roulette-pointer-bottom{opacity:0}

.tape,.mini-tape{display:flex;align-items:center;height:100%;will-change:transform;backface-visibility:hidden}
.tape{opacity:.5;transition:opacity .4s}
.tape.tape-bright{opacity:1}

.tape-item{width:176px;min-width:176px;height:200px;margin:0 5px;border-radius:16px;padding:12px 10px 10px;display:flex;flex-direction:column;align-items:center;justify-content:center;
  flex-shrink:0;position:relative;overflow:hidden;border:1px solid var(--c-line);
  background:radial-gradient(120% 70% at 50% 120%,color-mix(in srgb,var(--rc) 20%,transparent),transparent 62%),linear-gradient(180deg,#1c222d,#151a23);
  transition:opacity .35s,transform .35s,box-shadow .35s,border-color .35s}
.tape-item::before{content:"";position:absolute;left:24%;right:24%;bottom:0;height:3px;border-radius:3px 3px 0 0;background:var(--rc)}
.tape-item .item-bg-logo{position:absolute;top:50%;left:50%;width:120px;height:120px;transform:translate(-50%,-55%);opacity:.04;object-fit:contain;pointer-events:none}
.tape-item img.item-skin{position:relative;z-index:1;width:100%;max-width:150px;height:112px;object-fit:contain;margin-bottom:6px;filter:drop-shadow(0 8px 12px rgba(0,0,0,.45))}
.item-card-name{position:relative;z-index:1;font-size:12px;font-weight:700;color:#e8ebf2;text-align:center;line-height:1.25;max-width:100%;
  overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}
.item-card-wear{position:relative;z-index:1;font-size:10px;font-weight:700;color:var(--c-muted);text-transform:uppercase;letter-spacing:.4px;margin-bottom:2px}
.tape.has-winner .tape-item,.mini-tape.has-winner .tape-item{opacity:.3}
.tape.has-winner .tape-item.is-winner,.mini-tape.has-winner .tape-item.is-winner{opacity:1;transform:scale(1.04);border-color:var(--rc);
  box-shadow:0 0 0 1px var(--rc),0 14px 34px rgba(0,0,0,.4)}

.win-flash{position:absolute;inset:0;z-index:15;pointer-events:none;opacity:0;
  background:radial-gradient(50% 85% at 50% 50%,color-mix(in srgb,var(--rc,#fff) 26%,transparent),transparent 70%)}
.win-flash.go{animation:awFlash .8s ease-out}
@keyframes awFlash{0%{opacity:0}20%{opacity:1}100%{opacity:0}}

/* недостаточно средств (на рулетке) */
.balance-warning-row{position:absolute;left:0;right:0;bottom:16px;z-index:25;display:flex;justify-content:center;padding:0 16px;pointer-events:none}
.balance-warning{display:flex;flex-direction:column;align-items:center;gap:2px;padding:10px 20px;border-radius:14px;text-align:center;
  background:rgba(14,18,24,.92);border:1px solid rgba(229,53,74,.3)}
.balance-warning-title{font-weight:800;font-size:14px;color:#fff;display:flex;align-items:center;gap:6px;flex-wrap:wrap;justify-content:center}
.balance-warning-text{font-size:12px;color:var(--c-muted)}

/* ── мульти ── */
#multiRouletteContainer{display:none;flex-wrap:wrap;justify-content:center;gap:12px;width:100%;align-items:flex-start}
#multiRouletteContainer.visible{display:flex}
.mini-roulette-col{min-width:0;display:flex;flex-direction:column;gap:8px}
#multiRouletteContainer.mc-count-2 .mini-roulette-col,#multiRouletteContainer.mc-count-3 .mini-roulette-col{flex:1}
#multiRouletteContainer.mc-count-4 .mini-roulette-col,#multiRouletteContainer.mc-count-5 .mini-roulette-col{flex:0 1 calc(33.333% - 8px);max-width:calc(33.333% - 8px)}
.mini-roulette{position:relative;width:100%;height:210px;overflow:hidden;border-radius:18px;background:var(--c-panel);border:1px solid var(--c-line)}
.mini-roulette-fade-left,.mini-roulette-fade-right{position:absolute;top:0;bottom:0;width:56px;z-index:8;pointer-events:none}
.mini-roulette-fade-left{left:0;background:linear-gradient(90deg,#14151b,transparent)}
.mini-roulette-fade-right{right:0;background:linear-gradient(270deg,#14151b,transparent)}
.mini-roulette .tape-item{width:140px;min-width:140px;height:176px;margin:0 4px;padding:10px 8px 9px;border-radius:14px}
.mini-roulette .tape-item img.item-skin{max-width:128px;height:96px}
.mini-roulette .tape-item .item-bg-logo{width:100px;height:100px}
.mini-roulette .item-card-name{font-size:11px}
.mini-lane-sell{display:flex;align-items:center;justify-content:center;gap:6px;width:100%;border-radius:12px;padding:11px 8px;font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.3px;cursor:pointer;
  background:var(--c-panel);border:1px solid color-mix(in srgb,var(--rc) 40%,transparent);color:#fff;transition:background .2s,transform .15s;font-family:inherit;animation:awRise .35s both}
.mini-lane-sell:hover:not(:disabled){background:color-mix(in srgb,var(--rc) 14%,var(--c-panel))}
.mini-lane-sell:disabled{opacity:.5;cursor:default}

/* ── управление ── */
.controls-row{display:flex;align-items:center;justify-content:center;gap:12px;margin-top:6px;flex-wrap:wrap;width:100%;box-sizing:border-box;transition:opacity .2s,transform .2s}
.controls-row.aw-controls-leaving{opacity:0;transform:translateY(6px)}
.controls-row.aw-controls-hidden{display:none}
.count-select{display:flex;gap:4px;padding:4px;border-radius:16px;background:var(--c-panel);border:1px solid var(--c-line)}
.count-select button{min-width:48px;height:46px;border:0;border-radius:12px;background:transparent;color:var(--c-muted);font-weight:800;font-size:14px;cursor:pointer;font-family:inherit;transition:background .2s,color .2s,transform .15s}
.count-select button:hover:not(:disabled){color:#fff}
.count-select button.active{background:var(--c-red);color:#fff}
.count-select button:active{transform:scale(.95)}
.count-select button:disabled{opacity:.5;cursor:not-allowed}

.spin-btn{display:inline-flex;align-items:center;justify-content:center;gap:10px;height:56px;padding:0 38px;border:0;border-radius:14px;
  font-family:inherit;font-weight:800;font-size:15px;letter-spacing:.6px;text-transform:uppercase;color:#fff;cursor:pointer;
  background:var(--c-red);transition:background .2s,transform .15s}
.spin-btn:hover:not(:disabled){background:var(--c-red2)}
.spin-btn:active:not(:disabled){transform:scale(.98)}
.spin-btn:disabled{opacity:.55;cursor:not-allowed}
.spin-btn svg{width:20px;height:20px}
.spin-btn .aw-coin{width:20px;height:20px}
.free-spin-btn{background:var(--c-green);color:#06240f}
.free-spin-btn:hover:not(:disabled){background:#62e592}

.fast-toggle-btn{display:inline-flex;align-items:center;gap:12px;height:56px;padding:0 18px;border-radius:14px;background:var(--c-panel);border:1px solid var(--c-line);color:#a6adbd;
  font-family:inherit;font-weight:800;font-size:13px;letter-spacing:.5px;cursor:pointer;transition:border-color .2s,color .2s,background .2s}
.fast-toggle-btn:hover:not(:disabled){color:#fff;border-color:var(--c-line2)}
.fast-toggle-label{display:inline-flex;align-items:center;gap:8px}
.fast-toggle-bolt{width:18px;height:18px}
.fast-switch{position:relative;width:40px;height:22px;border-radius:22px;background:rgba(255,255,255,.1);transition:background .25s;flex-shrink:0}
.fast-switch-knob{position:absolute;top:3px;left:3px;width:16px;height:16px;border-radius:50%;background:#fff;transition:transform .25s cubic-bezier(.3,1.4,.5,1)}
.fast-switch-glow{display:none}
.fast-toggle-btn.fast-active{color:#fff;border-color:rgba(229,53,74,.45)}
.fast-toggle-btn.fast-active .fast-switch{background:var(--c-red)}
.fast-toggle-btn.fast-active .fast-switch-knob{transform:translateX(18px)}
.fast-toggle-btn.fast-active .fast-toggle-bolt{color:var(--c-gold);fill:var(--c-gold)}
.fast-toggle-btn:disabled{opacity:.5;cursor:not-allowed}

.deposit-btn,.insufficient-deposit-btn{display:inline-flex;align-items:center;justify-content:center;gap:10px;height:56px;padding:0 34px;border-radius:14px;background:var(--c-gold);color:#1b1406!important;text-decoration:none!important;
  font-weight:800;font-size:14px;letter-spacing:.5px;text-transform:uppercase;transition:filter .2s,transform .15s}
.deposit-btn:hover,.insufficient-deposit-btn:hover{filter:brightness(1.08)}
.deposit-btn svg,.insufficient-deposit-btn svg{width:20px;height:20px;stroke:#1b1406}

#insufficientFunds{display:none;flex-direction:column;align-items:center;gap:12px;margin-top:14px;width:100%}
#insufficientFunds.visible{display:flex}
.insufficient-banner{padding:12px 22px;border-radius:14px;background:rgba(229,53,74,.07);border:1px solid rgba(229,53,74,.26);text-align:center}
.insufficient-banner-title{font-weight:800;color:#fff;display:flex;align-items:center;gap:6px;justify-content:center;flex-wrap:wrap}
.insufficient-banner-text{font-size:12px;color:var(--c-muted);margin-top:2px}

/* ── НЕ АВТОРИЗОВАН ── */
.auth-required-block{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:14px;width:100%;max-width:480px;margin:6px auto 0;text-align:center;box-sizing:border-box}
.auth-required-banner{display:flex;flex-direction:column;align-items:center;gap:8px;width:100%;box-sizing:border-box;padding:22px 24px;border-radius:20px;text-align:center;
  background:linear-gradient(165deg,#1b212c 0%,#151a23 70%);border:1px solid var(--c-line)}
.auth-lock{width:46px;height:46px;border-radius:14px;display:flex;align-items:center;justify-content:center;background:rgba(229,53,74,.10);border:1px solid rgba(229,53,74,.24);color:var(--c-red2);margin-bottom:2px}
.auth-lock svg{width:22px;height:22px}
.auth-required-title{font-size:16px;font-weight:800;color:#fff}
.auth-required-sub{font-size:13.5px;color:var(--c-muted);line-height:1.45}
a.login-btn,a.login-btn:link,a.login-btn:visited,a.login-btn:hover,a.login-btn:active{display:inline-flex;align-items:center;justify-content:center;height:54px;padding:0 64px;border:0;border-radius:14px;
  background:var(--c-red);color:#fff!important;font-weight:800;font-size:14px;letter-spacing:.6px;text-transform:uppercase;text-decoration:none!important;cursor:pointer;transition:background .2s,transform .15s}
a.login-btn:hover{background:var(--c-red2)}

/* ── результат ── */
#inlineResultArea{display:flex;flex-direction:column;align-items:center;gap:12px;width:100%}
.res-meta{display:flex;align-items:center;justify-content:center;flex-wrap:wrap;gap:10px;padding:10px 18px;border-radius:14px;max-width:100%;box-sizing:border-box;
  background:var(--c-panel);border:1px solid color-mix(in srgb,var(--rc) 38%,transparent);animation:awRise .4s both}
.res-dot{width:9px;height:9px;border-radius:50%;background:var(--rc);flex-shrink:0}
.res-name{font-weight:800;font-size:14px;color:#fff;text-align:center}
.res-price{display:inline-flex;align-items:center;gap:5px;font-weight:800;font-size:14px;color:#fff}
.roulette-inline-actions{display:flex;justify-content:center;flex-wrap:wrap;gap:12px;width:100%;animation:awRise .4s .05s both}
.btn-retry-compact,.btn-sell-compact{display:inline-flex;align-items:center;justify-content:center;gap:8px;height:52px;padding:0 28px;border-radius:14px;font-family:inherit;font-weight:800;font-size:13px;letter-spacing:.4px;text-transform:uppercase;cursor:pointer;transition:background .2s,border-color .2s,transform .15s}
.btn-retry-compact{background:var(--c-panel);border:1px solid var(--c-line);color:#d3d7e3}
.btn-retry-compact:hover{border-color:var(--c-line2);color:#fff}
.btn-sell-compact{border:0;color:#fff;background:var(--c-red)}
.btn-sell-compact:hover:not(:disabled){background:var(--c-red2)}
.btn-sell-compact:disabled{opacity:.6;cursor:default}
.btn-retry-compact:active,.btn-sell-compact:active:not(:disabled){transform:scale(.98)}
.btn-retry-compact svg{width:16px;height:16px}
.error-result{margin:10px auto 0;max-width:560px;padding:14px 20px;border-radius:14px;background:rgba(229,53,74,.09);border:1px solid rgba(229,53,74,.3);color:#ffc4ca;font-weight:700;text-align:center}
@keyframes awRise{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}

/* toast */
#toast-notification{position:fixed;top:20px;right:20px;max-width:calc(100vw - 40px);padding:13px 18px;background:rgba(20,21,27,.97);border:1px solid var(--c-line2);color:#fff;
  border-radius:14px;z-index:9999;box-shadow:0 14px 40px rgba(0,0,0,.5);display:flex;align-items:center;gap:10px;font-weight:700;font-size:14px;
  transition:opacity .3s,transform .3s;opacity:0;transform:translateY(-12px)}
#toast-notification.show{opacity:1;transform:none}

/* ── содержимое ── */
.case-contents{margin:40px auto 0;width:100%;max-width:1200px;padding:0 24px 40px;position:relative;z-index:1;box-sizing:border-box}
.case-contents-title{display:flex;align-items:center;gap:10px;font-size:20px;font-weight:800;color:var(--c-text);margin-bottom:18px}
.case-contents-count{display:inline-flex;align-items:center;height:24px;padding:0 10px;border-radius:999px;font-size:12px;font-weight:800;color:var(--c-muted);background:var(--c-panel2);border:1px solid var(--c-line)}
.items-grid{display:grid;grid-template-columns:repeat(6,1fr);gap:12px}
.item-card{position:relative;overflow:hidden;border-radius:18px;padding:34px 10px 12px;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;min-height:206px;
  background:radial-gradient(120% 70% at 50% 120%,color-mix(in srgb,var(--rc) 18%,transparent),transparent 62%),linear-gradient(180deg,#1b212c,#151a23);
  border:1px solid var(--c-line);transition:transform .2s,border-color .2s;animation:awRise .45s both;animation-delay:calc(var(--i,0)*24ms)}
.item-card::after{content:"";position:absolute;left:26%;right:26%;bottom:0;height:3px;border-radius:3px 3px 0 0;background:var(--rc)}
.item-card:hover{transform:translateY(-3px);border-color:var(--c-line2)}
.item-glow{display:none}
.item-card .item-bg-logo{position:absolute;top:46%;left:50%;width:110px;height:110px;transform:translate(-50%,-50%);opacity:.04;object-fit:contain;pointer-events:none}
.item-chance{position:absolute;top:10px;left:10px;font-size:10px;font-weight:800;color:var(--c-muted);padding:3px 7px;border-radius:8px;background:rgba(255,255,255,.05)}
.item-card-price-top{position:absolute;top:10px;right:10px;display:inline-flex;align-items:center;gap:4px;font-size:11px;font-weight:800;color:#fff;padding:3px 8px;border-radius:8px;background:rgba(0,0,0,.3)}
.item-card-price-top .aw-coin{width:13px;height:13px;vertical-align:-2px}
.item-card-price-top.no-price{color:var(--c-muted)}
.item-card img.item-skin{position:relative;z-index:1;width:100%;max-width:140px;height:96px;object-fit:contain;margin-bottom:8px;transition:transform .25s;filter:drop-shadow(0 8px 12px rgba(0,0,0,.45))}
.item-card:hover img.item-skin{transform:scale(1.06)}

.stattrak-badge{display:inline-flex;width:15px;height:15px;align-items:center;justify-content:center;vertical-align:-3px;margin-right:3px;background:none;padding:0;border:0}
.stattrak-badge img{display:block;width:15px;height:15px;object-fit:contain}

@media(max-width:1200px){.items-grid{grid-template-columns:repeat(5,1fr)}}
@media(max-width:960px){.items-grid{grid-template-columns:repeat(4,1fr)}}
@media(hover:none){.sound-ctl .vol{display:none}.item-card:hover{transform:none}.item-card:hover img.item-skin{transform:none}}

/* ── мобильная версия ── */
@media(max-width:720px){
  .case-view-wrapper{padding:16px 14px}
  .case-header{margin-bottom:14px}
  .case-header-left{gap:10px}
  .case-title{font-size:21px;letter-spacing:-.2px}
  .back-btn,.fav-btn,.sound-ctl{height:42px}
  .back-btn,.fav-btn,.sound-toggle-btn{width:42px;border-radius:12px}
  .sound-toggle-btn{height:40px;width:40px}
  .case-header-right{gap:8px}
  .case-bg-photo{height:280px}
  .case-bg-photo img{max-width:340px}
  .case-wrapper{height:200px;border-radius:18px}
  .case-preview img{max-width:150px;max-height:150px}
  .case-hero-glow{width:190px;height:190px}
  .case-wrapper-fade-left,.case-wrapper-fade-right{width:56px}
  .tape-item{width:128px;min-width:128px;height:160px;margin:0 4px;padding:9px 7px 8px;border-radius:13px}
  .tape-item img.item-skin{max-width:108px;height:82px}
  .tape-item .item-bg-logo{width:84px;height:84px}
  .item-card-name{font-size:11px}
  /* на телефоне всегда по две рулетки в ряду, лишняя — по центру следующего ряда */
  #multiRouletteContainer{gap:8px}
  #multiRouletteContainer .mini-roulette-col,
  #multiRouletteContainer.mc-count-2 .mini-roulette-col,#multiRouletteContainer.mc-count-3 .mini-roulette-col,
  #multiRouletteContainer.mc-count-4 .mini-roulette-col,#multiRouletteContainer.mc-count-5 .mini-roulette-col{flex:0 0 calc(50% - 4px);max-width:calc(50% - 4px)}
  .mini-roulette{height:158px;border-radius:14px}
  .mini-roulette .tape-item{width:108px;min-width:108px;height:136px;margin:0 3px;padding:8px 6px 7px;border-radius:12px}
  .mini-roulette .tape-item img.item-skin{max-width:92px;height:66px;margin-bottom:3px}
  .mini-roulette .tape-item .item-bg-logo{width:76px;height:76px}
  .mini-roulette .item-card-name{font-size:10px;-webkit-line-clamp:1}
  .mini-roulette-fade-left,.mini-roulette-fade-right{width:32px}
  .mini-lane-sell{font-size:10px;padding:10px 4px;gap:4px;border-radius:10px}
  .mini-lane-sell .aw-coin{width:12px;height:12px}
  .controls-row{gap:10px}
  .count-select{width:100%;justify-content:space-between}
  .count-select button{flex:1;min-width:0}
  .spin-btn,.deposit-btn{width:100%;height:56px;padding:0 20px}
  .fast-toggle-btn{width:100%;justify-content:space-between;height:52px}
  .free-spin-banner,.promo-case-banner{font-size:13px;padding:11px 14px}
  .auth-required-block{max-width:100%}
  .auth-required-banner{padding:18px 16px}
  a.login-btn{width:100%;padding:0 20px}
  .btn-retry-compact,.btn-sell-compact{flex:1 1 100%;width:100%;height:50px}
  .res-meta{width:100%}
  .case-contents{padding:0 14px 28px;margin-top:30px}
  .case-contents-title{font-size:18px}
  .items-grid{grid-template-columns:repeat(3,1fr);gap:8px}
  .item-card{min-height:158px;padding:28px 6px 9px;border-radius:14px}
  .item-card img.item-skin{max-width:96px;height:64px}
  .item-card .item-bg-logo{width:80px;height:80px}
  .item-chance,.item-card-price-top{font-size:9px;top:7px;padding:2px 5px}
  .item-chance{left:7px}.item-card-price-top{right:7px}
  #toast-notification{left:14px;right:14px;top:14px}
}
@media(max-width:380px){.items-grid{grid-template-columns:repeat(2,1fr)}}
@media(prefers-reduced-motion:reduce){
  .item-card,.res-meta,.roulette-inline-actions,.win-flash.go{animation:none}
}
</style>

<style id="aw-case-site">
/* ───── стиль сайта: ровные ячейки, редкость короткой полоской ───── */
.case-title{font-size:24px}
.case-title-promo-badge{border-radius:8px;padding:4px 9px;font-size:10px}
.case-wrapper{border-radius:18px;background:radial-gradient(420px 200px at 50% 0,rgba(229,53,74,.12),transparent 70%),var(--c-panel)}

.tape-item,.mini-roulette .tape-item{background:#16171e;border:1px solid var(--c-line);border-radius:14px}
.tape-item::before{left:50%;right:auto;width:40px;margin-left:-20px}
.item-card-wear{color:#737788}

.spin-btn,.deposit-btn,.insufficient-deposit-btn,.btn-retry-compact,.btn-sell-compact{border-radius:13px;letter-spacing:.3px}
.spin-btn,.btn-sell-compact{box-shadow:inset 0 -2px 0 rgba(0,0,0,.22)}
.deposit-btn,.insufficient-deposit-btn{box-shadow:inset 0 -2px 0 rgba(120,65,0,.35)}
.count-select{border-radius:14px}
.count-select button{border-radius:10px}
.fast-toggle-btn{border-radius:13px}
.res-meta{border-color:var(--c-line)}
.res-price{color:var(--c-gold)}
.mini-lane-sell{background:var(--c-panel2);border:1px solid var(--c-line2)}
.mini-lane-sell:hover:not(:disabled){background:var(--c-red);border-color:var(--c-red)}
.auth-required-banner{background:var(--c-panel);border-radius:18px}

.case-contents-title{justify-content:space-between;padding:14px 18px;margin-bottom:10px;border-radius:16px;background:var(--c-panel);border:1px solid var(--c-line);font-size:14px}
.case-contents-count{height:26px;border:0;border-radius:9px;background:#252834;color:#fff}
.items-grid{grid-template-columns:repeat(auto-fill,minmax(172px,1fr));gap:10px}
.item-card{justify-content:flex-start;min-height:0;padding:38px 10px 13px;border-radius:14px;background:#16171e}
.item-card::after{left:50%;right:auto;width:40px;margin-left:-20px}
.item-card img.item-skin{max-width:100%;height:88px;margin:0}
.item-card .item-card-name,.item-card .item-card-sub{display:block;width:100%;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;line-height:1.35;text-align:center}
.item-card .item-card-name{margin-top:10px}
.item-card-sub{position:relative;z-index:1;min-height:15px;font-size:11px;font-weight:600;color:#737788}
.item-card .item-card-wear{margin:2px 0 0}
.item-card-price{display:flex;align-items:center;gap:5px;margin-top:8px;font-size:13px;font-weight:800;color:var(--c-gold);font-variant-numeric:tabular-nums}
.item-card-price .aw-coin{width:13px;height:13px;vertical-align:0}
.item-card-price.no-price{color:var(--c-muted);font-size:11px}
.item-chance{background:#232530;font-variant-numeric:tabular-nums}

/* ───── уведомления ───── */
#toast-notification{align-items:center;gap:12px;min-width:240px;box-sizing:border-box;padding:12px 16px 12px 12px;border-radius:14px;background:#1c1e27;border:1px solid #2c2f3b;font-size:13px;line-height:1.4;pointer-events:none}
.aw-toast-ico{width:32px;height:32px;flex:0 0 32px;display:flex;align-items:center;justify-content:center;border-radius:10px;background:rgba(85,217,145,.15);color:#55d991}
.aw-toast-ico svg{width:17px;height:17px}
#toast-notification.is-error .aw-toast-ico{background:rgba(229,53,74,.16);color:#ff7b8d}

@media(max-width:720px){
  .case-title{font-size:19px}
  .items-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
  .item-card{min-height:0;padding:34px 8px 12px}
  .item-card img.item-skin{max-width:100%;height:74px}
  .case-contents-title{font-size:13px;padding:12px 14px}
}
/* только Telegram: уведомления опускаем под шапку, чтобы ничего не перекрывали */
html.aw-tg #toast-notification,
html.aw-tg .tr-toast,
html.aw-tg .avatar-toast,
html.aw-tg .upg-toast-stack{
  top:calc(var(--aw-tg-top,max(80px,calc(env(safe-area-inset-top,0px) + 48px))) + var(--hdr,60px))!important;
}
</style>

<div class="case-hero">

  <div class="case-bg-photo">
    <div class="case-bg-photo-glow"></div>
    <img src="<?= htmlspecialchars($case['image']) ?>" alt="" onerror="this.classList.add('img-failed')">
  </div>

  <div class="case-side-decor left">
    <img class="case-side-decor-img" src="<?= htmlspecialchars($sideImgLeft) ?>" alt="" onerror="this.parentElement.style.display='none'">
  </div>
  <div class="case-side-decor right">
    <img class="case-side-decor-img" src="<?= htmlspecialchars($sideImgRight) ?>" alt="" onerror="this.parentElement.style.display='none'">
  </div>

  <div class="case-view-wrapper">

    <div class="case-header">
      <div class="case-header-left">
        <a href="javascript:history.back()" class="back-btn" aria-label="Назад">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"></polyline></svg>
        </a>
        <h1 class="case-title">
          <?= htmlspecialchars($case['name']) ?>
          <?php if ($isPromo): ?><span class="case-title-promo-badge">Акция</span><?php endif; ?>
        </h1>
      </div>
      <div class="case-header-right">
        <div class="sound-ctl" id="soundCtl">
          <button class="sound-toggle-btn" id="soundToggleBtn" type="button" onclick="toggleSound()" aria-label="Звук">
            <svg id="iconSoundOn" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><path d="M15.54 8.46a5 5 0 0 1 0 7.07"></path><path d="M19.07 4.93a10 10 0 0 1 0 14.14"></path></svg>
            <svg id="iconSoundOff" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:none"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><line x1="23" y1="9" x2="17" y2="15"></line><line x1="17" y1="9" x2="23" y2="15"></line></svg>
          </button>
          <input class="vol" id="soundVol" type="range" min="0" max="100" step="1" value="70" aria-label="Громкость">
        </div>
        <button class="fav-btn" id="favBtn" type="button" aria-label="В избранное">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
        </button>
      </div>
    </div>

    <?php if ($hasFreeSpin): ?>
    <div class="free-spin-banner">
      <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12v10H4V12"/><path d="M2 7h20v5H2z"/><path d="M12 22V7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg>
      У вас есть бесплатное открытие этого кейса по промокоду!
    </div>
    <?php elseif ($isPromo): ?>
    <div class="promo-case-banner">
      <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.42 4.58a5.4 5.4 0 0 0-7.65 0l-.77.78-.77-.78a5.4 5.4 0 0 0-7.65 7.65l8.42 8.42 8.42-8.42a5.4 5.4 0 0 0 0-7.65z"/></svg>
      На этот кейс действует акция:
      <span class="promo-old"><?= number_format($promoOld, 2, '.', '') ?></span>
      <span class="promo-new"><?= number_format($promoPrice, 2, '.', '') ?> <?= $coin ?></span>
    </div>
    <?php endif; ?>

    <!-- ОДИНОЧНАЯ РУЛЕТКА -->
    <div class="case-wrapper" id="singleWrapper">
      <div id="rouletteWrapper" class="roulette-wrapper active">
        <div id="tape" class="tape"></div>
      </div>
      <div class="case-wrapper-fade-left"></div>
      <div class="case-wrapper-fade-right"></div>
      <div class="win-flash" id="winFlash"></div>
      <div id="casePreview" class="case-preview">
        <div class="case-hero-glow"></div>
        <img src="<?= htmlspecialchars($case['image']) ?>" alt="<?= htmlspecialchars($case['name']) ?>">
      </div>
      <div class="roulette-pointer-top" id="ptrTop"></div>
      <div class="roulette-pointer-bottom"></div>
      <div class="roulette-pointer-line"></div>
      <?php if ($is_logged && $notEnoughMoney): ?>
      <div class="balance-warning-row">
        <div class="balance-warning">
          <div class="balance-warning-title"><?= number_format($effectivePrice, 2, '.', '') ?> <?= $coin ?> — НЕ ХВАТАЕТ <?= number_format($needMoney, 2, '.', '') ?> <?= $coin ?></div>
          <div class="balance-warning-text">Недостаточно средств для открытия кейса</div>
        </div>
      </div>
      <?php endif; ?>
    </div>

    <!-- МУЛЬТИ РУЛЕТКИ -->
    <div id="multiRouletteContainer"></div>

    <!-- Результат прямо под рулеткой -->
    <div id="inlineResultArea" style="margin-top:14px"></div>

  </div><!-- /.case-view-wrapper -->

</div><!-- /.case-hero -->

<div class="case-view-wrapper flat">
  <div class="controls-row" id="controlsRow">
    <?php if ($is_logged): ?>
      <?php if ($hasFreeSpin): ?>
        <button class="spin-btn free-spin-btn" id="spinBtn" type="button" onclick="doSpin(<?= (int)$case['id'] ?>)">
          <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12v10H4V12"/><path d="M2 7h20v5H2z"/><path d="M12 22V7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg>
          ОТКРЫТЬ БЕСПЛАТНО
        </button>
        <button class="fast-toggle-btn" id="fastBtn" type="button" onclick="toggleFast()" aria-pressed="false">
          <span class="fast-toggle-label"><svg class="fast-toggle-bolt" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2 4 14h7l-1 8 9-12h-7l1-8z"></path></svg><span>БЫСТРО</span></span>
          <span class="fast-switch" aria-hidden="true"><span class="fast-switch-knob"></span></span>
        </button>
      <?php else: ?>
        <div class="count-select" id="countSelect">
          <button type="button" class="active" data-count="1">X1</button>
          <button type="button" data-count="2">X2</button>
          <button type="button" data-count="3">X3</button>
          <button type="button" data-count="4">X4</button>
          <button type="button" data-count="5">X5</button>
        </div>

        <?php if (!$notEnoughMoney): ?>
          <button class="spin-btn" id="spinBtn" type="button" onclick="doSpin(<?= (int)$case['id'] ?>)">
            ОТКРЫТЬ ЗА <?= number_format($effectivePrice, 2, '.', '') ?> <?= $coin ?>
          </button>
          <button class="fast-toggle-btn" id="fastBtn" type="button" onclick="toggleFast()" aria-pressed="false">
            <span class="fast-toggle-label"><svg class="fast-toggle-bolt" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2 4 14h7l-1 8 9-12h-7l1-8z"></path></svg><span>БЫСТРО</span></span>
            <span class="fast-switch" aria-hidden="true"><span class="fast-switch-knob"></span></span>
          </button>
        <?php else: ?>
          <a href="/deposit.php" class="deposit-btn">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/></svg>
            ПОПОЛНИТЬ БАЛАНС
          </a>
          <button class="fast-toggle-btn" type="button" disabled aria-pressed="false">
            <span class="fast-toggle-label"><svg class="fast-toggle-bolt" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M13 2 4 14h7l-1 8 9-12h-7l1-8z"></path></svg><span>БЫСТРО</span></span>
            <span class="fast-switch" aria-hidden="true"><span class="fast-switch-knob"></span></span>
          </button>
        <?php endif; ?>
      <?php endif; ?>

    <?php else: ?>
      <div class="auth-required-block">
        <div class="auth-required-banner">
          <span class="auth-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg></span>
          <span class="auth-required-title">Вы не авторизованы</span>
          <span class="auth-required-sub">Чтобы открывать кейсы, войдите в аккаунт</span>
        </div>
        <a href="#" class="login-btn" data-bs-toggle="modal" data-bs-target="#modalLogin">Войти</a>
      </div>
    <?php endif; ?>
  </div>

  <?php if ($is_logged && !$notEnoughMoney && !$hasFreeSpin): ?>
  <div id="insufficientFunds">
    <div class="insufficient-banner">
      <div class="insufficient-banner-title" id="insufficientTitle"></div>
      <div class="insufficient-banner-text">Недостаточно средств для открытия кейса</div>
    </div>
    <a href="/deposit.php" class="insufficient-deposit-btn">
      <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/></svg>
      ПОПОЛНИТЬ БАЛАНС
    </a>
  </div>
  <?php endif; ?>
</div>

<div class="case-contents">
  <div class="case-contents-title">Содержимое кейса <span class="case-contents-count"><?= count($items) ?></span></div>
  <div class="items-grid" id="itemsGrid">
    <?php foreach ($items as $n => $item):
      $rarity   = $item['rarity'] ?? 'blue';
      $hasPrice = !empty($item['price']);
      $wear     = $item['wear'] ?? null;
    ?>
    <div class="item-card rarity-<?= htmlspecialchars($rarity) ?>" style="--i:<?= min((int)$n, 14) ?>">
      <div class="item-chance"><?= number_format((float)($item['chance'] ?? 0), 3) ?>%</div>
      <img class="item-bg-logo" src="/media/logo_st.png" alt="">
      <img class="item-skin" src="<?= htmlspecialchars($item['image']) ?>" alt="<?= htmlspecialchars($item['name']) ?>" loading="lazy">
      <?php $nm = explode(' | ', $item['name'], 2); ?>
      <div class="item-card-name" title="<?= htmlspecialchars($item['name']) ?>"><?= stattrak_badge($item['is_stattrak'] ?? 'no') ?><?= htmlspecialchars($nm[0]) ?></div>
      <div class="item-card-sub"><?= htmlspecialchars($nm[1] ?? '') ?></div>
      <?php if (!empty($wear)): ?><div class="item-card-wear"><?= htmlspecialchars($wear) ?></div><?php endif; ?>
      <div class="item-card-price<?= $hasPrice ? '' : ' no-price' ?>">
        <?php if ($hasPrice): ?><?= number_format($item['price'], 2, '.', ' ') ?> <?= $coin ?><?php else: ?>НЕТ ЦЕНЫ<?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</div>

<script>
<?php
$itemsForJs = array_map(fn($it) => [
  'id'       => (int)$it['id'],
  'name'     => $it['name'],
  'image'    => $it['image'],
  'rarity'   => $it['rarity'] ?? 'blue',
  'price'    => (float)($it['price'] ?? 0),
  'wear'     => $it['wear'] ?? null,
  'stattrak' => (($it['is_stattrak'] ?? 'no') === 'yes'),
], $items);
?>
var caseItems = <?= json_encode($itemsForJs, JSON_UNESCAPED_UNICODE) ?>;
var casePrice = <?= (float)$effectivePrice ?>;
var userBal   = <?= $is_logged ? (float)$balance : 0 ?>;
var CASE_ID   = <?= (int)$id ?>;
var FREE_SPIN_ID = <?= $hasFreeSpin ? (int)$freeSpinId : 0 ?>;
var CURRENT_USERNAME   = <?= json_encode($is_logged ? $login : 'Аноним', JSON_UNESCAPED_UNICODE) ?>;
var CURRENT_CASE_NAME  = <?= json_encode($case['name']  ?? 'Кейс', JSON_UNESCAPED_UNICODE) ?>;
var CURRENT_CASE_IMAGE = <?= json_encode($case['image'] ?? '/media/logo_st.png', JSON_UNESCAPED_UNICODE) ?>;
var SVG_COIN  = <?= json_encode($coin) ?>;
var SVG_RETRY = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/><path d="M16 16h5v5"/></svg>';

var isFast = false;
var soldIds = new Set();
var REDUCED = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
var DUR_SLOW = REDUCED ? 3.2 : 5.4;   // обычное открытие (было 8 c)
var DUR_FAST = REDUCED ? 1.8 : 2.6;   // быстрое открытие (было 4 c)

function gid(id){ return document.getElementById(id); }
function esc(s){ return String(s == null ? '' : s).replace(/[&<>"']/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
function fmt(n){ return Number(n || 0).toLocaleString('ru-RU', {maximumFractionDigits: 2}); }
function rarityOf(it){ return (it && it.rarity) ? it.rarity : 'blue'; }

/* ═══════════════════════════════════════════════════════════
   ЗВУК — Web Audio (без mp3). Вкл/выкл + громкость, всё в localStorage.
   • тик привязан к реальному положению ленты (rAF), громкость тика
     зависит от скорости — на разгоне плотный «треск», в конце редкие мягкие щелчки
   • «вжух» на старте, глухой «тук» при остановке
   • победный перезвон зависит от редкости предмета
═══════════════════════════════════════════════════════════ */
var soundEnabled = (localStorage.getItem('caseSoundEnabled') !== '0');
var soundVol = (function(){ var v = parseFloat(localStorage.getItem('caseSoundVolume')); return isFinite(v) ? Math.min(1, Math.max(0, v)) : 0.7; })();
var AC = null, MASTER = null, NOISE = null;

function audioOn(){ return soundEnabled && soundVol > 0.001; }
function ac(){
  if (!AC) {
    try {
      AC = new (window.AudioContext || window.webkitAudioContext)();
      var comp = AC.createDynamicsCompressor();
      comp.threshold.value = -16; comp.ratio.value = 6; comp.attack.value = .003; comp.release.value = .14;
      MASTER = AC.createGain();
      MASTER.connect(comp); comp.connect(AC.destination);
      var len = AC.sampleRate, buf = AC.createBuffer(1, len, AC.sampleRate), d = buf.getChannelData(0);
      for (var i = 0; i < len; i++) d[i] = Math.random() * 2 - 1;
      NOISE = buf;
      applyVolume();
    } catch (e) { AC = null; }
  }
  if (AC && AC.state === 'suspended') { try { AC.resume(); } catch (e) {} }
  return AC;
}
function applyVolume(){
  if (!AC || !MASTER) return;
  MASTER.gain.setTargetAtTime(soundEnabled ? Math.pow(soundVol, 1.6) : 0, AC.currentTime, .02);
}
function env(g, t, a, peak, d){
  g.gain.setValueAtTime(.0001, t);
  g.gain.exponentialRampToValueAtTime(Math.max(.0002, peak), t + a);
  g.gain.exponentialRampToValueAtTime(.0001, t + a + d);
}
function tone(f, t, d, type, peak, f2){
  var o = AC.createOscillator(), g = AC.createGain();
  o.type = type || 'sine';
  o.frequency.setValueAtTime(f, t);
  if (f2) o.frequency.exponentialRampToValueAtTime(f2, t + d);
  env(g, t, .004, peak, d);
  o.connect(g); g.connect(MASTER);
  o.start(t); o.stop(t + d + .06);
}
function noise(t, d, f, q, peak, f2, ftype){
  var s = AC.createBufferSource(); s.buffer = NOISE; s.loop = true;
  var b = AC.createBiquadFilter(); b.type = ftype || 'bandpass';
  b.frequency.setValueAtTime(f, t);
  if (f2) b.frequency.exponentialRampToValueAtTime(f2, t + d);
  b.Q.value = q;
  var g = AC.createGain(); env(g, t, .005, peak, d);
  s.connect(b); b.connect(g); g.connect(MASTER);
  s.start(t, Math.random() * .5); s.stop(t + d + .06);
}
function bell(f, t, d, peak){
  tone(f, t, d, 'sine', peak);
  tone(f * 2.003, t, d * .6, 'triangle', peak * .35);
}

var lastTickAt = 0;
function sfxTick(inten, n){
  if (!audioOn()) return;
  var now = performance.now();
  if (now - lastTickAt < 11) return;
  lastTickAt = now;
  var c = ac(); if (!c) return;
  var k = (.3 + .7 * inten) / Math.sqrt(n || 1);
  var t = c.currentTime;
  noise(t, .024, 2300 + Math.random() * 900, 3.2, .42 * k);
  tone(185 + Math.random() * 35, t, .045, 'sine', .32 * k, 92);
}
function sfxClick(){
  if (!audioOn()) return; var c = ac(); if (!c) return; var t = c.currentTime;
  tone(640, t, .06, 'triangle', .16, 380);
}
/* Старт открытия — мягкий звук «замка»: тихий щелчок механизма и глухой ход засова */
function sfxStart(){
  if (!audioOn()) return; var c = ac(); if (!c) return; var t = c.currentTime;
  noise(t, .02, 2400, 4, .1, null, 'bandpass');
  tone(880, t, .03, 'triangle', .05, 620);
  noise(t + .085, .06, 800, .9, .17, 420, 'lowpass');
  tone(235, t + .085, .11, 'sine', .26, 150);
  tone(120, t + .09, .14, 'sine', .12, 80);
}
function sfxLand(){
  if (!audioOn()) return; var c = ac(); if (!c) return; var t = c.currentTime;
  tone(130, t, .24, 'sine', .5, 52);
  noise(t, .1, 700, .8, .18, 200, 'lowpass');
}
var RANK = {gold:3, red:3, pink:2, purple:1};
function rankOf(r){ return RANK[r] || 0; }
function sfxWin(rarity){
  if (!audioOn()) return; var c = ac(); if (!c) return; var t0 = c.currentTime + .02;
  var tier = rankOf(rarity);
  var notes = [[659.25, 880], [523.25, 659.25, 783.99], [523.25, 659.25, 783.99, 1046.5], [392, 523.25, 659.25, 783.99, 1046.5, 1318.5]][tier];
  notes.forEach(function(f, i){ bell(f, t0 + i * .075, .55 + tier * .12, .16); });
  if (tier >= 2) {
    var tail = t0 + notes.length * .075;
    for (var i = 0; i < 4 + tier; i++) tone(1800 + Math.random() * 2200, tail + i * .045, .22, 'sine', .05);
  }
  if (tier >= 3) { tone(98, t0, .6, 'sine', .45, 46); noise(t0, .9, 900, .7, .14, 5200); }
}
function sfxSell(){
  if (!audioOn()) return; var c = ac(); if (!c) return; var t = c.currentTime;
  tone(1318.5, t, .14, 'triangle', .14); tone(1760, t + .08, .3, 'triangle', .14);
}

function applySoundIcon(){
  gid('iconSoundOn').style.display  = soundEnabled ? '' : 'none';
  gid('iconSoundOff').style.display = soundEnabled ? 'none' : '';
  gid('soundToggleBtn').classList.toggle('muted', !soundEnabled);
  gid('soundCtl').classList.toggle('muted', !soundEnabled);
  var v = gid('soundVol'); if (v) { v.value = Math.round(soundVol * 100); v.style.setProperty('--v', Math.round(soundVol * 100) + '%'); }
}
function toggleSound(){
  soundEnabled = !soundEnabled;
  localStorage.setItem('caseSoundEnabled', soundEnabled ? '1' : '0');
  if (soundEnabled && soundVol <= 0.001) { soundVol = .5; localStorage.setItem('caseSoundVolume', '.5'); }
  applySoundIcon();
  ac(); applyVolume();
  if (soundEnabled) sfxClick(); else stopAllTracks();
}
(function(){
  applySoundIcon();
  var v = gid('soundVol'), tt = 0;
  v.addEventListener('input', function(){
    soundVol = (parseInt(v.value, 10) || 0) / 100;
    localStorage.setItem('caseSoundVolume', String(soundVol));
    if (soundVol > 0 && !soundEnabled) { soundEnabled = true; localStorage.setItem('caseSoundEnabled', '1'); }
    applySoundIcon(); ac(); applyVolume();
    clearTimeout(tt); tt = setTimeout(function(){ sfxTick(1, 1); }, 60);
  });
  // iOS/Safari: аудио нужно разбудить внутри жеста
  var unlock = function(){ ac(); document.removeEventListener('pointerdown', unlock); document.removeEventListener('touchstart', unlock); };
  document.addEventListener('pointerdown', unlock, {passive: true});
  document.addEventListener('touchstart', unlock, {passive: true});
})();

/* ── Избранное (локально) ── */
(function(){
  var b = gid('favBtn'), key = 'caseFav_' + CASE_ID;
  if (!b) return;
  if (localStorage.getItem(key) === '1') b.classList.add('is-on');
  b.addEventListener('click', function(){
    var on = !b.classList.contains('is-on');
    b.classList.toggle('is-on', on);
    try { localStorage.setItem(key, on ? '1' : '0'); } catch (e) {}
    sfxClick();
  });
})();

/* ═══════════════════════════════════════════════════════════
   ТРЕКЕР ЛЕНТЫ: один rAF-цикл на все ленты
═══════════════════════════════════════════════════════════ */
function readX(tape){
  var tr = window.getComputedStyle(tape).transform;
  if (!tr || tr === 'none') return 0;
  var m = tr.match(/matrix(?:3d)?\(([^)]+)\)/);
  if (!m) return 0;
  var p = m[1].split(',');
  return parseFloat(p.length === 6 ? p[4] : p[12]) || 0;
}
var tracks = [], trkRaf = 0;
function trkLoop(now){
  for (var i = 0; i < tracks.length; i++) {
    var k = tracks[i];
    var x = -readX(k.tape) + k.center;
    var idx = Math.floor(x / k.itemW);
    if (k.idx === null) { k.idx = idx; k.x = x; k.t = now; continue; }
    if (idx !== k.idx) {
      var dt = Math.max(1, now - k.t);
      var speed = Math.abs(x - k.x) / dt * 1000;
      sfxTick(Math.min(1, speed / 2600), tracks.length);
      flap(k.ptr, speed);
      k.idx = idx;
    }
    k.x = x; k.t = now;
  }
  trkRaf = tracks.length ? requestAnimationFrame(trkLoop) : 0;
}
function trackStart(tape, itemW, center, ptr){
  trackStop(tape);
  tracks.push({tape: tape, itemW: itemW, center: center, ptr: ptr, idx: null, x: 0, t: 0});
  if (!trkRaf) trkRaf = requestAnimationFrame(trkLoop);
}
function trackStop(tape){
  tracks = tracks.filter(function(k){ return k.tape !== tape; });
}
function stopAllTracks(){ tracks = []; }
function flap(ptr, speed){
  if (!ptr || speed > 1700 || !ptr.animate) return;
  ptr.animate([{transform:'rotate(0deg)'},{transform:'rotate(-17deg)'},{transform:'rotate(0deg)'}], {duration: 120, easing: 'ease-out'});
}

/* ═══════════════════════════════════════════════════════════
   ЛЕНТА
═══════════════════════════════════════════════════════════ */
function stBadgeEl(){
  var b = document.createElement('span');
  b.className = 'stattrak-badge';
  b.innerHTML = '<img src="/media/stattrak.png" alt="ST">';
  return b;
}
function createTapeItemEl(item){
  var d = document.createElement('div');
  d.className = 'tape-item rarity-' + rarityOf(item);
  var bg = document.createElement('img'); bg.src = '/media/logo_st.png'; bg.className = 'item-bg-logo'; bg.alt = ''; d.appendChild(bg);
  var img = document.createElement('img'); img.src = item.image; img.className = 'item-skin'; img.alt = ''; img.decoding = 'async'; d.appendChild(img);
  if (item.wear) { var w = document.createElement('div'); w.className = 'item-card-wear'; w.textContent = item.wear; d.appendChild(w); }
  var nm = document.createElement('div'); nm.className = 'item-card-name';
  if (item.stattrak) { nm.appendChild(stBadgeEl()); nm.appendChild(document.createTextNode(' ')); }
  nm.appendChild(document.createTextNode(item.name));
  d.appendChild(nm);
  return d;
}
function appendItems(tape, list){
  var frag = document.createDocumentFragment();
  list.forEach(function(it){ frag.appendChild(createTapeItemEl(it)); });
  tape.appendChild(frag);
}
function itemWidthOf(tape){
  var f = tape.querySelector('.tape-item');
  if (!f) return 176;
  var st = window.getComputedStyle(f);
  return f.offsetWidth + (parseFloat(st.marginLeft) || 0) + (parseFloat(st.marginRight) || 0);
}
function rnd(){ return caseItems[Math.floor(Math.random() * caseItems.length)]; }

function initIdleTape(){
  var tape = gid('tape');
  if (!caseItems.length) return;
  tape.innerHTML = '';
  tape.classList.remove('tape-bright', 'has-winner');
  var pool = []; for (var i = 0; i < 24; i++) pool.push(rnd());
  appendItems(tape, pool);
  var w = itemWidthOf(tape), center = tape.parentElement.offsetWidth / 2;
  var target = 12 * w - center + w / 2;
  tape.style.transition = 'none';
  tape.style.transform = 'translate3d(-' + target + 'px,0,0)';
  requestAnimationFrame(function(){
    tape.style.transition = 'transform 40s linear';
    tape.style.transform = 'translate3d(-' + (target + w * 7) + 'px,0,0)';
  });
}

/* Лёгкая «рогатка»: лента чуть откатывается назад и сразу стартует (≈0.17 c) */
function prepareSlingshot(){
  var sw = gid('singleWrapper'), pv = gid('casePreview'), rw = gid('rouletteWrapper'), tape = gid('tape');
  sw.style.display = '';
  pv.classList.add('hidden');
  rw.classList.add('active');
  var x = readX(tape);
  tape.style.transition = 'none';
  tape.style.transform = 'translate3d(' + x + 'px,0,0)';
  void tape.offsetWidth;
  if (REDUCED) return Promise.resolve();
  var pull = Math.min(46, Math.max(28, itemWidthOf(tape) * .27));
  return new Promise(function(resolve){
    requestAnimationFrame(function(){
      tape.style.transition = 'transform 160ms cubic-bezier(.22,.72,.2,1)';
      tape.style.transform = 'translate3d(' + (x + pull) + 'px,0,0)';
      setTimeout(resolve, 170);
    });
  });
}

function runTape(tape, winItem, fast, mini, ptr, onDone){
  var localWin = mini ? (fast ? 22 : 30) : (fast ? 28 : 40);
  var total = localWin + 7;
  var dur = fast ? DUR_FAST : DUR_SLOW;

  if (!mini) {               // убираем уже ушедшие влево карточки
    var w0 = itemWidthOf(tape), x0 = -readX(tape);
    var drop = Math.max(0, Math.floor(x0 / w0) - 2);
    if (drop > 0) {
      for (var i = 0; i < drop && tape.firstChild; i++) tape.removeChild(tape.firstChild);
      tape.style.transition = 'none';
      tape.style.transform = 'translate3d(-' + (x0 - drop * w0) + 'px,0,0)';
      void tape.offsetWidth;
    }
    tape.classList.add('tape-bright');
  } else {
    tape.style.transition = 'none';
    tape.style.transform = 'translate3d(0,0,0)';
    tape.innerHTML = '';
  }

  var startCount = tape.children.length;
  var pool = []; for (var j = 0; j < total; j++) pool.push(rnd());
  pool[localWin] = winItem;
  appendItems(tape, pool);

  var itemW = itemWidthOf(tape), center = tape.parentElement.offsetWidth / 2;
  var winIdx = startCount + localWin;
  var jitter = (Math.random() - .5) * itemW * .56;
  var centerTarget = winIdx * itemW - center + itemW / 2;
  var spinTarget = centerTarget + jitter;

  var done = false;
  function finish(){
    if (done) return; done = true;
    trackStop(tape);
    var el = tape.children[winIdx] || null;
    sfxLand();
    onDone(el);
  }
  function nudge(){
    tape.removeEventListener('transitionend', onEnd);
    tape.style.transition = 'transform 220ms cubic-bezier(.22,.8,.3,1)';
    tape.style.transform = 'translate3d(-' + centerTarget + 'px,0,0)';
    setTimeout(finish, 235);
  }
  var nudged = false;
  function go(){ if (nudged) return; nudged = true; nudge(); }
  function onEnd(e){ if (e.target === tape && e.propertyName === 'transform') go(); }
  tape.addEventListener('transitionend', onEnd);

  trackStart(tape, itemW, center, ptr);
  if (tape.parentElement) { var wrap = tape.closest('.case-wrapper, .mini-roulette'); if (wrap) wrap.classList.add('aw-spinning'); }

  var ease = fast ? 'cubic-bezier(.12,.7,.14,1)' : 'cubic-bezier(.1,.74,.12,1)';
  requestAnimationFrame(function(){ requestAnimationFrame(function(){
    tape.style.transition = 'transform ' + dur + 's ' + ease;
    tape.style.transform = 'translate3d(-' + spinTarget + 'px,0,0)';
  }); });
  setTimeout(go, dur * 1000 + 350);
}

function markWinner(el, tape){
  if (!el) return null;
  tape.classList.add('has-winner');
  el.classList.add('is-winner');
  var wrap = tape.closest('.case-wrapper, .mini-roulette');
  if (wrap) wrap.classList.remove('aw-spinning');
  return el;
}
function winFlash(el){
  var wrap = gid('singleWrapper'), fl = gid('winFlash');
  if (!wrap || !fl || !el) return;
  var rc = window.getComputedStyle(el).getPropertyValue('--rc');
  if (rc) wrap.style.setProperty('--rc', rc.trim());
  fl.classList.remove('go'); void fl.offsetWidth; fl.classList.add('go');
}

/* ═══════════════════════════════════════════════════════════
   UI
═══════════════════════════════════════════════════════════ */
function toggleFast(){
  var btn = gid('fastBtn');
  if (!btn || btn.disabled) return;
  isFast = !isFast;
  try { localStorage.setItem('caseFastMode', isFast ? '1' : '0'); } catch (e) {}
  btn.classList.toggle('fast-active', isFast);
  btn.setAttribute('aria-pressed', isFast ? 'true' : 'false');
  sfxClick();
}
(function(){
  if (localStorage.getItem('caseFastMode') === '1') {
    var b = gid('fastBtn');
    if (b && !b.disabled) { isFast = true; b.classList.add('fast-active'); b.setAttribute('aria-pressed', 'true'); }
  }
})();

function getCount(){
  var b = document.querySelector('#countSelect button.active');
  return b ? (parseInt(b.dataset.count, 10) || 1) : 1;
}
function applyCount(){
  var total = casePrice * getCount();
  var spinBtn = gid('spinBtn'), fastBtn = gid('fastBtn'), insuff = gid('insufficientFunds'), title = gid('insufficientTitle');
  if (!spinBtn || FREE_SPIN_ID > 0) return;
  if (userBal + 0.0001 < total) {
    spinBtn.style.display = 'none';
    if (fastBtn) fastBtn.style.display = 'none';
    if (insuff) {
      if (title) title.innerHTML = total.toFixed(2) + ' ' + SVG_COIN + ' — НЕ ХВАТАЕТ ' + (total - userBal).toFixed(2) + ' ' + SVG_COIN;
      insuff.classList.add('visible');
    }
  } else {
    spinBtn.style.display = '';
    if (!FREE_SPIN_ID) spinBtn.innerHTML = 'ОТКРЫТЬ ЗА ' + total.toFixed(2) + ' ' + SVG_COIN;
    if (fastBtn) fastBtn.style.display = '';
    if (insuff) insuff.classList.remove('visible');
  }
}
(function(){
  var cs = gid('countSelect');
  if (!cs) return;
  cs.addEventListener('click', function(e){
    var btn = e.target.closest('button');
    if (!btn || btn.disabled) return;
    cs.querySelectorAll('button').forEach(function(b){ b.classList.remove('active'); });
    btn.classList.add('active');
    sfxClick();
    applyCount();
  });
})();

function showToast(msg, type){
  var old = gid('toast-notification'); if (old) old.remove();
  var t = document.createElement('div');
  t.id = 'toast-notification';
  if (type === 'error') t.className = 'is-error';
  t.setAttribute('role', 'status');
  var icon = type === 'error' ? '<path d="M18 6 6 18M6 6l12 12"/>' : '<path d="M20 6 9 17l-5-5"/>';
  t.innerHTML = '<span class="aw-toast-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">' + icon + '</svg></span><span>' + msg + '</span>';
  document.body.appendChild(t);
  setTimeout(function(){ t.classList.add('show'); }, 10);
  setTimeout(function(){ t.classList.remove('show'); setTimeout(function(){ t.remove(); }, 400); }, 3000);
}
function setButtonsDisabled(v){
  var s = gid('spinBtn'), f = gid('fastBtn');
  if (s) s.disabled = v;
  if (f) f.disabled = v;
  document.querySelectorAll('#countSelect button').forEach(function(b){ b.disabled = v; });
}
function hideControls(){
  var row = gid('controlsRow'); if (!row) return;
  row.classList.remove('aw-controls-hidden');
  row.classList.add('aw-controls-leaving');
  clearTimeout(row._t);
  row._t = setTimeout(function(){ row.classList.add('aw-controls-hidden'); row.classList.remove('aw-controls-leaving'); }, 190);
}
function restoreControls(){
  var row = gid('controlsRow'); if (!row) return;
  clearTimeout(row._t);
  row.classList.remove('aw-controls-hidden', 'aw-controls-leaving');
}

/* ── продажа ── */
function markItemSold(id){
  soldIds.add(id);
  document.querySelectorAll('button[data-item-id="' + id + '"]').forEach(function(b){ b.disabled = true; b.innerHTML = '&#10003; ПРОДАНО'; });
}
function sellItem(id){
  if (soldIds.has(id)) return;
  var btns = document.querySelectorAll('button[data-item-id="' + id + '"]'), orig = [];
  btns.forEach(function(b, i){ orig[i] = b.innerHTML; b.disabled = true; b.textContent = 'ПРОДАЖА...'; });
  fetch('/case/sell.php?id=' + id)
    .then(function(r){ return r.json(); })
    .then(function(d){
      if (d.status === 'success') {
        sfxSell();
        showToast('Продано за ' + d.price + ' ' + SVG_COIN);
        if (d.new_balance !== undefined) { userBal = parseFloat(d.new_balance); if (window.updateBalance) window.updateBalance(d.new_balance); }
        markItemSold(id);
      } else {
        showToast(d.message || 'Ошибка', 'error');
        btns.forEach(function(b, i){ b.disabled = false; b.innerHTML = orig[i]; });
      }
    })
    .catch(function(){
      showToast('Ошибка сети', 'error');
      btns.forEach(function(b, i){ b.disabled = false; b.innerHTML = orig[i]; });
    });
}
function sellAll(ids){
  var list = ids.filter(function(id){ return !soldIds.has(id); });
  if (!list.length) { showToast('Все предметы уже проданы'); return; }
  var all = gid('sellAllBtn'), orig = all ? all.innerHTML : '';
  if (all) { all.disabled = true; all.textContent = 'ПРОДАЖА...'; }
  list.forEach(function(id){ document.querySelectorAll('button[data-item-id="' + id + '"]').forEach(function(b){ b.disabled = true; b.textContent = 'ПРОДАЖА...'; }); });
  Promise.all(list.map(function(id){ return fetch('/case/sell.php?id=' + id).then(function(r){ return r.json(); }); }))
    .then(function(res){
      sfxSell();
      showToast('Все предметы проданы!');
      var last = res[res.length - 1];
      if (last && last.new_balance !== undefined) { userBal = parseFloat(last.new_balance); if (window.updateBalance) window.updateBalance(last.new_balance); }
      list.forEach(markItemSold);
      if (all) { all.disabled = true; all.innerHTML = '&#10003; ВСЁ ПРОДАНО'; }
    })
    .catch(function(){
      showToast('Ошибка сети', 'error');
      if (all) { all.disabled = false; all.innerHTML = orig; }
      list.forEach(function(id){ document.querySelectorAll('button[data-item-id="' + id + '"]').forEach(function(b){ b.disabled = false; }); });
    });
}

/* ── результат ── */
function showSingleResult(item){
  var area = gid('inlineResultArea');
  area.innerHTML =
    '<div class="res-meta rarity-' + rarityOf(item) + '"><span class="res-dot"></span>' +
      '<span class="res-name">' + esc(item.name) + (item.wear ? ' · ' + esc(item.wear) : '') + '</span>' +
      '<span class="res-price">' + SVG_COIN + ' ' + fmt(item.price) + '</span></div>' +
    '<div class="roulette-inline-actions">' +
      '<button type="button" class="btn-retry-compact" onclick="retrySpin()">' + SVG_RETRY + ' ЕЩЁ РАЗ</button>' +
      '<button type="button" class="btn-sell-compact" data-item-id="' + item.id + '" onclick="sellItem(' + item.id + ')">ПРОДАТЬ ЗА ' + fmt(item.price) + ' ' + SVG_COIN + '</button>' +
    '</div>';
}
function showMultiResult(items){
  var total = 0, ids = [];
  items.forEach(function(it){ total += parseFloat(it.price) || 0; ids.push(it.id); });
  gid('inlineResultArea').innerHTML =
    '<div class="roulette-inline-actions">' +
      '<button type="button" class="btn-retry-compact" onclick="retrySpin()">' + SVG_RETRY + ' ЕЩЁ РАЗ</button>' +
      '<button type="button" class="btn-sell-compact" id="sellAllBtn" onclick="sellAll([' + ids.join(',') + '])">ПРОДАТЬ ВСЁ ЗА ' + fmt(total) + ' ' + SVG_COIN + '</button>' +
    '</div>';
}
function renderMiniLaneSell(idx, item){
  var el = gid('ma' + idx); if (!el) return;
  el.className = 'mini-lane rarity-' + rarityOf(item);
  el.innerHTML = '<button type="button" class="mini-lane-sell" data-item-id="' + item.id + '" onclick="sellItem(' + item.id + ')">ПРОДАТЬ ' + fmt(item.price) + ' ' + SVG_COIN + '</button>';
}

/* ── «ещё раз» без перезагрузки страницы ── */
function retrySpin(){
  if (FREE_SPIN_ID > 0 || !gid('spinBtn') || userBal + 0.0001 < casePrice) { location.reload(); return; }
  var cnt = getCount();
  while (cnt > 1 && userBal + 0.0001 < casePrice * cnt) cnt--;
  document.querySelectorAll('#countSelect button').forEach(function(b){ b.classList.toggle('active', parseInt(b.dataset.count, 10) === cnt); });
  gid('inlineResultArea').innerHTML = '';
  var mc = gid('multiRouletteContainer'); mc.innerHTML = ''; mc.classList.remove('visible', 'mc-count-2', 'mc-count-3', 'mc-count-4', 'mc-count-5');
  var sw = gid('singleWrapper'); sw.style.display = ''; sw.style.removeProperty('--rc');
  initIdleTape();
  restoreControls();
  applyCount();
  setButtonsDisabled(false);
}

/* ═══════════════════════════════════════════════════════════
   ОТКРЫТИЕ
═══════════════════════════════════════════════════════════ */
function doSpin(caseId){
  if (!gid('spinBtn') || gid('spinBtn').disabled) return;
  var count = getCount(), fast = isFast;
  var sw = gid('singleWrapper'), multi = gid('multiRouletteContainer'), area = gid('inlineResultArea');
  soldIds = new Set();

  sfxStart();
  var ready = (count === 1) ? prepareSlingshot() : Promise.resolve();
  setButtonsDisabled(true);
  hideControls();
  area.innerHTML = '';
  multi.innerHTML = ''; multi.classList.remove('visible');
  gid('winFlash').classList.remove('go');

  var reqs = [];
  for (var i = 0; i < count; i++) {
    var url = '/case/open.php?id=' + caseId + ((FREE_SPIN_ID > 0 && i === 0) ? '&free_spin_id=' + FREE_SPIN_ID : '');
    reqs.push(fetch(url).then(function(r){ return r.json(); }));
  }

  Promise.all([Promise.all(reqs), ready]).then(function(all){
    var results = all[0];
    for (var i = 0; i < results.length; i++) {
      if (results[i].status !== 'success') {
        area.innerHTML = '<div class="error-result">&#9888; ' + esc(results[i].message || 'Ошибка') + '</div>';
        setButtonsDisabled(false); restoreControls();
        return;
      }
    }
    var newBal = results[results.length - 1].new_balance;
    userBal = parseFloat(newBal);
    if (window.updateBalance) window.updateBalance(newBal);

    var won = results.map(function(r){ return r.won_item; });
    won.forEach(function(it){ var im = new Image(); im.src = it.image; });
    var best = won.reduce(function(a, it){ return rankOf(rarityOf(it)) > rankOf(a) ? rarityOf(it) : a; }, 'blue');

    function pushLive(){
      if (!window.pushLiveDrop) return;
      won.forEach(function(it){
        window.pushLiveDrop({id: it.id, name: it.name, img: it.image, price: it.price, rarity: it.rarity, stattrak: !!it.stattrak,
          user: CURRENT_USERNAME, caseName: it.case_name || CURRENT_CASE_NAME, caseImg: it.case_image || CURRENT_CASE_IMAGE});
      });
    }

    if (count === 1) {
      sw.style.display = '';
      multi.classList.remove('visible');
      var tape = gid('tape');
      runTape(tape, won[0], fast, false, gid('ptrTop'), function(el){
        var w = markWinner(el, tape);
        winFlash(w);
        sfxWin(rarityOf(won[0]));
        showSingleResult(won[0]);
        pushLive();
        setButtonsDisabled(false);
      });
    } else {
      sw.style.display = 'none';
      multi.classList.remove('mc-count-2', 'mc-count-3', 'mc-count-4', 'mc-count-5');
      multi.classList.add('visible', 'mc-count-' + count);
      for (var c = 0; c < count; c++) {
        var col = document.createElement('div');
        col.className = 'mini-roulette-col';
        col.innerHTML =
          '<div class="mini-roulette"><div class="mini-tape" id="mt' + c + '"></div>' +
          '<div class="mini-roulette-fade-left"></div><div class="mini-roulette-fade-right"></div>' +
          '<div class="mini-roulette-pointer-top"></div><div class="mini-roulette-pointer-bottom"></div><div class="mini-pointer-line"></div></div>' +
          '<div id="ma' + c + '"></div>';
        multi.appendChild(col);
      }
      var doneCnt = 0;
      won.forEach(function(item, idx){
        var t = gid('mt' + idx);
        runTape(t, item, fast, true, null, function(el){
          markWinner(el, t);
          renderMiniLaneSell(idx, item);
          if (++doneCnt === count) {
            sfxWin(best);
            showMultiResult(won);
            pushLive();
            setButtonsDisabled(false);
          }
        });
      });
    }
  }).catch(function(){
    setButtonsDisabled(false);
    restoreControls();
    showToast('Ошибка сети', 'error');
  });
}

applyCount();
initIdleTape();
</script>

<?php require_once(__DIR__ . '/include/footer.php'); ?>
