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
require_once '../Classes/Teacher.php';

// Initialize teacher class with PDO connection
$teacher = new Teacher($pdo);

// Handle AJAX requests
if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    switch ($_POST['action']) {
        case 'delete':
            $result = $teacher->deleteTeacher($_POST['id']);
            echo json_encode(['success' => $result]);
            exit();
            
        case 'update_status':
            $result = $teacher->updateStatus($_POST['id'], $_POST['status']);
            echo json_encode(['success' => $result]);
            exit();
        
        case 'get_teacher':
            $teacher_data = $teacher->getTeacherById($_POST['id']);
            echo json_encode($teacher_data);
            exit();
            
        case 'quick_update':
            $id = $_POST['teacher_id'];
            
            // Get existing teacher data
            $existing_teacher = $teacher->getTeacherById($id);
            
            if (!$existing_teacher) {
                echo json_encode(['success' => false, 'message' => 'Teacher not found']);
                exit();
            }
            
            // Prepare data for update
            $data = [
                'first_name' => $_POST['first_name'],
                'last_name' => $_POST['last_name'],
                'middle_name' => $_POST['middle_name'] ?? $existing_teacher['middle_name'],
                'email' => $_POST['email'] ?? $existing_teacher['email'],
                'phone' => $_POST['phone'] ?? $existing_teacher['phone'],
                'date_of_birth' => $_POST['date_of_birth'] ?? $existing_teacher['date_of_birth'],
                'gender' => $_POST['gender'] ?? $existing_teacher['gender'],
                'blood_group' => $_POST['blood_group'] ?? $existing_teacher['blood_group'],
                'address' => $_POST['address'] ?? $existing_teacher['address'],
                'city' => $_POST['city'] ?? $existing_teacher['city'],
                'country' => $_POST['country'] ?? $existing_teacher['country'],
                'qualification' => $_POST['qualification'] ?? $existing_teacher['qualification'],
                'specialization' => $_POST['specialization'] ?? $existing_teacher['specialization'],
                'experience_years' => $_POST['experience_years'] ?? $existing_teacher['experience_years'],
                'hire_date' => $_POST['hire_date'] ?? $existing_teacher['hire_date'],
                'salary' => $_POST['salary'] ?? $existing_teacher['salary'],
                'emergency_contact_name' => $_POST['emergency_contact_name'] ?? $existing_teacher['emergency_contact_name'],
                'emergency_contact_phone' => $_POST['emergency_contact_phone'] ?? $existing_teacher['emergency_contact_phone'],
                'emergency_contact_relationship' => $_POST['emergency_contact_relationship'] ?? $existing_teacher['emergency_contact_relationship'],
                'status' => $_POST['status'],
                'notes' => $_POST['notes'] ?? $existing_teacher['notes']
            ];
            
            try {
                $result = $teacher->updateTeacher($id, $data);
                echo json_encode(['success' => $result]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            }
            exit();
    }
}

// Get filter parameters
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 15;
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$specialization_filter = isset($_GET['specialization']) ? $_GET['specialization'] : '';

// Get teachers and pagination info
$teachers_stmt = $teacher->getTeachers($page, $limit, $search, $status_filter, $specialization_filter);
$total_teachers = $teacher->getTotalCount($search, $status_filter, $specialization_filter);
$total_pages = ceil($total_teachers / $limit);

// Get specializations for filter dropdown
$specializations_stmt = $teacher->getAllSpecializations();

