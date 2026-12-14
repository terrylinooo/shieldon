<h1><img src="../docs/images/logo.svg" alt="Shieldon" width="314" height="75"></h1>

<p>
  <a href="https://github.com/terrylinooo/shieldon/actions/workflows/php.yml"><img src="https://github.com/terrylinooo/shieldon/actions/workflows/php.yml/badge.svg?branch=3.x" alt="Build Status"></a>
  <a href="https://codecov.io/gh/terrylinooo/shieldon"><img src="https://codecov.io/gh/terrylinooo/shieldon/graph/badge.svg?token=C7uZis8Qci" alt="Code Coverage"></a>
  <a href="https://sonarcloud.io/summary/new_code?id=terrylinooo_shieldon"><img src="https://sonarcloud.io/api/project_badges/measure?project=terrylinooo_shieldon&metric=alert_status" alt="Quality Gate Status"></a>
  <a href="https://sonarcloud.io/summary/new_code?id=terrylinooo_shieldon"><img src="https://sonarcloud.io/api/project_badges/measure?project=terrylinooo_shieldon&metric=security_rating" alt="Security Rating"></a>
  <a href="https://packagist.org/packages/shieldon/shieldon"><img src="https://img.shields.io/packagist/v/shieldon/shieldon.svg" alt="Latest Version"></a>
  <a href="https://packagist.org/packages/shieldon/shieldon"><img src="https://img.shields.io/packagist/php-v/shieldon/shieldon.svg" alt="PHP Version"></a>
  <a href="https://github.com/terrylinooo/shieldon/blob/3.x/LICENSE"><img src="https://img.shields.io/packagist/l/shieldon/shieldon.svg" alt="MIT License"></a>
</p>

<p>
  <a href="../README.md">English</a> ·
  <a href="README.zh-tw.md">繁體中文</a> ·
  <a href="README.zh-cn.md">简体中文</a> ·
  <a href="README.ja.md">日本語</a> ·
  <a href="README.ko.md">한국어</a> ·
  <a href="README.fr.md">Français</a> ·
  <a href="README.de.md">Deutsch</a> ·
  <a href="README.es.md">Español</a> ·
  <a href="README.pt.md">Português</a> ·
  <a href="README.it.md">Italiano</a> ·
  <strong>Русский</strong> ·
  <a href="README.tr.md">Türkçe</a> ·
  <a href="README.vi.md">Tiếng Việt</a> ·
  <a href="README.id.md">Bahasa Indonesia</a> ·
  <a href="README.ar.md">العربية</a>
</p>

Веб-файрвол уровня приложений (WAF) для PHP с первоклассной интеграцией для Laravel.

Shieldon проверяет каждый запрос раньше вашего приложения. Он отклоняет
нежелательные IP-адреса и нежелательных ботов, проверяет поисковых роботов через DNS,
отслеживает скорость и характер поведения каждого клиента и показывает CAPTCHA
тем, кто ведёт себя как скрипт. Обычный посетитель после решения проверки
продолжает работу с сайтом, а настойчивый скрипт может быть заблокирован навсегда.
Панель администратора отображает заблокированные запросы и позволяет менять
правила и лимиты без повторного деплоя.

Логика принятия решений написана на чистом PHP (`Shieldon\Core`) без привязки
к фреймворку, поэтому её можно использовать в WordPress или любом другом
PHP-приложении. Для Laravel предусмотрены middleware, конфигурация, миграции,
Artisan-команды, события, уведомления, логирование через очереди и панель
администратора (`Shieldon\Laravel`).

![Панель управления администратора Shieldon: отклонённые, отправленные на проверку и поставленные в очередь запросы за последние 7 дней, статистика блокировок по дням, активные правила и статус настройки.](../docs/images/panel-dashboard.png)

## Как работает защита

