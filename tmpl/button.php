<?php

/**
 * @package        plg_content_qltabs
 * @copyright      Copyright (C) 2026 ql.de All rights reserved.
 * @author         Mareike Riegel mareike.riegel@ql.de
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 *
 * Bootstrap 5 button per {qltab}: a click shows / hides its text below (collapse).
 * "singleton": opening one text closes the others of the block (data-bs-parent).
 * Override: templates/<template>/html/plg_content_qltabs/button.php
 *
 * @var array{id: string, type: string, class: string, style: string, singleton: bool, button: string, open: int,
 *            tabs: list<array{id: string, title: string, content: string}>} $block
 */

\defined('_JEXEC') or die;

$e = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');

$classes = ['qltabs', 'qltabs-button'];
if ('' !== $block['class']) {
    $classes[] = $block['class'];
}
?>
<div id="<?= $e($block['id']) ?>" class="<?= $e(implode(' ', $classes)) ?>"<?= '' !== $block['style'] ? ' style="' . $e($block['style']) . '"' : '' ?>>
<?php foreach ($block['tabs'] as $index => $tab) : ?>
<?php $open = $index === $block['open']; ?>
    <div class="qltabs-button-item">
        <button class="btn btn-<?= $e($block['button']) ?><?= $open ? '' : ' collapsed' ?>" id="<?= $e($tab['id']) ?>-tab" type="button" data-bs-toggle="collapse" data-bs-target="#<?= $e($tab['id']) ?>" aria-expanded="<?= $open ? 'true' : 'false' ?>" aria-controls="<?= $e($tab['id']) ?>"><?= $e($tab['title']) ?></button>
        <div id="<?= $e($tab['id']) ?>" class="qltabs-collapse collapse<?= $open ? ' show' : '' ?>" aria-labelledby="<?= $e($tab['id']) ?>-tab"<?= $block['singleton'] ? ' data-bs-parent="#' . $e($block['id']) . '"' : '' ?>>
            <div class="qltabs-button-body">
                <?= $tab['content'] ?>

            </div>
        </div>
    </div>
<?php endforeach; ?>
</div>
