AURAWIN / STANDOFF 2 — прямые TON и USDT TON (MAINNET)
=====================================================

ВАЖНО
-----
Это live-mainnet интеграция. Пользователь отправляет реальные TON/USDT.
Перед включением проверьте адрес приёма, курс TON/USD и токен TONAPI.
Никогда не помещайте TONAPI token в JS.

ФАЙЛЫ ДЛЯ ЗАГРУЗКИ
------------------
Заменить существующий:
  deposit.php

Добавить в корень сайта:
  ton_create.php
  ton_bind_wallet.php
  ton_pay.php
  ton_status.php
  ton_monitor.php
  ton_api_check.php
  ton-pay.js
  tonconnect-manifest.json

Добавить в system/:
  system/ton_config.php
  system/ton_common.php

Импортировать:
  install_ton_live.sql

Ни один файл Roblox, callback.php, api_handler.php, system/payment_credit.php
или существующая криптооплата не изменяется. TRC20/BEP20/ERC20 Trybit остаются.
Удалён только прежний вариант USDT TON, который шёл через Trybit; вместо него
появились прямые TON и USDT TON через TON Connect.

НАСТРОЙКА
---------
1. Импортируйте install_ton_live.sql в базу сайта.
2. Загрузите файлы в пути из списка выше.
3. Откройте system/ton_config.php и заполните:
   TONAPI_TOKEN               — ваш Mainnet API token из TON Console
   TON_RECEIVE_WALLET         — ваш TON Mainnet адрес получения
   TON_USD_RATE               — курс в USD за 1 TON (например, 5.25 — только пример,
                                обязательно замените актуальным курсом)
   TON_USDT_JETTON_WALLET     — можно оставить пустым; тогда код попробует найти
                                jetton wallet получателя через TONAPI.
4. Убедитесь, что на TON_RECEIVE_WALLET уже активирован кошелёк.
5. Убедитесь, что USDT Jetton wallet получателя развёрнут/активирован и имеет
   правильный адрес. Для первого теста реальными деньгами начните с минимальной
   суммы.
6. Откройте https://aurawin.sbs/tonconnect-manifest.json — должен быть JSON,
   доступный публично по HTTPS.
7. Проверьте ключ и кошелёк командой: php /ABSOLUTE/PATH/TO/SITE/ton_api_check.php\n8. Добавьте CRON (каждую минуту):
   * * * * * /usr/bin/php /ABSOLUTE/PATH/TO/SITE/ton_monitor.php
   Путь к PHP и сайту замените на фактические значения хостинга.
9. Проверьте права на запись файла ton_payment.log (или каталога сайта).

КУРС
----
USDT рассчитывается как USD сумма платежа (1 USDT = 1 USD).
TON рассчитывается по TON_USD_RATE из ton_config.php. TONAPI rates endpoint
не используется для финансового расчёта: документация TONAPI предупреждает,
что их rates предназначены для отображения, а не финансовых операций.
Обновляйте TON_USD_RATE вручную до открытия оплаты TON.

КАК ПРОХОДИТ ОПЛАТА
-------------------
deposit.php -> ton_create.php создаёт pending-запись в payments и метаданные.
ton_pay.php запускает TON Connect. В комментарий блокчейн-перевода записывается
уникальный order_id. Для USDT создаётся стандартный Jetton transfer payload.
ton_monitor.php читает события TONAPI, сверяет сеть, адрес, отправителя, валюту,
Jetton master, точную сумму, комментарий, завершённость и уникальность tx hash.
После совпадения в одной DB-транзакции вызывается существующий
system/payment_credit.php. Он начисляет gold и применяет существующую промо/
реферальную логику. Повторное событие блокируется ton_payment_claims.

Закрытие браузера не останавливает мониторинг: начисление выполняется CRON.

ПРОВЕРКИ ПЕРЕД LIVE
-------------------
- Сначала проверить TONAPI token отдельным запросом к /v2/blockchain/masterchain-head.
- Проверить TON_RECEIVE_WALLET на TONAPI и сверить адрес посимвольно.
- Для USDT сверить Jetton master с официальным адресом:
  EQCxE6mUtQJKFnGfaROTKOt1lZbDiiX1kCixRv7Nw2Id_sDs
- Убедиться, что Cron реально запускается и пишет ton_payment.log.
- Не удалять и не редактировать старые callback.php / api_handler.php.
- Для тестового реального платежа используйте отдельный аккаунт и минимальную
  допустимую сумму. После первой транзакции проверьте payment.status=success,
  ton_payment_claims и users.balance.

ОГРАНИЧЕНИЯ/ПРИМЕЧАНИЯ
---------------------
- Интеграция рассчитана на PHP 7.2+ и использует cURL + PDO.
- Требуется HTTPS для TON Connect manifest.
- TONAPI индексирует транзакции не мгновенно; начисление может занять несколько
  секунд/минут и зависит от CRON/индексации.
- В текущей версии точная сумма должна совпасть с выставленной. Недоплата,
  переплата, неверный комментарий, другой sender или другой Jetton не зачисляются.
  Такие переводы нужно разбирать вручную по ton_payment.log и explorer.
- Курс TON/USD оператор обновляет самостоятельно.
- До реального запуска выполните тестовый платёж с минимальной суммой и
  проверьте соответствие события реальному формату TONAPI для вашего аккаунта.
