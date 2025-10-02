<?php
// Enhanced Teacher class with better error handling and debugging

class Teacher {
    private $conn;
    private $table_name = "teachers";

    public function __construct($db) {
        $this->conn = $db;
    }

    // Calculate age from date of birth
    public function calculateAge($date_of_birth) {
        if (empty($date_of_birth)) return 0;
        $today = new DateTime();
        $birthDate = new DateTime($date_of_birth);
        return $today->diff($birthDate)->y;
    }

    // Get all teachers with pagination and search - FIXED
    public function getTeachers($page = 1, $limit = 10, $search = '', $status = '', $specialization = '') {
        $offset = ($page - 1) * $limit;
        
        $query = "SELECT t.*, 
                     GROUP_CONCAT(DISTINCT s.subject_name ORDER BY s.subject_name SEPARATOR ', ') as subjects,
                     GROUP_CONCAT(DISTINCT ts.level ORDER BY ts.level SEPARATOR ', ') as levels,
                     COUNT(DISTINCT tc.class_id) as classes_count
              FROM " . $this->table_name . " t
              LEFT JOIN teacher_subjects ts ON t.id = ts.teacher_id
              LEFT JOIN subjects s ON ts.subject_id = s.id
              LEFT JOIN teacher_classes tc ON t.id = tc.teacher_id
              WHERE 1=1";

        $params = array();

        if (!empty($search)) {
            $query .= " AND (t.first_name LIKE :search OR t.last_name LIKE :search OR t.teacher_id LIKE :search OR t.email LIKE :search OR t.phone LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }

        if (!empty($status)) {
            $query .= " AND t.status = :status";
            $params[':status'] = $status;
        }

        if (!empty($specialization)) {
            $query .= " AND t.specialization LIKE :specialization";
            $params[':specialization'] = '%' . $specialization . '%';
        }

        $query .= " GROUP BY t.id ORDER BY t.first_name, t.last_name LIMIT :limit OFFSET :offset";

        $stmt = $this->conn->prepare($query);
        
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        
        $stmt->execute();
        return $stmt;
    }

    // Get total count for pagination
    public function getTotalCount($search = '', $status = '', $specialization = '') {
        $query = "SELECT COUNT(DISTINCT t.id) as total 
                  FROM " . $this->table_name . " t
                  WHERE 1=1";

        $params = array();

        if (!empty($search)) {
            $query .= " AND (t.first_name LIKE :search OR t.last_name LIKE :search OR t.teacher_id LIKE :search OR t.email LIKE :search OR t.phone LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }

        if (!empty($status)) {
            $query .= " AND t.status = :status";
            $params[':status'] = $status;
        }

        if (!empty($specialization)) {
            $query .= " AND t.specialization LIKE :specialization";
            $params[':specialization'] = '%' . $specialization . '%';
        }

        $stmt = $this->conn->prepare($query);
        
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row['total'] ?? 0;
    }

    // Get teacher by ID with subjects and classes - FIXED
    public function getTeacherById($id) {
        $query = "SELECT t.* 
                  FROM " . $this->table_name . " t
                  WHERE t.id = :id";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $teacher = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($teacher) {
            // Get subjects separately to avoid GROUP_CONCAT issues
            $subjects_query = "SELECT s.subject_name, ts.level 
                              FROM teacher_subjects ts 
                              LEFT JOIN subjects s ON ts.subject_id = s.id 
                              WHERE ts.teacher_id = :teacher_id 
                              ORDER BY ts.level, s.subject_name";
            $subjects_stmt = $this->conn->prepare($subjects_query);
            $subjects_stmt->bindParam(':teacher_id', $id, PDO::PARAM_INT);
            $subjects_stmt->execute();
            
            $subjects = [];
            $levels = [];
            while ($row = $subjects_stmt->fetch(PDO::FETCH_ASSOC)) {
                if ($row['subject_name']) {
                    $subjects[] = $row['subject_name'];
                }
                if ($row['level']) {
                    $levels[] = $row['level'];
                }
            }
            
            $teacher['subjects'] = implode(', ', array_unique($subjects));
            $teacher['levels'] = implode(', ', array_unique($levels));
            
            // Get classes count
            $classes_query = "SELECT COUNT(*) as count FROM teacher_classes WHERE teacher_id = :teacher_id";
            $classes_stmt = $this->conn->prepare($classes_query);
            $classes_stmt->bindParam(':teacher_id', $id, PDO::PARAM_INT);
            $classes_stmt->execute();
            $classes_result = $classes_stmt->fetch(PDO::FETCH_ASSOC);
            $teacher['classes_count'] = $classes_result['count'] ?? 0;
        }

        return $teacher;
    }

    // Get unique specializations for filter
    public function getAllSpecializations() {
        $query = "SELECT DISTINCT specialization FROM " . $this->table_name . " 
                  WHERE specialization IS NOT NULL AND specialization != '' 
                  ORDER BY specialization";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt;
    }

    // Get teacher statistics - FIXED
    public function getTeacherStats() {
        $stats = array();
        
        try {
            // Total active teachers
            $query = "SELECT COUNT(*) as count FROM " . $this->table_name . " WHERE status = 'Active'";
            $stmt = $this->conn->prepare($query);
            $stmt->execute();
            $stats['total_active'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'] ?? 0;
            
            // Teachers by status
            $query = "SELECT status, COUNT(*) as count FROM " . $this->table_name . " GROUP BY status";
            $stmt = $this->conn->prepare($query);
            $stmt->execute();
            $stats['by_status'] = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $stats['by_status'][strtolower($row['status'])] = $row['count'];
            }
            
            // Teachers by experience
            $query = "SELECT 
                        CASE 
                            WHEN experience_years <= 2 THEN 'New (0-2 years)'
                            WHEN experience_years <= 5 THEN 'Junior (3-5 years)'
                            WHEN experience_years <= 10 THEN 'Senior (6-10 years)'
                            ELSE 'Expert (10+ years)'
                        END as experience_group,
                        COUNT(*) as count
                      FROM " . $this->table_name . " 
                      WHERE status = 'Active'
                      GROUP BY experience_group";
            $stmt = $this->conn->prepare($query);
            $stmt->execute();
            $stats['by_experience'] = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $stats['by_experience'][$row['experience_group']] = $row['count'];
            }
            
            // Average salary
            $query = "SELECT AVG(salary) as avg_salary FROM " . $this->table_name . " WHERE status = 'Active' AND salary > 0";
            $stmt = $this->conn->prepare($query);
            $stmt->execute();
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $stats['avg_salary'] = $result['avg_salary'] ?? 0;
            
        } catch (Exception $e) {
            error_log("Error getting teacher stats: " . $e->getMessage());
            // Return default stats if there's an error
            $stats = [
                'total_active' => 0,
                'by_status' => [],
                'by_experience' => [],
                'avg_salary' => 0
            ];
        }
        
        return $stats;
    }

