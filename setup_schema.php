<?php
// RUN THIS ONCE to add missing columns
include 'db.php';

// Check and add missing columns
$conn->query("ALTER TABLE tickets ADD COLUMN IF NOT EXISTS sub_department VARCHAR(255) NULL AFTER department");
$conn->query("ALTER TABLE tickets ADD COLUMN IF NOT EXISTS ticket_type VARCHAR(50) DEFAULT 'Incident' AFTER priority");
$conn->query("ALTER TABLE tickets ADD COLUMN IF NOT EXISTS created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP");
$conn->query("ALTER TABLE ticket_replies ADD COLUMN IF NOT EXISTS created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP");
$conn->query("ALTER TABLE notifications ADD COLUMN IF NOT EXISTS created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP");

echo "Schema updated successfully!";