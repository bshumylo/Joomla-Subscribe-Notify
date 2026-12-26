<?php

/**
 * @package     com_newsletter_subscribers
 * @copyright   (C) 2022-2025 Antonina Zdebska; (C) 2026 Bohdan Shumylo
 * @license     GNU General Public License version 3 or later; see LICENSE
 */

namespace Zdebska\Component\NewsletterSubscribers\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\ParameterType;
use Joomla\Database\QueryInterface;

/**
 * The table #__newsletter_subscribers belongs to mod_newsletter_subscription
 * (it creates and updates it); this component only reads rows and deletes them.
 * The columns token and requested_at are never selected.
 */
class SubscribersModel extends ListModel
{
    public function __construct($config = [])
    {
        $config['filter_fields'] = ['email', 'a.email', 'created', 'a.created', 'consent_at', 'a.consent_at', 'confirmed', 'a.confirmed'];

        parent::__construct($config);
    }

    protected function populateState($ordering = 'a.created', $direction = 'DESC'): void
    {
        parent::populateState($ordering, $direction);
    }

    protected function getStoreId($id = ''): string
    {
        $id .= ':' . $this->getState('filter.search');
        $id .= ':' . $this->getState('filter.confirmed');

        return parent::getStoreId($id);
    }

    public function tableExists(): bool
    {
        $db = $this->getDatabase();

        return \in_array($db->replacePrefix('#__newsletter_subscribers'), $db->getTableList(), true);
    }

    protected function getListQuery(): QueryInterface
    {
        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName(['a.id', 'a.email', 'a.created', 'a.consent_at', 'a.confirmed']))
            ->from($db->quoteName('#__newsletter_subscribers', 'a'));

        $search = trim((string) $this->getState('filter.search'));

        if ($search !== '') {
            $like = '%' . $db->escape(mb_strtolower($search), true) . '%';
            $query->where('LOWER(' . $db->quoteName('a.email') . ') LIKE :search')
                ->bind(':search', $like);
        }

        $confirmed = $this->getState('filter.confirmed');

        if ($confirmed === '0' || $confirmed === '1' || $confirmed === 0 || $confirmed === 1) {
            $value = (int) $confirmed;
            $query->where($db->quoteName('a.confirmed') . ' = :confirmed')
                ->bind(':confirmed', $value, ParameterType::INTEGER);
        }

        $ordering  = $this->getState('list.ordering', 'a.created');
        $direction = strtoupper((string) $this->getState('list.direction', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
        // The id breaks ties so that paging and the export never skip or repeat a row.
        $query->order($db->escape($ordering) . ' ' . $direction)
            ->order($db->quoteName('a.id') . ' ' . $direction);

        return $query;
    }

    /**
     * Totals for the header of the page.
     *
     * @return  object{total: int, confirmed: int, pending: int}
     */
    public function getStats(): object
    {
        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select('COUNT(*) AS ' . $db->quoteName('total'))
            ->select('COALESCE(SUM(CASE WHEN ' . $db->quoteName('confirmed') . ' = 1 THEN 1 ELSE 0 END), 0) AS ' . $db->quoteName('confirmed'))
            ->from($db->quoteName('#__newsletter_subscribers'));
        $row = $db->setQuery($query)->loadObject();

        return (object) [
            'total'     => (int) ($row->total ?? 0),
            'confirmed' => (int) ($row->confirmed ?? 0),
            'pending'   => (int) ($row->total ?? 0) - (int) ($row->confirmed ?? 0),
        ];
    }

    /**
     * Deletes subscribers by id and returns how many rows were removed.
     *
     * @param   int[]  $ids
     */
    public function delete(array $ids): int
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));

        if (!$ids) {
            return 0;
        }

        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->delete($db->quoteName('#__newsletter_subscribers'))
            ->whereIn($db->quoteName('id'), $ids);
        $db->setQuery($query)->execute();

        return (int) $db->getAffectedRows();
    }

    /**
     * Every row that matches the current search and status filter (no paging), for the CSV export.
     *
     * @return  \Generator<object>
     */
    public function getExportRows(): \Generator
    {
        $db    = $this->getDatabase();
        $query = $this->getListQuery();
        $total = (int) $db->setQuery($this->getListQuery()->clear('select')->clear('order')->select('COUNT(*)'))->loadResult();

        for ($start = 0; $start < $total; $start += 500) {
            foreach ($db->setQuery($query, $start, 500)->loadObjectList() as $row) {
                yield $row;
            }
        }
    }
}
