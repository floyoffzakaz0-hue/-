<?php
/**
 * Создание платежа методом "Украинская карта".
 * Frontend шлёт { amount, promo } — amount это количество G (внутренняя
 * валюта сайта), а НЕ гривны. Курс G→UAH берём из таблицы settings
 * (gold_to_usd × usd_to_uah_rate) — если вы измените курс в БД,
 * пересчёт подхватится сам, ничего в коде менять не нужно.
 */
session_start();
require_once(__DIR__ . '/system/config.php');
require_once(__DIR__ . '/system/promo_bonus.php');
header('Content-Type: application/json');

// Минимум в G берётся из настроек (админка: Настройки → Карта Украины), по умолчанию 200
$uaMinRaw = false;
try { $uaMinRaw = $pdo->query("SELECT value FROM settings WHERE name = 'ua_card_min_gold' LIMIT 1")->fetchColumn(); } catch (Throwable $e) {}
define('UA_MIN_GOLD', ($uaMinRaw !== false && (int)$uaMinRaw > 0) ? (int)$uaMinRaw : 200);
const UA_MAX_GOLD    = 5000000;  // защитный потолок
const UA_EXPIRE_MIN  = 15;       // минут на оплату
const UA_ADJUST_MAX  = 0.99;     // максимальная надбавка для уникальности (в гривнах)

function respond($arr) { echo json_encode($arr, JSON_UNESCAPED_UNICODE); exit; }

function getRate($pdo) {
    $stmt = $pdo->query("SELECT name, value FROM settings WHERE name IN ('gold_to_usd', 'usd_to_uah_rate')");
    $rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    $goldToUsd = isset($rows['gold_to_usd']) ? (float)$rows['gold_to_usd'] : 0.012;
    $usdToUah  = isset($rows['usd_to_uah_rate']) ? (float)$rows['usd_to_uah_rate'] : 45.6;
    return $goldToUsd * $usdToUah; // сколько UAH стоит 1 G прямо сейчас
}

if (!isset($_SESSION['user_id'])) {
    respond(['status' => 'error', 'code' => 'auth_required', 'error' => 'Чтобы пополнить баланс, сначала войдите в аккаунт']);
}
$userId = (int)$_SESSION['user_id'];

$input     = json_decode(file_get_contents('php://input'), true) ?: [];
$goldAmount = isset($input['amount']) ? (float)$input['amount'] : 0;
$promo     = trim((string)($input['promo'] ?? ''));

if ($goldAmount <= 0 || $goldAmount < UA_MIN_GOLD || $goldAmount > UA_MAX_GOLD) {
    respond(['status' => 'error', 'error' => 'Некорректная сумма пополнения']);
}

$goldToUah = getRate($pdo);
$uahBase   = round($goldAmount * $goldToUah, 2);

// ── Простая защита от флуда — не чаще одного создаваемого платежа в 3 сек ──
$stmt = $pdo->prepare("SELECT created_at FROM payments WHERE user_id = ? AND payment_method = 'UA_CARD' ORDER BY id DESC LIMIT 1");
$stmt->execute([$userId]);
$lastCreated = $stmt->fetchColumn();
if ($lastCreated && (strtotime($lastCreated) > time() - 3)) {
    respond(['status' => 'error', 'error' => 'Не так быстро — подождите пару секунд']);
}

