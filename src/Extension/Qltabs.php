<?php

/**
 * @package        plg_content_qltabs
 * @copyright      Copyright (C) 2026 ql.de All rights reserved.
 * @author         Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Hoochicken\Plugin\Content\Qltabs\Extension;

use Hoochicken\Plugin\Content\Qltabs\Helper\Shortcode;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Content\ContentPrepareEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Content plugin "qltabs": {qltabs}{qltab title="One"}...{qltab title="Two"}...{/qltabs}
 * => Bootstrap 5 tabs (horizontal / vertical), accordion or buttons showing the text.
 */
final class Qltabs extends CMSPlugin implements SubscriberInterface
{
    public const MEDIA = 'plg_content_qltabs';

    /** Bootstrap JS plugins per type (Joomla web assets) */
    private const BOOTSTRAP_SCRIPTS = [
        Shortcode::TYPE_HORIZONTAL => 'bootstrap.tab',
        Shortcode::TYPE_VERTICAL => 'bootstrap.tab',
        Shortcode::TYPE_ACCORDION => 'bootstrap.collapse',
        Shortcode::TYPE_BUTTON => 'bootstrap.collapse',
    ];

    /** option => CSS custom properties of Bootstrap 5.3 it sets */
    private const COLOR_VARIABLES = [
        'linkColor' => [
            '.qltabs .nav' => ['--bs-nav-link-color', '--bs-nav-link-hover-color'],
            '.qltabs.accordion' => ['--bs-accordion-btn-color'],
        ],
        'activeColor' => [
            '.qltabs .nav-tabs' => ['--bs-nav-tabs-link-active-color'],
            '.qltabs .nav-pills' => ['--bs-nav-pills-link-active-color'],
            '.qltabs .nav-underline' => ['--bs-nav-underline-link-active-color'],
            '.qltabs.accordion' => ['--bs-accordion-active-color'],
        ],
        'activeBackground' => [
            '.qltabs .nav-tabs' => ['--bs-nav-tabs-link-active-bg'],
            '.qltabs .nav-pills' => ['--bs-nav-pills-link-active-bg'],
            '.qltabs.accordion' => ['--bs-accordion-active-bg'],
        ],
        'borderColor' => [
            '.qltabs .nav-tabs' => ['--bs-nav-tabs-border-color', '--bs-nav-tabs-link-active-border-color'],
            '.qltabs.accordion' => ['--bs-accordion-border-color'],
            '.qltabs-nav-tabs' => ['--qltabs-border-color'],
        ],
    ];

    private ?Shortcode $shortcode = null;
    private bool $assetsAdded = false;

    /** @var array<string, true> */
    private array $scriptsAdded = [];

    public static function getSubscribedEvents(): array
    {
        return [
            'onContentPrepare' => 'onContentPrepare',
        ];
    }

    public function onContentPrepare(ContentPrepareEvent $event): void
    {
        $item = $event->getItem();
        if (!isset($item->text) || !\is_string($item->text) || !Shortcode::hasTags($item->text)) {
            return;
        }

        // don't put the tags into the search index; the API must not get layout markup
        if ('com_finder.indexer' === $event->getContext() || $this->getApplication()->isClient('api')) {
            $item->text = $this->getShortcode()->strip($item->text);
            return;
        }

        $shortcode = $this->getShortcode();
        $item->text = $shortcode->render($item->text);
        $this->addWebAssets($shortcode->getUsedTypes());
    }

    /**
     * One instance per request: it counts the blocks, so generated ids are unique on blog pages too.
     */
    public function getShortcode(): Shortcode
    {
        return $this->shortcode ??= new Shortcode(
            (string) $this->params->get('defaultType', Shortcode::TYPE_HORIZONTAL),
            (string) $this->params->get('navStyle', 'tabs'),
            (bool) $this->params->get('fade', 1),
            (int) $this->params->get('verticalWidthbuttons', 25),
            (bool) $this->params->get('accordeonSingleton', 0),
            (bool) $this->params->get('accordionOpenFirst', 0),
            (string) $this->params->get('accordionHeading', 'h3'),
            fn(string $layout): string => $this->getLayoutPath($layout),
            (string) $this->params->get('buttonStyle', 'primary'),
        );
    }

    /**
     * Like PluginHelper::getLayoutPath(), but with the application of this plugin (testable).
     */
    public function getLayoutPath(string $layout): string
    {
        $template = (string) $this->getApplication()->getTemplate();
        if ('' !== $template && \defined('JPATH_THEMES')) {
            $override = JPATH_THEMES . '/' . $template . '/html/' . self::MEDIA . '/' . $layout . '.php';
            if (is_file($override)) {
                return $override;
            }
        }
        return \dirname(__DIR__, 2) . '/tmpl/' . $layout . '.php';
    }

    /**
     * @param list<string> $types types rendered so far
     */
    private function addWebAssets(array $types): void
    {
        $document = $this->getApplication()->getDocument();
        if (!$document instanceof HtmlDocument) {
            return;
        }
        $wa = $document->getWebAssetManager();

        if (!$this->assetsAdded) {
            $this->assetsAdded = true;
            if ($this->params->get('bootstrapCss', 0)) {
                $wa->useStyle('bootstrap.css');
            }
            $wa->registerAndUseStyle(self::MEDIA, self::MEDIA . '/qltabs.css');
            $wa->registerAndUseScript(self::MEDIA, self::MEDIA . '/qltabs.js', [], ['type' => 'module']);

            $styles = $this->getStyles();
            if ('' !== $styles) {
                $wa->addInlineStyle($styles);
            }
        }

        // the template may bring its own bootstrap.bundle.js: loading Joomla's as well would
        // register the click handlers twice (a collapse would open and close again at once)
        if (!$this->params->get('bootstrapJs', 1)) {
            return;
        }
        foreach ($types as $type) {
            $script = self::BOOTSTRAP_SCRIPTS[$type] ?? null;
            if (null !== $script && !isset($this->scriptsAdded[$script])) {
                $this->scriptsAdded[$script] = true;
                $wa->useScript($script);
            }
        }
    }

    /**
     * Inline styles from the color options; only valid hex colors end up in the CSS.
     */
    public function getStyles(): string
    {
        if (!$this->params->get('useStyles', 0)) {
            return '';
        }

        $rules = [];
        foreach (self::COLOR_VARIABLES as $option => $selectors) {
            $color = self::color((string) $this->params->get($option, ''));
            if (null === $color) {
                continue;
            }
            foreach ($selectors as $selector => $variables) {
                foreach ($variables as $variable) {
                    $rules[$selector][] = $variable . ':' . $color;
                }
            }
        }

        $css = [];
        foreach ($rules as $selector => $declarations) {
            $css[] = $selector . '{' . implode(';', $declarations) . '}';
        }
        return implode("\n", $css);
    }

    private static function color(string $value): ?string
    {
        $value = trim($value);
        return preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value) ? strtolower($value) : null;
    }
}
