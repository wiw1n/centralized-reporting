<?php
$c = $case;
$linked = $linked_resident ?? null;
$is_edit = (bool) $c;
$weight_age_options = Resident_malnourished_model::WEIGHT_AGE_OPTIONS;
$height_age_options = Resident_malnourished_model::HEIGHT_AGE_OPTIONS;
$weight_height_options = Resident_malnourished_model::WEIGHT_HEIGHT_OPTIONS;
$case_status_options = Resident_malnourished_model::CASE_STATUS_OPTIONS;

// Household Information comes from the child's resident record (the case's child, or the linked resident).
$hh = $resident_household ?? ($linked->household ?? null);
$ct = $resident_contact ?? ($linked->contact ?? null);
?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <h3 class="mb-0"><i class="bi bi-person-exclamation"></i> <?= html_escape($page_title) ?></h3>
    <a href="<?= base_url('malnourished_child') ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Back</a>
</div>

<div class="row">
    <div class="col-lg-3 mb-4">
        <div class="card shadow-sm form-section-nav-card" id="form_section_nav">
            <div class="card-body p-2">
                <div class="small text-uppercase text-muted fw-semibold px-2 pt-1 pb-2">Sections</div>
                <div class="list-group list-group-flush">
                    <a class="list-group-item list-group-item-action" href="#section-child"><i class="bi bi-person-badge-fill"></i> Child Information</a>
                    <?php if (!$is_edit): ?>
                    <a class="list-group-item list-group-item-action" href="#section-location"><i class="bi bi-geo-alt-fill"></i> Location</a>
                    <?php endif; ?>
                    <a class="list-group-item list-group-item-action" href="#section-household"><i class="bi bi-house-heart-fill"></i> Household Information</a>
                    <a class="list-group-item list-group-item-action" href="#section-assessment"><i class="bi bi-rulers"></i> Nutrition Assessment</a>
                    <a class="list-group-item list-group-item-action" href="#section-status"><i class="bi bi-flag-fill"></i> Case Status &amp; Remarks</a>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-9">
        <?= validation_errors('<div class="alert alert-danger">', '</div>') ?>
        <?= form_open(current_url(), ['id' => 'malnourished_child_form']) ?>

            <div id="section-child" class="card shadow-sm form-section mb-4">
                <div class="card-header"><h5 class="mb-0"><i class="bi bi-person-badge-fill"></i> Child Information</h5></div>
                <div class="card-body">
                    <?php if ($is_edit): ?>
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Resident ID Number</label>
                                <input type="text" class="form-control" value="<?= html_escape($c->resident_no) ?>" disabled>
                            </div>
                            <div class="col-md-8 mb-3">
                                <label class="form-label">Name</label>
                                <input type="text" class="form-control" value="<?= html_escape(trim($c->last_name . ', ' . $c->first_name . ' ' . ($c->middle_name ?? '') . ' ' . ($c->suffix ?? ''))) ?>" disabled>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Sex</label>
                                <input type="text" class="form-control" value="<?= html_escape($c->sex) ?>" disabled>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Birthdate</label>
                                <input type="date" id="child_birthdate" class="form-control" value="<?= html_escape($c->birthdate) ?>" disabled>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Barangay</label>
                                <input type="text" class="form-control" value="<?= html_escape($c->barangay_name) ?>" disabled>
                            </div>
                        </div>
                        <p class="text-muted small mb-0">To correct the child's name, sex or birthdate, edit the resident record on <a href="<?= base_url('residents/edit/' . $c->resident_id) ?>">Residents</a>.</p>
                    <?php else: ?>
                        <div class="mb-3 position-relative">
                            <label class="form-label">Search Existing Resident <span class="text-muted small">(optional -- link a child already on Residents)</span></label>
                            <input type="text" id="resident_search" class="form-control" autocomplete="off" placeholder="Type at least 2 letters of the child's name...">
                            <div id="resident_search_results" class="list-group position-absolute w-100 shadow-sm" style="z-index: 1050;"></div>
                            <input type="hidden" name="resident_id" id="resident_id" value="<?= $linked ? (int) $linked->id : '' ?>">
                        </div>

                        <div id="linked_resident_panel" class="alert alert-info d-flex justify-content-between align-items-center <?= $linked ? '' : 'd-none' ?>">
                            <div>
                                <i class="bi bi-link-45deg"></i> Linked to resident
                                <strong id="linked_resident_label"><?= $linked ? html_escape(trim($linked->last_name . ', ' . $linked->first_name . ' ' . ($linked->middle_name ?? '')) . ' (' . $linked->resident_no . ') - ' . $linked->barangay_name) : '' ?></strong>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="unlink_resident"><i class="bi bi-x-lg"></i> Enter a new child instead</button>
                        </div>
                        <input type="hidden" id="child_birthdate_linked" value="<?= $linked ? html_escape($linked->birthdate) : '' ?>">

                        <div id="new_child_fields" class="<?= $linked ? 'd-none' : '' ?>">
                            <div class="row">
                                <div class="col-md-3 mb-3">
                                    <label class="form-label">Last Name</label>
                                    <input type="text" name="last_name" class="form-control" maxlength="100" value="<?= set_value('last_name') ?>" required>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label class="form-label">First Name</label>
                                    <input type="text" name="first_name" class="form-control" maxlength="100" value="<?= set_value('first_name') ?>" required>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label class="form-label">Middle Name</label>
                                    <input type="text" name="middle_name" class="form-control" maxlength="100" value="<?= set_value('middle_name') ?>">
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label class="form-label">Suffix</label>
                                    <input type="text" name="suffix" class="form-control" maxlength="20" value="<?= set_value('suffix') ?>">
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-3 mb-3">
                                    <label class="form-label">Sex</label>
                                    <select name="sex" class="form-select" required>
                                        <option value="">-- Select --</option>
                                        <option value="Male" <?= set_value('sex') === 'Male' ? 'selected' : '' ?>>Male</option>
                                        <option value="Female" <?= set_value('sex') === 'Female' ? 'selected' : '' ?>>Female</option>
                                    </select>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label class="form-label">Birthdate</label>
                                    <input type="date" name="birthdate" id="child_birthdate" class="form-control" max="<?= date('Y-m-d') ?>" value="<?= set_value('birthdate') ?>" required>
                                </div>
                            </div>
                            <p class="text-muted small mb-0">The child is also added to Residents.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!$is_edit): ?>
            <div id="section-location" class="card shadow-sm form-section mb-4 <?= $linked ? 'd-none' : '' ?>">
                <div class="card-header"><h5 class="mb-0"><i class="bi bi-geo-alt-fill"></i> Location</h5></div>
                <div class="card-body">
                    <?php if ($locked_barangay): ?>
                        <label class="form-label">Barangay</label>
                        <input type="text" class="form-control" value="<?= html_escape($locked_barangay->name) ?>" disabled>
                        <input type="hidden" id="locked_barangay_lat" value="<?= html_escape($locked_barangay->latitude ?? '') ?>">
                        <input type="hidden" id="locked_barangay_lon" value="<?= html_escape($locked_barangay->longitude ?? '') ?>">
                    <?php elseif ($locked_municipality): ?>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Municipality / City</label>
                                <input type="text" class="form-control" value="<?= html_escape($locked_municipality->name) ?>" disabled>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Barangay</label>
                                <select name="barangay_id" id="barangay_id" class="form-select" required>
                                    <option value="">-- Select Barangay --</option>
                                    <?php foreach ($barangays as $barangay): ?>
                                        <option value="<?= $barangay->id ?>" data-lat="<?= html_escape($barangay->latitude ?? '') ?>" data-lon="<?= html_escape($barangay->longitude ?? '') ?>" <?= set_value('barangay_id') == $barangay->id ? 'selected' : '' ?>><?= html_escape($barangay->name) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="row">
                            <div class="col-md-3 mb-3">
                                <label class="form-label">Region</label>
                                <select name="region_id" id="form_region_id" class="form-select" data-cascade-target="form_province_id" data-cascade-url="<?= base_url('provinces/by_region/') ?>" required>
                                    <option value="">-- Select Region --</option>
                                    <?php foreach ($regions as $region): ?>
                                        <option value="<?= $region->id ?>" <?= set_value('region_id') == $region->id ? 'selected' : '' ?>><?= html_escape($region->name) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label">Province</label>
                                <select name="province_id" id="form_province_id" class="form-select" data-cascade-target="municipality_id" data-cascade-url="<?= base_url('municipalities/by_province/') ?>" data-placeholder="-- Select Province --" required>
                                    <option value="">-- Select Province --</option>
                                    <?php foreach ($provinces as $province): ?>
                                        <option value="<?= $province->id ?>" <?= set_value('province_id') == $province->id ? 'selected' : '' ?>><?= html_escape($province->name) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label">Municipality / City</label>
                                <select name="municipality_id" id="municipality_id" class="form-select" data-cascade-target="barangay_id" data-cascade-url="<?= base_url('barangays/by_municipality/') ?>" data-placeholder="-- Select Municipality --" required>
                                    <option value="">-- Select Municipality --</option>
                                    <?php foreach ($municipalities as $municipality): ?>
                                        <option value="<?= $municipality->id ?>" <?= set_value('municipality_id') == $municipality->id ? 'selected' : '' ?>><?= html_escape($municipality->name) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label">Barangay</label>
                                <select name="barangay_id" id="barangay_id" class="form-select" data-placeholder="-- Select Barangay --" required>
                                    <option value="">-- Select Barangay --</option>
                                    <?php foreach ($barangays as $barangay): ?>
                                        <option value="<?= $barangay->id ?>" data-lat="<?= html_escape($barangay->latitude ?? '') ?>" data-lon="<?= html_escape($barangay->longitude ?? '') ?>" <?= set_value('barangay_id') == $barangay->id ? 'selected' : '' ?>><?= html_escape($barangay->name) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php $this->load->view('malnourished_child/_household', ['hh' => $hh, 'ct' => $ct, 'c' => $c]); ?>

            <div id="section-assessment" class="card shadow-sm form-section mb-4">
                <div class="card-header"><h5 class="mb-0"><i class="bi bi-rulers"></i> Nutrition Assessment</h5></div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Date Measured</label>
                            <input type="date" name="date_measured" id="date_measured" class="form-control" max="<?= date('Y-m-d') ?>" value="<?= set_value('date_measured', $c->date_measured ?? date('Y-m-d')) ?>" required>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Age on Date Measured</label>
                            <input type="text" id="age_in_months_display" class="form-control" value="<?= ($c && $c->age_in_months !== null) ? (int) $c->age_in_months . ' months' : '' ?>" disabled>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Weight (kg)</label>
                            <input type="number" name="weight_kg" class="form-control" step="0.01" min="0" max="99" value="<?= set_value('weight_kg', $c->weight_kg ?? '') ?>">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Height / Length (cm)</label>
                            <input type="number" name="height_cm" class="form-control" step="0.1" min="0" max="199" value="<?= set_value('height_cm', $c->height_cm ?? '') ?>">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">MUAC (cm)</label>
                            <input type="number" name="muac_cm" class="form-control" step="0.1" min="0" max="39" value="<?= set_value('muac_cm', $c->muac_cm ?? '') ?>">
                            <div class="form-text">&lt; 11.5 SAM, 11.5&ndash;12.4 MAM</div>
                        </div>
                        <div class="col-md-3 mb-3 d-flex align-items-center">
                            <div class="form-check mt-3">
                                <input type="checkbox" name="has_edema" value="1" class="form-check-input" id="has_edema" <?= set_value('has_edema', $c->has_edema ?? 0) ? 'checked' : '' ?>>
                                <label class="form-check-label" for="has_edema">Bilateral pitting edema</label>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Weight-for-Age</label>
                            <select name="nutritional_status_weight_age" class="form-select">
                                <option value="">-- Select --</option>
                                <?php foreach ($weight_age_options as $opt): ?>
                                    <option value="<?= html_escape($opt) ?>" <?= set_value('nutritional_status_weight_age', $c->nutritional_status_weight_age ?? '') === $opt ? 'selected' : '' ?>><?= html_escape($opt) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Height / Length-for-Age</label>
                            <select name="nutritional_status_height_age" class="form-select">
                                <option value="">-- Select --</option>
                                <?php foreach ($height_age_options as $opt): ?>
                                    <option value="<?= html_escape($opt) ?>" <?= set_value('nutritional_status_height_age', $c->nutritional_status_height_age ?? '') === $opt ? 'selected' : '' ?>><?= html_escape($opt) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Weight-for-Height / Length</label>
                            <select name="nutritional_status_weight_height" class="form-select">
                                <option value="">-- Select --</option>
                                <?php foreach ($weight_height_options as $opt): ?>
                                    <option value="<?= html_escape($opt) ?>" <?= set_value('nutritional_status_weight_height', $c->nutritional_status_weight_height ?? '') === $opt ? 'selected' : '' ?>><?= html_escape($opt) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <p class="text-muted small mb-0">Record at least one finding: a non-Normal status, a MUAC below 12.5 cm, or edema.</p>
                </div>
            </div>

            <div id="section-status" class="card shadow-sm form-section mb-4">
                <div class="card-header"><h5 class="mb-0"><i class="bi bi-flag-fill"></i> Case Status &amp; Remarks</h5></div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Case Status</label>
                            <select name="case_status" class="form-select" required>
                                <?php foreach ($case_status_options as $opt): ?>
                                    <option value="<?= html_escape($opt) ?>" <?= set_value('case_status', $c->case_status ?? 'Active') === $opt ? 'selected' : '' ?>><?= html_escape($opt) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <label class="form-label">Remarks</label>
                    <textarea name="remarks" class="form-control" rows="3" maxlength="2000"><?= set_value('remarks', $c->remarks ?? '') ?></textarea>
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2 mb-4">
                <a href="<?= base_url('malnourished_child') ?>" class="btn btn-outline-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary"><i class="bi bi-save"></i> <?= $is_edit ? 'Update' : 'Save' ?></button>
            </div>
        <?= form_close() ?>
    </div>
</div>
