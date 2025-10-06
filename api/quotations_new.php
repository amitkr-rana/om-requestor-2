<?php
require_once '../includes/functions.php';

requireLogin();

header('Content-Type: application/json');

// Allow both GET and POST requests
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'])) {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$action = $_SERVER['REQUEST_METHOD'] === 'GET' ? ($_GET['action'] ?? '') : ($_POST['action'] ?? '');

switch ($action) {
    case 'create':
        createQuotation();
        break;
    case 'update':
        updateQuotation();
        break;
    case 'update_status':
        updateQuotationStatus();
        break;
    case 'approve':
        approveQuotation();
        break;
    case 'reject':
        rejectQuotation();
        break;
    case 'assign_technician':
        assignTechnician();
        break;
    case 'start_repair':
        startRepair();
        break;
    case 'complete_repair':
        completeRepair();
        break;
    case 'generate_bill':
        generateBill();
        break;
    case 'record_payment':
        recordPayment();
        break;
    case 'allocate_inventory':
        allocateInventory();
        break;
    case 'consume_inventory':
        consumeInventory();
        break;
    case 'get_history':
        handleGetQuotationHistory();
        break;
    case 'bulk_update_status':
        bulkUpdateQuotationStatus();
        break;
    case 'get':
        getQuotation();
        break;
    case 'resend_rejected_quotation':
        resendRejectedQuotation();
        break;
    default:
        http_response_code(400);
        echo json_encode(['error' => 'Invalid action']);
}

function createQuotation() {
    global $db;

    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid security token']);
        return;
    }

    // Validate user permissions
    if (!in_array($_SESSION['role'], ['admin', 'requestor'])) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }

    // Extract and validate input
    $customer_name = sanitize($_POST['customer_name'] ?? '');
    $customer_email = sanitize($_POST['customer_email'] ?? '');
    $customer_phone = sanitize($_POST['customer_phone'] ?? '');
    $vehicle_registration = sanitize($_POST['vehicle_registration'] ?? '');
    $vehicle_make_model = sanitize($_POST['vehicle_make_model'] ?? '');
    $problem_description = sanitize($_POST['problem_description'] ?? '');
    $priority = sanitize($_POST['priority'] ?? 'low');

    // Validation
    if (empty($customer_name)) {
        http_response_code(400);
        echo json_encode(['error' => 'Customer name is required']);
        return;
    }

    if (empty($vehicle_registration)) {
        http_response_code(400);
        echo json_encode(['error' => 'Vehicle registration is required']);
        return;
    }

    if (empty($problem_description)) {
        http_response_code(400);
        echo json_encode(['error' => 'Problem description is required']);
        return;
    }

    if (strlen($problem_description) < 10) {
        http_response_code(400);
        echo json_encode(['error' => 'Please provide a detailed problem description (minimum 10 characters)']);
        return;
    }

    try {
        $db->beginTransaction();

        // Generate quotation number
        $quotation_number = generateQuotationNumber($_SESSION['organization_id']);

        // Create quotation
        $result = $db->query(
            "INSERT INTO quotations_new
            (quotation_number, organization_id, customer_name, customer_email, customer_phone,
             vehicle_registration, vehicle_make_model, problem_description, priority,
             status, created_by, total_amount)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, 0.00)",
            [
                $quotation_number,
                $_SESSION['organization_id'],
                $customer_name,
                $customer_email,
                $customer_phone,
                $vehicle_registration,
                $vehicle_make_model,
                $problem_description,
                $priority,
                $_SESSION['user_id']
            ]
        );

        if (!$result) {
            throw new Exception('Failed to create quotation');
        }

        $quotation_id = $db->lastInsertId();

        // Log the creation
        logQuotationHistory($quotation_id, $_SESSION['user_id'], 'created', null, null, 'Quotation created');
        logStatusChange($quotation_id, null, 'pending', $_SESSION['user_id'], 'Initial quotation created');
        logUserActivity($_SESSION['user_id'], 'quotation_created', 'quotation', $quotation_id,
                       "Created quotation $quotation_number for $customer_name");

        $db->commit();

        echo json_encode([
            'success' => true,
            'message' => 'Quotation created successfully',
            'quotation_id' => $quotation_id,
            'quotation_number' => $quotation_number
        ]);

    } catch (Exception $e) {
        $db->rollback();
        http_response_code(500);
        echo json_encode(['error' => 'Failed to create quotation: ' . $e->getMessage()]);
    }
}

