<?php
// Grade Management API for AJAX requests
session_start();

// Check if faculty is logged in
if (!isset($_SESSION['faculty_id']) || !isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'faculty') {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$faculty_id = $_SESSION['faculty_id'];

// Connect to database
$conn = new mysqli("localhost", "root", "", "student_db");

// Check connection
if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode(['error' => 'Database connection failed']);
    exit();
}

// Get request parameters
$action = $_GET['action'] ?? $_POST['action'] ?? '';
$subject_id = intval($_GET['subject_id'] ?? $_POST['subject_id'] ?? 0);

// Verify subject belongs to faculty
$stmt = $conn->prepare("SELECT * FROM subjects WHERE id = ? AND faculty_id = ?");
$stmt->bind_param("ii", $subject_id, $faculty_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows == 0) {
    http_response_code(403);
    echo json_encode(['error' => 'Access denied']);
    exit();
}

$stmt->close();

// Grade calculation functions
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

function getGradeBadgeClass($grade) {
    if (strpos($grade, 'A') !== false) return 'bg-success';
    if (strpos($grade, 'B') !== false) return 'bg-primary';
    if (strpos($grade, 'C') !== false) return 'bg-info';
    if (strpos($grade, 'D') !== false) return 'bg-warning';
    return 'bg-danger';
}

