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

// Get faculty information
$faculty = null;
$stmt = $conn->prepare("SELECT * FROM faculty WHERE id = ?");
$stmt->bind_param("i", $faculty_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows == 1) {
    $faculty = $result->fetch_assoc();
} else {
    // Faculty not found, redirect to login
    header("Location: faculty_login.php");
    exit();
}

// Get subjects taught by this faculty
$subjects = [];
$stmt = $conn->prepare("SELECT * FROM subjects WHERE faculty_id = ? ORDER BY subject_code");
$stmt->bind_param("i", $faculty_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $subjects[] = $row;
    }
}

// Handle logout
if (isset($_GET['logout'])) {
    session_unset();
    session_destroy();
    header("Location: faculty_login.php?logout=1");
    exit();
}

$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Grades - Student Management System</title>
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
                        <a class="nav-link" href="faculty_courses.php">Manage Courses</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link active" href="faculty_grades.php">Grades</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="faculty_files.php">Files</a>
                    </li>
                </ul>
                <div class="d-flex">
                    <span class="navbar-text me-3">
                        Welcome, <?php echo htmlspecialchars($faculty['full_name']); ?>
                    </span>
                    <a href="?logout=1" class="btn btn-light btn-sm">Logout</a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="container py-4">
        <div class="row mb-4">
            <div class="col-md-8">
                <h2><i class="fas fa-graduation-cap me-2"></i>Manage Grades</h2>
                <p class="text-muted">View and manage student grades for your subjects</p>
            </div>
        </div>

        <!-- Feature Overview -->
        <div class="alert alert-info mb-4">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h5 class="alert-heading mb-2"><i class="fas fa-rocket me-2"></i>New: Advanced Grade Management System</h5>
                    <p class="mb-0">
                        Experience our comprehensive 5-tab grade management system with bulk operations,
                        assessment cancellation, complete audit trails, backup & restore, and template system.
                    </p>
                </div>
                <div class="col-md-4 text-center">
                    <i class="fas fa-cogs fa-3x text-primary mb-2"></i>
                    <p class="small mb-0">Click "Advanced Grade Management" on any subject below</p>
                </div>
            </div>
        </div>

        <?php if (count($subjects) > 0): ?>
            <div class="row">
                <?php foreach ($subjects as $subject): ?>
                    <div class="col-md-4 mb-4">
                        <div class="card h-100">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0"><?php echo htmlspecialchars($subject['subject_code']); ?></h5>
                            </div>
                            <div class="card-body">
                                <h6 class="card-title"><?php echo htmlspecialchars($subject['subject_name']); ?></h6>
                                <p class="card-text">
                                    <small class="text-muted">
                                        Credits: <?php echo htmlspecialchars($subject['credits']); ?> |
                                        Department: <?php echo htmlspecialchars($subject['department']); ?>
                                    </small>
                                </p>
                                <p class="card-text">
                                    <span class="badge bg-secondary"><?php echo htmlspecialchars($subject['abbreviation']); ?></span>
                                    <span class="badge bg-info"><?php echo htmlspecialchars($subject['subject_type'] ?? 'theory'); ?></span>
                                </p>
                                <?php
                                // Get enrolled student count for this subject
                                $count_stmt = $conn->prepare("SELECT COUNT(*) as student_count FROM student_subject_enrollment WHERE subject_id = ? AND status = 'active'");
                                $count_stmt->bind_param("i", $subject['id']);
                                $count_stmt->execute();
                                $count_result = $count_stmt->get_result();
                                $student_count = $count_result->fetch_assoc()['student_count'];
                                $count_stmt->close();
                                ?>
                                <p class="card-text">
                                    <small class="text-muted">
                                        <i class="fas fa-users me-1"></i><?php echo $student_count; ?> students enrolled
                                    </small>
                                </p>
                            </div>
                            <div class="card-footer bg-white">
                                <div class="d-grid gap-2">
                                    <a href="subject_grades.php?subject_id=<?php echo $subject['id']; ?>" class="btn btn-primary">
                                        <i class="fas fa-list-alt me-2"></i>Individual Grades
                                    </a>
                                    <a href="bulk_manage_grades.php?subject_id=<?php echo $subject['id']; ?>" class="btn btn-success">
                                        <i class="fas fa-cogs me-2"></i>Advanced Grade Management
                                    </a>
                                </div>
                                <small class="text-muted d-block mt-2 text-center">
                                    <i class="fas fa-star text-warning me-1"></i>5-Tab System with Bulk Operations
                                </small>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="alert alert-info">
                <i class="fas fa-info-circle me-2"></i>You haven't been assigned any subjects yet.
                <a href="faculty_subjects.php" class="alert-link">Click here</a> to view your subjects.
            </div>
        <?php endif; ?>

        <?php
        // Close the database connection after all queries are done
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
</body>
</html>
