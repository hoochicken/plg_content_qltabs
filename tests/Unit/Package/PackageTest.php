<?php

/**
 * @package        plg_content_qltabs
 * @copyright      Copyright (C) 2026 ql.de All rights reserved.
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 *
 * Consistency checks between manifest, code, language files and media,
 * i.e. the things that break silently on install or update.
 */

namespace Hoochicken\Plugin\Content\Qltabs\Tests\Unit\Package;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class PackageTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';
    private const LANGUAGES = ['en-GB', 'de-DE'];
    private const EXTENSION = self::ROOT . '/src/Extension/Qltabs.php';

    private static function manifest(): \SimpleXMLElement
    {
        $xml = simplexml_load_file(self::ROOT . '/qltabs.xml');
        self::assertInstanceOf(\SimpleXMLElement::class, $xml, 'qltabs.xml is not valid XML');

        return $xml;
    }

    /** @return array<string, string> */
    private static function ini(string $tag, string $file): array
    {
        $strings = parse_ini_file(self::ROOT . "/language/$tag/$file", false, INI_SCANNER_RAW);
        self::assertIsArray($strings, "$tag/$file is not a valid ini file");

        return $strings;
    }

    public function testManifestIsAJoomla6ContentPlugin(): void
    {
        $xml = self::manifest();

        $this->assertSame('plugin', (string) $xml['type']);
        $this->assertSame('content', (string) $xml['group']);
        $this->assertSame('upgrade', (string) $xml['method']);
        $this->assertSame('Hoochicken\Plugin\Content\Qltabs', (string) $xml->namespace);
        $this->assertSame('src', (string) $xml->namespace['path']);
        $this->assertSame('services', (string) $xml->xpath('//files/folder[@plugin="qltabs"]')[0]);
        $this->assertFileExists(self::ROOT . '/services/provider.php');
        $this->assertFileExists(self::EXTENSION);

        foreach (['qltabs.php', 'php', 'css', 'js', 'tmpl/default.php', 'tmpl/accordeon.php'] as $legacy) {
            $this->assertFileDoesNotExist(self::ROOT . '/' . $legacy, "legacy J4 file $legacy must be gone");
        }
    }

    public function testFilesListedInManifestExist(): void
    {
        $xml = self::manifest();
        foreach ($xml->files->children() as $node) {
            $this->assertFileExists(self::ROOT . '/' . $node);
        }
        foreach ($xml->languages->language as $language) {
            $this->assertFileExists(self::ROOT . '/' . $language);
        }
        $this->assertFileExists(self::ROOT . '/tmpl/tabs.php');
        $this->assertFileExists(self::ROOT . '/tmpl/accordion.php');
        $this->assertFileExists(self::ROOT . '/tmpl/button.php');
    }

    public function testMediaIsInstalledWhereThePluginLoadsIt(): void
    {
        $media = self::manifest()->media;
        $this->assertSame('plg_content_qltabs', (string) $media['destination']);
        foreach ($media->folder as $folder) {
            $this->assertDirectoryExists(self::ROOT . '/' . $media['folder'] . '/' . $folder);
        }

        // 'plg_content_qltabs/qltabs.css' resolves to media/plg_content_qltabs/css/qltabs.css (js likewise)
        $code = file_get_contents(self::EXTENSION);
        $this->assertStringContainsString("self::MEDIA . '/qltabs.css'", $code);
        $this->assertStringContainsString("self::MEDIA . '/qltabs.js'", $code);
        $this->assertStringContainsString("MEDIA = 'plg_content_qltabs'", $code);
        $this->assertFileExists(self::ROOT . '/media/css/qltabs.css');
        $this->assertFileExists(self::ROOT . '/media/js/qltabs.js');
    }

    public function testBootstrapAssetsExistInJoomla(): void
    {
        $registry = json_decode(file_get_contents(JPATH_ROOT . '/media/vendor/joomla.asset.json'), true, 512, JSON_THROW_ON_ERROR);
        $assets = [];
        foreach ($registry['assets'] as $asset) {
            $assets[$asset['type'] . ':' . $asset['name']] = $asset['version'] ?? '';
        }

        $this->assertArrayHasKey('style:bootstrap.css', $assets);
        $this->assertArrayHasKey('script:bootstrap.tab', $assets);
        $this->assertArrayHasKey('script:bootstrap.collapse', $assets);
        $this->assertStringStartsWith('5.3', $assets['script:bootstrap.tab'], 'nav-underline needs Bootstrap 5.3');
    }

    public function testVersionsMatchUpdateServer(): void
    {
        $update = simplexml_load_file(self::ROOT . '/_jupdate/plg_content_qltabs.xml');
        $this->assertInstanceOf(\SimpleXMLElement::class, $update);
        $version = (string) self::manifest()->version;

        $this->assertSame($version, (string) $update->update->version);
        $this->assertStringContainsString("v$version.zip", (string) $update->update->downloads->downloadurl);
        $this->assertSame('qltabs', (string) $update->update->element);
        $this->assertSame('content', (string) $update->update->folder);
        $this->assertMatchesRegularExpression('/^' . $update->update->targetplatform['version'] . '$/', '6.2.0');
        $this->assertDoesNotMatchRegularExpression('/^' . $update->update->targetplatform['version'] . '$/', '5.4.0');
    }

    /** @return iterable<string, array{string}> */
    public static function languages(): iterable
    {
        foreach (self::LANGUAGES as $tag) {
            yield $tag => [$tag];
        }
    }

    #[DataProvider('languages')]
    public function testAllManifestLanguageKeysAreTranslated(string $tag): void
    {
        $xml = file_get_contents(self::ROOT . '/qltabs.xml');
        preg_match_all('/\bPLG_CONTENT_QLTABS[A-Z0-9_]*/', $xml, $matches);
        $strings = self::ini($tag, 'plg_content_qltabs.ini') + self::ini($tag, 'plg_content_qltabs.sys.ini');

        $missing = array_diff(array_unique($matches[0]), array_keys($strings));
        $this->assertSame([], array_values($missing), "keys used in the manifest but not translated in $tag");
    }

    #[DataProvider('languages')]
    public function testSysIniHasNameAndDescription(string $tag): void
    {
        $sys = self::ini($tag, 'plg_content_qltabs.sys.ini');

        $this->assertArrayHasKey('PLG_CONTENT_QLTABS', $sys);
        $this->assertArrayHasKey('PLG_CONTENT_QLTABS_DESCRIPTION', $sys);
    }

    #[DataProvider('languages')]
    public function testLanguageFilesHaveSameKeys(string $tag): void
    {
        $this->assertSame(array_keys(self::ini('en-GB', 'plg_content_qltabs.ini')), array_keys(self::ini($tag, 'plg_content_qltabs.ini')));
        $this->assertSame(array_keys(self::ini('en-GB', 'plg_content_qltabs.sys.ini')), array_keys(self::ini($tag, 'plg_content_qltabs.sys.ini')));
    }

    #[DataProvider('languages')]
    public function testEscapedQuotesSurviveParsing(string $tag): void
    {
        // Joomla parses with INI_SCANNER_RAW too: an unescaped quote would cut the string
        $usage = self::ini($tag, 'plg_content_qltabs.ini')['PLG_CONTENT_QLTABS_USAGE_DESC'];

        $this->assertStringContainsString('{/qltabs}', $usage);
        $this->assertStringContainsString('{/qlbutton}', $usage);
        $this->assertStringEndsWith('</code>).', $usage);
    }

    public function testParamDefaultsInCodeMatchManifest(): void
    {
        $code = file_get_contents(self::EXTENSION);
        foreach (self::manifest()->xpath('//config//field[@default]') as $field) {
            $name = (string) $field['name'];
            if (!preg_match("/params->get\\('" . preg_quote($name, '/') . "', ([^)]+)\\)/", $code, $match)) {
                continue;
            }
            $default = trim(str_replace(['Shortcode::TYPE_HORIZONTAL', "'"], ['horizontal', ''], $match[1]));
            $this->assertSame((string) $field['default'], $default, "default of $name");
        }
    }

    /** @return iterable<string, array{string}> */
    public static function phpFiles(): iterable
    {
        $root = realpath(self::ROOT);
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $relative = substr(str_replace('\\', '/', $file->getPathname()), \strlen($root) + 1);
            if ('php' !== $file->getExtension() || preg_match('#^(vendor|\.git|tests)/#', $relative)) {
                continue;
            }
            yield $relative => [$file->getPathname()];
        }
    }

    #[DataProvider('phpFiles')]
    public function testPhpFileLints(string $path): void
    {
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($path) . ' 2>&1', $output, $code);
        $this->assertSame(0, $code, implode("\n", $output));
    }
}
