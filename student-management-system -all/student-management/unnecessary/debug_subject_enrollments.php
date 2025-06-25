<?php
// Debug Subject Enrollments - Comprehensive Analysis
$conn = new mysqli("localhost", "root", "", "student_db");

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

echo "<h2>🔍 Comprehensive Subject Enrollment Analysis</h2>";

// Check all Cyber Security subjects
echo "<h3>📚 All Cyber Security Subjects:</h3>";
$subjects_result = $conn->query("
    SELECT s.*, f.full_name as faculty_name,
           COUNT(sse.id) as enrolled_students
    FROM subjects s
    LEFT JOIN faculty f ON s.faculty_id = f.id
    LEFT JOIN student_subject_enrollment sse ON s.id = sse.subject_id AND sse.status = 'active'
    WHERE s.department = 'Cyber Security'
    GROUP BY s.id
    ORDER BY s.id
");

if ($subjects_result->num_rows > 0) {
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr style='background-color: #f8f9fa;'>";
    echo "<th style='padding: 10px;'>Subject ID</th>";
    echo "<th style='padding: 10px;'>Subject Code</th>";
    echo "<th style='padding: 10px;'>Subject Name</th>";
    echo "<th style='padding: 10px;'>Faculty</th>";
    echo "<th style='padding: 10px;'>Enrolled Students</th>";
    echo "<th style='padding: 10px;'>Actions</th>";
    echo "</tr>";
    
    while ($subject = $subjects_result->fetch_assoc()) {
        $color = $subject['enrolled_students'] == 0 ? '#ffcccc' : '#ccffcc';
        echo "<tr style='background-color: $color;'>";
        echo "<td style='padding: 8px;'><strong>{$subject['id']}</strong></td>";
        echo "<td style='padding: 8px;'>{$subject['subject_code']}</td>";
        echo "<td style='padding: 8px;'>{$subject['subject_name']}</td>";
        echo "<td style='padding: 8px;'>" . ($subject['faculty_name'] ?: 'Not Assigned') . "</td>";
        echo "<td style='padding: 8px; text-align: center;'><strong>{$subject['enrolled_students']}</strong></td>";
        echo "<td style='padding: 8px;'>";
        echo "<a href='subject_students.php?subject_id={$subject['id']}' style='margin: 2px; padding: 5px 10px; background-color: #007bff; color: white; text-decoration: none; border-radius: 3px; font-size: 12px;'>View Students</a>";
        echo "<a href='?action=enroll_all&subject_id={$subject['id']}' style='margin: 2px; padding: 5px 10px; background-color: #28a745; color: white; text-decoration: none; border-radius: 3px; font-size: 12px;'>Enroll All</a>";
        echo "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color: red;'>❌ No Cyber Security subjects found!</p>";
}

// Check for duplicate subjects
echo "<h3>🔍 Checking for Duplicate Subjects:</h3>";
$duplicate_result = $conn->query("
    SELECT subject_code, subject_name, COUNT(*) as count, GROUP_CONCAT(id) as subject_ids
    FROM subjects 
    WHERE department = 'Cyber Security'
    GROUP BY subject_code, subject_name
    HAVING COUNT(*) > 1
");

if ($duplicate_result->num_rows > 0) {
    echo "<div style='background-color: #fff3cd; padding: 15px; border: 1px solid #ffeaa7; border-radius: 5px;'>";
    echo "<h4 style='color: #856404;'>⚠️ Duplicate Subjects Found:</h4>";
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr style='background-color: #f8f9fa;'>";
    echo "<th style='padding: 10px;'>Subject Code</th>";
    echo "<th style='padding: 10px;'>Subject Name</th>";
    echo "<th style='padding: 10px;'>Count</th>";
    echo "<th style='padding: 10px;'>Subject IDs</th>";
    echo "</tr>";
    
    while ($dup = $duplicate_result->fetch_assoc()) {
        echo "<tr>";
        echo "<td style='padding: 8px;'>{$dup['subject_code']}</td>";
        echo "<td style='padding: 8px;'>{$dup['subject_name']}</td>";
        echo "<td style='padding: 8px;'>{$dup['count']}</td>";
        echo "<td style='padding: 8px;'><strong>{$dup['subject_ids']}</strong></td>";
        echo "</tr>";
    }
    echo "</table>";
    echo "</div>";
} else {
    echo "<p style='color: green;'>✅ No duplicate subjects found.</p>";
}

// Check all Cyber Security students
echo "<h3>👥 All Cyber Security Students:</h3>";
$students_result = $conn->query("
    SELECT s.*, COUNT(sse.id) as enrolled_subjects
    FROM students s
    LEFT JOIN student_subject_enrollment sse ON s.id = sse.student_id AND sse.status = 'active'
    WHERE s.department = 'Cyber Security' OR s.course LIKE '%Cyber%'
    GROUP BY s.id
    ORDER BY s.roll_number
");

if ($students_result->num_rows > 0) {
    echo "<p><strong>Total Cyber Security Students: " . $students_result->num_rows . "</strong></p>";
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr style='background-color: #f8f9fa;'>";
    echo "<th style='padding: 10px;'>Student ID</th>";
    echo "<th style='padding: 10px;'>Roll Number</th>";
    echo "<th style='padding: 10px;'>Name</th>";
    echo "<th style='padding: 10px;'>Department</th>";
    echo "<th style='padding: 10px;'>Enrolled Subjects</th>";
    echo "</tr>";
    
    while ($student = $students_result->fetch_assoc()) {
        $color = $student['enrolled_subjects'] == 0 ? '#ffcccc' : '#ccffcc';
        echo "<tr style='background-color: $color;'>";
        echo "<td style='padding: 8px;'>{$student['id']}</td>";
        echo "<td style='padding: 8px;'>{$student['roll_number']}</td>";
        echo "<td style='padding: 8px;'>{$student['full_name']}</td>";
        echo "<td style='padding: 8px;'>{$student['department']}</td>";
        echo "<td style='padding: 8px; text-align: center;'><strong>{$student['enrolled_subjects']}</strong></td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color: red;'>❌ No Cyber Security students found!</p>";
}

// Handle enrollment action
if (isset($_GET['action']) && $_GET['action'] == 'enroll_all' && isset($_GET['subject_id'])) {
    $subject_id = intval($_GET['subject_id']);
    
    echo "<hr><h3>🔧 Enrolling All Cyber Security Students in Subject ID $subject_id:</h3>";
    
    // Get all Cyber Security students
    $students = $conn->query("
        SELECT id, full_name, roll_number 
        FROM students 
        WHERE department = 'Cyber Security' OR course LIKE '%Cyber%'
    ");
    
    $enrolled_count = 0;
    $already_enrolled = 0;
    $errors = 0;
    
    while ($student = $students->fetch_assoc()) {
        // Check if already enrolled
        $check_stmt = $conn->prepare("SELECT id FROM student_subject_enrollment WHERE student_id = ? AND subject_id = ?");
        $check_stmt->bind_param("ii", $student['id'], $subject_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows > 0) {
            $already_enrolled++;
            echo "<p style='color: orange;'>⚠️ {$student['roll_number']} ({$student['full_name']}) already enrolled</p>";
        } else {
            // Enroll the student
            $enroll_stmt = $conn->prepare("INSERT INTO student_subject_enrollment (student_id, subject_id, status) VALUES (?, ?, 'active')");
            $enroll_stmt->bind_param("ii", $student['id'], $subject_id);
            
            if ($enroll_stmt->execute()) {
                $enrolled_count++;
                echo "<p style='color: green;'>✅ Enrolled {$student['roll_number']} ({$student['full_name']})</p>";
            } else {
                $errors++;
                echo "<p style='color: red;'>❌ Failed to enroll {$student['roll_number']}: " . $conn->error . "</p>";
            }
            $enroll_stmt->close();
        }
        $check_stmt->close();
    }
    
    echo "<div style='background-color: #d4edda; padding: 15px; border: 1px solid #c3e6cb; border-radius: 5px; margin: 20px 0;'>";
    echo "<h4 style='color: #155724;'>📊 Enrollment Summary for Subject ID $subject_id:</h4>";
    echo "<ul>";
    echo "<li><strong>New enrollments:</strong> $enrolled_count</li>";
    echo "<li><strong>Already enrolled:</strong> $already_enrolled</li>";
    echo "<li><strong>Errors:</strong> $errors</li>";
    echo "</ul>";
    echo "<p><a href='subject_students.php?subject_id=$subject_id' style='padding: 10px 20px; background-color: #007bff; color: white; text-decoration: none; border-radius: 5px;'>View Subject Students</a></p>";
    echo "</div>";
}

// Bulk enrollment for all subjects
echo "<h3>🚀 Bulk Actions:</h3>";
echo "<div style='background-color: #f8f9fa; padding: 20px; border-radius: 5px; margin: 20px 0;'>";
echo "<h4>Enroll All Cyber Security Students in All Cyber Security Subjects:</h4>";
echo "<p>This will automatically enroll all Cyber Security students in all Cyber Security subjects.</p>";
echo "<a href='?action=bulk_enroll_all' style='padding: 10px 20px; background-color: #28a745; color: white; text-decoration: none; border-radius: 5px; margin: 5px;'>🎯 Bulk Enroll All Students</a>";
echo "<a href='fix_student_enrollment.php' style='padding: 10px 20px; background-color: #ffc107; color: black; text-decoration: none; border-radius: 5px; margin: 5px;'>🔧 Run Original Fix Script</a>";
echo "</div>";

// Handle bulk enrollment
if (isset($_GET['action']) && $_GET['action'] == 'bulk_enroll_all') {
    echo "<hr><h3>🚀 Bulk Enrolling All Students in All Subjects:</h3>";
    
    // Get all Cyber Security subjects
    $all_subjects = $conn->query("SELECT id, subject_code, subject_name FROM subjects WHERE department = 'Cyber Security'");
    
    // Get all Cyber Security students
    $all_students = $conn->query("SELECT id, full_name, roll_number FROM students WHERE department = 'Cyber Security' OR course LIKE '%Cyber%'");
    
    $total_enrolled = 0;
    $total_already = 0;
    $total_errors = 0;
    
    while ($subject = $all_subjects->fetch_assoc()) {
        echo "<h4>📚 Processing Subject: {$subject['subject_code']} - {$subject['subject_name']}</h4>";
        
        // Reset students result
        $all_students->data_seek(0);
        
        while ($student = $all_students->fetch_assoc()) {
            // Check if already enrolled
            $check_stmt = $conn->prepare("SELECT id FROM student_subject_enrollment WHERE student_id = ? AND subject_id = ?");
            $check_stmt->bind_param("ii", $student['id'], $subject['id']);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows > 0) {
                $total_already++;
            } else {
                // Enroll the student
                $enroll_stmt = $conn->prepare("INSERT INTO student_subject_enrollment (student_id, subject_id, status) VALUES (?, ?, 'active')");
                $enroll_stmt->bind_param("ii", $student['id'], $subject['id']);
                
                if ($enroll_stmt->execute()) {
                    $total_enrolled++;
                    echo "<p style='color: green; font-size: 12px;'>✅ {$student['roll_number']} enrolled</p>";
                } else {
                    $total_errors++;
                    echo "<p style='color: red; font-size: 12px;'>❌ {$student['roll_number']} failed</p>";
                }
                $enroll_stmt->close();
            }
            $check_stmt->close();
        }
    }
    
    echo "<div style='background-color: #d4edda; padding: 15px; border: 1px solid #c3e6cb; border-radius: 5px; margin: 20px 0;'>";
    echo "<h4 style='color: #155724;'>🎉 Bulk Enrollment Complete!</h4>";
    echo "<ul>";
    echo "<li><strong>Total new enrollments:</strong> $total_enrolled</li>";
    echo "<li><strong>Already enrolled:</strong> $total_already</li>";
    echo "<li><strong>Errors:</strong> $total_errors</li>";
    echo "</ul>";
    echo "<p><a href='?' style='padding: 10px 20px; background-color: #007bff; color: white; text-decoration: none; border-radius: 5px;'>Refresh Page</a></p>";
    echo "</div>";
}

$conn->close();
?>

<!DOCTYPE html>
<html>
<head>
    <title>Debug Subject Enrollments</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background-color: #f8f9fa; }
        .container { background-color: white; padding: 30px; border-radius: 10px; box-shadow: 0 0 10px rgba(0,0,0,0.1); }
        table { margin: 10px 0; font-size: 14px; }
        th, td { padding: 8px; text-align: left; }
        h2 { color: #343a40; border-bottom: 3px solid #007bff; padding-bottom: 10px; }
        h3 { color: #495057; margin-top: 30px; }
    </style>
</head>
<body>
    <div class="container">
        <!-- Content generated by PHP above -->
    </div>
</body>
</html>
