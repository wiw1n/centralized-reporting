<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Health > Nutrition > Malnourished Child -- dashboard.
 *
 * The figures and the watchlist are rendered here from $dashboard, so the page
 * is readable before any script runs; the charts and the table twins are drawn
 * by assets/js/health-dashboard.js from the same payload, handed over inline
 * below, and redrawn from malnourished_child/dashboard_data on a filter change.
 */
$summary = $dashboard['summary'];
// The partials take one array each -- see the note in _stat_tile.php about the
// loader's view-variable cache.
$tile = function (array $args) {
    $this->load->view('templates/health_dashboard/_stat_tile', ['stat' => $args]);
};
$card = function (array $args) {
    $this->load->view('templates/health_dashboard/_chart_card', ['chart' => $args]);
};
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
    <h1 class="h3 mb-0"><i class="bi bi-speedometer2"></i> Malnourished Children Dashboard</h1>
    <div class="d-flex gap-2">
        <a href="<?= base_url('malnourished_child') ?>" class="btn btn-outline-secondary">
            <i class="bi bi-list-ul"></i> Records
        </a>
        <a href="<?= base_url('malnourished_child/export') ?>" id="export_malnourished_child" class="btn btn-outline-success">
            <i class="bi bi-file-earmark-excel"></i> Export to Excel
        </a>
        <a href="<?= base_url('malnourished_child/create') ?>" class="btn btn-primary">
            <i class="bi bi-plus-lg"></i> Add Child
        </a>
    </div>
</div>

<!-- One filter row above everything it scopes: every figure and chart below
     re-renders against the same slice. -->
<div class="dash-filters" id="dashboard_filters">
    <div class="row g-2 align-items-center">
        <?php if ($restricted_barangay_id !== null): ?>
            <div class="col-auto">
                <span class="badge bg-light text-dark border py-2">
                    <i class="bi bi-geo-alt-fill"></i>
                    <?= $locked_barangay ? html_escape('Barangay: ' . $locked_barangay->name) : 'No barangay assigned' ?>
                </span>
            </div>
        <?php elseif ($restricted_municipality_id !== null): ?>
            <div class="col-6 col-md-auto">
                <select id="filter_barangay_id" class="form-select" aria-label="Barangay">
                    <option value="">All Barangays</option>
                    <?php foreach ($barangays as $barangay): ?>
                        <option value="<?= $barangay->id ?>"><?= html_escape($barangay->name) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php else: ?>
            <div class="col-6 col-md-auto">
                <select id="filter_region_id" class="form-select" aria-label="Region"
                        data-cascade-target="filter_province_id" data-cascade-url="<?= base_url('provinces/by_region/') ?>">
                    <option value="">All Regions</option>
                    <?php foreach ($regions as $region): ?>
                        <option value="<?= $region->id ?>"><?= html_escape($region->name) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-auto">
                <select id="filter_province_id" class="form-select" aria-label="Province"
                        data-cascade-target="filter_municipality_id" data-cascade-url="<?= base_url('municipalities/by_province/') ?>"
                        data-placeholder="All Provinces">
                    <option value="">All Provinces</option>
                </select>
            </div>
            <div class="col-6 col-md-auto">
                <select id="filter_municipality_id" class="form-select" aria-label="Municipality"
                        data-cascade-target="filter_barangay_id" data-cascade-url="<?= base_url('barangays/by_municipality/') ?>"
                        data-placeholder="All Municipalities">
                    <option value="">All Municipalities</option>
                </select>
            </div>
            <div class="col-6 col-md-auto">
                <select id="filter_barangay_id" class="form-select" aria-label="Barangay" data-placeholder="All Barangays">
                    <option value="">All Barangays</option>
                </select>
            </div>
        <?php endif; ?>
        <div class="col-6 col-md-auto">
            <select id="filter_case_status" class="form-select" aria-label="Case status">
                <option value="">All Case Statuses</option>
                <?php foreach (Resident_malnourished_model::CASE_STATUS_OPTIONS as $opt): ?>
                    <option value="<?= html_escape($opt) ?>"><?= html_escape($opt) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-auto">
            <label class="visually-hidden" for="filter_date_from">Measured from</label>
            <input type="date" id="filter_date_from" class="form-control" placeholder="Measured from" title="Measured from">
        </div>
        <div class="col-6 col-md-auto">
            <label class="visually-hidden" for="filter_date_to">Measured to</label>
            <input type="date" id="filter_date_to" class="form-control" placeholder="Measured to" title="Measured to">
        </div>
        <div class="col-auto">
            <button type="button" id="filter_reset" class="btn btn-outline-secondary" title="Clear all filters">
                <i class="bi bi-arrow-counterclockwise"></i> Reset
            </button>
        </div>
        <div class="col-auto ms-auto">
            <span class="text-muted small" id="dashboard_scope_note">
                <?php if ($summary->last_measured): ?>
                    Latest measurement <?= html_escape(date('d M Y', strtotime($summary->last_measured))) ?>
                <?php endif; ?>
            </span>
        </div>
    </div>
</div>

