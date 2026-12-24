# Changelog

All notable changes to this project are documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.1.2] - 2026-12-24

### Changed

- Every setting of the plugin and the module now has a short hint, shown with the "Toggle Inline Help" button: what to enter, where to get it (Telegram bot token and channel, Mattermost webhook) and the default.
- Complete English (en-GB) and Ukrainian (uk-UA) texts: the package name and description are now translatable, field hints are translatable, and the extension names are consistent.

## [2.1.1] - 2026-12-24

### Changed

- The extension description shown in the administrator is now a single short sentence instead of a long text with keywords and implementation details.

## [2.1.0] - 2026-12-18

### Fixed

- **The subscription pop-up never opened.** `css/style.css` targeted `#toggle`, but the module renders a per-instance id (`toggle-<module id>`), so the wrapper stayed at `opacity: 0; pointer-events: none` and a bare checkbox showed on the page. The rules now target the module's own checkbox (`.newsletter_subscription > input[type="checkbox"]`).
- **Install scripts** (`packages/mod_newsletter_subscription/script.php`, `pkg_script.php`) rewritten to the Joomla 6 `InstallerScriptInterface` contract (they return an anonymous class) instead of the legacy `<element>InstallerScript` class naming. They check PHP 8.3 / Joomla 6.0, migrate the legacy `subscribers.txt` and enable the plugin on first install.
- **Subscribers table** `#__newsletter_subscribers` is now created from manifest SQL files — `sql/install.mysql.utf8.sql` (utf8mb4, InnoDB) and `sql/install.postgresql.utf8.sql` — instead of MySQL-only DDL in PHP. `sql/updates/*/2.1.0.sql` uses `CREATE TABLE IF NOT EXISTS`, so updating from 2.0.0 keeps the existing table and data.
- **Logging.** Failures were dropped unless *Log Almost Everything* was enabled. The plugin and module now register a logger for their category: `administrator/logs/plg_content_new_article_notifications.php` and `administrator/logs/mod_newsletter_subscription.php`.
- `LICENSE` is now listed in the module and plugin manifests, so it is actually installed.

### Changed

- The email field has a (visually hidden) `<label>`; the stylesheet is scoped to `.newsletter_subscription` (the `.content header`, `.custom-button`, `.tg-icon` and `.mar-bot` rules no longer leak into the template); unused `.invisible` / `.alert` styles removed.
- The notifications plugin is enabled automatically only on first install; an update no longer re-enables a plugin an administrator switched off.
- Joomla update server (`update.xml`) and changelog (`changelog.xml`); author and license metadata unified.
- CI: `.github/workflows/ci.yml` runs on pull requests, `main` and tags (PHP 8.3 / 8.4 syntax check, release metadata consistency, build) and publishes the release on `v*` tags.

## [2.0.0] - 2026-07-19

### Added

- Port of [pkg_subscription_and_notifications](https://github.com/AntoninaZz/pkg_subscription_and_notifications) by Antonina Zdebska to Joomla 6: namespaced extensions, DI service providers, `SubscriberInterface` plugin events, database-backed subscribers (migrating `subscribers.txt`), CSRF-protected form, Mattermost notifications, en-GB and uk-UA translations, automated release pipeline.
