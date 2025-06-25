<?php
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
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$message = '';
$message_type = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_settings'])) {
        $show_deleted_placeholder = isset($_POST['show_deleted_placeholder']) ? 1 : 0;
        $allow_student_delete = isset($_POST['allow_student_delete']) ? 1 : 0;

        // Update settings
        $settings = [
            'show_deleted_placeholder' => $show_deleted_placeholder,
            'allow_student_delete' => $allow_student_delete
        ];

        foreach ($settings as $setting_name => $setting_value) {
            $stmt = $conn->prepare("INSERT INTO discussion_settings (setting_name, setting_value, updated_by) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = ?, updated_by = ?");
            $stmt->bind_param("ssisi", $setting_name, $setting_value, $admin_id, $setting_value, $admin_id);
            $stmt->execute();
            $stmt->close();
        }

        $message = "Settings updated successfully!";
        $message_type = "success";
    } elseif (isset($_POST['restore_item'])) {
        $item_type = $_POST['item_type'];
        $item_id = (int)$_POST['item_id'];

        if ($item_type === 'topic') {
            $stmt = $conn->prepare("UPDATE classroom_discussions SET is_deleted = 0, deleted_by = NULL, deleted_at = NULL, delete_reason = NULL WHERE id = ?");
        } else {
            $stmt = $conn->prepare("UPDATE classroom_discussion_replies SET is_deleted = 0, deleted_by = NULL, deleted_at = NULL, delete_reason = NULL WHERE id = ?");
        }

        $stmt->bind_param("i", $item_id);
        if ($stmt->execute()) {
            $message = ucfirst($item_type) . " restored successfully!";
            $message_type = "success";
        } else {
            $message = "Error restoring " . $item_type . ": " . $conn->error;
            $message_type = "danger";
        }
        $stmt->close();
    }
}

// Get current settings
$settings = [];
$result = $conn->query("SELECT setting_name, setting_value FROM discussion_settings");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $settings[$row['setting_name']] = $row['setting_value'];
    }
}

// Get deleted items
$deleted_topics = [];
$deleted_replies = [];

// Get deleted topics
$result = $conn->query("
    SELECT
        cd.*,
        c.classroom_name,
        CASE
            WHEN cd.created_by_type = 'student' THEN s.full_name
            WHEN cd.created_by_type = 'faculty' THEN f.full_name
            ELSE 'Admin'
        END as author_name,
        CASE
            WHEN cd.deleted_by IS NOT NULL AND cd.created_by_type = 'student' THEN s2.full_name
            WHEN cd.deleted_by IS NOT NULL AND cd.created_by_type = 'faculty' THEN f2.full_name
            ELSE 'Admin'
        END as deleted_by_name
    FROM classroom_discussions cd
    JOIN classrooms c ON cd.classroom_id = c.id
    LEFT JOIN students s ON cd.created_by_type = 'student' AND cd.created_by_id = s.id
    LEFT JOIN faculty f ON cd.created_by_type = 'faculty' AND cd.created_by_id = f.id
    LEFT JOIN students s2 ON cd.deleted_by = s2.id
    LEFT JOIN faculty f2 ON cd.deleted_by = f2.id
    WHERE cd.is_deleted = 1
    ORDER BY cd.deleted_at DESC
");

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $deleted_topics[] = $row;
    }
}

// Get deleted replies
$result = $conn->query("
    SELECT
        cdr.*,
        cd.title as topic_title,
        c.classroom_name,
        CASE
            WHEN cdr.created_by_type = 'student' THEN s.full_name
            WHEN cdr.created_by_type = 'faculty' THEN f.full_name
            ELSE 'Admin'
        END as author_name,
        CASE
            WHEN cdr.deleted_by IS NOT NULL AND cdr.created_by_type = 'student' THEN s2.full_name
            WHEN cdr.deleted_by IS NOT NULL AND cdr.created_by_type = 'faculty' THEN f2.full_name
            ELSE 'Admin'
        END as deleted_by_name
    FROM classroom_discussion_replies cdr
    JOIN classroom_discussions cd ON cdr.topic_id = cd.id
    JOIN classrooms c ON cd.classroom_id = c.id
    LEFT JOIN students s ON cdr.created_by_type = 'student' AND cdr.created_by_id = s.id
    LEFT JOIN faculty f ON cdr.created_by_type = 'faculty' AND cdr.created_by_id = f.id
    LEFT JOIN students s2 ON cdr.deleted_by = s2.id
    LEFT JOIN faculty f2 ON cdr.deleted_by = f2.id
    WHERE cdr.is_deleted = 1
    ORDER BY cdr.deleted_at DESC
");

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $deleted_replies[] = $row;
    }
}

