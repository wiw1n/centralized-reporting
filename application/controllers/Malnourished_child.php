<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Health > Nutrition > Malnourished Child.
 *
 * A case is a resident child plus an anthropometric assessment (resident_malnourished),
 * with the interventions given to that child (resident_malnourished_interventions).
 * Adding a case either links a resident already on file or creates the child as a new
 * resident with just the fields the child needs, so the child also shows on Residents.
 */
class Malnourished_child extends MY_Controller
{
    /** null = unrestricted, or (for an encoder assigned at municipality/province/region level) scoped via restricted_municipality_id; int = locked to this barangay; 0 = encoder has no area assigned */
    protected $restricted_barangay_id;

    public function __construct()
    {
        parent::__construct();
        $this->require_role(['super_admin', 'admin', 'encoder']);
        $this->load->model('resident_model');
        $this->load->model('resident_personal_model');
        $this->load->model('resident_contact_model');
        $this->load->model('resident_household_model');
        $this->load->model('resident_malnourished_model');
        $this->load->model('barangay_model');
        $this->load->model('municipality_model');
        $this->load->model('province_model');
        $this->load->model('region_model');
        $this->load->library('form_validation');

        $this->restricted_barangay_id = null;
        if ($this->current_user->role_name === 'encoder') {
            $barangay_assignment = null;
            $has_wider_assignment = false;
            foreach ($this->authentication->assigned_areas() as $area) {
                if ($area->scope_type === 'barangay') {
                    $barangay_assignment = $area;
                    break;
                }
                if (in_array($area->scope_type, ['municipality', 'province', 'region'], true)) {
                    $has_wider_assignment = true;
                }
            }
            if ($barangay_assignment) {
                $this->restricted_barangay_id = $barangay_assignment->barangay_id;
            } elseif (!$has_wider_assignment) {
                $this->restricted_barangay_id = 0;
            }
        }
        $this->data['restricted_barangay_id'] = $this->restricted_barangay_id;
        $this->data['active_menu'] = 'health';
        $this->data['active_submenu'] = 'nutrition';
    }

    public function index()
    {
        $this->data['page_title'] = 'Malnourished Children';
        $this->data['regions'] = [];
        $this->data['barangays'] = [];
        $this->data['locked_barangay'] = null;

        if ($this->restricted_barangay_id !== null) {
            $this->data['locked_barangay'] = $this->restricted_barangay_id
                ? $this->barangay_model->get_by_id($this->restricted_barangay_id)
                : null;
        } elseif ($this->restricted_municipality_id !== null) {
            $this->data['barangays'] = $this->barangay_model->get_by_municipality($this->restricted_municipality_id);
        } else {
            $this->data['regions'] = $this->region_model->get_all();
        }

        $this->load->view('templates/header', $this->data);
        $this->load->view('malnourished_child/index', $this->data);
        $this->load->view('templates/footer');
    }

    /**
     * Health > Nutrition > Malnourished Child dashboard.
     *
     * The headline figures and the watchlist are rendered server-side, so they
     * are readable before any script runs; the charts draw from the same payload
     * handed to the page inline (no empty flash on load) and redraw from
     * dashboard_data() whenever a filter changes.
     */
    public function dashboard()
    {
        $this->data['page_title'] = 'Malnourished Children Dashboard';
        $this->data['regions'] = [];
        $this->data['barangays'] = [];
        $this->data['locked_barangay'] = null;

        if ($this->restricted_barangay_id !== null) {
            $this->data['locked_barangay'] = $this->restricted_barangay_id
                ? $this->barangay_model->get_by_id($this->restricted_barangay_id)
                : null;
        } elseif ($this->restricted_municipality_id !== null) {
            $this->data['barangays'] = $this->barangay_model->get_by_municipality($this->restricted_municipality_id);
        } else {
            $this->data['regions'] = $this->region_model->get_all();
        }

        $this->data['dashboard'] = $this->dashboard_payload($this->list_scope());
        $this->data['load_charts'] = true;

        $this->load->view('templates/header', $this->data);
        $this->load->view('malnourished_child/dashboard', $this->data);
        $this->load->view('templates/footer');
    }