function updateQuotation() {
    global $db;

    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid security token']);
        return;
    }

    $quotation_id = (int)($_POST['quotation_id'] ?? 0);

    if ($quotation_id <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid quotation ID']);
        return;
    }

    // Get existing quotation
    $quotation = $db->fetch(
        "SELECT * FROM quotations_new WHERE id = ? AND organization_id = ?",
        [$quotation_id, $_SESSION['organization_id']]
    );

    if (!$quotation) {
        http_response_code(404);
        echo json_encode(['error' => 'Quotation not found']);
        return;
    }

    // Check if user can edit
    if ($_SESSION['role'] !== 'admin' && $quotation['created_by'] != $_SESSION['user_id']) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }

    // Don't allow editing if already approved/completed/billed
    if (in_array($quotation['status'], ['approved', 'repair_complete', 'bill_generated', 'paid'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Cannot edit quotation in current status']);
        return;
    }

    try {
        $db->beginTransaction();

        // Build update query dynamically
        $updates = [];
        $params = [];
        $changes = [];

        $fields_to_update = [
            'customer_name', 'customer_email', 'customer_phone',
            'vehicle_registration', 'vehicle_make_model', 'problem_description',
            'work_description', 'service_notes', 'priority', 'total_amount',
            'base_service_charge', 'parts_total', 'subtotal', 'tax_rate',
            'tax_amount', 'estimated_completion_date'
        ];

        foreach ($fields_to_update as $field) {
            if (isset($_POST[$field])) {
                $new_value = $field === 'total_amount' || $field === 'base_service_charge' ||
                           $field === 'parts_total' || $field === 'subtotal' || $field === 'tax_amount'
                           ? (float)$_POST[$field] : sanitize($_POST[$field]);

                if ($quotation[$field] !== $new_value) {
                    $updates[] = "`$field` = ?";
                    $params[] = $new_value;
                    $changes[] = [
                        'field' => $field,
                        'old_value' => $quotation[$field],
                        'new_value' => $new_value
                    ];
                }
            }
        }

        if (!empty($updates)) {
            $sql = "UPDATE quotations_new SET " . implode(', ', $updates) . " WHERE id = ?";
            $params[] = $quotation_id;

            $result = $db->query($sql, $params);

            if (!$result) {
                throw new Exception('Failed to update quotation');
            }

            // Log each change
            foreach ($changes as $change) {
                logQuotationHistory($quotation_id, $_SESSION['user_id'], 'updated',
                                 $change['field'], $change['old_value'], $change['new_value']);
            }

            logUserActivity($_SESSION['user_id'], 'quotation_updated', 'quotation', $quotation_id,
                           "Updated quotation {$quotation['quotation_number']}");
        }

        $db->commit();

        echo json_encode([
            'success' => true,
            'message' => 'Quotation updated successfully',
            'changes_count' => count($changes)
        ]);

    } catch (Exception $e) {
        $db->rollback();
        http_response_code(500);
        echo json_encode(['error' => 'Failed to update quotation: ' . $e->getMessage()]);
    }
}

function updateQuotationStatus() {
    global $db;

    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid security token']);
        return;
    }

    $quotation_id = (int)($_POST['quotation_id'] ?? 0);
    $new_status = sanitize($_POST['status'] ?? '');
    $notes = sanitize($_POST['notes'] ?? '');
    $rejection_reason = sanitize($_POST['rejection_reason'] ?? '');

    if ($quotation_id <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid quotation ID']);
        return;
    }

    $valid_statuses = ['pending', 'sent', 'approved', 'rejected', 'repair_in_progress',
                      'repair_complete', 'bill_generated', 'paid', 'cancelled'];

    if (!in_array($new_status, $valid_statuses)) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid status']);
        return;
    }

    // Validate rejection reason if rejecting
    if ($new_status === 'rejected' && empty($rejection_reason)) {
        http_response_code(400);
        echo json_encode(['error' => 'Rejection reason is required']);
        return;
    }

    // Get current quotation
    $quotation = $db->fetch(
        "SELECT * FROM quotations_new WHERE id = ? AND organization_id = ?",
        [$quotation_id, $_SESSION['organization_id']]
    );

    if (!$quotation) {
        http_response_code(404);
        echo json_encode(['error' => 'Quotation not found']);
        return;
    }

    if ($quotation['status'] === $new_status) {
        echo json_encode(['success' => true, 'message' => 'Status already up to date']);
        return;
    }

    try {
        $db->beginTransaction();

        $old_status = $quotation['status'];

        // Update status and timestamp
        $timestamp_field = null;
        $timestamp_value = 'CURRENT_TIMESTAMP';

        switch ($new_status) {
            case 'sent':
                $timestamp_field = 'sent_at';
                break;
            case 'approved':
                $timestamp_field = 'approved_at';
                break;
            case 'rejected':
                $timestamp_field = 'rejected_at';
                break;
            case 'repair_in_progress':
                $timestamp_field = 'repair_started_at';
                break;
            case 'repair_complete':
                $timestamp_field = 'repair_completed_at';
                break;
            case 'bill_generated':
                $timestamp_field = 'bill_generated_at';
                break;
            case 'paid':
                $timestamp_field = 'paid_at';
                break;
        }

        $sql = "UPDATE quotations_new SET status = ?";
        $params = [$new_status];

        if ($timestamp_field) {
            $sql .= ", $timestamp_field = CURRENT_TIMESTAMP";
        }

        // Store rejection reason if rejecting
        if ($new_status === 'rejected') {
            $sql .= ", rejection_reason = ?, approved_by = ?";
            $params[] = $rejection_reason;
            $params[] = $_SESSION['user_id'];
        }

        $sql .= " WHERE id = ?";
        $params[] = $quotation_id;

        $result = $db->query($sql, $params);

        if (!$result) {
            throw new Exception('Failed to update quotation status');
        }

        // Log the status change (use rejection_reason as notes for rejected status)
        $log_notes = $new_status === 'rejected' ? $rejection_reason : $notes;
        logStatusChange($quotation_id, $old_status, $new_status, $_SESSION['user_id'], $log_notes);
        logQuotationHistory($quotation_id, $_SESSION['user_id'], 'status_changed', 'status',
                          $old_status, $new_status);
        logUserActivity($_SESSION['user_id'], 'status_changed', 'quotation', $quotation_id,
                       "Changed status from $old_status to $new_status");

        $db->commit();

        echo json_encode([
            'success' => true,
            'message' => 'Status updated successfully',
            'old_status' => $old_status,
            'new_status' => $new_status
        ]);

    } catch (Exception $e) {
        $db->rollback();
        http_response_code(500);
        echo json_encode(['error' => 'Failed to update status: ' . $e->getMessage()]);
    }
}