    // Add new teacher - ENHANCED WITH BETTER ERROR HANDLING
    public function addTeacher($data) {
        try {
            // Validate required fields
            $required_fields = ['teacher_id', 'first_name', 'last_name', 'date_of_birth', 'gender'];
            foreach ($required_fields as $field) {
                if (empty($data[$field])) {
                    throw new Exception("Required field missing: $field");
                }
            }

            // Check if teacher_id already exists
            $check_query = "SELECT id FROM " . $this->table_name . " WHERE teacher_id = :teacher_id";
            $check_stmt = $this->conn->prepare($check_query);
            $check_stmt->bindValue(':teacher_id', $data['teacher_id']);
            $check_stmt->execute();
            
            if ($check_stmt->rowCount() > 0) {
                throw new Exception("Teacher ID already exists: " . $data['teacher_id']);
            }

            // Check if email already exists (if provided)
            if (!empty($data['email'])) {
                $email_check = "SELECT id FROM " . $this->table_name . " WHERE email = :email";
                $email_stmt = $this->conn->prepare($email_check);
                $email_stmt->bindValue(':email', $data['email']);
                $email_stmt->execute();
                
                if ($email_stmt->rowCount() > 0) {
                    throw new Exception("Email already exists: " . $data['email']);
                }
            }

            // Calculate age from date of birth
            $age = $this->calculateAge($data['date_of_birth']);
            
            // Prepare the INSERT query with only existing columns
            $query = "INSERT INTO " . $this->table_name . " 
                      (teacher_id, first_name, last_name, middle_name, email, phone, 
                       date_of_birth, age, gender, blood_group, address, city, country, 
                       qualification, specialization, experience_years, hire_date, salary,
                       emergency_contact_name, emergency_contact_phone, emergency_contact_relationship,
                       status, profile_picture, notes, created_at)
                      VALUES 
                      (:teacher_id, :first_name, :last_name, :middle_name, :email, :phone,
                       :date_of_birth, :age, :gender, :blood_group, :address, :city, :country,
                       :qualification, :specialization, :experience_years, :hire_date, :salary,
                       :emergency_contact_name, :emergency_contact_phone, :emergency_contact_relationship,
                       :status, :profile_picture, :notes, NOW())";

            $stmt = $this->conn->prepare($query);
            
            // Bind all values with proper null handling
            $stmt->bindValue(':teacher_id', $data['teacher_id']);
            $stmt->bindValue(':first_name', $data['first_name']);
            $stmt->bindValue(':last_name', $data['last_name']);
            $stmt->bindValue(':middle_name', !empty($data['middle_name']) ? $data['middle_name'] : null);
            $stmt->bindValue(':email', !empty($data['email']) ? $data['email'] : null);
            $stmt->bindValue(':phone', !empty($data['phone']) ? $data['phone'] : null);
            $stmt->bindValue(':date_of_birth', $data['date_of_birth']);
            $stmt->bindValue(':age', $age, PDO::PARAM_INT);
            $stmt->bindValue(':gender', $data['gender']);
            $stmt->bindValue(':blood_group', !empty($data['blood_group']) ? $data['blood_group'] : null);
            $stmt->bindValue(':address', !empty($data['address']) ? $data['address'] : null);
            $stmt->bindValue(':city', !empty($data['city']) ? $data['city'] : null);
            $stmt->bindValue(':country', !empty($data['country']) ? $data['country'] : 'Ghana');
            $stmt->bindValue(':qualification', !empty($data['qualification']) ? $data['qualification'] : null);
            $stmt->bindValue(':specialization', !empty($data['specialization']) ? $data['specialization'] : null);
            $stmt->bindValue(':experience_years', isset($data['experience_years']) ? (int)$data['experience_years'] : 0, PDO::PARAM_INT);
            $stmt->bindValue(':hire_date', !empty($data['hire_date']) ? $data['hire_date'] : null);
            $stmt->bindValue(':salary', !empty($data['salary']) ? (float)$data['salary'] : null);
            $stmt->bindValue(':emergency_contact_name', !empty($data['emergency_contact_name']) ? $data['emergency_contact_name'] : null);
            $stmt->bindValue(':emergency_contact_phone', !empty($data['emergency_contact_phone']) ? $data['emergency_contact_phone'] : null);
            $stmt->bindValue(':emergency_contact_relationship', !empty($data['emergency_contact_relationship']) ? $data['emergency_contact_relationship'] : null);
            $stmt->bindValue(':status', !empty($data['status']) ? $data['status'] : 'Active');
            $stmt->bindValue(':profile_picture', !empty($data['profile_picture']) ? $data['profile_picture'] : null);
            $stmt->bindValue(':notes', !empty($data['notes']) ? $data['notes'] : null);

            $result = $stmt->execute();
            
            if (!$result) {
                $errorInfo = $stmt->errorInfo();
                throw new Exception("Database error: " . $errorInfo[2]);
            }
            
            return true;
            
        } catch (Exception $e) {
            error_log("Error adding teacher: " . $e->getMessage());
            error_log("Teacher data: " . print_r($data, true));
            throw new Exception("Failed to add teacher: " . $e->getMessage());
        }
    }

