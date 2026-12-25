<?php

namespace Zdebska\Module\NewsletterSubscription\Site\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Mail\MailerFactoryInterface;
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
     * Both methods return the outcome as ['type' => success|info|error, 'text' => message]
     * and leave showing it to the caller (the module shows it inside its own pop-up).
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

        if ($this->isSubscribed($email)) {
            return ['type' => 'info', 'text' => Text::_('MOD_NEWSLETTER_SUBSCRIPTION_MSG_ALREADY')];
        }

        $db        = $this->getDatabase();
        $consentAt = Factory::getDate()->toSql();

        try {
            $query = $db->getQuery(true)
                ->insert($db->quoteName('#__newsletter_subscribers'))
                ->columns($db->quoteName(['email', 'consent_at']))
                ->values(':email, :consent')
                ->bind(':email', $email)
                ->bind(':consent', $consentAt);
            $db->setQuery($query)->execute();
        } catch (\RuntimeException $e) {
            $this->log($e->getMessage(), Log::ERROR);

            return ['type' => 'error', 'text' => Text::_('MOD_NEWSLETTER_SUBSCRIPTION_MSG_ERROR')];
        }

        $this->sendGreeting($email, $params);

        return ['type' => 'success', 'text' => Text::_('MOD_NEWSLETTER_SUBSCRIPTION_MSG_SUBSCRIBED')];
    }

    /**
     * @return array{type: string, text: string}
     */
    public function unsubscribe(string $email): array
    {
        $email = trim($email);

        if (!$this->isValidEmail($email)) {
            return ['type' => 'error', 'text' => Text::_('MOD_NEWSLETTER_SUBSCRIPTION_MSG_INVALID_EMAIL')];
        }

        if (!$this->isSubscribed($email)) {
            return ['type' => 'info', 'text' => Text::_('MOD_NEWSLETTER_SUBSCRIPTION_MSG_NOT_SUBSCRIBED')];
        }

        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->delete($db->quoteName('#__newsletter_subscribers'))
            ->where($db->quoteName('email') . ' = :email')
            ->bind(':email', $email);
        $db->setQuery($query)->execute();

        return ['type' => 'success', 'text' => Text::_('MOD_NEWSLETTER_SUBSCRIPTION_MSG_UNSUBSCRIBED')];
    }

    /**
     * A valid address that also fits the database column (190 characters).
     */
    private function isValidEmail(string $email): bool
    {
        return mb_strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    private function isSubscribed(string $email): bool
    {
        $db    = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__newsletter_subscribers'))
            ->where($db->quoteName('email') . ' = :email')
            ->bind(':email', $email, ParameterType::STRING);

        return (int) $db->setQuery($query)->loadResult() > 0;
    }

    private function sendGreeting(string $email, Registry $params): void
    {
        $subject = $params->get('subject') ?: Text::_('MOD_NEWSLETTER_SUBSCRIPTION_GREETING_SUBJECT_DEFAULT');
        $body    = $params->get('message') ?: Text::_('MOD_NEWSLETTER_SUBSCRIPTION_GREETING_MESSAGE_DEFAULT');

        try {
            $mailer = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
            $mailer->addRecipient($email);
            $mailer->setSubject($subject);
            $mailer->isHtml(true);
            $mailer->setBody($body);
            // Plain-text version for mail programs that do not show HTML (also lowers spam scores).
            $mailer->AltBody = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) preg_replace('#<(script|style)\b[^>]*>.*?</\1>|</?(?:p|div|br|li|h[1-6])\b[^>]*>#is', ' ', $body)), ENT_QUOTES, 'UTF-8')));
            $mailer->Send();
        } catch (\Throwable $e) {
            $this->log($e->getMessage(), Log::WARNING);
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
