<?php

namespace Zdebska\Module\NewsletterSubscription\Site\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

class NewsletterSubscriptionHelper implements DatabaseAwareInterface
{
    use DatabaseAwareTrait;

    private const LOG_CATEGORY = 'mod_newsletter_subscription';

    /**
     * Whether the file logger for LOG_CATEGORY has been registered in this request.
     */
    private static bool $loggerRegistered = false;

    /**
     * The form methods return the outcome as ['type' => success|info|error, 'text' => message]
     * and leave showing it to the caller (the module shows it inside its own pop-up).
     *
     * With double opt-in (the default) the address is stored as unconfirmed and
     * a confirmation link is mailed; the answer is the same whether or not the
     * address was already known, so nobody can find out who is subscribed.
     *
     * @return array{type: string, text: string}
     */
    public function subscribe(string $email, Registry $params, bool $consent = false): array
    {
        $email = trim($email);

        if (!$consent) {
            return ['type' => 'error', 'text' => Text::_('MOD_NEWSLETTER_SUBSCRIPTION_MSG_CONSENT_REQUIRED')];
        }

        if (!$this->isValidEmail($email)) {
            return ['type' => 'error', 'text' => Text::_('MOD_NEWSLETTER_SUBSCRIPTION_MSG_INVALID_EMAIL')];
        }

        $optIn = (int) $params->get('double_optin', 1) === 1;
        $row   = $this->findByEmail($email);

        if ($row && !$optIn && (int) $row->confirmed === 1) {
            return ['type' => 'info', 'text' => Text::_('MOD_NEWSLETTER_SUBSCRIPTION_MSG_ALREADY')];
        }

        $db  = $this->getDatabase();
        $now = Factory::getDate()->toSql();

        try {
            if (!$row) {
                $token     = bin2hex(random_bytes(32));
                $confirmed = $optIn ? 0 : 1;
                $query     = $db->getQuery(true)
                    ->insert($db->quoteName('#__newsletter_subscribers'))
                    ->columns($db->quoteName(['email', 'created', 'consent_at', 'confirmed', 'token', 'requested_at']))
                    ->values(':email, :created, :consent, :confirmed, :token, :requested')
                    ->bind(':created', $now)
                    ->bind(':email', $email)
                    ->bind(':consent', $now)
                    ->bind(':confirmed', $confirmed, ParameterType::INTEGER)
                    ->bind(':token', $token)
                    ->bind(':requested', $now);
                $db->setQuery($query)->execute();
            } else {
                $token = $this->ensureToken($row);

                // Without double opt-in a waiting address is simply subscribed now.
                if (!$optIn && (int) $row->confirmed !== 1) {
                    $this->setConfirmed((int) $row->id, $now);
                    $row->confirmed = 1;
                    $row->requested_at = null;
                }

                // A confirmed address is left alone (no welcome email again); an unconfirmed one gets the link again, but not more often than every 5 minutes.
                if (($optIn && (int) $row->confirmed === 1) || !$this->canMail($row)) {
                    return $this->checkEmailResult($optIn);
                }

                $this->touch((int) $row->id);
            }
        } catch (\RuntimeException $e) {
            $this->log($e->getMessage(), Log::ERROR);

            return ['type' => 'error', 'text' => Text::_('MOD_NEWSLETTER_SUBSCRIPTION_MSG_ERROR')];
        }

        if ($optIn) {
            $sent = $this->sendMail(
                $email,
                Text::_('MOD_NEWSLETTER_SUBSCRIPTION_CONFIRM_SUBJECT'),
                Text::sprintf('MOD_NEWSLETTER_SUBSCRIPTION_CONFIRM_BODY', $this->esc($this->siteName()), $this->esc($this->actionUrl('confirm', $token))),
                null
            );

            // The subscription depends on this email: if it could not be sent, say so and allow an immediate retry.
            if (!$sent) {
                $this->clearRequested($email);

                return ['type' => 'error', 'text' => Text::_('MOD_NEWSLETTER_SUBSCRIPTION_MSG_ERROR')];
            }
        } else {
            $this->sendGreeting($email, $token, $params);
        }

        return $this->checkEmailResult($optIn);
    }