    // Update teacher - FIXED
    public function updateTeacher($id, $data) {
        try {
            // Calculate age from date of birth
            $age = $this->calculateAge($data['date_of_birth']);
            
            $query = "UPDATE " . $this->table_name . " SET 
                      first_name = :first_name, last_name = :last_name, middle_name = :middle_name, 
                      email = :email, phone = :phone, date_of_birth = :date_of_birth, age = :age, 
                      gender = :gender, blood_group = :blood_group, address = :address, city = :city, country = :country,
                      qualification = :qualification, specialization = :specialization, experience_years = :experience_years,
                      hire_date = :hire_date, salary = :salary,
                      emergency_contact_name = :emergency_contact_name, emergency_contact_phone = :emergency_contact_phone,
                      emergency_contact_relationship = :emergency_contact_relationship,
                      status = :status, notes = :notes, updated_at = CURRENT_TIMESTAMP";
            
            // Add profile picture to query if provided
            if (isset($data['profile_picture']) && !empty($data['profile_picture'])) {
                $query .= ", profile_picture = :profile_picture";
            }
            
            $query .= " WHERE id = :id";

            $stmt = $this->conn->prepare($query);
            
            // Replace all bindParam calls in updateTeacher method with bindValue
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $stmt->bindValue(':first_name', $data['first_name']);
            $stmt->bindValue(':last_name', $data['last_name']);
            $stmt->bindValue(':middle_name', $data['middle_name'] ?? null);
            $stmt->bindValue(':email', $data['email'] ?? null);
            $stmt->bindValue(':phone', $data['phone'] ?? null);
            $stmt->bindValue(':date_of_birth', $data['date_of_birth']);
            $stmt->bindValue(':age', $age);
            $stmt->bindValue(':gender', $data['gender']);
            $stmt->bindValue(':blood_group', $data['blood_group'] ?? null);
            $stmt->bindValue(':address', $data['address'] ?? null);
            $stmt->bindValue(':city', $data['city'] ?? null);
            $stmt->bindValue(':country', $data['country'] ?? 'Ghana');
            $stmt->bindValue(':qualification', $data['qualification'] ?? null);
            $stmt->bindValue(':specialization', $data['specialization'] ?? null);
            $stmt->bindValue(':experience_years', $data['experience_years'] ?? 0);
            $stmt->bindValue(':hire_date', $data['hire_date'] ?? null);
            $stmt->bindValue(':salary', $data['salary'] ?? null);
            $stmt->bindValue(':emergency_contact_name', $data['emergency_contact_name'] ?? null);
            $stmt->bindValue(':emergency_contact_phone', $data['emergency_contact_phone'] ?? null);
            $stmt->bindValue(':emergency_contact_relationship', $data['emergency_contact_relationship'] ?? null);
            $stmt->bindValue(':status', $data['status'] ?? 'Active');
            $stmt->bindValue(':notes', $data['notes'] ?? null);

            if (isset($data['profile_picture']) && !empty($data['profile_picture'])) {
                $stmt->bindValue(':profile_picture', $data['profile_picture']);
            }

            return $stmt->execute();
        } catch (Exception $e) {
            error_log("Error updating teacher: " . $e->getMessage());
            throw new Exception("Failed to update teacher: " . $e->getMessage());
        }
    }

