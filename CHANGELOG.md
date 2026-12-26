# Changelog

All notable changes to this project are documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Changed

- README: cover image.

## [2.4.0] - 2026-12-26

### Added

- **Subscribers page in the administrator** (new component `com_newsletter_subscribers`, *Components → Subscribers*): total, confirmed and waiting counts, search by email, status filter, consent and subscription dates, delete with confirmation, and CSV export of the current filter. Tokens are never shown or exported; CSV cells that start with `=`, `+`, `-` or `@` are escaped against spreadsheet formula injection. Needs the `core.manage` right (delete needs `core.delete`). Subscribing and unsubscribing stay as they were: deleting here is the same as unsubscribing (the row is removed).
- **Joomla Privacy integration** (new plugin `plg_privacy_newsletter_subscribers`): export and removal requests in *Users → Privacy* now include the subscriber with the email address of the request (subscribers are usually not site users). The plugin is switched on when it is first installed.
- The subscription time (`created`) is now stored in UTC by PHP; rows from before this version may hold the database server's local time.
- The table `#__newsletter_subscribers` stays owned by the module (it creates and updates it); the component and the plugin only read and delete rows, so removing one extension never drops the list.

## [2.3.0] - 2026-12-25

### Added

- **Subscription is confirmed by email (double opt-in).** A new address receives a mail with a confirmation link (the page opens with one button) and gets news only after confirming, so nobody can subscribe someone else's address; the welcome email is sent after confirmation. New module setting "Confirm subscription by email" (on by default; switch it off to subscribe at once as before). The form gives the same answer whether or not an address is already known, so it cannot be used to find out who is subscribed.
- **Personal unsubscribe link in every email** (welcome and new-article emails). Where the site sends through SMTP or Sendmail the emails also carry the `List-Unsubscribe` headers that Gmail and others show as an "Unsubscribe" button (with PHP `mail()` only the link in the text is used). The link opens a small page with one button; mail programs can also unsubscribe in one click.
- Update SQL `2.3.0.sql` adds the columns `confirmed`, `token`, `requested_at`. Existing subscribers stay confirmed and keep their subscription; they get their personal link automatically.
- **Placement "In the page".** New module setting "Form placement": besides the pop-up opened by a button (default, nothing changes for existing modules) the form can sit right where the module is placed, as a card in the site's style (UIkit card or Bootstrap card).
- **Spam-bot protection that visitors do not notice.** A hidden trap field and a signed form time stamp: bots that fill the hidden field or post the form within 3 seconds are refused (nothing is saved). No captcha, no setup.
- **Better form usability.** The email field asks phones for the email keyboard and does not auto-capitalise; addresses longer than the database allows get the normal "invalid email" message; the field is marked as invalid for screen readers after an error; in the Bootstrap pop-up the focus moves to the email field on opening, Esc closes it and the focus returns to the button; larger touch targets, 16px field text (no zoom on iPhone) and reduced motion are respected.
- The welcome email now also has a plain-text version.

### Changed

- **Compact, familiar layout** (as on popular blogs): short benefit line, email field and Subscribe button side by side (stacked on phones), the consent as a small line under them, a smaller icon, "Already subscribed? Unsubscribe" as a quiet link, and after a successful subscription only the message stays (the form disappears). The unsubscribe link is centred. All texts the subscriber sees (form, messages, confirmation and unsubscribe pages, emails) are shorter, in English and Ukrainian.
- **Unsubscribing through the form now sends a link by email** instead of removing the address at once, so nobody can unsubscribe someone else.
- **New-article emails are sent one by one** (each with a personal unsubscribe link, through one mail connection) instead of in BCC batches; the plugin setting "Maximum number of BCC recipients" is gone.
- **The result of subscribing is shown inside the pop-up.** Subscribed, already subscribed, unsubscribed and every error (invalid email, missing consent, failure) now appear as a compact message in the module's own pop-up, in the site's style (UIkit alert on YOOtheme, Bootstrap alert elsewhere), instead of a full-width Joomla system message over the header. With JavaScript the form is sent in the background (no page reload) and screen readers announce the message (live region). Without JavaScript the page reloads and the pop-up opens with the same message. With several modules on one page only the one that was used reacts.

- **Privacy policy link is chosen the Joomla way.** In the module settings you pick the type (article, menu item or URL) and then use Joomla's own picker. On multilingual sites the associated article or menu item of the visitor's language is used. Links saved before keep working as URL.

## [2.2.0] - 2026-12-24

### Added

- **Consent to personal data processing.** The email form now has a required, unticked checkbox with a consent text (editable, default text in en-GB and uk-UA) and an optional link to the privacy policy. The server refuses a subscription without consent, and the time of consent is stored in a new `consent_at` column (existing subscribers keep working; their value is empty). Update SQL `2.2.0.sql` adds the column.
- **Module follows the site design.** On YOOtheme templates the pop-up is a UIkit modal with UIkit buttons and fields (works in dark sections and above the sticky header); on Bootstrap templates (Cassiopeia) it uses Bootstrap classes and the template's colours; other templates get neutral fallback styles. New setting "Look of the pop-up" (Automatic / UIkit / Bootstrap). Icons are inline SVG, so no icon font is needed.
- **Announcements of YOOtheme builder articles** now contain a description: the text of the builder elements, or the article's meta description if there is none, in Telegram, Mattermost and email.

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
