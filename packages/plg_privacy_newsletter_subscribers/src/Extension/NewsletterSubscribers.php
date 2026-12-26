<?php

/**
 * @package     plg_privacy_newsletter_subscribers
 * @copyright   (C) 2022-2025 Antonina Zdebska; (C) 2026 Bohdan Shumylo
 * @license     GNU General Public License version 3 or later; see LICENSE
 */

namespace Zdebska\Plugin\Privacy\NewsletterSubscribers\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Event\Privacy\CanRemoveDataEvent;
use Joomla\CMS\Event\Privacy\ExportRequestEvent;
use Joomla\CMS\Event\Privacy\RemoveDataEvent;
use Joomla\Component\Privacy\Administrator\Plugin\PrivacyPlugin;
use Joomla\Component\Privacy\Administrator\Removal\Status;
use Joomla\Database\ParameterType;
use Joomla\Event\SubscriberInterface;

/**
 * Joomla Privacy: export and removal of newsletter subscriber data.
 *
 * Subscribers are usually not Joomla users, so the data is found by the email
 * address of the request (and by the account's email when the request is for a user).
 * Removal deletes the row, the same as the subscriber's own unsubscribe.
 * The personal token is never exported.
 */
final class NewsletterSubscribers extends PrivacyPlugin implements SubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            'onPrivacyCanRemoveData' => 'onPrivacyCanRemoveData',
            'onPrivacyExportRequest' => 'onPrivacyExportRequest',
            'onPrivacyRemoveData'    => 'onPrivacyRemoveData',
        ];
    }

    public function onPrivacyCanRemoveData(CanRemoveDataEvent $event): void
    {
        $event->addResult(new Status());
    }

    public function onPrivacyExportRequest(ExportRequestEvent $event): void
    {
        $emails = $this->emails($event->getRequest()->email ?? '', $event->getUser()?->email ?? '');

        if (!$emails || !$this->tableExists()) {
            return;
        }

        $db     = $this->getDatabase();
        $query  = $db->getQuery(true)
            ->select($db->quoteName(['id', 'email', 'created', 'consent_at', 'confirmed']))
            ->from($db->quoteName('#__newsletter_subscribers'))
            ->whereIn('LOWER(' . $db->quoteName('email') . ')', $emails, ParameterType::STRING);
        $domain = $this->createDomain('newsletter_subscribers', 'Newsletter subscriber data');

        foreach ($db->setQuery($query)->loadAssocList() as $row) {
            $domain->addItem($this->createItemFromArray($row, (int) $row['id']));
        }

        $event->addResult([$domain]);
    }

    public function onPrivacyRemoveData(RemoveDataEvent $event): void
    {
        $emails = $this->emails($event->getRequest()->email ?? '', $event->getUser()?->email ?? '');

        if (!$emails || !$this->tableExists()) {
            return;
        }

        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->delete($db->quoteName('#__newsletter_subscribers'))
            ->whereIn('LOWER(' . $db->quoteName('email') . ')', $emails, ParameterType::STRING);
        $db->setQuery($query)->execute();
    }

    /**
     * @return string[]  Distinct, trimmed, lower-cased addresses (compared with LOWER(email): PostgreSQL is case-sensitive).
     */
    private function emails(string ...$addresses): array
    {
        $list = [];

        foreach ($addresses as $address) {
            $address = mb_strtolower(trim($address));

            if ($address !== '') {
                $list[$address] = $address;
            }
        }

        return array_values($list);
    }

    private function tableExists(): bool
    {
        $db = $this->getDatabase();

        return \in_array($db->replacePrefix('#__newsletter_subscribers'), $db->getTableList(), true);
    }
}