    // Delete teacher - FIXED
    public function deleteTeacher($id) {
        try {
            // Get teacher data to delete profile picture file
            $teacher = $this->getTeacherById($id);
            
            // Start transaction
            $this->conn->beginTransaction();
            
            // Delete related records first
            $delete_subjects = "DELETE FROM teacher_subjects WHERE teacher_id = :id";
            $stmt = $this->conn->prepare($delete_subjects);
            $stmt->bindParam(':id', $id, PDO::PARAM_INT);
            $stmt->execute();
            
            $delete_classes = "DELETE FROM teacher_classes WHERE teacher_id = :id";
            $stmt = $this->conn->prepare($delete_classes);
            $stmt->bindParam(':id', $id, PDO::PARAM_INT);
            $stmt->execute();
            
            // Delete teacher
            $query = "DELETE FROM " . $this->table_name . " WHERE id = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':id', $id, PDO::PARAM_INT);
            $result = $stmt->execute();
            
            if ($result) {
                $this->conn->commit();
                
                // Delete profile picture file if exists
                if (!empty($teacher['profile_picture'])) {
                    $file_path = '../uploads/teachers/' . $teacher['profile_picture'];
                    if (file_exists($file_path)) {
                        unlink($file_path);
                    }
                }
                return true;
            } else {
                $this->conn->rollback();
                return false;
            }
        } catch (Exception $e) {
            $this->conn->rollback();
            error_log("Error deleting teacher: " . $e->getMessage());
            return false;
        }
    }

