<?php
// Setup required database tables for grade management system
$conn = new mysqli("localhost", "root", "", "student_db");

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

echo "<h2>Setting up Grade Management Database Tables...</h2>";

// Create grade_history table
$grade_history_sql = "CREATE TABLE IF NOT EXISTS grade_history (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    student_id INT(11) NOT NULL,
    subject_id INT(11) NOT NULL,
    assessment_type VARCHAR(100) NOT NULL,
    action_type ENUM('INSERT', 'UPDATE', 'DELETE') NOT NULL,
    old_marks_obtained DECIMAL(5,2),
    old_max_marks DECIMAL(5,2),
    old_grade_letter VARCHAR(2),
    old_grade_points DECIMAL(3,2),
    old_comments TEXT,
    new_marks_obtained DECIMAL(5,2),
    new_max_marks DECIMAL(5,2),
    new_grade_letter VARCHAR(2),
    new_grade_points DECIMAL(3,2),
    new_comments TEXT,
    changed_by INT(11),
    changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    FOREIGN KEY (changed_by) REFERENCES faculty(id) ON DELETE SET NULL
)";

if ($conn->query($grade_history_sql) === TRUE) {
    echo "<p>✅ Grade history table created successfully</p>";
} else {
    echo "<p>❌ Error creating grade history table: " . $conn->error . "</p>";
}

// Create grade_backups table
$grade_backups_sql = "CREATE TABLE IF NOT EXISTS grade_backups (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    backup_name VARCHAR(255) NOT NULL,
    faculty_id INT(11) NOT NULL,
    subject_id INT(11) NOT NULL,
    backup_data LONGTEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (faculty_id) REFERENCES faculty(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
)";

if ($conn->query($grade_backups_sql) === TRUE) {
    echo "<p>✅ Grade backups table created successfully</p>";
} else {
    echo "<p>❌ Error creating grade backups table: " . $conn->error . "</p>";
}

// Create grade_templates table
$grade_templates_sql = "CREATE TABLE IF NOT EXISTS grade_templates (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    template_name VARCHAR(255) NOT NULL,
    faculty_id INT(11) NOT NULL,
    subject_id INT(11),
    assessment_type VARCHAR(100) NOT NULL,
    max_marks DECIMAL(5,2) NOT NULL,
    template_data TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (faculty_id) REFERENCES faculty(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
)";

if ($conn->query($grade_templates_sql) === TRUE) {
    echo "<p>✅ Grade templates table created successfully</p>";
} else {
    echo "<p>❌ Error creating grade templates table: " . $conn->error . "</p>";
}

// Create triggers for automatic history logging
$trigger_insert = "
CREATE TRIGGER IF NOT EXISTS grade_insert_trigger 
AFTER INSERT ON subject_grades
FOR EACH ROW
BEGIN
    INSERT INTO grade_history (
        student_id, subject_id, assessment_type, action_type,
        new_marks_obtained, new_max_marks, new_grade_letter, new_grade_points, new_comments,
        changed_by
    ) VALUES (
        NEW.student_id, NEW.subject_id, NEW.assessment_type, 'INSERT',
        NEW.marks_obtained, NEW.max_marks, NEW.grade_letter, NEW.grade_points, NEW.comments,
        NEW.graded_by
    );
END";

if ($conn->query($trigger_insert) === TRUE) {
    echo "<p>✅ Insert trigger created successfully</p>";
} else {
    echo "<p>❌ Error creating insert trigger: " . $conn->error . "</p>";
}

$trigger_update = "
CREATE TRIGGER IF NOT EXISTS grade_update_trigger 
AFTER UPDATE ON subject_grades
FOR EACH ROW
BEGIN
    INSERT INTO grade_history (
        student_id, subject_id, assessment_type, action_type,
        old_marks_obtained, old_max_marks, old_grade_letter, old_grade_points, old_comments,
        new_marks_obtained, new_max_marks, new_grade_letter, new_grade_points, new_comments,
        changed_by
    ) VALUES (
        NEW.student_id, NEW.subject_id, NEW.assessment_type, 'UPDATE',
        OLD.marks_obtained, OLD.max_marks, OLD.grade_letter, OLD.grade_points, OLD.comments,
        NEW.marks_obtained, NEW.max_marks, NEW.grade_letter, NEW.grade_points, NEW.comments,
        NEW.graded_by
    );
END";

if ($conn->query($trigger_update) === TRUE) {
    echo "<p>✅ Update trigger created successfully</p>";
} else {
    echo "<p>❌ Error creating update trigger: " . $conn->error . "</p>";
}

$trigger_delete = "
CREATE TRIGGER IF NOT EXISTS grade_delete_trigger 
BEFORE DELETE ON subject_grades
FOR EACH ROW
BEGIN
    INSERT INTO grade_history (
        student_id, subject_id, assessment_type, action_type,
        old_marks_obtained, old_max_marks, old_grade_letter, old_grade_points, old_comments,
        changed_by
    ) VALUES (
        OLD.student_id, OLD.subject_id, OLD.assessment_type, 'DELETE',
        OLD.marks_obtained, OLD.max_marks, OLD.grade_letter, OLD.grade_points, OLD.comments,
        OLD.graded_by
    );
END";

if ($conn->query($trigger_delete) === TRUE) {
    echo "<p>✅ Delete trigger created successfully</p>";
} else {
    echo "<p>❌ Error creating delete trigger: " . $conn->error . "</p>";
}

echo "<h3>✅ Database setup completed!</h3>";
echo "<p><a href='test_login.php' class='btn btn-primary'>Go to Test Login</a></p>";

$conn->close();
?>

<!DOCTYPE html>
<html>
<head>
    <title>Database Setup</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container py-4">
        <div class="card">
            <div class="card-header">
                <h4>Grade Management System - Database Setup</h4>
            </div>
            <div class="card-body">
                <!-- Content generated by PHP above -->
            </div>
        </div>
    </div>
</body>
</html>
