# Subscribe & Notify (Joomla! package)

![Subscribe & Notify — newsletter and new-article alerts for Joomla!](docs/cover.png)

[Українською](README.uk.md)

[![Release](https://img.shields.io/github/v/release/bshumylo/Joomla-Subscribe-Notify)](https://github.com/bshumylo/Joomla-Subscribe-Notify/releases/latest)
![Joomla](https://img.shields.io/badge/Joomla-6.x-blue)
![PHP](https://img.shields.io/badge/PHP-8.3%2B-777bb4)
[![License](https://img.shields.io/badge/license-GPL--3.0--or--later-green)](LICENSE)

A package of two Joomla! extensions — a **newsletter subscription module** and a **new article notifications plugin** — that lets visitors subscribe to your news and automatically announces every newly published article by **email, Telegram and Mattermost**. Version 2.x targets Joomla 6 (namespaced extensions, DI service providers, `SubscriberInterface` plugin events); for the legacy Joomla 3 version see the [original project](https://github.com/AntoninaZz/pkg_subscription_and_notifications).

## Features

* **Newsletter Subscription module** (`mod_newsletter_subscription`)
  * Visitors subscribe and unsubscribe by email in a pop-up form; optional link to a Telegram channel.
  * Subscribers are stored in the database table `#__newsletter_subscribers` (MySQL/MariaDB and PostgreSQL). The plain-text `subscribers.txt` of v1 is migrated automatically on update and removed.
  * Sends a customizable welcome email through the Joomla mailer.
  * CSRF-protected form, POST/redirect/GET flow, accessible email field, translated UI (en-GB, uk-UA).
* **Subscribers component** (`com_newsletter_subscribers`)
  * Administrator page *Components → Subscribers*: counts, search by email, status filter (confirmed / awaiting confirmation), consent date, delete, CSV export (no tokens; cells that start with a formula character are escaped).
* **Privacy plugin** (`plg_privacy_newsletter_subscribers`)
  * Joomla *Users → Privacy* export and removal requests include the subscriber found by the request's email address.
* **New Article Notifications plugin** (`plg_content_new_article_notifications`)
  * Announces new **published** articles from selected categories via:
    * **Email** — one personal email per confirmed subscriber, with an unsubscribe link;
    * **Telegram** — bot API, with cover image and an inline "Details" button;
    * **Mattermost** — incoming webhook, Markdown message with title link, intro text and cover image attachment.
  * Send failures never break article saving and are written to `administrator/logs/plg_content_new_article_notifications.php` (module errors go to `administrator/logs/mod_newsletter_subscription.php`).

## Requirements

* Joomla! 6.0 or later
* PHP 8.3 or later
* MySQL/MariaDB or PostgreSQL

## Installation

1. Download `pkg_subscription_and_notifications-x.y.z.zip` from the [latest release](https://github.com/bshumylo/Joomla-Subscribe-Notify/releases/latest).
2. In the Joomla administrator go to **System → Install → Extensions** and upload the zip.
3. Publish the **Newsletter Subscription** module in a position and configure the **Content - New Article Notifications** plugin (it is enabled automatically on first install and does nothing until configured).

## Updates

The package registers a Joomla update server, so new versions are offered in **System → Update → Extensions** like any other extension. The release notes of the installed version are available from the *Changelog* button in **System → Manage → Extensions**. Sources: [update.xml](update.xml), [changelog.xml](changelog.xml).

Updating keeps the subscribers table and its data.

## Configuration

* **Module:** enable email and/or Telegram subscription, welcome email subject and message, Telegram channel link.
* **Plugin:**
  * Email: newsletter name.
  * Telegram: bot token, channel (`@channel`). The bot must be an administrator of the channel.
  * Mattermost: incoming webhook URL (Mattermost → Integrations → Incoming Webhooks → Add Incoming Webhook).
  * Categories whose new articles trigger notifications.

Notifications are sent only for articles **created in the published state** in the selected categories.

## Development

* Sources live under `packages/`; `./build.sh` produces the installable package in `dist/`.
* PHPUnit tests: `packages/plg_content_new_article_notifications/tests/` (they boot Joomla, so run them inside a Joomla container; `JOOMLA_ROOT` points to the Joomla root).
* Local Docker test harness: `docker-test/` (`RUN_TESTS.bat` on Windows).
* CI (`.github/workflows/ci.yml`) runs on pull requests, `main` and tags: PHP 8.3/8.4 syntax check, release metadata consistency and build.
* Releases are automated: when a new `<version>` reaches `main` (with `update.xml` and `changelog.xml` bumped too), CI creates the `vX.Y.Z` tag and a GitHub release with the zip. Pushing a matching `vX.Y.Z` tag works as well. Bump `<version>` in all three manifests, `update.xml`, `changelog.xml` and `CHANGELOG.md` together. Build artifacts are never committed.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## Author

**Bohdan Shumylo** — [github.com/bshumylo](https://github.com/bshumylo)

Based on [pkg_subscription_and_notifications](https://github.com/AntoninaZz/pkg_subscription_and_notifications) by **Antonina Zdebska** (original author, 2022), GPL-3.0. Version 2.x is a rework for Joomla 6: namespaced extensions and DI service providers, database-backed subscriber storage, CSRF protection, Mattermost support, translations and an automated test and release pipeline. The original design and functionality remain the work of the original author.

## License

GNU General Public License v3.0 or later — see [LICENSE](LICENSE).
© 2022-2025 Antonina Zdebska; © 2026 Bohdan Shumylo
