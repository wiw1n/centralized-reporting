<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * One chart card, with its table twin. Shared by every Health dashboard.
 *
 * Every chart gets a table view, so no value is reachable only by colour or
 * only by hovering -- that is what the toggle in the header is for.
 *
 * Takes a single $chart array for the same reason as _stat_tile.php: the
 * loader's view variables persist across nested view() calls.
 *
 * $chart keys:
 *   title      string  what the chart shows (not what to conclude from it)
 *   subtitle   string  optional
 *   canvas_id  string  id of the <canvas> (or of the holder <div> when segmented)
 *   table_id   string  id of the <table> that mirrors it; '' for no table twin
 *   height     int     plot height in px, chosen to leave room for the axis band
 *   caveat     string  optional note printed on the card
 *   segmented  bool    renders a <div> holder instead of a <canvas>
 *   extra      string  optional trusted HTML placed under the chart, for a
 *                      second figure in the same card (a meter, say). Built by
 *                      the calling view, never from user input.
 */
$c = array_merge([
    'title' => '',
    'subtitle' => '',
    'canvas_id' => '',
    'table_id' => '',
    'height' => 240,
    'caveat' => '',
    'segmented' => false,
    'extra' => '',
], isset($chart) && is_array($chart) ? $chart : []);
?>
<div class="chart-card">
    <div class="chart-card__head d-flex justify-content-between align-items-start gap-2">
        <div>
            <h2 class="chart-card__title"><?= html_escape($c['title']) ?></h2>
            <?php if ($c['subtitle'] !== ''): ?>
                <p class="chart-card__subtitle"><?= html_escape($c['subtitle']) ?></p>
            <?php endif; ?>
        </div>
        <?php if ($c['table_id'] !== ''): ?>
            <button type="button" class="btn btn-outline-secondary chart-card__toggle flex-shrink-0"
                    data-chart-toggle aria-pressed="false"
                    title="Show the same figures as a table">
                <i class="bi bi-table"></i> Table
            </button>
        <?php endif; ?>
    </div>
    <div class="chart-card__body">
        <?php /* A canvas needs a fixed box to size itself against; the segmented
                 bar is plain HTML, so it grows with its content instead of
                 sitting in a part-empty box. */ ?>
        <div data-chart-pane="chart" style="position: relative; <?= $c['segmented']
            ? 'min-height: 64px;'
            : 'height: ' . (int) $c['height'] . 'px;' ?>">
            <?php if ($c['segmented']): ?>
                <div id="<?= html_escape($c['canvas_id']) ?>"></div>
            <?php else: ?>
                <canvas id="<?= html_escape($c['canvas_id']) ?>"></canvas>
            <?php endif; ?>
        </div>
        <?php if ($c['extra'] !== ''): ?>
            <?= $c['extra'] ?>
        <?php endif; ?>
        <?php if ($c['table_id'] !== ''): ?>
            <div data-chart-pane="table" hidden>
                <div class="table-responsive" style="max-height: <?= (int) $c['height'] ?>px; overflow-y: auto;">
                    <table class="table table-sm chart-table" id="<?= html_escape($c['table_id']) ?>"></table>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <?php if ($c['caveat'] !== ''): ?>
        <p class="chart-card__caveat mb-0"><i class="bi bi-info-circle"></i> <?= html_escape($c['caveat']) ?></p>
    <?php endif; ?>
</div>
