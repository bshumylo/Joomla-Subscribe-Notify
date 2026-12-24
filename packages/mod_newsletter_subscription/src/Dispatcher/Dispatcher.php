<?php

namespace Zdebska\Module\NewsletterSubscription\Site\Dispatcher;

\defined('_JEXEC') or die;

use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;
use Joomla\CMS\Helper\HelperFactoryAwareInterface;
use Joomla\CMS\Helper\HelperFactoryAwareTrait;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Zdebska\Module\NewsletterSubscription\Site\Helper\NewsletterSubscriptionHelper;

class Dispatcher extends AbstractModuleDispatcher implements HelperFactoryAwareInterface
{
    use HelperFactoryAwareTrait;

    protected function getLayoutData(): array
    {
        $data = parent::getLayoutData();

        $data['formAction'] = Uri::getInstance()->toString(['path', 'query']);
        $data['framework']  = $this->detectFramework($data['params']);

        $this->handleSubmission($data['params']);

        return $data;
    }

    /**
     * Which markup the module should use: "uikit" (YOOtheme Pro and other UIkit
     * templates) or "default" (Bootstrap templates such as Cassiopeia, and any
     * other template, with neutral fallback styles).
     */
    private function detectFramework($params): string
    {
        $setting = (string) $params->get('framework', 'auto');

        if ($setting === 'uikit' || $setting === 'default') {
            return $setting;
        }

        $template = $this->getApplication()->getTemplate(true);
        $names    = [
            strtolower((string) ($template->template ?? '')),
            strtolower((string) ($template->parent ?? '')),
        ];

        return \in_array('yootheme', $names, true) ? 'uikit' : 'default';
    }

    private function handleSubmission($params): void
    {
        /** @var \Joomla\CMS\Application\SiteApplication $app */
        $app   = $this->getApplication();
        $input = $app->getInput();

        if (strtoupper($input->getMethod()) !== 'POST') {
            return;
        }

        $subscribe   = $input->post->get('subscribe', null, 'cmd') !== null;
        $unsubscribe = $input->post->get('unsubscribe', null, 'cmd') !== null;

        if (!$subscribe && !$unsubscribe) {
            return;
        }

        if (!Session::checkToken('post')) {
            $app->enqueueMessage(Text::_('JINVALID_TOKEN_NOTICE'), 'warning');

            return;
        }

        $email  = $input->post->get('email', '', 'string');

        /** @var NewsletterSubscriptionHelper $helper */
        $helper = $this->getHelperFactory()->getHelper('NewsletterSubscriptionHelper');

        if ($subscribe) {
            $helper->subscribe($email, $params, $app, $input->post->getInt('consent', 0) === 1);
        } else {
            $helper->unsubscribe($email, $app);
        }

        // Redirect (PRG) so a refresh does not resubmit the form.
        $app->redirect(Uri::getInstance()->toString(['path', 'query']));
    }
}
