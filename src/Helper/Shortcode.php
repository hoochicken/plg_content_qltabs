<?php

/**
 * @package        plg_content_qltabs
 * @copyright      Copyright (C) 2026 ql.de All rights reserved.
 * @author         Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Hoochicken\Plugin\Content\Qltabs\Helper;

/**
 * {qltabs ...}{qltab title="One"}...{qltab title="Two"}...{/qltabs} => Bootstrap 5 tabs / accordion / buttons.
 * Short form of a single button: {qlbutton label="..."}...{/qlbutton}.
 *
 * Pure PHP (no Joomla dependency): parsing, paragraph repair and the data for the layouts.
 * The HTML itself comes from the layout files (tmpl/tabs.php, tmpl/accordion.php, tmpl/button.php),
 * resolved by the layout resolver so that templates can override them.
 */
final class Shortcode
{
    public const TYPE_HORIZONTAL = 'horizontal';
    public const TYPE_VERTICAL = 'vertical';
    public const TYPE_ACCORDION = 'accordion';
    /** a button per {qltab}, its text is shown below when clicked (Bootstrap collapse) */
    public const TYPE_BUTTON = 'button';
    public const TYPES = [self::TYPE_HORIZONTAL, self::TYPE_VERTICAL, self::TYPE_ACCORDION, self::TYPE_BUTTON];

    /** Bootstrap button variants: btn-primary, btn-outline-primary, ..., btn-link */
    private const BUTTON_STYLE = '/^(?:(?:outline-)?(?:primary|secondary|success|danger|warning|info|light|dark)|link)$/';

    public const NAV_STYLES = ['tabs', 'pills', 'underline'];
    public const HEADINGS = ['h2', 'h3', 'h4', 'h5', 'h6', 'div'];

    public const WIDTH_MIN = 10;
    public const WIDTH_MAX = 75;

    /** optional <p> before the start tag and </p> after the end tag belong to the block */
    private const BLOCK = '~(<p(?:\s[^>]*)?>\s*)?\{qltabs((?:\s[^}]*)?)\}(.*?)\{/qltabs\}(\s*</p>)?~is';

    /** short form {qlbutton label="..."}...{/qlbutton} = {qltabs type="button"}{qltab title="..."}...{/qltabs} */
    private const BUTTON = '~\{qlbutton((?:\s[^}]*)?)\}(.*?)\{/qlbutton\}~is';

    /** {qltab title="..."} – the group always captures (maybe empty), preg_split relies on that */
    private const TAB = '~\{qltab((?:\s[^}]*)?)\}~i';

    /** key="value", key='value' or key=&quot;value&quot; (editors encode the quotes sometimes) */
    private const ATTRIBUTE = '~([a-z][a-z0-9_-]*)\s*=\s*(?:"([^"]*)"|&quot;(.*?)&quot;|\'([^\']*)\')~i';

    private const PARAGRAPH = '~<p(?:\s[^>]*)?>|</p\s*>~i';

    private int $counter = 0;

    /** @var array<string, true> types rendered so far (for loading the matching assets) */
    private array $usedTypes = [];

    /** @var \Closure(string): string */
    private \Closure $layoutResolver;

    private string $defaultType;
    private string $navStyle;
    private int $width;
    private string $heading;
    private string $buttonStyle;

    /**
     * @param ?\Closure(string): string $layoutResolver layout name => file path
     */
    public function __construct(
        string $defaultType = self::TYPE_HORIZONTAL,
        string $navStyle = 'tabs',
        private readonly bool $fade = true,
        int $width = 25,
        private readonly bool $singleton = false,
        private readonly bool $openFirst = false,
        string $heading = 'h3',
        ?\Closure $layoutResolver = null,
        string $buttonStyle = 'primary',
    ) {
        $this->defaultType = self::normalizeType($defaultType) ?? self::TYPE_HORIZONTAL;
        $this->navStyle = \in_array($navStyle, self::NAV_STYLES, true) ? $navStyle : 'tabs';
        $this->width = self::clampWidth($width);
        $this->heading = \in_array($heading, self::HEADINGS, true) ? $heading : 'h3';
        $this->buttonStyle = self::isButtonStyle($buttonStyle) ? $buttonStyle : 'primary';
        $this->layoutResolver = $layoutResolver ?? static fn(string $layout): string => \dirname(__DIR__, 2) . '/tmpl/' . $layout . '.php';
    }

