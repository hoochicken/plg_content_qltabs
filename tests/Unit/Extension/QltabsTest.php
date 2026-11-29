<?php

/**
 * @package        plg_content_qltabs
 * @copyright      Copyright (C) 2026 ql.de All rights reserved.
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Hoochicken\Plugin\Content\Qltabs\Tests\Unit\Extension;

use Hoochicken\Plugin\Content\Qltabs\Extension\Qltabs;
use Hoochicken\Plugin\Content\Qltabs\Helper\Shortcode;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Document\JsonDocument;
use Joomla\CMS\Event\Content\ContentPrepareEvent;
use Joomla\CMS\WebAsset\WebAssetManager;
use Joomla\Registry\Registry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(Qltabs::class)]
#[UsesClass(Shortcode::class)]
final class QltabsTest extends TestCase
{
    private const TABS = '{qltabs}{qltab title="One"}a{qltab title="Two"}b{/qltabs}';
    private const ACCORDION = '{qltabs type="accordion"}{qltab title="One"}a{/qltabs}';

    private CMSApplication&MockObject $app;
    private WebAssetManager&MockObject $wa;

    /** calls on the web asset manager: list of [method, args] */
    private array $assetCalls = [];
    private string $client = 'site';
    private string $template = 'qltemplate';

    protected function setUp(): void
    {
        $this->assetCalls = [];
        // registerAndUseStyle(), useScript(), addInlineStyle() ... are magic methods (__call)
        $this->wa = $this->getMockBuilder(WebAssetManager::class)->disableOriginalConstructor()->onlyMethods(['__call'])->getMock();
        $this->wa->method('__call')->willReturnCallback(function (string $method, array $args) {
            $this->assetCalls[] = [$method, $args];
            return $this->wa;
        });

        $document = $this->createMock(HtmlDocument::class);
        $document->method('getWebAssetManager')->willReturn($this->wa);

        $this->app = $this->createMock(CMSApplication::class);
        $this->app->method('getDocument')->willReturn($document);
        $this->app->method('isClient')->willReturnCallback(fn(string $client) => $client === $this->client);
        $this->app->method('getTemplate')->willReturnCallback(fn() => $this->template);
    }

    protected function tearDown(): void
    {
        $dir = JPATH_THEMES . '/' . $this->template . '/html/plg_content_qltabs';
        foreach (glob($dir . '/*.php') ?: [] as $file) {
            unlink($file);
        }
    }

    private function plugin(array $params = []): Qltabs
    {
        $plugin = new Qltabs(['name' => 'qltabs', 'type' => 'content', 'params' => new Registry($params)]);
        $plugin->setApplication($this->app);

        return $plugin;
    }

    private function prepare(Qltabs $plugin, string $text, string $context = 'com_content.article'): object
    {
        $item = (object) ['text' => $text];
        $plugin->onContentPrepare(new ContentPrepareEvent('onContentPrepare', [
            'context' => $context, 'subject' => $item, 'params' => new Registry(), 'page' => 0,
        ]));

        return $item;
    }

    /** @return list<string> "method:first argument" */
    private function assetMethods(): array
    {
        return array_map(fn(array $call) => $call[0] . ':' . ($call[1][0] ?? ''), $this->assetCalls);
    }

    public function testSubscribesToContentPrepare(): void
    {
        $this->assertSame(['onContentPrepare' => 'onContentPrepare'], Qltabs::getSubscribedEvents());
    }

    public function testRendersTabsAndLoadsAssets(): void
    {
        $item = $this->prepare($this->plugin(), '<p>' . self::TABS . '</p>');

        $this->assertStringContainsString('<div id="qltabs-1" class="qltabs qltabs-horizontal qltabs-nav-tabs">', $item->text);
        $this->assertStringNotContainsString('{qltab', $item->text);
        $this->assertSame([
            'registerAndUseStyle:plg_content_qltabs',
            'registerAndUseScript:plg_content_qltabs',
            'useScript:bootstrap.tab',
        ], $this->assetMethods());
        $this->assertSame('plg_content_qltabs/qltabs.css', $this->assetCalls[0][1][1]);
        $this->assertSame('plg_content_qltabs/qltabs.js', $this->assetCalls[1][1][1]);
        $this->assertSame(['type' => 'module'], $this->assetCalls[1][1][3]);
    }

    public function testAccordionLoadsCollapse(): void
    {
        $this->prepare($this->plugin(), self::ACCORDION);

        $this->assertContains('useScript:bootstrap.collapse', $this->assetMethods());
        $this->assertNotContains('useScript:bootstrap.tab', $this->assetMethods());
    }

    public function testButtonLoadsCollapseAndUsesButtonStyle(): void
    {
        $item = $this->prepare($this->plugin(['buttonStyle' => 'outline-dark']), '{qltabs type="button"}{qltab title="Some label"}Text to be shown{/qltabs}');

        $this->assertStringContainsString('class="btn btn-outline-dark collapsed"', $item->text);
        $this->assertContains('useScript:bootstrap.collapse', $this->assetMethods());
        $this->assertNotContains('useScript:bootstrap.tab', $this->assetMethods());
    }

    public function testQlbuttonShortForm(): void
    {
        $item = $this->prepare($this->plugin(), '<p>{qlbutton label="this is a label"} {/qlbutton}</p>');

        $this->assertStringContainsString('>this is a label</button>', $item->text);
        $this->assertStringNotContainsString('{qlbutton', $item->text);
        $this->assertContains('useScript:bootstrap.collapse', $this->assetMethods());
    }

    public function testAssetsAreAddedOncePerRequestAndPerType(): void
    {
        $plugin = $this->plugin();
        $this->prepare($plugin, self::TABS);
        $this->prepare($plugin, self::TABS);
        $this->prepare($plugin, self::ACCORDION);
        $this->prepare($plugin, self::ACCORDION);
        $this->prepare($plugin, '{qltabs type="button"}{qltab title="B"}b{/qltabs}');

        $this->assertSame([
            'registerAndUseStyle:plg_content_qltabs',
            'registerAndUseScript:plg_content_qltabs',
            'useScript:bootstrap.tab',
            'useScript:bootstrap.collapse',
        ], $this->assetMethods());
    }

    public function testIdsAreUniqueOnPagesWithSeveralArticles(): void
    {
        $plugin = $this->plugin();
        $first = $this->prepare($plugin, self::TABS);
        $second = $this->prepare($plugin, self::TABS);

        $this->assertStringContainsString('id="qltabs-1"', $first->text);
        $this->assertStringContainsString('id="qltabs-2"', $second->text);
    }

    /** @return array<string, array{array<string, mixed>, list<string>}> */
    public static function bootstrapOptions(): array
    {
        return [
            'template brings bootstrap.bundle.js' => [['bootstrapJs' => 0], ['registerAndUseStyle:plg_content_qltabs', 'registerAndUseScript:plg_content_qltabs']],
            'with bootstrap.css' => [['bootstrapCss' => 1], ['useStyle:bootstrap.css', 'registerAndUseStyle:plg_content_qltabs', 'registerAndUseScript:plg_content_qltabs', 'useScript:bootstrap.tab']],
        ];
    }

    #[DataProvider('bootstrapOptions')]
    public function testBootstrapOptions(array $params, array $expected): void
    {
        $this->prepare($this->plugin($params), self::TABS);

        $this->assertSame($expected, $this->assetMethods());
    }

    public function testTextWithoutTagsIsUntouchedAndLoadsNothing(): void
    {
        $item = $this->prepare($this->plugin(), '<p>Lorem {qltab title="x"}</p>');

        $this->assertSame('<p>Lorem {qltab title="x"}</p>', $item->text);
        $this->assertSame([], $this->assetCalls);
    }

    public function testItemWithoutTextIsIgnored(): void
    {
        $item = (object) ['title' => 'x'];
        $this->plugin()->onContentPrepare(new ContentPrepareEvent('onContentPrepare', [
            'context' => 'com_content.article', 'subject' => $item, 'params' => new Registry(), 'page' => 0,
        ]));

        $this->assertObjectNotHasProperty('text', $item);
    }

    public function testIndexerGetsTagsStripped(): void
    {
        $item = $this->prepare($this->plugin(), self::TABS, 'com_finder.indexer');

        $this->assertStringNotContainsString('{', $item->text);
        $this->assertStringNotContainsString('<div', $item->text);
        $this->assertStringContainsString('One', $item->text);
        $this->assertSame([], $this->assetCalls);
    }

    public function testApiGetsTagsStripped(): void
    {
        $this->client = 'api';
        $item = $this->prepare($this->plugin(), self::TABS);

        $this->assertStringNotContainsString('<div', $item->text);
        $this->assertStringContainsString('<p>Two</p>', $item->text);
    }

    public function testNonHtmlDocumentGetsNoAssets(): void
    {
        $app = $this->createMock(CMSApplication::class);
        $app->method('getDocument')->willReturn($this->createMock(JsonDocument::class));
        $plugin = $this->plugin();
        $plugin->setApplication($app);

        $item = $this->prepare($plugin, self::TABS);

        $this->assertStringContainsString('qltabs-horizontal', $item->text);
        $this->assertSame([], $this->assetCalls);
    }

    public function testParamsAreUsedForRendering(): void
    {
        $item = $this->prepare($this->plugin([
            'defaultType' => 'accordeon', 'accordeonSingleton' => 1, 'accordionOpenFirst' => 1, 'accordionHeading' => 'h4',
        ]), self::TABS);

        $this->assertStringContainsString('qltabs-accordion accordion', $item->text, 'legacy value "accordeon"');
        $this->assertStringContainsString('data-bs-parent="#qltabs-1"', $item->text);
        $this->assertStringContainsString('<h4 class="accordion-header">', $item->text);
        $this->assertStringContainsString('accordion-collapse collapse show', $item->text);

        $item = $this->prepare($this->plugin(['navStyle' => 'pills', 'fade' => 0]), self::TABS);
        $this->assertStringContainsString('nav nav-pills', $item->text);
        $this->assertStringNotContainsString('fade', $item->text);

        $item = $this->prepare($this->plugin(['defaultType' => 'vertical', 'verticalWidthbuttons' => 30]), self::TABS);
        $this->assertStringContainsString('style="--qltabs-nav-width:30%;"', $item->text);
    }

    public function testColorStyles(): void
    {
        $this->prepare($this->plugin([
            'useStyles' => 1, 'linkColor' => '#123ABC', 'activeColor' => '#fff', 'activeBackground' => '', 'borderColor' => '#cccccc',
        ]), self::TABS);

        $inline = array_values(array_filter($this->assetCalls, fn($call) => 'addInlineStyle' === $call[0]));
        $this->assertCount(1, $inline);
        $css = $inline[0][1][0];
        $this->assertStringContainsString('.qltabs .nav{--bs-nav-link-color:#123abc;--bs-nav-link-hover-color:#123abc}', $css);
        $this->assertStringContainsString('.qltabs .nav-tabs{--bs-nav-tabs-link-active-color:#fff;--bs-nav-tabs-border-color:#cccccc;--bs-nav-tabs-link-active-border-color:#cccccc}', $css);
        $this->assertStringContainsString('.qltabs.accordion{--bs-accordion-btn-color:#123abc;--bs-accordion-active-color:#fff;--bs-accordion-border-color:#cccccc}', $css);
        $this->assertStringContainsString('.qltabs-nav-tabs{--qltabs-border-color:#cccccc}', $css);
        $this->assertStringNotContainsString('active-bg', $css, 'empty option => no variable');
    }

    public function testColorStylesAreSanitizedAndOptional(): void
    {
        $this->assertSame('', $this->plugin(['linkColor' => '#000000'])->getStyles(), 'useStyles off');
        $this->assertSame('', $this->plugin(['useStyles' => 1])->getStyles(), 'no colors');
        $this->assertSame('', $this->plugin(['useStyles' => 1, 'linkColor' => 'red;}body{display:none', 'activeColor' => 'none', 'borderColor' => '#12'])->getStyles());

        $this->prepare($this->plugin(['useStyles' => 1]), self::TABS);
        $this->assertNotContains('addInlineStyle:', array_map(fn($c) => $c[0] . ':', $this->assetCalls));
    }

    public function testTemplateOverrideOfLayouts(): void
    {
        $dir = JPATH_THEMES . '/' . $this->template . '/html/plg_content_qltabs';
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        file_put_contents($dir . '/tabs.php', '<?php echo "override:" . $block["id"];');

        $plugin = $this->plugin();
        $this->assertSame($dir . '/tabs.php', $plugin->getLayoutPath('tabs'));
        // independent of the folder name (plugins/content/qltabs on a site, plg_content_qltabs as a repo)
        $this->assertSame(\dirname(__DIR__, 3) . '/tmpl/accordion.php', $plugin->getLayoutPath('accordion'), 'no override => plugin layout');
        $this->assertFileExists($plugin->getLayoutPath('accordion'));

        $this->assertSame('override:qltabs-1', $this->prepare($plugin, self::TABS)->text);
        $this->assertStringContainsString('accordion-item', $this->prepare($plugin, self::ACCORDION)->text);
    }
}
