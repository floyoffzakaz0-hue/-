<?php
session_start();
require_once('system/config.php');
require_once('include/header.php');

$is_logged = !empty($is_logged);   // гости могут открыть страницу — им предложат войти

/* ── Настройки апгрейда ── */
$GOLD_MARKUP = 0;   // наценка убрана: цена цели = реальной цене предмета, без комиссии
$MAX_BUCKET  = 4;   // максимум предметов, которые можно положить в "ведро" за раз

$user_inventory = [];
if ($is_logged) {
    $stmt = $pdo->prepare("
        SELECT ud.id as drop_id, i.id as item_id, i.name, i.image, i.price, i.rarity, i.is_stattrak
        FROM user_drops ud
        JOIN items i ON i.id = ud.item_id
        WHERE ud.user_id = ? AND ud.status = 'active'
        ORDER BY i.price DESC
    ");
    $stmt->execute([$id]);
    $user_inventory = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$stmt2 = $pdo->query("SELECT * FROM items ORDER BY price DESC, id DESC");
$all_items = $stmt2->fetchAll(PDO::FETCH_ASSOC);

/* StatTrak badge — картинка перед названием. */
if (!function_exists('stattrak_badge')) {
    function stattrak_badge($flag) {
        $is = ($flag === true || $flag === 1 || $flag === '1' || strtolower((string)$flag) === 'yes');
        return $is ? '<span class="stattrak-badge"><img src="/media/stattrak.png" alt="ST"></span> ' : '';
    }
}

$coin = '<svg class="aw-coin" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 14a6 2 0 1 0 12 0a6 2 0 1 0 -12 0"/><path d="M3 14v5c0 1.105 2.686 2 6 2s6 -.895 6 -2v-5"/><path d="M9 5a6 2 0 1 0 12 0a6 2 0 1 0 -12 0"/><path d="M9 5v3"/><path d="M18.365 11.656c1.59 -.36 2.635 -.966 2.635 -1.656v-5"/></svg>';

$lockHtml = '<div class="upg-lock">'
    . '<svg class="upg-lock-ico" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 1.5a5 5 0 0 0-5 5V9H6a2 2 0 0 0-2 2v9.5a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V11a2 2 0 0 0-2-2h-1V6.5a5 5 0 0 0-5-5Zm-3 5a3 3 0 1 1 6 0V9H9V6.5Zm3 6.8a1.7 1.7 0 0 1 .9 3.15V18a.9.9 0 0 1-1.8 0v-1.55A1.7 1.7 0 0 1 12 13.3Z"/></svg>'
    . '<div class="upg-lock-title">Вы не авторизованы</div>'
    . '<div class="upg-lock-sub">Войдите для доступа к апгрейдам</div>'
    . '<button type="button" class="upg-lock-btn" onclick="openAuthPrompt()">Войти</button>'
    . '</div>';
?>
<style id="aw-upgrade-style">
/* ═══════════════════════════════════════════════════════════
   AURAWIN · UPGRADE
   Спокойный стиль в тон хедеру и странице бонусов:
   графитово-синий фон, плоские панели, красный акцент,
   золотой — только для цен.
═══════════════════════════════════════════════════════════ */
.upg-page,.upg-cashback-overlay,.upg-buy-confirm-overlay,.upg-toast-stack{
  --bg:#10141b; --panel:#161b24; --panel2:#1b212c; --field:#0e1218;
  --line:rgba(255,255,255,.07); --line2:rgba(255,255,255,.13);
  --text:#f3f5f9; --muted:#8d95a6; --muted2:#5f6779;
  --red:#e0404e; --red2:#ea5562; --gold:#eaa63f; --green:#4ade80;
}
html,body{background:var(--bg)!important;max-width:100%;overflow-x:hidden}
.upg-page,.upg-page *,.upg-cashback-overlay,.upg-cashback-overlay *,
.upg-buy-confirm-overlay,.upg-buy-confirm-overlay *,.upg-toast-stack *{box-sizing:border-box}
.upg-page button,.upg-page input,.upg-cashback-overlay button,.upg-buy-confirm-overlay button{font-family:inherit}
.upg-page{max-width:1360px;width:100%;margin:0 auto;padding:22px 24px 110px;color:var(--text);position:relative}
.upg-page .rarity-goluboy,.upg-cashback-card.rarity-goluboy{--rc:#75bdec}
.upg-page .rarity-blue,.upg-cashback-card.rarity-blue{--rc:#6174ff}
.upg-page .rarity-purple,.upg-cashback-card.rarity-purple{--rc:#a855f7}
.upg-page .rarity-pink,.upg-cashback-card.rarity-pink{--rc:#ff3fa4}
.upg-page .rarity-red,.upg-cashback-card.rarity-red{--rc:#eb4b4b}
.upg-page .rarity-gold,.upg-cashback-card.rarity-gold{--rc:#ffd24a}
.aw-coin{width:15px;height:15px;flex-shrink:0;vertical-align:-3px}
@keyframes upgIn{from{opacity:0;transform:translateY(8px) scale(.96)}to{opacity:1;transform:none}}

/* ── ИГРОВАЯ ЗОНА ── */
.upg-main{
  display:grid;
  grid-template-columns:minmax(0,1fr) minmax(0,420px) minmax(0,1fr);
  grid-template-areas:"left ctop right" "left mults right" "left cbot right";
  gap:14px 28px;align-items:start;margin-bottom:30px;
}
.upg-slot-wrap{display:flex;flex-direction:column;gap:10px;min-width:0;align-self:center}
.upg-slot-wrap.is-give{grid-area:left}
.upg-slot-wrap.is-get{grid-area:right}
.upg-center-top{grid-area:ctop;display:flex;justify-content:center;position:relative}
.upg-mults-container{grid-area:mults}
.upg-center-bottom{grid-area:cbot;display:flex;flex-direction:column;align-items:center;gap:12px}

.upg-bucket,.upg-slot-card{
  position:relative;width:100%;height:300px;border-radius:22px;overflow:hidden;
  display:flex;align-items:center;justify-content:center;
  background:linear-gradient(165deg,#1a202b 0%,#141922 70%);
  border:1px solid var(--line);
}
.upg-slot-card.has-item{border-color:var(--line2)}
.upg-bucket-empty,.upg-slot-ph{
  width:100%;height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;
  gap:8px;padding:16px;text-align:center;
}
.upg-bucket-empty{cursor:pointer}
.upg-slot-ph-icon{width:120px;height:88px;margin-bottom:6px}
.upg-slot-ph-icon img{width:100%;height:100%;object-fit:contain;opacity:.45;filter:grayscale(1)}
.upg-slot-ph-title{font-size:16px;font-weight:800;color:var(--text)}
.upg-slot-ph-sub{font-size:13px;line-height:1.5;color:var(--muted);max-width:230px}

/* ведро */
.upg-bucket-grid{position:absolute;inset:10px;display:grid;gap:8px;grid-template-columns:repeat(2,minmax(0,1fr));grid-auto-rows:minmax(0,1fr)}
.upg-bucket-grid.is-empty{display:none}
.upg-bucket-grid[data-count="1"]{inset:0;grid-template-columns:minmax(0,1fr)}
.upg-bucket-grid[data-count="2"]{grid-template-rows:minmax(0,1fr)}
.upg-bucket-grid[data-count="3"],.upg-bucket-grid[data-count="4"]{grid-template-rows:repeat(2,minmax(0,1fr))}
.upg-bucket-card,.upg-slot-content{
  position:relative;display:flex;flex-direction:column;align-items:center;min-height:0;min-width:0;
  padding:9px 8px 12px;overflow:hidden;
}
.upg-bucket-card{border-radius:14px;background:var(--panel2);border:1px solid var(--line);cursor:pointer;animation:upgIn .28s ease both;transition:border-color .15s}
.upg-bucket-card:hover{border-color:rgba(224,64,78,.55)}
.upg-bucket-card.big{border:0;border-radius:0;background:transparent;padding:18px 14px 18px;cursor:default}
.upg-slot-content{position:absolute;inset:0;padding:18px 14px;animation:upgIn .3s ease both}
.upg-bucket-card-name,.upg-slot-name{width:100%;padding:0 22px;font-size:11.5px;font-weight:700;text-align:center;color:var(--text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.upg-bucket-card.big .upg-bucket-card-name,.upg-slot-name{font-size:15px;padding:0 30px}
.upg-bucket-card img,.upg-slot-img{flex:1;min-height:0;width:100%;object-fit:contain;margin:6px 0;filter:drop-shadow(0 8px 14px rgba(0,0,0,.45))}
.upg-bucket-card.big img,.upg-slot-img{max-height:170px}
.upg-bucket-card-price,.upg-slot-price{display:flex;align-items:center;justify-content:center;gap:5px;font-size:12px;font-weight:800;color:var(--gold)}
.upg-bucket-card.big .upg-bucket-card-price,.upg-slot-price{font-size:22px}
.upg-slot-price .aw-coin{width:20px;height:20px}
.upg-bucket-card-rarity-bar,.upg-slot-rarity-bar{position:absolute;left:50%;bottom:0;width:36%;height:3px;transform:translateX(-50%);border-radius:3px 3px 0 0;background:var(--rc,#6174ff)}
.upg-bucket-card-rm,.upg-slot-rm{
  position:absolute;top:8px;right:8px;z-index:4;width:24px;height:24px;border-radius:8px;
  display:flex;align-items:center;justify-content:center;font-size:11px;cursor:pointer;
  background:rgba(224,64,78,.10);border:1px solid rgba(224,64,78,.32);color:var(--red2);padding:0;
  transition:background .15s;
}
.upg-bucket-card-rm:hover,.upg-slot-rm:hover{background:rgba(224,64,78,.24)}
.upg-bucket-total{display:flex;align-items:center;justify-content:space-between;padding:0 4px;font-size:13px;font-weight:700;color:var(--muted)}
.upg-bucket-total #bucketTotalVal{color:var(--gold);font-size:16px;font-weight:800}
.upg-slider-wrap{display:flex;flex-direction:column;gap:6px;padding:0 2px}
.upg-slider-labels{display:flex;justify-content:space-between;font-size:10px;color:var(--muted2)}
.upg-slider-track{height:5px;border-radius:5px;background:rgba(255,255,255,.07);overflow:hidden}
.upg-slider-fill{height:100%;border-radius:5px;background:linear-gradient(90deg,var(--red),#ff8a5c);transition:width .5s ease}

/* ── КОЛЬЦО ── */
.uw{--uw:400px;position:relative;isolation:isolate;flex:none;width:var(--uw);height:var(--uw);max-width:100%}
.uw-glow{position:absolute;z-index:-1;inset:6%;border-radius:50%;background:radial-gradient(circle,rgba(224,64,78,.28),transparent 68%);filter:blur(22px);opacity:.5;transition:opacity .4s,background .4s}
.uw.is-busy .uw-glow{opacity:.95}
.uw.is-win .uw-glow{background:radial-gradient(circle,rgba(74,222,128,.4),transparent 68%);opacity:1}
.uw.is-lose .uw-glow{background:radial-gradient(circle,rgba(224,64,78,.42),transparent 68%);opacity:.95}
.uw-ring{position:absolute;inset:0;width:100%;height:100%;overflow:visible}
.uw-bed{fill:#0f1319;stroke:#171c26;stroke-width:24}
.uw-track{fill:none;stroke:#222936;stroke-width:16}
#uwTicks line{stroke:#343c4b;stroke-width:1.2;stroke-linecap:round}
#uwTicks line.major{stroke:#5d6577;stroke-width:1.8}
.uw-zone{fill:none;stroke:url(#uwGrad);stroke-width:16;stroke-linecap:butt}
.uw.is-win .uw-zone{stroke:url(#uwWin)}
.uw.is-lose .uw-zone{stroke:url(#uwLose)}
.uw-orbit{position:absolute;z-index:3;inset:0;pointer-events:none;will-change:transform;--trail:0;transform-origin:50% 50%}
.uw-orbit svg{position:absolute;inset:0;width:100%;height:100%;overflow:visible}
.uw-orbit:before{content:"";position:absolute;inset:0;border-radius:50%;opacity:var(--trail);
  background:conic-gradient(from 300deg,rgba(224,64,78,0) 0deg,rgba(224,64,78,.8) 60deg,transparent 60.6deg);
  -webkit-mask:radial-gradient(circle closest-side,transparent 71%,#000 73%,#000 87%,transparent 89%);
          mask:radial-gradient(circle closest-side,transparent 71%,#000 73%,#000 87%,transparent 89%)}
.uw-pointer{fill:#fff;stroke:var(--red);stroke-width:2.4;stroke-linejoin:round;transition:stroke .3s}
.uw.is-win .uw-pointer{stroke:var(--green)}
.uw-inner{position:absolute;z-index:2;inset:20%;border-radius:50%;
  background:radial-gradient(circle at 50% 30%,#1e2530,#12161d 72%);
  box-shadow:0 0 0 6px #0d1015,0 0 0 7px #262d3a,inset 0 10px 24px rgba(0,0,0,.5);transition:background .4s}
.uw.is-win .uw-inner{background:radial-gradient(circle at 50% 30%,#1b3a2b,#12181a 72%)}
.uw.is-lose .uw-inner{background:radial-gradient(circle at 50% 30%,#3a1d23,#171215 72%)}
.upg-ring-chevron{position:absolute;left:50%;top:50%;width:64%;height:64%;transform:translate(-50%,-50%);
  display:flex;align-items:center;justify-content:center;pointer-events:none;transition:opacity .3s}
.upg-ring-chevron img{width:100%;height:100%;object-fit:contain;filter:drop-shadow(0 5px 10px rgba(0,0,0,.35))}
.upg-ring-chevron.is-hiding{opacity:0}
#ringTextWrap{position:absolute;inset:0;display:none;flex-direction:column;align-items:center;justify-content:center;gap:3px;text-align:center;pointer-events:none}
.upg-ring-label-top,.upg-ring-sublabel{font-size:calc(var(--uw)*.026);font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:var(--muted)}
.upg-ring-pct{font-size:calc(var(--uw)*.12);font-weight:900;line-height:1;color:#fff;font-variant-numeric:tabular-nums;letter-spacing:-.5px}
.aw-pct-sign{font-style:normal;font-size:.5em;margin-left:2px;opacity:.65;font-weight:800;vertical-align:.5em}
.uw-outcome{position:absolute;inset:0;z-index:5;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:calc(var(--uw)*.014);opacity:0;transform:scale(.6);pointer-events:none}
.uw-oi{display:flex;align-items:center;justify-content:center;width:calc(var(--uw)*.2);height:calc(var(--uw)*.2);border-radius:50%;color:#fff;
  background:linear-gradient(145deg,#4be39c,#16a266);box-shadow:0 0 0 6px rgba(74,222,128,.16)}
.uw-oi svg{width:52%;height:52%}
.uw-outcome b{padding:0 10px;color:var(--green);font-size:calc(var(--uw)*.034);font-weight:900;letter-spacing:.08em;line-height:1.2;text-align:center}
.uw-outcome em{color:#9fb3a9;font-size:calc(var(--uw)*.036);font-style:normal;font-weight:800;font-variant-numeric:tabular-nums}
.uw.is-lose .uw-oi{background:linear-gradient(145deg,#ff6b78,#c3202f);box-shadow:0 0 0 6px rgba(224,64,78,.16)}
.uw.is-lose .uw-outcome b{color:var(--red2)}
.uw.is-lose .uw-outcome em{color:#b99aa0}
.uw.is-win #ringTextWrap,.uw.is-lose #ringTextWrap,.uw.is-win #ringChevron,.uw.is-lose #ringChevron{opacity:0!important;visibility:hidden!important}
.uw.is-win .uw-outcome,.uw.is-lose .uw-outcome{opacity:1;transform:scale(1);animation:uwPop .5s cubic-bezier(.2,.9,.25,1.2) both}
@keyframes uwPop{0%{opacity:0;transform:scale(.5)}70%{opacity:1;transform:scale(1.06)}100%{opacity:1;transform:scale(1)}}
.uw-spark{position:absolute;z-index:8;left:50%;top:50%;border-radius:2px;background:var(--c);pointer-events:none}
.uw-spark.round{border-radius:50%}
.uw-flash{position:absolute;inset:6%;border-radius:50%;pointer-events:none;z-index:6;background:radial-gradient(circle,var(--f,#fff) 0%,transparent 62%);animation:uwFlash .9s ease-out forwards}
@keyframes uwFlash{0%{opacity:.8;scale:.7}100%{opacity:0;scale:1.25}}
.upg-bigwin-label{position:absolute;top:-4px;left:50%;transform:translate(-50%,-100%);white-space:nowrap;z-index:9;
  font-size:13px;font-weight:900;letter-spacing:2px;text-transform:uppercase;color:var(--gold);opacity:0;animation:bwLabel 2.4s ease forwards;pointer-events:none}
@keyframes bwLabel{0%{opacity:0;transform:translate(-50%,-60%)}15%,80%{opacity:1;transform:translate(-50%,-100%)}100%{opacity:0;transform:translate(-50%,-115%)}}

/* ── ПРОЦЕНТЫ / МНОЖИТЕЛИ ── */
.upg-mults-row{display:flex;gap:8px;align-items:stretch}
.upg-settings-gear{flex:0 0 52px;height:52px;border-radius:16px;background:var(--panel);border:1px solid var(--line);color:var(--muted);
  display:flex;align-items:center;justify-content:center;cursor:pointer;padding:0;transition:color .2s,border-color .2s}
.upg-settings-gear svg{width:19px;height:19px;transition:transform .35s}
.upg-settings-gear:hover{color:#fff;border-color:var(--line2)}
.upg-settings-gear:hover svg{transform:rotate(45deg)}
.upg-mults{flex:1;min-width:0;display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:5px;padding:5px;background:var(--panel);border:1px solid var(--line);border-radius:16px}
.upg-mult{height:42px;min-width:0;padding:0 2px;border:0;border-radius:11px;background:transparent;color:var(--muted);font-size:13px;font-weight:800;cursor:pointer;white-space:nowrap;transition:background .2s,color .2s}
.upg-mult:hover{color:#fff;background:rgba(255,255,255,.05)}
.upg-mult.active{background:var(--red);color:#fff}

/* ── КНОПКА АПГРЕЙД ── */
.upg-btn{width:100%;height:58px;display:flex;align-items:center;justify-content:center;gap:10px;border-radius:14px;
  background:var(--panel2);border:1px solid var(--line);color:var(--muted2);
  font-size:15px;font-weight:800;letter-spacing:.8px;text-transform:uppercase;cursor:not-allowed;transition:background .2s,transform .15s,color .2s}
.upg-btn:not(:disabled){background:var(--red);border-color:var(--red);color:#fff;cursor:pointer}
.upg-btn:not(:disabled):hover{background:var(--red2)}
.upg-btn:not(:disabled):active{transform:scale(.98)}
.upg-fast-row{display:flex;align-items:center;gap:9px;font-size:13px;font-weight:600;color:var(--muted)}
.tgl{position:relative;width:40px;height:22px;flex-shrink:0}
.tgl input{opacity:0;width:0;height:0;position:absolute}
.tgl-s{position:absolute;inset:0;background:rgba(255,255,255,.1);border-radius:22px;cursor:pointer;transition:.25s}
.tgl-s::before{content:"";position:absolute;width:16px;height:16px;left:3px;top:3px;background:#fff;border-radius:50%;transition:.25s}
.tgl input:checked + .tgl-s{background:var(--red)}
.tgl input:checked + .tgl-s::before{transform:translateX(18px)}

/* ── НИЖНИЕ ПАНЕЛИ ── */
.upg-divider{height:1px;background:linear-gradient(90deg,transparent,var(--line2),transparent);margin-bottom:22px}
.upg-bottom{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:14px}
.upg-tabs{display:none}
.upg-panel{position:relative;display:flex;flex-direction:column;min-width:0;background:var(--panel);border:1px solid var(--line);border-radius:20px;overflow:hidden}
.upg-inv-inner,.upg-shop-inner{display:flex;flex-direction:column;flex:1;min-height:0}
.upg-panel-title,.upg-shop-title{padding:18px 18px 0;font-size:15px;font-weight:800;color:var(--text);display:flex;align-items:center;gap:8px}
.upg-filter-bar{display:flex;align-items:center;gap:8px;padding:12px 14px 0;flex-wrap:wrap}
.upg-filter-search{position:relative;flex:1 1 150px;min-width:0}
.upg-filter-search input{width:100%;height:40px;padding:0 12px 0 34px;border-radius:12px;background:var(--field);border:1px solid var(--line2);color:var(--text);font-size:13px;outline:none;transition:border-color .2s}
.upg-filter-search input:focus,.upg-filter-price:focus-within{border-color:rgba(224,64,78,.55)}
.upg-filter-search svg{position:absolute;left:11px;top:50%;transform:translateY(-50%);width:15px;height:15px;stroke:var(--muted2);pointer-events:none}
.upg-filter-price{display:flex;align-items:center;height:40px;border-radius:12px;background:var(--field);border:1px solid var(--line2);overflow:hidden;transition:border-color .2s}
.upg-filter-price input{width:58px;height:100%;background:transparent;border:0;outline:none;color:var(--text);font-size:13px;text-align:center;-moz-appearance:textfield}
.upg-filter-price input::-webkit-outer-spin-button,.upg-filter-price input::-webkit-inner-spin-button{-webkit-appearance:none;margin:0}
.upg-filter-price span{width:1px;align-self:stretch;background:var(--line2)}
.upg-filter-search input::placeholder,.upg-filter-price input::placeholder{color:var(--muted2)}
.upg-filter-go{flex:0 0 40px;height:40px;border-radius:12px;background:var(--panel2);border:1px solid var(--line);color:var(--muted);display:flex;align-items:center;justify-content:center;cursor:pointer;padding:0;transition:color .2s,border-color .2s}
.upg-filter-go:hover{color:#fff;border-color:var(--line2)}
.upg-filter-go svg{width:16px;height:16px}
.upg-filter-shop{display:flex;align-items:center;gap:7px;height:40px;padding:0 14px;border:0;border-radius:12px;background:var(--red);color:#fff;font-size:12px;font-weight:800;letter-spacing:.3px;text-transform:uppercase;white-space:nowrap;cursor:pointer;transition:background .2s}
.upg-filter-shop:hover{background:var(--red2)}
.upg-filter-shop svg{width:15px;height:15px}
.upg-shop-head{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:18px 18px 0}
.upg-shop-head .upg-shop-title{padding:0}
.upg-shop-back{display:flex;align-items:center;gap:6px;height:36px;padding:0 12px;border-radius:11px;background:var(--panel2);border:1px solid var(--line);color:var(--muted);font-size:12px;font-weight:700;cursor:pointer;white-space:nowrap;transition:color .2s,border-color .2s}
.upg-shop-back:hover{color:#fff;border-color:var(--line2)}
.upg-shop-back svg{width:14px;height:14px}

/* карточки: инвентарь / цели / магазин */
.upg-grid,.upg-shop-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;padding:12px 14px;align-content:start;flex:1}
.upg-card{
  --rc:#6174ff;position:relative;display:flex;flex-direction:column;aspect-ratio:1/1;min-width:0;
  padding:10px 9px 12px;border-radius:14px;overflow:hidden;cursor:pointer;user-select:none;-webkit-tap-highlight-color:transparent;
  background:linear-gradient(165deg,#1b212c,#151a23);border:1px solid var(--line);
  transition:border-color .15s,transform .15s;
}
.upg-card[hidden]{display:none!important}
.upg-card:hover{transform:translateY(-2px);border-color:var(--line2)}
.upg-card::after{content:"";position:absolute;left:50%;bottom:0;width:36%;height:3px;transform:translateX(-50%);border-radius:3px 3px 0 0;background:var(--rc);pointer-events:none}
.upg-card-bg-logo{position:absolute;top:50%;left:50%;width:62%;opacity:.045;transform:translate(-50%,-50%);pointer-events:none;object-fit:contain}
.upg-card-name,.upg-card-sub{position:relative;z-index:2;width:100%;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;padding-right:28px}
.upg-card-name{font-size:11.5px;font-weight:700;color:var(--text);line-height:15px}
.upg-card-sub{font-size:9.5px;color:var(--muted);line-height:12px}
.upg-card-img{position:relative;z-index:2;flex:1;min-height:0;width:100%;object-fit:contain;margin:4px 0;filter:drop-shadow(0 5px 9px rgba(0,0,0,.45))}
.upg-card-price{position:relative;z-index:2;display:flex;align-items:center;gap:4px;font-size:11.5px;font-weight:800;color:var(--gold);white-space:nowrap}
/* Карточки оружия: ровные заголовки и заметное изображение предмета */
.upg-card{min-height:148px;aspect-ratio:auto;height:164px;padding:11px 10px 12px}
.upg-card-name{min-height:16px;line-height:16px;padding-right:25px}
.upg-card-sub{min-height:12px}
.upg-card-img{height:88px;max-height:88px;flex:1 1 auto;min-height:58px;margin:5px 0 7px}
.upg-card-price{min-height:17px}
#tgtGrid .upg-card{height:166px}
#tgtGrid .upg-card-img{height:92px;max-height:92px}
@media(max-width:900px){
  .upg-card{height:146px;min-height:146px}
  #tgtGrid .upg-card{height:148px}
  #tgtGrid .upg-card-img{height:76px;max-height:76px}
}
@media(max-width:390px){
  .upg-card{height:136px;min-height:136px}
  #tgtGrid .upg-card{height:138px}
}
.upg-card.selected,.upg-card.in-cart{border-color:var(--red)}
.upg-card-check{position:absolute;top:7px;right:7px;z-index:6;width:24px;height:24px;border-radius:8px;display:flex;align-items:center;justify-content:center;background:var(--red);color:#fff;font-size:12px;font-weight:900;opacity:0;visibility:hidden;transition:opacity .15s}
.upg-card.selected .upg-card-check{opacity:1;visibility:visible}
.upg-card-sell,.upg-shop-card-add{position:absolute;top:7px;right:7px;z-index:7;width:24px;height:24px;border-radius:8px;display:flex;align-items:center;justify-content:center;padding:0;cursor:pointer;
  background:rgba(255,255,255,.08);border:1px solid var(--line2);color:#fff;font-size:15px;font-weight:800;transition:background .15s,border-color .15s,opacity .15s}
.upg-card-sell{opacity:0}
.upg-card:hover .upg-card-sell{opacity:1}
.upg-card.selected .upg-card-sell{display:none}
.upg-card-sell svg{width:13px;height:13px}
.upg-card-sell:hover{background:var(--red);border-color:var(--red)}
.upg-card-sell:disabled{opacity:.5;cursor:default}
.upg-shop-card-add{pointer-events:none}
.upg-card.in-cart .upg-shop-card-add{background:var(--red);border-color:var(--red)}
.upg-shop-card-qty{display:none}
.upg-shop-card-stepper{display:none;position:relative;z-index:3;align-items:center;justify-content:center;gap:8px;margin-top:5px}
.upg-card.in-cart .upg-shop-card-stepper{display:flex}
.upg-shop-qty-btn{width:26px;height:26px;border-radius:8px;background:var(--panel2);border:1px solid var(--line2);color:#fff;font-size:16px;font-weight:800;line-height:1;cursor:pointer;padding:0;display:flex;align-items:center;justify-content:center;transition:border-color .15s}
.upg-shop-qty-btn:hover{border-color:var(--red)}
.upg-shop-qty-num{min-width:22px;text-align:center;font-size:12px;font-weight:800}

.upg-empty{grid-column:1/-1;padding:46px 16px;text-align:center;color:var(--muted);font-size:13px;line-height:1.8}
.upg-empty svg{opacity:.25;display:block;margin:0 auto 14px;stroke:currentColor;fill:none}
.upg-empty-actions{display:flex;flex-direction:column;gap:10px;max-width:240px;margin:16px auto 0}
.upg-empty-btn{display:flex;align-items:center;justify-content:center;height:44px;border-radius:12px;background:var(--red);color:#fff!important;font-size:13px;font-weight:800;text-decoration:none!important;transition:background .2s}
.upg-empty-btn:hover{background:var(--red2)}

/* пагинация */
 .upg-shop-pagination{display:flex;align-items:center;justify-content:center;flex-wrap:wrap;gap:7px;padding:10px 14px 16px;flex-shrink:0}
.upg-shop-page-btn{min-width:36px;height:36px;padding:0 9px;border-radius:10px;background:linear-gradient(180deg,#202735,#191f2a);border:1px solid rgba(255,255,255,.08);color:#9da7ba;font-size:12px;font-weight:800;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;transition:all .16s ease}
.upg-shop-page-btn:hover:not(:disabled){color:#fff;border-color:rgba(255,255,255,.2);background:#283142;transform:translateY(-1px)}
.upg-shop-page-btn[aria-current="page"]{background:var(--red);border-color:var(--red);color:#fff;box-shadow:0 4px 14px rgba(224,64,78,.2)}
.upg-shop-page-btn:disabled{opacity:.3;cursor:default;transform:none}
.upg-page-ellipsis{min-width:22px;text-align:center;color:#687286;font-size:13px;user-select:none}
#targetPageButtons{display:flex;align-items:center;justify-content:center;flex-wrap:wrap;gap:6px;min-width:0}
#inventoryPagination{display:flex;align-items:center;justify-content:center;flex-wrap:wrap;gap:6px}
.upg-page-jump{display:inline-flex;align-items:center;justify-content:center;min-width:28px;height:32px;color:var(--muted);font-size:11px;font-weight:700}

.upg-shop-page-btn{min-width:36px;height:36px;padding:0 6px;border-radius:10px;background:var(--panel2);border:1px solid var(--line);color:var(--muted);font-size:13px;font-weight:800;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:color .15s,border-color .15s,background .15s}
.upg-shop-page-btn svg{width:16px;height:16px}
.upg-shop-page-btn:hover:not(:disabled){color:#fff;border-color:var(--line2)}
.upg-shop-page-btn[aria-current="page"]{background:var(--red);border-color:var(--red);color:#fff}
.upg-shop-page-btn:disabled{opacity:.35;cursor:default}
.upg-shop-page-label{flex:0 0 100%;text-align:center;font-size:12px;color:var(--muted);margin-bottom:4px}
.upg-shop-page-label b{color:#fff}
#targetPageButtons{display:flex;flex-wrap:wrap;justify-content:center;gap:6px}

/* корзина магазина */
.upg-shop-cart{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:12px 14px;border-top:1px solid var(--line);background:var(--panel2);flex-shrink:0}
.upg-shop-cart-info{display:flex;align-items:center;gap:14px;flex-wrap:wrap}
.upg-shop-cart-count{font-size:12px;font-weight:700;color:var(--muted)}
.upg-shop-cart-count b{color:#fff}
.upg-shop-cart-total{display:flex;align-items:center;gap:5px;font-size:16px;font-weight:900;color:var(--gold)}
.upg-shop-cart-actions{display:flex;gap:8px}
.upg-shop-cart-clear{height:40px;padding:0 14px;border-radius:11px;background:transparent;border:1px solid var(--line2);color:var(--muted);font-size:12px;font-weight:700;cursor:pointer;transition:color .2s,border-color .2s}
.upg-shop-cart-clear:hover{color:#fff;border-color:var(--red)}
.upg-shop-cart-buy{height:40px;padding:0 18px;border:0;border-radius:11px;background:var(--red);color:#fff;font-size:12.5px;font-weight:800;text-transform:uppercase;display:flex;align-items:center;gap:7px;cursor:pointer;transition:background .2s}
.upg-shop-cart-buy:hover:not(:disabled){background:var(--red2)}
.upg-shop-cart-buy:disabled{opacity:.4;cursor:default}

.upg-tgt-lock-overlay{position:absolute;inset:0;z-index:20;display:none;align-items:center;justify-content:center;background:rgba(14,18,24,.6);backdrop-filter:blur(2px);-webkit-backdrop-filter:blur(2px)}
.upg-tgt-lock-overlay.is-active{display:flex}
.upg-tgt-lock-overlay-text{display:flex;align-items:center;gap:10px;padding:12px 22px;border-radius:12px;background:var(--panel);border:1px solid var(--line2);color:#fff;font-size:13px;font-weight:800;text-transform:uppercase;letter-spacing:.6px}
.upg-tgt-lock-overlay-text i{color:var(--red2)}

/* гости */
.upg-lock{grid-column:1/-1;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;min-height:360px;padding:30px 16px}
.upg-lock-ico{width:42px;height:42px;color:var(--red2);margin-bottom:18px}
.upg-lock-title{font-size:15px;font-weight:800;color:#fff}
.upg-lock-sub{margin-top:6px;font-size:13px;color:var(--muted)}
.upg-lock-btn{margin-top:20px;height:46px;min-width:130px;padding:0 28px;border:0;border-radius:12px;background:var(--red);color:#fff;font-size:13px;font-weight:800;text-transform:uppercase;cursor:pointer;transition:background .2s}
.upg-lock-btn:hover{background:var(--red2)}
.upg-page.is-guest #inventoryPagination,.upg-page.is-guest #targetPagination{display:none!important}
.upg-page.is-guest #invGrid,.upg-page.is-guest #tgtGrid{display:flex;align-items:center;justify-content:center}

.stattrak-badge{display:inline-flex;width:15px;height:15px;vertical-align:-3px;margin-right:3px}
.stattrak-badge img{display:block;width:15px;height:15px;object-fit:contain}

/* ── ТОСТЫ ── */
.upg-toast-stack{position:fixed;top:18px;right:18px;z-index:3000;display:flex;flex-direction:column;gap:10px;pointer-events:none;max-width:340px}
.upg-toast{pointer-events:auto;position:relative;overflow:hidden;display:flex;align-items:flex-start;gap:12px;padding:13px 15px;border-radius:14px;
  background:rgba(22,27,36,.97);border:1px solid var(--line2);border-left:3px solid var(--green);box-shadow:0 14px 34px -10px rgba(0,0,0,.6);animation:toastIn .3s ease forwards}
.upg-toast.toast-error{border-left-color:var(--red)}
.upg-toast.toast-out{animation:toastOut .28s ease forwards}
@keyframes toastIn{from{opacity:0;transform:translateX(30px)}to{opacity:1;transform:none}}
@keyframes toastOut{to{opacity:0;transform:translateX(30px)}}
.upg-toast-icon{flex-shrink:0;width:32px;height:32px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:rgba(74,222,128,.12);color:var(--green)}
.upg-toast.toast-error .upg-toast-icon{background:rgba(224,64,78,.12);color:var(--red2)}
.upg-toast-icon svg{width:17px;height:17px}
.upg-toast-body{flex:1;min-width:0}
.upg-toast-title{font-size:13.5px;font-weight:800;color:#fff}
.upg-toast-sub{margin-top:3px;font-size:12px;line-height:1.4;color:var(--muted)}
.upg-toast-close{flex-shrink:0;width:20px;height:20px;border:0;background:transparent;color:var(--muted2);cursor:pointer;font-size:12px;border-radius:5px}
.upg-toast-close:hover{color:#fff;background:rgba(255,255,255,.06)}
.upg-toast-bar{position:absolute;left:0;bottom:0;height:2px;background:var(--green);animation:toastBar linear forwards}
.upg-toast.toast-error .upg-toast-bar{background:var(--red)}
@keyframes toastBar{from{width:100%}to{width:0}}

/* ── НАСТРОЙКИ ── */
.upg-settings-overlay{position:fixed;inset:0;z-index:2000;display:none;align-items:center;justify-content:center;padding:20px;background:rgba(6,8,12,.72);backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px)}
.upg-settings-overlay.is-open{display:flex}
.upg-settings-modal{width:100%;max-width:560px;max-height:92vh;display:flex;flex-direction:column;overflow:hidden;border-radius:22px;background:linear-gradient(170deg,#1b212c,#141922 75%);border:1px solid var(--line2);box-shadow:0 30px 80px -20px rgba(0,0,0,.75);animation:upgIn .25s ease both}
.upg-settings-head{display:flex;align-items:center;justify-content:space-between;padding:18px 20px;border-bottom:1px solid var(--line)}
.upg-settings-head h2{margin:0;display:flex;align-items:center;gap:9px;font-size:17px;font-weight:800;color:#fff}
.upg-settings-head h2 svg{width:18px;height:18px;color:var(--red2)}
.upg-settings-close{width:32px;height:32px;border:0;border-radius:50%;background:rgba(255,255,255,.05);color:var(--muted);cursor:pointer;font-size:14px;transition:color .15s,background .15s}
.upg-settings-close:hover{color:#fff;background:rgba(255,255,255,.1)}
.upg-settings-body{padding:16px 20px 4px;overflow-y:auto;flex:1}
.upg-settings-section{margin-bottom:18px}
.upg-settings-section-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:10px}
.upg-settings-section-head>span{font-size:14px;font-weight:800;color:#fff}
.upg-settings-link{border:0;background:transparent;color:var(--red2);font-size:12.5px;font-weight:700;cursor:pointer;padding:4px 2px}
.upg-settings-link:hover{text-decoration:underline}
.upg-quickpick-groups{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.upg-quickpick-group{padding:11px;border-radius:14px;background:var(--field);border:1px solid var(--line)}
.upg-quickpick-label{margin-bottom:9px;font-size:11px;line-height:1.4;color:var(--muted)}
.upg-quickpick-row{display:flex;align-items:center;gap:6px}
.upg-quickpick-btn{flex:1;height:36px;border-radius:10px;background:var(--panel2);border:1px solid var(--line2);color:#fff;font-size:12.5px;font-weight:700;cursor:pointer;transition:border-color .15s}
.upg-quickpick-btn:hover{border-color:var(--red)}
.upg-quickpick-reset{flex:0 0 36px;height:36px;border-radius:10px;background:transparent;border:1px solid var(--line2);color:var(--red2);cursor:pointer;display:flex;align-items:center;justify-content:center;padding:0}
.upg-quickpick-reset svg{width:15px;height:15px}
.upg-radio-opt{display:flex;align-items:flex-start;gap:11px;padding:10px 4px;cursor:pointer;border-bottom:1px solid var(--line)}
.upg-radio-opt:last-child{border-bottom:0}
.upg-radio-opt input{position:absolute;opacity:0;width:0;height:0}
.upg-radio-dot{flex:0 0 18px;width:18px;height:18px;margin-top:1px;border-radius:50%;border:2px solid var(--line2);position:relative;transition:border-color .15s}
.upg-radio-dot::after{content:"";position:absolute;inset:3px;border-radius:50%;background:var(--red);transform:scale(0);transition:transform .15s}
.upg-radio-opt input:checked ~ .upg-radio-dot{border-color:var(--red)}
.upg-radio-opt input:checked ~ .upg-radio-dot::after{transform:scale(1)}
.upg-radio-title{font-size:13px;font-weight:700;color:#fff;margin-bottom:2px}
.upg-radio-sub{font-size:11.5px;line-height:1.4;color:var(--muted)}
.upg-settings-foot{padding:14px 20px 18px}
.upg-settings-save{width:100%;height:50px;border:0;border-radius:14px;background:var(--red);color:#fff;font-size:14px;font-weight:800;cursor:pointer;transition:background .2s}
.upg-settings-save:hover{background:var(--red2)}

/* ── ПОДТВЕРЖДЕНИЕ ПОКУПКИ ── */
.upg-buy-confirm-overlay{position:fixed;inset:0;z-index:100050;display:none;align-items:center;justify-content:center;padding:18px;background:rgba(6,8,12,.75);backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px)}
.upg-buy-confirm-overlay.open{display:flex;animation:cfIn .22s ease both}
.upg-buy-confirm-overlay.closing{display:flex;pointer-events:none;animation:cfOut .22s ease both}
@keyframes cfIn{from{opacity:0}to{opacity:1}}
@keyframes cfOut{from{opacity:1}to{opacity:0}}
.upg-buy-confirm{width:min(500px,100%);max-height:min(720px,88vh);display:flex;flex-direction:column;overflow:hidden;border-radius:22px;background:linear-gradient(170deg,#1b212c,#141922 75%);border:1px solid var(--line2);box-shadow:0 24px 80px rgba(0,0,0,.6);color:var(--text)}
.upg-buy-confirm-overlay.open .upg-buy-confirm{animation:upgIn .26s ease both}
.upg-buy-confirm-head{padding:20px 20px 13px;border-bottom:1px solid var(--line)}
.upg-buy-confirm-title{font-size:18px;font-weight:800;color:#fff}
.upg-buy-confirm-sub{margin-top:5px;font-size:12px;color:var(--muted)}
.upg-buy-confirm-list{overflow-y:auto;padding:10px 14px;display:flex;flex-direction:column;gap:8px}
.upg-buy-confirm-item{display:grid;grid-template-columns:54px minmax(0,1fr) auto;align-items:center;gap:10px;padding:9px;border-radius:14px;background:var(--panel2);border:1px solid var(--line)}
.upg-buy-confirm-img{width:54px;height:44px;object-fit:contain}
.upg-buy-confirm-name{font-size:12px;font-weight:700;color:#fff;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.upg-buy-confirm-unit{margin-top:3px;font-size:10.5px;color:var(--muted)}
.upg-buy-confirm-line{text-align:right;font-size:13px;font-weight:800;color:var(--gold);white-space:nowrap}
.upg-buy-confirm-line small{display:block;margin-top:3px;font-size:10px;font-weight:600;color:var(--muted)}
.upg-buy-confirm-summary{display:flex;align-items:center;justify-content:space-between;padding:13px 20px;border-top:1px solid var(--line)}
.upg-buy-confirm-summary span{font-size:13px;font-weight:600;color:var(--muted)}
.upg-buy-confirm-summary strong{font-size:20px;font-weight:900;color:var(--gold)}
.upg-buy-confirm-actions{display:grid;grid-template-columns:1fr 1.3fr;gap:9px;padding:0 18px 18px}
.upg-buy-confirm-actions button{height:48px;border-radius:13px;font-size:14px;font-weight:800;cursor:pointer;transition:background .2s}
.upg-buy-cancel{background:var(--panel2);border:1px solid var(--line2);color:#d6d9e4}
.upg-buy-cancel:hover{background:#222a37}
.upg-buy-approve{background:var(--red);border:0;color:#fff}
.upg-buy-approve:hover{background:var(--red2)}

/* ── КЕШБЕК-РУЛЕТКА ── */
.upg-cashback-overlay{position:fixed;inset:0;z-index:1200;display:none;align-items:center;justify-content:center;padding:20px;background:rgba(6,8,12,.75);backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px)}
.upg-cashback-overlay.is-open{display:flex}
.upg-cashback-modal{position:relative;width:100%;max-width:620px;padding:28px 22px 22px;text-align:center;border-radius:22px;background:linear-gradient(170deg,#1b212c,#141922 75%);border:1px solid var(--line2);box-shadow:0 30px 80px -20px rgba(0,0,0,.75);animation:upgIn .28s ease both;color:var(--text)}
.upg-cashback-close{position:absolute;top:14px;right:14px;width:34px;height:34px;border:0;border-radius:50%;background:rgba(255,255,255,.05);color:var(--muted);cursor:pointer;font-size:15px;transition:color .15s,background .15s}
.upg-cashback-close:hover{color:#fff;background:rgba(255,255,255,.1)}
.upg-cashback-title{display:flex;align-items:center;justify-content:center;gap:8px;margin-bottom:4px;font-size:16px;font-weight:800;color:#fff}
.upg-cashback-title i{color:var(--red2)}
.upg-cashback-title span{color:var(--green)}
.upg-cashback-sub{margin-bottom:18px;font-size:12.5px;color:var(--muted)}
.upg-cashback-track-wrap{position:relative;height:132px;overflow:hidden;margin-bottom:18px;border-radius:16px;background:var(--field);border:1px solid var(--line)}
.upg-cashback-marker{position:absolute;top:0;bottom:0;left:50%;width:2px;transform:translateX(-50%);background:var(--red);z-index:3}
.upg-cashback-marker::before,.upg-cashback-marker::after{content:"";position:absolute;left:50%;transform:translateX(-50%);border-left:7px solid transparent;border-right:7px solid transparent}
.upg-cashback-marker::before{top:-1px;border-top:8px solid var(--red)}
.upg-cashback-marker::after{bottom:-1px;border-bottom:8px solid var(--red)}
.upg-cashback-track{position:absolute;top:0;left:0;height:100%;display:flex;align-items:center;gap:10px;padding:0 10px;will-change:transform}
.upg-cashback-card{--rc:#6174ff;flex:0 0 auto;position:relative;overflow:hidden;width:100px;height:108px;padding:8px 6px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;border-radius:12px;background:linear-gradient(165deg,#1b212c,#151a23);border:1px solid var(--line)}
.upg-cashback-card::after{content:"";position:absolute;left:50%;bottom:0;width:36%;height:3px;transform:translateX(-50%);border-radius:3px 3px 0 0;background:var(--rc)}
.upg-cashback-card.is-winner{border-color:var(--red)}
.upg-cashback-card img{width:82px;height:56px;object-fit:contain}
.upg-cashback-card-name{max-width:100%;font-size:9px;font-weight:700;color:#e9ebf2;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.upg-cashback-card-price{font-size:10px;font-weight:800;color:var(--gold)}
.upg-cashback-result{display:none;flex-direction:column;align-items:center;gap:8px}
.upg-cashback-result-icon{width:54px;height:54px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:rgba(74,222,128,.12);color:var(--green)}
.upg-cashback-result-icon svg{width:24px;height:24px}
.upg-cashback-result-name{font-size:15px;font-weight:800;color:#fff}
.upg-cashback-result-price{display:flex;align-items:center;gap:5px;font-size:20px;font-weight:900;color:var(--gold)}
.upg-cashback-result-hint{font-size:11.5px;color:var(--muted2)}

/* ═════════ ПЛАНШЕТ ═════════ */
@media(max-width:1200px){
  .upg-main{grid-template-columns:minmax(0,1fr) minmax(0,380px) minmax(0,1fr);gap:14px 18px}
  .uw{--uw:360px}
}
/* ═════════ ТЕЛЕФОН / ПЛАНШЕТ ═════════ */
@media(max-width:900px){
  .upg-page{padding:14px 12px 110px}
  .upg-main{grid-template-columns:minmax(0,1fr) minmax(0,1fr);grid-template-areas:"ctop ctop" "left right" "mults mults" "cbot cbot";gap:14px 10px;margin-bottom:22px}
  .upg-slot-wrap{align-self:start}
  .uw{--uw:340px}
  .upg-bucket,.upg-slot-card{height:214px;border-radius:18px}
  .upg-slot-ph-icon{width:76px;height:56px}
  .upg-slot-ph-title{font-size:12.5px}
  .upg-slot-ph-sub{font-size:10px;max-width:140px}
  .upg-bucket-card-name{font-size:9.5px;padding:0 16px}
  .upg-bucket-card.big .upg-bucket-card-name,.upg-slot-name{font-size:12.5px;padding:0 24px}
  .upg-bucket-card{padding:7px 5px 9px;border-radius:11px}
  .upg-bucket-card-price{font-size:10.5px}
  .upg-bucket-card.big .upg-bucket-card-price,.upg-slot-price{font-size:17px}
  .upg-slot-price .aw-coin{width:16px;height:16px}
  .upg-bucket-card.big img,.upg-slot-img{max-height:100px}
  .upg-bucket-card-rm,.upg-slot-rm{width:20px;height:20px;top:6px;right:6px;font-size:10px}
  .upg-slot-content{padding:14px 8px}
  .upg-bucket-total{font-size:11px}
  .upg-bucket-total #bucketTotalVal{font-size:13px}
  .upg-settings-gear{flex-basis:46px;height:48px}
  .upg-mults{padding:4px;gap:3px}
  .upg-mult{height:40px;font-size:12px;border-radius:10px}
  .upg-btn{height:56px}

  .upg-divider{margin-bottom:16px}
  .upg-tabs{display:flex;background:var(--panel);border:1px solid var(--line);border-bottom:0;border-radius:18px 18px 0 0;overflow:hidden}
  .upg-tab{flex:1;padding:15px 8px 12px;border:0;border-bottom:3px solid transparent;background:transparent;color:var(--muted2);font-size:12px;font-weight:800;text-transform:uppercase;line-height:1.35;cursor:pointer;transition:color .15s,border-color .15s}
  .upg-tab.active{color:#fff;border-bottom-color:var(--red)}
  .upg-bottom{display:block}
  .upg-panel{border-top:0;border-radius:0 0 18px 18px}
  .upg-panel[data-tab]{display:none}
  .upg-bottom[data-active="inv"] .upg-panel[data-tab="inv"],
  .upg-bottom[data-active="tgt"] .upg-panel[data-tab="tgt"]{display:flex}
  .upg-panel-title{display:none}
  .upg-grid,.upg-shop-grid{grid-template-columns:repeat(3,minmax(0,1fr));gap:7px;padding:10px}
  .upg-card-sub{display:none}
  .upg-card{padding:9px 8px 11px;border-radius:12px}
  .upg-card-name{font-size:10px}
  .upg-card-price{font-size:10.5px}
  .upg-card-sell{opacity:1}
  .upg-filter-bar{padding:10px 10px 0}
  .upg-filter-search{flex:1 1 100%}
  .upg-filter-shop{flex:1 1 100%;justify-content:center}
  .upg-shop-head{padding:14px 12px 0}
  .upg-shop-cart{padding:10px 12px}
  .upg-quickpick-groups{grid-template-columns:1fr}
  .upg-toast-stack{left:12px;right:12px;top:12px;max-width:none}
  .upg-cashback-modal{padding:22px 14px 18px}
  .upg-cashback-track-wrap{height:108px}
  .upg-cashback-card{width:78px;height:90px}
  .upg-cashback-card img{width:64px;height:44px}

  /* окно покупки — шторка снизу */
  .upg-buy-confirm-overlay{z-index:2147483000;align-items:flex-end;padding:0}
  .upg-buy-confirm{width:100%;max-height:min(74dvh,640px);border-radius:24px 24px 0 0;border-bottom:0}
  .upg-buy-confirm-overlay.open .upg-buy-confirm{animation:sheetIn .32s cubic-bezier(.22,.82,.24,1) both}
  .upg-buy-confirm-overlay.closing .upg-buy-confirm{animation:sheetOut .26s ease both}
  .upg-buy-confirm-actions{padding-bottom:max(16px,env(safe-area-inset-bottom))}
}
@keyframes sheetIn{from{transform:translateY(100%)}to{transform:none}}
@keyframes sheetOut{from{transform:none}to{transform:translateY(100%)}}
@media(max-width:700px){.uw{--uw:312px}}
@media(max-width:390px){
  .uw{--uw:268px}
  .upg-bucket,.upg-slot-card{height:198px}
  .upg-mult{font-size:10.5px}
  .upg-card-name{font-size:9.5px}
}
@media(hover:none){.upg-card-sell{opacity:1}}
@media(prefers-reduced-motion:reduce){.upg-page *,.upg-toast,.upg-settings-modal{animation:none!important;transition:none!important}}

/* ═════════ СТИЛЬ САЙТА (в тон хедеру) ═════════ */
.upg-page,.upg-cashback-overlay,.upg-buy-confirm-overlay,.upg-toast-stack,.upg-ask-overlay{
  --bg:#0c0d11; --panel:#14151b; --panel2:#1c1e27; --field:#101117; --cell:#16171e;
  --line:#23252f; --line2:#2c2f3b; --text:#fff; --muted:#8b8f9e; --muted2:#737788;
  --red:#e5354a; --red2:#ff3d54; --gold:#f5b545; --green:#55d991;
  font-family:'Montserrat',sans-serif;
}
html,body{background:#0c0d11!important}
.upg-page{max-width:1320px;padding:20px 20px 110px}
.upg-ask-overlay,.upg-ask-overlay *{box-sizing:border-box}
.upg-page .rarity-goluboy,.upg-cashback-card.rarity-goluboy{--rc:rgb(100,180,235)}
.upg-page .rarity-blue,.upg-cashback-card.rarity-blue{--rc:rgb(75,115,255)}
.upg-page .rarity-purple,.upg-cashback-card.rarity-purple{--rc:rgb(150,90,255)}
.upg-page .rarity-pink,.upg-cashback-card.rarity-pink{--rc:rgb(229,72,190)}
.upg-page .rarity-red,.upg-cashback-card.rarity-red{--rc:rgb(235,75,75)}
.upg-page .rarity-gold,.upg-cashback-card.rarity-gold{--rc:rgb(255,196,46)}

.upg-head{display:flex;align-items:center;gap:10px;margin:0 0 14px}
.upg-head h1{margin:0;font-size:22px;font-weight:800;color:#fff;line-height:1.2}
.upg-head span{padding:5px 10px;border-radius:999px;background:#252834;font-size:11px;font-weight:700;color:var(--muted);white-space:nowrap}

/* игровая зона одной панелью */
.upg-main{padding:20px;margin-bottom:16px;background:var(--panel);border:1px solid var(--line);border-radius:20px;gap:14px 24px}
.upg-bucket,.upg-slot-card{background:var(--cell);border:1px solid var(--line);border-radius:16px}
.upg-bucket{border-style:dashed;border-color:var(--line2)}
.upg-bucket:has(.upg-bucket-card){border-style:solid}
.upg-slot-card{border-style:dashed;border-color:var(--line2)}
.upg-slot-card.has-item{border-style:solid}
.upg-slot-ph-title{font-weight:800}
.upg-bucket-card{background:var(--panel2);border-color:var(--line2);border-radius:12px}
.upg-bucket-card.big{background:transparent}
.upg-bucket-card-name,.upg-slot-name{line-height:1.35}
.upg-bucket-card-sub,.upg-slot-sub{width:100%;font-size:10px;line-height:1.35;color:var(--muted);text-align:center;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.upg-bucket-card.big .upg-bucket-card-sub,.upg-slot-sub{font-size:12px}
.upg-bucket-card-rarity-bar,.upg-slot-rarity-bar{width:40px}
.upg-bucket-card-rm,.upg-slot-rm{background:#252834;border:0;color:var(--muted)}
.upg-bucket-card-rm:hover,.upg-slot-rm:hover{background:rgba(229,53,74,.2);color:#ff7b8d}
.upg-slider-fill{background:var(--red)}
.upg-slider-track{background:#252834}

.uw-glow{background:radial-gradient(circle,rgba(229,53,74,.2),transparent 68%)}
.uw-bed{fill:#101117;stroke:#1c1e27}
.uw-track{stroke:#252834}
#uwTicks line{stroke:#3a3e4c}
#uwTicks line.major{stroke:#5f6474}
.uw-inner{background:#16171e;box-shadow:0 0 0 6px #101117,0 0 0 7px #2c2f3b}
.uw.is-win .uw-inner{background:#15241e}
.uw.is-lose .uw-inner{background:#27171c}

.upg-settings-gear{background:var(--panel2);border-color:var(--line2);border-radius:13px}
.upg-mults{background:#101117;border-color:var(--line);border-radius:13px}
.upg-mult{border-radius:9px}
.upg-mult:hover{background:#1c1e27}
.upg-mult.active,.upg-mult.active:hover{background:var(--red)}
.upg-btn{border-radius:13px;background:var(--panel2);border-color:var(--line2);color:#5f6474}
.upg-btn:not(:disabled){background:var(--red);border-color:var(--red);color:#fff}
.upg-btn:not(:disabled):hover{background:var(--red2)}
.tgl-s{background:#2c2f3b}
.upg-divider{display:none}

/* панели списков */
.upg-bottom{gap:16px}
.upg-panel{background:var(--panel);border-color:var(--line);border-radius:20px}
.upg-panel-title,.upg-shop-head{min-height:56px;padding:0 16px;display:flex;align-items:center;gap:10px;border-bottom:1px solid var(--line)}
.upg-shop-head{justify-content:space-between}
.upg-shop-title{min-height:0;border:0}
.upg-count{margin-left:auto;padding:4px 10px;border-radius:999px;background:#252834;font-size:11px;font-weight:700;color:var(--muted)}
.upg-filter-search input,.upg-filter-price{background:var(--field);border-color:var(--line2);border-radius:10px}
.upg-filter-search input:focus,.upg-filter-price:focus-within{border-color:var(--red)}
.upg-filter-go,.upg-shop-back{background:var(--panel2);border-color:var(--line2);border-radius:10px}
.upg-filter-shop{border-radius:10px}

/* ячейки предметов */
.upg-grid,.upg-shop-grid{grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;padding:14px}
.upg-card,#tgtGrid .upg-card{height:180px;min-height:0;padding:11px 8px 13px;align-items:center;text-align:center;background:var(--cell);border:1px solid var(--line);border-radius:13px}
.upg-card:hover{background:#1a1c24;border-color:#3a3e4c}
.upg-card::after{width:40px}
.upg-card-bg-logo{display:none}
.upg-card-name,.upg-card-sub{padding:0 20px;text-align:center}
.upg-card-name{font-size:12px;font-weight:700}
.upg-card-sub{font-size:11px;line-height:14px;min-height:14px;color:var(--muted)}
.upg-card-img,#tgtGrid .upg-card-img{height:86px;max-height:86px;min-height:0;margin:6px 0}
.upg-card-price{justify-content:center;font-size:12.5px;margin-top:auto}
.upg-card.selected,.upg-card.in-cart{border-color:var(--red);background:#1f161b}
.upg-card-sell,.upg-shop-card-add{background:#252834;border:0;border-radius:8px}
.upg-card.in-cart{height:212px}
.upg-shop-qty-btn{background:#252834;border:0}
.upg-empty{align-self:center}
.upg-empty-btn,.upg-lock-btn{border-radius:11px}

/* гости */
.upg-lock{min-height:340px}
.upg-lock-ico{width:56px;height:56px;padding:15px;border-radius:16px;background:rgba(229,53,74,.16);color:#ff7b8d;margin-bottom:16px}
.upg-tgt-lock-overlay{background:rgba(12,13,17,.72);backdrop-filter:none;-webkit-backdrop-filter:none}
.upg-tgt-lock-overlay-text{background:var(--panel2);border-color:var(--line2)}

/* пагинация: всегда одна ровная строка */
.upg-shop-pagination{gap:6px;padding:4px 12px 16px;flex-wrap:wrap}
#inventoryPagination,#targetPageButtons{display:flex;flex-wrap:nowrap;justify-content:center;gap:4px}
.upg-shop-page-btn{flex:0 0 auto;min-width:34px;height:34px;padding:0 6px;border-radius:9px;background:var(--panel2);border:1px solid var(--line2);font-size:12px;box-shadow:none}
.upg-shop-page-btn[aria-current="page"]{background:var(--red);border-color:var(--red);box-shadow:none}
.upg-page-ellipsis{min-width:16px}
.upg-shop-page-label{font-size:11px}
.upg-shop-cart{background:#101117;border-color:var(--line)}
.upg-shop-cart-clear,.upg-shop-cart-buy{border-radius:10px}

/* ═════════ УВЕДОМЛЕНИЯ ═════════ */
.upg-toast-stack{z-index:2147483600;top:20px;right:20px;width:340px;max-width:calc(100vw - 28px);gap:8px}
.upg-toast,.upg-toast.toast-error{align-items:center;gap:12px;padding:12px 12px 14px;border-radius:14px;background:#1c1e27;border:1px solid #2c2f3b;box-shadow:0 14px 34px -12px rgba(0,0,0,.7)}
.upg-toast-icon{width:32px;height:32px;border-radius:10px;background:rgba(85,217,145,.15);color:#55d991}
.upg-toast.toast-error .upg-toast-icon{background:rgba(229,53,74,.16);color:#ff7b8d}
.upg-toast-title{font-size:13px;font-weight:700;line-height:1.35}
.upg-toast-sub{font-size:12px;font-weight:500;color:var(--muted);overflow-wrap:anywhere}
.upg-toast-close{width:26px;height:26px;border-radius:8px}
.upg-toast-bar{left:12px;right:auto;max-width:calc(100% - 24px);border-radius:2px 2px 0 0;opacity:.7}
@keyframes toastIn{from{opacity:0;transform:translateY(-10px)}to{opacity:1;transform:none}}
@keyframes toastOut{to{opacity:0;transform:translateY(-10px)}}
.upg-bigwin-label{padding:7px 16px;border-radius:999px;background:#2a2315;border:1px solid rgba(245,181,69,.4);letter-spacing:1px}

/* ═════════ ОКНА ═════════ */
.upg-settings-overlay,.upg-cashback-overlay,.upg-buy-confirm-overlay,.upg-ask-overlay{background:rgba(6,7,10,.78);backdrop-filter:none;-webkit-backdrop-filter:none}
.upg-settings-overlay{z-index:2147483000}
.upg-cashback-overlay{z-index:2147483100}
.upg-settings-modal,.upg-cashback-modal,.upg-buy-confirm,.upg-ask{background:#14151b;border:1px solid #2c2f3b;border-radius:20px}
.upg-settings-close,.upg-cashback-close{border-radius:10px;background:#252834}
.upg-quickpick-group{background:#101117;border-color:var(--line)}
.upg-quickpick-btn,.upg-quickpick-reset{background:var(--panel2);border-color:var(--line2)}
.upg-radio-opt{padding:12px;margin-bottom:8px;border:1px solid var(--line2);border-radius:12px;background:var(--panel2)}
.upg-radio-opt:last-child{border-bottom:1px solid var(--line2);margin-bottom:0}
.upg-radio-opt:has(input:checked){border-color:var(--red);background:#1f161b}
.upg-settings-save,.upg-buy-confirm-actions button{border-radius:11px}
.upg-buy-confirm-item{background:var(--panel2);border-color:var(--line2);border-radius:12px}
.upg-buy-cancel{background:#252834;border-color:#252834}
.upg-buy-cancel:hover{background:#2c2f3b}
.upg-buy-confirm-line,.upg-buy-confirm-summary strong{display:flex;flex-direction:column;align-items:flex-end}
.upg-buy-confirm-summary strong{flex-direction:row;align-items:center;gap:6px}
.upg-buy-confirm-line .aw-coin{display:inline-block;vertical-align:-3px;margin-left:4px}
.upg-cashback-modal{color:#fff}
.upg-cashback-track-wrap{background:#101117;border-color:var(--line)}
.upg-cashback-card{background:var(--cell);border-color:var(--line2)}
.upg-cashback-card::after{width:40px}
.upg-cashback-card-price{display:flex;align-items:center;gap:3px}
.upg-cashback-card-price .aw-coin{width:11px;height:11px}
.upg-cashback-take{margin-top:6px;width:100%;max-width:280px;height:46px;border:0;border-radius:11px;background:var(--red);color:#fff;font:800 13px 'Montserrat',sans-serif;cursor:pointer}
.upg-cashback-take:hover{background:var(--red2)}

/* окно ввода вместо системных prompt/alert */
.upg-ask-overlay{position:fixed;inset:0;z-index:2147483200;display:none;align-items:center;justify-content:center;padding:18px}
.upg-ask-overlay.is-open{display:flex}
.upg-ask{width:min(340px,100%);padding:20px;color:#fff;animation:upgIn .2s ease both}
.upg-ask-title{font-size:16px;font-weight:800}
.upg-ask-hint{margin-top:5px;font-size:12px;color:var(--muted)}
.upg-ask input{width:100%;height:48px;margin-top:14px;padding:0 14px;border-radius:11px;background:#101117;border:1px solid #2c2f3b;color:#fff;font:800 18px 'Montserrat',sans-serif;outline:none}
.upg-ask input:focus{border-color:#e5354a}
.upg-ask.has-error input{border-color:#ff7b8d}
.upg-ask-error{display:none;margin-top:8px;font-size:12px;font-weight:700;color:#ff7b8d}
.upg-ask.has-error .upg-ask-error{display:block}
.upg-ask-actions{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:16px}
.upg-ask-actions button{height:44px;border:0;border-radius:11px;font:800 13px 'Montserrat',sans-serif;cursor:pointer;background:#252834;color:#fff}
.upg-ask-actions button[type=submit]{background:#e5354a}

/* ═════════ АДАПТИВ ═════════ */
@media(max-width:1200px){
  .upg-main{gap:14px 16px;padding:16px}
  .upg-grid,.upg-shop-grid{grid-template-columns:repeat(3,minmax(0,1fr))}
}
@media(max-width:900px){
  .upg-page{padding:12px 10px 110px}
  .upg-head{margin-bottom:10px}
  .upg-head h1{font-size:18px}
  .upg-main{padding:12px;gap:12px 8px;margin-bottom:12px;border-radius:16px}
  .upg-bucket,.upg-slot-card{height:214px;border-radius:13px}
  .upg-slot-ph,.upg-bucket-empty{padding:10px 8px}
  .upg-tabs{gap:4px;padding:5px;background:var(--panel);border:1px solid var(--line);border-radius:14px;margin-bottom:10px}
  .upg-tab{padding:10px 6px;border:0;border-radius:10px;font-size:11px;text-transform:none}
  .upg-tab br{display:none}
  .upg-tab.active{background:var(--red);border:0}
  .upg-panel{border-top:1px solid var(--line);border-radius:16px}
  .upg-panel-title{display:none}
  .upg-grid,.upg-shop-grid{grid-template-columns:repeat(3,minmax(0,1fr));padding:10px}
  .upg-card-sub{display:block}
  .upg-card,#tgtGrid .upg-card{height:166px;padding:10px 6px 12px;border-radius:12px}
  .upg-card.in-cart{height:198px}
  .upg-card-img,#tgtGrid .upg-card-img{height:74px;max-height:74px}
  .upg-shop-head{padding:0 10px}
  .upg-toast-stack{left:12px;right:12px;top:12px;width:auto;max-width:none}
  .upg-buy-confirm{border-radius:22px 22px 0 0;border-bottom:0}
}
@media(max-width:600px){
  .upg-grid,.upg-shop-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:7px}
  .upg-card-name{font-size:11.5px}
  .upg-card-sub{font-size:10.5px}
}
@media(max-width:390px){
  .upg-main{padding:8px}
  .upg-bucket,.upg-slot-card{height:198px}
  .upg-head span{display:none}
  .upg-card,#tgtGrid .upg-card{height:160px}
  .upg-card.in-cart{height:192px}
  .upg-shop-pagination{padding-left:6px;padding-right:6px;gap:4px}
  #inventoryPagination,#targetPageButtons{gap:3px}
  .upg-shop-page-btn{min-width:27px;height:32px;padding:0 3px;font-size:11px}
  .upg-page-ellipsis{min-width:10px}
}

/* Telegram: уведомления ниже верхней панели (на сайт не влияет) */
html.aw-tg .upg-toast-stack{
  top:calc(var(--aw-tg-top,max(80px,calc(env(safe-area-inset-top,0px) + 48px))) + var(--hdr,60px))!important;
}
@media(prefers-reduced-motion:reduce){.upg-ask{animation:none!important}}
</style>

<!-- ТОСТЫ -->
<div class="upg-toast-stack" id="toastStack"></div>

<div class="upg-page<?= $is_logged ? '' : ' is-guest' ?>">

    <div class="upg-head"><h1>Апгрейд</h1><span>До <?= (int)$MAX_BUCKET ?> предметов за раз</span></div>

    <div class="upg-main">

        <!-- ЛЕВО: ведро -->
        <div class="upg-slot-wrap is-give">
            <div class="upg-bucket" id="bucket">
                <div class="upg-bucket-empty" id="bucketEmpty" onclick="slotFromClick()">
                    <div class="upg-slot-ph-icon"><img src="/media/upgrade-give.png" alt=""></div>
                    <div class="upg-slot-ph-title">Выбери предметы</div>
                    <div class="upg-slot-ph-sub">Можно выбрать несколько предметов, их цена суммируется</div>
                </div>
                <div class="upg-bucket-grid is-empty" id="bucketGrid"></div>
            </div>
            <div class="upg-bucket-total" id="bucketTotal" style="display:none">
                <span>Итого (<span id="bucketCount">0</span>/<?= (int)$MAX_BUCKET ?>)</span>
                <span id="bucketTotalVal">0.00 G</span>
            </div>
            <div class="upg-slider-wrap" id="sliderWrap" style="display:none">
                <div class="upg-slider-labels"><span>0 G</span><span id="sliderMaxLbl">0 G</span></div>
                <div class="upg-slider-track"><div class="upg-slider-fill" id="sliderFill" style="width:0%"></div></div>
            </div>
        </div>

        <!-- ЦЕНТР: кольцо -->
        <div class="upg-center-top" id="upgCenterCol">
            <div class="uw" id="ringContainer">
                <div class="uw-glow"></div>
                <svg class="uw-ring" viewBox="0 0 240 240" aria-hidden="true">
                    <defs>
                        <linearGradient id="uwGrad" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#ff7a82"/><stop offset=".5" stop-color="#e0404e"/><stop offset="1" stop-color="#a21f2c"/></linearGradient>
                        <linearGradient id="uwWin"  x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#8ff5bd"/><stop offset="1" stop-color="#16a266"/></linearGradient>
                        <linearGradient id="uwLose" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#ff9aa6"/><stop offset="1" stop-color="#d4243a"/></linearGradient>
                    </defs>
                    <circle class="uw-bed" cx="120" cy="120" r="96"/>
                    <circle class="uw-track" cx="120" cy="120" r="96"/>
                    <g id="uwTicks"></g>
                    <circle class="uw-zone" id="uwArc" cx="120" cy="120" r="96" stroke-dasharray="0 606" transform="rotate(90 120 120)"/>
                </svg>
                <div class="uw-orbit" id="ringOrbit">
                    <svg viewBox="0 0 240 240" aria-hidden="true"><path class="uw-pointer" d="M120 21 L106.5 0 Q120 -7 133.5 0 Z"/></svg>
                </div>
                <div class="uw-inner">
                    <div class="upg-ring-chevron" id="ringChevron" aria-hidden="true"><img src="/media/improve.png" alt=""></div>
                    <div id="ringTextWrap">
                        <span class="upg-ring-label-top">Шанс удачи</span>
                        <span class="upg-ring-pct" id="ringPct">0.0%</span>
                        <span class="upg-ring-sublabel">апгрейда</span>
                    </div>
                    <div class="uw-outcome" id="uwOutcome" aria-live="polite">
                        <div class="uw-oi">
                            <svg id="uwIcoWin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="4 12 10 18 20 6"/></svg>
                            <svg id="uwIcoLose" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" style="display:none"><line x1="5" y1="5" x2="19" y2="19"/><line x1="19" y1="5" x2="5" y2="19"/></svg>
                        </div>
                        <b id="uwOutcomeText">УСПЕШНЫЙ АПГРЕЙД</b>
                        <em id="uwOutcomeSub"></em>
                    </div>
                </div>
            </div>
        </div>

        <!-- ЦЕНТР: проценты / множители -->
        <div class="upg-mults-container">
            <div class="upg-mults-row">
                <button type="button" class="upg-settings-gear" onclick="openSettingsModal()" title="Настройки" aria-label="Настройки">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
                </button>
                <div class="upg-mults" id="multsList"></div>
            </div>
        </div>

        <!-- ЦЕНТР: кнопка -->
        <div class="upg-center-bottom">
            <button class="upg-btn" id="upgradeBtn" onclick="doUpgrade()" disabled>
                <i class="fa-solid fa-arrow-trend-up"></i> АПГРЕЙД
            </button>
            <div class="upg-fast-row">
                <label class="tgl"><input type="checkbox" id="fastMode"><div class="tgl-s"></div></label>
                Быстро
            </div>
        </div>

        <!-- ПРАВО: цель -->
        <div class="upg-slot-wrap is-get">
            <div class="upg-slot-card" id="slotTo">
                <div class="upg-slot-ph" id="slotToPh">
                    <div class="upg-slot-ph-icon"><img src="/media/upgrade-receive.png" alt=""></div>
                    <div class="upg-slot-ph-title">Выбери предмет</div>
                    <div class="upg-slot-ph-sub">Предмет, который ты хочешь получить</div>
                </div>
            </div>
        </div>

    </div>

    <div class="upg-divider"></div>

    <div class="upg-tabs" id="upgTabs">
        <button type="button" class="upg-tab active" data-tab="inv" onclick="switchBottomTab('inv')">Предметы для <br>апгрейда</button>
        <button type="button" class="upg-tab" data-tab="tgt" onclick="switchBottomTab('tgt')">Предметы к <br>получению</button>
    </div>

    <div class="upg-bottom" id="upgBottom" data-active="inv">

        <!-- ИНВЕНТАРЬ / МАГАЗИН -->
        <div class="upg-panel" data-tab="inv">

            <div class="upg-inv-inner" id="upgInvInner">
                <div class="upg-panel-title">Предметы для апгрейда<?php if ($is_logged): ?><span class="upg-count" id="invCount"><?= count($user_inventory) ?></span><?php endif; ?></div>
                <div class="upg-filter-bar">
                    <label class="upg-filter-search">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                        <input type="text" id="invSearch" placeholder="Поиск по названию" oninput="filterInv()">
                    </label>
                    <div class="upg-filter-price">
                        <input type="number" id="invPriceMin" placeholder="От" min="0" step="0.01" oninput="filterInv()">
                        <span></span>
                        <input type="number" id="invPriceMax" placeholder="До" min="0" step="0.01" oninput="filterInv()">
                    </div>
                    <button type="button" class="upg-filter-go" onclick="filterInv()" title="Найти" aria-label="Найти">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                    </button>
                    <button type="button" class="upg-filter-shop" onclick="openShopView()" title="Купить в магазине">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
                        Купить в магазине
                    </button>
                </div>
                <div class="upg-grid" id="invGrid">
                    <?php if (!$is_logged): ?>
                        <?= $lockHtml ?>
                    <?php elseif (empty($user_inventory)): ?>
                    <div class="upg-empty">
                        <svg width="40" height="40" viewBox="0 0 24 24" stroke-width="1.2"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>
                        Пока нет предметов.<br>Открой кейс, и они появятся здесь.
                        <div class="upg-empty-actions"><a href="/standoff.php" class="upg-empty-btn">Открыть кейсы</a></div>
                    </div>
                    <?php else: ?>
                    <?php foreach ($user_inventory as $it):
                        $rarity = $it['rarity'] ?? 'blue';
                        $nm = explode(' | ', $it['name'], 2);
                    ?>
                    <div class="upg-card rarity-<?= htmlspecialchars($rarity) ?>"
                         data-drop-id="<?= $it['drop_id'] ?>"
                         data-item-id="<?= $it['item_id'] ?>"
                         data-price="<?= $it['price'] ?>"
                         data-name="<?= htmlspecialchars($it['name']) ?>"
                         data-img="<?= htmlspecialchars($it['image']) ?>"
                         data-rarity="<?= htmlspecialchars($it['rarity']) ?>"
                         data-stattrak="<?= (($it['is_stattrak'] ?? 'no') === 'yes') ? '1' : '0' ?>"
                         onclick="pickFrom(this)">
                        <img class="upg-card-bg-logo" src="/media/logo_st.png" alt="">
                        <div class="upg-card-check">✓</div>
                        <button type="button" class="upg-card-sell" title="Продать" aria-label="Продать" onclick="event.stopPropagation(); sellUpgradeItem(<?= (int)$it['drop_id'] ?>, this)">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
                        </button>
                        <div class="upg-card-name"><?= stattrak_badge($it['is_stattrak'] ?? 'no') ?><?= htmlspecialchars($nm[0]) ?></div>
                        <?php if (!empty($nm[1])): ?><div class="upg-card-sub"><?= htmlspecialchars($nm[1]) ?></div><?php endif; ?>
                        <img src="<?= htmlspecialchars($it['image']) ?>" class="upg-card-img" alt="">
                        <div class="upg-card-price"><?= number_format($it['price'], 2) ?> <?= $coin ?></div>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div class="upg-shop-pagination" id="inventoryPagination" aria-label="Страницы инвентаря"></div>
            </div>

            <!-- МАГАЗИН -->
            <div class="upg-shop-inner" id="upgShopInner" style="display:none">
                <div class="upg-shop-head">
                    <div class="upg-shop-title"><i class="fa-solid fa-cart-shopping"></i> Магазин</div>
                    <button type="button" class="upg-shop-back" onclick="closeShopView()">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m12 19-7-7 7-7"/><path d="M19 12H5"/></svg>
                        Назад в инвентарь
                    </button>
                </div>
                <div class="upg-filter-bar">
                    <label class="upg-filter-search">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                        <input type="text" id="shopSearch" placeholder="Поиск по названию" oninput="onShopFilterChange()">
                    </label>
                    <div class="upg-filter-price">
                        <input type="number" id="shopPriceMin" placeholder="От 10" min="10" step="0.01" oninput="onShopFilterChange()">
                        <span></span>
                        <input type="number" id="shopPriceMax" placeholder="До" min="0" step="0.01" oninput="onShopFilterChange()">
                    </div>
                    <button type="button" class="upg-filter-go" onclick="onShopFilterChange()" title="Найти" aria-label="Найти">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                    </button>
                </div>
                <div class="upg-shop-grid" id="shopGrid"></div>
                <div class="upg-shop-pagination" id="shopPagination">
                    <button type="button" class="upg-shop-page-btn" id="shopPrevBtn" onclick="shopGoPage(-1)" aria-label="Предыдущая страница"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg></button>
                    <span class="upg-shop-page-label" style="flex:0 0 auto;margin:0 6px">Стр. <b id="shopPageNum">1</b> из <span id="shopPageTotal">1</span></span>
                    <button type="button" class="upg-shop-page-btn" id="shopNextBtn" onclick="shopGoPage(1)" aria-label="Следующая страница"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg></button>
                </div>
                <div class="upg-shop-cart">
                    <div class="upg-shop-cart-info">
                        <span class="upg-shop-cart-count">В корзине: <b id="shopCartCount">0</b></span>
                        <span class="upg-shop-cart-total"><span id="shopCartTotal">0.00</span> <?= $coin ?></span>
                    </div>
                    <div class="upg-shop-cart-actions">
                        <button type="button" class="upg-shop-cart-clear" onclick="clearShopCart()">Очистить</button>
                        <button type="button" class="upg-shop-cart-buy" id="shopBuyBtn" onclick="buyShopCart()" disabled><i class="fa-solid fa-bag-shopping"></i> Купить</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ЦЕЛИ -->
        <div class="upg-panel" data-tab="tgt">
            <div class="upg-tgt-lock-overlay" id="tgtLockOverlay">
                <div class="upg-tgt-lock-overlay-text"><i class="fa-solid fa-lock"></i> Действует апгрейд</div>
            </div>
            <div class="upg-panel-title">Предметы к получению</div>
            <div class="upg-filter-bar">
                <label class="upg-filter-search">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                    <input type="text" id="tgtSearch" placeholder="Поиск по названию" oninput="filterTarget()">
                </label>
                <div class="upg-filter-price">
                    <input type="number" id="tgtPriceMin" placeholder="От" min="0" step="0.01" oninput="filterTarget()">
                    <span></span>
                    <input type="number" id="tgtPriceMax" placeholder="До" min="0" step="0.01" oninput="filterTarget()">
                </div>
                <button type="button" class="upg-filter-go" onclick="filterTarget()" title="Найти" aria-label="Найти">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                </button>
            </div>
            <div class="upg-grid" id="tgtGrid">
                <?php if (!$is_logged): ?>
                    <?= $lockHtml ?>
                <?php else: foreach ($all_items as $it):
                    $rarity   = $it['rarity'] ?? 'blue';
                    $nm       = explode(' | ', $it['name'], 2);
                    $base     = (float)$it['price'];
                    $markup   = round($base * $GOLD_MARKUP, 2);
                    $withMkup = round($base + $markup, 2);
                ?>
                <div class="upg-card rarity-<?= htmlspecialchars($rarity) ?>"
                     data-item-id="<?= $it['id'] ?>"
                     data-price="<?= $withMkup ?>"
                     data-baseprice="<?= $base ?>"
                     data-markup="<?= $markup ?>"
                     data-name="<?= htmlspecialchars($it['name']) ?>"
                     data-img="<?= htmlspecialchars($it['image']) ?>"
                     data-rarity="<?= htmlspecialchars($it['rarity']) ?>"
                     data-stattrak="<?= (($it['is_stattrak'] ?? 'no') === 'yes') ? '1' : '0' ?>"
                     onclick="pickTo(this)">
                    <img class="upg-card-bg-logo" src="/media/logo_st.png" alt="">
                    <div class="upg-card-check">✓</div>
                    <div class="upg-card-name"><?= stattrak_badge($it['is_stattrak'] ?? 'no') ?><?= htmlspecialchars($nm[0]) ?></div>
                    <?php if (!empty($nm[1])): ?><div class="upg-card-sub"><?= htmlspecialchars($nm[1]) ?></div><?php endif; ?>
                    <img src="<?= htmlspecialchars($it['image']) ?>" class="upg-card-img" alt="">
                    <div class="upg-card-price"><?= number_format($withMkup, 2) ?> <?= $coin ?></div>
                </div>
                <?php endforeach; endif; ?>
            </div>
            <div class="upg-shop-pagination" id="targetPagination">
                <span class="upg-shop-page-label">Стр. <b id="targetPageNum">1</b> из <span id="targetPageTotal">1</span> · <span id="targetCount">0</span> предметов</span>
                <button type="button" class="upg-shop-page-btn" id="targetPrevBtn" onclick="targetGoPage(-1)" aria-label="Предыдущая страница"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg></button>
                <div id="targetPageButtons" role="group" aria-label="Страницы предметов"></div>
                <button type="button" class="upg-shop-page-btn" id="targetNextBtn" onclick="targetGoPage(1)" aria-label="Следующая страница"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg></button>
            </div>
        </div>

    </div>

    <!-- НАСТРОЙКИ -->
    <div class="upg-settings-overlay" id="settingsOverlay" onmousedown="onSettingsOverlayMouseDown(event)">
        <div class="upg-settings-modal" onmousedown="event.stopPropagation()">
            <div class="upg-settings-head">
                <h2>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
                    Настройки
                </h2>
                <button type="button" class="upg-settings-close" onclick="closeSettingsModal()">✕</button>
            </div>
            <div class="upg-settings-body">
                <div class="upg-settings-section">
                    <div class="upg-settings-section-head">
                        <span>Быстрый подбор</span>
                        <button type="button" class="upg-settings-link" onclick="resetAllQuickPicks()">По умолчанию</button>
                    </div>
                    <div class="upg-quickpick-groups">
                        <div class="upg-quickpick-group">
                            <div class="upg-quickpick-label">Кнопки быстрого выбора коэффициента</div>
                            <div class="upg-quickpick-row" id="quickMultRow">
                                <button type="button" class="upg-quickpick-btn" onclick="editQuickMult(0)">X2</button>
                                <button type="button" class="upg-quickpick-btn" onclick="editQuickMult(1)">X5</button>
                                <button type="button" class="upg-quickpick-btn" onclick="editQuickMult(2)">X10</button>
                                <button type="button" class="upg-quickpick-reset" onclick="resetQuickMult()" title="Сбросить"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7"></path><path d="M3 4v5h5"></path></svg></button>
                            </div>
                        </div>
                        <div class="upg-quickpick-group">
                            <div class="upg-quickpick-label">Кнопки быстрого выбора процента</div>
                            <div class="upg-quickpick-row" id="quickPctRow">
                                <button type="button" class="upg-quickpick-btn" onclick="editQuickPct(0)">30%</button>
                                <button type="button" class="upg-quickpick-btn" onclick="editQuickPct(1)">50%</button>
                                <button type="button" class="upg-quickpick-btn" onclick="editQuickPct(2)">70%</button>
                                <button type="button" class="upg-quickpick-reset" onclick="resetQuickPct()" title="Сбросить"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7"></path><path d="M3 4v5h5"></path></svg></button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="upg-settings-section">
                    <div class="upg-settings-section-head"><span>Звук в апгрейде</span></div>
                    <label class="upg-radio-opt">
                        <input type="radio" name="soundOpt" id="soundOptOn" value="on" onchange="onSoundOptChange()">
                        <div class="upg-radio-dot"></div>
                        <div><div class="upg-radio-title">Включен</div><div class="upg-radio-sub">По умолчанию. Звук кнопок, анимации и результата</div></div>
                    </label>
                    <label class="upg-radio-opt">
                        <input type="radio" name="soundOpt" id="soundOptOff" value="off" onchange="onSoundOptChange()">
                        <div class="upg-radio-dot"></div>
                        <div><div class="upg-radio-title">Выключен</div><div class="upg-radio-sub">Апгрейд работает без звука</div></div>
                    </label>
                </div>
            </div>
            <div class="upg-settings-foot">
                <button type="button" class="upg-settings-save" onclick="saveSettingsAndClose()">Сохранить и закрыть</button>
            </div>
        </div>
    </div>

</div>

<!-- ВВОД ЗНАЧЕНИЯ -->
<div class="upg-ask-overlay" id="askOverlay">
    <form class="upg-ask" id="askForm" role="dialog" aria-modal="true" aria-labelledby="askTitle" novalidate>
        <div class="upg-ask-title" id="askTitle"></div>
        <div class="upg-ask-hint" id="askHint"></div>
        <input type="text" id="askInput" inputmode="decimal" autocomplete="off" aria-labelledby="askTitle">
        <div class="upg-ask-error" id="askError" role="alert"></div>
        <div class="upg-ask-actions">
            <button type="button" id="askCancel">Отмена</button>
            <button type="submit">Сохранить</button>
        </div>
    </form>
</div>

<!-- ПОДТВЕРЖДЕНИЕ ПОКУПКИ -->
<div class="upg-buy-confirm-overlay" id="shopConfirmOverlay" onclick="closeShopConfirm()" aria-hidden="true">
    <div class="upg-buy-confirm" role="dialog" aria-modal="true" aria-labelledby="shopConfirmTitle" onclick="event.stopPropagation()">
        <div class="upg-buy-confirm-head">
            <div class="upg-buy-confirm-title" id="shopConfirmTitle">Подтверждение покупки</div>
            <div class="upg-buy-confirm-sub">Проверь предметы и количество перед оплатой</div>
        </div>
        <div class="upg-buy-confirm-list" id="shopConfirmList"></div>
        <div class="upg-buy-confirm-summary">
            <span>Итого <b id="shopConfirmCount">0</b> шт.</span>
            <strong><span id="shopConfirmTotal" style="color:inherit;font-size:inherit;font-weight:inherit">0.00</span> <?= $coin ?></strong>
        </div>
        <div class="upg-buy-confirm-actions">
            <button type="button" class="upg-buy-cancel" onclick="closeShopConfirm()">Отменить</button>
            <button type="button" class="upg-buy-approve" onclick="confirmShopPurchase()">Подтвердить</button>
        </div>
    </div>
</div>

<!-- КЕШБЕК-РУЛЕТКА (5% за апгрейд от 100 G) -->
<div class="upg-cashback-overlay" id="cashbackOverlay">
    <div class="upg-cashback-modal">
        <button type="button" class="upg-cashback-close" id="cashbackCloseBtn" title="Закрыть">✕</button>
        <div class="upg-cashback-title"><i class="fa-solid fa-gift"></i> Кешбек за апгрейд <span>5%</span></div>
        <div class="upg-cashback-sub">Крутим и узнаём, какой предмет придёт в кешбек</div>
        <div class="upg-cashback-track-wrap">
            <div class="upg-cashback-marker"></div>
            <div class="upg-cashback-track" id="cashbackTrack"></div>
        </div>
        <div class="upg-cashback-result" id="cashbackResult">
            <div class="upg-cashback-result-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="4 12 10 18 20 6"></polyline></svg></div>
            <div class="upg-cashback-result-name" id="cashbackResultName"></div>
            <div class="upg-cashback-result-price" id="cashbackResultPrice"></div>
            <button type="button" class="upg-cashback-take" onclick="closeCashbackRoulette()">Забрать предмет</button>
            <div class="upg-cashback-result-hint">Предмет появится в инвентаре</div>
        </div>
    </div>
</div>

<script>
/* ═══════════════════════════════════════════════
   AURAWIN · UPGRADE — единый скрипт
   ═══════════════════════════════════════════════ */
var GUEST     = <?= $is_logged ? 'false' : 'true' ?>;
var LOGIN_URL = '/standoff.php';   // куда вести гостя, если на сайте нет готовой кнопки входа
var COIN      = <?= json_encode($coin) ?>;
var MAX_BUCKET = 4;                // жёсткий лимит: 4 скина в одном апгрейде
var SHOP_PER_PAGE = 12, TARGET_PER_PAGE = 12, INV_PER_PAGE = 12;
var RING_C = 2 * Math.PI * 96;
var REDUCED = !!(window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches);

var selBucket = [], selTo = null, curMult = 2;
var isUpgrading = false, upgradeResultVisible = false;
var currentChance = 0, ringShownChance = 0, ringAnimRAF = null;
var spinRAF = null, orbitAngle = 0, orbitReturnRAF = null;
var rColors = { gold:'#ffd24a', red:'#eb4b4b', pink:'#ff3fa4', purple:'#a855f7', blue:'#6174ff', goluboy:'#75bdec' };

function $(id) { return document.getElementById(id); }
function clamp(v, a, b) { return Math.max(a, Math.min(b, v)); }
function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
function stBadge(flag) { return flag ? '<span class="stattrak-badge"><img src="/media/stattrak.png" alt="ST"></span> ' : ''; }
function normalizeStatTrakFlag(raw) {
    if (raw === true || raw === 1 || raw === '1') return true;
    var v = String(raw == null ? '' : raw).toLowerCase().trim();
    return v === 'yes' || v === 'true' || v === 'stattrak';
}
function normalizeUpgradeRarity(r) {
    r = String(r || 'blue').toLowerCase().trim();
    var map = { lightblue:'goluboy','light-blue':'goluboy',cyan:'goluboy','голубой':'goluboy',uncommon:'goluboy',
        rare:'blue','синий':'blue', epic:'purple','фиолетовый':'purple', legendary:'pink','розовый':'pink',
        arcane:'red','красный':'red', nameless:'gold','золотой':'gold', yellow:'gold' };
    return map[r] || (['goluboy','blue','purple','pink','red','gold'].indexOf(r) !== -1 ? r : 'blue');
}

/* ═══ НАСТРОЙКИ ═══ */
var DEFAULT_SETTINGS = { quickMults: [2, 5, 10], quickPcts: [30, 50, 70], sound: true, fastScroll: false };
var SETTINGS_KEY = 'upgradeSettingsV1';
function loadSettings() {
    var out = JSON.parse(JSON.stringify(DEFAULT_SETTINGS));
    try {
        var p = JSON.parse(localStorage.getItem(SETTINGS_KEY) || 'null');
        if (p) {
            if (Array.isArray(p.quickMults) && p.quickMults.length === 3) out.quickMults = p.quickMults;
            if (Array.isArray(p.quickPcts) && p.quickPcts.length === 3) out.quickPcts = p.quickPcts;
            if (typeof p.sound === 'boolean') out.sound = p.sound;
            if (typeof p.fastScroll === 'boolean') out.fastScroll = p.fastScroll;
        }
    } catch (e) {}
    return out;
}
function persistSettings() { try { localStorage.setItem(SETTINGS_KEY, JSON.stringify(userSettings)); } catch (e) {} }
var userSettings = loadSettings();
var draftSettings = null;

/* ═══ ЗВУК (WebAudio, без файлов) ═══ */
var AUD = { ctx: null, master: null, noise: null, lastCount: 0 };
function actx() {
    if (userSettings.sound === false) return null;
    if (!AUD.ctx) {
        try {
            var C = window.AudioContext || window.webkitAudioContext;
            AUD.ctx = new C();
            var comp = AUD.ctx.createDynamicsCompressor();
            comp.threshold.value = -16; comp.ratio.value = 5;
            AUD.master = AUD.ctx.createGain(); AUD.master.gain.value = 0.9;
            AUD.master.connect(comp); comp.connect(AUD.ctx.destination);
            var n = AUD.ctx.sampleRate, b = AUD.ctx.createBuffer(1, n, n), d = b.getChannelData(0);
            for (var i = 0; i < n; i++) d[i] = Math.random() * 2 - 1;
            AUD.noise = b;
        } catch (e) { AUD.ctx = null; return null; }
    }
    if (AUD.ctx.state === 'suspended') { try { AUD.ctx.resume(); } catch (e) {} }
    return AUD.ctx;
}
function tone(f, d, type, v, o) {
    var c = actx(); if (!c) return; o = o || {};
    try {
        var t = c.currentTime + (o.delay || 0), osc = c.createOscillator(), g = c.createGain();
        osc.type = type || 'sine';
        osc.frequency.setValueAtTime(f, t);
        if (o.to) osc.frequency.exponentialRampToValueAtTime(Math.max(20, o.to), t + d);
        g.gain.setValueAtTime(0.0001, t);
        g.gain.linearRampToValueAtTime(v || 0.05, t + 0.004);
        g.gain.exponentialRampToValueAtTime(0.0001, t + d);
        if (o.lp) { var fl = c.createBiquadFilter(); fl.type = 'lowpass'; fl.frequency.value = o.lp; osc.connect(fl); fl.connect(g); }
        else osc.connect(g);
        g.connect(AUD.master); osc.start(t); osc.stop(t + d + 0.03);
    } catch (e) {}
}
function noiseBurst(f, d, v, o) {
    var c = actx(); if (!c) return; o = o || {};
    try {
        var t = c.currentTime + (o.delay || 0), s = c.createBufferSource(); s.buffer = AUD.noise;
        var fl = c.createBiquadFilter(); fl.type = o.ft || 'bandpass'; fl.Q.value = o.q || 1;
        fl.frequency.setValueAtTime(f, t);
        if (o.to) fl.frequency.exponentialRampToValueAtTime(Math.max(40, o.to), t + d);
        var g = c.createGain();
        g.gain.setValueAtTime(0.0001, t);
        g.gain.linearRampToValueAtTime(v || 0.04, t + (o.a || 0.01));
        g.gain.exponentialRampToValueAtTime(0.0001, t + d);
        s.connect(fl); fl.connect(g); g.connect(AUD.master);
        s.start(t, Math.random() * 0.5); s.stop(t + d + 0.03);
    } catch (e) {}
}
var LADDER = [523.25, 587.33, 659.25, 783.99, 880, 987.77];
var SFX = {
    click:  function () { tone(760, 0.055, 'sine', 0.045, { to: 430 }); },
    select: function (n) { var f = LADDER[clamp((n || 1) - 1, 0, 5)]; tone(f, 0.16, 'triangle', 0.06, { lp: 4200 }); tone(f * 2, 0.1, 'sine', 0.02, { delay: 0.02 }); },
    remove: function () { tone(540, 0.11, 'triangle', 0.05, { to: 300, lp: 3000 }); },
    target: function () { tone(659.25, 0.12, 'triangle', 0.05, { lp: 4200 }); tone(987.77, 0.18, 'sine', 0.04, { delay: 0.07 }); },
    deny:   function () { tone(190, 0.16, 'square', 0.06, { to: 140, lp: 900 }); tone(190, 0.18, 'square', 0.05, { to: 130, lp: 900, delay: 0.12 }); },
    grow:   function (target, dur) { var d = clamp(dur / 1000, 0.3, 1.6); tone(220, d, 'sine', 0.022, { to: 220 + target * 7 }); },
    count:  function (p) { var n = performance.now(); if (n - AUD.lastCount < 42) return; AUD.lastCount = n; tone(620 + p * 10, 0.028, 'sine', 0.02); },
    whoosh: function (fast) { noiseBurst(260, fast ? 0.32 : 0.75, 0.06, { to: 3400, q: 0.9, a: 0.12 }); tone(110, fast ? 0.3 : 0.6, 'sawtooth', 0.04, { to: 260, lp: 700 }); },
    tick:   function (s) { s = clamp(s, 0, 1); var f = 1500 - s * 500 + Math.random() * 60; tone(f, 0.032, 'square', 0.03 + (1 - s) * 0.03, { to: f * 0.62, lp: 5200 }); },
    edge:   function () { tone(1700, 0.1, 'triangle', 0.045, { lp: 6000 }); tone(2550, 0.08, 'sine', 0.02, { delay: 0.01 }); },
    land:   function (win) { tone(130, 0.2, 'sine', 0.085, { to: 62 }); noiseBurst(900, 0.12, 0.04, { to: 200, q: 1.4 }); if (win) tone(1318, 0.1, 'triangle', 0.025, { delay: 0.04 }); },
    win:    function () { [523.25, 659.25, 783.99, 1046.5].forEach(function (f, i) { tone(f, 0.5, 'triangle', 0.07, { lp: 5200, delay: i * 0.075 }); tone(f * 2, 0.35, 'sine', 0.02, { delay: i * 0.075 + 0.01 }); }); },
    bigwin: function () { [523.25, 659.25, 783.99, 1046.5, 1318.5, 1568].forEach(function (f, i) { tone(f, 0.7, 'sawtooth', 0.06, { lp: 3000, delay: i * 0.07 }); }); },
    lose:   function () { tone(330, 0.6, 'sawtooth', 0.065, { to: 98, lp: 900 }); tone(247, 0.75, 'sawtooth', 0.05, { to: 74, lp: 700, delay: 0.1 }); },
    coin:   function () { tone(1318.5, 0.08, 'square', 0.04, { lp: 5000 }); tone(1760, 0.22, 'square', 0.04, { lp: 5000, delay: 0.07 }); },
    roll:   function (v) { tone(900 + (v || 0) * 400, 0.035, 'square', 0.03, { to: 520, lp: 4200 }); }
};
['pointerdown', 'keydown', 'touchstart'].forEach(function (ev) { window.addEventListener(ev, function () { actx(); }, { passive: true }); });

/* ═══ ТОСТЫ ═══ */
function showToast(type, title, sub, duration) {
    duration = duration || 4200;
    var stack = $('toastStack'); if (!stack) return;
    if (type === 'error' && /Максимум/i.test(String(title || ''))) SFX.deny();
    var isError = type === 'error';
    var toast = document.createElement('div');
    toast.className = 'upg-toast ' + (isError ? 'toast-error' : 'toast-success');
    var icon = isError
        ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>'
        : '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>';
    toast.innerHTML = '<div class="upg-toast-icon">' + icon + '</div><div class="upg-toast-body"><div class="upg-toast-title"></div>' + (sub ? '<div class="upg-toast-sub"></div>' : '') + '</div><button type="button" class="upg-toast-close" aria-label="Закрыть">&#10005;</button><div class="upg-toast-bar" style="animation-duration:' + duration + 'ms"></div>';
    toast.querySelector('.upg-toast-title').textContent = title || '';
    if (sub) toast.querySelector('.upg-toast-sub').textContent = sub;
    stack.appendChild(toast);
    while (stack.children.length > 3) stack.removeChild(stack.firstElementChild);
    var removed = false, timer;
    function rm() { if (removed) return; removed = true; clearTimeout(timer); toast.classList.add('toast-out'); setTimeout(function () { toast.remove(); }, 300); }
    timer = setTimeout(rm, duration);
    toast.querySelector('.upg-toast-close').addEventListener('click', rm);
}

/* ═══ БАЛАНС ═══ */
function updateBalanceStrip(nb, win) {
    nb = parseFloat(nb); if (!isFinite(nb)) return;
    var el = $('user-balance'); if (el) el.textContent = nb.toFixed(2) + ' G';
    if (typeof window.updateBalance === 'function') { try { window.updateBalance(nb); } catch (e) {} }
    if (win) setTimeout(SFX.coin, 250);
}

/* ═══ ДАННЫЕ ═══ */
var allItemsData = [];
document.querySelectorAll('#tgtGrid .upg-card').forEach(function (c) {
    allItemsData.push({
        el: c, item_id: c.dataset.itemId, price: parseFloat(c.dataset.price), name: c.dataset.name,
        img: c.dataset.img, rarity: c.dataset.rarity, stattrak: c.dataset.stattrak === '1'
    });
});
var invCards = null, tgtCards = null;
function getInvCards() { if (!invCards) invCards = document.querySelectorAll('#invGrid .upg-card'); return invCards; }
function getTgtCards() { if (!tgtCards) tgtCards = document.querySelectorAll('#tgtGrid .upg-card'); return tgtCards; }
function bucketTotal() { return selBucket.reduce(function (s, it) { return s + it.price; }, 0); }
function calcTargetPrice() { if (!selBucket.length) return 0; var t = bucketTotal(); return curMult <= 1 ? t / curMult : t * curMult; }

/* ═══ ЛОК ВО ВРЕМЯ АПГРЕЙДА ═══ */
function setUpgradeLock(locked) {
    isUpgrading = locked;
    var o = $('tgtLockOverlay'); if (o) o.classList.toggle('is-active', locked);
}

/* ═══ ПРОЦЕНТЫ / МНОЖИТЕЛИ ═══ */
function fmtNum(n) { return n % 1 === 0 ? String(n) : n.toFixed(1); }
function applyQuickPicksToMultsList(active) {
    var list = $('multsList'); if (!list) return;
    var cur = active !== undefined ? active : curMult;
    list.innerHTML = '';
    function add(label, val) {
        var b = document.createElement('button');
        b.type = 'button'; b.className = 'upg-mult'; b.textContent = label;
        if (Math.abs(val - cur) < 0.0001) b.classList.add('active');
        b.addEventListener('click', function (e) { setMult(val, b, e); });
        list.appendChild(b);
    }
    userSettings.quickPcts.forEach(function (p) { add(fmtNum(p) + '%', p / 100); });
    userSettings.quickMults.forEach(function (m) { add('X' + fmtNum(m), m); });
    if (!list.querySelector('.upg-mult.active')) {
        var first = list.querySelectorAll('.upg-mult')[userSettings.quickPcts.length];
        if (first) { first.classList.add('active'); curMult = userSettings.quickMults[0]; }
    }
}
function setMult(v, btn, ev) {
    if (ev) { ev.preventDefault(); ev.stopPropagation(); }
    if (isUpgrading) return false;
    if (upgradeResultVisible) startNewUpgrade();
    SFX.click();
    curMult = v;
    document.querySelectorAll('#multsList .upg-mult').forEach(function (b) { b.classList.remove('active'); });
    btn.classList.add('active');
    if (selBucket.length) autoPickTarget();
    recalc();
    return false;
}
function syncFastModeCheckbox() { var cb = $('fastMode'); if (cb) cb.checked = !!userSettings.fastScroll; }

/* ═══ НАСТРОЙКИ (окно) ═══ */
function renderQuickPickButtons() {
    var mr = $('quickMultRow'), pr = $('quickPctRow');
    if (mr) { var mb = mr.querySelectorAll('.upg-quickpick-btn'); draftSettings.quickMults.forEach(function (m, i) { if (mb[i]) mb[i].textContent = 'X' + fmtNum(m); }); }
    if (pr) { var pb = pr.querySelectorAll('.upg-quickpick-btn'); draftSettings.quickPcts.forEach(function (p, i) { if (pb[i]) pb[i].textContent = fmtNum(p) + '%'; }); }
}
function openSettingsModal() {
    SFX.click();
    draftSettings = JSON.parse(JSON.stringify(userSettings));
    renderQuickPickButtons();
    $('soundOptOn').checked = draftSettings.sound === true;
    $('soundOptOff').checked = draftSettings.sound === false;
    $('settingsOverlay').classList.add('is-open');
}
function closeSettingsModal() { SFX.click(); $('settingsOverlay').classList.remove('is-open'); draftSettings = null; }
function onSettingsOverlayMouseDown(e) { if (e.target && e.target.id === 'settingsOverlay') closeSettingsModal(); }
var askCheck = null;
function askValue(title, hint, value, errorText, isValid, onOk) {
    $('askTitle').textContent = title; $('askHint').textContent = hint; $('askError').textContent = errorText;
    $('askInput').value = value; $('askForm').classList.remove('has-error');
    askCheck = { isValid: isValid, onOk: onOk };
    $('askOverlay').classList.add('is-open');
    $('askInput').focus(); $('askInput').select();
}
function closeAsk() { askCheck = null; $('askOverlay').classList.remove('is-open'); }
$('askForm').addEventListener('submit', function (e) {
    e.preventDefault();
    if (!askCheck) return;
    var v = Number(String($('askInput').value).trim().replace(',', '.'));
    if (!isFinite(v) || !askCheck.isValid(v)) { $('askForm').classList.add('has-error'); SFX.deny(); return; }
    askCheck.onOk(Math.round(v * 100) / 100); closeAsk(); SFX.click();
});
$('askInput').addEventListener('input', function () { $('askForm').classList.remove('has-error'); });
$('askCancel').addEventListener('click', function () { SFX.click(); closeAsk(); });
$('askOverlay').addEventListener('mousedown', function (e) { if (e.target === this) closeAsk(); });
document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeAsk(); });

function editQuickMult(i) {
    SFX.click();
    askValue('Множитель кнопки', 'Например: 2, 3 или 7.5', draftSettings.quickMults[i], 'Введите число больше 1',
        function (v) { return Math.round(v * 100) / 100 > 1; },
        function (v) { if (!draftSettings) return; draftSettings.quickMults[i] = v; renderQuickPickButtons(); });
}
function editQuickPct(i) {
    SFX.click();
    askValue('Процент кнопки', 'От 1 до 99', draftSettings.quickPcts[i], 'Введите число от 1 до 99',
        function (v) { return v >= 1 && v <= 99; },
        function (v) { if (!draftSettings) return; draftSettings.quickPcts[i] = v; renderQuickPickButtons(); });
}
function resetQuickMult() { SFX.click(); draftSettings.quickMults = DEFAULT_SETTINGS.quickMults.slice(); renderQuickPickButtons(); }
function resetQuickPct()  { SFX.click(); draftSettings.quickPcts  = DEFAULT_SETTINGS.quickPcts.slice();  renderQuickPickButtons(); }
function resetAllQuickPicks() { SFX.click(); draftSettings.quickMults = DEFAULT_SETTINGS.quickMults.slice(); draftSettings.quickPcts = DEFAULT_SETTINGS.quickPcts.slice(); renderQuickPickButtons(); }
function onSoundOptChange() { draftSettings.sound = $('soundOptOn').checked; if (draftSettings.sound) { userSettings.sound = true; SFX.click(); } }
function saveSettingsAndClose() {
    userSettings = draftSettings || userSettings;
    persistSettings(); applyQuickPicksToMultsList(); syncFastModeCheckbox();
    SFX.click(); $('settingsOverlay').classList.remove('is-open'); draftSettings = null;
}

/* ═══ ВЫБОР ПРЕДМЕТОВ ═══ */
function pickFrom(el) {
    if (isUpgrading) return;
    if (upgradeResultVisible) startNewUpgrade();
    resetUpgradeUI();
    var dropId = el.dataset.dropId;
    var idx = selBucket.findIndex(function (it) { return String(it.drop_id) === String(dropId); });
    if (idx !== -1) {
        selBucket.splice(idx, 1); el.classList.remove('selected'); SFX.remove();
    } else {
        if (selBucket.length >= MAX_BUCKET) {
            showToast('error', 'Максимум 4 скина', 'В одном апгрейде можно использовать не больше 4 предметов', 4600);
            return;
        }
        selBucket.push({
            drop_id: dropId, item_id: el.dataset.itemId, price: parseFloat(el.dataset.price),
            name: el.dataset.name, img: el.dataset.img, rarity: normalizeUpgradeRarity(el.dataset.rarity),
            stattrak: el.dataset.stattrak === '1'
        });
        el.classList.add('selected'); SFX.select(selBucket.length);
    }
    renderBucket(); autoPickTarget(); recalc();
}

function pickTo(el) {
    if (isUpgrading) return;
    if (upgradeResultVisible) startNewUpgrade();
    resetUpgradeUI();
    var was = selTo && selTo.item_id;
    getTgtCards().forEach(function (c) { c.classList.remove('selected'); });
    el.classList.add('selected');
    selTo = {
        item_id: el.dataset.itemId, price: parseFloat(el.dataset.price), name: el.dataset.name,
        img: el.dataset.img, rarity: normalizeUpgradeRarity(el.dataset.rarity), stattrak: el.dataset.stattrak === '1'
    };
    if (String(was) !== String(selTo.item_id)) SFX.target();
    renderToSlot(); recalc();
}

function autoPickTarget() {
    if (!selBucket.length) return;
    var tp = calcTargetPrice(), best = null, bd = Infinity;
    allItemsData.forEach(function (it) { var d = Math.abs(it.price - tp); if (d < bd) { bd = d; best = it; } });
    if (best) {
        getTgtCards().forEach(function (c) { c.classList.remove('selected'); });
        best.el.classList.add('selected');
        selTo = { item_id: best.item_id, price: best.price, name: best.name, img: best.img, rarity: normalizeUpgradeRarity(best.rarity), stattrak: best.stattrak };
        renderToSlot();
    }
    refreshTargetPagination(true);
}

function nameHtml(full, st, nameCls, subCls) {
    var p = String(full || '').split(' | '), sub = p.slice(1).join(' | ');
    return '<div class="' + nameCls + '">' + stBadge(st) + esc(p[0]) + '</div>' + (sub ? '<div class="' + subCls + '">' + esc(sub) + '</div>' : '');
}
function renderBucket() {
    if (selBucket.length > MAX_BUCKET) selBucket.splice(MAX_BUCKET);
    var grid = $('bucketGrid'), empty = $('bucketEmpty'), total = $('bucketTotal'), slider = $('sliderWrap');
    if (!selBucket.length) {
        grid.innerHTML = ''; grid.classList.add('is-empty'); grid.removeAttribute('data-count');
        empty.style.display = 'flex'; total.style.display = 'none'; slider.style.display = 'none';
        return;
    }
    empty.style.display = 'none'; total.style.display = 'flex'; slider.style.display = '';
    grid.classList.remove('is-empty');
    grid.setAttribute('data-count', String(selBucket.length));
    var single = selBucket.length === 1;
    grid.innerHTML = '';
    selBucket.forEach(function (it) {
        var card = document.createElement('div');
        card.className = 'upg-bucket-card rarity-' + it.rarity + (single ? ' big' : '');
        card.onclick = function () { removeFromBucket(it.drop_id); };
        card.innerHTML =
            '<div class="upg-bucket-card-rm">✕</div>' +
            nameHtml(it.name, it.stattrak, 'upg-bucket-card-name', 'upg-bucket-card-sub') +
            '<img src="' + esc(it.img) + '" alt="">' +
            '<div class="upg-bucket-card-price">' + it.price.toFixed(2) + ' ' + COIN + '</div>' +
            '<div class="upg-bucket-card-rarity-bar"></div>';
        grid.appendChild(card);
    });
    $('bucketCount').textContent = selBucket.length;
    $('bucketTotalVal').textContent = bucketTotal().toFixed(2) + ' G';
    $('sliderMaxLbl').textContent = bucketTotal().toFixed(2) + ' G';
    updateSlider();
}

function removeFromBucket(dropId) {
    if (upgradeResultVisible || isUpgrading) return;
    SFX.remove();
    var idx = selBucket.findIndex(function (it) { return String(it.drop_id) === String(dropId); });
    if (idx !== -1) selBucket.splice(idx, 1);
    var card = document.querySelector('#invGrid .upg-card[data-drop-id="' + dropId + '"]');
    if (card) card.classList.remove('selected');
    renderBucket();
    if (selBucket.length) autoPickTarget(); else refreshTargetPagination(true);
    recalc();
}

function renderToSlot() {
    var s = $('slotTo');
    s.className = 'upg-slot-card has-item rarity-' + selTo.rarity;
    s.innerHTML =
        '<button type="button" class="upg-slot-rm" onclick="clearTo()">✕</button>' +
        '<div class="upg-slot-content">' +
            nameHtml(selTo.name, selTo.stattrak, 'upg-slot-name', 'upg-slot-sub') +
            '<img src="' + esc(selTo.img) + '" class="upg-slot-img" alt="">' +
            '<div class="upg-slot-price">' + parseFloat(selTo.price).toFixed(2) + ' ' + COIN + '</div>' +
            '<div class="upg-slot-rarity-bar"></div>' +
        '</div>';
}
function slotPlaceholder() {
    var s = $('slotTo');
    s.className = 'upg-slot-card';
    s.innerHTML =
        '<div class="upg-slot-ph" id="slotToPh">' +
            '<div class="upg-slot-ph-icon"><img src="/media/upgrade-receive.png" alt=""></div>' +
            '<div class="upg-slot-ph-title">Выбери предмет</div>' +
            '<div class="upg-slot-ph-sub">Предмет, который ты хочешь получить</div>' +
        '</div>';
}
function clearTo() {
    if (isUpgrading) return;
    resetUpgradeUI(); SFX.click();
    selTo = null; slotPlaceholder();
    getTgtCards().forEach(function (c) { c.classList.remove('selected'); });
    recalc();
}
function updateSlider() {
    if (!selBucket.length || !selTo) return;
    $('sliderFill').style.width = Math.min(100, (bucketTotal() / selTo.price) * 100) + '%';
}

/* ═══ КОЛЬЦО ═══ */
(function () {
    var g = $('uwTicks'); if (!g) return;
    var NS = 'http://www.w3.org/2000/svg';
    for (var i = 0; i < 72; i++) {
        var a = i * 5 * Math.PI / 180, major = i % 6 === 0, r1 = 79, r2 = major ? 85 : 82;
        var l = document.createElementNS(NS, 'line');
        l.setAttribute('x1', (120 + r1 * Math.sin(a)).toFixed(2)); l.setAttribute('y1', (120 - r1 * Math.cos(a)).toFixed(2));
        l.setAttribute('x2', (120 + r2 * Math.sin(a)).toFixed(2)); l.setAttribute('y2', (120 - r2 * Math.cos(a)).toFixed(2));
        if (major) l.setAttribute('class', 'major');
        g.appendChild(l);
    }
})();

function drawRingAt(chance) {
    var arc = $('uwArc'), pct = $('ringPct'); if (!arc) return;
    arc.setAttribute('stroke-dasharray', (RING_C * chance / 100).toFixed(2) + ' ' + (RING_C + 2).toFixed(2));
    arc.setAttribute('transform', 'rotate(' + (90 - chance * 1.8).toFixed(2) + ' 120 120)');
    if (pct) pct.innerHTML = chance.toFixed(1) + '<i class="aw-pct-sign">%</i>';
}
function animateRingTo(target) {
    if (ringAnimRAF) { cancelAnimationFrame(ringAnimRAF); ringAnimRAF = null; }
    var cont = $('ringContainer'), from = ringShownChance, delta = target - from;
    if (Math.abs(delta) < 0.05) { ringShownChance = target; drawRingAt(target); return; }
    var dur = REDUCED ? 1 : clamp(600 + Math.abs(delta) * 14, 650, 1300);
    if (delta > 0) SFX.grow(target, dur);
    var t0 = null, lastStep = -1;
    (function frame(ts) {
        if (t0 === null) t0 = ts;
        var t = clamp((ts - t0) / dur, 0, 1), e = 1 - Math.pow(1 - t, 3);
        ringShownChance = from + delta * e; drawRingAt(ringShownChance);
        var step = Math.floor(ringShownChance / 3);
        if (step !== lastStep) { lastStep = step; if (delta > 0) SFX.count(ringShownChance); }
        if (t < 1) ringAnimRAF = requestAnimationFrame(frame);
        else { ringShownChance = target; drawRingAt(target); ringAnimRAF = null; }
    })(performance.now());
}
function setRingChevronVisible(show) {
    var c = $('ringChevron'); if (c) c.classList.toggle('is-hiding', !show);
}

function recalc() {
    var btn = $('upgradeBtn'), tw = $('ringTextWrap');
    if (GUEST) return;
    if (!selBucket.length || !selTo) {
        animateRingTo(0); btn.disabled = true; currentChance = 0;
        returnOrbitToTop(true); setRingChevronVisible(true);
        if (tw) tw.style.display = 'none';
        return;
    }
    setRingChevronVisible(false);
    if (tw) tw.style.display = 'flex';
    currentChance = clamp((bucketTotal() / selTo.price) * 100, 1, 95);
    animateRingTo(currentChance);
    updateSlider();
    btn.disabled = false;
}

function returnOrbitToTop(animate) {
    var orbit = $('ringOrbit'); if (!orbit) return;
    if (spinRAF) { cancelAnimationFrame(spinRAF); spinRAF = null; }
    if (orbitReturnRAF) { cancelAnimationFrame(orbitReturnRAF); orbitReturnRAF = null; }
    var norm = ((orbitAngle % 360) + 360) % 360, delta = -norm;
    if (delta < -180) delta += 360;
    var target = orbitAngle + delta;
    if (animate === false || Math.abs(delta) < 0.15 || REDUCED) { orbitAngle = target; orbit.style.transform = 'rotate(' + orbitAngle + 'deg)'; return; }
    var start = orbitAngle, t0 = null;
    (function frame(ts) {
        if (t0 === null) t0 = ts;
        var t = Math.min((ts - t0) / 620, 1);
        orbitAngle = start + (target - start) * (1 - Math.pow(1 - t, 3));
        orbit.style.transform = 'rotate(' + orbitAngle + 'deg)';
        if (t < 1) orbitReturnRAF = requestAnimationFrame(frame); else { orbitAngle = target; orbitReturnRAF = null; }
    })(performance.now());
}

/* ═══ ВРАЩЕНИЕ ═══ */
function rot(from, to, dur, ease, onFrame) {
    var orbit = $('ringOrbit');
    return new Promise(function (resolve) {
        if (REDUCED) { orbitAngle = to; orbit.style.transform = 'rotate(' + to + 'deg)'; resolve(); return; }
        var t0 = performance.now();
        (function f(now) {
            var t = Math.min(1, (now - t0) / dur);
            orbitAngle = from + (to - from) * ease(t);
            orbit.style.transform = 'rotate(' + orbitAngle + 'deg)';
            if (onFrame) onFrame(now);
            if (t < 1) spinRAF = requestAnimationFrame(f); else { orbitAngle = to; spinRAF = null; resolve(); }
        })(t0);
    });
}
function easeInOut(t) { return t < .5 ? 2 * t * t : 1 - Math.pow(-2 * t + 2, 2) / 2; }

function spinArrow(data) {
    if (spinRAF) { cancelAnimationFrame(spinRAF); spinRAF = null; }
    if (orbitReturnRAF) { cancelAnimationFrame(orbitReturnRAF); orbitReturnRAF = null; }
    var orbit = $('ringOrbit'), cont = $('ringContainer');
    var fast = !!($('fastMode') && $('fastMode').checked), chance = currentChance;

    var zone = (chance / 100) * 360, zs = 180 - zone / 2, ze = 180 + zone / 2, land;
    if (data.win) {
        var m1 = Math.min(4, zone / 4);
        land = zs + m1 + Math.random() * Math.max(1, zone - 2 * m1);
    } else {
        var lz = 360 - zone, m2 = Math.min(4, lz / 4);
        land = (ze + m2 + Math.random() * Math.max(1, lz - 2 * m2)) % 360;
    }

    cont.classList.remove('is-win', 'is-lose');
    cont.classList.add('is-busy');
    SFX.whoosh(fast);

    (async function () {
        try {
            if (!fast && !REDUCED) await rot(orbitAngle, orbitAngle - 9, 240, easeInOut);
            var cur = ((orbitAngle % 360) + 360) % 360, diff = (land - cur + 360) % 360;
            var from = orbitAngle, to = from + (fast ? 3 : 6) * 360 + diff;
            var prev = from, prevT = performance.now(), sector = Math.floor(from / 8), prevIn = (cur >= zs && cur <= ze);
            await rot(from, to, REDUCED ? 600 : (fast ? 1000 : 4400),
                function (t) { return 1 - Math.pow(1 - t, fast ? 3.6 : 4.4); },
                function (now) {
                    var speed = Math.abs(orbitAngle - prev) / Math.max(1, now - prevT);
                    prev = orbitAngle; prevT = now;
                    orbit.style.setProperty('--trail', Math.min(1, speed / 1.1).toFixed(2));
                    var s = Math.floor(orbitAngle / 8);
                    if (s !== sector) { sector = s; SFX.tick(Math.min(1, speed / 1.2)); }
                    var m = ((orbitAngle % 360) + 360) % 360, inz = (m >= zs && m <= ze);
                    if (inz !== prevIn) { prevIn = inz; SFX.edge(); }
                });
            orbit.style.setProperty('--trail', '0');
            cont.classList.remove('is-busy');
            var fl = document.createElement('div');
            fl.className = 'uw-flash'; fl.style.setProperty('--f', data.win ? 'rgba(74,222,128,.75)' : 'rgba(224,64,78,.7)');
            cont.appendChild(fl); setTimeout(function () { fl.remove(); }, 950);
            SFX.land(!!data.win);
            setTimeout(function () { showResultInline(data); }, fast ? 250 : 500);
        } catch (e) { console.error(e); showResultInline(data); }
    })();
}

/* ═══ РЕЗУЛЬТАТ ═══ */
function burst(win, big) {
    var cont = $('ringContainer'); if (REDUCED || !cont || !cont.animate) return;
    var colors = win ? ['#4ade80', '#8ff5bd', '#eaa63f', '#e0404e', '#fff'] : ['#e0404e', '#ff9aa6'];
    var n = win ? (big ? 56 : 32) : 12;
    for (var i = 0; i < n; i++) {
        var el = document.createElement('i');
        el.className = 'uw-spark' + (Math.random() > .5 ? ' round' : '');
        el.style.setProperty('--c', colors[i % colors.length]);
        var size = 5 + Math.random() * 7; el.style.width = el.style.height = size + 'px';
        cont.appendChild(el);
        var ang = Math.random() * Math.PI * 2, dist = (win ? 130 : 90) + Math.random() * (win ? 130 : 60);
        var dx = Math.cos(ang) * dist, dy = Math.sin(ang) * dist + (win ? 40 : 20);
        var a = el.animate([
            { transform: 'translate(-50%,-50%) scale(.3)', opacity: 1 },
            { transform: 'translate(calc(-50% + ' + dx + 'px),calc(-50% + ' + dy + 'px)) scale(1) rotate(' + (Math.random() * 540 - 270) + 'deg)', opacity: .95, offset: .6 },
            { transform: 'translate(calc(-50% + ' + dx * 1.1 + 'px),calc(-50% + ' + (dy + 30) + 'px)) scale(.6)', opacity: 0 }
        ], { duration: 900 + Math.random() * 600, easing: 'cubic-bezier(.12,.8,.3,1)' });
        a.onfinish = (function (x) { return function () { x.remove(); }; })(el);
    }
}
var BIGWIN_CHANCE_THRESHOLD = 20, BIGWIN_MULT_THRESHOLD = 5;
function isBigWin(chancePct, mult) { return chancePct < BIGWIN_CHANCE_THRESHOLD || mult >= BIGWIN_MULT_THRESHOLD; }
function fireBigWinCelebration() {
    var anchor = $('upgCenterCol'); if (!anchor) return;
    var label = document.createElement('div');
    label.className = 'upg-bigwin-label'; label.textContent = 'Большой выигрыш!';
    anchor.appendChild(label); setTimeout(function () { label.remove(); }, 2500);
    burst(true, true); SFX.bigwin();
}

function showResultInline(data) {
    var cont = $('ringContainer'), btn = $('upgradeBtn');
    try {
        cont.classList.remove('is-busy', 'is-win', 'is-lose');
        cont.classList.add(data.win ? 'is-win' : 'is-lose');
        $('uwIcoWin').style.display  = data.win ? 'block' : 'none';
        $('uwIcoLose').style.display = data.win ? 'none'  : 'block';
        $('uwOutcomeText').textContent = data.win ? 'УСПЕШНЫЙ АПГРЕЙД' : 'НЕУДАЧНЫЙ АПГРЕЙД';
        $('uwOutcomeSub').textContent = (data.win && data.item) ? '+' + parseFloat(data.item.price).toFixed(2) + ' G' : '−' + bucketTotal().toFixed(2) + ' G';
        upgradeResultVisible = true;

        if (data.win) SFX.win(); else SFX.lose();
        burst(!!data.win);
        if (data.win && isBigWin(currentChance, curMult)) fireBigWinCelebration();

        selBucket.forEach(function (it) { removeInvCard(it.drop_id); });

        if (data.win && data.item) {
            addInvCard(data.item);
            selTo = {
                item_id: data.item.item_id || (selTo ? selTo.item_id : null),
                price: data.item.price, name: data.item.name, img: data.item.img,
                rarity: normalizeUpgradeRarity(data.item.rarity || (selTo ? selTo.rarity : 'blue')),
                stattrak: normalizeStatTrakFlag(data.item.stattrak !== undefined ? data.item.stattrak : data.item.is_stattrak)
            };
            renderToSlot();
            showToast('success', 'Успешный апгрейд', 'Вы получили: ' + data.item.name);
        } else if (!data.win) {
            showToast('error', 'Неудачный апгрейд', 'Предметы были потеряны. Попробуйте ещё раз');
        }
        /* кешбек 5% начисляется независимо от исхода апгрейда */
        if (data.cashback && data.cashback.item) {
            setTimeout(function () { openCashbackRoulette(data.cashback.item); }, 900);
        }
        if (data.balance !== undefined) updateBalanceStrip(parseFloat(data.balance), data.win);
    } catch (e) {
        console.error('showResultInline error:', e);
    } finally {
        setUpgradeLock(false);
        btn.disabled = false;
        btn.innerHTML = '<i class="fa-solid fa-rotate-right"></i> ЕЩЕ РАЗ';
        btn.onclick = function () { startNewUpgrade(); };
    }
}

function resetUpgradeUI() {
    var cont = $('ringContainer'), btn = $('upgradeBtn');
    if (cont) cont.classList.remove('is-win', 'is-lose', 'is-busy');
    if (btn && !GUEST) {
        btn.innerHTML = '<i class="fa-solid fa-arrow-trend-up"></i> АПГРЕЙД';
        btn.onclick = function () { doUpgrade(); };
    }
    document.querySelectorAll('.upg-bigwin-label').forEach(function (n) { n.remove(); });
}

function startNewUpgrade() {
    /* полный сброс прошлого раунда — ставка и цель не переносятся */
    upgradeResultVisible = false; isUpgrading = false;
    selBucket = []; selTo = null;
    invCards = null; tgtCards = null;
    document.querySelectorAll('#invGrid .upg-card.selected, #tgtGrid .upg-card.selected').forEach(function (c) { c.classList.remove('selected'); });
    renderBucket(); slotPlaceholder(); resetUpgradeUI();
    refreshTargetPagination(true); recalc();
}

/* ═══ ИНВЕНТАРЬ: добавление / удаление / продажа ═══ */
function removeInvCard(dropId) {
    if (!dropId) return;
    var grid = $('invGrid'); if (!grid) return;
    var card = grid.querySelector('.upg-card[data-drop-id="' + dropId + '"]');
    if (card) card.remove();
    invCards = null;
    if (!grid.querySelector('.upg-card')) {
        grid.innerHTML = '<div class="upg-empty">Пока нет предметов.<br>Открой кейс, и они появятся здесь.<div class="upg-empty-actions"><a href="/standoff.php" class="upg-empty-btn">Открыть кейсы</a></div></div>';
    }
}
function addInvCard(item) {
    var grid = $('invGrid'); if (!grid || !item) return;
    var empty = grid.querySelector('.upg-empty'); if (empty) empty.remove();
    var dropId = item.drop_id || ('tmp_' + Date.now());
    var rarity = normalizeUpgradeRarity(item.rarity || 'blue');
    var full = String(item.name || ''), parts = full.split(' | ');
    var title = parts[0] || full, sub = parts.length > 1 ? parts.slice(1).join(' | ') : '';
    var st = normalizeStatTrakFlag(item.stattrak !== undefined ? item.stattrak : item.is_stattrak);

    var card = document.createElement('div');
    card.className = 'upg-card rarity-' + rarity;
    card.dataset.dropId = dropId; card.dataset.itemId = item.item_id; card.dataset.price = item.price;
    card.dataset.name = full; card.dataset.img = item.img; card.dataset.rarity = rarity;
    card.dataset.stattrak = st ? '1' : '0';
    card.setAttribute('onclick', 'pickFrom(this)');
    card.innerHTML =
        '<img class="upg-card-bg-logo" src="/media/logo_st.png" alt="">' +
        '<div class="upg-card-check">\u2713</div>' +
        '<button type="button" class="upg-card-sell" title="Продать" aria-label="Продать" onclick="event.stopPropagation(); sellUpgradeItem(\'' + esc(dropId) + '\', this)">' +
            '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>' +
        '</button>' +
        '<div class="upg-card-name">' + stBadge(st) + esc(title) + '</div>' +
        (sub ? '<div class="upg-card-sub">' + esc(sub) + '</div>' : '') +
        '<img src="' + esc(item.img) + '" class="upg-card-img" alt="">' +
        '<div class="upg-card-price">' + parseFloat(item.price).toFixed(2) + ' ' + COIN + '</div>';
    grid.insertBefore(card, grid.firstChild);
    invCards = null;
}
function sellUpgradeItem(dropId, btnEl) {
    if (!dropId) return;
    if (selBucket.some(function (it) { return String(it.drop_id) === String(dropId); })) {
        showToast('error', 'Нельзя продать', 'Сначала уберите предмет из ведра для апгрейда, чтобы продать его'); return;
    }
    if (btnEl) btnEl.disabled = true;
    fetch('/api/sell_item.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ drop_id: dropId }) })
    .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
    .then(function (res) {
        if (!res.ok || !res.data.success) throw new Error(res.data.message || 'Не удалось продать предмет');
        removeInvCard(dropId);
        if (res.data.new_balance !== undefined) updateBalanceStrip(parseFloat(res.data.new_balance), true);
        showToast('success', 'Предмет продан', res.data.price !== undefined ? ('+' + parseFloat(res.data.price).toFixed(2) + ' G') : '');
    })
    .catch(function (e) { showToast('error', 'Ошибка при продаже', e.message || 'Попробуйте ещё раз'); if (btnEl) btnEl.disabled = false; });
}

/* ═══ АПГРЕЙД ═══ */
function doUpgrade() {
    if (GUEST) { openAuthPrompt(); return; }
    if (!selBucket.length || !selTo || isUpgrading) return;
    resetUpgradeUI(); SFX.click(); setUpgradeLock(true);
    var btn = $('upgradeBtn');
    btn.disabled = true; btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> КРУТИМ...';

    fetch('/upgrade_action.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            drop_ids: selBucket.slice(0, MAX_BUCKET).map(function (it) { return it.drop_id; }),
            target_item_id: selTo.item_id, target_price: selTo.price, mult: curMult
        })
    })
    .then(function (r) {
        return r.json().then(function (data) {
            if (!r.ok || data.error) throw new Error(data.error || ('Сервер вернул ошибку ' + r.status));
            return data;
        });
    })
    .then(function (data) { spinArrow(data); })
    .catch(function (e) {
        setUpgradeLock(false); btn.disabled = false;
        btn.innerHTML = '<i class="fa-solid fa-arrow-trend-up"></i> АПГРЕЙД';
        resetUpgradeUI();
        showToast('error', 'Ошибка апгрейда', (e && e.message) || 'Ошибка соединения');
    });
}

/* ═══ КЕШБЕК-РУЛЕТКА ═══ */
var pendingCashbackItem = null;
function buildCashbackCard(it, isWinner) {
    var card = document.createElement('div');
    card.className = 'upg-cashback-card rarity-' + normalizeUpgradeRarity(it.rarity) + (isWinner ? ' is-winner' : '');
    var nm = String(it.name || '').split(' | ');
    card.innerHTML = '<img src="' + esc(it.img) + '" alt="" loading="eager" decoding="async">' +
        '<div class="upg-cashback-card-name">' + esc(nm[0] || it.name) + '</div>' +
        '<div class="upg-cashback-card-price">' + parseFloat(it.price).toFixed(2) + ' ' + COIN + '</div>';
    return card;
}
function preloadImages(urls, maxWaitMs) {
    var unique = [];
    urls.forEach(function (u) { if (u && unique.indexOf(u) === -1) unique.push(u); });
    var loaders = unique.map(function (src) { return new Promise(function (res) { var im = new Image(); im.onload = im.onerror = function () { res(); }; im.src = src; }); });
    return Promise.race([Promise.all(loaders), new Promise(function (res) { setTimeout(res, maxWaitMs); })]);
}
function openCashbackRoulette(cb) {
    pendingCashbackItem = cb;
    var overlay = $('cashbackOverlay'), track = $('cashbackTrack'), result = $('cashbackResult');
    result.style.display = 'none';
    track.style.transition = 'none'; track.style.transform = 'translate3d(0,0,0)'; track.innerHTML = '';
    overlay.classList.add('is-open');

    var tp = parseFloat(cb.price) || 1;
    var pool = allItemsData.filter(function (it) { return it.price >= tp * 0.3 && it.price <= tp * 3; });
    if (pool.length < 6) pool = allItemsData.slice();
    if (!pool.length) pool = [cb];
    var shuffled = pool.slice().sort(function () { return Math.random() - 0.5; });
    var fillers = shuffled.slice(0, Math.min(6, pool.length));

    var TOTAL = 20, WIN = 16, items = [];
    for (var i = 0; i < TOTAL; i++) items.push(i === WIN ? cb : fillers[i % fillers.length]);

    preloadImages(items.map(function (it) { return it.img; }), 1200).then(function () {
        items.forEach(function (it, idx) { track.appendChild(buildCashbackCard(it, idx === WIN)); });
        void track.offsetWidth;

        var finished = false;
        function finish() {
            if (finished) return; finished = true;
            track.removeEventListener('transitionend', onEnd);
            result.style.display = 'flex';
            $('cashbackResultName').textContent = cb.name;
            $('cashbackResultPrice').innerHTML = parseFloat(cb.price).toFixed(2) + ' ' + COIN;
            SFX.win();
        }
        function onEnd(e) { if (e.propertyName === 'transform') finish(); }
        track.addEventListener('transitionend', onEnd);

        /* offsetLeft/offsetWidth не зависят от transform-анимации окна — позиция приза считается точно */
        requestAnimationFrame(function () { requestAnimationFrame(function () {
            var wrapW = track.parentElement.clientWidth, w = track.children[WIN];
            var center = w.offsetLeft + w.offsetWidth / 2;
            var jitter = w.offsetWidth * 0.25 * (Math.random() - 0.5);
            track.style.transition = 'transform 4.2s cubic-bezier(.1,.7,.15,1)';
            track.style.transform = 'translate3d(' + (wrapW / 2 - center + jitter) + 'px,0,0)';
        }); });
        setTimeout(finish, 4800);

        /* щелчки при проходе карточек */
        var t0 = performance.now(), lastIdx = -1;
        (function poll() {
            if (performance.now() - t0 > 4600 || finished) return;
            var first = track.children[0];
            if (first && first.offsetWidth) {
                var cs = getComputedStyle(track).transform, tx = 0;
                if (cs && cs !== 'none') { var mm = cs.match(/matrix.*\((.+)\)/); if (mm) tx = parseFloat(mm[1].split(',')[4]) || 0; }
                var step = first.offsetWidth + 10, idx = Math.floor((-tx + track.parentElement.clientWidth / 2) / step);
                if (idx !== lastIdx) { if (lastIdx !== -1) SFX.roll(Math.min(1, (performance.now() - t0) / 4000)); lastIdx = idx; }
            }
            requestAnimationFrame(poll);
        })();
    });
}
function closeCashbackRoulette() {
    $('cashbackOverlay').classList.remove('is-open');
    if (pendingCashbackItem) {
        addInvCard(pendingCashbackItem);   // предмет падает в инвентарь только сейчас
        showToast('success', 'Кешбек начислен', pendingCashbackItem.name + ' добавлен в инвентарь');
        pendingCashbackItem = null;
    }
}
$('cashbackCloseBtn').addEventListener('click', closeCashbackRoulette);

/* ═══ МАГАЗИН ═══ */
var SHOP_MIN_PRICE = 10;   // предметы дешевле 10 G в магазине не показываются
var shopAllItems = <?php
    $SHOP_MIN_PRICE = 10; // держим в паре с SHOP_MIN_PRICE в api/shop_buy.php
    $shopData = [];
    foreach ($all_items as $it) {
        if ((float)$it['price'] < $SHOP_MIN_PRICE) continue;
        $shopData[] = [
            'item_id'  => $it['id'],
            'name'     => $it['name'],
            'img'      => $it['image'],
            'price'    => (float)$it['price'],
            'rarity'   => $it['rarity'] ?? 'blue',
            'stattrak' => (($it['is_stattrak'] ?? 'no') === 'yes'),
        ];
    }
    echo json_encode($shopData, JSON_UNESCAPED_UNICODE);
?>;
shopAllItems.forEach(function (it) { it.rarity = normalizeUpgradeRarity(it.rarity); });
var shopFiltered = shopAllItems.slice(), shopPage = 1, shopCart = {};

function openShopView() {
    if (GUEST) { openAuthPrompt(); return; }
    SFX.click(); switchBottomTab('inv');
    $('upgInvInner').style.display = 'none'; $('upgShopInner').style.display = 'flex';
    shopPage = 1; renderShopGrid();
    var panel = document.querySelector('.upg-panel[data-tab="inv"]');
    if (panel && panel.scrollIntoView) panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}
function closeShopView() { SFX.click(); $('upgShopInner').style.display = 'none'; $('upgInvInner').style.display = 'flex'; }
function onShopFilterChange() {
    var q = ($('shopSearch').value || '').toLowerCase();
    var mn = parseFloat($('shopPriceMin').value) || 0, mx = parseFloat($('shopPriceMax').value) || Infinity;
    shopFiltered = shopAllItems.filter(function (it) { return it.name.toLowerCase().indexOf(q) !== -1 && it.price >= mn && it.price <= mx; });
    shopPage = 1; renderShopGrid();
}
function shopTotalPages() { return Math.max(1, Math.ceil(shopFiltered.length / SHOP_PER_PAGE)); }
function shopGoPage(dir) {
    var next = shopPage + dir;
    if (next < 1 || next > shopTotalPages()) return;
    SFX.click(); shopPage = next; renderShopGrid();
    var g = $('shopGrid'); if (g && g.scrollIntoView) g.scrollIntoView({ behavior: 'smooth', block: 'start' });
}
function renderShopGrid() {
    var grid = $('shopGrid'), total = shopTotalPages();
    if (shopPage > total) shopPage = total;
    $('shopPageNum').textContent = shopPage; $('shopPageTotal').textContent = total;
    $('shopPrevBtn').disabled = shopPage <= 1; $('shopNextBtn').disabled = shopPage >= total;
    grid.innerHTML = '';
    if (!shopFiltered.length) { grid.innerHTML = '<div class="upg-empty">Ничего не найдено по заданным фильтрам.</div>'; return; }

    shopFiltered.slice((shopPage - 1) * SHOP_PER_PAGE, shopPage * SHOP_PER_PAGE).forEach(function (it) {
        var nm = String(it.name || '').split(' | '), title = nm[0] || it.name, sub = nm.length > 1 ? nm.slice(1).join(' | ') : '';
        var entry = shopCart[it.item_id], qty = entry ? entry.qty : 0;
        var card = document.createElement('div');
        card.className = 'upg-card upg-shop-card rarity-' + it.rarity + (entry ? ' in-cart' : '');
        card.dataset.itemId = it.item_id;
        card.onclick = function () { addShopCartItem(it); };
        card.innerHTML =
            '<img class="upg-card-bg-logo" src="/media/logo_st.png" alt="">' +
            '<div class="upg-shop-card-add">+</div>' +
            '<div class="upg-card-name">' + stBadge(it.stattrak) + esc(title) + '</div>' +
            (sub ? '<div class="upg-card-sub">' + esc(sub) + '</div>' : '') +
            '<img src="' + esc(it.img) + '" class="upg-card-img" alt="">' +
            '<div class="upg-card-price">' + it.price.toFixed(2) + ' ' + COIN + '</div>' +
            '<div class="upg-shop-card-stepper" onclick="event.stopPropagation()">' +
                '<button type="button" class="upg-shop-qty-btn" onclick="changeShopQty(' + it.item_id + ',-1,event)">−</button>' +
                '<span class="upg-shop-qty-num">' + qty + '</span>' +
                '<button type="button" class="upg-shop-qty-btn" onclick="changeShopQty(' + it.item_id + ',1,event)">+</button>' +
            '</div>';
        grid.appendChild(card);
    });
}
function addShopCartItem(it) {
    SFX.click();
    if (!shopCart[it.item_id]) shopCart[it.item_id] = { item: it, qty: 1 }; else shopCart[it.item_id].qty++;
    renderShopGrid(); updateShopCartBar();
}
function changeShopQty(itemId, delta, ev) {
    if (ev) { ev.preventDefault(); ev.stopPropagation(); }
    var entry = shopCart[itemId];
    if (!entry) {
        var found = shopAllItems.find(function (x) { return String(x.item_id) === String(itemId); });
        if (!found || delta < 1) return;
        shopCart[itemId] = { item: found, qty: 1 };
    } else {
        entry.qty += delta;
        if (entry.qty <= 0) delete shopCart[itemId];
    }
    SFX.click(); renderShopGrid(); updateShopCartBar();
}
function shopCartSummary() {
    var count = 0, total = 0;
    Object.keys(shopCart).forEach(function (id) { var e = shopCart[id]; count += e.qty; total += e.qty * e.item.price; });
    return { count: count, total: total };
}
function updateShopCartBar() {
    var s = shopCartSummary();
    $('shopCartCount').textContent = s.count; $('shopCartTotal').textContent = s.total.toFixed(2);
    $('shopBuyBtn').disabled = s.count === 0;
}
function clearShopCart() { SFX.click(); shopCart = {}; renderShopGrid(); updateShopCartBar(); }

function buyOneShopItem(itemId) {
    return fetch('/api/shop_buy.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ item_id: itemId }) })
    .then(function (r) {
        return r.json().catch(function () { throw new Error('Сервер вернул некорректный ответ'); })
            .then(function (data) { return { ok: r.ok, data: data }; });
    })
    .then(function (res) {
        if (!res.ok || res.data.status !== 'success') throw new Error((res.data && res.data.error) || 'Не удалось совершить покупку');
        return res.data;
    });
}

var shopConfirmCloseTimer = null;
function buyShopCart() {
    var sum = shopCartSummary(); if (!sum.count) return;
    var list = $('shopConfirmList'); list.innerHTML = '';
    Object.keys(shopCart).forEach(function (id) {
        var e = shopCart[id], it = e.item, row = document.createElement('div');
        row.className = 'upg-buy-confirm-item';
        row.innerHTML =
            '<img class="upg-buy-confirm-img" src="' + esc(it.img) + '" alt="">' +
            '<div><div class="upg-buy-confirm-name">' + esc(it.name) + '</div><div class="upg-buy-confirm-unit">' + Number(it.price).toFixed(2) + ' G × ' + e.qty + '</div></div>' +
            '<div class="upg-buy-confirm-line"><span>' + (Number(it.price) * e.qty).toFixed(2) + COIN + '</span><small>' + e.qty + ' шт.</small></div>';
        list.appendChild(row);
    });
    $('shopConfirmCount').textContent = sum.count; $('shopConfirmTotal').textContent = sum.total.toFixed(2);
    var ov = $('shopConfirmOverlay');
    if (shopConfirmCloseTimer) { clearTimeout(shopConfirmCloseTimer); shopConfirmCloseTimer = null; }
    ov.classList.remove('closing'); ov.classList.add('open'); ov.setAttribute('aria-hidden', 'false');
    document.documentElement.style.overflow = 'hidden'; document.body.style.overflow = 'hidden';
    SFX.click();
}
function closeShopConfirm(after) {
    var ov = $('shopConfirmOverlay');
    if (!ov || (!ov.classList.contains('open') && !ov.classList.contains('closing'))) { if (typeof after === 'function') after(); return; }
    if (shopConfirmCloseTimer) clearTimeout(shopConfirmCloseTimer);
    ov.classList.remove('open'); ov.classList.add('closing'); ov.setAttribute('aria-hidden', 'true');
    shopConfirmCloseTimer = setTimeout(function () {
        ov.classList.remove('closing');
        document.documentElement.style.overflow = ''; document.body.style.overflow = '';
        shopConfirmCloseTimer = null;
        if (typeof after === 'function') after();
    }, 300);
}
function confirmShopPurchase() { closeShopConfirm(function () { executeShopPurchase(); }); }
document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeShopConfirm(); });

function executeShopPurchase() {
    var ids = [];
    Object.keys(shopCart).forEach(function (id) { var e = shopCart[id]; for (var i = 0; i < e.qty; i++) ids.push(e.item.item_id); });
    if (!ids.length) return;
    var btn = $('shopBuyBtn'); btn.disabled = true;
    var total = ids.length, bought = 0, boughtSum = 0, lastBalance = null, failed = null;
    function progress() { btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Покупаем ' + (bought + 1) + ' из ' + total + '...'; }
    progress();

    /* api/shop_buy.php принимает один item_id за раз — покупаем последовательно */
    var chain = Promise.resolve();
    ids.forEach(function (itemId) {
        chain = chain.then(function () {
            if (failed) return;
            return buyOneShopItem(itemId).then(function (data) {
                bought++;
                if (data.item) {
                    var src = shopAllItems.find(function (x) { return String(x.item_id) === String(itemId); });
                    data.item.rarity = normalizeUpgradeRarity(data.item.rarity || (src && src.rarity) || 'blue');
                    addInvCard(data.item);
                    boughtSum += parseFloat(data.item.price) || 0;
                }
                if (data.new_balance !== undefined) lastBalance = parseFloat(data.new_balance);
                progress();
            }).catch(function (e) { failed = e; });
        });
    });

    chain.then(function () {
        if (lastBalance !== null) updateBalanceStrip(lastBalance, bought > 0);
        if (bought > 0) {
            var left = bought;
            Object.keys(shopCart).forEach(function (id) {
                if (left <= 0) return;
                var e = shopCart[id];
                if (e.qty <= left) { left -= e.qty; delete shopCart[id]; } else { e.qty -= left; left = 0; }
            });
        }
        renderShopGrid(); updateShopCartBar();
        if (failed) {
            btn.innerHTML = '<i class="fa-solid fa-bag-shopping"></i> Купить';
            btn.disabled = Object.keys(shopCart).length === 0;
            if (bought > 0) showToast('success', 'Куплено частично: ' + bought + ' из ' + total, 'На сумму ' + boughtSum.toFixed(2) + ' G');
            showToast('error', 'Не удалось завершить покупку', failed.message || 'Попробуйте ещё раз');
            return;
        }
        SFX.win();
        btn.innerHTML = '<i class="fa-solid fa-check"></i> Куплено!';
        setTimeout(function () { btn.innerHTML = '<i class="fa-solid fa-bag-shopping"></i> Купить'; }, 1600);
        showToast('success', 'Покупка совершена', 'Куплено предметов: ' + bought + ' на сумму ' + boughtSum.toFixed(2) + ' G');
    }).catch(function (e) {
        showToast('error', 'Ошибка при покупке', e.message || 'Попробуйте ещё раз');
        btn.innerHTML = '<i class="fa-solid fa-bag-shopping"></i> Купить'; btn.disabled = false;
    });
}

/* ═══ ВКЛАДКИ / ФИЛЬТРЫ / ПАГИНАЦИЯ ═══ */
function switchBottomTab(tab) {
    document.querySelectorAll('.upg-tab').forEach(function (t) { t.classList.toggle('active', t.dataset.tab === tab); });
    var b = $('upgBottom'); if (b) b.dataset.active = tab;
}
function slotFromClick() {
    if (GUEST) { openAuthPrompt(); return; }
    switchBottomTab('inv');
    var g = $('invGrid'); if (g && g.scrollIntoView) g.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

var inventoryPage = 1;

/* Компактная пагинация: первая, последняя, текущая и соседние страницы. */
function renderCompactPagination(container, current, total, onPage, withArrows) {
    if (!container) return;
    container.textContent = '';

    function addButton(label, page, active, disabled, aria) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'upg-shop-page-btn';
        b.textContent = label;
        b.disabled = !!disabled;
        if (active) b.setAttribute('aria-current', 'page');
        if (aria) b.setAttribute('aria-label', aria);
        b.addEventListener('click', function () {
            if (!b.disabled && page !== current) onPage(page);
        });
        container.appendChild(b);
    }
    function addDots() {
        var dots = document.createElement('span');
        dots.className = 'upg-page-ellipsis';
        dots.textContent = '…';
        dots.setAttribute('aria-hidden', 'true');
        container.appendChild(dots);
    }

    if (withArrows) addButton('‹', current - 1, false, current <= 1, 'Предыдущая страница');

    var pages = [];
    function include(p) {
        if (p >= 1 && p <= total && pages.indexOf(p) === -1) pages.push(p);
    }
    include(1);
    include(current - 1);
    include(current);
    include(current + 1);
    include(total);
    /* в начале и в конце списка держим ту же ширину строки */
    if (current <= 2) { include(2); include(3); include(4); }
    if (current >= total - 1) { include(total - 1); include(total - 2); include(total - 3); }
    if (current === 3) include(2);
    if (current === total - 2) include(total - 1);
    pages.sort(function (a, b) { return a - b; });

    var previous = 0;
    pages.forEach(function (p) {
        if (previous && p - previous > 1) addDots();
        addButton(String(p), p, p === current, false, 'Страница ' + p);
        previous = p;
    });

    if (withArrows) addButton('›', current + 1, false, current >= total, 'Следующая страница');
}

function filterInv() { refreshInventoryPagination(true); }
function refreshInventoryPagination(reset) {
    var grid = $('invGrid'), nav = $('inventoryPagination');
    if (!grid || !nav) return;
    var q = $('invSearch').value.toLowerCase().trim();
    var mn = $('invPriceMin').value === '' ? 0 : Number($('invPriceMin').value);
    var mx = $('invPriceMax').value === '' ? Infinity : Number($('invPriceMax').value);
    var cards = Array.prototype.slice.call(grid.querySelectorAll('.upg-card'));
    var filtered = cards.filter(function (c) {
        var p = Number(c.dataset.price);
        return String(c.dataset.name || '').toLowerCase().indexOf(q) !== -1 && p >= mn && p <= mx;
    });
    var pages = Math.max(1, Math.ceil(filtered.length / INV_PER_PAGE));
    if ($('invCount')) $('invCount').textContent = cards.length;
    inventoryPage = reset ? 1 : clamp(inventoryPage, 1, pages);
    var visible = new Set(filtered.slice((inventoryPage - 1) * INV_PER_PAGE, inventoryPage * INV_PER_PAGE));
    cards.forEach(function (c) { c.hidden = !visible.has(c); });
    renderCompactPagination(nav, inventoryPage, pages, function (page) {
        inventoryPage = page;
        refreshInventoryPagination(false);
    }, true);
    nav.style.display = pages > 1 ? '' : 'none';
}

var targetPage = 1, targetFilteredCards = [];
function targetIsEligible(card) {
    if (!selBucket.length) return true;
    return (parseFloat(card.dataset.price) || 0) >= (calcTargetPrice() - 0.000001);
}
function refreshTargetPagination(reset) {
    var q = ($('tgtSearch').value || '').toLowerCase().trim();
    var mn = $('tgtPriceMin').value === '' ? 0 : parseFloat($('tgtPriceMin').value);
    var mx = $('tgtPriceMax').value === '' ? Infinity : parseFloat($('tgtPriceMax').value);
    if (!isFinite(mn)) mn = 0;
    var all = Array.prototype.slice.call(document.querySelectorAll('#tgtGrid .upg-card'));
    targetFilteredCards = all.filter(function (c) {
        var p = parseFloat(c.dataset.price) || 0;
        return targetIsEligible(c) && String(c.dataset.name || '').toLowerCase().indexOf(q) !== -1 && p >= mn && p <= mx;
    });
    if (reset) targetPage = 1;
    var pages = Math.max(1, Math.ceil(targetFilteredCards.length / TARGET_PER_PAGE));
    if (targetPage > pages) targetPage = pages;
    var visible = new Set(targetFilteredCards.slice((targetPage - 1) * TARGET_PER_PAGE, targetPage * TARGET_PER_PAGE));
    all.forEach(function (c) { c.hidden = !visible.has(c); });
    var tg = $('tgtGrid'), none = $('tgtNone');
    if (!GUEST) {
        if (!none) { none = document.createElement('div'); none.id = 'tgtNone'; none.className = 'upg-empty'; none.textContent = 'Нет предметов под эту ставку или фильтр'; tg.appendChild(none); }
        none.style.display = targetFilteredCards.length ? 'none' : '';
    }
    $('targetPageNum').textContent = targetPage; $('targetPageTotal').textContent = pages; $('targetCount').textContent = targetFilteredCards.length;
    $('targetPrevBtn').disabled = targetPage <= 1; $('targetNextBtn').disabled = targetPage >= pages;
    var box = $('targetPageButtons');
    renderCompactPagination(box, targetPage, pages, function (page) {
        targetPage = page;
        refreshTargetPagination(false);
        var grid = $('tgtGrid');
        if (grid) window.scrollTo(0, Math.max(0, grid.getBoundingClientRect().top + window.pageYOffset - 110));
    }, false);
}
function targetGoPage(dir) {
    var pages = Math.max(1, Math.ceil(targetFilteredCards.length / TARGET_PER_PAGE)), next = targetPage + dir;
    if (next < 1 || next > pages) return;
    targetPage = next; refreshTargetPagination(false);
    var g = $('tgtGrid');
    if (g) window.scrollTo(0, Math.max(0, g.getBoundingClientRect().top + window.pageYOffset - 110));
}
function filterTarget() { refreshTargetPagination(true); }

/* ═══ ГОСТИ: вход ═══ */
function isVisible(el) { return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length); }
function findLoginTrigger() {
    var sel = '[data-auth-open],[data-login-open],[data-rb-login-open],[data-modal="login"],[data-target="#loginModal"],[data-bs-target="#loginModal"],[data-toggle-login],.js-login,.js-auth,.btn-login,#login-btn,#loginBtn,#login_button,#auth-btn';
    var list = document.querySelectorAll(sel), i;
    for (i = 0; i < list.length; i++) if (!list[i].closest('.upg-page') && isVisible(list[i])) return list[i];
    for (i = 0; i < list.length; i++) if (!list[i].closest('.upg-page')) return list[i];
    var re = /^\s*(войти|вход|авторизация|log\s?in|sign\s?in)\s*$/i, all = document.querySelectorAll('a,button,div[role="button"],span[role="button"]'), hidden = null;
    for (i = 0; i < all.length; i++) {
        var el = all[i];
        if (el.closest('.upg-page') || el.closest('.upg-toast-stack')) continue;
        if (!re.test((el.textContent || '').replace(/\s+/g, ' '))) continue;
        if (isVisible(el)) return el;
        if (!hidden) hidden = el;
    }
    return hidden;
}
function openAuthPrompt() {
    var fns = ['openLoginModal', 'openLogin', 'showLoginModal', 'showLogin', 'openAuthModal', 'openAuth', 'showAuthModal', 'loginModalOpen'];
    var el = findLoginTrigger();
    if (el) { el.click(); return; }
    for (var i = 0; i < fns.length; i++) if (typeof window[fns[i]] === 'function') { try { window[fns[i]](); return; } catch (e) {} }
    window.location.href = LOGIN_URL;
}
window.closeAuthPrompt = function () {};
window.goLoginFromUpgrade = openAuthPrompt;

/* ═══ ИНИЦИАЛИЗАЦИЯ ═══ */
window.history.scrollRestoration = 'manual';
applyQuickPicksToMultsList(curMult);
syncFastModeCheckbox();
drawRingAt(0);
refreshTargetPagination(true);
refreshInventoryPagination(true);

(function () {
    var grid = $('invGrid');
    if (grid && window.MutationObserver) new MutationObserver(function () { invCards = null; refreshInventoryPagination(false); }).observe(grid, { childList: true });
    var cb = $('fastMode');
    if (cb) cb.addEventListener('change', function () { userSettings.fastScroll = cb.checked; persistSettings(); SFX.click(); });
    if (GUEST) {
        var btn = $('upgradeBtn');
        btn.disabled = false;
        btn.innerHTML = '<i class="fa-solid fa-right-to-bracket"></i> ВОЙТИ И ИГРАТЬ';
        btn.onclick = openAuthPrompt;
    }
})();
</script>

<?php require('include/footer.php'); ?>
