# plg_content_qltabs – notes for Claude

Content plugin: `{qltabs …}{qltab title="One"}…{qltab title="Two"}…{/qltabs}` in article text → Bootstrap 5.3
tabs (horizontal: nav-tabs/pills/underline, vertical: pills on the left), accordion, or `type="button"`
(a `btn` per `{qltab}`, its text opens below via collapse). Short form `{qlbutton label="…"}…{/qlbutton}`
is rewritten to `{qltabs type="button"}{qltab title="…"}…{/qltabs}` first (`Shortcode::expandButtons()`).
User documentation: `README.md`.

## Structure

- Joomla 6 plugin: `services/provider.php`, namespace `Hoochicken\Plugin\Content\Qltabs`.
- `src/Extension/Qltabs.php`: subscriber for `onContentPrepare` only. Strips the tags for
  `com_finder.indexer` and the API client. One `Shortcode` instance per request (it counts the blocks, so
  generated ids `qltabs-<n>` are unique on blog pages). Assets once per request: own css + js (module),
  Joomla's `bootstrap.tab` / `bootstrap.collapse` (accordion + button) per used type (option `bootstrapJs`), optional
  `bootstrap.css`, optional inline CSS variables from the color options (hex colors only).
  `getLayoutPath()` = template override `JPATH_THEMES/<tpl>/html/plg_content_qltabs/<layout>.php` or `tmpl/`.
- `src/Helper/Shortcode.php`: pure PHP. Tag regexes, attribute parsing (`"`, `'`, `&quot;`), legacy class
  keywords (vertical/accordeon/qlwidthNN/fadein/plop), ids, and the paragraph repair:
  `balance()` makes each pane a valid paragraph sequence given whether a `<p>` was open at its start;
  a `<p>` directly before `{qltabs` and `</p>` after `{/qltabs}` belong to the block; a paragraph open
  around the block is closed before and reopened after it. Data-provider cases for the editor variants.
- `tmpl/tabs.php`, `tmpl/accordion.php`, `tmpl/button.php`: markup, receive `$block` (see `Shortcode::parseBlock()`).
- `media/css/qltabs.css`, `media/js/qltabs.js` → `media/plg_content_qltabs/{css,js}/`. The JS only does
  deep links (`#pane-id`, `#qltab=a,b`, anchors inside panes); switching is Bootstrap's data API.
- Language files without tag prefix, en-GB and de-DE with the same keys.
- Old option names kept so stored values carry over: `defaultType` (value `accordeon` accepted),
  `verticalWidthbuttons`, `accordeonSingleton`. The many 4.x color options are ignored.

## Tests

```sh
docker.exe exec -e XDEBUG_MODE=off -w /var/www/html/plugins/content/qltabs webserver vendor/bin/phpunit
docker.exe exec -e XDEBUG_MODE=off -w /var/www/html/plugins/content/qltabs webserver vendor/bin/php-cs-fixer fix --dry-run --diff
```

- `Helper/ShortcodeTest`: markup (via DOMXPath), types, options, legacy classes, ids, escaping,
  paragraph validity for editor variants, strip, layout resolver.
- `Extension/QltabsTest`: mocked app/document; `WebAssetManager` methods are magic, the test mocks
  `__call` and records the calls. Template override in a temp `JPATH_THEMES` (tests/bootstrap.php).
- `Package/PackageTest`: manifest ↔ files ↔ media, Bootstrap assets exist in Joomla, version = `_jupdate`
  (Joomla `6\..*`), language keys, param defaults code ↔ manifest, PHP lint.

## Conventions

- PER-CS via `.php-cs-fixer.php`; PHP ≥ 8.3; Joomla 6 only.
- Browser check of the JS: headless Chrome on Windows (`chrome.exe --headless=new --dump-dom URL#hash`).