    /**
     * Asks to unsubscribe. The address is never removed here: a link is mailed
     * to it, so nobody can unsubscribe someone else. The answer is neutral.
     *
     * @return array{type: string, text: string}
     */
    public function unsubscribe(string $email): array
    {
        $email = trim($email);

        if (!$this->isValidEmail($email)) {
            return ['type' => 'error', 'text' => Text::_('MOD_NEWSLETTER_SUBSCRIPTION_MSG_INVALID_EMAIL')];
        }

        $row = $this->findByEmail($email);

        try {
            if ($row && $this->canMail($row)) {
                $token = $this->ensureToken($row);
                $this->touch((int) $row->id);

                // The answer stays neutral even if sending fails (an error would reveal that the address exists); the failure is logged.
                if (!$this->sendMail(
                    $email,
                    Text::_('MOD_NEWSLETTER_SUBSCRIPTION_UNSUB_SUBJECT'),
                    Text::sprintf('MOD_NEWSLETTER_SUBSCRIPTION_UNSUB_BODY', $this->esc($this->siteName()), $this->esc($this->actionUrl('unsubscribe', $token))),
                    null
                )) {
                    $this->clearRequested($email);
                }
            }
        } catch (\RuntimeException $e) {
            $this->log($e->getMessage(), Log::ERROR);

            return ['type' => 'error', 'text' => Text::_('MOD_NEWSLETTER_SUBSCRIPTION_MSG_ERROR')];
        }

        return ['type' => 'info', 'text' => Text::_('MOD_NEWSLETTER_SUBSCRIPTION_MSG_UNSUB_SENT')];
    }

    /**
     * Link in the confirmation email (com_ajax, format=raw). Opening it confirms the subscription.
     */
    public function confirmAjax(): string
    {
        $this->loadLanguage();
        $row = $this->findByToken($this->requestToken());

        if (!$row) {
            return $this->page(Text::_('MOD_NEWSLETTER_SUBSCRIPTION_PAGE_INVALID'), '');
        }

        if ((int) $row->confirmed === 1) {
            return $this->page(Text::_('MOD_NEWSLETTER_SUBSCRIPTION_PAGE_CONFIRMED'), '');
        }

        // A plain visit only shows a button: mail scanners open links, and they must not confirm for the owner of the address.
        if (strtoupper(Factory::getApplication()->getInput()->getMethod()) !== 'POST') {
            $form = '<form method="post" action="' . $this->esc($this->actionUrl('confirm', (string) $row->token)) . '">'
                . '<button type="submit">' . Text::_('MOD_NEWSLETTER_SUBSCRIPTION_PAGE_CONFIRM_BUTTON') . '</button></form>';

            return $this->page(Text::_('MOD_NEWSLETTER_SUBSCRIPTION_PAGE_CONFIRM_TITLE'), $form);
        }

        $this->setConfirmed((int) $row->id, null);
        $this->sendGreeting($row->email, (string) $row->token, $this->moduleParams());

        return $this->page(Text::_('MOD_NEWSLETTER_SUBSCRIPTION_PAGE_CONFIRMED'), '');
    }