// Get delete logs
$delete_logs = [];
$result = $conn->query("
    SELECT
        ddl.*,
        c.classroom_name,
        CASE
            WHEN ddl.deleted_by_type = 'student' THEN s.full_name
            WHEN ddl.deleted_by_type = 'faculty' THEN f.full_name
            ELSE 'Admin'
        END as deleted_by_name
    FROM discussion_delete_logs ddl
    JOIN classrooms c ON ddl.classroom_id = c.id
    LEFT JOIN students s ON ddl.deleted_by_type = 'student' AND ddl.deleted_by_id = s.id
    LEFT JOIN faculty f ON ddl.deleted_by_type = 'faculty' AND ddl.deleted_by_id = f.id
    ORDER BY ddl.deleted_at DESC
    LIMIT 50
");

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $delete_logs[] = $row;
    }
}

// Handle logout
if (isset($_GET['logout'])) {
    session_unset();
    session_destroy();
    header("Location: admin_login.php?logout=1");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Discussion Settings - Admin Dashboard</title>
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
                        <a class="nav-link" href="classroom_discussions.php?user_type=admin">Monitor Discussions</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link active" href="admin_discussion_settings.php">Discussion Settings</a>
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
                            <li><a class="dropdown-item" href="?logout=1"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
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
                <h2><i class="fas fa-cogs me-2"></i>Discussion Settings & Management</h2>
                <p class="text-muted">Configure discussion behavior and manage deleted content</p>
            </div>
        </div>

        <?php if (!empty($message)): ?>
        <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
            <?php echo $message; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php endif; ?>

        <!-- Settings -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-sliders-h me-2"></i>Discussion Settings</h5>
            </div>
            <div class="card-body">
                <form method="post">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-check form-switch mb-3">
                                <input class="form-check-input" type="checkbox" id="show_deleted_placeholder" name="show_deleted_placeholder"
                                       <?php echo ($settings['show_deleted_placeholder'] ?? 1) ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="show_deleted_placeholder">
                                    <strong>Show "Message Deleted" Placeholder</strong>
                                    <br><small class="text-muted">When enabled, deleted messages show a placeholder. When disabled, they disappear completely.</small>
                                </label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-check form-switch mb-3">
                                <input class="form-check-input" type="checkbox" id="allow_student_delete" name="allow_student_delete"
                                       <?php echo ($settings['allow_student_delete'] ?? 1) ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="allow_student_delete">
                                    <strong>Allow Students to Delete Their Posts</strong>
                                    <br><small class="text-muted">When enabled, students can delete their own discussion posts and replies.</small>
                                </label>
                            </div>
                        </div>
                    </div>
                    <button type="submit" name="update_settings" class="btn btn-primary">
                        <i class="fas fa-save me-2"></i>Save Settings
                    </button>
                </form>
            </div>
        </div>

        <!-- Deleted Content Management -->
        <div class="row">
            <div class="col-md-12">
                <ul class="nav nav-tabs" id="deletedContentTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="deleted-topics-tab" data-bs-toggle="tab" data-bs-target="#deleted-topics" type="button" role="tab">
                            <i class="fas fa-comments me-2"></i>Deleted Topics (<?php echo count($deleted_topics); ?>)
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="deleted-replies-tab" data-bs-toggle="tab" data-bs-target="#deleted-replies" type="button" role="tab">
                            <i class="fas fa-reply me-2"></i>Deleted Replies (<?php echo count($deleted_replies); ?>)
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="delete-logs-tab" data-bs-toggle="tab" data-bs-target="#delete-logs" type="button" role="tab">
                            <i class="fas fa-history me-2"></i>Delete Logs (<?php echo count($delete_logs); ?>)
                        </button>
                    </li>
                </ul>

                <div class="tab-content" id="deletedContentTabsContent">
                    <!-- Deleted Topics -->
                    <div class="tab-pane fade show active" id="deleted-topics" role="tabpanel">
                        <div class="card">
                            <div class="card-body">
                                <?php if (count($deleted_topics) > 0): ?>
                                <div class="table-responsive">
                                    <table class="table table-striped">
                                        <thead>
                                            <tr>
                                                <th>Topic</th>
                                                <th>Classroom</th>
                                                <th>Author</th>
                                                <th>Deleted By</th>
                                                <th>Reason</th>
                                                <th>Deleted At</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($deleted_topics as $topic): ?>
                                            <tr>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($topic['title']); ?></strong>
                                                    <br><small class="text-muted"><?php echo htmlspecialchars(substr($topic['content'], 0, 100)); ?>...</small>
                                                </td>
                                                <td><?php echo htmlspecialchars($topic['classroom_name']); ?></td>
                                                <td>
                                                    <?php echo htmlspecialchars($topic['author_name']); ?>
                                                    <br><span class="badge bg-<?php echo $topic['created_by_type'] == 'faculty' ? 'success' : 'info'; ?>"><?php echo ucfirst($topic['created_by_type']); ?></span>
                                                </td>
                                                <td><?php echo htmlspecialchars($topic['deleted_by_name'] ?? 'Unknown'); ?></td>
                                                <td><?php echo htmlspecialchars($topic['delete_reason'] ?? 'No reason provided'); ?></td>
                                                <td><?php echo date('M j, Y g:i A', strtotime($topic['deleted_at'])); ?></td>
                                                <td>
                                                    <form method="post" style="display: inline;">
                                                        <input type="hidden" name="item_type" value="topic">
                                                        <input type="hidden" name="item_id" value="<?php echo $topic['id']; ?>">
                                                        <button type="submit" name="restore_item" class="btn btn-sm btn-success" onclick="return confirm('Are you sure you want to restore this topic?')">
                                                            <i class="fas fa-undo me-1"></i>Restore
                                                        </button>
                                                    </form>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <?php else: ?>
                                <div class="text-center py-4">
                                    <i class="fas fa-comments fa-3x text-muted mb-3"></i>
                                    <h5>No Deleted Topics</h5>
                                    <p class="text-muted">No discussion topics have been deleted yet.</p>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Deleted Replies -->
                    <div class="tab-pane fade" id="deleted-replies" role="tabpanel">
                        <div class="card">
                            <div class="card-body">
                                <?php if (count($deleted_replies) > 0): ?>
                                <div class="table-responsive">
                                    <table class="table table-striped">
                                        <thead>
                                            <tr>
                                                <th>Reply Content</th>
                                                <th>Topic</th>
                                                <th>Classroom</th>
                                                <th>Author</th>
                                                <th>Deleted By</th>
                                                <th>Reason</th>
                                                <th>Deleted At</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($deleted_replies as $reply): ?>
                                            <tr>
                                                <td>
                                                    <small class="text-muted"><?php echo htmlspecialchars(substr($reply['content'], 0, 100)); ?>...</small>
                                                </td>
                                                <td><?php echo htmlspecialchars($reply['topic_title']); ?></td>
                                                <td><?php echo htmlspecialchars($reply['classroom_name']); ?></td>
                                                <td>
                                                    <?php echo htmlspecialchars($reply['author_name']); ?>
                                                    <br><span class="badge bg-<?php echo $reply['created_by_type'] == 'faculty' ? 'success' : 'info'; ?>"><?php echo ucfirst($reply['created_by_type']); ?></span>
                                                </td>
                                                <td><?php echo htmlspecialchars($reply['deleted_by_name'] ?? 'Unknown'); ?></td>
                                                <td><?php echo htmlspecialchars($reply['delete_reason'] ?? 'No reason provided'); ?></td>
                                                <td><?php echo date('M j, Y g:i A', strtotime($reply['deleted_at'])); ?></td>
                                                <td>
                                                    <form method="post" style="display: inline;">
                                                        <input type="hidden" name="item_type" value="reply">
                                                        <input type="hidden" name="item_id" value="<?php echo $reply['id']; ?>">
                                                        <button type="submit" name="restore_item" class="btn btn-sm btn-success" onclick="return confirm('Are you sure you want to restore this reply?')">
                                                            <i class="fas fa-undo me-1"></i>Restore
                                                        </button>
                                                    </form>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <?php else: ?>
                                <div class="text-center py-4">
                                    <i class="fas fa-reply fa-3x text-muted mb-3"></i>
                                    <h5>No Deleted Replies</h5>
                                    <p class="text-muted">No discussion replies have been deleted yet.</p>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Delete Logs -->
                    <div class="tab-pane fade" id="delete-logs" role="tabpanel">
                        <div class="card">
                            <div class="card-body">
                                <?php if (count($delete_logs) > 0): ?>
                                <div class="table-responsive">
                                    <table class="table table-striped">
                                        <thead>
                                            <tr>
                                                <th>Type</th>
                                                <th>Item ID</th>
                                                <th>Classroom</th>
                                                <th>Deleted By</th>
                                                <th>Reason</th>
                                                <th>Deleted At</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($delete_logs as $log): ?>
                                            <tr>
                                                <td>
                                                    <span class="badge bg-<?php echo $log['item_type'] == 'topic' ? 'primary' : 'secondary'; ?>">
                                                        <?php echo ucfirst($log['item_type']); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo $log['item_id']; ?></td>
                                                <td><?php echo htmlspecialchars($log['classroom_name']); ?></td>
                                                <td>
                                                    <?php echo htmlspecialchars($log['deleted_by_name']); ?>
                                                    <br><span class="badge bg-<?php echo $log['deleted_by_type'] == 'faculty' ? 'success' : ($log['deleted_by_type'] == 'admin' ? 'dark' : 'info'); ?>"><?php echo ucfirst($log['deleted_by_type']); ?></span>
                                                </td>
                                                <td><?php echo htmlspecialchars($log['delete_reason'] ?? 'No reason provided'); ?></td>
                                                <td><?php echo date('M j, Y g:i A', strtotime($log['deleted_at'])); ?></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <?php else: ?>
                                <div class="text-center py-4">
                                    <i class="fas fa-history fa-3x text-muted mb-3"></i>
                                    <h5>No Delete Logs</h5>
                                    <p class="text-muted">No deletion activity has been logged yet.</p>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>