    public static function hasTags(string $text): bool
    {
        return (false !== stripos($text, '{qltabs') && false !== stripos($text, '{/qltabs}'))
            || (false !== stripos($text, '{qlbutton') && false !== stripos($text, '{/qlbutton}'));
    }

    /**
     * Rewrites the short form {qlbutton label="X" btn="..."}text{/qlbutton} into
     * {qltabs type="button" btn="..."}{qltab title="X"}text{/qltabs}, so it gets the same handling
     * (paragraphs, ids, attributes). Values are re-quoted escaped; parseAttributes() decodes them again.
     */
    public static function expandButtons(string $text): string
    {
        if (false === stripos($text, '{qlbutton')) {
            return $text;
        }

        $quote = static fn(string $value): string => '"' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '"';

        return (string) preg_replace_callback(self::BUTTON, static function (array $match) use ($quote): string {
            $attributes = self::parseAttributes($match[1]);
            $label = $attributes['label'] ?? $attributes['title'] ?? '';
            unset($attributes['label'], $attributes['title'], $attributes['type']);

            $block = ' type="button"';
            foreach ($attributes as $key => $value) {
                $block .= ' ' . $key . '=' . $quote($value);
            }
            return '{qltabs' . $block . '}{qltab title=' . $quote($label) . '}' . $match[2] . '{/qltabs}';
        }, $text);
    }

    /** @return list<string> */
    public function getUsedTypes(): array
    {
        return array_keys($this->usedTypes);
    }

    public function render(string $text): string
    {
        return $this->replaceBlocks($text, fn(array $block): string => $this->renderBlock($block));
    }

    /**
     * Removes the tags, keeps titles and contents (search index, API).
     */
    public function strip(string $text): string
    {
        return $this->replaceBlocks($text, static function (array $block): string {
            $html = '';
            foreach ($block['tabs'] as $tab) {
                $html .= '<p>' . htmlspecialchars($tab['title'], ENT_QUOTES, 'UTF-8') . '</p>' . "\n" . $tab['content'] . "\n";
            }
            return $html;
        });
    }

    /**
     * @param \Closure(array<string, mixed>): string $renderer
     */
    private function replaceBlocks(string $text, \Closure $renderer): string
    {
        if (!self::hasTags($text)) {
            return $text;
        }
        $text = self::expandButtons($text);

        $result = preg_replace_callback(
            self::BLOCK,
            function (array $match) use ($text, $renderer): string {
                [$full, $offset] = $match[0];
                $hasOpeningP = isset($match[1]) && '' !== $match[1][0];
                $hasClosingP = isset($match[4]) && '' !== $match[4][0];

                // paragraph state of the source at the start tag
                $open = $hasOpeningP || self::paragraphState(substr($text, 0, $offset), false);
                // a <div> must not stand in a <p>: close a paragraph that is still open
                $before = ($open && !$hasOpeningP) ? '</p>' : '';

                $block = $this->parseBlock($match[2][0], $match[3][0], $open);
                if (null === $block) {
                    return $full;
                }

                // the paragraph open at the end tag continues behind the block: reopen it
                $after = ($block['openAtEnd'] && !$hasClosingP) ? '<p>' : '';
                return $before . $renderer($block) . $after;
            },
            $text,
            -1,
            $count,
            PREG_OFFSET_CAPTURE
        );

        return $result ?? $text;
    }