    /**
     * Link in every email. A plain visit only shows a button (mail scanners open
     * links); the address is removed by the button, or by a mail program's
     * one-click request (RFC 8058), both POST.
     */
    public function unsubscribeAjax(): string
    {
        $this->loadLanguage();
        $token = $this->requestToken();
        $row   = $this->findByToken($token);

        if (!$row) {
            return $this->page(Text::_('MOD_NEWSLETTER_SUBSCRIPTION_PAGE_INVALID'), '');
        }

        if (strtoupper(Factory::getApplication()->getInput()->getMethod()) === 'POST') {
            $db    = $this->getDatabase();
            $id    = (int) $row->id;
            $query = $db->getQuery(true)
                ->delete($db->quoteName('#__newsletter_subscribers'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $id, ParameterType::INTEGER);
            $db->setQuery($query)->execute();

            return $this->page(Text::_('MOD_NEWSLETTER_SUBSCRIPTION_PAGE_UNSUBSCRIBED'), '');
        }

        $form = '<form method="post" action="' . $this->esc($this->actionUrl('unsubscribe', $token)) . '">'
            . '<button type="submit">' . Text::_('MOD_NEWSLETTER_SUBSCRIPTION_PAGE_UNSUB_BUTTON') . '</button></form>';

        return $this->page(Text::_('MOD_NEWSLETTER_SUBSCRIPTION_PAGE_UNSUB_TITLE'), $form);
    }

    /**
     * com_ajax does not load the module's texts by itself.
     */
    private function loadLanguage(): void
    {
        Factory::getApplication()->getLanguage()->load('mod_newsletter_subscription', JPATH_SITE . '/modules/mod_newsletter_subscription');
    }

    /**
     * @return array{type: string, text: string}
     */
    private function checkEmailResult(bool $optIn): array
    {
        return $optIn
            ? ['type' => 'success', 'text' => Text::_('MOD_NEWSLETTER_SUBSCRIPTION_MSG_CHECK_EMAIL')]
            : ['type' => 'success', 'text' => Text::_('MOD_NEWSLETTER_SUBSCRIPTION_MSG_SUBSCRIBED')];
    }

    private function requestToken(): string
    {
        $token = (string) Factory::getApplication()->getInput()->getString('token', '');

        return preg_match('/^[0-9a-f]{64}$/', $token) ? $token : '';
    }

    private function actionUrl(string $method, string $token): string
    {
        return Uri::root() . 'index.php?option=com_ajax&module=newsletter_subscription&method=' . $method . '&format=raw&token=' . $token;
    }

    private function siteName(): string
    {
        return (string) Factory::getApplication()->get('sitename');
    }

    private function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Small standalone page for the links in emails (no template needed).
     */
    private function page(string $title, string $extra): string
    {
        $lang = Factory::getApplication()->getLanguage()->getTag();

        return '<!DOCTYPE html><html lang="' . $this->esc($lang) . '"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
            . '<title>' . $this->esc($title) . ' - ' . $this->esc($this->siteName()) . '</title>'
            . '<style>body{font:18px/1.5 system-ui,sans-serif;max-width:32rem;margin:15vh auto;padding:0 1rem;text-align:center}'
            . 'button{font:inherit;padding:.6em 1.4em;cursor:pointer}</style></head><body>'
            . '<h1 style="font-size:1.5rem">' . $this->esc($title) . '</h1>' . $extra
            . '<p><a href="' . $this->esc(Uri::root()) . '">' . Text::_('MOD_NEWSLETTER_SUBSCRIPTION_PAGE_HOME') . '</a></p></body></html>';
    }

    private function moduleParams(): Registry
    {
        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName('params'))
            ->from($db->quoteName('#__modules'))
            ->where($db->quoteName('module') . ' = ' . $db->quote('mod_newsletter_subscription'))
            ->where($db->quoteName('published') . ' = 1')
            ->order($db->quoteName('id'));

        return new Registry((string) $db->setQuery($query, 0, 1)->loadResult());
    }

    private function findByEmail(string $email): ?object
    {
        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__newsletter_subscribers'))
            ->where($db->quoteName('email') . ' = :email')
            ->bind(':email', $email, ParameterType::STRING);

        return $db->setQuery($query)->loadObject() ?: null;
    }

    private function findByToken(string $token): ?object
    {
        if ($token === '') {
            return null;
        }

        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__newsletter_subscribers'))
            ->where($db->quoteName('token') . ' = :token')
            ->bind(':token', $token, ParameterType::STRING);

        return $db->setQuery($query)->loadObject() ?: null;
    }

    /**
     * Subscribers from before 2.3.0 have no token yet; they get one when first needed.
     */
    private function ensureToken(object $row): string
    {
        if (!empty($row->token)) {
            return (string) $row->token;
        }

        $token = bin2hex(random_bytes(32));
        $id    = (int) $row->id;
        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->update($db->quoteName('#__newsletter_subscribers'))
            ->set($db->quoteName('token') . ' = :token')
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':token', $token)
            ->bind(':id', $id, ParameterType::INTEGER);
        $db->setQuery($query)->execute();

