<?php

namespace Zdebska\Module\NewsletterSubscription\Site\Dispatcher;

\defined('_JEXEC') or die;

use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;
use Joomla\CMS\Helper\HelperFactoryAwareInterface;
use Joomla\CMS\Helper\HelperFactoryAwareTrait;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Associations;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\Component\Content\Site\Helper\RouteHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Zdebska\Module\NewsletterSubscription\Site\Helper\NewsletterSubscriptionHelper;

class Dispatcher extends AbstractModuleDispatcher implements HelperFactoryAwareInterface
{
    use HelperFactoryAwareTrait;

    /**
     * A posted form is processed once per request, even if several modules are on the page.
     */
    private static bool $submissionHandled = false;

    protected function getLayoutData(): array
    {
        $data = parent::getLayoutData();

        $data['formAction'] = Uri::getInstance()->toString(['path', 'query']);
        $data['framework']  = $this->detectFramework($data['params']);
        $data['privacyUrl'] = $this->getPrivacyUrl($data['params']);

        $data['formTime']   = $this->signTime(time());
        $data['result']     = $this->handleSubmission($data['params'], (int) $data['module']->id);

        return $data;
    }

    /**
     * Address of the privacy policy page chosen in the module settings: an
     * article, a menu item or a plain URL. On multilingual sites the associated
     * article or menu item of the current language is used, as Joomla's own
     * privacy consent plugin does. Modules saved before 2.2.1 have only the URL.
     */
    private function getPrivacyUrl($params): string
    {
        $type = (string) $params->get('privacy_type', 'url');

        if ($type === 'article') {
            return $this->getArticleUrl((int) $params->get('privacy_article', 0));
        }

        if ($type === 'menu_item') {
            return $this->getMenuItemUrl((int) $params->get('privacy_menu_item', 0));
        }

        return trim((string) $params->get('privacy_link', ''));
    }

