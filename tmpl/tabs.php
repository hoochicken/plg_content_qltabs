<?php

/**
 * @package        plg_content_qltabs
 * @copyright      Copyright (C) 2026 ql.de All rights reserved.
 * @author         Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 *
 * Bootstrap 5 tabs, horizontal (nav-tabs / nav-pills / nav-underline) or vertical (pills on the left).
 * Override: templates/<template>/html/plg_content_qltabs/tabs.php
 *
 * @var array{id: string, type: string, class: string, style: string, nav: string, fade: bool, open: int,
 *            tabs: list<array{id: string, title: string, content: string}>} $block
 */

\defined('_JEXEC') or die;

$e = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
$vertical = 'vertical' === $block['type'];

$classes = ['qltabs', 'qltabs-' . $block['type'], 'qltabs-nav-' . $block['nav']];
if ($vertical) {
    $classes[] = 'd-md-flex align-items-start';
}
if ('' !== $block['class']) {
    $classes[] = $block['class'];
}
?>
<div id="<?= $e($block['id']) ?>" class="<?= $e(implode(' ', $classes)) ?>"<?= '' !== $block['style'] ? ' style="' . $e($block['style']) . '"' : '' ?>>
    <div class="qltabs-nav nav nav-<?= $e($block['nav']) ?><?= $vertical ? ' flex-column' : '' ?>" role="tablist"<?= $vertical ? ' aria-orientation="vertical"' : '' ?>>
<?php foreach ($block['tabs'] as $index => $tab) : ?>
<?php $active = $index === $block['open']; ?>
        <button class="nav-link<?= $active ? ' active' : '' ?>" id="<?= $e($tab['id']) ?>-tab" data-bs-toggle="tab" data-bs-target="#<?= $e($tab['id']) ?>" type="button" role="tab" aria-controls="<?= $e($tab['id']) ?>" aria-selected="<?= $active ? 'true' : 'false' ?>"<?= $active ? '' : ' tabindex="-1"' ?>><?= $e($tab['title']) ?></button>
<?php endforeach; ?>
    </div>
    <div class="tab-content">
<?php foreach ($block['tabs'] as $index => $tab) : ?>
<?php $active = $index === $block['open']; ?>
        <div class="tab-pane<?= $block['fade'] ? ' fade' : '' ?><?= $active ? ' active' . ($block['fade'] ? ' show' : '') : '' ?>" id="<?= $e($tab['id']) ?>" role="tabpanel" aria-labelledby="<?= $e($tab['id']) ?>-tab" tabindex="0">
            <?= $tab['content'] ?>

        </div>
<?php endforeach; ?>
    </div>
</div>
