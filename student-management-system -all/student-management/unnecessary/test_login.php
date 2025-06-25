<?php
// Simple test login to access the grade management system
session_start();

// Connect to database
$conn = new mysqli("localhost", "root", "", "student_db");

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Check if we have any faculty in the database
$result = $conn->query("SELECT * FROM faculty LIMIT 1");

if ($result->num_rows > 0) {
    $faculty = $result->fetch_assoc();
    
    // Set session variables
    $_SESSION['faculty_id'] = $faculty['id'];
    $_SESSION['faculty_name'] = $faculty['full_name'];
    $_SESSION['user_type'] = 'faculty';
    
    echo "<h2>Test Login Successful!</h2>";
    echo "<p>Logged in as: " . htmlspecialchars($faculty['full_name']) . "</p>";
    echo "<p>Faculty ID: " . $faculty['id'] . "</p>";
    
    // Get subjects for this faculty
    $stmt = $conn->prepare("SELECT * FROM subjects WHERE faculty_id = ?");
    $stmt->bind_param("i", $faculty['id']);
    $stmt->execute();
    $subjects_result = $stmt->get_result();
    
    if ($subjects_result->num_rows > 0) {
        echo "<h3>Available Subjects:</h3>";
        echo "<ul>";
        while ($subject = $subjects_result->fetch_assoc()) {
            echo "<li>";
            echo "<strong>" . htmlspecialchars($subject['subject_code']) . " - " . htmlspecialchars($subject['subject_name']) . "</strong><br>";
            echo "<a href='bulk_manage_grades.php?subject_id=" . $subject['id'] . "' class='btn btn-primary btn-sm'>Access Grade Management</a>";
            echo "</li><br>";
        }
        echo "</ul>";
    } else {
        echo "<p>No subjects found for this faculty. Let me create a test subject...</p>";
        
        // Create a test subject
        $stmt = $conn->prepare("INSERT INTO subjects (subject_code, subject_name, faculty_id, semester, academic_year) VALUES (?, ?, ?, ?, ?)");
        $subject_code = "CS101";
        $subject_name = "Computer Science Fundamentals";
        $semester = "1";
        $academic_year = "2023-24";
        $stmt->bind_param("ssiss", $subject_code, $subject_name, $faculty['id'], $semester, $academic_year);
        
        if ($stmt->execute()) {
            $subject_id = $conn->insert_id;
            echo "<p>Test subject created successfully!</p>";
            echo "<a href='bulk_manage_grades.php?subject_id=" . $subject_id . "' class='btn btn-primary'>Access Grade Management</a>";
            
            // Create some test students and enrollments
            createTestStudents($conn, $subject_id);
        } else {
            echo "<p>Error creating test subject: " . $conn->error . "</p>";
        }
    }
    
} else {
    echo "<h2>No Faculty Found</h2>";
    echo "<p>Let me create a test faculty member...</p>";
    
    // Create test faculty
    $stmt = $conn->prepare("INSERT INTO faculty (full_name, email, phone, department, employee_id, password) VALUES (?, ?, ?, ?, ?, ?)");
    $full_name = "Dr. Test Faculty";
    $email = "test@faculty.com";
    $phone = "1234567890";
    $department = "Computer Science";
    $employee_id = "FAC001";
    $password = password_hash("password123", PASSWORD_DEFAULT);
    
    $stmt->bind_param("ssssss", $full_name, $email, $phone, $department, $employee_id, $password);
    
    if ($stmt->execute()) {
        echo "<p>Test faculty created! <a href='test_login.php'>Click here to login</a></p>";
    } else {
        echo "<p>Error creating faculty: " . $conn->error . "</p>";
    }
}

function createTestStudents($conn, $subject_id) {
    // Check if students exist
    $result = $conn->query("SELECT COUNT(*) as count FROM students");
    $row = $result->fetch_assoc();
    
    if ($row['count'] < 5) {
        // Create test students
        $test_students = [
            ['John Doe', 'CS001', 'john@student.com'],
            ['Jane Smith', 'CS002', 'jane@student.com'],
            ['Bob Wilson', 'CS003', 'bob@student.com'],
            ['Alice Brown', 'CS004', 'alice@student.com'],
            ['Charlie Davis', 'CS005', 'charlie@student.com']
        ];
        
        foreach ($test_students as $student) {
            $stmt = $conn->prepare("INSERT INTO students (full_name, roll_number, email, phone, address, date_of_birth, gender, course, semester, academic_year, password) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $phone = "9876543210";
            $address = "Test Address";
            $dob = "2000-01-01";
            $gender = "Male";
            $course = "Computer Science";
            $semester = "1";
            $academic_year = "2023-24";
            $password = password_hash("student123", PASSWORD_DEFAULT);
            
            $stmt->bind_param("sssssssssss", $student[0], $student[1], $student[2], $phone, $address, $dob, $gender, $course, $semester, $academic_year, $password);
            
            if ($stmt->execute()) {
                $student_id = $conn->insert_id;
                
                // Enroll student in subject
                $enroll_stmt = $conn->prepare("INSERT INTO student_subject_enrollment (student_id, subject_id, enrollment_date, status) VALUES (?, ?, NOW(), 'active')");
                $enroll_stmt->bind_param("ii", $student_id, $subject_id);
                $enroll_stmt->execute();
            }
        }
        echo "<p>Test students created and enrolled!</p>";
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html>
<head>
    <title>Test Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container py-4">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">
                        <h4>Grade Management System - Test Access</h4>
                    </div>
                    <div class="card-body">
                        <!-- Content will be generated by PHP above -->
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
