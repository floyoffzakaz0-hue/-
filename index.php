<?php
// AURAWIN Standoff Clicker — отдельная страница внутри основного сайта.
$projectRoot = dirname(__DIR__);
chdir($projectRoot);
require_once $projectRoot . '/system/config.php';
require_once $projectRoot . '/system/session_boot.php';

if (empty($_SESSION['user_id'])) {
    $_SESSION['after_login_redirect'] = '/clicker/';
    header('Location: /standoff.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];
if (empty($_SESSION['clicker_csrf'])) {
    $_SESSION['clicker_csrf'] = bin2hex(random_bytes(32));
}

try {
    $stmt = $pdo->prepare('SELECT username, avatar FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $clickerUser = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $clickerUser = null;
}
if (!$clickerUser) {
    header('Location: /logout.php');
    exit;
}

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS `clicker_wallets` (
        `user_id` INT(11) NOT NULL,
        `balance` DECIMAL(18,2) NOT NULL DEFAULT 0.00,
        `total_clicks` BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
        `daily_clicks` INT(10) UNSIGNED NOT NULL DEFAULT 0,
        `daily_date` DATE DEFAULT NULL,
        `last_click_ms` BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->prepare('INSERT IGNORE INTO clicker_wallets (user_id, daily_date) VALUES (?, CURDATE())')->execute([$userId]);
    $walletStmt = $pdo->prepare('SELECT balance, total_clicks, daily_clicks, daily_date FROM clicker_wallets WHERE user_id = ? LIMIT 1');
    $walletStmt->execute([$userId]);
    $wallet = $walletStmt->fetch(PDO::FETCH_ASSOC) ?: ['balance'=>'0.00','total_clicks'=>0,'daily_clicks'=>0,'daily_date'=>date('Y-m-d')];
} catch (Throwable $e) {
    error_log('[AURAWIN Clicker] ' . $e->getMessage());
    $wallet = ['balance'=>'0.00','total_clicks'=>0,'daily_clicks'=>0,'daily_date'=>date('Y-m-d')];
}

$walletDate = (string)($wallet['daily_date'] ?? '');
$dailyClicks = ($walletDate === date('Y-m-d')) ? (int)$wallet['daily_clicks'] : 0;
$clickerBaseUrl = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/clicker/index.php')), '/');
if ($clickerBaseUrl === '.') $clickerBaseUrl = '';

require_once $projectRoot . '/include/header.php';
?>
<link rel="stylesheet" href="<?= htmlspecialchars($clickerBaseUrl . '/clicker.css?v=2.0.0', ENT_QUOTES, 'UTF-8') ?>">
<main class="container main aw-clicker" id="awClicker"
      data-csrf="<?= htmlspecialchars($_SESSION['clicker_csrf'], ENT_QUOTES, 'UTF-8') ?>"
      data-api="/clicker/api/click.php">
    <div class="ck-breadcrumb">
        <a href="/standoff.php">STANDOFF 2</a><span>/</span><b>GOLD CLICKER</b>
    </div>

    <section class="ck-heading">
        <div>
            <div class="ck-kicker"><span class="ck-kicker-dot"></span> AURAWIN MINI GAME</div>
            <h1>GOLD <span>CLICKER</span></h1>
            <p>Познакомься с роботом AURAWIN — нажимай, собирай голду и смотри, как он реагирует.</p>
        </div>
        <div class="ck-heading-tag"><i></i> CLICK <span>•</span> EARN <span>•</span> REPEAT</div>
    </section>

    <section class="ck-dashboard" aria-label="Статистика кликера">
        <div class="ck-balance-card">
            <div class="ck-balance-top"><span>ТВОЙ БАЛАНС КЛИКЕРА</span><span class="ck-live"><i></i> LIVE</span></div>
            <div class="ck-balance-value"><span id="ckBalance"><?= number_format((float)$wallet['balance'], 2, '.', ' ') ?></span><small>G</small></div>
            <div class="ck-balance-bottom">
                <span><b id="ckToday"><?= number_format($dailyClicks, 0, '.', ' ') ?></b> кликов сегодня</span>
                <span>+<b id="ckReward">0.01</b> G за клик</span>
            </div>
            <div class="ck-balance-glow"></div>
        </div>
        <div class="ck-stat-card">
            <span class="ck-stat-icon">↗</span><span class="ck-stat-label">ВСЕГО КЛИКОВ</span>
            <b id="ckTotal"><?= number_format((int)$wallet['total_clicks'], 0, '.', ' ') ?></b><small>Твоя активность</small>
        </div>
        <div class="ck-stat-card">
            <span class="ck-stat-icon ck-stat-gold">✦</span><span class="ck-stat-label">НАГРАДА</span>
            <b>0.01 <em>G</em></b><small>За каждое нажатие</small>
        </div>
    </section>

    <section class="ck-game-layout">
        <div class="ck-game-panel">
            <div class="ck-game-topline">
                <div><span class="ck-game-status"></span> ТРЕНИРОВОЧНАЯ ЗОНА</div>
                <div class="ck-combo" id="ckCombo">COMBO <b>x1</b></div>
            </div>
            <div class="ck-scene" id="ckScene" aria-label="Игровая сцена">
                <div class="ck-scene-stars" aria-hidden="true"></div>
                <div class="ck-scene-grid" aria-hidden="true"></div>
                <div class="ck-scene-scan" aria-hidden="true"></div>
                <div class="ck-scene-light ck-light-one" aria-hidden="true"></div>
                <div class="ck-scene-light ck-light-two" aria-hidden="true"></div>
                <div class="ck-scene-building ck-building-left" aria-hidden="true"></div>
                <div class="ck-scene-building ck-building-right" aria-hidden="true"></div>
                <div class="ck-scene-floor" aria-hidden="true"></div>
                <div class="ck-floor-ring ck-ring-one" aria-hidden="true"></div>
                <div class="ck-floor-ring ck-ring-two" aria-hidden="true"></div>
                <div class="ck-robot-wrap" id="ckRobotWrap" role="button" tabindex="0" aria-label="Нажми на робота, чтобы получить награду">
                    <div class="ck-robot-shadow" aria-hidden="true"></div>
                    <img id="ckRobot" class="ck-robot" src="<?= htmlspecialchars($clickerBaseUrl . '/robot.png', ENT_QUOTES, 'UTF-8') ?>" alt="Робот AURAWIN" draggable="false" fetchpriority="high">
                    <div class="ck-robot-aura" aria-hidden="true"></div>
                </div>
                <div class="ck-robot-emote" id="ckEmote" aria-hidden="true"></div>
                <div class="ck-scene-caption"><span>UNIT-01</span><i></i><span>READY FOR ACTION</span></div>
                <div class="ck-click-hint" id="ckHint"><span class="ck-hint-mouse">✦</span><b>НАЖМИ НА РОБОТА</b><small>Он уже ждёт тебя</small></div>
                <div class="ck-hit-flash" id="ckHitFlash" aria-hidden="true"></div>
                <div class="ck-fx-layer" id="ckFxLayer" aria-hidden="true"></div>
            </div>
            <div class="ck-game-footer">
                <div class="ck-game-tip"><span class="ck-tip-icon">✦</span><span>Нажми или коснись робота — он ответит на каждое касание</span></div>
                <div class="ck-tap-counter"><span>КЛИКИ</span><b id="ckSessionClicks">0</b></div>
            </div>
        </div>

        <aside class="ck-side-column">
            <div class="ck-side-card ck-mission-card">
                <div class="ck-side-title"><span>01</span> ТВОЯ ЦЕЛЬ</div>
                <div class="ck-mission-icon">✦</div>
                <h3>Набери обороты</h3>
                <p>Продолжай нажимать на робота, чтобы увеличить баланс кликера.</p>
                <div class="ck-progress-head"><span>ПРОГРЕСС СЕГОДНЯ</span><b id="ckProgressText"><?= number_format(min(100, $dailyClicks / 30), 0) ?>%</b></div>
                <div class="ck-progress"><i id="ckProgressBar" style="width:<?= min(100, $dailyClicks / 30) ?>%"></i></div>
                <small class="ck-progress-note">Цель: 30 кликов за день</small>
            </div>
            <div class="ck-side-card ck-controls-card">
                <div class="ck-side-title"><span>02</span> НАГРАДА</div>
                <div class="ck-control-row"><span><i class="ck-control-dot"></i> Сила клика</span><b>+0.01 G</b></div>
                <div class="ck-control-row"><span><i class="ck-control-dot ck-dot-muted"></i> Улучшения</span><em>СКОРО</em></div>
                <div class="ck-control-row"><span><i class="ck-control-dot ck-dot-muted"></i> Автоклик</span><em>СКОРО</em></div>
                <div class="ck-side-note">Клики и баланс сохраняются на сервере.</div>
            </div>
            <div class="ck-side-card ck-help-card">
                <div class="ck-help-mark">?</div><div><b>Как это работает?</b><p>Кликай по роботу. Награда и статистика сохраняются на сервере.</p></div>
            </div>
        </aside>
    </section>
    <div class="ck-bottom-note"><span></span> AURAWIN <b>GOLD CLICKER</b><span></span></div>
</main>
<script src="<?= htmlspecialchars($clickerBaseUrl . '/clicker.js?v=2.0.0', ENT_QUOTES, 'UTF-8') ?>" defer></script>
<?php require_once $projectRoot . '/include/footer.php'; ?>
