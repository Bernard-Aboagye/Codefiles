<?php
session_start();

// Check permissions
if (!isset($_SESSION['permissions']) || !in_array('teachers_view', $_SESSION['permissions'])) {
    header('Location: ../dashboard.php');
    exit();
}

// Use the correct path to db.inc file
require '../includes/session_security.php';
require_once '../includes/dbh.inc.php';
require_once '../classes/Teacher.php';

// Initialize teacher class with PDO connection
$teacher = new Teacher($pdo);

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    switch ($_POST['action']) {
        case 'get_teacher_details':
            if (isset($_POST['id'])) {
                $teacher_data = $teacher->getTeacherById($_POST['id']);
                if ($teacher_data) {
                    $assignments_query = "SELECT c.id as class_id, c.section, l.level_name, c.room_number,
                                                 CASE WHEN c.class_teacher_id = :teacher_id THEN 1 ELSE 0 END as is_class_teacher,
                                                 GROUP_CONCAT(DISTINCT s.subject_name ORDER BY s.subject_name SEPARATOR ', ') as subjects,
                                                 GROUP_CONCAT(DISTINCT s.id ORDER BY s.id SEPARATOR ',') as subject_ids,
                                                 tc.academic_year
                                          FROM classes c
                                          JOIN level l ON c.level_id = l.level_id
                                          LEFT JOIN teacher_classes tc ON c.id = tc.class_id AND tc.teacher_id = :teacher_id
                                          LEFT JOIN teacher_subjects ts ON ts.teacher_id = :teacher_id AND ts.level = l.level_name
                                          LEFT JOIN subjects s ON ts.subject_id = s.id AND s.status = 'Active'
                                          WHERE c.class_teacher_id = :teacher_id OR tc.teacher_id = :teacher_id
                                          GROUP BY c.id, c.section, l.level_name, c.room_number, c.class_teacher_id, tc.academic_year
                                          ORDER BY l.level_name, c.section";
                    $assignments_stmt = $pdo->prepare($assignments_query);
                    $assignments_stmt->bindParam(':teacher_id', $_POST['id'], PDO::PARAM_INT);
                    $assignments_stmt->execute();
                    $teacher_data['assignments'] = $assignments_stmt->fetchAll(PDO::FETCH_ASSOC);
                }
                echo json_encode($teacher_data);
            }
            exit();
            
        case 'assign_teacher':
            try {
                // Validate required fields
                if (empty($_POST['teacher_id']) || empty($_POST['class_id']) || empty($_POST['subject_ids']) || empty($_POST['academic_year'])) {
                    echo json_encode(['success' => false, 'message' => 'All fields are required']);
                    exit();
                }
                
                $teacher_id = (int)$_POST['teacher_id'];
                $class_id = (int)$_POST['class_id'];
                $subject_ids = explode(',', $_POST['subject_ids']);
                $academic_year = $_POST['academic_year'];
                $is_class_teacher = isset($_POST['is_class_teacher']) ? (int)$_POST['is_class_teacher'] : 0;
                
                // Start transaction for data consistency
                $pdo->beginTransaction();
                
                // Check if class exists and is active
                $check_query = "SELECT id, class_teacher_id, level_id FROM classes WHERE id = :class_id AND status = 'Active'";
                $check_stmt = $pdo->prepare($check_query);
                $check_stmt->bindParam(':class_id', $class_id, PDO::PARAM_INT);
                $check_stmt->execute();
                $class_data = $check_stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$class_data) {
                    $pdo->rollBack();
                    echo json_encode(['success' => false, 'message' => 'Selected class does not exist or is inactive']);
                    exit();
                }
                
                // Check if class already has a class teacher (if trying to assign as class teacher)
                if ($is_class_teacher && $class_data['class_teacher_id'] && $class_data['class_teacher_id'] != $teacher_id) {
                    $pdo->rollBack();
                    echo json_encode(['success' => false, 'message' => 'This class already has a different class teacher assigned']);
                    exit();
                }
                
                // Get level name for subject validation
                $level_query = "SELECT level_name FROM level WHERE level_id = :level_id";
                $level_stmt = $pdo->prepare($level_query);
                $level_stmt->bindParam(':level_id', $class_data['level_id'], PDO::PARAM_INT);
                $level_stmt->execute();
                $level_data = $level_stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$level_data) {
                    $pdo->rollBack();
                    echo json_encode(['success' => false, 'message' => 'Invalid class level']);
                    exit();
                }
                
                $level_name = $level_data['level_name'];
                
                // Validate all subjects exist and are active
                $subject_placeholders = str_repeat('?,', count($subject_ids) - 1) . '?';
                $subjects_query = "SELECT id FROM subjects WHERE id IN ($subject_placeholders) AND status = 'Active'";
                $subjects_stmt = $pdo->prepare($subjects_query);
                $subjects_stmt->execute($subject_ids);
                $valid_subjects = $subjects_stmt->fetchAll(PDO::FETCH_COLUMN);
                
                if (count($valid_subjects) != count($subject_ids)) {
                    $pdo->rollBack();
                    echo json_encode(['success' => false, 'message' => 'One or more selected subjects are invalid or inactive']);
                    exit();
                }
                
                // Assign class (if not already assigned)
                $class_exists_query = "SELECT id FROM teacher_classes WHERE teacher_id = :teacher_id AND class_id = :class_id";
                $class_exists_stmt = $pdo->prepare($class_exists_query);
                $class_exists_stmt->bindParam(':teacher_id', $teacher_id, PDO::PARAM_INT);
                $class_exists_stmt->bindParam(':class_id', $class_id, PDO::PARAM_INT);
                $class_exists_stmt->execute();
                
                if ($class_exists_stmt->rowCount() == 0) {
                    $class_insert_query = "INSERT INTO teacher_classes (teacher_id, class_id, is_class_teacher, academic_year) 
                                          VALUES (:teacher_id, :class_id, :is_class_teacher, :academic_year)";
                    $class_insert_stmt = $pdo->prepare($class_insert_query);
                    $class_insert_stmt->bindParam(':teacher_id', $teacher_id, PDO::PARAM_INT);
                    $class_insert_stmt->bindParam(':class_id', $class_id, PDO::PARAM_INT);
                    $class_insert_stmt->bindParam(':is_class_teacher', $is_class_teacher, PDO::PARAM_INT);
                    $class_insert_stmt->bindParam(':academic_year', $academic_year);
                    $class_insert_stmt->execute();
                }
                
                // If assigning as class teacher, update the classes table
                if ($is_class_teacher) {
                    $update_class_query = "UPDATE classes SET class_teacher_id = :teacher_id WHERE id = :class_id";
                    $update_class_stmt = $pdo->prepare($update_class_query);
                    $update_class_stmt->bindParam(':teacher_id', $teacher_id, PDO::PARAM_INT);
                    $update_class_stmt->bindParam(':class_id', $class_id, PDO::PARAM_INT);
                    $update_class_stmt->execute();
                }
                
                // Assign subjects for this level
                foreach ($subject_ids as $subject_id) {
                    $subject_id = (int)$subject_id;
                    
                    // Check if subject assignment already exists
                    $subject_exists_query = "SELECT id FROM teacher_subjects WHERE teacher_id = :teacher_id AND subject_id = :subject_id AND level = :level";
                    $subject_exists_stmt = $pdo->prepare($subject_exists_query);
                    $subject_exists_stmt->bindParam(':teacher_id', $teacher_id, PDO::PARAM_INT);
                    $subject_exists_stmt->bindParam(':subject_id', $subject_id, PDO::PARAM_INT);
                    $subject_exists_stmt->bindParam(':level', $level_name);
                    $subject_exists_stmt->execute();
                    
                    if ($subject_exists_stmt->rowCount() == 0) {
                        $subject_insert_query = "INSERT INTO teacher_subjects (teacher_id, subject_id, level) VALUES (:teacher_id, :subject_id, :level)";
                        $subject_insert_stmt = $pdo->prepare($subject_insert_query);
                        $subject_insert_stmt->bindParam(':teacher_id', $teacher_id, PDO::PARAM_INT);
                        $subject_insert_stmt->bindParam(':subject_id', $subject_id, PDO::PARAM_INT);
                        $subject_insert_stmt->bindParam(':level', $level_name);
                        $subject_insert_stmt->execute();
                    }
                }
                
                $pdo->commit();
                echo json_encode(['success' => true, 'message' => 'Teacher assigned successfully']);
                
            } catch (Exception $e) {
                $pdo->rollBack();
                echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
            }
            exit();
            
        case 'remove_assignment':
            try {
                if (empty($_POST['class_id']) || empty($_POST['teacher_id'])) {
                    echo json_encode(['success' => false, 'message' => 'Missing required parameters']);
                    exit();
                }
                
                $class_id = (int)$_POST['class_id'];
                $teacher_id = (int)$_POST['teacher_id'];
                $is_class_teacher = isset($_POST['is_class_teacher']) ? (int)$_POST['is_class_teacher'] : 0;
                
                $pdo->beginTransaction();
                
                // Get class level for subject removal
                $level_query = "SELECT l.level_name FROM classes c JOIN level l ON c.level_id = l.level_id WHERE c.id = :class_id";
                $level_stmt = $pdo->prepare($level_query);
                $level_stmt->bindParam(':class_id', $class_id, PDO::PARAM_INT);
                $level_stmt->execute();
                $level_data = $level_stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($level_data) {
                    // Remove subject assignments for this level
                    $remove_subjects_query = "DELETE FROM teacher_subjects WHERE teacher_id = :teacher_id AND level = :level";
                    $remove_subjects_stmt = $pdo->prepare($remove_subjects_query);
                    $remove_subjects_stmt->bindParam(':teacher_id', $teacher_id, PDO::PARAM_INT);
                    $remove_subjects_stmt->bindParam(':level', $level_data['level_name']);
                    $remove_subjects_stmt->execute();
                }
                
                // Remove class assignment
                $remove_class_query = "DELETE FROM teacher_classes WHERE teacher_id = :teacher_id AND class_id = :class_id";
                $remove_class_stmt = $pdo->prepare($remove_class_query);
                $remove_class_stmt->bindParam(':teacher_id', $teacher_id, PDO::PARAM_INT);
                $remove_class_stmt->bindParam(':class_id', $class_id, PDO::PARAM_INT);
                $remove_class_stmt->execute();
                
                // If was class teacher, remove from classes table
                if ($is_class_teacher) {
                    $update_class_query = "UPDATE classes SET class_teacher_id = NULL WHERE id = :class_id AND class_teacher_id = :teacher_id";
                    $update_class_stmt = $pdo->prepare($update_class_query);
                    $update_class_stmt->bindParam(':class_id', $class_id, PDO::PARAM_INT);
                    $update_class_stmt->bindParam(':teacher_id', $teacher_id, PDO::PARAM_INT);
                    $update_class_stmt->execute();
                }
                
                $pdo->commit();
                echo json_encode(['success' => true, 'message' => 'Assignment removed successfully']);
                
            } catch (Exception $e) {
                $pdo->rollBack();
                echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
            }
            exit();
            
        case 'get_assignment_options':
            try {
                $teacher_id = (int)$_POST['teacher_id'];
                
                // Get available classes (not already assigned to this teacher)
                $classes_query = "SELECT c.id, c.section, l.level_name, c.room_number, c.class_teacher_id,
                                         CASE WHEN c.class_teacher_id IS NOT NULL THEN 1 ELSE 0 END as has_class_teacher
                                  FROM classes c 
                                  JOIN level l ON c.level_id = l.level_id
                                  WHERE c.status = 'Active' 
                                  AND c.id NOT IN (SELECT class_id FROM teacher_classes WHERE teacher_id = :teacher_id)
                                  ORDER BY l.level_name, c.section";
                $classes_stmt = $pdo->prepare($classes_query);
                $classes_stmt->bindParam(':teacher_id', $teacher_id, PDO::PARAM_INT);
                $classes_stmt->execute();
                $classes = $classes_stmt->fetchAll(PDO::FETCH_ASSOC);
                
                $subjects_query = "SELECT id, subject_name, applicable_levels FROM subjects WHERE status = 'Active' ORDER BY subject_name";
                $subjects_stmt = $pdo->prepare($subjects_query);
                $subjects_stmt->execute();
                $subjects = $subjects_stmt->fetchAll(PDO::FETCH_ASSOC);
                
                $class_teacher_query = "SELECT c.id, c.section, l.level_name 
                                       FROM classes c 
                                       JOIN level l ON c.level_id = l.level_id 
                                       WHERE c.class_teacher_id = :teacher_id AND c.status = 'Active'";
                $class_teacher_stmt = $pdo->prepare($class_teacher_query);
                $class_teacher_stmt->bindParam(':teacher_id', $teacher_id, PDO::PARAM_INT);
                $class_teacher_stmt->execute();
                $existing_class_teacher = $class_teacher_stmt->fetch(PDO::FETCH_ASSOC);
                
                echo json_encode([
                    'success' => true,
                    'classes' => $classes,
                    'subjects' => $subjects,
                    'existing_class_teacher' => $existing_class_teacher
                ]);
                
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => 'Error loading options: ' . $e->getMessage()]);
            }
            exit();

        case 'get_subjects_for_class':
            try {
                $class_id = (int)$_POST['class_id'];
                $teacher_id = (int)$_POST['teacher_id'];
                
                // Get class level
                $class_query = "SELECT l.level_name FROM classes c 
                               JOIN level l ON c.level_id = l.level_id 
                               WHERE c.id = :class_id";
                $class_stmt = $pdo->prepare($class_query);
                $class_stmt->bindParam(':class_id', $class_id, PDO::PARAM_INT);
                $class_stmt->execute();
                $class_data = $class_stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$class_data) {
                    echo json_encode(['success' => false, 'message' => 'Class not found']);
                    exit();
                }
                
                $level_name = $class_data['level_name'];
                
                // Get subjects applicable to this level
                $subjects_query = "SELECT s.id, s.subject_name, s.applicable_levels 
                                  FROM subjects s 
                                  WHERE s.status = 'Active' 
                                  ORDER BY s.subject_name";
                $subjects_stmt = $pdo->prepare($subjects_query);
                $subjects_stmt->execute();
                $all_subjects = $subjects_stmt->fetchAll(PDO::FETCH_ASSOC);
                
                $applicable_subjects = [];
                foreach ($all_subjects as $subject) {
                    if ($subject['applicable_levels']) {
                        $applicable_levels = json_decode($subject['applicable_levels'], true);
                        if (is_array($applicable_levels) && in_array($level_name, $applicable_levels)) {
                            $applicable_subjects[] = $subject;
                        }
                    }
                }
                
                // Check which subjects are already assigned to this class by other teachers
                $assigned_subjects_query = "SELECT DISTINCT ts.subject_id 
                                           FROM teacher_subjects ts 
                                           JOIN teacher_classes tc ON ts.teacher_id = tc.teacher_id 
                                           WHERE tc.class_id = :class_id AND ts.level = :level_name 
                                           AND ts.teacher_id != :teacher_id";
                $assigned_stmt = $pdo->prepare($assigned_subjects_query);
                $assigned_stmt->bindParam(':class_id', $class_id, PDO::PARAM_INT);
                $assigned_stmt->bindParam(':level_name', $level_name);
                $assigned_stmt->bindParam(':teacher_id', $teacher_id, PDO::PARAM_INT);
                $assigned_stmt->execute();
                $assigned_subject_ids = $assigned_stmt->fetchAll(PDO::FETCH_COLUMN);
                
                echo json_encode([
                    'success' => true,
                    'subjects' => $applicable_subjects,
                    'assigned_subjects' => $assigned_subject_ids,
                    'level_name' => $level_name
                ]);
                
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => 'Error loading subjects: ' . $e->getMessage()]);
            }
            exit();

        case 'assign_subject':
            try {
                // First check if subject exists
                $check_query = "SELECT id FROM subjects WHERE id = :subject_id AND status = 'Active'";
                $check_stmt = $pdo->prepare($check_query);
                $check_stmt->bindParam(':subject_id', $_POST['subject_id'], PDO::PARAM_INT);
                $check_stmt->execute();
                
                if ($check_stmt->rowCount() == 0) {
                    echo json_encode(['success' => false, 'message' => 'Selected subject does not exist or is inactive']);
                    exit();
                }
                
                // Check if assignment already exists
                $exists_query = "SELECT id FROM teacher_subjects WHERE teacher_id = :teacher_id AND subject_id = :subject_id AND level = :level";
                $exists_stmt = $pdo->prepare($exists_query);
                $exists_stmt->bindParam(':teacher_id', $_POST['teacher_id'], PDO::PARAM_INT);
                $exists_stmt->bindParam(':subject_id', $_POST['subject_id'], PDO::PARAM_INT);
                $exists_stmt->bindParam(':level', $_POST['level']);
                $exists_stmt->execute();
                
                if ($exists_stmt->rowCount() > 0) {
                    echo json_encode(['success' => false, 'message' => 'This subject is already assigned to the teacher for this level']);
                    exit();
                }
                
                // Insert new assignment
                $query = "INSERT INTO teacher_subjects (teacher_id, subject_id, level) VALUES (:teacher_id, :subject_id, :level)";
                $stmt = $pdo->prepare($query);
                $stmt->bindParam(':teacher_id', $_POST['teacher_id'], PDO::PARAM_INT);
                $stmt->bindParam(':subject_id', $_POST['subject_id'], PDO::PARAM_INT);
                $stmt->bindParam(':level', $_POST['level']);
                $result = $stmt->execute();
                echo json_encode(['success' => $result]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            }
            exit();
            
        case 'remove_subject':
            try {
                $query = "DELETE FROM teacher_subjects WHERE id = :assignment_id";
                $stmt = $pdo->prepare($query);
                $stmt->bindParam(':assignment_id', $_POST['assignment_id'], PDO::PARAM_INT);
                $result = $stmt->execute();
                echo json_encode(['success' => $result]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            }
            exit();
            
        case 'assign_class':
            try {
                // First check if class exists and is active
                $check_query = "SELECT id, class_teacher_id FROM classes WHERE id = :class_id AND status = 'Active'";
                $check_stmt = $pdo->prepare($check_query);
                $check_stmt->bindParam(':class_id', $_POST['class_id'], PDO::PARAM_INT);
                $check_stmt->execute();
                $class_data = $check_stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$class_data) {
                    echo json_encode(['success' => false, 'message' => 'Selected class does not exist or is inactive']);
                    exit();
                }
                
                // Check if class already has a class teacher
                if ($class_data['class_teacher_id'] && $_POST['is_class_teacher'] == 1) {
                    echo json_encode(['success' => false, 'message' => 'This class already has a class teacher assigned']);
                    exit();
                }
                
                // If assigning as class teacher, update the classes table
                if ($_POST['is_class_teacher'] == 1) {
                    $query = "UPDATE classes SET class_teacher_id = :teacher_id WHERE id = :class_id";
                    $stmt = $pdo->prepare($query);
                    $stmt->bindParam(':teacher_id', $_POST['teacher_id'], PDO::PARAM_INT);
                    $stmt->bindParam(':class_id', $_POST['class_id'], PDO::PARAM_INT);
                    $result = $stmt->execute();
                } else {
                    // For regular class assignments, we can still use teacher_classes table
                    // Check if assignment already exists in teacher_classes
                    $exists_query = "SELECT id FROM teacher_classes WHERE teacher_id = :teacher_id AND class_id = :class_id";
                    $exists_stmt = $pdo->prepare($exists_query);
                    $exists_stmt->bindParam(':teacher_id', $_POST['teacher_id'], PDO::PARAM_INT);
                    $exists_stmt->bindParam(':class_id', $_POST['class_id'], PDO::PARAM_INT);
                    $exists_stmt->execute();

                    if ($exists_stmt->rowCount() > 0) {
                        echo json_encode(['success' => false, 'message' => 'This class is already assigned to the teacher']);
                        exit();
                    }

                    $query = "INSERT INTO teacher_classes (teacher_id, class_id, is_class_teacher, academic_year) 
                              VALUES (:teacher_id, :class_id, 0, :academic_year)";
                    $stmt = $pdo->prepare($query);
                    $stmt->bindParam(':teacher_id', $_POST['teacher_id'], PDO::PARAM_INT);
                    $stmt->bindParam(':class_id', $_POST['class_id'], PDO::PARAM_INT);
                    $stmt->bindParam(':academic_year', $_POST['academic_year']);
                    $result = $stmt->execute();
                }
                
                echo json_encode(['success' => $result]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            }
            exit();
            
        case 'remove_class':
            try {
                $class_id = $_POST['class_id'];
                $teacher_id = $_POST['teacher_id'];
                $is_class_teacher = $_POST['is_class_teacher'];

                if ($is_class_teacher == 1) {
                    // Remove class teacher assignment
                    $query = "UPDATE classes SET class_teacher_id = NULL WHERE id = :class_id AND class_teacher_id = :teacher_id";
                    $stmt = $pdo->prepare($query);
                    $stmt->bindParam(':class_id', $class_id, PDO::PARAM_INT);
                    $stmt->bindParam(':teacher_id', $teacher_id, PDO::PARAM_INT);
                } else {
                    // Remove regular class assignment
                    $query = "DELETE FROM teacher_classes WHERE id = :assignment_id AND teacher_id = :teacher_id";
                    $stmt = $pdo->prepare($query);
                    $stmt->bindParam(':assignment_id', $_POST['assignment_id'], PDO::PARAM_INT);
                    $stmt->bindParam(':teacher_id', $teacher_id, PDO::PARAM_INT);
                }
                
                $result = $stmt->execute();
                echo json_encode(['success' => $result]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            }
            exit();
            
        case 'update_teacher_info':
            try {
                $data = [
                    'first_name' => $_POST['first_name'],
                    'last_name' => $_POST['last_name'],
                    'middle_name' => $_POST['middle_name'] ?? '',
                    'email' => $_POST['email'] ?? '',
                    'phone' => $_POST['phone'] ?? '',
                    'date_of_birth' => $_POST['date_of_birth'],
                    'gender' => $_POST['gender'],
                    'blood_group' => $_POST['blood_group'] ?? '',
                    'address' => $_POST['address'] ?? '',
                    'city' => $_POST['city'] ?? '',
                    'country' => $_POST['country'] ?? 'Ghana',
                    'qualification' => $_POST['qualification'] ?? '',
                    'specialization' => $_POST['specialization'] ?? '',
                    'experience_years' => $_POST['experience_years'] ?? 0,
                    'hire_date' => $_POST['hire_date'] ?? null,
                    'salary' => $_POST['salary'] ?? null,
                    'emergency_contact_name' => $_POST['emergency_contact_name'] ?? '',
                    'emergency_contact_phone' => $_POST['emergency_contact_phone'] ?? '',
                    'emergency_contact_relationship' => $_POST['emergency_contact_relationship'] ?? '',
                    'status' => $_POST['status'],
                    'notes' => $_POST['notes'] ?? ''
                ];
                
                $result = $teacher->updateTeacher($_POST['teacher_id'], $data);
                echo json_encode(['success' => $result]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            }
            exit();
            
        case 'get_available_subjects':
            $level = $_POST['level'] ?? '';
            $teacher_id = $_POST['teacher_id'] ?? 0;
            
            $query = "SELECT s.* FROM subjects s 
                      WHERE s.status = 'Active'
                      AND (s.applicable_levels IS NULL OR s.applicable_levels = '' OR s.applicable_levels LIKE :level)
                      AND s.id NOT IN (
                          SELECT COALESCE(ts.subject_id, 0) FROM teacher_subjects ts 
                          WHERE ts.teacher_id = :teacher_id AND ts.level = :level_direct
                      )
                      ORDER BY s.subject_name";
            $stmt = $pdo->prepare($query);
            $level_pattern = '%' . $level . '%';
            $stmt->bindParam(':level', $level_pattern);
            $stmt->bindParam(':level_direct', $level);
            $stmt->bindParam(':teacher_id', $teacher_id, PDO::PARAM_INT);
            $stmt->execute();
            $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode($subjects);
            exit();
            
        case 'get_available_classes':
            $teacher_id = $_POST['teacher_id'] ?? 0;
            
            $query = "SELECT c.*, l.level_name FROM classes c 
                      JOIN level l ON c.level_id = l.level_id
                      WHERE c.status = 'Active'
                      AND c.class_teacher_id IS NULL
                      AND c.id NOT IN (
                          SELECT COALESCE(tc.class_id, 0) FROM teacher_classes tc 
                          WHERE tc.teacher_id = :teacher_id
                      )
                      ORDER BY l.level_name, c.section";
            $stmt = $pdo->prepare($query);
            $stmt->bindParam(':teacher_id', $teacher_id, PDO::PARAM_INT);
            $stmt->execute();
            $classes = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode($classes);
            exit();
    }
}

// Get all teachers for the dropdown
$teachers_query = "SELECT id, teacher_id, first_name, last_name, status FROM teachers ORDER BY first_name, last_name";
$teachers_stmt = $pdo->prepare($teachers_query);
$teachers_stmt->execute();
$teachers = $teachers_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all subjects
$subjects_query = "SELECT * FROM subjects WHERE status = 'Active' ORDER BY subject_name";
$subjects_stmt = $pdo->prepare($subjects_query);
$subjects_stmt->execute();
$all_subjects = $subjects_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all classes
$classes_query = "
    SELECT c.*, l.level_name 
    FROM classes c
    JOIN level l ON c.level_id = l.level_id
    WHERE c.status = 'Active'
    ORDER BY l.level_name, c.section
";
$classes_stmt = $pdo->prepare($classes_query);
$classes_stmt->execute();
$all_classes = $classes_stmt->fetchAll(PDO::FETCH_ASSOC);


// Get teacher statistics
$stats = $teacher->getTeacherStats();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Management - EduSpark</title>
    <link href="../bootstrap-5.3.3-dist/css/bootstrap.min.css" rel="stylesheet">
    <link href='../fontawesome-free-6.7.2-web/css/all.min.css'  rel="stylesheet">
    
    <style>
        /* Main Content Styles */
        :root {
            --primary-color: #667eea;
            --secondary-color: #764ba2;
            --success-color: #43e97b;
            --warning-color: #ffc107;
            --danger-color: #ff4757;
            --info-color: #0dcaf0;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
        }

        .main-container {
            padding: 20px;
            max-width: 1400px;
            margin: 0 auto;
        }

        .page-header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: rgba(255, 255, 255, 0.9);
            border-radius: 15px;
            padding: 25px;
            text-align: center;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.15);
        }

        .stat-card i {
            font-size: 2.5rem;
            margin-bottom: 15px;
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .content-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            margin-bottom: 30px;
        }

        .teacher-selector {
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1), rgba(118, 75, 162, 0.1));
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            border: 1px solid rgba(102, 126, 234, 0.2);
        }

        .teacher-profile-card {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            text-align: center;
        }

        .teacher-avatar-large {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.2);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 2.5rem;
            font-weight: bold;
            margin: 0 auto 20px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }

        .management-tabs {
            border: none;
            margin-bottom: 30px;
        }

        .management-tabs .nav-link {
            border: none;
            color: #666;
            font-weight: 600;
            padding: 15px 25px;
            border-radius: 10px;
            margin-right: 10px;
            transition: all 0.3s ease;
            background: rgba(255, 255, 255, 0.7);
        }

        .management-tabs .nav-link.active {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.3);
        }

        .management-tabs .nav-link:hover:not(.active) {
            background: rgba(102, 126, 234, 0.1);
            transform: translateY(-2px);
        }

        .assignment-card {
            background: rgba(255, 255, 255, 0.9);
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
            border: 1px solid rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
        }

        .assignment-card:hover {
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            transform: translateY(-2px);
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);
            border: none;
            border-radius: 10px;
            padding: 12px 24px;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.4);
        }

        .btn-outline-danger:hover {
            transform: translateY(-1px);
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.25rem rgba(102, 126, 234, 0.25);
        }

        .modal-header {
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);
            color: white;
            border-radius: 10px 10px 0 0;
        }

        .modal-content {
            border-radius: 15px;
            border: none;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.2);
        }

        .subject-tag, .class-tag {
            display: inline-block;
            padding: 8px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            margin: 5px;
            transition: all 0.3s ease;
        }

        .subject-tag {
            background: rgba(102, 126, 234, 0.1);
            color: var(--primary-color);
            border: 1px solid rgba(102, 126, 234, 0.3);
        }

        .class-tag {
            background: rgba(25, 135, 84, 0.1);
            color: #198754;
            border: 1px solid rgba(25, 135, 84, 0.3);
        }

        .class-teacher-badge {
            background: rgba(255, 193, 7, 0.2);
            color: var(--warning-color);
            font-size: 0.7rem;
            padding: 2px 6px;
            border-radius: 8px;
            margin-left: 5px;
        }

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #666;
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 15px;
            opacity: 0.5;
        }

        .main-content {
            flex: 1;
            margin-left: 280px;
            transition: margin-left 0.3s ease;
            padding: 20px;
        }

        @media (max-width: 768px) {
            .main-container {
                padding: 10px;
            }
            
            .page-header, .content-card {
                padding: 20px;
            }
            
            .stats-grid {
                grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
                gap: 15px;
            }
            
            .management-tabs .nav-link {
                padding: 10px 15px;
                margin-right: 5px;
                margin-bottom: 10px;
            }

            .main-content {
                margin-left: 0 !important;
            }
        }
    </style>
