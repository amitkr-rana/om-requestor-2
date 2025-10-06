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
    echo json_encode(['success' => false, 'error' => 'Database connection failed']);
    exit;
}

// Auth check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    ob_end_clean();
    header('Content-Type: application/json');
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Access denied']);
    exit;
}

// Clear any buffered output and set JSON header
ob_end_clean();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

$action = $_POST['action'] ?? '';

switch ($action) {
    case 'switch_organization':
        switchOrganization();
        break;
    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
        exit;
}

function switchOrganization() {
    global $db;

    // Simple CSRF check - verify token exists (basic implementation)
    if (empty($_POST['csrf_token'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid security token']);
        exit;
    }

    $organization_id = (int)($_POST['organization_id'] ?? 0);

    if ($organization_id <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid organization ID']);
        exit;
    }

    // Prevent switching to Om Engineers (ID = 15)
    if ($organization_id === 15) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Cannot switch to Om Engineers organization']);
        exit;
    }

    // Validate organization exists (exclude Om Engineers)
    $organization = $db->fetch("SELECT id, name FROM organizations_new WHERE id = ? AND id != 15", [$organization_id]);
    if (!$organization) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Organization not found or not accessible']);
        exit;
    }

    // Update session
    $_SESSION['organization_id'] = $organization_id;
    $_SESSION['organization_name'] = $organization['name'];

    http_response_code(200);
    echo json_encode([
        'success' => true,
        'message' => "Switched to {$organization['name']}",
        'organization_id' => $organization_id,
        'organization_name' => $organization['name']
    ]);
    exit;
}
