<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Malnourished-child cases (resident_malnourished) and the interventions given
 * to each (resident_malnourished_interventions). See sql/029_resident_malnourished.sql.
 */
class Resident_malnourished_model extends CI_Model
{
    protected $table = 'resident_malnourished';
    protected $interventions_table = 'resident_malnourished_interventions';

    const WEIGHT_AGE_OPTIONS = Resident_household_model::NUTRITIONAL_STATUS_WEIGHT_AGE_OPTIONS;
    const HEIGHT_AGE_OPTIONS = Resident_household_model::NUTRITIONAL_STATUS_HEIGHT_AGE_OPTIONS;
    const WEIGHT_HEIGHT_OPTIONS = Resident_household_model::NUTRITIONAL_STATUS_WEIGHT_HEIGHT_OPTIONS;
    const CASE_STATUS_OPTIONS = ['Active', 'Recovered', 'Transferred', 'Defaulted', 'Deceased'];

    const INTERVENTION_TYPE_OPTIONS = [
        'Referral to RHU / Outpatient Therapeutic Care (OTC)',
        'Referral to Hospital / Inpatient Therapeutic Care (ITC)',
        'Ready-to-Use Therapeutic Food (RUTF)',
        'Ready-to-Use Supplementary Food (RUSF)',
        'Supplementary Feeding Program',
        'Nutrition Counseling (IYCF)',
        'Micronutrient Powder',
        'Vitamin A Supplementation',
        'Iron Supplementation',
        'Deworming',
        'Home Visit',
        'Growth Monitoring / Re-weighing',
        'Diet & Physical Activity Counseling',
        'Other',
    ];

    /**
     * What should be done for a case, from its assessment: each entry is
     * [intervention type, why]. Follows the PIMAM / OPT Plus guidance -- SAM
     * (severe wasting, MUAC < 11.5 cm, or edema) is referred for therapeutic
     * care, MAM gets supplementary feeding, underweight/stunting gets feeding
     * and IYCF/micronutrient support, over-nutrition gets diet counseling.
     */
    public static function recommended_interventions($case)
    {
        $wfh = $case->nutritional_status_weight_height ?? null;
        $wfa = $case->nutritional_status_weight_age ?? null;
        $hfa = $case->nutritional_status_height_age ?? null;
        $muac = ($case->muac_cm ?? null) !== null ? (float) $case->muac_cm : null;
        $months = ($case->age_in_months ?? null) !== null ? (int) $case->age_in_months : null;

        $recs = [];
        $add = function ($type, $reason) use (&$recs) {
            if (!isset($recs[$type])) {
                $recs[$type] = $reason;
            }
        };

        $is_sam = $wfh === 'Severely Wasted' || ($muac !== null && $muac < 11.5) || !empty($case->has_edema);
        $is_mam = !$is_sam && ($wfh === 'Wasted' || ($muac !== null && $muac >= 11.5 && $muac < 12.5));

        if ($is_sam) {
            $reason = 'Severe acute malnutrition (SAM)';
            if (!empty($case->has_edema)) {
                $add('Referral to Hospital / Inpatient Therapeutic Care (ITC)', 'Edema present -- check for medical complications');
            }
            $add('Referral to RHU / Outpatient Therapeutic Care (OTC)', $reason);
            $add('Ready-to-Use Therapeutic Food (RUTF)', $reason);
        }
        if ($is_mam) {
            $add('Ready-to-Use Supplementary Food (RUSF)', 'Moderate acute malnutrition (MAM)');
            $add('Supplementary Feeding Program', 'Moderate acute malnutrition (MAM)');
        }
        if (in_array($wfa, ['Severely Underweight', 'Underweight'], true)) {
            $add('Supplementary Feeding Program', $wfa . ' (weight-for-age)');
            $add('Nutrition Counseling (IYCF)', $wfa . ' (weight-for-age)');
        }
        if (in_array($hfa, ['Severely Stunted', 'Stunted'], true)) {
            $add('Nutrition Counseling (IYCF)', $hfa . ' (height-for-age)');
            $add('Micronutrient Powder', $hfa . ' (height-for-age)');
        }
        if (in_array($wfh, ['Overweight', 'Obese'], true) || $wfa === 'Overweight') {
            $add('Diet & Physical Activity Counseling', 'Over-nutrition (' . ($wfh ?: $wfa) . ')');
        }

        if ($recs) {
            if ($months === null || ($months >= 6 && $months <= 59)) {
                $add('Vitamin A Supplementation', 'Routine for children 6-59 months');
            }
            if ($months === null || $months >= 12) {
                $add('Deworming', 'Routine for children 12 months and older');
            }
            $add('Home Visit', 'Follow up the child at home');
            $add('Growth Monitoring / Re-weighing', 'Re-weigh monthly until recovered');
        }

        $out = [];
        foreach ($recs as $type => $reason) {
            $out[] = ['type' => $type, 'reason' => $reason];
        }
        return $out;
    }