</head>
<body>
    <div class="wrapper">
        <?php include '../includes/sidebar.php'; ?>
    
        <!-- Main Content -->
        <div class="main-content">
            <div class="main-container">
                <!-- Page Header -->
                <div class="page-header">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h1 class="h2 mb-2 text-gray-800">
                                <i class="fas fa-users-cog me-3"></i>Teacher Management Hub
                            </h1>
                            <p class="text-muted mb-0">Comprehensive teacher administration and assignment management</p>
                        </div>
                        <div>
                            <a href="add-teacher.php" class="btn btn-primary me-2">
                                <i class="fas fa-plus me-2"></i>Add Teacher
                            </a>
                            <a href="teacher-list.php" class="btn btn-outline-primary">
                                <i class="fas fa-list me-2"></i>View All Teachers
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Statistics Cards -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <i class="fas fa-chalkboard-teacher"></i>
                        <h3><?php echo $stats['total_active'] ?? 0; ?></h3>
                        <p>Active Teachers</p>
                    </div>
                    <div class="stat-card">
                        <i class="fas fa-book"></i>
                        <h3><?php echo count($all_subjects); ?></h3>
                        <p>Available Subjects</p>
                    </div>
                    <div class="stat-card">
                        <i class="fas fa-school"></i>
                        <h3><?php echo count($all_classes); ?></h3>
                        <p>Active Classes</p>
                    </div>
                    <div class="stat-card">
                        <i class="fas fa-user-graduate"></i>
                        <h3><?php echo $stats['by_experience']['New (0-2 years)'] ?? 0; ?></h3>
                        <p>New Teachers</p>
                    </div>
                    <div class="stat-card">
                        <i class="fas fa-award"></i>
                        <h3><?php echo $stats['by_experience']['Expert (10+ years)'] ?? 0; ?></h3>
                        <p>Expert Teachers</p>
                    </div>
                    <div class="stat-card">
                        <i class="fas fa-graduation-cap"></i>
                        <h3>GHS <?php echo number_format($stats['avg_salary'] ?? 0, 0); ?></h3>
                        <p>Average Salary</p>
                    </div>
                </div>

                <!-- Teacher Selector -->
                <div class="content-card">
                    <div class="teacher-selector">
                        <h4 class="mb-3"><i class="fas fa-search me-2"></i>Select Teacher to Manage</h4>
                        <div class="row">
                            <div class="col-md-8">
                                <select class="form-select form-select-lg" id="teacherSelect">
                                    <option value="">Choose a teacher to manage...</option>
                                    <?php foreach ($teachers as $t): ?>
                                    <option value="<?php echo $t['id']; ?>" data-status="<?php echo $t['status']; ?>">
                                        <?php echo htmlspecialchars($t['first_name'] . ' ' . $t['last_name'] . ' (' . $t['teacher_id'] . ')'); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <button class="btn btn-primary btn-lg w-100" id="loadTeacher">
                                    <i class="fas fa-arrow-right me-2"></i>Load Teacher
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Teacher Management Section (Hidden by default) -->
                <div id="teacherManagementSection" style="display: none;">
                    <!-- Teacher Profile Card -->
                    <div class="teacher-profile-card" id="teacherProfileCard">
                        <!-- Teacher profile will be loaded here -->
                    </div>

                    <!-- Management Tabs -->
                    <ul class="nav nav-tabs management-tabs" id="managementTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="info-tab" data-bs-toggle="tab" data-bs-target="#info-content" type="button" role="tab">
                                <i class="fas fa-user me-2"></i>Personal Information
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="assignments-tab" data-bs-toggle="tab" data-bs-target="#assignments-content" type="button" role="tab">
                                <i class="fas fa-link me-2"></i>Assignments
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="schedule-tab" data-bs-toggle="tab" data-bs-target="#schedule-content" type="button" role="tab">
                                <i class="fas fa-calendar me-2"></i>Schedule & Workload
                            </button>
                        </li>
                    </ul>

                    <!-- Tab Content -->
                    <div class="tab-content" id="managementTabsContent">
                        <!-- Personal Information Tab -->
                        <div class="tab-pane fade show active" id="info-content" role="tabpanel">
                            <div class="content-card">
                                <h4 class="mb-4"><i class="fas fa-user-edit me-2"></i>Edit Teacher Information</h4>
                                <form id="teacherInfoForm">
                                    <input type="hidden" id="teacher_id" name="teacher_id">
                                    
                                    <div class="row mb-3">
                                        <div class="col-md-4">
                                            <label for="first_name" class="form-label">First Name *</label>
                                            <input type="text" class="form-control" id="first_name" name="first_name" required>
                                        </div>
                                        <div class="col-md-4">
                                            <label for="middle_name" class="form-label">Middle Name</label>
                                            <input type="text" class="form-control" id="middle_name" name="middle_name">
                                        </div>
                                        <div class="col-md-4">
                                            <label for="last_name" class="form-label">Last Name *</label>
                                            <input type="text" class="form-control" id="last_name" name="last_name" required>
                                        </div>
                                    </div>
                                    
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label for="email" class="form-label">Email</label>
                                            <input type="email" class="form-control" id="email" name="email">
                                        </div>
                                        <div class="col-md-6">
                                            <label for="phone" class="form-label">Phone</label>
                                            <input type="text" class="form-control" id="phone" name="phone">
                                        </div>
                                    </div>
                                    
                                    <div class="row mb-3">
                                        <div class="col-md-3">
                                            <label for="gender" class="form-label">Gender *</label>
                                            <select class="form-select" id="gender" name="gender" required>
                                                <option value="Male">Male</option>
                                                <option value="Female">Female</option>
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <label for="date_of_birth" class="form-label">Date of Birth *</label>
                                            <input type="date" class="form-control" id="date_of_birth" name="date_of_birth" required>
                                        </div>
                                        <div class="col-md-3">
                                            <label for="blood_group" class="form-label">Blood Group</label>
                                            <select class="form-select" id="blood_group" name="blood_group">
                                                <option value="">Unknown</option>
                                                <option value="A+">A+</option>
                                                <option value="A-">A-</option>
                                                <option value="B+">B+</option>
                                                <option value="B-">B-</option>
                                                <option value="AB+">AB+</option>
                                                <option value="AB-">AB-</option>
                                                <option value="O+">O+</option>
                                                <option value="O-">O-</option>
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <label for="status" class="form-label">Status</label>
                                            <select class="form-select" id="status" name="status" required>
                                                <option value="Active">Active</option>
                                                <option value="Inactive">Inactive</option>
                                                <option value="On Leave">On Leave</option>
                                                <option value="Terminated">Terminated</option>
                                            </select>
                                        </div>
                                    </div>
                                    
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label for="qualification" class="form-label">Qualification</label>
                                            <input type="text" class="form-control" id="qualification" name="qualification">
                                        </div>
                                        <div class="col-md-6">
                                            <label for="specialization" class="form-label">Specialization</label>
                                            <input type="text" class="form-control" id="specialization" name="specialization">
                                        </div>
                                    </div>
                                    
                                    <div class="row mb-3">
                                        <div class="col-md-4">
                                            <label for="experience_years" class="form-label">Experience (Years)</label>
                                            <input type="number" class="form-control" id="experience_years" name="experience_years" min="0">
                                        </div>
                                        <div class="col-md-4">
                                            <label for="hire_date" class="form-label">Hire Date</label>
                                            <input type="date" class="form-control" id="hire_date" name="hire_date">
                                        </div>
                                        <div class="col-md-4">
                                            <label for="salary" class="form-label">Salary (GHS)</label>
                                            <input type="number" class="form-control" id="salary" name="salary" step="0.01" min="0">
                                        </div>
                                    </div>
                                    
                                    <div class="row mb-3">
                                        <div class="col-md-12">
                                            <label for="address" class="form-label">Address</label>
                                            <input type="text" class="form-control" id="address" name="address">
                                        </div>
                                    </div>
                                    
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label for="city" class="form-label">City</label>
                                            <input type="text" class="form-control" id="city" name="city">
                                        </div>
                                        <div class="col-md-6">
                                            <label for="country" class="form-label">Country</label>
                                            <input type="text" class="form-control" id="country" name="country" value="Ghana">
                                        </div>
                                    </div>
                                    
                                    <div class="row mb-3">
                                        <div class="col-md-12">
                                            <label for="notes" class="form-label">Notes</label>
                                            <textarea class="form-control" id="notes" name="notes" rows="3"></textarea>
                                        </div>
                                    </div>
                                    
                                    <div class="text-end">
                                        <button type="button" class="btn btn-primary" id="saveTeacherInfo">
                                            <i class="fas fa-save me-2"></i>Save Changes
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <!-- Assignments Tab -->
                        <div class="tab-pane fade" id="assignments-content" role="tabpanel">
                            <div class="content-card">
                                <div class="d-flex justify-content-between align-items-center mb-4">
                                    <h4><i class="fas fa-link me-2"></i>Class and Subject Assignments</h4>
                                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#assignTeacherModal">
                                        <i class="fas fa-plus me-2"></i>Assign to Class
                                    </button>
                                </div>
                                
                                <div id="teacherAssignments">
                                    <!-- Teacher assignments will be loaded here -->
                                </div>
                            </div>
                        </div>

                        <!-- Schedule & Workload Tab -->
                        <div class="tab-pane fade" id="schedule-content" role="tabpanel">
                            <div class="content-card">
                                <h4 class="mb-4"><i class="fas fa-calendar me-2"></i>Schedule & Workload Overview</h4>
                                
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="card">
                                            <div class="card-header">
                                                <h6><i class="fas fa-chart-bar me-2"></i>Workload Summary</h6>
                                            </div>
                                            <div class="card-body" id="workloadSummary">
                                                <!-- Workload summary will be loaded here -->
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="card">
                                            <div class="card-header">
                                                <h6><i class="fas fa-clock me-2"></i>Teaching Hours</h6>
                                            </div>
                                            <div class="card-body" id="teachingHours">
                                                <!-- Teaching hours will be loaded here -->
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Simplified Assignment Modal -->
            <div class="modal fade" id="assignTeacherModal" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title"><i class="fas fa-user-plus me-2"></i>Assign Teacher to Class & Subjects</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <form id="assignTeacherForm">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="assign_class_id" class="form-label">Class *</label>
                                            <select class="form-select" id="assign_class_id" name="class_id" required>
                                                <option value="">Select Class</option>
                                            </select>
                                            <div class="form-text">Choose the class this teacher will be assigned to</div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="assign_academic_year" class="form-label">Academic Year *</label>
                                            <input type="text" class="form-control" id="assign_academic_year" name="academic_year" value="2024-2025" required>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="subjectCheckboxes" class="form-label">Subjects to Teach *</label>
                                    <div id="subjectCheckboxes" class="border rounded p-3" style="max-height: 200px; overflow-y: auto;">
                                        <!-- Subject checkboxes will be loaded here -->
                                    </div>
                                    <div class="form-text">Select all subjects this teacher will teach in the selected class</div>
                                </div>
                                
                                <div class="mb-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="assign_is_class_teacher" name="is_class_teacher" value="1">
                                        <label class="form-check-label" for="assign_is_class_teacher">
                                            <strong>Make this teacher the Class Teacher</strong>
                                        </label>
                                        <div class="form-text">Class teachers have additional administrative responsibilities</div>
                                    </div>
                                </div>
                            </form>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="button" class="btn btn-primary" id="saveTeacherAssignment">
                                <i class="fas fa-save me-1"></i>Assign Teacher
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Assign Subject Modal (kept for backward compatibility or specific use cases if needed) -->
            <div class="modal fade" id="assignSubjectModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title"><i class="fas fa-book me-2"></i>Assign Subject</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <form id="assignSubjectForm">
                                <div class="mb-3">
                                    <label for="subject_level" class="form-label">Level *</label>
                                    <select class="form-select" id="subject_level" name="level" required>
                                        <option value="">Select Level</option>
                                        <option value="Creche">Creche</option>
                                        <option value="Nursery 1">Nursery 1</option>
                                        <option value="Nursery 2">Nursery 2</option>
                                        <option value="KG 1">KG 1</option>
                                        <option value="KG 2">KG 2</option>
                                        <option value="Primary 1">Primary 1</option>
                                        <option value="Primary 2">Primary 2</option>
                                        <option value="Primary 3">Primary 3</option>
                                        <option value="Primary 4">Primary 4</option>
                                        <option value="Primary 5">Primary 5</option>
                                        <option value="Primary 6">Primary 6</option>
                                        <option value="JHS 1">JHS 1</option>
                                        <option value="JHS 2">JHS 2</option>
                                        <option value="JHS 3">JHS 3</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label for="subject_id" class="form-label">Subject *</label>
                                    <select class="form-select" id="subject_id" name="subject_id" required>
                                        <option value="">Select Level First</option>
                                    </select>
                                </div>
                            </form>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="button" class="btn btn-primary" id="saveSubjectAssignment">
                                <i class="fas fa-save me-1"></i>Assign Subject
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Assign Class Modal (kept for backward compatibility or specific use cases if needed) -->
            <div class="modal fade" id="assignClassModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title"><i class="fas fa-chalkboard me-2"></i>Assign Class</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <form id="assignClassForm">
                                <div class="mb-3">
                                    <label for="class_id" class="form-label">Class *</label>
                                    <select class="form-select" id="class_id" name="class_id" required>
                                        <option value="">Select Class</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label for="academic_year" class="form-label">Academic Year *</label>
                                    <input type="text" class="form-control" id="academic_year" name="academic_year" value="2024-2025" required>
                                </div>
                                <div class="mb-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="is_class_teacher" name="is_class_teacher" value="1">
                                        <label class="form-check-label" for="is_class_teacher">
                                            Make this teacher the Class Teacher
                                        </label>
                                    </div>
                                </div>
                            </form>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="button" class="btn btn-primary" id="saveClassAssignment">
                                <i class="fas fa-save me-1"></i>Assign Class
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    
    <script>
        let currentTeacherId = null;

        // Handle submenu toggles
        document.addEventListener('DOMContentLoaded', function() {
            const submenuItems = document.querySelectorAll('.has-submenu > .nav-link');
            submenuItems.forEach(item => {
                item.addEventListener('click', function(e) {
                    e.preventDefault();
                    const parent = this.parentElement;
                    const isOpen = parent.classList.contains('open');
                    
                    // Close all other submenus
                    document.querySelectorAll('.has-submenu.open').forEach(openItem => {
                        if (openItem !== parent) {
                            openItem.classList.remove('open');
                        }
                    });
                    
                    // Toggle current submenu
                    parent.classList.toggle('open', !isOpen);
                });
            });
            
            // Handle sidebar toggle for mobile
            const sidebarToggle = document.getElementById('sidebarToggle');
            const sidebar = document.getElementById('sidebar');
            const overlay = document.createElement('div');
            overlay.className = 'sidebar-overlay';
            document.body.appendChild(overlay);
            
            sidebarToggle.addEventListener('click', function() {
                sidebar.classList.toggle('open');
                overlay.classList.toggle('show');
            });
            
            overlay.addEventListener('click', function() {
                sidebar.classList.remove('open');
                overlay.classList.remove('show');
            });
        });

        // Load teacher when button is clicked
        $('#loadTeacher').click(function() {
            const teacherId = $('#teacherSelect').val();
            if (teacherId) {
                loadTeacherDetails(teacherId);
            } else {
                showError('Please select a teacher first');
            }
        });

        function loadTeacherDetails(teacherId) {
            currentTeacherId = teacherId;
            
            $.ajax({
                url: '',
                method: 'POST',
                data: {
                    action: 'get_teacher_details',
                    id: teacherId
                },
                dataType: 'json',
                success: function(teacher) {
                    if (teacher) {
                        // Show management section
                        $('#teacherManagementSection').show();
                        
                        // Update teacher profile card
                        updateTeacherProfileCard(teacher);
                        
                        // Populate form fields
                        populateTeacherForm(teacher);
                        
                        // Load assignments
                        loadTeacherAssignments(teacher.assignments || []);
                        
                        // Update workload summary
                        updateWorkloadSummary(teacher);
                        
                        // Scroll to management section
                        document.getElementById('teacherManagementSection').scrollIntoView({
                            behavior: 'smooth'
                        });
                    } else {
                        showError('Teacher not found');
                    }
                },
                error: function(xhr, status, error) {
                    showError('Error loading teacher details: ' + error);
                }
            });
        }

        // Update teacher profile card
        function updateTeacherProfileCard(teacher) {
            const initials = teacher.first_name.charAt(0).toUpperCase() + teacher.last_name.charAt(0).toUpperCase();
            const age = calculateAge(teacher.date_of_birth);
            
            $('#teacherProfileCard').html(`
                <div class="teacher-avatar-large">${initials}</div>
                <h3>${teacher.first_name} ${teacher.last_name}</h3>
                <p class="mb-2">${teacher.teacher_id} • ${teacher.gender} • Age: ${age}</p>
                <p class="mb-0">${teacher.specialization || 'General'} • ${teacher.experience_years || 0} years experience</p>
            `);
        }

        // Populate teacher form
        function populateTeacherForm(teacher) {
            $('#teacher_id').val(teacher.id);
            $('#first_name').val(teacher.first_name);
            $('#middle_name').val(teacher.middle_name);
            $('#last_name').val(teacher.last_name);
            $('#email').val(teacher.email);
            $('#phone').val(teacher.phone);
            $('#gender').val(teacher.gender);
            $('#date_of_birth').val(teacher.date_of_birth);
            $('#blood_group').val(teacher.blood_group);
            $('#status').val(teacher.status);
            $('#qualification').val(teacher.qualification);
            $('#specialization').val(teacher.specialization);
            $('#experience_years').val(teacher.experience_years);
            $('#hire_date').val(teacher.hire_date);
            $('#salary').val(teacher.salary);
            $('#address').val(teacher.address);
            $('#city').val(teacher.city);
            $('#country').val(teacher.country);
            $('#notes').val(teacher.notes);
        }

        function loadTeacherAssignments(assignments) {
            let html = '';
            
            if (assignments && assignments.length > 0) {
                assignments.forEach(function(assignment) {
                    const subjects = assignment.subjects ? assignment.subjects.split(', ') : [];
                    const subjectTags = subjects.map(subject => `<span class="badge bg-info me-1">${subject}</span>`).join('');
                    
                    html += `
                        <div class="assignment-card">
                            <div class="d-flex justify-content-between align-items-start">
                                <div class="flex-grow-1">
                                    <div class="d-flex align-items-center mb-2">
                                        <span class="class-tag me-2">
                                            ${assignment.level_name} ${assignment.section}
                                            <small>(${assignment.room_number || 'No room'})</small>
                                        </span>
                                        ${assignment.is_class_teacher == 1 ? '<span class="badge bg-warning text-dark">Class Teacher</span>' : ''}
                                    </div>
                                    <div class="mb-2">
                                        <strong>Subjects:</strong> ${subjectTags || '<span class="text-muted">No subjects assigned</span>'}
                                    </div>
                                    <div class="small text-muted">Academic Year: ${assignment.academic_year || 'Not specified'}</div>
                                </div>
                                <button class="btn btn-outline-danger btn-sm" onclick="removeTeacherAssignment(${assignment.class_id}, ${assignment.is_class_teacher})">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </div>
                    `;
                });
            } else {
                html = `
                    <div class="empty-state">
                        <i class="fas fa-chalkboard-teacher"></i>
                        <h6>No assignments</h6>
                        <p>Click "Assign to Class" to assign this teacher to classes and subjects.</p>
                    </div>
                `;
            }
            
            $('#teacherAssignments').html(html);
        }

        // Update workload summary
        function updateWorkloadSummary(teacher) {
            const assignedClasses = teacher.assignments || [];
            const subjectCount = assignedClasses.reduce((sum, cls) => {
                return sum + (cls.subject_ids ? cls.subject_ids.split(',').length : 0);
            }, 0);
            const classCount = assignedClasses.length;
            const isClassTeacher = assignedClasses.some(c => c.is_class_teacher == 1);
            
            $('#workloadSummary').html(`
                <div class="row text-center">
                    <div class="col-6">
                        <h4 class="text-primary">${subjectCount}</h4>
                        <small>Subjects Assigned</small>
                    </div>
                    <div class="col-6">
                        <h4 class="text-success">${classCount}</h4>
                        <small>Classes Assigned</small>
                    </div>
                </div>
                <hr>
                <div class="text-center">
                    <span class="badge ${isClassTeacher ? 'bg-warning' : 'bg-secondary'}">
                        ${isClassTeacher ? 'Class Teacher Role Active' : 'Subject Teacher Role Active'}
                    </span>
                </div>
            `);
            
            $('#teachingHours').html(`
                <p><strong>Estimated Weekly Hours:</strong> ${subjectCount * 4} hours (approx.)</p>
                <p><strong>Class Responsibilities:</strong> ${classCount} classes</p>
                <p><strong>Administrative Load:</strong> ${isClassTeacher ? 'High (Class Teacher)' : 'Normal'}</p>
            `);
        }

        // Save teacher information
        $('#saveTeacherInfo').click(function() {
            const formData = new FormData(document.getElementById('teacherInfoForm'));
            formData.append('action', 'update_teacher_info');
            
            $.ajax({
                url: '',
                method: 'POST',
                data: Object.fromEntries(formData),
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        showSuccess('Teacher information updated successfully');
                        // Reload teacher details to reflect changes
                        loadTeacherDetails(currentTeacherId);
                    } else {
                        showError('Error updating teacher information: ' + (response.message || 'Unknown error'));
                    }
                },
                error: function(xhr, status, error) {
                    showError('Error updating teacher information: ' + error);
                }
            });
        });

        // Load available subjects when level is selected (for the old modal)
        $('#subject_level').change(function() {
            const level = $(this).val();
            if (level && currentTeacherId) {
                $.ajax({
                    url: '',
                    method: 'POST',
                    data: {
                        action: 'get_available_subjects',
                        level: level,
                        teacher_id: currentTeacherId
                    },
                    dataType: 'json',
                    success: function(subjects) {
                        let options = '<option value="">Select Subject</option>';
                        subjects.forEach(function(subject) {
                            options += `<option value="${subject.id}">${subject.subject_name}</option>`;
                        });
                        $('#subject_id').html(options);
                    },
                    error: function() {
                        showError('Error loading subjects');
                    }
                });
            }
        });

        $('#assignTeacherModal').on('show.bs.modal', function() {
            if (currentTeacherId) {
                $.ajax({
                    url: '',
                    method: 'POST',
                    data: {
                        action: 'get_assignment_options',
                        teacher_id: currentTeacherId
                    },
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            // Load classes
                            let classOptions = '<option value="">Select Class</option>';
                            response.classes.forEach(function(cls) {
                                const hasTeacher = cls.has_class_teacher ? ' (Has Class Teacher)' : '';
                                classOptions += `<option value="${cls.id}">${cls.level_name} ${cls.section} (${cls.room_number || 'No room'})${hasTeacher}</option>`;
                            });
                            $('#assign_class_id').html(classOptions);
                            
                            window.allSubjects = response.subjects; // Store all subjects for later use
                            $('#subjectCheckboxes').html('<div class="text-muted">Please select a class first</div>');
                            
                            const checkbox = $('#assign_is_class_teacher');
                            if (response.existing_class_teacher) {
                                checkbox.prop('checked', true);
                                checkbox.data('existing-class-teacher', true); // Store initial state
                                checkbox.prop('disabled', true); // Disable if already class teacher
                                checkbox.next('label').find('strong').text(`Already Class Teacher of ${response.existing_class_teacher.level_name} ${response.existing_class_teacher.section}`);
                            } else {
                                checkbox.prop('checked', false);
                                checkbox.data('existing-class-teacher', false); // Store initial state
                                checkbox.prop('disabled', false);
                                checkbox.next('label').find('strong').text('Make this teacher the Class Teacher');
                            }
                        } else {
                            showError('Error loading assignment options: ' + response.message);
                        }
                    },
                    error: function() {
                        showError('Error loading assignment options');
                    }
                });
            }
        });

        $('#assign_class_id').change(function() {
            const selectedOption = $(this).find('option:selected');
            const selectedText = selectedOption.text();
            const hasClassTeacher = selectedText.includes('(Has Class Teacher)');
            const checkbox = $('#assign_is_class_teacher');
            const selectedClassId = $(this).val();

            if (hasClassTeacher) {
                checkbox.prop('checked', false);
                checkbox.prop('disabled', true);
                checkbox.next('label').find('strong').text('This class already has a class teacher');
                
                // Show notification if checkbox was checked and now disabled
                if (checkbox.data('was-checked')) {
                    showError('Cannot assign as class teacher - this class already has one assigned.');
                    checkbox.data('was-checked', false); // Reset flag
                }
            } else {
                checkbox.prop('disabled', false);
                // Restore checked state if it was previously checked and not disabled
                if (checkbox.data('existing-class-teacher')) {
                    checkbox.prop('checked', true);
                } else {
                    checkbox.prop('checked', false);
                }
                checkbox.next('label').find('strong').text('Make this teacher the Class Teacher');
            }

            if (selectedClassId) {
                $.ajax({
                    url: '',
                    method: 'POST',
                    data: {
                        action: 'get_subjects_for_class',
                        class_id: selectedClassId,
                        teacher_id: currentTeacherId
                    },
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            let subjectCheckboxes = '';
                            
                            if (response.subjects.length > 0) {
                                response.subjects.forEach(function(subject) {
                                    const isAssigned = response.assigned_subjects.includes(subject.id.toString());
                                    const disabledAttr = isAssigned ? 'disabled' : '';
                                    const assignedText = isAssigned ? ' (Already assigned to another teacher)' : '';
                                    
                                    subjectCheckboxes += `
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" value="${subject.id}" 
                                                   id="subject_${subject.id}" name="subject_ids[]" ${disabledAttr}>
                                            <label class="form-check-label ${isAssigned ? 'text-muted' : ''}" for="subject_${subject.id}">
                                                ${subject.subject_name}${assignedText}
                                            </label>
                                        </div>
                                    `;
                                });
                            } else {
                                subjectCheckboxes = `<div class="text-muted">No subjects available for "${response.level_name}" level</div>`;
                            }
                            
                            $('#subjectCheckboxes').html(subjectCheckboxes);
                        } else {
                            showError('Error loading subjects: ' + response.message);
                            $('#subjectCheckboxes').html('<div class="text-danger">Error loading subjects</div>');
                        }
                    },
                    error: function() {
                        showError('Error loading subjects for selected class');
                        $('#subjectCheckboxes').html('<div class="text-danger">Error loading subjects</div>');
                    }
                });
            } else {
                $('#subjectCheckboxes').html('<div class="text-muted">Please select a class first</div>');
            }
        });

        $('#assign_is_class_teacher').change(function() {
            $(this).data('was-checked', $(this).is(':checked'));
            
            // Check if trying to assign as class teacher when class already has one
            const selectedOption = $('#assign_class_id').find('option:selected');
            const selectedText = selectedOption.text();
            const hasClassTeacher = selectedText.includes('(Has Class Teacher)');
            
            if ($(this).is(':checked') && hasClassTeacher) {
                $(this).prop('checked', false);
                showError('Cannot assign as class teacher - this class already has one assigned.');
            }
        });

        $('#saveTeacherAssignment').click(function() {
            const selectedSubjects = [];
            $('#subjectCheckboxes input[type="checkbox"]:checked').each(function() {
                selectedSubjects.push($(this).val());
            });
            
            if (selectedSubjects.length === 0) {
                showError('Please select at least one subject');
                return;
            }
            
            const formData = {
                action: 'assign_teacher',
                teacher_id: currentTeacherId,
                class_id: $('#assign_class_id').val(),
                subject_ids: selectedSubjects.join(','),
                academic_year: $('#assign_academic_year').val(),
                is_class_teacher: $('#assign_is_class_teacher').is(':checked') ? 1 : 0
            };
            
            $.ajax({
                url: '',
                method: 'POST',
                data: formData,
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        $('#assignTeacherModal').modal('hide');
                        loadTeacherDetails(currentTeacherId);
                        showSuccess(response.message || 'Teacher assigned successfully');
                    } else {
                        showError(response.message || 'Error assigning teacher');
                    }
                },
                error: function(xhr, status, error) {
                    showError('Error assigning teacher: ' + error);
                }
            });
        });

        // Save subject assignment (old modal)
        $('#saveSubjectAssignment').click(function() {
            const formData = new FormData(document.getElementById('assignSubjectForm'));
            formData.append('action', 'assign_subject');
            formData.append('teacher_id', currentTeacherId);
            
            $.ajax({
                url: '',
                method: 'POST',
                data: Object.fromEntries(formData),
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        $('#assignSubjectModal').modal('hide');
                        loadTeacherDetails(currentTeacherId);
                        showSuccess(response.message || 'Subject assigned successfully');
                    } else {
                        showError('Error assigning subject: ' + (response.message || 'Unknown error'));
                    }
                },
                error: function() {
                    showError('Error assigning subject');
                }
            });
        });

        // Save class assignment (old modal)
        $('#saveClassAssignment').click(function() {
            const formData = new FormData(document.getElementById('assignClassForm'));
            formData.append('action', 'assign_class');
            formData.append('teacher_id', currentTeacherId);
            formData.append('is_class_teacher', $('#is_class_teacher').is(':checked') ? 1 : 0);
            
            $.ajax({
                url: '',
                method: 'POST',
                data: Object.fromEntries(formData),
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        $('#assignClassModal').modal('hide');
                        loadTeacherDetails(currentTeacherId);
                        showSuccess(response.message || 'Class assigned successfully');
                    } else {
                        showError('Error assigning class: ' + (response.message || 'Unknown error'));
                    }
                },
                error: function() {
                    showError('Error assigning class');
                }
            });
        });

        function removeTeacherAssignment(classId, isClassTeacher) {
            if (confirm('Are you sure you want to remove this assignment? This will remove both the class and subject assignments.')) {
                $.ajax({
                    url: '',
                    method: 'POST',
                    data: {
                        action: 'remove_assignment',
                        class_id: classId,
                        teacher_id: currentTeacherId,
                        is_class_teacher: isClassTeacher
                    },
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            loadTeacherDetails(currentTeacherId);
                            showSuccess(response.message || 'Assignment removed successfully');
                        } else {
                            showError(response.message || 'Error removing assignment');
                        }
                    },
                    error: function(xhr, status, error) {
                        showError('Error removing assignment: ' + error);
                    }
                });
            }
        }

        // Remove subject assignment (old modal)
        function removeSubjectAssignment(assignmentId) {
            if (confirm('Are you sure you want to remove this subject assignment?')) {
                $.ajax({
                    url: '',
                    method: 'POST',
                    data: {
                        action: 'remove_subject',
                        assignment_id: assignmentId
                    },
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            loadTeacherDetails(currentTeacherId);
                            showSuccess('Subject assignment removed successfully');
                        } else {
                            showError('Error removing subject assignment');
                        }
                    },
                    error: function() {
                        showError('Error removing subject assignment');
                    }
                });
            }
        }

        // Remove class assignment (old modal)
        function removeClassAssignment(classId, isClassTeacher) {
            if (confirm('Are you sure you want to remove this class assignment?')) {
                $.ajax({
                    url: '',
                    method: 'POST',
                    data: {
                        action: 'remove_class',
                        class_id: classId,
                        teacher_id: currentTeacherId,
                        assignment_id: classId, // Assuming assignment_id is the same as class_id for class teacher removal
                        is_class_teacher: isClassTeacher
                    },
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            loadTeacherDetails(currentTeacherId);
                            showSuccess('Class assignment removed successfully');
                        } else {
                            showError('Error removing class assignment');
                        }
                    },
                    error: function() {
                        showError('Error removing class assignment');
                    }
                });
            }
        }

        // Calculate age helper function
        function calculateAge(dateOfBirth) {
            if (!dateOfBirth) return 0;
            const today = new Date();
            const birthDate = new Date(dateOfBirth);
            let age = today.getFullYear() - birthDate.getFullYear();
            const monthDiff = today.getMonth() - birthDate.getMonth();
            if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birthDate.getDate())) {
                age--;
            }
            return age;
        }

        function showError(message) {
            // Create a toast or alert for better UX
            const alertDiv = $(`
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i>${message}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            `);
            
            // Insert at top of page or in a designated alert container
            if ($('#alertContainer').length) {
                $('#alertContainer').html(alertDiv);
            } else {
                $('body').prepend(`<div id="alertContainer" class="container mt-3">${alertDiv[0].outerHTML}</div>`);
            }
            
            // Auto-dismiss after 5 seconds
            setTimeout(() => {
                alertDiv.alert('close');
            }, 5000);
        }

        function showSuccess(message) {
            const alertDiv = $(`
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i>${message}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            `);
            
            if ($('#alertContainer').length) {
                $('#alertContainer').html(alertDiv);
            } else {
                $('body').prepend(`<div id="alertContainer" class="container mt-3">${alertDiv[0].outerHTML}</div>`);
            }
            
            setTimeout(() => {
                alertDiv.alert('close');
            }, 3000);
        }

        // Reset forms when modals are closed
        $('#assignSubjectModal').on('hidden.bs.modal', function() {
            $('#assignSubjectForm')[0].reset();
            $('#subject_id').html('<option value="">Select Level First</option>');
        });

        $('#assignClassModal').on('hidden.bs.modal', function() {
            $('#assignClassForm')[0].reset();
        });

        $('#assignTeacherModal').on('hidden.bs.modal', function() {
            $('#assignTeacherForm')[0].reset();
            $('#assign_class_id').html('<option value="">Select Class</option>');
            $('#subjectCheckboxes').html(''); // Clear checkboxes
            $('#assign_is_class_teacher').prop('disabled', false).prop('checked', false); // Reset checkbox state
            $('#assign_is_class_teacher').data('was-checked', false); // Reset flag
            $('#assign_is_class_teacher').data('existing-class-teacher', false); // Reset flag
            $('#assign_is_class_teacher').next('label').find('strong').text('Make this teacher the Class Teacher');
        });
    </script>
</body>
</html>
