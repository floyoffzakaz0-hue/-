<?php
require_once __DIR__ . '/system/config.php';
require_once __DIR__ . '/include/freecase.php';
aw_fc_capture($pdo, 'standoff');
require_once __DIR__ . '/include/header.php';
require_once __DIR__ . '/stattrak_helper.php';

$awFcPlatform = 'standoff';
$awFcApi = '/api/freecase.php';
$awFcUserId = (int)($_SESSION['user_id'] ?? 0);
$awFcCfg = $pdo->query("SELECT * FROM aw_standoff_freecase_settings WHERE id=1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
if (!$awFcCfg) $awFcCfg = ['enabled'=>0,'title'=>'Бесплатный кейс','image'=>'/media/logo.png','required_referrals'=>3];
$awFcState = $awFcUserId ? aw_fc_get_state($pdo, 'standoff', $awFcUserId, true) : null;
if (empty($_SESSION['aw_fc_csrf'])) $_SESSION['aw_fc_csrf'] = bin2hex(random_bytes(24));
$awFcPending = $awFcState && $awFcState['status'] === 'pending';
$awFcCompleted = $awFcState && $awFcState['status'] === 'completed';
$awFcPrize = ($awFcState && !empty($awFcState['prize'])) ? $awFcState['prize'] : null;
$awFcCanOpen = $awFcUserId > 0 && (!$awFcState || $awFcState['status'] === 'not_spun');
$awFcCaseImage = !empty($awFcCfg['image']) ? $awFcCfg['image'] : '/media/logo.png';
$id = 0;
$case = ['id'=>0,'name'=>!empty($awFcCfg['title']) ? $awFcCfg['title'] : 'Бесплатный кейс','image'=>$awFcCaseImage,'price'=>0,'side_image_left'=>null,'side_image_right'=>null];
$isPromo = false; $promoOld = 0; $promoPrice = 0; $effectivePrice = 0;
$userId = $awFcUserId; $hasFreeSpin = $awFcCanOpen; $freeSpinId = 0;
$sideImgLeft = '/media/decor/default_left.png'; $sideImgRight = '/media/decor/default_right.png';
$userBalance = (float)($balance ?? 0); $needMoney = 0; $notEnoughMoney = false;

// Показывать ли переключатель X1–X5 (его нет в состояниях pending/completed и при бесплатном открытии)
$awShowCount = !empty($is_logged) && !$hasFreeSpin && !$awFcPending && !$awFcCompleted;

// Берём тот же пул и веса, которые сохраняет админка Standoff.
// Шанс рассчитывается только по активным призам: weight / сумма weight * 100.
$itemsStmt = $pdo->query("
    SELECT i.*, p.weight AS freecase_weight
    FROM items i
    INNER JOIN aw_standoff_freecase_prizes p ON p.item_id = i.id
    WHERE p.is_active = 1
    ORDER BY p.id ASC
");
$items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

/* Сортировка содержимого кейса: сначала по редкости
   (золото → красное → розовое → фиолетовое → синее → голубое),
   внутри одной редкости — по цене от большей к меньшей. */
if (!function_exists('aw_sort_items_by_rarity')) {
    function aw_sort_items_by_rarity(array $items, $defaultRarity = 'common') {
        $rank = array(
            'gold'=>0,'legendary'=>0,
            'red'=>1,
            'pink'=>2,'arcane'=>2,
            'purple'=>3,'epic'=>3,
            'blue'=>4,'rare'=>4,
            'cyan'=>5,'goluboy'=>5,'lightblue'=>5,'light_blue'=>5,
            'uncommon'=>6,
            'common'=>7
        );
        $norm = function ($it) use ($defaultRarity) {
            $r = strtolower(preg_replace('/[^a-z0-9_-]/i', '', (string)($it['rarity'] ?? '')));
            return $r !== '' ? $r : $defaultRarity;
        };
        usort($items, function ($a, $b) use ($rank, $norm) {
            $ka = $rank[$norm($a)] ?? 99;
            $kb = $rank[$norm($b)] ?? 99;
            if ($ka !== $kb) return $ka <=> $kb;
            $pc = (float)($b['price'] ?? 0) <=> (float)($a['price'] ?? 0);
            if ($pc !== 0) return $pc;
            return (int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0);
        });
        return $items;
    }
}
$items = aw_sort_items_by_rarity($items, 'blue');

$totalFreecaseWeight = 0.0;
foreach ($items as $freecaseItem) {
    $totalFreecaseWeight += max(0, (float)($freecaseItem['freecase_weight'] ?? 0));
}
foreach ($items as &$freecaseItem) {
    $itemWeight = max(0, (float)($freecaseItem['freecase_weight'] ?? 0));
    $freecaseItem['chance'] = $totalFreecaseWeight > 0
        ? ($itemWeight / $totalFreecaseWeight) * 100
        : 0;
}
unset($freecaseItem);
?>

<style>
body, html { background: #121214; }

.case-hero {
  position: relative;
  width: 100%;
  z-index: 0; /* создаёт свой стэкинг-контекст, чтобы .case-bg-photo (z-index:-1)
                 оставался позади содержимого именно этого блока,
                 а не проваливался под всю страницу */
}

/* ══════════════════════════════════════════════════════
   ФОНОВАЯ ФОТКА КЕЙСА — размытая, притемнённая, растворяется
   в чёрный фон страницы (как референс "тень кейса на фоне").
═══════════════════════════════════════════════════════ */
.case-bg-photo {
  position: absolute;
  top: 0; left: 0; right: 0;
  height: 380px;      /* только зона заголовка/баннера — ниже начинается
                          непрозрачная рулетка .case-wrapper, там фон
                          всё равно не был бы виден */
  z-index: -1;
  overflow: hidden;
  pointer-events: none;
  user-select: none;
}
/* цветное свечение-подложка — видно ВСЕГДА, даже если картинка кейса
   по какой-то причине не загрузится (пустой src, 404, CORS и т.п.) */
.case-bg-photo-glow {
  position: absolute;
  top: 42%; left: 50%;
  width: 520px; height: 520px;
  transform: translate(-50%, -50%);
  border-radius: 50%;
  background: radial-gradient(circle, rgba(255,177,92,.22) 0%, rgba(255,140,60,.10) 45%, transparent 72%);
  filter: blur(10px);
}
.case-bg-photo img {
  position: absolute;
  top: 50%; left: 50%;
  transform: translate(-50%, -50%) scale(1.3);
  width: 100%;
  max-width: 560px;
  height: auto;
  filter: blur(20px) brightness(.7) saturate(1.25);
  opacity: .85;
}
.case-bg-photo img.img-failed { display: none; }
.case-bg-photo::after {
  content: '';
  position: absolute; inset: 0;
  background:
    radial-gradient(ellipse 62% 62% at 50% 40%, transparent 0%, rgba(18,18,20,.45) 55%, #121214 92%),
    linear-gradient(180deg, transparent 0%, rgba(18,18,20,.4) 60%, #121214 100%);
}

@media (max-width: 720px) {
  .case-bg-photo { height: 260px; }
  .case-bg-photo img { max-width: 320px; opacity: .7; }
  .case-bg-photo-glow { width: 360px; height: 360px; }
}

.case-side-decor {
  position: absolute;
  top: 0;
  bottom: 8px;
  width: clamp(90px, 15vw, 260px);
  display: flex;
  align-items: flex-end;
  z-index: 0;
  pointer-events: none;
  user-select: none;
}
.case-side-decor.left  { left: -50px;  justify-content: flex-start; }
.case-side-decor.right { right: -50px; justify-content: flex-end; }

.case-side-decor-img {
  max-width: 100%;
  max-height: 100%;
  object-fit: contain;
  object-position: bottom;
  opacity: .90;
  filter: drop-shadow(0 10px 20px rgba(0,0,0,.5));
}

@media (max-width: 1180px) {
  .case-side-decor { display: none; }
}

.case-view-wrapper {
  width: 100%; max-width: 1400px;
  margin: 0 auto; padding: 24px 30px 24px;
  position: relative;
  z-index: 1;
}

/* ===== HEADER ===== */
.case-header { display:flex; align-items:center; justify-content:space-between; margin-bottom:24px; }
.case-header-left { display:flex; align-items:center; gap:20px; }
.back-btn {
  width:48px; height:48px; border-radius:14px;
  background:#16161c; border:1px solid rgba(255,255,255,.06);
  display:flex; align-items:center; justify-content:center;
  color:#fff; cursor:pointer; flex-shrink:0; transition:.2s; text-decoration:none;
}
.back-btn:hover { background:#1c1c24; }
.back-btn svg { width:20px; height:20px; }
.case-title { margin:0; font-size:25px; font-weight:500; color:#e9e9ee; letter-spacing:.1px; }
.case-title-promo-badge {
  display:inline-flex; align-items:center; gap:6px;
  background:#bdb76b; color:#1a1a08; font-weight:800; font-size:11px;
  padding:5px 12px; border-radius:20px; text-transform:uppercase; letter-spacing:.4px;
  vertical-align:middle; margin-left:12px;
}
.fav-btn {
  width:48px; height:48px; border-radius:14px;
  background:#16161c; border:1px solid rgba(255,255,255,.06);
  display:flex; align-items:center; justify-content:center;
  color:#8b8b96; cursor:pointer; flex-shrink:0; transition:.2s;
}
.fav-btn:hover { color:#fff; background:#1c1c24; }
.fav-btn svg { width:20px; height:20px; }

/* ===== БАННЕР "БЕСПЛАТНОЕ ОТКРЫТИЕ ПО ПРОМОКОДУ" ===== */
.free-spin-banner {
  display:flex; align-items:center; gap:10px;
  background:rgba(57,230,156,.10); border:1px solid rgba(57,230,156,.35);
  border-radius:14px; padding:14px 18px; margin-bottom:16px;
  color:#39e69c; font-weight:700; font-size:14px;
}
.free-spin-banner svg { width:20px; height:20px; flex-shrink:0; }

/* ===== БАННЕР "АКЦИЯ НА ЭТОТ КЕЙС" ===== */
.promo-case-banner {
  display:flex; align-items:center; gap:10px;
  background:rgba(189,183,107,.10); border:1px solid rgba(189,183,107,.35);
  border-radius:14px; padding:14px 18px; margin-bottom:16px;
  color:#e4e0b0; font-weight:700; font-size:14px;
}
.promo-case-banner svg { width:20px; height:20px; flex-shrink:0; color:#bdb76b; }
.promo-case-banner .promo-old { color:#8a8a6a; text-decoration:line-through; font-weight:600; margin:0 6px; }
.promo-case-banner .promo-new { color:#f0e9a8; font-weight:800; display:inline-flex; align-items:center; gap:4px; }

/* ===== ОДИНОЧНАЯ РУЛЕТКА ===== */
.case-wrapper {
  position:relative; width:100%; height:260px;
  overflow:hidden; border-radius:0;
  background:linear-gradient(180deg, #241d16 0%, #171310 100%);
  border:1px solid rgba(255,180,90,.25);
  box-shadow:0 0 40px rgba(255,180,90,.08), inset 0 0 30px rgba(255,180,90,.05);
}
.case-preview {
  position:relative; z-index:12;
  width:100%; height:100%;
  display:flex; align-items:center; justify-content:center; transition:.4s;
}
.case-hero-glow {
  position:absolute; top:50%; left:50%; transform:translate(-50%,-50%);
  width:260px; height:260px; border-radius:50%;
  background:radial-gradient(circle, rgba(255,177,92,.32), transparent 70%);
  filter:blur(18px); z-index:1; pointer-events:none;
}
.case-preview img { position:relative; z-index:2; max-width:220px; max-height:220px; filter:drop-shadow(0 20px 30px rgba(0,0,0,.5)); }
.case-preview.hidden { opacity:0; transform:scale(.8); pointer-events:none; }

.roulette-wrapper { position:absolute; inset:0; opacity:1; visibility:visible; transition:.4s; z-index:5; }
.roulette-wrapper.active { opacity:1; visibility:visible; }

.case-wrapper-fade-left, .case-wrapper-fade-right {
  position:absolute; top:0; bottom:0; width:130px; z-index:8; pointer-events:none;
}
.case-wrapper-fade-left  { left:0;  background:linear-gradient(to right, #171310 0%, rgba(23,19,16,.85) 45%, transparent 100%); }
.case-wrapper-fade-right { right:0; background:linear-gradient(to left,  #171310 0%, rgba(23,19,16,.85) 45%, transparent 100%); }
.roulette-pointer-top {
  position:absolute; top:0; left:50%; transform:translateX(-50%);
  width:0; height:0;
  border-left:13px solid transparent; border-right:13px solid transparent; border-top:22px solid #ffb15c;
  z-index:20; filter:drop-shadow(0 0 8px rgba(255,177,92,.9));
}
.roulette-pointer-bottom {
  position:absolute; bottom:0; left:50%; transform:translateX(-50%);
  width:0; height:0;
  border-left:13px solid transparent; border-right:13px solid transparent; border-bottom:22px solid #ffb15c;
  z-index:20; filter:drop-shadow(0 0 8px rgba(255,177,92,.9));
}
.roulette-pointer-line {
  display:none;
  position:absolute; top:22px; bottom:22px; left:50%;
  width:2px; transform:translateX(-50%);
  background:rgba(255,177,92,.25); z-index:19;
}
.tape {
  display:flex; align-items:center; height:100%;
  transition:transform 8s cubic-bezier(.08,.85,.15,1), filter .5s ease, opacity .5s ease;
  background:none !important; box-shadow:none !important;
  filter:brightness(.32) saturate(.55) blur(1px);
  opacity:.85;
}
.tape.tape-bright { filter:brightness(1) saturate(1) blur(0); opacity:1; }
.tape-item {
  width:220px; min-width:220px; height:220px; margin:0 8px; border-radius:0;
  padding:14px;
  display:flex; flex-direction:column; align-items:center; justify-content:center;
  flex-shrink:0; position:relative; overflow:hidden;
  border:1px solid rgba(255,255,255,.05); background:#1a1420; box-shadow:none !important;
}
.tape-item.rarity-goluboy { background:linear-gradient(180deg, rgba(75,105,255,.10) 0%, #1a1420 60%); }
.tape-item.rarity-blue    { background:linear-gradient(180deg, rgba(75,105,255,.10) 0%, #1a1420 60%); }
.tape-item.rarity-purple  { background:linear-gradient(180deg, rgba(168,85,247,.10) 0%, #1a1420 60%); }
.tape-item.rarity-pink    { background:linear-gradient(180deg, rgba(255,20,147,.10) 0%, #1a1420 60%); }
.tape-item.rarity-red     { background:linear-gradient(180deg, rgba(235,75,75,.10) 0%, #1a1420 60%); }
.tape-item.rarity-gold    { background:linear-gradient(180deg, rgba(255,215,0,.10) 0%, #1a1420 60%); }

.tape-item::before {
  content:''; position:absolute; left:0; bottom:14px; width:3px; height:46px;
  border-radius:0 2px 2px 0; z-index:5;
}
.tape-item.rarity-gold::before    { background:#ffd700; box-shadow:0 0 8px #ffd700; }
.tape-item.rarity-red::before     { background:#eb4b4b; box-shadow:0 0 8px #eb4b4b; }
.tape-item.rarity-pink::before    { background:#FF1493; box-shadow:0 0 8px #FF1493; }
.tape-item.rarity-purple::before  { background:#a855f7; box-shadow:0 0 8px #a855f7; }
.tape-item.rarity-blue::before    { background:#4b69ff; box-shadow:0 0 8px #4b69ff; }
.tape-item.rarity-goluboy::before { background:#75BDEC; box-shadow:0 0 8px #75BDEC; }

.tape-item::after { display:none !important; }

.tape-item .item-bg-logo {
  position: absolute; top: 50%; left: 50%; transform: translate(-50%, -55%);
  width: 190px; height: 190px; object-fit: contain; opacity: 0.06;
  z-index: 1; pointer-events: none; user-select: none;
}
.tape-item img.item-skin {
  position:relative; z-index:2;
  width:112%; max-width:220px; height:158px; object-fit:contain;
  margin:0 auto 10px; display:block;
  filter:drop-shadow(0 8px 16px rgba(0,0,0,.5));
}

.tape-item .item-card-name {
  text-align:center;
  margin-top:0;
}

.tape-item-logo {
  position: absolute;
  top: 10px;
  right: 10px;
  width: 24px;
  height: 24px;
  z-index: 10;
  pointer-events: none;
}

.case-wrapper::before, .case-wrapper::after { display:none !important; }

/* ===== МУЛЬТИ РУЛЕТКИ (горизонтальные, как одиночная) ===== */
/* максимум 3 рулетки в ряду, остальные переносятся на следующий ряд и центрируются */
#multiRouletteContainer { display:none; flex-wrap:wrap; justify-content:center; gap:10px; margin-top:0; width:100%; align-items:flex-start; }
#multiRouletteContainer.visible { display:flex; }

.mini-roulette-col { min-width:0; display:flex; flex-direction:column; gap:8px; }

/* 2-3 рулетки — растягиваем на всю ширину ряда, как раньше */
#multiRouletteContainer.mc-count-2 .mini-roulette-col,
#multiRouletteContainer.mc-count-3 .mini-roulette-col { flex:1; }

/* 4-5 рулеток — фиксируем ширину так, чтобы в ряд помещалось не больше 3,
   а лишние уходили на следующий ряд по центру (justify-content:center выше) */
#multiRouletteContainer.mc-count-4 .mini-roulette-col,
#multiRouletteContainer.mc-count-5 .mini-roulette-col {
  flex: 0 1 calc(33.333% - 7px);
  max-width: calc(33.333% - 7px);
}

.mini-roulette {
  position:relative; width:100%; height:220px; overflow:hidden; border-radius:0;
  background:linear-gradient(180deg, #241d16 0%, #171310 100%);
  border:1px solid rgba(255,180,90,.25);
}
.mini-roulette .mini-tape {
  display:flex; align-items:center; height:100%;
  transition:transform 8s cubic-bezier(.08,.85,.15,1);
  background:none !important; box-shadow:none !important;
}
.mini-roulette-fade-left, .mini-roulette-fade-right {
  position:absolute; top:0; bottom:0; width:56px; z-index:8; pointer-events:none;
}
.mini-roulette-fade-left  { left:0;  background:linear-gradient(to right, #171310 0%, rgba(23,19,16,.85) 45%, transparent 100%); }
.mini-roulette-fade-right { right:0; background:linear-gradient(to left,  #171310 0%, rgba(23,19,16,.85) 45%, transparent 100%); }
.mini-roulette-pointer-top, .mini-roulette-pointer-bottom {
  position:absolute; left:50%; transform:translateX(-50%); width:0; height:0; z-index:20;
  filter:drop-shadow(0 0 6px rgba(255,177,92,.9));
}
.mini-roulette-pointer-top    { top:0;    border-left:9px solid transparent; border-right:9px solid transparent; border-top:15px solid #ffb15c; }
.mini-roulette-pointer-bottom { bottom:0; border-left:9px solid transparent; border-right:9px solid transparent; border-bottom:15px solid #ffb15c; }

/* карточки в мини-рулетке — те же .tape-item, что и в одиночной, только компактнее */
.mini-roulette .tape-item {
  width:150px; min-width:150px; height:190px; margin:0 5px; padding:10px;
}
.mini-roulette .tape-item img.item-skin  { width:112%; max-width:138px; height:110px; margin-bottom:2px; }
.mini-roulette .tape-item .item-bg-logo  { width:130px; height:130px; }
.mini-roulette .tape-item .item-card-name{ font-size:11px; }

/* компактная плашка "Продать" под конкретной лентой — квадратная, нейтральный серый текст */
.mini-lane-sell {
  display:flex; align-items:center; justify-content:center; gap:6px; width:100%;
  border-radius:0; padding:10px 8px; font-size:11px; font-weight:800;
  text-transform:uppercase; letter-spacing:.2px; cursor:pointer;
  background:rgba(255,255,255,.03); border:1px solid rgba(255,255,255,.14);
  color:#d6d6dc; transition:.2s; font-family:inherit;
}
.mini-lane-sell:hover:not(:disabled) { background:rgba(255,255,255,.08); border-color:rgba(255,255,255,.28); color:#fff; }
.mini-lane-sell:disabled { opacity:.5; cursor:default; }
.mini-lane-sell svg { width:12px; height:12px; flex-shrink:0; }

/* ===== CONTROLS ===== */
.controls-row {
  display:flex; align-items:center; justify-content:center;
  gap:16px; margin-top:8px; flex-wrap:wrap;
}
.count-select {
  margin-left:-120px;
  display:flex; background:#16161c; border-radius:14px; padding:4px;
  border:1px solid rgba(255,255,255,.06); flex-shrink:0;
}
.count-select button {
  border:none; background:transparent; color:#8b8b96;
  font-weight:700; font-size:14px; padding:14px 16px;
  border-radius:10px; cursor:pointer; transition:.2s; font-family:inherit;
}
.count-select button.active { background:#1c1c24; color:#fff; }
.spin-btn {
  flex:0 1 auto; display:flex; align-items:center; justify-content:center; gap:8px;
  background:linear-gradient(180deg, #ffb15c, #f0a35a);
  border:none; border-radius:14px; padding:16px 36px;
  font-weight:700; font-size:14px; letter-spacing:.3px;
  color:#1a1106; cursor:pointer; text-transform:uppercase;
  transition:.2s; box-shadow:0 8px 20px rgba(240,163,90,.25); white-space:nowrap;
}
.spin-btn:hover { filter:brightness(1.05); transform:translateY(-1px); }
.spin-btn:disabled { opacity:.6; cursor:not-allowed; transform:none; }
.spin-btn svg { width:18px; height:18px; flex-shrink:0; }

.free-spin-btn {
  background:linear-gradient(180deg, #39e69c, #2ecb89) !important;
  color:#06210f !important;
  box-shadow:0 8px 20px rgba(57,230,156,.25) !important;
}

.fast-btn {
  display:flex; align-items:center; gap:10px;
  background:#16161c; border:1px solid rgba(255,255,255,.06);
  border-radius:14px; padding:16px 22px; color:#fff;
  font-weight:700; font-size:14px; letter-spacing:.3px;
  cursor:pointer; text-transform:uppercase; transition:.2s;
  white-space:nowrap; flex-shrink:0;
}
.fast-btn:hover { background:#1c1c24; }
.fast-btn svg { width:18px; height:18px; color:#8b8b96; transition:.2s; }
.fast-btn.fast-active {
  background:rgba(255,177,92,.15); border-color:rgba(255,177,92,.5); color:#ffb15c;
}
.fast-btn.fast-active svg { color:#ffb15c; }

/* ===== БАЛАНС НЕ ХВАТАЕТ (статичный) ===== */
.balance-warning-row { position:absolute; bottom:5px; left:47%; transform:translateX(-40%); z-index:30; width:auto; }
.balance-warning {
  padding:12px 32px; background:rgba(120,45,55,.50);
  border:1px solid rgba(200,80,90,.30); border-radius:16px;
  text-align:center; white-space:nowrap; backdrop-filter:blur(6px);
}
.balance-warning-title { color:#ff8d8d; font-size:17px; font-weight:800; margin-bottom:4px; letter-spacing:.3px; text-transform:uppercase; display:flex; align-items:center; justify-content:center; gap:4px; }
.balance-warning-title svg { width:18px; height:18px; flex-shrink:0; }
.balance-warning-text { color:#fff; font-size:14px; opacity:.8; }

/* ===== БАЛАНС НЕ ХВАТАЕТ (динамический) ===== */
#insufficientFunds {
  display:none; width:100%; margin-top:12px;
  flex-direction:column; align-items:center; gap:10px;
}
#insufficientFunds.visible { display:flex; }
.insufficient-banner {
  width:100%; max-width:700px; padding:14px 28px; border-radius:16px;
  background:rgba(120,45,55,.55); border:1px solid rgba(200,80,90,.35);
  backdrop-filter:blur(6px); text-align:center;
}
.insufficient-banner-title {
  color:#ff8d8d; font-size:16px; font-weight:800;
  letter-spacing:.3px; text-transform:uppercase; margin-bottom:3px;
  display:flex; align-items:center; justify-content:center; gap:4px;
}
.insufficient-banner-title svg { width:16px; height:16px; flex-shrink:0; }
.insufficient-banner-text { color:#fff; font-size:13px; opacity:.8; }
.insufficient-deposit-btn {
  display:inline-flex; align-items:center; justify-content:center; gap:10px;
  width:100%; max-width:700px; height:52px; border-radius:14px; background:#39e69c;
  font-size:14px; color:#000 !important; font-weight:700;
  text-decoration:none !important; box-shadow:0 8px 20px rgba(74,222,128,.25);
  border:none; cursor:pointer; transition:.2s; letter-spacing:.3px; text-transform:uppercase;
}
.insufficient-deposit-btn svg { width:18px; height:18px; flex-shrink:0; }
.insufficient-deposit-btn:hover { filter:brightness(1.05); transform:translateY(-1px); }

/* ===== DEPOSIT BTN ===== */
.deposit-btn {
  display:inline-flex; align-items:center; justify-content:center; gap:10px;
  min-width:220px; height:54px; border-radius:14px; background:#39e69c;
  font-size:15px; color:#000 !important; font-weight:700;
  text-decoration:none !important; box-shadow:0 8px 20px rgba(74,222,128,.25);
  white-space:nowrap; border:none; cursor:pointer; transition:.2s;
  flex-shrink:0; letter-spacing:.3px; text-transform:uppercase;
}
.deposit-btn svg { width:20px; height:20px; flex-shrink:0; }
.deposit-btn:hover { color:#000 !important; filter:brightness(1.05); transform:translateY(-1px); }
.disabled-fast { opacity:.45; cursor:not-allowed; }
.disabled-fast:hover { background:#16161c; transform:none; }

/* ===== РЕЗУЛЬТАТ ===== */
#result {
  position:relative; z-index:40; margin-top:0;
  background:rgba(18,18,20,.9); padding:20px; border-radius:20px;
  display:flex; flex-direction:column; align-items:center; gap:15px;
}
.action-buttons { margin-top:20px; }
.retry-btn, .sell-btn { cursor:pointer; transition:.2s; text-transform:uppercase; font-size:13px; letter-spacing:.5px; }
.retry-btn:hover, .sell-btn:hover { filter:brightness(1.2); transform:translateY(-2px); }
.win-result { margin-top:20px; text-align:center; color:#fff; font-size:18px; }
.error-result { margin-top:20px; text-align:center; color:#ff6b6b; font-size:15px; font-weight:600; }

/* ===== ВИТРИНА ВЫИГРЫША (одиночное открытие) ===== */
@keyframes winPopIn {
  0%   { opacity:0; transform:scale(.4) translateY(30px); }
  60%  { opacity:1; transform:scale(1.08) translateY(-6px); }
  100% { opacity:1; transform:scale(1) translateY(0); }
}
@keyframes winGlowPulse {
  0%,100% { opacity:.35; transform:translate(-50%,-50%) scale(1); }
  50%     { opacity:.65; transform:translate(-50%,-50%) scale(1.15); }
}
@keyframes winRaysSpin {
  from { transform:translate(-50%,-50%) rotate(0deg); }
  to   { transform:translate(-50%,-50%) rotate(360deg); }
}
@keyframes winSkinFloat {
  0%,100% { transform:translateY(0) rotate(0deg); }
  50%     { transform:translateY(-8px) rotate(1.5deg); }
}
@keyframes winShine {
  0%   { transform:translateX(-140%) rotate(20deg); }
  100% { transform:translateX(140%) rotate(20deg); }
}

.win-showcase {
  position:relative; width:100%; max-width:360px; margin:0 auto;
  padding:34px 24px 26px; border-radius:22px; overflow:hidden;
  background:#1a1420; border:1px solid rgba(255,255,255,.06);
  animation:winPopIn .6s cubic-bezier(.2,.9,.25,1.2) both;
  text-align:center;
}
.win-showcase.rarity-gold    { background:linear-gradient(180deg, rgba(255,215,0,.14) 0%, #1a1420 65%); border-color:rgba(255,215,0,.35); }
.win-showcase.rarity-red     { background:linear-gradient(180deg, rgba(235,75,75,.14) 0%, #1a1420 65%); border-color:rgba(235,75,75,.35); }
.win-showcase.rarity-pink    { background:linear-gradient(180deg, rgba(255,20,147,.14) 0%, #1a1420 65%); border-color:rgba(255,20,147,.35); }
.win-showcase.rarity-purple  { background:linear-gradient(180deg, rgba(168,85,247,.14) 0%, #1a1420 65%); border-color:rgba(168,85,247,.35); }
.win-showcase.rarity-blue    { background:linear-gradient(180deg, rgba(75,105,255,.14) 0%, #1a1420 65%); border-color:rgba(75,105,255,.35); }
.win-showcase.rarity-goluboy { background:linear-gradient(180deg, rgba(117,189,236,.14) 0%, #1a1420 65%); border-color:rgba(117,189,236,.35); }

.win-showcase.rarity-gold::after,
.win-showcase.rarity-red::after {
  content:''; position:absolute; top:-50%; left:-10%; width:35%; height:220%;
  background:linear-gradient(120deg, transparent, rgba(255,255,255,.16), transparent);
  z-index:3; pointer-events:none; animation:winShine 2.4s ease-in-out infinite;
}

.win-showcase-label {
  position:relative; z-index:2;
  font-size:12px; font-weight:800; letter-spacing:1.5px; text-transform:uppercase;
  color:#8b8b96; margin-bottom:16px;
}
.win-showcase-glow {
  position:absolute; top:76px; left:50%; width:220px; height:220px; border-radius:50%;
  filter:blur(36px); z-index:0; animation:winGlowPulse 2.4s ease-in-out infinite;
}
.win-showcase.rarity-gold    .win-showcase-glow { background:#ffd700; }
.win-showcase.rarity-red     .win-showcase-glow { background:#eb4b4b; }
.win-showcase.rarity-pink    .win-showcase-glow { background:#FF1493; }
.win-showcase.rarity-purple  .win-showcase-glow { background:#a855f7; }
.win-showcase.rarity-blue    .win-showcase-glow { background:#4b69ff; }
.win-showcase.rarity-goluboy .win-showcase-glow { background:#75BDEC; }

.win-showcase-rays {
  position:absolute; top:76px; left:50%; width:340px; height:340px;
  background:repeating-conic-gradient(from 0deg, rgba(255,255,255,.08) 0deg 4deg, transparent 4deg 16deg);
  border-radius:50%; z-index:0; animation:winRaysSpin 18s linear infinite;
  opacity:.5; mask-image:radial-gradient(circle, #000 30%, transparent 72%);
  -webkit-mask-image:radial-gradient(circle, #000 30%, transparent 72%);
}

.win-showcase-img {
  position:relative; z-index:2; width:112%; max-width:242px; height:172px; object-fit:contain;
  margin:0 auto 16px; display:block;
  filter:drop-shadow(0 16px 24px rgba(0,0,0,.55));
  animation:winSkinFloat 3.2s ease-in-out infinite;
}
.win-showcase-wear {
  position:relative; z-index:2; font-size:12px; color:#8b8b96; font-weight:600; margin-bottom:4px;
}
.win-showcase-name {
  position:relative; z-index:2; font-size:16px; font-weight:800; color:#fff; margin-bottom:10px; line-height:1.3;
}
.win-showcase-price {
  position:relative; z-index:2; display:inline-flex; align-items:center; gap:6px;
  padding:6px 16px; border-radius:20px; background:rgba(0,0,0,.25);
  font-size:15px; font-weight:800; color:#e9a23b;
}
.win-showcase-price svg { width:16px; height:16px; }

/* ===== МУЛЬТИ РЕЗУЛЬТАТ ===== */
#multiResult { display:none; gap:12px; margin-top:16px; flex-wrap:wrap; justify-content:center; }
#multiResult.visible { display:flex; }
.multi-win-card {
  position:relative; overflow:hidden; background:#1a1420;
  border:1px solid rgba(255,255,255,.05); border-radius:14px;
  padding:14px 14px 14px 18px;
  display:flex; flex-direction:column; align-items:flex-start; gap:0;
  flex:1; min-width:150px; max-width:190px; transition:transform .2s, box-shadow .2s;
  animation:winPopIn .5s cubic-bezier(.2,.9,.25,1.2) both;
}
.multi-win-card:hover { transform:translateY(-2px); }
.multi-win-card.rarity-gold::after,
.multi-win-card.rarity-red::after {
  content:''; position:absolute; top:-50%; left:-10%; width:35%; height:220%;
  background:linear-gradient(120deg, transparent, rgba(255,255,255,.14), transparent);
  z-index:3; pointer-events:none; animation:winShine 2.6s ease-in-out infinite;
  display:block !important;
}
.multi-win-card.rarity-gold   { background:linear-gradient(180deg, rgba(255,215,0,.10) 0%, #1a1420 60%); }
.multi-win-card.rarity-red    { background:linear-gradient(180deg, rgba(235,75,75,.10) 0%, #1a1420 60%); }
.multi-win-card.rarity-pink   { background:linear-gradient(180deg, rgba(255,20,147,.10) 0%, #1a1420 60%); }
.multi-win-card.rarity-purple { background:linear-gradient(180deg, rgba(168,85,247,.10) 0%, #1a1420 60%); }
.multi-win-card.rarity-blue   { background:linear-gradient(180deg, rgba(75,105,255,.10) 0%, #1a1420 60%); }
.multi-win-card.rarity-goluboy{ background:linear-gradient(180deg, rgba(117,189,236,.10) 0%, #1a1420 60%); }

.multi-win-card::after { display:none !important; }

.multi-win-card .win-stripe {
  position:absolute; left:0; bottom:52px; width:3px; height:46px;
  border-radius:0 2px 2px 0; z-index:5;
}
.multi-win-card.rarity-gold    .win-stripe { background:#ffd700; box-shadow:0 0 8px #ffd700; }
.multi-win-card.rarity-red     .win-stripe { background:#eb4b4b; box-shadow:0 0 8px #eb4b4b; }
.multi-win-card.rarity-pink    .win-stripe { background:#FF1493; box-shadow:0 0 8px #FF1493; }
.multi-win-card.rarity-purple  .win-stripe { background:#a855f7; box-shadow:0 0 8px #a855f7; }
.multi-win-card.rarity-blue    .win-stripe { background:#4b69ff; box-shadow:0 0 8px #4b69ff; }
.multi-win-card.rarity-goluboy .win-stripe { background:#75BDEC; box-shadow:0 0 8px #75BDEC; }

@keyframes multiGlowPulse {
  0%,100% { opacity:.18; transform:translateX(-50%) scale(1); }
  50%     { opacity:.32; transform:translateX(-50%) scale(1.12); }
}
.multi-win-glow {
  position:absolute; top:30px; left:50%; transform:translateX(-50%);
  width:120px; height:120px; border-radius:50%; filter:blur(30px); opacity:.22; z-index:1;
  animation:multiGlowPulse 2.6s ease-in-out infinite;
}
.multi-win-card.rarity-gold    .multi-win-glow { background:#ffd700; }
.multi-win-card.rarity-red     .multi-win-glow { background:#eb4b4b; }
.multi-win-card.rarity-pink    .multi-win-glow { background:#FF1493; }
.multi-win-card.rarity-purple  .multi-win-glow { background:#a855f7; }
.multi-win-card.rarity-blue    .multi-win-glow { background:#4b69ff; }
.multi-win-card.rarity-goluboy .multi-win-glow { background:#75BDEC; }

.multi-win-price-top {
  position:absolute; top:12px; right:14px; z-index:3;
  display:flex; align-items:center; gap:4px;
  font-size:13px; font-weight:800; color:#e9a23b;
}
.multi-win-price-top svg { width:14px; height:14px; flex-shrink:0; }

.multi-win-card img {
  width:112%; max-width:170px; height:104px; object-fit:contain;
  margin:26px auto 8px; display:block;
  filter:drop-shadow(0 6px 12px rgba(0,0,0,.5)); position:relative; z-index:2;
}
.multi-win-name {
  font-size:13px; font-weight:700; color:#e9e9ee; text-align:left; line-height:1.3;
  position:relative; z-index:2; width:100%;
  overflow:hidden; text-overflow:ellipsis; display:-webkit-box;
  -webkit-line-clamp:2; -webkit-box-orient:vertical;
}
.multi-sell-btn {
  width:100%; margin-top:10px; padding:9px 0; background:#eb4b4b; border:none; border-radius:10px;
  color:#fff; font-size:12px; font-weight:700; cursor:pointer; font-family:inherit;
  transition:filter .2s; position:relative; z-index:2;
}
.multi-sell-btn:hover { filter:brightness(1.15); }

.multi-win-card.is-sold { opacity:.55; }
.multi-sell-btn:disabled,
.result-btn-sell:disabled {
  background:#3a3a42 !important;
  color:#aaa !important;
  cursor:default !important;
  filter:none !important;
}

/* ===== КНОПКИ РЕЗУЛЬТАТА ===== */
.result-actions {
  display:flex; gap:12px; justify-content:center; flex-wrap:wrap; margin-top:8px; width:100%;
}
.result-btn-retry {
  display:flex; align-items:center; justify-content:center; gap:10px;
  background:#f0a35a; border:none; padding:16px 32px; border-radius:16px;
  color:#000; font-weight:700; cursor:pointer; font-size:14px;
  font-family:inherit; transition:.2s; white-space:nowrap;
}
.result-btn-retry:hover { filter:brightness(1.08); transform:translateY(-1px); }
.result-btn-sell {
  display:flex; align-items:center; justify-content:center; gap:10px;
  background:#eb4b4b; border:none; padding:16px 32px; border-radius:16px;
  color:#fff; font-weight:700; cursor:pointer; font-size:14px;
  font-family:inherit; transition:.2s; white-space:nowrap;
}
.result-btn-sell:hover { filter:brightness(1.08); transform:translateY(-1px); }

@media (max-width:720px) {
  .result-actions { flex-direction:column; }
  .result-btn-retry, .result-btn-sell { width:100%; padding:14px 20px; }
}

/* ===== НЕ АВТОРИЗОВАН ===== */
.auth-required-block { display:flex; flex-direction:column; align-items:center; gap:20px; width:100%; margin-top:4px; }
.auth-required-banner {
  display:flex; flex-direction:column; align-items:center; gap:6px;
  width:100%; max-width:560px; padding:18px 32px; border-radius:14px;
  background:rgba(101,72,33,.55); border:1px solid rgba(180,130,70,.4);
  text-align:center;
}
.auth-required-title { font-size:17px; font-weight:800; color:#FFDEAD; letter-spacing:.6px; text-transform:uppercase; }
.auth-required-sub { font-size:14px; color:#fff; }
a.login-btn, a.login-btn:link, a.login-btn:visited, a.login-btn:hover, a.login-btn:active {
  display:inline-flex; align-items:center; justify-content:center;
  background:#C9944F; border:none; border-radius:14px; padding:16px 60px;
  font-weight:800; font-size:15px; letter-spacing:1px; color:#1a1106 !important;
  cursor:pointer; text-transform:uppercase; transition:.2s;
  box-shadow:0 6px 18px rgba(200,130,40,.3); text-decoration:none !important;
}
a.login-btn:hover { filter:brightness(1.08); transform:translateY(-1px); }

/* ===== TOAST ===== */
#toast-notification {
  position:fixed; top:20px; right:20px; padding:16px 24px;
  background:#1c1c24; border:1px solid rgba(255,180,90,.3); color:#fff;
  border-radius:12px; z-index:9999; box-shadow:0 10px 30px rgba(0,0,0,.5);
  display:flex; align-items:center; gap:12px; font-weight:600;
  transition:opacity .5s ease, transform .5s ease; opacity:0; transform:translateY(-20px);
}
#toast-notification.show { opacity:1; transform:translateY(0); }

/* ===== ЗВУК ===== */
.sound-toggle-btn {
  width:48px; height:48px; border-radius:14px;
  background:#16161c; border:1px solid rgba(255,255,255,.06);
  display:flex; align-items:center; justify-content:center;
  color:#8b8b96; cursor:pointer; flex-shrink:0; transition:.2s;
}
.sound-toggle-btn:hover { color:#fff; background:#1c1c24; }
.sound-toggle-btn svg { width:20px; height:20px; }
.sound-toggle-btn.muted { color:#eb4b4b; }

/* ===== СОДЕРЖИМОЕ КЕЙСА ===== */
.case-contents { margin-top:48px; width:100%; max-width:1400px; margin-left:auto; margin-right:auto; padding:0 30px; position:relative; z-index:1; }
.case-contents-title { font-size:18px; font-weight:700; color:#c5c5c5; margin-bottom:20px; letter-spacing:.2px; }
.items-grid { display:grid; grid-template-columns:repeat(6,1fr); gap:16px; }

.item-card {
  position:relative; overflow:hidden; min-height:160px; height:auto; border-radius:14px;
  padding:14px 14px 14px 18px; display:flex; flex-direction:column; align-items:flex-start;
  border:1px solid rgba(255,255,255,.05); background:#1a1420; transition:.2s;
}
.item-card:hover { transform:translateY(-3px); }

.item-card.rarity-goluboy { background:linear-gradient(180deg, rgba(75,105,255,.10) 0%, #1a1420 60%); }
.item-card.rarity-blue    { background:linear-gradient(180deg, rgba(75,105,255,.10) 0%, #1a1420 60%); }
.item-card.rarity-purple  { background:linear-gradient(180deg, rgba(168,85,247,.10) 0%, #1a1420 60%); }
.item-card.rarity-pink    { background:linear-gradient(180deg, rgba(255,20,147,.10) 0%, #1a1420 60%); }
.item-card.rarity-red     { background:linear-gradient(180deg, rgba(235,75,75,.10) 0%, #1a1420 60%); }
.item-card.rarity-gold    { background:linear-gradient(180deg, rgba(255,215,0,.10) 0%, #1a1420 60%); }

.item-card::before {
  content:''; position:absolute; left:0; bottom:14px; width:3px; height:46px;
  border-radius:0 2px 2px 0; z-index:5;
}
.item-card.rarity-gold::before    { background:#ffd700; box-shadow:0 0 8px #ffd700; }
.item-card.rarity-red::before     { background:#eb4b4b; box-shadow:0 0 8px #eb4b4b; }
.item-card.rarity-pink::before    { background:#FF1493; box-shadow:0 0 8px #FF1493; }
.item-card.rarity-purple::before  { background:#a855f7; box-shadow:0 0 8px #a855f7; }
.item-card.rarity-blue::before    { background:#4b69ff; box-shadow:0 0 8px #4b69ff; }
.item-card.rarity-goluboy::before { background:#75BDEC; box-shadow:0 0 8px #75BDEC; }

.item-card::after { display:none !important; }

.item-chance {
  position:absolute; top:10px; left:14px; z-index:6;
  font-size:11px; font-weight:700; color:rgba(255,255,255,.65);
}

.item-card .item-bg-logo {
  position: absolute;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -55%);
  width: 190px;
  height: 190px;
  object-fit: contain;
  opacity: 0.06;
  z-index: 1;
  pointer-events: none;
  user-select: none;
}

.item-card-price-top {
  position:absolute; top:12px; right:14px; z-index:3;
  display:flex; align-items:center; gap:4px;
  font-size:13px; font-weight:800; color:#e9a23b;
}
.item-card-price-top svg { width:14px; height:14px; flex-shrink:0; }
.item-card-price-top.no-price { color:#eb4b4b; }

.item-card img.item-skin {
  position:relative; z-index:2;
  width:112%; max-width:195px; height:108px; object-fit:contain;
  margin:26px auto 8px; display:block;
  filter:drop-shadow(0 6px 12px rgba(0,0,0,.5));
}

.item-card-wear {
  font-size:11px; color:#8b8b96; font-weight:600;
  margin-bottom:2px; position:relative; z-index:2;
}

.item-card-name {
  font-size:13px; font-weight:700; color:#e9e9ee; text-align:left; line-height:1.3;
  margin-top:auto; position:relative; z-index:2;
  overflow:hidden; text-overflow:ellipsis; display:-webkit-box;
  -webkit-line-clamp:2; -webkit-box-orient:vertical;
}

.stattrak-badge{
  display:inline-block; font-size:12px; font-weight:800; letter-spacing:.2px;
  color:#f0a35a; white-space:nowrap;
}

.item-glow {
  position:absolute; top:25px; left:50%; transform:translateX(-50%);
  width:140px; height:140px; border-radius:50%; filter:blur(30px); opacity:.35; z-index:1;
}
.item-card.rarity-goluboy .item-glow { background:#75BDEC; }
.item-card.rarity-blue    .item-glow { background:#4b69ff; }
.item-card.rarity-purple  .item-glow { background:#800080; }
.item-card.rarity-pink    .item-glow { background:#ff1493; }
.item-card.rarity-red     .item-glow { background:#eb4b4b; }
.item-card.rarity-gold    .item-glow { background:#ffd700; }

/* ===== MOBILE ===== */
@media (max-width:1200px) { .items-grid { grid-template-columns:repeat(5,1fr); } }
@media (max-width:960px)  { .items-grid { grid-template-columns:repeat(4,1fr); } }
@media (max-width:720px) {
  .case-view-wrapper { padding:16px 12px 40px; }
  .case-contents { padding:0 12px; }
  .case-header { margin-bottom:16px; }
  .case-header-left { gap:14px; }
  .back-btn, .fav-btn, .sound-toggle-btn { width:42px; height:42px; border-radius:12px; }
  .case-title { font-size:20px; }
  .case-wrapper { height:220px; border-radius:0; }
  .case-preview img { max-width:190px; max-height:190px; }
  .tape-item { width:140px; min-width:140px; height:180px; margin:0 5px; border-radius:0; }
  .tape-item img.t-skin { width:120px; height:84px; }
  #multiRouletteContainer { display:none; flex-wrap:wrap; justify-content:center; gap:8px; }
  #multiRouletteContainer.visible { display:flex; }
  /* на телефоне всегда максимум 2 в ряду, лишние — по центру следующего ряда */
  #multiRouletteContainer .mini-roulette-col,
  #multiRouletteContainer.mc-count-2 .mini-roulette-col,
  #multiRouletteContainer.mc-count-3 .mini-roulette-col,
  #multiRouletteContainer.mc-count-4 .mini-roulette-col,
  #multiRouletteContainer.mc-count-5 .mini-roulette-col {
    flex: 0 0 calc(50% - 4px);
    max-width: calc(50% - 4px);
  }
  .mini-roulette { height:150px; border-radius:0; }
  .mini-roulette .tape-item { width:110px; min-width:110px; height:130px; margin:0 4px; padding:8px; }
  .mini-roulette .tape-item img.item-skin { width:116%; max-width:102px; height:74px; margin-bottom:1px; }
  .mini-roulette .tape-item .item-bg-logo { width:96px; height:96px; }
  .mini-roulette .tape-item .item-card-name { font-size:9px; -webkit-line-clamp:1; }
  .mini-roulette-fade-left, .mini-roulette-fade-right { width:36px; }
  .controls-row { flex-direction:column; align-items:center; gap:10px; margin-top:12px; }
  .count-select { width:100%; max-width:500px; justify-content:space-between; margin:0 auto; }
  .count-select button { flex:1; padding:12px 0; font-size:13px; }
  .spin-btn, .fast-btn { width:100%; max-width:500px; margin:0 auto; justify-content:center; }
  #multiResult { gap:10px; }
  .multi-win-card { flex:0 0 calc(50% - 5px); max-width:calc(50% - 5px); min-width:unset; }
  .multi-win-card img { width:124px; max-width:100%; height:92px; }
  .auth-required-banner { padding:14px 20px; max-width:100%; }
  a.login-btn { width:100%; padding:16px 20px; }
  .items-grid { grid-template-columns:repeat(2,1fr); gap:10px; }
  .item-card { min-height:150px; padding:12px 12px 12px 16px; }
  .item-card img.item-skin { width:116%; max-width:150px; height:94px; margin-top:16px; }
  .roulette-pointer-top { border-left-width:9px; border-right-width:9px; border-top-width:16px; }
  .roulette-pointer-bottom { border-left-width:9px; border-right-width:9px; border-bottom-width:16px; }
  .deposit-btn { min-width:unset; width:100%; font-size:13px; }
  .balance-warning-row { left:50%; transform:translateX(-50%); bottom:8px; }
  .balance-warning { padding:10px 18px; }
  .balance-warning-title { font-size:14px; }
  .insufficient-banner { padding:12px 16px; max-width:100%; }
  .insufficient-deposit-btn { max-width:100%; font-size:13px; }
}
@media (max-width:420px) {
  .case-title { font-size:17px; }
  .case-wrapper { height:190px; }
  .case-preview img { max-width:160px; max-height:160px; }
  .mini-roulette { height:130px; }
  .mini-roulette .tape-item { width:96px; min-width:96px; height:112px; }
  .mini-roulette .tape-item img.item-skin { width:118%; max-width:92px; height:62px; }
  .items-grid { gap:8px; }
  .item-card { min-height:140px; }
}

/* ══════════════════════════════════════════════════════
   КОМПАКТНЫЙ РЕЗУЛЬТАТ ПРЯМО НА РУЛЕТКЕ
   (вместо старых больших блоков win-showcase/multi-win-card
   внизу страницы — экономит место, ничего не "убого").
═══════════════════════════════════════════════════════ */
/* Единая панель действий "Ещё раз / Продать" — используется и для
   одиночного, и для мульти-открытия, всегда одного размера и по
   центру, а не растянута на всю ширину рулеток. */
.roulette-inline-actions {
  display:flex; gap:10px; justify-content:center; align-items:stretch;
  max-width:440px; margin:16px auto 0; flex-wrap:wrap;
}
.btn-sell-compact,
.btn-retry-compact {
  flex:1 1 0; min-width:150px;
  display:flex; align-items:center; justify-content:center; gap:6px;
  font-weight:700; font-size:12px; text-transform:uppercase;
  letter-spacing:.3px; border-radius:0;
  padding:13px 18px; cursor:pointer; transition:.2s;
}
.btn-sell-compact {
  background:linear-gradient(180deg, #ffb15c, #f0a35a);
  color:#1a1106; border:none;
  box-shadow:0 6px 16px rgba(240,163,90,.25);
}
.btn-sell-compact:hover   { filter:brightness(1.12); transform:translateY(-1px); }
.btn-sell-compact:disabled{ background:#3a3a42 !important; color:#aaa !important; cursor:default; filter:none !important; transform:none; }
.btn-sell-compact svg { width:14px; height:14px; flex-shrink:0; }

.btn-retry-compact {
  background:#232228; color:#c9c9d2; border:1px solid rgba(255,255,255,.09);
}
.btn-retry-compact:hover { background:#2c2c33; color:#fff; transform:translateY(-1px); }
.btn-retry-compact svg { width:14px; height:14px; flex-shrink:0; }

#multiRetryBar.roulette-inline-actions,
#singleResultBar.roulette-inline-actions { margin-top:16px; }

@media (max-width:720px) {
  .roulette-inline-actions { flex-direction:column; max-width:100%; }
  .btn-sell-compact, .btn-retry-compact { width:100%; }
}


/* =====================================================================
   AURAWIN CASE — SUPER DESIGN
   Полный современный редизайн страницы кейса поверх существующей логики
   ===================================================================== */
:root{
  --aw-bg:#0a0a0f;
  --aw-panel:#111118;
  --aw-panel2:#171720;
  --aw-red:#ff334f;
  --aw-red2:#a91331;
  --aw-gold:#f1bf5a;
  --aw-gold-hi:#ffe29a;
  --aw-text:#f5f5f7;
  --aw-muted:#7d8193;
  --aw-line:rgba(255,255,255,.07);
}

html,body{background:#0a0a0f !important;}
.case-hero{
  isolation:isolate;
  background:
    radial-gradient(900px 440px at 50% 60px,rgba(255,45,74,.14),transparent 72%),
    linear-gradient(180deg,#0a0a0f 0%,#0e0e14 48%,#111117 100%) !important;
  overflow:hidden;
}
.case-hero::before{
  content:"";
  position:absolute; inset:0; z-index:-2; pointer-events:none;
  background-image:
    linear-gradient(rgba(255,255,255,.015) 1px,transparent 1px),
    linear-gradient(90deg,rgba(255,255,255,.015) 1px,transparent 1px);
  background-size:40px 40px;
  opacity:.45;
  -webkit-mask-image:linear-gradient(to bottom,#000,rgba(0,0,0,.7) 62%,transparent 100%);
          mask-image:linear-gradient(to bottom,#000,rgba(0,0,0,.7) 62%,transparent 100%);
  animation:awCaseGrid 20s linear infinite;
}
@keyframes awCaseGrid{to{background-position:40px 40px}}

.case-bg-photo{height:430px !important;}
.case-bg-photo-glow{
  width:650px !important;height:650px !important;
  background:radial-gradient(circle,rgba(255,49,78,.26),rgba(166,18,46,.10) 45%,transparent 72%) !important;
  filter:blur(20px) !important;
  animation:awCaseGlow 4.5s ease-in-out infinite alternate;
}
@keyframes awCaseGlow{
  from{transform:translate(-50%,-50%) scale(.92);opacity:.55}
  to{transform:translate(-50%,-50%) scale(1.08);opacity:1}
}
.case-bg-photo img{
  max-width:650px !important;
  filter:blur(25px) brightness(.48) saturate(1.2) !important;
  opacity:.72 !important;
}
.case-bg-photo::after{
  background:
    radial-gradient(ellipse 58% 58% at 50% 38%,transparent 0%,rgba(10,10,15,.45) 58%,#0a0a0f 95%),
    linear-gradient(180deg,transparent 0%,rgba(10,10,15,.42) 56%,#0a0a0f 100%) !important;
}

.case-view-wrapper{
  max-width:1460px !important;
  padding:24px 30px 28px !important;
}
.case-header{margin-bottom:20px !important;}
.case-header-left{gap:14px !important;}
.back-btn,.fav-btn,.sound-toggle-btn{
  width:46px !important;height:46px !important;border-radius:13px !important;
  background:linear-gradient(180deg,#191921,#121218) !important;
  border:1px solid rgba(255,255,255,.075) !important;
  box-shadow:0 10px 26px rgba(0,0,0,.22),inset 0 1px rgba(255,255,255,.025);
  transition:transform .18s ease,border-color .18s ease,background .18s ease !important;
}
.back-btn:hover,.fav-btn:hover,.sound-toggle-btn:hover{
  transform:translateY(-2px);
  border-color:rgba(255,55,84,.3) !important;
  background:#1c1c25 !important;
}
.case-title{
  font-size:29px !important;
  font-weight:900 !important;
  letter-spacing:-.8px !important;
  color:#fff !important;
  text-shadow:0 12px 28px rgba(0,0,0,.35);
}
.case-title-promo-badge{
  background:linear-gradient(180deg,#ffe39b,#d7a640) !important;
  color:#171108 !important;
  box-shadow:0 8px 20px rgba(215,166,64,.2);
}

.free-spin-banner,.promo-case-banner{
  border-radius:14px !important;
  backdrop-filter:blur(10px);
  -webkit-backdrop-filter:blur(10px);
  box-shadow:0 12px 30px rgba(0,0,0,.18);
}

/* MAIN ROULETTE */
.case-wrapper{
  height:286px !important;
  border-radius:22px !important;
  overflow:hidden !important;
  border:1px solid rgba(255,255,255,.08) !important;
  background:
    radial-gradient(540px 250px at 50% 45%,rgba(255,43,72,.08),transparent 74%),
    linear-gradient(180deg,#111118,#0c0c12) !important;
  box-shadow:
    0 30px 85px rgba(0,0,0,.44),
    inset 0 1px 0 rgba(255,255,255,.03) !important;
}
.case-wrapper::before{
  display:block !important;
  content:"";
  position:absolute;left:50%;top:0;width:520px;height:2px;
  transform:translateX(-50%);
  background:linear-gradient(90deg,transparent,var(--aw-red),#ff95a6,var(--aw-red),transparent);
  box-shadow:0 0 26px rgba(255,51,79,.55);
  z-index:25;
}
.case-wrapper::after{
  display:block !important;
  content:"";
  position:absolute;inset:0;pointer-events:none;z-index:3;
  background:linear-gradient(115deg,transparent 34%,rgba(255,255,255,.02) 49%,transparent 64%);
  animation:awCaseScan 8s linear infinite;
}
@keyframes awCaseScan{from{transform:translateX(-120%)}to{transform:translateX(120%)}}

.case-preview img{
  max-width:235px !important;max-height:235px !important;
  filter:drop-shadow(0 24px 34px rgba(0,0,0,.62)) !important;
  animation:awCaseFloat 3.8s ease-in-out infinite;
}
@keyframes awCaseFloat{
  0%,100%{transform:translateY(0) rotate(0)}
  50%{transform:translateY(-7px) rotate(.4deg)}
}
.case-hero-glow{
  width:300px !important;height:300px !important;
  background:radial-gradient(circle,rgba(255,50,79,.24),transparent 72%) !important;
  filter:blur(24px) !important;
  animation:awHeroPulse 2.8s ease-in-out infinite alternate;
}
@keyframes awHeroPulse{to{transform:translate(-50%,-50%) scale(1.1);opacity:.72}}

.case-wrapper-fade-left,.case-wrapper-fade-right{width:145px !important;}
.case-wrapper-fade-left{background:linear-gradient(to right,#0c0c12 0%,rgba(12,12,18,.94) 36%,transparent 100%) !important;}
.case-wrapper-fade-right{background:linear-gradient(to left,#0c0c12 0%,rgba(12,12,18,.94) 36%,transparent 100%) !important;}

.roulette-pointer-top{border-top-color:#fff !important;filter:drop-shadow(0 0 10px rgba(255,255,255,.45)) !important;}
.roulette-pointer-bottom{border-bottom-color:#fff !important;filter:drop-shadow(0 0 10px rgba(255,255,255,.45)) !important;}
.roulette-pointer-line{
  display:block !important;width:1px !important;
  background:linear-gradient(180deg,transparent,rgba(255,255,255,.22),transparent) !important;
}

/* TAPE CARDS */
.tape-item{
  width:222px !important;min-width:222px !important;height:222px !important;
  margin:0 7px !important;padding:13px !important;border-radius:16px !important;
  border:1px solid rgba(255,255,255,.06) !important;
  background:linear-gradient(180deg,rgba(255,255,255,.025),transparent 36%),#15151d !important;
  box-shadow:0 14px 28px rgba(0,0,0,.24) !important;
}
.tape-item::before{
  left:50% !important;bottom:0 !important;width:52px !important;height:3px !important;
  transform:translateX(-50%);
  border-radius:999px 999px 0 0 !important;
}
.tape-item .item-bg-logo{opacity:.035 !important;}
.tape-item img.item-skin{
  max-width:195px !important;height:138px !important;
  filter:drop-shadow(0 12px 20px rgba(0,0,0,.56)) !important;
}
.tape-item .item-card-name{font-weight:700;color:#e8e8ee}

/* MINI ROULETTE */
#multiRouletteContainer{gap:12px !important;margin-top:12px !important;}
.mini-roulette{
  height:224px !important;border-radius:18px !important;
  background:radial-gradient(260px 160px at 50% 45%,rgba(255,44,73,.065),transparent 72%),linear-gradient(180deg,#111118,#0d0d13) !important;
  border:1px solid rgba(255,255,255,.07) !important;
  box-shadow:0 18px 40px rgba(0,0,0,.26);
}
.mini-roulette-fade-left{background:linear-gradient(to right,#0d0d13,rgba(13,13,19,.9),transparent) !important;}
.mini-roulette-fade-right{background:linear-gradient(to left,#0d0d13,rgba(13,13,19,.9),transparent) !important;}
.mini-roulette-pointer-top{border-top-color:#fff !important;}
.mini-roulette-pointer-bottom{border-bottom-color:#fff !important;}
.mini-lane-sell{
  border-radius:11px !important;
  background:linear-gradient(180deg,#181820,#121218) !important;
  border-color:rgba(255,255,255,.08) !important;
}

/* CONTROLS */
.controls-row{gap:10px !important;margin-top:14px !important;}
.count-select{
  margin-left:0 !important;
  background:#0c0c12 !important;
  border:1px solid rgba(255,255,255,.07) !important;
  border-radius:13px !important;padding:5px !important;
}
.count-select button{
  min-width:48px;padding:12px 14px !important;border-radius:9px !important;
  transition:transform .18s ease,background .18s ease,color .18s ease !important;
}
.count-select button:hover{transform:translateY(-1px)}
.count-select button.active{
  background:linear-gradient(180deg,#ff3b58,#a91533) !important;
  color:#fff !important;
  box-shadow:0 8px 20px rgba(202,24,57,.25);
}
.spin-btn{
  min-width:240px !important;
  border-radius:13px !important;
  padding:16px 34px !important;
  position:relative;overflow:hidden;
  background:linear-gradient(180deg,rgba(255,255,255,.08),transparent 42%),linear-gradient(105deg,#cf1d3d,#ff3856 50%,#99132f) !important;
  color:#fff !important;
  box-shadow:0 13px 32px rgba(191,16,51,.28),inset 0 1px rgba(255,255,255,.12) !important;
}
.spin-btn::after{
  content:"";position:absolute;top:-55%;bottom:-55%;width:46px;left:-80px;
  transform:skewX(-20deg);
  background:linear-gradient(90deg,transparent,rgba(255,255,255,.38),transparent);
  animation:awSpinSheen 3.6s ease-in-out infinite;
}
@keyframes awSpinSheen{
  0%,60%{left:-85px;opacity:0}
  67%{opacity:1}
  88%,100%{left:calc(100% + 85px);opacity:0}
}
.fast-btn{
  border-radius:13px !important;
  background:linear-gradient(180deg,#181820,#121218) !important;
  border:1px solid rgba(255,255,255,.075) !important;
}
.fast-btn.fast-active{
  color:#ff5870 !important;border-color:rgba(255,66,96,.38) !important;
  background:rgba(255,51,79,.09) !important;
}
.fast-btn.fast-active svg{color:#ff5870 !important;}
.free-spin-btn{
  background:linear-gradient(180deg,#4be9a6,#2bc685) !important;
  color:#061b10 !important;
}

/* RESULT */
#result{
  border-radius:18px !important;
  background:linear-gradient(180deg,rgba(19,19,27,.96),rgba(13,13,19,.98)) !important;
  border:1px solid rgba(255,255,255,.065);
  box-shadow:0 20px 50px rgba(0,0,0,.28);
}
.roulette-inline-actions{max-width:500px !important;gap:10px !important;}
.btn-sell-compact,.btn-retry-compact{border-radius:12px !important;padding:13px 18px !important;}
.btn-sell-compact{
  color:#fff !important;
  background:linear-gradient(180deg,#ff3d59,#a91634) !important;
  box-shadow:0 8px 20px rgba(199,23,55,.22) !important;
}
.btn-retry-compact{
  background:linear-gradient(180deg,#1a1a23,#121218) !important;
  border-color:rgba(255,255,255,.075) !important;
}
.win-showcase{
  max-width:390px !important;border-radius:20px !important;
  background:#13131b !important;box-shadow:0 24px 55px rgba(0,0,0,.34);
}
.win-showcase-price{color:var(--aw-gold) !important;}

/* CASE CONTENT */
.case-contents{max-width:1460px !important;margin-top:42px !important;}
.case-contents-title{
  font-size:20px !important;font-weight:900 !important;color:#fff !important;
  letter-spacing:-.35px !important;
}
.items-grid{gap:12px !important;}
.item-card{
  min-height:174px !important;border-radius:16px !important;
  border:1px solid rgba(255,255,255,.06) !important;
  background:linear-gradient(180deg,rgba(255,255,255,.02),transparent 34%),#14141c !important;
  box-shadow:0 14px 34px rgba(0,0,0,.20);
  transition:transform .22s cubic-bezier(.22,1,.36,1),border-color .22s ease,box-shadow .22s ease !important;
}
.item-card:hover{
  transform:translateY(-5px) scale(1.01) !important;
  border-color:rgba(255,255,255,.12) !important;
  box-shadow:0 20px 44px rgba(0,0,0,.28);
}
.item-card::before{
  left:50% !important;bottom:0 !important;width:46px !important;height:3px !important;
  transform:translateX(-50%);border-radius:999px 999px 0 0 !important;
}
.item-card .item-bg-logo{opacity:.035 !important;}
.item-card img.item-skin{
  max-width:165px !important;height:96px !important;
  filter:drop-shadow(0 10px 16px rgba(0,0,0,.5)) !important;
  transition:transform .25s ease;
}
.item-card:hover img.item-skin{transform:translateY(-3px) scale(1.03)}
.item-card-price-top{color:var(--aw-gold) !important;}
.item-chance{
  color:#8d91a4 !important;background:rgba(0,0,0,.2);
  padding:4px 7px;border-radius:999px;
}
.stattrak-badge{color:#ff8b3d !important;}

/* SPIN FX */
.case-wrapper.aw-spinning{
  border-color:rgba(255,53,82,.14) !important;
  box-shadow:0 30px 90px rgba(0,0,0,.46),0 0 55px rgba(255,40,69,.09),inset 0 1px rgba(255,255,255,.03) !important;
}
.case-wrapper.aw-spinning::before{animation:awCaseTopPulse .75s ease-in-out infinite alternate}
@keyframes awCaseTopPulse{to{filter:brightness(1.7);box-shadow:0 0 34px rgba(255,51,79,.9)}}
.case-wrapper.aw-spinning .roulette-pointer-top,
.case-wrapper.aw-spinning .roulette-pointer-bottom{
  animation:awPointerPulse .55s ease-in-out infinite alternate;
}
@keyframes awPointerPulse{to{filter:drop-shadow(0 0 16px rgba(255,255,255,.75))}}

.aw-case-particles{
  position:absolute;inset:0;z-index:4;pointer-events:none;overflow:hidden;opacity:0;transition:opacity .2s;
}
.case-wrapper.aw-spinning .aw-case-particles{opacity:1}
.aw-case-particle{
  position:absolute;width:3px;height:3px;border-radius:50%;
  background:#ff3b59;box-shadow:0 0 8px rgba(255,59,89,.9),0 0 16px rgba(255,36,68,.35);opacity:0;
}
.case-wrapper.aw-spinning .aw-case-particle{
  animation:awCaseParticle var(--d,2.4s) linear infinite;
  animation-delay:var(--delay,0s);
}
@keyframes awCaseParticle{
  0%{opacity:0;transform:translate3d(0,30px,0) scale(.5)}
  15%{opacity:.88}
  68%{opacity:.42}
  100%{opacity:0;transform:translate3d(var(--dx,30px),-190px,0) scale(1.2)}
}

/* MOBILE REDESIGN */
@media(max-width:720px){
  .case-hero::before{background-size:30px 30px;opacity:.35}
  .case-bg-photo{height:300px !important}
  .case-bg-photo-glow{width:420px !important;height:420px !important}
  .case-view-wrapper{padding:14px 10px 28px !important}
  .case-header{margin-bottom:14px !important;gap:8px}
  .case-header-left{gap:9px !important}
  .back-btn,.fav-btn,.sound-toggle-btn{width:40px !important;height:40px !important;border-radius:11px !important}
  .case-title{
    font-size:18px !important;line-height:1.1;
    max-width:54vw;overflow:hidden;white-space:nowrap;text-overflow:ellipsis;
  }

  .free-spin-banner,.promo-case-banner{padding:11px 12px !important;font-size:11.5px !important;border-radius:12px !important}

  .case-wrapper{height:220px !important;border-radius:18px !important}
  .case-preview img{max-width:175px !important;max-height:175px !important}
  .case-hero-glow{width:220px !important;height:220px !important}
  .case-wrapper-fade-left,.case-wrapper-fade-right{width:62px !important}

  .tape-item{
    width:142px !important;min-width:142px !important;height:182px !important;
    margin:0 4px !important;padding:9px !important;border-radius:13px !important;
  }
  .tape-item img.item-skin{max-width:122px !important;height:88px !important;margin-bottom:6px !important}
  .tape-item .item-bg-logo{width:118px !important;height:118px !important}
  .tape-item .item-card-name{font-size:10px !important;-webkit-line-clamp:2}

  .controls-row{
    display:grid !important;
    grid-template-columns:1fr 1fr !important;
    gap:8px !important;margin-top:12px !important;
  }
  .count-select{
    grid-column:1/-1;width:100% !important;max-width:none !important;
    justify-content:space-between !important;
  }
  .count-select button{flex:1;min-width:0;padding:11px 0 !important;font-size:12px !important}
  .spin-btn,.fast-btn{
    width:100% !important;max-width:none !important;min-width:0 !important;
    margin:0 !important;padding:14px 10px !important;font-size:12px !important;
  }

  #multiRouletteContainer{gap:8px !important;margin-top:8px !important}
  .mini-roulette{height:150px !important;border-radius:14px !important}
  .mini-roulette .tape-item{
    width:106px !important;min-width:106px !important;height:126px !important;margin:0 3px !important;padding:7px !important;
  }
  .mini-roulette .tape-item img.item-skin{max-width:84px !important;height:60px !important}
  .mini-lane-sell{padding:9px 6px !important;font-size:10px !important}

  .case-contents{padding:0 10px !important;margin-top:30px !important}
  .case-contents-title{font-size:17px !important;margin-bottom:14px !important}
  .items-grid{grid-template-columns:repeat(2,minmax(0,1fr)) !important;gap:8px !important}
  .item-card{min-height:150px !important;padding:10px 9px 11px !important;border-radius:13px !important}
  .item-card img.item-skin{max-width:118px !important;height:76px !important;margin-top:24px !important}
  .item-card-name{font-size:10.5px !important}
  .item-card-price-top{font-size:11px !important;right:9px !important}
  .item-chance{font-size:9px !important;left:8px !important}
  .item-card-wear{font-size:9.5px !important}
  .aw-case-particle:nth-child(n+15){display:none}
}
@media(max-width:420px){
  .case-title{font-size:16px !important;max-width:46vw}
  .case-wrapper{height:200px !important}
  .case-preview img{max-width:155px !important;max-height:155px !important}
  .tape-item{width:128px !important;min-width:128px !important;height:166px !important}
  .tape-item img.item-skin{max-width:108px !important;height:80px !important}
  .spin-btn,.fast-btn{font-size:11px !important}
}
@media(hover:none) and (pointer:coarse){
  .back-btn:hover,.fav-btn:hover,.sound-toggle-btn:hover,.item-card:hover,.spin-btn:hover,.fast-btn:hover,.count-select button:hover{transform:none !important}
}
@media(prefers-reduced-motion:reduce){
  .case-hero::before,.case-bg-photo-glow,.case-preview img,.case-hero-glow,.case-wrapper::after,.spin-btn::after,.aw-case-particle{animation:none !important}
}



/* =====================================================================
   V2 — EMPTY RESULT FIX + PREMIUM MOTION / FX
   ===================================================================== */

/* Убираем пустую "полоску" под кнопками: это был пустой #result,
   которому стили задавали фон/рамку даже без контента. */
#result:empty,
#multiResult:empty,
#inlineResultArea:empty {
  display:none !important;
  margin:0 !important;
  padding:0 !important;
  min-height:0 !important;
  border:0 !important;
  background:transparent !important;
  box-shadow:none !important;
}
#result:not(:empty){display:flex !important;}
#inlineResultArea:not(:empty){display:block !important;}

/* Контролы теперь выглядят как единый premium dock */
#controlsRow{
  position:relative;
  isolation:isolate;
  width:max-content;
  max-width:100%;
  margin:0 auto;
  padding:10px;
  border-radius:18px;
  background:linear-gradient(180deg,rgba(255,255,255,.028),rgba(255,255,255,.008));
  border:1px solid rgba(255,255,255,.045);
  box-shadow:0 18px 48px rgba(0,0,0,.28), inset 0 1px rgba(255,255,255,.02);
}
#controlsRow::before{
  content:"";
  position:absolute;
  inset:-1px;
  border-radius:inherit;
  padding:1px;
  background:linear-gradient(105deg,transparent 14%,rgba(255,54,82,.28),transparent 42%,rgba(255,255,255,.07),transparent 78%);
  -webkit-mask:linear-gradient(#000 0 0) content-box,linear-gradient(#000 0 0);
  -webkit-mask-composite:xor;
          mask-composite:exclude;
  pointer-events:none;
  opacity:.65;
}

/* Активное количество — живой, но аккуратный импульс */
.count-select button.active{
  animation:awCountActive 2.1s ease-in-out infinite alternate;
}
@keyframes awCountActive{
  from{box-shadow:0 8px 20px rgba(202,24,57,.20),0 0 0 rgba(255,51,79,0)}
  to{box-shadow:0 8px 22px rgba(202,24,57,.31),0 0 22px rgba(255,51,79,.12)}
}

/* Кнопка открытия получает мягкое энергетическое дыхание */
.spin-btn:not(:disabled){
  animation:awSpinButtonBreath 2.7s ease-in-out infinite alternate;
}
@keyframes awSpinButtonBreath{
  from{filter:brightness(.98);box-shadow:0 13px 32px rgba(191,16,51,.25),inset 0 1px rgba(255,255,255,.10)}
  to{filter:brightness(1.045);box-shadow:0 15px 38px rgba(224,25,61,.34),0 0 24px rgba(255,51,79,.08),inset 0 1px rgba(255,255,255,.13)}
}

/* Тонкие HUD линии рядом с рулеткой */
.aw-case-hud{
  position:absolute;
  inset:12px;
  z-index:2;
  pointer-events:none;
}
.aw-case-hud::before,
.aw-case-hud::after{
  content:"";
  position:absolute;
  width:44px;height:44px;
  opacity:.34;
}
.aw-case-hud::before{
  left:0;top:0;
  border-left:1px solid rgba(255,64,92,.7);
  border-top:1px solid rgba(255,64,92,.7);
}
.aw-case-hud::after{
  right:0;bottom:0;
  border-right:1px solid rgba(255,255,255,.12);
  border-bottom:1px solid rgba(255,255,255,.12);
}

/* Световые точки вдоль верхней границы рулетки */
.aw-case-node{
  position:absolute;
  top:8px;
  width:4px;height:4px;
  border-radius:50%;
  background:#ff3b59;
  box-shadow:0 0 8px rgba(255,59,89,.95),0 0 16px rgba(255,40,70,.32);
  opacity:.45;
  animation:awNodeBlink 2.2s ease-in-out infinite alternate;
}
.aw-case-node.n1{left:22%;animation-delay:.15s}
.aw-case-node.n2{left:35%;animation-delay:.65s}
.aw-case-node.n3{right:35%;animation-delay:1.05s}
.aw-case-node.n4{right:22%;animation-delay:1.45s}
@keyframes awNodeBlink{to{opacity:1;transform:scale(1.55)}}

/* Во время прокрутки центральная линия и указатели становятся "живыми" */
.case-wrapper.aw-spinning .roulette-pointer-line{
  background:linear-gradient(180deg,transparent,rgba(255,255,255,.72),rgba(255,51,79,.52),rgba(255,255,255,.72),transparent) !important;
  box-shadow:0 0 12px rgba(255,255,255,.20),0 0 22px rgba(255,51,79,.12);
  animation:awPointerLinePulse .55s ease-in-out infinite alternate;
}
@keyframes awPointerLinePulse{to{opacity:.62;filter:brightness(1.35)}}

/* Лёгкий motion blur только в середине вращения */
.case-wrapper.aw-spinning .tape{
  will-change:transform;
  backface-visibility:hidden;
  -webkit-backface-visibility:hidden;
}

/* Карточки рулетки получают внутренний блик */
.tape-item{
  isolation:isolate;
}
.tape-item::after{
  display:block !important;
  content:"";
  position:absolute;
  inset:0;
  z-index:1;
  pointer-events:none;
  background:linear-gradient(118deg,transparent 28%,rgba(255,255,255,.035) 48%,transparent 66%);
  transform:translateX(-125%);
}
.case-wrapper:not(.aw-spinning) .tape-item:hover::after{
  animation:awTapeCardSheen .8s ease-out;
}
@keyframes awTapeCardSheen{to{transform:translateX(125%)}}

/* Победная карточка — короткий focus flash после остановки */
.tape-item.aw-winner-focus{
  z-index:5;
  animation:awWinnerFocus 1.05s cubic-bezier(.16,1,.3,1) both;
}
@keyframes awWinnerFocus{
  0%{transform:scale(.96);filter:brightness(.85)}
  36%{transform:scale(1.055);filter:brightness(1.25)}
  100%{transform:scale(1);filter:brightness(1)}
}
.tape-item.aw-winner-focus::after{
  animation:awWinnerSweep .9s ease-out !important;
}
@keyframes awWinnerSweep{
  0%{transform:translateX(-125%);opacity:0}
  22%{opacity:1}
  100%{transform:translateX(125%);opacity:0}
}

/* Контент кейса — более живые карточки */
.item-card{
  isolation:isolate;
}
.item-card::after{
  display:block !important;
  content:"";
  position:absolute;
  inset:0;
  pointer-events:none;
  background:linear-gradient(120deg,transparent 30%,rgba(255,255,255,.04) 48%,transparent 66%);
  transform:translateX(-130%);
  transition:none;
}
.item-card:hover::after{animation:awItemSheen .75s ease-out}
@keyframes awItemSheen{to{transform:translateX(130%)}}
.item-card .item-glow{
  transition:opacity .25s ease,transform .25s ease;
}
.item-card:hover .item-glow{
  opacity:.5 !important;
  transform:translateX(-50%) scale(1.08);
}

/* Появление блока содержимого при загрузке */
.case-contents-title,.item-card{
  animation:awContentEnter .5s cubic-bezier(.22,1,.36,1) both;
}
.item-card:nth-child(2n){animation-delay:.035s}
.item-card:nth-child(3n){animation-delay:.07s}
.item-card:nth-child(4n){animation-delay:.105s}
@keyframes awContentEnter{
  from{opacity:0;transform:translateY(12px)}
  to{opacity:1;transform:translateY(0)}
}

/* Мобильная версия — dock на всю ширину, ничего не торчит */
@media(max-width:720px){
  #controlsRow{
    width:100% !important;
    padding:8px !important;
    border-radius:15px !important;
  }
  #controlsRow::before{opacity:.45}
  .aw-case-hud{inset:8px}
  .aw-case-hud::before,.aw-case-hud::after{width:26px;height:26px}
  .aw-case-node{display:none}
  .case-wrapper::after{animation-duration:11s}
  .case-wrapper.aw-spinning::after{animation-play-state:paused}
  .item-card:hover::after,.tape-item:hover::after{animation:none}
}



/* =====================================================================
   V3 — FAST MODE TOGGLE + MOBILE CONTROLS VISIBILITY FIX
   ===================================================================== */

/* Controls truly disappear during opening on every viewport.
   This intentionally beats mobile .controls-row { display:grid!important }. */
.controls-row{
  transform-origin:50% 0;
  transition:opacity .20s ease,transform .20s ease,filter .20s ease;
}
.controls-row.aw-controls-leaving{
  opacity:0 !important;
  transform:translateY(-8px) scale(.985) !important;
  filter:blur(3px);
  pointer-events:none !important;
}
.controls-row.aw-controls-hidden{
  display:none !important;
}

/* ---------- Animated FAST toggle ---------- */
.fast-btn.fast-toggle-btn{
  min-width:190px !important;
  min-height:54px;
  padding:8px 10px 8px 16px !important;
  display:flex !important;
  align-items:center !important;
  justify-content:space-between !important;
  gap:14px !important;
  border-radius:14px !important;
  overflow:hidden;
  isolation:isolate;
  position:relative;
  background:
    linear-gradient(180deg,rgba(255,255,255,.025),transparent 44%),
    #121219 !important;
  border:1px solid rgba(255,255,255,.075) !important;
  color:#b9bbc6 !important;
  box-shadow:0 12px 28px rgba(0,0,0,.22),inset 0 1px rgba(255,255,255,.025) !important;
  transition:border-color .24s ease,background .24s ease,color .24s ease,box-shadow .24s ease,transform .18s ease !important;
}
.fast-btn.fast-toggle-btn::before{
  content:"";
  position:absolute;
  inset:-1px;
  z-index:-1;
  opacity:0;
  background:radial-gradient(circle at 76% 50%,rgba(255,48,79,.18),transparent 38%);
  transition:opacity .28s ease;
}
.fast-btn.fast-toggle-btn:hover:not(:disabled){
  transform:translateY(-2px);
  color:#fff !important;
  border-color:rgba(255,255,255,.13) !important;
}
.fast-toggle-label{
  display:flex;
  align-items:center;
  gap:8px;
  min-width:0;
  font-size:12px;
  font-weight:900;
  letter-spacing:.7px;
  white-space:nowrap;
}
.fast-toggle-bolt{
  width:18px !important;
  height:18px !important;
  color:#686c7d !important;
  filter:none;
  transition:color .28s ease,filter .28s ease,transform .35s cubic-bezier(.2,.9,.2,1.35) !important;
}
.fast-switch{
  position:relative;
  flex:0 0 auto;
  width:54px;
  height:30px;
  border-radius:999px;
  background:#09090e;
  border:1px solid rgba(255,255,255,.09);
  box-shadow:inset 0 3px 10px rgba(0,0,0,.6),0 1px 0 rgba(255,255,255,.03);
  transition:background .3s ease,border-color .3s ease,box-shadow .3s ease;
}
.fast-switch-glow{
  position:absolute;
  inset:3px;
  border-radius:inherit;
  opacity:0;
  background:linear-gradient(90deg,rgba(151,15,44,.6),rgba(255,52,80,.8));
  filter:blur(4px);
  transition:opacity .3s ease;
}
.fast-switch-knob{
  position:absolute;
  left:3px;
  top:3px;
  width:22px;
  height:22px;
  border-radius:50%;
  background:linear-gradient(180deg,#e8e9ee,#aeb1bc);
  box-shadow:0 3px 8px rgba(0,0,0,.55),inset 0 1px rgba(255,255,255,.8);
  transform:translateX(0) scale(1);
  transition:transform .34s cubic-bezier(.22,1,.36,1),background .3s ease,box-shadow .3s ease;
}
.fast-btn.fast-active{
  color:#fff !important;
  border-color:rgba(255,64,92,.36) !important;
  background:
    linear-gradient(180deg,rgba(255,255,255,.035),transparent 44%),
    rgba(29,13,20,.96) !important;
  box-shadow:0 12px 30px rgba(0,0,0,.24),0 0 26px rgba(221,27,62,.08),inset 0 1px rgba(255,255,255,.035) !important;
}
.fast-btn.fast-active::before{opacity:1;}
.fast-btn.fast-active .fast-toggle-bolt{
  color:#ff4965 !important;
  filter:drop-shadow(0 0 8px rgba(255,52,80,.65));
  transform:rotate(-8deg) scale(1.08);
}
.fast-btn.fast-active .fast-switch{
  background:linear-gradient(90deg,#7e112b,#d92344) !important;
  border-color:rgba(255,82,108,.5);
  box-shadow:inset 0 2px 8px rgba(0,0,0,.38),0 0 18px rgba(220,25,60,.22);
}
.fast-btn.fast-active .fast-switch-glow{opacity:.75;}
.fast-btn.fast-active .fast-switch-knob{
  transform:translateX(24px) scale(1.03);
  background:linear-gradient(180deg,#fff,#f4dce1);
  box-shadow:0 3px 9px rgba(0,0,0,.48),0 0 12px rgba(255,255,255,.26),inset 0 1px #fff;
}
.fast-toggle-pop .fast-switch-knob{animation:awFastKnobPop .34s cubic-bezier(.22,1,.36,1);}
@keyframes awFastKnobPop{
  0%{filter:brightness(1)}
  45%{filter:brightness(1.45)}
  100%{filter:brightness(1)}
}
.fast-btn.fast-toggle-btn:disabled{
  opacity:.42 !important;
  cursor:not-allowed !important;
  transform:none !important;
}

/* tiny moving energy speck when FAST is on */
.fast-btn.fast-active::after{
  content:"";
  position:absolute;
  width:24px;height:1px;
  right:17px;bottom:6px;
  border-radius:999px;
  background:linear-gradient(90deg,transparent,#ff506b,transparent);
  box-shadow:0 0 8px rgba(255,60,87,.55);
  animation:awFastEnergy 1.4s ease-in-out infinite;
}
@keyframes awFastEnergy{
  0%,100%{opacity:.22;transform:translateX(-6px) scaleX(.65)}
  50%{opacity:.9;transform:translateX(6px) scaleX(1.05)}
}

@media(max-width:720px){
  .fast-btn.fast-toggle-btn{
    width:100% !important;
    min-width:0 !important;
    min-height:54px !important;
    padding:8px 9px 8px 13px !important;
    gap:8px !important;
  }
  .fast-toggle-label{
    font-size:11px;
    letter-spacing:.45px;
    gap:6px;
  }
  .fast-toggle-bolt{width:16px !important;height:16px !important;}
  .fast-switch{width:48px;height:27px;}
  .fast-switch-knob{width:19px;height:19px;}
  .fast-btn.fast-active .fast-switch-knob{transform:translateX(21px) scale(1.03);}

  /* when controls disappear there is no dead blank block left on phone */
  .controls-row.aw-controls-hidden + #insufficientFunds:not(.visible){display:none !important;}
}

@media(max-width:420px){
  .fast-btn.fast-toggle-btn{padding-left:10px !important;padding-right:8px !important;}
  .fast-toggle-label{font-size:10.5px;}
  .fast-switch{width:46px;height:26px;}
  .fast-switch-knob{width:18px;height:18px;}
  .fast-btn.fast-active .fast-switch-knob{transform:translateX(20px) scale(1.03);}
}



/* =====================================================================
   V4 — CLEAN BACKGROUND + MORE PREMIUM FX + FAST TOGGLE 2.0
   ===================================================================== */

/* Убираем серую горизонтальную полосу/смену оттенка.
   Причина: нижняя часть .case-hero заканчивалась цветом #111117,
   а остальная страница была #0a0a0f. На высокой мульти-рулетке это
   становилось заметно как отдельный серый прямоугольник. */
html,
body,
.case-hero,
.case-hero + .case-view-wrapper,
.case-hero + .case-view-wrapper + .case-view-wrapper {
  background-color:#0a0a0f !important;
}

.case-hero{
  background:
    radial-gradient(920px 470px at 50% 72px,rgba(255,41,72,.145),transparent 69%),
    radial-gradient(700px 330px at 15% 42%,rgba(118,14,38,.055),transparent 72%),
    radial-gradient(700px 330px at 85% 42%,rgba(118,14,38,.055),transparent 72%),
    #0a0a0f !important;
}

/* Плавное растворение hero в основной фон без границы/полоски. */
.case-hero > .case-view-wrapper{
  position:relative;
}
.case-hero > .case-view-wrapper::after{
  content:"";
  position:absolute;
  z-index:-1;
  left:-10vw;
  right:-10vw;
  bottom:-38px;
  height:150px;
  pointer-events:none;
  background:linear-gradient(180deg,transparent,#0a0a0f 78%);
}

/* Внешние обёртки после hero также полностью прозрачны. */
.case-hero + .case-view-wrapper,
.case-hero + .case-view-wrapper + .case-view-wrapper{
  background:transparent !important;
}

/* ---------- Roulette frame 2.0 ---------- */
.case-wrapper{
  isolation:isolate;
}
.case-wrapper .aw-case-hud{
  opacity:.9;
}

/* Тонкие боковые красные energy rails. */
.case-wrapper .aw-energy-rail{
  position:absolute;
  top:22%;
  bottom:22%;
  width:1px;
  z-index:6;
  pointer-events:none;
  opacity:.24;
  background:linear-gradient(180deg,transparent,#ff3553 28%,#ff6b82 50%,#ff3553 72%,transparent);
  box-shadow:0 0 14px rgba(255,45,76,.42);
}
.case-wrapper .aw-energy-rail.left{left:15px}
.case-wrapper .aw-energy-rail.right{right:15px}
.case-wrapper.aw-spinning .aw-energy-rail{
  animation:awRailPulse .72s ease-in-out infinite alternate;
}
.case-wrapper.aw-spinning .aw-energy-rail.right{
  animation-delay:.23s;
}
@keyframes awRailPulse{
  from{opacity:.16;transform:scaleY(.76)}
  to{opacity:.72;transform:scaleY(1)}
}

/* Центр рулетки визуально "фиксируется" во время прокрутки. */
.aw-center-lock{
  position:absolute;
  left:50%;
  top:50%;
  width:246px;
  height:82%;
  transform:translate(-50%,-50%);
  z-index:4;
  pointer-events:none;
  opacity:.11;
  border-left:1px solid rgba(255,255,255,.10);
  border-right:1px solid rgba(255,255,255,.10);
  background:linear-gradient(90deg,transparent,rgba(255,255,255,.008),transparent);
}
.case-wrapper.aw-spinning .aw-center-lock{
  opacity:.28;
  border-left-color:rgba(255,63,91,.20);
  border-right-color:rgba(255,63,91,.20);
  box-shadow:inset 18px 0 28px -28px rgba(255,50,80,.45),
             inset -18px 0 28px -28px rgba(255,50,80,.45);
  animation:awCenterLockPulse .8s ease-in-out infinite alternate;
}
@keyframes awCenterLockPulse{
  to{opacity:.42;filter:brightness(1.18)}
}

/* Дополнительный световой импульс от центра. */
.aw-spin-wave{
  position:absolute;
  left:50%;
  top:50%;
  width:120px;
  height:120px;
  transform:translate(-50%,-50%);
  z-index:4;
  pointer-events:none;
  border:1px solid rgba(255,64,93,.36);
  border-radius:50%;
  opacity:0;
}
.case-wrapper.aw-spinning .aw-spin-wave{
  animation:awSpinWave 1.45s ease-out infinite;
}
.aw-spin-wave.w2{animation-delay:.72s !important}
@keyframes awSpinWave{
  0%{opacity:.38;transform:translate(-50%,-50%) scale(.65)}
  100%{opacity:0;transform:translate(-50%,-50%) scale(2.8)}
}

/* Карточки во время прокрутки чуть оживают, но только transform/opacity. */
.case-wrapper.aw-spinning .tape-item{
  animation:awTapeBreath 1.05s ease-in-out infinite alternate;
}
.case-wrapper.aw-spinning .tape-item:nth-child(2n){animation-delay:.08s}
.case-wrapper.aw-spinning .tape-item:nth-child(3n){animation-delay:.16s}
@keyframes awTapeBreath{
  from{filter:brightness(.91) saturate(.9)}
  to{filter:brightness(1.03) saturate(1.02)}
}

/* ---------- Ambient dots inside hero ---------- */
.aw-case-ambient{
  position:absolute;
  inset:0;
  z-index:0;
  pointer-events:none;
  overflow:hidden;
}
.aw-case-ambient-dot{
  position:absolute;
  width:3px;
  height:3px;
  border-radius:50%;
  background:#ff3d5b;
  box-shadow:0 0 8px rgba(255,61,91,.52);
  opacity:.12;
  animation:awAmbientDot var(--ad,8s) ease-in-out infinite;
  animation-delay:var(--delay,0s);
}
@keyframes awAmbientDot{
  0%,100%{transform:translate3d(0,14px,0) scale(.7);opacity:.05}
  50%{transform:translate3d(var(--dx,20px),-18px,0) scale(1);opacity:.22}
}

/* ---------- Spin button extra feedback ---------- */
.spin-btn:not(:disabled){
  overflow:hidden;
}
.spin-btn:not(:disabled)::before{
  content:"";
  position:absolute;
  inset:0;
  pointer-events:none;
  border-radius:inherit;
  background:radial-gradient(circle at 50% 120%,rgba(255,255,255,.15),transparent 52%);
  opacity:.45;
}
.case-wrapper.aw-spinning ~ * .spin-btn,
body.aw-case-opening .spin-btn{
  animation:awSpinBtnWorking .75s ease-in-out infinite alternate !important;
}
@keyframes awSpinBtnWorking{
  to{filter:brightness(1.12);box-shadow:0 0 30px rgba(255,47,79,.22)}
}

/* =====================================================================
   FAST TOGGLE 2.0 — более цельный, современный и визуально понятный
   ===================================================================== */
.fast-btn.fast-toggle-btn{
  min-width:206px !important;
  min-height:56px !important;
  padding:7px 8px 7px 15px !important;
  gap:12px !important;
  border-radius:16px !important;
  background:
    linear-gradient(180deg,rgba(255,255,255,.032),transparent 46%),
    linear-gradient(105deg,#15151d,#101016) !important;
  border:1px solid rgba(255,255,255,.085) !important;
  box-shadow:
    0 14px 30px rgba(0,0,0,.24),
    inset 0 1px 0 rgba(255,255,255,.03) !important;
}
.fast-btn.fast-toggle-btn::before{
  background:
    radial-gradient(circle at 79% 50%,rgba(255,42,73,.24),transparent 39%),
    linear-gradient(90deg,transparent,rgba(255,255,255,.018),transparent) !important;
}
.fast-toggle-label{
  gap:9px !important;
}
.fast-toggle-label > span:last-child{
  position:relative;
}
.fast-toggle-label > span:last-child::after{
  content:"РЕЖИМ";
  display:block;
  margin-top:2px;
  font-size:7px;
  line-height:1;
  letter-spacing:1.5px;
  font-weight:800;
  color:#555968;
  transition:color .28s ease;
}
.fast-btn.fast-active .fast-toggle-label > span:last-child::after{
  color:#a83b50;
}

.fast-toggle-bolt{
  width:20px !important;
  height:20px !important;
  padding:3px;
  border-radius:7px;
  background:#0a0a0f;
  border:1px solid rgba(255,255,255,.06);
  transition:all .3s cubic-bezier(.22,1,.36,1) !important;
}
.fast-btn.fast-active .fast-toggle-bolt{
  color:#fff !important;
  background:linear-gradient(180deg,#ff4864,#af1734);
  border-color:rgba(255,91,114,.5);
  filter:drop-shadow(0 0 9px rgba(255,48,79,.40)) !important;
  transform:rotate(-7deg) scale(1.08) !important;
}

/* Новый трек: слегка шире и глубже. */
.fast-switch{
  width:61px !important;
  height:32px !important;
  padding:3px;
  overflow:hidden;
  background:linear-gradient(180deg,#08080d,#0e0e14) !important;
  border:1px solid rgba(255,255,255,.095) !important;
  box-shadow:
    inset 0 4px 10px rgba(0,0,0,.68),
    inset 0 -1px rgba(255,255,255,.02),
    0 1px rgba(255,255,255,.025) !important;
}
.fast-switch::before{
  content:"";
  position:absolute;
  left:8px;
  top:50%;
  width:3px;
  height:3px;
  transform:translateY(-50%);
  border-radius:50%;
  background:#4d5160;
  box-shadow:8px 0 0 #343844;
  opacity:.7;
  transition:opacity .25s ease;
}
.fast-switch-glow{
  inset:1px !important;
  border-radius:inherit;
  background:
    radial-gradient(circle at 72% 50%,rgba(255,110,132,.5),transparent 34%),
    linear-gradient(90deg,#741127,#d92143) !important;
  filter:none !important;
  opacity:0;
}
.fast-switch-knob{
  left:4px !important;
  top:4px !important;
  width:22px !important;
  height:22px !important;
  background:
    radial-gradient(circle at 35% 28%,#fff 0 9%,transparent 10%),
    linear-gradient(180deg,#eef0f5,#adb0ba) !important;
  box-shadow:
    0 4px 9px rgba(0,0,0,.56),
    inset 0 1px rgba(255,255,255,.95) !important;
}
.fast-switch-knob::after{
  content:"";
  position:absolute;
  inset:7px;
  border-radius:50%;
  background:#777b88;
  opacity:.45;
  transition:background .3s ease,opacity .3s ease;
}
.fast-btn.fast-active .fast-switch{
  background:linear-gradient(90deg,#6f1027,#ae1735) !important;
  border-color:rgba(255,84,108,.48) !important;
  box-shadow:
    inset 0 3px 9px rgba(0,0,0,.42),
    0 0 22px rgba(220,26,61,.19) !important;
}
.fast-btn.fast-active .fast-switch::before{opacity:0}
.fast-btn.fast-active .fast-switch-glow{opacity:.9 !important}
.fast-btn.fast-active .fast-switch-knob{
  transform:translateX(29px) scale(1.04) !important;
  background:
    radial-gradient(circle at 35% 28%,#fff 0 9%,transparent 10%),
    linear-gradient(180deg,#fff,#f0dfe3) !important;
  box-shadow:
    0 4px 10px rgba(0,0,0,.48),
    0 0 15px rgba(255,255,255,.22),
    inset 0 1px #fff !important;
}
.fast-btn.fast-active .fast-switch-knob::after{
  background:#ff3b59;
  opacity:.72;
}
.fast-btn.fast-active::after{
  width:36px !important;
  height:2px !important;
  right:12px !important;
  bottom:4px !important;
  background:linear-gradient(90deg,transparent,#ff526c,transparent) !important;
  box-shadow:0 0 10px rgba(255,63,91,.55) !important;
}

/* ON/OFF micro labels inside switch */
.fast-switch .aw-fast-off,
.fast-switch .aw-fast-on{
  position:absolute;
  top:50%;
  transform:translateY(-50%);
  z-index:1;
  font-size:6px;
  font-weight:900;
  letter-spacing:.6px;
  pointer-events:none;
  transition:opacity .25s ease,color .25s ease;
}
.fast-switch .aw-fast-off{
  right:7px;
  color:#555a69;
  opacity:.8;
}
.fast-switch .aw-fast-on{
  left:7px;
  color:#ffb3be;
  opacity:0;
}
.fast-btn.fast-active .aw-fast-off{opacity:0}
.fast-btn.fast-active .aw-fast-on{opacity:.9}

/* Toggle click ripple */
.aw-fast-ripple{
  position:absolute;
  right:8px;
  top:50%;
  width:46px;
  height:46px;
  margin-top:-23px;
  border-radius:50%;
  border:1px solid rgba(255,68,96,.42);
  pointer-events:none;
  animation:awFastRipple .55s ease-out forwards;
}
@keyframes awFastRipple{
  from{opacity:.6;transform:scale(.45)}
  to{opacity:0;transform:scale(1.45)}
}

/* MOBILE */
@media(max-width:720px){
  .case-hero{
    background:
      radial-gradient(520px 330px at 50% 30px,rgba(255,42,73,.14),transparent 72%),
      #0a0a0f !important;
  }

  .case-hero > .case-view-wrapper::after{
    bottom:-24px;
    height:90px;
  }

  .aw-center-lock{
    width:146px;
    height:84%;
  }
  .case-wrapper .aw-energy-rail.left{left:8px}
  .case-wrapper .aw-energy-rail.right{right:8px}
  .aw-spin-wave{width:86px;height:86px}

  /* Декоративных частиц меньше, чтобы телефон не терял FPS. */
  .aw-case-ambient-dot:nth-child(n+11){display:none !important}
  .case-wrapper.aw-spinning .tape-item{
    animation:none !important;
  }

  .fast-btn.fast-toggle-btn{
    min-height:56px !important;
    border-radius:14px !important;
    padding:7px 8px 7px 12px !important;
  }
  .fast-toggle-label{font-size:10.5px !important}
  .fast-toggle-label > span:last-child::after{font-size:6px;letter-spacing:1.1px}
  .fast-toggle-bolt{width:19px !important;height:19px !important}
  .fast-switch{width:55px !important;height:30px !important}
  .fast-switch-knob{width:20px !important;height:20px !important;left:4px !important;top:4px !important}
  .fast-btn.fast-active .fast-switch-knob{transform:translateX(25px) scale(1.04) !important}
}

@media(max-width:420px){
  .fast-toggle-label > span:last-child::after{display:none}
  .fast-switch{width:52px !important;height:29px !important}
  .fast-switch-knob{width:19px !important;height:19px !important}
  .fast-btn.fast-active .fast-switch-knob{transform:translateX(23px) scale(1.04) !important}
}



/* =====================================================================
   V5 — RARITY 50/50 CARDS + WINNER LIFT
   ===================================================================== */

/* Единая схема: верхняя половина карточки окрашена редкостью,
   нижняя плавно уходит в тёмный фон сайта. */
.tape-item.rarity-goluboy{
  background:linear-gradient(180deg,
    rgba(117,189,236,.42) 0%,
    rgba(117,189,236,.24) 28%,
    rgba(117,189,236,.10) 49%,
    #15151d 72%,
    #111118 100%) !important;
  border-color:rgba(117,189,236,.26) !important;
}
.tape-item.rarity-blue{
  background:linear-gradient(180deg,
    rgba(75,105,255,.44) 0%,
    rgba(75,105,255,.25) 28%,
    rgba(75,105,255,.10) 49%,
    #15151d 72%,
    #111118 100%) !important;
  border-color:rgba(75,105,255,.26) !important;
}
.tape-item.rarity-purple{
  background:linear-gradient(180deg,
    rgba(168,85,247,.44) 0%,
    rgba(168,85,247,.25) 28%,
    rgba(168,85,247,.10) 49%,
    #15151d 72%,
    #111118 100%) !important;
  border-color:rgba(168,85,247,.27) !important;
}
.tape-item.rarity-pink{
  background:linear-gradient(180deg,
    rgba(255,20,147,.43) 0%,
    rgba(255,20,147,.24) 28%,
    rgba(255,20,147,.10) 49%,
    #15151d 72%,
    #111118 100%) !important;
  border-color:rgba(255,20,147,.27) !important;
}
.tape-item.rarity-red{
  background:linear-gradient(180deg,
    rgba(235,75,75,.45) 0%,
    rgba(235,75,75,.26) 28%,
    rgba(235,75,75,.10) 49%,
    #15151d 72%,
    #111118 100%) !important;
  border-color:rgba(235,75,75,.29) !important;
}
.tape-item.rarity-gold{
  background:linear-gradient(180deg,
    rgba(255,215,0,.42) 0%,
    rgba(255,215,0,.23) 28%,
    rgba(255,215,0,.09) 49%,
    #15151d 72%,
    #111118 100%) !important;
  border-color:rgba(255,215,0,.28) !important;
}

/* Та же цветовая схема на карточках содержимого кейса. */
.item-card.rarity-goluboy{
  background:linear-gradient(180deg,rgba(117,189,236,.34) 0%,rgba(117,189,236,.16) 44%,#14141c 73%) !important;
}
.item-card.rarity-blue{
  background:linear-gradient(180deg,rgba(75,105,255,.35) 0%,rgba(75,105,255,.16) 44%,#14141c 73%) !important;
}
.item-card.rarity-purple{
  background:linear-gradient(180deg,rgba(168,85,247,.35) 0%,rgba(168,85,247,.16) 44%,#14141c 73%) !important;
}
.item-card.rarity-pink{
  background:linear-gradient(180deg,rgba(255,20,147,.35) 0%,rgba(255,20,147,.16) 44%,#14141c 73%) !important;
}
.item-card.rarity-red{
  background:linear-gradient(180deg,rgba(235,75,75,.36) 0%,rgba(235,75,75,.16) 44%,#14141c 73%) !important;
}
.item-card.rarity-gold{
  background:linear-gradient(180deg,rgba(255,215,0,.34) 0%,rgba(255,215,0,.15) 44%,#14141c 73%) !important;
}

/* Более дорогой объём сверху каждой ячейки. */
.tape-item::after,
.item-card::after{
  content:"" !important;
  display:block !important;
  position:absolute;
  inset:0;
  pointer-events:none;
  z-index:1;
  border-radius:inherit;
  background:
    linear-gradient(180deg,rgba(255,255,255,.055),transparent 20%,transparent 78%,rgba(0,0,0,.13)),
    radial-gradient(ellipse 72% 44% at 50% 12%,rgba(255,255,255,.045),transparent 70%);
}

/* Выигравшая карточка после остановки остаётся чуть выше остальных. */
.tape-item.aw-winner-focus{
  z-index:30 !important;
  transform:translateY(-12px) scale(1.045) !important;
  border-color:rgba(255,255,255,.22) !important;
  box-shadow:
    0 22px 42px rgba(0,0,0,.46),
    0 0 28px rgba(255,255,255,.055),
    inset 0 1px rgba(255,255,255,.08) !important;
  transition:
    transform .48s cubic-bezier(.18,1,.3,1),
    box-shadow .48s ease,
    border-color .48s ease !important;
}

/* Картинка именно выпавшего предмета немного поднимается ещё внутри карты. */
.tape-item.aw-winner-focus img.item-skin{
  transform:translateY(-7px) scale(1.045) !important;
  filter:
    drop-shadow(0 18px 25px rgba(0,0,0,.72))
    drop-shadow(0 0 16px rgba(255,255,255,.07)) !important;
  transition:transform .5s cubic-bezier(.18,1,.3,1),filter .5s ease !important;
}

/* Световая "фиксация" результата под победной картой. */
.tape-item.aw-winner-focus::before{
  width:74px !important;
  height:4px !important;
  box-shadow:
    0 0 12px currentColor,
    0 0 26px currentColor !important;
  animation:awWinnerBarPulse 1.35s ease-in-out infinite alternate;
}
@keyframes awWinnerBarPulse{
  from{opacity:.65;transform:translateX(-50%) scaleX(.82)}
  to{opacity:1;transform:translateX(-50%) scaleX(1.08)}
}

/* Небольшой вход после остановки. */
.tape-item.aw-winner-pop{
  animation:awWinnerPop .58s cubic-bezier(.16,1,.3,1) both;
}
@keyframes awWinnerPop{
  0%{transform:translateY(0) scale(.96);filter:brightness(.84)}
  58%{transform:translateY(-16px) scale(1.065);filter:brightness(1.1)}
  100%{transform:translateY(-12px) scale(1.045);filter:brightness(1)}
}

/* Multi roulette: winner remains raised as well. */
.mini-roulette .tape-item.aw-winner-focus{
  transform:translateY(-8px) scale(1.035) !important;
}
.mini-roulette .tape-item.aw-winner-focus img.item-skin{
  transform:translateY(-5px) scale(1.035) !important;
}

/* Старые большие result cards — на случай если где-то используются. */
.win-showcase.rarity-goluboy,
.multi-win-card.rarity-goluboy{
  background:linear-gradient(180deg,rgba(117,189,236,.38) 0%,rgba(117,189,236,.16) 48%,#13131b 74%) !important;
}
.win-showcase.rarity-blue,
.multi-win-card.rarity-blue{
  background:linear-gradient(180deg,rgba(75,105,255,.39) 0%,rgba(75,105,255,.16) 48%,#13131b 74%) !important;
}
.win-showcase.rarity-purple,
.multi-win-card.rarity-purple{
  background:linear-gradient(180deg,rgba(168,85,247,.39) 0%,rgba(168,85,247,.16) 48%,#13131b 74%) !important;
}
.win-showcase.rarity-pink,
.multi-win-card.rarity-pink{
  background:linear-gradient(180deg,rgba(255,20,147,.39) 0%,rgba(255,20,147,.16) 48%,#13131b 74%) !important;
}
.win-showcase.rarity-red,
.multi-win-card.rarity-red{
  background:linear-gradient(180deg,rgba(235,75,75,.40) 0%,rgba(235,75,75,.17) 48%,#13131b 74%) !important;
}
.win-showcase.rarity-gold,
.multi-win-card.rarity-gold{
  background:linear-gradient(180deg,rgba(255,215,0,.38) 0%,rgba(255,215,0,.16) 48%,#13131b 74%) !important;
}

.win-showcase-img{
  transform:translateY(-8px) !important;
}

/* Телефон: подъём чуть меньше, чтобы карточка не залезала в указатель. */
@media(max-width:720px){
  .tape-item.aw-winner-focus{
    transform:translateY(-8px) scale(1.035) !important;
  }
  .tape-item.aw-winner-focus img.item-skin{
    transform:translateY(-5px) scale(1.035) !important;
  }
  .mini-roulette .tape-item.aw-winner-focus{
    transform:translateY(-6px) scale(1.025) !important;
  }
  .mini-roulette .tape-item.aw-winner-focus img.item-skin{
    transform:translateY(-4px) scale(1.025) !important;
  }
}



/* V6 — winner stays exactly in place */
.tape-item.aw-winner-focus,
.mini-roulette .tape-item.aw-winner-focus{
  transform:none !important;
}
.tape-item.aw-winner-focus img.item-skin,
.mini-roulette .tape-item.aw-winner-focus img.item-skin{
  transform:none !important;
}
.tape-item.aw-winner-pop{
  animation:none !important;
}
.win-showcase-img{
  transform:none !important;
}
@media(max-width:720px){
  .tape-item.aw-winner-focus,
  .mini-roulette .tape-item.aw-winner-focus,
  .tape-item.aw-winner-focus img.item-skin,
  .mini-roulette .tape-item.aw-winner-focus img.item-skin{
    transform:none !important;
  }
}



/* =====================================================================
   V7 — MOBILE POLISH + MORE PREMIUM SCREEN FX
   ===================================================================== */

/* ---------- GLOBAL EXTRA DEPTH ---------- */
.case-view-wrapper,
.case-contents{
  position:relative;
  z-index:2;
}
.aw-screen-fx{
  position:fixed;
  inset:0;
  z-index:0;
  pointer-events:none;
  overflow:hidden;
}
.aw-screen-orb{
  position:absolute;
  border-radius:50%;
  filter:blur(46px);
  opacity:.10;
  will-change:transform,opacity;
}
.aw-screen-orb.o1{
  width:260px;height:260px;left:-80px;top:16%;
  background:#ff3555;
  animation:awOrbOne 11s ease-in-out infinite alternate;
}
.aw-screen-orb.o2{
  width:300px;height:300px;right:-110px;top:38%;
  background:#7d1230;
  animation:awOrbTwo 13s ease-in-out infinite alternate;
}
.aw-screen-orb.o3{
  width:220px;height:220px;left:42%;top:72%;
  background:#ff2449;
  opacity:.05;
  animation:awOrbThree 15s ease-in-out infinite alternate;
}
@keyframes awOrbOne{to{transform:translate3d(70px,55px,0) scale(1.12);opacity:.14}}
@keyframes awOrbTwo{to{transform:translate3d(-65px,-45px,0) scale(.92);opacity:.13}}
@keyframes awOrbThree{to{transform:translate3d(45px,-70px,0) scale(1.18);opacity:.08}}

.aw-screen-line{
  position:absolute;
  height:1px;
  width:220px;
  opacity:.11;
  background:linear-gradient(90deg,transparent,#ff3c5b,transparent);
  box-shadow:0 0 10px rgba(255,60,91,.28);
  animation:awLineDrift var(--ld,8s) ease-in-out infinite alternate;
}
@keyframes awLineDrift{
  from{transform:translateX(-30px);opacity:.04}
  to{transform:translateX(60px);opacity:.15}
}

/* ---------- CASE HEADER DETAILS ---------- */
.case-header::after{
  content:"";
  position:absolute;
  left:62px;
  right:62px;
  bottom:-10px;
  height:1px;
  background:linear-gradient(90deg,transparent,rgba(255,255,255,.06),transparent);
}
.case-title::after{
  content:"";
  display:inline-block;
  width:6px;height:6px;
  margin-left:10px;
  border-radius:50%;
  vertical-align:middle;
  background:#ff3856;
  box-shadow:0 0 10px rgba(255,56,86,.7);
  animation:awTitleDot 1.6s ease-in-out infinite alternate;
}
@keyframes awTitleDot{to{opacity:.35;transform:scale(.75)}}

/* ---------- ROULETTE EXTRA HUD ---------- */
.aw-case-hud-label{
  position:absolute;
  z-index:7;
  pointer-events:none;
  font-size:7px;
  letter-spacing:1.7px;
  font-weight:900;
  color:rgba(255,255,255,.18);
  text-transform:uppercase;
}
.aw-case-hud-label.tl{left:18px;top:14px}
.aw-case-hud-label.tr{right:18px;top:14px}
.aw-case-hud-label.bl{left:18px;bottom:14px}
.aw-case-hud-label.br{right:18px;bottom:14px}

.aw-corner-bracket{
  position:absolute;
  z-index:7;
  width:26px;height:26px;
  opacity:.24;
  pointer-events:none;
}
.aw-corner-bracket.tl{left:10px;top:10px;border-left:1px solid #ff3a58;border-top:1px solid #ff3a58}
.aw-corner-bracket.tr{right:10px;top:10px;border-right:1px solid #ff3a58;border-top:1px solid #ff3a58}
.aw-corner-bracket.bl{left:10px;bottom:10px;border-left:1px solid #ff3a58;border-bottom:1px solid #ff3a58}
.aw-corner-bracket.br{right:10px;bottom:10px;border-right:1px solid #ff3a58;border-bottom:1px solid #ff3a58}

.case-wrapper.aw-spinning .aw-corner-bracket{
  opacity:.55;
  animation:awBracketPulse .65s ease-in-out infinite alternate;
}
@keyframes awBracketPulse{to{filter:brightness(1.7);opacity:.9}}

/* moving tiny scanner nodes */
.aw-scan-node{
  position:absolute;
  z-index:6;
  width:5px;height:5px;
  border-radius:50%;
  background:#ff3b59;
  box-shadow:0 0 8px rgba(255,59,89,.65);
  pointer-events:none;
  opacity:.22;
}
.aw-scan-node.n1{left:9%;top:18%;animation:awNodeFloat1 4.8s ease-in-out infinite alternate}
.aw-scan-node.n2{right:8%;top:68%;animation:awNodeFloat2 5.7s ease-in-out infinite alternate}
@keyframes awNodeFloat1{to{transform:translate(22px,9px);opacity:.5}}
@keyframes awNodeFloat2{to{transform:translate(-18px,-11px);opacity:.46}}

/* ---------- CONTROL PANEL ---------- */
.controls-row{
  position:relative;
  z-index:3;
  padding:10px !important;
  border:1px solid rgba(255,255,255,.055);
  border-radius:18px;
  background:
    linear-gradient(180deg,rgba(255,255,255,.022),transparent 45%),
    rgba(12,12,18,.76);
  box-shadow:
    0 18px 42px rgba(0,0,0,.24),
    inset 0 1px 0 rgba(255,255,255,.02);
  backdrop-filter:blur(10px);
  -webkit-backdrop-filter:blur(10px);
}
.controls-row::before{
  content:"";
  position:absolute;
  left:18px;right:18px;top:0;height:1px;
  background:linear-gradient(90deg,transparent,rgba(255,60,88,.35),transparent);
}
.controls-row::after{
  content:"";
  position:absolute;
  width:7px;height:7px;
  left:13px;top:13px;
  border-radius:50%;
  background:#ff3b59;
  box-shadow:0 0 9px rgba(255,59,89,.5);
  opacity:.45;
}

/* ---------- MOBILE BUTTONS: EXACTLY SAME SIZE ---------- */
@media(max-width:720px){
  .controls-row{
    display:grid !important;
    grid-template-columns:minmax(0,1fr) minmax(0,1fr) !important;
    gap:8px !important;
    padding:10px !important;
    border-radius:16px !important;
    margin:14px 0 0 !important;
  }

  .count-select{
    grid-column:1/-1 !important;
    width:100% !important;
    min-height:52px !important;
    margin:0 !important;
    border-radius:13px !important;
  }

  .spin-btn,
  .fast-btn.fast-toggle-btn{
    grid-column:auto !important;
    width:100% !important;
    max-width:none !important;
    min-width:0 !important;
    min-height:58px !important;
    height:58px !important;
    margin:0 !important;
    padding:0 12px !important;
    border-radius:14px !important;
    box-sizing:border-box !important;
  }

  .spin-btn{
    display:flex !important;
    align-items:center !important;
    justify-content:center !important;
    gap:7px !important;
    font-size:11.5px !important;
    line-height:1 !important;
  }

  .fast-btn.fast-toggle-btn{
    display:flex !important;
    align-items:center !important;
    justify-content:space-between !important;
    gap:8px !important;
  }

  .fast-toggle-label{
    flex:1 1 auto !important;
    min-width:0 !important;
    display:flex !important;
    align-items:center !important;
    justify-content:flex-start !important;
    gap:7px !important;
    font-size:10.8px !important;
    line-height:1 !important;
    white-space:nowrap !important;
  }
  .fast-toggle-label > span:last-child::after{
    display:none !important;
  }

  .fast-switch{
    flex:0 0 50px !important;
    width:50px !important;
    height:28px !important;
    margin-left:auto !important;
  }
  .fast-switch-knob{
    width:18px !important;
    height:18px !important;
    top:4px !important;
    left:4px !important;
  }
  .fast-btn.fast-active .fast-switch-knob{
    transform:translateX(22px) scale(1.03) !important;
  }

  /* Buttons do not visually overpower each other */
  .spin-btn,
  .fast-btn.fast-toggle-btn{
    box-shadow:
      0 10px 24px rgba(0,0,0,.26),
      inset 0 1px 0 rgba(255,255,255,.035) !important;
  }

  .spin-btn{
    background:
      linear-gradient(180deg,rgba(255,255,255,.07),transparent 42%),
      linear-gradient(105deg,#c91c3b,#f83351 50%,#95112c) !important;
  }
  .fast-btn.fast-toggle-btn{
    background:
      linear-gradient(180deg,rgba(255,255,255,.026),transparent 44%),
      linear-gradient(105deg,#15151d,#101016) !important;
  }

  /* even inner alignment */
  .spin-btn svg{
    width:16px !important;
    height:16px !important;
    flex:0 0 auto !important;
  }

  /* mobile header and content cleaner */
  .case-header::after{
    left:48px;right:48px;bottom:-8px;
  }
  .case-title::after{
    width:5px;height:5px;margin-left:7px;
  }

  .case-wrapper{
    margin-top:4px;
  }
  .aw-case-hud-label{
    font-size:6px;
    letter-spacing:1.1px;
  }
  .aw-case-hud-label.tl{left:12px;top:9px}
  .aw-case-hud-label.tr{right:12px;top:9px}
  .aw-case-hud-label.bl{left:12px;bottom:9px}
  .aw-case-hud-label.br{right:12px;bottom:9px}

  .aw-corner-bracket{
    width:20px;height:20px;
  }

  /* make result action buttons also aligned */
  .roulette-inline-actions{
    display:grid !important;
    grid-template-columns:1fr 1fr !important;
    width:100% !important;
    max-width:none !important;
    gap:8px !important;
    margin-top:12px !important;
  }
  .btn-sell-compact,
  .btn-retry-compact{
    width:100% !important;
    min-width:0 !important;
    min-height:50px !important;
    margin:0 !important;
    padding:0 10px !important;
    border-radius:13px !important;
    font-size:10.8px !important;
  }

  /* content cards gain a bit more breathing room */
  .items-grid{
    gap:9px !important;
  }
  .item-card{
    padding-top:12px !important;
    box-shadow:
      0 12px 28px rgba(0,0,0,.24),
      inset 0 1px rgba(255,255,255,.018) !important;
  }

  /* screen FX toned down on phone */
  .aw-screen-orb{filter:blur(58px);opacity:.055}
  .aw-screen-line:nth-child(n+4){display:none !important}
}

/* Narrow mobile */
@media(max-width:420px){
  .controls-row{
    gap:7px !important;
    padding:8px !important;
  }
  .spin-btn,
  .fast-btn.fast-toggle-btn{
    min-height:54px !important;
    height:54px !important;
    padding:0 9px !important;
  }
  .spin-btn{font-size:10.5px !important}
  .fast-toggle-label{font-size:10px !important}
  .fast-switch{
    flex-basis:46px !important;
    width:46px !important;
    height:27px !important;
  }
  .fast-switch-knob{
    width:17px !important;
    height:17px !important;
  }
  .fast-btn.fast-active .fast-switch-knob{
    transform:translateX(20px) scale(1.03) !important;
  }
}

/* ---------- DESKTOP EXTRA POLISH ---------- */
@media(min-width:721px){
  .controls-row{
    width:max-content;
    max-width:100%;
    margin-left:auto !important;
    margin-right:auto !important;
  }
  .spin-btn,
  .fast-btn.fast-toggle-btn{
    min-height:58px !important;
  }
}

/* ---------- RESULT / CONTENT ENTRANCE ---------- */
.item-card.aw-reveal{
  animation:awCardReveal .48s cubic-bezier(.16,1,.3,1) both;
}
@keyframes awCardReveal{
  from{opacity:0;transform:translateY(12px) scale(.985)}
  to{opacity:1;transform:translateY(0) scale(1)}
}

.aw-soft-flash{
  position:fixed;
  inset:0;
  z-index:999;
  pointer-events:none;
  background:radial-gradient(circle at 50% 45%,rgba(255,70,95,.10),transparent 38%);
  opacity:0;
  animation:awSoftFlash .6s ease-out forwards;
}
@keyframes awSoftFlash{
  0%{opacity:0}
  24%{opacity:1}
  100%{opacity:0}
}
</style>

<style id="aw-freecase-native">
/* =====================================================================
   FREE CASE · статус / приз / условия — единый выровненный блок (Standoff)
   Палитра страницы: фон #0a0a0f · панели #111118/#171720 · красный #ff334f · янтарь #ffb15c · золото #f1bf5a
   ===================================================================== */
#inlineResultArea:not(:empty){display:flex!important;flex-direction:column;align-items:stretch;gap:16px;width:100%;max-width:760px;margin:26px auto 40px}

/* статус */
.aw-fc-native-status{align-self:center;display:inline-flex;align-items:center;justify-content:center;gap:10px;max-width:100%;padding:10px 20px;
  border:1px solid rgba(255,177,92,.34);border-radius:999px;background:linear-gradient(180deg,rgba(255,177,92,.14),rgba(255,177,92,.05)),#14110f;
  color:#ffbd7b;font-size:12px;font-weight:900;letter-spacing:.09em;line-height:1.3;text-align:center;text-transform:uppercase;
  box-shadow:0 10px 26px rgba(0,0,0,.28),inset 0 1px rgba(255,255,255,.04)}
.aw-fc-native-status i{flex:0 0 8px;width:8px;height:8px;border-radius:50%;background:#ffb15c;box-shadow:0 0 10px rgba(255,177,92,.8);animation:awFcDot 1.8s ease-in-out infinite}
.aw-fc-native-status.is-done{border-color:rgba(57,230,156,.38);background:linear-gradient(180deg,rgba(57,230,156,.13),rgba(57,230,156,.04)),#0e1512;color:#5ff0b2}
.aw-fc-native-status.is-done i{background:#39e69c;box-shadow:0 0 10px rgba(57,230,156,.8);animation:none}
@keyframes awFcDot{0%,100%{opacity:.45;transform:scale(.8)}50%{opacity:1;transform:scale(1.15)}}

/* карточка выпавшего предмета */
.aw-fc-native-persist{--rc:#ffb15c;position:relative;overflow:hidden;display:flex;align-items:center;justify-content:flex-start;gap:18px;width:100%;max-width:none;margin:0;padding:16px 22px 16px 24px;box-sizing:border-box;
  border:1px solid rgba(255,255,255,.07);border-radius:20px;text-align:left;
  background:linear-gradient(100deg,rgba(255,177,92,.13) 0%,transparent 58%),linear-gradient(180deg,#171720,#111118);
  box-shadow:0 18px 44px rgba(0,0,0,.34),inset 0 1px rgba(255,255,255,.03)}
.aw-fc-native-persist:before{content:"";position:absolute;left:0;top:14px;bottom:14px;width:4px;border-radius:0 4px 4px 0;background:var(--rc);box-shadow:0 0 14px var(--rc)}
.aw-fc-native-persist.rarity-gold{--rc:#ffd700}.aw-fc-native-persist.rarity-red{--rc:#eb4b4b}.aw-fc-native-persist.rarity-pink{--rc:#ff1493}
.aw-fc-native-persist.rarity-purple{--rc:#a855f7}.aw-fc-native-persist.rarity-blue{--rc:#4b69ff}.aw-fc-native-persist.rarity-goluboy{--rc:#75bdec}
.aw-fc-native-persist .fc-thumb{position:relative;flex:0 0 96px;width:96px;height:88px;display:grid;place-items:center;border-radius:16px;
  background:radial-gradient(circle at 50% 45%,color-mix(in srgb,var(--rc) 30%,transparent),transparent 72%),#0e0e14;border:1px solid rgba(255,255,255,.06)}
.aw-fc-native-persist img{width:88px;height:78px;object-fit:contain;filter:drop-shadow(0 8px 14px rgba(0,0,0,.6))}
.aw-fc-native-persist .fc-info{flex:1;min-width:0;display:flex;flex-direction:column;align-items:flex-start;gap:5px}
.aw-fc-native-persist small{display:block;font-size:10.5px;font-weight:900;letter-spacing:.16em;color:#ffb15c}
.aw-fc-native-persist b{display:block;max-width:100%;font-size:17px;font-weight:800;line-height:1.3;color:#fff;overflow-wrap:anywhere}
.aw-fc-native-persist .fc-price{display:inline-flex;align-items:center;gap:5px;padding:5px 12px;border-radius:999px;background:rgba(241,191,90,.1);border:1px solid rgba(241,191,90,.25);color:#f1bf5a;font-size:13px;font-weight:800}
.aw-fc-native-persist .fc-price svg{width:15px;height:15px}
.aw-fc-native-persist span.fc-note{display:block;margin-top:0;font-size:12px;font-weight:600;color:#7d8193}

/* карточка условий */
.aw-fc-native-conditions{width:100%;max-width:none;margin:0;padding:22px 24px;box-sizing:border-box;border:1px solid rgba(255,255,255,.07);border-radius:22px;text-align:left;color:#f5f5f7;
  background:linear-gradient(180deg,rgba(255,255,255,.025),transparent 40%),#111118;box-shadow:0 20px 50px rgba(0,0,0,.36),inset 0 1px rgba(255,255,255,.03);position:relative;overflow:hidden}
.aw-fc-native-conditions:before{content:"";position:absolute;left:24px;right:24px;top:0;height:1px;background:linear-gradient(90deg,transparent,rgba(255,57,86,.5),rgba(255,177,92,.3),transparent)}
.aw-fc-native-conditions .fc-head{display:flex;align-items:center;justify-content:space-between;gap:14px}
.aw-fc-native-conditions .fc-title{display:flex;align-items:center;gap:13px;min-width:0}
.aw-fc-native-conditions .fc-ico{flex:0 0 44px;width:44px;height:44px;display:grid;place-items:center;border-radius:14px;color:#ff5870;
  background:radial-gradient(circle at 50% 0,rgba(255,61,91,.2),transparent 70%),#1a1a22;border:1px solid rgba(255,70,98,.22)}
.aw-fc-native-conditions .fc-ico svg{width:22px;height:22px}
.aw-fc-native-conditions .fc-title b{display:block;font-size:16px;font-weight:800;line-height:1.25;color:#fff}
.aw-fc-native-conditions .fc-title small{display:block;margin-top:2px;font-size:12px;font-weight:600;line-height:1.3;color:#7d8193}
.aw-fc-native-conditions .fc-counter{flex:0 0 auto;display:inline-flex;align-items:baseline;gap:4px;padding:8px 15px;border-radius:999px;background:#1a1a22;border:1px solid rgba(255,255,255,.08);
  color:#fff;font-size:17px;font-weight:900;white-space:nowrap}
.aw-fc-native-conditions .fc-counter span{color:#7d8193;font-size:14px}
.aw-fc-native-conditions .fc-track{display:flex;gap:6px;height:10px;margin:20px 0 14px;background:none;border-radius:0;overflow:visible}
.aw-fc-native-conditions .fc-track i{display:block;flex:1;height:100%;border-radius:99px;background:#22222c}
.aw-fc-native-conditions .fc-track i.on{background:linear-gradient(90deg,#ffb15c,#ff5b59);box-shadow:0 0 12px rgba(255,91,89,.4)}
.aw-fc-native-conditions .fc-track.is-bar{gap:0;background:#22222c;border-radius:99px;overflow:hidden}
.aw-fc-native-conditions .fc-track.is-bar i{flex:none}
.aw-fc-native-conditions .fc-hint{margin:0 0 16px;font-size:13px;line-height:1.5;color:#9a9eb0}
.aw-fc-native-conditions .fc-hint b{color:#ffb15c}
.aw-fc-native-conditions .fc-ref{display:flex;align-items:stretch;gap:10px;margin-top:4px}
.aw-fc-native-conditions .fc-input{flex:1;min-width:0;display:flex;align-items:center;gap:10px;height:50px;padding:0 15px;border:1px solid rgba(255,255,255,.08);border-radius:14px;background:#0c0c12;color:#7d8193}
.aw-fc-native-conditions .fc-input svg{flex:0 0 18px;width:18px;height:18px}
.aw-fc-native-conditions .fc-input input{flex:1;min-width:0;width:100%;padding:0;border:0;outline:0;background:transparent;color:#e8e8ee;font-size:14px;font-weight:600;font-family:inherit;text-overflow:ellipsis}
.aw-fc-native-conditions .fc-copy{position:relative;overflow:hidden;flex:0 0 auto;min-width:196px;height:50px;padding:0 22px;border:1px solid rgba(255,255,255,.1);border-radius:14px;cursor:pointer;color:#fff;
  background:linear-gradient(180deg,rgba(255,255,255,.1),transparent 42%),linear-gradient(105deg,#a3172f,#ef3150 50%,#b41937);font-size:13px;font-weight:900;font-family:inherit;letter-spacing:.05em;white-space:nowrap;
  box-shadow:0 12px 26px rgba(176,22,53,.3),inset 0 1px rgba(255,255,255,.1);transition:transform .18s,filter .18s,box-shadow .18s}
.aw-fc-native-conditions .fc-copy:hover{transform:translateY(-2px);filter:brightness(1.08);box-shadow:0 16px 32px rgba(191,25,58,.38)}
.aw-fc-native-conditions .fc-copy:active{transform:scale(.98)}
.aw-fc-native-conditions .fc-copy.is-copied{background:linear-gradient(105deg,#169d6c,#35dda0 50%,#158a60);box-shadow:0 12px 26px rgba(22,157,108,.3)}
.aw-fc-native-conditions .fc-count{display:flex;align-items:center;justify-content:center;gap:6px;margin-top:18px;padding-top:14px;border-top:1px dashed rgba(255,255,255,.09);font-size:12px;font-weight:600;color:#7d8193;text-align:center}
.aw-fc-native-conditions .fc-count b{color:#ffb15c;font-size:13px}
.aw-fc-native-conditions.is-done{border-color:rgba(57,230,156,.28)}
.aw-fc-native-conditions .fc-done{display:flex;align-items:center;gap:14px}
.aw-fc-native-conditions.is-done .fc-ico{color:#39e69c;background:radial-gradient(circle at 50% 0,rgba(57,230,156,.2),transparent 70%),#10201a;border-color:rgba(57,230,156,.3)}

#inlineResultArea:not(:has(*)){display:none!important;margin:0!important}

@media(max-width:720px){
  #inlineResultArea:not(:empty){gap:12px;margin:18px auto 28px;max-width:100%}
  .aw-fc-native-status{width:100%;padding:10px 14px;font-size:11px;letter-spacing:.06em}
  .aw-fc-native-persist{gap:14px;padding:14px 16px 14px 20px;border-radius:18px}
  .aw-fc-native-persist .fc-thumb{flex-basis:76px;width:76px;height:70px;border-radius:14px}
  .aw-fc-native-persist img{width:68px;height:62px}
  .aw-fc-native-persist b{font-size:15px}
  .aw-fc-native-conditions{padding:16px;border-radius:18px}
  .aw-fc-native-conditions:before{left:16px;right:16px}
  .aw-fc-native-conditions .fc-ico{flex-basis:38px;width:38px;height:38px;border-radius:12px}
  .aw-fc-native-conditions .fc-title b{font-size:14.5px}
  .aw-fc-native-conditions .fc-title small{font-size:11px}
  .aw-fc-native-conditions .fc-counter{padding:6px 12px;font-size:15px}
  .aw-fc-native-conditions .fc-track{margin:16px 0 12px}
  .aw-fc-native-conditions .fc-ref{flex-direction:column;gap:9px}
  .aw-fc-native-conditions .fc-input{height:48px}
  .aw-fc-native-conditions .fc-input input{font-size:13px}
  .aw-fc-native-conditions .fc-copy{width:100%;min-width:0;height:52px}
}
@media(max-width:360px){.aw-fc-native-conditions .fc-title small{display:none}}
</style>

<style id="aurawin-case-v8-premium-actions">
/* V8: premium buttons/actions + item image effects. Logic untouched. */
.controls-row.aw-controls-hidden{display:none!important}

.controls-row{
  gap:10px!important;padding:11px!important;border-radius:17px!important;
  background:linear-gradient(180deg,rgba(255,255,255,.028),transparent 42%),rgba(10,10,15,.86)!important;
  border:1px solid rgba(255,255,255,.07)!important;
  box-shadow:0 20px 48px rgba(0,0,0,.28),inset 0 1px rgba(255,255,255,.026)!important;
  overflow:hidden
}
.controls-row::before{left:20px!important;right:20px!important;background:linear-gradient(90deg,transparent,rgba(255,57,86,.42),rgba(240,180,93,.22),transparent)!important}
.controls-row::after{width:5px!important;height:5px!important;animation:v8DockDot 2.3s ease-in-out infinite}
@keyframes v8DockDot{0%,100%{opacity:.25;box-shadow:0 0 5px rgba(255,59,89,.3)}50%{opacity:.9;box-shadow:0 0 13px rgba(255,59,89,.75)}}

.count-select{
  margin-left:0!important;padding:5px!important;gap:3px;border-radius:13px!important;
  background:linear-gradient(180deg,rgba(255,255,255,.025),transparent),#13131a!important;
  border:1px solid rgba(255,255,255,.07)!important;box-shadow:inset 0 1px rgba(255,255,255,.02)
}
.count-select button{
  position:relative;min-width:48px;height:46px;padding:0 14px!important;border-radius:10px!important;
  color:#777b8b!important;background:transparent!important;overflow:hidden;
  transition:color .18s,background .18s,transform .18s,box-shadow .18s!important
}
.count-select button::after{
  content:"";position:absolute;left:18%;right:18%;bottom:4px;height:2px;border-radius:99px;
  background:linear-gradient(90deg,transparent,#ff3b59,transparent);opacity:0;transform:scaleX(.3);transition:.2s
}
.count-select button:hover{color:#fff!important;background:rgba(255,255,255,.035)!important;transform:translateY(-1px)}
.count-select button.active{
  color:#fff!important;background:radial-gradient(circle at 50% 0,rgba(255,61,91,.16),transparent 65%),#1a1a22!important;
  box-shadow:inset 0 0 0 1px rgba(255,70,98,.10),0 5px 14px rgba(0,0,0,.18)!important
}
.count-select button.active::after{opacity:1;transform:scaleX(1)}

.spin-btn{
  position:relative!important;overflow:hidden!important;min-height:58px!important;padding:0 30px!important;
  border-radius:14px!important;border:1px solid rgba(255,255,255,.10)!important;color:#fff!important;
  font-weight:850!important;letter-spacing:.55px!important;
  background:linear-gradient(180deg,rgba(255,255,255,.10),transparent 42%),linear-gradient(105deg,#9f1731,#ef3150 48%,#b41937)!important;
  box-shadow:0 12px 26px rgba(176,22,53,.27),inset 0 1px rgba(255,255,255,.10)!important
}
.spin-btn::after{
  content:"";position:absolute;top:-50%;bottom:-50%;left:-65px;width:28px;transform:skewX(-22deg);
  background:linear-gradient(90deg,transparent,rgba(255,255,255,.34),transparent);animation:v8OpenSheen 4.2s ease-in-out infinite;pointer-events:none
}
@keyframes v8OpenSheen{0%,68%{left:-65px;opacity:0}73%{opacity:.85}88%{left:calc(100% + 65px);opacity:0}100%{opacity:0}}
.spin-btn:hover:not(:disabled){transform:translateY(-2px)!important;filter:brightness(1.08)!important;box-shadow:0 16px 34px rgba(191,25,58,.34),0 0 24px rgba(255,51,82,.10)!important}
.spin-btn:active:not(:disabled){transform:scale(.985)!important}
.spin-btn.free-spin-btn{background:linear-gradient(180deg,rgba(255,255,255,.10),transparent 42%),linear-gradient(105deg,#169d6c,#35dda0 50%,#158a60)!important;color:#fff!important}

.fast-btn.fast-toggle-btn{
  min-height:58px!important;border-radius:14px!important;border:1px solid rgba(255,255,255,.075)!important;
  background:linear-gradient(180deg,rgba(255,255,255,.026),transparent 46%),#14141b!important;
  box-shadow:0 10px 24px rgba(0,0,0,.24),inset 0 1px rgba(255,255,255,.025)!important;transition:.2s!important
}
.fast-btn.fast-toggle-btn:hover:not(:disabled){border-color:rgba(255,61,90,.18)!important;background:#181820!important;transform:translateY(-2px)}
.fast-btn.fast-toggle-btn.fast-active{border-color:rgba(255,68,96,.28)!important;background:radial-gradient(circle at 80% 50%,rgba(255,49,78,.12),transparent 45%),#17151b!important;box-shadow:0 10px 26px rgba(0,0,0,.26),0 0 22px rgba(255,48,78,.06)!important}

/* Result panel */
.roulette-inline-actions{
  position:relative;gap:10px!important;max-width:610px!important;padding:8px!important;border-radius:16px!important;
  background:rgba(10,10,15,.74)!important;border:1px solid rgba(255,255,255,.055)!important;
  box-shadow:0 16px 36px rgba(0,0,0,.22),inset 0 1px rgba(255,255,255,.02)!important;overflow:hidden
}
.roulette-inline-actions::before{content:"";position:absolute;left:18px;right:18px;top:0;height:1px;background:linear-gradient(90deg,transparent,rgba(255,57,86,.3),rgba(240,180,93,.24),transparent)}

.btn-retry-compact,.btn-sell-compact,.mini-lane-sell{
  position:relative!important;overflow:hidden!important;isolation:isolate;min-height:52px;border-radius:12px!important;
  font-weight:850!important;letter-spacing:.45px!important;transition:transform .18s,filter .18s,border-color .18s,box-shadow .18s!important
}
.btn-retry-compact{
  color:#e5e6ec!important;background:linear-gradient(180deg,rgba(255,255,255,.035),transparent 45%),#17171f!important;
  border:1px solid rgba(255,255,255,.075)!important;box-shadow:0 8px 18px rgba(0,0,0,.18)!important
}
.btn-retry-compact:hover{color:#fff!important;background:#1b1b24!important;border-color:rgba(255,255,255,.13)!important;transform:translateY(-2px)!important}

.btn-sell-compact{
  color:#211406!important;border:1px solid rgba(255,255,255,.18)!important;
  background:linear-gradient(180deg,rgba(255,255,255,.18),transparent 45%),linear-gradient(105deg,#e99b44,#ffc979 52%,#d98936)!important;
  box-shadow:0 10px 22px rgba(233,155,68,.20),inset 0 1px rgba(255,255,255,.16)!important
}
.btn-sell-compact::after,.mini-lane-sell::after{
  content:"";position:absolute;top:-50%;bottom:-50%;left:-50px;width:22px;transform:skewX(-20deg);
  background:linear-gradient(90deg,transparent,rgba(255,255,255,.42),transparent);pointer-events:none;animation:v8SellSheen 5.6s ease-in-out infinite
}
@keyframes v8SellSheen{0%,72%{left:-50px;opacity:0}77%{opacity:.85}90%{left:calc(100% + 50px);opacity:0}100%{opacity:0}}
.btn-sell-compact:hover:not(:disabled){transform:translateY(-2px)!important;filter:brightness(1.06)!important;box-shadow:0 15px 30px rgba(233,155,68,.27),0 0 20px rgba(255,196,107,.08)!important}

/* Sell all: stronger red identity */
#sellAllBtn{
  color:#fff!important;background:linear-gradient(180deg,rgba(255,255,255,.10),transparent 42%),linear-gradient(105deg,#9b1830,#ed3451 50%,#ac1833)!important;
  border:1px solid rgba(255,255,255,.10)!important;box-shadow:0 11px 26px rgba(180,23,54,.27),inset 0 1px rgba(255,255,255,.09)!important
}
#sellAllBtn::before{
  content:"";position:absolute;width:7px;height:7px;right:12px;top:10px;border-radius:50%;
  background:#ffd17a;box-shadow:0 0 9px rgba(255,209,122,.65);animation:v8SellAllDot 2s ease-in-out infinite
}
@keyframes v8SellAllDot{0%,100%{opacity:.38;transform:scale(.8)}50%{opacity:1;transform:scale(1.1)}}

.mini-lane-sell{
  min-height:44px!important;color:#e3e3e9!important;
  background:linear-gradient(180deg,rgba(255,255,255,.026),transparent),#15151c!important;
  border:1px solid rgba(255,255,255,.075)!important;box-shadow:0 8px 18px rgba(0,0,0,.18)!important
}
.mini-lane-sell:hover:not(:disabled){color:#fff!important;border-color:rgba(240,180,93,.24)!important;background:radial-gradient(circle at 50% 0,rgba(240,180,93,.08),transparent 60%),#191920!important;transform:translateY(-2px)}

.btn-sell-compact:disabled,.mini-lane-sell:disabled,#sellAllBtn:disabled{color:#7d808b!important;background:#17171d!important;border-color:rgba(255,255,255,.045)!important;box-shadow:none!important;opacity:.72!important}
.btn-sell-compact:disabled::after,.mini-lane-sell:disabled::after{display:none!important}

/* Item photos: sheen + hover + glow, but winner NEVER lifts */
.item-card img.item-skin{transition:transform .28s cubic-bezier(.22,1,.36,1),filter .28s!important;will-change:transform}
.item-card:hover img.item-skin{transform:scale(1.055) rotate(-.6deg)!important;filter:drop-shadow(0 12px 20px rgba(0,0,0,.52)) brightness(1.06)!important}
.item-glow{transition:opacity .28s,transform .28s!important}
.item-card:hover .item-glow{opacity:.5!important;transform:translateX(-50%) scale(1.08)!important}
.item-card::after{
  content:""!important;display:block!important;position:absolute;top:-30%;bottom:-30%;left:-38%;width:24%;z-index:4;
  pointer-events:none;transform:skewX(-19deg);background:linear-gradient(90deg,transparent,rgba(255,255,255,.055),transparent);opacity:0
}
.item-card:hover::after{animation:v8ItemSheen .62s ease-out}
@keyframes v8ItemSheen{0%{left:-38%;opacity:0}25%{opacity:.72}100%{left:120%;opacity:0}}

.item-card.aw-v8-idle img.item-skin{animation:v8ItemIdle var(--v8-idle,5.8s) ease-in-out infinite;animation-delay:var(--v8-delay,0s)}
.item-card:hover.aw-v8-idle img.item-skin{animation:none!important}
@keyframes v8ItemIdle{0%,100%{transform:translateY(0)}50%{transform:translateY(-2px)}}

/* hard lock winner position */
.tape-item.aw-winner-focus,.tape-item.aw-winner-pop,.mini-roulette .tape-item.aw-winner-focus,.mini-roulette .tape-item.aw-winner-pop{transform:none!important;animation:none!important}
.tape-item.aw-winner-focus img.item-skin,.tape-item.aw-winner-pop img.item-skin{transform:none!important;animation:none!important}

.aw-v8-action-ripple{
  position:absolute;z-index:20;width:12px;height:12px;border-radius:50%;pointer-events:none;background:rgba(255,255,255,.34);
  transform:translate(-50%,-50%) scale(0);animation:v8Ripple .55s ease-out forwards
}
@keyframes v8Ripple{to{transform:translate(-50%,-50%) scale(18);opacity:0}}

@media(min-width:721px){
  .controls-row{display:flex!important;width:max-content!important;max-width:100%!important;align-items:center!important;justify-content:center!important}
  .controls-row.aw-controls-hidden{display:none!important}
  .count-select{min-height:58px;align-items:center}
  .spin-btn{min-width:220px!important}
  .fast-btn.fast-toggle-btn{min-width:210px!important;padding-left:16px!important;padding-right:14px!important}
  .roulette-inline-actions{display:grid!important;grid-template-columns:minmax(190px,.82fr) minmax(260px,1.18fr)!important;width:min(610px,100%)!important}
}

@media(max-width:720px){
  .controls-row{display:grid!important;grid-template-columns:1fr 1fr!important;gap:8px!important;padding:9px!important;border-radius:15px!important}
  .controls-row.aw-controls-hidden{display:none!important}
  .count-select{grid-column:1/-1!important;width:100%!important;height:50px!important;min-height:50px!important;padding:4px!important;border-radius:12px!important}
  .count-select button{min-width:0!important;height:40px!important;padding:0 4px!important;font-size:12px!important;border-radius:9px!important}
  .spin-btn,.fast-btn.fast-toggle-btn{width:100%!important;height:56px!important;min-height:56px!important;max-width:none!important;min-width:0!important;margin:0!important;border-radius:13px!important}
  .spin-btn{padding:0 10px!important;font-size:11px!important;letter-spacing:.25px!important}
  .fast-btn.fast-toggle-btn{padding:0 10px!important}
  .fast-toggle-label{font-size:10px!important}

  .roulette-inline-actions{display:grid!important;grid-template-columns:1fr!important;width:100%!important;max-width:none!important;gap:7px!important;padding:7px!important;border-radius:14px!important}
  .btn-retry-compact,.btn-sell-compact{width:100%!important;min-width:0!important;min-height:50px!important;height:50px!important;border-radius:11px!important;padding:0 10px!important;font-size:10.5px!important}
  #sellAllBtn{min-height:54px!important;height:54px!important;font-size:11px!important}
  .mini-lane-sell{min-height:41px!important;padding:8px 5px!important;border-radius:10px!important;font-size:9.5px!important}
  .item-card.aw-v8-idle img.item-skin{animation:none!important}
  .item-card:hover img.item-skin{transform:none!important}
}
@media(max-width:420px){
  .spin-btn,.fast-btn.fast-toggle-btn{height:53px!important;min-height:53px!important}
  .count-select{height:48px!important;min-height:48px!important}
  .count-select button{height:38px!important;font-size:11.5px!important}
}
@media(prefers-reduced-motion:reduce){
  .spin-btn::after,.btn-sell-compact::after,.mini-lane-sell::after,#sellAllBtn::before,.controls-row::after,.item-card.aw-v8-idle img.item-skin{animation:none!important}
}
</style>

<style id="aw-freecase-align-fix">
/* Финальное выравнивание блока бесплатного кейса: ставится ПОСЛЕ всех остальных стилей,
   чтобы перебить любые старые правила (#inlineResultArea:not(:empty){display:block} и т.п.). */
#inlineResultArea:not(:empty){
  display:flex!important;flex-direction:column;align-items:stretch;
  gap:16px;width:100%;max-width:760px;margin:26px auto 40px;
}
.aw-fc-native-status{align-self:center}
.aw-fc-native-persist,
.aw-fc-native-conditions{width:100%;box-sizing:border-box;margin:0}
.aw-fc-native-conditions .fc-ref{margin-top:4px}
.aw-fc-native-conditions .fc-count{margin-top:18px}
@media(max-width:720px){
  #inlineResultArea:not(:empty){gap:12px;margin:18px auto 28px;max-width:100%}
}
</style>



<div class="case-hero">

  <div class="case-bg-photo">
    <!-- DEBUG: путь к картинке кейса, подставленной ниже: <?= htmlspecialchars($case['image'] ?? '(пусто)') ?> -->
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
          <span class="case-title-promo-badge">БЕСПЛАТНО</span>
        </h1>
      </div>
      <div style="display:flex; gap:10px;">
        <button class="sound-toggle-btn" id="soundToggleBtn" onclick="toggleSound()" aria-label="Звук">
          <svg id="iconSoundOn" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><path d="M15.54 8.46a5 5 0 0 1 0 7.07"></path><path d="M19.07 4.93a10 10 0 0 1 0 14.14"></path></svg>
          <svg id="iconSoundOff" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:none"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><line x1="23" y1="9" x2="17" y2="15"></line><line x1="17" y1="9" x2="23" y2="15"></line></svg>
        </button>
        <button class="fav-btn" aria-label="В избранное">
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
      <span class="promo-new"><?= number_format($promoPrice, 2, '.', '') ?> <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 27 27" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-credits"><path stroke="none" d="M0 0h24v24H0z" fill="none" /><path d="M3 14a6 2 0 1 0 12 0a6 2 0 1 0 -12 0" /><path d="M3 14v5c0 1.105 2.686 2 6 2s6 -.895 6 -2v-5" /><path d="M9 5a6 2 0 1 0 12 0a6 2 0 1 0 -12 0" /><path d="M9 5v3" /><path d="M18.365 11.656c1.59 -.36 2.635 -.966 2.635 -1.656v-5" /></svg></span>
    </div>
    <?php endif; ?>

    <!-- ОДИНОЧНАЯ РУЛЕТКА -->
    <div class="case-wrapper" id="singleWrapper">
      <div id="rouletteWrapper" class="roulette-wrapper active">
        <div id="tape" class="tape"></div>
      </div>
      <div class="case-wrapper-fade-left"></div>
      <div class="case-wrapper-fade-right"></div>
      <div id="casePreview" class="case-preview">
        <div class="case-hero-glow"></div>
        <img src="<?= htmlspecialchars($case['image']) ?>" alt="<?= htmlspecialchars($case['name']) ?>">
      </div>
      <div class="roulette-pointer-top"></div>
      <div class="roulette-pointer-bottom"></div>
      <div class="roulette-pointer-line"></div>
      <?php if ($is_logged && $notEnoughMoney): ?>
      <div class="balance-warning-row">
        <div class="balance-warning">
          <div class="balance-warning-title">
            <?= number_format($effectivePrice, 2, '.', '') ?> <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 27 27" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-credits"><path stroke="none" d="M0 0h24v24H0z" fill="none" /><path d="M3 14a6 2 0 1 0 12 0a6 2 0 1 0 -12 0" /><path d="M3 14v5c0 1.105 2.686 2 6 2s6 -.895 6 -2v-5" /><path d="M9 5a6 2 0 1 0 12 0a6 2 0 1 0 -12 0" /><path d="M9 5v3" /><path d="M18.365 11.656c1.59 -.36 2.635 -.966 2.635 -1.656v-5" /></svg>  — НЕ ХВАТАЕТ <?= number_format($needMoney, 2, '.', '') ?> <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 27 27" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-credits"><path stroke="none" d="M0 0h24v24H0z" fill="none" /><path d="M3 14a6 2 0 1 0 12 0a6 2 0 1 0 -12 0" /><path d="M3 14v5c0 1.105 2.686 2 6 2s6 -.895 6 -2v-5" /><path d="M9 5a6 2 0 1 0 12 0a6 2 0 1 0 -12 0" /><path d="M9 5v3" /><path d="M18.365 11.656c1.59 -.36 2.635 -.966 2.635 -1.656v-5" /></svg> 
          </div>
          <div class="balance-warning-text">Недостаточно средств для открытия кейса</div>
        </div>
      </div>
      <?php endif; ?>
    </div>

    <!-- МУЛЬТИ РУЛЕТКИ -->
    <div id="multiRouletteContainer"></div>

    <!-- Компактный результат прямо под рулеткой — без больших блоков внизу страницы -->
    <div id="inlineResultArea">
<?php if ($awFcPending): ?><div class="aw-fc-native-status"><i></i>ОЖИДАЕТСЯ ВЫПОЛНЕНИЕ УСЛОВИЙ</div><?php elseif ($awFcCompleted): ?><div class="aw-fc-native-status is-done"><i></i>НАГРАДА ВЫДАНА</div><?php endif; ?>
<?php if (($awFcPending || $awFcCompleted) && $awFcPrize): $awRar = strtolower(preg_replace('/[^a-z0-9_-]/i','',(string)($awFcPrize['rarity'] ?? ''))); $awPrz = (float)($awFcPrize['price'] ?? 0); ?>
 <div class="aw-fc-native-persist<?= $awRar ? ' rarity-'.$awRar : '' ?>"><div class="fc-thumb"><img src="<?=htmlspecialchars($awFcPrize['image'], ENT_QUOTES, 'UTF-8')?>" alt=""></div><div class="fc-info"><small>ТЕБЕ ВЫПАЛО</small><b><?=htmlspecialchars($awFcPrize['name'], ENT_QUOTES, 'UTF-8')?></b><?php if ($awPrz > 0): ?><span class="fc-price"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 27 27" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M3 14a6 2 0 1 0 12 0a6 2 0 1 0 -12 0"/><path d="M3 14v5c0 1.105 2.686 2 6 2s6 -.895 6 -2v-5"/><path d="M9 5a6 2 0 1 0 12 0a6 2 0 1 0 -12 0"/><path d="M9 5v3"/><path d="M18.365 11.656c1.59 -.36 2.635 -.966 2.635 -1.656v-5"/></svg> <?= number_format($awPrz, 0, '.', ' ') ?></span><?php endif; ?></div></div>
<?php endif; ?>
<?php if ($awFcPending): ?><div class="aw-fc-native-conditions" id="awFcConditions" data-count="<?=(int)$awFcState['count']?>" data-required="<?=(int)$awFcState['required']?>" data-url="<?=htmlspecialchars($awFcState['referral_url'], ENT_QUOTES, 'UTF-8')?>"></div><?php elseif ($awFcCompleted): ?><div class="aw-fc-native-conditions is-done"><div class="fc-done"><span class="fc-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span><div class="fc-title"><div><b>Условие выполнено</b><small>Предмет автоматически выдан в твой инвентарь.</small></div></div></div></div><?php endif; ?>
</div>

  </div><!-- /.case-view-wrapper -->

</div><!-- /.case-hero -->

<div class="case-view-wrapper" style="padding:0 30px;">
  <div class="controls-row" id="controlsRow"<?= ($awFcPending || $awFcCompleted) ? ' style="display:none!important"' : '' ?>>
    <?php if ($is_logged): ?>
      <?php if ($hasFreeSpin): ?>
        <!-- Бесплатное открытие по промокоду: без выбора количества —
             токен покрывает ровно одно открытие. После использования
             (см. doSpin) кнопка "Попробовать ещё" перезагрузит страницу,
             и, так как токен уже потрачен на сервере, кейс снова станет
             платным автоматически. -->
        <button class="spin-btn free-spin-btn" id="spinBtn" onclick="doSpin(<?= (int)$case['id'] ?>)">
          <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12v10H4V12"/><path d="M2 7h20v5H2z"/><path d="M12 22V7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg>
          ОТКРЫТЬ БЕСПЛАТНО
        </button>
        <button class="fast-btn fast-toggle-btn" id="fastBtn" type="button" onclick="toggleFast()" aria-pressed="false">
          <span class="fast-toggle-label">
            <svg class="fast-toggle-bolt" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2 4 14h7l-1 8 9-12h-7l1-8z"></path></svg>
            <span>БЫСТРО</span>
          </span>
          <span class="fast-switch" aria-hidden="true"><span class="fast-switch-glow"></span><span class="fast-switch-knob"></span></span>
        </button>
      <?php elseif ($awFcPending || $awFcCompleted): ?>
        
      <?php else: ?>
        <div class="count-select" id="countSelect">
          <button class="active" data-count="1">X1</button>
          <button data-count="2">X2</button>
          <button data-count="3">X3</button>
          <button data-count="4">X4</button>
          <button data-count="5">X5</button>
        </div>

        <?php if (!$notEnoughMoney): ?>
          <button class="spin-btn" id="spinBtn" onclick="doSpin(<?= (int)$case['id'] ?>)">
            ОТКРЫТЬ ЗА <?= number_format($effectivePrice, 2, '.', '') ?> <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 27 27" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-credits"><path stroke="none" d="M0 0h24v24H0z" fill="none" /><path d="M3 14a6 2 0 1 0 12 0a6 2 0 1 0 -12 0" /><path d="M3 14v5c0 1.105 2.686 2 6 2s6 -.895 6 -2v-5" /><path d="M9 5a6 2 0 1 0 12 0a6 2 0 1 0 -12 0" /><path d="M9 5v3" /><path d="M18.365 11.656c1.59 -.36 2.635 -.966 2.635 -1.656v-5" /></svg>
          </button>
          <button class="fast-btn fast-toggle-btn" id="fastBtn" type="button" onclick="toggleFast()" aria-pressed="false">
          <span class="fast-toggle-label">
            <svg class="fast-toggle-bolt" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2 4 14h7l-1 8 9-12h-7l1-8z"></path></svg>
            <span>БЫСТРО</span>
          </span>
          <span class="fast-switch" aria-hidden="true"><span class="fast-switch-glow"></span><span class="fast-switch-knob"></span></span>
        </button>
        <?php else: ?>
          <a href="/deposit.php" class="deposit-btn">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/>
              <path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>
            </svg>
            ПОПОЛНИТЬ БАЛАНС
          </a>
          <button class="fast-btn fast-toggle-btn disabled-fast" type="button" disabled aria-pressed="false">
            <span class="fast-toggle-label">
              <svg class="fast-toggle-bolt" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M13 2 4 14h7l-1 8 9-12h-7l1-8z"></path></svg>
              <span>БЫСТРО</span>
            </span>
            <span class="fast-switch" aria-hidden="true"><span class="fast-switch-glow"></span><span class="fast-switch-knob"></span></span>
          </button>
        <?php endif; ?>
      <?php endif; ?>

    <?php else: ?>
      <div class="auth-required-block">
        <div class="auth-required-banner">
          <span class="auth-required-title">ВЫ НЕ АВТОРИЗОВАНЫ!</span>
          <span class="auth-required-sub">Для открытия кейсов необходимо пройти авторизацию</span>
        </div>
        <a href="#" class="login-btn" data-bs-toggle="modal" data-bs-target="#modalLogin">ВОЙТИ</a>
      </div>
    <?php endif; ?>
  </div>

  <?php if ($awShowCount && !$notEnoughMoney): ?>
  <div id="insufficientFunds">
    <div class="insufficient-banner">
      <div class="insufficient-banner-title" id="insufficientTitle"></div>
      <div class="insufficient-banner-text">Недостаточно средств для открытия кейса</div>
    </div>
    <a href="/deposit.php" class="insufficient-deposit-btn">
      <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/>
        <path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>
      </svg>
      ПОПОЛНИТЬ БАЛАНС
    </a>
  </div>
  <?php endif; ?>

</div>

<div class="case-view-wrapper" style="padding:0 30px;">
  <div id="result"></div>
  <div id="multiResult"></div>
</div>

<div class="case-contents">
  <div class="case-contents-title">Содержимое кейса</div>
  <div class="items-grid" id="itemsGrid">
    <?php foreach ($items as $item):
      $rarity   = $item['rarity'] ?? 'blue';
      $hasPrice = !empty($item['price']);
      $wear     = $item['wear'] ?? null;
    ?>
    <div class="item-card rarity-<?= htmlspecialchars($rarity) ?>">
      <div class="item-chance"><?= number_format((float)($item['chance'] ?? 0), 3) ?>%</div>
      <div class="item-glow"></div>
      <img class="item-bg-logo" src="/media/logo.png" alt="">

      <div class="item-card-price-top<?= $hasPrice ? '' : ' no-price' ?>">
        <svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="10"></circle></svg>
        <?php if ($hasPrice): ?>
          <?= number_format($item['price'], 2, '.', ' ') ?>  <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 27 27" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-credits"><path stroke="none" d="M0 0h24v24H0z" fill="none" /><path d="M3 14a6 2 0 1 0 12 0a6 2 0 1 0 -12 0" /><path d="M3 14v5c0 1.105 2.686 2 6 2s6 -.895 6 -2v-5" /><path d="M9 5a6 2 0 1 0 12 0a6 2 0 1 0 -12 0" /><path d="M9 5v3" /><path d="M18.365 11.656c1.59 -.36 2.635 -.966 2.635 -1.656v-5" /></svg>
        <?php else: ?>
          НЕТ ЦЕНЫ
        <?php endif; ?>
      </div>

      <img class="item-skin" src="<?= htmlspecialchars($item['image']) ?>" alt="<?= htmlspecialchars($item['name']) ?>" loading="lazy">

      <?php if (!empty($wear)): ?>
        <div class="item-card-wear"><?= htmlspecialchars($wear) ?></div>
      <?php endif; ?>

      <div class="item-card-name"><?= stattrak_badge($item['is_stattrak'] ?? 'no') ?><?= htmlspecialchars($item['name']) ?></div>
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
var isFast    = false;

// Токен бесплатного открытия по промокоду (0, если его нет) — передаётся
// первым запросом в doSpin() как ?free_spin_id=..., case/open.php сам
// проверяет владельца/кейс/статус и списывает 0 вместо цены.
var FREE_SPIN_ID = 0;

var SVG_COIN = '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 27 27" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-credits"><path stroke="none" d="M0 0h24v24H0z" fill="none" /><path d="M3 14a6 2 0 1 0 12 0a6 2 0 1 0 -12 0" /><path d="M3 14v5c0 1.105 2.686 2 6 2s6 -.895 6 -2v-5" /><path d="M9 5a6 2 0 1 0 12 0a6 2 0 1 0 -12 0" /><path d="M9 5v3" /><path d="M18.365 11.656c1.59 -.36 2.635 -.966 2.635 -1.656v-5" /></svg>';

var CURRENT_USERNAME  = <?= json_encode($is_logged ? $login : 'Аноним', JSON_UNESCAPED_UNICODE) ?>;
var CURRENT_CASE_NAME  = <?= json_encode($case['name']  ?? 'Кейс', JSON_UNESCAPED_UNICODE) ?>;
var CURRENT_CASE_IMAGE = <?= json_encode($case['image'] ?? '/media/logo.png', JSON_UNESCAPED_UNICODE) ?>;

var soldIds = new Set();

var SVG_RETRY = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/><path d="M16 16h5v5"/></svg>';
var SVG_SELL  = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"/><path d="M12 18V6"/></svg>';
var soundEnabled = (localStorage.getItem('caseSoundEnabled') !== '0');

function applySoundIcon() {
  document.getElementById('iconSoundOn').style.display  = soundEnabled ? '' : 'none';
  document.getElementById('iconSoundOff').style.display = soundEnabled ? 'none' : '';
  document.getElementById('soundToggleBtn').classList.toggle('muted', !soundEnabled);
}
applySoundIcon();

function toggleSound() {
  soundEnabled = !soundEnabled;
  localStorage.setItem('caseSoundEnabled', soundEnabled ? '1' : '0');
  applySoundIcon();
  if (!soundEnabled) stopSpinSound();
}

/* ══════════════════════════════════════════════════════
   ЗВУК ОТКРЫТИЯ КЕЙСА — Web Audio API (без mp3-файлов).

   Тик звучит ровно в момент, когда очередная карточка
   реально проходит под указателем — считаем не по времени
   "на глазок", а по фактическому translateX/translateY ленты
   на каждом кадре (requestAnimationFrame), поэтому звук
   гарантированно совпадает с ячейками на экране. Каждая
   рулетка (в том числе несколько одновременно при массовом
   открытии) отслеживается независимо своим циклом — тики от
   разных лент не путаются и не сбиваются друг с другом.
═══════════════════════════════════════════════════════ */
var SPIN_DUR_FAST = 4.0;   // быстрый режим: полноценный разгон/торможение без резкого пролёта
var SPIN_DUR_SLOW = 8;     // сек

var audioCtx = null;
function ensureAudioCtx() {
  if (!audioCtx) {
    try { audioCtx = new (window.AudioContext || window.webkitAudioContext)(); }
    catch (e) { audioCtx = null; }
  }
  return audioCtx;
}
function playTone(freq, duration, type, vol) {
  if (!soundEnabled) return;
  var ctx = ensureAudioCtx();
  if (!ctx) return;
  try {
    if (ctx.state === 'suspended') ctx.resume();
    var osc  = ctx.createOscillator();
    var gain = ctx.createGain();
    osc.type = type || 'sine';
    osc.frequency.value = freq;
    // мягкая атака + плавный спад — без резкого "щелчка на всю громкость"
    gain.gain.setValueAtTime(0.0001, ctx.currentTime);
    gain.gain.exponentialRampToValueAtTime(vol || 0.06, ctx.currentTime + 0.008);
    gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + duration);
    osc.connect(gain);
    gain.connect(ctx.destination);
    osc.start();
    osc.stop(ctx.currentTime + duration);
  } catch (e) {}
}
function sfxOpenStart() { playTone(420, 0.12, 'sine', 0.05); }

// мягкий, не режущий слух тик — треугольная волна вместо "жужжащего" square,
// с лёгким случайным разбросом высоты тона, чтобы тиканье не звучало
// монотонно-механически. Троттлинг не даёт тикам от нескольких рулеток
// слипаться в кашу, если они звучат почти одновременно.
var lastTickAt = 0;
function sfxTick() {
  var now = performance.now();
  if (now - lastTickAt < 16) return;
  lastTickAt = now;
  var freq = 560 + Math.random() * 70;
  playTone(freq, 0.05, 'triangle', 0.045);
}
function sfxWin() {
  playTone(660, 0.35, 'sine', 0.08);
  setTimeout(function () { playTone(880, 0.4, 'sine', 0.08); }, 110);
  setTimeout(function () { playTone(1100, 0.55, 'sine', 0.08); }, 230);
}

/* ── чтение текущей позиции ленты прямо во время CSS-анимации ── */
function readTapeOffset(tape, axis) {
  var st = window.getComputedStyle(tape);
  var tr = st.transform || st.webkitTransform;
  if (!tr || tr === 'none') return 0;
  var m = tr.match(/matrix\(([^)]+)\)/);
  if (!m) return 0;
  var parts = m[1].split(',').map(parseFloat);
  return axis === 'y' ? (parts[5] || 0) : (parts[4] || 0);
}

/* ── следим за конкретной лентой и тикаем при пересечении каждой ячейки ──
   axis: 'x' для горизонтальной ленты (одиночное открытие),
         'y' для вертикальной мини-ленты (массовое открытие) */
function trackTapeTicks(tape, itemSize, axis) {
  if (!tape || !itemSize) return;
  stopWatchingTape(tape);
  var lastIndex = null;
  function frame() {
    var pos = readTapeOffset(tape, axis);
    var idx = Math.round((-pos) / itemSize);
    if (lastIndex === null) lastIndex = idx;
    if (idx !== lastIndex) { sfxTick(); lastIndex = idx; }
    tape._tickRAF = requestAnimationFrame(frame);
  }
  tape._tickRAF = requestAnimationFrame(frame);
}
function stopWatchingTape(tape) {
  if (tape && tape._tickRAF) { cancelAnimationFrame(tape._tickRAF); tape._tickRAF = null; }
}
/* глобальная подстраховка — используется при мьюте и как безопасный сброс
   перед новым открытием */
var allWatchedTapes = [];
function startSpinSound() { /* тики теперь запускаются точечно из buildSingleTape/buildMiniTape */ }
function stopSpinSound() {
  allWatchedTapes.forEach(function (t) { stopWatchingTape(t); });
  allWatchedTapes = [];
}



function toggleFast() {
  var btn = document.getElementById('fastBtn');
  if (!btn || btn.disabled) return;
  isFast = !isFast;
  btn.classList.toggle('fast-active', isFast);
  btn.setAttribute('aria-pressed', isFast ? 'true' : 'false');

  /* маленький tactile-pop у тумблера */
  btn.classList.remove('fast-toggle-pop');
  void btn.offsetWidth;
  btn.classList.add('fast-toggle-pop');
  setTimeout(function(){ btn.classList.remove('fast-toggle-pop'); }, 360);
}

/* ИСПРАВЛЕНИЕ: #countSelect существует только когда $awShowCount === true.
   Раньше здесь стоял getElementById('countSelect').addEventListener(...) без проверки —
   в состояниях «ожидается выполнение условий» / «награда выдана» элемента нет,
   getElementById возвращал null, скрипт падал и до awFcRenderConditions() не доходил
   (из-за этого пропадали ссылка приглашения и счётчик). */
<?php if ($awShowCount && !$notEnoughMoney): ?>
(function(){
  var cs = document.getElementById('countSelect');
  if (!cs) return;
  cs.addEventListener('click', function(e) {
    var btn = e.target.closest('button');
    if (!btn) return;
    document.querySelectorAll('#countSelect button').forEach(function(b){ b.classList.remove('active'); });
    btn.classList.add('active');
    var count     = parseInt(btn.dataset.count) || 1;
    var totalCost = casePrice * count;
    var spinBtn   = document.getElementById('spinBtn');
    var fastBtn   = document.getElementById('fastBtn');
    var insuffEl  = document.getElementById('insufficientFunds');
    var titleEl   = document.getElementById('insufficientTitle');
    if (userBal < totalCost) {
      if (spinBtn) spinBtn.style.display = 'none';
      if (fastBtn) fastBtn.style.display = 'none';
      if (insuffEl) {
        var need = (totalCost - userBal).toFixed(2);
        if (titleEl) titleEl.innerHTML = totalCost.toFixed(2) + ' ' + SVG_COIN + ' — НЕ ХВАТАЕТ ' + need + ' ' + SVG_COIN;
        insuffEl.classList.add('visible');
      }
    } else {
      if (spinBtn) {
        spinBtn.style.display = '';
        spinBtn.innerHTML = 'ОТКРЫТЬ ЗА ' + totalCost.toFixed(2) + ' ' + SVG_COIN;
      }
      if (fastBtn) fastBtn.style.display = '';
      if (insuffEl) insuffEl.classList.remove('visible');
    }
  });
})();
<?php elseif ($awShowCount): ?>
(function(){
  var cs = document.getElementById('countSelect');
  if (!cs) return;
  cs.addEventListener('click', function(e) {
    var btn = e.target.closest('button');
    if (!btn) return;
    document.querySelectorAll('#countSelect button').forEach(function(b){ b.classList.remove('active'); });
    btn.classList.add('active');
  });
})();
<?php endif; ?>

function getCount() {
  // При бесплатном открытии по промокоду #countSelect не рендерится вовсе —
  // querySelector вернёт null, и мы корректно упадём в дефолт "1".
  var btn = document.querySelector('#countSelect button.active');
  return btn ? parseInt(btn.dataset.count) : 1;
}

function showToast(msg, type) {
  var old = document.getElementById('toast-notification');
  if (old) old.remove();
  var t = document.createElement('div');
  t.id = 'toast-notification';
  t.style.borderColor = (type === 'error') ? '#eb4b4b' : 'rgba(255,180,90,.3)';
  t.innerHTML = '<span style="color:' + ((type==='error') ? '#eb4b4b' : '#e69c39') + '">&#9679;</span> ' + msg;
  document.body.appendChild(t);
  setTimeout(function(){ t.classList.add('show'); }, 10);
  setTimeout(function(){ t.classList.remove('show'); setTimeout(function(){ t.remove(); }, 500); }, 3000);
}

function setButtonsDisabled(v) {
  var s = document.getElementById('spinBtn');
  var f = document.getElementById('fastBtn');
  if (s) s.disabled = v;
  if (f) f.disabled = v;
  document.querySelectorAll('#countSelect button').forEach(function(b){ b.disabled = v; });
}

function hideCaseControlsForSpin() {
  var row = document.getElementById('controlsRow');
  if (!row) return;
  row.classList.remove('aw-controls-hidden');
  row.classList.add('aw-controls-leaving');
  clearTimeout(row._awHideTimer);
  row._awHideTimer = setTimeout(function(){
    row.classList.add('aw-controls-hidden');
    row.classList.remove('aw-controls-leaving');
  }, 220);
}

function restoreCaseControls() {
  var row = document.getElementById('controlsRow');
  if (!row) return;
  clearTimeout(row._awHideTimer);
  row.classList.remove('aw-controls-hidden','aw-controls-leaving');
  row.style.display = '';
}

function markItemSold(itemId) {
  soldIds.add(itemId);
  document.querySelectorAll('button[data-item-id="' + itemId + '"]').forEach(function(btn){
    btn.disabled = true;
    btn.innerHTML = '&#10003; ПРОДАНО';
  });
  var card = document.querySelector('.multi-win-card[data-item-id="' + itemId + '"]');
  if (card) card.classList.add('is-sold');
}

function sellItem(itemId) {
  if (soldIds.has(itemId)) return;

  var btns = document.querySelectorAll('button[data-item-id="' + itemId + '"]');
  var originalHtml = [];
  btns.forEach(function(b, i){
    originalHtml[i] = b.innerHTML;
    b.disabled = true;
    b.textContent = 'ПРОДАЖА...';
  });

  fetch('/case/sell.php?id=' + itemId)
    .then(function(r){ return r.json(); })
    .then(function(data){
      if (data.status === 'success') {
        showToast('Продано за ' + data.price + ' ' + SVG_COIN);
        if (data.new_balance !== undefined && window.updateBalance) {
          window.updateBalance(data.new_balance);
        }
        markItemSold(itemId);
      } else {
        showToast(data.message || 'Ошибка', 'error');
        btns.forEach(function(b, i){ b.disabled = false; b.innerHTML = originalHtml[i]; });
      }
    })
    .catch(function(){
      showToast('Ошибка сети', 'error');
      btns.forEach(function(b, i){ b.disabled = false; b.innerHTML = originalHtml[i]; });
    });
}

function sellAll(ids) {
  var toSell = ids.filter(function(id){ return !soldIds.has(id); });
  if (toSell.length === 0) {
    showToast('Все предметы уже проданы');
    return;
  }

  var sellAllBtn = document.getElementById('sellAllBtn');
  var originalHtml = sellAllBtn ? sellAllBtn.innerHTML : '';
  if (sellAllBtn) { sellAllBtn.disabled = true; sellAllBtn.textContent = 'ПРОДАЖА...'; }

  toSell.forEach(function(id){
    document.querySelectorAll('button[data-item-id="' + id + '"]').forEach(function(b){
      b.disabled = true;
      b.textContent = 'ПРОДАЖА...';
    });
  });

  Promise.all(toSell.map(function(id){
    return fetch('/case/sell.php?id=' + id).then(function(r){ return r.json(); });
  })).then(function(results){
    showToast('Все предметы проданы!');
    var last = results[results.length - 1];
    if (last && last.new_balance !== undefined && window.updateBalance) {
      window.updateBalance(last.new_balance);
    }
    toSell.forEach(function(id){ markItemSold(id); });
    if (sellAllBtn) { sellAllBtn.disabled = true; sellAllBtn.innerHTML = '&#10003; ВСЁ ПРОДАНО'; }
  }).catch(function(){
    showToast('Ошибка сети', 'error');
    if (sellAllBtn) { sellAllBtn.disabled = false; sellAllBtn.innerHTML = originalHtml; }
    toSell.forEach(function(id){
      document.querySelectorAll('button[data-item-id="' + id + '"]').forEach(function(b){ b.disabled = false; });
    });
  });
}

function awFreezeTapeAtCurrentPosition(tape) {
  if (!tape) return 0;
  var tr = window.getComputedStyle(tape).transform;
  var x = 0;
  if (tr && tr !== 'none') {
    try {
      var m = new DOMMatrixReadOnly(tr);
      x = m.m41 || 0;
    } catch(e) {
      var mm = tr.match(/matrix\([^,]+,[^,]+,[^,]+,[^,]+,\s*(-?[\d.]+)/);
      if (mm) x = parseFloat(mm[1]) || 0;
    }
  }
  tape.style.transition = 'none';
  tape.style.transform = 'translate3d(' + x + 'px,0,0)';
  tape.offsetHeight;
  return x;
}

var awSlingshotReady = Promise.resolve();
function awPrepareSingleSlingshot() {
  var singleWrapper   = document.getElementById('singleWrapper');
  var preview         = document.getElementById('casePreview');
  var rouletteWrapper = document.getElementById('rouletteWrapper');
  var tape            = document.getElementById('tape');
  if (!singleWrapper || !rouletteWrapper || !tape) return Promise.resolve();

  // Контейнер открытия показываем СРАЗУ после клика, ещё до ответа open.php.
  singleWrapper.style.display = '';
  if (preview) preview.classList.add('hidden');
  rouletteWrapper.classList.add('active','aw-slingshot-loading');

  var startX = awFreezeTapeAtCurrentPosition(tape);
  var pull = Math.min(74, Math.max(42, (getTapeItemWidthOf(tape) || 150) * 0.42));

  return new Promise(function(resolve){
    requestAnimationFrame(function(){
      tape.style.transition = 'transform 210ms cubic-bezier(.22,.72,.2,1)';
      // Назад относительно будущего вращения: лента натягивается вправо.
      tape.style.transform = 'translate3d(' + (startX + pull) + 'px,0,0)';
      setTimeout(function(){
        rouletteWrapper.classList.remove('aw-slingshot-loading');
        resolve();
      }, 225);
    });
  });
}

function doSpin(caseId) {
  var btn=document.getElementById('spinBtn');
  if(!btn || btn.disabled) return;
  var singleWrapper=document.getElementById('singleWrapper');
  var preview=document.getElementById('casePreview');
  var rouletteWrapper=document.getElementById('rouletteWrapper');
  var area=document.getElementById('inlineResultArea');
  sfxOpenStart(); if(window.awCaseFxStart) window.awCaseFxStart();
  setButtonsDisabled(true); hideCaseControlsForSpin();
  if(area) area.innerHTML='';
  var body=new URLSearchParams({action:'spin',csrf:<?=json_encode((string)($_SESSION['aw_fc_csrf'] ?? ''))?>});
  fetch('/api/freecase.php?action=spin',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded','Accept':'application/json'},body:body.toString()})
    .then(function(r){return r.json().then(function(d){if(!r.ok || !d || d.status!=='ok') throw new Error((d&&d.message)||'Не удалось открыть бесплатный кейс');return d;});})
    .then(function(d){
      var state=d.state||{},p=state.prize||{};
      var matched=caseItems.find(function(x){return x.name===p.name && x.image===p.image;}) || caseItems[0] || {};
      var won=Object.assign({},matched,p,{id:matched.id||0,name:p.name||matched.name,image:p.image||matched.image,price:p.price||matched.price||0,rarity:p.rarity||matched.rarity||'blue'});
      if(preview) preview.classList.add('hidden');
      if(rouletteWrapper) rouletteWrapper.classList.add('active');
      buildSingleTape(won,isFast,function(){
        stopSpinSound();sfxWin();showSingleResultCompact(won,state);
        if(window.awCaseFxStop)window.awCaseFxStop();setButtonsDisabled(false);
      });
    })
    .catch(function(e){if(window.awCaseFxStop)window.awCaseFxStop();setButtonsDisabled(false);restoreCaseControls();showToast(e.message||'Ошибка открытия кейса','error');});
}
function stBadgeEl() {
  var b=document.createElement('span');
  b.className='stattrak-badge';
  b.innerHTML='<img src="/media/stattrak.png" alt="ST">';
  return b;
}

function createTapeItemEl(item) {
  var d = document.createElement('div');
  d.className = 'tape-item rarity-' + (item.rarity || 'blue');

  var bgLogo = document.createElement('img');
  bgLogo.src = '/media/logo.png';
  bgLogo.className = 'item-bg-logo';
  d.appendChild(bgLogo);

  var img = document.createElement('img');
  img.src = item.image;
  img.className = 'item-skin';
  d.appendChild(img);

  if (item.wear) {
    var wearEl = document.createElement('div');
    wearEl.className = 'item-card-wear';
    wearEl.textContent = item.wear;
    d.appendChild(wearEl);
  }

  var nm = document.createElement('div');
  nm.className = 'item-card-name';
  if (item.stattrak) { nm.appendChild(stBadgeEl()); nm.appendChild(document.createTextNode(' ')); }
  nm.appendChild(document.createTextNode(item.name));
  d.appendChild(nm);

  return d;
}

function appendTapeItems(list) {
  var tape = document.getElementById('tape');
  list.forEach(function(item){ tape.appendChild(createTapeItemEl(item)); });
}
function appendTapeItemsTo(tapeEl, list) {
  list.forEach(function(item){ tapeEl.appendChild(createTapeItemEl(item)); });
}

function getTapeItemWidth() {
  return getTapeItemWidthOf(document.getElementById('tape'));
}
function getTapeItemWidthOf(tapeEl) {
  var firstItem = tapeEl.querySelector('.tape-item');
  if (!firstItem) return 170;
  var itemStyle = window.getComputedStyle(firstItem);
  var marginL   = parseFloat(itemStyle.marginLeft) || 0;
  var marginR   = parseFloat(itemStyle.marginRight) || 0;
  return firstItem.offsetWidth + marginL + marginR;
}

function currentTapeOffset() {
  var tape = document.getElementById('tape');
  var m = /translateX\((-?[\d.]+)px\)/.exec(tape.style.transform || '');
  return m ? -parseFloat(m[1]) : 0;
}

function initIdleTape() {
  var tape = document.getElementById('tape');
  if (!caseItems.length) return;
  var idlePool = [];
  for (var i = 0; i < 26; i++) idlePool.push(caseItems[Math.floor(Math.random() * caseItems.length)]);
  appendTapeItems(idlePool);

  var itemW  = getTapeItemWidth();
  var center = tape.parentElement.offsetWidth / 2;
  var midIdx = Math.floor(idlePool.length / 2);
  var target = midIdx * itemW - center + itemW / 2;

  tape.style.transition = 'none';
  tape.style.transform  = 'translateX(-' + target + 'px)';

  requestAnimationFrame(function(){
    tape.style.transition = 'transform 30s linear';
    tape.style.transform  = 'translateX(-' + (target + itemW * 6) + 'px)';
  });
}

function trimTape(keepFromEnd) {
  var tape = document.getElementById('tape');
  var children = Array.prototype.slice.call(tape.children);
  if (children.length <= keepFromEnd) return;
  var removeCount = children.length - keepFromEnd;
  var itemW = getTapeItemWidth();
  var removedWidth = removeCount * itemW;
  for (var i = 0; i < removeCount; i++) children[i].remove();
  var offset = currentTapeOffset() - removedWidth;
  tape.style.transition = 'none';
  tape.style.transform  = 'translateX(-' + offset + 'px)';
  tape.offsetHeight;
}

function awLightReleaseFx(tapeEl) {
  // Лёгкий импульс только на центральных указателях. Не масштабируем и не
  // фильтруем весь контейнер рулетки — на iPhone это вызывало тяжёлый repaint.
  var wrap = tapeEl && tapeEl.closest ? tapeEl.closest('.case-wrapper, .mini-roulette') : null;
  if (!wrap) return;
  wrap.classList.remove('aw-light-release');
  void wrap.offsetWidth;
  wrap.classList.add('aw-light-release');
  setTimeout(function(){ wrap.classList.remove('aw-light-release'); }, 260);
}

function buildSingleTape(winItem, fast, onDone) {
  var tape = document.getElementById('tape');
  tape.classList.add('tape-bright');

  var startCount = tape.children.length;
  var addTotal   = 80;
  var localWinIdx = fast ? 52 : 65;
  var winIdx      = startCount + localWinIdx;
  var dur         = fast ? SPIN_DUR_FAST : SPIN_DUR_SLOW;

  var pool = [];
  for (var i = 0; i < addTotal; i++) pool.push(caseItems[Math.floor(Math.random() * caseItems.length)]);
  pool[localWinIdx] = winItem;
  appendTapeItems(pool);

  var itemW  = getTapeItemWidth();
  var center = tape.parentElement.offsetWidth / 2;

  var finalTarget = winIdx * itemW - center + itemW / 2;

  var settled = false;
  function settle() {
    if (settled) return;
    settled = true;
    tape.removeEventListener('transitionend', onSpinEnd);
    stopWatchingTape(tape);
    onDone();
  }
  function onSpinEnd(e) {
    if (e.target !== tape || e.propertyName !== 'transform') return;
    settle();
  }
  tape.addEventListener('transitionend', onSpinEnd);

  trackTapeTicks(tape, itemW, 'x');
  allWatchedTapes.push(tape);

  // Отпускание рогатки: из натянутой позиции сразу уходим в основной спин.
  requestAnimationFrame(function(){ requestAnimationFrame(function(){
    tape.style.transition = 'transform ' + dur + 's ' + (fast ? 'cubic-bezier(.045,.82,.10,1)' : 'cubic-bezier(.065,.86,.14,1)') + '';
    tape.style.transform  = 'translateX(-' + finalTarget + 'px)';
  }); });

  setTimeout(settle, dur * 1000 + 300);
}
function buildMiniTape(tape, winItem, fast, onDone) {
  var total  = fast ? 48 : 40;
  var winIdx = fast ? 32 : 26;
  var dur    = fast ? SPIN_DUR_FAST : SPIN_DUR_SLOW;
  tape.style.transition = 'none';
  tape.style.transform  = 'translateX(0)';
  tape.innerHTML = '';

  var pool = [];
  for (var i = 0; i < total; i++) pool.push(caseItems[Math.floor(Math.random() * caseItems.length)]);
  pool[winIdx] = winItem;
  appendTapeItemsTo(tape, pool);

  var itemW  = getTapeItemWidthOf(tape);
  var center = tape.parentElement.offsetWidth / 2;
  var finalTarget = winIdx * itemW - center + itemW / 2;

  var settled = false;
  function settle() {
    if (settled) return;
    settled = true;
    tape.removeEventListener('transitionend', onSpinEnd);
    stopWatchingTape(tape);
    onDone();
  }
  function onSpinEnd(e) {
    if (e.target !== tape || e.propertyName !== 'transform') return;
    settle();
  }
  tape.addEventListener('transitionend', onSpinEnd);

  trackTapeTicks(tape, itemW, 'x');
  allWatchedTapes.push(tape);

  awLightReleaseFx(tape);
  requestAnimationFrame(function(){ requestAnimationFrame(function(){
    tape.style.transition = 'transform ' + dur + 's ' + (fast ? 'cubic-bezier(.06,.76,.10,1)' : 'cubic-bezier(.08,.85,.15,1)') + '';
    tape.style.transform  = 'translateX(-' + finalTarget + 'px)';
  }); });

  setTimeout(settle, dur * 1000 + 300);
}

function showSingleResult(item) {
  var rarity = item.rarity || 'blue';
  document.getElementById('result').innerHTML =
    '<div class="win-showcase rarity-' + rarity + '">' +
      '<div class="win-showcase-rays"></div>' +
      '<div class="win-showcase-glow"></div>' +
      '<img class="win-showcase-img" src="' + item.image + '" alt="">' +
      (item.wear ? '<div class="win-showcase-wear">' + item.wear + '</div>' : '') +
      '<div class="win-showcase-name">' + item.name + '</div>' +
      '<div class="win-showcase-price">' + SVG_COIN + ' ' + item.price + '</div>' +
    '</div>' +
    '<div class="result-actions">' +
    '<button class="result-btn-retry" onclick="location.reload()">' + SVG_RETRY + ' ПОПРОБОВАТЬ ЕЩЕ</button>' +
    '<button class="result-btn-sell" data-item-id="' + item.id + '" onclick="sellItem(' + item.id + ')">' + SVG_SELL + ' ПРОДАТЬ ЗА ' + item.price + ' ' + SVG_COIN + '</button>' +
    '</div>';
}

function showMultiResult(wonItems) {
  var el         = document.getElementById('multiResult');
  var totalPrice = 0;
  var html       = '';
  var ids        = [];

  wonItems.forEach(function(item, idx){
    totalPrice += parseFloat(item.price) || 0;
    ids.push(item.id);
    html +=
      '<div class="multi-win-card rarity-' + (item.rarity || 'blue') + '" data-item-id="' + item.id + '" style="animation-delay:' + (idx * 90) + 'ms">' +
      '<div class="multi-win-glow"></div>' +
      '<div class="multi-win-price-top">' + SVG_COIN + ' ' + item.price + '</div>' +
      '<img src="' + item.image + '" alt="">' +
      '<div class="multi-win-name">' + item.name + '</div>' +
      '<button class="multi-sell-btn" data-item-id="' + item.id + '" onclick="sellItem(' + item.id + ')">Продать</button>' +
      '<div class="win-stripe"></div>' +
      '</div>';
  });

  html +=
    '<div class="result-actions" style="margin-top:16px">' +
    '<button class="result-btn-retry" onclick="location.reload()">' + SVG_RETRY + ' ПОПРОБОВАТЬ ЕЩЕ</button>' +
    '<button class="result-btn-sell" id="sellAllBtn" onclick="sellAll([' + ids.join(',') + '])">' + SVG_SELL + ' ПРОДАТЬ ВСЁ ЗА ' + totalPrice.toFixed(0) + ' ' + SVG_COIN + '</button>' +
    '</div>';

  el.innerHTML = html;
  el.classList.add('visible');
}

/* ══════════════════════════════════════════════════════
   КОМПАКТНЫЙ РЕЗУЛЬТАТ ПРЯМО НА РУЛЕТКЕ
   — заменяет старые showSingleResult()/showMultiResult(),
   которые рисовали большие блоки внизу страницы.
═══════════════════════════════════════════════════════ */
// Имя и картинка выигранного скина уже видны на самой рулетке — она
// останавливается ровно на выигрыше (той же карточкой .tape-item,
// что и всегда, со своим цветом редкости — никакого дополнительного
// затемнения). Тут — только компактная панель действий снизу.

function focusWinningTapeCard(tape) {
  if (!tape) return null;
  var cards = tape.querySelectorAll('.tape-item');
  if (!cards.length) return null;

  var viewportCenter;
  var parent = tape.closest('.mini-roulette, .case-wrapper');
  if (parent) {
    var pr = parent.getBoundingClientRect();
    viewportCenter = pr.left + pr.width / 2;
  } else {
    viewportCenter = window.innerWidth / 2;
  }

  var best = null;
  var bestD = Infinity;
  cards.forEach(function(card){
    var r = card.getBoundingClientRect();
    var d = Math.abs((r.left + r.width / 2) - viewportCenter);
    if (d < bestD) {
      bestD = d;
      best = card;
    }
  });

  if (best) {
    cards.forEach(function(card){
      card.classList.remove('aw-winner-focus','aw-winner-pop');
    });
    best.classList.add('aw-winner-focus','aw-winner-pop');

    /* Оставляем aw-winner-focus до нового открытия.
       Снимаем только одноразовую pop-анимацию. */
    setTimeout(function(){
      best.classList.remove('aw-winner-pop');
    }, 700);
  }
  return best;
}

function awFcEsc(v){return String(v==null?'':v).replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;');}
function awFcRenderConditions(s, area){
  if(!s || !area) return;
  var done=s.status==='completed';
  var st=area.querySelector('.aw-fc-native-status');
  if(!st){st=document.createElement('div');area.insertBefore(st,area.firstChild);}
  st.className='aw-fc-native-status'+(done?' is-done':'');
  st.innerHTML='<i></i>'+(done?'НАГРАДА ВЫДАНА':'ОЖИДАЕТСЯ ВЫПОЛНЕНИЕ УСЛОВИЙ');
  var box=document.getElementById('awFcConditions');
  if(!box){box=document.createElement('div');box.id='awFcConditions';box.className='aw-fc-native-conditions';area.appendChild(box);}
  if(done){box.className='aw-fc-native-conditions is-done';box.innerHTML='<div class="fc-done"><span class="fc-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span><div class="fc-title"><div><b>Условие выполнено</b><small>Предмет автоматически выдан в твой инвентарь.</small></div></div></div>';return;}
  box.className='aw-fc-native-conditions';
  var count=Number(s.count)||0,required=Number(s.required)||0,left=Math.max(0,required-count),pct=required?Math.min(100,count/required*100):100;
  var track;
  if(required>0&&required<=12){track='<div class="fc-track">';for(var k=0;k<required;k++)track+='<i'+(k<count?' class="on"':'')+'></i>';track+='</div>';}
  else{track='<div class="fc-track is-bar"><i class="on" style="width:'+pct+'%"></i></div>';}
  box.innerHTML=
    '<div class="fc-head"><div class="fc-title"><span class="fc-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></span><div><b>Условия получения предмета</b><small>Приглашай друзей по своей ссылке</small></div></div><div class="fc-counter">'+count+'<span>/ '+required+'</span></div></div>'+
    track+
    '<p class="fc-hint">Пригласи ещё <b>'+left+'</b> друзей. После выполнения условий предмет автоматически попадёт в твой инвентарь.</p>'+
    '<div class="fc-ref"><label class="fc-input"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg><input readonly value="'+awFcEsc(s.referral_url||'')+'"></label><button type="button" class="fc-copy" id="awFcCopy">КОПИРОВАТЬ ССЫЛКУ</button></div>'+
    '<div class="fc-count">Уже зарегистрировалось по твоей ссылке: <b>'+count+'</b></div>';
  var copy=document.getElementById('awFcCopy');
  if(copy)copy.onclick=function(){var inp=box.querySelector('input');inp.select();inp.setSelectionRange(0,99999);
    try{if(navigator.clipboard&&navigator.clipboard.writeText)navigator.clipboard.writeText(inp.value);else document.execCommand('copy');}catch(e){try{document.execCommand('copy');}catch(_){}}
    copy.textContent='СКОПИРОВАНО';copy.classList.add('is-copied');setTimeout(function(){copy.textContent='КОПИРОВАТЬ ССЫЛКУ';copy.classList.remove('is-copied');},1800);};
}
function showSingleResultCompact(item, state) {
  var tape=document.getElementById('tape');if(tape)focusWinningTapeCard(tape);
  var area=document.getElementById('inlineResultArea');if(!area)return;
  var rar=String(item.rarity||'').toLowerCase().replace(/[^a-z0-9_-]/g,'');
  var price=Number(item.price)||0;
  area.innerHTML='<div class="aw-fc-native-persist'+(rar?' rarity-'+rar:'')+'"><div class="fc-thumb"><img src="'+awFcEsc(item.image||'')+'" alt=""></div><div class="fc-info"><small>ТЕБЕ ВЫПАЛО</small><b>'+awFcEsc(item.name||'Предмет')+'</b>'+(price>0?'<span class="fc-price">'+SVG_COIN+' '+price.toLocaleString('ru-RU')+'</span>':'')+'</div></div>';
  awFcRenderConditions(state,area);
}

// Небольшая цветная плашка "Продать" под конкретной лентой мульти-
// открытия — цвет подстраивается под редкость выпавшего предмета.
function renderMiniLaneSell(idx, item) {
  var el = document.getElementById('ma' + idx);
  if (!el) return;
  el.innerHTML =
    '<button class="mini-lane-sell" data-item-id="' + item.id + '" onclick="sellItem(' + item.id + ')">ПРОДАТЬ ' + item.price + ' ' + SVG_COIN + '</button>';
}

function renderMultiRetryBar(wonItems) {
  var totalPrice = 0;
  var ids = [];
  wonItems.forEach(function (item) {
    totalPrice += parseFloat(item.price) || 0;
    ids.push(item.id);
  });

  var area = document.getElementById('inlineResultArea');
  var bar  = document.getElementById('multiRetryBar');
  if (!bar) {
    bar = document.createElement('div');
    bar.id = 'multiRetryBar';
    area.appendChild(bar);
  }
  bar.className = 'roulette-inline-actions';
  bar.innerHTML =
    '<button class="btn-retry-compact" onclick="location.reload()">' + SVG_RETRY + ' ЕЩЁ РАЗ</button>' +
    '<button class="btn-sell-compact" id="sellAllBtn" onclick="sellAll([' + ids.join(',') + '])">ПРОДАТЬ ВСЁ ЗА ' + totalPrice.toFixed(0) + ' ' + SVG_COIN + '</button>';
}

initIdleTape();
<?php if ($awFcPending): ?>
awFcRenderConditions({status:'pending',count:<?= (int)$awFcState['count'] ?>,required:<?= (int)$awFcState['required'] ?>,referral_url:<?= json_encode($awFcState['referral_url'], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>},document.getElementById('inlineResultArea'));
<?php endif; ?>
</script>


<script>
(function(){
  'use strict';
  function q(s,r){return (r||document).querySelector(s);}
  function buildFX(){
    var wrap=q('.case-wrapper');
    if(!wrap || q('.aw-case-particles',wrap)) return;
    var layer=document.createElement('div');
    layer.className='aw-case-particles';
    for(var i=0;i<28;i++){
      var p=document.createElement('i');
      p.className='aw-case-particle';
      p.style.left=(5+((i*29)%91))+'%';
      p.style.top=(55+((i*17)%40))+'%';
      p.style.setProperty('--dx',(-50+((i*37)%101))+'px');
      p.style.setProperty('--d',(1.8+(i%7)*.18)+'s');
      p.style.setProperty('--delay',(-((i*.13)%2.2))+'s');
      layer.appendChild(p);
    }
    wrap.appendChild(layer);

    var hud=document.createElement('div');
    hud.className='aw-case-hud';
    wrap.appendChild(hud);
    ['n1','n2','n3','n4'].forEach(function(c){
      var n=document.createElement('i');
      n.className='aw-case-node '+c;
      wrap.appendChild(n);
    });
  }
  window.awCaseFxStart=function(){
    buildFX();
    var w=q('.case-wrapper');
    if(w)w.classList.add('aw-spinning');
  };
  window.awCaseFxStop=function(){
    var w=q('.case-wrapper');
    if(w)w.classList.remove('aw-spinning');
  };
  document.addEventListener('DOMContentLoaded',buildFX);
})();
</script>


<script>
(function(){
  'use strict';
  function q(s,r){return (r||document).querySelector(s);}

  function buildV4Fx(){
    var hero=q('.case-hero');
    if(hero && !q('.aw-case-ambient',hero)){
      var ambient=document.createElement('div');
      ambient.className='aw-case-ambient';
      for(var i=0;i<18;i++){
        var d=document.createElement('i');
        d.className='aw-case-ambient-dot';
        d.style.left=(4+((i*31)%92))+'%';
        d.style.top=(9+((i*23)%78))+'%';
        d.style.setProperty('--dx',(-18+((i*19)%37))+'px');
        d.style.setProperty('--ad',(6.4+(i%6)*.7)+'s');
        d.style.setProperty('--delay',(-((i*.63)%5))+'s');
        ambient.appendChild(d);
      }
      hero.insertBefore(ambient,hero.firstChild);
    }

    var wrap=q('.case-wrapper');
    if(wrap && !q('.aw-center-lock',wrap)){
      var lock=document.createElement('i');
      lock.className='aw-center-lock';
      wrap.appendChild(lock);

      var rl=document.createElement('i');
      rl.className='aw-energy-rail left';
      var rr=document.createElement('i');
      rr.className='aw-energy-rail right';
      wrap.appendChild(rl);wrap.appendChild(rr);

      var w1=document.createElement('i');
      w1.className='aw-spin-wave';
      var w2=document.createElement('i');
      w2.className='aw-spin-wave w2';
      wrap.appendChild(w1);wrap.appendChild(w2);
    }

    document.querySelectorAll('.fast-switch').forEach(function(sw){
      if(!sw.querySelector('.aw-fast-off')){
        var off=document.createElement('span');
        off.className='aw-fast-off';
        off.textContent='OFF';
        var on=document.createElement('span');
        on.className='aw-fast-on';
        on.textContent='ON';
        sw.appendChild(off);
        sw.appendChild(on);
      }
    });
  }

  document.addEventListener('DOMContentLoaded',buildV4Fx);

  document.addEventListener('click',function(e){
    var btn=e.target.closest && e.target.closest('.fast-toggle-btn:not(:disabled)');
    if(!btn)return;
    var old=btn.querySelector('.aw-fast-ripple');
    if(old)old.remove();
    var r=document.createElement('i');
    r.className='aw-fast-ripple';
    btn.appendChild(r);
    setTimeout(function(){if(r.parentNode)r.remove()},620);
  },true);

  /* Existing visual start/stop is preserved; add body state only. */
  var oldStart=window.awCaseFxStart;
  window.awCaseFxStart=function(){
    buildV4Fx();
    document.body.classList.add('aw-case-opening');
    if(typeof oldStart==='function') oldStart.apply(this,arguments);
  };

  var oldStop=window.awCaseFxStop;
  window.awCaseFxStop=function(){
    document.body.classList.remove('aw-case-opening');
    if(typeof oldStop==='function') oldStop.apply(this,arguments);
  };
})();
</script>


<script>
(function(){
  'use strict';
  function q(s,r){return (r||document).querySelector(s);}
  function qa(s,r){return Array.prototype.slice.call((r||document).querySelectorAll(s));}

  function buildScreenFX(){
    if(q('.aw-screen-fx')) return;
    var layer=document.createElement('div');
    layer.className='aw-screen-fx';
    layer.innerHTML=
      '<i class="aw-screen-orb o1"></i>'+
      '<i class="aw-screen-orb o2"></i>'+
      '<i class="aw-screen-orb o3"></i>';
    for(var i=0;i<6;i++){
      var l=document.createElement('i');
      l.className='aw-screen-line';
      l.style.left=(3+((i*17)%80))+'%';
      l.style.top=(14+((i*13)%73))+'%';
      l.style.setProperty('--ld',(6.5+(i%4)*1.2)+'s');
      l.style.animationDelay=(-i*.8)+'s';
      layer.appendChild(l);
    }
    document.body.insertBefore(layer,document.body.firstChild);
  }

  function buildRouletteHUD(){
    qa('.case-wrapper,.mini-roulette').forEach(function(wrap){
      if(q('.aw-corner-bracket',wrap)) return;

      ['tl','tr','bl','br'].forEach(function(pos){
        var c=document.createElement('i');
        c.className='aw-corner-bracket '+pos;
        wrap.appendChild(c);
      });

      if(wrap.classList.contains('case-wrapper')){
        var labels=[
          ['tl','DROP SYSTEM'],
          ['tr','AURA ENGINE'],
          ['bl','LIVE ROLL'],
          ['br','SECURE']
        ];
        labels.forEach(function(x){
          var l=document.createElement('span');
          l.className='aw-case-hud-label '+x[0];
          l.textContent=x[1];
          wrap.appendChild(l);
        });

        var n1=document.createElement('i');
        n1.className='aw-scan-node n1';
        var n2=document.createElement('i');
        n2.className='aw-scan-node n2';
        wrap.appendChild(n1);wrap.appendChild(n2);
      }
    });
  }

  function staggerCards(){
    qa('.item-card').forEach(function(card,i){
      card.style.animationDelay=Math.min(i*35,420)+'ms';
      card.classList.add('aw-reveal');
    });
  }

  function softFlash(){
    var f=document.createElement('i');
    f.className='aw-soft-flash';
    document.body.appendChild(f);
    setTimeout(function(){if(f.parentNode)f.remove()},700);
  }

  document.addEventListener('DOMContentLoaded',function(){
    buildScreenFX();
    buildRouletteHUD();
    staggerCards();
  });

  var oldStart=window.awCaseFxStart;
  window.awCaseFxStart=function(){
    buildRouletteHUD();
    if(typeof oldStart==='function') oldStart.apply(this,arguments);
  };

  var oldStop=window.awCaseFxStop;
  window.awCaseFxStop=function(){
    if(typeof oldStop==='function') oldStop.apply(this,arguments);
    softFlash();
  };
})();
</script>


<script id="aurawin-case-v8-actions-js">
(function(){
  'use strict';
  function qa(s,r){return Array.prototype.slice.call((r||document).querySelectorAll(s));}

  function bind(){
    qa('.spin-btn,.fast-toggle-btn,.count-select button,.btn-retry-compact,.btn-sell-compact,.mini-lane-sell').forEach(function(btn){
      if(btn.dataset.v8Bound==='1') return;
      btn.dataset.v8Bound='1';
      btn.addEventListener('pointerdown',function(e){
        if(btn.disabled)return;
        var old=btn.querySelector('.aw-v8-action-ripple');if(old)old.remove();
        var b=btn.getBoundingClientRect(),r=document.createElement('i');
        r.className='aw-v8-action-ripple';r.style.left=(e.clientX-b.left)+'px';r.style.top=(e.clientY-b.top)+'px';
        btn.appendChild(r);setTimeout(function(){if(r.parentNode)r.remove()},600);
      });
    });
    qa('.item-card').forEach(function(card,i){
      if(card.classList.contains('aw-v8-idle'))return;
      card.classList.add('aw-v8-idle');
      card.style.setProperty('--v8-idle',(5.2+(i%5)*.5)+'s');
      card.style.setProperty('--v8-delay',(-((i%7)*.42))+'s');
    });
  }

  document.addEventListener('DOMContentLoaded',bind);
  if(document.readyState!=='loading')bind();
  if(window.MutationObserver){
    var timer;
    new MutationObserver(function(){clearTimeout(timer);timer=setTimeout(bind,40)}).observe(document.documentElement,{childList:true,subtree:true});
  }
})();
</script>



<style id="aurawin-opening-release-v2">
/* Лёгкий эффект «натянулось → отпустило»: только указатели, без repaint всей рулетки */
.case-wrapper.aw-light-release .roulette-pointer-top,
.case-wrapper.aw-light-release .roulette-pointer-bottom,
.mini-roulette.aw-light-release .mini-roulette-pointer-top,
.mini-roulette.aw-light-release .mini-roulette-pointer-bottom{
  animation:awLightPointerKick .24s cubic-bezier(.2,.8,.2,1) both !important;
}
.case-wrapper.aw-light-release .roulette-pointer-line{
  animation:awLightLineKick .24s ease-out both !important;
}
@keyframes awLightPointerKick{
  0%{transform:translateX(-50%) scale(1)}
  45%{transform:translateX(-50%) scale(1.28)}
  100%{transform:translateX(-50%) scale(1)}
}
@keyframes awLightLineKick{
  0%{opacity:.55;transform:translateX(-50%) scaleY(.92)}
  50%{opacity:1;transform:translateX(-50%) scaleY(1.06)}
  100%{opacity:.72;transform:translateX(-50%) scaleY(1)}
}
</style>

<?php require_once(__DIR__ . '/include/footer.php'); ?><style>
.stattrak-badge{display:inline-flex!important;width:16px!important;height:16px!important;align-items:center!important;justify-content:center!important;vertical-align:-5px!important;margin-right:2px!important;background:none!important;padding:0!important;border:0!important;color:transparent!important;line-height:1!important}
.stattrak-badge img{display:block!important;width:16px!important;height:16px!important;object-fit:contain!important}
</style>

<style>
/* AURAWIN StatTrak final alignment */
.stattrak-badge,.aw-stattrak-icon{
  position:relative!important;
  top:2px!important;
  width:16px!important;
  height:16px!important;
  margin-right:2px!important;
  vertical-align:baseline!important;
  display:inline-flex!important;
  align-items:center!important;
  justify-content:center!important;
  line-height:1!important;
}
.stattrak-badge img,.aw-stattrak-icon img{
  display:block!important;
  width:16px!important;
  height:16px!important;
  object-fit:contain!important;
}
@media(max-width:700px){
  .stattrak-badge,.aw-stattrak-icon{
    top:2px!important;
    width:14px!important;
    height:14px!important;
    margin-right:2px!important;
  }
  .stattrak-badge img,.aw-stattrak-icon img{
    width:14px!important;
    height:14px!important;
  }
}
</style>
<style id="aurawin-slingshot-v3">
/* V3: настоящая «рогатка» — двигается сама лента, а не масштабируется весь контейнер. */
#rouletteWrapper.aw-slingshot-loading{
  box-shadow:0 0 0 1px rgba(255,190,40,.18),0 0 22px rgba(255,165,0,.10)!important;
}
#rouletteWrapper.aw-slingshot-loading .roulette-pointer-top,
#rouletteWrapper.aw-slingshot-loading .roulette-pointer-bottom{
  transform:translateX(-50%) scale(.92)!important;
}
#tape{will-change:transform;}
@media (max-width:700px){
  #rouletteWrapper.aw-slingshot-loading{box-shadow:0 0 0 1px rgba(255,190,40,.16),0 0 12px rgba(255,165,0,.08)!important;}
}
</style>