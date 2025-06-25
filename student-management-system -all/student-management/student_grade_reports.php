<?php
// Start session
session_start();

// Check if admin is logged in
if (!isset($_SESSION['admin_id']) || !isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    header("Location: admin_login.php");
    exit();
}

$admin_id = $_SESSION['admin_id'];
$admin_name = $_SESSION['admin_name'];

// Connect to database
$conn = new mysqli("localhost", "root", "", "student_db");

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Get filter parameters
$selected_department = isset($_GET['department']) ? $_GET['department'] : '';
$selected_subject = isset($_GET['subject']) ? $_GET['subject'] : '';
$selected_student = isset($_GET['student']) ? $_GET['student'] : '';
$selected_assessment = isset($_GET['assessment']) ? $_GET['assessment'] : '';

// Get all departments
$departments = [];
$dept_result = $conn->query("SELECT DISTINCT department FROM subjects ORDER BY department");
if ($dept_result && $dept_result->num_rows > 0) {
    while ($row = $dept_result->fetch_assoc()) {
        $departments[] = $row['department'];
    }
}

// Get subjects based on department filter
$subjects = [];
$subject_query = "SELECT id, subject_code, subject_name, department FROM subjects";
if ($selected_department) {
    $subject_query .= " WHERE department = '" . $conn->real_escape_string($selected_department) . "'";
}
$subject_query .= " ORDER BY subject_name";

$subject_result = $conn->query($subject_query);
if ($subject_result && $subject_result->num_rows > 0) {
    while ($row = $subject_result->fetch_assoc()) {
        $subjects[] = $row;
    }
}

// Get students based on department filter
$students = [];
$student_query = "SELECT id, roll_number, full_name, department FROM students";
if ($selected_department) {
    $student_query .= " WHERE department = '" . $conn->real_escape_string($selected_department) . "'";
}
$student_query .= " ORDER BY roll_number";

$student_result = $conn->query($student_query);
if ($student_result && $student_result->num_rows > 0) {
    while ($row = $student_result->fetch_assoc()) {
        $students[] = $row;
    }
}

// Get assessment types
$assessment_types = [
    'Mid Examination 1',
    'Mid Examination 2',
    'End Semester',
    'Assignment',
    'Quiz',
    'Project',
    'Lab Work',
    'Presentation'
];

// Build grade query based on filters
$grade_query = "
    SELECT
        sg.*,
        s.roll_number,
        s.full_name as student_name,
        s.department as student_department,
        sub.subject_code,
        sub.subject_name,
        sub.department as subject_department,
        f.full_name as faculty_name
    FROM subject_grades sg
    JOIN students s ON sg.student_id = s.id
    JOIN subjects sub ON sg.subject_id = sub.id
    LEFT JOIN faculty f ON sub.faculty_id = f.id
    WHERE 1=1
";

$params = [];
$types = "";

if ($selected_department) {
    $grade_query .= " AND sub.department = ?";
    $params[] = $selected_department;
    $types .= "s";
}

if ($selected_subject) {
    $grade_query .= " AND sg.subject_id = ?";
    $params[] = $selected_subject;
    $types .= "i";
}

if ($selected_student) {
    $grade_query .= " AND sg.student_id = ?";
    $params[] = $selected_student;
    $types .= "i";
}

if ($selected_assessment) {
    $grade_query .= " AND sg.assessment_type = ?";
    $params[] = $selected_assessment;
    $types .= "s";
}

$grade_query .= " ORDER BY s.roll_number, sub.subject_code, sg.assessment_type, sg.graded_date DESC";

// Execute query
$grades = [];
if (!empty($params)) {
    $stmt = $conn->prepare($grade_query);
    if ($types) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    $result = $conn->query($grade_query);
}

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $grades[] = $row;
    }
}

