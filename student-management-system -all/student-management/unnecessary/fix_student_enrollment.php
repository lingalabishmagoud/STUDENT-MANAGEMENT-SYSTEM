<?php
// Fix Student Enrollment - Auto-enroll students in their department subjects
$conn = new mysqli("localhost", "root", "", "student_db");

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

echo "<h2>🔧 Fixing Student Enrollment Issues</h2>";

// First, let's check the current state
echo "<h3>📊 Current Database State:</h3>";

// Check students
$result = $conn->query("SELECT COUNT(*) as count FROM students");
$student_count = $result->fetch_assoc()['count'];
echo "<p>✅ Total Students: <strong>$student_count</strong></p>";

// Check subjects
$result = $conn->query("SELECT COUNT(*) as count FROM subjects");
$subject_count = $result->fetch_assoc()['count'];
echo "<p>✅ Total Subjects: <strong>$subject_count</strong></p>";

// Check current enrollments
$result = $conn->query("SELECT COUNT(*) as count FROM student_subject_enrollment");
$enrollment_count = $result->fetch_assoc()['count'];
echo "<p>📋 Current Enrollments: <strong>$enrollment_count</strong></p>";

// Check students by department
echo "<h4>Students by Department:</h4>";
$result = $conn->query("SELECT department, COUNT(*) as count FROM students GROUP BY department");
while ($row = $result->fetch_assoc()) {
    echo "<p>• {$row['department']}: {$row['count']} students</p>";
}

// Check subjects by department
echo "<h4>Subjects by Department:</h4>";
$result = $conn->query("SELECT department, COUNT(*) as count FROM subjects GROUP BY department");
while ($row = $result->fetch_assoc()) {
    echo "<p>• {$row['department']}: {$row['count']} subjects</p>";
}

