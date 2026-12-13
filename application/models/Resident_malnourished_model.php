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
