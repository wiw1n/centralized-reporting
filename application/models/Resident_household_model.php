<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Resident_household_model extends CI_Model
{
    protected $table = 'resident_household';

    const TYPE_OF_RESIDENT_OPTIONS = ['Resident', 'Non-Resident'];
    const RELATIONSHIP_OPTIONS = ['Head', 'Member', 'Spouse', 'Son', 'Daughter', 'Parent', 'Sibling', 'Grandchild', 'Other Relative', 'Boarder', 'Other'];
    const TT_STATUS_OPTIONS = ['TT1', 'TT2', 'TT3', 'TT4', 'TT5', 'Fully Immunized'];
    const NUTRITIONAL_STATUS_WEIGHT_AGE_OPTIONS = ['Severely Underweight', 'Underweight', 'Normal', 'Overweight'];
    const NUTRITIONAL_STATUS_HEIGHT_AGE_OPTIONS = ['Severely Stunted', 'Stunted', 'Normal', 'Tall'];
    const NUTRITIONAL_STATUS_WEIGHT_HEIGHT_OPTIONS = ['Severely Wasted', 'Wasted', 'Normal', 'Overweight', 'Obese'];
    const SCHOOL_LEVEL_OPTIONS = ['Day Care', 'Kindergarten', 'Elementary'];
    const SCHOOL_TYPE_OPTIONS = ['Public', 'Private'];
    const SCHOOL_NUTRITIONAL_STATUS_OPTIONS = ['Severely Wasted', 'Wasted', 'Normal', 'Overweight', 'Obese'];
    const LIFESTAGE_NUTRITIONAL_STATUS_OPTIONS = ['Underweight', 'Normal', 'Overweight', 'Obese Class I', 'Obese Class II'];
    const WRA_FP_METHOD_OPTIONS = ['Pills (COC)', 'Pills (POP)', 'Injectable (DMPA)', 'IUD', 'Implant', 'Condom', 'BTL', 'Vasectomy', 'LAM', 'Natural / Fertility Awareness', 'Withdrawal', 'Other', 'None'];
    const WRA_FP_STATUS_OF_APPLICATION_OPTIONS = ['New Acceptor', 'Current User', 'Changing Method', 'Changing Clinic', 'Dropout', 'Restart'];
    const CHILD_IMMUNIZATION_STATUS_OPTIONS = ['Fully Immunized (FIC)', 'Completely Immunized (CIC)', 'Partially Immunized', 'Unimmunized'];
    const CHILD_INFANT_FEEDING_OPTIONS = ['Exclusive Breastfeeding', 'Formula Feeding', 'Mixed Feeding', 'Food'];
    const CHILD_COMPLEMENTARY_FEEDING_OPTIONS = ['Breastfeeding + Food', 'Formula Feeding + Food', 'Mixed Feeding + Food', 'Food'];

    const ENV_TOILET_TYPE_OPTIONS = ['Water Sealed', 'Open Pit', 'Others', 'None'];
    const ENV_WATER_SOURCE_OPTIONS = ['Pipe', 'Well', 'Spring'];
    const ENV_OWNER_SHARER_OPTIONS = ['Owner', 'Sharer'];
    const ENV_HOUSE_TYPE_OPTIONS = ['Light Materials', 'Concrete', 'Semi Concrete'];
    const ENV_LOT_OCCUPANCY_OPTIONS = ['Owner', 'Rented', 'Sharer', 'Illegal Settler'];

    /**
     * Every nutritional-status column on this table, with the label used in reports.
     * Ordered the way the resident form presents them: OPT Plus (preschool),
     * the start-of-school-year weighing, then the BMI class per life stage.
     */
    const NUTRITIONAL_STATUS_COLUMNS = [
        'nutritional_status_weight_age' => 'Weight-for-Age (OPT Plus)',
        'nutritional_status_height_age' => 'Height-for-Age (OPT Plus)',
        'nutritional_status_weight_height' => 'Weight-for-Height (OPT Plus)',
        'school_nutritional_status' => 'School Weighing Status',
        'adolescent_nutritional_status' => 'Adolescent Nutritional Status',
        'adult_nutritional_status' => 'Adult (20-59) Nutritional Status',
        'senior_nutritional_status' => 'Senior Citizen Nutritional Status',
        'wra_nutritional_status' => 'WRA (15-49) Nutritional Status',
    ];

    /** Statuses that are not malnutrition; every other value of a nutritional-status column is. */
    const NORMAL_NUTRITIONAL_STATUSES = ['Normal', 'Tall'];

    /**
     * Maps each nutritional-status column to the values of that column that count as
     * malnourished -- its own option list minus Normal/Tall, so both under- and
     * over-nutrition (underweight, stunted, wasted, overweight, obese) qualify.
     * Derived from the option constants, so a new enum value is picked up here too.
     *
     * @return array column => string[]
     */
    public static function malnourished_statuses()
    {
        $options = [
            'nutritional_status_weight_age' => self::NUTRITIONAL_STATUS_WEIGHT_AGE_OPTIONS,
            'nutritional_status_height_age' => self::NUTRITIONAL_STATUS_HEIGHT_AGE_OPTIONS,
            'nutritional_status_weight_height' => self::NUTRITIONAL_STATUS_WEIGHT_HEIGHT_OPTIONS,
            'school_nutritional_status' => self::SCHOOL_NUTRITIONAL_STATUS_OPTIONS,
            'adolescent_nutritional_status' => self::LIFESTAGE_NUTRITIONAL_STATUS_OPTIONS,
            'adult_nutritional_status' => self::LIFESTAGE_NUTRITIONAL_STATUS_OPTIONS,
            'senior_nutritional_status' => self::LIFESTAGE_NUTRITIONAL_STATUS_OPTIONS,
            'wra_nutritional_status' => self::LIFESTAGE_NUTRITIONAL_STATUS_OPTIONS,
        ];

        $malnourished = [];
        foreach ($options as $column => $values) {
            $malnourished[$column] = array_values(array_diff($values, self::NORMAL_NUTRITIONAL_STATUSES));
        }

        return $malnourished;
    }

    /** "Weight-for-Age (OPT Plus): Underweight; School Weighing Status: Wasted" for one roster row. */
    public static function malnutrition_findings($row)
    {
        $findings = [];
        foreach (self::malnourished_statuses() as $column => $values) {
            $value = $row->{$column} ?? null;
            if ($value !== null && $value !== '' && in_array($value, $values, true)) {
                $findings[] = self::NUTRITIONAL_STATUS_COLUMNS[$column] . ': ' . $value;
            }
        }

        return implode('; ', $findings);
    }

    /**
     * Resident profile + household details for every non-archived resident whose
     * household record carries at least one malnourished nutritional status, within
     * the given area scope. Backs the Malnourished download on the residents list.
     *
     * $scope keys: restricted_barangay_id and restricted_municipality_id (the viewer's
     * own limits), plus region_id / province_id / municipality_id / barangay_id (the
     * filters picked on screen) -- resolved as in the residents datatable.
     */
    public function get_malnourished_roster(array $scope)
    {
        $this->db->select("
                address_region.name AS region_name, address_province.name AS province_name,
                address_municipality.name AS municipality_name, address_barangay.name AS barangay_name,
                resident_household.household_no, resident_household.relationship_to_head, resident_household.ordinal_position,
                resident_household.is_surveyed, resident_household.latitude, resident_household.longitude,
                resident_household.opt_plus_measured, resident_household.school_level, resident_household.school_type, resident_household.school_weighed,
                resident_household.nutritional_status_weight_age, resident_household.nutritional_status_height_age,
                resident_household.nutritional_status_weight_height, resident_household.school_nutritional_status,
                resident_household.adolescent_nutritional_status, resident_household.adult_nutritional_status,
                resident_household.senior_nutritional_status, resident_household.wra_nutritional_status,
                resident_household.is_pregnant, resident_household.is_lactating,
                resident_household.has_hypertension, resident_household.has_diabetes, resident_household.has_asthma, resident_household.other_illness,
                residents.resident_no, residents.last_name, residents.first_name, residents.middle_name, residents.suffix,
                residents.sex, residents.birthdate,
                TIMESTAMPDIFF(YEAR, residents.birthdate, CURDATE()) AS age,
                resident_personal.civil_status, resident_personal.religion,
                resident_contact.purok_sitio, resident_contact.address_line, resident_contact.contact_number,
                resident_work_education.occupation, resident_work_education.educational_attainment,
                resident_program_flags.is_pwd, resident_program_flags.is_4ps_beneficiary
            ")
            ->from($this->table)
            ->join('residents', 'residents.id = resident_household.resident_id')
            ->join('resident_personal', 'resident_personal.resident_id = residents.id', 'left')
            ->join('resident_contact', 'resident_contact.resident_id = residents.id', 'left')
            ->join('resident_work_education', 'resident_work_education.resident_id = residents.id', 'left')
            ->join('resident_program_flags', 'resident_program_flags.resident_id = residents.id', 'left')
            ->join('address_barangay', 'address_barangay.id = residents.barangay_id')
            ->join('address_municipality', 'address_municipality.id = address_barangay.municipality_id')
            ->join('address_province', 'address_province.id = address_municipality.province_id')
            ->join('address_region', 'address_region.id = address_province.region_id')
            ->where('residents.archive', 0);

        $this->db->group_start();
        foreach (self::malnourished_statuses() as $column => $values) {
            $this->db->or_where_in($this->table . '.' . $column, $values);
        }
        $this->db->group_end();

        $this->apply_area_scope($scope);

        return $this->db
            ->order_by('address_barangay.name', 'ASC')
            ->order_by('resident_household.household_no', 'ASC')
            ->order_by("FIELD(resident_household.relationship_to_head, 'Head') DESC", '', false)
            ->order_by('residents.last_name', 'ASC')
            ->order_by('residents.first_name', 'ASC')
            ->get()->result();
    }

    /**
     * Narrows the query in progress to the area the viewer may see, then to the
     * narrowest filter they picked. Mirrors Residents::datatable(), so a download can
     * never reach past what the list itself shows.
     */
    private function apply_area_scope(array $scope)
    {
        $restricted_barangay_id = $scope['restricted_barangay_id'] ?? null;
        $restricted_municipality_id = $scope['restricted_municipality_id'] ?? null;
        $barangay_id = $scope['barangay_id'] ?? null;

        if ($restricted_barangay_id !== null) {
            // 0 = encoder with no area assigned; matches no barangay, so the export comes out empty.
            $this->db->where('residents.barangay_id', $restricted_barangay_id);
        } elseif ($restricted_municipality_id !== null) {
            $this->db->where('address_barangay.municipality_id', $restricted_municipality_id);
            if ($barangay_id) {
                $this->db->where('residents.barangay_id', $barangay_id);
            }
        } elseif ($barangay_id) {
            $this->db->where('residents.barangay_id', $barangay_id);
        } elseif (!empty($scope['municipality_id'])) {
            $this->db->where('address_barangay.municipality_id', $scope['municipality_id']);
        } elseif (!empty($scope['province_id'])) {
            $this->db->where('address_municipality.province_id', $scope['province_id']);
        } elseif (!empty($scope['region_id'])) {
            $this->db->where('address_province.region_id', $scope['region_id']);
        }
    }

    public function get_by_resident($resident_id)
    {
        return $this->db->where('resident_id', $resident_id)->get($this->table)->row();
    }

    /**
     * Upserts the one household-profile row for a resident.
     *
     * A "household" here is just residents sharing the same household_no
     * within a barangay -- there's no separate households table -- so the
     * house's map coordinates are kept in sync across every member: if this
     * resident submitted coordinates, they're pushed out to the rest of the
     * household; if not, they're pulled in from a sibling that already has
     * them (so joining an already-pinned household auto-adopts its location).
     */
    public function save($resident_id, array $data, $barangay_id = null)
    {
        $data['resident_id'] = $resident_id;
        $existing = $this->get_by_resident($resident_id);

        $household_no = $data['household_no'] ?? null;
        $has_own_coordinates = ($data['latitude'] ?? null) !== null && ($data['longitude'] ?? null) !== null;

        if ($household_no !== null && $household_no !== '' && $barangay_id && !$has_own_coordinates) {
            $sibling = $this->get_household_coordinates($household_no, $barangay_id, $resident_id);
            if ($sibling) {
                $data['latitude'] = $sibling->latitude;
                $data['longitude'] = $sibling->longitude;
                $has_own_coordinates = true;
            }
        }

        if ($existing) {
            $data['updated_at'] = date('Y-m-d H:i:s');
            $this->db->where('resident_id', $resident_id)->update($this->table, $data);
        } else {
            $data['created_at'] = date('Y-m-d H:i:s');
            $this->db->insert($this->table, $data);
        }

        if ($household_no !== null && $household_no !== '' && $barangay_id && $has_own_coordinates) {
            $this->sync_household_coordinates($household_no, $barangay_id, $resident_id, $data['latitude'], $data['longitude']);
        }

        return $existing ? true : $this->db->insert_id();
    }

    /** Coordinates already set by another member of the same household (household_no + barangay), if any. */
    private function get_household_coordinates($household_no, $barangay_id, $exclude_resident_id)
    {
        return $this->db->select('resident_household.latitude, resident_household.longitude')
            ->from($this->table)
            ->join('residents', 'residents.id = resident_household.resident_id')
            ->where('resident_household.household_no', $household_no)
            ->where('residents.barangay_id', $barangay_id)
            ->where('resident_household.resident_id !=', $exclude_resident_id)
            ->where('resident_household.latitude IS NOT NULL')
            ->where('resident_household.longitude IS NOT NULL')
            ->limit(1)
            ->get()->row();
    }

    /** Pushes coordinates onto every other resident sharing this household_no + barangay. */
    private function sync_household_coordinates($household_no, $barangay_id, $resident_id, $latitude, $longitude)
    {
        $siblings = $this->db->select('residents.id')
            ->from('residents')
            ->join($this->table, $this->table . '.resident_id = residents.id')
            ->where($this->table . '.household_no', $household_no)
            ->where('residents.barangay_id', $barangay_id)
            ->where('residents.id !=', $resident_id)
            ->get()->result();

        if (!$siblings) {
            return;
        }

        $this->db->where_in('resident_id', array_column($siblings, 'id'))->update($this->table, [
            'latitude' => $latitude,
            'longitude' => $longitude,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** Residents in a barangay that have a household_no, grouped into households for the BHW Family Profiling Form. */
    public function get_household_roster_by_barangay($barangay_id)
    {
        $rows = $this->db->select("
                resident_household.household_no, resident_household.latitude, resident_household.longitude,
                resident_household.relationship_to_head, resident_household.ordinal_position,
                resident_household.has_hypertension, resident_household.has_diabetes, resident_household.has_asthma, resident_household.other_illness,
                resident_household.gravida, resident_household.para, resident_household.lmp_date, resident_household.edc_date, resident_household.tt_status,
                residents.last_name, residents.first_name, residents.middle_name, residents.sex, residents.birthdate,
                resident_work_education.educational_attainment, resident_work_education.occupation, resident_personal.religion
            ")
            ->from($this->table)
            ->join('residents', 'residents.id = resident_household.resident_id')
            ->join('resident_personal', 'resident_personal.resident_id = residents.id', 'left')
            ->join('resident_work_education', 'resident_work_education.resident_id = residents.id', 'left')
            ->where('residents.barangay_id', $barangay_id)
            ->where('residents.archive', 0)
            ->where('resident_household.household_no IS NOT NULL')
            ->order_by('resident_household.household_no', 'ASC')
            ->order_by("FIELD(resident_household.relationship_to_head, 'Head') DESC", '', false)
            ->order_by('residents.last_name', 'ASC')
            ->get()->result();

        $households = [];
        foreach ($rows as $row) {
            if (!isset($households[$row->household_no])) {
                $households[$row->household_no] = (object) ['household_no' => $row->household_no, 'latitude' => null, 'longitude' => null, 'members' => []];
            }
            if ($households[$row->household_no]->latitude === null && $row->latitude !== null && $row->longitude !== null) {
                $households[$row->household_no]->latitude = $row->latitude;
                $households[$row->household_no]->longitude = $row->longitude;
            }
            $households[$row->household_no]->members[] = $row;
        }

        return array_values($households);
    }

    /** Same as get_household_roster_by_barangay(), but across every barangay in a municipality; each household also carries its barangay_name. */
    public function get_household_roster_by_municipality($municipality_id)
    {
        $rows = $this->db->select("
                resident_household.household_no, resident_household.latitude, resident_household.longitude,
                resident_household.relationship_to_head, resident_household.ordinal_position,
                resident_household.has_hypertension, resident_household.has_diabetes, resident_household.has_asthma, resident_household.other_illness,
                resident_household.gravida, resident_household.para, resident_household.lmp_date, resident_household.edc_date, resident_household.tt_status,
                residents.last_name, residents.first_name, residents.middle_name, residents.sex, residents.birthdate,
                resident_work_education.educational_attainment, resident_work_education.occupation, resident_personal.religion,
                residents.barangay_id, address_barangay.name AS barangay_name
            ")
            ->from($this->table)
            ->join('residents', 'residents.id = resident_household.resident_id')
            ->join('resident_personal', 'resident_personal.resident_id = residents.id', 'left')
            ->join('resident_work_education', 'resident_work_education.resident_id = residents.id', 'left')
            ->join('address_barangay', 'address_barangay.id = residents.barangay_id')
            ->where('address_barangay.municipality_id', $municipality_id)
            ->where('residents.archive', 0)
            ->where('resident_household.household_no IS NOT NULL')
            ->order_by('address_barangay.name', 'ASC')
            ->order_by('resident_household.household_no', 'ASC')
            ->order_by("FIELD(resident_household.relationship_to_head, 'Head') DESC", '', false)
            ->order_by('residents.last_name', 'ASC')
            ->get()->result();

        $households = [];
        foreach ($rows as $row) {
            $key = $row->barangay_id . ':' . $row->household_no;
            if (!isset($households[$key])) {
                $households[$key] = (object) ['household_no' => $row->household_no, 'barangay_name' => $row->barangay_name, 'latitude' => null, 'longitude' => null, 'members' => []];
            }
            if ($households[$key]->latitude === null && $row->latitude !== null && $row->longitude !== null) {
                $households[$key]->latitude = $row->latitude;
                $households[$key]->longitude = $row->longitude;
            }
            $households[$key]->members[] = $row;
        }

        return array_values($households);
    }
}
