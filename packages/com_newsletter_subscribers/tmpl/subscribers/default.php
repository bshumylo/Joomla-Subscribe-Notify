<?php

/**
 * @package     com_newsletter_subscribers
 * @copyright   (C) 2022-2025 Antonina Zdebska; (C) 2026 Bohdan Shumylo
 * @license     GNU General Public License version 3 or later; see LICENSE
 */

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;

/** @var \Zdebska\Component\NewsletterSubscribers\Administrator\View\Subscribers\HtmlView $this */

if ($this->tableMissing) {
    echo '<div class="alert alert-warning">' . Text::_('COM_NEWSLETTER_SUBSCRIBERS_TABLE_MISSING') . '</div>';

    return;
}

HTMLHelper::_('behavior.multiselect');

$wa = $this->getDocument()->getWebAssetManager();
$wa->useScript('table.columns')->useScript('multiselect');
$wa->addInlineScript(
    "document.addEventListener('DOMContentLoaded',function(){var s=Joomla.submitbutton;"
    . "Joomla.submitbutton=function(t){s(t);if(t==='subscribers.export'){setTimeout(function(){document.adminForm.task.value='';},300);}};});"
);

$listOrder = $this->escape($this->state->get('list.ordering'));
$listDir   = $this->escape($this->state->get('list.direction'));
?>
<form action="<?php echo Route::_('index.php?option=com_newsletter_subscribers&view=subscribers'); ?>" method="post" name="adminForm" id="adminForm">
    <div class="row">
        <div class="col-md-12">
            <div id="j-main-container" class="j-main-container">
                <div class="d-flex flex-wrap gap-3 mb-3">
                    <span class="badge bg-primary fs-6"><?php echo Text::sprintf('COM_NEWSLETTER_SUBSCRIBERS_STAT_TOTAL', (int) $this->stats->total); ?></span>
                    <span class="badge bg-success fs-6"><?php echo Text::sprintf('COM_NEWSLETTER_SUBSCRIBERS_STAT_CONFIRMED', (int) $this->stats->confirmed); ?></span>
                    <span class="badge bg-warning text-dark fs-6"><?php echo Text::sprintf('COM_NEWSLETTER_SUBSCRIBERS_STAT_PENDING', (int) $this->stats->pending); ?></span>
                </div>

                <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>

                <?php if (empty($this->items)) : ?>
                    <div class="alert alert-info">
                        <span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span>
                        <?php echo Text::_('COM_NEWSLETTER_SUBSCRIBERS_EMPTY'); ?>
                    </div>
                <?php else : ?>
                    <table class="table" id="subscriberList">
                        <caption class="visually-hidden"><?php echo Text::_('COM_NEWSLETTER_SUBSCRIBERS'); ?></caption>
                        <thead>
                            <tr>
                                <td class="w-1 text-center"><?php echo HTMLHelper::_('grid.checkall'); ?></td>
                                <th scope="col"><?php echo HTMLHelper::_('searchtools.sort', 'COM_NEWSLETTER_SUBSCRIBERS_HEADING_EMAIL', 'a.email', $listDir, $listOrder); ?></th>
                                <th scope="col" class="w-10"><?php echo HTMLHelper::_('searchtools.sort', 'JSTATUS', 'a.confirmed', $listDir, $listOrder); ?></th>
                                <th scope="col" class="w-15"><?php echo HTMLHelper::_('searchtools.sort', 'COM_NEWSLETTER_SUBSCRIBERS_HEADING_CONSENT', 'a.consent_at', $listDir, $listOrder); ?></th>
                                <th scope="col" class="w-15"><?php echo HTMLHelper::_('searchtools.sort', 'COM_NEWSLETTER_SUBSCRIBERS_HEADING_CREATED', 'a.created', $listDir, $listOrder); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($this->items as $i => $item) : ?>
                            <tr class="row<?php echo $i % 2; ?>">
                                <td class="text-center"><?php echo HTMLHelper::_('grid.id', $i, (int) $item->id, false, 'cid', 'cb', $item->email); ?></td>
                                <th scope="row"><?php echo $this->escape($item->email); ?></th>
                                <td>
                                    <?php if ((int) $item->confirmed === 1) : ?>
                                        <span class="badge bg-success"><?php echo Text::_('COM_NEWSLETTER_SUBSCRIBERS_STATUS_CONFIRMED'); ?></span>
                                    <?php else : ?>
                                        <span class="badge bg-warning text-dark"><?php echo Text::_('COM_NEWSLETTER_SUBSCRIBERS_STATUS_PENDING'); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $item->consent_at ? HTMLHelper::_('date', $item->consent_at, Text::_('DATE_FORMAT_LC6')) : '—'; ?></td>
                                <td><?php echo $item->created ? HTMLHelper::_('date', $item->created, Text::_('DATE_FORMAT_LC6')) : '—'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>

                    <?php echo $this->pagination->getListFooter(); ?>
                <?php endif; ?>

                <input type="hidden" name="task" value="">
                <input type="hidden" name="boxchecked" value="0">
                <?php echo HTMLHelper::_('form.token'); ?>
            </div>
        </div>
    </div>
</form>
