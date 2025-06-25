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

// Verify that this subject belongs to the logged-in faculty
$stmt = $conn->prepare("SELECT * FROM subjects WHERE id = ? AND faculty_id = ?");
$stmt->bind_param("ii", $subject_id, $faculty_id);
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
$bulk_results = [];

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'bulk_grade') {
    $assessment_type = trim($_POST['assessment_type']);
    $max_marks = floatval($_POST['max_marks']);
    $comment_type = $_POST['comment_type']; // 'general' or 'individual'
    $general_comment = trim($_POST['general_comment'] ?? '');

    $students = $_POST['students'] ?? [];
    $success_count = 0;
    $error_count = 0;
    $absent_count = 0;

    // Check if subject_grades table exists, if not create it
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
            FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
            FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
            FOREIGN KEY (graded_by) REFERENCES faculty(id) ON DELETE CASCADE
        )";
        $conn->query($create_table);
    }

    foreach ($students as $student_id => $student_data) {
        $status = $student_data['status'];

        if ($status == 'absent') {
            $absent_count++;
            continue;
        }

        $marks_obtained = floatval($student_data['marks']);
        $individual_comment = $comment_type == 'individual' ? trim($student_data['comment'] ?? '') : $general_comment;

        // Validate marks
        if ($marks_obtained < 0 || $marks_obtained > $max_marks) {
            $error_count++;
            continue;
        }

        // Calculate grade letter and points
        $percentage = ($marks_obtained / $max_marks) * 100;
        $grade_letter = getLetterGrade($percentage);
        $grade_points = getGradePoints($percentage);

        // Insert grade
        $stmt = $conn->prepare("INSERT INTO subject_grades (student_id, subject_id, assessment_type, marks_obtained, max_marks, grade_letter, grade_points, comments, graded_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("iisddsdsi", $student_id, $subject_id, $assessment_type, $marks_obtained, $max_marks, $grade_letter, $grade_points, $individual_comment, $faculty_id);

        if ($stmt->execute()) {
            $success_count++;
        } else {
            $error_count++;
        }
        $stmt->close();
    }

    $bulk_results = [
        'success' => $success_count,
        'errors' => $error_count,
        'absent' => $absent_count,
        'total' => count($students)
    ];

    if ($success_count > 0) {
        $message = "Bulk grading completed! $success_count grades added successfully.";
        if ($absent_count > 0) $message .= " $absent_count students marked as absent.";
        if ($error_count > 0) $message .= " $error_count entries had errors.";
        $message_type = "success";
    } else {
        $message = "No grades were added. Please check your entries.";
        $message_type = "warning";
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
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bulk Grade Students - Student Management System</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="style.css">
    <style>
        .marks-input.invalid {
            border-color: #dc3545 !important;
            background-color: #f8d7da !important;
        }
        .marks-input.valid {
            border-color: #198754 !important;
            background-color: #d1e7dd !important;
        }
        .student-row.absent {
            background-color: #f8f9fa;
            opacity: 0.7;
        }
        .percentage-display {
            font-weight: bold;
            font-size: 0.9em;
        }
        .grade-display {
            font-weight: bold;
        }
        .stats-card {
            transition: all 0.3s ease;
        }
        .error-highlight {
            background-color: #f8d7da !important;
            border: 2px solid #dc3545 !important;
        }
        .quick-actions {
            background-color: #f8f9fa;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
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
                <li class="breadcrumb-item active" aria-current="page">Bulk Grade</li>
            </ol>
        </nav>

        <!-- Subject Header -->
        <div class="row mb-4">
            <div class="col-md-8">
                <h2><i class="fas fa-table me-2"></i>Bulk Grade: <?php echo htmlspecialchars($subject['subject_code']); ?> - <?php echo htmlspecialchars($subject['subject_name']); ?></h2>
                <p class="text-muted">Grade all students at once for the same assessment</p>
            </div>
            <div class="col-md-4 text-end">
                <a href="subject_grades.php?subject_id=<?php echo $subject_id; ?>" class="btn btn-outline-secondary">
                    <i class="fas fa-arrow-left me-2"></i>Back to Individual Grades
                </a>
            </div>
        </div>

        <!-- Messages -->
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($message); ?>
                <?php if (!empty($bulk_results)): ?>
                    <div class="mt-2">
                        <small>
                            <strong>Summary:</strong>
                            <?php echo $bulk_results['success']; ?> successful,
                            <?php echo $bulk_results['absent']; ?> absent,
                            <?php echo $bulk_results['errors']; ?> errors out of <?php echo $bulk_results['total']; ?> students
                        </small>
                    </div>
                <?php endif; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Live Statistics -->
        <div class="row mb-4" id="liveStats" style="display: none;">
            <div class="col-md-3">
                <div class="card stats-card bg-primary text-white">
                    <div class="card-body text-center">
                        <h5>Class Average</h5>
                        <h3 id="classAverage">0%</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stats-card bg-success text-white">
                    <div class="card-body text-center">
                        <h5>Highest Score</h5>
                        <h3 id="highestScore">0</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stats-card bg-info text-white">
                    <div class="card-body text-center">
                        <h5>Lowest Score</h5>
                        <h3 id="lowestScore">0</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stats-card bg-warning text-white">
                    <div class="card-body text-center">
                        <h5>Graded Students</h5>
                        <h3 id="gradedCount">0/<?php echo count($enrolled_students); ?></h3>
                    </div>
                </div>
            </div>
        </div>

        <?php if (count($enrolled_students) > 0): ?>
            <form method="POST" id="bulkGradeForm">
                <input type="hidden" name="action" value="bulk_grade">

                <!-- Setup Phase -->
                <div class="card mb-4">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="fas fa-cog me-2"></i>Setup Phase - Assessment Configuration</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="assessment_type" class="form-label">Assessment Type</label>
                                    <select class="form-select" id="assessment_type" name="assessment_type" required>
                                        <option value="">Select assessment type</option>
                                        <option value="Internal Assessment 1">Internal Assessment 1</option>
                                        <option value="Internal Assessment 2">Internal Assessment 2</option>
                                        <option value="Internal Assessment 3">Internal Assessment 3</option>
                                        <option value="Mid Semester">Mid Semester</option>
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
                                    <label for="max_marks" class="form-label">Maximum Marks</label>
                                    <input type="number" class="form-control" id="max_marks" name="max_marks" step="0.01" min="0.01" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label class="form-label">Comment Style</label>
                                    <div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="comment_type" id="general_comment_radio" value="general" checked>
                                            <label class="form-check-label" for="general_comment_radio">
                                                General comment for all students
                                            </label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="comment_type" id="individual_comment_radio" value="individual">
                                            <label class="form-check-label" for="individual_comment_radio">
                                                Individual comments for each student
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- General Comment Field -->
                        <div class="row" id="general_comment_section">
                            <div class="col-md-12">
                                <div class="mb-3">
                                    <label for="general_comment" class="form-label">General Comment (Optional)</label>
                                    <textarea class="form-control" id="general_comment" name="general_comment" rows="2" placeholder="This comment will be applied to all students"></textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Quick Actions -->
                <div class="quick-actions">
                    <h6><i class="fas fa-bolt me-2"></i>Quick Actions</h6>
                    <div class="row">
                        <div class="col-md-3">
                            <button type="button" class="btn btn-outline-primary btn-sm w-100" onclick="markAllPresent()">
                                <i class="fas fa-check me-1"></i>Mark All Present
                            </button>
                        </div>
                        <div class="col-md-3">
                            <button type="button" class="btn btn-outline-warning btn-sm w-100" onclick="markAllAbsent()">
                                <i class="fas fa-times me-1"></i>Mark All Absent
                            </button>
                        </div>
                        <div class="col-md-3">
                            <div class="input-group">
                                <input type="number" class="form-control form-control-sm" id="quickMarks" placeholder="Marks">
                                <button type="button" class="btn btn-outline-info btn-sm" onclick="setAllMarks()">
                                    <i class="fas fa-fill me-1"></i>Set All
                                </button>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <button type="button" class="btn btn-outline-secondary btn-sm w-100" onclick="clearAllMarks()">
                                <i class="fas fa-eraser me-1"></i>Clear All
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Grading Phase - Main Table -->
                <div class="card mb-4">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0"><i class="fas fa-table me-2"></i>Grading Phase - Student Marks Entry</h5>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead class="table-dark">
                                    <tr>
                                        <th style="width: 15%;">Roll No.</th>
                                        <th style="width: 25%;">Student Name</th>
                                        <th style="width: 15%;">Status</th>
                                        <th style="width: 15%;">Marks</th>
                                        <th style="width: 15%;">Percentage & Grade</th>
                                        <th style="width: 15%;" id="commentHeader">Comments</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($enrolled_students as $index => $student): ?>
                                        <tr class="student-row" id="row_<?php echo $student['id']; ?>">
                                            <td>
                                                <strong><?php echo htmlspecialchars($student['roll_number'] ?? $student['student_id']); ?></strong>
                                            </td>
                                            <td>
                                                <div>
                                                    <strong><?php echo htmlspecialchars($student['full_name']); ?></strong>
                                                    <br><small class="text-muted"><?php echo htmlspecialchars($student['email']); ?></small>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input status-radio" type="radio"
                                                           name="students[<?php echo $student['id']; ?>][status]"
                                                           id="present_<?php echo $student['id']; ?>"
                                                           value="present" checked
                                                           onchange="toggleStudentStatus(<?php echo $student['id']; ?>)">
                                                    <label class="form-check-label" for="present_<?php echo $student['id']; ?>">
                                                        <span class="badge bg-success">Present</span>
                                                    </label>
                                                </div>
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input status-radio" type="radio"
                                                           name="students[<?php echo $student['id']; ?>][status]"
                                                           id="absent_<?php echo $student['id']; ?>"
                                                           value="absent"
                                                           onchange="toggleStudentStatus(<?php echo $student['id']; ?>)">
                                                    <label class="form-check-label" for="absent_<?php echo $student['id']; ?>">
                                                        <span class="badge bg-warning">Absent</span>
                                                    </label>
                                                </div>
                                            </td>
                                            <td>
                                                <input type="number"
                                                       class="form-control marks-input"
                                                       name="students[<?php echo $student['id']; ?>][marks]"
                                                       id="marks_<?php echo $student['id']; ?>"
                                                       step="0.01"
                                                       min="0"
                                                       placeholder="Enter marks"
                                                       oninput="validateAndCalculate(<?php echo $student['id']; ?>)"
                                                       onkeydown="handleKeyNavigation(event, <?php echo $student['id']; ?>)">
                                            </td>
                                            <td>
                                                <div id="result_<?php echo $student['id']; ?>" class="text-center">
                                                    <div class="percentage-display text-muted">--%</div>
                                                    <div class="grade-display">
                                                        <span class="badge bg-secondary">--</span>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="comment-cell">
                                                <textarea class="form-control form-control-sm individual-comment"
                                                          name="students[<?php echo $student['id']; ?>][comment]"
                                                          id="comment_<?php echo $student['id']; ?>"
                                                          rows="2"
                                                          placeholder="Individual comment"
                                                          style="display: none;"></textarea>
                                                <small class="text-muted general-comment-indicator">
                                                    Using general comment
                                                </small>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Validation Phase -->
                <div class="card mb-4" id="validationCard" style="display: none;">
                    <div class="card-header bg-warning text-dark">
                        <h5 class="mb-0"><i class="fas fa-exclamation-triangle me-2"></i>Validation Issues</h5>
                    </div>
                    <div class="card-body">
                        <div id="validationErrors"></div>
                    </div>
                </div>

                <!-- Preview Phase -->
                <div class="card mb-4" id="previewCard" style="display: none;">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0"><i class="fas fa-eye me-2"></i>Preview - Review Before Submission</h5>
                    </div>
                    <div class="card-body">
                        <div id="previewContent"></div>
                        <div class="mt-3">
                            <button type="button" class="btn btn-secondary" onclick="hidePreview()">
                                <i class="fas fa-edit me-2"></i>Continue Editing
                            </button>
                            <button type="submit" class="btn btn-success" id="finalSubmitBtn">
                                <i class="fas fa-check me-2"></i>Confirm & Submit All Grades
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Submission Phase -->
                <div class="row">
                    <div class="col-md-6">
                        <button type="button" class="btn btn-info w-100" onclick="showPreview()">
                            <i class="fas fa-eye me-2"></i>Preview Before Submit
                        </button>
                    </div>
                    <div class="col-md-6">
                        <button type="submit" class="btn btn-success w-100" onclick="return validateForm()">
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

        <?php
        // Close the database connection
        $conn->close();
        ?>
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
        let maxMarks = 0;
        let studentData = {};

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

        // Comment type toggle
        document.addEventListener('DOMContentLoaded', function() {
            const generalRadio = document.getElementById('general_comment_radio');
            const individualRadio = document.getElementById('individual_comment_radio');
            const generalSection = document.getElementById('general_comment_section');
            const commentHeader = document.getElementById('commentHeader');

            function toggleCommentType() {
                const isGeneral = generalRadio.checked;

                // Toggle general comment section
                generalSection.style.display = isGeneral ? 'block' : 'none';

                // Toggle individual comment fields
                document.querySelectorAll('.individual-comment').forEach(textarea => {
                    textarea.style.display = isGeneral ? 'none' : 'block';
                });

                // Toggle comment indicators
                document.querySelectorAll('.general-comment-indicator').forEach(indicator => {
                    indicator.style.display = isGeneral ? 'block' : 'none';
                });

                // Update header
                commentHeader.textContent = isGeneral ? 'Comments (General)' : 'Comments (Individual)';
            }

            generalRadio.addEventListener('change', toggleCommentType);
            individualRadio.addEventListener('change', toggleCommentType);

            // Max marks change handler
            document.getElementById('max_marks').addEventListener('input', function() {
                maxMarks = parseFloat(this.value) || 0;
                // Revalidate all marks
                document.querySelectorAll('.marks-input').forEach(input => {
                    if (input.value) {
                        const studentId = input.id.replace('marks_', '');
                        validateAndCalculate(studentId);
                    }
                });
            });
        });

        // Validation and calculation
        function validateAndCalculate(studentId) {
            const marksInput = document.getElementById('marks_' + studentId);
            const resultDiv = document.getElementById('result_' + studentId);
            const marks = parseFloat(marksInput.value) || 0;

            // Validation
            if (marks > maxMarks) {
                marksInput.classList.add('invalid');
                marksInput.classList.remove('valid');
                resultDiv.innerHTML = '<div class="text-danger">Invalid!</div>';
                return false;
            } else if (marks >= 0 && maxMarks > 0) {
                marksInput.classList.add('valid');
                marksInput.classList.remove('invalid');

                // Calculate percentage and grade
                const percentage = (marks / maxMarks) * 100;
                const grade = getLetterGrade(percentage);
                const badgeClass = getGradeBadgeClass(grade);

                resultDiv.innerHTML = `
                    <div class="percentage-display">${percentage.toFixed(1)}%</div>
                    <div class="grade-display">
                        <span class="badge ${badgeClass}">${grade}</span>
                    </div>
                `;

                // Store student data
                studentData[studentId] = { marks, percentage, grade };

                // Update live statistics
                updateLiveStats();
                return true;
            } else {
                marksInput.classList.remove('invalid', 'valid');
                resultDiv.innerHTML = '<div class="percentage-display text-muted">--%</div><div class="grade-display"><span class="badge bg-secondary">--</span></div>';
                delete studentData[studentId];
                updateLiveStats();
                return false;
            }
        }

        // Live statistics update
        function updateLiveStats() {
            const presentStudents = Object.values(studentData);

            if (presentStudents.length === 0) {
                document.getElementById('liveStats').style.display = 'none';
                return;
            }

            document.getElementById('liveStats').style.display = 'block';

            const marks = presentStudents.map(s => s.marks);
            const percentages = presentStudents.map(s => s.percentage);

            const average = percentages.reduce((a, b) => a + b, 0) / percentages.length;
            const highest = Math.max(...marks);
            const lowest = Math.min(...marks);

            document.getElementById('classAverage').textContent = average.toFixed(1) + '%';
            document.getElementById('highestScore').textContent = highest;
            document.getElementById('lowestScore').textContent = lowest;
            document.getElementById('gradedCount').textContent = presentStudents.length + '/<?php echo count($enrolled_students); ?>';
        }

        // Student status toggle
        function toggleStudentStatus(studentId) {
            const presentRadio = document.getElementById('present_' + studentId);
            const absentRadio = document.getElementById('absent_' + studentId);
            const marksInput = document.getElementById('marks_' + studentId);
            const row = document.getElementById('row_' + studentId);
            const resultDiv = document.getElementById('result_' + studentId);

            if (absentRadio.checked) {
                // Mark as absent
                row.classList.add('absent');
                marksInput.disabled = true;
                marksInput.value = '';
                marksInput.classList.remove('valid', 'invalid');
                resultDiv.innerHTML = '<div class="text-muted">Absent</div>';
                delete studentData[studentId];
            } else {
                // Mark as present
                row.classList.remove('absent');
                marksInput.disabled = false;
                resultDiv.innerHTML = '<div class="percentage-display text-muted">--%</div><div class="grade-display"><span class="badge bg-secondary">--</span></div>';
            }

            updateLiveStats();
        }

        // Quick Actions
        function markAllPresent() {
            document.querySelectorAll('input[value="present"]').forEach(radio => {
                radio.checked = true;
                const studentId = radio.id.replace('present_', '');
                toggleStudentStatus(studentId);
            });
        }

        function markAllAbsent() {
            document.querySelectorAll('input[value="absent"]').forEach(radio => {
                radio.checked = true;
                const studentId = radio.id.replace('absent_', '');
                toggleStudentStatus(studentId);
            });
        }

        function setAllMarks() {
            const quickMarks = document.getElementById('quickMarks').value;
            if (!quickMarks || quickMarks <= 0) {
                alert('Please enter valid marks');
                return;
            }

            document.querySelectorAll('.marks-input:not(:disabled)').forEach(input => {
                input.value = quickMarks;
                const studentId = input.id.replace('marks_', '');
                validateAndCalculate(studentId);
            });
        }

        function clearAllMarks() {
            document.querySelectorAll('.marks-input').forEach(input => {
                input.value = '';
                input.classList.remove('valid', 'invalid');
                const studentId = input.id.replace('marks_', '');
                const resultDiv = document.getElementById('result_' + studentId);
                resultDiv.innerHTML = '<div class="percentage-display text-muted">--%</div><div class="grade-display"><span class="badge bg-secondary">--</span></div>';
                delete studentData[studentId];
            });
            updateLiveStats();
        }

        // Keyboard navigation
        function handleKeyNavigation(event, currentStudentId) {
            if (event.key === 'Tab' || event.key === 'Enter') {
                event.preventDefault();
                const allInputs = Array.from(document.querySelectorAll('.marks-input:not(:disabled)'));
                const currentIndex = allInputs.findIndex(input => input.id === 'marks_' + currentStudentId);

                if (event.shiftKey && currentIndex > 0) {
                    // Shift+Tab - go to previous
                    allInputs[currentIndex - 1].focus();
                } else if (!event.shiftKey && currentIndex < allInputs.length - 1) {
                    // Tab/Enter - go to next
                    allInputs[currentIndex + 1].focus();
                }
            }
        }

        // Form validation
        function validateForm() {
            const assessmentType = document.getElementById('assessment_type').value;
            const maxMarksValue = document.getElementById('max_marks').value;

            if (!assessmentType) {
                alert('Please select an assessment type');
                return false;
            }

            if (!maxMarksValue || maxMarksValue <= 0) {
                alert('Please enter valid maximum marks');
                return false;
            }

            // Check for validation errors
            const invalidInputs = document.querySelectorAll('.marks-input.invalid');
            if (invalidInputs.length > 0) {
                showValidationErrors();
                return false;
            }

            // Check if at least one student has marks
            const presentStudents = Object.keys(studentData).length;
            const absentStudents = document.querySelectorAll('input[value="absent"]:checked').length;

            if (presentStudents === 0 && absentStudents === 0) {
                alert('Please enter marks for at least one student or mark students as absent');
                return false;
            }

            return confirm(`Are you sure you want to submit grades for ${presentStudents} students?`);
        }

        // Show validation errors
        function showValidationErrors() {
            const invalidInputs = document.querySelectorAll('.marks-input.invalid');
            const validationCard = document.getElementById('validationCard');
            const validationErrors = document.getElementById('validationErrors');

            if (invalidInputs.length === 0) {
                validationCard.style.display = 'none';
                return;
            }

            let errorHtml = '<h6>The following students have invalid marks:</h6><ul>';

            invalidInputs.forEach(input => {
                const studentId = input.id.replace('marks_', '');
                const row = document.getElementById('row_' + studentId);
                const studentName = row.querySelector('strong').textContent;

                // Highlight the row
                row.classList.add('error-highlight');

                errorHtml += `<li><strong>${studentName}</strong> - Marks exceed maximum (${input.value} > ${maxMarks})</li>`;
            });

            errorHtml += '</ul>';
            validationErrors.innerHTML = errorHtml;
            validationCard.style.display = 'block';

            // Scroll to validation card
            validationCard.scrollIntoView({ behavior: 'smooth' });

            // Remove highlights after 5 seconds
            setTimeout(() => {
                document.querySelectorAll('.error-highlight').forEach(row => {
                    row.classList.remove('error-highlight');
                });
            }, 5000);
        }

        // Preview functionality
        function showPreview() {
            const assessmentType = document.getElementById('assessment_type').value;
            const maxMarksValue = document.getElementById('max_marks').value;
            const commentType = document.querySelector('input[name="comment_type"]:checked').value;
            const generalComment = document.getElementById('general_comment').value;

            if (!assessmentType || !maxMarksValue) {
                alert('Please complete the setup phase first');
                return;
            }

            const previewCard = document.getElementById('previewCard');
            const previewContent = document.getElementById('previewContent');

            let previewHtml = `
                <div class="row mb-3">
                    <div class="col-md-4"><strong>Assessment:</strong> ${assessmentType}</div>
                    <div class="col-md-4"><strong>Max Marks:</strong> ${maxMarksValue}</div>
                    <div class="col-md-4"><strong>Comment Type:</strong> ${commentType}</div>
                </div>
            `;

            if (commentType === 'general' && generalComment) {
                previewHtml += `<div class="mb-3"><strong>General Comment:</strong> ${generalComment}</div>`;
            }

            previewHtml += '<div class="table-responsive"><table class="table table-sm table-bordered"><thead><tr><th>Student</th><th>Status</th><th>Marks</th><th>Grade</th>';

            if (commentType === 'individual') {
                previewHtml += '<th>Comment</th>';
            }

            previewHtml += '</tr></thead><tbody>';

            let gradedCount = 0;
            let absentCount = 0;

            document.querySelectorAll('.student-row').forEach(row => {
                const studentId = row.id.replace('row_', '');
                const studentName = row.querySelector('strong').textContent;
                const isAbsent = document.getElementById('absent_' + studentId).checked;

                previewHtml += `<tr><td>${studentName}</td>`;

                if (isAbsent) {
                    previewHtml += '<td><span class="badge bg-warning">Absent</span></td><td>-</td><td>-</td>';
                    absentCount++;
                } else {
                    const marksInput = document.getElementById('marks_' + studentId);
                    const marks = marksInput.value;

                    if (marks && studentData[studentId]) {
                        const data = studentData[studentId];
                        previewHtml += `<td><span class="badge bg-success">Present</span></td><td>${marks}/${maxMarksValue}</td><td><span class="badge ${getGradeBadgeClass(data.grade)}">${data.grade}</span> (${data.percentage.toFixed(1)}%)</td>`;
                        gradedCount++;
                    } else {
                        previewHtml += '<td><span class="badge bg-secondary">Present</span></td><td>Not entered</td><td>-</td>';
                    }
                }

                if (commentType === 'individual') {
                    const comment = document.getElementById('comment_' + studentId).value || '-';
                    previewHtml += `<td>${comment}</td>`;
                }

                previewHtml += '</tr>';
            });

            previewHtml += '</tbody></table></div>';
            previewHtml += `<div class="alert alert-info"><strong>Summary:</strong> ${gradedCount} students graded, ${absentCount} students absent</div>`;

            previewContent.innerHTML = previewHtml;
            previewCard.style.display = 'block';
            previewCard.scrollIntoView({ behavior: 'smooth' });
        }

        function hidePreview() {
            document.getElementById('previewCard').style.display = 'none';
        }
    </script>
</body>
</html>