// Handle different actions
switch ($action) {
    case 'load_existing_grades':
        $assessment_filter = $_GET['assessment'] ?? '';
        $student_filter = intval($_GET['student'] ?? 0);
        $grade_filter = $_GET['grade_range'] ?? '';

        $where_conditions = ["sg.subject_id = ?"];
        $params = [$subject_id];
        $types = "i";

        if (!empty($assessment_filter)) {
            $where_conditions[] = "sg.assessment_type = ?";
            $params[] = $assessment_filter;
            $types .= "s";
        }

        if ($student_filter > 0) {
            $where_conditions[] = "sg.student_id = ?";
            $params[] = $student_filter;
            $types .= "i";
        }

        $sql = "SELECT sg.*, s.full_name as student_name, s.roll_number,
                       ROUND((sg.marks_obtained / sg.max_marks) * 100, 1) as percentage
                FROM subject_grades sg
                JOIN students s ON sg.student_id = s.id
                WHERE " . implode(" AND ", $where_conditions);

        if (!empty($grade_filter)) {
            switch ($grade_filter) {
                case 'below_60':
                    $sql .= " HAVING percentage < 60";
                    break;
                case '60_80':
                    $sql .= " HAVING percentage >= 60 AND percentage <= 80";
                    break;
                case 'above_80':
                    $sql .= " HAVING percentage > 80";
                    break;
            }
        }

        $sql .= " ORDER BY s.roll_number, sg.graded_date DESC";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();

        $grades = [];
        while ($row = $result->fetch_assoc()) {
            $grades[] = $row;
        }

        echo json_encode(['grades' => $grades]);
        break;

    case 'load_grade_history':
        $stmt = $conn->prepare("
            SELECT gh.*, s.full_name as student_name, s.roll_number, f.full_name as faculty_name
            FROM grade_history gh
            JOIN students s ON gh.student_id = s.id
            LEFT JOIN faculty f ON gh.changed_by = f.id
            WHERE gh.subject_id = ?
            ORDER BY gh.changed_at DESC
            LIMIT 50
        ");
        $stmt->bind_param("i", $subject_id);
        $stmt->execute();
        $result = $stmt->get_result();

        $history = [];
        while ($row = $result->fetch_assoc()) {
            $history[] = $row;
        }

        echo json_encode(['history' => $history]);
        break;

    case 'load_backups':
        $stmt = $conn->prepare("
            SELECT * FROM grade_backups
            WHERE faculty_id = ? AND subject_id = ?
            ORDER BY created_at DESC
            LIMIT 20
        ");
        $stmt->bind_param("ii", $faculty_id, $subject_id);
        $stmt->execute();
        $result = $stmt->get_result();

        $backups = [];
        while ($row = $result->fetch_assoc()) {
            $backup_data = json_decode($row['backup_data'], true);
            $row['grade_count'] = count($backup_data);
            unset($row['backup_data']); // Don't send full data in list
            $backups[] = $row;
        }

        echo json_encode(['backups' => $backups]);
        break;

    case 'load_templates':
        $stmt = $conn->prepare("
            SELECT * FROM grade_templates
            WHERE faculty_id = ? AND (subject_id = ? OR subject_id IS NULL)
            ORDER BY created_at DESC
        ");
        $stmt->bind_param("ii", $faculty_id, $subject_id);
        $stmt->execute();
        $result = $stmt->get_result();

        $templates = [];
        while ($row = $result->fetch_assoc()) {
            $templates[] = $row;
        }

        echo json_encode(['templates' => $templates]);
        break;

    case 'create_backup':
        $backup_name = trim($_POST['backup_name'] ?? 'Manual Backup - ' . date('Y-m-d H:i:s'));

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

        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'backup_id' => $conn->insert_id, 'message' => 'Backup created successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to create backup']);
        }
        break;

    case 'restore_backup':
        $backup_id = intval($_POST['backup_id'] ?? 0);

        // Get backup data
        $stmt = $conn->prepare("SELECT backup_data FROM grade_backups WHERE id = ? AND faculty_id = ? AND subject_id = ?");
        $stmt->bind_param("iii", $backup_id, $faculty_id, $subject_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows == 0) {
            echo json_encode(['success' => false, 'message' => 'Backup not found']);
            break;
        }

        $backup_row = $result->fetch_assoc();
        $backup_data = json_decode($backup_row['backup_data'], true);

        // Create current backup before restore
        $current_backup_name = "Before Restore - " . date('Y-m-d H:i:s');
        $stmt = $conn->prepare("
            SELECT sg.*, s.full_name as student_name, s.roll_number
            FROM subject_grades sg
            JOIN students s ON sg.student_id = s.id
            WHERE sg.subject_id = ?
        ");
        $stmt->bind_param("i", $subject_id);
        $stmt->execute();
        $current_result = $stmt->get_result();

        $current_data = [];
        while ($row = $current_result->fetch_assoc()) {
            $current_data[] = $row;
        }

        $current_backup_json = json_encode($current_data);
        $stmt = $conn->prepare("INSERT INTO grade_backups (backup_name, faculty_id, subject_id, backup_data) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("siis", $current_backup_name, $faculty_id, $subject_id, $current_backup_json);
        $stmt->execute();

        // Clear current grades
        $stmt = $conn->prepare("DELETE FROM subject_grades WHERE subject_id = ?");
        $stmt->bind_param("i", $subject_id);
        $stmt->execute();

        // Restore backup data
        $restored_count = 0;
        foreach ($backup_data as $grade) {
            $stmt = $conn->prepare("INSERT INTO subject_grades (student_id, subject_id, assessment_type, marks_obtained, max_marks, grade_letter, grade_points, comments, graded_by, graded_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("iisddsdsis", $grade['student_id'], $subject_id, $grade['assessment_type'], $grade['marks_obtained'], $grade['max_marks'], $grade['grade_letter'], $grade['grade_points'], $grade['comments'], $faculty_id, $grade['graded_date']);

            if ($stmt->execute()) {
                $restored_count++;
            }
        }

        echo json_encode(['success' => true, 'message' => "$restored_count grades restored successfully"]);
        break;

    case 'save_template':
        $template_name = trim($_POST['template_name'] ?? '');
        $assessment_type = trim($_POST['assessment_type'] ?? '');
        $max_marks = floatval($_POST['max_marks'] ?? 0);
        $template_data = $_POST['template_data'] ?? [];

        if (empty($template_name) || empty($assessment_type) || $max_marks <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid template data']);
            break;
        }

        $template_json = json_encode($template_data);

        $stmt = $conn->prepare("INSERT INTO grade_templates (template_name, faculty_id, subject_id, assessment_type, max_marks, template_data) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("siisds", $template_name, $faculty_id, $subject_id, $assessment_type, $max_marks, $template_json);

        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Template saved successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to save template']);
        }
        break;

    case 'load_template':
        $template_id = intval($_GET['template_id'] ?? 0);

        $stmt = $conn->prepare("SELECT * FROM grade_templates WHERE id = ? AND faculty_id = ?");
        $stmt->bind_param("ii", $template_id, $faculty_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $template = $result->fetch_assoc();
            $template['template_data'] = json_decode($template['template_data'], true);
            echo json_encode(['success' => true, 'template' => $template]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Template not found']);
        }
        break;

    case 'load_assessment_types':
        $stmt = $conn->prepare("
            SELECT DISTINCT assessment_type,
                   COUNT(*) as student_count,
                   AVG(marks_obtained) as avg_marks,
                   MAX(max_marks) as max_marks,
                   MIN(graded_date) as first_graded,
                   MAX(graded_date) as last_graded
            FROM subject_grades
            WHERE subject_id = ?
            GROUP BY assessment_type
            ORDER BY last_graded DESC
        ");
        $stmt->bind_param("i", $subject_id);
        $stmt->execute();
        $result = $stmt->get_result();

        $assessments = [];
        while ($row = $result->fetch_assoc()) {
            $assessments[] = $row;
        }

        echo json_encode(['assessments' => $assessments]);
        break;

    case 'cancel_assessment':
        $assessment_type = trim($_POST['assessment_type'] ?? '');

        if (empty($assessment_type)) {
            echo json_encode(['success' => false, 'message' => 'Assessment type is required']);
            break;
        }

        // Get grades to be deleted for backup
        $stmt = $conn->prepare("
            SELECT sg.*, s.full_name as student_name, s.roll_number
            FROM subject_grades sg
            JOIN students s ON sg.student_id = s.id
            WHERE sg.subject_id = ? AND sg.assessment_type = ?
        ");
        $stmt->bind_param("is", $subject_id, $assessment_type);
        $stmt->execute();
        $result = $stmt->get_result();

        $grades_to_delete = [];
        while ($row = $result->fetch_assoc()) {
            $grades_to_delete[] = $row;
        }

        if (empty($grades_to_delete)) {
            echo json_encode(['success' => false, 'message' => 'No grades found for this assessment type']);
            break;
        }

        // Create backup before deletion
        $backup_name = "Before Cancelling $assessment_type - " . date('Y-m-d H:i:s');
        $backup_json = json_encode($grades_to_delete);

        $stmt = $conn->prepare("INSERT INTO grade_backups (backup_name, faculty_id, subject_id, backup_data) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("siis", $backup_name, $faculty_id, $subject_id, $backup_json);
        $stmt->execute();
        $backup_id = $conn->insert_id;

        // Delete all grades for this assessment type
        $stmt = $conn->prepare("DELETE FROM subject_grades WHERE subject_id = ? AND assessment_type = ?");
        $stmt->bind_param("is", $subject_id, $assessment_type);

        if ($stmt->execute()) {
            $deleted_count = $stmt->affected_rows;
            echo json_encode([
                'success' => true,
                'message' => "Assessment '$assessment_type' cancelled successfully. $deleted_count grades deleted.",
                'deleted_count' => $deleted_count,
                'backup_id' => $backup_id
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to cancel assessment']);
        }
        break;

    case 'preview_assessment_cancellation':
        $assessment_type = trim($_GET['assessment_type'] ?? '');

        if (empty($assessment_type)) {
            echo json_encode(['success' => false, 'message' => 'Assessment type is required']);
            break;
        }

        $stmt = $conn->prepare("
            SELECT sg.*, s.full_name as student_name, s.roll_number,
                   ROUND((sg.marks_obtained / sg.max_marks) * 100, 1) as percentage
            FROM subject_grades sg
            JOIN students s ON sg.student_id = s.id
            WHERE sg.subject_id = ? AND sg.assessment_type = ?
            ORDER BY s.roll_number
        ");
        $stmt->bind_param("is", $subject_id, $assessment_type);
        $stmt->execute();
        $result = $stmt->get_result();

        $grades = [];
        while ($row = $result->fetch_assoc()) {
            $grades[] = $row;
        }

        echo json_encode(['success' => true, 'grades' => $grades]);
        break;

    default:
        http_response_code(400);
        echo json_encode(['error' => 'Invalid action']);
        break;
}

$conn->close();
?>
