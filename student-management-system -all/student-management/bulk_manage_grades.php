<?php
// Comprehensive Grade Management System
session_start();

// Check if faculty is logged in
if (!isset($_SESSION['faculty_id']) || !isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'faculty') {
    header("Location: faculty_login.php");
    exit();
}

$faculty_id = $_SESSION['faculty_id'];
$faculty_name = $_SESSION['faculty_name'];

// Connect to database
$conn = new mysqli("localhost", "root", "", "student_db");

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Get subject ID from URL
$subject_id = isset($_GET['subject_id']) ? intval($_GET['subject_id']) : 0;

if ($subject_id == 0) {
    header("Location: faculty_grades.php");
    exit();
}

// Verify that this subject belongs to the logged-in faculty or is in their department
$stmt = $conn->prepare("
    SELECT s.*, f.department as faculty_dept
    FROM subjects s
    LEFT JOIN faculty f ON f.id = ?
    WHERE s.id = ? AND (s.faculty_id = ? OR s.department = f.department)
");
$stmt->bind_param("iii", $faculty_id, $subject_id, $faculty_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows == 0) {
    header("Location: faculty_grades.php");
    exit();
}

$subject = $result->fetch_assoc();

// Handle various form submissions
$message = '';
$message_type = '';
$operation_results = [];

// Include grade calculation functions
function getLetterGrade($percentage) {
    if ($percentage >= 90) return 'A+';
    if ($percentage >= 85) return 'A';
    if ($percentage >= 80) return 'B+';
    if ($percentage >= 75) return 'B';
    if ($percentage >= 70) return 'C+';
    if ($percentage >= 65) return 'C';
    if ($percentage >= 60) return 'D+';
    if ($percentage >= 55) return 'D';
    return 'F';
}

function getGradePoints($percentage) {
    if ($percentage >= 90) return 4.0;
    if ($percentage >= 85) return 3.7;
    if ($percentage >= 80) return 3.3;
    if ($percentage >= 75) return 3.0;
    if ($percentage >= 70) return 2.7;
    if ($percentage >= 65) return 2.3;
    if ($percentage >= 60) return 2.0;
    if ($percentage >= 55) return 1.7;
    return 0.0;
}

// Create backup before major operations
function createBackup($conn, $faculty_id, $subject_id, $backup_name) {
    $stmt = $conn->prepare("
        SELECT sg.*, s.full_name as student_name, s.roll_number
        FROM subject_grades sg
        JOIN students s ON sg.student_id = s.id
        WHERE sg.subject_id = ?
    ");
    $stmt->bind_param("i", $subject_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $backup_data = [];
    while ($row = $result->fetch_assoc()) {
        $backup_data[] = $row;
    }

    $backup_json = json_encode($backup_data);

    $stmt = $conn->prepare("INSERT INTO grade_backups (backup_name, faculty_id, subject_id, backup_data) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("siis", $backup_name, $faculty_id, $subject_id, $backup_json);
    $stmt->execute();
    $stmt->close();

    return $conn->insert_id;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';

    // Ensure tables exist
    $table_check = $conn->query("SHOW TABLES LIKE 'subject_grades'");
    if ($table_check->num_rows == 0) {
        $create_table = "CREATE TABLE subject_grades (
            id INT(11) AUTO_INCREMENT PRIMARY KEY,
            student_id INT(11) NOT NULL,
            subject_id INT(11) NOT NULL,
            assessment_type VARCHAR(100) NOT NULL,
            marks_obtained DECIMAL(5,2) NOT NULL,
            max_marks DECIMAL(5,2) NOT NULL,
            grade_letter VARCHAR(2),
            grade_points DECIMAL(3,2),
            comments TEXT,
            graded_by INT(11) NOT NULL,
            graded_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
            FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
            FOREIGN KEY (graded_by) REFERENCES faculty(id) ON DELETE CASCADE
        )";
        $conn->query($create_table);
    }

    switch ($action) {
        case 'bulk_add':
            // Create backup before bulk add
            $backup_id = createBackup($conn, $faculty_id, $subject_id, "Before Bulk Add - " . date('Y-m-d H:i:s'));

            $assessment_type = trim($_POST['assessment_type']);
            $max_marks = floatval($_POST['max_marks']);
            $comment_type = $_POST['comment_type'];
            $general_comment = trim($_POST['general_comment'] ?? '');
            $students = $_POST['students'] ?? [];

            $success_count = 0;
            $error_count = 0;
            $absent_count = 0;
            $batch_id = uniqid('batch_');

            foreach ($students as $student_id => $student_data) {
                $status = $student_data['status'];

                if ($status == 'absent') {
                    $absent_count++;
                    continue;
                }

                $marks_obtained = floatval($student_data['marks']);
                $individual_comment = $comment_type == 'individual' ? trim($student_data['comment'] ?? '') : $general_comment;

                if ($marks_obtained < 0 || $marks_obtained > $max_marks) {
                    $error_count++;
                    continue;
                }

                $percentage = ($marks_obtained / $max_marks) * 100;
                $grade_letter = getLetterGrade($percentage);
                $grade_points = getGradePoints($percentage);

                $stmt = $conn->prepare("INSERT INTO subject_grades (student_id, subject_id, assessment_type, marks_obtained, max_marks, grade_letter, grade_points, comments, graded_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("iisddsdsi", $student_id, $subject_id, $assessment_type, $marks_obtained, $max_marks, $grade_letter, $grade_points, $individual_comment, $faculty_id);

                if ($stmt->execute()) {
                    $success_count++;
                } else {
                    $error_count++;
                }
                $stmt->close();
            }

            $operation_results = [
                'type' => 'bulk_add',
                'success' => $success_count,
                'errors' => $error_count,
                'absent' => $absent_count,
                'total' => count($students),
                'backup_id' => $backup_id
            ];

            if ($success_count > 0) {
                $message = "Bulk add completed! $success_count grades added successfully.";
                if ($absent_count > 0) $message .= " $absent_count students marked as absent.";
                if ($error_count > 0) $message .= " $error_count entries had errors.";
                $message_type = "success";
            } else {
                $message = "No grades were added. Please check your entries.";
                $message_type = "warning";
            }
            break;

        case 'bulk_edit':
            // Create backup before bulk edit
            $backup_id = createBackup($conn, $faculty_id, $subject_id, "Before Bulk Edit - " . date('Y-m-d H:i:s'));

            $selected_grades = $_POST['selected_grades'] ?? [];
            $edit_data = $_POST['edit_data'] ?? [];

            $success_count = 0;
            $error_count = 0;

            foreach ($selected_grades as $grade_id) {
                if (!isset($edit_data[$grade_id])) continue;

                $data = $edit_data[$grade_id];
                $marks_obtained = floatval($data['marks']);
                $max_marks = floatval($data['max_marks']);
                $comments = trim($data['comments']);

                if ($marks_obtained < 0 || $marks_obtained > $max_marks) {
                    $error_count++;
                    continue;
                }

                $percentage = ($marks_obtained / $max_marks) * 100;
                $grade_letter = getLetterGrade($percentage);
                $grade_points = getGradePoints($percentage);

                $stmt = $conn->prepare("UPDATE subject_grades SET marks_obtained = ?, max_marks = ?, grade_letter = ?, grade_points = ?, comments = ?, graded_by = ? WHERE id = ? AND subject_id = ?");
                $stmt->bind_param("ddsdsiis", $marks_obtained, $max_marks, $grade_letter, $grade_points, $comments, $faculty_id, $grade_id, $subject_id);

                if ($stmt->execute()) {
                    $success_count++;
                } else {
                    $error_count++;
                }
                $stmt->close();
            }

            $operation_results = [
                'type' => 'bulk_edit',
                'success' => $success_count,
                'errors' => $error_count,
                'backup_id' => $backup_id
            ];

            $message = "Bulk edit completed! $success_count grades updated successfully.";
            if ($error_count > 0) $message .= " $error_count entries had errors.";
            $message_type = $success_count > 0 ? "success" : "warning";
            break;

        case 'bulk_delete':
            // Create backup before bulk delete
            $backup_id = createBackup($conn, $faculty_id, $subject_id, "Before Bulk Delete - " . date('Y-m-d H:i:s'));

            $selected_grades = $_POST['selected_grades'] ?? [];
            $success_count = 0;

            foreach ($selected_grades as $grade_id) {
                $stmt = $conn->prepare("DELETE FROM subject_grades WHERE id = ? AND subject_id = ?");
                $stmt->bind_param("ii", $grade_id, $subject_id);

                if ($stmt->execute()) {
                    $success_count++;
                }
                $stmt->close();
            }

            $operation_results = [
                'type' => 'bulk_delete',
                'success' => $success_count,
                'backup_id' => $backup_id
            ];

            $message = "Bulk delete completed! $success_count grades deleted successfully.";
            $message_type = "success";
            break;

        case 'save_template':
            $template_name = trim($_POST['template_name']);
            $template_data = json_encode($_POST['template_data']);

            $stmt = $conn->prepare("INSERT INTO grade_templates (template_name, faculty_id, subject_id, assessment_type, max_marks, template_data) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("siisds", $template_name, $faculty_id, $subject_id, $_POST['assessment_type'], $_POST['max_marks'], $template_data);

            if ($stmt->execute()) {
                $message = "Template '$template_name' saved successfully!";
                $message_type = "success";
            } else {
                $message = "Error saving template.";
                $message_type = "danger";
            }
            $stmt->close();
            break;
    }
}

// Get enrolled students
$enrolled_students = [];
$stmt = $conn->prepare("
    SELECT s.*, sse.enrollment_date, sse.status
    FROM students s
    JOIN student_subject_enrollment sse ON s.id = sse.student_id
    WHERE sse.subject_id = ? AND sse.status = 'active'
    ORDER BY s.roll_number, s.full_name
");
$stmt->bind_param("i", $subject_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $enrolled_students[] = $row;
    }
}
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Grade Management System - Student Management System</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="style.css">
    <style>
        .nav-tabs .nav-link {
            color: #495057;
            border: 1px solid transparent;
        }
        .nav-tabs .nav-link.active {
            background-color: #007bff;
            color: white;
            border-color: #007bff;
        }
        .grade-card {
            transition: all 0.3s ease;
            border: 1px solid #dee2e6;
        }
        .grade-card:hover {
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
            transform: translateY(-2px);
        }
        .grade-card.selected {
            border-color: #007bff;
            background-color: #f8f9ff;
        }
        .filter-section {
            background-color: #f8f9fa;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .stats-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 10px;
        }
        .operation-history {
            max-height: 300px;
            overflow-y: auto;
        }
        .backup-item {
            border-left: 4px solid #28a745;
            padding-left: 15px;
            margin-bottom: 10px;
        }
        .marks-input.invalid {
            border-color: #dc3545 !important;
            background-color: #f8d7da !important;
        }
        .marks-input.valid {
            border-color: #198754 !important;
            background-color: #d1e7dd !important;
        }
        .template-card {
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .template-card:hover {
            border-color: #007bff;
            background-color: #f8f9ff;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-success">
        <div class="container">
            <a class="navbar-brand" href="#">Student Management System</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="faculty_dashboard.php">Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="faculty_students.php">Manage Students</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="faculty_subjects.php">My Subjects</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link active" href="faculty_grades.php">Grades</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="faculty_materials.php">Materials</a>
                    </li>
                </ul>
                <div class="d-flex">
                    <span class="navbar-text me-3">
                        Welcome, <?php echo htmlspecialchars($faculty_name); ?>
                    </span>
                    <a href="faculty_logout.php" class="btn btn-light btn-sm">Logout</a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="container py-4">
        <!-- Breadcrumb -->
        <nav aria-label="breadcrumb" class="mb-4">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="faculty_dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="faculty_grades.php">Grades</a></li>
                <li class="breadcrumb-item"><a href="subject_grades.php?subject_id=<?php echo $subject_id; ?>"><?php echo htmlspecialchars($subject['subject_code']); ?></a></li>
                <li class="breadcrumb-item active" aria-current="page">Grade Management</li>
            </ol>
        </nav>

        <!-- Subject Header -->
        <div class="row mb-4">
            <div class="col-md-8">
                <h2><i class="fas fa-cogs me-2"></i>Grade Management: <?php echo htmlspecialchars($subject['subject_code']); ?> - <?php echo htmlspecialchars($subject['subject_name']); ?></h2>
                <p class="text-muted">Comprehensive grade management with add, edit, delete, and advanced features</p>
            </div>
            <div class="col-md-4 text-end">
                <div class="btn-group" role="group">
                    <a href="subject_grades.php?subject_id=<?php echo $subject_id; ?>" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left me-2"></i>Individual Grades
                    </a>
                    <button type="button" class="btn btn-info" data-bs-toggle="modal" data-bs-target="#helpModal">
                        <i class="fas fa-question-circle me-2"></i>Help
                    </button>
                </div>
            </div>
        </div>

        <!-- Messages -->
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($message); ?>
                <?php if (!empty($operation_results)): ?>
                    <div class="mt-2">
                        <small>
                            <strong>Operation Details:</strong>
                            <?php
                            switch ($operation_results['type']) {
                                case 'bulk_add':
                                    echo "{$operation_results['success']} added, {$operation_results['absent']} absent, {$operation_results['errors']} errors";
                                    break;
                                case 'bulk_edit':
                                    echo "{$operation_results['success']} updated, {$operation_results['errors']} errors";
                                    break;
                                case 'bulk_delete':
                                    echo "{$operation_results['success']} deleted";
                                    break;
                            }
                            if (isset($operation_results['backup_id'])) {
                                echo " | Backup ID: {$operation_results['backup_id']}";
                            }
                            ?>
                        </small>
                    </div>
                <?php endif; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Main Tabs Interface -->
        <div class="card">
            <div class="card-header p-0">
                <ul class="nav nav-tabs card-header-tabs" id="gradeManagementTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="add-tab" data-bs-toggle="tab" data-bs-target="#add-grades" type="button" role="tab">
                            <i class="fas fa-plus me-2"></i>Add New Grades
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="edit-tab" data-bs-toggle="tab" data-bs-target="#edit-grades" type="button" role="tab">
                            <i class="fas fa-edit me-2"></i>Edit Existing Grades
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="delete-tab" data-bs-toggle="tab" data-bs-target="#delete-grades" type="button" role="tab">
                            <i class="fas fa-trash me-2"></i>Delete Grades
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="history-tab" data-bs-toggle="tab" data-bs-target="#grade-history" type="button" role="tab">
                            <i class="fas fa-history me-2"></i>History & Backups
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="templates-tab" data-bs-toggle="tab" data-bs-target="#grade-templates" type="button" role="tab">
                            <i class="fas fa-save me-2"></i>Templates
                        </button>
                    </li>
                </ul>
            </div>
            <div class="card-body">
                <div class="tab-content" id="gradeManagementTabContent">

                    <!-- Tab 1: Add New Grades -->
                    <div class="tab-pane fade show active" id="add-grades" role="tabpanel">
                        <?php if (count($enrolled_students) > 0): ?>
                            <form method="POST" id="bulkAddForm">
                                <input type="hidden" name="action" value="bulk_add">

                                <!-- Setup Phase -->
                                <div class="filter-section">
                                    <h5><i class="fas fa-cog me-2"></i>Assessment Configuration</h5>
                                    <div class="row">
                                        <div class="col-md-3">
                                            <div class="mb-3">
                                                <label for="add_assessment_type" class="form-label">Assessment Type</label>
                                                <select class="form-select" id="add_assessment_type" name="assessment_type" required>
                                                    <option value="">Select assessment type</option>
                                                    <option value="Mid Examination 1">Mid Examination 1</option>
                                                    <option value="Mid Examination 2">Mid Examination 2</option>
                                                    <option value="End Semester">End Semester</option>
                                                    <option value="Assignment">Assignment</option>
                                                    <option value="Project">Project</option>
                                                    <option value="Lab">Lab</option>
                                                    <option value="Viva">Viva</option>
                                                    <option value="Quiz">Quiz</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="mb-3">
                                                <label for="add_max_marks" class="form-label">Maximum Marks</label>
                                                <input type="number" class="form-control" id="add_max_marks" name="max_marks" step="0.01" min="0.01" required>
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="mb-3">
                                                <label class="form-label">Comment Style</label>
                                                <div>
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="radio" name="comment_type" id="add_general_comment" value="general" checked>
                                                        <label class="form-check-label" for="add_general_comment">General comment</label>
                                                    </div>
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="radio" name="comment_type" id="add_individual_comment" value="individual">
                                                        <label class="form-check-label" for="add_individual_comment">Individual comments</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="mb-3">
                                                <label class="form-label">Quick Actions</label>
                                                <div class="btn-group-vertical w-100" role="group">
                                                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="markAllPresent('add')">
                                                        <i class="fas fa-check me-1"></i>All Present
                                                    </button>
                                                    <button type="button" class="btn btn-outline-warning btn-sm" onclick="markAllAbsent('add')">
                                                        <i class="fas fa-times me-1"></i>All Absent
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- General Comment Field -->
                                    <div class="row" id="add_general_comment_section">
                                        <div class="col-md-12">
                                            <div class="mb-3">
                                                <label for="add_general_comment_text" class="form-label">General Comment (Optional)</label>
                                                <textarea class="form-control" id="add_general_comment_text" name="general_comment" rows="2" placeholder="This comment will be applied to all students"></textarea>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Live Statistics -->
                                <div class="row mb-4" id="addLiveStats" style="display: none;">
                                    <div class="col-md-3">
                                        <div class="card stats-card text-white">
                                            <div class="card-body text-center">
                                                <h6>Class Average</h6>
                                                <h4 id="addClassAverage">0%</h4>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="card bg-success text-white">
                                            <div class="card-body text-center">
                                                <h6>Highest Score</h6>
                                                <h4 id="addHighestScore">0</h4>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="card bg-info text-white">
                                            <div class="card-body text-center">
                                                <h6>Lowest Score</h6>
                                                <h4 id="addLowestScore">0</h4>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="card bg-warning text-white">
                                            <div class="card-body text-center">
                                                <h6>Graded Students</h6>
                                                <h4 id="addGradedCount">0/<?php echo count($enrolled_students); ?></h4>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Students Table -->
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead class="table-dark">
                                            <tr>
                                                <th style="width: 15%;">Roll No.</th>
                                                <th style="width: 25%;">Student Name</th>
                                                <th style="width: 15%;">Status</th>
                                                <th style="width: 15%;">Marks</th>
                                                <th style="width: 15%;">Grade</th>
                                                <th style="width: 15%;" id="addCommentHeader">Comments</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($enrolled_students as $student): ?>
                                                <tr class="student-row" id="add_row_<?php echo $student['id']; ?>">
                                                    <td><strong><?php echo htmlspecialchars($student['roll_number'] ?? $student['student_id']); ?></strong></td>
                                                    <td>
                                                        <div>
                                                            <strong><?php echo htmlspecialchars($student['full_name']); ?></strong>
                                                            <br><small class="text-muted"><?php echo htmlspecialchars($student['email']); ?></small>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div class="form-check form-check-inline">
                                                            <input class="form-check-input" type="radio" name="students[<?php echo $student['id']; ?>][status]"
                                                                   id="add_present_<?php echo $student['id']; ?>" value="present" checked
                                                                   onchange="toggleStudentStatus(<?php echo $student['id']; ?>, 'add')">
                                                            <label class="form-check-label" for="add_present_<?php echo $student['id']; ?>">
                                                                <span class="badge bg-success">Present</span>
                                                            </label>
                                                        </div>
                                                        <div class="form-check form-check-inline">
                                                            <input class="form-check-input" type="radio" name="students[<?php echo $student['id']; ?>][status]"
                                                                   id="add_absent_<?php echo $student['id']; ?>" value="absent"
                                                                   onchange="toggleStudentStatus(<?php echo $student['id']; ?>, 'add')">
                                                            <label class="form-check-label" for="add_absent_<?php echo $student['id']; ?>">
                                                                <span class="badge bg-warning">Absent</span>
                                                            </label>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <input type="number" class="form-control marks-input"
                                                               name="students[<?php echo $student['id']; ?>][marks]"
                                                               id="add_marks_<?php echo $student['id']; ?>"
                                                               step="0.01" min="0" placeholder="Enter marks"
                                                               oninput="validateAndCalculate(<?php echo $student['id']; ?>, 'add')">
                                                    </td>
                                                    <td>
                                                        <div id="add_result_<?php echo $student['id']; ?>" class="text-center">
                                                            <div class="percentage-display text-muted">--%</div>
                                                            <div class="grade-display">
                                                                <span class="badge bg-secondary">--</span>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td class="comment-cell">
                                                        <textarea class="form-control form-control-sm individual-comment"
                                                                  name="students[<?php echo $student['id']; ?>][comment]"
                                                                  id="add_comment_<?php echo $student['id']; ?>"
                                                                  rows="2" placeholder="Individual comment" style="display: none;"></textarea>
                                                        <small class="text-muted general-comment-indicator">Using general comment</small>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <!-- Submit Section -->
                                <div class="row mt-4">
                                    <div class="col-md-6">
                                        <button type="button" class="btn btn-info w-100" onclick="previewGrades('add')">
                                            <i class="fas fa-eye me-2"></i>Preview Before Submit
                                        </button>
                                    </div>
                                    <div class="col-md-6">
                                        <button type="submit" class="btn btn-success w-100" onclick="return validateAddForm()">
                                            <i class="fas fa-save me-2"></i>Submit All Grades
                                        </button>
                                    </div>
                                </div>
                            </form>
                        <?php else: ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>No students are enrolled in this subject yet.
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Tab 2: Edit Existing Grades -->
                    <div class="tab-pane fade" id="edit-grades" role="tabpanel">
                        <div class="filter-section">
                            <h5><i class="fas fa-filter me-2"></i>Smart Grade Selection</h5>
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="mb-3">
                                        <label for="edit_filter_assessment" class="form-label">Filter by Assessment Type</label>
                                        <select class="form-select" id="edit_filter_assessment" onchange="loadExistingGrades()">
                                            <option value="">All Assessment Types</option>
                                            <option value="Mid Examination 1">Mid Examination 1</option>
                                            <option value="Mid Examination 2">Mid Examination 2</option>
                                            <option value="End Semester">End Semester</option>
                                            <option value="Assignment">Assignment</option>
                                            <option value="Project">Project</option>
                                            <option value="Lab">Lab</option>
                                            <option value="Viva">Viva</option>
                                            <option value="Quiz">Quiz</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="mb-3">
                                        <label for="edit_filter_student" class="form-label">Filter by Student</label>
                                        <select class="form-select" id="edit_filter_student" onchange="loadExistingGrades()">
                                            <option value="">All Students</option>
                                            <?php foreach ($enrolled_students as $student): ?>
                                                <option value="<?php echo $student['id']; ?>">
                                                    <?php echo htmlspecialchars($student['roll_number'] ?? $student['student_id']); ?> -
                                                    <?php echo htmlspecialchars($student['full_name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="mb-3">
                                        <label for="edit_filter_grade" class="form-label">Filter by Grade Range</label>
                                        <select class="form-select" id="edit_filter_grade" onchange="loadExistingGrades()">
                                            <option value="">All Grades</option>
                                            <option value="below_60">Below 60% (F, D)</option>
                                            <option value="60_80">60-80% (C, B)</option>
                                            <option value="above_80">Above 80% (A, A+)</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="mb-3">
                                        <label class="form-label">Quick Selection</label>
                                        <div class="btn-group-vertical w-100" role="group">
                                            <button type="button" class="btn btn-outline-primary btn-sm" onclick="selectAllGrades(true)">
                                                <i class="fas fa-check-square me-1"></i>Select All
                                            </button>
                                            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="selectAllGrades(false)">
                                                <i class="fas fa-square me-1"></i>Deselect All
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Existing Grades Display -->
                        <div id="existingGradesContainer">
                            <div class="text-center py-4">
                                <div class="spinner-border text-primary" role="status">
                                    <span class="visually-hidden">Loading...</span>
                                </div>
                                <p class="mt-2">Loading existing grades...</p>
                            </div>
                        </div>

                        <!-- Bulk Edit Form -->
                        <form method="POST" id="bulkEditForm" style="display: none;">
                            <input type="hidden" name="action" value="bulk_edit">

                            <div class="card mt-4">
                                <div class="card-header bg-warning text-dark">
                                    <h5 class="mb-0"><i class="fas fa-edit me-2"></i>Bulk Edit Selected Grades</h5>
                                </div>
                                <div class="card-body">
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle me-2"></i>
                                        <span id="selectedGradesCount">0</span> grades selected for editing.
                                        Changes will be applied to all selected grades.
                                    </div>

                                    <div id="editGradesTable"></div>

                                    <div class="row mt-4">
                                        <div class="col-md-6">
                                            <button type="button" class="btn btn-info w-100" onclick="previewEditChanges()">
                                                <i class="fas fa-eye me-2"></i>Preview Changes
                                            </button>
                                        </div>
                                        <div class="col-md-6">
                                            <button type="submit" class="btn btn-warning w-100" onclick="return validateEditForm()">
                                                <i class="fas fa-save me-2"></i>Apply Changes
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>

                    <!-- Tab 3: Delete Grades -->
                    <div class="tab-pane fade" id="delete-grades" role="tabpanel">
                        <!-- Cancel Assessment Section -->
                        <div class="card mb-4 border-warning">
                            <div class="card-header bg-warning text-dark">
                                <h5 class="mb-0"><i class="fas fa-ban me-2"></i>Cancel Assessment for All Students</h5>
                            </div>
                            <div class="card-body">
                                <div class="alert alert-warning">
                                    <i class="fas fa-exclamation-triangle me-2"></i>
                                    <strong>Cancel Entire Assessment:</strong> This will delete the selected assessment type for ALL students in this subject.
                                    Use this when you want to cancel an exam or assignment completely.
                                </div>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="cancel_assessment_type" class="form-label">Select Assessment to Cancel</label>
                                            <select class="form-select" id="cancel_assessment_type">
                                                <option value="">Select assessment type to cancel</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Assessment Info</label>
                                            <div id="cancel_assessment_info" class="form-control bg-light" style="min-height: 38px;">
                                                Select an assessment to see details
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6">
                                        <button type="button" class="btn btn-info w-100" onclick="previewAssessmentCancellation()">
                                            <i class="fas fa-eye me-2"></i>Preview Cancellation
                                        </button>
                                    </div>
                                    <div class="col-md-6">
                                        <button type="button" class="btn btn-danger w-100" onclick="cancelAssessmentForAll()" id="cancelAssessmentBtn" disabled>
                                            <i class="fas fa-ban me-2"></i>Cancel Assessment for All Students
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="filter-section">
                            <h5><i class="fas fa-filter me-2"></i>Select Individual Grades to Delete</h5>
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label for="delete_filter_assessment" class="form-label">Filter by Assessment Type</label>
                                        <select class="form-select" id="delete_filter_assessment" onchange="loadGradesForDeletion()">
                                            <option value="">All Assessment Types</option>
                                            <option value="Mid Examination 1">Mid Examination 1</option>
                                            <option value="Mid Examination 2">Mid Examination 2</option>
                                            <option value="End Semester">End Semester</option>
                                            <option value="Assignment">Assignment</option>
                                            <option value="Project">Project</option>
                                            <option value="Lab">Lab</option>
                                            <option value="Viva">Viva</option>
                                            <option value="Quiz">Quiz</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label for="delete_filter_student" class="form-label">Filter by Student</label>
                                        <select class="form-select" id="delete_filter_student" onchange="loadGradesForDeletion()">
                                            <option value="">All Students</option>
                                            <?php foreach ($enrolled_students as $student): ?>
                                                <option value="<?php echo $student['id']; ?>">
                                                    <?php echo htmlspecialchars($student['roll_number'] ?? $student['student_id']); ?> -
                                                    <?php echo htmlspecialchars($student['full_name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label class="form-label">Quick Selection</label>
                                        <div class="btn-group-vertical w-100" role="group">
                                            <button type="button" class="btn btn-outline-danger btn-sm" onclick="selectAllForDeletion(true)">
                                                <i class="fas fa-check-square me-1"></i>Select All
                                            </button>
                                            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="selectAllForDeletion(false)">
                                                <i class="fas fa-square me-1"></i>Deselect All
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Grades for Deletion Display -->
                        <div id="deletionGradesContainer">
                            <div class="text-center py-4">
                                <div class="spinner-border text-danger" role="status">
                                    <span class="visually-hidden">Loading...</span>
                                </div>
                                <p class="mt-2">Loading grades for deletion...</p>
                            </div>
                        </div>

                        <!-- Bulk Delete Form -->
                        <form method="POST" id="bulkDeleteForm" style="display: none;">
                            <input type="hidden" name="action" value="bulk_delete">

                            <div class="card mt-4 border-danger">
                                <div class="card-header bg-danger text-white">
                                    <h5 class="mb-0"><i class="fas fa-trash me-2"></i>Bulk Delete Selected Grades</h5>
                                </div>
                                <div class="card-body">
                                    <div class="alert alert-warning">
                                        <i class="fas fa-exclamation-triangle me-2"></i>
                                        <strong>Warning:</strong> <span id="selectedDeleteCount">0</span> grades selected for deletion.
                                        This action cannot be undone! A backup will be created automatically.
                                    </div>

                                    <div id="deleteGradesList"></div>

                                    <div class="row mt-4">
                                        <div class="col-md-6">
                                            <button type="button" class="btn btn-info w-100" onclick="previewDeletion()">
                                                <i class="fas fa-eye me-2"></i>Preview Deletion
                                            </button>
                                        </div>
                                        <div class="col-md-6">
                                            <button type="submit" class="btn btn-danger w-100" onclick="return confirmBulkDelete()">
                                                <i class="fas fa-trash me-2"></i>Delete Selected Grades
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>

                    <!-- Tab 4: History & Backups -->
                    <div class="tab-pane fade" id="grade-history" role="tabpanel">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="card">
                                    <div class="card-header bg-info text-white">
                                        <h5 class="mb-0"><i class="fas fa-history me-2"></i>Grade Change History</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="operation-history" id="gradeHistoryContainer">
                                            <div class="text-center py-4">
                                                <div class="spinner-border text-info" role="status">
                                                    <span class="visually-hidden">Loading...</span>
                                                </div>
                                                <p class="mt-2">Loading grade history...</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="card">
                                    <div class="card-header bg-success text-white">
                                        <h5 class="mb-0"><i class="fas fa-database me-2"></i>Backups & Restore</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="mb-3">
                                            <button type="button" class="btn btn-success w-100" onclick="createManualBackup()">
                                                <i class="fas fa-save me-2"></i>Create Manual Backup
                                            </button>
                                        </div>
                                        <div class="operation-history" id="backupsContainer">
                                            <div class="text-center py-4">
                                                <div class="spinner-border text-success" role="status">
                                                    <span class="visually-hidden">Loading...</span>
                                                </div>
                                                <p class="mt-2">Loading backups...</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tab 5: Templates -->
                    <div class="tab-pane fade" id="grade-templates" role="tabpanel">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="card">
                                    <div class="card-header bg-primary text-white">
                                        <h5 class="mb-0"><i class="fas fa-save me-2"></i>Save Current Setup as Template</h5>
                                    </div>
                                    <div class="card-body">
                                        <form id="saveTemplateForm">
                                            <div class="mb-3">
                                                <label for="template_name" class="form-label">Template Name</label>
                                                <input type="text" class="form-control" id="template_name" name="template_name" required placeholder="e.g., Mid Semester Pattern">
                                            </div>
                                            <div class="mb-3">
                                                <label for="template_assessment" class="form-label">Assessment Type</label>
                                                <select class="form-select" id="template_assessment" name="assessment_type" required>
                                                    <option value="">Select assessment type</option>
                                                    <option value="Mid Examination 1">Mid Examination 1</option>
                                                    <option value="Mid Examination 2">Mid Examination 2</option>
                                                    <option value="End Semester">End Semester</option>
                                                    <option value="Assignment">Assignment</option>
                                                    <option value="Project">Project</option>
                                                    <option value="Lab">Lab</option>
                                                    <option value="Viva">Viva</option>
                                                    <option value="Quiz">Quiz</option>
                                                </select>
                                            </div>
                                            <div class="mb-3">
                                                <label for="template_max_marks" class="form-label">Maximum Marks</label>
                                                <input type="number" class="form-control" id="template_max_marks" name="max_marks" step="0.01" min="0.01" required>
                                            </div>
                                            <button type="submit" class="btn btn-primary w-100">
                                                <i class="fas fa-save me-2"></i>Save Template
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="card">
                                    <div class="card-header bg-secondary text-white">
                                        <h5 class="mb-0"><i class="fas fa-list me-2"></i>Saved Templates</h5>
                                    </div>
                                    <div class="card-body">
                                        <div id="templatesContainer">
                                            <div class="text-center py-4">
                                                <div class="spinner-border text-secondary" role="status">
                                                    <span class="visually-hidden">Loading...</span>
                                                </div>
                                                <p class="mt-2">Loading templates...</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php
        // Close the database connection
        $conn->close();
        ?>
    </div>

    <!-- Help Modal -->
    <div class="modal fade" id="helpModal" tabindex="-1" aria-labelledby="helpModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="helpModalLabel">Grade Management System Help</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="accordion" id="helpAccordion">
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="helpHeading1">
                                <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#helpCollapse1">
                                    <i class="fas fa-plus me-2"></i>Add New Grades
                                </button>
                            </h2>
                            <div id="helpCollapse1" class="accordion-collapse collapse show" data-bs-parent="#helpAccordion">
                                <div class="accordion-body">
                                    <ul>
                                        <li>Select assessment type and maximum marks</li>
                                        <li>Choose between general or individual comments</li>
                                        <li>Use quick actions to mark all students present/absent</li>
                                        <li>Enter marks for each student - grades calculate automatically</li>
                                        <li>Preview before submitting to review all entries</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="helpHeading2">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#helpCollapse2">
                                    <i class="fas fa-edit me-2"></i>Edit Existing Grades
                                </button>
                            </h2>
                            <div id="helpCollapse2" class="accordion-collapse collapse" data-bs-parent="#helpAccordion">
                                <div class="accordion-body">
                                    <ul>
                                        <li>Filter grades by assessment type, student, or grade range</li>
                                        <li>Select individual grades or use "Select All" for bulk operations</li>
                                        <li>Modify marks and comments for selected grades</li>
                                        <li>Preview changes before applying them</li>
                                        <li>Automatic backup is created before any changes</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="helpHeading3">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#helpCollapse3">
                                    <i class="fas fa-trash me-2"></i>Delete Grades
                                </button>
                            </h2>
                            <div id="helpCollapse3" class="accordion-collapse collapse" data-bs-parent="#helpAccordion">
                                <div class="accordion-body">
                                    <ul>
                                        <li>Filter and select grades you want to delete</li>
                                        <li>Multiple selection options available</li>
                                        <li>Preview deletion before confirming</li>
                                        <li>Automatic backup created before deletion</li>
                                        <li>Deleted grades can be restored from backups</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="helpHeading4">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#helpCollapse4">
                                    <i class="fas fa-history me-2"></i>History & Backups
                                </button>
                            </h2>
                            <div id="helpCollapse4" class="accordion-collapse collapse" data-bs-parent="#helpAccordion">
                                <div class="accordion-body">
                                    <ul>
                                        <li>View complete history of all grade changes</li>
                                        <li>See who made changes and when</li>
                                        <li>Create manual backups anytime</li>
                                        <li>Restore from previous backups if needed</li>
                                        <li>Automatic backups created before major operations</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Preview Modal -->
    <div class="modal fade" id="previewModal" tabindex="-1" aria-labelledby="previewModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="previewModalLabel">Preview Changes</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="previewContent"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Continue Editing</button>
                    <button type="button" class="btn btn-success" id="confirmPreviewAction">Confirm & Submit</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer class="bg-dark text-white py-4 mt-5">
        <div class="container">
            <div class="row">
                <div class="col-md-6">
                    <h5>Student Management System</h5>
                    <p>Advanced Grade Management with comprehensive features.</p>
                </div>
                <div class="col-md-6 text-md-end">
                    <p>&copy; 2023 Student Management System. All rights reserved.</p>
                </div>
            </div>
        </div>
    </footer>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        // Global variables
        let maxMarks = 0;
        let studentData = {};
        let selectedGrades = [];
        let currentTab = 'add';
        const subjectId = <?php echo $subject_id; ?>;

        // Grade calculation functions
        function getLetterGrade(percentage) {
            if (percentage >= 90) return 'A+';
            if (percentage >= 85) return 'A';
            if (percentage >= 80) return 'B+';
            if (percentage >= 75) return 'B';
            if (percentage >= 70) return 'C+';
            if (percentage >= 65) return 'C';
            if (percentage >= 60) return 'D+';
            if (percentage >= 55) return 'D';
            return 'F';
        }

        function getGradeBadgeClass(grade) {
            if (grade.includes('A')) return 'bg-success';
            if (grade.includes('B')) return 'bg-primary';
            if (grade.includes('C')) return 'bg-info';
            if (grade.includes('D')) return 'bg-warning';
            return 'bg-danger';
        }

        // Initialize page
        document.addEventListener('DOMContentLoaded', function() {
            // Tab change handlers
            document.querySelectorAll('[data-bs-toggle="tab"]').forEach(tab => {
                tab.addEventListener('shown.bs.tab', function(e) {
                    const targetId = e.target.getAttribute('data-bs-target');
                    currentTab = targetId.replace('#', '').replace('-grades', '').replace('grade-', '');

                    // Load data for specific tabs
                    if (currentTab === 'edit') {
                        loadExistingGrades();
                    } else if (currentTab === 'delete') {
                        loadGradesForDeletion();
                        loadAssessmentTypes();
                    } else if (currentTab === 'history') {
                        loadGradeHistory();
                        loadBackups();
                    } else if (currentTab === 'templates') {
                        loadTemplates();
                    }
                });
            });

            // Comment type toggle for add tab
            const addGeneralRadio = document.getElementById('add_general_comment');
            const addIndividualRadio = document.getElementById('add_individual_comment');

            function toggleAddCommentType() {
                const isGeneral = addGeneralRadio.checked;
                const generalSection = document.getElementById('add_general_comment_section');
                const commentHeader = document.getElementById('addCommentHeader');

                generalSection.style.display = isGeneral ? 'block' : 'none';

                document.querySelectorAll('#add-grades .individual-comment').forEach(textarea => {
                    textarea.style.display = isGeneral ? 'none' : 'block';
                });

                document.querySelectorAll('#add-grades .general-comment-indicator').forEach(indicator => {
                    indicator.style.display = isGeneral ? 'block' : 'none';
                });

                commentHeader.textContent = isGeneral ? 'Comments (General)' : 'Comments (Individual)';
            }

            addGeneralRadio.addEventListener('change', toggleAddCommentType);
            addIndividualRadio.addEventListener('change', toggleAddCommentType);

            // Max marks change handler for add tab
            document.getElementById('add_max_marks').addEventListener('input', function() {
                maxMarks = parseFloat(this.value) || 0;
                // Revalidate all marks
                document.querySelectorAll('#add-grades .marks-input').forEach(input => {
                    if (input.value) {
                        const studentId = input.id.replace('add_marks_', '');
                        validateAndCalculate(studentId, 'add');
                    }
                });
            });

            // Template form handler
            document.getElementById('saveTemplateForm').addEventListener('submit', function(e) {
                e.preventDefault();
                saveTemplate();
            });
        });

        // Add tab functions
        function validateAndCalculate(studentId, prefix) {
            const marksInput = document.getElementById(prefix + '_marks_' + studentId);
            const resultDiv = document.getElementById(prefix + '_result_' + studentId);
            const marks = parseFloat(marksInput.value) || 0;

            const currentMaxMarks = prefix === 'add' ? maxMarks : parseFloat(document.getElementById('add_max_marks').value) || 0;

            if (marks > currentMaxMarks) {
                marksInput.classList.add('invalid');
                marksInput.classList.remove('valid');
                resultDiv.innerHTML = '<div class="text-danger">Invalid!</div>';
                return false;
            } else if (marks >= 0 && currentMaxMarks > 0) {
                marksInput.classList.add('valid');
                marksInput.classList.remove('invalid');

                const percentage = (marks / currentMaxMarks) * 100;
                const grade = getLetterGrade(percentage);
                const badgeClass = getGradeBadgeClass(grade);

                resultDiv.innerHTML = `
                    <div class="percentage-display">${percentage.toFixed(1)}%</div>
                    <div class="grade-display">
                        <span class="badge ${badgeClass}">${grade}</span>
                    </div>
                `;

                if (prefix === 'add') {
                    studentData[studentId] = { marks, percentage, grade };
                    updateLiveStats();
                }
                return true;
            } else {
                marksInput.classList.remove('invalid', 'valid');
                resultDiv.innerHTML = '<div class="percentage-display text-muted">--%</div><div class="grade-display"><span class="badge bg-secondary">--</span></div>';
                if (prefix === 'add') {
                    delete studentData[studentId];
                    updateLiveStats();
                }
                return false;
            }
        }

        function updateLiveStats() {
            const presentStudents = Object.values(studentData);

            if (presentStudents.length === 0) {
                document.getElementById('addLiveStats').style.display = 'none';
                return;
            }

            document.getElementById('addLiveStats').style.display = 'block';

            const marks = presentStudents.map(s => s.marks);
            const percentages = presentStudents.map(s => s.percentage);

            const average = percentages.reduce((a, b) => a + b, 0) / percentages.length;
            const highest = Math.max(...marks);
            const lowest = Math.min(...marks);

            document.getElementById('addClassAverage').textContent = average.toFixed(1) + '%';
            document.getElementById('addHighestScore').textContent = highest;
            document.getElementById('addLowestScore').textContent = lowest;
            document.getElementById('addGradedCount').textContent = presentStudents.length + '/<?php echo count($enrolled_students); ?>';
        }

        function toggleStudentStatus(studentId, prefix) {
            const presentRadio = document.getElementById(prefix + '_present_' + studentId);
            const absentRadio = document.getElementById(prefix + '_absent_' + studentId);
            const marksInput = document.getElementById(prefix + '_marks_' + studentId);
            const row = document.getElementById(prefix + '_row_' + studentId);
            const resultDiv = document.getElementById(prefix + '_result_' + studentId);

            if (absentRadio.checked) {
                row.classList.add('absent');
                marksInput.disabled = true;
                marksInput.value = '';
                marksInput.classList.remove('valid', 'invalid');
                resultDiv.innerHTML = '<div class="text-muted">Absent</div>';
                if (prefix === 'add') {
                    delete studentData[studentId];
                }
            } else {
                row.classList.remove('absent');
                marksInput.disabled = false;
                resultDiv.innerHTML = '<div class="percentage-display text-muted">--%</div><div class="grade-display"><span class="badge bg-secondary">--</span></div>';
            }

            if (prefix === 'add') {
                updateLiveStats();
            }
        }

        function markAllPresent(prefix) {
            document.querySelectorAll(`input[id^="${prefix}_present_"]`).forEach(radio => {
                radio.checked = true;
                const studentId = radio.id.replace(prefix + '_present_', '');
                toggleStudentStatus(studentId, prefix);
            });
        }

        function markAllAbsent(prefix) {
            document.querySelectorAll(`input[id^="${prefix}_absent_"]`).forEach(radio => {
                radio.checked = true;
                const studentId = radio.id.replace(prefix + '_absent_', '');
                toggleStudentStatus(studentId, prefix);
            });
        }

        function validateAddForm() {
            const assessmentType = document.getElementById('add_assessment_type').value;
            const maxMarksValue = document.getElementById('add_max_marks').value;

            if (!assessmentType) {
                alert('Please select an assessment type');
                return false;
            }

            if (!maxMarksValue || maxMarksValue <= 0) {
                alert('Please enter valid maximum marks');
                return false;
            }

            const invalidInputs = document.querySelectorAll('#add-grades .marks-input.invalid');
            if (invalidInputs.length > 0) {
                alert('Some students have invalid marks. Please correct them before submitting.');
                return false;
            }

            const presentStudents = Object.keys(studentData).length;
            const absentStudents = document.querySelectorAll('#add-grades input[value="absent"]:checked').length;

            if (presentStudents === 0 && absentStudents === 0) {
                alert('Please enter marks for at least one student or mark students as absent');
                return false;
            }

            return confirm(`Are you sure you want to submit grades for ${presentStudents} students?`);
        }

        // Edit tab functions
        function loadExistingGrades() {
            const assessmentFilter = document.getElementById('edit_filter_assessment').value;
            const studentFilter = document.getElementById('edit_filter_student').value;
            const gradeFilter = document.getElementById('edit_filter_grade').value;

            const params = new URLSearchParams({
                action: 'load_existing_grades',
                subject_id: subjectId,
                assessment: assessmentFilter,
                student: studentFilter,
                grade_range: gradeFilter
            });

            fetch(`grade_management_api.php?${params}`)
                .then(response => response.json())
                .then(data => {
                    displayExistingGrades(data.grades);
                })
                .catch(error => {
                    console.error('Error loading grades:', error);
                    document.getElementById('existingGradesContainer').innerHTML =
                        '<div class="alert alert-danger">Error loading grades. Please try again.</div>';
                });
        }

        function displayExistingGrades(grades) {
            const container = document.getElementById('existingGradesContainer');

            if (grades.length === 0) {
                container.innerHTML = '<div class="alert alert-info">No grades found matching the selected filters.</div>';
                document.getElementById('bulkEditForm').style.display = 'none';
                return;
            }

            let html = '<div class="table-responsive"><table class="table table-hover"><thead class="table-light"><tr>';
            html += '<th><input type="checkbox" id="selectAllGrades" onchange="selectAllGrades(this.checked)"></th>';
            html += '<th>Student</th><th>Assessment</th><th>Marks</th><th>Grade</th><th>Date</th><th>Actions</th></tr></thead><tbody>';

            grades.forEach(grade => {
                const badgeClass = getGradeBadgeClass(grade.grade_letter);
                html += `<tr class="grade-card" data-grade-id="${grade.id}">
                    <td><input type="checkbox" class="grade-checkbox" value="${grade.id}" onchange="updateSelectedGrades()"></td>
                    <td><strong>${grade.roll_number}</strong><br><small>${grade.student_name}</small></td>
                    <td>${grade.assessment_type}</td>
                    <td>${grade.marks_obtained}/${grade.max_marks} (${grade.percentage}%)</td>
                    <td><span class="badge ${badgeClass}">${grade.grade_letter}</span></td>
                    <td>${new Date(grade.graded_date).toLocaleDateString()}</td>
                    <td>
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="editSingleGrade(${grade.id})">
                            <i class="fas fa-edit"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="deleteSingleGrade(${grade.id})">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>`;
            });

            html += '</tbody></table></div>';
            container.innerHTML = html;
        }

        function selectAllGrades(checked) {
            document.querySelectorAll('.grade-checkbox').forEach(checkbox => {
                checkbox.checked = checked;
            });
            updateSelectedGrades();
        }

        function updateSelectedGrades() {
            selectedGrades = Array.from(document.querySelectorAll('.grade-checkbox:checked')).map(cb => cb.value);
            document.getElementById('selectedGradesCount').textContent = selectedGrades.length;

            if (selectedGrades.length > 0) {
                document.getElementById('bulkEditForm').style.display = 'block';
                generateEditTable();
            } else {
                document.getElementById('bulkEditForm').style.display = 'none';
            }
        }

        function generateEditTable() {
            const selectedCheckboxes = document.querySelectorAll('.grade-checkbox:checked');
            let html = '<div class="table-responsive"><table class="table table-bordered"><thead><tr>';
            html += '<th>Student</th><th>Assessment</th><th>Current Marks</th><th>New Marks</th><th>New Max Marks</th><th>Comments</th></tr></thead><tbody>';

            selectedCheckboxes.forEach(checkbox => {
                const row = checkbox.closest('tr');
                const gradeId = checkbox.value;
                const studentInfo = row.cells[1].innerHTML;
                const assessment = row.cells[2].textContent;
                const currentMarks = row.cells[3].textContent;

                html += `<tr>
                    <td>${studentInfo}</td>
                    <td>${assessment}</td>
                    <td>${currentMarks}</td>
                    <td>
                        <input type="number" class="form-control marks-input" name="edit_data[${gradeId}][marks]"
                               step="0.01" min="0" required oninput="validateEditMarks(this, ${gradeId})">
                        <input type="hidden" name="selected_grades[]" value="${gradeId}">
                    </td>
                    <td>
                        <input type="number" class="form-control" name="edit_data[${gradeId}][max_marks]"
                               step="0.01" min="0.01" required>
                    </td>
                    <td>
                        <textarea class="form-control form-control-sm" name="edit_data[${gradeId}][comments]"
                                  rows="2" placeholder="Updated comments"></textarea>
                    </td>
                </tr>`;
            });

            html += '</tbody></table></div>';
            document.getElementById('editGradesTable').innerHTML = html;
        }

        function validateEditMarks(input, gradeId) {
            const maxMarksInput = input.closest('tr').querySelector('input[name*="max_marks"]');
            const marks = parseFloat(input.value) || 0;
            const maxMarks = parseFloat(maxMarksInput.value) || 0;

            if (maxMarks > 0 && marks > maxMarks) {
                input.classList.add('invalid');
                input.classList.remove('valid');
            } else if (marks >= 0) {
                input.classList.add('valid');
                input.classList.remove('invalid');
            } else {
                input.classList.remove('invalid', 'valid');
            }
        }

        function validateEditForm() {
            const invalidInputs = document.querySelectorAll('#editGradesTable .marks-input.invalid');
            if (invalidInputs.length > 0) {
                alert('Some marks are invalid. Please correct them before submitting.');
                return false;
            }

            return confirm(`Are you sure you want to update ${selectedGrades.length} grades?`);
        }

        // Delete tab functions
        function loadGradesForDeletion() {
            const assessmentFilter = document.getElementById('delete_filter_assessment').value;
            const studentFilter = document.getElementById('delete_filter_student').value;

            const params = new URLSearchParams({
                action: 'load_existing_grades',
                subject_id: subjectId,
                assessment: assessmentFilter,
                student: studentFilter
            });

            fetch(`grade_management_api.php?${params}`)
                .then(response => response.json())
                .then(data => {
                    displayGradesForDeletion(data.grades);
                })
                .catch(error => {
                    console.error('Error loading grades:', error);
                    document.getElementById('deletionGradesContainer').innerHTML =
                        '<div class="alert alert-danger">Error loading grades. Please try again.</div>';
                });
        }

        function displayGradesForDeletion(grades) {
            const container = document.getElementById('deletionGradesContainer');

            if (grades.length === 0) {
                container.innerHTML = '<div class="alert alert-info">No grades found matching the selected filters.</div>';
                document.getElementById('bulkDeleteForm').style.display = 'none';
                return;
            }

            let html = '<div class="table-responsive"><table class="table table-hover"><thead class="table-light"><tr>';
            html += '<th><input type="checkbox" id="selectAllForDelete" onchange="selectAllForDeletion(this.checked)"></th>';
            html += '<th>Student</th><th>Assessment</th><th>Marks</th><th>Grade</th><th>Date</th></tr></thead><tbody>';

            grades.forEach(grade => {
                const badgeClass = getGradeBadgeClass(grade.grade_letter);
                html += `<tr>
                    <td><input type="checkbox" class="delete-checkbox" value="${grade.id}" onchange="updateSelectedForDeletion()"></td>
                    <td><strong>${grade.roll_number}</strong><br><small>${grade.student_name}</small></td>
                    <td>${grade.assessment_type}</td>
                    <td>${grade.marks_obtained}/${grade.max_marks} (${grade.percentage}%)</td>
                    <td><span class="badge ${badgeClass}">${grade.grade_letter}</span></td>
                    <td>${new Date(grade.graded_date).toLocaleDateString()}</td>
                </tr>`;
            });

            html += '</tbody></table></div>';
            container.innerHTML = html;
        }

        function selectAllForDeletion(checked) {
            document.querySelectorAll('.delete-checkbox').forEach(checkbox => {
                checkbox.checked = checked;
            });
            updateSelectedForDeletion();
        }

        function updateSelectedForDeletion() {
            const selectedForDelete = Array.from(document.querySelectorAll('.delete-checkbox:checked')).map(cb => cb.value);
            document.getElementById('selectedDeleteCount').textContent = selectedForDelete.length;

            if (selectedForDelete.length > 0) {
                document.getElementById('bulkDeleteForm').style.display = 'block';
                generateDeleteList(selectedForDelete);
            } else {
                document.getElementById('bulkDeleteForm').style.display = 'none';
            }
        }

        function generateDeleteList(selectedIds) {
            let html = '';
            selectedIds.forEach(id => {
                html += `<input type="hidden" name="selected_grades[]" value="${id}">`;
            });
            document.getElementById('deleteGradesList').innerHTML = html;
        }

        function confirmBulkDelete() {
            const selectedCount = document.querySelectorAll('.delete-checkbox:checked').length;
            return confirm(`Are you sure you want to delete ${selectedCount} grades? This action cannot be undone! A backup will be created automatically.`);
        }

        // Assessment Cancellation Functions
        function loadAssessmentTypes() {
            const params = new URLSearchParams({
                action: 'load_assessment_types',
                subject_id: subjectId
            });

            fetch(`grade_management_api.php?${params}`)
                .then(response => response.json())
                .then(data => {
                    populateAssessmentDropdown(data.assessments);
                })
                .catch(error => {
                    console.error('Error loading assessment types:', error);
                });
        }

        function populateAssessmentDropdown(assessments) {
            const dropdown = document.getElementById('cancel_assessment_type');
            dropdown.innerHTML = '<option value="">Select assessment type to cancel</option>';

            assessments.forEach(assessment => {
                const option = document.createElement('option');
                option.value = assessment.assessment_type;
                option.textContent = `${assessment.assessment_type} (${assessment.student_count} students)`;
                option.dataset.info = JSON.stringify(assessment);
                dropdown.appendChild(option);
            });

            // Add change event listener
            dropdown.addEventListener('change', function() {
                const selectedOption = this.options[this.selectedIndex];
                const cancelBtn = document.getElementById('cancelAssessmentBtn');
                const infoDiv = document.getElementById('cancel_assessment_info');

                if (this.value) {
                    const info = JSON.parse(selectedOption.dataset.info);
                    const avgPercentage = ((info.avg_marks / info.max_marks) * 100).toFixed(1);

                    infoDiv.innerHTML = `
                        <strong>${info.student_count} students</strong> |
                        Avg: ${info.avg_marks.toFixed(1)}/${info.max_marks} (${avgPercentage}%) |
                        Last graded: ${new Date(info.last_graded).toLocaleDateString()}
                    `;
                    cancelBtn.disabled = false;
                } else {
                    infoDiv.textContent = 'Select an assessment to see details';
                    cancelBtn.disabled = true;
                }
            });
        }

        function previewAssessmentCancellation() {
            const assessmentType = document.getElementById('cancel_assessment_type').value;

            if (!assessmentType) {
                alert('Please select an assessment type first');
                return;
            }

            const params = new URLSearchParams({
                action: 'preview_assessment_cancellation',
                subject_id: subjectId,
                assessment_type: assessmentType
            });

            fetch(`grade_management_api.php?${params}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        showCancellationPreview(assessmentType, data.grades);
                    } else {
                        alert('Error: ' + data.message);
                    }
                })
                .catch(error => {
                    console.error('Error loading preview:', error);
                    alert('Error loading preview. Please try again.');
                });
        }

        function showCancellationPreview(assessmentType, grades) {
            const modal = new bootstrap.Modal(document.getElementById('previewModal'));
            document.getElementById('previewModalLabel').textContent = `Preview: Cancel "${assessmentType}" for All Students`;

            let previewContent = `
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <strong>Warning:</strong> This will permanently delete the "${assessmentType}" assessment for ALL ${grades.length} students.
                    A backup will be created automatically before deletion.
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered">
                        <thead class="table-dark">
                            <tr>
                                <th>Student</th>
                                <th>Marks</th>
                                <th>Grade</th>
                                <th>Comments</th>
                            </tr>
                        </thead>
                        <tbody>
            `;

            grades.forEach(grade => {
                const badgeClass = getGradeBadgeClass(grade.grade_letter);
                previewContent += `
                    <tr>
                        <td><strong>${grade.roll_number}</strong><br><small>${grade.student_name}</small></td>
                        <td>${grade.marks_obtained}/${grade.max_marks} (${grade.percentage}%)</td>
                        <td><span class="badge ${badgeClass}">${grade.grade_letter}</span></td>
                        <td>${grade.comments || '-'}</td>
                    </tr>
                `;
            });

            previewContent += `
                        </tbody>
                    </table>
                </div>
                <div class="alert alert-info">
                    <strong>Summary:</strong> ${grades.length} grades will be deleted for "${assessmentType}"
                </div>
            `;

            document.getElementById('previewContent').innerHTML = previewContent;

            // Update confirm button
            document.getElementById('confirmPreviewAction').onclick = function() {
                modal.hide();
                performAssessmentCancellation(assessmentType);
            };
            document.getElementById('confirmPreviewAction').textContent = 'Confirm Cancellation';
            document.getElementById('confirmPreviewAction').className = 'btn btn-danger';

            modal.show();
        }

        function cancelAssessmentForAll() {
            const assessmentType = document.getElementById('cancel_assessment_type').value;

            if (!assessmentType) {
                alert('Please select an assessment type first');
                return;
            }

            const confirmMessage = `Are you sure you want to CANCEL "${assessmentType}" for ALL students?\n\n` +
                                 `This will permanently delete all grades for this assessment.\n` +
                                 `A backup will be created automatically.\n\n` +
                                 `This action cannot be undone!`;

            if (confirm(confirmMessage)) {
                performAssessmentCancellation(assessmentType);
            }
        }

        function performAssessmentCancellation(assessmentType) {
            const formData = new FormData();
            formData.append('action', 'cancel_assessment');
            formData.append('subject_id', subjectId);
            formData.append('assessment_type', assessmentType);

            // Show loading state
            const cancelBtn = document.getElementById('cancelAssessmentBtn');
            const originalText = cancelBtn.innerHTML;
            cancelBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Cancelling...';
            cancelBtn.disabled = true;

            fetch('grade_management_api.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert(`Success: ${data.message}\nBackup ID: ${data.backup_id}`);

                    // Refresh all relevant data
                    loadAssessmentTypes();
                    loadGradesForDeletion();
                    if (currentTab === 'edit') loadExistingGrades();
                    if (currentTab === 'history') {
                        loadGradeHistory();
                        loadBackups();
                    }

                    // Reset form
                    document.getElementById('cancel_assessment_type').value = '';
                    document.getElementById('cancel_assessment_info').textContent = 'Select an assessment to see details';
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error cancelling assessment:', error);
                alert('Error cancelling assessment. Please try again.');
            })
            .finally(() => {
                // Restore button state
                cancelBtn.innerHTML = originalText;
                cancelBtn.disabled = true;
            });
        }

        // History & Backups functions
        function loadGradeHistory() {
            const params = new URLSearchParams({
                action: 'load_grade_history',
                subject_id: subjectId
            });

            fetch(`grade_management_api.php?${params}`)
                .then(response => response.json())
                .then(data => {
                    displayGradeHistory(data.history);
                })
                .catch(error => {
                    console.error('Error loading history:', error);
                    document.getElementById('gradeHistoryContainer').innerHTML =
                        '<div class="alert alert-danger">Error loading history. Please try again.</div>';
                });
        }

        function displayGradeHistory(history) {
            const container = document.getElementById('gradeHistoryContainer');

            if (history.length === 0) {
                container.innerHTML = '<div class="alert alert-info">No grade history found.</div>';
                return;
            }

            let html = '';
            history.forEach(entry => {
                const actionColor = entry.action_type === 'INSERT' ? 'success' :
                                  entry.action_type === 'UPDATE' ? 'warning' : 'danger';

                html += `<div class="card mb-2">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <h6 class="mb-1">
                                    <span class="badge bg-${actionColor}">${entry.action_type}</span>
                                    ${entry.student_name} (${entry.roll_number})
                                </h6>
                                <p class="mb-1"><strong>${entry.assessment_type}</strong></p>
                                ${entry.action_type === 'UPDATE' ?
                                    `<small>Changed: ${entry.old_marks_obtained}/${entry.old_max_marks} → ${entry.new_marks_obtained}/${entry.new_max_marks}</small>` :
                                    entry.action_type === 'INSERT' ?
                                    `<small>Added: ${entry.new_marks_obtained}/${entry.new_max_marks} (${entry.new_grade_letter})</small>` :
                                    `<small>Deleted: ${entry.old_marks_obtained}/${entry.old_max_marks} (${entry.old_grade_letter})</small>`
                                }
                            </div>
                            <div class="text-end">
                                <small class="text-muted">${new Date(entry.changed_at).toLocaleString()}</small>
                                <br><small>by ${entry.faculty_name || 'System'}</small>
                            </div>
                        </div>
                    </div>
                </div>`;
            });

            container.innerHTML = html;
        }

        function loadBackups() {
            const params = new URLSearchParams({
                action: 'load_backups',
                subject_id: subjectId
            });

            fetch(`grade_management_api.php?${params}`)
                .then(response => response.json())
                .then(data => {
                    displayBackups(data.backups);
                })
                .catch(error => {
                    console.error('Error loading backups:', error);
                    document.getElementById('backupsContainer').innerHTML =
                        '<div class="alert alert-danger">Error loading backups. Please try again.</div>';
                });
        }

        function displayBackups(backups) {
            const container = document.getElementById('backupsContainer');

            if (backups.length === 0) {
                container.innerHTML = '<div class="alert alert-info">No backups found.</div>';
                return;
            }

            let html = '';
            backups.forEach(backup => {
                html += `<div class="backup-item">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <h6 class="mb-1">${backup.backup_name}</h6>
                            <small class="text-muted">
                                ${backup.grade_count} grades | ${new Date(backup.created_at).toLocaleString()}
                            </small>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-success" onclick="restoreBackup(${backup.id})">
                            <i class="fas fa-undo me-1"></i>Restore
                        </button>
                    </div>
                </div>`;
            });

            container.innerHTML = html;
        }

        function createManualBackup() {
            const backupName = prompt('Enter backup name:', 'Manual Backup - ' + new Date().toLocaleString());
            if (!backupName) return;

            const formData = new FormData();
            formData.append('action', 'create_backup');
            formData.append('subject_id', subjectId);
            formData.append('backup_name', backupName);

            fetch('grade_management_api.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    loadBackups(); // Refresh backup list
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error creating backup:', error);
                alert('Error creating backup. Please try again.');
            });
        }

        function restoreBackup(backupId) {
            if (!confirm('Are you sure you want to restore this backup? Current grades will be replaced!')) {
                return;
            }

            const formData = new FormData();
            formData.append('action', 'restore_backup');
            formData.append('subject_id', subjectId);
            formData.append('backup_id', backupId);

            fetch('grade_management_api.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    // Refresh all tabs
                    loadGradeHistory();
                    loadBackups();
                    if (currentTab === 'edit') loadExistingGrades();
                    if (currentTab === 'delete') loadGradesForDeletion();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error restoring backup:', error);
                alert('Error restoring backup. Please try again.');
            });
        }

        // Templates functions
        function loadTemplates() {
            const params = new URLSearchParams({
                action: 'load_templates',
                subject_id: subjectId
            });

            fetch(`grade_management_api.php?${params}`)
                .then(response => response.json())
                .then(data => {
                    displayTemplates(data.templates);
                })
                .catch(error => {
                    console.error('Error loading templates:', error);
                    document.getElementById('templatesContainer').innerHTML =
                        '<div class="alert alert-danger">Error loading templates. Please try again.</div>';
                });
        }

        function displayTemplates(templates) {
            const container = document.getElementById('templatesContainer');

            if (templates.length === 0) {
                container.innerHTML = '<div class="alert alert-info">No templates saved yet.</div>';
                return;
            }

            let html = '';
            templates.forEach(template => {
                html += `<div class="template-card" onclick="loadTemplate(${template.id})">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <h6 class="mb-1">${template.template_name}</h6>
                            <p class="mb-1"><strong>${template.assessment_type}</strong></p>
                            <small class="text-muted">Max Marks: ${template.max_marks}</small>
                        </div>
                        <div>
                            <small class="text-muted">${new Date(template.created_at).toLocaleDateString()}</small>
                            <br>
                            <button type="button" class="btn btn-sm btn-outline-primary mt-1" onclick="event.stopPropagation(); loadTemplate(${template.id})">
                                <i class="fas fa-download me-1"></i>Use
                            </button>
                        </div>
                    </div>
                </div>`;
            });

            container.innerHTML = html;
        }

        function saveTemplate() {
            const templateName = document.getElementById('template_name').value;
            const assessmentType = document.getElementById('template_assessment').value;
            const maxMarks = document.getElementById('template_max_marks').value;

            if (!templateName || !assessmentType || !maxMarks) {
                alert('Please fill all template fields');
                return;
            }

            const formData = new FormData();
            formData.append('action', 'save_template');
            formData.append('subject_id', subjectId);
            formData.append('template_name', templateName);
            formData.append('assessment_type', assessmentType);
            formData.append('max_marks', maxMarks);
            formData.append('template_data', JSON.stringify({
                comment_type: 'general',
                general_comment: ''
            }));

            fetch('grade_management_api.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    document.getElementById('saveTemplateForm').reset();
                    loadTemplates(); // Refresh template list
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error saving template:', error);
                alert('Error saving template. Please try again.');
            });
        }

        function loadTemplate(templateId) {
            const params = new URLSearchParams({
                action: 'load_template',
                template_id: templateId
            });

            fetch(`grade_management_api.php?${params}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // Switch to add tab and populate fields
                        document.getElementById('add-tab').click();
                        document.getElementById('add_assessment_type').value = data.template.assessment_type;
                        document.getElementById('add_max_marks').value = data.template.max_marks;

                        // Trigger change events
                        document.getElementById('add_max_marks').dispatchEvent(new Event('input'));

                        alert('Template loaded successfully! You can now enter marks for students.');
                    } else {
                        alert('Error: ' + data.message);
                    }
                })
                .catch(error => {
                    console.error('Error loading template:', error);
                    alert('Error loading template. Please try again.');
                });
        }

        // Preview functions
        function previewGrades(type) {
            // Implementation for preview functionality
            const modal = new bootstrap.Modal(document.getElementById('previewModal'));
            document.getElementById('previewModalLabel').textContent = 'Preview ' + type.charAt(0).toUpperCase() + type.slice(1) + ' Operation';

            let previewContent = '<div class="alert alert-info">Preview functionality will show a summary of changes before submission.</div>';
            document.getElementById('previewContent').innerHTML = previewContent;

            modal.show();
        }
    </script>
</body>
</html>