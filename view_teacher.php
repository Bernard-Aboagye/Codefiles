<?php
session_start();

// Check permissions
if (!isset($_SESSION['permissions']) || !in_array('teachers_view', $_SESSION['permissions'])) {
    http_response_code(403);
    echo '<div class="alert alert-danger">Access denied</div>';
    exit();
}

// Use the correct path to db.inc file
require '../includes/session_security.php';
require_once '../includes/dbh.inc.php';
require_once '../Classes/Teacher.php';

// Initialize teacher class with PDO connection
$teacher = new Teacher($pdo);

if (!isset($_GET['id']) || empty($_GET['id'])) {
    echo '<div class="alert alert-danger">Invalid teacher ID</div>';
    exit();
}

$teacher_id = (int)$_GET['id'];
$teacher_data = $teacher->getTeacherById($teacher_id);

if (!$teacher_data) {
    echo '<div class="alert alert-danger">Teacher not found</div>';
    exit();
}

// Get teacher subjects - FIXED QUERY
$subjects_query = "SELECT s.subject_name, ts.level 
                   FROM teacher_subjects ts 
                   LEFT JOIN subjects s ON ts.subject_id = s.id 
                   WHERE ts.teacher_id = :teacher_id 
                   ORDER BY ts.level, s.subject_name";
$subjects_stmt = $pdo->prepare($subjects_query);
$subjects_stmt->bindParam(':teacher_id', $teacher_id, PDO::PARAM_INT);
$subjects_stmt->execute();
$subjects = $subjects_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get teacher classes - FIXED QUERY
$classes_query = "
    SELECT 
        c.class_name, 
        l.level_name, 
        c.section, 
        c.room_number, 
        tc.is_class_teacher, 
        tc.academic_year
    FROM teacher_classes tc
    JOIN classes c ON tc.class_id = c.id
    JOIN level l ON c.level_id = l.level_id
    WHERE tc.teacher_id = :teacher_id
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

$classes_stmt = $pdo->prepare($classes_query);
$classes_stmt->bindParam(':teacher_id', $teacher_id, PDO::PARAM_INT);
$classes_stmt->execute();
$classes = $classes_stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<style>
.teacher-detail-avatar {
    width: 100px;
    height: 100px;
    border-radius: 50%;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 2.5rem;
    font-weight: bold;
    margin: 0 auto 20px;
    box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
}

.info-section {
    background: rgba(102, 126, 234, 0.05);
    border-radius: 10px;
    padding: 15px;
    margin-bottom: 20px;
}

.info-section h6 {
    color: #667eea;
    font-weight: 600;
    margin-bottom: 15px;
    border-bottom: 2px solid #667eea;
    padding-bottom: 5px;
}

.info-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 8px 0;
    border-bottom: 1px solid rgba(0, 0, 0, 0.05);
}

.info-row:last-child {
    border-bottom: none;
}

.info-label {
    font-weight: 500;
    color: #555;
    flex: 0 0 40%;
}

.info-value {
    flex: 1;
    text-align: right;
    color: #333;
}

.status-badge {
    padding: 4px 8px;
    border-radius: 12px;
    font-size: 0.8rem;
    font-weight: 600;
}