    // Update teacher status
    public function updateStatus($id, $status) {
        $query = "UPDATE " . $this->table_name . " SET status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':id', $id, PDO::PARAM_INT);
        $stmt->bindParam(':status', $status);
        return $stmt->execute();
    }

    // Generate unique teacher ID - ENHANCED
    public function generateTeacherId() {
        $year = date('y'); // 2-digit year
        $prefix = 'TCH';
        
        $query = "SELECT teacher_id FROM " . $this->table_name . " WHERE teacher_id LIKE :pattern ORDER BY teacher_id DESC LIMIT 1";
        $stmt = $this->conn->prepare($query);
        $pattern = $prefix . $year . "%";
        $stmt->bindValue(':pattern', $pattern);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result) {
            // Extract the number from the last teacher ID
            $last_id = $result['teacher_id'];
            $number = intval(substr($last_id, -2));
            $next_number = $number + 1;
        } else {
            $next_number = 1;
        }
        
        return $prefix . $year . str_pad($next_number, 2, '0', STR_PAD_LEFT);
    }

    // Assign subject to teacher - DEPRECATED - Use class teacher assignment instead
    public function assignSubject($teacher_id, $subject_id, $level) {
        // This method is deprecated - teachers are now assigned as class teachers only
        error_log("Warning: assignSubject method is deprecated. Use class teacher assignment instead.");
        return false;
    }

    // Remove subject from teacher - DEPRECATED
    public function removeSubject($teacher_id, $subject_id, $level) {
        // This method is deprecated - teachers are now assigned as class teachers only
        error_log("Warning: removeSubject method is deprecated. Use class teacher assignment instead.");
        return false;
    }

    // Assign teacher as class teacher - Updated to use classes.class_teacher_id instead of teacher_classes table
    public function assignAsClassTeacher($teacher_id, $class_id, $academic_year = '2024-2025') {
        try {
            // Check if class already has a class teacher
            $check_query = "SELECT class_teacher_id FROM classes WHERE id = :class_id";
            $check_stmt = $this->conn->prepare($check_query);
            $check_stmt->bindParam(':class_id', $class_id, PDO::PARAM_INT);
            $check_stmt->execute();
            
            $result = $check_stmt->fetch(PDO::FETCH_ASSOC);
            if ($result && !empty($result['class_teacher_id'])) {
                throw new Exception("This class already has a class teacher assigned.");
            }
            
            // Update the classes table to set the class teacher
            $query = "UPDATE classes SET class_teacher_id = :teacher_id, updated_at = NOW() WHERE id = :class_id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':teacher_id', $teacher_id, PDO::PARAM_INT);
            $stmt->bindParam(':class_id', $class_id, PDO::PARAM_INT);
            return $stmt->execute();
        } catch (Exception $e) {
            error_log("Error assigning class teacher: " . $e->getMessage());
            throw new Exception("Failed to assign class teacher: " . $e->getMessage());
        }
    }

    // Remove class teacher assignment - Updated to use classes.class_teacher_id
    public function removeClassTeacher($teacher_id, $class_id) {
        $query = "UPDATE classes SET class_teacher_id = NULL, updated_at = NOW() WHERE id = :class_id AND class_teacher_id = :teacher_id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':teacher_id', $teacher_id, PDO::PARAM_INT);
        $stmt->bindParam(':class_id', $class_id, PDO::PARAM_INT);
        return $stmt->execute();
    }

    // Get classes assigned to teacher as class teacher - Updated to query classes table
    public function getClassTeacherAssignments($teacher_id) {
        $query = "SELECT c.id, c.class_name, c.class_code, c.section, c.academic_year, l.level_name
                  FROM classes c
                  LEFT JOIN level l ON c.level_id = l.level_id
                  WHERE c.class_teacher_id = :teacher_id AND c.status = 'Active'
                  ORDER BY l.level_name, c.class_name";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':teacher_id', $teacher_id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Debug method to check table structure
    public function checkTableStructure() {
        try {
            $query = "DESCRIBE " . $this->table_name;
            $stmt = $this->conn->prepare($query);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Error checking table structure: " . $e->getMessage());
            return false;
        }
    }
}
?>