<div class="dash-grid" id="dashboard_grid">

    <?php if ($summary->sam_untreated > 0): ?>
        <div class="alert alert-danger d-flex align-items-center gap-2" role="alert" id="sam_untreated_alert">
            <i class="bi bi-exclamation-octagon-fill fs-5"></i>
            <div>
                <strong><?= number_format($summary->sam_untreated) ?></strong>
                active severe acute malnutrition (SAM) case<?= $summary->sam_untreated === 1 ? ' has' : 's have' ?>
                no intervention logged yet. SAM needs referral to therapeutic care.
                <a href="#priority_cases" class="alert-link">See the list</a>.
            </div>
        </div>
    <?php endif; ?>

    <!-- Headline figures -->
    <div class="row g-3 mb-3">
        <div class="col-12 col-md-6 col-lg-3">
            <?php $tile([
                'label' => 'Malnourished children on record',
                'value' => $summary->total_cases,
                'hint' => $summary->barangays_with_cases
                    ? $summary->barangays_with_cases . ' barangay(s) with cases'
                    : 'No cases in this scope yet',
                'icon' => 'people-fill',
                'hero' => true,
                'value_id' => 'kpi_total_cases',
            ]); ?>
        </div>
        <div class="col-6 col-md-3 col-lg-3">
            <?php $tile([
                'label' => 'Active cases',
                'value' => $summary->active_cases,
                'hint' => 'Still being followed up',
                'icon' => 'activity',
                'tone' => 'brand',
                'value_id' => 'kpi_active_cases',
            ]); ?>
        </div>
        <div class="col-6 col-md-3 col-lg-3">
            <?php $tile([
                'label' => 'Severe acute malnutrition',
                'value' => $summary->sam_cases,
                'hint' => 'Severely wasted, MUAC under 11.5 cm, or edema',
                'icon' => 'exclamation-octagon-fill',
                'tone' => 'critical',
                'value_id' => 'kpi_sam_cases',
            ]); ?>
        </div>
        <div class="col-6 col-md-6 col-lg-3">
            <?php $tile([
                'label' => 'No intervention yet',
                'value' => $summary->without_intervention,
                'hint' => $dashboard['coverage_percent'] . '% of cases have at least one intervention',
                'icon' => 'clipboard2-x',
                'tone' => $summary->without_intervention > 0 ? 'warning' : 'good',
                'value_id' => 'kpi_without_intervention',
            ]); ?>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-lg-2">
            <?php $tile(['label' => 'Moderate acute malnutrition', 'value' => $summary->mam_cases,
                'icon' => 'exclamation-triangle-fill', 'tone' => 'warning', 'value_id' => 'kpi_mam_cases']); ?>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
            <?php $tile(['label' => 'Underweight (weight-for-age)', 'value' => $summary->underweight_cases,
                'icon' => 'graph-down-arrow', 'tone' => 'warning', 'value_id' => 'kpi_underweight_cases']); ?>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
            <?php $tile(['label' => 'Stunted (height-for-age)', 'value' => $summary->stunted_cases,
                'icon' => 'rulers', 'tone' => 'warning', 'value_id' => 'kpi_stunted_cases']); ?>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
            <?php $tile(['label' => 'Over-nutrition', 'value' => $summary->overnutrition_cases,
                'icon' => 'graph-up-arrow', 'tone' => 'neutral', 'value_id' => 'kpi_overnutrition_cases']); ?>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
            <?php $tile(['label' => 'Edema reported', 'value' => $summary->edema_cases,
                'icon' => 'droplet-fill', 'tone' => 'critical', 'value_id' => 'kpi_edema_cases']); ?>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
            <?php $tile(['label' => 'Recovered', 'value' => $summary->recovered_cases,
                'icon' => 'check-circle-fill', 'tone' => 'good', 'value_id' => 'kpi_recovered_cases']); ?>
        </div>
    </div>

    <!-- Charts -->
    <div class="row g-3 mb-3">
        <div class="col-12 col-xl-8">
            <?php $card([
                'title' => 'Children measured per month',
                'subtitle' => 'Counted by date measured, last ' . (int) $dashboard['trend_months'] . ' months',
                'canvas_id' => 'chart_trend',
                'table_id' => 'table_trend',
                'height' => 260,
            ]); ?>
        </div>
        <div class="col-12 col-xl-4">
            <?php
            // A second figure shares this card, so the space beside the trend
            // chart carries something rather than sitting empty.
            $coverage = (int) $dashboard['coverage_percent'];
            $meter = '<div class="mt-4 pt-3 border-top">'
                . '<div class="d-flex justify-content-between align-items-baseline">'
                . '<span class="chart-card__subtitle">Intervention coverage</span>'
                . '<strong id="coverage_value">' . $coverage . '%</strong></div>'
                . '<div class="meter" role="img" aria-label="Intervention coverage ' . $coverage . ' percent">'
                . '<div class="meter__fill" id="coverage_fill" style="width: ' . $coverage . '%;"></div></div>'
                . '<p class="chart-card__subtitle mt-1 mb-0" id="coverage_note">'
                . number_format($summary->with_intervention) . ' of ' . number_format($summary->total_cases)
                . ' case(s) have at least one intervention logged</p></div>';

            $card([
                'title' => 'Case status',
                'subtitle' => 'Share of all cases in view',
                'canvas_id' => 'chart_case_status',
                'table_id' => 'table_case_status',
                'height' => 260,
                'segmented' => true,
                'extra' => $meter,
            ]); ?>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-4">
            <?php $card([
                'title' => 'Weight-for-age',
                'subtitle' => 'Underweight on the left, over-nutrition on the right',
                'canvas_id' => 'chart_weight_age',
                'table_id' => 'table_weight_age',
                'height' => 230,
            ]); ?>
        </div>
        <div class="col-12 col-lg-4">
            <?php $card([
                'title' => 'Height-for-age',
                'subtitle' => 'Stunting on the left',
                'canvas_id' => 'chart_height_age',
                'table_id' => 'table_height_age',
                'height' => 230,
            ]); ?>
        </div>
        <div class="col-12 col-lg-4">
            <?php $card([
                'title' => 'Weight-for-height',
                'subtitle' => 'Wasting on the left, over-nutrition on the right',
                'canvas_id' => 'chart_weight_height',
                'table_id' => 'table_weight_height',
                'height' => 230,
                'caveat' => 'A child can be counted in more than one of these three charts.',
            ]); ?>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-6">
            <?php $card([
                'title' => 'Cases by barangay',
                'subtitle' => 'Ten barangays with the most cases',
                'canvas_id' => 'chart_barangays',
                'table_id' => 'table_barangays',
                'height' => 300,
                'caveat' => 'Counts, not rates -- a bigger barangay will usually have more cases.',
            ]); ?>
        </div>
        <div class="col-12 col-lg-6">
            <?php $card([
                'title' => 'Cases by age',
                'subtitle' => 'Age in months at the time of measurement',
                'canvas_id' => 'chart_age_bands',
                'table_id' => 'table_age_bands',
                'height' => 300,
            ]); ?>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-12">
            <?php $card([
                'title' => 'Interventions given',
                'subtitle' => 'Children who have received each intervention at least once',
                'canvas_id' => 'chart_interventions',
                'table_id' => 'table_interventions',
                'height' => 320,
                'caveat' => 'Counted once per child, however many times the intervention was repeated.',
            ]); ?>
        </div>
    </div>

    <!-- Watchlist: the actionable end of the dashboard -->
    <div class="card shadow-sm" id="priority_cases">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h2 class="chart-card__title mb-0"><i class="bi bi-list-check"></i> Needs attention first</h2>
                <p class="chart-card__subtitle mb-0">Active cases, most severe first, then those longest without an intervention</p>
            </div>
            <a href="<?= base_url('malnourished_child?case_status=Active') ?>" class="btn btn-outline-secondary btn-sm">
                All active cases
            </a>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 watchlist-table">
                <thead>
                    <tr>
                        <th scope="col">Child</th>
                        <th scope="col">Barangay</th>
                        <th scope="col">Age</th>
                        <th scope="col">Findings</th>
                        <th scope="col">Measured</th>
                        <th scope="col" class="text-center">Interventions</th>
                        <th scope="col" class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody id="priority_cases_body">
                    <?php if (empty($dashboard['priority'])): ?>
                        <tr>
                            <td colspan="7" class="text-muted py-4 text-center">
                                <i class="bi bi-check2-circle"></i> No active cases for the selected filters.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($dashboard['priority'] as $row): ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold"><?= html_escape($row['full_name']) ?></div>
                                    <div class="small text-muted"><?= html_escape($row['resident_no']) ?></div>
                                </td>
                                <td><?= html_escape($row['barangay_name']) ?></td>
                                <td class="text-nowrap"><?= $row['age_in_months'] !== null ? (int) $row['age_in_months'] . ' mos.' : '&mdash;' ?></td>
                                <td>
                                    <?php if ($row['acute_class'] === 'SAM'): ?>
                                        <span class="badge bg-danger"><i class="bi bi-exclamation-octagon-fill"></i> SAM</span>
                                    <?php elseif ($row['acute_class'] === 'MAM'): ?>
                                        <span class="badge bg-warning text-dark"><i class="bi bi-exclamation-triangle-fill"></i> MAM</span>
                                    <?php endif; ?>
                                    <?php foreach ($row['findings'] as $finding): ?>
                                        <span class="finding-chip"><?= html_escape($finding) ?></span>
                                    <?php endforeach; ?>
                                </td>
                                <td class="text-nowrap">
                                    <?= html_escape($row['date_measured']) ?>
                                    <?php if ($row['days_since_measured'] !== null): ?>
                                        <div class="small text-muted"><?= (int) $row['days_since_measured'] ?> day(s) ago</div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-<?= $row['intervention_count'] ? 'success' : 'secondary' ?>">
                                        <?= (int) $row['intervention_count'] ?>
                                    </span>
                                </td>
                                <td class="text-end text-nowrap">
                                    <a href="<?= $row['url'] ?>" class="btn btn-sm btn-outline-success">
                                        <i class="bi bi-clipboard2-heart"></i> Intervention
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script id="dashboard_payload" type="application/json"><?= json_encode($dashboard, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
