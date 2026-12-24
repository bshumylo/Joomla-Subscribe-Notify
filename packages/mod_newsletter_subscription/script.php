<?php

/**
 * @package     mod_newsletter_subscription
 * @copyright   (C) 2022-2025 Antonina Zdebska; (C) 2026 Bohdan Shumylo
 * @license     GNU General Public License version 3 or later; see LICENSE
 *
 * Install script. The subscribers table itself is created by the manifest
 * <install>/<update> SQL files (MySQL and PostgreSQL); this script checks the
 * PHP/Joomla versions and migrates the legacy subscribers.txt file (v1.x).
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;

return new class () implements InstallerScriptInterface {
    private string $minimumJoomla = '6.0.0';
    private string $minimumPhp    = '8.3.0';

    public function install(InstallerAdapter $adapter): bool
    {
        return true;
    }

    public function update(InstallerAdapter $adapter): bool
    {
        return true;
    }

    public function uninstall(InstallerAdapter $adapter): bool
    {
        // Subscribers are kept on uninstall on purpose: the table is shared with the
        // notifications plugin and a reinstall must not lose the mailing list.
        return true;
    }

    public function preflight(string $type, InstallerAdapter $adapter): bool
    {
        if ($type === 'uninstall') {
            return true;
        }

        if (version_compare(PHP_VERSION, $this->minimumPhp, '<')) {
            Factory::getApplication()->enqueueMessage(sprintf(Text::_('JLIB_INSTALLER_MINIMUM_PHP'), $this->minimumPhp), 'error');

            return false;
        }

        if (version_compare(JVERSION, $this->minimumJoomla, '<')) {
            Factory::getApplication()->enqueueMessage(sprintf(Text::_('JLIB_INSTALLER_MINIMUM_JOOMLA'), $this->minimumJoomla), 'error');

            return false;
        }

        return true;
    }

    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        if ($type === 'uninstall') {
            return true;
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);

        $this->ensureConsentColumn($db);
        $this->migrateLegacyFile($db);

        return true;
    }

    /**
     * Reinstalling over a table kept from 2.1.x skips the 2.2.0 update SQL, so
     * make sure the consent_at column exists.
     */
    private function ensureConsentColumn(DatabaseInterface $db): void
    {
        try {
            $columns = $db->getTableColumns('#__newsletter_subscribers');

            if ($columns && !isset($columns['consent_at'])) {
                $table = $db->quoteName('#__newsletter_subscribers');
                $col   = $db->quoteName('consent_at');
                $type  = $db->getServerType() === 'postgresql' ? 'timestamp without time zone' : 'datetime';
                $db->setQuery("ALTER TABLE $table ADD COLUMN $col $type NULL DEFAULT NULL")->execute();
            }
        } catch (\Throwable $e) {
            Log::add('mod_newsletter_subscription: cannot add consent_at: ' . $e->getMessage(), Log::ERROR, 'mod_newsletter_subscription');
        }
    }

    private function migrateLegacyFile(DatabaseInterface $db): void
    {
        $legacy = JPATH_SITE . '/modules/mod_newsletter_subscription/subscribers.txt';

        if (!is_file($legacy)) {
            return;
        }

        $imported = 0;

        foreach (file($legacy, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $email = trim($line);

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }

            try {
                $query = $db->getQuery(true)
                    ->insert($db->quoteName('#__newsletter_subscribers'))
                    ->columns([$db->quoteName('email')])
                    ->values(':email')
                    ->bind(':email', $email);
                $db->setQuery($query)->execute();
                $imported++;
            } catch (\RuntimeException $e) {
                // Duplicate — already migrated.
            }
        }

        @unlink($legacy);

        Log::addLogger(['text_file' => 'mod_newsletter_subscription.php'], Log::ALL & ~Log::DEBUG, ['mod_newsletter_subscription']);
        Log::add(
            sprintf('mod_newsletter_subscription: migrated %d subscriber(s) from subscribers.txt', $imported),
            Log::INFO,
            'mod_newsletter_subscription'
        );
    }
};