function approveQuotation() {
    global $db;

    if (!in_array($_SESSION['role'], ['admin', 'approver'])) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }

    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid security token']);
        return;
    }

    $quotation_id = (int)($_POST['quotation_id'] ?? 0);
    $approval_notes = sanitize($_POST['approval_notes'] ?? '');

    if ($quotation_id <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid quotation ID']);
        return;
    }

    try {
        $db->beginTransaction();

        $result = $db->query(
            "UPDATE quotations_new
             SET status = 'approved', approved_by = ?, approved_at = CURRENT_TIMESTAMP,
                 approval_notes = ?
             WHERE id = ? AND organization_id = ? AND status = 'sent'",
            [$_SESSION['user_id'], $approval_notes, $quotation_id, $_SESSION['organization_id']]
        );

        if ($db->rowCount("SELECT 1", []) === 0) {
            throw new Exception('Quotation not found or not in correct status for approval');
        }

        logStatusChange($quotation_id, 'sent', 'approved', $_SESSION['user_id'], $approval_notes);
        logQuotationHistory($quotation_id, $_SESSION['user_id'], 'approved', null, null, $approval_notes);
        logUserActivity($_SESSION['user_id'], 'quotation_approved', 'quotation', $quotation_id,
                       'Approved quotation');

        $db->commit();

        echo json_encode([
            'success' => true,
            'message' => 'Quotation approved successfully'
        ]);

    } catch (Exception $e) {
        $db->rollback();
        http_response_code(500);
        echo json_encode(['error' => 'Failed to approve quotation: ' . $e->getMessage()]);
    }
}