.status-active { background: rgba(67, 233, 123, 0.1); color: #43e97b; }
.status-inactive { background: rgba(255, 71, 87, 0.1); color: #ff4757; }
.status-on-leave { background: rgba(255, 193, 7, 0.1); color: #ffc107; }
.status-terminated { background: rgba(220, 53, 69, 0.1); color: #dc3545; }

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

.class-teacher-badge {
    background: rgba(255, 193, 7, 0.2);
    color: #ffc107;
    font-size: 0.7rem;
    padding: 2px 6px;
    border-radius: 8px;
    margin-left: 5px;
}
</style>

<div class="container-fluid">
    <!-- Teacher Header -->
    <div class="text-center mb-4">
        <div class="teacher-detail-avatar">
            <?php echo strtoupper(substr($teacher_data['first_name'], 0, 1) . substr($teacher_data['last_name'], 0, 1)); ?>
        </div>
        <h4 class="mb-1"><?php echo htmlspecialchars($teacher_data['first_name'] . ' ' . $teacher_data['last_name']); ?></h4>
        <p class="text-muted mb-2"><?php echo htmlspecialchars($teacher_data['teacher_id']); ?></p>
        <span class="status-badge status-<?php echo strtolower(str_replace(' ', '-', $teacher_data['status'])); ?>">
            <?php echo htmlspecialchars($teacher_data['status']); ?>
        </span>
    </div>

    <div class="row">
        <!-- Personal Information -->
        <div class="col-md-6">
            <div class="info-section">
                <h6><i class="fas fa-user me-2"></i>Personal Information</h6>
                <div class="info-row">
                    <span class="info-label">Full Name:</span>
                    <span class="info-value">
                        <?php echo htmlspecialchars(trim($teacher_data['first_name'] . ' ' . ($teacher_data['middle_name'] ?? '') . ' ' . $teacher_data['last_name'])); ?>
                    </span>
                </div>
                <div class="info-row">
                    <span class="info-label">Gender:</span>
                    <span class="info-value"><?php echo htmlspecialchars($teacher_data['gender']); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Date of Birth:</span>
                    <span class="info-value">
                        <?php echo $teacher_data['date_of_birth'] ? date('M d, Y', strtotime($teacher_data['date_of_birth'])) : 'Not specified'; ?>
                    </span>
                </div>
                <div class="info-row">
                    <span class="info-label">Age:</span>
                    <span class="info-value"><?php echo $teacher->calculateAge($teacher_data['date_of_birth']); ?> years</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Blood Group:</span>
                    <span class="info-value"><?php echo htmlspecialchars($teacher_data['blood_group'] ?: 'Not specified'); ?></span>
                </div>
            </div>

            <!-- Contact Information -->
            <div class="info-section">
                <h6><i class="fas fa-phone me-2"></i>Contact Information</h6>
                <div class="info-row">
                    <span class="info-label">Email:</span>
                    <span class="info-value">
                        <?php if ($teacher_data['email']): ?>
                            <a href="mailto:<?php echo htmlspecialchars($teacher_data['email']); ?>">
                                <?php echo htmlspecialchars($teacher_data['email']); ?>
                            </a>
                        <?php else: ?>
                            Not provided
                        <?php endif; ?>
                    </span>
                </div>
                <div class="info-row">
                    <span class="info-label">Phone:</span>
                    <span class="info-value">
                        <?php if ($teacher_data['phone']): ?>
                            <a href="tel:<?php echo htmlspecialchars($teacher_data['phone']); ?>">
                                <?php echo htmlspecialchars($teacher_data['phone']); ?>
                            </a>
                        <?php else: ?>
                            Not provided
                        <?php endif; ?>
                    </span>
                </div>
                <div class="info-row">
                    <span class="info-label">Address:</span>
                    <span class="info-value"><?php echo htmlspecialchars($teacher_data['address'] ?: 'Not provided'); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">City:</span>
                    <span class="info-value"><?php echo htmlspecialchars($teacher_data['city'] ?: 'Not specified'); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Country:</span>
                    <span class="info-value"><?php echo htmlspecialchars($teacher_data['country'] ?: 'Not specified'); ?></span>
                </div>
            </div>
        </div>

        <!-- Professional Information -->
        <div class="col-md-6">
            <div class="info-section">
                <h6><i class="fas fa-graduation-cap me-2"></i>Professional Information</h6>
                <div class="info-row">
                    <span class="info-label">Qualification:</span>
                    <span class="info-value"><?php echo htmlspecialchars($teacher_data['qualification'] ?: 'Not specified'); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Specialization:</span>
                    <span class="info-value"><?php echo htmlspecialchars($teacher_data['specialization'] ?: 'General'); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Experience:</span>
                    <span class="info-value"><?php echo $teacher_data['experience_years'] ?? 0; ?> years</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Hire Date:</span>
                    <span class="info-value">
                        <?php echo $teacher_data['hire_date'] ? date('M d, Y', strtotime($teacher_data['hire_date'])) : 'Not specified'; ?>
                    </span>
                </div>
                <div class="info-row">
                    <span class="info-label">Salary:</span>
                    <span class="info-value">
                        <?php echo $teacher_data['salary'] ? 'GHS ' . number_format($teacher_data['salary'], 2) : 'Not specified'; ?>
                    </span>
                </div>
            </div>

            <!-- Emergency Contact -->
            <div class="info-section">
                <h6><i class="fas fa-exclamation-triangle me-2"></i>Emergency Contact</h6>
                <div class="info-row">
                    <span class="info-label">Name:</span>
                    <span class="info-value"><?php echo htmlspecialchars($teacher_data['emergency_contact_name'] ?: 'Not provided'); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Phone:</span>
                    <span class="info-value">
                        <?php if ($teacher_data['emergency_contact_phone']): ?>
                            <a href="tel:<?php echo htmlspecialchars($teacher_data['emergency_contact_phone']); ?>">
                                <?php echo htmlspecialchars($teacher_data['emergency_contact_phone']); ?>
                            </a>
                        <?php else: ?>
                            Not provided
                        <?php endif; ?>
                    </span>
                </div>
                <div class="info-row">
                    <span class="info-label">Relationship:</span>
                    <span class="info-value"><?php echo htmlspecialchars($teacher_data['emergency_contact_relationship'] ?: 'Not specified'); ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- Subjects and Classes -->
    <div class="row">
        <!-- Subjects -->
        <div class="col-md-6">
            <div class="info-section">
                <h6><i class="fas fa-book me-2"></i>Subjects Taught</h6>
                <?php if (!empty($subjects)): ?>
                    <?php foreach ($subjects as $subject): ?>
                        <span class="subject-tag">
                            <?php echo htmlspecialchars($subject['subject_name'] ?: 'Unknown Subject'); ?>
                            <?php if ($subject['level']): ?>
                                <small>(<?php echo htmlspecialchars($subject['level']); ?>)</small>
                            <?php endif; ?>
                        </span>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="text-muted mb-0">No subjects assigned</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Classes -->
        <div class="col-md-6">
            <div class="info-section">
                <h6><i class="fas fa-chalkboard me-2"></i>Classes Assigned</h6>
                <?php if (!empty($classes)): ?>
                    <?php foreach ($classes as $class): ?>
                        <span class="class-tag">
                            <?php echo htmlspecialchars($class['level'] . ' ' . $class['section']); ?>
                            <?php if ($class['room_number']): ?>
                                <small>(<?php echo htmlspecialchars($class['room_number']); ?>)</small>
                            <?php endif; ?>
                            <?php if ($class['is_class_teacher']): ?>
                                <span class="class-teacher-badge">Class Teacher</span>
                            <?php endif; ?>
                        </span>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="text-muted mb-0">No classes assigned</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Notes -->
    <?php if (!empty($teacher_data['notes'])): ?>
    <div class="info-section">
        <h6><i class="fas fa-sticky-note me-2"></i>Notes</h6>
        <p class="mb-0"><?php echo nl2br(htmlspecialchars($teacher_data['notes'])); ?></p>
    </div>
    <?php endif; ?>

    <!-- Action Buttons -->
    <div class="text-center mt-4">
        <?php if (in_array('teachers_edit', $_SESSION['permissions'])): ?>
        <button class="btn btn-primary me-2" onclick="editTeacher(<?php echo $teacher_data['id']; ?>); $('#teacherModal').modal('hide');">
            <i class="fas fa-edit me-1"></i>Edit Teacher
        </button>
        <?php endif; ?>
        <button class="btn btn-secondary" data-bs-dismiss="modal">
            <i class="fas fa-times me-1"></i>Close
        </button>
    </div>
</div>
