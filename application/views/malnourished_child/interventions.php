<?php
$c = $case;
$type_options = Resident_malnourished_model::INTERVENTION_TYPE_OPTIONS;
$case_status_options = Resident_malnourished_model::CASE_STATUS_OPTIONS;
$given_types = array_map(fn ($i) => $i->intervention_type, $interventions);
?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <h3 class="mb-0"><i class="bi bi-clipboard2-heart"></i> Interventions</h3>
    <div class="d-flex gap-2">
        <a href="<?= base_url('malnourished_child/edit/' . $c->id) ?>" class="btn btn-outline-primary"><i class="bi bi-pencil-square"></i> Edit Assessment</a>
        <a href="<?= base_url('malnourished_child') ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Back</a>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <div class="small text-muted">Child</div>
                <div class="fw-semibold"><?= html_escape(trim($c->last_name . ', ' . $c->first_name . ' ' . ($c->middle_name ?? '') . ' ' . ($c->suffix ?? ''))) ?></div>
                <div class="small text-muted"><?= html_escape($c->resident_no) ?> &middot; <?= html_escape($c->sex) ?> &middot; <?= html_escape($c->barangay_name) ?></div>
            </div>
            <div class="col-md-2">
                <div class="small text-muted">Age (on <?= html_escape($c->date_measured) ?>)</div>
                <div class="fw-semibold"><?= $c->age_in_months !== null ? (int) $c->age_in_months . ' months' : '-' ?></div>
            </div>
            <div class="col-md-3">
                <div class="small text-muted">Measurements</div>
                <div class="fw-semibold">
                    <?= $c->weight_kg !== null ? html_escape($c->weight_kg) . ' kg' : '-' ?> /
                    <?= $c->height_cm !== null ? html_escape($c->height_cm) . ' cm' : '-' ?>
                    <?= $c->muac_cm !== null ? ' / MUAC ' . html_escape($c->muac_cm) . ' cm' : '' ?>
                    <?= $c->has_edema ? ' / <span class="text-danger">Edema</span>' : '' ?>
                </div>
            </div>
            <div class="col-md-3">
                <div class="small text-muted">Case Status</div>
                <div class="fw-semibold"><?= html_escape($c->case_status) ?></div>
            </div>
            <div class="col-12">
                <span class="small text-muted me-1">Nutritional Status:</span>
                <?php foreach (['nutritional_status_weight_age' => 'WFA', 'nutritional_status_height_age' => 'HFA', 'nutritional_status_weight_height' => 'WFH'] as $col => $short): ?>
                    <?php if ($c->{$col}): ?>
                        <span class="badge <?= in_array($c->{$col}, Resident_household_model::NORMAL_NUTRITIONAL_STATUSES, true) ? 'bg-light text-dark border' : ((strpos($c->{$col}, 'Severely') === 0 || $c->{$col} === 'Obese') ? 'bg-danger' : 'bg-warning text-dark') ?>"><?= $short ?>: <?= html_escape($c->{$col}) ?></span>
                    <?php endif; ?>
                <?php endforeach; ?>
                <?php if ($c->mother_caregiver): ?>
                    <span class="small text-muted ms-3">Mother/Caregiver: <?= html_escape($c->mother_caregiver) ?></span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-lg-5 mb-4">
        <div class="card shadow-sm mb-4">
            <div class="card-header"><h5 class="mb-0"><i class="bi bi-lightbulb-fill"></i> Recommended Interventions</h5></div>
            <div class="card-body">
                <?php if (!$recommended): ?>
                    <p class="text-muted mb-0">No recommendation from the current assessment.</p>
                <?php else: ?>
                    <p class="small text-muted">Based on the child's assessment. Click one to fill in the form.</p>
                    <div class="list-group">
                        <?php foreach ($recommended as $rec): ?>
                            <?php $done = in_array($rec['type'], $given_types, true); ?>
                            <button type="button" class="list-group-item list-group-item-action use-recommendation d-flex justify-content-between align-items-start" data-type="<?= html_escape($rec['type']) ?>">
                                <div>
                                    <div class="fw-semibold"><?= html_escape($rec['type']) ?></div>
                                    <div class="small text-muted"><?= html_escape($rec['reason']) ?></div>
                                </div>
                                <?php if ($done): ?>
                                    <span class="badge bg-success"><i class="bi bi-check-lg"></i> Given</span>
                                <?php endif; ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header"><h5 class="mb-0"><i class="bi bi-plus-circle-fill"></i> Record Intervention</h5></div>
            <div class="card-body">
                <?= validation_errors('<div class="alert alert-danger">', '</div>') ?>
                <?= form_open(current_url(), ['id' => 'intervention_form']) ?>
                    <div class="mb-3">
                        <label class="form-label">Intervention</label>
                        <select name="intervention_type" id="intervention_type" class="form-select" required>
                            <option value="">-- Select --</option>
                            <?php foreach ($type_options as $opt): ?>
                                <option value="<?= html_escape($opt) ?>" <?= set_value('intervention_type') === $opt ? 'selected' : '' ?>><?= html_escape($opt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3" id="intervention_other_row">
                        <label class="form-label">Specify Other Intervention</label>
                        <input type="text" name="intervention_other" class="form-control" maxlength="100" value="<?= set_value('intervention_other') ?>">
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Date Given</label>
                            <input type="date" name="intervention_date" class="form-control" value="<?= set_value('intervention_date', date('Y-m-d')) ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Follow-up Date</label>
                            <input type="date" name="follow_up_date" class="form-control" value="<?= set_value('follow_up_date') ?>">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Provided By <span class="text-muted small">(health worker / facility)</span></label>
                        <input type="text" name="provided_by" class="form-control" maxlength="150" value="<?= set_value('provided_by') ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control" rows="3" maxlength="2000"><?= set_value('notes') ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Update Case Status</label>
                        <select name="case_status" class="form-select">
                            <?php foreach ($case_status_options as $opt): ?>
                                <option value="<?= html_escape($opt) ?>" <?= set_value('case_status', $c->case_status) === $opt ? 'selected' : '' ?>><?= html_escape($opt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-success w-100"><i class="bi bi-save"></i> Save Intervention</button>
                <?= form_close() ?>
            </div>
        </div>
    </div>

    <div class="col-lg-7 mb-4">
        <div class="card shadow-sm">
            <div class="card-header"><h5 class="mb-0"><i class="bi bi-clock-history"></i> Interventions Given</h5></div>
            <div class="card-body">
                <?php if (!$interventions): ?>
                    <p class="text-muted mb-0">No interventions recorded yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Intervention</th>
                                    <th>Provided By</th>
                                    <th>Follow-up</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($interventions as $i): ?>
                                    <tr>
                                        <td class="text-nowrap"><?= html_escape($i->intervention_date) ?></td>
                                        <td>
                                            <?= html_escape($i->intervention_type) ?>
                                            <?php if ($i->notes): ?><div class="small text-muted"><?= nl2br(html_escape($i->notes)) ?></div><?php endif; ?>
                                            <?php if ($i->encoded_by): ?><div class="small text-muted fst-italic">Encoded by <?= html_escape($i->encoded_by) ?></div><?php endif; ?>
                                        </td>
                                        <td><?= html_escape($i->provided_by ?? '') ?></td>
                                        <td class="text-nowrap"><?= html_escape($i->follow_up_date ?? '') ?></td>
                                        <td class="text-end">
                                            <a href="<?= base_url('malnourished_child/delete_intervention/' . $i->id) ?>" class="btn btn-sm btn-outline-danger" title="Remove" onclick="return confirm('Remove this intervention?');"><i class="bi bi-trash"></i></a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
