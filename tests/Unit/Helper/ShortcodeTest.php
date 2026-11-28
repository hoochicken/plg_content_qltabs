<?php

/**
 * @package        plg_content_qltabs
 * @copyright      Copyright (C) 2026 ql.de All rights reserved.
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Hoochicken\Plugin\Content\Qltabs\Tests\Unit\Helper;

use Hoochicken\Plugin\Content\Qltabs\Helper\Shortcode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Shortcode::class)]
final class ShortcodeTest extends TestCase
{
    private const SIMPLE = '{qltabs}{qltab title="One"}Text one{qltab title="Two"}Text two{/qltabs}';

    /** collapses whitespace between tags for readable assertions */
    private static function html(string $html): string
    {
        return trim((string) preg_replace('/>\s+</', '><', $html));
    }

    private static function dom(string $html): \DOMXPath
    {
        $doc = new \DOMDocument();
        $doc->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>', LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($doc);
    }

    /**
     * Fails on a block element inside a <p>, nested <p> or a </p> without <p> – the things a browser
     * "repairs" into a broken layout.
     */
    private static function assertValidParagraphs(string $html): void
    {
        preg_match_all('~<(/?)(p|div|button|h[1-6]|ul|ol|table)(?=[\s>])~i', $html, $tags, PREG_SET_ORDER);
        $open = false;
        foreach ($tags as [, $closing, $name]) {
            $name = strtolower($name);
            if ('p' === $name) {
                self::assertSame('' !== $closing, $open, ($closing ? 'stray </p>' : 'nested <p>') . " in:\n$html");
                $open = '' === $closing;
                continue;
            }
            self::assertFalse($open, "<$closing$name> inside a <p> in:\n$html");
        }
        self::assertFalse($open, "unclosed <p> in:\n$html");
    }

    /** @return list<string> inner HTML of the panes (tab-pane or accordion-body) */
    private static function panes(string $html): array
    {
        $xpath = self::dom($html);
        $panes = [];
        foreach ($xpath->query('//*[contains(@class,"tab-pane") or contains(@class,"accordion-body")]') as $node) {
            $inner = '';
            foreach ($node->childNodes as $child) {
                $inner .= $node->ownerDocument->saveHTML($child);
            }
            $panes[] = trim($inner);
        }
        return $panes;
    }

    public function testTextWithoutTagsIsUnchanged(): void
    {
        $text = '<p>Lorem {qltab title="x"} ipsum</p>';

        $this->assertSame($text, (new Shortcode())->render($text));
        $this->assertFalse(Shortcode::hasTags($text));
        $this->assertFalse(Shortcode::hasTags('{qltabs} without end'));
        $this->assertTrue(Shortcode::hasTags('{QLTABS}{/qltabs}'));
    }

    public function testBlockWithoutTabsIsLeftAsIs(): void
    {
        $text = '<p>{qltabs}nothing here{/qltabs}</p>';

        $this->assertSame($text, (new Shortcode())->render($text));
    }

    public function testRendersBootstrap5HorizontalTabs(): void
    {
        $html = (new Shortcode())->render(self::SIMPLE);
        $xpath = self::dom($html);

        $root = $xpath->query('//div[@id="qltabs-1"]')->item(0);
        $this->assertNotNull($root);
        $this->assertSame('qltabs qltabs-horizontal qltabs-nav-tabs', $root->getAttribute('class'));

        $buttons = $xpath->query('//div[contains(@class,"nav-tabs")][@role="tablist"]/button');
        $this->assertSame(2, $buttons->length);
        $this->assertSame('nav-link active', $buttons->item(0)->getAttribute('class'));
        $this->assertSame('tab', $buttons->item(0)->getAttribute('data-bs-toggle'));
        $this->assertSame('#qltabs-1-1', $buttons->item(0)->getAttribute('data-bs-target'));
        $this->assertSame('true', $buttons->item(0)->getAttribute('aria-selected'));
        $this->assertSame('One', $buttons->item(0)->textContent);
        $this->assertSame('false', $buttons->item(1)->getAttribute('aria-selected'));
        $this->assertSame('-1', $buttons->item(1)->getAttribute('tabindex'));

        $panes = $xpath->query('//div[@class="tab-content"]/div[@role="tabpanel"]');
        $this->assertSame(2, $panes->length);
        $this->assertSame('tab-pane fade active show', $panes->item(0)->getAttribute('class'));
        $this->assertSame('tab-pane fade', $panes->item(1)->getAttribute('class'));
        $this->assertSame('qltabs-1-1-tab', $panes->item(0)->getAttribute('aria-labelledby'));
        $this->assertSame(['Text one', 'Text two'], self::panes($html));
    }

    /** @return array<string, array{string, string, string}> tag, expected type, expected nav */
    public static function types(): array
    {
        return [
            'default' => ['{qltabs}', 'horizontal', 'tabs'],
            'type attribute' => ['{qltabs type="vertical"}', 'vertical', 'pills'],
            'legacy class vertical' => ['{qltabs class="vertical qlwidth33"}', 'vertical', 'pills'],
            'legacy class accordeon' => ['{qltabs class="accordeon"}', 'accordion', 'tabs'],
            'type accordeon (old spelling)' => ['{qltabs type="accordeon"}', 'accordion', 'tabs'],
            'type wins over class' => ['{qltabs type="horizontal" class="vertical"}', 'horizontal', 'tabs'],
            'invalid type => default' => ['{qltabs type="carousel"}', 'horizontal', 'tabs'],
            'pills' => ['{qltabs nav="pills"}', 'horizontal', 'pills'],
            'underline' => ['{qltabs nav="underline"}', 'horizontal', 'underline'],
            'vertical underline stays' => ['{qltabs type="vertical" nav="underline"}', 'vertical', 'underline'],
            'invalid nav => default' => ['{qltabs nav="buttons"}', 'horizontal', 'tabs'],
        ];
    }

    #[DataProvider('types')]
    public function testTypeAndNavStyle(string $tag, string $type, string $nav): void
    {
        $block = (new Shortcode())->parseBlock(substr($tag, 7, -1), '{qltab title="A"}a');

        $this->assertSame($type, $block['type']);
        $this->assertSame($nav, $block['nav']);
    }

    public function testDefaultsFromOptions(): void
    {
        $shortcode = new Shortcode('accordeon', 'pills', false, 40, true, true, 'h4');
        $block = $shortcode->parseBlock('', '{qltab title="A"}a{qltab title="B"}b');

        $this->assertSame('accordion', $block['type'], 'legacy option value "accordeon"');
        $this->assertSame('pills', $block['nav']);
        $this->assertFalse($block['fade']);
        $this->assertTrue($block['singleton']);
        $this->assertSame(0, $block['open'], 'first item open');
        $this->assertSame('h4', $block['heading']);

        $vertical = $shortcode->parseBlock(' type="vertical"', '{qltab title="A"}a');
        $this->assertStringStartsWith('--qltabs-nav-width:40%;', $vertical['style']);
    }

    public function testInvalidOptionsFallBack(): void
    {
        $block = (new Shortcode('nonsense', 'nonsense', true, 500, false, false, 'script'))->parseBlock(' type="vertical"', '{qltab title="A"}a');

        $this->assertSame('vertical', $block['type'], 'type attribute');
        $this->assertSame('pills', $block['nav']);
        $this->assertSame('h3', $block['heading']);
        $this->assertSame('--qltabs-nav-width:75%;', $block['style'], 'width clamped');
        $this->assertSame('horizontal', (new Shortcode('nonsense'))->parseBlock('', '{qltab title="A"}a')['type']);
    }

    /** @return array<string, array{string, int}> */
    public static function widths(): array
    {
        return [
            'default' => ['', 25],
            'attribute' => [' width="30"', 30],
            'legacy qlwidth' => [' class="vertical qlwidth33"', 33],
            'legacy width' => [' class="vertical width40"', 40],
            'legacy qltabsWidth' => [' class="vertical qltabsWidth20"', 20],
            'too small' => [' width="2"', 10],
            'too big' => [' width="100"', 75],
        ];
    }

    #[DataProvider('widths')]
    public function testVerticalWidth(string $attributes, int $width): void
    {
        $block = (new Shortcode())->parseBlock(' type="vertical"' . $attributes, '{qltab title="A"}a');

        $this->assertSame("--qltabs-nav-width:{$width}%;", $block['style']);
    }

    public function testVerticalMarkup(): void
    {
        $html = (new Shortcode())->render('{qltabs type="vertical" style="color:red"}{qltab title="A"}a{qltab title="B"}b{/qltabs}');
        $xpath = self::dom($html);

        $root = $xpath->query('//div[@id="qltabs-1"]')->item(0);
        $this->assertSame('qltabs qltabs-vertical qltabs-nav-pills d-md-flex align-items-start', $root->getAttribute('class'));
        $this->assertSame('--qltabs-nav-width:25%;color:red', $root->getAttribute('style'));
        $nav = $xpath->query('//div[@role="tablist"]')->item(0);
        $this->assertSame('qltabs-nav nav nav-pills flex-column', $nav->getAttribute('class'));
        $this->assertSame('vertical', $nav->getAttribute('aria-orientation'));
    }

    /** @return array<string, array{string, bool}> */
    public static function fades(): array
    {
        return [
            'default' => ['', true],
            'attribute off' => [' fade="0"', false],
            'attribute yes' => [' fade="yes"', true],
            'legacy plop' => [' class="horizontal plop"', false],
            'legacy fadein' => [' class="fadein"', true],
            'legacy slidedown' => [' class="slidedown"', true],
        ];
    }

    #[DataProvider('fades')]
    public function testFade(string $attributes, bool $fade): void
    {
        $this->assertSame($fade, (new Shortcode())->parseBlock($attributes, '{qltab title="A"}a')['fade']);
    }

    public function testWithoutFadeTheActivePaneHasNoShowClass(): void
    {
        $html = (new Shortcode(fade: false))->render(self::SIMPLE);

        $this->assertStringContainsString('class="tab-pane active"', $html);
        $this->assertStringContainsString('class="tab-pane"', $html);
        $this->assertStringNotContainsString('fade', $html);
    }

    /** @return array<string, array{string, string, int}> */
    public static function openTabs(): array
    {
        return [
            'tabs default first' => ['', 'horizontal', 0],
            'tabs open=2' => [' open="2"', 'horizontal', 1],
            'tabs open=0 => first' => [' open="0"', 'horizontal', 0],
            'tabs open=9 => first' => [' open="9"', 'horizontal', 0],
            'accordion default none' => [' type="accordion"', 'accordion', -1],
            'accordion open=3' => [' type="accordion" open="3"', 'accordion', 2],
            'accordion open=x' => [' type="accordion" open="x"', 'accordion', -1],
        ];
    }

    #[DataProvider('openTabs')]
    public function testOpen(string $attributes, string $type, int $open): void
    {
        $block = (new Shortcode())->parseBlock($attributes, '{qltab title="A"}a{qltab title="B"}b{qltab title="C"}c');

        $this->assertSame($type, $block['type']);
        $this->assertSame($open, $block['open']);
    }

    public function testOpenSecondTabRendersItActive(): void
    {
        $xpath = self::dom((new Shortcode())->render('{qltabs open="2"}{qltab title="A"}a{qltab title="B"}b{/qltabs}'));

        $this->assertSame('nav-link', $xpath->query('//button')->item(0)->getAttribute('class'));
        $this->assertSame('nav-link active', $xpath->query('//button')->item(1)->getAttribute('class'));
        $this->assertSame('tab-pane fade active show', $xpath->query('//*[@id="qltabs-1-2"]')->item(0)->getAttribute('class'));
    }

    public function testAccordionMarkup(): void
    {
        $html = (new Shortcode())->render('{qltabs type="accordion" open="2"}{qltab title="A"}a{qltab title="B"}b{/qltabs}');
        $xpath = self::dom($html);

        $root = $xpath->query('//div[@id="qltabs-1"]')->item(0);
        $this->assertSame('qltabs qltabs-accordion accordion', $root->getAttribute('class'));
        $items = $xpath->query('//div[@id="qltabs-1"]/div[@class="accordion-item"]');
        $this->assertSame(2, $items->length);

        $buttons = $xpath->query('//h3[@class="accordion-header"]/button');
        $this->assertSame('accordion-button collapsed', $buttons->item(0)->getAttribute('class'));
        $this->assertSame('false', $buttons->item(0)->getAttribute('aria-expanded'));
        $this->assertSame('collapse', $buttons->item(0)->getAttribute('data-bs-toggle'));
        $this->assertSame('#qltabs-1-1', $buttons->item(0)->getAttribute('data-bs-target'));
        $this->assertSame('accordion-button', $buttons->item(1)->getAttribute('class'));
        $this->assertSame('true', $buttons->item(1)->getAttribute('aria-expanded'));

        $this->assertSame('accordion-collapse collapse', $xpath->query('//*[@id="qltabs-1-1"]')->item(0)->getAttribute('class'));
        $this->assertSame('accordion-collapse collapse show', $xpath->query('//*[@id="qltabs-1-2"]')->item(0)->getAttribute('class'));
        $this->assertSame(0, $xpath->query('//*[@data-bs-parent]')->length, 'items open independently by default');
        $this->assertSame(['a', 'b'], self::panes($html));
    }

    public function testAccordionSingletonAndHeading(): void
    {
        $xpath = self::dom((new Shortcode())->render('{qltabs id="faq" type="accordion" singleton="1" heading="h2"}{qltab title="A"}a{qltab title="B"}b{/qltabs}'));

        $this->assertSame(2, $xpath->query('//h2[@class="accordion-header"]')->length);
        $collapses = $xpath->query('//*[contains(@class,"accordion-collapse")]');
        $this->assertSame('#faq', $collapses->item(0)->getAttribute('data-bs-parent'));
        $this->assertSame('#faq', $collapses->item(1)->getAttribute('data-bs-parent'));

        $block = (new Shortcode())->parseBlock(' type="accordion" heading="script"', '{qltab title="A"}a');
        $this->assertSame('h3', $block['heading'], 'only whitelisted elements');
    }

    public function testIdsAreUniqueAcrossBlocksAndCalls(): void
    {
        $shortcode = new Shortcode();
        $first = $shortcode->render(self::SIMPLE . self::SIMPLE);
        $second = $shortcode->render(self::SIMPLE);

        $this->assertStringContainsString('id="qltabs-1"', $first);
        $this->assertStringContainsString('id="qltabs-2"', $first);
        $this->assertStringContainsString('id="qltabs-3-2"', $second, 'a blog page renders several articles');
    }

    public function testCustomIds(): void
    {
        $html = (new Shortcode())->render('{qltabs id="Über uns!"}{qltab title="A" id="team"}a{qltab title="B" id="team"}b{qltab title="C" id="9x"}c{/qltabs}');

        $this->assertStringContainsString('id="ber-uns"', $html, 'sanitized');
        $this->assertStringContainsString('id="team"', $html);
        $this->assertStringContainsString('id="team-2"', $html, 'duplicate tab id');
        $this->assertStringContainsString('id="ber-uns-3"', $html, 'invalid id => generated one');
        $this->assertSame('ber-uns', Shortcode::sanitizeId(' über uns '));
        $this->assertNull(Shortcode::sanitizeId('123'));
        $this->assertNull(Shortcode::sanitizeId(''));
    }

    public function testEscaping(): void
    {
        $html = (new Shortcode())->render(
            '{qltabs class=\'x" onclick="alert(1)\' style=\'color:red" onmouseover="alert(2)\'}'
            . '{qltab title="<b>Fish</b> &amp; <i>Chips</i>"}a'
            . '{qltab title=&quot;Say &lt;hi&gt;&quot;}b{/qltabs}'
        );

        $this->assertStringNotContainsString('onclick="', $html);
        $this->assertStringNotContainsString('onmouseover="', $html);
        $this->assertStringContainsString('>Fish &amp; Chips</button>', $html);
        $this->assertStringContainsString('>Say</button>', $html, 'markup in titles is removed');
    }

    public function testAttributesWithQuoteVariants(): void
    {
        $this->assertSame(
            ['title' => 'A "B"', 'id' => 'x', 'class' => 'y z', 'style' => ''],
            Shortcode::parseAttributes(' title=&quot;A "B"&quot; ID="x" class=\'y z\' style=""')
        );
    }

    /** @return array<string, array{string, list<string>, string}> text, panes, text around the block ("|") */
    public static function editorVariants(): array
    {
        return [
            'inline' => [
                self::SIMPLE,
                ['Text one', 'Text two'],
                '|',
            ],
            'every tag its own paragraph (TinyMCE)' => [
                '<p>{qltabs}</p><p>{qltab title="One"}</p><p>Text one</p><p>{qltab title="Two"}</p><p>Text two</p><p>{/qltabs}</p>',
                ['<p>Text one</p>', '<p>Text two</p>'],
                '|',
            ],
            'tags at the start of paragraphs' => [
                "<p>{qltabs}{qltab title=\"One\"}Text one</p>\n<p>more</p>\n<p>{qltab title=\"Two\"}Text two</p>\n<p>{/qltabs}</p>",
                ['<p>Text one</p><p>more</p>', '<p>Text two</p>'],
                '|',
            ],
            'tags at the end of paragraphs' => [
                '<p>Intro{qltabs}{qltab title="One"}</p><p>Text one{qltab title="Two"}</p><p>Text two{/qltabs}</p><p>Outro</p>',
                ['<p>Text one</p>', '<p>Text two</p>'],
                '<p>Intro</p>|<p>Outro</p>',
            ],
            'in the middle of a paragraph' => [
                '<p>Intro {qltabs}{qltab title="One"}Text one{qltab title="Two"}Text two{/qltabs} outro</p>',
                ['<p>Text one</p>', '<p>Text two</p>'],
                '<p>Intro </p>|<p> outro</p>',
            ],
            'block elements in the panes' => [
                '<p>{qltabs}{qltab title="One"}</p><ul><li>x</li></ul><p>{qltab title="Two"}</p><h4>Head</h4><table><tr><td>t</td></tr></table><p>{/qltabs}</p>',
                ['<ul><li>x</li></ul>', '<h4>Head</h4><table><tr><td>t</td></tr></table>'],
                '|',
            ],
            'paragraph attributes and spacing paragraphs' => [
                '<p class="lead">{qltabs}</p><p style="color:red">{qltab title="One"}</p><p>&nbsp;</p><p>Text one</p><p>{qltab title="Two"}Text two</p><p class="x">{/qltabs}</p>',
                ["<p>\u{a0}</p><p>Text one</p>", '<p>Text two</p>'], // DOM gives &nbsp; as U+00A0
                '|',
            ],
            'line breaks between the tags' => [
                "<p>{qltabs}</p>\n<p>{qltab title=\"One\"}</p>\n<p>Text one</p>\n<p>{qltab title=\"Two\"}</p>\n<p>Text two</p>\n<p>{/qltabs}</p>",
                ['<p>Text one</p>', '<p>Text two</p>'],
                '|',
            ],
        ];
    }

    #[DataProvider('editorVariants')]
    public function testParagraphsStayValid(string $text, array $panes, string $around): void
    {
        $html = (new Shortcode())->render($text);

        self::assertValidParagraphs($html);
        $this->assertSame($panes, array_map(static fn(string $pane) => self::html($pane), self::panes($html)));
        $this->assertStringNotContainsString('{', $html);

        // the text around the block ("|"), the block is the outermost <div>
        $this->assertSame($around, (string) preg_replace('~<div id="qltabs-1".*</div>~s', '|', self::html($html)));
    }

    public function testTwoBlocksWithTextBetween(): void
    {
        $html = (new Shortcode())->render('<p>A</p><p>{qltabs}{qltab title="1"}x{/qltabs}</p><p>Between</p><p>{qltabs type="accordion"}{qltab title="2"}y{/qltabs}</p><p>B</p>');

        self::assertValidParagraphs($html);
        $this->assertStringContainsString('<p>Between</p>', $html);
        $this->assertStringContainsString('qltabs-horizontal', $html);
        $this->assertStringContainsString('qltabs-accordion', $html);
    }

    public function testUsedTypes(): void
    {
        $shortcode = new Shortcode();
        $this->assertSame([], $shortcode->getUsedTypes());

        $shortcode->render(self::SIMPLE . '{qltabs type="accordion"}{qltab title="2"}y{/qltabs}' . self::SIMPLE);
        $this->assertSame(['horizontal', 'accordion'], $shortcode->getUsedTypes());
    }

    public function testBalance(): void
    {
        $this->assertSame(['<p>a</p>', false], Shortcode::balance('a</p>', true));
        $this->assertSame(['<p>a</p>', true], Shortcode::balance('</p><p>a', true));
        $this->assertSame(['a', false], Shortcode::balance('a</p>', false), 'stray </p> dropped');
        $this->assertSame(['<p>a</p><p>b</p>', true], Shortcode::balance('<p>a<p>b', false), 'nested <p> closed');
        $this->assertSame(['<pre>x</pre>', false], Shortcode::balance('<pre>x</pre>', false), '<pre> is no paragraph');
    }

    public function testStripKeepsTitlesAndContent(): void
    {
        $text = (new Shortcode())->strip('<p>{qltabs}{qltab title="One &amp; more"}Text one</p><p>{qltab title="Two"}Text two{/qltabs}</p>');

        self::assertValidParagraphs($text);
        $this->assertStringNotContainsString('{', $text);
        $this->assertStringNotContainsString('<div', $text);
        $this->assertStringContainsString('<p>One &amp; more</p>', $text);
        $this->assertStringContainsString('<p>Text one</p>', $text);
        $this->assertStringContainsString('<p>Two</p>', $text);
        $this->assertStringContainsString('<p>Text two</p>', $text);
    }

    public function testLayoutResolverIsUsed(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'qltabs') . '.php';
        file_put_contents($file, '<?php echo "custom:" . $block["type"] . ":" . count($block["tabs"]);');
        $layouts = [];
        $shortcode = new Shortcode(layoutResolver: function (string $layout) use ($file, &$layouts): string {
            $layouts[] = $layout;
            return $file;
        });

        try {
            $html = $shortcode->render(self::SIMPLE . '{qltabs type="accordion"}{qltab title="A"}a{/qltabs}');
        } finally {
            unlink($file);
        }

        $this->assertSame('custom:horizontal:2custom:accordion:1', $html);
        $this->assertSame(['tabs', 'accordion'], $layouts);
    }
}
