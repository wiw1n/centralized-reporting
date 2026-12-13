<?php
/**
 * Household Information card for the malnourished-child form: the child-relevant
 * parts of the resident form's Household Information (household, house location,
 * medical history, Child group, Household Environment). Saved to resident_household
 * and resident_contact, so the same data shows on the child's resident record.
 *
 * Expects $hh (resident_household row or null), $ct (resident_contact row or null)
 * and $c (the case, or null).
 */
$type_of_resident_options = Resident_household_model::TYPE_OF_RESIDENT_OPTIONS;
$relationship_options = Resident_household_model::RELATIONSHIP_OPTIONS;
$school_level_options = Resident_household_model::SCHOOL_LEVEL_OPTIONS;
$school_type_options = Resident_household_model::SCHOOL_TYPE_OPTIONS;
$school_nutrition_options = Resident_household_model::SCHOOL_NUTRITIONAL_STATUS_OPTIONS;
$child_immunization_status_options = Resident_household_model::CHILD_IMMUNIZATION_STATUS_OPTIONS;
$child_infant_feeding_options = Resident_household_model::CHILD_INFANT_FEEDING_OPTIONS;
$child_complementary_feeding_options = Resident_household_model::CHILD_COMPLEMENTARY_FEEDING_OPTIONS;
$env_toilet_type_options = Resident_household_model::ENV_TOILET_TYPE_OPTIONS;
$env_water_source_options = Resident_household_model::ENV_WATER_SOURCE_OPTIONS;
$env_owner_sharer_options = Resident_household_model::ENV_OWNER_SHARER_OPTIONS;
$env_house_type_options = Resident_household_model::ENV_HOUSE_TYPE_OPTIONS;
$env_lot_occupancy_options = Resident_household_model::ENV_LOT_OCCUPANCY_OPTIONS;

