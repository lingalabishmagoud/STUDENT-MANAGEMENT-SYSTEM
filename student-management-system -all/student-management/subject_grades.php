<?php
// Start session
session_start();

// Check if faculty is logged in
if (!isset($_SESSION['faculty_id']) || !isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'faculty') {
    header("Location: faculty_login.php");
    exit();
}

$faculty_id = $_SESSION['faculty_id'];
$faculty_name = $_SESSION['faculty_name'];

// Handle logout
if (isset($_GET['logout'])) {
    session_unset();
    session_destroy();
    header("Location: faculty_login.php?logout=1");
    exit();
}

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

// Handle form submissions
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        if ($_POST['action'] == 'add_grade') {
            $student_id = intval($_POST['student_id']);
            $assessment_type = trim($_POST['assessment_type']);
            $marks_obtained = floatval($_POST['marks_obtained']);
            $max_marks = floatval($_POST['max_marks']);
            $comments = trim($_POST['comments']);

            // Validate inputs
            if ($student_id > 0 && !empty($assessment_type) && $marks_obtained >= 0 && $max_marks > 0 && $marks_obtained <= $max_marks) {
                // Calculate grade letter and points
                $percentage = ($marks_obtained / $max_marks) * 100;
                $grade_letter = getLetterGrade($percentage);
                $grade_points = getGradePoints($percentage);

                // Check if subject_grades table exists, if not create it
                $table_check = $conn->query("SHOW TABLES LIKE 'subject_grades'");
                if ($table_check->num_rows == 0) {
                    // Create the table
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
                        FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
                        FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
                        FOREIGN KEY (graded_by) REFERENCES faculty(id) ON DELETE CASCADE
                    )";
                    $conn->query($create_table);
                }

                $stmt = $conn->prepare("INSERT INTO subject_grades (student_id, subject_id, assessment_type, marks_obtained, max_marks, grade_letter, grade_points, comments, graded_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("iisddsdsi", $student_id, $subject_id, $assessment_type, $marks_obtained, $max_marks, $grade_letter, $grade_points, $comments, $faculty_id);

                if ($stmt->execute()) {
                    $message = "Grade added successfully!";
                    $message_type = "success";
                } else {
                    $message = "Error adding grade: " . $conn->error;
                    $message_type = "danger";
                }
                $stmt->close();
            } else {
                $message = "Please fill all fields correctly. Marks obtained cannot exceed maximum marks.";
                $message_type = "danger";
            }
        } elseif ($_POST['action'] == 'update_grade') {
            $grade_id = intval($_POST['grade_id']);
            $assessment_type = trim($_POST['assessment_type']);
            $marks_obtained = floatval($_POST['marks_obtained']);
            $max_marks = floatval($_POST['max_marks']);
            $comments = trim($_POST['comments']);

            if ($grade_id > 0 && !empty($assessment_type) && $marks_obtained >= 0 && $max_marks > 0 && $marks_obtained <= $max_marks) {
                $percentage = ($marks_obtained / $max_marks) * 100;
                $grade_letter = getLetterGrade($percentage);
                $grade_points = getGradePoints($percentage);

                $stmt = $conn->prepare("UPDATE subject_grades SET assessment_type = ?, marks_obtained = ?, max_marks = ?, grade_letter = ?, grade_points = ?, comments = ? WHERE id = ? AND subject_id = ?");
                $stmt->bind_param("sddsdiii", $assessment_type, $marks_obtained, $max_marks, $grade_letter, $grade_points, $comments, $grade_id, $subject_id);

                if ($stmt->execute()) {
                    $message = "Grade updated successfully!";
                    $message_type = "success";
                } else {
                    $message = "Error updating grade: " . $conn->error;
                    $message_type = "danger";
                }
                $stmt->close();
            } else {
                $message = "Please fill all fields correctly. Marks obtained cannot exceed maximum marks.";
                $message_type = "danger";
            }
        } elseif ($_POST['action'] == 'delete_grade') {
            $grade_id = intval($_POST['grade_id']);

            if ($grade_id > 0) {
                $stmt = $conn->prepare("DELETE FROM subject_grades WHERE id = ? AND subject_id = ?");
                $stmt->bind_param("ii", $grade_id, $subject_id);

                if ($stmt->execute()) {
                    $message = "Grade deleted successfully!";
                    $message_type = "success";
                } else {
                    $message = "Error deleting grade: " . $conn->error;
                    $message_type = "danger";
                }
                $stmt->close();
            }
        }
    }
}

// Function to convert percentage to letter grade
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

// Function to convert percentage to GPA points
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

// Get enrolled students for this subject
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