        return $token;
    }

    /**
     * At most one email (confirmation or unsubscribe link) per address every 5 minutes.
     */
    private function canMail(object $row): bool
    {
        return empty($row->requested_at) || strtotime((string) $row->requested_at . ' UTC') < time() - 300;
    }

    private function setConfirmed(int $id, ?string $consentAt): void
    {
        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->update($db->quoteName('#__newsletter_subscribers'))
            ->set($db->quoteName('confirmed') . ' = 1')
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        if ($consentAt !== null) {
            $query->set($db->quoteName('consent_at') . ' = :consent')->bind(':consent', $consentAt);
        }

        $db->setQuery($query)->execute();
    }

    private function clearRequested(string $email): void
    {
        try {
            $db    = $this->getDatabase();
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__newsletter_subscribers'))
                ->set($db->quoteName('requested_at') . ' = NULL')
                ->where($db->quoteName('email') . ' = :email')
                ->bind(':email', $email);
            $db->setQuery($query)->execute();
        } catch (\RuntimeException $e) {
            $this->log($e->getMessage(), Log::WARNING);
        }
    }

    private function touch(int $id): void
    {
        $now   = Factory::getDate()->toSql();
        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->update($db->quoteName('#__newsletter_subscribers'))
            ->set($db->quoteName('requested_at') . ' = :now')
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':now', $now)
            ->bind(':id', $id, ParameterType::INTEGER);
        $db->setQuery($query)->execute();
    }

    /**
     * A valid address that also fits the database column (190 characters).
     */
    private function isValidEmail(string $email): bool
    {
        return mb_strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    private function sendGreeting(string $email, string $token, Registry $params): void
    {
        $subject = $params->get('subject') ?: Text::_('MOD_NEWSLETTER_SUBSCRIPTION_GREETING_SUBJECT_DEFAULT');
        $body    = $params->get('message') ?: Text::_('MOD_NEWSLETTER_SUBSCRIPTION_GREETING_MESSAGE_DEFAULT');

        $this->sendMail($email, $subject, $body, $token);
    }

    /**
     * Sends one email. With a token it gets the unsubscribe link in the text and
     * the List-Unsubscribe headers that mail programs show as an "Unsubscribe" button.
     */
    private function sendMail(string $email, string $subject, string $body, ?string $token): bool
    {
        try {
            $mailer = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
            $mailer->addRecipient($email);
            $mailer->setSubject($subject);
            $mailer->isHtml(true);

            if ($token !== null) {
                $url   = $this->actionUrl('unsubscribe', $token);
                $body .= '<p style="font-size:12px;color:#666"><a href="' . $this->esc($url) . '">'
                    . Text::_('MOD_NEWSLETTER_SUBSCRIPTION_EMAIL_UNSUBSCRIBE') . '</a></p>';

                // With PHP mail() PHPMailer would encode a long header value and break it; there the link in the text still works.
                if ($mailer->Mailer !== 'mail') {
                    $mailer->addCustomHeader('List-Unsubscribe: <' . $url . '>');
                    $mailer->addCustomHeader('List-Unsubscribe-Post: List-Unsubscribe=One-Click');
                }
            }

            $mailer->setBody($body);
            // Plain-text version for mail programs that do not show HTML (also lowers spam scores).
            $mailer->AltBody = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) preg_replace('#<(script|style)\b[^>]*>.*?</\1>|</?(?:p|div|br|li|h[1-6])\b[^>]*>#is', ' ', $body)), ENT_QUOTES, 'UTF-8')));

            if ($mailer->Send() !== true) {
                $this->log('Email to a subscriber was not sent', Log::WARNING);

                return false;
            }

            return true;
        } catch (\Throwable $e) {
            $this->log($e->getMessage(), Log::WARNING);

            return false;
        }
    }

    /**
     * Writes a message to administrator/logs/mod_newsletter_subscription.php.
     *
     * Joomla only writes a category to a file once a logger is registered for it,
     * so the logger is added on first use (every priority except debug).
     */
    private function log(string $message, int $priority): void
    {
        if (!self::$loggerRegistered) {
            Log::addLogger(
                ['text_file' => self::LOG_CATEGORY . '.php'],
                Log::ALL & ~Log::DEBUG,
                [self::LOG_CATEGORY]
            );
            self::$loggerRegistered = true;
        }

        Log::add($message, $priority, self::LOG_CATEGORY);
    }
}