// Check specific enrollment for Cyber Security
echo "<h4>Cyber Security Enrollment Status:</h4>";
$result = $conn->query("
    SELECT s.full_name, s.roll_number, COUNT(sse.id) as enrolled_subjects
    FROM students s
    LEFT JOIN student_subject_enrollment sse ON s.id = sse.student_id
    WHERE s.department = 'Cyber Security' OR s.course LIKE '%Cyber%'
    GROUP BY s.id
    ORDER BY s.roll_number
");

if ($result->num_rows > 0) {
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>Roll Number</th><th>Student Name</th><th>Enrolled Subjects</th></tr>";
    while ($row = $result->fetch_assoc()) {
        $color = $row['enrolled_subjects'] == 0 ? 'style="background-color: #ffcccc;"' : '';
        echo "<tr $color>";
        echo "<td>{$row['roll_number']}</td>";
        echo "<td>{$row['full_name']}</td>";
        echo "<td>{$row['enrolled_subjects']}</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color: red;'>❌ No Cyber Security students found!</p>";
}

echo "<hr>";
echo "<h3>🔧 Auto-Enrollment Process:</h3>";

// Auto-enroll students in their department subjects
$departments = ['Cyber Security', 'Computer Science', 'Information Technology', 'Electronics'];

foreach ($departments as $dept) {
    echo "<h4>Processing Department: $dept</h4>";
    
    // Get students in this department
    $students_query = "SELECT id, full_name, roll_number FROM students WHERE department = ? OR course LIKE ?";
    $stmt = $conn->prepare($students_query);
    $dept_like = "%$dept%";
    $stmt->bind_param("ss", $dept, $dept_like);
    $stmt->execute();
    $students_result = $stmt->get_result();
    
    if ($students_result->num_rows == 0) {
        echo "<p>⚠️ No students found for department: $dept</p>";
        continue;
    }
    
    $students = [];
    while ($student = $students_result->fetch_assoc()) {
        $students[] = $student;
    }
    
    echo "<p>👥 Found " . count($students) . " students in $dept</p>";
    
    // Get subjects for this department
    $subjects_query = "SELECT id, subject_name, subject_code FROM subjects WHERE department = ?";
    $stmt = $conn->prepare($subjects_query);
    $stmt->bind_param("s", $dept);
    $stmt->execute();
    $subjects_result = $stmt->get_result();
    
    if ($subjects_result->num_rows == 0) {
        echo "<p>⚠️ No subjects found for department: $dept</p>";
        continue;
    }
    
    $subjects = [];
    while ($subject = $subjects_result->fetch_assoc()) {
        $subjects[] = $subject;
    }
    
    echo "<p>📚 Found " . count($subjects) . " subjects in $dept</p>";
    
    // Enroll each student in each subject
    $enrolled_count = 0;
    $already_enrolled_count = 0;
    
    foreach ($students as $student) {
        foreach ($subjects as $subject) {
            // Check if already enrolled
            $check_stmt = $conn->prepare("SELECT id FROM student_subject_enrollment WHERE student_id = ? AND subject_id = ?");
            $check_stmt->bind_param("ii", $student['id'], $subject['id']);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows > 0) {
                $already_enrolled_count++;
            } else {
                // Enroll the student
                $enroll_stmt = $conn->prepare("INSERT INTO student_subject_enrollment (student_id, subject_id, status) VALUES (?, ?, 'active')");
                $enroll_stmt->bind_param("ii", $student['id'], $subject['id']);
                
                if ($enroll_stmt->execute()) {
                    $enrolled_count++;
                    echo "<p style='color: green;'>✅ Enrolled {$student['roll_number']} ({$student['full_name']}) in {$subject['subject_code']} ({$subject['subject_name']})</p>";
                } else {
                    echo "<p style='color: red;'>❌ Failed to enroll {$student['roll_number']} in {$subject['subject_code']}: " . $conn->error . "</p>";
                }
                $enroll_stmt->close();
            }
            $check_stmt->close();
        }
    }
    
    echo "<p><strong>Department $dept Summary:</strong></p>";
    echo "<p>• New enrollments: $enrolled_count</p>";
    echo "<p>• Already enrolled: $already_enrolled_count</p>";
    echo "<hr>";
}

// Final verification
echo "<h3>📊 Final Verification:</h3>";

// Check total enrollments after fix
$result = $conn->query("SELECT COUNT(*) as count FROM student_subject_enrollment");
$new_enrollment_count = $result->fetch_assoc()['count'];
echo "<p>✅ Total Enrollments After Fix: <strong>$new_enrollment_count</strong> (was $enrollment_count)</p>";

// Check Cyber Security enrollments specifically
echo "<h4>Cyber Security Students After Fix:</h4>";
$result = $conn->query("
    SELECT s.full_name, s.roll_number, COUNT(sse.id) as enrolled_subjects
    FROM students s
    LEFT JOIN student_subject_enrollment sse ON s.id = sse.student_id
    WHERE s.department = 'Cyber Security' OR s.course LIKE '%Cyber%'
    GROUP BY s.id
    ORDER BY s.roll_number
");

if ($result->num_rows > 0) {
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>Roll Number</th><th>Student Name</th><th>Enrolled Subjects</th><th>Status</th></tr>";
    while ($row = $result->fetch_assoc()) {
        $status = $row['enrolled_subjects'] > 0 ? '✅ Enrolled' : '❌ Not Enrolled';
        $color = $row['enrolled_subjects'] == 0 ? 'style="background-color: #ffcccc;"' : 'style="background-color: #ccffcc;"';
        echo "<tr $color>";
        echo "<td>{$row['roll_number']}</td>";
        echo "<td>{$row['full_name']}</td>";
        echo "<td>{$row['enrolled_subjects']}</td>";
        echo "<td>$status</td>";
        echo "</tr>";
    }
    echo "</table>";
}

// Show subject-wise enrollment for Cyber Security
echo "<h4>Subject-wise Enrollment for Cyber Security:</h4>";
$result = $conn->query("
    SELECT sub.subject_code, sub.subject_name, COUNT(sse.id) as enrolled_students
    FROM subjects sub
    LEFT JOIN student_subject_enrollment sse ON sub.id = sse.subject_id
    LEFT JOIN students s ON sse.student_id = s.id AND (s.department = 'Cyber Security' OR s.course LIKE '%Cyber%')
    WHERE sub.department = 'Cyber Security'
    GROUP BY sub.id
    ORDER BY sub.subject_code
");

if ($result->num_rows > 0) {
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>Subject Code</th><th>Subject Name</th><th>Enrolled Students</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>{$row['subject_code']}</td>";
        echo "<td>{$row['subject_name']}</td>";
        echo "<td>{$row['enrolled_students']}</td>";
        echo "</tr>";
    }
    echo "</table>";
}

echo "<h3>🎉 Enrollment Fix Complete!</h3>";
echo "<p><a href='bulk_manage_grades.php?subject_id=64' class='btn btn-primary'>Test Grade Management for Subject ID 64</a></p>";
echo "<p><a href='faculty_grades.php' class='btn btn-secondary'>Back to Faculty Grades</a></p>";

$conn->close();
?>

<!DOCTYPE html>
<html>
<head>
    <title>Fix Student Enrollment</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        table { margin: 10px 0; }
        th, td { padding: 8px; text-align: left; }
        .btn { display: inline-block; padding: 10px 20px; margin: 5px; text-decoration: none; border-radius: 5px; }
        .btn-primary { background-color: #007bff; color: white; }
        .btn-secondary { background-color: #6c757d; color: white; }
    </style>
</head>
<body>
    <!-- Content generated by PHP above -->
</body>
</html>
