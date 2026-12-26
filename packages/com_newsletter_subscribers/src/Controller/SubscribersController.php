<?php

/**
 * @package     com_newsletter_subscribers
 * @copyright   (C) 2022-2025 Antonina Zdebska; (C) 2026 Bohdan Shumylo
 * @license     GNU General Public License version 3 or later; see LICENSE
 */

namespace Zdebska\Component\NewsletterSubscribers\Administrator\Controller;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\Utilities\ArrayHelper;

class SubscribersController extends BaseController
{
    private const COMPONENT = 'com_newsletter_subscribers';

    /**
     * Removes the selected subscribers from the database (the same result as the
     * subscriber's own unsubscribe: the row is gone, nothing is kept).
     */
    public function delete(): void
    {
        $this->checkToken();

        $redirect = Route::_('index.php?option=' . self::COMPONENT . '&view=subscribers', false);

        if (!$this->app->getIdentity()->authorise('core.delete', self::COMPONENT)) {
            $this->setRedirect($redirect, Text::_('JERROR_CORE_DELETE_NOT_PERMITTED'), 'error');

            return;
        }

        $ids = array_filter(ArrayHelper::toInteger((array) $this->input->get('cid', [], 'array')));

        if (!$ids) {
            $this->setRedirect($redirect, Text::_('COM_NEWSLETTER_SUBSCRIBERS_NO_ITEM_SELECTED'), 'warning');

            return;
        }

        try {
            $count = $this->getModel('Subscribers', 'Administrator', ['ignore_request' => true])->delete($ids);
            $this->setRedirect($redirect, Text::plural('COM_NEWSLETTER_SUBSCRIBERS_N_DELETED', $count));
        } catch (\RuntimeException $e) {
            $this->setRedirect($redirect, $e->getMessage(), 'error');
        }
    }

    /**
     * Sends the subscribers that match the current search and status filter as a CSV file.
     * The file holds the address, status and dates only; the personal tokens never leave the database.
     */
    public function export(): void
    {
        $this->checkToken();

        if (!$this->app->getIdentity()->authorise('core.manage', self::COMPONENT)) {
            $this->setRedirect(Route::_('index.php?option=' . self::COMPONENT . '&view=subscribers', false), Text::_('JERROR_ALERTNOAUTHOR'), 'error');

            return;
        }

        $model = $this->getModel('Subscribers', 'Administrator');
        $rows  = $model->getExportRows();

        $this->app->setHeader('Content-Type', 'text/csv; charset=utf-8', true);
        $this->app->setHeader('Content-Disposition', 'attachment; filename="subscribers-' . gmdate('Y-m-d') . '.csv"', true);
        $this->app->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate', true);
        $this->app->sendHeaders();

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['email', 'status', 'subscribed_at_utc', 'consent_at_utc'], ',', '"', '');

        foreach ($rows as $row) {
            fputcsv($out, [
                self::safeCell((string) $row->email),
                (int) $row->confirmed === 1 ? 'confirmed' : 'pending',
                (string) $row->created,
                (string) $row->consent_at,
            ], ',', '"', '');
        }

        fclose($out);
        $this->app->close();
    }

    /**
     * Stops a spreadsheet program from running a stored value as a formula
     * (visitors type the addresses, so one could start with = + - @).
     */
    public static function safeCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    }
}
