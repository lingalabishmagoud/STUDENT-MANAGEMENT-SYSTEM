<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Grade Management Interface Test</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .nav-tabs .nav-link {
            color: #495057;
            border: 1px solid transparent;
        }
        .nav-tabs .nav-link.active {
            background-color: #007bff;
            color: white;
            border-color: #007bff;
        }
        .filter-section {
            background-color: #f8f9fa;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="container py-4">
        <h2><i class="fas fa-cogs me-2"></i>Grade Management System Test</h2>
        <p class="text-muted">Testing the 5-tab interface</p>

        <!-- Main Tabs Interface -->
        <div class="card">
            <div class="card-header p-0">
                <ul class="nav nav-tabs card-header-tabs" id="gradeManagementTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="add-tab" data-bs-toggle="tab" data-bs-target="#add-grades" type="button" role="tab">
                            <i class="fas fa-plus me-2"></i>Add New Grades
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="edit-tab" data-bs-toggle="tab" data-bs-target="#edit-grades" type="button" role="tab">
                            <i class="fas fa-edit me-2"></i>Edit Existing Grades
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="delete-tab" data-bs-toggle="tab" data-bs-target="#delete-grades" type="button" role="tab">
                            <i class="fas fa-trash me-2"></i>Delete Grades
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="history-tab" data-bs-toggle="tab" data-bs-target="#grade-history" type="button" role="tab">
                            <i class="fas fa-history me-2"></i>History & Backups
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="templates-tab" data-bs-toggle="tab" data-bs-target="#grade-templates" type="button" role="tab">
                            <i class="fas fa-save me-2"></i>Templates
                        </button>
                    </li>
                </ul>
            </div>
            <div class="card-body">
                <div class="tab-content" id="gradeManagementTabContent">
                    <!-- Tab 1: Add New Grades -->
                    <div class="tab-pane fade show active" id="add-grades" role="tabpanel">
                        <h5><i class="fas fa-plus me-2"></i>Add New Grades</h5>
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            This tab allows you to add grades for all students in bulk.
                        </div>
                        <div class="filter-section">
                            <div class="row">
                                <div class="col-md-4">
                                    <label class="form-label">Assessment Type</label>
                                    <select class="form-select">
                                        <option>Internal Assessment 1</option>
                                        <option>Internal Assessment 2</option>
                                        <option>Mid Semester</option>
                                        <option>End Semester</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Maximum Marks</label>
                                    <input type="number" class="form-control" placeholder="100">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Comment Type</label>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="comment_type" checked>
                                        <label class="form-check-label">General Comment</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="comment_type">
                                        <label class="form-check-label">Individual Comments</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tab 2: Edit Existing Grades -->
                    <div class="tab-pane fade" id="edit-grades" role="tabpanel">
                        <h5><i class="fas fa-edit me-2"></i>Edit Existing Grades</h5>
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            This tab allows you to edit existing grades with multiple selection methods.
                        </div>
                        <div class="filter-section">
                            <h6>Filter Options:</h6>
                            <div class="row">
                                <div class="col-md-4">
                                    <label class="form-label">By Assessment Type</label>
                                    <select class="form-select">
                                        <option value="">All Assessment Types</option>
                                        <option>Internal Assessment 1</option>
                                        <option>Internal Assessment 2</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">By Student</label>
                                    <select class="form-select">
                                        <option value="">All Students</option>
                                        <option>John Doe</option>
                                        <option>Jane Smith</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">By Grade Range</label>
                                    <select class="form-select">
                                        <option value="">All Grades</option>
                                        <option>Above 80%</option>
                                        <option>60-80%</option>
                                        <option>Below 60%</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tab 3: Delete Grades -->
                    <div class="tab-pane fade" id="delete-grades" role="tabpanel">
                        <h5><i class="fas fa-trash me-2"></i>Delete Grades</h5>
                        
                        <!-- Assessment Cancellation Section -->
                        <div class="card mb-4 border-warning">
                            <div class="card-header bg-warning text-dark">
                                <h6 class="mb-0"><i class="fas fa-ban me-2"></i>Cancel Assessment for All Students</h6>
                            </div>
                            <div class="card-body">
                                <div class="alert alert-warning">
                                    <i class="fas fa-exclamation-triangle me-2"></i>
                                    <strong>NEW FEATURE:</strong> Cancel entire assessments for ALL students at once.
                                </div>
                                <div class="row">
                                    <div class="col-md-6">
                                        <label class="form-label">Select Assessment to Cancel</label>
                                        <select class="form-select">
                                            <option>Internal Assessment 1 (25 students)</option>
                                            <option>Quiz 1 (23 students)</option>
                                            <option>Assignment 1 (20 students)</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Assessment Info</label>
                                        <div class="form-control bg-light">
                                            25 students | Avg: 78.5/100 (78.5%) | Last graded: Dec 15, 2023
                                        </div>
                                    </div>
                                </div>
                                <div class="row mt-3">
                                    <div class="col-md-6">
                                        <button class="btn btn-info w-100">
                                            <i class="fas fa-eye me-2"></i>Preview Cancellation
                                        </button>
                                    </div>
                                    <div class="col-md-6">
                                        <button class="btn btn-danger w-100">
                                            <i class="fas fa-ban me-2"></i>Cancel Assessment for All Students
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="alert alert-danger">
                            <i class="fas fa-trash me-2"></i>
                            Individual grade deletion with safety features and automatic backups.
                        </div>
                    </div>

                    <!-- Tab 4: History & Backups -->
                    <div class="tab-pane fade" id="grade-history" role="tabpanel">
                        <h5><i class="fas fa-history me-2"></i>History & Backups</h5>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="card">
                                    <div class="card-header bg-info text-white">
                                        <h6 class="mb-0">Grade Change History</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="alert alert-info">
                                            Complete audit trail of all grade changes with timestamps and faculty names.
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="card">
                                    <div class="card-header bg-success text-white">
                                        <h6 class="mb-0">Backups & Restore</h6>
                                    </div>
                                    <div class="card-body">
                                        <button class="btn btn-success w-100 mb-3">
                                            <i class="fas fa-save me-2"></i>Create Manual Backup
                                        </button>
                                        <div class="alert alert-success">
                                            One-click backup creation and restoration functionality.
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tab 5: Templates -->
                    <div class="tab-pane fade" id="grade-templates" role="tabpanel">
                        <h5><i class="fas fa-save me-2"></i>Templates</h5>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="card">
                                    <div class="card-header bg-primary text-white">
                                        <h6 class="mb-0">Save Current Setup as Template</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="mb-3">
                                            <label class="form-label">Template Name</label>
                                            <input type="text" class="form-control" placeholder="e.g., Mid Semester Pattern">
                                        </div>
                                        <button class="btn btn-primary w-100">
                                            <i class="fas fa-save me-2"></i>Save Template
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="card">
                                    <div class="card-header bg-secondary text-white">
                                        <h6 class="mb-0">Saved Templates</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="alert alert-secondary">
                                            Reusable grading patterns for quick setup.
                                        </div>
                                    </div>
                                </div>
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
