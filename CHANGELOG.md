# Changelog

All notable changes to plg_content_qltabs. Versions follow [semver](https://semver.org/).

## [5.1.0] - 2026-11-29

First release of the Joomla 6 version. The tag `v5.0.0` was set on the 4.4.5 code by mistake and
stays as it is; use 5.1.0. Contents of the Joomla 6 version:

Joomla 6 only (update server: target platform `6\..*`, PHP ≥ 8.3).

### Changed
- Rebuilt as a Joomla 6 plugin: `services/provider.php`, namespace `Hoochicken\Plugin\Content\Qltabs`,
  event subscriber for `onContentPrepare`.
- Output is Bootstrap 5.3 markup: `nav-tabs` / `nav-pills` / `nav-underline` + `tab-content` for tabs,
  vertical pills on the left (stacked on small screens), `accordion` + `collapse` for the accordion.
  Switching is done by Bootstrap's data API (Joomla's `bootstrap.tab` / `bootstrap.collapse`, or the
  template's own bundle).
- Paragraphs around the tags are repaired, so the result is valid HTML for the usual editor outputs
  (tags in their own `<p>`, at the start / end / in the middle of a paragraph).
- Ids are unique per request (`qltabs-<n>-<m>`), also on blog pages – the "unique id" option is gone.
- Deep links: `#<pane-id>`, `#qltab=<id>,<id>` (nested tabs) and anchors inside a pane open the tab.
- Language files without tag prefix (`language/<tag>/plg_content_qltabs.ini`), new German translation.
- CSS / JS moved to `media/` (installed to `media/plg_content_qltabs/`).

### Added
- New type `button`: `{qltabs type="button"}{qltab title="Some label"}Text to be shown{/qltabs}` shows a
  Bootstrap button, a click shows / hides the text below it (`open`, `singleton` work as for the accordion;
  button variant via option "Button style" or attribute `btn="outline-primary"`).
- Short form for a single button: `{qlbutton label="Some label"}Text to be shown{/qlbutton}`.
- Tag attributes `type`, `nav`, `fade`, `width`, `open`, `singleton`, `heading`; `{qltab}` takes an `id`.
- Options: tab style, fade, accordion "first item open" and heading element, load Bootstrap JS / CSS.
- Four optional colors (link, active, active background, border) set as Bootstrap CSS variables.
- Layout overrides: `templates/<template>/html/plg_content_qltabs/tabs.php` / `accordion.php` / `button.php`.
- PHPUnit tests (shortcode parsing and markup, plugin events and assets, package consistency) and
  php-cs-fixer (PER-CS).

### Removed
- jQuery option and the old jQuery-free tab script; Joomla 4 entry file `qltabs.php`.
- The 4.x per-type color / border / opacity options (replaced by the four colors above).

### Compatibility
- Tags of 4.x keep working: `class="horizontal|vertical|accordeon"`, `class="qlwidth33"`,
  `class="fadein|slidedown|plop"`.
- Stored options `defaultType` (incl. `accordeon`), `verticalWidthbuttons`, `accordeonSingleton` are still read.

## [4.4.5] and earlier

Joomla 4/5 versions, see the git history and tags `v4.4.5` and before.