// Get all grades for this subject
$all_grades = [];
$table_check = $conn->query("SHOW TABLES LIKE 'subject_grades'");
if ($table_check->num_rows > 0) {
    $stmt = $conn->prepare("
        SELECT sg.*, s.full_name as student_name, s.roll_number as student_roll
        FROM subject_grades sg
        JOIN students s ON sg.student_id = s.id
        WHERE sg.subject_id = ?
        ORDER BY s.roll_number, sg.graded_date DESC
    ");
    $stmt->bind_param("i", $subject_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $all_grades[] = $row;
        }
    }
}

// Group grades by student
$student_grades = [];
foreach ($all_grades as $grade) {
    $student_grades[$grade['student_id']][] = $grade;
}

$stmt->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Subject Grades - Student Management System</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="style.css">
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
                    <a href="?logout=1" class="btn btn-light btn-sm"><i class="fas fa-sign-out-alt me-2"></i>Logout</a>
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
                <li class="breadcrumb-item active" aria-current="page"><?php echo htmlspecialchars($subject['subject_code']); ?></li>
            </ol>
        </nav>

        <!-- Subject Header -->
        <div class="row mb-4">
            <div class="col-md-8">
                <h2><i class="fas fa-graduation-cap me-2"></i><?php echo htmlspecialchars($subject['subject_code']); ?> - <?php echo htmlspecialchars($subject['subject_name']); ?></h2>
                <p class="text-muted">Manage grades for enrolled students</p>
            </div>
            <div class="col-md-4 text-end">
                <div class="btn-group" role="group">
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addGradeModal">
                        <i class="fas fa-plus me-2"></i>Add Individual Grade
                    </button>
                    <a href="bulk_manage_grades.php?subject_id=<?php echo $subject_id; ?>" class="btn btn-success">
                        <i class="fas fa-cogs me-2"></i>Advanced Grade Management
                    </a>
                </div>
            </div>
        </div>

        <!-- Messages -->
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Advanced Grade Management Showcase -->
        <div class="card mb-4 border-success">
            <div class="card-header bg-success text-white">
                <h5 class="mb-0"><i class="fas fa-rocket me-2"></i>Advanced Grade Management Features</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-8">
                        <p class="mb-2">Access our comprehensive grade management system with advanced features:</p>
                        <div class="row">
                            <div class="col-md-6">
                                <ul class="list-unstyled">
                                    <li><i class="fas fa-plus text-success me-2"></i>Bulk Add Grades for All Students</li>
                                    <li><i class="fas fa-edit text-warning me-2"></i>Bulk Edit Existing Grades</li>
                                    <li><i class="fas fa-trash text-danger me-2"></i>Bulk Delete & Assessment Cancellation</li>
                                </ul>
                            </div>
                            <div class="col-md-6">
                                <ul class="list-unstyled">
                                    <li><i class="fas fa-history text-info me-2"></i>Complete Audit Trail & History</li>
                                    <li><i class="fas fa-database text-primary me-2"></i>Backup & Restore Functionality</li>
                                    <li><i class="fas fa-save text-secondary me-2"></i>Template System for Quick Setup</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4 text-center">
                        <a href="bulk_manage_grades.php?subject_id=<?php echo $subject_id; ?>" class="btn btn-success btn-lg">
                            <i class="fas fa-cogs me-2"></i>Launch Advanced System
                        </a>
                        <p class="small text-muted mt-2">5-Tab Interface with All Features</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Subject Statistics -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card bg-primary text-white">
                    <div class="card-body text-center">
                        <h5>Enrolled Students</h5>
                        <h3><?php echo count($enrolled_students); ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-success text-white">
                    <div class="card-body text-center">
                        <h5>Total Grades</h5>
                        <h3><?php echo count($all_grades); ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-info text-white">
                    <div class="card-body text-center">
                        <h5>Credits</h5>
                        <h3><?php echo $subject['credits']; ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-warning text-white">
                    <div class="card-body text-center">
                        <h5>Type</h5>
                        <h6><?php echo htmlspecialchars($subject['subject_type'] ?? 'Theory'); ?></h6>
                    </div>
                </div>
            </div>
        </div>

        <!-- Students and Grades -->
        <?php if (count($enrolled_students) > 0): ?>
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fas fa-list me-2"></i>Students and Grades</h5>
                </div>
                <div class="card-body">
                    <div class="accordion" id="studentsAccordion">
                        <?php foreach ($enrolled_students as $index => $student): ?>
                            <div class="accordion-item">
                                <h2 class="accordion-header" id="heading<?php echo $student['id']; ?>">
                                    <button class="accordion-button <?php echo ($index !== 0) ? 'collapsed' : ''; ?>" type="button" data-bs-toggle="collapse"
                                            data-bs-target="#collapse<?php echo $student['id']; ?>"
                                            aria-expanded="<?php echo ($index === 0) ? 'true' : 'false'; ?>"
                                            aria-controls="collapse<?php echo $student['id']; ?>">
                                        <div class="d-flex justify-content-between w-100 me-3">
                                            <span>
                                                <strong><?php echo htmlspecialchars($student['roll_number'] ?? $student['student_id']); ?></strong> -
                                                <?php echo htmlspecialchars($student['full_name']); ?>
                                            </span>
                                            <span>
                                                <?php
                                                if (isset($student_grades[$student['id']]) && count($student_grades[$student['id']]) > 0) {
                                                    $total_marks = 0;
                                                    $total_max = 0;
                                                    foreach ($student_grades[$student['id']] as $grade) {
                                                        $total_marks += $grade['marks_obtained'];
                                                        $total_max += $grade['max_marks'];
                                                    }
                                                    if ($total_max > 0) {
                                                        $avg_percentage = round(($total_marks / $total_max) * 100, 1);
                                                        echo $avg_percentage . '% - ' . getLetterGrade($avg_percentage);
                                                    } else {
                                                        echo "No grades yet";
                                                    }
                                                } else {
                                                    echo "No grades yet";
                                                }
                                                ?>
                                            </span>
                                        </div>
                                    </button>
                                </h2>
                                <div id="collapse<?php echo $student['id']; ?>" class="accordion-collapse collapse <?php echo ($index === 0) ? 'show' : ''; ?>"
                                     aria-labelledby="heading<?php echo $student['id']; ?>" data-bs-parent="#studentsAccordion">
                                    <div class="accordion-body">
                                        <div class="mb-3">
                                            <strong>Email:</strong> <?php echo htmlspecialchars($student['email']); ?> |
                                            <strong>Year:</strong> <?php echo htmlspecialchars($student['year']); ?> |
                                            <strong>Semester:</strong> <?php echo htmlspecialchars($student['semester'] ?? 'N/A'); ?>
                                        </div>

                                        <div class="d-flex justify-content-between align-items-center mb-3">
                                            <h6>Grades</h6>
                                            <button type="button" class="btn btn-sm btn-primary" onclick="openAddGradeModal(<?php echo $student['id']; ?>, '<?php echo htmlspecialchars($student['full_name']); ?>')">
                                                <i class="fas fa-plus me-1"></i>Add Grade
                                            </button>
                                        </div>

                                        <?php if (isset($student_grades[$student['id']]) && count($student_grades[$student['id']]) > 0): ?>
                                            <div class="table-responsive">
                                                <table class="table table-sm table-bordered">
                                                    <thead class="table-light">
                                                        <tr>
                                                            <th>Assessment</th>
                                                            <th>Marks</th>
                                                            <th>Grade</th>
                                                            <th>Date</th>
                                                            <th>Comments</th>
                                                            <th>Actions</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($student_grades[$student['id']] as $grade): ?>
                                                            <tr>
                                                                <td><?php echo htmlspecialchars($grade['assessment_type']); ?></td>
                                                                <td>
                                                                    <?php
                                                                    echo htmlspecialchars($grade['marks_obtained']) . ' / ' . htmlspecialchars($grade['max_marks']);
                                                                    $percentage = round(($grade['marks_obtained'] / $grade['max_marks']) * 100, 1);
                                                                    echo " ($percentage%)";
                                                                    ?>
                                                                </td>
                                                                <td>
                                                                    <span class="badge bg-primary"><?php echo htmlspecialchars($grade['grade_letter']); ?></span>
                                                                    <small>(<?php echo $grade['grade_points']; ?>)</small>
                                                                </td>
                                                                <td><?php echo date('M d, Y', strtotime($grade['graded_date'])); ?></td>
                                                                <td><?php echo htmlspecialchars($grade['comments'] ?? ''); ?></td>
                                                                <td>
                                                                    <button type="button" class="btn btn-sm btn-outline-warning me-1" onclick="editGrade(<?php echo $grade['id']; ?>, '<?php echo htmlspecialchars($grade['assessment_type']); ?>', <?php echo $grade['marks_obtained']; ?>, <?php echo $grade['max_marks']; ?>, '<?php echo htmlspecialchars($grade['comments']); ?>')">
                                                                        <i class="fas fa-edit"></i>
                                                                    </button>
                                                                    <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this grade?')">
                                                                        <input type="hidden" name="action" value="delete_grade">
                                                                        <input type="hidden" name="grade_id" value="<?php echo $grade['id']; ?>">
                                                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                                                            <i class="fas fa-trash"></i>
                                                                        </button>
                                                                    </form>
                                                                </td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        <?php else: ?>
                                            <div class="alert alert-info">
                                                <i class="fas fa-info-circle me-2"></i>No grades recorded for this student yet.
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="alert alert-info">
                <i class="fas fa-info-circle me-2"></i>No students are enrolled in this subject yet.
            </div>
        <?php endif; ?>
    </div>

    <!-- Add Grade Modal -->
    <div class="modal fade" id="addGradeModal" tabindex="-1" aria-labelledby="addGradeModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="addGradeModalLabel">Add Grade</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add_grade">
                        <div class="mb-3">
                            <label for="student_id" class="form-label">Student</label>
                            <select class="form-select" id="student_id" name="student_id" required>
                                <option value="">Select a student</option>
                                <?php foreach ($enrolled_students as $student): ?>
                                    <option value="<?php echo $student['id']; ?>">
                                        <?php echo htmlspecialchars($student['roll_number'] ?? $student['student_id']); ?> -
                                        <?php echo htmlspecialchars($student['full_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="assessment_type" class="form-label">Assessment Type</label>
                            <select class="form-select" id="assessment_type" name="assessment_type" required>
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
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="marks_obtained" class="form-label">Marks Obtained</label>
                                    <input type="number" class="form-control" id="marks_obtained" name="marks_obtained" step="0.01" min="0" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="max_marks" class="form-label">Maximum Marks</label>
                                    <input type="number" class="form-control" id="max_marks" name="max_marks" step="0.01" min="0.01" required>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="comments" class="form-label">Comments (Optional)</label>
                            <textarea class="form-control" id="comments" name="comments" rows="3"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add Grade</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Grade Modal -->
    <div class="modal fade" id="editGradeModal" tabindex="-1" aria-labelledby="editGradeModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editGradeModalLabel">Edit Grade</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="update_grade">
                        <input type="hidden" id="edit_grade_id" name="grade_id">
                        <div class="mb-3">
                            <label for="edit_assessment_type" class="form-label">Assessment Type</label>
                            <select class="form-select" id="edit_assessment_type" name="assessment_type" required>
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
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_marks_obtained" class="form-label">Marks Obtained</label>
                                    <input type="number" class="form-control" id="edit_marks_obtained" name="marks_obtained" step="0.01" min="0" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_max_marks" class="form-label">Maximum Marks</label>
                                    <input type="number" class="form-control" id="edit_max_marks" name="max_marks" step="0.01" min="0.01" required>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="edit_comments" class="form-label">Comments (Optional)</label>
                            <textarea class="form-control" id="edit_comments" name="comments" rows="3"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-warning">Update Grade</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer class="bg-dark text-white py-4 mt-5">
        <div class="container">
            <div class="row">
                <div class="col-md-6">
                    <h5>Student Management System</h5>
                    <p>A comprehensive platform for students and faculty.</p>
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
        function openAddGradeModal(studentId, studentName) {
            document.getElementById('student_id').value = studentId;
            // Optionally, you can update the modal title to include student name
            document.getElementById('addGradeModalLabel').textContent = 'Add Grade for ' + studentName;
            var modal = new bootstrap.Modal(document.getElementById('addGradeModal'));
            modal.show();
        }

        function editGrade(gradeId, assessmentType, marksObtained, maxMarks, comments) {
            document.getElementById('edit_grade_id').value = gradeId;
            document.getElementById('edit_assessment_type').value = assessmentType;
            document.getElementById('edit_marks_obtained').value = marksObtained;
            document.getElementById('edit_max_marks').value = maxMarks;
            document.getElementById('edit_comments').value = comments;

            var modal = new bootstrap.Modal(document.getElementById('editGradeModal'));
            modal.show();
        }

        // Validate marks on input
        document.addEventListener('DOMContentLoaded', function() {
            const marksInputs = document.querySelectorAll('input[name="marks_obtained"]');
            const maxMarksInputs = document.querySelectorAll('input[name="max_marks"]');

            function validateMarks(marksInput, maxMarksInput) {
                const marks = parseFloat(marksInput.value);
                const maxMarks = parseFloat(maxMarksInput.value);

                if (marks > maxMarks) {
                    marksInput.setCustomValidity('Marks obtained cannot exceed maximum marks');
                } else {
                    marksInput.setCustomValidity('');
                }
            }

            marksInputs.forEach(function(input) {
                input.addEventListener('input', function() {
                    const maxMarksInput = this.closest('.modal-body').querySelector('input[name="max_marks"]');
                    validateMarks(this, maxMarksInput);
                });
            });

            maxMarksInputs.forEach(function(input) {
                input.addEventListener('input', function() {
                    const marksInput = this.closest('.modal-body').querySelector('input[name="marks_obtained"]');
                    validateMarks(marksInput, this);
                });
            });
        });
    </script>
</body>
</html>