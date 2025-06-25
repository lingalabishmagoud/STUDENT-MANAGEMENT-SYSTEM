<?php
// Setup Grade Management System - Enhanced Database Structure
// Connect to database
$conn = new mysqli("localhost", "root", "", "student_db");

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

echo "<h2>Setting up Enhanced Grade Management System...</h2><ul>";

// Create grade_history table for audit trail
$sql = "CREATE TABLE IF NOT EXISTS grade_history (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    grade_id INT(11),
    student_id INT(11) NOT NULL,
    subject_id INT(11) NOT NULL,
    assessment_type VARCHAR(100) NOT NULL,
    old_marks_obtained DECIMAL(5,2),
    new_marks_obtained DECIMAL(5,2),
    old_max_marks DECIMAL(5,2),
    new_max_marks DECIMAL(5,2),
    old_grade_letter VARCHAR(2),
    new_grade_letter VARCHAR(2),
    old_grade_points DECIMAL(3,2),
    new_grade_points DECIMAL(3,2),
    old_comments TEXT,
    new_comments TEXT,
    action_type ENUM('INSERT', 'UPDATE', 'DELETE') NOT NULL,
    changed_by INT(11) NOT NULL,
    changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    batch_id VARCHAR(50),
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    FOREIGN KEY (changed_by) REFERENCES faculty(id) ON DELETE CASCADE
)";

if ($conn->query($sql) === TRUE) {
    echo "<li>Created grade_history table for audit trail</li>";
} else {
    echo "<li style='color: red;'>Error creating grade_history table: " . $conn->error . "</li>";
}

// Create grade_templates table for saving common patterns
$sql = "CREATE TABLE IF NOT EXISTS grade_templates (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    template_name VARCHAR(100) NOT NULL,
    faculty_id INT(11) NOT NULL,
    subject_id INT(11),
    assessment_type VARCHAR(100) NOT NULL,
    max_marks DECIMAL(5,2) NOT NULL,
    template_data JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (faculty_id) REFERENCES faculty(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE SET NULL
)";

if ($conn->query($sql) === TRUE) {
    echo "<li>Created grade_templates table for reusable patterns</li>";
} else {
    echo "<li style='color: red;'>Error creating grade_templates table: " . $conn->error . "</li>";
}

// Create grade_backups table for undo functionality
$sql = "CREATE TABLE IF NOT EXISTS grade_backups (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    backup_name VARCHAR(100) NOT NULL,
    faculty_id INT(11) NOT NULL,
    subject_id INT(11) NOT NULL,
    backup_data JSON NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (faculty_id) REFERENCES faculty(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
)";

if ($conn->query($sql) === TRUE) {
    echo "<li>Created grade_backups table for undo functionality</li>";
} else {
    echo "<li style='color: red;'>Error creating grade_backups table: " . $conn->error . "</li>";
}

// Ensure subject_grades table exists with all required columns
$table_check = $conn->query("SHOW TABLES LIKE 'subject_grades'");
if ($table_check->num_rows == 0) {
    $sql = "CREATE TABLE subject_grades (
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
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
        FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
        FOREIGN KEY (graded_by) REFERENCES faculty(id) ON DELETE CASCADE
    )";
    
    if ($conn->query($sql) === TRUE) {
        echo "<li>Created subject_grades table</li>";
    } else {
        echo "<li style='color: red;'>Error creating subject_grades table: " . $conn->error . "</li>";
    }
} else {
    // Check if updated_at column exists, if not add it
    $column_check = $conn->query("SHOW COLUMNS FROM subject_grades LIKE 'updated_at'");
    if ($column_check->num_rows == 0) {
        $sql = "ALTER TABLE subject_grades ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP";
        if ($conn->query($sql) === TRUE) {
            echo "<li>Added updated_at column to subject_grades table</li>";
        } else {
            echo "<li style='color: red;'>Error adding updated_at column: " . $conn->error . "</li>";
        }
    }
    echo "<li>Verified subject_grades table structure</li>";
}

// Create triggers for automatic history logging
$sql = "DROP TRIGGER IF EXISTS grade_insert_trigger";
$conn->query($sql);

$sql = "CREATE TRIGGER grade_insert_trigger 
        AFTER INSERT ON subject_grades 
        FOR EACH ROW 
        INSERT INTO grade_history (
            grade_id, student_id, subject_id, assessment_type, 
            new_marks_obtained, new_max_marks, new_grade_letter, 
            new_grade_points, new_comments, action_type, changed_by
        ) VALUES (
            NEW.id, NEW.student_id, NEW.subject_id, NEW.assessment_type,
            NEW.marks_obtained, NEW.max_marks, NEW.grade_letter,
            NEW.grade_points, NEW.comments, 'INSERT', NEW.graded_by
        )";

if ($conn->query($sql) === TRUE) {
    echo "<li>Created grade insert trigger for automatic history logging</li>";
} else {
    echo "<li style='color: red;'>Error creating insert trigger: " . $conn->error . "</li>";
}

$sql = "DROP TRIGGER IF EXISTS grade_update_trigger";
$conn->query($sql);

$sql = "CREATE TRIGGER grade_update_trigger 
        AFTER UPDATE ON subject_grades 
        FOR EACH ROW 
        INSERT INTO grade_history (
            grade_id, student_id, subject_id, assessment_type,
            old_marks_obtained, new_marks_obtained, old_max_marks, new_max_marks,
            old_grade_letter, new_grade_letter, old_grade_points, new_grade_points,
            old_comments, new_comments, action_type, changed_by
        ) VALUES (
            NEW.id, NEW.student_id, NEW.subject_id, NEW.assessment_type,
            OLD.marks_obtained, NEW.marks_obtained, OLD.max_marks, NEW.max_marks,
            OLD.grade_letter, NEW.grade_letter, OLD.grade_points, NEW.grade_points,
            OLD.comments, NEW.comments, 'UPDATE', NEW.graded_by
        )";

if ($conn->query($sql) === TRUE) {
    echo "<li>Created grade update trigger for automatic history logging</li>";
} else {
    echo "<li style='color: red;'>Error creating update trigger: " . $conn->error . "</li>";
}

$sql = "DROP TRIGGER IF EXISTS grade_delete_trigger";
$conn->query($sql);

$sql = "CREATE TRIGGER grade_delete_trigger 
        BEFORE DELETE ON subject_grades 
        FOR EACH ROW 
        INSERT INTO grade_history (
            grade_id, student_id, subject_id, assessment_type,
            old_marks_obtained, old_max_marks, old_grade_letter,
            old_grade_points, old_comments, action_type, changed_by
        ) VALUES (
            OLD.id, OLD.student_id, OLD.subject_id, OLD.assessment_type,
            OLD.marks_obtained, OLD.max_marks, OLD.grade_letter,
            OLD.grade_points, OLD.comments, 'DELETE', OLD.graded_by
        )";

if ($conn->query($sql) === TRUE) {
    echo "<li>Created grade delete trigger for automatic history logging</li>";
} else {
    echo "<li style='color: red;'>Error creating delete trigger: " . $conn->error . "</li>";
}

echo "</ul>";
echo "<h3 style='color: green;'>Enhanced Grade Management System setup completed!</h3>";
echo "<p><a href='bulk_manage_grades.php?subject_id=1'>Test the new Grade Management Interface</a></p>";

$conn->close();
?>
