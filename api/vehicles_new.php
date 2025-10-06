<?php
require_once '../includes/functions.php';

requireLogin();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = $_GET['action'] ?? '';
    if ($action === 'get') {
        getVehicle();
        exit;
    } elseif ($action === 'list') {
        listVehicles();
        exit;
    } elseif ($action === 'search') {
        searchVehicles();
        exit;
    }
} else if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$action = $_POST['action'] ?? '';

switch ($action) {
    case 'create':
        createVehicle();
        break;
    case 'update':
        updateVehicle();
        break;
    case 'delete':
        deleteVehicle();
        break;
    case 'toggle_status':
        toggleVehicleStatus();
        break;
    default:
        http_response_code(400);
        echo json_encode(['error' => 'Invalid action']);
}

function listVehicles() {
    global $db;

    $page = (int)($_GET['page'] ?? 1);
    $limit = (int)($_GET['limit'] ?? 10);
    $search = sanitize($_GET['search'] ?? '');
    $offset = ($page - 1) * $limit;

    // Build search conditions
    $conditions = ['v.organization_id = ?'];
    $params = [$_SESSION['organization_id']];

    if ($search) {
        $conditions[] = "(v.registration_number LIKE ? OR v.make_model LIKE ? OR v.owner_name LIKE ?)";
        $searchTerm = "%{$search}%";
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
    }

    $whereClause = 'WHERE ' . implode(' AND ', $conditions);

    // Get total count
    $totalResult = $db->fetch(
        "SELECT COUNT(*) as count FROM vehicles_new v {$whereClause}",
        $params
    );
    $total = $totalResult ? $totalResult['count'] : 0;

    // Get vehicles with pagination
    $vehicles = $db->fetchAll(
        "SELECT v.*, u.full_name as created_by_name, o.name as organization_name
         FROM vehicles_new v
         JOIN users_new u ON v.created_by = u.id
         JOIN organizations_new o ON v.organization_id = o.id
         {$whereClause}
         ORDER BY v.updated_at DESC
         LIMIT {$limit} OFFSET {$offset}",
        $params
    ) ?: [];

    echo json_encode([
        'success' => true,
        'vehicles' => $vehicles,
        'pagination' => [
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'pages' => ceil($total / $limit)
        ]
    ]);
}

function searchVehicles() {
    global $db;

    $query = sanitize($_GET['q'] ?? '');
    $limit = (int)($_GET['limit'] ?? 10);

    if (empty($query)) {
        echo json_encode(['success' => true, 'vehicles' => []]);
        return;
    }

    $vehicles = $db->fetchAll(
        "SELECT id, registration_number, make_model, year, color, owner_name
         FROM vehicles_new
         WHERE organization_id = ? AND is_active = 1
         AND (registration_number LIKE ? OR make_model LIKE ? OR owner_name LIKE ?)
         ORDER BY registration_number
         LIMIT {$limit}",
        [
            $_SESSION['organization_id'],
            "%{$query}%",
            "%{$query}%",
            "%{$query}%"
        ]
    ) ?: [];

    echo json_encode([
        'success' => true,
        'vehicles' => $vehicles
    ]);
}

function getVehicle() {
    global $db;

    $vehicle_id = (int)($_GET['id'] ?? 0);

    if ($vehicle_id <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid vehicle ID']);
        return;
    }

    $vehicle = $db->fetch(
        "SELECT v.*, u.full_name as created_by_name
         FROM vehicles_new v
         JOIN users_new u ON v.created_by = u.id
         WHERE v.id = ? AND v.organization_id = ?",
        [$vehicle_id, $_SESSION['organization_id']]
    );

    if (!$vehicle) {
        http_response_code(404);
        echo json_encode(['error' => 'Vehicle not found']);
        return;
    }

    echo json_encode([
        'success' => true,
        'vehicle' => $vehicle
    ]);
}

