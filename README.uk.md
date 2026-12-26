# Subscribe & Notify (пакет Joomla!)

![Subscribe & Notify — розсилка та сповіщення про нові статті для Joomla!](docs/cover.png)

[English](README.md)

[![Release](https://img.shields.io/github/v/release/bshumylo/Joomla-Subscribe-Notify)](https://github.com/bshumylo/Joomla-Subscribe-Notify/releases/latest)
![Joomla](https://img.shields.io/badge/Joomla-6.x-blue)
![PHP](https://img.shields.io/badge/PHP-8.3%2B-777bb4)
[![License](https://img.shields.io/badge/license-GPL--3.0--or--later-green)](LICENSE)

Пакет із двох розширень Joomla! — **модуля підписки на розсилку** та **плагіна сповіщень про нові статті**: відвідувачі підписуються на новини сайту, а кожна щойно опублікована стаття автоматично анонсується **електронною поштою, у Telegram і Mattermost**. Версія 2.x розрахована на Joomla 6 (розширення з неймспейсами, DI service providers, події плагіна через `SubscriberInterface`); стара версія для Joomla 3 — в [оригінальному проєкті](https://github.com/AntoninaZz/pkg_subscription_and_notifications).

## Можливості

* **Модуль підписки** (`mod_newsletter_subscription`)
  * Відвідувачі підписуються й відписуються за email у спливаючій формі; за бажанням — посилання на Telegram-канал.
  * Підписники зберігаються в таблиці бази даних `#__newsletter_subscribers` (MySQL/MariaDB і PostgreSQL). Текстовий файл `subscribers.txt` з v1 під час оновлення автоматично переноситься в базу й видаляється.
  * Надсилає вітальний лист (тема й текст налаштовуються) через пошту Joomla.
  * Форма із захистом CSRF, схема POST/redirect/GET, доступне поле email, переклади інтерфейсу (en-GB, uk-UA).
* **Компонент «Підписники»** (`com_newsletter_subscribers`)
  * Сторінка в адмінці *Компоненти → Підписники*: кількість, пошук за email, фільтр за статусом (підтверджено / очікує підтвердження), дата згоди, видалення, експорт у CSV (без токенів; клітинки, що починаються з символу формули, екрануються).
* **Плагін приватності** (`plg_privacy_newsletter_subscribers`)
  * Запити «Користувачі → Приватність» на експорт і видалення даних охоплюють підписника, знайденого за email із запиту.
* **Плагін сповіщень про нові статті** (`plg_content_new_article_notifications`)
  * Анонсує нові **опубліковані** статті з вибраних категорій:
    * **Email** — окремий лист кожному підтвердженому підписнику, з особистим посиланням відписки;
    * **Telegram** — через Bot API, з обкладинкою та кнопкою «Детальніше»;
    * **Mattermost** — через incoming webhook, Markdown-повідомлення з посиланням у заголовку, вступним текстом і обкладинкою.
  * Збої надсилання ніколи не ламають збереження статті й записуються в `administrator/logs/plg_content_new_article_notifications.php` (помилки модуля — в `administrator/logs/mod_newsletter_subscription.php`).

## Вимоги

* Joomla! 6.0 або новіша
* PHP 8.3 або новіший
* MySQL/MariaDB або PostgreSQL

## Встановлення

1. Завантажте `pkg_subscription_and_notifications-x.y.z.zip` з [останнього релізу](https://github.com/bshumylo/Joomla-Subscribe-Notify/releases/latest).
2. В адмінці Joomla перейдіть у **Система → Встановити → Розширення** і завантажте zip.
3. Опублікуйте модуль **Newsletter Subscription** у потрібній позиції та налаштуйте плагін **Content - New Article Notifications** (під час першого встановлення він вмикається автоматично і нічого не робить, доки його не налаштовано).

## Оновлення

Пакет реєструє сервер оновлень Joomla, тож нові версії з'являються в **Система → Оновлення → Розширення**, як і для будь-якого іншого розширення. Примітки до встановленої версії відкриває кнопка *Changelog* у **Система → Керування → Розширення**. Джерела: [update.xml](update.xml), [changelog.xml](changelog.xml).

Оновлення зберігає таблицю підписників і її дані.

## Налаштування

* **Модуль:** увімкнення підписки через email та/або Telegram, тема й текст вітального листа, посилання на Telegram-канал.
* **Плагін:**
  * Email: назва розсилки.
  * Telegram: токен бота, канал (`@channel`). Бот має бути адміністратором каналу.
  * Mattermost: URL incoming webhook (Mattermost → Integrations → Incoming Webhooks → Add Incoming Webhook).
  * Категорії, нові статті з яких запускають сповіщення.

Сповіщення надсилаються лише для статей, **створених одразу в опублікованому стані** у вибраних категоріях.

## Розробка

* Вихідний код — у `packages/`; `./build.sh` збирає встановлюваний пакет у `dist/`.
* Тести PHPUnit: `packages/plg_content_new_article_notifications/tests/` (завантажують Joomla, тому запускаються в контейнері з Joomla; змінна `JOOMLA_ROOT` вказує на корінь Joomla).
* Локальний тестовий стенд Docker: `docker-test/` (`RUN_TESTS.bat` у Windows).
* CI (`.github/workflows/ci.yml`) запускається для pull request, `main` і тегів: перевірка синтаксису на PHP 8.3/8.4, узгодженість метаданих релізу, збирання.
* Випуски автоматизовано: коли нова `<version>` потрапляє в `main` (разом з оновленими `update.xml` і `changelog.xml`), CI сам створює тег `vX.Y.Z` і GitHub-реліз із zip. Можна також надіслати відповідний тег `vX.Y.Z`. Змінюйте `<version>` в усіх трьох маніфестах, `update.xml`, `changelog.xml` і `CHANGELOG.md` разом. Артефакти збирання ніколи не комітяться.

## Історія змін

Див. [CHANGELOG.md](CHANGELOG.md).

## Автор

**Bohdan Shumylo** — [github.com/bshumylo](https://github.com/bshumylo)

На основі [pkg_subscription_and_notifications](https://github.com/AntoninaZz/pkg_subscription_and_notifications) авторства **Antonina Zdebska** (оригінальна авторка, 2022), GPL-3.0. Версія 2.x — переробка під Joomla 6: розширення з неймспейсами й DI service providers, зберігання підписників у базі даних, захист CSRF, підтримка Mattermost, переклади та автоматизовані тести й релізи. Оригінальний задум і функціональність лишаються роботою авторки.

## Ліцензія

GNU General Public License v3.0 або новіша — див. [LICENSE](LICENSE).
© 2022-2025 Antonina Zdebska; © 2026 Bohdan Shumylo