function rejectQuotation() {
    global $db;

    if (!in_array($_SESSION['role'], ['admin', 'approver'])) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }

    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid security token']);
        return;
    }

    $quotation_id = (int)($_POST['quotation_id'] ?? 0);
    $rejection_reason = sanitize($_POST['rejection_reason'] ?? '');

    if ($quotation_id <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid quotation ID']);
        return;
    }

    if (empty($rejection_reason)) {
        http_response_code(400);
        echo json_encode(['error' => 'Rejection reason is required']);
        return;
    }

    try {
        $db->beginTransaction();

        $result = $db->query(
            "UPDATE quotations_new
             SET status = 'rejected', approved_by = ?, rejected_at = CURRENT_TIMESTAMP,
                 rejection_reason = ?
             WHERE id = ? AND organization_id = ? AND status = 'sent'",
            [$_SESSION['user_id'], $rejection_reason, $quotation_id, $_SESSION['organization_id']]
        );

        if ($db->rowCount("SELECT 1", []) === 0) {
            throw new Exception('Quotation not found or not in correct status for rejection');
        }

        logStatusChange($quotation_id, 'sent', 'rejected', $_SESSION['user_id'], $rejection_reason);
        logQuotationHistory($quotation_id, $_SESSION['user_id'], 'rejected', null, null, $rejection_reason);
        logUserActivity($_SESSION['user_id'], 'quotation_rejected', 'quotation', $quotation_id,
                       'Rejected quotation');

        $db->commit();

        echo json_encode([
            'success' => true,
            'message' => 'Quotation rejected successfully'
        ]);

    } catch (Exception $e) {
        $db->rollback();
        http_response_code(500);
        echo json_encode(['error' => 'Failed to reject quotation: ' . $e->getMessage()]);
    }
}

// Helper functions