![Слои защиты Shieldon: запросы проходят через периферийный список блокировки (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF), отсекающий заблокированных клиентов, затем через необязательный серверный уровень с fail2ban, а затем через middleware файрвола и конвейер проверки в PHP-приложении, возвращающий разрешение, отказ 403, проверку CAPTCHA или очередь 503; временные блокировки остаются внутри приложения, а постоянные блокировки (при эскалации, отключённой по умолчанию) и ручные баны отправляются на периферию и записываются в журнал для fail2ban.](../docs/images/layers.svg)

Каждый запрос проходит через последовательный конвейер этапов внутри вашего
приложения. Правила оценивают параметры самого запроса, а фильтры — поведение
клиента. Подозрительный клиент получает CAPTCHA и временную блокировку; если
он продолжает атаки, его можно заблокировать навсегда, после чего постоянные
блокировки передаются на ваш периферийный файрвол (edge firewall), чтобы
трафик отбрасывался ещё до попадания на сервер. На одном сервере без
периферийного слоя перед ним блокировку на уровне собственного файрвола
сервера может выполнять [fail2ban](../docs/ru/3.x/fail2ban.md). Подробнее см. в
разделе [Принцип работы](../docs/ru/3.x/how-it-works.md).

## Возможности

- **[Правила](../docs/ru/3.x/how-it-works.md)**: списки разрешённых и
  запрещённых IP-адресов, сохранённые блокировки, User-Agent, заголовки и
  обратный DNS.
- **[Доверенные краулеры](../docs/ru/3.x/how-it-works.md)**: проверка Google,
  Bing и других поисковых роботов по DNS; самозванцы отклоняются.
- **[Поведенческие фильтры](../docs/ru/3.x/how-it-works.md)**: частота
  запросов, JavaScript-cookie, Referer, количество сессий на клиента и
  число посетителей онлайн.
- **[CAPTCHA](../docs/ru/3.x/captcha.md)**: изображение, proof-of-work или
  слайдер-пазл без сторонних сервисов, а также reCAPTCHA и Turnstile.
- **[Honeypot](../docs/ru/3.x/honeypot.md)**: скрытые в JavaScript
  URL-ловушки автоматически блокируют сканеры, которые к ним обращаются.
- **[Запросы сканеров](../docs/ru/3.x/scanner-probes.md)**: попытки доступа
  к `/.env`, `/wp-login.php` и другим типичным путям сканеров отклоняются,
  а настойчивые сканеры блокируются.
- **[Компоненты правил](../docs/ru/3.x/rule-components.md)**: изменение порядка,
  включение и отключение этапов, а также создание собственных правил прямо в
  панели.
- **[Периферийные файрволы](../docs/ru/3.x/edge-firewalls.md)**: отправка
  постоянных блокировок в Cloudflare, AWS WAF, Google Cloud Armor или Azure WAF.
- **[Уведомления](../docs/ru/3.x/alerts.md)**: электронная почта, Slack,
  Discord и Telegram с защитой от флуда.
- **[Панель администратора](../docs/ru/3.x/admin-panel.md)**: панель управления,
  правила, журналы, настройки, журнал аудита и проверка состояния системы, а
  также [учётные записи, роли и двухфакторная аутентификация](../docs/ru/3.x/panel-accounts.md).
- **[REST API](../docs/ru/3.x/api.md)** и **[MCP-сервер](../docs/ru/3.x/mcp.md)**:
  интеграция скриптов и ИИ-агентов по API-ключам с поддержкой подтверждений и
  жёстких ограничений для агентов.
- **[Несколько серверов](../docs/ru/3.x/several-servers.md)**: общие хранилища,
  единая синхронизация по расписанию, без привязки состояния к отдельному серверу.
- **[Без Laravel](../docs/ru/3.x/without-laravel.md)**: тот же файрвол для
  чистого PHP или WordPress.

## Требования

- PHP 8.2 или выше.
- Laravel 12 или 13 для интеграции с Laravel (для Laravel 13 требуется PHP 8.3).
- База данных (MySQL, MariaDB, PostgreSQL или SQLite) и общий для всех воркеров
  кэш для счётчиков (Redis, Memcached или база данных; файловый кэш — на одном
  сервере).