// ── Если у пользователя уже есть незавершённый платёж на ту же сумму — переиспользуем, а не плодим дубли ──
$stmt = $pdo->prepare("
    SELECT * FROM payments
    WHERE user_id = ? AND payment_method = 'UA_CARD' AND status = 'WAITING_PAYMENT' AND expires_at > NOW()
    ORDER BY id DESC LIMIT 1
");
$stmt->execute([$userId]);
$existing = $stmt->fetch(PDO::FETCH_ASSOC);
if ($existing && (float)$existing['amount_gold'] == $goldAmount) {
    $req = $pdo->prepare("SELECT * FROM ua_requisites WHERE id = ?");
    $req->execute([$existing['requisite_id']]);
    $requisite = $req->fetch(PDO::FETCH_ASSOC);
    if ($requisite) respond(buildPaymentResponse($existing, $requisite));
}

try {
    $pdo->beginTransaction();

    // ── Сбрасываем daily_used у реквизитов, если наступил новый день ──
    $pdo->exec("UPDATE ua_requisites SET daily_used = 0, daily_reset_at = CURDATE() WHERE daily_reset_at IS NULL OR daily_reset_at < CURDATE()");

    // ── Выбираем активный реквизит по РЕАЛЬНОЙ сумме в гривнах (лимиты у банка тоже в гривнах) ──
    $stmt = $pdo->prepare("
        SELECT * FROM ua_requisites
        WHERE status = 'ACTIVE'
          AND currency = 'UAH'
          AND ? BETWEEN min_amount AND max_amount
          AND (transaction_limit IS NULL OR ? <= transaction_limit)
          AND (daily_limit IS NULL OR (daily_used + ?) <= daily_limit)
        ORDER BY priority DESC, daily_used ASC
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->execute([$uahBase, $uahBase, $uahBase]);
    $requisite = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$requisite) {
        $pdo->rollBack();
        respond(['status' => 'error', 'error' => 'Метод временно недоступен для этой суммы. Попробуйте другую сумму или способ оплаты']);
    }

    // ── Уникальная сумма к переводу (для сопоставления с банковской выпиской) ──
    $exactAmount = null;
    for ($attempt = 0; $attempt < 20; $attempt++) {
        $adjust    = round(mt_rand(1, (int)(UA_ADJUST_MAX * 100)) / 100, 2); // 0.01 .. 0.99
        $candidate = round($uahBase + $adjust, 2);

        $check = $pdo->prepare("
            SELECT
              (SELECT COUNT(*) FROM payments
               WHERE requisite_id = ? AND exact_amount = ?
                 AND status IN ('WAITING_PAYMENT', 'USER_MARKED_PAID', 'REVIEW'))
              +
              (SELECT COUNT(*) FROM roblox_payments
               WHERE requisite_id = ? AND exact_amount = ?
                 AND status IN ('pending', 'user_marked_paid', 'partial_review'))
        ");
        // Общая уникальность точной суммы для Standoff и Roblox: Monobank webhook
        // должен однозначно определить, в какой из двух внутренних кошельков зачислять перевод.
        $check->execute([$requisite['id'], $candidate, $requisite['id'], $candidate]);
        if ((int)$check->fetchColumn() === 0) { $exactAmount = $candidate; break; }
    }
    if ($exactAmount === null) {
        $pdo->rollBack();
        respond(['status' => 'error', 'error' => 'Не удалось создать платёж, попробуйте ещё раз']);
    }

    $orderId = 'ua_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(3)) . '_pr_' . ($promo !== '' ? $promo : 'none');
    $bonusPreview = preview_promo_bonus($pdo, $promo, $userId, $goldAmount);

    $insert = $pdo->prepare("
        INSERT INTO payments
            (user_id, order_id, provider, payment_method, requisite_id, amount_gold, amount, exact_amount, reserved_uah, status, created_at, expires_at)
        VALUES
            (?, ?, 'ua_card', 'UA_CARD', ?, ?, ?, ?, ?, 'WAITING_PAYMENT', NOW(), DATE_ADD(NOW(), INTERVAL ? MINUTE))
    ");
    $insert->execute([$userId, $orderId, $requisite['id'], $goldAmount, $bonusPreview, $exactAmount, $uahBase, UA_EXPIRE_MIN]);
    $paymentId = (int)$pdo->lastInsertId();

    // Резервируем сумму в дневном лимите реквизита сразу — чтобы два
    // человека не забронировали больше, чем позволяет лимит, пока оба
    // ждут оплаты. Если платёж истечёт/отклонят — резерв освобождается.
    $pdo->prepare("UPDATE ua_requisites SET daily_used = daily_used + ? WHERE id = ?")
        ->execute([$uahBase, $requisite['id']]);

    $pdo->commit();

    $stmt = $pdo->prepare("SELECT * FROM payments WHERE id = ?");
    $stmt->execute([$paymentId]);
    $payment = $stmt->fetch(PDO::FETCH_ASSOC);

    respond(buildPaymentResponse($payment, $requisite));

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    respond(['status' => 'error', 'error' => 'Не удалось создать платёж']);
}

function buildPaymentResponse($payment, $requisite) {
    $expiresInSec = max(0, strtotime($payment['expires_at']) - time());
    $bonusGold = (float)($payment['amount'] ?? 0);
    return [
        'status'          => 'success',
        'type'            => 'card_transfer',
        'payment_id'      => (int)$payment['id'],
        'card'            => $requisite['card_number'] ?: null,
        'iban'            => $requisite['iban'] ?: null,
        'holder'          => $requisite['recipient'],
        'bank'            => $requisite['provider_bank'],
        'amount_uah'      => (float)$payment['exact_amount'],
        'amount_gold'     => (float)$payment['amount_gold'],
        'bonus_gold'      => $bonusGold,
        'total_gold'      => (float)$payment['amount_gold'] + $bonusGold,
        'expires_in'      => $expiresInSec,
        'payment_status'  => $payment['status'],
    ];
}