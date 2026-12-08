<?php
require_once(__DIR__ . '/system/config.php');
require_once(__DIR__ . '/include/header.php');
error_reporting(E_ALL & ~E_NOTICE);

/* ── "Код друга" — статус активации текущего пользователя ──
   Один пользователь может активировать код друга ровно один раз
   (UNIQUE KEY uniq_user в migration_friend_codes.sql). */
$friendCodeActivation = null;
if (!empty($_SESSION['user_id'])) {
    try {
        $stmtFc = $pdo->prepare("
            SELECT fca.reward_amount, fc.code
            FROM friend_code_activations fca
            JOIN friend_codes fc ON fc.id = fca.code_id
            WHERE fca.user_id = ?
            LIMIT 1
        ");
        $stmtFc->execute([(int)$_SESSION['user_id']]);
        $friendCodeActivation = $stmtFc->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $friendCodeActivation = null;
    }
}
?>
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
<style>
/* ============================================================
   AURAWIN · БОНУСЫ
   ============================================================ */
:root{
  --bn-bg:#10141b;
  --bn-card:#161b24;
  --bn-card-2:#1b212c;
  --bn-field:#0e1218;
  --bn-line:rgba(255,255,255,.07);
  --bn-line-2:rgba(255,255,255,.12);
  --bn-text:#f3f5f9;
  --bn-muted:#8d95a6;
  --bn-red:#e0404e;
  --bn-red-2:#ea5562;
  --bn-gold:#eaa63f;
  --bn-green:#4ade80;
}

html,body{background:var(--bn-bg)!important}

.bonuses-page{
  min-height:100vh;
  padding:26px 20px 120px;
  background:transparent;
  box-sizing:border-box;
}

/* ---------- Заголовок ---------- */
.bonus-hero{max-width:960px;margin:0 auto 20px;padding:0 4px}
.bonus-hero h1{
  margin:0;
  font-size:32px;font-weight:900;letter-spacing:-.5px;line-height:1.1;
  color:var(--bn-text);
}
.bonus-hero p{margin:8px 0 0;font-size:14.5px;line-height:1.5;color:var(--bn-muted)}

/* ---------- Сетка ---------- */
.bonuses-grid{
  display:grid;
  grid-template-columns:repeat(2,minmax(0,1fr));
  gap:14px;
  max-width:960px;
  margin:0 auto;
}

/* ---------- Карточка ---------- */
.bonus-card{
  position:relative;
  display:flex;flex-direction:column;
  padding:22px;
  border-radius:22px;
  background:linear-gradient(165deg,#1a202b 0%,#141922 70%);
  border:1px solid var(--bn-line);
  overflow:hidden;
  transition:border-color .2s ease, transform .2s ease;
}
.bonus-card:hover{border-color:var(--bn-line-2);transform:translateY(-2px)}
.card-promo{grid-column:1 / -1}

.bonus-card-body-mob{position:relative;z-index:2;display:flex;flex-direction:column;flex:1}

/* плитка-иконка */
.bonus-ico{
  width:46px;height:46px;
  display:flex;align-items:center;justify-content:center;
  margin-bottom:16px;
  border-radius:14px;
  font-size:19px;
  color:var(--bn-red-2);
  background:rgba(224,64,78,.10);
  border:1px solid rgba(224,64,78,.22);
}
.card-promo .bonus-ico{
  color:var(--bn-gold);
  background:rgba(234,166,63,.10);
  border-color:rgba(234,166,63,.24);
}

.bonus-card-title{margin:0 0 6px;font-size:21px;font-weight:800;line-height:1.2;color:var(--bn-text)}
.bonus-card-desc{
  margin:0 0 20px;
  max-width:72%;
  font-size:14px;line-height:1.55;
  color:var(--bn-muted);
  flex:1;
}
.card-promo .bonus-card-desc{max-width:560px;flex:none}

/* Картинка */
.bonus-card-img{
  position:absolute;
  right:14px;top:50%;
  width:112px;height:112px;
  margin-top:-56px;
  object-fit:contain;
  opacity:.95;
  pointer-events:none;
  z-index:1;
}
.card-promo .bonus-card-img{display:none}

/* ---------- Основная кнопка ---------- */
.bonus-btn{
  display:inline-flex;align-items:center;justify-content:center;gap:10px;
  align-self:flex-start;
  height:46px;
  padding:0 20px;
  border:none;
  border-radius:14px;
  background:var(--bn-red);
  color:#fff;
  font-size:15px;font-weight:800;font-family:inherit;
  text-decoration:none;
  cursor:pointer;
  transition:background .2s ease, transform .15s ease;
}
.bonus-btn span{font-size:17px;line-height:1;transition:transform .2s ease}
.bonus-btn:hover{background:var(--bn-red-2);color:#fff}
.bonus-btn:hover span{transform:translateX(3px)}
.bonus-btn:active{transform:scale(.97)}

/* ---------- Промокод ---------- */
.promo-form{display:flex;flex-direction:column;gap:10px;max-width:480px}
.promo-row{display:flex;gap:10px}

.promo-input,
.friendcode-input{
  flex:1 1 auto;
  min-width:0;
  height:52px;
  padding:0 18px;
  border-radius:14px;
  background:var(--bn-field);
  border:1px solid var(--bn-line-2);
  color:var(--bn-text);
  font-size:16px; /* 16px — iOS не зумит */
  font-family:inherit;
  outline:none;
  box-sizing:border-box;
  -webkit-appearance:none;
  appearance:none;
  transition:border-color .2s ease, box-shadow .2s ease;
}
.promo-input::placeholder,
.friendcode-input::placeholder{color:#5f6779;text-transform:none;letter-spacing:0}
.promo-input:focus{border-color:rgba(234,166,63,.55);box-shadow:0 0 0 3px rgba(234,166,63,.08)}
.friendcode-input:focus{border-color:rgba(224,64,78,.6);box-shadow:0 0 0 3px rgba(224,64,78,.10)}

.apply-btn{
  flex:0 0 auto;
  height:52px;
  padding:0 24px;
  border:none;
  border-radius:14px;
  background:var(--bn-gold);
  color:#1b1406;
  font-size:15px;font-weight:800;font-family:inherit;
  white-space:nowrap;
  cursor:pointer;
  transition:filter .2s ease, transform .15s ease;
  -webkit-appearance:none;
}
.apply-btn:hover:not(:disabled){filter:brightness(1.08)}
.apply-btn:active:not(:disabled){transform:scale(.97)}
.apply-btn:disabled{opacity:.55;cursor:default}

.promo-result{
  display:none;align-items:center;
  padding:11px 14px;border-radius:12px;
  font-size:13px;font-weight:600;
}
.promo-result.success{display:flex;background:rgba(74,222,128,.09);color:var(--bn-green)}
.promo-result.error{display:flex;background:rgba(239,68,68,.09);color:#f87171}

.bonus-socials{display:flex;align-items:center;gap:12px;margin-top:20px}
.bonus-socials a{
  width:42px;height:42px;
  display:flex;align-items:center;justify-content:center;
  border-radius:13px;
  background:var(--bn-card-2);
  border:1px solid var(--bn-line);
  color:var(--bn-muted);
  font-size:19px;text-decoration:none;
  transition:color .2s, border-color .2s;
}
.bonus-socials a:hover{color:#fff;border-color:var(--bn-line-2)}
.bonus-socials-label{font-size:13px;color:#667085}

/* ---------- Активированный код друга ---------- */
.friendcode-activated-badge{
  display:flex;align-items:center;gap:12px;
  align-self:flex-start;
  max-width:100%;
  padding:12px 16px;
  border-radius:14px;
  background:rgba(74,222,128,.07);
  border:1px solid rgba(74,222,128,.22);
}
.friendcode-activated-badge i{color:var(--bn-green);font-size:20px;flex-shrink:0}
.friendcode-activated-info{display:flex;flex-direction:column;gap:2px;min-width:0}
.friendcode-activated-code{
  font-size:14px;font-weight:800;color:#fff;letter-spacing:.5px;text-transform:uppercase;
  white-space:nowrap;overflow:hidden;text-overflow:ellipsis;
}
.friendcode-activated-reward{font-size:12.5px;font-weight:600;color:var(--bn-green)}

/* ============================================================
   МОДАЛКА "КОД ДРУГА"
   ============================================================ */
.friendcode-overlay{
  position:fixed;inset:0;
  z-index:2147483600;
  display:flex;align-items:center;justify-content:center;
  padding:20px;
  background:rgba(6,8,12,.72);
  backdrop-filter:blur(8px);
  -webkit-backdrop-filter:blur(8px);
  opacity:0;pointer-events:none;
  transition:opacity .2s ease;
}
.friendcode-overlay.is-open{opacity:1;pointer-events:auto}

.friendcode-modal{
  position:relative;
  width:100%;max-width:400px;
  padding:34px 22px 22px;
  border-radius:26px;
  background:linear-gradient(170deg,#1b212c 0%,#141922 75%);
  border:1px solid var(--bn-line-2);
  box-shadow:0 30px 80px -20px rgba(0,0,0,.75);
  text-align:center;
  box-sizing:border-box;
  transform:translateY(10px) scale(.98);
  transition:transform .22s ease;
}
.friendcode-overlay.is-open .friendcode-modal{transform:none}

.friendcode-close{
  position:absolute;top:14px;right:14px;
  width:34px;height:34px;
  display:flex;align-items:center;justify-content:center;
  border-radius:50%;
  background:rgba(255,255,255,.05);
  border:none;
  color:var(--bn-muted);
  font-size:14px;font-family:inherit;
  cursor:pointer;
  transition:color .15s, background .15s;
}
.friendcode-close:hover{color:#fff;background:rgba(255,255,255,.10)}

.friendcode-icon{
  width:68px;height:68px;
  margin:0 auto 18px;
  display:flex;align-items:center;justify-content:center;
  border-radius:22px;
  background:rgba(224,64,78,.10);
  border:1px solid rgba(224,64,78,.25);
}
.friendcode-icon i{font-size:27px;color:var(--bn-red-2)}

.friendcode-title{margin-bottom:8px;font-size:23px;font-weight:900;color:#fff;letter-spacing:-.2px}
.friendcode-sub{margin:0 auto 24px;max-width:290px;font-size:14.5px;line-height:1.5;color:var(--bn-muted)}
.friendcode-sub b{color:var(--bn-gold);font-weight:800;white-space:nowrap}

.friendcode-input-row{display:flex;flex-direction:column;gap:10px;margin-bottom:0}
.friendcode-input{
  flex:none;
  width:100%;
  height:56px;
  text-align:center;
  font-size:18px;font-weight:700;
  letter-spacing:2px;
  text-transform:uppercase;
}
.friendcode-submit-btn{
  flex:none;
  width:100%;
  height:56px;
  border:none;
  border-radius:14px;
  background:var(--bn-red);
  color:#fff;
  font-size:16px;font-weight:800;font-family:inherit;
  cursor:pointer;
  transition:background .2s, transform .15s;
}
.friendcode-submit-btn:hover:not(:disabled){background:var(--bn-red-2)}
.friendcode-submit-btn:active:not(:disabled){transform:scale(.98)}
.friendcode-submit-btn:disabled{opacity:.6;cursor:default}

.friendcode-result{
  display:none;align-items:center;gap:8px;
  margin-top:12px;
  padding:11px 14px;border-radius:12px;
  text-align:left;font-size:13px;font-weight:600;
}
.friendcode-result.show{display:flex}
.friendcode-result.success{background:rgba(74,222,128,.09);color:var(--bn-green)}
.friendcode-result.error{background:rgba(239,68,68,.09);color:#f87171}
.friendcode-result i{flex-shrink:0}

/* Экран успеха */
.friendcode-success-view{display:none;flex-direction:column;align-items:center;gap:6px;padding:6px 0 4px}
.friendcode-success-view.show{display:flex}
.friendcode-success-icon{
  width:68px;height:68px;margin-bottom:8px;
  display:flex;align-items:center;justify-content:center;
  border-radius:22px;
  background:rgba(74,222,128,.10);
  border:1px solid rgba(74,222,128,.25);
  color:var(--bn-green);
}
.friendcode-success-icon i{font-size:27px}
.friendcode-success-title{font-size:18px;font-weight:800;color:#fff}
.friendcode-success-amount{margin:2px 0 4px;font-size:32px;font-weight:900;color:var(--bn-gold)}
.friendcode-success-hint{font-size:13.5px;color:var(--bn-muted)}

/* ============================================================
   МОБАЙЛ
   ============================================================ */
@media (max-width:700px){
  .bonuses-page{padding:22px 14px 110px}
  .bonus-hero{margin-bottom:16px}
  .bonus-hero h1{font-size:27px}
  .bonus-hero p{font-size:13.5px}

  .bonuses-grid{grid-template-columns:1fr;gap:12px}
  .card-promo{grid-column:auto}

  .bonus-card{padding:20px 18px;border-radius:20px}
  .bonus-ico{width:42px;height:42px;font-size:17px;margin-bottom:14px}
  .bonus-card-title{font-size:19px}
  .bonus-card-desc{max-width:none;font-size:13.5px;margin-bottom:18px}

  /* картинка — только у первой карточки, маленькая, справа сверху */
  .bonus-card-img{width:84px;height:84px;top:18px;right:14px;margin-top:0}
  .card-friend .bonus-card-img{display:none}
  .card-main .bonus-card-title,
  .card-main .bonus-card-desc{padding-right:86px}
  .card-main .bonus-card-desc{padding-right:0;max-width:none}

  .promo-form{max-width:none}
  .promo-row{flex-direction:column}
  .promo-input,.apply-btn{width:100%;flex:none}

  .bonus-btn{height:48px}
}

@media (prefers-reduced-motion:reduce){
  .bonus-card,.bonus-btn,.friendcode-modal,.friendcode-overlay{transition:none}
}

/* Загрузочный экран (используется шапкой сайта) */
.loading-page{
  position:fixed;inset:0;z-index:99999;
  background:var(--bn-bg);
  display:flex;align-items:center;justify-content:center;
}
</style>

<div id="contentpage">

<div class="bonuses-page">

    <section class="bonus-hero">
        <h1>Бонусный центр</h1>
        <p>Промокоды, подарки и награды в одном месте.</p>
    </section>

    <div class="bonuses-grid">

        <!-- ═══ РАЗОВЫЕ БОНУСЫ ═══ -->
        <div class="bonus-card card-main">
            <div class="bonus-card-body-mob">
                <div class="bonus-ico"><i class="fa-solid fa-gift"></i></div>
                <div class="bonus-card-title">Разовые бонусы</div>
                <div class="bonus-card-desc">Подпишись на наш Telegram и TikTok — получи дополнительные бонусы!</div>
                <a href="/bonus/social.php" class="bonus-btn">Перейти <span>→</span></a>
            </div>
            <img class="bonus-card-img"
                 src="/media/bonus/hourglass.png"
                 onerror="this.style.display='none'"
                 alt="">
        </div>

        <!-- ═══ КОД ДРУГА ═══ -->
        <div class="bonus-card card-friend" id="friendCodeCard">
            <div class="bonus-card-body-mob">
                <div class="bonus-ico"><i class="fa-solid fa-user-group"></i></div>
                <div class="bonus-card-title">Код друга</div>

                <?php if ($friendCodeActivation): ?>
                <div class="bonus-card-desc">Ты уже активировал код друга — бонус начислен на баланс.</div>
                <div class="friendcode-activated-badge">
                    <i class="fa-solid fa-circle-check"></i>
                    <div class="friendcode-activated-info">
                        <span class="friendcode-activated-code"><?= htmlspecialchars($friendCodeActivation['code']) ?></span>
                        <span class="friendcode-activated-reward">+<?= number_format((float)$friendCodeActivation['reward_amount'], 2) ?> G начислено</span>
                    </div>
                </div>
                <?php else: ?>
                <div class="bonus-card-desc">Есть код друга? Укажи его и получи случайный бонус — от 1 до 10 G на баланс.</div>
                <button type="button" class="bonus-btn" onclick="openFriendCodeModal()">Ввести код <span>→</span></button>
                <?php endif; ?>
            </div>
        </div>

        <!-- ═══ ПРОМОКОДЫ ═══ -->
        <div class="bonus-card card-promo">
            <div class="bonus-card-body-mob">
                <div class="bonus-ico"><i class="fa-solid fa-ticket"></i></div>
                <div class="bonus-card-title">Бонусные промокоды</div>
                <div class="bonus-card-desc">
                    Подписывайся на Telegram, участвуй в розыгрышах и собирай уникальные промо.
                </div>

                <div class="promo-form">
                    <div class="promo-row">
                        <input id="promocode" type="text" class="promo-input"
                               placeholder="Введите код"
                               autocomplete="off"
                               autocorrect="off"
                               autocapitalize="off"
                               onkeydown="if(event.key==='Enter') active_promocode()">
                        <button type="button" class="apply-btn" onclick="active_promocode()">Применить</button>
                    </div>
                    <div class="promo-result" id="promoResult"></div>
                </div>

                <div class="bonus-socials">
                    <a href="https://t.me/auraanews" title="Telegram" aria-label="Telegram"><i class="fab fa-telegram"></i></a>
                    <span class="bonus-socials-label">Наши социальные сети</span>
                </div>
            </div>
        </div>

    </div>

</div>

<!-- ═══ МОДАЛЬНОЕ ОКНО "КОД ДРУГА" ═══ -->
<div class="friendcode-overlay" id="friendCodeOverlay" onmousedown="onFriendCodeOverlayMouseDown(event)">
    <div class="friendcode-modal" onmousedown="event.stopPropagation()">
        <button type="button" class="friendcode-close" onclick="closeFriendCodeModal()" aria-label="Закрыть">✕</button>

        <div id="friendCodeFormView">
            <div class="friendcode-icon"><i class="fa-solid fa-user-group"></i></div>
            <div class="friendcode-title">Код друга</div>
            <div class="friendcode-sub">Укажи код друга и получи от <b>1 до 10 G</b> на баланс</div>

            <div class="friendcode-input-row">
                <input type="text" id="friendCodeInput" class="friendcode-input" placeholder="Введите код"
                       autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false"
                       onkeydown="if(event.key==='Enter') submitFriendCode()">
                <button type="button" class="friendcode-submit-btn" id="friendCodeSubmitBtn" onclick="submitFriendCode()">Активировать</button>
            </div>

            <div class="friendcode-result" id="friendCodeResult"></div>
        </div>

        <div id="friendCodeSuccessView" class="friendcode-success-view">
            <div class="friendcode-success-icon"><i class="fa-solid fa-check"></i></div>
            <div class="friendcode-success-title">Код активирован!</div>
            <div class="friendcode-success-amount" id="friendCodeSuccessAmount">+0.00 G</div>
            <div class="friendcode-success-hint">Бонус уже зачислен на твой баланс</div>
        </div>
    </div>
</div>

<?php require_once(__DIR__ . '/include/footer.php'); ?>
</div>

<script>
/* ═══════════════════════════════════════════════
   ПРОМОКОД
   ═══════════════════════════════════════════════ */
function active_promocode() {
    var input  = document.getElementById('promocode');
    var result = document.getElementById('promoResult');
    var code   = input.value.trim();

    if (!code) {
        result.className = 'promo-result error';
        result.textContent = 'Введите промокод';
        return;
    }

    fetch('/api/apply_promo.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ code: code }),
        credentials: 'include'
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
        if (data.success) {
            result.className = 'promo-result success';
            result.textContent = '✓ ' + (data.message || 'Промокод успешно применён!');
            input.value = '';
        } else {
            result.className = 'promo-result error';
            result.textContent = '✕ ' + (data.message || 'Промокод не найден или уже использован');
        }
    })
    .catch(function () {
        result.className = 'promo-result error';
        result.textContent = '✕ Ошибка соединения с сервером';
    });
}

/* ═══════════════════════════════════════════════
   МОДАЛЬНОЕ ОКНО "КОД ДРУГА"
   ═══════════════════════════════════════════════ */
function openFriendCodeModal() {
    document.getElementById('friendCodeFormView').style.display = 'block';
    document.getElementById('friendCodeSuccessView').classList.remove('show');

    var result = document.getElementById('friendCodeResult');
    result.className = 'friendcode-result';
    result.textContent = '';

    var input = document.getElementById('friendCodeInput');
    var btn   = document.getElementById('friendCodeSubmitBtn');
    input.value = '';
    input.disabled = false;
    btn.disabled = false;
    btn.textContent = 'Активировать';

    document.getElementById('friendCodeOverlay').classList.add('is-open');
    setTimeout(function () { input.focus(); }, 60);
}

function closeFriendCodeModal() {
    document.getElementById('friendCodeOverlay').classList.remove('is-open');
}

function onFriendCodeOverlayMouseDown(event) {
    if (event.target && event.target.id === 'friendCodeOverlay') closeFriendCodeModal();
}

document.addEventListener('keydown', function (e) {
    var overlay = document.getElementById('friendCodeOverlay');
    if (e.key === 'Escape' && overlay && overlay.classList.contains('is-open')) {
        closeFriendCodeModal();
    }
});

/* Перерисовывает карточку "Код друга" в состояние "активирован" */
function renderFriendCodeActivated(code, reward) {
    var body = document.querySelector('#friendCodeCard .bonus-card-body-mob');
    if (!body) return;

    body.innerHTML =
        '<div class="bonus-ico"><i class="fa-solid fa-user-group"></i></div>' +
        '<div class="bonus-card-title">Код друга</div>' +
        '<div class="bonus-card-desc">Ты уже активировал код друга — бонус начислен на баланс.</div>' +
        '<div class="friendcode-activated-badge">' +
            '<i class="fa-solid fa-circle-check"></i>' +
            '<div class="friendcode-activated-info">' +
                '<span class="friendcode-activated-code"></span>' +
                '<span class="friendcode-activated-reward"></span>' +
            '</div>' +
        '</div>';

    body.querySelector('.friendcode-activated-code').textContent = code;
    body.querySelector('.friendcode-activated-reward').textContent =
        '+' + parseFloat(reward).toFixed(2) + ' G начислено';
}

function submitFriendCode() {
    var input  = document.getElementById('friendCodeInput');
    var btn    = document.getElementById('friendCodeSubmitBtn');
    var result = document.getElementById('friendCodeResult');
    var code   = input.value.trim();

    function showError(msg) {
        result.className = 'friendcode-result error show';
        result.innerHTML = '<i class="fa-solid fa-circle-exclamation"></i><span></span>';
        result.querySelector('span').textContent = msg;
    }

    if (!code) {
        showError('Введите код друга');
        return;
    }

    btn.disabled = true;
    input.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';

    fetch('/api/apply_friend_code.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ code: code }),
        credentials: 'include'
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
        if (data.success) {
            document.getElementById('friendCodeFormView').style.display = 'none';
            document.getElementById('friendCodeSuccessAmount').textContent =
                '+' + parseFloat(data.reward).toFixed(2) + ' G';
            document.getElementById('friendCodeSuccessView').classList.add('show');

            renderFriendCodeActivated(data.code, data.reward);
            setTimeout(closeFriendCodeModal, 1800);
        } else {
            showError(data.message || 'Не удалось активировать код');
            btn.disabled = false;
            input.disabled = false;
            btn.textContent = 'Активировать';

            if (data.already_activated) {
                renderFriendCodeActivated(data.code, data.reward);
            }
        }
    })
    .catch(function () {
        showError('Ошибка соединения с сервером');
        btn.disabled = false;
        input.disabled = false;
        btn.textContent = 'Активировать';
    });
}
</script>
