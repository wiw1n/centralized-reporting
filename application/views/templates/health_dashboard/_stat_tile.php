<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * One stat tile. Shared by every Health dashboard.
 *
 * Takes its whole configuration as a single $stat array, because CodeIgniter's
 * loader merges view variables into one cache that persists across nested
 * view() calls -- a key omitted by the next tile would otherwise keep the
 * previous tile's value.
 *
 * $stat keys:
 *   label     string  sentence case, no trailing colon
 *   value     mixed   the figure (formatted here)
 *   hint      string  optional one-line note under the value
 *   tone      string  critical | warning | good | neutral | brand -- colours the icon
 *                     only; the label always names the tile, so tone is never the
 *                     only cue
 *   icon      string  bootstrap-icon name without the "bi-" prefix
 *   href      string  optional: makes the whole tile a link
 *   hero      bool    the one hero figure on the page
 *   value_id  string  optional id on the value, so JS can refresh it in place
 */
$s = array_merge([
    'label' => '',
    'value' => 0,
    'hint' => '',
    'tone' => 'neutral',
    'icon' => '',
    'href' => '',
    'hero' => false,
    'value_id' => '',
], isset($stat) && is_array($stat) ? $stat : []);

$tag = $s['href'] !== '' ? 'a' : 'div';
?>
<<?= $tag ?> class="stat-tile stat-tile--<?= html_escape($s['tone']) ?><?= $s['hero'] ? ' stat-hero' : '' ?>"<?= $s['href'] !== '' ? ' href="' . html_escape($s['href']) . '"' : '' ?>>
    <span class="stat-tile__label">
        <?php if ($s['icon'] !== ''): ?><i class="bi bi-<?= html_escape($s['icon']) ?>" aria-hidden="true"></i><?php endif; ?>
        <?= html_escape($s['label']) ?>
    </span>
    <span class="stat-tile__value"<?= $s['value_id'] !== '' ? ' id="' . html_escape($s['value_id']) . '"' : '' ?>>
        <?= is_numeric($s['value']) ? number_format((float) $s['value']) : html_escape($s['value']) ?>
    </span>
    <?php if ($s['hint'] !== ''): ?>
        <span class="stat-tile__hint"<?= $s['value_id'] !== '' ? ' id="' . html_escape($s['value_id']) . '_hint"' : '' ?>><?= html_escape($s['hint']) ?></span>
    <?php endif; ?>
</<?= $tag ?>>