// Get teacher statistics
$stats = $teacher->getTeacherStats();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teachers Management - EduSpark (Creche to JHS)</title>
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

        .page-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .filters-section {
            background: rgba(102, 126, 234, 0.05);
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 25px;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            border-radius: 10px;
            padding: 10px 20px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.3);
        }

        .table-responsive {
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }

        .table {
            margin-bottom: 0;
        }

        .table thead th {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            font-weight: 600;
            padding: 15px;
        }

        .table tbody td {
            padding: 15px;
            vertical-align: middle;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }

        .table tbody tr:hover {
            background-color: rgba(102, 126, 234, 0.05);
        }

        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .status-active { background: rgba(67, 233, 123, 0.1); color: #43e97b; }
        .status-inactive { background: rgba(255, 71, 87, 0.1); color: #ff4757; }
        .status-on-leave { background: rgba(255, 193, 7, 0.1); color: #ffc107; }
        .status-terminated { background: rgba(220, 53, 69, 0.1); color: #dc3545; }

        .experience-badge {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: 600;
        }

        .exp-new { background: rgba(255, 193, 7, 0.2); color: #ffc107; }
        .exp-junior { background: rgba(13, 202, 240, 0.2); color: #0dcaf0; }
        .exp-senior { background: rgba(25, 135, 84, 0.2); color: #198754; }
        .exp-expert { background: rgba(102, 16, 242, 0.2); color: #6610f2; }

        .action-buttons .btn {
            margin: 0 2px;
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 0.8rem;
        }

        .teacher-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            margin-right: 10px;
        }

        .teacher-info {
            display: flex;
            align-items: center;
        }

        /* Stats Cards Carousel Styles */
        .stats-carousel-container {
            position: relative;
            margin-bottom: 30px;
        }

        .stats-cards {
            display: flex;
            overflow-x: hidden;
            scroll-behavior: smooth;
            gap: 20px;
            padding: 10px 0;
            -ms-overflow-style: none;
            scrollbar-width: none;
        }

        .stats-cards::-webkit-scrollbar {
            display: none;
        }

        .stat-card {
            flex: 0 0 200px;
            background: rgba(255, 255, 255, 0.9);
            border-radius: 15px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }

        .stat-card i {
            font-size: 2rem;
            margin-bottom: 10px;
        }

        .stat-card h3 {
            margin: 0;
            font-size: 1.8rem;
            font-weight: bold;
        }

        .stat-card p {
            margin: 0;
            color: #666;
            font-size: 0.9rem;
        }

        .carousel-nav {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            width: 40px;
            height: 40px;
            background: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            cursor: pointer;
            z-index: 10;
            transition: all 0.3s ease;
        }

        .carousel-nav:hover {
            background: #f8f9fa;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }

        .carousel-prev {
            left: -20px;
        }

        .carousel-next {
            right: -20px;
        }

        .carousel-indicator {
            display: flex;
            justify-content: center;
            margin-top: 15px;
        }

        .carousel-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #ccc;
            margin: 0 5px;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .carousel-dot.active {
            background: #667eea;
            transform: scale(1.3);
        }

        /* Edit Modal Styles */
        .edit-modal-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 10px 10px 0 0;
        }

        .edit-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 2rem;
            font-weight: bold;
            margin: 0 auto 20px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }

        .nav-tabs .nav-link {
            border: none;
            color: #666;
            font-weight: 500;
            padding: 10px 15px;
            border-radius: 0;
            transition: all 0.3s ease;
        }

        .nav-tabs .nav-link.active {
            color: #667eea;
            border-bottom: 2px solid #667eea;
            background: transparent;
        }

        .nav-tabs .nav-link:hover:not(.active) {
            background: rgba(102, 126, 234, 0.05);
        }

        .form-label {
            font-weight: 500;
            color: #555;
        }

        .form-control:focus, .form-select:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.25rem rgba(102, 126, 234, 0.25);
        }

        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
            }
            
            .content-wrapper {
                padding: 15px;
            }
            
            .filters-section {
                padding: 15px;
            }

            .stat-card {
                flex: 0 0 150px;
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
                        <h1 class="h3 mb-0 text-gray-800">Teachers Management</h1>
                        <small class="text-muted">Faculty & Staff Administration</small>
                    </div>
                </div>
                <div>
                    <?php if (in_array('teachers_add', $_SESSION['permissions'])): ?>
                    <a href="add-teacher.php" class="btn btn-primary">
                        <i class="fas fa-plus me-2"></i>Add New Teacher
                    </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Content -->
        <div class="content-wrapper">
            <!-- Statistics Cards Carousel -->
            <div class="stats-carousel-container">
                <div class="carousel-nav carousel-prev" id="prevBtn">
                    <i class="fas fa-chevron-left"></i>
                </div>
                
                <div class="stats-cards" id="statsCarousel">
                    <!-- First set of cards -->
                    <div class="stat-card">
                        <i class="fas fa-chalkboard-teacher text-primary"></i>
                        <h3><?php echo $stats['total_active'] ?? 0; ?></h3>
                        <p>Active Teachers</p>
                    </div>
                    <div class="stat-card">
                        <i class="fas fa-user-tie text-success"></i>
                        <h3><?php echo $stats['by_status']['active'] ?? 0; ?></h3>
                        <p>Full Time</p>
                    </div>
                    <div class="stat-card">
                        <i class="fas fa-user-clock text-warning"></i>
                        <h3><?php echo $stats['by_status']['on leave'] ?? 0; ?></h3>
                        <p>On Leave</p>
                    </div>
                    <div class="stat-card">
                        <i class="fas fa-graduation-cap text-info"></i>
                        <h3><?php echo number_format($stats['avg_salary'] ?? 0, 0); ?></h3>
                        <p>Avg. Salary (GHS)</p>
                    </div>
                    <div class="stat-card">
                        <i class="fas fa-user-graduate text-secondary"></i>
                        <h3><?php echo $stats['by_experience']['New (0-2 years)'] ?? 0; ?></h3>
                        <p>New Teachers</p>
                    </div>
                    <div class="stat-card">
                        <i class="fas fa-award text-danger"></i>
                        <h3><?php echo $stats['by_experience']['Expert (10+ years)'] ?? 0; ?></h3>
                        <p>Expert Teachers</p>
                    </div>
                    
                    <!-- Second set of cards -->
                    <div class="stat-card">
                        <i class="fas fa-users text-primary"></i>
                        <h3><?php echo $stats['by_experience']['Junior (3-5 years)'] ?? 0; ?></h3>
                        <p>Junior Teachers</p>
                    </div>
                    <div class="stat-card">
                        <i class="fas fa-user-check text-success"></i>
                        <h3><?php echo $stats['by_experience']['Senior (6-10 years)'] ?? 0; ?></h3>
                        <p>Senior Teachers</p>
                    </div>
                    <div class="stat-card">
                        <i class="fas fa-user-times text-danger"></i>
                        <h3><?php echo $stats['by_status']['inactive'] ?? 0; ?></h3>
                        <p>Inactive</p>
                    </div>
                    <div class="stat-card">
                        <i class="fas fa-user-slash text-secondary"></i>
                        <h3><?php echo $stats['by_status']['terminated'] ?? 0; ?></h3>
                        <p>Terminated</p>
                    </div>
                </div>
                
                <div class="carousel-nav carousel-next" id="nextBtn">
                    <i class="fas fa-chevron-right"></i>
                </div>
                
                <div class="carousel-indicator" id="carouselIndicator">
                    <div class="carousel-dot active" data-index="0"></div>
                    <div class="carousel-dot" data-index="1"></div>
                </div>
            </div>

            <div class="page-card">
                <!-- Filters Section -->
                <div class="filters-section">
                    <form method="GET" class="row g-3">
                        <div class="col-md-4">
                            <label for="search" class="form-label">Search Teachers</label>
                            <input type="text" class="form-control" id="search" name="search" 
                                   value="<?php echo htmlspecialchars($search); ?>" 
                                   placeholder="Name, ID, Email, or Phone">
                        </div>
                        <div class="col-md-3">
                            <label for="specialization" class="form-label">Specialization</label>
                            <select class="form-select" id="specialization" name="specialization">
                                <option value="">All Specializations</option>
                                <?php while ($spec_row = $specializations_stmt->fetch(PDO::FETCH_ASSOC)): ?>
                                <option value="<?php echo $spec_row['specialization']; ?>" 
                                        <?php echo $specialization_filter == $spec_row['specialization'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($spec_row['specialization']); ?>
                                </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="status" class="form-label">Status</label>
                            <select class="form-select" id="status" name="status">
                                <option value="">All Status</option>
                                <option value="Active" <?php echo $status_filter == 'Active' ? 'selected' : ''; ?>>Active</option>
                                <option value="Inactive" <?php echo $status_filter == 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                                <option value="On Leave" <?php echo $status_filter == 'On Leave' ? 'selected' : ''; ?>>On Leave</option>
                                <option value="Terminated" <?php echo $status_filter == 'Terminated' ? 'selected' : ''; ?>>Terminated</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">&nbsp;</label>
                            <div class="d-grid">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-search me-1"></i>Filter
                                </button>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- Results Summary -->
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <span class="text-muted">
                            Showing <?php echo (($page - 1) * $limit) + 1; ?> to 
                            <?php echo min($page * $limit, $total_teachers); ?> of 
                            <?php echo $total_teachers; ?> teachers
                        </span>
                    </div>
                    <div>
                        <select class="form-select form-select-sm" style="width: auto;" onchange="changeLimit(this.value)">
                            <option value="15" <?php echo $limit == 15 ? 'selected' : ''; ?>>15 per page</option>
                            <option value="25" <?php echo $limit == 25 ? 'selected' : ''; ?>>25 per page</option>
                            <option value="50" <?php echo $limit == 50 ? 'selected' : ''; ?>>50 per page</option>
                        </select>
                    </div>
                </div>

                <!-- Teachers Table -->
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Teacher</th>
                                <th>Teacher ID</th>
                                <th>Specialization</th>
                                <th>Experience</th>
                                <th>Subjects & Levels</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($teachers_stmt->rowCount() > 0): ?>
                                <?php while ($row = $teachers_stmt->fetch(PDO::FETCH_ASSOC)): ?>
                                <tr>
                                    <td>
                                        <div class="teacher-info">
                                            <div class="teacher-avatar">
                                                <?php echo strtoupper(substr($row['first_name'], 0, 1) . substr($row['last_name'], 0, 1)); ?>
                                            </div>
                                            <div>
                                                <div class="fw-bold">
                                                    <?php echo htmlspecialchars($row['first_name'] . ' ' . $row['last_name']); ?>
                                                </div>
                                                <small class="text-muted">
                                                    <?php echo $row['gender']; ?> • 
                                                    Age: <?php echo $teacher->calculateAge($row['date_of_birth']); ?>
                                                </small>
                                                <div class="text-muted small"><?php echo htmlspecialchars($row['email']); ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark"><?php echo htmlspecialchars($row['teacher_id']); ?></span>
                                    </td>
                                    <td>
                                        <div>
                                            <strong><?php echo htmlspecialchars($row['specialization'] ?: 'General'); ?></strong>
                                        </div>
                                        <small class="text-muted"><?php echo htmlspecialchars($row['qualification']); ?></small>
                                    </td>
                                    <td>
                                        <?php 
                                        $exp_years = $row['experience_years'];
                                        $exp_class = 'exp-new';
                                        $exp_text = 'New';
                                        if ($exp_years > 10) {
                                            $exp_class = 'exp-expert';
                                            $exp_text = 'Expert';
                                        } elseif ($exp_years > 5) {
                                            $exp_class = 'exp-senior';
                                            $exp_text = 'Senior';
                                        } elseif ($exp_years > 2) {
                                            $exp_class = 'exp-junior';
                                            $exp_text = 'Junior';
                                        }
                                        ?>
                                        <span class="experience-badge <?php echo $exp_class; ?>">
                                            <?php echo $exp_text; ?>
                                        </span>
                                        <div class="text-muted small"><?php echo $exp_years; ?> years</div>
                                    </td>
                                    <td>
                                        <div class="small">
                                            <strong>Subjects:</strong> <?php echo htmlspecialchars($row['subjects'] ?: 'None assigned'); ?>
                                        </div>
                                        <div class="text-muted small">
                                            <strong>Levels:</strong> <?php echo htmlspecialchars($row['levels'] ?: 'None assigned'); ?>
                                        </div>
                                        <div class="text-muted small">
                                            <strong>Classes:</strong> <?php echo $row['classes_count']; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="status-badge status-<?php echo strtolower(str_replace(' ', '-', $row['status'])); ?>">
                                            <?php echo htmlspecialchars($row['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <button class="btn btn-sm btn-outline-primary" onclick="viewTeacher(<?php echo $row['id']; ?>)">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <?php if (in_array('teachers_edit', $_SESSION['permissions'])): ?>
                                            <button class="btn btn-sm btn-outline-warning" onclick="editTeacher(<?php echo $row['id']; ?>)">
                                                <i class="fas fa-edit"></i> Edit
                                            </button>
                                            <?php endif; ?>
                                            <div class="btn-group">
                                                <button class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown">
                                                    <i class="fas fa-cog"></i>
                                                </button>
                                                <ul class="dropdown-menu">
                                                    <li><a class="dropdown-item" href="#" onclick="changeStatus(<?php echo $row['id']; ?>, 'Active')">Mark Active</a></li>
                                                    <li><a class="dropdown-item" href="#" onclick="changeStatus(<?php echo $row['id']; ?>, 'Inactive')">Mark Inactive</a></li>
                                                    <li><a class="dropdown-item" href="#" onclick="changeStatus(<?php echo $row['id']; ?>, 'On Leave')">Mark On Leave</a></li>
                                                    <li><hr class="dropdown-divider"></li>
                                                    <?php if (in_array('teachers_edit', $_SESSION['permissions'])): ?>
                                                    <li><a class="dropdown-item" href="edit-teacher.php?id=<?php echo $row['id']; ?>">Full Edit</a></li>
                                                    <?php endif; ?>
                                                    <?php if (in_array('teachers_delete', $_SESSION['permissions'])): ?>
                                                    <li><a class="dropdown-item text-danger" href="#" onclick="deleteTeacher(<?php echo $row['id']; ?>)">Delete</a></li>
                                                    <?php endif; ?>
                                                </ul>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="text-center py-4">
                                        <i class="fas fa-chalkboard-teacher fa-3x text-muted mb-3"></i>
                                        <h5 class="text-muted">No teachers found</h5>
                                        <p class="text-muted">Try adjusting your search criteria or add new teachers.</p>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                <nav aria-label="Teachers pagination">
                    <ul class="pagination justify-content-center">
                        <?php if ($page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>">
                                <i class="fas fa-chevron-left"></i>
                            </a>
                        </li>
                        <?php endif; ?>

                        <?php
                        $start = max(1, $page - 2);
                        $end = min($total_pages, $page + 2);
                        
                        for ($i = $start; $i <= $end; $i++):
                        ?>
                        <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                            <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>">
                                <?php echo $i; ?>
                            </a>
                        </li>
                        <?php endfor; ?>

                        <?php if ($page < $total_pages): ?>
                        <li class="page-item">
                            <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>">
                                <i class="fas fa-chevron-right"></i>
                            </a>
                        </li>
                        <?php endif; ?>
                    </ul>
                </nav>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Teacher Details Modal -->
    <div class="modal fade" id="teacherModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Teacher Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="teacherModalBody">
                    <!-- Teacher details will be loaded here -->
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Teacher Modal -->
    <div class="modal fade" id="editTeacherModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header edit-modal-header">
                    <h5 class="modal-title">Edit Teacher</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="edit-avatar" id="teacherInitials"></div>
                    
                    <ul class="nav nav-tabs mb-4" id="editTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="basic-tab" data-bs-toggle="tab" data-bs-target="#basic-info" type="button" role="tab">Basic Info</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="professional-tab" data-bs-toggle="tab" data-bs-target="#professional-info" type="button" role="tab">Professional</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="emergency-tab" data-bs-toggle="tab" data-bs-target="#emergency-info" type="button" role="tab">Emergency Contact</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="additional-tab" data-bs-toggle="tab" data-bs-target="#additional-info" type="button" role="tab">Additional</button>
                        </li>
                    </ul>
                    
                    <form id="editTeacherForm">
                        <input type="hidden" id="edit_id" name="teacher_id">
                        
                        <div class="tab-content" id="editTabsContent">
                            <!-- Basic Info Tab -->
                            <div class="tab-pane fade show active" id="basic-info" role="tabpanel">
                                <div class="row mb-3">
                                    <div class="col-md-4">
                                        <label for="edit_first_name" class="form-label">First Name</label>
                                        <input type="text" class="form-control" id="edit_first_name" name="first_name" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="edit_middle_name" class="form-label">Middle Name</label>
                                        <input type="text" class="form-control" id="edit_middle_name" name="middle_name">
                                    </div>
                                    <div class="col-md-4">
                                        <label for="edit_last_name" class="form-label">Last Name</label>
                                        <input type="text" class="form-control" id="edit_last_name" name="last_name" required>
                                    </div>
                                </div>
                                
                                <div class="row mb-3">
                                    <div class="col-md-4">
                                        <label for="edit_gender" class="form-label">Gender</label>
                                        <select class="form-select" id="edit_gender" name="gender" required>
                                            <option value="Male">Male</option>
                                            <option value="Female">Female</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="edit_date_of_birth" class="form-label">Date of Birth</label>
                                        <input type="date" class="form-control" id="edit_date_of_birth" name="date_of_birth" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="edit_blood_group" class="form-label">Blood Group</label>
                                        <select class="form-select" id="edit_blood_group" name="blood_group">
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
                                </div>
                                
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label for="edit_email" class="form-label">Email</label>
                                        <input type="email" class="form-control" id="edit_email" name="email">
                                    </div>
                                    <div class="col-md-6">
                                        <label for="edit_phone" class="form-label">Phone</label>
                                        <input type="text" class="form-control" id="edit_phone" name="phone">
                                    </div>
                                </div>
                                
                                <div class="row mb-3">
                                    <div class="col-md-12">
                                        <label for="edit_address" class="form-label">Address</label>
                                        <input type="text" class="form-control" id="edit_address" name="address">
                                    </div>
                                </div>
                                
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label for="edit_city" class="form-label">City</label>
                                        <input type="text" class="form-control" id="edit_city" name="city">
                                    </div>
                                    <div class="col-md-6">
                                        <label for="edit_country" class="form-label">Country</label>
                                        <input type="text" class="form-control" id="edit_country" name="country" value="Ghana">
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Professional Info Tab -->
                            <div class="tab-pane fade" id="professional-info" role="tabpanel">
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label for="edit_teacher_id" class="form-label">Teacher ID</label>
                                        <input type="text" class="form-control" id="edit_teacher_id" name="teacher_id" readonly>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="edit_hire_date" class="form-label">Hire Date</label>
                                        <input type="date" class="form-control" id="edit_hire_date" name="hire_date">
                                    </div>
                                </div>
                                
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label for="edit_qualification" class="form-label">Qualification</label>
                                        <input type="text" class="form-control" id="edit_qualification" name="qualification">
                                    </div>
                                    <div class="col-md-6">
                                        <label for="edit_specialization" class="form-label">Specialization</label>
                                        <input type="text" class="form-control" id="edit_specialization" name="specialization">
                                    </div>
                                </div>
                                
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label for="edit_experience_years" class="form-label">Experience (Years)</label>
                                        <input type="number" class="form-control" id="edit_experience_years" name="experience_years" min="0">
                                    </div>
                                    <div class="col-md-6">
                                        <label for="edit_salary" class="form-label">Salary (GHS)</label>
                                        <input type="number" class="form-control" id="edit_salary" name="salary" step="0.01" min="0">
                                    </div>
                                </div>
                                
                                <div class="row mb-3">
                                    <div class="col-md-12">
                                        <label for="edit_status" class="form-label">Status</label>
                                        <select class="form-select" id="edit_status" name="status" required>
                                            <option value="Active">Active</option>
                                            <option value="Inactive">Inactive</option>
                                            <option value="On Leave">On Leave</option>
                                            <option value="Terminated">Terminated</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Emergency Contact Tab -->
                            <div class="tab-pane fade" id="emergency-info" role="tabpanel">
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label for="edit_emergency_contact_name" class="form-label">Emergency Contact Name</label>
                                        <input type="text" class="form-control" id="edit_emergency_contact_name" name="emergency_contact_name">
                                    </div>
                                    <div class="col-md-6">
                                        <label for="edit_emergency_contact_phone" class="form-label">Emergency Contact Phone</label>
                                        <input type="text" class="form-control" id="edit_emergency_contact_phone" name="emergency_contact_phone">
                                    </div>
                                </div>
                                
                                <div class="row mb-3">
                                    <div class="col-md-12">
                                        <label for="edit_emergency_contact_relationship" class="form-label">Relationship</label>
                                        <input type="text" class="form-control" id="edit_emergency_contact_relationship" name="emergency_contact_relationship">
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Additional Info Tab -->
                            <div class="tab-pane fade" id="additional-info" role="tabpanel">
                                <div class="row mb-3">
                                    <div class="col-md-12">
                                        <label for="edit_notes" class="form-label">Notes</label>
                                        <textarea class="form-control" id="edit_notes" name="notes" rows="5"></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="saveTeacherEdit">Save Changes</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="../bootstrap-5.3.3-dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/jquery-3.7.1.min.js"></script>
    
    <script>
        // Handle sidebar collapse
        document.addEventListener('DOMContentLoaded', function() {
            const sidebar = document.getElementById('modernSidebar');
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
            
            // Stats Carousel
            initStatsCarousel();
        });
        
        // Initialize Stats Carousel
        function initStatsCarousel() {
            const carousel = document.getElementById('statsCarousel');
            const prevBtn = document.getElementById('prevBtn');
            const nextBtn = document.getElementById('nextBtn');
            const dots = document.querySelectorAll('.carousel-dot');
            
            let currentIndex = 0;
            const cardWidth = 220; // Card width + gap
            const visibleCards = Math.floor(carousel.offsetWidth / cardWidth);
            const totalGroups = Math.ceil(10 / visibleCards); // 10 is the total number of cards
            
            // Update dots
            function updateDots() {
                dots.forEach((dot, index) => {
                    dot.classList.toggle('active', index === currentIndex);
                });
            }
            
            // Scroll to position
            function scrollToPosition(index) {
                const scrollAmount = index * (visibleCards * cardWidth);
                carousel.scrollTo({
                    left: scrollAmount,
                    behavior: 'smooth'
                });
                currentIndex = index;
                updateDots();
            }
            
            // Next button click
            nextBtn.addEventListener('click', () => {
                if (currentIndex < totalGroups - 1) {
                    scrollToPosition(currentIndex + 1);
                } else {
                    scrollToPosition(0); // Loop back to start
                }
            });
            
            // Previous button click
            prevBtn.addEventListener('click', () => {
                if (currentIndex > 0) {
                    scrollToPosition(currentIndex - 1);
                } else {
                    scrollToPosition(totalGroups - 1); // Loop to end
                }
            });
            
            // Dot clicks
            dots.forEach((dot, index) => {
                dot.addEventListener('click', () => {
                    scrollToPosition(index);
                });
            });
            
            // Handle window resize
            window.addEventListener('resize', () => {
                const newVisibleCards = Math.floor(carousel.offsetWidth / cardWidth);
                if (newVisibleCards !== visibleCards) {
                    // Recalculate and adjust position
                    scrollToPosition(0);
                }
            });
        }

        // Change items per page
        function changeLimit(limit) {
            const url = new URL(window.location);
            url.searchParams.set('limit', limit);
            url.searchParams.set('page', 1);
            window.location = url;
        }

        // View teacher details
        function viewTeacher(id) {
            $.ajax({
                url: 'view_teacher.php',
                method: 'GET',
                data: { id: id },
                success: function(response) {
                    $('#teacherModalBody').html(response);
                    $('#teacherModal').modal('show');
                },
                error: function() {
                    alert('Error loading teacher details');
                }
            });
        }

        // Edit teacher
        function editTeacher(id) {
            $.ajax({
                url: '',
                method: 'POST',
                data: {
                    action: 'get_teacher',
                    id: id
                },
                dataType: 'json',
                success: function(teacher) {
                    if (teacher) {
                        // Set teacher initials in avatar
                        const initials = teacher.first_name.charAt(0).toUpperCase() + teacher.last_name.charAt(0).toUpperCase();
                        $('#teacherInitials').text(initials);
                        
                        // Populate form fields
                        $('#edit_id').val(teacher.id);
                        $('#edit_first_name').val(teacher.first_name);
                        $('#edit_middle_name').val(teacher.middle_name);
                        $('#edit_last_name').val(teacher.last_name);
                        $('#edit_gender').val(teacher.gender);
                        $('#edit_date_of_birth').val(teacher.date_of_birth);
                        $('#edit_blood_group').val(teacher.blood_group);
                        $('#edit_email').val(teacher.email);
                        $('#edit_phone').val(teacher.phone);
                        $('#edit_address').val(teacher.address);
                        $('#edit_city').val(teacher.city);
                        $('#edit_country').val(teacher.country);
                        
                        $('#edit_teacher_id').val(teacher.teacher_id);
                        $('#edit_hire_date').val(teacher.hire_date);
                        $('#edit_qualification').val(teacher.qualification);
                        $('#edit_specialization').val(teacher.specialization);
                        $('#edit_experience_years').val(teacher.experience_years);
                        $('#edit_salary').val(teacher.salary);
                        $('#edit_status').val(teacher.status);
                        
                        $('#edit_emergency_contact_name').val(teacher.emergency_contact_name);
                        $('#edit_emergency_contact_phone').val(teacher.emergency_contact_phone);
                        $('#edit_emergency_contact_relationship').val(teacher.emergency_contact_relationship);
                        
                        $('#edit_notes').val(teacher.notes);
                        
                        // Show modal
                        $('#editTeacherModal').modal('show');
                    } else {
                        alert('Error: Teacher data not found');
                    }
                },
                error: function() {
                    alert('Error loading teacher data');
                }
            });
        }

        // Save teacher edit
        $(document).on('click', '#saveTeacherEdit', function() {
            const formData = new FormData(document.getElementById('editTeacherForm'));
            formData.append('action', 'quick_update');
            
            $.ajax({
                url: '',
                method: 'POST',
                data: Object.fromEntries(formData),
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        $('#editTeacherModal').modal('hide');
                        location.reload();
                    } else {
                        alert('Error updating teacher: ' + (response.message || 'Unknown error'));
                    }
                },
                error: function() {
                    alert('Error updating teacher');
                }
            });
        });

        // Change teacher status
        function changeStatus(id, status) {
            if (confirm('Are you sure you want to change the teacher status to ' + status + '?')) {
                $.ajax({
                    url: '',
                    method: 'POST',
                    data: {
                        action: 'update_status',
                        id: id,
                        status: status
                    },
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            location.reload();
                        } else {
                            alert('Error updating teacher status');
                        }
                    },
                    error: function() {
                        alert('Error updating teacher status');
                    }
                });
            }
        }

        // Delete teacher
        function deleteTeacher(id) {
            if (confirm('Are you sure you want to delete this teacher? This action cannot be undone.')) {
                $.ajax({
                    url: '',
                    method: 'POST',
                    data: {
                        action: 'delete',
                        id: id
                    },
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            location.reload();
                        } else {
                            alert('Error deleting teacher');
                        }
                    },
                    error: function() {
                        alert('Error deleting teacher');
                    }
                });
            }
        }
    </script>
</body>
</html>