function createVehicle() {
    global $db;

    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid security token']);
        return;
    }

    $registration_number = strtoupper(sanitize($_POST['registration_number'] ?? ''));
    $make_model = sanitize($_POST['make_model'] ?? '');
    $year = (int)($_POST['year'] ?? 0);
    $color = sanitize($_POST['color'] ?? '');
    $chassis_number = sanitize($_POST['chassis_number'] ?? '');
    $engine_number = sanitize($_POST['engine_number'] ?? '');
    $owner_name = sanitize($_POST['owner_name'] ?? '');
    $owner_phone = sanitize($_POST['owner_phone'] ?? '');

    // Validation
    if (empty($registration_number)) {
        http_response_code(400);
        echo json_encode(['error' => 'Registration number is required']);
        return;
    }

    if (!validateRegistrationNumber($registration_number)) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid registration number format (e.g., DL01AB1234)']);
        return;
    }

    // Check if registration number already exists in organization
    $existingVehicle = $db->fetch(
        "SELECT id FROM vehicles_new WHERE registration_number = ? AND organization_id = ?",
        [$registration_number, $_SESSION['organization_id']]
    );

    if ($existingVehicle) {
        http_response_code(400);
        echo json_encode(['error' => 'Vehicle with this registration number already exists in your organization']);
        return;
    }

    // Create vehicle
    $result = $db->query(
        "INSERT INTO vehicles_new (organization_id, registration_number, make_model, year, color, chassis_number, engine_number, owner_name, owner_phone, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
        [
            $_SESSION['organization_id'],
            $registration_number,
            $make_model,
            $year > 0 ? $year : null,
            $color,
            $chassis_number,
            $engine_number,
            $owner_name,
            $owner_phone,
            $_SESSION['user_id']
        ]
    );

    if ($result) {
        $vehicle_id = $db->lastInsertId();

        // Log activity
        logUserActivity($_SESSION['user_id'], 'vehicle_created', 'vehicle', $vehicle_id,
            "Created vehicle {$registration_number}");

        echo json_encode([
            'success' => true,
            'message' => 'Vehicle added successfully',
            'vehicle_id' => $vehicle_id
        ]);
    } else {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to add vehicle']);
    }
}

function updateVehicle() {
    global $db;

    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid security token']);
        return;
    }

    $vehicle_id = (int)($_POST['vehicle_id'] ?? 0);
    $registration_number = strtoupper(sanitize($_POST['registration_number'] ?? ''));
    $make_model = sanitize($_POST['make_model'] ?? '');
    $year = (int)($_POST['year'] ?? 0);
    $color = sanitize($_POST['color'] ?? '');
    $chassis_number = sanitize($_POST['chassis_number'] ?? '');
    $engine_number = sanitize($_POST['engine_number'] ?? '');
    $owner_name = sanitize($_POST['owner_name'] ?? '');
    $owner_phone = sanitize($_POST['owner_phone'] ?? '');

    if ($vehicle_id <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid vehicle ID']);
        return;
    }

    // Validation
    if (empty($registration_number)) {
        http_response_code(400);
        echo json_encode(['error' => 'Registration number is required']);
        return;
    }

    if (!validateRegistrationNumber($registration_number)) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid registration number format (e.g., DL01AB1234)']);
        return;
    }

    // Get current vehicle and check permissions
    $currentVehicle = $db->fetch(
        "SELECT * FROM vehicles_new WHERE id = ? AND organization_id = ?",
        [$vehicle_id, $_SESSION['organization_id']]
    );

    if (!$currentVehicle) {
        http_response_code(404);
        echo json_encode(['error' => 'Vehicle not found']);
        return;
    }

    // Check if new registration number already exists (excluding current vehicle)
    $existingVehicle = $db->fetch(
        "SELECT id FROM vehicles_new WHERE registration_number = ? AND organization_id = ? AND id != ?",
        [$registration_number, $_SESSION['organization_id'], $vehicle_id]
    );

    if ($existingVehicle) {
        http_response_code(400);
        echo json_encode(['error' => 'Vehicle with this registration number already exists in your organization']);
        return;
    }

    // Update vehicle
    $result = $db->query(
        "UPDATE vehicles_new
         SET registration_number = ?, make_model = ?, year = ?, color = ?,
             chassis_number = ?, engine_number = ?, owner_name = ?, owner_phone = ?
         WHERE id = ? AND organization_id = ?",
        [
            $registration_number,
            $make_model,
            $year > 0 ? $year : null,
            $color,
            $chassis_number,
            $engine_number,
            $owner_name,
            $owner_phone,
            $vehicle_id,
            $_SESSION['organization_id']
        ]
    );

    if ($result) {
        // Log activity
        logUserActivity($_SESSION['user_id'], 'vehicle_updated', 'vehicle', $vehicle_id,
            "Updated vehicle {$registration_number}");

        echo json_encode([
            'success' => true,
            'message' => 'Vehicle updated successfully'
        ]);
    } else {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to update vehicle']);
    }
}

