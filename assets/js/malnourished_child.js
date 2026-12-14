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

    // Dashboard (malnourished_child/dashboard.php)
    $(function () {
        var $grid = $('#dashboard_grid');
        if (!$grid.length || typeof HealthDashboard === 'undefined') {
            return;
        }

        var HD = HealthDashboard;
        var filterIds = ['region_id', 'province_id', 'municipality_id', 'barangay_id',
            'case_status', 'date_from', 'date_to'];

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

        /** Draws every chart and its table twin from one payload. */
        function renderCharts(d) {
            HD.plot('line', 'chart_trend', 'table_trend', d.trend, {
                categoryHeader: 'Month',
                valueHeader: 'Children measured',
                showShare: false,
                emptyMessage: 'No measurements recorded in this period.'
            });

            HD.plot('segmented', 'chart_case_status', 'table_case_status', d.case_status, {
                color: HD.caseStatusColor,
                categoryHeader: 'Case status',
                emptyMessage: 'No cases for the selected filters yet.'
            });

            [['weight_age', 'Weight-for-age'], ['height_age', 'Height-for-age'], ['weight_height', 'Weight-for-height']]
                .forEach(function (pair) {
                    HD.plot('column', 'chart_' + pair[0], 'table_' + pair[0], d[pair[0]], {
                        color: HD.severityColor,
                        categoryHeader: pair[1],
                        rotate: 30,
                        emptyMessage: 'No assessments recorded for the selected filters.'
                    });
                });

            HD.plot('bar', 'chart_barangays', 'table_barangays', d.barangays, {
                categoryHeader: 'Barangay',
                emptyMessage: 'No cases for the selected filters yet.'
            });

            HD.plot('column', 'chart_age_bands', 'table_age_bands', d.age_bands, {
                categoryHeader: 'Age band',
                emptyMessage: 'No ages recorded for the selected filters.'
            });

            HD.plot('bar', 'chart_interventions', 'table_interventions', d.interventions, {
                categoryHeader: 'Intervention',
                valueHeader: 'Children',
                unit: 'child(ren)',
                showShare: false,
                emptyMessage: 'No interventions have been logged for these cases yet.'
            });
        }

        /** Refreshes the headline figures in place -- same markup, new numbers. */
        function renderSummary(d) {
            var s = d.summary;
            var map = {
                kpi_total_cases: s.total_cases,
                kpi_active_cases: s.active_cases,
                kpi_sam_cases: s.sam_cases,
                kpi_without_intervention: s.without_intervention,
                kpi_mam_cases: s.mam_cases,
                kpi_underweight_cases: s.underweight_cases,
                kpi_stunted_cases: s.stunted_cases,
                kpi_overnutrition_cases: s.overnutrition_cases,
                kpi_edema_cases: s.edema_cases,
                kpi_recovered_cases: s.recovered_cases
            };
            Object.keys(map).forEach(function (id) {
                var el = document.getElementById(id);
                if (el) {
                    el.textContent = HD.fmt(map[id]);
                }
            });

            $('#kpi_total_cases_hint').text(s.barangays_with_cases
                ? s.barangays_with_cases + ' barangay(s) with cases'
                : 'No cases in this scope yet');
            $('#kpi_without_intervention_hint').text(d.coverage_percent + '% of cases have at least one intervention');
            $('#coverage_value').text(d.coverage_percent + '%');
            $('#coverage_fill').css('width', d.coverage_percent + '%')
                .parent().attr('aria-label', 'Intervention coverage ' + d.coverage_percent + ' percent');
            $('#coverage_note').text(HD.fmt(s.with_intervention) + ' of ' + HD.fmt(s.total_cases)
                + ' case(s) have at least one intervention logged');
            $('#kpi_without_intervention').closest('.stat-tile')
                .toggleClass('stat-tile--warning', s.without_intervention > 0)
                .toggleClass('stat-tile--good', s.without_intervention === 0);

            $('#dashboard_scope_note').text(s.last_measured
                ? 'Latest measurement ' + new Date(s.last_measured + 'T00:00:00')
                    .toLocaleDateString(undefined, { day: '2-digit', month: 'short', year: 'numeric' })
                : '');

            var $alert = $('#sam_untreated_alert');
            if (s.sam_untreated > 0) {
                if (!$alert.length) {
                    $alert = $('<div class="alert alert-danger d-flex align-items-center gap-2" role="alert" id="sam_untreated_alert">'
                        + '<i class="bi bi-exclamation-octagon-fill fs-5"></i><div></div></div>').prependTo($grid);
                }
                $alert.find('div').html('<strong>' + HD.fmt(s.sam_untreated) + '</strong> active severe acute malnutrition (SAM) case'
                    + (s.sam_untreated === 1 ? ' has' : 's have')
                    + ' no intervention logged yet. SAM needs referral to therapeutic care. '
                    + '<a href="#priority_cases" class="alert-link">See the list</a>.');
            } else {
                $alert.remove();
            }
        }

        /** Rebuilds the watchlist rows. */
        function renderPriority(d) {
            var $body = $('#priority_cases_body');
            if (!d.priority.length) {
                $body.html('<tr><td colspan="7" class="text-muted py-4 text-center">'
                    + '<i class="bi bi-check2-circle"></i> No active cases for the selected filters.</td></tr>');
                return;
            }
            var html = '';
            d.priority.forEach(function (row) {
                var chips = '';
                if (row.acute_class === 'SAM') {
                    chips += '<span class="badge bg-danger"><i class="bi bi-exclamation-octagon-fill"></i> SAM</span> ';
                } else if (row.acute_class === 'MAM') {
                    chips += '<span class="badge bg-warning text-dark"><i class="bi bi-exclamation-triangle-fill"></i> MAM</span> ';
                }
                row.findings.forEach(function (f) {
                    chips += '<span class="finding-chip">' + HD.escapeHtml(f) + '</span> ';
                });

                html += '<tr>'
                    + '<td><div class="fw-semibold">' + HD.escapeHtml(row.full_name) + '</div>'
                    + '<div class="small text-muted">' + HD.escapeHtml(row.resident_no) + '</div></td>'
                    + '<td>' + HD.escapeHtml(row.barangay_name) + '</td>'
                    + '<td class="text-nowrap">' + (row.age_in_months !== null ? row.age_in_months + ' mos.' : '&mdash;') + '</td>'
                    + '<td>' + chips + '</td>'
                    + '<td class="text-nowrap">' + HD.escapeHtml(row.date_measured)
                    + (row.days_since_measured !== null
                        ? '<div class="small text-muted">' + row.days_since_measured + ' day(s) ago</div>' : '')
                    + '</td>'
                    + '<td class="text-center"><span class="badge bg-'
                    + (row.intervention_count ? 'success' : 'secondary') + '">' + row.intervention_count + '</span></td>'
                    + '<td class="text-end text-nowrap"><a href="' + HD.escapeHtml(row.url)
                    + '" class="btn btn-sm btn-outline-success"><i class="bi bi-clipboard2-heart"></i> Intervention</a></td>'
                    + '</tr>';
            });
            $body.html(html);
        }

        function render(d) {
            renderSummary(d);
            renderCharts(d);
            renderPriority(d);
        }

        // Keep the Excel export pointed at whatever the dashboard is filtered to.
        var $export = $('#export_malnourished_child');
        var exportBase = $export.attr('href');
        function syncExportUrl() {
            var query = $.param(filters());
            $export.attr('href', query ? exportBase + '?' + query : exportBase);
        }

        var pending = null;
        function reload() {
            if (pending) {
                pending.abort();
            }
            // Hold the previous render at reduced opacity rather than flashing a
            // skeleton -- no layout jump while the new slice loads.
            $grid.addClass('is-loading');
            pending = $.getJSON(BASE_URL + 'malnourished_child/dashboard_data', filters())
                .done(render)
                .always(function () {
                    pending = null;
                    $grid.removeClass('is-loading');
                });
            syncExportUrl();
        }

        $('#dashboard_filters').on('change', 'select, input[type="date"]', reload);
        $('#filter_reset').on('click', function () {
            filterIds.forEach(function (name) { $('#filter_' + name).val(''); });
            reload();
        });

        HD.initTableToggles();
        syncExportUrl();

        // First paint comes from the payload the page already carries.
        var payload = document.getElementById('dashboard_payload');
        if (payload) {
            renderCharts(JSON.parse(payload.textContent));
        }
    });
})(jQuery);