$select = function ($name, array $options, $current, $placeholder = '-- Select --', $id = null) {
    $html = '<select name="' . $name . '"' . ($id ? ' id="' . $id . '"' : '') . ' class="form-select form-select-sm">';
    $html .= '<option value="">' . html_escape($placeholder) . '</option>';
    $value = set_value($name, $current ?? '');
    foreach ($options as $opt) {
        $html .= '<option value="' . html_escape($opt) . '"' . ($value === $opt ? ' selected' : '') . '>' . html_escape($opt) . '</option>';
    }
    return $html . '</select>';
};
$check = function ($name, $label, $current) {
    return '<div class="form-check">'
        . '<input type="checkbox" name="' . $name . '" value="1" class="form-check-input" id="' . $name . '"' . (set_value($name, $current ?? 0) ? ' checked' : '') . '>'
        . '<label class="form-check-label" for="' . $name . '">' . $label . '</label></div>';
};
?>
<div id="section-household" class="card shadow-sm form-section mb-4">
    <div class="card-header"><h5 class="mb-0"><i class="bi bi-house-heart-fill"></i> Household Information</h5></div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-3 mb-3">
                <label class="form-label">Type of Resident</label>
                <?= str_replace('form-select-sm', '', $select('type_of_resident', $type_of_resident_options, $hh->type_of_resident ?? null)) ?>
            </div>
            <div class="col-md-3 mb-3">
                <label class="form-label">Household No.</label>
                <input type="text" name="household_no" class="form-control" maxlength="30" value="<?= set_value('household_no', $hh->household_no ?? '') ?>" placeholder="e.g. HH-B1-0001">
            </div>
            <div class="col-md-3 mb-3">
                <label class="form-label">Relationship to Head</label>
                <?= str_replace('form-select-sm', '', $select('relationship_to_head', $relationship_options, $hh->relationship_to_head ?? null)) ?>
            </div>
            <div class="col-md-3 mb-3">
                <label class="form-label">Ord. Position</label>
                <input type="number" name="ordinal_position" class="form-control" min="1" max="99" value="<?= set_value('ordinal_position', $hh->ordinal_position ?? '') ?>">
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label">Mother / Caregiver</label>
                <input type="text" name="mother_caregiver" class="form-control" maxlength="150" value="<?= set_value('mother_caregiver', $c->mother_caregiver ?? '') ?>">
            </div>
            <div class="col-md-3 mb-3">
                <label class="form-label">Contact Number</label>
                <input type="text" name="contact_number" class="form-control" maxlength="20" value="<?= set_value('contact_number', $ct->contact_number ?? '') ?>">
            </div>
            <div class="col-md-3 mb-3">
                <label class="form-label">Purok / Sitio</label>
                <input type="text" name="purok_sitio" class="form-control" maxlength="100" value="<?= set_value('purok_sitio', $ct->purok_sitio ?? '') ?>">
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label">Address</label>
                <input type="text" name="address_line" class="form-control" maxlength="150" value="<?= set_value('address_line', $ct->address_line ?? '') ?>">
            </div>
            <div class="col-auto form-check mt-4 mb-3 ms-2">
                <input type="checkbox" name="is_surveyed" value="1" class="form-check-input" id="is_surveyed" <?= set_value('is_surveyed', $hh->is_surveyed ?? 0) ? 'checked' : '' ?>>
                <label class="form-check-label" for="is_surveyed">Covered by the Family Profile Survey</label>
            </div>
        </div>

        <div class="border-top pt-2 mt-2">
            <div class="small text-muted text-uppercase fw-semibold mb-1">House Location</div>
            <p class="text-muted small">Click on the map (or drag the marker) to pin the house. Residents sharing the same Household No. in this barangay are kept in sync with the same location.</p>
            <div id="household_map" style="height: 300px;" class="rounded border mb-3"></div>
            <div class="row">
                <div class="col-md-3 mb-3">
                    <label class="form-label">Latitude</label>
                    <input type="text" name="latitude" id="latitude" class="form-control" autocomplete="off" value="<?= set_value('latitude', $hh->latitude ?? '') ?>">
                </div>
                <div class="col-md-3 mb-3">
                    <label class="form-label">Longitude</label>
                    <input type="text" name="longitude" id="longitude" class="form-control" autocomplete="off" value="<?= set_value('longitude', $hh->longitude ?? '') ?>">
                </div>
            </div>
        </div>

        <div class="border-top pt-2 mt-2">
            <div class="small text-muted text-uppercase fw-semibold mb-1">Medical History</div>
            <div class="row align-items-end">
                <div class="col-auto mb-2"><?= $check('has_hypertension', 'Hypertension (HPN)', $hh->has_hypertension ?? 0) ?></div>
                <div class="col-auto mb-2"><?= $check('has_diabetes', 'Diabetes Mellitus (DM)', $hh->has_diabetes ?? 0) ?></div>
                <div class="col-auto mb-2"><?= $check('has_asthma', 'Asthma', $hh->has_asthma ?? 0) ?></div>
                <div class="col-md-4 mb-2">
                    <label class="form-label small mb-1">Other (Etc.)</label>
                    <input type="text" name="other_illness" class="form-control form-control-sm" maxlength="150" value="<?= set_value('other_illness', $hh->other_illness ?? '') ?>">
                </div>
            </div>
        </div>

        <div class="border-top pt-2 mt-2">
            <div class="small text-muted text-uppercase fw-semibold mb-1">Child</div>
            <div class="row align-items-end">
                <div class="col-md-3 mb-2">
                    <label class="form-label small mb-1">School Level <span class="text-muted">(Day Care/Kinder/Grades 1-6)</span></label>
                    <?= $select('school_level', $school_level_options, $hh->school_level ?? null, '-- Not Enrolled --') ?>
                </div>
                <div class="col-md-2 mb-2">
                    <label class="form-label small mb-1">School Type</label>
                    <?= $select('school_type', $school_type_options, $hh->school_type ?? null, '-- N/A --') ?>
                </div>
                <div class="col-auto mb-2"><?= $check('school_weighed', 'Weighed at start of school year', $hh->school_weighed ?? 0) ?></div>
                <div class="col-md-3 mb-2">
                    <label class="form-label small mb-1">Nutritional Status <span class="text-muted">(School)</span></label>
                    <?= $select('school_nutritional_status', $school_nutrition_options, $hh->school_nutritional_status ?? null, '-- N/A --') ?>
                </div>
            </div>
            <div class="row align-items-end">
                <div class="col-md-3 mb-2">
                    <label class="form-label small mb-1">Immunization Status</label>
                    <?= $select('child_immunization_status', $child_immunization_status_options, $hh->child_immunization_status ?? null, '-- N/A --') ?>
                </div>
                <div class="col-md-2 mb-2">
                    <label class="form-label small mb-1">Newborn Screening</label>
                    <?= $select('child_newborn_screening', ['Yes', 'No'], $hh->child_newborn_screening ?? null, '-- N/A --', 'child_newborn_screening') ?>
                </div>
                <div class="col-md-4 mb-2" id="child_newborn_screening_result_row">
                    <label class="form-label small mb-1">Newborn Screening Result <span class="text-muted">(if Yes)</span></label>
                    <input type="text" name="child_newborn_screening_result" class="form-control form-control-sm" maxlength="255" value="<?= set_value('child_newborn_screening_result', $hh->child_newborn_screening_result ?? '') ?>">
                </div>
            </div>
            <div class="row align-items-end">
                <div class="col-md-4 mb-2">
                    <label class="form-label small mb-1">Infant Feeding <span class="text-muted">(&lt; 6 mos.)</span></label>
                    <?= $select('child_infant_feeding', $child_infant_feeding_options, $hh->child_infant_feeding ?? null, '-- N/A --') ?>
                </div>
                <div class="col-md-4 mb-2">
                    <label class="form-label small mb-1">Complementary Feeding <span class="text-muted">(6 mos. - 2 y/o)</span></label>
                    <?= $select('child_complementary_feeding', $child_complementary_feeding_options, $hh->child_complementary_feeding ?? null, '-- N/A --') ?>
                </div>
            </div>
            <div class="mb-2">
                <label class="form-label small mb-1">Micronutrient Supplementation / Deworming</label>
                <div class="d-flex flex-wrap gap-3">
                    <?= $check('child_mns_deworming', 'Deworming', $hh->child_mns_deworming ?? 0) ?>
                    <?= $check('child_mns_vit_a', 'Vitamin A supplied', $hh->child_mns_vit_a ?? 0) ?>
                    <?= $check('child_mns_micronutrient_powder', 'Micronutrient powder', $hh->child_mns_micronutrient_powder ?? 0) ?>
                    <?= $check('child_mns_ferrous_sulfate', 'Ferrous sulfate', $hh->child_mns_ferrous_sulfate ?? 0) ?>
                    <?= $check('child_mns_multivitamins', 'Multiple vitamins', $hh->child_mns_multivitamins ?? 0) ?>
                </div>
            </div>
        </div>

        <div class="border-top pt-2 mt-2">
            <div class="small text-muted text-uppercase fw-semibold mb-1">Household Environment</div>
            <div class="row align-items-end">
                <div class="col-md-3 mb-2">
                    <label class="form-label small mb-1">Type of Toilet Facility <span class="text-muted">(WS, OP, O, N)</span></label>
                    <?= $select('env_toilet_type', $env_toilet_type_options, $hh->env_toilet_type ?? null, '-- Select --', 'env_toilet_type') ?>
                </div>
                <div class="col-md-3 mb-2" id="env_toilet_other_row">
                    <label class="form-label small mb-1">Others, please specify</label>
                    <input type="text" name="env_toilet_other" class="form-control form-control-sm" maxlength="100" value="<?= set_value('env_toilet_other', $hh->env_toilet_other ?? '') ?>">
                </div>
                <div class="col-md-3 mb-2">
                    <label class="form-label small mb-1">Type of Water Source <span class="text-muted">(P, W, S)</span></label>
                    <?= $select('env_water_source', $env_water_source_options, $hh->env_water_source ?? null) ?>
                </div>
                <div class="col-md-3 mb-2">
                    <label class="form-label small mb-1">Electricity</label>
                    <?= $select('env_electricity', $env_owner_sharer_options, $hh->env_electricity ?? null) ?>
                </div>
            </div>
            <div class="mb-2">
                <label class="form-label small mb-1">Drinking Water Source</label>
                <div class="d-flex flex-wrap gap-3">
                    <?= $check('env_drink_rainwater', 'Rainwater', $hh->env_drink_rainwater ?? 0) ?>
                    <?= $check('env_drink_well', 'Well', $hh->env_drink_well ?? 0) ?>
                    <?= $check('env_drink_water_truck', 'Private water trucks', $hh->env_drink_water_truck ?? 0) ?>
                    <?= $check('env_drink_faucet', 'Faucet (NAWASA)', $hh->env_drink_faucet ?? 0) ?>
                    <?= $check('env_drink_refilling_station', 'Water Refilling Station', $hh->env_drink_refilling_station ?? 0) ?>
                    <?= $check('env_drink_bottled', 'Bottled water', $hh->env_drink_bottled ?? 0) ?>
                </div>
            </div>
            <div class="row align-items-end">
                <div class="col-md-3 mb-2">
                    <label class="form-label small mb-1">House</label>
                    <?= $select('env_house_ownership', $env_owner_sharer_options, $hh->env_house_ownership ?? null) ?>
                </div>
                <div class="col-md-3 mb-2">
                    <label class="form-label small mb-1">Type of House</label>
                    <?= $select('env_house_type', $env_house_type_options, $hh->env_house_type ?? null) ?>
                </div>
                <div class="col-md-3 mb-2">
                    <label class="form-label small mb-1">Lot Occupancy</label>
                    <?= $select('env_lot_occupancy', $env_lot_occupancy_options, $hh->env_lot_occupancy ?? null) ?>
                </div>
            </div>
            <div class="row align-items-end">
                <div class="col-md-6 mb-2">
                    <label class="form-label small mb-1">Vehicle</label>
                    <div class="d-flex flex-wrap gap-3">
                        <?= $check('env_vehicle_tricycle', 'Tricycle', $hh->env_vehicle_tricycle ?? 0) ?>
                        <?= $check('env_vehicle_four_wheels', 'Four wheels', $hh->env_vehicle_four_wheels ?? 0) ?>
                        <?= $check('env_vehicle_motorcycle', 'Motorcycle', $hh->env_vehicle_motorcycle ?? 0) ?>
                    </div>
                </div>
                <div class="col-md-3 mb-2">
                    <label class="form-label small mb-1">Vehicle: Others, please specify</label>
                    <input type="text" name="env_vehicle_other" class="form-control form-control-sm" maxlength="100" value="<?= set_value('env_vehicle_other', $hh->env_vehicle_other ?? '') ?>">
                </div>
            </div>
            <div class="row align-items-end border-top pt-2 mt-2">
                <div class="col-md-6 mb-2">
                    <label class="form-label small mb-1">Food Production Activity</label>
                    <div class="d-flex flex-wrap gap-3">
                        <?= $check('env_food_vegetable_garden', 'Vegetable Garden (VG)', $hh->env_food_vegetable_garden ?? 0) ?>
                        <?= $check('env_food_poultry_livestock', 'Poultry/Livestock (P/L)', $hh->env_food_poultry_livestock ?? 0) ?>
                        <?= $check('env_food_fishpond', 'Fishpond (FP)', $hh->env_food_fishpond ?? 0) ?>
                    </div>
                </div>
                <div class="col-md-2 mb-2">
                    <label class="form-label small mb-1">Pets: Dogs <span class="text-muted">(#)</span></label>
                    <input type="number" name="env_pets_dogs" class="form-control form-control-sm" min="0" max="999" value="<?= set_value('env_pets_dogs', $hh->env_pets_dogs ?? '') ?>">
                </div>
                <div class="col-md-2 mb-2">
                    <label class="form-label small mb-1">Pets: Cats <span class="text-muted">(#)</span></label>
                    <input type="number" name="env_pets_cats" class="form-control form-control-sm" min="0" max="999" value="<?= set_value('env_pets_cats', $hh->env_pets_cats ?? '') ?>">
                </div>
            </div>
            <div class="mb-2">
                <label class="form-label small mb-1">Iodized Salt / Fortified Foods</label>
                <div class="d-flex flex-wrap gap-3">
                    <?= $check('env_uses_iodized_salt', 'HH using iodized salt', $hh->env_uses_iodized_salt ?? 0) ?>
                    <?= $check('env_sells_iodized_salt', 'Selling iodized salt', $hh->env_sells_iodized_salt ?? 0) ?>
                    <?= $check('env_uses_ifr', 'HH using IFR', $hh->env_uses_ifr ?? 0) ?>
                    <?= $check('env_sffp', 'SFFP &mdash; Selling fortified food/products', $hh->env_sffp ?? 0) ?>
                    <?= $check('env_uvf', 'UVF &mdash; Using Vitamin A fortified flour', $hh->env_uvf ?? 0) ?>
                    <?= $check('env_uvo', 'UVO &mdash; Using Vitamin A fortified oil', $hh->env_uvo ?? 0) ?>
                </div>
            </div>
            <div class="row align-items-end">
                <div class="col-md-3 mb-2">
                    <label class="form-label small mb-1">Date Accomplished</label>
                    <input type="date" name="env_date_accomplished" class="form-control form-control-sm" value="<?= set_value('env_date_accomplished', $hh->env_date_accomplished ?? '') ?>">
                </div>
                <div class="col-md-6 mb-2">
                    <label class="form-label small mb-1">Remarks</label>
                    <input type="text" name="env_remarks" class="form-control form-control-sm" maxlength="255" value="<?= set_value('env_remarks', $hh->env_remarks ?? '') ?>">
                </div>
            </div>
        </div>
    </div>
</div>