    private function getArticleUrl(int $id): string
    {
        if ($id <= 0) {
            return '';
        }

        $app = $this->getApplication();

        if (Associations::isEnabled()) {
            $associated = Associations::getAssociations('com_content', '#__content', 'com_content.item', $id);
            $lang       = $app->getLanguage()->getTag();

            if (isset($associated[$lang])) {
                $id = (int) $associated[$lang]->id;
            }
        }

        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'alias', 'catid', 'language']))
            ->from($db->quoteName('#__content'))
            ->where($db->quoteName('id') . ' = :id')
            ->where($db->quoteName('state') . ' = 1')
            ->whereIn($db->quoteName('access'), $app->getIdentity()->getAuthorisedViewLevels())
            ->bind(':id', $id, ParameterType::INTEGER);
        $article = $db->setQuery($query)->loadObject();

        if (!$article) {
            return '';
        }

        return Route::_(RouteHelper::getArticleRoute($article->id . ':' . $article->alias, (int) $article->catid, $article->language));
    }

    private function getMenuItemUrl(int $id): string
    {
        if ($id <= 0) {
            return '';
        }

        $app = $this->getApplication();

        if (Associations::isEnabled()) {
            $associated = Associations::getAssociations('com_menus', '#__menu', 'com_menus.item', $id, 'id', '', '');
            $lang       = $app->getLanguage()->getTag();

            if (isset($associated[$lang])) {
                $id = (int) $associated[$lang]->id;
            }
        }

        // Only a page the visitor may open: published (getItem() knows only
        // published items), allowed access level, and a real page type.
        $item = $app->getMenu()->getItem($id);

        if (
            !$item
            || \in_array($item->type, ['url', 'alias', 'separator', 'heading'], true)
            || !\in_array((int) $item->access, $app->getIdentity()->getAuthorisedViewLevels(), true)
        ) {
            return '';
        }

        return Route::_('index.php?Itemid=' . $id);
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

    /**
     * Handles a posted form of this module instance and returns the outcome to
     * show, or null when there is nothing to show.
     *
     * The outcome is never shown as a Joomla system message (a full-width bar
     * above the page): the module shows it inside its own pop-up. With
     * JavaScript the form is sent in the background and the answer is returned
     * as JSON. Without it the page is reloaded (post/redirect/get) and the
     * outcome is handed over through the session, once.
     *
     * @return array{type: string, text: string}|null
     */
    private function handleSubmission($params, int $moduleId): ?array
    {
        /** @var \Joomla\CMS\Application\SiteApplication $app */
        $app     = $this->getApplication();
        $input   = $app->getInput();
        $session = $app->getSession();
        $key     = 'mod_newsletter_subscription.result.' . $moduleId;

        // Outcome of the previous request, shown once. The page is personal now, so keep it out of the page cache.
        $stored = $session->get($key);

        if (\is_array($stored)) {
            $session->clear($key);
            $app->allowCache(false);

            return $stored;
        }

        if (strtoupper($input->getMethod()) !== 'POST') {
            return null;
        }

        $subscribe   = $input->post->get('subscribe', null, 'cmd') !== null;
        $unsubscribe = $input->post->get('unsubscribe', null, 'cmd') !== null;

        if (!$subscribe && !$unsubscribe) {
            return null;
        }

        // Several modules can be on one page: only the one whose form was sent reacts.
        // Forms of older versions have no module number; the first instance takes them.
        $target = $input->post->getInt('nl_module', 0);

        if (($target !== 0 && $target !== $moduleId) || self::$submissionHandled) {
            return null;
        }

        self::$submissionHandled = true;

        if (!Session::checkToken('post')) {
            $result = ['type' => 'error', 'text' => Text::_('JINVALID_TOKEN_NOTICE')];
        } else {
            /** @var NewsletterSubscriptionHelper $helper */
            $helper = $this->getHelperFactory()->getHelper('NewsletterSubscriptionHelper');
            $email  = $input->post->get('email', '', 'string');

            $result = $this->checkBot($input->post->get('nl_hp', '', 'string'), $input->post->get('nl_ts', '', 'string'))
                ?? ($subscribe
                    ? $helper->subscribe($email, $params, $input->post->getInt('consent', 0) === 1)
                    : $helper->unsubscribe($email));
        }

        if (strtolower((string) $input->server->getString('HTTP_X_REQUESTED_WITH', '')) === 'xmlhttprequest') {
            $this->respondJson($result);
        }

        // No JavaScript: redirect (PRG) so a refresh does not resubmit the form.
        $session->set($key, $result);
        $app->redirect(Uri::getInstance()->toString(['path', 'query']));

        return null;
    }

    /**
     * Simple spam-bot checks that cost a real visitor nothing: a hidden field
     * that people never fill in, and a signed time stamp of when the form was
     * made, so a form posted within seconds is refused. Returns the outcome to
     * show when the request looks automatic, or null when it looks human.
     *
     * @return array{type: string, text: string}|null
     */
    private function checkBot(string $honeypot, string $stamp): ?array
    {
        // A bot that fills every field: pretend it worked, store nothing.
        if ($honeypot !== '') {
            return ['type' => 'success', 'text' => Text::_('MOD_NEWSLETTER_SUBSCRIPTION_MSG_SUBSCRIBED')];
        }

        // Forms made before this check existed (cached pages, open tabs) have no stamp: let them through.
        if ($stamp === '') {
            return null;
        }

        $parts = explode('.', $stamp, 2);
        $time  = ctype_digit($parts[0]) ? (int) $parts[0] : 0;

        if (
            $time === 0
            || !isset($parts[1])
            || !hash_equals($this->signTime($time), $stamp)
            || time() - $time < 3
        ) {
            return ['type' => 'error', 'text' => Text::_('MOD_NEWSLETTER_SUBSCRIPTION_MSG_TOO_FAST'), 'noField' => true];
        }

        return null;
    }

    private function signTime(int $time): string
    {
        return $time . '.' . hash_hmac('sha256', 'nl' . $time, (string) $this->getApplication()->get('secret'));
    }

    /**
     * Sends the outcome of a background request and ends the request.
     */
    private function respondJson(array $result): void
    {
        $app = $this->getApplication();

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $app->setHeader('Cache-Control', 'no-store', true);
        $app->sendHeaders();

        echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $app->close();
    }
}
