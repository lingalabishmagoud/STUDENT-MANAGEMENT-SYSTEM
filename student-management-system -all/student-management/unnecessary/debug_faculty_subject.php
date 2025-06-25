<?php
// Debug Faculty-Subject Assignment Issue
$conn = new mysqli("localhost", "root", "", "student_db");

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

echo "<h2>🔍 Debugging Faculty-Subject Assignment Issue</h2>";

// Check subject ID 64 details
echo "<h3>📋 Subject ID 64 Details:</h3>";
$result = $conn->query("SELECT * FROM subjects WHERE id = 64");
if ($result->num_rows > 0) {
    $subject = $result->fetch_assoc();
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>Field</th><th>Value</th></tr>";
    foreach ($subject as $key => $value) {
        echo "<tr><td><strong>$key</strong></td><td>" . ($value ?? 'NULL') . "</td></tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color: red;'>❌ Subject ID 64 not found!</p>";
}

// Check all faculty members
echo "<h3>👥 All Faculty Members:</h3>";
$result = $conn->query("SELECT id, full_name, email, department FROM faculty ORDER BY full_name");
if ($result->num_rows > 0) {
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Name</th><th>Email</th><th>Department</th></tr>";
    while ($row = $result->fetch_assoc()) {
        $highlight = ($row['full_name'] == 'Dr. K. Subba Rao') ? 'style="background-color: #ffffcc;"' : '';
        echo "<tr $highlight>";
        echo "<td>{$row['id']}</td>";
        echo "<td>{$row['full_name']}</td>";
        echo "<td>{$row['email']}</td>";
        echo "<td>{$row['department']}</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color: red;'>❌ No faculty found!</p>";
}

// Check Dr. K. Subba Rao's subjects
echo "<h3>📚 Dr. K. Subba Rao's Assigned Subjects:</h3>";
$result = $conn->query("
    SELECT s.*, f.full_name as faculty_name 
    FROM subjects s 
    LEFT JOIN faculty f ON s.faculty_id = f.id 
    WHERE f.full_name = 'Dr. K. Subba Rao'
");
if ($result->num_rows > 0) {
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>Subject ID</th><th>Subject Code</th><th>Subject Name</th><th>Department</th><th>Faculty</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>{$row['id']}</td>";
        echo "<td>{$row['subject_code']}</td>";
        echo "<td>{$row['subject_name']}</td>";
        echo "<td>{$row['department']}</td>";
        echo "<td>{$row['faculty_name']}</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color: red;'>❌ Dr. K. Subba Rao has no assigned subjects!</p>";
}

// Check all Cyber Security subjects and their faculty assignments
echo "<h3>🔒 All Cyber Security Subjects:</h3>";
$result = $conn->query("
    SELECT s.*, f.full_name as faculty_name 
    FROM subjects s 
    LEFT JOIN faculty f ON s.faculty_id = f.id 
    WHERE s.department = 'Cyber Security'
    ORDER BY s.subject_code
");
if ($result->num_rows > 0) {
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>Subject ID</th><th>Subject Code</th><th>Subject Name</th><th>Faculty ID</th><th>Faculty Name</th></tr>";
    while ($row = $result->fetch_assoc()) {
        $highlight = ($row['id'] == 64) ? 'style="background-color: #ffcccc;"' : '';
        echo "<tr $highlight>";
        echo "<td>{$row['id']}</td>";
        echo "<td>{$row['subject_code']}</td>";
        echo "<td>{$row['subject_name']}</td>";
        echo "<td>" . ($row['faculty_id'] ?? 'NULL') . "</td>";
        echo "<td>" . ($row['faculty_name'] ?? 'Not Assigned') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color: red;'>❌ No Cyber Security subjects found!</p>";
}

// Check student enrollments for subject 64
echo "<h3>👨‍🎓 Student Enrollments for Subject ID 64:</h3>";
$result = $conn->query("
    SELECT s.id, s.full_name, s.roll_number, s.department, sse.status, sse.enrollment_date
    FROM students s
    JOIN student_subject_enrollment sse ON s.id = sse.student_id
    WHERE sse.subject_id = 64
    ORDER BY s.roll_number
");
if ($result->num_rows > 0) {
    echo "<p style='color: green;'>✅ Found " . $result->num_rows . " enrolled students:</p>";
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>Student ID</th><th>Roll Number</th><th>Name</th><th>Department</th><th>Status</th><th>Enrollment Date</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>{$row['id']}</td>";
        echo "<td>{$row['roll_number']}</td>";
        echo "<td>{$row['full_name']}</td>";
        echo "<td>{$row['department']}</td>";
        echo "<td>{$row['status']}</td>";
        echo "<td>{$row['enrollment_date']}</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color: red;'>❌ No students enrolled in subject ID 64!</p>";
}

// Get Dr. K. Subba Rao's faculty ID
$result = $conn->query("SELECT id FROM faculty WHERE full_name = 'Dr. K. Subba Rao'");
if ($result->num_rows > 0) {
    $faculty_data = $result->fetch_assoc();
    $dr_subba_rao_id = $faculty_data['id'];
    echo "<h3>🎯 Solution Options:</h3>";
    
    echo "<h4>Option 1: Assign Dr. K. Subba Rao to Subject ID 64</h4>";
    echo "<p><a href='?action=assign_faculty&subject_id=64&faculty_id=$dr_subba_rao_id' class='btn btn-primary'>Assign Dr. K. Subba Rao to Subject 64</a></p>";
    
    echo "<h4>Option 2: Remove Faculty Check (Allow any faculty to access any subject)</h4>";
    echo "<p><a href='?action=remove_faculty_check' class='btn btn-warning'>Remove Faculty Restriction</a></p>";
    
    // Handle actions
    if (isset($_GET['action'])) {
        echo "<hr><h3>🔧 Action Results:</h3>";
        
        if ($_GET['action'] == 'assign_faculty' && isset($_GET['subject_id']) && isset($_GET['faculty_id'])) {
            $subject_id = intval($_GET['subject_id']);
            $faculty_id = intval($_GET['faculty_id']);
            
            $stmt = $conn->prepare("UPDATE subjects SET faculty_id = ? WHERE id = ?");
            $stmt->bind_param("ii", $faculty_id, $subject_id);
            
            if ($stmt->execute()) {
                echo "<p style='color: green;'>✅ Successfully assigned Dr. K. Subba Rao to Subject ID $subject_id!</p>";
                echo "<p><a href='bulk_manage_grades.php?subject_id=64' class='btn btn-success'>Test Grade Management Now</a></p>";
            } else {
                echo "<p style='color: red;'>❌ Failed to assign faculty: " . $conn->error . "</p>";
            }
            $stmt->close();
        }
        
        if ($_GET['action'] == 'remove_faculty_check') {
            echo "<p style='color: orange;'>⚠️ To remove faculty check, you need to modify the bulk_manage_grades.php file.</p>";
            echo "<p>This will allow any faculty to access any subject for grading.</p>";
            echo "<p><a href='?action=modify_file' class='btn btn-danger'>Modify File to Remove Check</a></p>";
        }
        
        if ($_GET['action'] == 'modify_file') {
            // This would require file modification - we'll provide instructions instead
            echo "<div style='background-color: #fff3cd; padding: 15px; border: 1px solid #ffeaa7; border-radius: 5px;'>";
            echo "<h5>📝 Manual File Modification Required:</h5>";
            echo "<p>To remove the faculty check, modify <code>bulk_manage_grades.php</code> line 31-38:</p>";
            echo "<pre style='background-color: #f8f9fa; padding: 10px; border-radius: 3px;'>";
            echo "// Comment out or remove these lines:\n";
            echo "/*\n";
            echo "\$stmt = \$conn->prepare(\"SELECT * FROM subjects WHERE id = ? AND faculty_id = ?\");\n";
            echo "\$stmt->bind_param(\"ii\", \$subject_id, \$faculty_id);\n";
            echo "\$stmt->execute();\n";
            echo "\$result = \$stmt->get_result();\n\n";
            echo "if (\$result->num_rows == 0) {\n";
            echo "    header(\"Location: faculty_grades.php\");\n";
            echo "    exit();\n";
            echo "}\n";
            echo "*/\n\n";
            echo "// Replace with:\n";
            echo "\$stmt = \$conn->prepare(\"SELECT * FROM subjects WHERE id = ?\");\n";
            echo "\$stmt->bind_param(\"i\", \$subject_id);\n";
            echo "\$stmt->execute();\n";
            echo "\$result = \$stmt->get_result();\n\n";
            echo "if (\$result->num_rows == 0) {\n";
            echo "    header(\"Location: faculty_grades.php\");\n";
            echo "    exit();\n";
            echo "}";
            echo "</pre>";
            echo "</div>";
        }
    }
} else {
    echo "<p style='color: red;'>❌ Dr. K. Subba Rao not found in faculty table!</p>";
}

$conn->close();
?>

<!DOCTYPE html>
<html>
<head>
    <title>Debug Faculty-Subject Assignment</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        table { margin: 10px 0; }
        th, td { padding: 8px; text-align: left; }
        .btn { display: inline-block; padding: 10px 20px; margin: 5px; text-decoration: none; border-radius: 5px; }
        .btn-primary { background-color: #007bff; color: white; }
        .btn-success { background-color: #28a745; color: white; }
        .btn-warning { background-color: #ffc107; color: black; }
        .btn-danger { background-color: #dc3545; color: white; }
    </style>
</head>
<body>
    <!-- Content generated by PHP above -->
</body>
</html>
