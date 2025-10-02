<?php
session_start();

// Check permissions
if (!isset($_SESSION['permissions']) || !in_array('teachers_add', $_SESSION['permissions'])) {
    header('Location: ../signup/dashboard.php');
    exit();
}
require '../includes/session_security.php';
require_once '../includes/dbh.inc.php';
require_once '../Classes/Teacher.php';

$teacher = new Teacher($pdo);
$message = '';
$message_type = '';

// Get all subjects for dynamic loading
$subjects_query = "SELECT * FROM subjects WHERE status = 'Active' ORDER BY subject_name";
$subjects_stmt = $pdo->prepare($subjects_query);
$subjects_stmt->execute();
$all_subjects = $subjects_stmt->fetchAll(PDO::FETCH_ASSOC);


// Get all classes for assignment
$classes_query = "
    SELECT c.*, l.level_name
    FROM classes c
    LEFT JOIN level l ON c.level_id = l.level_id
    WHERE c.status = 'Active'
    ORDER BY c.section
";

$classes_stmt = $pdo->prepare($classes_query);
$classes_stmt->execute();
$all_classes = $classes_stmt->fetchAll(PDO::FETCH_ASSOC);


$level_query = "SELECT  * FROM level WHERE status = 'Active' ";
$level_stmt = $pdo->prepare($level_query);
$level_stmt->execute();
$all_level = $level_stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    try {
        // Validate required fields
        $required_fields = ['first_name', 'last_name', 'date_of_birth', 'gender', 'qualification', 'specialization', 'hire_date'];
        $errors = [];
        
        foreach ($required_fields as $field) {
            if (empty($_POST[$field])) {
                $errors[] = ucfirst(str_replace('_', ' ', $field)) . ' is required';
            }
        }
        
        // Validate email format if provided
        if (!empty($_POST['email']) && !filter_var($_POST['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Invalid email format';
        }
        
        // Validate date of birth
        $dob = DateTime::createFromFormat('Y-m-d', $_POST['date_of_birth']);
        if (!$dob || $dob > new DateTime()) {
            $errors[] = 'Invalid date of birth';
        }
        
        // Validate hire date
        $hire_date = DateTime::createFromFormat('Y-m-d', $_POST['hire_date']);
        if (!$hire_date) {
            $errors[] = 'Invalid hire date';
        }
        
        // Validate salary if provided
        if (!empty($_POST['salary']) && (!is_numeric($_POST['salary']) || $_POST['salary'] < 0)) {
            $errors[] = 'Invalid salary amount';
        }
        
        // Validate experience years
        if (!empty($_POST['experience_years']) && (!is_numeric($_POST['experience_years']) || $_POST['experience_years'] < 0)) {
            $errors[] = 'Invalid experience years';
        }
        
        // Handle profile picture upload
        $profile_picture = null;
        if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] == 0) {
            $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
            $max_size = 5 * 1024 * 1024; // 5MB
            
            if (!in_array($_FILES['profile_picture']['type'], $allowed_types)) {
                $errors[] = 'Profile picture must be a JPEG, PNG, or GIF image';
            } elseif ($_FILES['profile_picture']['size'] > $max_size) {
                $errors[] = 'Profile picture must be less than 5MB';
            } else {
                $upload_dir = '../uploads/teachers/';
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                $file_extension = pathinfo($_FILES['profile_picture']['name'], PATHINFO_EXTENSION);
                $profile_picture = uniqid() . '.' . $file_extension;
                $upload_path = $upload_dir . $profile_picture;
                
                if (!move_uploaded_file($_FILES['profile_picture']['tmp_name'], $upload_path)) {
                    $errors[] = 'Failed to upload profile picture';
                    $profile_picture = null;
                }
            }
        }
        
        if (empty($errors)) {
            // Start transaction
            $pdo->beginTransaction();
            
            try {
                // Generate teacher ID
                $teacher_id = $teacher->generateTeacherId();
                
                // Prepare data for insertion
                $teacher_data = [
                    'teacher_id' => $teacher_id,
                    'first_name' => trim($_POST['first_name']),
                    'last_name' => trim($_POST['last_name']),
                    'middle_name' => trim($_POST['middle_name']),
                    'email' => trim($_POST['email']),
                    'phone' => trim($_POST['phone']),
                    'date_of_birth' => $_POST['date_of_birth'],
                    'gender' => $_POST['gender'],
                    'blood_group' => $_POST['blood_group'],
                    'address' => trim($_POST['address']),
                    'city' => trim($_POST['city']),
                    'country' => trim($_POST['country']) ?: 'Ghana',
                    'qualification' => trim($_POST['qualification']),
                    'specialization' => trim($_POST['specialization']),
                    'experience_years' => !empty($_POST['experience_years']) ? (int)$_POST['experience_years'] : 0,
                    'hire_date' => $_POST['hire_date'],
                    'salary' => !empty($_POST['salary']) ? (float)$_POST['salary'] : null,
                    'emergency_contact_name' => trim($_POST['emergency_contact_name']),
                    'emergency_contact_phone' => trim($_POST['emergency_contact_phone']),
                    'emergency_contact_relationship' => trim($_POST['emergency_contact_relationship']),
                    'status' => $_POST['status'] ?: 'Active',
                    'notes' => trim($_POST['notes']),
                    'profile_picture' => $profile_picture
                ];
                
                // Add teacher to database
                if ($teacher->addTeacher($teacher_data)) {
                    // Get the newly created teacher's ID
                    $new_teacher_id = $pdo->lastInsertId();
                    
                    // Handle subject assignments
                    // Handle class assignments - make teacher a class teacher
                    if (!empty($_POST['class_assignments'])) {
                        foreach ($_POST['class_assignments'] as $class_id) {
                            if(!empty($class_id)){
                                $select_query='SELECT class_teacher_id FROM classes WHERE id = :class_id';
                                $select_stmt=$pdo->prepare($select_query);
                                $select_stmt->bindParam(':class_id', $class_id, PDO::PARAM_INT);
                                 $select_stmt->execute();
            
            $result = $select_stmt->fetch(PDO::FETCH_ASSOC);
            if ($result && !empty($result['class_teacher_id'])) {
                throw new Exception("This class already has a class teacher assigned.");
            }
                            
                            
                                $class_query = "UPDATE classes SET class_teacher_id = :teacher_id, updated_at = NOW() WHERE id = :class_id";
                                $class_stmt = $pdo->prepare($class_query);
                                $class_stmt->bindParam(':teacher_id', $new_teacher_id, PDO::PARAM_INT);
                                $class_stmt->bindParam(':class_id', $class_id, PDO::PARAM_INT);
                                $class_stmt->execute();
                            }
                        }
                    }
                    
                    $pdo->commit();
                    $message = 'Teacher added successfully! Teacher ID: ' . $teacher_id . '. You can now manage their assignments from the Teacher Management page.';
                    $message_type = 'success';
                    
                    // Store the new teacher ID for PDF generation
                    $new_teacher_db_id = $new_teacher_id;
                    
                    // Clear form data on success
                    $_POST = [];
                } else {
                    $pdo->rollback();
                    $message = 'Error adding teacher. Please try again.';
                    $message_type = 'danger';
                }
            } catch (Exception $e) {
                $pdo->rollback();
                throw $e;
            }
        } else {
            $message = implode('<br>', $errors);
            $message_type = 'danger';
        }
    } catch (Exception $e) {
        $message = 'Error: ' . $e->getMessage();
        $message_type = 'danger';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add New Teacher - EduSpark</title>
    <link href="../bootstrap-5.3.3-dist/css/bootstrap.min.css" rel="stylesheet">
    <link href='../fontawesome-free-6.7.2-web/css/all.min.css'  rel="stylesheet">
    
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
        }

        .main-content {
            margin-left: 280px;
            transition: margin-left 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            min-height: 100vh;
            padding: 0;
        }

        .main-content.sidebar-collapsed {
            margin-left: 70px;
        }

        .top-header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-bottom: 1px solid rgba(0, 0, 0, 0.1);
            padding: 20px 30px;
            box-shadow: 0 2px 20px rgba(0, 0, 0, 0.1);
        }

        .content-wrapper {
            padding: 30px;
        }

        .form-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            margin-bottom: 30px;
        }

        .section-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-weight: 600;
        }

        .section-header i {
            margin-right: 10px;
        }

        .form-control, .form-select {
            border-radius: 10px;
            border: 2px solid #e9ecef;
            padding: 12px 15px;
            transition: all 0.3s ease;
        }

        .form-control:focus, .form-select:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            border-radius: 10px;
            padding: 12px 30px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.3);
        }

        .btn-secondary {
            border-radius: 10px;
            padding: 12px 30px;
            font-weight: 600;
        }

        .btn-success {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            border: none;
            border-radius: 10px;
            padding: 12px 30px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-success:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(40, 167, 69, 0.3);
        }

        .required {
            color: #dc3545;
        }

        .form-floating > label {
            color: #6c757d;
        }

        .alert {
            border-radius: 15px;
            border: none;
            padding: 15px 20px;
        }

        .progress-steps {
            display: flex;
            justify-content: space-between;
            margin-bottom: 30px;
            padding: 0 20px;
        }

        .step {
            flex: 1;
            text-align: center;
            position: relative;
        }

        .step::before {
            content: '';
            position: absolute;
            top: 15px;
            left: 50%;
            right: -50%;
            height: 2px;
            background: #e9ecef;
            z-index: 1;
        }

        .step:last-child::before {
            display: none;
        }

        .step-circle {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: #e9ecef;
            color: #6c757d;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 10px;
            position: relative;
            z-index: 2;
            font-weight: bold;
            font-size: 14px;
        }

        .step.active .step-circle {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .step.completed .step-circle {
            background: #28a745;
            color: white;
        }

        .step.completed::before {
            background: #28a745;
        }

        .step-label {
            font-size: 12px;
            color: #6c757d;
            font-weight: 500;
        }

        .step.active .step-label {
            color: #667eea;
            font-weight: 600;
        }

        .profile-picture-upload {
            text-align: center;
            margin-bottom: 20px;
        }

        .profile-preview {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            border: 3px solid #e9ecef;
            margin: 0 auto 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f8f9fa;
            overflow: hidden;
        }

        .profile-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .profile-preview i {
            font-size: 48px;
            color: #6c757d;
        }

        .assignment-item {
            background: rgba(102, 126, 234, 0.1);
            border: 1px solid rgba(102, 126, 234, 0.3);
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 10px;
            position: relative;
        }

        .assignment-item .remove-btn {
            position: absolute;
            top: 10px;
            right: 10px;
            background: #dc3545;
            color: white;
            border: none;
            border-radius: 50%;
            width: 25px;
            height: 25px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
        }

        .subject-tag {
            display: inline-block;
            background: rgba(102, 126, 234, 0.1);
            color: #667eea;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.8rem;
            margin: 2px;
        }

        .class-tag {
            display: inline-block;
            background: rgba(25, 135, 84, 0.1);
            color: #198754;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.8rem;
            margin: 2px;
        }

        .pdf-actions {
            background: rgba(40, 167, 69, 0.1);
            border: 1px solid rgba(40, 167, 69, 0.3);
            border-radius: 15px;
            padding: 20px;
            margin-top: 20px;
            text-align: center;
        }

        .pdf-actions h6 {
            color: #28a745;
            margin-bottom: 15px;
        }

        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
            }
            
            .content-wrapper {
                padding: 15px;
            }
            
            .form-card {
                padding: 20px;
            }

            .progress-steps {
                padding: 0 10px;
            }

            .step-label {
                font-size: 10px;
            }
        }
    </style>
