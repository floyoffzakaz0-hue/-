<?php
session_start();
if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
    header('Location: /standoff.php');
    die();
}
require('include/header.php');
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id");
$stmt->execute(['id' => $_SESSION['user_id']]);
$user_data = $stmt->fetch(PDO::FETCH_ASSOC);
$avatar_src = !empty($user_data['avatar']) ? $user_data['avatar'] : '/media/default_avatar.png';

// Лучший дроп
$stmt = $pdo->prepare("
    SELECT ud.price, i.name, i.image, i.is_stattrak
    FROM user_drops ud
    JOIN items i ON ud.item_id = i.id
    WHERE ud.user_id = :user_id
    ORDER BY ud.price DESC
    LIMIT 1
");
$stmt->execute(['user_id' => $_SESSION['user_id']]);
$best_drop = $stmt->fetch(PDO::FETCH_ASSOC);

if ($best_drop) {
    $best_drop_name  = $best_drop['name'];
    $best_drop_price = $best_drop['price'];
    $best_drop_img   = $best_drop['image'];
    $best_drop_stattrak = (($best_drop['is_stattrak'] ?? 'no') === 'yes');
} else {
    $best_drop_name  = 'Нет данных';
    $best_drop_price = 0;
    $best_drop_img   = '';
    $best_drop_stattrak = false;
}

// Любимый кейс (самый часто открываемый)
$stmt = $pdo->prepare("
    SELECT c.name, c.image, COUNT(*) as cnt
    FROM user_drops ud
    JOIN cases c ON ud.case_id = c.id
    WHERE ud.user_id = :user_id
    GROUP BY c.id
    ORDER BY cnt DESC
    LIMIT 1
");
$stmt->execute(['user_id' => $_SESSION['user_id']]);
$fav_case = $stmt->fetch(PDO::FETCH_ASSOC);

if ($fav_case) {
    $fav_case_name = $fav_case['name'];
    $fav_case_img  = $fav_case['image'];
    $fav_case_cnt  = $fav_case['cnt'];
} else {
    $fav_case_name = 'Нет данных';
    $fav_case_img  = '';
    $fav_case_cnt  = 0;
}

$total_items = 0;
$defuse_profile = null;
try {
    $ds = $pdo->prepare("SELECT de.roll, de.won, de.payout_value, de.stake_total, de.created_at, i.name AS item_name, i.image AS item_image FROM defuse_events de LEFT JOIN items i ON i.id=de.result_item_id WHERE de.user_id=? ORDER BY de.id DESC LIMIT 1");
    $ds->execute(array((int)$_SESSION['user_id']));
    $defuse_profile = $ds->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Статистика для шапки профиля
$stats = ['drops' => 0, 'total' => 0, 'cases' => 0];
try {
    $st = $pdo->prepare("SELECT COUNT(*) AS drops, COALESCE(SUM(ud.price),0) AS total, COUNT(c.id) AS cases
        FROM user_drops ud LEFT JOIN cases c ON c.id = ud.case_id WHERE ud.user_id = ?");
    $st->execute(array((int)$_SESSION['user_id']));
    $stats = $st->fetch(PDO::FETCH_ASSOC) ?: $stats;
} catch (Throwable $e) {}

$lvl    = (int)($user_data['level'] ?? 1);
$has_xp = isset($user_data['xp']);
$xp     = (int)($user_data['xp'] ?? 0);
$xp_max = (int)($user_data['xp_max'] ?? 9500);
$xp_pct = $xp_max > 0 ? min(100, round($xp / $xp_max * 100)) : 0;
$uid    = $user_data['uid'] ?? $user_data['id'];

?>
<style>
:root{
    --bg-card: #1d1d1d;
    --bg-card-2: #1c1c26;
    --border-soft: rgba(255,255,255,0.06);
    --text-muted: #8a8a9a;
    --green: #e9a23b;
    --pink: #aa2c2c;
    --orange: #f5a623;
}

.container.main{ margin-top:20px; padding-top:0; }

/* ===== PROFILE TOP ===== */
.profile-top{
    display:grid;
    grid-template-columns: 1.4fr 1fr 1fr;
    gap:16px;
    margin-top:0;
    margin-bottom:16px;
}
.profile-user-card{
    background:var(--bg-card);
    border:1px solid var(--border-soft);
    border-radius:16px;
    padding:24px;
    display:flex;
    align-items:center;
    justify-content:space-between;
}
.profile-user-left{ display:flex; align-items:center; gap:16px; }
.profile-avatar-wrap{ position:relative; }
.profile-avatar{
    width:64px; height:64px; border-radius:16px; object-fit:cover;
    background:linear-gradient(135deg,var(--pink),#ff7aa8);
    display:flex; align-items:center; justify-content:center;
    font-size:26px; font-weight:700; color:#fff;
}
.profile-level-badge{
    position:absolute; bottom:-8px; left:50%; transform:translateX(-50%);
    background:#2a2a36; border:1px solid var(--border-soft);
    color:#fff; font-size:12px; font-weight:600;
    padding:2px 8px; border-radius:8px;
}
/* ===== АВАТАРКА: загрузка ===== */
.profile-avatar-wrap{ cursor:pointer; }
.profile-avatar-wrap input[type="file"]{ display:none; }
.avatar-hit-area{
    position:relative; width:64px; height:64px; border-radius:16px; overflow:hidden;
}
.avatar-upload-overlay{
    position:absolute; inset:0; border-radius:16px;
    background:rgba(10,10,14,0.55);
    display:flex; align-items:center; justify-content:center;
    opacity:0; transition:opacity .18s ease;
    pointer-events:none;
}
.avatar-hit-area:hover .avatar-upload-overlay{ opacity:1; }
.avatar-upload-overlay i{ color:#fff; font-size:16px; }
.avatar-upload-overlay.is-loading{ opacity:1; pointer-events:auto; }
.avatar-upload-overlay .avatar-spinner{
    width:20px; height:20px; border-radius:50%;
    border:2px solid rgba(255,255,255,0.25); border-top-color:#fff;
    animation:avatarSpin .7s linear infinite;
}
@keyframes avatarSpin{ to{ transform:rotate(360deg); } }
.avatar-toast{
    position:fixed; top:16px; right:16px; z-index:9999;
    background:var(--bg-card); border:1px solid var(--border-soft);
    border-radius:12px; padding:12px 16px; display:flex; align-items:center; gap:10px;
    box-shadow:0 10px 30px rgba(0,0,0,.35);
    transform:translateY(-12px); opacity:0; pointer-events:none;
    transition:transform .2s ease, opacity .2s ease;
    max-width:320px;
}
.avatar-toast.is-visible{ transform:translateY(0); opacity:1; }
.avatar-toast.is-error{ border-color:rgba(170,44,44,0.5); }
.avatar-toast i{ font-size:16px; }
.avatar-toast.is-error i{ color:var(--pink); }
.avatar-toast:not(.is-error) i{ color:var(--green); }
.avatar-toast-text{ font-size:13px; color:#fff; }

.profile-name-block{ display:flex; flex-direction:column; gap:6px; }
.profile-name-row{ display:flex; align-items:center; gap:8px; }
.profile-name-row b{ font-size:14px; color:#fff; }
.profile-id-pill{
    display:flex; align-items:center; gap:6px;
    background:#22222e; border:1px solid var(--border-soft);
    color:var(--text-muted); font-size:10px; padding:3px 8px; border-radius:8px;
}
.profile-id-pill i{ cursor:pointer; }
.profile-balance-amount{ font-family: 'Montserrat', sans-serif;
    color:var(--green); font-weight:700; font-size:20px;
    display:flex; align-items:center; gap:4px;
}
.btn-topup{
    background:var(--green); color:#0b1410; font-weight:500; border:none;
    border-radius:12px; padding:14px 20px;
    display:flex; align-items:center; gap:8px; cursor:pointer; transition:filter .15s;
}
.btn-topup:hover{ filter:brightness(1.08); }
.profile-user-actions{ display:flex; flex-direction:column; gap:10px; }
.btn-transfer{
    background:#22222e; color:#fff; font-weight:500; border:1px solid var(--border-soft);
    border-radius:12px; padding:14px 20px;
    display:flex; align-items:center; gap:8px; cursor:pointer; transition:filter .15s, border-color .15s;
    font-family:inherit; font-size:14px;
}
.btn-transfer:hover{ border-color:rgba(255,255,255,.18); filter:brightness(1.15); }

/* ===== HIGHLIGHT CARDS ===== */
.profile-highlight-card{
    background:var(--bg-card);
    border:1px solid var(--border-soft);
    border-radius:16px; padding:20px;
    text-align:center; position:relative; overflow:hidden;
}
.profile-highlight-title{
    color:var(--text-muted); font-size:12px;
    letter-spacing:1px; text-transform:uppercase; margin-bottom:14px;
}
.profile-highlight-img{
    height:90px; display:flex; align-items:center;
    justify-content:center; margin-bottom:12px;
}
.profile-highlight-img img{
    max-height:90px; max-width:100%; object-fit:contain;
    filter:drop-shadow(0 6px 12px rgba(0,0,0,.5));
}
.drop-name{ color:var(--text-muted); font-size:13px; }
.drop-price{
    display:inline-flex; align-items:center; gap:4px;
    background:#22222e; border:1px solid var(--border-soft);
    color:var(--green); font-weight:700; font-size:13px;
    padding:6px 12px; border-radius:8px; margin-top:8px;
}
.fav-case-label{ color:#fff; font-weight:700; font-size:15px; margin-top:4px; }
.fav-case-sub{ color:var(--text-muted); font-size:12px; margin-top:4px; }
.highlight-bottom-bar{ position:absolute; bottom:0; left:0; right:0; height:3px; }
.bar-orange{ background:linear-gradient(90deg,transparent,var(--orange),transparent); }
.bar-green{ background:linear-gradient(90deg,transparent,var(--green),transparent); }
.bar-blue{ background:linear-gradient(90deg,transparent,#4b69ff,transparent); }

/* ===== TABS ===== */
.inventory-tabs{
    display:grid; grid-template-columns:repeat(2,1fr);
    background:var(--bg-card); border:1px solid var(--border-soft);
    border-radius:16px; overflow:hidden; margin-bottom:8px;
}
.inventory-tab{
    display:flex; align-items:center; justify-content:center;
    gap:10px; padding:18px 0; color:var(--text-muted);
    font-weight:600; font-size:14px; cursor:pointer;
    background:transparent; border:none;
    border-right:1px solid var(--border-soft);
    transition:background .15s, color .15s;
}
.inventory-tab:last-child{ border-right:none; }
.inventory-tab.active{ background:#23232f; color:#fff; }
.tab-count{
    background:var(--pink); color:#fff;
    font-size:11px; font-weight:700;
    border-radius:6px; padding:1px 7px;
}
/* Эффект для предмета в обработке */
.is-pending { 
    opacity: 0.7; 
    border: 1px solid #f5a623 !important;
}

/* Общий стиль для бейджей — слева сверху (справа сверху теперь цена) */
.sold-badge {
    position: absolute; top: 10px; left: 14px;
    color: #fff; padding: 4px 8px;
    border-radius: 6px; font-size: 10px; z-index: 10; font-weight: 700;
}
/* ===== TOOLBAR ===== */
.inventory-toolbar{
    background:var(--bg-card); border:1px solid var(--border-soft);
    border-radius:16px; padding:18px 24px;
    display:flex; align-items:center; justify-content:space-between;
}
.toolbar-left{ display:flex; align-items:center; gap:10px; color:var(--text-muted); font-size:14px; }
.total-items-count{
    background:#22222e; border:1px solid var(--border-soft);
    color:#fff; font-weight:600; padding:3px 10px; border-radius:8px;
}
.toolbar-right{ display:flex; align-items:center; gap:20px; }
.sellable-toggle{ display:flex; align-items:center; gap:10px; color:var(--text-muted); font-size:14px; }
.switch{
    position:relative; width:38px; height:20px;
    background:#2a2a36; border-radius:20px; cursor:pointer;
}
.switch::after{
    content:''; position:absolute; top:2px; left:2px;
    width:16px; height:16px; background:#8a8a9a;
    border-radius:50%; transition:.15s;
}
.switch.on{ background:var(--green); }
.switch.on::after{ left:20px; background:#0b1410; }
.btn-sell-all{
    background:var(--pink); color:#fff; font-weight:700;
    border:none; border-radius:12px; padding:12px 18px;
    display:flex; align-items:center; gap:8px; cursor:pointer; transition:filter .15s;
}
.btn-sell-all:hover{ filter:brightness(1.1); }

/* ===== ВКЛАДКА "ВЫВОДЫ" ===== */
.withdrawals-panel{ margin-top:20px; display:flex; flex-direction:column; gap:12px; }

.withdrawal-card{
    background:#15151b;
    border:1px solid rgba(255,255,255,.05);
    border-radius:22px;
    padding:14px 18px;
    display:flex;
    align-items:center;
    gap:16px;
    animation:fadeInUp .3s ease-out forwards;
}

/* Иконка предмета со свечением */
.withdrawal-icon{
    position:relative;
    width:64px; height:64px;
    border-radius:50%;
    flex-shrink:0;
    display:flex; align-items:center; justify-content:center;
    background:
        radial-gradient(circle, rgba(190,104,83,.22) 0%, rgba(190,104,83,.06) 55%, transparent 75%);
}
.withdrawal-icon::before{
    content:'';
    position:absolute; inset:0;
    border-radius:50%;
    background-image:
        radial-gradient(circle, rgba(255,177,92,.55) 1.4px, transparent 1.6px);
    background-size: 9px 9px;
    -webkit-mask-image: radial-gradient(circle, black 40%, transparent 72%);
            mask-image: radial-gradient(circle, black 40%, transparent 72%);
    opacity:.8;
    animation: wd-pulse 2.4s ease-in-out infinite;
}
@keyframes wd-pulse{
    0%,100%{ opacity:.55; transform:scale(1); }
    50%{ opacity:.9; transform:scale(1.05); }
}
.withdrawal-icon img{
    position:relative; z-index:2;
    width:60px; height:60px;
    object-fit:contain;
    filter:drop-shadow(0 3px 8px rgba(0,0,0,.6));
}

/* Текстовая часть */
.withdrawal-info{ flex:1; min-width:0; }
.withdrawal-category{
    font-size:12px; font-weight:600; color:#8b8b96;
    margin-bottom:3px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;
}
.withdrawal-category.tag-stattrack{ color:#be6853; }
.withdrawal-name{
    font-size:15px; font-weight:800; color:#fff;
    white-space:nowrap; overflow:hidden; text-overflow:ellipsis;
}

/* Крупное число (цена) */
.withdrawal-price{
    font-size:22px; font-weight:800; color:#fff;
    flex-shrink:0; margin-left:auto; padding-right:6px;
    white-space:nowrap;
}

/* Круглая кнопка-статус справа */
.withdrawal-status-dot{
    width:44px; height:44px; min-width:44px;
    border-radius:50%;
    display:flex; align-items:center; justify-content:center;
    flex-shrink:0;
    border:1px solid rgba(255,255,255,.08);
    background:#1e1e26;
}
.withdrawal-status-dot svg{ width:19px; height:19px; }
.withdrawal-status-dot.st-pending{ background:rgba(245,166,35,.12); border-color:rgba(245,166,35,.3); }
.withdrawal-status-dot.st-pending svg{ stroke:#f5a623; }
.withdrawal-status-dot.st-completed{ background:rgba(74,222,128,.12); border-color:rgba(74,222,128,.3); }
.withdrawal-status-dot.st-completed svg{ stroke:#4ade80; }
.withdrawal-status-dot.st-rejected{ background:rgba(238,58,122,.12); border-color:rgba(238,58,122,.3); }
.withdrawal-status-dot.st-rejected svg{ stroke:#ee3a7a; }

/* Доп. строка меты (паттерн / дата) — под именем, только на десктопе */
.withdrawal-submeta{
    font-size:11px; color:#5f5f6b; margin-top:2px;
    white-space:nowrap; overflow:hidden; text-overflow:ellipsis;
}

/* Информационная плашка снизу */
.withdrawals-info-bar{
    background:#15151b;
    border:1px solid rgba(255,255,255,.05);
    border-radius:20px;
    padding:16px 18px;
    display:flex; align-items:center; gap:14px;
    margin-top:6px;
}
.withdrawals-info-icon{
    width:38px; height:38px; min-width:38px;
    border-radius:12px;
    background:#232330;
    display:flex; align-items:center; justify-content:center;
}
.withdrawals-info-icon svg{ width:18px; height:18px; stroke:#be6853; }
.withdrawals-info-text{ font-size:13px; color:#9a9aa4; line-height:1.5; }

.withdrawals-empty{ text-align:center; padding:60px 20px; color:var(--text-muted); display:none; }
.withdrawals-empty i{ font-size:36px; margin-bottom:12px; display:block; opacity:.5; }

/* Кнопка "Показать ещё" для выводов */
.withdrawals-load-more{
    display:none;
    align-items:center; justify-content:center;
    background:#23232f; border:1px solid var(--border-soft);
    color:#fff; padding:12px 30px; border-radius:12px;
    cursor:pointer; font-weight:600; transition:.2s;
    align-self:center; margin-top:4px;
    font-family:inherit; font-size:14px;
}
.withdrawals-load-more:hover{ background:#2a2a38; }

/* ===== MOBILE ===== */
@media (max-width:900px){
    .container.main{ margin-top:18px; }
    .profile-top{ grid-template-columns:1fr; gap:10px; margin-bottom:10px; }
    .profile-user-card{ padding:16px; }
    .profile-avatar{ width:52px; height:52px; border-radius:14px; font-size:20px; }
    .profile-name-row b{ font-size:15px; }
    .profile-balance-amount{ font-size:18px; }
    .btn-topup{
        padding:0; width:42px; height:42px; min-width:42px;
        border-radius:12px; justify-content:center; gap:0;
    }
    .btn-topup .btn-topup-text{ display:none; }
    .profile-user-actions{ flex-direction:row; gap:8px; }
    .btn-transfer{
        padding:0; width:42px; height:42px; min-width:42px;
        border-radius:12px; justify-content:center; gap:0; font-size:0;
    }
    .profile-highlight-card{ padding:14px; }
    .profile-highlight-title{ margin-bottom:8px; font-size:11px; }
    .profile-highlight-img{ height:60px; margin-bottom:8px; }
    .profile-highlight-img img{ max-height:60px; }
    .inventory-tabs{ grid-template-columns:1fr; margin-bottom:10px; margin-top:4px; }
    .inventory-tab{
        padding:14px 0; justify-content:flex-start; padding-left:18px;
        border-right:none; border-bottom:1px solid var(--border-soft); font-size:13px;
    }
    .inventory-tab:last-child{ border-bottom:none; }
    .inventory-toolbar{ flex-wrap:wrap; padding:14px 16px; gap:10px; }
    .toolbar-left{ font-size:13px; }
    .toolbar-right{ gap:12px; }
    .btn-sell-all{ padding:10px 14px; font-size:13px; }
    .inventory-grid{
        grid-template-columns:repeat(2,1fr); gap:10px;
    }
    .item-card{ min-height:185px; padding:12px 12px 46px 16px; }
    .item-card img.item-skin{ max-width:130px; height:80px; margin:22px auto 8px; }
    .item-card-name{ font-size:12px; }

    .withdrawal-card{ border-radius:20px; padding:12px 14px; gap:12px; }
    .withdrawal-icon{ width:52px; height:52px; }
    .withdrawal-icon img{ width:52px; height:52px; }
    .withdrawal-category{ font-size:11px; }
    .withdrawal-name{ font-size:14px; }
    .withdrawal-price{ font-size:19px; }
    .withdrawal-status-dot{ width:38px; height:38px; min-width:38px; }
    .withdrawal-status-dot svg{ width:16px; height:16px; }
    .withdrawal-submeta{ display:none; } /* на телефоне скрыто, как в макете */
    .withdrawals-info-bar{ padding:14px; border-radius:18px; }
    .withdrawals-info-text{ font-size:12.5px; }
}
@media (max-width:380px){
    .toolbar-right{ width:100%; justify-content:space-between; }
}

/* ===== МОДАЛКА "ПЕРЕВЕСТИ ГОЛДУ ДРУГУ" ===== */
.tr-modal-backdrop{
    display:none; position:fixed; inset:0; z-index:9999;
    background:rgba(8,8,10,.72); backdrop-filter:blur(3px);
    align-items:center; justify-content:center; padding:20px;
}
.tr-modal-backdrop.is-open{ display:flex; }
.tr-modal{
    width:100%; max-width:420px;
    background:linear-gradient(165deg,#20202a,#17171d);
    border:1px solid var(--border-soft);
    border-radius:20px;
    padding:26px 24px 24px;
    box-shadow:0 30px 60px -20px rgba(0,0,0,.6);
    animation:trPop .28s cubic-bezier(.22,1,.36,1);
}
@keyframes trPop{
    from{ opacity:0; transform:scale(.92) translateY(8px); }
    to  { opacity:1; transform:scale(1) translateY(0); }
}
.tr-modal-head{ display:flex; align-items:center; justify-content:space-between; margin-bottom:18px; }
.tr-modal-title{ font-size:16px; font-weight:800; color:#fff; display:flex; align-items:center; gap:10px; }
.tr-modal-title i{ color:var(--green); }
.tr-modal-close{
    width:30px; height:30px; border-radius:50%; border:1px solid var(--border-soft);
    background:#22222e; color:var(--text-muted); cursor:pointer;
    display:flex; align-items:center; justify-content:center; font-size:13px; transition:.15s;
}
.tr-modal-close:hover{ color:#fff; border-color:rgba(255,255,255,.2); }

.tr-search-wrap{ position:relative; margin-bottom:14px; }
.tr-search-wrap i{ position:absolute; left:14px; top:50%; transform:translateY(-50%); color:var(--text-muted); font-size:13px; }
.tr-search-input{
    width:100%; background:#15151b; border:1px solid var(--border-soft);
    border-radius:12px; padding:13px 14px 13px 38px; color:#fff; font-size:14px;
    font-family:inherit; outline:none; transition:border-color .15s;
}
.tr-search-input:focus{ border-color:rgba(255,255,255,.25); }

.tr-results{ display:flex; flex-direction:column; gap:6px; max-height:260px; overflow-y:auto; margin-bottom:4px; }
.tr-result-row{
    display:flex; align-items:center; gap:12px; padding:10px 12px;
    border-radius:12px; cursor:pointer; transition:background .15s;
    border:1px solid transparent;
}
.tr-result-row:hover{ background:#22222e; border-color:var(--border-soft); }
.tr-result-avatar{
    width:38px; height:38px; border-radius:10px; object-fit:cover; flex-shrink:0;
    background:linear-gradient(135deg,var(--pink),#ff7aa8);
    display:flex; align-items:center; justify-content:center; color:#fff; font-weight:700; font-size:15px;
}
.tr-result-info{ min-width:0; }
.tr-result-name{ font-size:13.5px; font-weight:700; color:#fff; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.tr-result-uid{ font-size:11px; color:var(--text-muted); }
.tr-empty-hint{ text-align:center; color:var(--text-muted); font-size:13px; padding:22px 10px; }
.tr-spinner{ text-align:center; color:var(--text-muted); font-size:13px; padding:14px 10px; }

/* ── шаг 2: подтверждение суммы ── */
.tr-selected-user{
    display:flex; align-items:center; gap:12px;
    background:#15151b; border:1px solid var(--border-soft);
    border-radius:14px; padding:14px; margin-bottom:16px;
}
.tr-selected-avatar{
    width:48px; height:48px; border-radius:12px; object-fit:cover; flex-shrink:0;
    background:linear-gradient(135deg,var(--pink),#ff7aa8);
    display:flex; align-items:center; justify-content:center; color:#fff; font-weight:700; font-size:18px;
}
.tr-selected-name{ font-size:14.5px; font-weight:800; color:#fff; }
.tr-selected-uid{ font-size:11.5px; color:var(--text-muted); margin-top:2px; }
.tr-change-user{
    margin-left:auto; background:none; border:none; color:var(--green);
    font-size:12px; font-weight:600; cursor:pointer; font-family:inherit;
}

.tr-amount-label{ font-size:12px; color:var(--text-muted); margin-bottom:8px; text-transform:uppercase; letter-spacing:.5px; }
.tr-amount-wrap{ position:relative; margin-bottom:8px; }
.tr-amount-input{
    width:100%; background:#15151b; border:1px solid var(--border-soft);
    border-radius:12px; padding:15px 46px 15px 16px; color:#fff; font-size:20px; font-weight:700;
    font-family:inherit; outline:none; transition:border-color .15s;
}
.tr-amount-input:focus{ border-color:var(--green); }
.tr-amount-wrap svg{ position:absolute; right:16px; top:50%; transform:translateY(-50%); width:20px; height:20px; color:var(--green); }
.tr-balance-hint{ font-size:12px; color:var(--text-muted); margin-bottom:20px; display:flex; justify-content:space-between; }
.tr-balance-hint b{ color:#fff; }
.tr-max-btn{ color:var(--green); cursor:pointer; font-weight:700; }

.tr-actions{ display:flex; gap:12px; }
.tr-btn-cancel, .tr-btn-confirm{
    flex:1; padding:13px 0; border-radius:12px; border:none; cursor:pointer;
    font-weight:700; font-size:14px; font-family:inherit; transition:filter .15s, opacity .15s;
}
.tr-btn-cancel{ background:#2a2a36; color:#fff; }
.tr-btn-cancel:hover{ filter:brightness(1.15); }
.tr-btn-confirm{ background:var(--green); color:#0b1410; display:flex; align-items:center; justify-content:center; gap:8px; }
.tr-btn-confirm:hover{ filter:brightness(1.08); }
.tr-btn-confirm:disabled{ opacity:.55; cursor:default; filter:none; }
.tr-error{ color:#eb4b4b; font-size:12.5px; margin:-8px 0 14px; display:none; }
.tr-error.is-visible{ display:block; }

/* ===== TOAST-УВЕДОМЛЕНИЕ (угол экрана) ===== */
.tr-toast{
    position:fixed; top:20px; right:20px; z-index:10001;
    display:flex; align-items:center; gap:12px;
    background:linear-gradient(165deg,#1c2a20,#151a17);
    border:1px solid rgba(74,222,128,.35);
    border-radius:14px; padding:14px 18px 14px 14px;
    box-shadow:0 20px 40px -14px rgba(0,0,0,.55), 0 0 0 1px rgba(74,222,128,.08);
    transform:translateX(120%); opacity:0; transition:transform .38s cubic-bezier(.22,1,.36,1), opacity .38s;
    max-width:340px;
}
.tr-toast.is-visible{ transform:translateX(0); opacity:1; }
.tr-toast-icon{
    width:36px; height:36px; min-width:36px; border-radius:50%;
    background:rgba(74,222,128,.15); border:1px solid rgba(74,222,128,.35);
    display:flex; align-items:center; justify-content:center; color:#4ade80;
}
.tr-toast-icon svg{ width:18px; height:18px; }
.tr-toast-title{ font-size:13.5px; font-weight:800; color:#fff; }
.tr-toast-sub{ font-size:12px; color:var(--text-muted); margin-top:2px; }

@media (max-width:480px){
    .tr-toast{ left:12px; right:12px; top:14px; max-width:none; }
    .tr-modal{ padding:22px 18px 20px; }
}

/* ===== AURAWIN StatTrak icon in profile ===== */
.profile-st-icon{
    position:relative!important;
    top:2px!important;
    display:inline-flex!important;
    align-items:center!important;
    justify-content:center!important;
    width:16px!important;
    height:16px!important;
    margin-right:2px!important;
    flex:0 0 16px!important;
    vertical-align:baseline!important;
    line-height:1!important;
}
.profile-st-icon img{
    display:block!important;
    width:16px!important;
    height:16px!important;
    object-fit:contain!important;
}
.item-card-name .profile-st-icon,
.drop-name .profile-st-icon{
    margin-right:2px!important;
}
@media(max-width:700px){
    .profile-st-icon{
        top:2px!important;
        width:14px!important;
        height:14px!important;
        flex-basis:14px!important;
        margin-right:2px!important;
    }
    .profile-st-icon img{
        width:14px!important;
        height:14px!important;
    }
}


/* ===== EDIT USERNAME ===== */
.profile-name-edit{width:27px;height:27px;display:inline-flex;align-items:center;justify-content:center;border:1px solid rgba(255,255,255,.07);border-radius:8px;background:#17171e;color:#858895;cursor:pointer;transition:.18s;padding:0}
.profile-name-edit:hover{color:#fff;border-color:rgba(255,54,84,.28);background:#202028;transform:translateY(-1px)}
.profile-name-edit i{font-size:11px}
.un-modal-backdrop{display:none;position:fixed;inset:0;z-index:10050;background:rgba(6,6,10,.78);backdrop-filter:blur(5px);align-items:center;justify-content:center;padding:18px}
.un-modal-backdrop.is-open{display:flex}
.un-modal{width:100%;max-width:410px;background:linear-gradient(165deg,#1b1b24,#111117);border:1px solid rgba(255,255,255,.075);border-radius:19px;padding:22px;box-shadow:0 28px 70px rgba(0,0,0,.58);animation:unPop .2s cubic-bezier(.22,1,.36,1)}
@keyframes unPop{from{opacity:0;transform:translateY(8px) scale(.96)}to{opacity:1;transform:none}}
.un-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:17px}
.un-title{font-size:15px;font-weight:850;color:#fff}
.un-close{width:31px;height:31px;border-radius:9px;border:1px solid rgba(255,255,255,.07);background:#202028;color:#8c8f9d;cursor:pointer;font-size:19px}
.un-label{display:block;color:#858895;font-size:11px;margin-bottom:7px}
.un-input{width:100%;box-sizing:border-box;background:#0e0e14;border:1px solid rgba(255,255,255,.08);border-radius:12px;padding:13px 14px;color:#fff;font:600 14px inherit;outline:none;transition:.18s}
.un-input:focus{border-color:rgba(255,54,84,.42);box-shadow:0 0 0 3px rgba(255,54,84,.06)}
.un-hint{font-size:10.5px;color:#686b78;margin-top:7px;line-height:1.4}
.un-error{display:none;color:#ff667d;font-size:11.5px;margin-top:9px}
.un-error.show{display:block}
.un-actions{display:flex;gap:9px;margin-top:18px}
.un-btn{flex:1;border:0;border-radius:11px;padding:12px;font:750 13px inherit;cursor:pointer}
.un-cancel{background:#24242d;color:#fff}
.un-save{background:linear-gradient(105deg,#9c1932,#e73754);color:#fff;box-shadow:0 8px 20px rgba(190,31,61,.18)}
.un-save:disabled{opacity:.55;cursor:default}
@media(max-width:480px){.un-modal{padding:19px;border-radius:16px}.profile-name-edit{width:25px;height:25px}}

</style>

<style id="aurawin-profile-v2">
html,body{background:#0c0d11!important}
.container.main{max-width:1280px;margin-top:20px!important;padding-bottom:60px}

/* ───── шапка ───── */
.pf-hero{background:#14151b;border:1px solid #23252f;border-radius:20px;overflow:hidden;margin-bottom:14px}
.pf-main{
  display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:22px;align-items:center;padding:24px;
  background:radial-gradient(600px 220px at 0 0,rgba(229,53,74,.16),transparent 70%);
}
.profile-avatar-wrap{position:relative;cursor:pointer}
.avatar-hit-area{width:96px!important;height:96px!important;border-radius:22px!important;box-shadow:0 0 0 1px rgba(255,255,255,.1)}
.profile-avatar{width:96px!important;height:96px!important;border-radius:22px!important;font-size:36px!important;background:linear-gradient(145deg,#e5354a,#7d1424)}
.avatar-upload-overlay{border-radius:22px!important}
.pf-cam{position:absolute;right:-6px;bottom:-6px;width:30px;height:30px;border-radius:10px;background:#252834;border:3px solid #14151b;display:flex;align-items:center;justify-content:center;color:#c9ccd6;font-size:11px}
.pf-id{min-width:0;display:flex;flex-direction:column;align-items:flex-start;gap:9px}
.profile-name-row{display:flex;align-items:center;gap:10px;max-width:100%}
.profile-name-row b{font-size:24px!important;font-weight:800;color:#fff;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.profile-name-edit{flex:0 0 auto}
.profile-id-pill{font-size:11px!important;padding:4px 10px!important;background:#1c1e27!important}
.pf-level{width:100%;max-width:380px}
.pf-level-row{display:flex;justify-content:space-between;gap:10px;font-size:12px;color:#8b8f9e;margin-bottom:6px;font-variant-numeric:tabular-nums}
.pf-level-num{color:#fff;font-weight:700}
.pf-bar{height:7px;border-radius:7px;background:#252834;overflow:hidden}
.pf-bar i{display:block;height:100%;border-radius:7px;background:linear-gradient(90deg,#b8203a,#ff5266)}
.pf-wallet{display:flex;flex-direction:column;gap:12px;min-width:220px;padding:16px;border-radius:16px;background:#0f1015;border:1px solid #23252f}
.pf-label{font-size:11px;color:#8b8f9e;text-transform:uppercase;letter-spacing:.8px}
.profile-balance-amount{font-size:26px!important;gap:6px;color:#f5b545!important}
.btn-topup{justify-content:center;text-decoration:none;padding:12px 18px;border-radius:12px;font-weight:800;font-size:14px;color:#241500!important;background:linear-gradient(180deg,#ffd16c,#f0a32a);box-shadow:inset 0 -2px 0 rgba(120,65,0,.35)}
.pf-stats{display:grid;grid-template-columns:repeat(3,1fr);border-top:1px solid #23252f}
.pf-stats>div{padding:14px 12px;text-align:center;border-left:1px solid #23252f;min-width:0}
.pf-stats>div:first-child{border-left:0}
.pf-stats b{display:block;font-size:19px;color:#fff;font-weight:800;font-variant-numeric:tabular-nums;white-space:nowrap}
.pf-stats b.gold{color:#f5b545}
.pf-stats span{display:block;font-size:11px;color:#8b8f9e;margin-top:3px}

/* ───── витрина ───── */
.profile-top{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-bottom:14px}
.pf-card{--c:245,181,69;display:flex;flex-direction:column;align-items:center;text-align:center;padding:16px 14px;border-radius:18px;min-width:0;
  border:1px solid #23252f;background:linear-gradient(0deg,rgba(var(--c),.09),transparent 55%),#14151b;
  box-shadow:inset 0 -2px 0 rgba(var(--c),.7);transition:transform .18s,border-color .18s}
.pf-card.is-red{--c:229,53,74}
.pf-card.is-blue{--c:75,125,255}
@media(hover:hover){.pf-card:hover{transform:translateY(-3px);border-color:rgba(var(--c),.45)}}
.pf-card header{align-self:flex-start;font-size:11px;font-weight:800;color:#8b8f9e;text-transform:uppercase;letter-spacing:1px}
.pf-art{height:118px;width:100%;display:flex;align-items:center;justify-content:center;margin:8px 0;
  background:radial-gradient(closest-side,rgba(var(--c),.17),transparent)}
.pf-art img{max-width:100%;max-height:108px;object-fit:contain;filter:drop-shadow(0 8px 10px rgba(0,0,0,.45))}
.pf-art .ph-icon,.pf-art.no-img img{display:none}
.pf-art.no-img .ph-icon{display:block;width:84px;height:84px;color:rgb(var(--c))}
.ph-icon{fill:none;stroke:currentColor;stroke-width:2.4;stroke-linecap:round;stroke-linejoin:round}
.ph-icon .f{fill:currentColor;fill-opacity:.16;stroke:none}
.pf-title{width:100%;font-size:13px;font-weight:700;color:#fff;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-bottom:10px}
.pf-title.muted{color:#8b8f9e;font-weight:600}
.pf-chip{margin-top:auto;display:inline-block;padding:7px 14px;border-radius:10px;font-size:12px;font-weight:800;text-decoration:none;color:#e9eaf0;background:#1e2029;border:1px solid #2c2f3b}
a.pf-chip:hover{color:#fff;border-color:rgba(var(--c),.7)}
.pf-chip.gold{color:#f5b545}
.pf-chip.win{color:#55d991}
.pf-chip.lose{color:#ff7187}

/* ───── вкладки, панель, инвентарь ───── */
.inventory-tabs{gap:6px;padding:6px;background:#14151b;border:1px solid #23252f;border-radius:16px;margin-bottom:10px}
.inventory-tab{border:0!important;border-radius:11px;padding:13px 0}
.inventory-tab.active{background:#252834;color:#fff}
.inventory-toolbar{background:#14151b;border:1px solid #23252f;padding:14px 18px}
.btn-sell-all{background:#e5354a;border-radius:11px}
.switch.on{background:#e5354a}
.switch.on::after{background:#fff}
.inventory-grid{gap:12px;margin-top:14px}
.item-card{background-color:#14151b}
.inv-empty{display:none;flex-direction:column;align-items:center;text-align:center;gap:8px;padding:38px 20px;border:1px dashed #2c2f3b;border-radius:18px;color:#8b8f9e;font-size:13px}
.inv-empty .ph-icon{width:76px;height:76px;color:#e5354a}
.inv-empty b{color:#fff;font-size:16px}
.inv-empty .btn-topup{display:inline-flex;width:auto;height:auto;margin-top:8px;padding:11px 20px}
#loadMoreBtn,.withdrawals-load-more{background:#1e2029!important;border-color:#2c2f3b!important}
.withdrawal-card,.withdrawals-info-bar{background:#14151b;border-color:#23252f;border-radius:16px}
.tr-toast{z-index:100001}
#sellModal>div{background:#14151b!important;border-color:#2c2f3b!important}

@media(max-width:900px){
  .container.main{margin-top:12px!important;padding-left:12px!important;padding-right:12px!important;padding-bottom:100px}
  .pf-main{grid-template-columns:auto minmax(0,1fr);gap:14px;padding:16px}
  .avatar-hit-area,.profile-avatar{width:72px!important;height:72px!important;border-radius:18px!important}
  .avatar-upload-overlay{border-radius:18px!important}
  .profile-name-row b{font-size:18px!important}
  .pf-wallet{grid-column:1/-1;flex-direction:row;align-items:center;justify-content:space-between;min-width:0;padding:12px 12px 12px 14px}
  .profile-balance-amount{font-size:21px!important}
  .pf-wallet .btn-topup{width:auto;height:42px;min-width:0;padding:0 16px;gap:7px}
  .pf-stats b{font-size:15px}
  .pf-stats span{font-size:10px}
  .profile-top{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
  .pf-defuse{grid-column:1/-1}
  .pf-card{padding:13px 10px}
  .pf-art{height:92px}
  .pf-art img{max-height:84px}
  .pf-art.no-img .ph-icon{width:66px;height:66px}
  .inventory-tabs{grid-template-columns:1fr 1fr}
  .inventory-tab{justify-content:center;padding:11px 0;border-bottom:0}
}
</style>

<style id="aurawin-inventory-v3">
/* ───── панель ───── */
.inventory-toolbar{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;padding:12px 14px 12px 18px;border-radius:16px;margin:0}
.toolbar-left{font-size:13px;font-weight:700;color:#fff}
.total-items-count{min-width:34px;padding:4px 10px;border:0;border-radius:9px;background:#252834;text-align:center;font-size:12px}
.toolbar-right{display:flex;align-items:center;gap:10px}
.sellable-toggle{height:40px;padding:0 12px;border-radius:11px;background:#1c1e27;border:1px solid #2c2f3b;font-size:12px;font-weight:700;color:#c9ccd6;white-space:nowrap}
.switch{flex:0 0 38px}
.btn-sell-all{height:40px;justify-content:center;padding:0 16px;font-size:12px;font-weight:800;white-space:nowrap}

/* ───── сетка ───── */
#inventoryGrid{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:10px;margin-top:10px}
#inventoryGrid .item-card{--c:75,115,255;position:relative;display:flex;flex-direction:column;align-items:center;width:auto;min-width:0;height:auto;min-height:0;margin:0;padding:42px 10px 14px;overflow:hidden;border-radius:14px;background:#16171e;border:1px solid #23252f;text-align:center;box-sizing:border-box;transition:border-color .15s;animation:invIn .25s ease-out}
#inventoryGrid .item-card::before{display:none}
#inventoryGrid .item-card::after{content:""!important;display:block!important;position:absolute;left:50%;bottom:0;width:40px;height:3px;margin-left:-20px;border-radius:3px 3px 0 0;background:rgb(var(--c))}
#inventoryGrid .rarity-gold{--c:255,196,46}
#inventoryGrid .rarity-red{--c:235,75,75}
#inventoryGrid .rarity-pink{--c:229,72,190}
#inventoryGrid .rarity-purple{--c:150,90,255}
#inventoryGrid .rarity-blue{--c:75,115,255}
#inventoryGrid .rarity-goluboy{--c:100,180,235}
@media(hover:hover){#inventoryGrid .item-card:hover{border-color:rgba(var(--c),.5)}}
@keyframes invIn{from{opacity:0}to{opacity:1}}
#inventoryGrid .item-skin{width:100%;max-width:100%;height:88px;margin:0;object-fit:contain;filter:drop-shadow(0 6px 8px rgba(0,0,0,.4))}
#inventoryGrid .item-card-name,#inventoryGrid .item-card-sub{display:block;width:100%;margin:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;line-height:1.35;text-align:center}
#inventoryGrid .item-card-name{margin-top:10px;font-size:12px;font-weight:700;color:#e8e9ee}
#inventoryGrid .item-card-sub{min-height:15px;font-size:11px;font-weight:600;color:#737788}
#inventoryGrid .item-card-price{display:flex;align-items:center;justify-content:center;gap:5px;margin-top:8px;font-size:13px;font-weight:800;color:#f5b545;font-variant-numeric:tabular-nums}
#inventoryGrid .item-card-price svg{width:13px;height:13px}

#inventoryGrid .get-skin-btn{position:static;transform:none;opacity:1;width:100%;height:34px;margin-top:10px;padding:0 6px;border-radius:10px;background:#232530;border:1px solid #2f3240;backdrop-filter:none;-webkit-backdrop-filter:none;color:#fff;font-family:inherit;font-size:11px;font-weight:800;letter-spacing:.3px;text-transform:uppercase;white-space:nowrap;cursor:pointer;transition:background .15s,border-color .15s}
#inventoryGrid .get-skin-btn:hover{transform:none;background:#e5354a;border-color:#e5354a}
#inventoryGrid .item-sell-btn{position:absolute;top:8px;right:8px;left:auto;z-index:3;display:flex;align-items:center;justify-content:center;width:30px;height:30px;padding:0;opacity:1;border-radius:9px;background:#232530;border:1px solid #2f3240;backdrop-filter:none;-webkit-backdrop-filter:none;color:#c9ccd6;cursor:pointer;transition:background .15s,color .15s}
#inventoryGrid .item-sell-btn svg{width:14px;height:14px}
#inventoryGrid .item-sell-btn:hover{transform:none;background:#e5354a;border-color:#e5354a;color:#fff}
#inventoryGrid .item-sell-btn:disabled{opacity:.45;cursor:default}

#inventoryGrid .sold-badge{position:absolute;top:12px;left:9px;z-index:3;padding:4px 8px;border-radius:7px;background:#232530;color:#9a9eac;font-size:9px;font-weight:800;letter-spacing:.4px;line-height:1.2;text-transform:uppercase;white-space:nowrap}
#inventoryGrid .sold-badge.is-red{color:#ff7b8d;background:rgba(229,53,74,.14)}
#inventoryGrid .sold-badge.is-green{color:#55d991;background:rgba(85,217,145,.13)}
#inventoryGrid .sold-badge.is-gold{color:#f5b545;background:rgba(245,181,69,.14)}
#inventoryGrid .is-sold{opacity:1;filter:none;pointer-events:none;background:#121319}
#inventoryGrid .is-sold .item-skin{opacity:.35;filter:grayscale(1)}
#inventoryGrid .is-sold .item-card-name{color:#8b8f9e}
#inventoryGrid .is-sold .item-card-price{color:#737788}
#inventoryGrid .is-sold::after{opacity:.4}
#inventoryGrid .item-card.is-pending{opacity:1;border-color:rgba(245,181,69,.55)!important}

#loadMoreBtn{min-width:200px;height:46px;padding:0 24px!important;border-radius:12px!important;font-family:inherit;font-size:13px;font-weight:800!important}

@media(max-width:900px){
  .inventory-toolbar{padding:12px}
  .toolbar-left{width:100%;justify-content:space-between;padding:0 2px}
  .toolbar-right{width:100%;display:grid;grid-template-columns:1fr 1fr;gap:8px}
  .sellable-toggle{justify-content:space-between;font-size:11px;padding:0 10px;gap:6px}
  #inventoryGrid{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
  #inventoryGrid .item-card{padding:42px 8px 13px}
  #inventoryGrid .item-skin{height:76px}
  #inventoryGrid .get-skin-btn{font-size:10px}
}
@media(max-width:360px){
  .toolbar-right{grid-template-columns:minmax(0,1fr)}
}
</style>

<div class="container main">

    <!-- ===== ШАПКА ПРОФИЛЯ ===== -->
    <section class="pf-hero">
        <div class="pf-main">
            <div class="profile-avatar-wrap" onclick="document.getElementById('avatarFileInput').click()" title="Изменить аватар">
                <div class="avatar-hit-area">
                    <?php if (!empty($user_data['avatar'])): ?>
                        <img src="<?= htmlspecialchars($avatar_src) ?>" class="profile-avatar" id="profileAvatarImg" alt="avatar">
                    <?php else: ?>
                        <div class="profile-avatar" id="profileAvatarImg"><?= htmlspecialchars(mb_strtoupper(mb_substr($user_data['username'], 0, 1))) ?></div>
                    <?php endif; ?>
                    <div class="avatar-upload-overlay" id="avatarOverlay"><i class="fa-solid fa-camera"></i></div>
                </div>
                <input type="file" id="avatarFileInput" accept="image/png,image/jpeg,image/webp,image/gif">
                <span class="pf-cam"><i class="fa-solid fa-camera"></i></span>
            </div>

            <div class="pf-id">
                <div class="profile-name-row">
                    <b id="profileUsername"><?= htmlspecialchars($user_data['username']) ?></b>
                    <button class="profile-name-edit" id="profileNameEdit" type="button" aria-label="Изменить никнейм" title="Изменить никнейм"><i class="fa-solid fa-pen"></i></button>
                </div>
                <span class="profile-id-pill">
                    UID: <?= htmlspecialchars($uid) ?>
                    <i class="fa-regular fa-copy" onclick="navigator.clipboard.writeText('<?= htmlspecialchars($uid) ?>'); showTrToast('UID скопирован')"></i>
                </span>
                <div class="pf-level">
                    <div class="pf-level-row">
                        <span class="pf-level-num">Уровень <?= $lvl ?></span>
                        <?php if ($has_xp): ?><span><?= number_format($xp, 0, '.', ' ') ?> / <?= number_format($xp_max, 0, '.', ' ') ?> XP</span><?php endif; ?>
                    </div>
                    <?php if ($has_xp): ?><div class="pf-bar"><i style="width:<?= $xp_pct ?>%"></i></div><?php endif; ?>
                </div>
            </div>

            <div class="pf-wallet">
                <div>
                    <span class="pf-label">Баланс</span>
                    <div class="profile-balance-amount"><?= round((float)$user_data['balance'], 2) ?> <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 25" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 14a6 2 0 1 0 12 0a6 2 0 1 0 -12 0" /><path d="M3 14v5c0 1.105 2.686 2 6 2s6 -.895 6 -2v-5" /><path d="M9 5a6 2 0 1 0 12 0a6 2 0 1 0 -12 0" /><path d="M9 5v3" /><path d="M18.365 11.656c1.59 -.36 2.635 -.966 2.635 -1.656v-5" /></svg></div>
                </div>
                <a href="/deposit.php" class="btn-topup"><i class="fa-solid fa-plus"></i> Пополнить</a>
            </div>
        </div>

        <div class="pf-stats">
            <div><b><?= number_format((int)$stats['cases'], 0, '.', ' ') ?></b><span>Открыто кейсов</span></div>
            <div><b><?= number_format((int)$stats['drops'], 0, '.', ' ') ?></b><span>Получено предметов</span></div>
            <div><b class="gold"><?= number_format((float)$stats['total'], 0, '.', ' ') ?> G</b><span>Сумма дропов</span></div>
        </div>
    </section>

    <!-- ===== ВИТРИНА ===== -->
    <section class="profile-top">

        <article class="pf-card is-gold">
            <header>Лучший дроп</header>
            <div class="pf-art<?= $best_drop_img ? '' : ' no-img' ?>">
                <?php if ($best_drop_img): ?><img src="<?= htmlspecialchars($best_drop_img) ?>" alt="<?= htmlspecialchars($best_drop_name) ?>" onerror="this.parentNode.classList.add('no-img')"><?php endif; ?>
                <!-- иконка по умолчанию: кубок -->
                <svg class="ph-icon" viewBox="0 0 64 64" aria-hidden="true"><path class="f" d="M20 10h24v14a12 12 0 0 1-24 0z"/><path d="M20 10h24v14a12 12 0 0 1-24 0zM20 15h-9v3a10 10 0 0 0 10 10M44 15h9v3a10 10 0 0 1-10 10M32 36v10M24 54h16M26 54l2-8h8l2 8"/><path d="m32 16 2.200 4.600 5 .700-3.600 3.500.900 5-4.500-2.400-4.500 2.400.9-5-3.600-3.500 5-.7z"/></svg>
            </div>
            <?php if ($best_drop): ?>
                <div class="pf-title"><?php if ($best_drop_stattrak): ?><span class="profile-st-icon" aria-label="StatTrak"><img src="/media/stattrak.png" alt="ST"></span><?php endif; ?><?= htmlspecialchars($best_drop_name) ?></div>
                <div class="pf-chip gold"><?= number_format((float)$best_drop_price, 2) ?> G</div>
            <?php else: ?>
                <div class="pf-title muted">Дропов ещё нет</div>
                <a class="pf-chip" href="/standoff.php">Открыть кейс</a>
            <?php endif; ?>
        </article>

        <article class="pf-card is-red">
            <header>Любимый кейс</header>
            <div class="pf-art<?= $fav_case_img ? '' : ' no-img' ?>">
                <?php if ($fav_case_img): ?><img src="<?= htmlspecialchars($fav_case_img) ?>" alt="<?= htmlspecialchars($fav_case_name) ?>" onerror="this.parentNode.classList.add('no-img')"><?php endif; ?>
                <!-- иконка по умолчанию: оружейный кейс -->
                <svg class="ph-icon" viewBox="0 0 64 64" aria-hidden="true"><rect class="f" x="8" y="20" width="48" height="32" rx="5"/><rect x="8" y="20" width="48" height="32" rx="5"/><path d="M23 20v-5a3 3 0 0 1 3-3h12a3 3 0 0 1 3 3v5M8 31h48M17 31v6h7v-6M40 31v6h7v-6"/></svg>
            </div>
            <?php if ($fav_case): ?>
                <div class="pf-title"><?= htmlspecialchars($fav_case_name) ?></div>
                <div class="pf-chip">Открыто: <?= (int)$fav_case_cnt ?></div>
            <?php else: ?>
                <div class="pf-title muted">Кейс не выбран</div>
                <a class="pf-chip" href="/standoff.php">К кейсам</a>
            <?php endif; ?>
        </article>

        <article class="pf-card is-blue pf-defuse">
            <header>Последний дефюз</header>
            <?php $df_img = $defuse_profile['item_image'] ?? ''; ?>
            <div class="pf-art<?= $df_img ? '' : ' no-img' ?>">
                <?php if ($df_img): ?><img src="<?= htmlspecialchars($df_img) ?>" alt="" onerror="this.parentNode.classList.add('no-img')"><?php endif; ?>
                <!-- иконка по умолчанию: бомба -->
                <svg class="ph-icon" viewBox="0 0 64 64" aria-hidden="true"><circle class="f" cx="28" cy="38" r="17"/><circle cx="28" cy="38" r="17"/><path d="m38 22 5-5 7 7-5 5M47 20c2-6 7-7 10-3M19 36a10 10 0 0 1 8-8M55 25l4 2M52 10v-5"/></svg>
            </div>
            <?php if ($defuse_profile): ?>
                <div class="pf-title"><?= $defuse_profile['won'] ? 'Успех' : 'Проигрыш' ?> · <?= number_format((float)$defuse_profile['roll'], 2) ?>%</div>
                <div class="pf-chip <?= $defuse_profile['won'] ? 'win' : 'lose' ?>"><?= number_format((float)$defuse_profile['payout_value'], 2, '.', ' ') ?> G</div>
            <?php else: ?>
                <div class="pf-title muted">Игр ещё не было</div>
                <a class="pf-chip" href="/defuse/">Играть</a>
            <?php endif; ?>
        </article>

    </section>

    <!-- Табы -->
    <div class="inventory-tabs">
        <button class="inventory-tab active" data-tab="inventory">
            <i class="fa-solid fa-box-archive"></i> Инвентарь
        </button>
        <button class="inventory-tab" data-tab="withdrawals">
            <i class="fa-regular fa-clock"></i> Выводы <span class="tab-count">0</span>
        </button>
    </div>

    <!-- ===== ПАНЕЛЬ ИНВЕНТАРЯ ===== -->
    <div id="inventoryPanel">

        <!-- Тулбар -->
        <div class="inventory-toolbar">
            <div class="toolbar-left">
                Всего предметов <b class="total-items-count"><?= $total_items ?></b>
            </div>
            <div class="toolbar-right">
                <div class="sellable-toggle">
                    Можно продать
                    <div class="switch" id="sellableSwitch"></div>
                </div>
                <button class="btn-sell-all" onclick="sellAllItems()">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"/><path d="M12 18V6"/></svg>
                    Продать все
                </button>
            </div>
        </div>

        <!-- Сетка инвентаря -->
        <div class="inventory-grid" id="inventoryGrid"></div>

        <div class="inv-empty" id="inventoryEmpty">
            <svg class="ph-icon" viewBox="0 0 64 64" aria-hidden="true"><path class="f" d="M10 24 32 13l22 11v22L32 57 10 46z"/><path d="M10 24 32 13l22 11v22L32 57 10 46zM10 24l22 11 22-11M32 35v22M21 18.500l22 11v9"/></svg>
            <b>Здесь пока пусто</b>
            <span>Откройте первый кейс, и предметы появятся в инвентаре</span>
            <a href="/standoff.php" class="btn-topup">Открыть кейс</a>
        </div>

        <div style="display:flex;justify-content:center;margin-top:20px">
            <button id="loadMoreBtn" onclick="loadMore()"
                style="display:none;background:#23232f;border:1px solid var(--border-soft);
                       color:#fff;padding:12px 30px;border-radius:12px;cursor:pointer;font-weight:600;transition:.2s">
                ПОКАЗАТЬ ЕЩЕ
            </button>
        </div>

    </div>

    <!-- ===== ПАНЕЛЬ ВЫВОДОВ ===== -->
    <div class="withdrawals-panel" id="withdrawalsPanel" style="display:none">
        <div id="withdrawalsList"></div>

        <button class="withdrawals-load-more" id="withdrawalsLoadMoreBtn" onclick="loadMoreWithdrawals()">
            ПОКАЗАТЬ ЕЩЕ
        </button>

        <div class="withdrawals-empty" id="withdrawalsEmpty">
            <i class="fa-regular fa-clock"></i>
            <p>У вас пока нет заявок на вывод</p>
        </div>

        <div class="withdrawals-info-bar">
            <div class="withdrawals-info-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            </div>
            <div class="withdrawals-info-text">После начала вывода отменить заявку на вывод не возможно.</div>
        </div>
    </div>

</div>

<!-- Модал продажи всего -->
<div id="sellModal" style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,.7);z-index:9999;align-items:center;justify-content:center">
    <div style="background:#202028;padding:30px;border-radius:20px;border:1px solid #333;width:90%;max-width:400px;text-align:center">
        <div style="margin-bottom:20px">
            <div style="width:60px;height:60px;border:2px solid #e67e22;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto;color:#e67e22;font-size:30px;font-weight:700">!</div>
        </div>
        <p style="color:#fff;font-size:18px;margin-bottom:20px">Вы уверены что хотите продать все предметы?</p>
        <div style="display:flex;gap:15px;justify-content:center">
            <button id="confirmSellBtn" style="padding:12px 30px;border-radius:10px;border:none;background:#e74c3c;color:#fff;cursor:pointer;font-weight:600;flex:1">ДА</button>
            <button onclick="closeSellModal()" style="padding:12px 30px;border-radius:10px;border:none;background:#333;color:#fff;cursor:pointer;font-weight:600;flex:1">ОТМЕНА</button>
        </div>
    </div>
</div>

    </div>
</div>

<!-- Toast-уведомление об успехе -->
<div class="tr-toast" id="trToast">
    <div class="tr-toast-icon">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
    </div>
    <div>
        <div class="tr-toast-title" id="trToastTitle">Успешно переведено</div>
        <div class="tr-toast-sub" id="trToastSub"></div>
    </div>
</div>


<div class="un-modal-backdrop" id="usernameModal">
    <div class="un-modal" role="dialog" aria-modal="true" aria-labelledby="usernameModalTitle">
        <div class="un-head">
            <div class="un-title" id="usernameModalTitle">Изменить никнейм</div>
            <button class="un-close" id="usernameClose" type="button" aria-label="Закрыть">×</button>
        </div>
        <label class="un-label" for="usernameInput">Укажите новый никнейм</label>
        <input class="un-input" id="usernameInput" type="text" maxlength="24" autocomplete="off" value="<?= htmlspecialchars($user_data['username'], ENT_QUOTES) ?>">
        <div class="un-hint">От 3 до 24 символов. Можно использовать буквы, цифры, пробел, «_» и «-».</div>
        <div class="un-error" id="usernameError"></div>
        <div class="un-actions">
            <button class="un-btn un-cancel" id="usernameCancel" type="button">Отмена</button>
            <button class="un-btn un-save" id="usernameSave" type="button">Сохранить</button>
        </div>
    </div>
</div>
<script>
(function(){
    var modal=document.getElementById('usernameModal');
    var edit=document.getElementById('profileNameEdit');
    var close=document.getElementById('usernameClose');
    var cancel=document.getElementById('usernameCancel');
    var save=document.getElementById('usernameSave');
    var input=document.getElementById('usernameInput');
    var error=document.getElementById('usernameError');
    var nameEl=document.getElementById('profileUsername');
    function openModal(){error.classList.remove('show');error.textContent='';input.value=nameEl.textContent.trim();modal.classList.add('is-open');setTimeout(function(){input.focus();input.select()},60)}
    function closeModal(){modal.classList.remove('is-open');input.blur()}
    edit.addEventListener('click',openModal);close.addEventListener('click',closeModal);cancel.addEventListener('click',closeModal);
    modal.addEventListener('click',function(e){if(e.target===modal)closeModal()});
    document.addEventListener('keydown',function(e){if(e.key==='Escape'&&modal.classList.contains('is-open'))closeModal()});
    input.addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();save.click()}});
    save.addEventListener('click',function(){
        var username=input.value.trim();
        error.classList.remove('show');
        if(username.length<3||username.length>24){error.textContent='Никнейм должен содержать от 3 до 24 символов.';error.classList.add('show');return}
        save.disabled=true;save.textContent='Сохраняем...';
        fetch('/api/update_username.php',{method:'POST',headers:{'Content-Type':'application/json'},credentials:'same-origin',body:JSON.stringify({username:username})})
        .then(function(r){return r.json().then(function(d){return {ok:r.ok,data:d}})})
        .then(function(res){
            if(!res.ok||!res.data.success)throw new Error(res.data.message||'Не удалось изменить никнейм');
            nameEl.textContent=res.data.username;
            input.value=res.data.username;
            closeModal();
        })
        .catch(function(e){error.textContent=e.message||'Не удалось изменить никнейм';error.classList.add('show')})
        .finally(function(){save.disabled=false;save.textContent='Сохранить'});
    });
})();
</script>

<script>
(function(){
    var AVATAR_MAX_BYTES = 5 * 1024 * 1024; // 5 МБ
    var AVATAR_ALLOWED_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    var input = document.getElementById('avatarFileInput');
    if (!input) return;

    input.addEventListener('change', function(e){
        var file = e.target.files && e.target.files[0];
        if (!file) return;

        if (AVATAR_ALLOWED_TYPES.indexOf(file.type) === -1) {
            showAvatarToast('Неверный формат файла', 'Разрешены JPG, PNG, WEBP, GIF', true);
            e.target.value = '';
            return;
        }
        if (file.size > AVATAR_MAX_BYTES) {
            showAvatarToast('Файл слишком большой', 'Максимальный размер — 5 МБ', true);
            e.target.value = '';
            return;
        }

        var overlay = document.getElementById('avatarOverlay');
        overlay.classList.add('is-loading');
        overlay.innerHTML = '<div class="avatar-spinner"></div>';

        var formData = new FormData();
        formData.append('avatar', file);

        fetch('/api/upload_account_avatar.php', {
            method: 'POST',
            body: formData
        })
        .then(function(r){ return r.json().then(function(data){ return {ok:r.ok, data:data}; }); })
        .then(function(res){
            if (!res.ok || res.data.status !== 'success') {
                throw new Error(res.data.message || 'Не удалось загрузить аватар');
            }
            setAvatarSrc(res.data.avatar);
            showAvatarToast('Аватар обновлён', '', false);
        })
        .catch(function(err){
            showAvatarToast('Ошибка загрузки', err.message, true);
        })
        .finally(function(){
            overlay.classList.remove('is-loading');
            overlay.innerHTML = '<i class="fa-solid fa-camera"></i>';
            e.target.value = '';
        });
    });

    function setAvatarSrc(url) {
        var el = document.getElementById('profileAvatarImg');
        if (el) {
            if (el.tagName === 'IMG') {
                el.src = url + '?t=' + Date.now();
            } else {
                var img = document.createElement('img');
                img.id = 'profileAvatarImg';
                img.className = 'profile-avatar';
                img.alt = 'avatar';
                img.src = url + '?t=' + Date.now();
                el.replaceWith(img);
            }
        }
        var headerAvatar = document.querySelector('#headerAvatar, .header-avatar img, .user-avatar img');
        if (headerAvatar && headerAvatar.tagName === 'IMG') {
            headerAvatar.src = url + '?t=' + Date.now();
        }
    }

    var avatarToastTimer = null;
    function showAvatarToast(title, sub, isError) {
        var existing = document.getElementById('avatarToastEl');
        if (existing) existing.remove();

        var toast = document.createElement('div');
        toast.id = 'avatarToastEl';
        toast.className = 'avatar-toast' + (isError ? ' is-error' : '');
        var esc = function(s){
            var d = document.createElement('div');
            d.textContent = s;
            return d.innerHTML;
        };
        toast.innerHTML =
            '<i class="fa-solid ' + (isError ? 'fa-circle-exclamation' : 'fa-circle-check') + '"></i>' +
            '<div><div class="avatar-toast-text">' + esc(title) + '</div>' +
            (sub ? '<div class="avatar-toast-text" style="color:var(--text-muted);font-size:12px;margin-top:2px">' + esc(sub) + '</div>' : '') +
            '</div>';
        document.body.appendChild(toast);

        requestAnimationFrame(function(){ toast.classList.add('is-visible'); });
        clearTimeout(avatarToastTimer);
        avatarToastTimer = setTimeout(function(){
            toast.classList.remove('is-visible');
            setTimeout(function(){ toast.remove(); }, 200);
        }, 4000);
    }
})();
</script>

<script>
var allItems    = [];
var pageSize    = 20;
var pageOffset  = 0;
var isFiltered  = false;
var INV_COIN = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 14a6 2 0 1 0 12 0a6 2 0 1 0 -12 0"/><path d="M3 14v5c0 1.105 2.686 2 6 2s6 -.895 6 -2v-5"/><path d="M9 5a6 2 0 1 0 12 0a6 2 0 1 0 -12 0"/><path d="M9 5v3"/><path d="M18.365 11.656c1.59 -.36 2.635 -.966 2.635 -1.656v-5"/></svg>';

document.addEventListener('DOMContentLoaded', function(){
    fetch('/api/get_inventory.php')
        .then(function(r){ return r.json(); })
        .then(function(items){
            allItems = Array.isArray(items) ? items : [];
            resetAndRender();
        })
        .catch(function(){ resetAndRender(); });

    // Подгружаем заявки на вывод сразу, чтобы счётчик на вкладке был актуален
    loadWithdrawals();
});


function profileStIcon(flag){
    return flag
        ? '<span class="profile-st-icon" aria-label="StatTrak"><img src="/media/stattrak.png" alt="ST"></span>'
        : '';
}

function getFiltered() {
    return isFiltered
        ? allItems.filter(function(i){ return i.status === 'active'; })
        : allItems;
}

function resetAndRender() {
    pageOffset = 0;
    document.getElementById('inventoryGrid').innerHTML = '';
    renderChunk();
}

function renderChunk() {
    var filtered = getFiltered();
    var chunk    = filtered.slice(pageOffset, pageOffset + pageSize);
    var grid     = document.getElementById('inventoryGrid');
    var counter  = document.querySelector('.total-items-count');

    counter.textContent = filtered.length;

    var emptyBox = document.getElementById('inventoryEmpty');
    emptyBox.style.display = filtered.length ? 'none' : 'flex';

chunk.forEach(function(item){
var isActive   = item.status === 'active';
var isSoldWD   = item.status === 'sold';       // предмет выведен (реальный вывод скина)
var isSoldGold = item.status === 'sold_gold';  // предмет продан за голду
var isPending  = item.withdraw_status === 'pending';
/* ФИКС: раньше "занятым" считался только status === 'sold'. Любой другой
   не-активный статус (в частности 'upgraded' — предмет, потраченный в
   апгрейде) не подпадал ни под одно условие и карточка рисовалась как
   обычная активная: без бейджа, с рабочей кнопкой "Получить скин". Из-за
   этого потраченные в апгрейде предметы выглядели так, будто они всё ещё
   в инвентаре. Теперь любой статус, который не 'active', не 'sold' и не
   'sold_gold', считается "использованным" (isSpent) и получает свой бейдж,
   а кнопка вывода показывается ТОЛЬКО для активных предметов. */
var isSpent = !isActive && !isSoldWD && !isSoldGold;

var card = document.createElement('div');
var classList = ['item-card', 'rarity-' + (item.rarity || 'blue')];
if (isSoldWD || isSoldGold || isSpent) classList.push('is-sold');
if (isPending) classList.push('is-pending');

card.className = classList.join(' ');

var badgeHtml = '';
if (isPending) {
    badgeHtml = '<div class="sold-badge is-gold">В обработке</div>';
} else if (isSoldGold) {
    badgeHtml = '<div class="sold-badge is-red">Продано</div>';
} else if (isSoldWD) {
    badgeHtml = '<div class="sold-badge is-green">Выведено</div>';
} else if (isSpent) {
    badgeHtml = '<div class="sold-badge">В апгрейде</div>';
}

var parts = String(item.name || '').split(' | ');
card.title = item.name || '';
card.innerHTML =
    badgeHtml +
    (isActive && !isPending
        ? '<button class="item-sell-btn" title="Продать" aria-label="Продать" onclick="sellItem(' + item.id + ', this)">' +
              '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>' +
          '</button>'
        : '') +
    '<img class="item-skin" src="' + escHtml(item.image) + '" alt="' + escHtml(item.name) + '" loading="lazy">' +
    '<div class="item-card-name">' + profileStIcon(item.stattrak) + escHtml(parts[0]) + '</div>' +
    '<div class="item-card-sub">' + escHtml(parts.slice(1).join(' | ')) + '</div>' +
    '<div class="item-card-price">' + escHtml(item.price) + ' ' + INV_COIN + '</div>' +
    (isActive && !isPending
        ? '<button class="get-skin-btn" onclick="withdrawSkin(' + item.id + ')">Получить скин</button>'
        : '');

    card.dataset.dropId = item.id;
    grid.appendChild(card);
});

    pageOffset += chunk.length;

    var btn = document.getElementById('loadMoreBtn');
    btn.style.display = (pageOffset < filtered.length) ? '' : 'none';
}

function loadMore() { renderChunk(); }

/* ── Тумблер "Можно продать" ── */
document.getElementById('sellableSwitch').addEventListener('click', function(){
    this.classList.toggle('on');
    isFiltered = this.classList.contains('on');
    resetAndRender();
});

/* ── Продать все ── */
function sellAllItems() {
    var sellable = allItems.filter(function(i) {
        return i.status === 'active' && i.withdraw_status !== 'pending';
    });

    if (sellable.length === 0) {
        alert('Нет доступных предметов для продажи (некоторые предметы могут быть в обработке вывода)');
        return;
    }
    
    document.getElementById('sellModal').style.display = 'flex';
}
function closeSellModal() {
    document.getElementById('sellModal').style.display = 'none';
}
document.getElementById('confirmSellBtn').addEventListener('click', function(){
    fetch('/api/sell_all.php', { method:'POST' })
        .then(function(r){ return r.json(); })
        .then(function(data){
            if (data.success) location.reload();
            else alert('Ошибка: ' + data.message);
        });
});

/* ── Вывод скина ── */
function withdrawSkin(dropId) {
    window.location.href = '/withdraw/index.php?drop_id=' + dropId;
}

/* Помечает уже отрисованную карточку как "продано за голду" на месте,
   без удаления из DOM: убирает активные кнопки, вешает бейдж "ПРОДАНО". */
function markItemSoldInDom(dropId) {
    var card = document.querySelector('.item-card[data-drop-id="' + dropId + '"]');
    if (!card) return;

    card.classList.add('is-sold');

    var oldBadge = card.querySelector('.sold-badge');
    if (oldBadge) oldBadge.remove();

    var badge = document.createElement('div');
    badge.className = 'sold-badge is-red';
    badge.textContent = 'Продано';
    card.appendChild(badge);

    var sellBtn = card.querySelector('.item-sell-btn');
    if (sellBtn) sellBtn.remove();

    var getBtn = card.querySelector('.get-skin-btn');
    if (getBtn) getBtn.remove();
}

/* ── Продать один конкретный предмет ── */
function sellItem(dropId, btnEl) {
    if (!dropId) return;
    if (btnEl) btnEl.disabled = true;

    fetch('/api/sell_item.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ drop_id: dropId })
    })
    .then(function(r){ return r.json().then(function(data){ return {ok:r.ok, data:data}; }); })
    .then(function(res){
        if (!res.ok || !res.data.success) {
            throw new Error(res.data.message || 'Не удалось продать предмет');
        }

        // Предмет остаётся в инвентаре (как и выведенный), просто меняет статус
        // на "продан за голду" — карточка никуда не пропадает, только теряет
        // активные кнопки и получает бейдж "ПРОДАНО".
        var item = allItems.find(function(i){ return i.id == dropId; });
        if (item) item.status = 'sold_gold';

        if (isFiltered) {
            // Тумблер "Можно продать" включён — в этой выборке показаны только
            // активные предметы, а проданный предмет больше не активен,
            // поэтому убираем его именно из ЭТОЙ (отфильтрованной) выдачи.
            var cardToRemove = document.querySelector('.item-card[data-drop-id="' + dropId + '"]');
            if (cardToRemove) cardToRemove.remove();
        } else {
            markItemSoldInDom(dropId);
        }

        var counter = document.querySelector('.total-items-count');
        if (counter) counter.textContent = getFiltered().length;

        // Обновляем баланс на странице профиля
        var newBalance = parseFloat(res.data.new_balance);
        if (!isNaN(newBalance)) {
            trMyBalance = newBalance;
            var balEl = document.querySelector('.profile-balance-amount');
            if (balEl && balEl.childNodes[0]) balEl.childNodes[0].nodeValue = formatPrice(newBalance) + ' ';

            var balIntEl  = document.getElementById('balInt');
            var balFracEl = document.getElementById('balFrac');
            if (balIntEl && balFracEl) {
                var parts = formatPrice(newBalance).split('.');
                balIntEl.textContent  = parts[0];
                balFracEl.textContent = '.' + (parts[1] || '00');
            }
        }

        showTrToast('Предмет продан', '+' + formatPrice(res.data.price) + ' G');
    })
    .catch(function(e){
        alert(e.message || 'Ошибка при продаже предмета');
        if (btnEl) btnEl.disabled = false;
    });
}

function escHtml(str) {
    return String(str)
        .replace(/&/g,'&amp;').replace(/</g,'&lt;')
        .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

/* =========================================================
   ВКЛАДКА "ВЫВОДЫ" — реальные заявки из withdraw_requests
   Пагинация: по 5 штук, кнопка "Показать ещё"
   ========================================================= */
var allWithdrawals    = [];
var wdPageSize   = 5;
var wdPageOffset = 0;

document.querySelectorAll('.inventory-tab').forEach(function(tabBtn){
    tabBtn.addEventListener('click', function(){
        document.querySelectorAll('.inventory-tab').forEach(function(t){ t.classList.remove('active'); });
        this.classList.add('active');

        var tab = this.getAttribute('data-tab');
        document.getElementById('inventoryPanel').style.display   = (tab === 'inventory')   ? '' : 'none';
        document.getElementById('withdrawalsPanel').style.display = (tab === 'withdrawals') ? '' : 'none';
    });
});

function loadWithdrawals() {
    fetch('/api/get_withdrawals.php')
        .then(function(r){ return r.json(); })
        .then(function(data){
            allWithdrawals = data.items || [];

            var badge = document.querySelector('.inventory-tab[data-tab="withdrawals"] .tab-count');
            if (badge) badge.textContent = allWithdrawals.length;

            var empty = document.getElementById('withdrawalsEmpty');
            var list  = document.getElementById('withdrawalsList');

            if (!allWithdrawals.length) {
                list.innerHTML = '';
                empty.style.display = 'block';
                document.getElementById('withdrawalsLoadMoreBtn').style.display = 'none';
                return;
            }
            empty.style.display = 'none';

            resetAndRenderWithdrawals();
        })
        .catch(function(){});
}

function resetAndRenderWithdrawals() {
    wdPageOffset = 0;
    document.getElementById('withdrawalsList').innerHTML = '';
    renderWithdrawalsChunk();
}

function renderWithdrawalsChunk() {
    var chunk = allWithdrawals.slice(wdPageOffset, wdPageOffset + wdPageSize);
    var list  = document.getElementById('withdrawalsList');

    chunk.forEach(function(it){
        var st = statusMeta(it.status);
        var category = it.sell_skin_name ? it.sell_skin_name : 'Предмет';

        var card = document.createElement('div');
        card.className = 'withdrawal-card';
        card.innerHTML =
            '<div class="withdrawal-icon">' +
                '<img src="' + it.item_image + '" alt="" onerror="this.style.display=\'none\'">' +
            '</div>' +
            '<div class="withdrawal-info">' +
                '<div class="withdrawal-category tag-stattrack">' + escHtml(category) + '</div>' +
                '<div class="withdrawal-name">' + escHtml(it.item_name) + '</div>' +
                '<div class="withdrawal-submeta">' +
                    (it.pattern ? 'Паттерн ' + escHtml(it.pattern) + ' · ' : '') +
                    formatDate(it.created_at) +
                '</div>' +
            '</div>' +
            '<div class="withdrawal-price">' + formatPrice(it.market_price) + '</div>' +
            '<div class="withdrawal-status-dot ' + st.cls + '" title="' + st.label + '">' + st.icon + '</div>';

        list.appendChild(card);
    });

    wdPageOffset += chunk.length;

    var moreBtn = document.getElementById('withdrawalsLoadMoreBtn');
    moreBtn.style.display = (wdPageOffset < allWithdrawals.length) ? 'flex' : 'none';
}

function loadMoreWithdrawals() { renderWithdrawalsChunk(); }

function statusMeta(status) {
    if (status === 'completed') {
        return {
            label: 'Выполнено',
            cls: 'st-completed',
            icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>'
        };
    }
    if (status === 'rejected' || status === 'declined' || status === 'cancelled') {
        return {
            label: 'Отклонено',
            cls: 'st-rejected',
            icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>'
        };
    }
    return {
        label: 'В обработке',
        cls: 'st-pending',
        icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>'
    };
}

function formatDate(str) {
    if (!str) return '';
    return str.replace('T', ' ').substring(0, 16);
}

function formatPrice(val) {
    var n = parseFloat(val) || 0;
    return (n % 1 === 0) ? n.toFixed(0) : n.toFixed(2);
}

/* =========================================================
   ПЕРЕВОД ГОЛДЫ ДРУГУ
   ========================================================= */

function closeTransferModal() {
    document.getElementById('trModalBackdrop').classList.remove('is-open');
    document.getElementById('trSearchInput').value = '';
    document.getElementById('trResults').innerHTML = '<div class="tr-empty-hint">Начните вводить UID или ник, чтобы найти пользователя</div>';
    trSelectedUser = null;
}

function backToSearch() {
    trSelectedUser = null;
    document.getElementById('trStepAmount').style.display = 'none';
    document.getElementById('trStepSearch').style.display = '';
    document.getElementById('trError').classList.remove('is-visible');
}

var trSearchTimer = null;
if (document.getElementById('trModalBackdrop') && document.getElementById('trSearchInput')) {
document.getElementById('trModalBackdrop').addEventListener('click', function(e){
    if (e.target === this) closeTransferModal();
});

document.getElementById('trSearchInput').addEventListener('input', function(){
    var q = this.value.trim();
    clearTimeout(trSearchTimer);

    if (q.length < 1) {
        document.getElementById('trResults').innerHTML = '<div class="tr-empty-hint">Начните вводить UID или ник, чтобы найти пользователя</div>';
        return;
    }

    document.getElementById('trResults').innerHTML = '<div class="tr-spinner">Ищем...</div>';

    trSearchTimer = setTimeout(function(){
        fetch('/api/find_user.php?q=' + encodeURIComponent(q))
            .then(function(r){ return r.json().then(function(data){ return {ok:r.ok, data:data}; }); })
            .then(function(res){
                if (!res.ok || res.data.error) {
                    console.error('find_user.php:', res.data.error, res.data.debug || '');
                    document.getElementById('trResults').innerHTML = '<div class="tr-empty-hint">' + (res.data.error || 'Ошибка поиска') + '</div>';
                    return;
                }
                renderTrResults(res.data.users || []);
            })
            .catch(function(e){
                console.error('find_user.php fetch failed:', e);
                document.getElementById('trResults').innerHTML = '<div class="tr-empty-hint">Не удалось выполнить поиск (см. консоль)</div>';
            });
    }, 300);
});
}

function renderTrResults(users) {
    var box = document.getElementById('trResults');
    if (!users.length) {
        box.innerHTML = '<div class="tr-empty-hint">Никого не нашли — проверьте UID или ник</div>';
        return;
    }
    box.innerHTML = '';
    users.forEach(function(u){
        var row = document.createElement('div');
        row.className = 'tr-result-row';
        var avatarHtml = u.avatar
            ? '<img class="tr-result-avatar" src="' + u.avatar + '" alt="">'
            : '<div class="tr-result-avatar">' + escHtml((u.username || '?').substring(0,1).toUpperCase()) + '</div>';
        row.innerHTML =
            avatarHtml +
            '<div class="tr-result-info">' +
                '<div class="tr-result-name">' + escHtml(u.username) + '</div>' +
                '<div class="tr-result-uid">UID: ' + escHtml(String(u.uid)) + '</div>' +
            '</div>';
        row.addEventListener('click', function(){ selectTrUser(u); });
        box.appendChild(row);
    });
}

function selectTrUser(u) {
    trSelectedUser = u;
    document.getElementById('trStepSearch').style.display = 'none';
    document.getElementById('trStepAmount').style.display = '';

    var avatarBox = document.getElementById('trSelectedAvatarBox');
    avatarBox.innerHTML = u.avatar
        ? '<img src="' + u.avatar + '" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:12px">'
        : escHtml((u.username || '?').substring(0,1).toUpperCase());

    document.getElementById('trSelectedName').textContent = u.username;
    document.getElementById('trSelectedUid').textContent  = 'UID: ' + u.uid;
    document.getElementById('trAmountInput').value = '';
    document.getElementById('trError').classList.remove('is-visible');
    setTimeout(function(){ document.getElementById('trAmountInput').focus(); }, 50);
}

function setMaxAmount() {
    document.getElementById('trAmountInput').value = (trMyBalance % 1 === 0) ? trMyBalance : trMyBalance.toFixed(2);
}

function confirmTransfer() {
    if (!trSelectedUser) return;

    var amount = parseFloat(document.getElementById('trAmountInput').value);
    var errBox = document.getElementById('trError');

    if (!amount || amount <= 0) {
        errBox.textContent = 'Введите сумму перевода';
        errBox.classList.add('is-visible');
        return;
    }
    if (amount > trMyBalance) {
        errBox.textContent = 'Недостаточно средств на балансе';
        errBox.classList.add('is-visible');
        return;
    }
    errBox.classList.remove('is-visible');

    // ФИКС: раньше имя получателя читалось из trSelectedUser ПОСЛЕ
    // closeTransferModal(), а closeTransferModal() обнуляет
    // trSelectedUser (trSelectedUser = null). Из-за этого при обращении
    // к trSelectedUser.username код падал с "Cannot read properties of
    // null", попадал в .catch(), а модалка к этому моменту уже была
    // закрыта — поэтому текст ошибки писался в невидимый блок, и юзер
    // не видел вообще ничего (хотя перевод на сервере уже прошёл
    // успешно). Теперь имя и сумма запоминаются ДО закрытия модалки.
    var toName = trSelectedUser.username;

    var btn = document.getElementById('trConfirmBtn');
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Отправка...';

    fetch('/api/transfer_gold.php', {
        method: 'POST',
        headers: {'Content-Type':'application/json'},
        body: JSON.stringify({ to_user_id: trSelectedUser.id, amount: amount })
    })
    .then(function(r){ return r.json().then(function(data){ return {ok:r.ok, data:data}; }); })
    .then(function(res){
        if (!res.ok || res.data.error) {
            throw new Error(res.data.error || 'Не удалось выполнить перевод');
        }
        trMyBalance = res.data.new_balance;

        closeTransferModal();
        showTrToast('Успешно переведено', amount + ' G пользователю ' + toName);

        // Баланс на самой странице профиля
        var balEl = document.querySelector('.profile-balance-amount');
        if (balEl) balEl.childNodes[0].nodeValue = formatPrice(trMyBalance) + ' ';

        // ФИКС: баланс в ШАПКЕ сайта (header.php, #balInt/#balFrac) — это
        // отдельный виджет со своим DOM, updateBalance() выше его не
        // трогала, поэтому в шапке старая сумма висела до перезагрузки
        // страницы (создавалось впечатление, что деньги "долго
        // списываются"). Обновляем оба узла, если они есть на странице.
        var balIntEl  = document.getElementById('balInt');
        var balFracEl = document.getElementById('balFrac');
        if (balIntEl && balFracEl) {
            var parts = formatPrice(trMyBalance).split('.');
            balIntEl.textContent  = parts[0];
            balFracEl.textContent = '.' + (parts[1] || '00');
        }
    })
    .catch(function(e){
        errBox.textContent = e.message;
        errBox.classList.add('is-visible');
    })
    .finally(function(){
        btn.disabled = false;
        btn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> Подтвердить';
    });
}

var trToastTimer = null;
function showTrToast(title, sub) {
    var toast = document.getElementById('trToast');
    document.getElementById('trToastTitle').textContent = title;
    document.getElementById('trToastSub').textContent = sub || '';
    toast.classList.add('is-visible');
    clearTimeout(trToastTimer);
    trToastTimer = setTimeout(function(){ toast.classList.remove('is-visible'); }, 4000);
}

</script>


<?php require('include/footer.php'); ?>