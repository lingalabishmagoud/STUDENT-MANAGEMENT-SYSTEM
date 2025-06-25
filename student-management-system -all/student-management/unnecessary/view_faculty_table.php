<?php
// View Faculty Table - Complete Faculty Information
$conn = new mysqli("localhost", "root", "", "student_db");

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

echo "<h2>👥 Complete Faculty Table Information</h2>";

// Get all faculty members with complete details
$result = $conn->query("SELECT * FROM faculty ORDER BY id");

if ($result->num_rows > 0) {
    echo "<h3>📋 All Faculty Members (" . $result->num_rows . " total):</h3>";

    // Create a responsive table
    echo "<div style='overflow-x: auto;'>";
    echo "<table border='1' style='border-collapse: collapse; width: 100%; min-width: 800px;'>";

    // Get column names
    $fields = $result->fetch_fields();
    echo "<thead style='background-color: #f8f9fa;'>";
    echo "<tr>";
    foreach ($fields as $field) {
        echo "<th style='padding: 12px; text-align: left; border: 1px solid #dee2e6;'>" . ucwords(str_replace('_', ' ', $field->name)) . "</th>";
    }
    echo "</tr>";
    echo "</thead>";

    echo "<tbody>";

    // Reset result pointer
    $result->data_seek(0);

    while ($row = $result->fetch_assoc()) {
        // Highlight Dr. K. Subba Rao
        $highlight = ($row['full_name'] == 'Dr. K. Subba Rao') ? 'style="background-color: #fff3cd; font-weight: bold;"' : '';

        echo "<tr $highlight>";
        foreach ($row as $key => $value) {
            $cellStyle = 'style="padding: 8px; border: 1px solid #dee2e6;"';

            // Special formatting for certain fields
            if ($key == 'id') {
                echo "<td $cellStyle><strong style='color: #007bff;'>" . ($value ?? 'NULL') . "</strong></td>";
            } elseif ($key == 'email') {
                echo "<td $cellStyle><a href='mailto:" . ($value ?? '') . "'>" . ($value ?? 'NULL') . "</a></td>";
            } elseif ($key == 'phone') {
                echo "<td $cellStyle><a href='tel:" . ($value ?? '') . "'>" . ($value ?? 'NULL') . "</a></td>";
            } elseif ($key == 'created_at') {
                $formatted_date = $value ? date('Y-m-d H:i:s', strtotime($value)) : 'NULL';
                echo "<td $cellStyle><small>$formatted_date</small></td>";
            } else {
                echo "<td $cellStyle>" . ($value ?? 'NULL') . "</td>";
            }
        }
        echo "</tr>";
    }
    echo "</tbody>";
    echo "</table>";
    echo "</div>";

    // Summary information
    echo "<h3>📊 Faculty Summary:</h3>";

    // Count by department
    $dept_result = $conn->query("SELECT department, COUNT(*) as count FROM faculty GROUP BY department ORDER BY count DESC");
    if ($dept_result->num_rows > 0) {
        echo "<h4>Faculty by Department:</h4>";
        echo "<ul>";
        while ($dept_row = $dept_result->fetch_assoc()) {
            echo "<li><strong>{$dept_row['department']}:</strong> {$dept_row['count']} faculty members</li>";
        }
        echo "</ul>";
    }

    // Find Dr. K. Subba Rao specifically
    $dr_result = $conn->query("SELECT * FROM faculty WHERE full_name = 'Dr. K. Subba Rao'");
    if ($dr_result->num_rows > 0) {
        $dr_data = $dr_result->fetch_assoc();
        echo "<div style='background-color: #d4edda; padding: 15px; border: 1px solid #c3e6cb; border-radius: 5px; margin: 20px 0;'>";
        echo "<h4 style='color: #155724; margin-top: 0;'>🎯 Dr. K. Subba Rao Details:</h4>";
        echo "<ul style='margin-bottom: 0;'>";
        echo "<li><strong>Faculty ID:</strong> <span style='color: #007bff; font-size: 1.2em;'>{$dr_data['id']}</span></li>";
        echo "<li><strong>Full Name:</strong> {$dr_data['full_name']}</li>";
        echo "<li><strong>Email:</strong> {$dr_data['email']}</li>";
        echo "<li><strong>Department:</strong> {$dr_data['department']}</li>";
        echo "<li><strong>Phone:</strong> {$dr_data['phone']}</li>";
        echo "<li><strong>Username:</strong> {$dr_data['username']}</li>";
        echo "</ul>";
        echo "</div>";
    } else {
        echo "<div style='background-color: #f8d7da; padding: 15px; border: 1px solid #f5c6cb; border-radius: 5px; margin: 20px 0;'>";
        echo "<h4 style='color: #721c24; margin-top: 0;'>⚠️ Dr. K. Subba Rao Not Found!</h4>";
        echo "<p>Dr. K. Subba Rao was not found in the faculty table.</p>";
        echo "</div>";
    }

    // Show subjects assigned to each faculty
    echo "<h3>📚 Subject Assignments:</h3>";
    $subject_result = $conn->query("
        SELECT f.id, f.full_name, f.department,
               COUNT(s.id) as subject_count,
               GROUP_CONCAT(CONCAT(s.subject_code, ' (', s.subject_name, ')') SEPARATOR '<br>') as subjects
        FROM faculty f
        LEFT JOIN subjects s ON f.id = s.faculty_id
        GROUP BY f.id
        ORDER BY f.full_name
    ");

    if ($subject_result->num_rows > 0) {
        echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
        echo "<thead style='background-color: #f8f9fa;'>";
        echo "<tr>";
        echo "<th style='padding: 12px; border: 1px solid #dee2e6;'>Faculty ID</th>";
        echo "<th style='padding: 12px; border: 1px solid #dee2e6;'>Faculty Name</th>";
        echo "<th style='padding: 12px; border: 1px solid #dee2e6;'>Department</th>";
        echo "<th style='padding: 12px; border: 1px solid #dee2e6;'>Subject Count</th>";
        echo "<th style='padding: 12px; border: 1px solid #dee2e6;'>Assigned Subjects</th>";
        echo "</tr>";
        echo "</thead>";
        echo "<tbody>";

        while ($subj_row = $subject_result->fetch_assoc()) {
            $highlight = ($subj_row['full_name'] == 'Dr. K. Subba Rao') ? 'style="background-color: #fff3cd;"' : '';
            echo "<tr $highlight>";
            echo "<td style='padding: 8px; border: 1px solid #dee2e6;'><strong>{$subj_row['id']}</strong></td>";
            echo "<td style='padding: 8px; border: 1px solid #dee2e6;'>{$subj_row['full_name']}</td>";
            echo "<td style='padding: 8px; border: 1px solid #dee2e6;'>{$subj_row['department']}</td>";
            echo "<td style='padding: 8px; border: 1px solid #dee2e6; text-align: center;'>{$subj_row['subject_count']}</td>";
            echo "<td style='padding: 8px; border: 1px solid #dee2e6;'>" . ($subj_row['subjects'] ?: '<em>No subjects assigned</em>') . "</td>";
            echo "</tr>";
        }
        echo "</tbody>";
        echo "</table>";
    }

    // Detailed subject assignments
    echo "<h3>🔍 Detailed Subject Assignments:</h3>";
    $detailed_result = $conn->query("
        SELECT f.id as faculty_id, f.full_name, f.department,
               s.id as subject_id, s.subject_code, s.subject_name, s.credits
        FROM faculty f
        LEFT JOIN subjects s ON f.id = s.faculty_id
        ORDER BY f.full_name, s.subject_code
    ");

    if ($detailed_result->num_rows > 0) {
        $current_faculty = '';
        while ($detail_row = $detailed_result->fetch_assoc()) {
            if ($current_faculty != $detail_row['full_name']) {
                if ($current_faculty != '') echo "</ul></div>";

                $current_faculty = $detail_row['full_name'];
                $highlight_class = ($current_faculty == 'Dr. K. Subba Rao') ? 'background-color: #fff3cd;' : 'background-color: #f8f9fa;';

                echo "<div style='$highlight_class padding: 15px; margin: 10px 0; border-radius: 5px; border: 1px solid #dee2e6;'>";
                echo "<h4 style='margin-top: 0; color: #495057;'>";
                echo "👤 {$detail_row['full_name']} (ID: {$detail_row['faculty_id']}) - {$detail_row['department']}";
                echo "</h4>";
                echo "<ul style='margin-bottom: 0;'>";
            }

            if ($detail_row['subject_id']) {
                echo "<li><strong>{$detail_row['subject_code']}</strong> - {$detail_row['subject_name']} ";
                echo "<small style='color: #6c757d;'>(Subject ID: {$detail_row['subject_id']}, Credits: {$detail_row['credits']})</small></li>";
            } else {
                echo "<li><em style='color: #6c757d;'>No subjects assigned</em></li>";
            }
        }
        if ($current_faculty != '') echo "</ul></div>";
    }

} else {
    echo "<div style='background-color: #f8d7da; padding: 15px; border: 1px solid #f5c6cb; border-radius: 5px;'>";
    echo "<h4 style='color: #721c24; margin-top: 0;'>❌ No Faculty Found!</h4>";
    echo "<p>The faculty table appears to be empty.</p>";
    echo "</div>";
}

// Quick actions
echo "<h3>🔧 Quick Actions:</h3>";
echo "<div style='margin: 20px 0;'>";
echo "<a href='debug_faculty_subject.php' style='display: inline-block; padding: 10px 20px; margin: 5px; background-color: #007bff; color: white; text-decoration: none; border-radius: 5px;'>Debug Faculty-Subject Issues</a>";
echo "<a href='bulk_manage_grades.php?subject_id=64' style='display: inline-block; padding: 10px 20px; margin: 5px; background-color: #28a745; color: white; text-decoration: none; border-radius: 5px;'>Test Grade Management</a>";
echo "<a href='faculty_subjects.php' style='display: inline-block; padding: 10px 20px; margin: 5px; background-color: #6c757d; color: white; text-decoration: none; border-radius: 5px;'>Faculty Subjects</a>";
echo "<a href='admin_faculty.php' style='display: inline-block; padding: 10px 20px; margin: 5px; background-color: #ffc107; color: black; text-decoration: none; border-radius: 5px;'>Manage Faculty</a>";
echo "</div>";

$conn->close();
?>

<!DOCTYPE html>
<html>
<head>
    <title>Faculty Table Viewer</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 20px;
            background-color: #f8f9fa;
        }
        .container {
            background-color: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
        }
        table {
            margin: 10px 0;
            font-size: 14px;
        }
        th, td {
            padding: 8px;
            text-align: left;
        }
        h2 {
            color: #343a40;
            border-bottom: 3px solid #007bff;
            padding-bottom: 10px;
        }
        h3 {
            color: #495057;
            margin-top: 30px;
        }
        .highlight-row {
            background-color: #fff3cd !important;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Content generated by PHP above -->
    </div>
</body>
</html>
