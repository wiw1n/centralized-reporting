<div class="d-flex justify-content-between align-items-center mb-4">
    <h3 class="mb-0"><i class="bi bi-person-exclamation"></i> Malnourished Children</h3>
    <div class="d-flex gap-2">
        <a href="<?= base_url('malnourished_child/export') ?>" id="export_malnourished_child"
           class="btn btn-outline-success"
           title="Download every malnourished child currently in view (Excel .xlsx)">
            <i class="bi bi-file-earmark-excel"></i> Export to Excel
        </a>
        <a href="<?= base_url('malnourished_child/create') ?>" class="btn btn-primary">
            <i class="bi bi-plus-lg"></i> Add Malnourished Child
        </a>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-body">
        <div class="row g-2 mb-3">
            <?php if ($restricted_barangay_id !== null): ?>
                <div class="col-auto d-flex align-items-center">
                    <span class="badge bg-light text-dark border">
                        <i class="bi bi-geo-alt-fill"></i>
                        <?= $locked_barangay ? html_escape('Barangay: ' . $locked_barangay->name) : 'No barangay assigned' ?>
                    </span>
                </div>
            <?php elseif ($restricted_municipality_id !== null): ?>
                <div class="col-auto">
                    <select id="filter_barangay_id" class="form-select">
                        <option value="">All Barangays</option>
                        <?php foreach ($barangays as $barangay): ?>
                            <option value="<?= $barangay->id ?>"><?= html_escape($barangay->name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php else: ?>
                <div class="col-auto">
                    <select id="filter_region_id" class="form-select" data-cascade-target="filter_province_id" data-cascade-url="<?= base_url('provinces/by_region/') ?>">
                        <option value="">All Regions</option>
                        <?php foreach ($regions as $region): ?>
                            <option value="<?= $region->id ?>"><?= html_escape($region->name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-auto">
                    <select id="filter_province_id" class="form-select" data-cascade-target="filter_municipality_id" data-cascade-url="<?= base_url('municipalities/by_province/') ?>" data-placeholder="All Provinces">
                        <option value="">All Provinces</option>
                    </select>
                </div>
                <div class="col-auto">
                    <select id="filter_municipality_id" class="form-select" data-cascade-target="filter_barangay_id" data-cascade-url="<?= base_url('barangays/by_municipality/') ?>" data-placeholder="All Municipalities">
                        <option value="">All Municipalities</option>
                    </select>
                </div>
                <div class="col-auto">
                    <select id="filter_barangay_id" class="form-select" data-placeholder="All Barangays">
                        <option value="">All Barangays</option>
                    </select>
                </div>
            <?php endif; ?>
            <div class="col-auto">
                <select id="filter_case_status" class="form-select">
                    <option value="">All Case Statuses</option>
                    <?php foreach (Resident_malnourished_model::CASE_STATUS_OPTIONS as $opt): ?>
                        <option value="<?= html_escape($opt) ?>"><?= html_escape($opt) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="table-responsive">
            <table id="malnourished_child_table" class="table table-hover align-middle w-100">
                <thead>
                    <tr>
                        <th>Resident ID Number</th>
                        <th>Name</th>
                        <th>Barangay</th>
                        <th>Sex</th>
                        <th>Age</th>
                        <th>Date Measured</th>
                        <th>Nutritional Status</th>
                        <th>Interventions</th>
                        <th>Case Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>
</div>