    /**
     * @return ?array<string, mixed> null when there is no {qltab} inside
     */
    public function parseBlock(string $attributeString, string $inner, bool $paragraphOpen = false): ?array
    {
        $parts = preg_split(self::TAB, $inner, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (false === $parts || \count($parts) < 3) {
            return null;
        }

        $attributes = self::parseAttributes($attributeString);
        $class = trim($attributes['class'] ?? '');
        $type = $this->resolveType($attributes, $class);
        $id = self::sanitizeId($attributes['id'] ?? '') ?? 'qltabs-' . (++$this->counter);

        // text before the first {qltab} is dropped, only its paragraph state counts
        [, $open] = self::balance(array_shift($parts), $paragraphOpen);

        $tabs = [];
        $ids = [];
        foreach (array_chunk($parts, 2) as $index => [$tabAttributeString, $content]) {
            $tabAttributes = self::parseAttributes($tabAttributeString);
            [$html, $open] = self::balance($content ?? '', $open);
            $tabId = self::sanitizeId($tabAttributes['id'] ?? '') ?? $id . '-' . ($index + 1);
            if (isset($ids[$tabId])) {
                $tabId .= '-' . ($index + 1);
            }
            $ids[$tabId] = true;
            $tabs[] = [
                'id' => $tabId,
                'title' => self::title($tabAttributes['title'] ?? ''),
                'content' => $html,
            ];
        }

        $nav = $attributes['nav'] ?? $this->navStyle;
        if (!\in_array($nav, self::NAV_STYLES, true)) {
            $nav = $this->navStyle;
        }
        if (self::TYPE_VERTICAL === $type && 'tabs' === $nav) {
            // nav-tabs are made for a horizontal row, vertical navs are pills
            $nav = 'pills';
        }

        $heading = strtolower($attributes['heading'] ?? $this->heading);
        $button = strtolower($attributes['btn'] ?? $this->buttonStyle);

        $style = trim($attributes['style'] ?? '');
        if (self::TYPE_VERTICAL === $type) {
            $style = '--qltabs-nav-width:' . $this->resolveWidth($attributes, $class) . '%;' . $style;
        }

        $this->usedTypes[$type] = true;

        return [
            'id' => $id,
            'type' => $type,
            'class' => $class,
            'style' => $style,
            'nav' => $nav,
            'fade' => $this->resolveFade($attributes, $class),
            'singleton' => self::bool($attributes['singleton'] ?? null, $this->singleton),
            'heading' => \in_array($heading, self::HEADINGS, true) ? $heading : $this->heading,
            'button' => self::isButtonStyle($button) ? $button : $this->buttonStyle,
            'open' => $this->resolveOpen($attributes, $type, \count($tabs)),
            'tabs' => $tabs,
            'openAtEnd' => $open,
        ];
    }

    /**
     * @param array<string, mixed> $block
     */
    private function renderBlock(array $block): string
    {
        $layout = match ($block['type']) {
            self::TYPE_ACCORDION => 'accordion',
            self::TYPE_BUTTON => 'button',
            default => 'tabs',
        };
        $file = ($this->layoutResolver)($layout);

        $render = static function (string $file, array $block): string {
            ob_start();
            try {
                include $file;
            } finally {
                $html = (string) ob_get_clean();
            }
            return $html;
        };

        return $render($file, $block);
    }

    /** @return array<string, string> lower case keys */
    public static function parseAttributes(string $string): array
    {
        preg_match_all(self::ATTRIBUTE, $string, $matches, PREG_SET_ORDER);
        $attributes = [];
        foreach ($matches as $match) {
            // only one of the three quote variants matched, the others are '' or missing
            $value = $match[2] . ($match[3] ?? '') . ($match[4] ?? '');
            $attributes[strtolower($match[1])] = trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        return $attributes;
    }

    /**
     * Makes a piece of HTML a self-contained, valid paragraph sequence, given whether a <p> of the
     * source was open at its start. Stray </p> are dropped, a <p> inside an open one closes it first.
     *
     * @return array{string, bool} [html, paragraph open at the end in the source]
     */
    public static function balance(string $html, bool $open): array
    {
        $startedOpen = $open;
        $result = preg_replace_callback(self::PARAGRAPH, static function (array $m) use (&$open): string {
            $closing = '/' === $m[0][1];
            if ($closing) {
                if (!$open) {
                    return '';
                }
                $open = false;
                return $m[0];
            }
            $prefix = $open ? '</p>' : '';
            $open = true;
            return $prefix . $m[0];
        }, $html);

        $result = ($startedOpen ? '<p>' : '') . $result . ($open ? '</p>' : '');
        // empty paragraphs left over from the tags; "<p>&nbsp;</p>" is intended spacing and stays
        $result = (string) preg_replace('~<p(?:\s[^>]*)?>\s*</p>~i', '', $result);

        return [trim($result), $open];
    }

    /** paragraph state at the end of $html */
    private static function paragraphState(string $html, bool $open): bool
    {
        preg_match_all(self::PARAGRAPH, $html, $matches);
        foreach ($matches[0] as $tag) {
            $open = '/' !== $tag[1];
        }
        return $open;
    }

    public static function normalizeType(string $type): ?string
    {
        $type = strtolower(trim($type));
        if ('accordeon' === $type) {
            return self::TYPE_ACCORDION;
        }
        return \in_array($type, self::TYPES, true) ? $type : null;
    }

    private function resolveType(array $attributes, string $class): string
    {
        $type = self::normalizeType($attributes['type'] ?? '');
        if (null !== $type) {
            return $type;
        }
        // legacy: the type as css class
        if (preg_match('/(?:^|\s)(horizontal|vertical|accordeon|accordion)(?:\s|$)/i', $class, $m)) {
            return self::normalizeType($m[1]) ?? $this->defaultType;
        }
        return $this->defaultType;
    }

    private function resolveFade(array $attributes, string $class): bool
    {
        if (isset($attributes['fade'])) {
            return self::bool($attributes['fade'], $this->fade);
        }
        // legacy effects: fadein / slidedown animate, plop doesn't
        if (preg_match('/(?:^|\s)(fadein|slidedown|plop)(?:\s|$)/i', $class, $m)) {
            return 'plop' !== strtolower($m[1]);
        }
        return $this->fade;
    }

    private function resolveWidth(array $attributes, string $class): int
    {
        if (isset($attributes['width']) && is_numeric($attributes['width'])) {
            return self::clampWidth((int) $attributes['width']);
        }
        // legacy: class "qlwidth33" / "width33" / "qltabsWidth33"
        if (preg_match('/(?:^|\s)(?:ql|qltabs)?width(\d{1,3})(?:\s|$)/i', $class, $m)) {
            return self::clampWidth((int) $m[1]);
        }
        return $this->width;
    }

    /** index (0-based) of the tab / item open on load, -1 = none (accordion and button only) */
    private function resolveOpen(array $attributes, string $type, int $count): int
    {
        // accordion and button can be all closed, tabs always show one pane
        $accordion = \in_array($type, [self::TYPE_ACCORDION, self::TYPE_BUTTON], true);
        $open = $accordion ? ($this->openFirst ? 1 : 0) : 1;
        if (isset($attributes['open']) && is_numeric($attributes['open'])) {
            $open = (int) $attributes['open'];
        }
        if ($open < 1 || $open > $count) {
            return $accordion ? -1 : 0;
        }
        return $open - 1;
    }

    private static function isButtonStyle(string $style): bool
    {
        return 1 === preg_match(self::BUTTON_STYLE, $style);
    }

    private static function clampWidth(int $width): int
    {
        return max(self::WIDTH_MIN, min(self::WIDTH_MAX, $width));
    }

    private static function bool(?string $value, bool $default): bool
    {
        if (null === $value || '' === $value) {
            return $default;
        }
        return \in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true);
    }

    /** ids from the tag: letters, digits, "-" and "_", starting with a letter */
    public static function sanitizeId(string $id): ?string
    {
        $id = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', trim($id)), '-');
        return preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $id) ? $id : null;
    }

    /** titles are plain text (editors may have put markup / entities into the attribute) */
    private static function title(string $title): string
    {
        $title = html_entity_decode(strip_tags($title), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string) preg_replace('/\s+/u', ' ', $title));
    }
}