    /** Full months between a birthdate and a date (Y-m-d). */
    public static function age_in_months($birthdate, $on_date)
    {
        if (!$birthdate || !$on_date) {
            return null;
        }
        $diff = (new DateTime($birthdate))->diff(new DateTime($on_date));
        return $diff->invert ? 0 : $diff->y * 12 + $diff->m;
    }

    /** One case with its child's resident details and area names. */
    public function get_by_id($id)
    {
        return $this->db->select("{$this->table}.*, residents.resident_no, residents.last_name, residents.first_name,
                residents.middle_name, residents.suffix, residents.sex, residents.birthdate, residents.barangay_id,
                address_barangay.name AS barangay_name, address_barangay.municipality_id,
                resident_household.household_no, resident_contact.purok_sitio, resident_contact.contact_number")
            ->from($this->table)
            ->join('residents', 'residents.id = ' . $this->table . '.resident_id')
            ->join('address_barangay', 'address_barangay.id = residents.barangay_id')
            ->join('resident_household', 'resident_household.resident_id = residents.id', 'left')
            ->join('resident_contact', 'resident_contact.resident_id = residents.id', 'left')
            ->where($this->table . '.id', $id)
            ->where($this->table . '.archive', 0)
            ->get()->row();
    }

    /** An open (Active) case for a resident, if any -- used to stop duplicate cases. */
    public function get_active_by_resident($resident_id, $exclude_id = null)
    {
        $this->db->where('resident_id', $resident_id)->where('case_status', 'Active')->where('archive', 0);
        if ($exclude_id) {
            $this->db->where('id !=', $exclude_id);
        }
        return $this->db->get($this->table)->row();
    }

    public function create(array $data)
    {
        $data['created_at'] = date('Y-m-d H:i:s');
        $this->db->insert($this->table, $data);
        return $this->db->insert_id();
    }

    public function update($id, array $data)
    {
        $data['updated_at'] = date('Y-m-d H:i:s');
        return $this->db->where('id', $id)->update($this->table, $data);
    }

    public function archive($id)
    {
        return $this->db->where('id', $id)->update($this->table, ['archive' => 1, 'updated_at' => date('Y-m-d H:i:s')]);
    }

    public function get_interventions($malnourished_id)
    {
        return $this->db->select("{$this->interventions_table}.*, CONCAT(users.first_name, ' ', users.last_name) AS encoded_by", false)
            ->from($this->interventions_table)
            ->join('users', 'users.id = ' . $this->interventions_table . '.created_by', 'left')
            ->where('malnourished_id', $malnourished_id)
            ->order_by('intervention_date', 'DESC')
            ->order_by($this->interventions_table . '.id', 'DESC')
            ->get()->result();
    }

    public function get_intervention($id)
    {
        return $this->db->where('id', $id)->get($this->interventions_table)->row();
    }

    public function add_intervention(array $data)
    {
        $data['created_at'] = date('Y-m-d H:i:s');
        $this->db->insert($this->interventions_table, $data);
        return $this->db->insert_id();
    }

    public function delete_intervention($id)
    {
        return $this->db->where('id', $id)->delete($this->interventions_table);
    }

    /**
     * Applies the shared FROM/JOIN/WHERE for the list and the export: non-archived
     * cases of non-archived residents, held to the viewer's area scope, then
     * narrowed to the filters picked on screen.
     *
     * $scope keys: restricted_barangay_id, restricted_municipality_id, region_id,
     * province_id, municipality_id, barangay_id, case_status.
     */
    public function apply_list_query($db, array $scope)
    {
        $db->from($this->table)
            ->join('residents', 'residents.id = ' . $this->table . '.resident_id')
            ->join('resident_household', 'resident_household.resident_id = residents.id', 'left')
            ->join('resident_contact', 'resident_contact.resident_id = residents.id', 'left')
            ->join('address_barangay', 'address_barangay.id = residents.barangay_id')
            ->join('address_municipality', 'address_municipality.id = address_barangay.municipality_id')
            ->join('address_province', 'address_province.id = address_municipality.province_id')
            ->join('address_region', 'address_region.id = address_province.region_id')
            ->where($this->table . '.archive', 0)
            ->where('residents.archive', 0);

        $restricted_barangay_id = $scope['restricted_barangay_id'] ?? null;
        $restricted_municipality_id = $scope['restricted_municipality_id'] ?? null;
        $barangay_id = $scope['barangay_id'] ?? null;

        if ($restricted_barangay_id !== null) {
            $db->where('residents.barangay_id', $restricted_barangay_id);
        } elseif ($restricted_municipality_id !== null) {
            $db->where('address_barangay.municipality_id', $restricted_municipality_id);
            if ($barangay_id) {
                $db->where('residents.barangay_id', $barangay_id);
            }
        } elseif ($barangay_id) {
            $db->where('residents.barangay_id', $barangay_id);
        } elseif (!empty($scope['municipality_id'])) {
            $db->where('address_barangay.municipality_id', $scope['municipality_id']);
        } elseif (!empty($scope['province_id'])) {
            $db->where('address_municipality.province_id', $scope['province_id']);
        } elseif (!empty($scope['region_id'])) {
            $db->where('address_province.region_id', $scope['region_id']);
        }

        if (!empty($scope['case_status']) && in_array($scope['case_status'], self::CASE_STATUS_OPTIONS, true)) {
            $db->where($this->table . '.case_status', $scope['case_status']);
        }

        if (!empty($scope['date_from']) && self::is_date($scope['date_from'])) {
            $db->where($this->table . '.date_measured >=', $scope['date_from']);
        }
        if (!empty($scope['date_to']) && self::is_date($scope['date_to'])) {
            $db->where($this->table . '.date_measured <=', $scope['date_to']);
        }
    }

    /** True only for a Y-m-d string that is a real calendar date. */
    public static function is_date($value)
    {
        $d = DateTime::createFromFormat('Y-m-d', (string) $value);
        return $d && $d->format('Y-m-d') === (string) $value;
    }

    /** Select list shared by the datatable and the export. */
    public static function list_select()
    {
        return "resident_malnourished.*, residents.resident_no, residents.last_name, residents.first_name,
            residents.middle_name, residents.suffix, residents.sex, residents.birthdate,
            CONCAT(residents.last_name, ', ', residents.first_name, ' ', COALESCE(residents.middle_name, '')) AS full_name,
            resident_household.household_no, resident_contact.purok_sitio, resident_contact.contact_number,
            address_region.name AS region_name, address_province.name AS province_name,
            address_municipality.name AS municipality_name, address_barangay.name AS barangay_name,
            (SELECT COUNT(*) FROM resident_malnourished_interventions rmi WHERE rmi.malnourished_id = resident_malnourished.id) AS intervention_count,
            (SELECT GROUP_CONCAT(CONCAT(DATE_FORMAT(rmi.intervention_date, '%Y-%m-%d'), ' - ', rmi.intervention_type) ORDER BY rmi.intervention_date SEPARATOR '; ')
                FROM resident_malnourished_interventions rmi WHERE rmi.malnourished_id = resident_malnourished.id) AS interventions_given";
    }

    // ---------------------------------------------------------------------
    // Dashboard aggregates.
    //
    // Every one of these runs through apply_list_query(), so the dashboard is
    // held to exactly the same area scope and filters as the list and the
    // export -- a figure on the dashboard always matches the rows behind it.
    // ---------------------------------------------------------------------

    /**
     * SQL that is true for a severe acute malnutrition (SAM) case, matching
     * recommended_interventions(): severe wasting, MUAC < 11.5 cm, or edema.
     */
    const SAM_SQL = "(resident_malnourished.nutritional_status_weight_height = 'Severely Wasted'
        OR resident_malnourished.muac_cm < 11.5
        OR resident_malnourished.has_edema = 1)";

