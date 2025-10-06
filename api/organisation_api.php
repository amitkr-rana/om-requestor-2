<?php
// CRITICAL: Disable display_errors for API endpoints BEFORE any includes
ini_set('display_errors', '0');
error_reporting(0);

// Start output buffering FIRST - before any includes
ob_start();

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include required files
try {
    require_once '../includes/database.php';
} catch (Exception $e) {
    ob_end_clean();
    header('Content-Type: application/json');
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit;
}

// Auth check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    ob_end_clean();
    header('Content-Type: application/json');
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access denied']);
    exit;
}

// Clear any buffered output and set JSON header
ob_end_clean();
header('Content-Type: application/json');

// Sanitize function
function sanitize($data) {
    return htmlspecialchars(strip_tags(trim($data)));
}

// Activity logging function
function logActivity($userId, $orgId, $action, $entityType, $entityId, $description) {
    global $db;
    try {
        $db->query(
            "INSERT INTO user_activity_log (user_id, organization_id, action, entity_type, entity_id, description, ip_address)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$userId, $orgId, $action, $entityType, $entityId, $description, $_SERVER['REMOTE_ADDR'] ?? null]
        );
    } catch (Exception $e) {
        // Log activity failure should not stop the main operation
        error_log("Failed to log activity: " . $e->getMessage());
    }
}

$action = sanitize($_GET['action'] ?? '');

try {
    switch ($action) {
        case 'create':
            createOrganisation();
            break;
        case 'update':
            updateOrganisation();
            break;
        case 'delete':
            deleteOrganisation();
            break;
        default:
            throw new Exception('Invalid action');
    }
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
    exit;
}

function createOrganisation() {
    global $db;

    $name = sanitize($_POST['name'] ?? '');
    $email = sanitize($_POST['email'] ?? '');
    $phone = sanitize($_POST['phone'] ?? '');
    $gstin = sanitize($_POST['gstin'] ?? '');
    $address = sanitize($_POST['address'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if (empty($name)) {
        throw new Exception('Organisation name is required');
    }

    // Check if organisation name already exists
    $existing = $db->fetch("SELECT id FROM organizations_new WHERE name = ?", [$name]);
    if ($existing) {
        throw new Exception('Organisation with this name already exists');
    }

    $result = $db->query(
        "INSERT INTO organizations_new (name, email, phone, gstin, address, is_active) VALUES (?, ?, ?, ?, ?, ?)",
        [$name, $email, $phone, $gstin, $address, $is_active]
    );

    if ($result) {
        // Log activity
        logActivity(
            $_SESSION['user_id'],
            $_SESSION['organization_id'],
            'create_organization',
            'organization',
            $db->lastInsertId(),
            "Created organization: {$name}"
        );

        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => 'Organisation created successfully'
        ]);
        exit;
    } else {
        throw new Exception('Failed to create organisation');
    }
}

function updateOrganisation() {
    global $db;

    $org_id = (int)($_POST['org_id'] ?? 0);
    $name = sanitize($_POST['name'] ?? '');
    $email = sanitize($_POST['email'] ?? '');
    $phone = sanitize($_POST['phone'] ?? '');
    $gstin = sanitize($_POST['gstin'] ?? '');
    $address = sanitize($_POST['address'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if (empty($org_id)) {
        throw new Exception('Organisation ID is required');
    }

    if (empty($name)) {
        throw new Exception('Organisation name is required');
    }

    // Prevent editing Om Engineers organisation
    if ($org_id == 15) {
        throw new Exception('Cannot edit Om Engineers organisation');
    }

    // Check if organisation name already exists for other orgs
    $existing = $db->fetch("SELECT id FROM organizations_new WHERE name = ? AND id != ?", [$name, $org_id]);
    if ($existing) {
        throw new Exception('Organisation with this name already exists');
    }

    $result = $db->query(
        "UPDATE organizations_new SET name = ?, email = ?, phone = ?, gstin = ?, address = ?, is_active = ? WHERE id = ?",
        [$name, $email, $phone, $gstin, $address, $is_active, $org_id]
    );

    if ($result !== false) {
        // Log activity
        logActivity(
            $_SESSION['user_id'],
            $_SESSION['organization_id'],
            'update_organization',
            'organization',
            $org_id,
            "Updated organization: {$name}"
        );

        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => 'Organisation updated successfully'
        ]);
        exit;
    } else {
        throw new Exception('Failed to update organisation');
    }
}

function deleteOrganisation() {
    global $db;

    $org_id = (int)($_GET['id'] ?? 0);

    if (empty($org_id)) {
        throw new Exception('Organisation ID is required');
    }

    // Prevent deleting Om Engineers organisation
    if ($org_id == 15) {
        throw new Exception('Cannot delete Om Engineers organisation');
    }

    // Get organisation name for logging
    $org = $db->fetch("SELECT name FROM organizations_new WHERE id = ?", [$org_id]);
    if (!$org) {
        throw new Exception('Organisation not found');
    }

    // The CASCADE DELETE foreign keys will automatically delete all related data
    $result = $db->query("DELETE FROM organizations_new WHERE id = ?", [$org_id]);

    if ($result) {
        // Log activity
        logActivity(
            $_SESSION['user_id'],
            $_SESSION['organization_id'],
            'delete_organization',
            'organization',
            $org_id,
            "Deleted organization: {$org['name']}"
        );

        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => 'Organisation and all related data deleted successfully'
        ]);
        exit;
    } else {
        throw new Exception('Failed to delete organisation');
    }
}
