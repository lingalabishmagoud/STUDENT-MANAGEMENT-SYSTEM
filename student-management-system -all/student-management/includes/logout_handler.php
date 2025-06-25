<?php
/**
 * Universal Logout Handler
 * This file provides a common logout functionality for all user types
 * Include this file in any page that needs logout functionality
 */

// Function to handle logout for any user type
function handleLogout() {
    if (isset($_GET['logout']) && $_GET['logout'] == '1') {
        // Get user type before destroying session
        $user_type = $_SESSION['user_type'] ?? 'unknown';
        
        // Clear all session data
        session_unset();
        session_destroy();
        
        // Clear any remember me cookies
        if (isset($_COOKIE['student_remember'])) {
            setcookie('student_remember', '', time() - 3600, '/');
        }
        if (isset($_COOKIE['faculty_remember'])) {
            setcookie('faculty_remember', '', time() - 3600, '/');
        }
        if (isset($_COOKIE['admin_remember'])) {
            setcookie('admin_remember', '', time() - 3600, '/');
        }
        
        // Redirect to appropriate login page based on user type
        switch ($user_type) {
            case 'student':
                header("Location: student_login.php?logout=1");
                break;
            case 'faculty':
                header("Location: faculty_login.php?logout=1");
                break;
            case 'admin':
                header("Location: admin_login.php?logout=1");
                break;
            default:
                header("Location: index.html");
                break;
        }
        exit();
    }
}

// Function to generate logout link based on user type
function getLogoutLink($user_type = null, $class = 'btn btn-light btn-sm') {
    if (!$user_type && isset($_SESSION['user_type'])) {
        $user_type = $_SESSION['user_type'];
    }
    
    return '<a href="?logout=1" class="' . $class . '"><i class="fas fa-sign-out-alt me-2"></i>Logout</a>';
}

// Function to generate user dropdown with logout
function getUserDropdown($user_name, $user_type = null) {
    if (!$user_type && isset($_SESSION['user_type'])) {
        $user_type = $_SESSION['user_type'];
    }
    
    $profile_page = $user_type . '_profile.php';
    $dashboard_page = $user_type . '_dashboard.php';
    
    $html = '
    <div class="dropdown">
        <button class="btn btn-light btn-sm dropdown-toggle" type="button" id="userMenuButton" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="fas fa-user me-2"></i>' . htmlspecialchars($user_name) . '
        </button>
        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userMenuButton">
            <li><a class="dropdown-item" href="' . $dashboard_page . '"><i class="fas fa-tachometer-alt me-2"></i>Dashboard</a></li>
            <li><a class="dropdown-item" href="' . $profile_page . '"><i class="fas fa-user-edit me-2"></i>Profile</a></li>
            <li><a class="dropdown-item" href="change_password.php"><i class="fas fa-key me-2"></i>Change Password</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="?logout=1"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
        </ul>
    </div>';
    
    return $html;
}

// Auto-call logout handler if this file is included
if (session_status() == PHP_SESSION_ACTIVE) {
    handleLogout();
}
?>
