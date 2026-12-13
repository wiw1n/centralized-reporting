(function ($) {
    'use strict';

    // List (malnourished_child/index.php)
    $(function () {
        if (!$('#malnourished_child_table').length) {
            return;
        }

        var filterIds = ['region_id', 'province_id', 'municipality_id', 'barangay_id', 'case_status'];

        function filters() {
            var params = {};
            filterIds.forEach(function (name) {
                var value = $('#filter_' + name).val();
                if (value) {
                    params[name] = value;
                }
            });
            return params;
        }

        var table = initServerDataTable('#malnourished_child_table', BASE_URL + 'malnourished_child/datatable', [
            { data: 'resident_no' },
            { data: 'full_name' },
            { data: 'barangay_name' },
            { data: 'sex' },
            { data: 'age_in_months' },
            { data: 'date_measured' },
            { data: 'nutritional_status', orderable: false, searchable: false },
            { data: 'intervention_count', className: 'text-center' },
            { data: 'case_status' },
            { data: 'actions', orderable: false, searchable: false, className: 'text-end text-nowrap' }
        ], {
            order: [[5, 'desc']],
            extraData: filters
        });

        // Keep the Excel export pointed at whatever the list is filtered to.
        var $export = $('#export_malnourished_child');
        var exportBase = $export.attr('href');
        function syncExportUrl() {
            var query = $.param(filters());
            $export.attr('href', query ? exportBase + '?' + query : exportBase);
        }

        var selector = filterIds.map(function (n) { return '#filter_' + n; }).join(', ');
        $(selector).on('change', function () {
            table.ajax.reload();
            syncExportUrl();
        });
        syncExportUrl();
    });

    // Add / edit form (malnourished_child/form.php)
    $(function () {
        var $form = $('#malnourished_child_form');
        if (!$form.length) {
            return;
        }

        var $dateMeasured = $('#date_measured');
        var $ageDisplay = $('#age_in_months_display');

        function currentBirthdate() {
            return $('#child_birthdate_linked').val() || $('#child_birthdate').val();
        }

        function updateAge() {
            var birth = new Date(currentBirthdate());
            var on = new Date($dateMeasured.val());
            if (isNaN(birth.getTime()) || isNaN(on.getTime())) {
                $ageDisplay.val('');
                return;
            }
            var months = (on.getFullYear() - birth.getFullYear()) * 12 + (on.getMonth() - birth.getMonth());
            if (on.getDate() < birth.getDate()) {
                months -= 1;
            }
            $ageDisplay.val(months < 0 ? '' : months + ' months' + (months > 59 ? ' (over 5 years)' : ''));
        }
        $dateMeasured.add('#child_birthdate').on('change', updateAge);

        // Household Information: show/hide dependent fields, as on the resident form.
        function bindToggle(triggerSel, rowSel, isShown) {
            var $trigger = $(triggerSel);
            var $row = $(rowSel);
            if (!$trigger.length || !$row.length) {
                return;
            }
            function apply() { $row.toggle(isShown($trigger)); }
            $trigger.on('change', apply);
            apply();
        }
        bindToggle('#child_newborn_screening', '#child_newborn_screening_result_row', function ($t) { return $t.val() === 'Yes'; });
        bindToggle('#env_toilet_type', '#env_toilet_other_row', function ($t) { return $t.val() === 'Others'; });

        // House location map.
        var picker = window.initLocationPicker ? window.initLocationPicker({
            mapId: 'household_map',
            latInputId: 'latitude',
            lonInputId: 'longitude'
        }) : null;

        function recenter(lat, lon) {
            if (picker && !$('#latitude').val() && !isNaN(lat) && !isNaN(lon)) {
                picker.recenter(lat, lon, 15);
            }
        }
        recenter(parseFloat($('#locked_barangay_lat').val()), parseFloat($('#locked_barangay_lon').val()));
        var $barangaySelect = $('#barangay_id');
        function recenterOnSelectedBarangay() {
            var $opt = $barangaySelect.find('option:selected');
            recenter(parseFloat($opt.attr('data-lat')), parseFloat($opt.attr('data-lon')));
        }
        $barangaySelect.on('change', recenterOnSelectedBarangay);
        recenterOnSelectedBarangay();

        // Linking a resident already on file: load their Household Information into
        // the card, so saving the form keeps (rather than blanks) what is on record.
        function fillHousehold(residentId) {
            $.getJSON(BASE_URL + 'malnourished_child/household/' + encodeURIComponent(residentId), function (data) {
                var $section = $('#section-household');
                $.each(data, function (name, value) {
                    var $field = $section.find('[name="' + name + '"]');
                    if (!$field.length) {
                        return;
                    }
                    if ($field.is(':checkbox')) {
                        $field.prop('checked', String(value) === '1');
                    } else {
                        $field.val(value === null ? '' : value);
                    }
                });
                $section.find('select').trigger('change');
                $('#latitude, #longitude').trigger('change');
                recenter(parseFloat(data.barangay_lat), parseFloat(data.barangay_lon));
            });
        }

        // Linking an existing resident hides (and disables, so they don't block
        // submit or get posted) the new-child identity and location fields.
        var $residentId = $('#resident_id');
        var $search = $('#resident_search');
        var $results = $('#resident_search_results');
        var $newFields = $('#new_child_fields, #section-location');

        function setLinked(linked) {
            $newFields.toggleClass('d-none', linked);
            $newFields.find('input, select, textarea').prop('disabled', linked);
            $('#linked_resident_panel').toggleClass('d-none', !linked);
            $('a[href="#section-location"]').toggleClass('d-none', linked);
        }

        if ($search.length) {
            setLinked(!!$residentId.val());

            var timer = null;
            $search.on('input', function () {
                clearTimeout(timer);
                var term = $.trim($search.val());
                if (term.length < 2) {
                    $results.empty();
                    return;
                }
                timer = setTimeout(function () {
                    $.getJSON(BASE_URL + 'residents/search', { q: term, barangay_id: $('#barangay_id').val() || '' }, function (rows) {
                        $results.empty();
                        if (!rows.length) {
                            $results.append($('<div class="list-group-item small text-muted">').text('No matching resident. Fill in the fields below to add a new child.'));
                            return;
                        }
                        rows.forEach(function (row) {
                            $('<button type="button" class="list-group-item list-group-item-action small">')
                                .text(row.label)
                                .data('resident', row)
                                .appendTo($results);
                        });
                    });
                }, 250);
            });

            $results.on('click', 'button', function () {
                var row = $(this).data('resident');
                $residentId.val(row.id);
                $('#linked_resident_label').text(row.label);
                $('#child_birthdate_linked').val(row.birthdate);
                $results.empty();
                $search.val('');
                setLinked(true);
                updateAge();
                fillHousehold(row.id);
            });

            $('#unlink_resident').on('click', function () {
                $residentId.val('');
                $('#child_birthdate_linked').val('');
                setLinked(false);
                updateAge();
            });

            $(document).on('click', function (e) {
                if (!$(e.target).closest('#resident_search, #resident_search_results').length) {
                    $results.empty();
                }
            });
        }

        updateAge();
    });

    // Interventions page (malnourished_child/interventions.php)
    $(function () {
        var $type = $('#intervention_type');
        if (!$type.length) {
            return;
        }

        var $otherRow = $('#intervention_other_row');
        function toggleOther() {
            $otherRow.toggle($type.val() === 'Other');
        }
        $type.on('change', toggleOther);
        toggleOther();

        $('.use-recommendation').on('click', function () {
            $type.val($(this).data('type')).trigger('change');
            $('#intervention_form')[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
            $('#intervention_form input[name="provided_by"]').trigger('focus');
        });
    });
})(jQuery);
