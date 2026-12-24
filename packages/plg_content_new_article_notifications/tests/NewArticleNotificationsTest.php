<?php

require_once __DIR__ . '/bootstrap.php';

\defined('_JEXEC') or die;

use PHPUnit\Framework\TestCase;
use Zdebska\Plugin\Content\NewArticleNotifications\Extension\NewArticleNotifications;

class NewArticleNotificationsTest extends TestCase
{
    private function plugin(): NewArticleNotifications
    {
        return (new ReflectionClass(NewArticleNotifications::class))->newInstanceWithoutConstructor();
    }

    private function callPrivate(object $obj, string $method, array $args)
    {
        $ref = new ReflectionMethod($obj, $method);
        $ref->setAccessible(true);

        return $ref->invokeArgs($obj, $args);
    }

    public function testImageUrlStripsJoomlaImageFragment(): void
    {
        $article = (object) [
            'images' => json_encode([
                'image_intro' => 'https://example.org/images/cover.jpg#joomlaImage://local-images/cover.jpg?width=800&height=600',
            ]),
        ];

        $url = $this->callPrivate($this->plugin(), 'getImageUrl', [$article]);

        $this->assertSame('https://example.org/images/cover.jpg', $url);
    }

    public function testImageUrlEmptyWhenNoIntroImage(): void
    {
        $article = (object) ['images' => json_encode(['image_intro' => ''])];

        $this->assertSame('', $this->callPrivate($this->plugin(), 'getImageUrl', [$article]));
    }

    public function testPlainIntroIsTruncated(): void
    {
        $article = (object) [
            'introtext' => '<p>' . str_repeat('абв ', 300) . '</p>',
            'fulltext'  => '',
        ];

        $text = $this->callPrivate($this->plugin(), 'getPlainIntro', [$article]);

        $this->assertLessThanOrEqual(493, mb_strlen($text));
        $this->assertStringEndsWith('...', $text);
        $this->assertStringNotContainsString('<p>', $text);
    }

    public function testPlainIntroAddsEllipsisWhenFulltextExists(): void
    {
        $article = (object) [
            'introtext' => '<p>Короткий вступ</p>',
            'fulltext'  => '<p>Продовження</p>',
        ];

        $this->assertSame(
            'Короткий вступ...',
            $this->callPrivate($this->plugin(), 'getPlainIntro', [$article])
        );
    }

    private function builderJson(): string
    {
        return '<!-- ' . json_encode([
            'type' => 'layout',
            'children' => [['type' => 'section', 'children' => [['type' => 'row', 'children' => [['type' => 'column', 'children' => [
                ['type' => 'text', 'props' => ['content' => '<p>Hello &amp; <b>world</b></p>']],
                ['type' => 'headline', 'props' => ['content' => 'Title']],
                ['type' => 'divider'],
            ]]]]]]],
        ]) . ' -->';
    }

    public function testPlainIntroFromBuilderLayout(): void
    {
        $article = (object) ['introtext' => $this->builderJson(), 'fulltext' => '', 'metadesc' => 'Meta'];

        $this->assertSame('Hello & world Title', $this->callPrivate($this->plugin(), 'getPlainIntro', [$article]));
    }

    public function testPlainIntroMalformedBuilderJsonIsEmpty(): void
    {
        $article = (object) ['introtext' => '<!-- {"type":"layout","children":[ -->', 'fulltext' => '', 'metadesc' => ''];

        $this->assertSame('', $this->callPrivate($this->plugin(), 'getPlainIntro', [$article]));
    }

    public function testPlainIntroFallsBackToMetaDescription(): void
    {
        $article = (object) ['introtext' => '<!-- {"type":"layout"} -->', 'fulltext' => '', 'metadesc' => '  Опис  <b>сторінки</b> '];

        $this->assertSame('Опис сторінки', $this->callPrivate($this->plugin(), 'getPlainIntro', [$article]));
    }

    public function testPlainIntroNormalArticleIgnoresMetaDescription(): void
    {
        $article = (object) ['introtext' => '<p>Текст</p>', 'fulltext' => '', 'metadesc' => 'Meta'];

        $this->assertSame('Текст', $this->callPrivate($this->plugin(), 'getPlainIntro', [$article]));
    }

    public function testStripBuilderCommentsRemovesComment(): void
    {
        $html = $this->callPrivate($this->plugin(), 'stripBuilderComments', ['<p>A</p>' . $this->builderJson()]);

        $this->assertSame('<p>A</p>', $html);
    }

    public function testEmailIntroKeepsNormalHtmlAndStripsComment(): void
    {
        $article = (object) ['introtext' => '<p>A</p><!-- {"x":1} -->', 'fulltext' => '', 'metadesc' => ''];

        $this->assertSame('<p>A</p>', $this->callPrivate($this->plugin(), 'getEmailIntro', [$article]));
    }

    public function testEmailIntroUsesPlainTextForBuilderOnlyArticle(): void
    {
        $article = (object) ['introtext' => $this->builderJson(), 'fulltext' => '', 'metadesc' => ''];

        $this->assertSame('<p>Hello &amp; world Title</p>', $this->callPrivate($this->plugin(), 'getEmailIntro', [$article]));
    }

    public function testSubscribedEventsMapping(): void
    {
        $events = NewArticleNotifications::getSubscribedEvents();

        $this->assertArrayHasKey('onContentAfterSave', $events);
    }

    public function testBuilderContentWithCommentInsideHtmlIsNotCutOff(): void
    {
        $layout  = ['type' => 'layout', 'children' => [['type' => 'text', 'props' => ['content' => '<p>A</p><!-- note --><p>B</p>']]]];
        $article = (object) ['introtext' => '<!-- ' . json_encode($layout) . ' -->', 'fulltext' => ''];

        $this->assertSame('A B', $this->callPrivate($this->plugin(), 'getPlainIntro', [$article]));
        $this->assertSame('<p>A B</p>', $this->callPrivate($this->plugin(), 'getEmailIntro', [$article]));
    }

    public function testBuilderTextSkipsScriptStyleAndDisabledElements(): void
    {
        $layout = ['type' => 'layout', 'children' => [
            ['type' => 'text', 'props' => ['content' => '<style>.a{color:red}</style><script>var k=1;</script><p>Visible</p>']],
            ['type' => 'text', 'props' => ['status' => 'disabled', 'content' => 'Secret draft'], 'children' => [
                ['type' => 'text', 'props' => ['content' => 'Secret child']],
            ]],
        ]];
        $article = (object) ['introtext' => '<!-- ' . json_encode($layout) . ' -->', 'fulltext' => ''];

        $this->assertSame('Visible', $this->callPrivate($this->plugin(), 'getPlainIntro', [$article]));
    }

    public function testEmailIntroKeepsImageOnlyIntro(): void
    {
        $article = (object) ['introtext' => '<p><img src="https://example.org/a.jpg" alt=""></p>', 'fulltext' => '', 'metadesc' => ''];

        $this->assertSame(
            '<p><img src="https://example.org/a.jpg" alt=""></p>',
            $this->callPrivate($this->plugin(), 'getEmailIntro', [$article])
        );
    }
}