    /** SQL that is true for moderate acute malnutrition (MAM) -- wasting short of SAM. */
    const MAM_SQL = "(NOT " . self::SAM_SQL . " AND (resident_malnourished.nutritional_status_weight_height = 'Wasted'
        OR (resident_malnourished.muac_cm >= 11.5 AND resident_malnourished.muac_cm < 12.5)))";

    /** Age bands in months, as [label, low, high] with high = null for open-ended. */
    const AGE_BANDS = [
        ['0-5 mos', 0, 5],
        ['6-11 mos', 6, 11],
        ['12-23 mos', 12, 23],
        ['24-35 mos', 24, 35],
        ['36-47 mos', 36, 47],
        ['48-59 mos', 48, 59],
        ['60+ mos', 60, null],
    ];

    /** Starts an aggregate query over the cases in scope. */
    private function scoped($scope)
    {
        $this->apply_list_query($this->db, $scope);
        return $this->db;
    }

    /**
     * The headline counts: one row of totals for every case in scope.
     *
     * with_intervention / without_intervention split the cases by whether any
     * intervention has been logged, so "no intervention yet" is actionable.
     */
    public function get_summary(array $scope)
    {
        $sam = self::SAM_SQL;
        $mam = self::MAM_SQL;
        $this->db->select("COUNT(*) AS total_cases,
            SUM(resident_malnourished.case_status = 'Active') AS active_cases,
            SUM(resident_malnourished.case_status = 'Recovered') AS recovered_cases,
            SUM($sam) AS sam_cases,
            SUM($mam) AS mam_cases,
            SUM(resident_malnourished.has_edema = 1) AS edema_cases,
            SUM(resident_malnourished.muac_cm IS NOT NULL AND resident_malnourished.muac_cm < 11.5) AS muac_red_cases,
            SUM(resident_malnourished.nutritional_status_weight_age IN ('Severely Underweight','Underweight')) AS underweight_cases,
            SUM(resident_malnourished.nutritional_status_height_age IN ('Severely Stunted','Stunted')) AS stunted_cases,
            SUM(resident_malnourished.nutritional_status_weight_height IN ('Overweight','Obese')
                OR resident_malnourished.nutritional_status_weight_age = 'Overweight') AS overnutrition_cases,
            SUM(EXISTS (SELECT 1 FROM resident_malnourished_interventions rmi
                WHERE rmi.malnourished_id = resident_malnourished.id)) AS with_intervention,
            SUM(NOT EXISTS (SELECT 1 FROM resident_malnourished_interventions rmi
                WHERE rmi.malnourished_id = resident_malnourished.id)) AS without_intervention,
            SUM(resident_malnourished.case_status = 'Active' AND $sam AND NOT EXISTS (
                SELECT 1 FROM resident_malnourished_interventions rmi
                WHERE rmi.malnourished_id = resident_malnourished.id)) AS sam_untreated,
            COUNT(DISTINCT residents.barangay_id) AS barangays_with_cases,
            MAX(resident_malnourished.date_measured) AS last_measured", false);
        $row = $this->scoped($scope)->get()->row();

        // COUNT/SUM come back as strings, and SUM() is null when no rows match.
        $out = [];
        foreach ((array) $row as $key => $value) {
            $out[$key] = $key === 'last_measured' ? $value : (int) $value;
        }
        return (object) $out;
    }

    /**
     * Case counts for one column, in the order the option list gives, with the
     * options that nobody matched included at zero so the chart keeps a stable
     * set of bars whatever the filters are.
     *
     * @return array of {label, value}
     */
    public function count_by_option(array $scope, $column, array $options)
    {
        $this->db->select($this->table . '.' . $column . ' AS label, COUNT(*) AS value')
            ->group_by($this->table . '.' . $column);

        $counts = [];
        foreach ($this->scoped($scope)->get()->result() as $row) {
            $counts[(string) $row->label] = (int) $row->value;
        }

        $out = [];
        foreach ($options as $option) {
            $out[] = (object) ['label' => $option, 'value' => $counts[$option] ?? 0];
        }
        return $out;
    }

    /** Cases per barangay, biggest first. */
    public function count_by_barangay(array $scope, $limit = 10)
    {
        $this->db->select('address_barangay.name AS label, COUNT(*) AS value')
            ->group_by('address_barangay.id')
            ->order_by('value', 'DESC')
            ->order_by('address_barangay.name', 'ASC')
            ->limit($limit);
        return array_map(
            fn ($r) => (object) ['label' => $r->label, 'value' => (int) $r->value],
            $this->scoped($scope)->get()->result()
        );
    }

    /** Cases per age band, every band present even at zero. */
    public function count_by_age_band(array $scope)
    {
        $cases = [];
        foreach (self::AGE_BANDS as $i => [$label, $low, $high]) {
            $cases[] = $high === null
                ? "WHEN resident_malnourished.age_in_months >= $low THEN $i"
                : "WHEN resident_malnourished.age_in_months BETWEEN $low AND $high THEN $i";
        }
        $expr = 'CASE ' . implode(' ', $cases) . ' END';

        $this->db->select("$expr AS band, COUNT(*) AS value", false)
            ->where('resident_malnourished.age_in_months IS NOT NULL', null, false)
            ->group_by($expr, false);
        $counts = [];
        foreach ($this->scoped($scope)->get()->result() as $row) {
            if ($row->band !== null) {
                $counts[(int) $row->band] = (int) $row->value;
            }
        }

        $out = [];
        foreach (self::AGE_BANDS as $i => [$label]) {
            $out[] = (object) ['label' => $label, 'value' => $counts[$i] ?? 0];
        }
        return $out;
    }

    /**
     * Cases measured per month for the last $months months, counted by
     * date_measured. Months with no case are filled in at zero so the line
     * has no gaps.
     *
     * @return array of {label, month, value}
     */
    public function count_by_month(array $scope, $months = 12)
    {
        $months = max(1, min(60, (int) $months));
        $start = (new DateTime('first day of this month'))->modify('-' . ($months - 1) . ' months');

        $this->db->select("DATE_FORMAT(resident_malnourished.date_measured, '%Y-%m') AS month, COUNT(*) AS value", false)
            ->where('resident_malnourished.date_measured >=', $start->format('Y-m-d'))
            ->group_by('month')
            ->order_by('month', 'ASC');
        $counts = [];
        foreach ($this->scoped($scope)->get()->result() as $row) {
            $counts[$row->month] = (int) $row->value;
        }

        $out = [];
        $cursor = clone $start;
        for ($i = 0; $i < $months; $i++) {
            $key = $cursor->format('Y-m');
            $out[] = (object) [
                'month' => $key,
                'label' => $cursor->format('M Y'),
                'value' => $counts[$key] ?? 0,
            ];
            $cursor->modify('+1 month');
        }
        return $out;
    }

    /**
     * How many of the cases in scope have received each intervention type.
     * Counted per case, not per record, so a child re-weighed four times
     * counts once for "Growth Monitoring".
     */
    public function count_interventions_by_type(array $scope, $limit = 12)
    {
        $this->db->select('rmi.intervention_type AS label, COUNT(DISTINCT rmi.malnourished_id) AS value')
            ->join('resident_malnourished_interventions rmi', 'rmi.malnourished_id = resident_malnourished.id')
            ->group_by('rmi.intervention_type')
            ->order_by('value', 'DESC')
            ->order_by('rmi.intervention_type', 'ASC')
            ->limit($limit);
        return array_map(
            fn ($r) => (object) ['label' => $r->label, 'value' => (int) $r->value],
            $this->scoped($scope)->get()->result()
        );
    }

    /**
     * The cases that need attention first: active cases ordered by severity
     * (SAM before MAM before the rest) and then by how long they have gone
     * without an intervention.
     */
    public function get_priority_cases(array $scope, $limit = 10)
    {
        $sam = self::SAM_SQL;
        $mam = self::MAM_SQL;
        $this->db->select("resident_malnourished.id, resident_malnourished.date_measured,
                resident_malnourished.age_in_months, resident_malnourished.muac_cm, resident_malnourished.has_edema,
                resident_malnourished.nutritional_status_weight_age, resident_malnourished.nutritional_status_height_age,
                resident_malnourished.nutritional_status_weight_height, resident_malnourished.case_status,
                residents.resident_no, residents.sex,
                CONCAT(residents.last_name, ', ', residents.first_name) AS full_name,
                address_barangay.name AS barangay_name,
                CASE WHEN $sam THEN 'SAM' WHEN $mam THEN 'MAM' ELSE '' END AS acute_class,
                (SELECT COUNT(*) FROM resident_malnourished_interventions rmi
                    WHERE rmi.malnourished_id = resident_malnourished.id) AS intervention_count,
                (SELECT MAX(rmi.intervention_date) FROM resident_malnourished_interventions rmi
                    WHERE rmi.malnourished_id = resident_malnourished.id) AS last_intervention_date", false)
            ->where('resident_malnourished.case_status', 'Active')
            ->order_by("CASE WHEN $sam THEN 0 WHEN $mam THEN 1 ELSE 2 END", 'ASC', false)
            ->order_by('intervention_count', 'ASC')
            ->order_by('resident_malnourished.date_measured', 'ASC')
            ->limit($limit);
        return $this->scoped($scope)->get()->result();
    }

    /** Every case in scope, for the XLSX export. */
    public function get_export_rows(array $scope)
    {
        $this->db->select(self::list_select(), false);
        $this->apply_list_query($this->db, $scope);
        return $this->db
            ->order_by('address_barangay.name', 'ASC')
            ->order_by('residents.last_name', 'ASC')
            ->order_by('residents.first_name', 'ASC')
            ->get()->result();
    }
}
