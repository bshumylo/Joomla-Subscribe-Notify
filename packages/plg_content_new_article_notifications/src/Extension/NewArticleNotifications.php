<?php

namespace Zdebska\Plugin\Content\NewArticleNotifications\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Event\Model\AfterSaveEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;

/**
 * Notifies subscribers about new published articles via email,
 * Telegram and Mattermost.
 */
final class NewArticleNotifications extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    protected $autoloadLanguage = true;

    private const LOG_CATEGORY = 'plg_content_new_article_notifications';

    /**
     * Whether the file logger for LOG_CATEGORY has been registered in this request.
     */
    private static bool $loggerRegistered = false;

    public static function getSubscribedEvents(): array
    {
        return [
            'onContentAfterSave' => 'onContentAfterSave',
        ];
    }

    public function onContentAfterSave(AfterSaveEvent $event): void
    {
        if ($event->getContext() !== 'com_content.article' || !$event->getIsNew()) {
            return;
        }

        $article = $event->getItem();

        // Only announce articles that are created in the published state.
        if ((int) $article->state !== 1) {
            return;
        }

        $categories = array_map('intval', (array) $this->params->get('cat_id', []));

        if (!\in_array((int) $article->catid, $categories, true)) {
            return;
        }

        $url   = $this->getArticleUrl($article);
        $image = $this->getImageUrl($article);

        if ($this->params->get('send_tg')) {
            $this->sendTelegram($article, $url, $image);
        }

        if ($this->params->get('send_mm')) {
            $this->sendMattermost($article, $url, $image);
        }

        if ($this->params->get('send_emails')) {
            $this->sendEmails($article, $url, $image);
        }
    }

    private function getArticleUrl(object $article): string
    {
        $url = Uri::root() . 'index.php?option=com_content&view=article&id=' . (int) $article->id;

        if ((int) $article->catid > 1) {
            $url .= '&catid=' . (int) $article->catid;
        }

        return $url;
    }

    /**
     * Absolute URL of the intro image, or empty string.
     * Joomla 4+ stores images as "path#joomlaImage://..." — the fragment must be stripped.
     */
    private function getImageUrl(object $article): string
    {
        $images = json_decode((string) ($article->images ?? ''));
        $intro  = trim((string) ($images->image_intro ?? ''));

        if ($intro === '') {
            return '';
        }

        $intro = explode('#', $intro, 2)[0];

        if (preg_match('#^https?://#i', $intro)) {
            return $intro;
        }

        return Uri::root() . ltrim($intro, '/');
    }

    /**
     * Splits page builder layouts out of an HTML string. YOOtheme Pro keeps its
     * layout as one JSON object inside an HTML comment; the JSON may itself contain
     * "-->" (inside an HTML element), so the end of the comment is the first "-->"
     * after which the text decodes as JSON.
     *
     * @return  array{0: string, 1: array<int, array<mixed>>}  HTML without builder comments, decoded layouts.
     */
    private function splitBuilderLayouts(string $html): array
    {
        $layouts = [];
        $offset  = 0;

        while (preg_match('/<!--\s*\{/', $html, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $start = $m[0][1];
            $pos   = $start;
            $found = false;

            for ($tries = 0; $tries < 50 && ($end = strpos($html, '-->', $pos)) !== false; $tries++) {
                $data = json_decode(trim(substr($html, $start + 4, $end - $start - 4)), true);

                if (\is_array($data)) {
                    $layouts[] = $data;
                    $html      = substr($html, 0, $start) . substr($html, $end + 3);
                    $found     = true;
                    break;
                }

                $pos = $end + 3;
            }

            if (!$found) {
                $offset = $start + 4;
            }
        }

        return [$html, $layouts];
    }

    /**
     * Removes the builder layout and any other HTML comment.
     */
    private function stripBuilderComments(string $html): string
    {
        [$html] = $this->splitBuilderLayouts($html);

        return (string) preg_replace('/<!--.*?-->/s', '', $html);
    }

    /**
     * Visible plain text of an HTML fragment: no tags, no script/style contents,
     * entities decoded, whitespace collapsed.
     */
    private function htmlToText(string $html): string
    {
        $html = (string) preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', $html);

        // Block-level tags become spaces so "<p>A</p><p>B</p>" reads "A B", not "AB".
        $html = (string) preg_replace('#</?(?:p|div|br|li|ul|ol|h[1-6]|tr|td|th|blockquote)\b[^>]*>#i', ' ', $html);

        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8')));
    }

    private function getPlainIntro(object $article, int $maxLength = 490): string
    {
        $introtext = (string) ($article->introtext ?? '');
        $fulltext  = (string) ($article->fulltext ?? '');

        $text   = $this->htmlToText($this->stripBuilderComments($introtext));
        $suffix = trim($this->stripBuilderComments($fulltext)) !== '';

        if ($text === '') {
            $text   = $this->getBuilderText($introtext) ?: $this->getBuilderText($fulltext);
            $suffix = false;
        }

        if ($text === '') {
            $text   = $this->htmlToText((string) ($article->metadesc ?? ''));
            $suffix = false;
        }

        if (mb_strlen($text) > $maxLength) {
            $text = mb_substr($text, 0, $maxLength) . '...';
        } elseif ($suffix) {
            $text .= '...';
        }

        return $text;
    }

    /**
     * Readable text of a page builder layout stored as a JSON HTML comment
     * (collects every "props.content" string). Never throws.
     */
    private function getBuilderText(string $html): string
    {
        [, $layouts] = $this->splitBuilderLayouts($html);

        $parts = [];

        foreach ($layouts as $layout) {
            $this->collectBuilderContent($layout, $parts);
        }

        return implode(' ', $parts);
    }

    /**
     * @param   array<mixed>  $node   Builder node.
     * @param   string[]      $parts  Collected text fragments.
     */
    private function collectBuilderContent(array $node, array &$parts, int $depth = 0): void
    {
        // Elements switched off in the builder are not shown on the site, so they are not announced either.
        if (($node['props']['status'] ?? '') === 'disabled') {
            return;
        }

        $content = $node['props']['content'] ?? null;

        if (\is_string($content)) {
            $plain = $this->htmlToText($content);

            if ($plain !== '') {
                $parts[] = $plain;
            }
        }

        if ($depth > 50 || !\is_array($node['children'] ?? null)) {
            return;
        }

        foreach ($node['children'] as $child) {
            if (\is_array($child)) {
                $this->collectBuilderContent($child, $parts, $depth + 1);
            }
        }
    }

    /**
     * Email-ready intro: builder comments removed; when nothing visible remains,
     * the plain description in a paragraph.
     */
    private function getEmailIntro(object $article): string
    {
        $html = $this->stripBuilderComments((string) ($article->introtext ?? ''));

        // Images and other media count as content: an intro that is only a picture is kept.
        if (trim(strip_tags($html, '<img><picture><video><iframe><table>')) !== '') {
            return $html;
        }

        $plain = $this->getPlainIntro($article);

        return $plain === '' ? '' : '<p>' . htmlspecialchars($plain, ENT_QUOTES, 'UTF-8') . '</p>';
    }

    private function sendTelegram(object $article, string $url, string $image): void
    {
        $token   = trim((string) $this->params->get('token', ''));
        $channel = trim((string) $this->params->get('channel', ''));

        if ($token === '' || $channel === '') {
            return;
        }

        $intro = $this->getPlainIntro($article);
        $text  = '<strong>' . htmlspecialchars($article->title, ENT_NOQUOTES, 'UTF-8') . '</strong>'
            . ($intro === '' ? '' : "\n" . htmlspecialchars($intro, ENT_NOQUOTES, 'UTF-8'));

        $keyboard = [
            'inline_keyboard' => [[
                ['text' => Text::_('PLG_CONTENT_NEW_ARTICLE_NOTIFICATIONS_DETAILS'), 'url' => $url],
            ]],
        ];

        if ($image === '') {
            $endpoint = 'https://api.telegram.org/bot' . $token . '/sendMessage';
            $payload  = [
                'chat_id'      => $channel,
                'text'         => $text,
                'parse_mode'   => 'HTML',
                'reply_markup' => $keyboard,
            ];
        } else {
            $endpoint = 'https://api.telegram.org/bot' . $token . '/sendPhoto';
            $payload  = [
                'chat_id'      => $channel,
                'caption'      => $text,
                'parse_mode'   => 'HTML',
                'photo'        => $image,
                'reply_markup' => $keyboard,
            ];
        }

        $this->postJson($endpoint, $payload, 'Telegram');
    }

    private function sendMattermost(object $article, string $url, string $image): void
    {
        $webhook = trim((string) $this->params->get('mm_webhook', ''));

        if ($webhook === '') {
            return;
        }

        $intro = $this->getPlainIntro($article);
        $text  = '#### [' . $article->title . '](' . $url . ")\n"
            . ($intro === '' ? '' : $intro . "\n")
            . '[' . Text::_('PLG_CONTENT_NEW_ARTICLE_NOTIFICATIONS_DETAILS') . '](' . $url . ')';

        $payload = ['text' => $text];

        if ($image !== '') {
            $payload['attachments'] = [
                [
                    'fallback'  => (string) $article->title,
                    'image_url' => $image,
                ],
            ];
        }

        $this->postJson($webhook, $payload, 'Mattermost');
    }

    private function sendEmails(object $article, string $url, string $image): void
    {
        try {
            $db    = $this->getDatabase();
            $query = $db->getQuery(true)
                ->select($db->quoteName(['id', 'email', 'token']))
                ->from($db->quoteName('#__newsletter_subscribers'))
                ->where($db->quoteName('confirmed') . ' = 1');
            $subscribers = $db->setQuery($query)->loadObjectList();
        } catch (\RuntimeException $e) {
            $this->log('Cannot load subscribers: ' . $e->getMessage(), Log::ERROR);

            return;
        }

        if (!$subscribers) {
            return;
        }

        $newsletter = $this->params->get('newsletter') ?: Text::_('PLG_CONTENT_NEW_ARTICLE_NOTIFICATIONS_NEWSLETTER_DEFAULT');

        $title = htmlspecialchars((string) $article->title, ENT_QUOTES, 'UTF-8');
        $cover = $image === '' ? '' : "<div><img src='" . htmlspecialchars($image, ENT_QUOTES, 'UTF-8') . "' alt=''/></div>";

        $footer  = '';
        $channel = trim((string) $this->params->get('channel', ''));

        if ($this->params->get('send_tg') && $channel !== '') {
            $channelName = ltrim($channel, '@');
            $footer      = "<footer style='margin-top: 10px;'>"
                . Text::sprintf(
                    'PLG_CONTENT_NEW_ARTICLE_NOTIFICATIONS_TG_FOOTER',
                    "<a href='https://t.me/" . htmlspecialchars($channelName, ENT_QUOTES, 'UTF-8') . "' target='_blank'>"
                    . htmlspecialchars($channel, ENT_QUOTES, 'UTF-8') . '</a>'
                )
                . '</footer>';
        }

        $body = '<h2>' . $title . '</h2>'
            . $cover
            . $this->getEmailIntro($article)
            . "<div><a href='" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "' target='_blank' style='font-size: 16px;'>"
            . Text::_('PLG_CONTENT_NEW_ARTICLE_NOTIFICATIONS_READ_MORE') . '</a></div>'
            . $footer;

        $subject       = $newsletter . ': ' . $article->title;
        $mailerFactory = Factory::getContainer()->get(MailerFactoryInterface::class);
        $unsubText     = Text::_('PLG_CONTENT_NEW_ARTICLE_NOTIFICATIONS_UNSUBSCRIBE');

        // A long list must not be cut off by the time limit of the request.
        ignore_user_abort(true);

        if (\function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        // One email per subscriber, each with a personal unsubscribe link (and the
        // List-Unsubscribe headers that mail programs show as an "Unsubscribe" button).
        $mailer = null;

        foreach ($subscribers as $subscriber) {
            try {
                $token = (string) $subscriber->token;

                if ($token === '') {
                    $token = bin2hex(random_bytes(32));
                    $id    = (int) $subscriber->id;
                    $upd   = $db->getQuery(true)
                        ->update($db->quoteName('#__newsletter_subscribers'))
                        ->set($db->quoteName('token') . ' = :token')
                        ->where($db->quoteName('id') . ' = :id')
                        ->bind(':token', $token)
                        ->bind(':id', $id, \Joomla\Database\ParameterType::INTEGER);
                    $db->setQuery($upd)->execute();
                }

                $unsubUrl = Uri::root() . 'index.php?option=com_ajax&module=newsletter_subscription&method=unsubscribe&format=raw&token=' . $token;

                // One mailer for the whole mailing (one SMTP connection), cleaned between recipients.
                if ($mailer === null) {
                    $mailer = $mailerFactory->createMailer();
                    $mailer->SMTPKeepAlive = true;
                    $mailer->isHtml(true);
                    $mailer->setSubject($subject);
                }

                $mailer->clearAllRecipients();
                $mailer->clearCustomHeaders();
                $mailer->addRecipient((string) $subscriber->email);

                // With PHP mail() PHPMailer would encode a long header value and break it; there the link in the text still works.
                if ($mailer->Mailer !== 'mail') {
                    $mailer->addCustomHeader('List-Unsubscribe: <' . $unsubUrl . '>');
                    $mailer->addCustomHeader('List-Unsubscribe-Post: List-Unsubscribe=One-Click');
                }

                $mailer->setBody($body . "<p style='font-size: 12px; color: #666;'><a href='" . htmlspecialchars($unsubUrl, ENT_QUOTES, 'UTF-8') . "'>"
                    . $unsubText . '</a></p>');
                $mailer->Send();
            } catch (\Throwable $e) {
                $this->log('Email to a subscriber failed: ' . $e->getMessage(), Log::WARNING);
            }
        }
    }

    private function postJson(string $endpoint, array $payload, string $service): void
    {
        try {
            $response = HttpFactory::getHttp()->post(
                $endpoint,
                json_encode($payload),
                ['Content-Type' => 'application/json'],
                10
            );

            $status = $response->getStatusCode();

            if ($status < 200 || $status >= 300) {
                $this->log(
                    sprintf('%s notification failed (HTTP %d): %s', $service, $status, (string) $response->getBody()),
                    Log::WARNING
                );
            }
        } catch (\Throwable $e) {
            $this->log(sprintf('%s notification failed: %s', $service, $e->getMessage()), Log::WARNING);
        }
    }

    /**
     * Writes a message to administrator/logs/plg_content_new_article_notifications.php.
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
