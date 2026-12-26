<?php

/**
 * @package     com_newsletter_subscribers
 * @copyright   (C) 2022-2025 Antonina Zdebska; (C) 2026 Bohdan Shumylo
 * @license     GNU General Public License version 3 or later; see LICENSE
 */

namespace Zdebska\Component\NewsletterSubscribers\Administrator\View\Subscribers;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\GenericDataException;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

class HtmlView extends BaseHtmlView
{
    protected $items = [];
    protected $pagination;
    protected $state;
    protected $stats;
    protected $tableMissing = false;
    public $filterForm;
    public $activeFilters = [];

    public function display($tpl = null): void
    {
        $model = $this->getModel();

        $this->tableMissing = !$model->tableExists();

        if (!$this->tableMissing) {
            $this->items         = $model->getItems();
            $this->pagination    = $model->getPagination();
            $this->state         = $model->getState();
            $this->stats         = $model->getStats();
            $this->filterForm    = $model->getFilterForm();
            $this->activeFilters = $model->getActiveFilters();

            if (\count($errors = $model->getErrors())) {
                throw new GenericDataException(implode("\n", $errors), 500);
            }
        }

        $this->addToolbar();

        parent::display($tpl);
    }

    private function addToolbar(): void
    {
        $user    = $this->getCurrentUser();
        $toolbar = $this->getDocument()->getToolbar();

        ToolbarHelper::title(Text::_('COM_NEWSLETTER_SUBSCRIBERS'), 'users');

        if ($this->tableMissing) {
            return;
        }

        if ($user->authorise('core.manage', 'com_newsletter_subscribers')) {
            $toolbar->standardButton('download', 'COM_NEWSLETTER_SUBSCRIBERS_EXPORT', 'subscribers.export')
                ->listCheck(false);
        }

        if ($user->authorise('core.delete', 'com_newsletter_subscribers')) {
            $toolbar->delete('subscribers.delete', 'COM_NEWSLETTER_SUBSCRIBERS_DELETE')
                ->message('COM_NEWSLETTER_SUBSCRIBERS_CONFIRM_DELETE')
                ->listCheck(true);
        }

        if ($user->authorise('core.admin', 'com_newsletter_subscribers')) {
            $toolbar->preferences('com_newsletter_subscribers');
        }
    }
}
