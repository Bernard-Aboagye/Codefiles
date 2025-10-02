<?php
// Updated Student class to work with modified database structure and db.inc file

class Student {
    private $conn;
    private $table_name = "students";

    public function __construct($db) {
        $this->conn = $db;
    }

    // Calculate age from date of birth
    public function calculateAge($date_of_birth) {
        $today = new DateTime();
        $birthDate = new DateTime($date_of_birth);
        return $today->diff($birthDate)->y;
    }

    public function getStudents($page = 1, $limit = 10, $search = '', $status = '', $level = '', $class_id = '', $academic_year_id = '', $term = '') {
        $offset = ($page - 1) * $limit;
        
        $query = "
            SELECT s.*,
                   c.class_name,
                   c.section,
                   c.room_number,
                   l.level_id,
                   l.level_name,
                   ay.year_name,
                   ay.term_name,
                   CONCAT(l.level_name, ' ', c.section) as full_class_name
            FROM " . $this->table_name . " s
            LEFT JOIN classes c ON s.current_class_id = c.id
            LEFT JOIN level l ON c.level_id = l.level_id
            LEFT JOIN academic_years ay ON s.academic_year_id = ay.id
            WHERE 1=1
        ";

        $params = [];

        if (!empty($search)) {
            $query .= " AND (
                            s.first_name LIKE :search 
                            OR s.last_name LIKE :search 
                            OR s.student_id LIKE :search 
                            OR s.parent1_name LIKE :search 
                            OR s.parent1_phone LIKE :search
                        )";
            $params[':search'] = '%' . $search . '%';
        }

        if (!empty($status)) {
            $query .= " AND s.status = :status";
            $params[':status'] = $status;
        }

        if (!empty($level)) {
            $query .= " AND l.level_id = :level";
            $params[':level'] = $level;
        }

        if (!empty($class_id)) {
            $query .= " AND s.current_class_id = :class_id";
            $params[':class_id'] = $class_id;
        }

        if (!empty($academic_year_id)) {
            $query .= " AND s.academic_year_id = :academic_year_id";
            $params[':academic_year_id'] = $academic_year_id;
        }

        $query .= "
            ORDER BY 
                CASE l.level_name
                    WHEN 'Creche' THEN 1
                    WHEN 'Nursery 1' THEN 2
                    WHEN 'Nursery 2' THEN 3
                    WHEN 'KG 1' THEN 4
                    WHEN 'KG 2' THEN 5
                    WHEN 'Primary 1' THEN 6
                    WHEN 'Primary 2' THEN 7
                    WHEN 'Primary 3' THEN 8
                    WHEN 'Primary 4' THEN 9
                    WHEN 'Primary 5' THEN 10
                    WHEN 'Primary 6' THEN 11
                    WHEN 'JHS 1' THEN 12
                    WHEN 'JHS 2' THEN 13
                    WHEN 'JHS 3' THEN 14
                END,
                c.section,
                s.first_name,
                s.last_name
            LIMIT :limit OFFSET :offset
        ";