</head>
<body>
    <!-- Include Sidebar -->
    <?php include '../includes/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content" id="mainContent">
        <!-- Top Header -->
        <div class="top-header">
            <div class="d-flex justify-content-between align-items-center">
                <div class="d-flex align-items-center">
                    <button class="btn btn-link d-md-none" id="mobileSidebarToggle">
                        <i class="fas fa-bars"></i>
                    </button>
                    <div>
                        <h1 class="h3 mb-0 text-gray-800">Add New Teacher</h1>
                        <small class="text-muted">Faculty & Staff Management</small>
                    </div>
                </div>
                <div>
                    <a href="teacher-list.php" class="btn btn-secondary me-2">
                        <i class="fas fa-arrow-left me-2"></i>Back to Teachers
                    </a>
                    <a href="../exports/generate-teacher-pdf.php" class="btn btn-success" target="_blank">
                        <i class="fas fa-file-pdf me-2"></i>Blank Form PDF
                    </a>
                </div>
            </div>
        </div>

        <!-- Content -->
        <div class="content-wrapper">
            <!-- Progress Steps -->
            <div class="progress-steps">
                <div class="step active" id="step1">
                    <div class="step-circle">1</div>
                    <div class="step-label">Personal Info</div>
                </div>
                <div class="step" id="step2">
                    <div class="step-circle">2</div>
                    <div class="step-label">Professional Info</div>
                </div>
                <div class="step" id="step3">
                    <div class="step-circle">3</div>
                    <div class="step-label">Employment Details</div>
                </div>
                <div class="step" id="step4">
                    <div class="step-circle">4</div>
                    <div class="step-label">Class Teacher Assignment</div>
                </div>
                <div class="step" id="step5">
                    <div class="step-circle">5</div>
                    <div class="step-label">Review & Submit</div>
                </div>
            </div>

            <!-- Alert Messages -->
            <?php if (!empty($message)): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                <?php echo $message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                
                <?php if ($message_type === 'success' && isset($new_teacher_db_id)): ?>
                <div class="pdf-actions mt-3">
                    <h6><i class="fas fa-file-pdf me-2"></i>Generate Teacher Form PDF</h6>
                    <p class="mb-3">Generate a professional PDF form with the teacher's information for records.</p>
                    <a href="generate-teacher-pdf.php?id=<?php echo $new_teacher_db_id; ?>" class="btn btn-success me-2" target="_blank">
                        <i class="fas fa-eye me-1"></i>View PDF
                    </a>
                    <a href="generate-teacher-pdf.php?id=<?php echo $new_teacher_db_id; ?>&action=download" class="btn btn-outline-success">
                        <i class="fas fa-download me-1"></i>Download PDF
                    </a>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Add Teacher Form -->
            <form method="POST" id="addTeacherForm" enctype="multipart/form-data" novalidate>
                <!-- Step 1: Personal Information -->
                <div class="form-card step-content" id="step1-content">
                    <div class="section-header">
                        <i class="fas fa-user"></i>Personal Information
                    </div>
                    
                    <!-- Profile Picture Upload -->
                    <div class="profile-picture-upload">
                        <div class="profile-preview" id="profilePreview">
                            <i class="fas fa-user-tie"></i>
                        </div>
                        <div class="mb-3">
                            <label for="profile_picture" class="form-label">Profile Picture</label>
                            <input type="file" class="form-control" id="profile_picture" name="profile_picture" 
                                   accept="image/jpeg,image/png,image/gif" onchange="previewImage(this)">
                            <div class="form-text">Upload a JPEG, PNG, or GIF image (max 5MB)</div>
                        </div>
                    </div>
                    
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="form-floating">
                                <input type="text" class="form-control" id="first_name" name="first_name" 
                                       value="<?php echo htmlspecialchars($_POST['first_name'] ?? ''); ?>" required>
                                <label for="first_name">First Name <span class="required">*</span></label>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-floating">
                                <input type="text" class="form-control" id="middle_name" name="middle_name" 
                                       value="<?php echo htmlspecialchars($_POST['middle_name'] ?? ''); ?>">
                                <label for="middle_name">Middle Name</label>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-floating">
                                <input type="text" class="form-control" id="last_name" name="last_name" 
                                       value="<?php echo htmlspecialchars($_POST['last_name'] ?? ''); ?>" required>
                                <label for="last_name">Last Name <span class="required">*</span></label>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mt-3">
                        <div class="col-md-4">
                            <div class="form-floating">
                                <input type="date" class="form-control" id="date_of_birth" name="date_of_birth" 
                                       value="<?php echo htmlspecialchars($_POST['date_of_birth'] ?? ''); ?>" required>
                                <label for="date_of_birth">Date of Birth <span class="required">*</span></label>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-floating">
                                <select class="form-select" id="gender" name="gender" required>
                                    <option value="">Select Gender</option>
                                    <option value="Male" <?php echo (($_POST['gender'] ?? '') == 'Male') ? 'selected' : ''; ?>>Male</option>
                                    <option value="Female" <?php echo (($_POST['gender'] ?? '') == 'Female') ? 'selected' : ''; ?>>Female</option>
                                </select>
                                <label for="gender">Gender <span class="required">*</span></label>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-floating">
                                <select class="form-select" id="blood_group" name="blood_group">
                                    <option value="">Select Blood Group</option>
                                    <option value="A+" <?php echo (($_POST['blood_group'] ?? '') == 'A+') ? 'selected' : ''; ?>>A+</option>
                                    <option value="A-" <?php echo (($_POST['blood_group'] ?? '') == 'A-') ? 'selected' : ''; ?>>A-</option>
                                    <option value="B+" <?php echo (($_POST['blood_group'] ?? '') == 'B+') ? 'selected' : ''; ?>>B+</option>
                                    <option value="B-" <?php echo (($_POST['blood_group'] ?? '') == 'B-') ? 'selected' : ''; ?>>B-</option>
                                    <option value="AB+" <?php echo (($_POST['blood_group'] ?? '') == 'AB+') ? 'selected' : ''; ?>>AB+</option>
                                    <option value="AB-" <?php echo (($_POST['blood_group'] ?? '') == 'AB-') ? 'selected' : ''; ?>>AB-</option>
                                    <option value="O+" <?php echo (($_POST['blood_group'] ?? '') == 'O+') ? 'selected' : ''; ?>>O+</option>
                                    <option value="O-" <?php echo (($_POST['blood_group'] ?? '') == 'O-') ? 'selected' : ''; ?>>O-</option>
                                </select>
                                <label for="blood_group">Blood Group</label>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mt-3">
                        <div class="col-md-6">
                            <div class="form-floating">
                                <input type="email" class="form-control" id="email" name="email" 
                                       value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
                                <label for="email">Email Address</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-floating">
                                <input type="tel" class="form-control" id="phone" name="phone" 
                                       value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>">
                                <label for="phone">Phone Number</label>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mt-3">
                        <div class="col-md-8">
                            <div class="form-floating">
                                <textarea class="form-control" id="address" name="address" style="height: 100px"><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
                                <label for="address">Address</label>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-floating">
                                <input type="text" class="form-control" id="city" name="city" 
                                       value="<?php echo htmlspecialchars($_POST['city'] ?? ''); ?>">
                                <label for="city">City</label>
                            </div>
                            <div class="form-floating mt-3">
                                <input type="text" class="form-control" id="country" name="country" 
                                       value="<?php echo htmlspecialchars($_POST['country'] ?? 'Ghana'); ?>">
                                <label for="country">Country</label>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end mt-4">
                        <button type="button" class="btn btn-primary" onclick="nextStep(2)">
                            Next: Professional Info <i class="fas fa-arrow-right ms-2"></i>
                        </button>
                    </div>
                </div>

                <!-- Step 2: Professional Information -->
                <div class="form-card step-content d-none" id="step2-content">
                    <div class="section-header">
                        <i class="fas fa-graduation-cap"></i>Professional Information
                    </div>
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="form-floating">
                                <input type="text" class="form-control" id="qualification" name="qualification" 
                                       value="<?php echo htmlspecialchars($_POST['qualification'] ?? ''); ?>" required>
                                <label for="qualification">Highest Qualification <span class="required">*</span></label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-floating">
                                <input type="text" class="form-control" id="specialization" name="specialization" 
                                       value="<?php echo htmlspecialchars($_POST['specialization'] ?? ''); ?>" required>
                                <label for="specialization">Specialization/Subject Area <span class="required">*</span></label>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mt-3">
                        <div class="col-md-6">
                            <div class="form-floating">
                                <input type="number" class="form-control" id="experience_years" name="experience_years" 
                                       value="<?php echo htmlspecialchars($_POST['experience_years'] ?? '0'); ?>" min="0" max="50">
                                <label for="experience_years">Years of Experience</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-floating">
                                <select class="form-select" id="status" name="status">
                                    <option value="Active" <?php echo (($_POST['status'] ?? 'Active') == 'Active') ? 'selected' : ''; ?>>Active</option>
                                    <option value="Inactive" <?php echo (($_POST['status'] ?? '') == 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                                    <option value="On Leave" <?php echo (($_POST['status'] ?? '') == 'On Leave') ? 'selected' : ''; ?>>On Leave</option>
                                </select>
                                <label for="status">Employment Status</label>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between mt-4">
                        <button type="button" class="btn btn-secondary" onclick="prevStep(1)">
                            <i class="fas fa-arrow-left me-2"></i>Previous
                        </button>
                        <button type="button" class="btn btn-primary" onclick="nextStep(3)">
                            Next: Employment Details <i class="fas fa-arrow-right ms-2"></i>
                        </button>
                    </div>
                </div>

                <!-- Step 3: Employment Details -->
                <div class="form-card step-content d-none" id="step3-content">
                    <div class="section-header">
                        <i class="fas fa-briefcase"></i>Employment Details
                    </div>
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="form-floating">
                                <input type="date" class="form-control" id="hire_date" name="hire_date" 
                                       value="<?php echo htmlspecialchars($_POST['hire_date'] ?? date('Y-m-d')); ?>" required>
                                <label for="hire_date">Hire Date <span class="required">*</span></label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-floating">
                                <input type="number" class="form-control" id="salary" name="salary" 
                                       value="<?php echo htmlspecialchars($_POST['salary'] ?? ''); ?>" step="0.01" min="0">
                                <label for="salary">Monthly Salary (GHS)</label>
                            </div>
                        </div>
                    </div>

                    <!-- Emergency Contact -->
                    <h6 class="text-warning mb-3 mt-4">Emergency Contact</h6>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="form-floating">
                                <input type="text" class="form-control" id="emergency_contact_name" name="emergency_contact_name" 
                                       value="<?php echo htmlspecialchars($_POST['emergency_contact_name'] ?? ''); ?>">
                                <label for="emergency_contact_name">Full Name</label>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-floating">
                                <input type="tel" class="form-control" id="emergency_contact_phone" name="emergency_contact_phone" 
                                       value="<?php echo htmlspecialchars($_POST['emergency_contact_phone'] ?? ''); ?>">
                                <label for="emergency_contact_phone">Phone Number</label>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-floating">
                                <input type="text" class="form-control" id="emergency_contact_relationship" name="emergency_contact_relationship" 
                                       value="<?php echo htmlspecialchars($_POST['emergency_contact_relationship'] ?? ''); ?>">
                                <label for="emergency_contact_relationship">Relationship</label>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mt-3">
                        <div class="col-12">
                            <div class="form-floating">
                                <textarea class="form-control" id="notes" name="notes" style="height: 100px"><?php echo htmlspecialchars($_POST['notes'] ?? ''); ?></textarea>
                                <label for="notes">Additional Notes (Certifications, Awards, Special Skills, etc.)</label>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between mt-4">
                        <button type="button" class="btn btn-secondary" onclick="prevStep(2)">
                            <i class="fas fa-arrow-left me-2"></i>Previous
                        </button>
                        <button type="button" class="btn btn-primary" onclick="nextStep(4)">
                            Next: Class Teacher Assignment <i class="fas fa-arrow-right ms-2"></i>
                        </button>
                    </div>
                </div>

                <!-- Step 4: Class Teacher Assignment -->
                <div class="form-card step-content d-none" id="step4-content">
                    <div class="section-header">
                        <i class="fas fa-chalkboard-teacher"></i>Class Teacher Assignment
                    </div>
                    
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        <strong>Optional:</strong> Assign this teacher as a class teacher. You can do this now or later from the Teacher Management page.
                    </div>

                    <!-- Class Teacher Assignment -->
                    <div class="mb-4">
                        <h6 class="text-success mb-3">Class Teacher Assignment</h6>
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <strong>Note:</strong> Assigning a class will make this teacher the <strong>Class Teacher</strong> for that class.
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-md-9">
                                <select class="form-select" id="class_select">
                                    <option value="">Select Class to Assign as Class Teacher</option>
                                    <?php foreach ($all_classes as $class): ?>
                                    <option value="<?php echo $class['id']; ?>">
                                        <?php echo htmlspecialchars($class['level_name'] . ' ' . $class['section'] . ' (' . ($class['room_number'] ?: 'No room') . ')'); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <button type="button" class="btn btn-success w-100" onclick="addClassAssignment()">
                                    <i class="fas fa-plus me-1"></i>Assign as Class Teacher
                                </button>
                            </div>
                        </div>
                        <div id="classAssignments">
                            <!-- Class assignments will be added here -->
                        </div>
                    </div>

                    <div class="d-flex justify-content-between mt-4">
                        <button type="button" class="btn btn-secondary" onclick="prevStep(3)">
                            <i class="fas fa-arrow-left me-2"></i>Previous
                        </button>
                        <button type="button" class="btn btn-primary" onclick="nextStep(5)">
                            Next: Review & Submit <i class="fas fa-arrow-right ms-2"></i>
                        </button>
                    </div>
                </div>

                <!-- Step 5: Review & Submit -->
                <div class="form-card step-content d-none" id="step5-content">
                    <div class="section-header">
                        <i class="fas fa-check-circle"></i>Review & Submit
                    </div>
                    
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <strong>Review all information carefully before submitting.</strong> You can edit most details later from the Teacher Management page.
                    </div>

                    <div id="reviewContent">
                        <!-- Review content will be populated here -->
                    </div>

                    <div class="d-flex justify-content-between mt-4">
                        <button type="button" class="btn btn-secondary" onclick="prevStep(4)">
                            <i class="fas fa-arrow-left me-2"></i>Previous
                        </button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Add Teacher
                        </button>
                    </div>
                </div>

                <!-- Hidden inputs for assignments -->
                <div id="hiddenAssignments"></div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Available subjects data
        const allSubjects = <?php echo json_encode($all_subjects); ?>;
        const allClasses = <?php echo json_encode($all_classes); ?>;
        
        let classAssignments = [];

        // Handle sidebar collapse
        document.addEventListener('DOMContentLoaded', function() {
            const sidebar = document.getElementById('sidebar');
            const mainContent = document.getElementById('mainContent');
            const sidebarToggle = document.getElementById('sidebarToggle');
            const mobileSidebarToggle = document.getElementById('mobileSidebarToggle');

            if (sidebarToggle) {
                sidebarToggle.addEventListener('click', function() {
                    setTimeout(() => {
                        mainContent.classList.toggle('sidebar-collapsed', sidebar.classList.contains('collapsed'));
                    }, 150);
                });
            }

            if (mobileSidebarToggle) {
                mobileSidebarToggle.addEventListener('click', function() {
                    sidebar.classList.add('mobile-open');
                    document.getElementById('sidebarOverlay').classList.add('active');
                });
            }
        });

        // Profile picture preview
        function previewImage(input) {
            const preview = document.getElementById('profilePreview');
            
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    preview.innerHTML = `<img src="${e.target.result}" alt="Profile Preview">`;
                };
                
                reader.readAsDataURL(input.files[0]);
            } else {
                preview.innerHTML = '<i class="fas fa-user-tie"></i>';
            }
        }

        // Multi-step form navigation
        function nextStep(step) {
            // Validate current step before proceeding
            if (!validateCurrentStep()) {
                return;
            }

            // Hide all step contents
            document.querySelectorAll('.step-content').forEach(content => {
                content.classList.add('d-none');
            });

            // Show target step content
            document.getElementById(`step${step}-content`).classList.remove('d-none');

            // Update step indicators
            updateStepIndicators(step);

            // If going to review step, populate review content
            if (step === 5) {
                populateReviewContent();
            }
        }

        function prevStep(step) {
            // Hide all step contents
            document.querySelectorAll('.step-content').forEach(content => {
                content.classList.add('d-none');
            });

            // Show target step content
            document.getElementById(`step${step}-content`).classList.remove('d-none');

            // Update step indicators
            updateStepIndicators(step);
        }

        function updateStepIndicators(currentStep) {
            // Reset all steps
            document.querySelectorAll('.step').forEach((step, index) => {
                step.classList.remove('active', 'completed');
                
                if (index + 1 < currentStep) {
                    step.classList.add('completed');
                } else if (index + 1 === currentStep) {
                    step.classList.add('active');
                }
            });
        }

        function validateCurrentStep() {
            const activeStep = document.querySelector('.step-content:not(.d-none)');
            const requiredFields = activeStep.querySelectorAll('[required]');
            let isValid = true;

            requiredFields.forEach(field => {
                if (!field.value.trim()) {
                    field.classList.add('is-invalid');
                    isValid = false;
                } else {
                    field.classList.remove('is-invalid');
                }
            });

            if (!isValid) {
                alert('Please fill in all required fields before proceeding.');
            }

            return isValid;
        }

        // Subject level change handler
        document.getElementById('subject_level').addEventListener('change', function() {
            const level = this.value;
            const subjectSelect = document.getElementById('subject_select');
            
            if (level) {
                // Filter subjects based on level
                const availableSubjects = allSubjects.filter(subject => {
                    if (!subject.applicable_levels) return true;
                    return subject.applicable_levels.includes(level);
                });
                
                let options = '<option value="">Select Subject</option>';
                availableSubjects.forEach(subject => {
                    // Check if already assigned
                    const alreadyAssigned = subjectAssignments.some(assignment => 
                        assignment.subject_id == subject.id && assignment.level === level
                    );
                    
                    if (!alreadyAssigned) {
                        options += `<option value="${subject.id}">${subject.subject_name}</option>`;
                    }
                });
                
                subjectSelect.innerHTML = options;
            } else {
                subjectSelect.innerHTML = '<option value="">Select Level First</option>';
            }
        });

        // Add subject assignment
        function addSubjectAssignment() {
            const level = document.getElementById('subject_level').value;
            const subjectId = document.getElementById('subject_select').value;
            const subjectSelect = document.getElementById('subject_select');
            
            if (!level || !subjectId) {
                alert('Please select both level and subject');
                return;
            }
            
            const subjectName = subjectSelect.options[subjectSelect.selectedIndex].text;
            
            // Add to assignments array
            subjectAssignments.push({
                subject_id: subjectId,
                subject_name: subjectName,
                level: level
            });
            
            // Update display
            updateSubjectAssignmentsDisplay();
            
            // Reset selectors
            document.getElementById('subject_level').value = '';
            document.getElementById('subject_select').innerHTML = '<option value="">Select Level First</option>';
        }

        // Add class assignment
        function addClassAssignment() {
            const classId = document.getElementById('class_select').value;
            const classSelect = document.getElementById('class_select');
            
            if (!classId) {
                alert('Please select a class');
                return;
            }
            
            const className = classSelect.options[classSelect.selectedIndex].text;
            
            // Check if already assigned
            if (classAssignments.some(assignment => assignment.class_id == classId)) {
                alert('This class is already assigned');
                return;
            }
            
            // Add to assignments array
            classAssignments.push({
                class_id: classId,
                class_name: className
            });
            
            // Update display
            updateClassAssignmentsDisplay();
            
            // Reset selector
            document.getElementById('class_select').value = '';
        }

        // Update subject assignments display
        function updateSubjectAssignmentsDisplay() {
            const container = document.getElementById('subjectAssignments');
            let html = '';
            
            subjectAssignments.forEach((assignment, index) => {
                html += `
                    <div class="assignment-item">
                        <button type="button" class="remove-btn" onclick="removeSubjectAssignment(${index})">
                            <i class="fas fa-times"></i>
                        </button>
                        <span class="subject-tag">${assignment.subject_name} (${assignment.level})</span>
                    </div>
                `;
            });
            
            container.innerHTML = html;
            updateHiddenAssignments();
        }

        // Update class assignments display
        function updateClassAssignmentsDisplay() {
            const container = document.getElementById('classAssignments');
            let html = '';
            
            classAssignments.forEach((assignment, index) => {
                html += `
                    <div class="assignment-item">
                        <button type="button" class="remove-btn" onclick="removeClassAssignment(${index})">
                            <i class="fas fa-times"></i>
                        </button>
                        <span class="class-tag"><i class="fas fa-crown me-1"></i>Class Teacher: ${assignment.class_name}</span>
                    </div>
                `;
            });
            
            container.innerHTML = html;
            updateHiddenAssignments();
        }

        // Remove subject assignment
        function removeSubjectAssignment(index) {
            subjectAssignments.splice(index, 1);
            updateSubjectAssignmentsDisplay();
        }

        // Remove class assignment
        function removeClassAssignment(index) {
            classAssignments.splice(index, 1);
            updateClassAssignmentsDisplay();
        }

        // Update hidden form inputs for assignments
        function updateHiddenAssignments() {
            const container = document.getElementById('hiddenAssignments');
            let html = '';
            
            // Add class assignments only
            classAssignments.forEach(assignment => {
                html += `<input type="hidden" name="class_assignments[]" value="${assignment.class_id}">`;
            });
            
            container.innerHTML = html;
        }

        // Populate review content
        function populateReviewContent() {
            const reviewContainer = document.getElementById('reviewContent');
            
            let html = `
                <div class="row">
                    <div class="col-md-6">
                        <h6 class="text-primary">Personal Information</h6>
                        <p><strong>Name:</strong> ${document.getElementById('first_name').value} ${document.getElementById('middle_name').value} ${document.getElementById('last_name').value}</p>
                        <p><strong>Date of Birth:</strong> ${document.getElementById('date_of_birth').value}</p>
                        <p><strong>Gender:</strong> ${document.getElementById('gender').value}</p>
                        <p><strong>Email:</strong> ${document.getElementById('email').value || 'Not provided'}</p>
                        <p><strong>Phone:</strong> ${document.getElementById('phone').value || 'Not provided'}</p>
                    </div>
                    <div class="col-md-6">
                        <h6 class="text-primary">Professional Information</h6>
                        <p><strong>Qualification:</strong> ${document.getElementById('qualification').value}</p>
                        <p><strong>Specialization:</strong> ${document.getElementById('specialization').value}</p>
                        <p><strong>Experience:</strong> ${document.getElementById('experience_years').value} years</p>
                        <p><strong>Hire Date:</strong> ${document.getElementById('hire_date').value}</p>
                        <p><strong>Salary:</strong> ${document.getElementById('salary').value ? 'GHS ' + document.getElementById('salary').value : 'Not specified'}</p>
                    </div>
                </div>
            `;
            
            // Removed subject assignments from review
            if (classAssignments.length > 0) {
                html += `
                    <div class="mt-3">
                        <h6 class="text-primary">Class Teacher Assignment</h6>
                        <div>
                `;
                classAssignments.forEach(assignment => {
                    html += `<span class="class-tag"><i class="fas fa-crown me-1"></i>${assignment.class_name}</span>`;
                });
                html += `</div></div>`;
            }
            
            reviewContainer.innerHTML = html;
        }

        // Form validation
        document.getElementById('addTeacherForm').addEventListener('submit', function(e) {
            const form = this;
            
            if (!form.checkValidity()) {
                e.preventDefault();
                e.stopPropagation();
            }
            
            form.classList.add('was-validated');
        });

        // Real-time validation
        document.querySelectorAll('input[required], select[required]').forEach(field => {
            field.addEventListener('blur', function() {
                if (this.value.trim()) {
                    this.classList.remove('is-invalid');
                    this.classList.add('is-valid');
                } else {
                    this.classList.remove('is-valid');
                    this.classList.add('is-invalid');
                }
            });
        });

        // Email validation
        document.querySelectorAll('input[type="email"]').forEach(field => {
            field.addEventListener('blur', function() {
                if (this.value && !this.value.match(/^[^\s@]+@[^\s@]+\.[^\s@]+$/)) {
                    this.classList.add('is-invalid');
                } else if (this.value) {
                    this.classList.remove('is-invalid');
                    this.classList.add('is-valid');
                }
            });
        });

        // Phone validation (basic)
        document.querySelectorAll('input[type="tel"]').forEach(field => {
            field.addEventListener('blur', function() {
                if (this.value && !this.value.match(/^[\d\s\-\+()]+$/)) {
                    this.classList.add('is-invalid');
                } else if (this.value) {
                    this.classList.remove('is-invalid');
                    this.classList.add('is-valid');
                }
            });
        });

        // Auto-format phone numbers
        document.querySelectorAll('input[type="tel"]').forEach(field => {
            field.addEventListener('input', function() {
                // Remove non-numeric characters except +, -, (, ), and spaces
                this.value = this.value.replace(/[^\d\s\-\+()]/g, '');
            });
        });

        // Salary validation
        document.getElementById('salary').addEventListener('input', function() {
            if (this.value && (isNaN(this.value) || parseFloat(this.value) < 0)) {
                this.classList.add('is-invalid');
            } else if (this.value) {
                this.classList.remove('is-invalid');
                this.classList.add('is-valid');
            }
        });

        // Experience years validation
        document.getElementById('experience_years').addEventListener('input', function() {
            if (this.value && (isNaN(this.value) || parseInt(this.value) < 0 || parseInt(this.value) > 50)) {
                this.classList.add('is-invalid');
            } else if (this.value) {
                this.classList.remove('is-invalid');
                this.classList.add('is-valid');
            }
        });
    </script>
</body>
</html>
