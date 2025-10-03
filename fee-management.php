<?php
session_start();
require '../includes/session_security.php';
require_once '../includes/dbh.inc.php';
require_once '../classes/FinanceManager.php';
require_once '../classes/Student.php';

// Check if user is logged in and has permission
/* if (!isset($_SESSION['user_id']) || !in_array('fee_management', $_SESSION['permissions'])) {
    header("Location: ../login.php");
    exit();
} */

$financeManager = new FinanceManager($pdo);
$student = new Student($pdo);

// Get current academic year and term
$current_year = date('Y') . '/' . (date('Y') + 1);
$current_term = '1st Term'; // You can make this dynamic

// Handle form submissions
$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'create_fee_structure':
                $data = [
                    'fee_name' => $_POST['fee_name'],
                    'fee_type' => $_POST['fee_type'],
                    'applicable_levels' => $_POST['applicable_levels'],
                    'amount' => $_POST['amount'],
                    'frequency' => $_POST['frequency'],
                    'due_date' => $_POST['due_date'],
                    'academic_year' => $_POST['academic_year'],
                    'term' => $_POST['term'],
                    'description' => $_POST['description']
                ];
                $result = $financeManager->createFeeStructure($data);
                $message = $result['message'];
                $messageType = $result['success'] ? 'success' : 'error';
                break;
                
            case 'assign_fees':
                $fee_structure_id = $_POST['fee_structure_id'];
                $student_ids = $_POST['student_ids'] ?? [];
                $academic_year = $_POST['academic_year'];
                $term = $_POST['term'];
                
                if (!empty($student_ids)) {
                    $result = $financeManager->assignFeesToStudents($fee_structure_id, $student_ids, $academic_year, $term);
                    $message = $result['message'];
                    $messageType = $result['success'] ? 'success' : 'error';
                } else {
                    $message = 'Please select at least one student';
                    $messageType = 'error';
                }
                break;
        }
    }
}

// Get data for display
$feeStructures = $financeManager->getFeeStructures($current_year, $current_term);
$students = $student->getStudents();
$studentFees = $financeManager->getStudentFees(null, $current_year, $current_term);
$financeStats = $financeManager->getFinanceStats($current_year, $current_term);

