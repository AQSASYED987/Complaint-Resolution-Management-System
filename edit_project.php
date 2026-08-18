<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$role = $_SESSION['role'] ?? '';
$isAdmin = ($role === 'admin');

// Only admins can edit projects
if (!$isAdmin) {
    header("Location: projects.php");
    exit;
}

$projectId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($projectId <= 0) {
    header("Location: projects.php");
    exit;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_project'])) {
    $name = trim($_POST['project_name'] ?? '');
    $description = trim($_POST['project_description'] ?? '');
    $startAt = $_POST['project_start'] ?? null;
    $endAt = $_POST['project_end'] ?? null;
    
    if ($name !== '') {
        $stmt = $conn->prepare("UPDATE projects SET name = ?, description = ?, start_at = ?, end_at = ? WHERE id = ?");
        $stmt->bind_param('ssssi', $name, $description, $startAt, $endAt, $projectId);
        $stmt->execute();
        
        header("Location: view_project.php?id=$projectId&updated=1");
        exit;
    }
}

// Fetch project details
$project = null;
$stmt = $conn->prepare("SELECT * FROM projects WHERE id = ?");
$stmt->bind_param('i', $projectId);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows > 0) {
    $project = $result->fetch_assoc();
} else {
    header("Location: projects.php");
    exit;
}

$pageTitle = 'Edit Project: ' . htmlspecialchars($project['name']);
$activeMenu = 'projects';
include 'layout.php';
?>

<div class="container-fluid py-4">
    <div class="row mb-4">
        <div class="col-12">
            <div class="o-card elevated">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2>Edit Project</h2>
                    <a href="view_project.php?id=<?= $projectId ?>" class="btn btn-secondary">
                        <i class="bi bi-arrow-left"></i> Back to Project
                    </a>
                </div>
                
                <form method="post" class="needs-validation" novalidate>
                    <input type="hidden" name="update_project" value="1">
                    
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label for="project_name" class="form-label">Project Name</label>
                            <input type="text" class="form-control o-input" id="project_name" name="project_name" 
                                   value="<?= htmlspecialchars($project['name']) ?>" required>
                            <div class="invalid-feedback">
                                Please provide a project name.
                            </div>
                        </div>
                        
                        <div class="col-md-6">
                            <div class="row">
                                <div class="col-md-6">
                                    <label for="project_start" class="form-label">Start Date</label>
                                    <input type="datetime-local" class="form-control o-input" id="project_start" name="project_start"
                                           value="<?= $project['start_at'] ? date('Y-m-d\TH:i', strtotime($project['start_at'])) : '' ?>">
                                </div>
                                <div class="col-md-6">
                                    <label for="project_end" class="form-label">End Date</label>
                                    <input type="datetime-local" class="form-control o-input" id="project_end" name="project_end"
                                           value="<?= $project['end_at'] ? date('Y-m-d\TH:i', strtotime($project['end_at'])) : '' ?>">
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <label for="project_description" class="form-label">Description</label>
                        <textarea class="form-control o-input" id="project_description" name="project_description" 
                                  rows="5"><?= htmlspecialchars($project['description'] ?? '') ?></textarea>
                    </div>
                    
                    <div class="d-flex justify-content-between">
                        <a href="view_project.php?id=<?= $projectId ?>" class="btn btn-outline-secondary">Cancel</a>
                        <button type="submit" class="btn btn-primary">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Bootstrap Icons -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">

<style>
    /* Custom styles for the edit project page */
    .o-input:focus {
        box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25);
        border-color: #86b7fe;
    }
    
    .o-card {
        transition: all 0.3s ease;
    }
    
    textarea.o-input {
        resize: vertical;
        min-height: 120px;
    }
    
    /* Responsive adjustments */
    @media (max-width: 767.98px) {
        .row.g-3 > .col-md-6 + .col-md-6 {
            margin-top: 1rem;
        }
    }
</style>

<script>
// Form validation
(function() {
    'use strict';
    
    // Fetch all forms we want to apply validation to
    var forms = document.querySelectorAll('.needs-validation');
    
    // Loop over them and prevent submission
    Array.prototype.slice.call(forms).forEach(function(form) {
        form.addEventListener('submit', function(event) {
            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
            }
            form.classList.add('was-validated');
        }, false);
    });
})();
</script>

<?php include 'layout_footer.php'; ?>