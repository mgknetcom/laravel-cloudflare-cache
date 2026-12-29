# Laravel Cloudflare Cache (бета)

[English](README.md) | **Български**

[![tests](https://github.com/mgknetcom/laravel-cloudflare-cache/actions/workflows/tests.yml/badge.svg)](https://github.com/mgknetcom/laravel-cloudflare-cache/actions/workflows/tests.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)
![Status: beta](https://img.shields.io/badge/status-beta-orange.svg)

> Пакетът е в бета тестване. Интерфейсът може да се промени преди 1.0.

Изчистване на кеша на Cloudflare за една зона от Laravel: всичко, адреси, тагове, хостове или префикси.
Изчистването става веднага или от опашката; „изчисти всичко“ се събира, така че много поводи в рамките на
минута пращат една заявка. Отговорите могат да носят тагове за кеша, а фалшивият клас улеснява тестовете.

Ползва HTTP клиента на Laravel и няма собствено изискване за Guzzle.

## Инсталиране

Нужни са PHP 8.3 до 8.5 и Laravel 12 (12.25 или по-нов) или 13.

```bash
composer require mgknetcom/laravel-cloudflare-cache
php artisan vendor:publish --tag=cloudflare-cache-config
```

## Настройки

```dotenv
CLOUDFLARE_CACHE_ZONE_ID=your-zone-id
CLOUDFLARE_CACHE_API_TOKEN=your-api-token
```

Нищо не се праща към Cloudflare, докато и двете не са зададени, така че локалната и тестовата среда не
искат ключове. Всички ключове в `config/cloudflare-cache.php`:

| Ключ | Env | По подразбиране | Значение |
|---|---|---|---|
| `enabled` | `CLOUDFLARE_CACHE_ENABLED` | `true` | Общ ключ. Изчистването се пропуска и докато липсва зона или токен. |
| `zone_id` | `CLOUDFLARE_CACHE_ZONE_ID` | | Zone ID от прегледа на домейна в Cloudflare. |
| `api_token` | `CLOUDFLARE_CACHE_API_TOKEN` | | API токен, виж по-долу. Чете се при изпълнение, никога не влиза в задачи, логове или съобщения за грешка. |
| `base_url` | `CLOUDFLARE_CACHE_BASE_URL` | `https://api.cloudflare.com/client/v4` | Адрес на API. |
| `timeout` | `CLOUDFLARE_CACHE_TIMEOUT` | `10` | Секунди за една HTTP заявка. |
| `retries` | `CLOUDFLARE_CACHE_RETRIES` | `2` | Допълнителни опити при грешка във връзката, 429 и 5xx. |
| `retry_sleep_ms` | `CLOUDFLARE_CACHE_RETRY_SLEEP_MS` | `500` | Пауза между опитите. |
| `queue.connection` | `CLOUDFLARE_CACHE_QUEUE_CONNECTION` | на приложението | Връзка за опашката. |
| `queue.name` | `CLOUDFLARE_CACHE_QUEUE` | на приложението | Име на опашката. |
| `queue.tries` | `CLOUDFLARE_CACHE_QUEUE_TRIES` | `5` | Опити на задачата. |
| `queue.backoff` | | `[10, 60, 300]` | Секунди между опитите на задачата. |
| `batch_size` | `CLOUDFLARE_CACHE_BATCH_SIZE` | `30` | Елементи в една заявка (лимитът на повечето планове). |
| `purge_everything_debounce_seconds` | `CLOUDFLARE_CACHE_DEBOUNCE` | `60` | Изчакване преди „изчисти всичко“ от опашката; другите извиквания в това време отпадат. |
| `purge_on_cache_flush` | `CLOUDFLARE_CACHE_PURGE_ON_CACHE_FLUSH` | `false` | „Изчисти всичко“ на опашката при `Cache::clear()` и `php artisan cache:clear`. |
| `tag_header` | | `Cache-Tag` | Заглавка на отговора за таговете. |
| `tag_only_cacheable` | | `true` | Тагове само на отговори без `private` или `no-store`. |

### API токен

В Cloudflare: My Profile, API Tokens, Create Token, Create Custom Token, с:

- Права: **Zone > Cache Purge > Purge** и **Zone > Zone > Read** (само за `cloudflare-cache:verify`).
- Zone Resources: **Include > Specific zone >** вашият домейн.

Нищо друго. Проверка: `php artisan cloudflare-cache:verify`.

## Използване

```php
use Mgknetcom\CloudflareCache\Facades\CloudflareCache;

CloudflareCache::purgeEverything();
CloudflareCache::purgeUrls(['https://www.example.com/ads', '/ad/15-bike']); // пътят се слепва с app.url
// Адресите се пращат както ги вижда кешът: хостът с малки букви, международен домейн като punycode
// (иска ext-intl), кирилица в пътя кодирана с %, без #фрагмент.
CloudflareCache::purgeTags(['cat-45', 'user-7']);
CloudflareCache::purgeHosts(['static.example.com']);
CloudflareCache::purgePrefixes(['www.example.com/blog']);
```

Входът се изчиства, проверява и повторенията се махат (таговете без значение от главни и малки букви,
както при Cloudflare), а дългите списъци се делят на заявки по `batch_size`. Всяко извикване връща
`PurgeResult` с `ok`, `skipped`, `ids` (номера на изчистването в Cloudflare), `errors`, `requests` и
изчистените `items`. Когато пакетът е изключен или списъкът е празен, нищо не се праща и `skipped` е true.

Грешки:

- `InvalidPurgeTarget` (`InvalidArgumentException`): стойност, която Cloudflare би отказал; хвърля се
  преди заявката.
- `CloudflareCacheException`: Cloudflare върна грешка или не отговаря. Има `status`, `errors` (код и
  съобщение) и `errorCodes()`. Токенът никога не е в нея.

Изчистването по таг, хост и префикс дълго беше само за Enterprise, а после Cloudflare го отвори и за
други планове. Проверете дали вашият план го позволява и какви са лимитите в
[документацията на Cloudflare](https://developers.cloudflare.com/cache/how-to/purge-cache/).

## Опашка

```php
CloudflareCache::queue()->purgeUrls(['/ads']);
CloudflareCache::queue()->purgeEverything();
```

Всяко извикване проверява входа веднага и слага задача `PurgeCloudflareCache`, която пази само вида и
списъка. Същият списък не се слага втори път, докато чака (заключването се маха, когато задачата
започне, така че промяна по време на изчистването слага нова задача). „Изчисти всичко“ от опашката
първо чака `purge_everything_debounce_seconds`, така че много извиквания в това време пращат една
заявка. Методите връщат `true`, когато е сложена задача. Неуспешна задача се опитва пак с паузи;
последният неуспех се записва в лога като предупреждение, без токена.

## Команди

```bash
php artisan cloudflare-cache:purge --all
php artisan cloudflare-cache:purge --url=/ads --url=/ad/15-bike --tag=cat-45 --sync
php artisan cloudflare-cache:purge --host=static.example.com --prefix=www.example.com/blog
php artisan cloudflare-cache:verify
```

`purge` по подразбиране ползва опашката; `--sync` праща веднага. `verify` проверява, че токенът е
активен (`/user/tokens/verify`) и може да чете зоната (`/zones/{zone}`), и никога не показва токена.
Токен на акаунт се проверява на друг адрес, така че за него важи само проверката на зоната.

## Тагове за кеша

Сложете таг, докато се строи отговорът, и изчистете по таг, когато данните се променят:

```php
// routes/web.php
Route::get('/ads', AdsController::class)->middleware('cloudflare.tags:ads');

// в контролера или view composer
CloudflareCache::tag('cat-45', 'user-7');

// когато се промени обява в категория 45
CloudflareCache::queue()->purgeTags(['cat-45']);
```

Middleware `cloudflare.tags` (`AddCacheTags`) записва събраните тагове и параметрите си в заглавката
`Cache-Tag`, разделени със запетая, без повторения и в рамките на 16 KB, които Cloudflare чете. Прави го
само за успешни GET и HEAD отговори, които споделен кеш може да пази (без `private` или `no-store`);
сложете `tag_only_cacheable` на `false`, ако Cache Rule в Cloudflare не гледа заглавките от сървъра.
Cloudflare маха заглавката, преди отговорът да стигне до посетителя.

## Тестове

```php
use Mgknetcom\CloudflareCache\Facades\CloudflareCache;

CloudflareCache::fake();

// ... кодът, който се тества ...

CloudflareCache::assertPurgedUrls(['/ads']);
CloudflareCache::assertPurgedTags(['cat-45']);
CloudflareCache::assertPurgedHosts(['static.example.com']);
CloudflareCache::assertPurgedPrefixes(['www.example.com/blog']);
CloudflareCache::assertPurgedEverything();
CloudflareCache::assertNothingPurged();
```

Фалшивият клас не праща нищо, работи без ключове, пак проверява входа и записва веднага и
изчистванията от опашката (`$fake->purges()` дава всяко извикване с флаг `queued`).

## Бележка за Cloudflare

Cloudflare не кешира HTML по подразбиране. За да кешира публичните страници, добавете Cache Rule
(Caching, Cache Rules), което ги прави годни за кеш, и прескачане на кеша при бисквитка за сесия или
вход, така че влезлите потребители никога не получават споделена страница. Дръжте `Cache-Control` от
сървъра кратък (например `public, max-age=60`) и изчиствайте при промени с този пакет.

## Разработка на пакета

`composer check` пуска всичко, което пуска CI, с локалния PHP: `composer validate`, Pint, Larastan,
проверката на документацията, тестовете и `composer audit`. `composer install` включва pre-push
hook, който я пуска преди всеки `git push` (еднократно се пропуска с `git push --no-verify`).
`composer deps` показва остарелите зависимости. GitHub Actions върви само за pull requests, тагове
(издания) и ръчно.

## Сигурност

Уязвимост се съобщава лично, не в публичен issue: [SECURITY.md](SECURITY.md).

## Лиценз

MIT. Виж [LICENSE](LICENSE).