    /** The dashboard's figures as JSON, for re-rendering after a filter change. */
    public function dashboard_data()
    {
        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode($this->dashboard_payload($this->list_scope())));
    }

    /**
     * Every figure the dashboard draws, for one slice of the data.
     *
     * Shaped so a chart is always handed {labels, values} it can draw directly;
     * the view and the JS share this one structure.
     */
    private function dashboard_payload(array $scope)
    {
        $model = $this->resident_malnourished_model;
        $trend_months = (int) ($this->input->get('months') ?: 12);

        $series = fn ($rows) => [
            'labels' => array_map(fn ($r) => $r->label, $rows),
            'values' => array_map(fn ($r) => (int) $r->value, $rows),
        ];

        $summary = $model->get_summary($scope);
        $priority = $model->get_priority_cases($scope, 10);

        return [
            'summary' => $summary,
            'coverage_percent' => $summary->total_cases
                ? round($summary->with_intervention / $summary->total_cases * 100)
                : 0,
            'weight_age' => $series($model->count_by_option($scope, 'nutritional_status_weight_age', Resident_malnourished_model::WEIGHT_AGE_OPTIONS)),
            'height_age' => $series($model->count_by_option($scope, 'nutritional_status_height_age', Resident_malnourished_model::HEIGHT_AGE_OPTIONS)),
            'weight_height' => $series($model->count_by_option($scope, 'nutritional_status_weight_height', Resident_malnourished_model::WEIGHT_HEIGHT_OPTIONS)),
            'case_status' => $series($model->count_by_option($scope, 'case_status', Resident_malnourished_model::CASE_STATUS_OPTIONS)),
            'age_bands' => $series($model->count_by_age_band($scope)),
            'barangays' => $series($model->count_by_barangay($scope, 10)),
            'interventions' => $series($model->count_interventions_by_type($scope, 10)),
            'trend' => $series($model->count_by_month($scope, $trend_months)),
            'trend_months' => $trend_months,
            'priority' => array_map(function ($row) {
                return [
                    'id' => (int) $row->id,
                    'url' => base_url('malnourished_child/interventions/' . $row->id),
                    'resident_no' => $row->resident_no,
                    'full_name' => $row->full_name,
                    'barangay_name' => $row->barangay_name,
                    'sex' => $row->sex,
                    'age_in_months' => $row->age_in_months !== null ? (int) $row->age_in_months : null,
                    'acute_class' => $row->acute_class,
                    'date_measured' => $row->date_measured,
                    'days_since_measured' => $row->date_measured
                        ? (int) (new DateTime($row->date_measured))->diff(new DateTime('today'))->format('%r%a')
                        : null,
                    'intervention_count' => (int) $row->intervention_count,
                    'last_intervention_date' => $row->last_intervention_date,
                    'findings' => $this->findings_list($row),
                ];
            }, $priority),
        ];
    }

    /** The short "why this child is on the list" labels, e.g. ['Severely Wasted', 'MUAC 10.8 cm', 'Edema']. */
    private function findings_list($row)
    {
        $out = [];
        foreach (['nutritional_status_weight_age', 'nutritional_status_height_age', 'nutritional_status_weight_height'] as $column) {
            $value = $row->{$column} ?? null;
            if ($value && !in_array($value, Resident_household_model::NORMAL_NUTRITIONAL_STATUSES, true)) {
                $out[] = $value;
            }
        }
        if (($row->muac_cm ?? null) !== null && (float) $row->muac_cm < 12.5) {
            $out[] = 'MUAC ' . rtrim(rtrim((string) $row->muac_cm, '0'), '.') . ' cm';
        }
        if (!empty($row->has_edema)) {
            $out[] = 'Edema';
        }
        return $out;
    }

    public function datatable()
    {
        $scope = $this->list_scope();
        $model = $this->resident_malnourished_model;

        $result = $this->datatable->response(
            function ($db) use ($scope, $model) {
                $db->select(Resident_malnourished_model::list_select(), false);
                $model->apply_list_query($db, $scope);
            },
            ['residents.resident_no', 'residents.last_name', 'residents.first_name', 'resident_malnourished.mother_caregiver', 'address_barangay.name'],
            ['residents.resident_no', 'full_name', 'address_barangay.name', 'residents.sex', 'resident_malnourished.age_in_months',
                'resident_malnourished.date_measured', null, 'intervention_count', 'resident_malnourished.case_status', null],
            function ($row) {
                return [
                    'resident_no' => html_escape($row->resident_no),
                    'full_name' => html_escape(trim($row->full_name . ' ' . ($row->suffix ?? '')))
                        . ($row->mother_caregiver ? '<div class="small text-muted">Mother/Caregiver: ' . html_escape($row->mother_caregiver) . '</div>' : ''),
                    'barangay_name' => html_escape($row->barangay_name),
                    'sex' => html_escape($row->sex),
                    'age_in_months' => $row->age_in_months !== null ? (int) $row->age_in_months . ' mos.' : '',
                    'date_measured' => html_escape($row->date_measured),
                    'nutritional_status' => $this->status_badges($row),
                    'intervention_count' => '<span class="badge bg-' . ((int) $row->intervention_count ? 'success' : 'secondary') . '">' . (int) $row->intervention_count . '</span>',
                    'case_status' => $this->case_status_badge($row->case_status),
                    'actions' => '<a href="' . base_url('malnourished_child/interventions/' . $row->id) . '" class="btn btn-sm btn-outline-success" title="Interventions"><i class="bi bi-clipboard2-heart"></i> Intervention</a> '
                        . '<a href="' . base_url('malnourished_child/edit/' . $row->id) . '" class="btn btn-sm btn-outline-primary" title="Edit"><i class="bi bi-pencil-square"></i></a> '
                        . '<a href="' . base_url('malnourished_child/delete/' . $row->id) . '" class="btn btn-sm btn-outline-danger" title="Delete" onclick="return confirm(\'Delete this malnourished child record?\');"><i class="bi bi-trash"></i></a>',
                ];
            }
        );

        $this->output->set_content_type('application/json')->set_output(json_encode($result));
    }

    /** XLSX of every case matching the list's current filters (and the viewer's area scope). */
    public function export()
    {
        $this->load->library('xlsx_writer');
        $rows = $this->resident_malnourished_model->get_export_rows($this->list_scope());

        $text = fn ($v) => ($v === null || $v === '') ? '' : (string) $v;
        $num = fn ($v) => ($v === null || $v === '') ? '' : (float) $v;

        $headers = ['Region', 'Province', 'Municipality', 'Barangay', 'Purok / Sitio', 'Household No.', 'Resident ID Number',
            'Last Name', 'First Name', 'Middle Name', 'Suffix', 'Sex', 'Birthdate', 'Mother / Caregiver', 'Contact Number',
            'Date Measured', 'Age (months)', 'Weight (kg)', 'Height (cm)', 'MUAC (cm)', 'Edema',
            'Weight-for-Age', 'Height-for-Age', 'Weight-for-Height', 'Case Status',
            'Recommended Interventions', 'No. of Interventions Given', 'Interventions Given', 'Remarks'];

        $data = [];
        foreach ($rows as $r) {
            $recommended = array_column(Resident_malnourished_model::recommended_interventions($r), 'type');
            $data[] = [
                $text($r->region_name), $text($r->province_name), $text($r->municipality_name), $text($r->barangay_name),
                $text($r->purok_sitio), $text($r->household_no), $text($r->resident_no),
                $text($r->last_name), $text($r->first_name), $text($r->middle_name), $text($r->suffix), $text($r->sex),
                $text($r->birthdate), $text($r->mother_caregiver), $text($r->contact_number),
                $text($r->date_measured), $r->age_in_months !== null ? (int) $r->age_in_months : '',
                $num($r->weight_kg), $num($r->height_cm), $num($r->muac_cm), $r->has_edema ? 'Yes' : 'No',
                $text($r->nutritional_status_weight_age), $text($r->nutritional_status_height_age), $text($r->nutritional_status_weight_height),
                $text($r->case_status), implode('; ', $recommended), (int) $r->intervention_count,
                $text($r->interventions_given), $text($r->remarks),
            ];
        }

        $this->xlsx_writer->download('malnourished_children_' . date('Ymd_His') . '.xlsx', 'Malnourished Children', $headers, $data);
    }

    public function create()
    {
        $this->data['page_title'] = 'Add Malnourished Child';
        $this->data['case'] = null;
        $this->load_location_options();

        $linked_resident = $this->posted_linked_resident();
        $this->set_validation_rules($linked_resident === null);

        if ($this->form_validation->run() === true) {
            if ($linked_resident) {
                $existing = $this->resident_malnourished_model->get_active_by_resident($linked_resident->id);
                if ($existing) {
                    $this->session->set_flashdata('error', 'This child already has an active malnourished record. Update that record instead.');
                    redirect('malnourished_child/edit/' . $existing->id);
                }
                $resident_id = $linked_resident->id;
                $birthdate = $linked_resident->birthdate;
                $this->save_household_details($resident_id, $linked_resident->barangay_id);
            } else {
                $barangay_id = $this->restricted_barangay_id !== null ? $this->restricted_barangay_id : $this->input->post('barangay_id');
                $resident_id = $this->create_child_resident($barangay_id);
                $birthdate = $this->input->post('birthdate');
            }

            $id = $this->resident_malnourished_model->create(array_merge(
                $this->collect_case_fields($birthdate),
                ['resident_id' => $resident_id, 'created_by' => $this->current_user->id]
            ));
            $this->session->set_flashdata('success', 'Malnourished child added. Record the interventions for this child below.');
            redirect('malnourished_child/interventions/' . $id);
        }

        $this->data['linked_resident'] = $linked_resident;
        $this->load->view('templates/header', $this->data);
        $this->load->view('malnourished_child/form', $this->data);
        $this->load->view('templates/footer');
    }

    public function edit($id)
    {
        $case = $this->get_case_or_404($id);

        $this->data['page_title'] = 'Edit Malnourished Child';
        $this->data['case'] = $case;
        $this->data['linked_resident'] = null;
        $this->data['resident_household'] = $this->resident_household_model->get_by_resident($case->resident_id);
        $this->data['resident_contact'] = $this->resident_contact_model->get_by_resident($case->resident_id);

        $this->set_validation_rules(false);

        if ($this->form_validation->run() === true) {
            $this->save_household_details($case->resident_id, $case->barangay_id);
            $this->resident_malnourished_model->update($id, $this->collect_case_fields($case->birthdate));
            $this->session->set_flashdata('success', 'Malnourished child record updated.');
            redirect('malnourished_child');
        }

        $this->load->view('templates/header', $this->data);
        $this->load->view('malnourished_child/form', $this->data);
        $this->load->view('templates/footer');
    }

    /**
     * AJAX: a resident's Household Information (resident_household + resident_contact),
     * so linking an existing child on the add form pre-fills the card with what is on
     * file instead of saving blanks over it.
     */
    public function household($resident_id)
    {
        $resident = $this->resident_model->get_by_id($resident_id);
        $barangay = $resident ? $this->barangay_model->get_by_id($resident->barangay_id) : null;
        if (!$resident || $resident->archive || !$barangay || !$this->can_access_barangay($barangay->id, $barangay->municipality_id)) {
            show_404();
        }

        $household = (array) ($this->resident_household_model->get_by_resident($resident_id) ?? []);
        $contact = (array) ($this->resident_contact_model->get_by_resident($resident_id) ?? []);
        unset($household['id'], $household['resident_id'], $household['created_at'], $household['updated_at']);

        $this->output->set_content_type('application/json')->set_output(json_encode(array_merge($household, [
            'purok_sitio' => $contact['purok_sitio'] ?? null,
            'address_line' => $contact['address_line'] ?? null,
            'contact_number' => $contact['contact_number'] ?? null,
            'barangay_lat' => $barangay->latitude ?? null,
            'barangay_lon' => $barangay->longitude ?? null,
        ])));
    }

    public function delete($id)
    {
        $this->get_case_or_404($id);
        $this->resident_malnourished_model->archive($id);
        $this->session->set_flashdata('success', 'Malnourished child record deleted.');
        redirect('malnourished_child');
    }

    /** The action page: recommended interventions for the child, the ones given so far, and a form to record a new one. */
    public function interventions($id)
    {
        $case = $this->get_case_or_404($id);

        $this->form_validation->set_rules('intervention_type', 'Intervention', 'required|trim|in_list[' . implode(',', Resident_malnourished_model::INTERVENTION_TYPE_OPTIONS) . ']');
        $this->form_validation->set_rules('intervention_other', 'Other Intervention', 'trim|max_length[100]' . ($this->input->post('intervention_type') === 'Other' ? '|required' : ''));
        $this->form_validation->set_rules('intervention_date', 'Date Given', 'required|trim|callback__valid_date');
        $this->form_validation->set_rules('provided_by', 'Provided By', 'trim|max_length[150]');
        $this->form_validation->set_rules('follow_up_date', 'Follow-up Date', 'trim|callback__valid_date');
        $this->form_validation->set_rules('notes', 'Notes', 'trim|max_length[2000]');
        $this->form_validation->set_rules('case_status', 'Case Status', 'trim|in_list[' . implode(',', Resident_malnourished_model::CASE_STATUS_OPTIONS) . ']');

        if ($this->form_validation->run() === true) {
            $type = $this->input->post('intervention_type');
            if ($type === 'Other') {
                $type = 'Other: ' . trim((string) $this->input->post('intervention_other'));
            }
            $this->resident_malnourished_model->add_intervention([
                'malnourished_id' => $case->id,
                'intervention_type' => $type,
                'intervention_date' => $this->input->post('intervention_date'),
                'provided_by' => $this->text('provided_by'),
                'follow_up_date' => $this->text('follow_up_date'),
                'notes' => $this->text('notes'),
                'created_by' => $this->current_user->id,
            ]);

            $status = $this->input->post('case_status');
            if ($status && $status !== $case->case_status) {
                $this->resident_malnourished_model->update($case->id, ['case_status' => $status]);
            }

            $this->session->set_flashdata('success', 'Intervention recorded.');
            redirect('malnourished_child/interventions/' . $case->id);
        }

        $this->data['page_title'] = 'Interventions';
        $this->data['case'] = $case;
        $this->data['interventions'] = $this->resident_malnourished_model->get_interventions($case->id);
        $this->data['recommended'] = Resident_malnourished_model::recommended_interventions($case);

        $this->load->view('templates/header', $this->data);
        $this->load->view('malnourished_child/interventions', $this->data);
        $this->load->view('templates/footer');
    }

    public function delete_intervention($intervention_id)
    {
        $intervention = $this->resident_malnourished_model->get_intervention($intervention_id);
        if (!$intervention) {
            show_404();
        }
        $this->get_case_or_404($intervention->malnourished_id);
        $this->resident_malnourished_model->delete_intervention($intervention_id);
        $this->session->set_flashdata('success', 'Intervention removed.');
        redirect('malnourished_child/interventions/' . $intervention->malnourished_id);
    }

    /* ---------------------------------------------------------------- helpers */

    private function list_scope()
    {
        return [
            'restricted_barangay_id' => $this->restricted_barangay_id,
            'restricted_municipality_id' => $this->restricted_municipality_id,
            'region_id' => $this->input->get('region_id'),
            'province_id' => $this->input->get('province_id'),
            'municipality_id' => $this->input->get('municipality_id'),
            'barangay_id' => $this->input->get('barangay_id'),
            'case_status' => $this->input->get('case_status'),
            'date_from' => $this->input->get('date_from'),
            'date_to' => $this->input->get('date_to'),
        ];
    }

    /** Whether the viewer's area scope covers this barangay. */
    private function can_access_barangay($barangay_id, $municipality_id)
    {
        if ($this->restricted_barangay_id !== null && (int) $barangay_id !== (int) $this->restricted_barangay_id) {
            return false;
        }
        if ($this->restricted_municipality_id !== null && (int) $municipality_id !== (int) $this->restricted_municipality_id) {
            return false;
        }
        return true;
    }

    private function get_case_or_404($id)
    {
        $case = $this->resident_malnourished_model->get_by_id($id);
        if (!$case) {
            show_404();
        }
        if (!$this->can_access_barangay($case->barangay_id, $case->municipality_id)) {
            show_error('You are not authorized to access this page.', 403, 'Access Denied');
        }
        return $case;
    }

    /** The existing resident picked on the form (resident_id), if any and if the viewer may use it. */
    private function posted_linked_resident()
    {
        $resident_id = (int) $this->input->post('resident_id');
        if (!$resident_id) {
            return null;
        }
        $resident = $this->resident_model->get_by_id($resident_id);
        if (!$resident || $resident->archive) {
            return null;
        }
        $barangay = $this->barangay_model->get_by_id($resident->barangay_id);
        if (!$barangay || !$this->can_access_barangay($resident->barangay_id, $barangay->municipality_id)) {
            return null;
        }
        $resident->barangay_name = $barangay->name;
        $resident->household = $this->resident_household_model->get_by_resident($resident_id);
        $resident->contact = $this->resident_contact_model->get_by_resident($resident_id);
        return $resident;
    }

    /** Region/province/municipality/barangay pickers, locked to the viewer's scope (as on Add Resident). */
    private function load_location_options()
    {
        $this->data['regions'] = [];
        $this->data['provinces'] = [];
        $this->data['municipalities'] = [];
        $this->data['barangays'] = [];
        $this->data['locked_municipality'] = null;
        $this->data['locked_barangay'] = null;

        if ($this->restricted_barangay_id !== null) {
            if (!$this->restricted_barangay_id) {
                $this->session->set_flashdata('error', 'No barangay is assigned to your account. Contact your Super Admin.');
                redirect('malnourished_child');
            }
            $this->data['locked_barangay'] = $this->barangay_model->get_by_id($this->restricted_barangay_id);
        } elseif ($this->restricted_municipality_id !== null) {
            if (!$this->restricted_municipality_id) {
                $this->session->set_flashdata('error', 'No active municipality is configured. Contact your Super Admin.');
                redirect('malnourished_child');
            }
            $this->data['locked_municipality'] = $this->municipality_model->get_by_id($this->restricted_municipality_id);
            $this->data['barangays'] = $this->barangay_model->get_by_municipality($this->restricted_municipality_id);
        } else {
            $this->data['regions'] = $this->region_model->get_all();
            if ($this->input->post('region_id')) {
                $this->data['provinces'] = $this->province_model->get_by_region($this->input->post('region_id'));
            }
            if ($this->input->post('province_id')) {
                $this->data['municipalities'] = $this->municipality_model->get_by_province($this->input->post('province_id'));
            }
            if ($this->input->post('municipality_id')) {
                $this->data['barangays'] = $this->barangay_model->get_by_municipality($this->input->post('municipality_id'));
            }
        }
    }

    /** @param bool $new_child true when the child is being created as a new resident (identity + location required) */
    private function set_validation_rules($new_child)
    {
        if ($new_child) {
            $this->form_validation->set_rules('last_name', 'Last Name', 'required|trim|max_length[100]');
            $this->form_validation->set_rules('first_name', 'First Name', 'required|trim|max_length[100]');
            $this->form_validation->set_rules('middle_name', 'Middle Name', 'trim|max_length[100]');
            $this->form_validation->set_rules('suffix', 'Suffix', 'trim|max_length[20]');
            $this->form_validation->set_rules('sex', 'Sex', 'required|trim|in_list[Male,Female]');
            $this->form_validation->set_rules('birthdate', 'Birthdate', 'required|trim|callback__valid_birthdate');

            if ($this->restricted_barangay_id === null) {
                $this->form_validation->set_rules('barangay_id', 'Barangay', 'required|trim|numeric|callback__barangay_in_scope');
                if ($this->restricted_municipality_id === null) {
                    $this->form_validation->set_rules('region_id', 'Region', 'required|trim|numeric');
                    $this->form_validation->set_rules('province_id', 'Province', 'required|trim|numeric');
                    $this->form_validation->set_rules('municipality_id', 'Municipality', 'required|trim|numeric');
                }
            }
        }

        // Household Information (same limits as the resident form).
        $this->form_validation->set_rules('type_of_resident', 'Type of Resident', 'trim|in_list[' . implode(',', Resident_household_model::TYPE_OF_RESIDENT_OPTIONS) . ']');
        $this->form_validation->set_rules('household_no', 'Household No.', 'trim|max_length[30]');
        $this->form_validation->set_rules('relationship_to_head', 'Relationship to Head', 'trim');
        $this->form_validation->set_rules('ordinal_position', 'Ord. Position', 'trim|is_natural_no_zero|less_than[100]');
        $this->form_validation->set_rules('purok_sitio', 'Purok/Sitio', 'trim|max_length[100]');
        $this->form_validation->set_rules('address_line', 'Address', 'trim|max_length[150]');
        $this->form_validation->set_rules('contact_number', 'Contact Number', 'trim|max_length[20]');
        $this->form_validation->set_rules('latitude', 'Household Latitude', 'trim|decimal');
        $this->form_validation->set_rules('longitude', 'Household Longitude', 'trim|decimal');
        $this->form_validation->set_rules('other_illness', 'Other Illness', 'trim|max_length[150]');
        $this->form_validation->set_rules('child_newborn_screening_result', 'Newborn Screening Result', 'trim|max_length[255]');
        $this->form_validation->set_rules('env_toilet_other', 'Toilet Facility (Others)', 'trim|max_length[100]');
        $this->form_validation->set_rules('env_vehicle_other', 'Vehicle (Others)', 'trim|max_length[100]');
        $this->form_validation->set_rules('env_pets_dogs', 'No. of Dogs', 'trim|is_natural');
        $this->form_validation->set_rules('env_pets_cats', 'No. of Cats', 'trim|is_natural');
        $this->form_validation->set_rules('env_date_accomplished', 'Date Accomplished', 'trim|callback__valid_date');
        $this->form_validation->set_rules('env_remarks', 'Household Environment Remarks', 'trim|max_length[255]');
        $this->form_validation->set_rules('mother_caregiver', 'Mother / Caregiver', 'trim|max_length[150]');
        $this->form_validation->set_rules('date_measured', 'Date Measured', 'required|trim|callback__valid_date');
        $this->form_validation->set_rules('weight_kg', 'Weight (kg)', 'trim|numeric|greater_than[0]|less_than[100]');
        $this->form_validation->set_rules('height_cm', 'Height (cm)', 'trim|numeric|greater_than[0]|less_than[200]');
        $this->form_validation->set_rules('muac_cm', 'MUAC (cm)', 'trim|numeric|greater_than[0]|less_than[40]');
        $this->form_validation->set_rules('nutritional_status_weight_age', 'Weight-for-Age', 'trim|in_list[' . implode(',', Resident_malnourished_model::WEIGHT_AGE_OPTIONS) . ']|callback__has_malnutrition_finding');
        $this->form_validation->set_rules('nutritional_status_height_age', 'Height-for-Age', 'trim|in_list[' . implode(',', Resident_malnourished_model::HEIGHT_AGE_OPTIONS) . ']');
        $this->form_validation->set_rules('nutritional_status_weight_height', 'Weight-for-Height', 'trim|in_list[' . implode(',', Resident_malnourished_model::WEIGHT_HEIGHT_OPTIONS) . ']');
        $this->form_validation->set_rules('case_status', 'Case Status', 'required|trim|in_list[' . implode(',', Resident_malnourished_model::CASE_STATUS_OPTIONS) . ']');
        $this->form_validation->set_rules('remarks', 'Remarks', 'trim|max_length[2000]');
    }

    public function _valid_date($value)
    {
        if ($value === null || $value === '') {
            return true;
        }
        $d = DateTime::createFromFormat('Y-m-d', $value);
        if (!$d || $d->format('Y-m-d') !== $value) {
            $this->form_validation->set_message('_valid_date', 'The {field} field must be a valid date.');
            return false;
        }
        return true;
    }

    public function _valid_birthdate($value)
    {
        if (!$this->_valid_date($value)) {
            $this->form_validation->set_message('_valid_birthdate', 'The {field} field must be a valid date.');
            return false;
        }
        if ($value > date('Y-m-d')) {
            $this->form_validation->set_message('_valid_birthdate', 'The {field} cannot be in the future.');
            return false;
        }
        return true;
    }

    public function _barangay_in_scope($barangay_id)
    {
        $barangay = $this->barangay_model->get_by_id($barangay_id);
        if (!$barangay || !$this->can_access_barangay($barangay->id, $barangay->municipality_id)) {
            $this->form_validation->set_message('_barangay_in_scope', 'Select a barangay you are allowed to encode for.');
            return false;
        }
        return true;
    }

    /** At least one finding must mark the child as malnourished -- a non-Normal status, MUAC below 12.5 cm, or edema. */
    public function _has_malnutrition_finding()
    {
        $malnourished = Resident_household_model::malnourished_statuses();
        foreach (['nutritional_status_weight_age', 'nutritional_status_height_age', 'nutritional_status_weight_height'] as $field) {
            if (in_array($this->input->post($field), $malnourished[$field], true)) {
                return true;
            }
        }
        $muac = $this->input->post('muac_cm');
        if (is_numeric($muac) && (float) $muac < 12.5) {
            return true;
        }
        if ($this->input->post('has_edema')) {
            return true;
        }
        $this->form_validation->set_message('_has_malnutrition_finding', 'Record at least one malnutrition finding: a non-Normal nutritional status, a MUAC below 12.5 cm, or edema.');
        return false;
    }

    private function text($field)
    {
        $value = trim((string) $this->input->post($field));
        return $value !== '' ? $value : null;
    }

    private function collect_case_fields($birthdate)
    {
        $in_list = fn ($field, array $options) => in_array($this->input->post($field), $options, true) ? $this->input->post($field) : null;
        $date_measured = $this->input->post('date_measured');

        return [
            'mother_caregiver' => $this->text('mother_caregiver'),
            'date_measured' => $date_measured,
            'age_in_months' => Resident_malnourished_model::age_in_months($birthdate, $date_measured),
            'weight_kg' => $this->text('weight_kg'),
            'height_cm' => $this->text('height_cm'),
            'muac_cm' => $this->text('muac_cm'),
            'has_edema' => $this->input->post('has_edema') ? 1 : 0,
            'nutritional_status_weight_age' => $in_list('nutritional_status_weight_age', Resident_malnourished_model::WEIGHT_AGE_OPTIONS),
            'nutritional_status_height_age' => $in_list('nutritional_status_height_age', Resident_malnourished_model::HEIGHT_AGE_OPTIONS),
            'nutritional_status_weight_height' => $in_list('nutritional_status_weight_height', Resident_malnourished_model::WEIGHT_HEIGHT_OPTIONS),
            'case_status' => $in_list('case_status', Resident_malnourished_model::CASE_STATUS_OPTIONS) ?? 'Active',
            'remarks' => $this->text('remarks'),
        ];
    }

    /** Creates the child as a resident with just the Add Resident fields a child needs. */
    private function create_child_resident($barangay_id)
    {
        $resident_id = $this->resident_model->create([
            'barangay_id' => $barangay_id,
            'resident_no' => $this->resident_model->generate_resident_no($barangay_id),
            'last_name' => trim((string) $this->input->post('last_name')),
            'first_name' => trim((string) $this->input->post('first_name')),
            'middle_name' => $this->text('middle_name'),
            'suffix' => $this->text('suffix'),
            'sex' => $this->input->post('sex'),
            'birthdate' => $this->input->post('birthdate'),
            'created_by' => $this->current_user->id,
        ]);
        $this->resident_personal_model->save($resident_id, ['civil_status' => 'Single', 'citizenship' => 'Filipino']);
        $this->save_household_details($resident_id, $barangay_id, true);

        return $resident_id;
    }

    /**
     * Writes the Household Information card onto the child's resident record
     * (resident_contact + resident_household). Only the columns the card shows are
     * touched, so the resident form's other household fields (WRA, adult, senior...)
     * keep their values. The card is pre-filled from the record, so saving it as-is
     * leaves the record unchanged.
     */
    private function save_household_details($resident_id, $barangay_id, $is_new = false)
    {
        $this->resident_contact_model->save($resident_id, [
            'purok_sitio' => $this->text('purok_sitio'),
            'address_line' => $this->text('address_line'),
            'contact_number' => $this->text('contact_number'),
        ]);

        $household = $this->collect_household_fields();
        if ($is_new && $household['relationship_to_head'] === null) {
            $household['relationship_to_head'] = $this->input->post('sex') === 'Female' ? 'Daughter' : 'Son';
        }
        $this->resident_household_model->save($resident_id, $household, $barangay_id);
    }

    /** The Household Information card's fields, mapped as Residents::collect_household_fields() maps them. */
    private function collect_household_fields()
    {
        $int = fn ($field) => trim((string) $this->input->post($field)) !== '' ? (int) $this->input->post($field) : null;
        $in_list = fn ($field, array $options) => in_array($this->input->post($field), $options, true) ? $this->input->post($field) : null;
        $flag = fn ($field) => $this->input->post($field) ? 1 : 0;

        return [
            'type_of_resident' => $in_list('type_of_resident', Resident_household_model::TYPE_OF_RESIDENT_OPTIONS),
            'household_no' => $this->text('household_no'),
            'latitude' => $this->text('latitude'),
            'longitude' => $this->text('longitude'),
            'relationship_to_head' => $in_list('relationship_to_head', Resident_household_model::RELATIONSHIP_OPTIONS),
            'ordinal_position' => $int('ordinal_position'),
            'is_surveyed' => $flag('is_surveyed'),
            'has_hypertension' => $flag('has_hypertension'),
            'has_diabetes' => $flag('has_diabetes'),
            'has_asthma' => $flag('has_asthma'),
            'other_illness' => $this->text('other_illness'),
            'school_level' => $in_list('school_level', Resident_household_model::SCHOOL_LEVEL_OPTIONS),
            'school_type' => $in_list('school_type', Resident_household_model::SCHOOL_TYPE_OPTIONS),
            'school_weighed' => $flag('school_weighed'),
            'school_nutritional_status' => $in_list('school_nutritional_status', Resident_household_model::SCHOOL_NUTRITIONAL_STATUS_OPTIONS),
            'child_immunization_status' => $in_list('child_immunization_status', Resident_household_model::CHILD_IMMUNIZATION_STATUS_OPTIONS),
            'child_newborn_screening' => $in_list('child_newborn_screening', ['Yes', 'No']),
            'child_newborn_screening_result' => $this->input->post('child_newborn_screening') === 'Yes' ? $this->text('child_newborn_screening_result') : null,
            'child_infant_feeding' => $in_list('child_infant_feeding', Resident_household_model::CHILD_INFANT_FEEDING_OPTIONS),
            'child_complementary_feeding' => $in_list('child_complementary_feeding', Resident_household_model::CHILD_COMPLEMENTARY_FEEDING_OPTIONS),
            'child_mns_deworming' => $flag('child_mns_deworming'),
            'child_mns_vit_a' => $flag('child_mns_vit_a'),
            'child_mns_micronutrient_powder' => $flag('child_mns_micronutrient_powder'),
            'child_mns_ferrous_sulfate' => $flag('child_mns_ferrous_sulfate'),
            'child_mns_multivitamins' => $flag('child_mns_multivitamins'),
            'env_toilet_type' => $in_list('env_toilet_type', Resident_household_model::ENV_TOILET_TYPE_OPTIONS),
            'env_toilet_other' => $this->input->post('env_toilet_type') === 'Others' ? $this->text('env_toilet_other') : null,
            'env_water_source' => $in_list('env_water_source', Resident_household_model::ENV_WATER_SOURCE_OPTIONS),
            'env_drink_rainwater' => $flag('env_drink_rainwater'),
            'env_drink_well' => $flag('env_drink_well'),
            'env_drink_water_truck' => $flag('env_drink_water_truck'),
            'env_drink_faucet' => $flag('env_drink_faucet'),
            'env_drink_refilling_station' => $flag('env_drink_refilling_station'),
            'env_drink_bottled' => $flag('env_drink_bottled'),
            'env_electricity' => $in_list('env_electricity', Resident_household_model::ENV_OWNER_SHARER_OPTIONS),
            'env_vehicle_tricycle' => $flag('env_vehicle_tricycle'),
            'env_vehicle_four_wheels' => $flag('env_vehicle_four_wheels'),
            'env_vehicle_motorcycle' => $flag('env_vehicle_motorcycle'),
            'env_vehicle_other' => $this->text('env_vehicle_other'),
            'env_house_ownership' => $in_list('env_house_ownership', Resident_household_model::ENV_OWNER_SHARER_OPTIONS),
            'env_house_type' => $in_list('env_house_type', Resident_household_model::ENV_HOUSE_TYPE_OPTIONS),
            'env_lot_occupancy' => $in_list('env_lot_occupancy', Resident_household_model::ENV_LOT_OCCUPANCY_OPTIONS),
            'env_food_vegetable_garden' => $flag('env_food_vegetable_garden'),
            'env_food_poultry_livestock' => $flag('env_food_poultry_livestock'),
            'env_food_fishpond' => $flag('env_food_fishpond'),
            'env_pets_dogs' => $int('env_pets_dogs'),
            'env_pets_cats' => $int('env_pets_cats'),
            'env_uses_iodized_salt' => $flag('env_uses_iodized_salt'),
            'env_sells_iodized_salt' => $flag('env_sells_iodized_salt'),
            'env_uses_ifr' => $flag('env_uses_ifr'),
            'env_sffp' => $flag('env_sffp'),
            'env_uvf' => $flag('env_uvf'),
            'env_uvo' => $flag('env_uvo'),
            'env_date_accomplished' => $this->text('env_date_accomplished'),
            'env_remarks' => $this->text('env_remarks'),
        ];
    }

    private function status_badges($row)
    {
        $out = [];
        $labels = [
            'nutritional_status_weight_age' => 'WFA',
            'nutritional_status_height_age' => 'HFA',
            'nutritional_status_weight_height' => 'WFH',
        ];
        foreach ($labels as $column => $short) {
            $value = $row->{$column};
            if (!$value) {
                continue;
            }
            $severe = strpos($value, 'Severely') === 0 || $value === 'Obese';
            $normal = in_array($value, Resident_household_model::NORMAL_NUTRITIONAL_STATUSES, true);
            $class = $normal ? 'bg-light text-dark border' : ($severe ? 'bg-danger' : 'bg-warning text-dark');
            $out[] = '<span class="badge ' . $class . '" title="' . $short . '">' . $short . ': ' . html_escape($value) . '</span>';
        }
        if ($row->muac_cm !== null && (float) $row->muac_cm < 12.5) {
            $out[] = '<span class="badge ' . ((float) $row->muac_cm < 11.5 ? 'bg-danger' : 'bg-warning text-dark') . '">MUAC: ' . html_escape($row->muac_cm) . ' cm</span>';
        }
        if ($row->has_edema) {
            $out[] = '<span class="badge bg-danger">Edema</span>';
        }
        return '<div class="d-flex flex-wrap gap-1">' . implode('', $out) . '</div>';
    }

    private function case_status_badge($status)
    {
        $classes = [
            'Active' => 'bg-primary',
            'Recovered' => 'bg-success',
            'Transferred' => 'bg-info text-dark',
            'Defaulted' => 'bg-warning text-dark',
            'Deceased' => 'bg-dark',
        ];
        return '<span class="badge ' . ($classes[$status] ?? 'bg-secondary') . '">' . html_escape($status) . '</span>';
    }
}