// Calculate statistics
$total_grades = count($grades);
$avg_percentage = 0;
if ($total_grades > 0) {
    $total_percentage = 0;
    foreach ($grades as $grade) {
        $total_percentage += ($grade['marks_obtained'] / $grade['max_marks']) * 100;
    }
    $avg_percentage = round($total_percentage / $total_grades, 2);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Grade Reports - Admin Dashboard</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container">
            <a class="navbar-brand" href="#">Student Management System</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="admin_dashboard.php">Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="admin_students.php">Students</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="admin_faculty.php">Faculty</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="admin_subjects.php">Subjects</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="admin_grades.php">Grades Overview</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link active" href="student_grade_reports.php">Grade Reports</a>
                    </li>
                </ul>
                <ul class="navbar-nav">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-user me-2"></i><?php echo htmlspecialchars($admin_name); ?>
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="admin_profile.php">Profile</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="admin_logout.php">Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="container py-4">
        <div class="row mb-4">
            <div class="col-md-12">
                <h2><i class="fas fa-chart-bar me-2"></i>Student Grade Reports</h2>
                <p class="text-muted">View and analyze student grades across subjects and assessments</p>
            </div>
        </div>

        <!-- Filters -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-filter me-2"></i>Filters</h5>
            </div>
            <div class="card-body">
                <form method="GET" action="">
                    <div class="row">
                        <div class="col-md-3">
                            <label for="department" class="form-label">Department</label>
                            <select class="form-select" id="department" name="department">
                                <option value="">All Departments</option>
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?php echo htmlspecialchars($dept); ?>"
                                            <?php echo $selected_department == $dept ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($dept); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="subject" class="form-label">Subject</label>
                            <select class="form-select" id="subject" name="subject">
                                <option value="">All Subjects</option>
                                <?php foreach ($subjects as $subject): ?>
                                    <option value="<?php echo $subject['id']; ?>"
                                            <?php echo $selected_subject == $subject['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($subject['subject_code'] . ' - ' . $subject['subject_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="student" class="form-label">Student</label>
                            <select class="form-select" id="student" name="student">
                                <option value="">All Students</option>
                                <?php foreach ($students as $student): ?>
                                    <option value="<?php echo $student['id']; ?>"
                                            <?php echo $selected_student == $student['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($student['roll_number'] . ' - ' . $student['full_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="assessment" class="form-label">Assessment Type</label>
                            <select class="form-select" id="assessment" name="assessment">
                                <option value="">All Assessments</option>
                                <?php foreach ($assessment_types as $assessment): ?>
                                    <option value="<?php echo htmlspecialchars($assessment); ?>"
                                            <?php echo $selected_assessment == $assessment ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($assessment); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row mt-3">
                        <div class="col-md-12">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search me-2"></i>Apply Filters
                            </button>
                            <a href="student_grade_reports.php" class="btn btn-secondary">
                                <i class="fas fa-times me-2"></i>Clear Filters
                            </a>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Statistics -->
        <div class="row mb-4">
            <div class="col-md-4">
                <div class="card bg-primary text-white">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title">Total Grades</h5>
                                <h2><?php echo $total_grades; ?></h2>
                            </div>
                            <div class="align-self-center">
                                <i class="fas fa-graduation-cap fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card bg-success text-white">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title">Average Percentage</h5>
                                <h2><?php echo $avg_percentage; ?>%</h2>
                            </div>
                            <div class="align-self-center">
                                <i class="fas fa-chart-line fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card bg-info text-white">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title">Unique Students</h5>
                                <h2><?php echo count(array_unique(array_column($grades, 'student_id'))); ?></h2>
                            </div>
                            <div class="align-self-center">
                                <i class="fas fa-users fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Grade Reports Table -->
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-table me-2"></i>Grade Reports</h5>
                <?php if ($total_grades > 0): ?>
                <div>
                    <button class="btn btn-success btn-sm" onclick="exportToCSV()">
                        <i class="fas fa-download me-2"></i>Export CSV
                    </button>
                    <button class="btn btn-info btn-sm" onclick="window.print()">
                        <i class="fas fa-print me-2"></i>Print
                    </button>
                </div>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if ($total_grades > 0): ?>
                <div class="table-responsive">
                    <table class="table table-striped table-hover" id="gradesTable">
                        <thead>
                            <tr>
                                <th>Roll Number</th>
                                <th>Student Name</th>
                                <th>Subject</th>
                                <th>Assessment Type</th>
                                <th>Marks</th>
                                <th>Percentage</th>
                                <th>Grade</th>
                                <th>Faculty</th>
                                <th>Date</th>
                                <th>Comments</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($grades as $grade): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($grade['roll_number']); ?></td>
                                <td><?php echo htmlspecialchars($grade['student_name']); ?></td>
                                <td>
                                    <span class="badge bg-primary"><?php echo htmlspecialchars($grade['subject_code']); ?></span>
                                    <br><small><?php echo htmlspecialchars($grade['subject_name']); ?></small>
                                </td>
                                <td><?php echo htmlspecialchars($grade['assessment_type']); ?></td>
                                <td>
                                    <?php echo $grade['marks_obtained']; ?> / <?php echo $grade['max_marks']; ?>
                                </td>
                                <td>
                                    <?php
                                    $percentage = ($grade['marks_obtained'] / $grade['max_marks']) * 100;
                                    $badge_class = 'bg-danger';
                                    if ($percentage >= 90) $badge_class = 'bg-success';
                                    elseif ($percentage >= 75) $badge_class = 'bg-info';
                                    elseif ($percentage >= 60) $badge_class = 'bg-warning';
                                    ?>
                                    <span class="badge <?php echo $badge_class; ?>">
                                        <?php echo round($percentage, 1); ?>%
                                    </span>
                                </td>
                                <td>
                                    <span class="badge bg-secondary">
                                        <?php echo htmlspecialchars($grade['grade_letter']); ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($grade['faculty_name'] ?? 'N/A'); ?></td>
                                <td><?php echo date('M d, Y', strtotime($grade['graded_date'])); ?></td>
                                <td>
                                    <?php if (!empty($grade['comments'])): ?>
                                        <span class="text-truncate" style="max-width: 150px; display: inline-block;"
                                              title="<?php echo htmlspecialchars($grade['comments']); ?>">
                                            <?php echo htmlspecialchars($grade['comments']); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted">No comments</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="alert alert-info text-center">
                    <i class="fas fa-info-circle fa-2x mb-3"></i>
                    <h5>No Grade Data Found</h5>
                    <p>No grades match your current filter criteria. Try adjusting the filters or check if grades have been entered for the selected criteria.</p>
                </div>
                <?php endif; ?>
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
        // Export to CSV function
        function exportToCSV() {
            const table = document.getElementById('gradesTable');
            const rows = table.querySelectorAll('tr');
            let csv = [];

            for (let i = 0; i < rows.length; i++) {
                const row = rows[i];
                const cols = row.querySelectorAll('td, th');
                let csvRow = [];

                for (let j = 0; j < cols.length; j++) {
                    let cellText = cols[j].innerText.replace(/"/g, '""');
                    csvRow.push('"' + cellText + '"');
                }

                csv.push(csvRow.join(','));
            }

            const csvContent = csv.join('\n');
            const blob = new Blob([csvContent], { type: 'text/csv' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'student_grade_reports_' + new Date().toISOString().split('T')[0] + '.csv';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(url);
        }

        // Auto-submit form when filters change
        document.getElementById('department').addEventListener('change', function() {
            // Clear subject and student when department changes
            document.getElementById('subject').value = '';
            document.getElementById('student').value = '';
        });
    </script>
</body>
</html>