function deleteVehicle() {
    global $db;

    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid security token']);
        return;
    }

    $vehicle_id = (int)($_POST['vehicle_id'] ?? 0);

    if ($vehicle_id <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid vehicle ID']);
        return;
    }

    // Check if vehicle exists and belongs to organization
    $vehicle = $db->fetch(
        "SELECT * FROM vehicles_new WHERE id = ? AND organization_id = ?",
        [$vehicle_id, $_SESSION['organization_id']]
    );

    if (!$vehicle) {
        http_response_code(404);
        echo json_encode(['error' => 'Vehicle not found']);
        return;
    }

    // Check if vehicle is used in any quotations
    $hasQuotations = $db->fetch(
        "SELECT COUNT(*) as count FROM quotations_new
         WHERE vehicle_registration = ? AND organization_id = ?",
        [$vehicle['registration_number'], $_SESSION['organization_id']]
    )['count'] > 0;

    if ($hasQuotations) {
        http_response_code(400);
        echo json_encode(['error' => 'Cannot delete vehicle that has been used in quotations. You can deactivate it instead.']);
        return;
    }

    // Delete vehicle
    $result = $db->query(
        "DELETE FROM vehicles_new WHERE id = ? AND organization_id = ?",
        [$vehicle_id, $_SESSION['organization_id']]
    );

    if ($result) {
        // Log activity
        logUserActivity($_SESSION['user_id'], 'vehicle_deleted', 'vehicle', $vehicle_id,
            "Deleted vehicle {$vehicle['registration_number']}");

        echo json_encode([
            'success' => true,
            'message' => 'Vehicle deleted successfully'
        ]);
    } else {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to delete vehicle']);
    }
}
function toggleVehicleStatus() {
    global $db;

    // Validate CSRF token
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid CSRF token']);
        return;
    }

    $vehicle_id = (int)($_POST['vehicle_id'] ?? 0);

    if ($vehicle_id <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid vehicle ID']);
        return;
    }

    // Check if vehicle exists and belongs to organization
    $vehicle = $db->fetch(
        "SELECT * FROM vehicles_new WHERE id = ? AND organization_id = ?",
        [$vehicle_id, $_SESSION['organization_id']]
    );

    if (!$vehicle) {
        http_response_code(404);
        echo json_encode(['error' => 'Vehicle not found']);
        return;
    }

    // Toggle the is_active status
    $newStatus = $vehicle['is_active'] ? 0 : 1;

    $result = $db->query(
        "UPDATE vehicles_new SET is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND organization_id = ?",
        [$newStatus, $vehicle_id, $_SESSION['organization_id']]
    );

    if ($result) {
        // Log activity
        $statusText = $newStatus ? 'activated' : 'deactivated';
        logUserActivity($_SESSION['user_id'], 'vehicle_status_changed', 'vehicle', $vehicle_id,
            "Vehicle {$vehicle['registration_number']} {$statusText}");

        // Get updated vehicle data
        $updatedVehicle = $db->fetch(
            "SELECT * FROM vehicles_new WHERE id = ? AND organization_id = ?",
            [$vehicle_id, $_SESSION['organization_id']]
        );

        echo json_encode([
            'success' => true,
            'message' => "Vehicle {$statusText} successfully",
            'vehicle' => $updatedVehicle
        ]);
    } else {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to update vehicle status']);
    }
}
?>