        $stmt = $this->conn->prepare($query);

        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }

        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

        $stmt->execute();
        return $stmt;
    }

    public function getTotalCount($search = '', $status = '', $level = '', $class_id = '', $academic_year_id = '') {
        $query = "SELECT COUNT(s.id) as total 
                  FROM " . $this->table_name . " s
                  LEFT JOIN classes c ON s.current_class_id = c.id
                  LEFT JOIN level l ON c.level_id = l.level_id
                  WHERE 1=1";

        $params = array();

        if (!empty($search)) {
            $query .= " AND (s.first_name LIKE :search 
                         OR s.last_name LIKE :search 
                         OR s.student_id LIKE :search 
                         OR s.parent1_name LIKE :search 
                         OR s.parent1_phone LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }

        if (!empty($status)) {
            $query .= " AND s.status = :status";
            $params[':status'] = $status;
        }

        if (!empty($level)) {
            $query .= " AND l.level_id = :level";
            $params[':level'] = $level;
        }

        if (!empty($class_id)) {
            $query .= " AND s.current_class_id = :class_id";
            $params[':class_id'] = $class_id;
        }

        if (!empty($academic_year_id)) {
            $query .= " AND s.academic_year_id = :academic_year_id";
            $params[':academic_year_id'] = $academic_year_id;
        }

        $stmt = $this->conn->prepare($query);
        
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row['total'];
    }


    public function getAllAcademicYears() {
        $query = "
            SELECT id, year_name, term_name, start_date, end_date, is_current
            FROM academic_years
            ORDER BY start_date DESC
        ";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt;
    }

    public function getCurrentAcademicYear() {
        $query = "
            SELECT id, year_name, term_name, start_date, end_date, is_current
            FROM academic_years
            WHERE is_current = 1
            LIMIT 1
        ";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }


    public function addStudent($data) {
        // Calculate age from date of birth
        $age = $this->calculateAge($data['date_of_birth']);
        
        $query = "INSERT INTO " . $this->table_name . " 
                  (student_id, first_name, last_name, middle_name, email, phone, date_of_birth, age, gender, blood_group, 
                   address, city, country, parent1_name, parent1_phone, parent1_email, parent1_occupation, parent1_relationship,
                   parent2_name, parent2_phone, parent2_email, parent2_occupation, parent2_relationship,
                   emergency_contact_name, emergency_contact_phone, emergency_contact_relationship,
                   admission_date, current_class_id, previous_school, status, special_needs, notes, profile_picture, academic_year_id)
                  VALUES 
                  (:student_id, :first_name, :last_name, :middle_name, :email, :phone, :date_of_birth, :age, :gender, :blood_group,
                   :address, :city, :country, :parent1_name, :parent1_phone, :parent1_email, :parent1_occupation, :parent1_relationship,
                   :parent2_name, :parent2_phone, :parent2_email, :parent2_occupation, :parent2_relationship,
                   :emergency_contact_name, :emergency_contact_phone, :emergency_contact_relationship,
                   :admission_date, :current_class_id, :previous_school, :status, :special_needs, :notes, :profile_picture, :academic_year_id)";

        $stmt = $this->conn->prepare($query);
        
        // Bind all parameters
        $stmt->bindParam(':student_id', $data['student_id']);
        $stmt->bindParam(':first_name', $data['first_name']);
        $stmt->bindParam(':last_name', $data['last_name']);
        $stmt->bindParam(':middle_name', $data['middle_name']);
        $stmt->bindParam(':email', $data['email']);
        $stmt->bindParam(':phone', $data['phone']);
        $stmt->bindParam(':date_of_birth', $data['date_of_birth']);
        $stmt->bindParam(':age', $age);
        $stmt->bindParam(':gender', $data['gender']);
        $stmt->bindParam(':blood_group', $data['blood_group']);
        $stmt->bindParam(':address', $data['address']);
        $stmt->bindParam(':city', $data['city']);
        $stmt->bindParam(':country', $data['country']);
        $stmt->bindParam(':parent1_name', $data['parent1_name']);
        $stmt->bindParam(':parent1_phone', $data['parent1_phone']);
        $stmt->bindParam(':parent1_email', $data['parent1_email']);
        $stmt->bindParam(':parent1_occupation', $data['parent1_occupation']);
        $stmt->bindParam(':parent1_relationship', $data['parent1_relationship']);
        $stmt->bindParam(':parent2_name', $data['parent2_name']);
        $stmt->bindParam(':parent2_phone', $data['parent2_phone']);
        $stmt->bindParam(':parent2_email', $data['parent2_email']);
        $stmt->bindParam(':parent2_occupation', $data['parent2_occupation']);
        $stmt->bindParam(':parent2_relationship', $data['parent2_relationship']);
        $stmt->bindParam(':emergency_contact_name', $data['emergency_contact_name']);
        $stmt->bindParam(':emergency_contact_phone', $data['emergency_contact_phone']);
        $stmt->bindParam(':emergency_contact_relationship', $data['emergency_contact_relationship']);
        $stmt->bindParam(':admission_date', $data['admission_date']);
        $stmt->bindParam(':current_class_id', $data['current_class_id']);
        $stmt->bindParam(':previous_school', $data['previous_school']);
        $stmt->bindParam(':status', $data['status']);
        $stmt->bindParam(':special_needs', $data['special_needs']);
        $stmt->bindParam(':notes', $data['notes']);
        $stmt->bindParam(':profile_picture', $data['profile_picture']);
        $stmt->bindParam(':academic_year_id', $data['academic_year_id']);

        return $stmt->execute();
    }


    public function getStudentById($id) {
        $query = "SELECT s.*, 
                         c.class_name,
                         l.level_name,
                         c.section,
                         c.room_number,
                         ay.year_name,
                         ay.term_name,
                         CONCAT(l.level_name, ' ', c.section) as full_class_name
                  FROM " . $this->table_name . " s
                  LEFT JOIN classes c ON s.current_class_id = c.id
                  LEFT JOIN level l ON c.level_id = l.level_id
                  LEFT JOIN academic_years ay ON s.academic_year_id = ay.id
                  WHERE s.id = :id";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function getStudentsByClass($class_id) {
        $query = "SELECT s.*, 
                         c.class_name,
                         l.level_name,
                         c.section,
                         c.room_number,
                         ay.year_name,
                         ay.term_name,
                         CONCAT(l.level_name, ' ', c.section) as full_class_name
                  FROM " . $this->table_name . " s
                  LEFT JOIN classes c ON s.current_class_id = c.id
                  LEFT JOIN level l ON c.level_id = l.level_id
                  LEFT JOIN academic_years ay ON s.academic_year_id = ay.id
                  WHERE s.current_class_id = :class_id";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':class_id', $class_id, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }


    public function getAllClasses() {
        $query = "
            SELECT 
                c.id, 
                c.class_name, 
                c.section, 
                c.room_number, 
                l.level_id, 
                l.level_name,
                CONCAT(l.level_name, ' ', c.section) as full_name
            FROM classes c
            LEFT JOIN level l ON c.level_id = l.level_id
            WHERE c.status = 'Active'
            ORDER BY 
                CASE l.level_name
                    WHEN 'Creche' THEN 1
                    WHEN 'Nursery 1' THEN 2
                    WHEN 'Nursery 2' THEN 3
                    WHEN 'KG 1' THEN 4
                    WHEN 'KG 2' THEN 5
                    WHEN 'Primary 1' THEN 6
                    WHEN 'Primary 2' THEN 7
                    WHEN 'Primary 3' THEN 8
                    WHEN 'Primary 4' THEN 9
                    WHEN 'Primary 5' THEN 10
                    WHEN 'Primary 6' THEN 11
                    WHEN 'JHS 1' THEN 12
                    WHEN 'JHS 2' THEN 13
                    WHEN 'JHS 3' THEN 14
                END, 
                c.section
        ";

        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt;
    }

    public function getAllLevels() {
        $query = "
            SELECT l.level_id, l.level_name, l.description, l.status
            FROM level l
            WHERE l.status = 'active'
            ORDER BY 
                CASE l.level_name
                    WHEN 'Creche' THEN 1
                    WHEN 'Nursery 1' THEN 2
                    WHEN 'Nursery 2' THEN 3
                    WHEN 'KG 1' THEN 4
                    WHEN 'KG 2' THEN 5
                    WHEN 'Primary 1' THEN 6
                    WHEN 'Primary 2' THEN 7
                    WHEN 'Primary 3' THEN 8
                    WHEN 'Primary 4' THEN 9
                    WHEN 'Primary 5' THEN 10
                    WHEN 'Primary 6' THEN 11
                    WHEN 'JHS 1' THEN 12
                    WHEN 'JHS 2' THEN 13
                    WHEN 'JHS 3' THEN 14
                END
        ";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt;
    }


    public function getStatsByLevel() {
        $query = "SELECT 
                    l.level_name,
                    COUNT(s.id) as student_count,
                    SUM(CASE WHEN s.status = 'Active' THEN 1 ELSE 0 END) as active_count
                  FROM level l
                  LEFT JOIN classes c ON l.level_id = c.level_id
                  LEFT JOIN students s ON c.id = s.current_class_id
                  WHERE l.status = 'active'
                  GROUP BY l.level_name
                  ORDER BY 
                    CASE l.level_name
                        WHEN 'Creche' THEN 1
                        WHEN 'Nursery 1' THEN 2
                        WHEN 'Nursery 2' THEN 3
                        WHEN 'KG 1' THEN 4
                        WHEN 'KG 2' THEN 5
                        WHEN 'Primary 1' THEN 6
                        WHEN 'Primary 2' THEN 7
                        WHEN 'Primary 3' THEN 8
                        WHEN 'Primary 4' THEN 9
                        WHEN 'Primary 5' THEN 10
                        WHEN 'Primary 6' THEN 11
                        WHEN 'JHS 1' THEN 12
                        WHEN 'JHS 2' THEN 13
                        WHEN 'JHS 3' THEN 14
                    END";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt;
    }


    public function getAgeDistribution() {
        $query = "SELECT 
                    CASE 
                        WHEN TIMESTAMPDIFF(YEAR, s.date_of_birth, CURDATE()) <= 2 THEN 'Toddlers (1-2 years)'
                        WHEN TIMESTAMPDIFF(YEAR, s.date_of_birth, CURDATE()) <= 4 THEN 'Pre-School (3-4 years)'
                        WHEN TIMESTAMPDIFF(YEAR, s.date_of_birth, CURDATE()) <= 6 THEN 'Kindergarten (5-6 years)'
                        WHEN TIMESTAMPDIFF(YEAR, s.date_of_birth, CURDATE()) <= 9 THEN 'Lower Primary (7-9 years)'
                        WHEN TIMESTAMPDIFF(YEAR, s.date_of_birth, CURDATE()) <= 12 THEN 'Upper Primary (10-12 years)'
                        WHEN TIMESTAMPDIFF(YEAR, s.date_of_birth, CURDATE()) <= 15 THEN 'Junior High (13-15 years)'
                        ELSE 'Other'
                    END as age_group,
                    COUNT(*) as count
                  FROM students s
                  WHERE s.status = 'Active'
                  GROUP BY age_group
                  ORDER BY MIN(TIMESTAMPDIFF(YEAR, s.date_of_birth, CURDATE()))";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt;
    }


    public function updateStudent($id, $data) {
        // Calculate age from date of birth
        $age = $this->calculateAge($data['date_of_birth']);
        
        $query = "UPDATE " . $this->table_name . " SET 
                  first_name = :first_name, last_name = :last_name, middle_name = :middle_name, 
                  email = :email, phone = :phone, date_of_birth = :date_of_birth, age = :age, 
                  gender = :gender, blood_group = :blood_group, address = :address, city = :city, country = :country,
                  parent1_name = :parent1_name, parent1_phone = :parent1_phone, parent1_email = :parent1_email,
                  parent1_occupation = :parent1_occupation, parent1_relationship = :parent1_relationship,
                  parent2_name = :parent2_name, parent2_phone = :parent2_phone, parent2_email = :parent2_email,
                  parent2_occupation = :parent2_occupation, parent2_relationship = :parent2_relationship,
                  emergency_contact_name = :emergency_contact_name, emergency_contact_phone = :emergency_contact_phone,
                  emergency_contact_relationship = :emergency_contact_relationship,
                  current_class_id = :current_class_id, previous_school = :previous_school, 
                  status = :status, special_needs = :special_needs, notes = :notes";
        
        // Add profile picture to query if provided
        if (isset($data['profile_picture'])) {
            $query .= ", profile_picture = :profile_picture";
        }
        
        $query .= " WHERE id = :id";

        $stmt = $this->conn->prepare($query);
        
        // Bind all parameters
        $stmt->bindParam(':id', $id);
        $stmt->bindParam(':first_name', $data['first_name']);
        $stmt->bindParam(':last_name', $data['last_name']);
        $stmt->bindParam(':middle_name', $data['middle_name']);
        $stmt->bindParam(':email', $data['email']);
        $stmt->bindParam(':phone', $data['phone']);
        $stmt->bindParam(':date_of_birth', $data['date_of_birth']);
        $stmt->bindParam(':age', $age);
        $stmt->bindParam(':gender', $data['gender']);
        $stmt->bindParam(':blood_group', $data['blood_group']);
        $stmt->bindParam(':address', $data['address']);
        $stmt->bindParam(':city', $data['city']);
        $stmt->bindParam(':country', $data['country']);
        $stmt->bindParam(':parent1_name', $data['parent1_name']);
        $stmt->bindParam(':parent1_phone', $data['parent1_phone']);
        $stmt->bindParam(':parent1_email', $data['parent1_email']);
        $stmt->bindParam(':parent1_occupation', $data['parent1_occupation']);
        $stmt->bindParam(':parent1_relationship', $data['parent1_relationship']);
        $stmt->bindParam(':parent2_name', $data['parent2_name']);
        $stmt->bindParam(':parent2_phone', $data['parent2_phone']);
        $stmt->bindParam(':parent2_email', $data['parent2_email']);
        $stmt->bindParam(':parent2_occupation', $data['parent2_occupation']);
        $stmt->bindParam(':parent2_relationship', $data['parent2_relationship']);
        $stmt->bindParam(':emergency_contact_name', $data['emergency_contact_name']);
        $stmt->bindParam(':emergency_contact_phone', $data['emergency_contact_phone']);
        $stmt->bindParam(':emergency_contact_relationship', $data['emergency_contact_relationship']);
        $stmt->bindParam(':current_class_id', $data['current_class_id']);
        $stmt->bindParam(':previous_school', $data['previous_school']);
        $stmt->bindParam(':status', $data['status']);
        $stmt->bindParam(':special_needs', $data['special_needs']);
        $stmt->bindParam(':notes', $data['notes']);
        
        if (isset($data['profile_picture'])) {
            $stmt->bindParam(':profile_picture', $data['profile_picture']);
        }

        return $stmt->execute();
    }


    public function deleteStudent($id) {
        // Get student data to delete profile picture file
        $student = $this->getStudentById($id);
        
        $query = "DELETE FROM " . $this->table_name . " WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':id', $id);
        
        if ($stmt->execute()) {
            // Delete profile picture file if exists
            if (!empty($student['profile_picture'])) {
                $file_path = '../uploads/students/' . $student['profile_picture'];
                if (file_exists($file_path)) {
                    unlink($file_path);
                }
            }
            return true;
        }
        
        return false;
    }


    public function updateStatus($id, $status) {
        $query = "UPDATE " . $this->table_name . " SET status = :status WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':id', $id);
        $stmt->bindParam(':status', $status);
        return $stmt->execute();
    }


    public function generateStudentId($level) {
        $year = date('y'); // 2-digit year
        
        // Determine prefix based on level
        $prefix = '';
        if (in_array($level, ['Creche'])) {
            $prefix = 'CRE';
        } elseif (in_array($level, ['Nursery 1', 'Nursery 2'])) {
            $prefix = 'NUR';
        } elseif (in_array($level, ['KG 1', 'KG 2'])) {
            $prefix = 'KG';
        } elseif (in_array($level, ['Primary 1', 'Primary 2', 'Primary 3', 'Primary 4', 'Primary 5', 'Primary 6'])) {
            $prefix = 'PRI';
        } elseif (in_array($level, ['JHS 1', 'JHS 2', 'JHS 3'])) {
            $prefix = 'JHS';
        } else {
            $prefix = 'STU';
        }
        
        $query = "SELECT COUNT(*) as count FROM " . $this->table_name . " WHERE student_id LIKE :pattern";
        $stmt = $this->conn->prepare($query);
        $pattern = $prefix . $year . "%";
        $stmt->bindParam(':pattern', $pattern);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $next_number = $result['count'] + 1;
        return $prefix . $year . str_pad($next_number, 3, '0', STR_PAD_LEFT);
    }
}
?>