// Available levels
$levels = ['Creche', 'Nursery 1', 'Nursery 2', 'KG 1', 'KG 2', 'Primary 1', 'Primary 2', 'Primary 3', 'Primary 4', 'Primary 5', 'Primary 6', 'JHS 1', 'JHS 2', 'JHS 3'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fee Management - School Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            margin: 0;
            padding: 0;
        }

        .main-content {
            margin-left: 250px; /* Adjust based on your sidebar width */
            padding: 20px;
            min-height: 100vh;
            transition: margin-left 0.3s ease;
        }

        /* Responsive adjustments */
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 15px;
            }
        }

        /* When sidebar is collapsed */
        .sidebar-collapsed .main-content {
            margin-left: 80px; /* Adjust based on collapsed sidebar width */
        }

        .stats-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .stats-card.success {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
        }
        .stats-card.warning {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
        }
        .stats-card.info {
            background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%);
        }
        .fee-card {
            border: 1px solid #e0e0e0;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
            transition: all 0.3s ease;
        }
        .fee-card:hover {
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            transform: translateY(-2px);
        }
        .status-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8em;
            font-weight: bold;
        }
        .status-paid { background-color: #d4edda; color: #155724; }
        .status-partial { background-color: #fff3cd; color: #856404; }
        .status-pending { background-color: #f8d7da; color: #721c24; }
        .status-overdue { background-color: #dc3545; color: white; }
        .nav-tabs .nav-link.active {
            background-color: #667eea;
            color: white;
            border-color: #667eea;
        }
    </style>
</head>
<body>
    <?php include '../includes/sidebar.php'; ?>
    
    <div class="main-content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-12">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h2><i class="fas fa-money-bill-wave"></i> Fee Management</h2>
                        <div class="d-flex gap-2">
                            <select class="form-select" id="academicYearFilter" style="width: auto;">
                                <option value="<?php echo $current_year; ?>"><?php echo $current_year; ?></option>
                            </select>
                            <select class="form-select" id="termFilter" style="width: auto;">
                                <option value="1st Term">1st Term</option>
                                <option value="2nd Term">2nd Term</option>
                                <option value="3rd Term">3rd Term</option>
                            </select>
                        </div>
                    </div>

                    <?php if ($message): ?>
                        <div class="alert alert-<?php echo $messageType === 'success' ? 'success' : 'danger'; ?> alert-dismissible fade show">
                            <?php echo htmlspecialchars($message); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <!-- Statistics Cards -->
                    <div class="row mb-4">
                        <div class="col-md-3">
                            <div class="stats-card">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6>Total Expected</h6>
                                        <h3>GH₵ <?php echo number_format($financeStats['total_expected'], 2); ?></h3>
                                    </div>
                                    <i class="fas fa-chart-line fa-2x opacity-75"></i>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stats-card success">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6>Total Collected</h6>
                                        <h3>GH₵ <?php echo number_format($financeStats['total_collected'], 2); ?></h3>
                                    </div>
                                    <i class="fas fa-money-check-alt fa-2x opacity-75"></i>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stats-card warning">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6>Outstanding</h6>
                                        <h3>GH₵ <?php echo number_format($financeStats['outstanding'], 2); ?></h3>
                                    </div>
                                    <i class="fas fa-exclamation-triangle fa-2x opacity-75"></i>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stats-card info">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6>Collection Rate</h6>
                                        <h3><?php echo $financeStats['collection_rate']; ?>%</h3>
                                    </div>
                                    <i class="fas fa-percentage fa-2x opacity-75"></i>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Navigation Tabs -->
                    <ul class="nav nav-tabs" id="feeManagementTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="fee-structures-tab" data-bs-toggle="tab" data-bs-target="#fee-structures" type="button" role="tab">
                                <i class="fas fa-list"></i> Fee Structures
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="assign-fees-tab" data-bs-toggle="tab" data-bs-target="#assign-fees" type="button" role="tab">
                                <i class="fas fa-user-plus"></i> Assign Fees
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="student-fees-tab" data-bs-toggle="tab" data-bs-target="#student-fees" type="button" role="tab">
                                <i class="fas fa-users"></i> Student Fees
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="create-fee-tab" data-bs-toggle="tab" data-bs-target="#create-fee" type="button" role="tab">
                                <i class="fas fa-plus"></i> Create Fee Structure
                            </button>
                        </li>
                    </ul>

                    <div class="tab-content" id="feeManagementTabsContent">
                        <!-- Fee Structures Tab -->
                        <div class="tab-pane fade show active" id="fee-structures" role="tabpanel">
                            <div class="card mt-3">
                                <div class="card-body">
                                    <h5 class="card-title">Current Fee Structures</h5>
                                    <div class="row">
                                        <?php foreach ($feeStructures as $fee): ?>
                                            <div class="col-md-6 col-lg-4">
                                                <div class="fee-card">
                                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                                        <h6 class="mb-0"><?php echo htmlspecialchars($fee['fee_name']); ?></h6>
                                                        <span class="badge bg-primary"><?php echo htmlspecialchars($fee['fee_type']); ?></span>
                                                    </div>
                                                    <p class="text-muted mb-2"><?php echo htmlspecialchars($fee['description']); ?></p>
                                                    <div class="d-flex justify-content-between align-items-center">
                                                        <strong class="text-success">GH₵ <?php echo number_format($fee['amount'], 2); ?></strong>
                                                        <small class="text-muted"><?php echo htmlspecialchars($fee['frequency']); ?></small>
                                                    </div>
                                                    <div class="mt-2">
                                                        <small class="text-muted">
                                                            Levels: <?php echo implode(', ', $fee['applicable_levels']); ?>
                                                        </small>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Assign Fees Tab -->
                        <div class="tab-pane fade" id="assign-fees" role="tabpanel">
                            <div class="card mt-3">
                                <div class="card-body">
                                    <h5 class="card-title">Assign Fees to Students</h5>
                                    <form method="POST">
                                        <input type="hidden" name="action" value="assign_fees">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label for="fee_structure_id" class="form-label">Fee Structure</label>
                                                    <select class="form-select" name="fee_structure_id" required>
                                                        <option value="">Select Fee Structure</option>
                                                        <?php foreach ($feeStructures as $fee): ?>
                                                            <option value="<?php echo $fee['id']; ?>">
                                                                <?php echo htmlspecialchars($fee['fee_name']) . ' - GH₵ ' . number_format($fee['amount'], 2); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="mb-3">
                                                    <label for="academic_year" class="form-label">Academic Year</label>
                                                    <input type="text" class="form-control" name="academic_year" value="<?php echo $current_year; ?>" required>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="mb-3">
                                                    <label for="term" class="form-label">Term</label>
                                                    <select class="form-select" name="term" required>
                                                        <option value="1st Term">1st Term</option>
                                                        <option value="2nd Term">2nd Term</option>
                                                        <option value="3rd Term">3rd Term</option>
                                                    </select>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label class="form-label">Select Students</label>
                                            <div class="row">
                                                <div class="col-12 mb-2">
                                                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="selectAllStudents()">Select All</button>
                                                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="clearAllStudents()">Clear All</button>
                                                </div>
                                                <?php foreach ($students as $stud): ?>
                                                    <div class="col-md-4 col-lg-3">
                                                        <div class="form-check">
                                                            <input class="form-check-input student-checkbox" type="checkbox" name="student_ids[]" value="<?php echo $stud['id']; ?>" id="student_<?php echo $stud['id']; ?>">
                                                            <label class="form-check-label" for="student_<?php echo $stud['id']; ?>">
                                                                <?php echo htmlspecialchars($stud['first_name'] . ' ' . $stud['last_name']); ?>
                                                                <small class="text-muted d-block"><?php echo htmlspecialchars($stud['class']); ?></small>
                                                            </label>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                        
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-save"></i> Assign Fees
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- Student Fees Tab -->
                        <div class="tab-pane fade" id="student-fees" role="tabpanel">
                            <div class="card mt-3">
                                <div class="card-body">
                                    <h5 class="card-title">Student Fees Overview</h5>
                                    <div class="table-responsive">
                                        <table class="table table-striped">
                                            <thead>
                                                <tr>
                                                    <th>Student</th>
                                                    <th>Class</th>
                                                    <th>Fee Type</th>
                                                    <th>Amount Due</th>
                                                    <th>Amount Paid</th>
                                                    <th>Balance</th>
                                                    <th>Status</th>
                                                    <th>Due Date</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($studentFees as $fee): ?>
                                                    <tr>
                                                        <td><?php echo htmlspecialchars($fee['first_name'] . ' ' . $fee['last_name']); ?></td>
                                                        <td><?php echo htmlspecialchars($fee['class']); ?></td>
                                                        <td><?php echo htmlspecialchars($fee['fee_name']); ?></td>
                                                        <td>GH₵ <?php echo number_format($fee['amount_due'], 2); ?></td>
                                                        <td>GH₵ <?php echo number_format($fee['amount_paid'], 2); ?></td>
                                                        <td>GH₵ <?php echo number_format($fee['balance'], 2); ?></td>
                                                        <td>
                                                            <span class="status-badge status-<?php echo strtolower($fee['status']); ?>">
                                                                <?php echo htmlspecialchars($fee['status']); ?>
                                                            </span>
                                                        </td>
                                                        <td><?php echo date('M d, Y', strtotime($fee['due_date'])); ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Create Fee Structure Tab -->
                        <div class="tab-pane fade" id="create-fee" role="tabpanel">
                            <div class="card mt-3">
                                <div class="card-body">
                                    <h5 class="card-title">Create New Fee Structure</h5>
                                    <form method="POST">
                                        <input type="hidden" name="action" value="create_fee_structure">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label for="fee_name" class="form-label">Fee Name</label>
                                                    <input type="text" class="form-control" name="fee_name" required>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label for="fee_type" class="form-label">Fee Type</label>
                                                    <select class="form-select" name="fee_type" required>
                                                        <option value="">Select Type</option>
                                                        <option value="Tuition">Tuition</option>
                                                        <option value="Transport">Transport</option>
                                                        <option value="Feeding">Feeding</option>
                                                        <option value="Books">Books</option>
                                                        <option value="Uniform">Uniform</option>
                                                        <option value="Activity">Activity</option>
                                                        <option value="Other">Other</option>
                                                    </select>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="row">
                                            <div class="col-md-4">
                                                <div class="mb-3">
                                                    <label for="amount" class="form-label">Amount (GH₵)</label>
                                                    <input type="number" step="0.01" class="form-control" name="amount" required>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="mb-3">
                                                    <label for="frequency" class="form-label">Frequency</label>
                                                    <select class="form-select" name="frequency" required>
                                                        <option value="Termly">Termly</option>
                                                        <option value="Yearly">Yearly</option>
                                                        <option value="One-time">One-time</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="mb-3">
                                                    <label for="due_date" class="form-label">Due Date</label>
                                                    <input type="date" class="form-control" name="due_date">
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label for="academic_year" class="form-label">Academic Year</label>
                                                    <input type="text" class="form-control" name="academic_year" value="<?php echo $current_year; ?>" required>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label for="term" class="form-label">Term</label>
                                                    <select class="form-select" name="term" required>
                                                        <option value="1st Term">1st Term</option>
                                                        <option value="2nd Term">2nd Term</option>
                                                        <option value="3rd Term">3rd Term</option>
                                                    </select>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label class="form-label">Applicable Levels</label>
                                            <div class="row">
                                                <?php foreach ($levels as $level): ?>
                                                    <div class="col-md-3">
                                                        <div class="form-check">
                                                            <input class="form-check-input" type="checkbox" name="applicable_levels[]" value="<?php echo $level; ?>" id="level_<?php echo str_replace(' ', '_', $level); ?>">
                                                            <label class="form-check-label" for="level_<?php echo str_replace(' ', '_', $level); ?>">
                                                                <?php echo htmlspecialchars($level); ?>
                                                            </label>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="description" class="form-label">Description</label>
                                            <textarea class="form-control" name="description" rows="3"></textarea>
                                        </div>
                                        
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-save"></i> Create Fee Structure
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function selectAllStudents() {
            document.querySelectorAll('.student-checkbox').forEach(checkbox => {
                checkbox.checked = true;
            });
        }
        
        function clearAllStudents() {
            document.querySelectorAll('.student-checkbox').forEach(checkbox => {
                checkbox.checked = false;
            });
        }
    </script>
</body>
</html>
