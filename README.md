# plg_content_qltabs

Joomla 6 content plugin: shows parts of an article as **Bootstrap 5.3 tabs** (horizontal or vertical)
or as an **accordion**.

~~~txt
{qltabs}{qltab title="One"}Text one{qltab title="Two"}Text two{qltab title="Three"}Text three{/qltabs}
~~~

The tags may stand in their own paragraphs (as editors like TinyMCE or JCE write them) – the plugin
repairs the paragraphs around them, so the result is valid HTML.

## Varieties

~~~txt
# default type chosen in the plugin options
{qltabs}{qltab title="One"}…{qltab title="Two"}…{/qltabs}

# horizontal tabs, as pills or underlined
{qltabs type="horizontal" nav="pills"}…{/qltabs}
{qltabs nav="underline"}…{/qltabs}

# vertical tabs (navigation on the left, 30 % wide; stacked on small screens)
{qltabs type="vertical" width="30"}…{/qltabs}

# accordion, only one item open at a time, second item open on load
{qltabs type="accordion" singleton="1" open="2"}…{/qltabs}
~~~

### Attributes of `{qltabs}` (override the plugin options)

| Attribute | Values | |
|---|---|---|
| `type` | `horizontal`, `vertical`, `accordion` | old spelling `accordeon` works too |
| `nav` | `tabs`, `pills`, `underline` | vertical tabs use pills instead of tabs |
| `fade` | `0`, `1` | fade the content in when switching tabs |
| `width` | `10`–`75` | width of the vertical navigation in % |
| `open` | `1`, `2`, … | tab / item open on load; accordion: `0` = none |
| `singleton` | `0`, `1` | accordion: opening an item closes the others |
| `heading` | `h2`–`h6`, `div` | accordion: element around the buttons |
| `id`, `class`, `style` | | for the wrapping `<div>` |

`{qltab}` takes `title` and an optional `id`.

Tags of version 4 keep working: `class="vertical"`, `class="accordeon"`, `class="qlwidth33"`,
`class="fadein|slidedown|plop"`.

## Deep links

Every pane has an id: `qltabs-<n>-<m>` (block n of the page, tab m, both counted from 1) or the `id`
given in the tag (`{qltabs id="faq"}` → `faq-1`, `faq-2`, …; `{qltab title="…" id="prices"}` → `prices`).

* `https://example.com/page#faq-2` opens tab / item 2 of block "faq"
* `https://example.com/page#qltab=outer-2,inner-3` opens several, e.g. nested tabs (outer first)
* a link to an anchor inside a tab opens that tab

## Options

* **Default type**, **tab style**, **fade**, **width of the vertical navigation**
* **Accordion**: only one item open, first item open, heading element
* **Bootstrap**: load Joomla's Bootstrap JS (tab / collapse) – *switch off if the template loads its own
  `bootstrap.bundle.js`*, otherwise accordion items open and close again at once; load Joomla's
  `bootstrap.css` (only if the template has no Bootstrap 5 styles)
* **Colors**: link color, active color, active background, border color – set as Bootstrap CSS variables

## Layout overrides

Copy `tmpl/tabs.php` or `tmpl/accordion.php` to `templates/<template>/html/plg_content_qltabs/`.

## Development

~~~sh
composer install
vendor/bin/phpunit
vendor/bin/php-cs-fixer fix --dry-run --diff
~~~

## What about a coffee ..

I love coding. My extensions are for free. Wanna say thanks? You're welcome!
<https://www.buymeacoffee.com/mareikeRiegel>