- Расширение GD для стандартной графической CAPTCHA.

Подробности приведены в разделе [Установка](../docs/ru/3.x/installation.md).

## Быстрый старт

Установите пакет, опубликуйте его файлы и создайте таблицы в базе данных:

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

Выполните миграцию до включения middleware: файрвол обращается к своим таблицам
при каждом запросе и без них блокирует доступ по принципу fail-closed. Затем
защитите весь сайт, добавив middleware в группу `web` в файле
`bootstrap/app.php`:

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

Если приложение работает за CDN или балансировщиком нагрузки, сначала сообщите
об этом Shieldon (`SHIELDON_TRUSTED_PROXY_PRESET` для edge-сервисов вроде
Cloudflare или `TrustProxies` в Laravel для балансировщика), иначе все
посетители будут выглядеть как IP-адрес прокси и сам прокси будет заблокирован;
см. [Установка](../docs/ru/3.x/installation.md).

Запустите обработчик очередей, так как заблокированные запросы записываются в
журнал через фоновые задачи:

```bash
php artisan queue:work
```

и настройте регулярную очистку в `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

Создайте первую учётную запись панели администратора, проверьте конфигурацию и
войдите по адресу `/shieldon/login`:

```bash
php artisan shieldon:admin create admin
php artisan shieldon:doctor
```

Каждый шаг подробно разобран в разделе [Установка](../docs/ru/3.x/installation.md).

## Документация

В [содержании документации](../docs/ru/3.x/README.md) описан каждый раздел и
приведены проектные документы для контрибьюторов.

- **Начало работы:** [Установка](../docs/ru/3.x/installation.md),
  [Принцип работы](../docs/ru/3.x/how-it-works.md),
  [Конфигурация](../docs/ru/3.x/configuration.md).
- **Защита:** [Компоненты правил](../docs/ru/3.x/rule-components.md),
  [Honeypot](../docs/ru/3.x/honeypot.md),
  [Запросы сканеров](../docs/ru/3.x/scanner-probes.md),
  [Блокировка запросов к чужим сайтам](../docs/ru/3.x/cross-site-bans.md),
  [JavaScript-cookie](../docs/ru/3.x/javascript-cookie.md),
  [Драйверы CAPTCHA](../docs/ru/3.x/captcha.md).
- **Эксплуатация:** [Уведомления](../docs/ru/3.x/alerts.md),
  [Периферийные файрволы](../docs/ru/3.x/edge-firewalls.md),
  [Блокировка на сервере через fail2ban](../docs/ru/3.x/fail2ban.md),
  [Работа на нескольких серверах](../docs/ru/3.x/several-servers.md),
  [Известные ограничения](../docs/ru/3.x/known-limitations.md).
- **Панель администратора и автоматизация:** [Панель администратора](../docs/ru/3.x/admin-panel.md),
  [Учётные записи панели](../docs/ru/3.x/panel-accounts.md),
  [REST API](../docs/ru/3.x/api.md), [ИИ-агенты и MCP](../docs/ru/3.x/mcp.md),
  [Команды Artisan и фасад](../docs/ru/3.x/artisan.md).
- **Вне Laravel:** [Расширение](../docs/ru/3.x/extending.md),
  [Без Laravel](../docs/ru/3.x/without-laravel.md).

## Обновление с версии 2.x

Версия 3.0 написана с нуля. В файле [UPGRADE.md](../UPGRADE.md) описаны все
изменения и порядок миграции с 2.x, начиная с команды
`php artisan shieldon:migrate-config`.
В файле [CHANGELOG.md](../CHANGELOG.md) приведён список изменений по релизам.

## Автор

Создано **Terry Lin** — [terryl.in](https://terryl.in) · [Blog (Русский)](https://terryl.in/ru/blog) · [X (@terrylinooo)](https://x.com/terrylinooo)

## Лицензия

MIT. См. [LICENSE](../LICENSE).
