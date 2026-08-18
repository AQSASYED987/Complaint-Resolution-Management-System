<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    die("Access denied");
}

$currentLocationId = (int)($_SESSION['location_id'] ?? 0);
if ($currentLocationId <= 0) {
    die("Location not set");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['csv_file'])) {
    $file = $_FILES['csv_file'];
    
    if ($file['error'] !== UPLOAD_ERR_OK) {
        header("Location: users.php?import_error=Upload failed");
        exit;
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if ($ext !== 'csv') {
        header("Location: users.php?import_error=Only CSV files are allowed");
        exit;
    }

    $handle = fopen($file['tmp_name'], 'r');
    if ($handle === false) {
        header("Location: users.php?import_error=Could not read file");
        exit;
    }

    $successCount = 0;
    $failCount = 0;
    $errors = [];
    $rowNum = 0;

    // Ensure table exists
    $conn->query("CREATE TABLE IF NOT EXISTS user_subdepartments (user_id INT, subdept_id INT, PRIMARY KEY(user_id, subdept_id))");

    while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
        $rowNum++;
        
        // Skip header if it looks like a header
        if ($rowNum === 1) {
            // Remove BOM if present
            $firstCell = $data[0];
            $bom = pack('H*','EFBBBF');
            $firstCell = preg_replace("/^$bom/", '', $firstCell);
            
            // Simple check: if the first column is 'username' (case-insensitive)
            if (strtolower(trim($firstCell)) === 'username') {
                continue;
            }
        }

        // Expected format: username, email, password, role, department_id, sub_department_id, location_id
        // We need at least username, email, password
        if (count($data) < 3) {
            $failCount++;
            continue; // Not enough columns
        }

        $username = trim($data[0]);
        $email = trim($data[1]);
        $password = trim($data[2]);
        $role = isset($data[3]) ? trim($data[3]) : 'staff';
        $deptId = isset($data[4]) ? (int)$data[4] : 0;
        $subDeptId = isset($data[5]) ? (int)$data[5] : 0;
        $locationId = $currentLocationId;

        if (empty($username) || empty($email) || empty($password)) {
            $failCount++;
            continue;
        }

        // Check if email or username exists
        $check = $conn->prepare("SELECT id FROM login_crd WHERE email = ? OR username = ?");
        $check->bind_param("ss", $email, $username);
        $check->execute();
        $check->store_result();
        
        if ($check->num_rows > 0) {
            $failCount++;
            // User exists
        } else {
            // Insert
            $stmt = $conn->prepare("INSERT INTO login_crd (username, email, password, role, location_id, department_id) VALUES (?, ?, ?, ?, ?, ?)");
            // Note: In a real app, password should be hashed. The current codebase seems to use plain text based on previous reads (e.g. login.php might verify plain text or hash). 
            // Checking users.php insert: `VALUES (?, ?, ?, ?, ?)` with direct password.
            // So I will insert direct password.
            
            $dId = $deptId > 0 ? $deptId : null;
            $stmt->bind_param("ssssii", $username, $email, $password, $role, $locationId, $dId);
            
            if ($stmt->execute()) {
                $newUserId = $stmt->insert_id;
                $successCount++;

                if ($subDeptId > 0) {
                    $sStmt = $conn->prepare("INSERT INTO user_subdepartments (user_id, subdept_id, location_id) VALUES (?, ?, ?)");
                    $sStmt->bind_param("iii", $newUserId, $subDeptId, $locationId);
                    $sStmt->execute();
                }
            } else {
                $failCount++;
            }
        }
        $check->close();
    }

    fclose($handle);
    header("Location: users.php?import_success=1&imported=$successCount&failed=$failCount");
    exit;
} else {
    header("Location: users.php");
    exit;
}
?>