function assignTechnician() {
    global $db;

    if ($_SESSION['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }

    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid security token']);
        return;
    }

    $quotation_id = (int)($_POST['quotation_id'] ?? 0);
    $technician_id = (int)($_POST['technician_id'] ?? 0);

    if ($quotation_id <= 0 || $technician_id <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid quotation or technician ID']);
        return;
    }

    try {
        $db->beginTransaction();

        $result = $db->query(
            "UPDATE quotations_new SET assigned_to = ? WHERE id = ? AND organization_id = ?",
            [$technician_id, $quotation_id, $_SESSION['organization_id']]
        );

        if ($db->rowCount("SELECT 1", []) === 0) {
            throw new Exception('Quotation not found');
        }

        $technician = $db->fetch("SELECT full_name FROM users_new WHERE id = ?", [$technician_id]);

        logQuotationHistory($quotation_id, $_SESSION['user_id'], 'technician_assigned', 'assigned_to', null, $technician['full_name']);
        logUserActivity($_SESSION['user_id'], 'technician_assigned', 'quotation', $quotation_id,
                       "Assigned technician: {$technician['full_name']}");

        $db->commit();

        echo json_encode([
            'success' => true,
            'message' => 'Technician assigned successfully'
        ]);

    } catch (Exception $e) {
        $db->rollback();
        http_response_code(500);
        echo json_encode(['error' => 'Failed to assign technician: ' . $e->getMessage()]);
    }
}

function startRepair() {
    global $db;

    if (!in_array($_SESSION['role'], ['admin'])) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }

    $quotation_id = (int)($_POST['quotation_id'] ?? 0);

    try {
        $db->beginTransaction();

        $result = $db->query(
            "UPDATE quotations_new SET status = 'repair_in_progress', repair_started_at = CURRENT_TIMESTAMP
             WHERE id = ? AND organization_id = ? AND status = 'approved'",
            [$quotation_id, $_SESSION['organization_id']]
        );

        if ($db->rowCount("SELECT 1", []) === 0) {
            throw new Exception('Quotation not found or not in approved status');
        }

        logStatusChange($quotation_id, 'approved', 'repair_in_progress', $_SESSION['user_id'], 'Repair work started');
        logQuotationHistory($quotation_id, $_SESSION['user_id'], 'status_changed', 'status', 'approved', 'repair_in_progress');

        $db->commit();

        echo json_encode(['success' => true, 'message' => 'Repair work started']);

    } catch (Exception $e) {
        $db->rollback();
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

function completeRepair() {
    global $db;

    if (!in_array($_SESSION['role'], ['admin'])) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }

    $quotation_id = (int)($_POST['quotation_id'] ?? 0);

    try {
        $db->beginTransaction();

        $result = $db->query(
            "UPDATE quotations_new SET status = 'repair_complete', repair_completed_at = CURRENT_TIMESTAMP, actual_completion_date = CURDATE()
             WHERE id = ? AND organization_id = ? AND status = 'repair_in_progress'",
            [$quotation_id, $_SESSION['organization_id']]
        );

        if ($db->rowCount("SELECT 1", []) === 0) {
            throw new Exception('Quotation not found or not in repair status');
        }

        logStatusChange($quotation_id, 'repair_in_progress', 'repair_complete', $_SESSION['user_id'], 'Repair work completed');
        logQuotationHistory($quotation_id, $_SESSION['user_id'], 'status_changed', 'status', 'repair_in_progress', 'repair_complete');

        $db->commit();

        echo json_encode(['success' => true, 'message' => 'Repair work completed']);

    } catch (Exception $e) {
        $db->rollback();
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

function generateBill() {
    global $db;

    if (!in_array($_SESSION['role'], ['admin'])) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }

    $quotation_id = (int)($_POST['quotation_id'] ?? 0);

    try {
        $db->beginTransaction();

        $result = $db->query(
            "UPDATE quotations_new SET status = 'bill_generated', bill_generated_at = CURRENT_TIMESTAMP
             WHERE id = ? AND organization_id = ? AND status = 'repair_complete'",
            [$quotation_id, $_SESSION['organization_id']]
        );

        if ($db->rowCount("SELECT 1", []) === 0) {
            throw new Exception('Quotation not found or not ready for billing');
        }

        logStatusChange($quotation_id, 'repair_complete', 'bill_generated', $_SESSION['user_id'], 'Bill generated');
        logQuotationHistory($quotation_id, $_SESSION['user_id'], 'status_changed', 'status', 'repair_complete', 'bill_generated');

        $db->commit();

        echo json_encode(['success' => true, 'message' => 'Bill generated successfully']);

    } catch (Exception $e) {
        $db->rollback();
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

function recordPayment() {
    global $db;

    if (!in_array($_SESSION['role'], ['admin'])) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }

    $quotation_id = (int)($_POST['quotation_id'] ?? 0);

    try {
        $db->beginTransaction();

        $result = $db->query(
            "UPDATE quotations_new SET status = 'paid', paid_at = CURRENT_TIMESTAMP
             WHERE id = ? AND organization_id = ? AND status = 'bill_generated'",
            [$quotation_id, $_SESSION['organization_id']]
        );

        if ($db->rowCount("SELECT 1", []) === 0) {
            throw new Exception('Quotation not found or not ready for payment');
        }

        logStatusChange($quotation_id, 'bill_generated', 'paid', $_SESSION['user_id'], 'Payment recorded');
        logQuotationHistory($quotation_id, $_SESSION['user_id'], 'status_changed', 'status', 'bill_generated', 'paid');

        $db->commit();

        echo json_encode(['success' => true, 'message' => 'Payment recorded successfully']);

    } catch (Exception $e) {
        $db->rollback();
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

function allocateInventory() {
    global $db;

    http_response_code(501);
    echo json_encode(['error' => 'Inventory allocation not yet implemented']);
}

function consumeInventory() {
    global $db;

    http_response_code(501);
    echo json_encode(['error' => 'Inventory consumption not yet implemented']);
}

function handleGetQuotationHistory() {
    global $db;

    $quotation_id = (int)($_POST['quotation_id'] ?? 0);

    if ($quotation_id <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid quotation ID']);
        return;
    }

    // Verify access to quotation
    $quotation = $db->fetch(
        "SELECT * FROM quotations_new WHERE id = ? AND organization_id = ?",
        [$quotation_id, $_SESSION['organization_id']]
    );

    if (!$quotation) {
        http_response_code(404);
        echo json_encode(['error' => 'Quotation not found']);
        return;
    }

    $history = $db->fetchAll(
        "SELECT qh.*, u.full_name as changed_by_name
         FROM quotation_history qh
         JOIN users_new u ON qh.changed_by = u.id
         WHERE qh.quotation_id = ?
         ORDER BY qh.created_at DESC",
        [$quotation_id]
    );

    $status_log = $db->fetchAll(
        "SELECT qsl.*, u.full_name as changed_by_name
         FROM quotation_status_log qsl
         JOIN users_new u ON qsl.changed_by = u.id
         WHERE qsl.quotation_id = ?
         ORDER BY qsl.created_at DESC",
        [$quotation_id]
    );

    echo json_encode([
        'success' => true,
        'history' => $history,
        'status_log' => $status_log
    ]);
}

function bulkUpdateQuotationStatus() {
    global $db;

    if (!in_array($_SESSION['role'], ['admin', 'approver'])) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }

    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid security token']);
        return;
    }

    $quotation_ids_json = $_POST['quotation_ids'] ?? '';
    $new_status = sanitize($_POST['status'] ?? '');
    $rejection_reason = sanitize($_POST['rejection_reason'] ?? '');
    $notes = sanitize($_POST['notes'] ?? '');

    // Validation
    $quotation_ids = json_decode($quotation_ids_json, true);
    if (!is_array($quotation_ids) || empty($quotation_ids)) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid quotation IDs']);
        return;
    }

    $valid_statuses = ['pending', 'sent', 'approved', 'rejected', 'repair_in_progress',
                      'repair_complete', 'bill_generated', 'paid', 'cancelled'];

    if (!in_array($new_status, $valid_statuses)) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid status']);
        return;
    }

    // Validate rejection reason if rejecting
    if ($new_status === 'rejected' && empty($rejection_reason)) {
        http_response_code(400);
        echo json_encode(['error' => 'Rejection reason is required']);
        return;
    }

    // Sanitize quotation IDs
    $quotation_ids = array_map('intval', $quotation_ids);
    $quotation_ids = array_filter($quotation_ids, fn($id) => $id > 0);

    if (empty($quotation_ids)) {
        http_response_code(400);
        echo json_encode(['error' => 'No valid quotation IDs provided']);
        return;
    }

    try {
        $db->beginTransaction();

        $processedCount = 0;
        $errors = [];

        foreach ($quotation_ids as $quotation_id) {
            // Get current quotation
            $quotation = $db->fetch(
                "SELECT * FROM quotations_new WHERE id = ? AND organization_id = ?",
                [$quotation_id, $_SESSION['organization_id']]
            );

            if (!$quotation) {
                $errors[] = "Quotation ID $quotation_id not found";
                continue;
            }

            if ($quotation['status'] === $new_status) {
                continue; // Skip if already in desired status
            }

            $old_status = $quotation['status'];

            // Determine timestamp field
            $timestamp_field = null;
            switch ($new_status) {
                case 'sent':
                    $timestamp_field = 'sent_at';
                    break;
                case 'approved':
                    $timestamp_field = 'approved_at';
                    break;
                case 'rejected':
                    $timestamp_field = 'rejected_at';
                    break;
                case 'repair_in_progress':
                    $timestamp_field = 'repair_started_at';
                    break;
                case 'repair_complete':
                    $timestamp_field = 'repair_completed_at';
                    break;
                case 'bill_generated':
                    $timestamp_field = 'bill_generated_at';
                    break;
                case 'paid':
                    $timestamp_field = 'paid_at';
                    break;
            }

            // Build update query
            $sql = "UPDATE quotations_new SET status = ?";
            $params = [$new_status];

            if ($timestamp_field) {
                $sql .= ", $timestamp_field = CURRENT_TIMESTAMP";
            }

            // Store rejection reason if rejecting
            if ($new_status === 'rejected') {
                $sql .= ", rejection_reason = ?, approved_by = ?";
                $params[] = $rejection_reason;
                $params[] = $_SESSION['user_id'];
            }

            $sql .= " WHERE id = ?";
            $params[] = $quotation_id;

            $result = $db->query($sql, $params);

            if ($result) {
                // Log the status change
                $log_notes = $new_status === 'rejected' ? $rejection_reason : $notes;
                logStatusChange($quotation_id, $old_status, $new_status, $_SESSION['user_id'], $log_notes);
                logQuotationHistory($quotation_id, $_SESSION['user_id'], 'status_changed', 'status',
                                  $old_status, $new_status);
                logUserActivity($_SESSION['user_id'], 'status_changed', 'quotation', $quotation_id,
                               "Bulk changed status from $old_status to $new_status");

                $processedCount++;
            }
        }

        $db->commit();

        $message = "Successfully processed $processedCount quotation(s)";
        if (!empty($errors)) {
            $message .= ". Errors: " . implode(', ', $errors);
        }

        echo json_encode([
            'success' => true,
            'message' => $message,
            'processed_count' => $processedCount
        ]);

    } catch (Exception $e) {
        $db->rollback();
        http_response_code(500);
        echo json_encode(['error' => 'Failed to process bulk update: ' . $e->getMessage()]);
    }
}

function getQuotation() {
    global $db;

    $quotation_id = (int)($_GET['id'] ?? 0);

    if ($quotation_id <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid quotation ID']);
        return;
    }

    // Get quotation
    $quotation = $db->fetch(
        "SELECT * FROM quotations_new WHERE id = ? AND organization_id = ?",
        [$quotation_id, $_SESSION['organization_id']]
    );

    if (!$quotation) {
        http_response_code(404);
        echo json_encode(['error' => 'Quotation not found']);
        return;
    }

    echo json_encode([
        'success' => true,
        'quotation' => $quotation
    ]);
}

function resendRejectedQuotation() {
    global $db;

    // Only admins can resend rejected quotations
    if ($_SESSION['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied. Only admins can resend rejected quotations.']);
        return;
    }

    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid security token']);
        return;
    }

    $quotation_id = (int)($_POST['quotation_id'] ?? 0);

    if ($quotation_id <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid quotation ID']);
        return;
    }

    // Get existing quotation
    $quotation = $db->fetch(
        "SELECT * FROM quotations_new WHERE id = ? AND organization_id = ?",
        [$quotation_id, $_SESSION['organization_id']]
    );

    if (!$quotation) {
        http_response_code(404);
        echo json_encode(['error' => 'Quotation not found']);
        return;
    }

    // Verify quotation is in rejected status
    if ($quotation['status'] !== 'rejected') {
        http_response_code(400);
        echo json_encode(['error' => 'Only rejected quotations can be resent']);
        return;
    }

    try {
        $db->beginTransaction();

        // Store original rejection reason for history
        $original_rejection_reason = $quotation['rejection_reason'];

        // Build update query dynamically
        $updates = [];
        $params = [];
        $changes = [];

        $fields_to_update = [
            'customer_name', 'customer_email', 'customer_phone',
            'vehicle_registration', 'vehicle_make_model', 'problem_description',
            'work_description', 'service_notes', 'priority', 'total_amount',
            'base_service_charge', 'parts_total', 'subtotal', 'tax_rate',
            'tax_amount', 'estimated_completion_date'
        ];

        foreach ($fields_to_update as $field) {
            if (isset($_POST[$field])) {
                $new_value = in_array($field, ['total_amount', 'base_service_charge', 'parts_total', 'subtotal', 'tax_rate', 'tax_amount'])
                           ? (float)$_POST[$field] : sanitize($_POST[$field]);

                if ($quotation[$field] !== $new_value) {
                    $updates[] = "`$field` = ?";
                    $params[] = $new_value;
                    $changes[] = [
                        'field' => $field,
                        'old_value' => $quotation[$field],
                        'new_value' => $new_value
                    ];
                }
            }
        }

        // Always update status to 'sent' and clear rejection data
        $updates[] = "status = 'sent'";
        $updates[] = "sent_at = CURRENT_TIMESTAMP";
        $updates[] = "rejected_at = NULL";
        $updates[] = "rejection_reason = NULL";
        $updates[] = "approved_by = NULL";

        if (empty($updates)) {
            // No changes, but still resending
            $sql = "UPDATE quotations_new SET status = 'sent', sent_at = CURRENT_TIMESTAMP, rejected_at = NULL, rejection_reason = NULL, approved_by = NULL WHERE id = ?";
            $params = [$quotation_id];
        } else {
            $sql = "UPDATE quotations_new SET " . implode(", ", $updates) . " WHERE id = ?";
            $params[] = $quotation_id;
        }

        $result = $db->query($sql, $params);

        if (!$result) {
            throw new Exception('Failed to update quotation');
        }

        // Log field changes
        foreach ($changes as $change) {
            logQuotationHistory($quotation_id, $_SESSION['user_id'], 'updated', $change['field'],
                              $change['old_value'], $change['new_value']);
        }

        // Log the resend with original rejection reason in notes
        $resend_notes = "Quotation revised and resent after rejection. Original rejection reason: " . $original_rejection_reason;
        logStatusChange($quotation_id, 'rejected', 'sent', $_SESSION['user_id'], $resend_notes);
        logUserActivity($_SESSION['user_id'], 'quotation_resent', 'quotation', $quotation_id,
                       "Resent rejected quotation after revisions");

        $db->commit();

        echo json_encode([
            'success' => true,
            'message' => 'Quotation updated and resent for approval successfully'
        ]);

    } catch (Exception $e) {
        $db->rollback();
        http_response_code(500);
        echo json_encode(['error' => 'Failed to resend quotation: ' . $e->getMessage()]);
    }
}
?>
