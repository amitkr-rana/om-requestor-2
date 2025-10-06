<?php
require_once '../includes/functions.php';

// Allow both admin and requestor access, but restrict specific actions
requireLogin();

// Catch any output that shouldn't be there
ob_start();

header('Content-Type: application/json');

// Allow GET requests for view_request, view_quotation_pdf, and view_complete_quotation actions (for iframe embedding)
$action = $_POST['action'] ?? $_GET['action'] ?? '';

$allowedGetActions = ['view_request', 'view_quotation_pdf', 'view_complete_quotation'];
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !in_array($action, $allowedGetActions)) {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

switch ($action) {
    case 'create':
        createDetailedQuotation();
        break;
    case 'create_standalone':
        createStandaloneQuotation();
        break;
    case 'send_to_requestor':
        sendQuotationToRequestor();
        break;
    case 'preview':
        previewQuotation();
        break;
    case 'preview_requestor':
        previewRequestorQuotation();
        break;
    case 'view_request':
        viewRequestQuotation();
        break;
    case 'view_quotation_pdf':
        viewQuotationPDF();
        break;
    case 'view_complete_quotation':
        viewCompleteQuotation();
        break;
    case 'update':
        updateQuotation();
        break;
    case 'update_and_resend':
        updateAndResendQuotation();
        break;
    default:
        http_response_code(400);
        echo json_encode(['error' => 'Invalid action']);
}

function createDetailedQuotation() {
    global $db;

    // Only admins can create detailed quotations
    if ($_SESSION['role'] !== 'admin') {
        ob_clean();
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }

    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        ob_clean();
        http_response_code(400);
        echo json_encode(['error' => 'Invalid security token']);
        return;
    }


    $request_id = (int)($_POST['request_id'] ?? 0);
    $base_service_charge = (float)($_POST['base_service_charge'] ?? 0);
    $subtotal = (float)($_POST['subtotal'] ?? 0);
    $sgst_rate = (float)($_POST['sgst_rate'] ?? 9.00);
    $cgst_rate = (float)($_POST['cgst_rate'] ?? 9.00);
    $sgst_amount = (float)($_POST['sgst_amount'] ?? 0);
    $cgst_amount = (float)($_POST['cgst_amount'] ?? 0);
    $total_amount = (float)($_POST['total_amount'] ?? 0);
    $items = $_POST['items'] ?? [];

    // Validation
    if ($request_id <= 0) {
        ob_clean();
        http_response_code(400);
        echo json_encode(['error' => 'Invalid request ID']);
        return;
    }

    if ($base_service_charge <= 0) {
        ob_clean();
        http_response_code(400);
        echo json_encode(['error' => 'Base service charge must be greater than zero']);
        return;
    }


    // Check if quotation exists and is pending
    try {
        $request = $db->fetch(
            "SELECT q.*, u.full_name as requestor_name, q.organization_id, o.name as organization_name
             FROM quotations_new q
             JOIN users_new u ON q.created_by = u.id
             JOIN organizations_new o ON q.organization_id = o.id
             WHERE q.id = ? AND q.status = 'pending'",
            [$request_id]
        );

        if (!$request) {
            ob_clean();
            http_response_code(404);
            echo json_encode(['error' => 'Quotation not found or already processed']);
            return;
        }
    } catch (Exception $e) {
        ob_clean();
        http_response_code(500);
        echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
        return;
    }

    // Organization filtering
    if ($_SESSION['organization_id'] != 15 && $request['organization_id'] != $_SESSION['organization_id']) {
        ob_clean();
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }

    // Check if quotation is already priced (has pricing details)
    if ($request['total_amount'] > 0) {
        ob_clean();
        http_response_code(400);
        echo json_encode(['error' => 'Quotation already has pricing details']);
        return;
    }

    try {
        // Start transaction
        $db->beginTransaction();

        // Generate quotation number
        $quotation_number = generateRequestBasedQuotationNumber($request_id);

        // Check if new columns exist, if not, use basic quotation creation
        $columns = $db->fetchAll("DESCRIBE quotations_new");
        $columnNames = $columns ? array_column($columns, 'Field') : [];
        $hasNewColumns = in_array('quotation_number', $columnNames) && in_array('base_service_charge', $columnNames);

        // Generate quotation number if it doesn't exist
        if (empty($request['quotation_number'])) {
            // Extract first 3 letters of organization name
            $orgPrefix = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $request['organization_name']), 0, 3));
            $currentYear = date('Y');

            // Get or create sequence for this organization and year
            $sequence = $db->fetch(
                "SELECT last_number FROM quotation_sequence WHERE organization_id = ? AND year = ?",
                [$request['organization_id'], $currentYear]
            );

            if (!$sequence) {
                // Create new sequence for the organization and year
                $db->query(
                    "INSERT INTO quotation_sequence (organization_id, year, last_number) VALUES (?, ?, 1)",
                    [$request['organization_id'], $currentYear]
                );
                $nextNumber = 1;
            } else {
                $nextNumber = $sequence['last_number'] + 1;
                // Update sequence
                $db->query(
                    "UPDATE quotation_sequence SET last_number = ? WHERE organization_id = ? AND year = ?",
                    [$nextNumber, $request['organization_id'], $currentYear]
                );
            }

            $quotationNumber = $orgPrefix . '-' . $currentYear . '-' . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);

            // Update the quotation with the generated number
            $db->query(
                "UPDATE quotations_new SET quotation_number = ? WHERE id = ?",
                [$quotationNumber, $request_id]
            );
        }

        if ($hasNewColumns) {
            // Update existing quotation with pricing details
            $result = $db->query(
                "UPDATE quotations_new
                 SET base_service_charge = ?, parts_total = ?, subtotal = ?,
                     tax_rate = ?, tax_amount = ?, total_amount = ?, status = 'sent',
                     sent_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
                 WHERE id = ?",
                [
                    $base_service_charge,
                    ($subtotal - $base_service_charge), // parts_total
                    $subtotal,
                    ($sgst_rate + $cgst_rate), // tax_rate
                    ($sgst_amount + $cgst_amount), // tax_amount
                    $total_amount,
                    $request_id
                ]
            );
        } else {
            // Fall back to basic quotation update (old schema)
            $result = $db->query(
                "UPDATE quotations_new
                 SET total_amount = ?, status = 'sent', sent_at = CURRENT_TIMESTAMP
                 WHERE id = ?",
                [$total_amount, $request_id]
            );
        }

        if (!$result) {
            throw new Exception('Failed to update quotation');
        }

        $quotation_id = $request_id;

        // Process inventory stock deduction and insert quotation items
        if (!empty($items) && $hasNewColumns) {
            // Check if quotation_items table exists
            $tables = $db->fetchAll("SHOW TABLES LIKE 'quotation_items_new'");
            if (!empty($tables)) {
                // First pass: Validate stock for all inventory items
                $stockValidationErrors = [];
                foreach ($items as $item) {
                    $item_type = sanitize($item['type'] ?? '');
                    $inventory_item_id = (int)($item['inventory_item_id'] ?? 0);
                    $quantity = (float)($item['quantity'] ?? 1);

                    if (($item_type === 'parts' || $item_type === 'part') && $inventory_item_id > 0) {
                        $inventoryItem = $db->fetch(
                            "SELECT id, name, current_stock FROM inventory
                             WHERE id = ? AND organization_id = ? AND is_active = 1",
                            [$inventory_item_id, $_SESSION['organization_id']]
                        );

                        if (!$inventoryItem) {
                            $stockValidationErrors[] = "Inventory item not found: {$item['description']}";
                        } elseif ($inventoryItem['current_stock'] < $quantity) {
                            $stockValidationErrors[] = "Insufficient stock for {$inventoryItem['name']}. Available: {$inventoryItem['current_stock']}, Requested: {$quantity}";
                        }
                    }
                }

                // If there are stock validation errors, throw exception
                if (!empty($stockValidationErrors)) {
                    throw new Exception('Stock validation failed: ' . implode('; ', $stockValidationErrors));
                }

                // Second pass: Insert quotation items and deduct stock
                foreach ($items as $item) {
                    $item_type = sanitize($item['type'] ?? '');
                    $description = sanitize($item['description'] ?? '');
                    $quantity = (float)($item['quantity'] ?? 1);
                    $rate = (float)($item['rate'] ?? 0);
                    $amount = (float)($item['amount'] ?? 0);
                    $inventory_item_id = (int)($item['inventory_item_id'] ?? 0);

                    if (!empty($description) && $rate > 0) {
                        // Map old item types to new schema
                        $mappedItemType = ($item_type === 'base_service') ? 'service' :
                                         (($item_type === 'parts') ? 'part' : 'misc');

                        // Insert quotation item with inventory_item_id if available
                        if ($inventory_item_id > 0) {
                            $db->query(
                                "INSERT INTO quotation_items_new (quotation_id, inventory_item_id, item_type, description, quantity, rate, amount)
                                 VALUES (?, ?, ?, ?, ?, ?, ?)",
                                [$quotation_id, $inventory_item_id, $mappedItemType, $description, $quantity, $rate, $amount]
                            );
                        } else {
                            $db->query(
                                "INSERT INTO quotation_items_new (quotation_id, item_type, description, quantity, rate, amount)
                                 VALUES (?, ?, ?, ?, ?, ?)",
                                [$quotation_id, $mappedItemType, $description, $quantity, $rate, $amount]
                            );
                        }

                        // Deduct stock for inventory items
                        if (($item_type === 'parts' || $item_type === 'part') && $inventory_item_id > 0) {
                            $result = $db->query(
                                "UPDATE inventory
                                 SET current_stock = current_stock - ?, updated_at = NOW()
                                 WHERE id = ? AND organization_id = ?",
                                [$quantity, $inventory_item_id, $_SESSION['organization_id']]
                            );

                            if (!$result) {
                                throw new Exception("Failed to update stock for item: {$description}");
                            }
                        }
                    }
                }
            }
        }

        // Log the status change to history
        logStatusChange($quotation_id, 'pending', 'sent', $_SESSION['user_id'], 'Quotation sent for approval');
        logQuotationHistory($quotation_id, $_SESSION['user_id'], 'status_changed', 'status', 'pending', 'sent');
        logUserActivity($_SESSION['user_id'], 'status_changed', 'quotation', $quotation_id, "Sent quotation for approval");

        // Commit transaction
        $db->commit();

        // Clean any unexpected output before JSON response
        $unexpectedOutput = ob_get_clean();
        if (!empty($unexpectedOutput)) {
            error_log("Unexpected output in quotation_creator.php: " . $unexpectedOutput);
        }

        echo json_encode([
            'success' => true,
            'message' => 'Quotation created successfully',
            'quotation_id' => $quotation_id,
            'quotation_number' => $hasNewColumns ? $quotation_number : 'QT-' . $quotation_id,
            'redirect' => 'admin_new.php',
        ]);

    } catch (Exception $e) {
        $db->rollback();

        // Clean any unexpected output before JSON response
        $unexpectedOutput = ob_get_clean();
        if (!empty($unexpectedOutput)) {
            error_log("Unexpected output in quotation_creator.php error: " . $unexpectedOutput);
        }

        http_response_code(500);
        echo json_encode(['error' => 'Failed to create quotation: ' . $e->getMessage()]);
    }
}

function createStandaloneQuotation() {
    global $db;

    // Only admins can create standalone quotations
    if ($_SESSION['role'] !== 'admin') {
        ob_clean();
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }

    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        ob_clean();
        http_response_code(400);
        echo json_encode(['error' => 'Invalid security token']);
        return;
    }

    $request_id = sanitize($_POST['request_id'] ?? ''); // This will be the generated WALK-YYYY-NNNN ID
    $vehicle_registration = sanitize($_POST['vehicle_registration'] ?? '');
    $customer_name = sanitize($_POST['customer_name'] ?? '');
    $customer_email = sanitize($_POST['customer_email'] ?? '');
    $customer_phone = sanitize($_POST['customer_phone'] ?? '');
    $problem_description = sanitize($_POST['problem_description'] ?? '');
    $base_service_charge = (float)($_POST['base_service_charge'] ?? 0);
    $subtotal = (float)($_POST['subtotal'] ?? 0);
    $sgst_rate = (float)($_POST['sgst_rate'] ?? 9.00);
    $cgst_rate = (float)($_POST['cgst_rate'] ?? 9.00);
    $sgst_amount = (float)($_POST['sgst_amount'] ?? 0);
    $cgst_amount = (float)($_POST['cgst_amount'] ?? 0);
    $total_amount = (float)($_POST['total_amount'] ?? 0);
    $items = $_POST['items'] ?? [];

    // Validation
    if (empty($request_id)) {
        ob_clean();
        http_response_code(400);
        echo json_encode(['error' => 'Invalid request ID']);
        return;
    }

    if (empty($vehicle_registration)) {
        ob_clean();
        http_response_code(400);
        echo json_encode(['error' => 'Vehicle registration is required']);
        return;
    }

    if (empty($customer_name)) {
        ob_clean();
        http_response_code(400);
        echo json_encode(['error' => 'Customer name is required']);
        return;
    }

    if (empty($problem_description)) {
        ob_clean();
        http_response_code(400);
        echo json_encode(['error' => 'Problem description is required']);
        return;
    }

    if ($base_service_charge <= 0) {
        ob_clean();
        http_response_code(400);
        echo json_encode(['error' => 'Base service charge must be greater than zero']);
        return;
    }


    try {
        // Start transaction
        $db->beginTransaction();

        // Check if quotations_new table exists
        $tables = $db->fetchAll("SHOW TABLES LIKE 'quotations_new'");
        if (empty($tables)) {
            throw new Exception('Database schema not updated. quotations_new table not found.');
        }

        // Use the quotation ID as the quotation number (D-YEAR-NUMBER format)
        $quotation_number = $request_id;

        // Create quotation directly in quotations_new with customer data
        $result = $db->query(
                "INSERT INTO quotations_new
                 (quotation_number, organization_id, customer_name, customer_email, customer_phone,
                  vehicle_registration, problem_description, base_service_charge, subtotal,
                  tax_rate, tax_amount, total_amount, status, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'sent', ?, NOW())",
                [
                    $quotation_number,
                    $_SESSION['organization_id'],
                    $customer_name,
                    $customer_email,
                    $customer_phone,
                    $vehicle_registration,
                    $problem_description,
                    $base_service_charge,
                    $subtotal,
                    ($sgst_rate + $cgst_rate), // Total tax rate
                    ($sgst_amount + $cgst_amount), // Total tax amount
                    $total_amount,
                    $_SESSION['user_id']
                ]
            );

        if (!$result) {
            throw new Exception('Failed to create quotation');
        }

        $quotation_id = $db->lastInsertId();

        // Process inventory stock deduction and insert quotation items
        if (!empty($items)) {
            $tables = $db->fetchAll("SHOW TABLES LIKE 'quotation_items_new'");
            if (!empty($tables)) {
                // First pass: Validate stock for all inventory items
                $stockValidationErrors = [];
                foreach ($items as $item) {
                    $item_type = sanitize($item['type'] ?? '');
                    $inventory_item_id = (int)($item['inventory_item_id'] ?? 0);
                    $quantity = (float)($item['quantity'] ?? 1);

                    if (($item_type === 'parts' || $item_type === 'part') && $inventory_item_id > 0) {
                        $inventoryItem = $db->fetch(
                            "SELECT id, name, current_stock FROM inventory
                             WHERE id = ? AND organization_id = ? AND is_active = 1",
                            [$inventory_item_id, $_SESSION['organization_id']]
                        );

                        if (!$inventoryItem) {
                            $stockValidationErrors[] = "Inventory item not found: {$item['description']}";
                        } elseif ($inventoryItem['current_stock'] < $quantity) {
                            $stockValidationErrors[] = "Insufficient stock for {$inventoryItem['name']}. Available: {$inventoryItem['current_stock']}, Requested: {$quantity}";
                        }
                    }
                }

                // If there are stock validation errors, throw exception
                if (!empty($stockValidationErrors)) {
                    throw new Exception('Stock validation failed: ' . implode('; ', $stockValidationErrors));
                }

                // Second pass: Insert quotation items and deduct stock
                foreach ($items as $item) {
                    $item_type = sanitize($item['type'] ?? '');
                    $description = sanitize($item['description'] ?? '');
                    $quantity = (float)($item['quantity'] ?? 1);
                    $rate = (float)($item['rate'] ?? 0);
                    $amount = (float)($item['amount'] ?? 0);
                    $inventory_item_id = (int)($item['inventory_item_id'] ?? 0);

                    if (!empty($description) && $rate > 0) {
                        // Map old item types to new schema
                        $mappedItemType = ($item_type === 'base_service') ? 'service' :
                                         (($item_type === 'parts') ? 'part' : 'misc');

                        // Insert quotation item with inventory_item_id if available
                        if ($inventory_item_id > 0) {
                            $db->query(
                                "INSERT INTO quotation_items_new (quotation_id, inventory_item_id, item_type, description, quantity, rate, amount)
                                 VALUES (?, ?, ?, ?, ?, ?, ?)",
                                [$quotation_id, $inventory_item_id, $mappedItemType, $description, $quantity, $rate, $amount]
                            );
                        } else {
                            $db->query(
                                "INSERT INTO quotation_items_new (quotation_id, item_type, description, quantity, rate, amount)
                                 VALUES (?, ?, ?, ?, ?, ?)",
                                [$quotation_id, $mappedItemType, $description, $quantity, $rate, $amount]
                            );
                        }

                        // Deduct stock for inventory items
                        if (($item_type === 'parts' || $item_type === 'part') && $inventory_item_id > 0) {
                            $result = $db->query(
                                "UPDATE inventory
                                 SET current_stock = current_stock - ?, updated_at = NOW()
                                 WHERE id = ? AND organization_id = ?",
                                [$quantity, $inventory_item_id, $_SESSION['organization_id']]
                            );

                            if (!$result) {
                                throw new Exception("Failed to update stock for item: {$description}");
                            }
                        }
                    }
                }
            }
        }

        // Log the status change to history (standalone quotations start directly in 'sent' status)
        logStatusChange($quotation_id, null, 'sent', $_SESSION['user_id'], 'Standalone quotation created and sent for approval');
        logQuotationHistory($quotation_id, $_SESSION['user_id'], 'created', null, null, null);
        logQuotationHistory($quotation_id, $_SESSION['user_id'], 'status_changed', 'status', null, 'sent');
        logUserActivity($_SESSION['user_id'], 'quotation_created', 'quotation', $quotation_id, "Created standalone quotation and sent for approval");

        // Commit transaction
        $db->commit();

        // Clean any unexpected output before JSON response
        $unexpectedOutput = ob_get_clean();
        if (!empty($unexpectedOutput)) {
            error_log("Unexpected output in standalone quotation creation: " . $unexpectedOutput);
        }

        echo json_encode([
            'success' => true,
            'message' => 'Standalone quotation created successfully',
            'quotation_id' => $quotation_id,
            'quotation_number' => $quotation_number,
            'redirect' => 'admin_new.php',
            'request_id' => $request_id
        ]);

    } catch (Exception $e) {
        $db->rollback();

        // Clean any unexpected output before JSON response
        $unexpectedOutput = ob_get_clean();
        if (!empty($unexpectedOutput)) {
            error_log("Unexpected output in standalone quotation error: " . $unexpectedOutput);
        }

        http_response_code(500);
        echo json_encode(['error' => 'Failed to create standalone quotation: ' . $e->getMessage()]);
    }
}

function sendQuotationToRequestor() {
    global $db;

    // Only admins can send quotations to requestors
    if ($_SESSION['role'] !== 'admin') {
        ob_clean();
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

    if ($quotation_id <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid quotation ID']);
        return;
    }

    // Get quotation details
    $quotation = $db->fetch(
        "SELECT q.*, u.full_name as requestor_name, u.email as requestor_email
         FROM quotations_new q
         JOIN users_new u ON q.created_by = u.id
         WHERE q.id = ? AND q.organization_id = ?",
        [$quotation_id, $_SESSION['organization_id']]
    );

    if (!$quotation) {
        http_response_code(404);
        echo json_encode(['error' => 'Quotation not found']);
        return;
    }

    // Update status to 'sent' and log the action
    try {
        $db->beginTransaction();

        $db->query(
            "UPDATE quotations_new SET status = 'sent', sent_at = CURRENT_TIMESTAMP WHERE id = ?",
            [$quotation_id]
        );

        // Log the status change
        logStatusChange($quotation_id, $quotation['status'], 'sent', $_SESSION['user_id'], 'Quotation sent for approval');
        logQuotationHistory($quotation_id, $_SESSION['user_id'], 'status_changed', 'status', $quotation['status'], 'sent');
        logUserActivity($_SESSION['user_id'], 'quotation_sent', 'quotation', $quotation_id, "Sent quotation for approval");

        $db->commit();
    } catch (Exception $e) {
        $db->rollback();
        http_response_code(500);
        echo json_encode(['error' => 'Failed to send quotation: ' . $e->getMessage()]);
        return;
    }

    echo json_encode([
        'success' => true,
        'message' => 'Quotation sent to requestor successfully',
        'requestor_email' => $quotation['requestor_email']
    ]);
}

function previewQuotation() {
    global $db;

    // Clean any existing output
    ob_clean();

    // Only admins can use regular quotation preview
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

    $is_standalone = ($_POST['quotation_type'] ?? '') === 'standalone';

    try {
        // Prepare quotation data for preview
        if ($is_standalone) {
            $quotationData = [
                'quotation_number' => sanitize($_POST['request_id'] ?? ''),
                'display_request_id' => sanitize($_POST['request_id'] ?? ''),
                'formatted_date' => date('d-m-Y'),
                'requestor_name' => sanitize($_POST['customer_name'] ?? ''),
                'requestor_email' => sanitize($_POST['customer_email'] ?? ''),
                'requestor_phone' => sanitize($_POST['customer_phone'] ?? ''),
                'registration_number' => sanitize($_POST['vehicle_registration'] ?? ''),
                'problem_description' => sanitize($_POST['problem_description'] ?? ''),
                'base_service_charge' => (float)($_POST['base_service_charge'] ?? 0),
                'subtotal' => (float)($_POST['subtotal'] ?? 0),
                'sgst_rate' => (float)($_POST['sgst_rate'] ?? 9.00),
                'cgst_rate' => (float)($_POST['cgst_rate'] ?? 9.00),
                'sgst_amount' => (float)($_POST['sgst_amount'] ?? 0),
                'cgst_amount' => (float)($_POST['cgst_amount'] ?? 0),
                'total_amount' => (float)($_POST['total_amount'] ?? 0)
            ];
        } else {
            $request_id = (int)($_POST['request_id'] ?? 0);
            if ($request_id <= 0) {
                http_response_code(400);
                echo json_encode(['error' => 'Invalid request ID']);
                return;
            }

            // Get quotation details with organization information
            $serviceRequest = $db->fetch(
                "SELECT q.*, u.full_name as requestor_name, u.email as requestor_email, u.phone as requestor_phone,
                        q.organization_id, o.name as organization_name
                 FROM quotations_new q
                 JOIN users_new u ON q.created_by = u.id
                 JOIN organizations_new o ON q.organization_id = o.id
                 WHERE q.id = ?",
                [$request_id]
            );

            if (!$serviceRequest) {
                http_response_code(404);
                echo json_encode(['error' => 'Quotation not found']);
                return;
            }

            // Organization filtering
            if ($_SESSION['organization_id'] != 15 && $serviceRequest['organization_id'] != $_SESSION['organization_id']) {
                http_response_code(403);
                echo json_encode(['error' => 'Access denied']);
                return;
            }

            // Generate organization-based quotation number if not exists
            $quotationNumber = $serviceRequest['quotation_number'];
            if (empty($quotationNumber)) {
                // Extract first 3 letters of organization name
                $orgPrefix = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $serviceRequest['organization_name']), 0, 3));
                $currentYear = date('Y');

                // For preview, use a temporary number format
                $quotationNumber = $orgPrefix . '-' . $currentYear . '-PREVIEW';
            }

            $quotationData = [
                'quotation_number' => $quotationNumber,
                'display_request_id' => $quotationNumber,
                'formatted_date' => date('d-m-Y'),
                'requestor_name' => $serviceRequest['requestor_name'],
                'requestor_email' => $serviceRequest['requestor_email'],
                'requestor_phone' => $serviceRequest['requestor_phone'],
                'registration_number' => $serviceRequest['vehicle_registration'],
                'problem_description' => $serviceRequest['problem_description'],
                'base_service_charge' => (float)($_POST['base_service_charge'] ?? 0),
                'subtotal' => (float)($_POST['subtotal'] ?? 0),
                'sgst_rate' => (float)($_POST['sgst_rate'] ?? 9.00),
                'cgst_rate' => (float)($_POST['cgst_rate'] ?? 9.00),
                'sgst_amount' => (float)($_POST['sgst_amount'] ?? 0),
                'cgst_amount' => (float)($_POST['cgst_amount'] ?? 0),
                'total_amount' => (float)($_POST['total_amount'] ?? 0)
            ];
        }

        // Validate required fields in logical order
        $errors = [];

        // 1. Customer name first (always required)
        if (empty($quotationData['requestor_name'])) {
            $errors[] = 'Customer name is required';
        }

        // 2. Problem description second (always required)
        if (empty($quotationData['problem_description'])) {
            $errors[] = 'Problem description is required';
        }

        // 3. Vehicle registration third (only for regular quotations)
        if (!$is_standalone && empty($quotationData['registration_number'])) {
            $errors[] = 'Vehicle registration is required';
        }

        // 4. Financial validations last
        if ($quotationData['base_service_charge'] <= 0) {
            $errors[] = 'Base service charge must be greater than zero';
        }

        if ($quotationData['total_amount'] <= 0) {
            $errors[] = 'Total amount must be greater than zero';
        }

        // Email is optional for standalone quotations (walk-in customers may not have email)

        if (!empty($errors)) {
            ob_clean();
            http_response_code(400);
            echo json_encode(['error' => implode(', ', $errors)]);
            return;
        }

        // Process items
        $items = [];
        $itemsData = $_POST['items'] ?? [];
        foreach ($itemsData as $item) {
            $description = sanitize($item['description'] ?? '');
            $item_type = sanitize($item['type'] ?? 'parts');
            $quantity = (float)($item['quantity'] ?? 1);
            $rate = (float)($item['rate'] ?? 0);
            $amount = (float)($item['amount'] ?? 0);

            if (!empty($description) && $rate > 0) {
                $items[] = [
                    'description' => $description,
                    'item_type' => $item_type,
                    'quantity' => $quantity,
                    'rate' => $rate,
                    'amount' => $amount
                ];
            }
        }

        // Get theme preference
        $theme = sanitize($_POST['theme'] ?? 'light');

        // Generate HTML preview using the same template as the PDF
        $html = generatePreviewHTML($quotationData, $items, $theme);

        // Set headers for HTML preview
        header('Content-Type: text/html; charset=UTF-8');
        echo $html;

    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to generate preview: ' . $e->getMessage()]);
    }
}

function generatePreviewHTML($quotation, $items, $theme = 'light', $showBanner = true) {
    ob_start();
    ?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Quotation Preview - <?php echo htmlspecialchars($quotation['quotation_number']); ?></title>
    <style>
        /* Hide scrollbar for all browsers */
        html, body {
            overflow-y: auto;
            scrollbar-width: none; /* Firefox */
            -ms-overflow-style: none; /* IE and Edge */
        }
        html::-webkit-scrollbar,
        body::-webkit-scrollbar {
            display: none; /* Chrome, Safari, Opera */
        }

        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 20px;
            color: <?php echo $theme === 'dark' ? '#e5e7eb' : '#333'; ?>;
            line-height: 1.6;
            background-color: <?php echo $theme === 'dark' ? '#1f2937' : '#f9fafb'; ?>;
        }
        .preview-container {
            max-width: 800px;
            margin: 0 auto;
            background: <?php echo $theme === 'dark' ? '#374151' : 'white'; ?>;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, <?php echo $theme === 'dark' ? '0.3' : '0.1'; ?>);
        }
        .letterhead {
            text-align: center;
            border-bottom: 3px solid #2563eb;
            padding-bottom: 20px;
            margin-bottom: 30px;
        }
        .company-name {
            font-size: 32px;
            font-weight: bold;
            color: #2563eb;
            margin: 0;
        }
        .company-tagline {
            font-size: 14px;
            color: <?php echo $theme === 'dark' ? '#e5e7eb' : '#6b7280'; ?>;
            margin: 5px 0;
        }
        .company-contact {
            font-size: 12px;
            color: <?php echo $theme === 'dark' ? '#e5e7eb' : '#4b5563'; ?>;
            margin: 10px 0;
        }
        .quotation-header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 30px;
        }
        .quotation-info, .customer-info {
            width: 48%;
        }
        .section-title {
            font-size: 16px;
            font-weight: bold;
            color: #2563eb;
            border-bottom: 2px solid #e5e7eb;
            padding-bottom: 5px;
            margin-bottom: 15px;
        }
        .info-row {
            margin-bottom: 8px;
        }
        .info-label {
            font-weight: bold;
            display: inline-block;
            width: 120px;
        }
        .service-description {
            background-color: <?php echo $theme === 'dark' ? '#4b5563' : '#f9fafb'; ?>;
            padding: 15px;
            border-left: 4px solid #2563eb;
            margin: 20px 0;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
        }
        .items-table th, .items-table td {
            border: 1px solid <?php echo $theme === 'dark' ? '#6b7280' : '#d1d5db'; ?>;
            padding: 12px;
            text-align: left;
        }
        .items-table th {
            background-color: <?php echo $theme === 'dark' ? '#6b7280' : '#f3f4f6'; ?>;
            font-weight: bold;
            color: <?php echo $theme === 'dark' ? '#f3f4f6' : '#374151'; ?>;
        }
        .items-table .text-right {
            text-align: right;
        }
        .base-service-row {
            background-color: <?php echo $theme === 'dark' ? '#1e40af' : '#eff6ff'; ?>;
        }
        .totals-section {
            width: 300px;
            margin-left: auto;
            margin-top: 20px;
        }
        .totals-table {
            width: 100%;
            border-collapse: collapse;
        }
        .totals-table td {
            padding: 8px 12px;
            border: 1px solid <?php echo $theme === 'dark' ? '#6b7280' : '#d1d5db'; ?>;
        }
        .totals-table .total-label {
            font-weight: bold;
            background-color: <?php echo $theme === 'dark' ? '#4b5563' : '#f9fafb'; ?>;
        }
        .totals-table .grand-total {
            background-color: #2563eb;
            color: white;
            font-weight: bold;
            font-size: 16px;
        }
        .terms-section {
            margin-top: 40px;
            padding-top: 20px;
            border-top: 1px solid <?php echo $theme === 'dark' ? '#6b7280' : '#e5e7eb'; ?>;
        }
        .terms-title {
            font-weight: bold;
            margin-bottom: 10px;
        }
        .terms-list {
            font-size: 12px;
            color: <?php echo $theme === 'dark' ? '#e5e7eb' : '#6b7280'; ?>;
            line-height: 1.8;
        }
        .footer {
            margin-top: 40px;
            text-align: center;
            font-size: 12px;
            color: <?php echo $theme === 'dark' ? '#e5e7eb' : '#6b7280'; ?>;
            border-top: 1px solid <?php echo $theme === 'dark' ? '#6b7280' : '#e5e7eb'; ?>;
            padding-top: 20px;
        }
        .preview-banner {
            background-color: <?php echo $theme === 'dark' ? '#92400e' : '#fef3c7'; ?>;
            border: 1px solid <?php echo $theme === 'dark' ? '#d97706' : '#f59e0b'; ?>;
            color: <?php echo $theme === 'dark' ? '#fef3c7' : '#92400e'; ?>;
            padding: 10px;
            text-align: center;
            font-weight: bold;
            margin-bottom: 20px;
            border-radius: 4px;
        }
        @media print {
            .preview-banner { display: none; }
            .preview-container {
                box-shadow: none;
                padding: 15px;
                max-width: none;
                background: white !important;
            }
            body {
                padding: 0;
                background: white !important;
                color: #333 !important;
            }
            .items-table th {
                background-color: #f3f4f6 !important;
                color: #374151 !important;
            }
            .service-description {
                background-color: #f9fafb !important;
            }
            .totals-table .total-label {
                background-color: #f9fafb !important;
            }
            .base-service-row {
                background-color: #eff6ff !important;
            }
        }
    </style>
</head>
<body>
    <div class="preview-container">
        <?php if ($showBanner): ?>
        <div class="preview-banner">
            QUOTATION PREVIEW - This has not been sent for approval.
        </div>
        <?php endif; ?>

        <!-- Letterhead -->
        <div class="letterhead">
            <h1 class="company-name">OM ENGINEERS</h1>
            <p class="company-tagline">Professional Vehicle Maintenance & Repair Services</p>
            <div class="company-contact">
                Email: contact@om-engineers.com | Phone: +91-XXXXXXXXXX | Address: [Your Address Here]
            </div>
        </div>

        <!-- Quotation Header -->
        <div class="quotation-header">
            <div class="quotation-info">
                <div class="section-title">Quotation Details</div>
                <div class="info-row">
                    <span class="info-label">Date:</span>
                    <span><?php echo $quotation['formatted_date']; ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Quotation ID:</span>
                    <span><?php echo htmlspecialchars($quotation['display_request_id']); ?></span>
                </div>
            </div>

            <div class="customer-info">
                <div class="section-title">Customer Information</div>
                <div class="info-row">
                    <span class="info-label">Name:</span>
                    <span><?php echo htmlspecialchars($quotation['requestor_name']); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Email:</span>
                    <span><?php echo htmlspecialchars($quotation['requestor_email'] ?? 'Not provided'); ?></span>
                </div>
                <?php if (!empty($quotation['requestor_phone'])): ?>
                <div class="info-row">
                    <span class="info-label">Phone:</span>
                    <span><?php echo htmlspecialchars($quotation['requestor_phone']); ?></span>
                </div>
                <?php endif; ?>
                <div class="info-row">
                    <span class="info-label">Vehicle:</span>
                    <span><?php echo htmlspecialchars($quotation['registration_number']); ?></span>
                </div>
            </div>
        </div>

        <!-- Service Description -->
        <div class="service-description">
            <div class="section-title">Service Required</div>
            <p><?php echo htmlspecialchars($quotation['problem_description']); ?></p>
        </div>

        <!-- Items Table -->
        <table class="items-table">
            <thead>
                <tr>
                    <th>Description</th>
                    <th>Type</th>
                    <th class="text-right">Quantity</th>
                    <th class="text-right">Rate (₹)</th>
                    <th class="text-right">Amount (₹)</th>
                </tr>
            </thead>
            <tbody>
                <!-- Base Service Charge -->
                <tr class="base-service-row">
                    <td>Base Service Charge</td>
                    <td>Service</td>
                    <td class="text-right">1.00</td>
                    <td class="text-right"><?php echo number_format($quotation['base_service_charge'], 2); ?></td>
                    <td class="text-right"><?php echo number_format($quotation['base_service_charge'], 2); ?></td>
                </tr>

                <!-- Additional Items -->
                <?php foreach ($items as $item): ?>
                <tr>
                    <td><?php echo htmlspecialchars($item['description']); ?></td>
                    <td><?php echo ucfirst($item['item_type']); ?></td>
                    <td class="text-right"><?php echo number_format($item['quantity'], 2); ?></td>
                    <td class="text-right"><?php echo number_format($item['rate'], 2); ?></td>
                    <td class="text-right"><?php echo number_format($item['amount'], 2); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <!-- Totals Section -->
        <div class="totals-section">
            <table class="totals-table">
                <tr>
                    <td class="total-label">Subtotal:</td>
                    <td class="text-right">₹<?php echo number_format($quotation['subtotal'], 2); ?></td>
                </tr>
                <tr>
                    <td class="total-label">SGST (<?php echo number_format($quotation['sgst_rate'], 2); ?>%):</td>
                    <td class="text-right">₹<?php echo number_format($quotation['sgst_amount'], 2); ?></td>
                </tr>
                <tr>
                    <td class="total-label">CGST (<?php echo number_format($quotation['cgst_rate'], 2); ?>%):</td>
                    <td class="text-right">₹<?php echo number_format($quotation['cgst_amount'], 2); ?></td>
                </tr>
                <tr class="grand-total">
                    <td>GRAND TOTAL:</td>
                    <td class="text-right">₹<?php echo number_format($quotation['total_amount'], 2); ?></td>
                </tr>
            </table>
        </div>

        <!-- Terms & Conditions -->
        <div class="terms-section">
            <div class="terms-title">Terms & Conditions:</div>
            <div class="terms-list">
                1. This quotation is valid for a week from the date of issue.<br>
                2. Payment terms: 50% advance, 50% on completion of work.<br>
                3. Any additional work required will be charged separately.<br>
            </div>
        </div>

        <!-- Footer -->
        <div class="footer">
            <p>Thank you for choosing Om Engineers for your vehicle maintenance needs.</p>
            <p><strong>This is a computer-generated quotation and does not require a signature.</strong></p>
        </div>
    </div>
</body>
</html>
    <?php
    $html = ob_get_clean();
    return $html;
}

function previewRequestorQuotation() {
    global $db;

    // Clean any existing output
    ob_clean();

    // Only requestors can use this preview
    if ($_SESSION['role'] !== 'requestor') {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }

    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid security token']);
        return;
    }

    try {
        // Get organization data
        $orgData = $db->fetch(
            "SELECT name FROM organizations_new WHERE id = ?",
            [$_SESSION['organization_id']]
        );

        $organizationName = $orgData ? $orgData['name'] : 'Organization';

        // Get requestor data from database
        $requestorData = $db->fetch(
            "SELECT full_name, email FROM users_new WHERE id = ?",
            [$_SESSION['user_id']]
        );

        // Prepare requestor quotation data for preview
        $quotationData = [
            'organization_name' => $organizationName,
            'requestor_name' => $requestorData ? $requestorData['full_name'] : '',
            'requestor_email' => $requestorData ? $requestorData['email'] : ($_SESSION['email'] ?? ''),
            'customer_name' => sanitize($_POST['customer_name'] ?? ''),
            'customer_email' => sanitize($_POST['customer_email'] ?? ''),
            'customer_phone' => sanitize($_POST['customer_phone'] ?? ''),
            'vehicle_registration' => sanitize($_POST['vehicle_registration'] ?? ''),
            'vehicle_make_model' => sanitize($_POST['vehicle_make_model'] ?? ''),
            'problem_description' => sanitize($_POST['problem_description'] ?? ''),
            'priority' => sanitize($_POST['priority'] ?? 'low'),
            'formatted_date' => date('d-m-Y'),
            'theme' => sanitize($_POST['theme'] ?? 'light'),
            'show_preview_message' => true,
        ];

        // Set content type to HTML for iframe
        header('Content-Type: text/html; charset=utf-8');

        // Generate the preview HTML
        echo generateRequestorPreviewHTML($quotationData);

    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to generate preview: ' . $e->getMessage()]);
    }
}

function generateRequestorPreviewHTML($quotationData) {
    ob_start();
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Quotation Request Preview</title>
        <style>
            /* Hide scrollbar for all browsers */
            html, body {
                overflow-y: auto;
                scrollbar-width: none; /* Firefox */
                -ms-overflow-style: none; /* IE and Edge */
            }
            html::-webkit-scrollbar,
            body::-webkit-scrollbar {
                display: none; /* Chrome, Safari, Opera */
            }

            * {
                margin: 0;
                padding: 0;
                box-sizing: border-box;
            }

            body {
                font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
                line-height: 1.6;
                color: #333;
                background: #fff;
                padding: 20px;
            }

            /* Dark mode styles */
            @media (prefers-color-scheme: dark) {
                body { background: #1a1a1a; color: #e5e5e5; }
                .preview-container { background: #2d2d2d; }
                .section { background: #353535; border-color: #4a4a4a; }
                .section h3 { color: #3b82f6; border-color: #3b82f6; }
                .info-label { color: #93c5fd; }
                .info-value { color: #ffffff; }
                .problem-description { background: #2d2d2d; color: #ffffff; }
                .footer { background: #252525; border-color: #4a4a4a; color: #9ca3af; }
            }

            /* Dark mode class-based styles */
            .dark body,
            body.dark-theme { background: #1a1a1a; color: #e5e5e5; }
            .dark .preview-container,
            body.dark-theme .preview-container { background: #2d2d2d; }
            .dark .section,
            body.dark-theme .section { background: #353535; border-color: #4a4a4a; }
            .dark .section h3,
            body.dark-theme .section h3 { color: #3b82f6; border-color: #3b82f6; }
            .dark .info-label,
            body.dark-theme .info-label { color: #93c5fd; }
            .dark .info-value,
            body.dark-theme .info-value { color: #ffffff; }
            .dark .problem-description,
            body.dark-theme .problem-description { background: #2d2d2d; color: #ffffff; }
            .dark .footer,
            body.dark-theme .footer { background: #252525; border-color: #4a4a4a; color: #9ca3af; }

            .preview-container {
                max-width: 800px;
                margin: 0 auto;
                background: white;
                box-shadow: 0 0 20px rgba(0,0,0,0.1);
                border-radius: 8px;
                overflow: hidden;
            }

            .header {
                background: linear-gradient(135deg, #1e40af, #3b82f6);
                color: white;
                padding: 30px;
                text-align: center;
            }

            .header h1 {
                font-size: 18px;
                margin-bottom: 8px;
                font-weight: 400;
                opacity: 0.8;
            }

            .header h2 {
                font-size: 32px;
                font-weight: 700;
                opacity: 1;
            }

            .content {
                padding: 30px;
            }

            .section {
                margin-bottom: 25px;
                padding: 20px;
                border: 1px solid #e5e7eb;
                border-radius: 6px;
                background: #f9fafb;
            }

            .section h3 {
                color: #1e40af;
                font-size: 18px;
                margin-bottom: 15px;
                border-bottom: 2px solid #3b82f6;
                padding-bottom: 5px;
            }

            .info-grid {
                display: grid;
                grid-template-columns: repeat(3, 1fr);
                gap: 15px;
            }

            .info-item {
                display: flex;
                flex-direction: column;
            }

            .info-label {
                font-weight: 600;
                color: #374151;
                margin-bottom: 4px;
                font-size: 14px;
            }

            .info-value {
                color: #1f2937;
                font-size: 16px;
            }

            .problem-description {
                background: white;
                padding: 15px;
                border-radius: 4px;
                border-left: 4px solid #3b82f6;
                margin-top: 10px;
            }

            .priority {
                display: inline-block;
                padding: 4px 12px;
                border-radius: 20px;
                font-size: 12px;
                font-weight: 600;
                text-transform: uppercase;
            }

            .priority.low { background: #dcfce7; color: #166534; }
            .priority.medium { background: #fef3c7; color: #92400e; }
            .priority.high { background: #fee2e2; color: #dc2626; }

            .footer {
                background: #f3f4f6;
                padding: 20px;
                text-align: center;
                border-top: 1px solid #e5e7eb;
                color: #6b7280;
                font-size: 14px;
            }

            @media print {
                body { padding: 0; }
                .preview-container { box-shadow: none; }
            }
        </style>
    </head>
    <body<?php echo ($quotationData['theme'] ?? 'light') === 'dark' ? ' class="dark-theme"' : ''; ?>>
        <div class="preview-container">
            <div class="header">
                <h1>Quotation Request on Behalf of</h1>
                <h2><?php echo strtoupper(htmlspecialchars($quotationData['organization_name'])); ?></h2>
            </div>

            <div class="content">
                <!-- Organization Information -->
                <div class="section">
                    <h3>Organization Details</h3>
                    <div class="info-grid">
                        <div class="info-item">
                            <span class="info-label">Organization Name</span>
                            <span class="info-value"><?php echo htmlspecialchars($quotationData['organization_name']); ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">Requested By</span>
                            <span class="info-value"><?php echo htmlspecialchars($quotationData['requestor_name']); ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">Request Date</span>
                            <span class="info-value"><?php echo $quotationData['formatted_date']; ?></span>
                        </div>
                    </div>
                </div>

                <!-- Vehicle Information -->
                <div class="section">
                    <h3>Vehicle Information</h3>
                    <div class="info-grid">
                        <div class="info-item">
                            <span class="info-label">Registration Number</span>
                            <span class="info-value"><?php echo htmlspecialchars($quotationData['vehicle_registration']); ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">Vehicle Model</span>
                            <span class="info-value"><?php echo htmlspecialchars($quotationData['vehicle_make_model']); ?></span>
                        </div>
                    </div>
                </div>

                <!-- Service Request Details -->
                <div class="section">
                    <h3>Service Request Details</h3>
                    <div class="info-grid">
                        <div class="info-item">
                            <span class="info-label">Priority Level</span>
                            <span class="info-value">
                                <span class="priority <?php echo strtolower($quotationData['priority']); ?>">
                                    <?php echo ucfirst($quotationData['priority']); ?>
                                </span>
                            </span>
                        </div>
                    </div>

                    <div class="info-item" style="margin-top: 15px;">
                        <span class="info-label">Problem Description</span>
                        <div class="problem-description">
                            <?php echo nl2br(htmlspecialchars($quotationData['problem_description'])); ?>
                        </div>
                    </div>
                </div>
            </div>

            <?php if (!empty($quotationData['show_preview_message'])): ?>
            <div class="footer">
                <p><strong>This is a preview of your service request.</strong></p>
                <p>You can review the details above before submitting your request to Om Engineers.</p>
            </div>
            <?php endif; ?>
        </div>
    </body>
    </html>
    <?php
    $html = ob_get_clean();
    return $html;
}

function viewRequestQuotation() {
    global $db;

    // Clean any existing output
    ob_clean();

    $quotation_id = (int)($_GET['id'] ?? 0);

    if ($quotation_id <= 0) {
        http_response_code(400);
        echo '<h1>Error: Invalid quotation ID</h1>';
        exit;
    }

    try {
        // Build query based on user role
        if ($_SESSION['role'] === 'requestor') {
            // Requestors can only view their own quotations
            $quotation = $db->fetch(
                "SELECT q.*, o.name as organization_name, u.full_name as requestor_name
                 FROM quotations_new q
                 JOIN organizations_new o ON q.organization_id = o.id
                 JOIN users_new u ON q.created_by = u.id
                 WHERE q.id = ? AND q.created_by = ? AND q.organization_id = ?",
                [$quotation_id, $_SESSION['user_id'], $_SESSION['organization_id']]
            );
        } else {
            // Admin/approver can view any quotation in their organization
            $quotation = $db->fetch(
                "SELECT q.*, o.name as organization_name, u.full_name as requestor_name
                 FROM quotations_new q
                 JOIN organizations_new o ON q.organization_id = o.id
                 JOIN users_new u ON q.created_by = u.id
                 WHERE q.id = ? AND q.organization_id = ?",
                [$quotation_id, $_SESSION['organization_id']]
            );
        }

        if (!$quotation) {
            http_response_code(404);
            echo '<h1>Error: Quotation not found or access denied</h1>';
            exit;
        }

        // Get theme from URL parameter
        $theme = sanitize($_GET['theme'] ?? 'light');

        // Prepare data in the same format as previewRequestorQuotation
        $quotationData = [
            'organization_name' => $quotation['organization_name'],
            'requestor_name' => $quotation['requestor_name'],
            'requestor_email' => $quotation['customer_email'] ?? '',
            'customer_name' => $quotation['customer_name'],
            'customer_email' => $quotation['customer_email'] ?? '',
            'customer_phone' => $quotation['customer_phone'] ?? '',
            'vehicle_registration' => $quotation['vehicle_registration'],
            'vehicle_make_model' => $quotation['vehicle_make_model'] ?? '',
            'problem_description' => $quotation['problem_description'],
            'priority' => $quotation['priority'],
            'formatted_date' => date('d-m-Y', strtotime($quotation['created_at'])),
            'theme' => $theme,
            'show_preview_message' => false,
        ];

        // Set content type to HTML
        header('Content-Type: text/html; charset=utf-8');

        // Generate the same preview HTML
        echo generateRequestorPreviewHTML($quotationData);

    } catch (Exception $e) {
        http_response_code(500);
        echo '<h1>Error: Failed to load quotation</h1><p>' . htmlspecialchars($e->getMessage()) . '</p>';
    }
}

function viewQuotationPDF() {
    global $db;

    // Clean any existing output
    ob_clean();

    // Only admin and approver can view quotation PDFs
    $allowedRoles = ['admin', 'approver'];
    if (!in_array($_SESSION['role'], $allowedRoles)) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }

    $quotation_id = (int)($_GET['id'] ?? 0);

    if ($quotation_id <= 0) {
        http_response_code(400);
        echo '<h1>Error: Invalid quotation ID</h1>';
        exit;
    }

    try {
        // Fetch quotation data from database
        $quotation = $db->fetch(
            "SELECT q.*,
                    q.customer_name as requestor_name,
                    q.customer_email as requestor_email,
                    q.customer_phone as requestor_phone,
                    q.vehicle_registration as registration_number,
                    q.quotation_number,
                    DATE_FORMAT(q.created_at, '%d-%m-%Y') as formatted_date
             FROM quotations_new q
             WHERE q.id = ? AND q.organization_id = ?",
            [$quotation_id, $_SESSION['organization_id']]
        );

        if (!$quotation) {
            http_response_code(404);
            echo '<h1>Error: Quotation not found or access denied</h1>';
            exit;
        }

        // Calculate SGST and CGST from tax_rate and tax_amount
        $quotation['sgst_rate'] = (float)($quotation['tax_rate'] ?? 0) / 2;
        $quotation['cgst_rate'] = (float)($quotation['tax_rate'] ?? 0) / 2;
        $quotation['sgst_amount'] = (float)($quotation['tax_amount'] ?? 0) / 2;
        $quotation['cgst_amount'] = (float)($quotation['tax_amount'] ?? 0) / 2;
        $quotation['display_request_id'] = $quotation['quotation_number'];

        // Get quotation items
        $items = $db->fetchAll(
            "SELECT * FROM quotation_items_new WHERE quotation_id = ? ORDER BY sort_order, id",
            [$quotation_id]
        );

        // Get theme preference
        $theme = sanitize($_GET['theme'] ?? 'light');

        // Determine if banner should show (only for pending status)
        $showBanner = ($quotation['status'] === 'pending');

        // Set content type to HTML
        header('Content-Type: text/html; charset=utf-8');

        // Generate the beautiful preview HTML (banner based on status)
        echo generatePreviewHTML($quotation, $items, $theme, $showBanner);

    } catch (Exception $e) {
        http_response_code(500);
        echo '<h1>Error: Failed to load quotation</h1><p>' . htmlspecialchars($e->getMessage()) . '</p>';
    }
}

function viewCompleteQuotation() {
    global $db;

    // Clean any existing output
    ob_clean();

    // Only admin and approver can view complete quotations
    $allowedRoles = ['admin', 'approver'];
    if (!in_array($_SESSION['role'], $allowedRoles)) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }

    $quotation_id = (int)($_GET['id'] ?? 0);

    if ($quotation_id <= 0) {
        http_response_code(400);
        echo '<h1>Error: Invalid quotation ID</h1>';
        exit;
    }

    try {
        // Fetch quotation data with organization info and requestor name
        $quotation = $db->fetch(
            "SELECT q.*,
                    q.customer_name,
                    q.customer_email as requestor_email,
                    q.customer_phone as requestor_phone,
                    q.vehicle_registration as registration_number,
                    q.quotation_number,
                    o.name as organization_name,
                    u.full_name as requestor_name,
                    DATE_FORMAT(q.created_at, '%d-%m-%Y') as formatted_date
             FROM quotations_new q
             JOIN organizations_new o ON q.organization_id = o.id
             JOIN users_new u ON q.created_by = u.id
             WHERE q.id = ? AND q.organization_id = ?",
            [$quotation_id, $_SESSION['organization_id']]
        );

        if (!$quotation) {
            http_response_code(404);
            echo '<h1>Error: Quotation not found or access denied</h1>';
            exit;
        }

        // Calculate SGST and CGST from tax_rate and tax_amount
        $quotation['sgst_rate'] = (float)($quotation['tax_rate'] ?? 0) / 2;
        $quotation['cgst_rate'] = (float)($quotation['tax_rate'] ?? 0) / 2;
        $quotation['sgst_amount'] = (float)($quotation['tax_amount'] ?? 0) / 2;
        $quotation['cgst_amount'] = (float)($quotation['tax_amount'] ?? 0) / 2;
        $quotation['display_request_id'] = $quotation['quotation_number'];

        // Get quotation items
        $items = $db->fetchAll(
            "SELECT * FROM quotation_items_new WHERE quotation_id = ? ORDER BY sort_order, id",
            [$quotation_id]
        );

        // Get theme preference
        $theme = sanitize($_GET['theme'] ?? 'light');

        // Determine if banner should show (only for pending status)
        $showBanner = ($quotation['status'] === 'pending');

        // Set content type to HTML
        header('Content-Type: text/html; charset=utf-8');

        // Generate the complete view with tabs
        echo generateCompleteQuotationView($quotation, $items, $theme, $showBanner);

    } catch (Exception $e) {
        http_response_code(500);
        echo '<h1>Error: Failed to load quotation</h1><p>' . htmlspecialchars($e->getMessage()) . '</p>';
    }
}

function generateCompleteQuotationView($quotation, $items, $theme = 'light', $showBanner = true) {
    ob_start();
    ?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Quotation - <?php echo htmlspecialchars($quotation['quotation_number']); ?></title>
    <style>
        /* Hide scrollbar for all browsers */
        html, body {
            overflow-y: auto;
            scrollbar-width: none; /* Firefox */
            -ms-overflow-style: none; /* IE and Edge */
        }
        html::-webkit-scrollbar,
        body::-webkit-scrollbar {
            display: none; /* Chrome, Safari, Opera */
        }

        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 20px;
            color: <?php echo $theme === 'dark' ? '#e5e7eb' : '#333'; ?>;
            line-height: 1.6;
            background-color: <?php echo $theme === 'dark' ? '#1f2937' : '#f9fafb'; ?>;
        }
        .main-container {
            max-width: 900px;
            margin: 0 auto;
        }
        .tabs {
            display: flex;
            gap: 4px;
            margin-bottom: 0;
            border-bottom: 2px solid <?php echo $theme === 'dark' ? '#4b5563' : '#e5e7eb'; ?>;
        }
        .tab-button {
            padding: 12px 24px;
            background: <?php echo $theme === 'dark' ? '#374151' : '#f3f4f6'; ?>;
            border: none;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            color: <?php echo $theme === 'dark' ? '#9ca3af' : '#6b7280'; ?>;
            border-radius: 8px 8px 0 0;
            transition: all 0.2s;
        }
        .tab-button:hover {
            background: <?php echo $theme === 'dark' ? '#4b5563' : '#e5e7eb'; ?>;
        }
        .tab-button.active {
            background: <?php echo $theme === 'dark' ? '#1f2937' : 'white'; ?>;
            color: <?php echo $theme === 'dark' ? '#3b82f6' : '#2563eb'; ?>;
            border-bottom: 2px solid <?php echo $theme === 'dark' ? '#3b82f6' : '#2563eb'; ?>;
            margin-bottom: -2px;
        }
        .tab-content {
            display: none;
        }
        .tab-content.active {
            display: block;
        }
        .content-wrapper {
            background: <?php echo $theme === 'dark' ? '#374151' : 'white'; ?>;
            padding: 30px;
            border-radius: 0 8px 8px 8px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, <?php echo $theme === 'dark' ? '0.3' : '0.1'; ?>);
        }
        .preview-banner {
            background: #fef3c7;
            color: #92400e;
            padding: 12px 20px;
            text-align: center;
            font-weight: 600;
            border-radius: 6px;
            margin-bottom: 20px;
        }
        /* Request tab styles */
        .request-header {
            background: linear-gradient(135deg, #1e40af, #3b82f6);
            color: white;
            padding: 30px;
            text-align: center;
            border-radius: 8px;
            margin-bottom: 30px;
        }
        .section {
            margin-bottom: 25px;
            padding: 20px;
            border: 1px solid <?php echo $theme === 'dark' ? '#4b5563' : '#e5e7eb'; ?>;
            border-radius: 6px;
            background: <?php echo $theme === 'dark' ? '#1f2937' : '#f9fafb'; ?>;
        }
        .section h3 {
            color: <?php echo $theme === 'dark' ? '#3b82f6' : '#1e40af'; ?>;
            font-size: 18px;
            margin-bottom: 15px;
            border-bottom: 2px solid <?php echo $theme === 'dark' ? '#3b82f6' : '#2563eb'; ?>;
            padding-bottom: 5px;
        }
        .info-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
        }
        .info-item {
            display: flex;
            flex-direction: column;
        }
        .info-label {
            font-weight: 600;
            color: <?php echo $theme === 'dark' ? '#93c5fd' : '#374151'; ?>;
            margin-bottom: 4px;
            font-size: 14px;
        }
        .info-value {
            color: <?php echo $theme === 'dark' ? '#ffffff' : '#1f2937'; ?>;
            font-size: 16px;
        }
        .problem-description {
            background: <?php echo $theme === 'dark' ? '#374151' : 'white'; ?>;
            padding: 15px;
            border-radius: 4px;
            border-left: 4px solid #3b82f6;
            margin-top: 10px;
            color: <?php echo $theme === 'dark' ? '#ffffff' : '#333'; ?>;
        }
        .priority {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
        }
        .priority.low { background: #dcfce7; color: #166534; }
        .priority.medium { background: #fef3c7; color: #92400e; }
        .priority.high { background: #fee2e2; color: #dc2626; }
        /* Include all quotation styles from generatePreviewHTML */
        .letterhead {
            text-align: center;
            border-bottom: 3px solid #2563eb;
            padding-bottom: 20px;
            margin-bottom: 30px;
        }
        .company-name {
            font-size: 32px;
            font-weight: bold;
            color: #2563eb;
            margin: 0;
        }
        .company-tagline {
            font-size: 14px;
            color: <?php echo $theme === 'dark' ? '#e5e7eb' : '#6b7280'; ?>;
            margin: 5px 0;
        }
        .company-contact {
            font-size: 12px;
            color: <?php echo $theme === 'dark' ? '#e5e7eb' : '#4b5563'; ?>;
            margin: 10px 0;
        }
        .quotation-header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 30px;
            gap: 20px;
        }
        .quotation-info, .customer-info {
            flex: 1;
        }
        .section-title {
            font-size: 16px;
            font-weight: bold;
            color: <?php echo $theme === 'dark' ? '#3b82f6' : '#2563eb'; ?>;
            border-bottom: 2px solid <?php echo $theme === 'dark' ? '#4b5563' : '#e5e7eb'; ?>;
            padding-bottom: 5px;
            margin-bottom: 15px;
        }
        .info-row {
            margin-bottom: 8px;
        }
        .service-description {
            background-color: <?php echo $theme === 'dark' ? '#1f2937' : '#f9fafb'; ?>;
            padding: 15px;
            border-left: 4px solid #2563eb;
            margin: 20px 0;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
        }
        .items-table th, .items-table td {
            border: 1px solid <?php echo $theme === 'dark' ? '#6b7280' : '#d1d5db'; ?>;
            padding: 12px;
            text-align: left;
        }
        .items-table th {
            background-color: <?php echo $theme === 'dark' ? '#6b7280' : '#f3f4f6'; ?>;
            font-weight: bold;
            color: <?php echo $theme === 'dark' ? '#f3f4f6' : '#374151'; ?>;
        }
        .items-table .text-right {
            text-align: right;
        }
        .base-service-row {
            background-color: <?php echo $theme === 'dark' ? '#1e40af' : '#eff6ff'; ?>;
        }
        .totals-section {
            width: 300px;
            margin-left: auto;
            margin-top: 20px;
        }
        .totals-table {
            width: 100%;
            border-collapse: collapse;
        }
        .totals-table td {
            padding: 8px 12px;
            border: 1px solid <?php echo $theme === 'dark' ? '#6b7280' : '#d1d5db'; ?>;
        }
        .totals-table .total-label {
            font-weight: bold;
            background-color: <?php echo $theme === 'dark' ? '#374151' : '#f9fafb'; ?>;
        }
        .totals-table .grand-total {
            background-color: #2563eb;
            color: white;
            font-weight: bold;
            font-size: 16px;
        }
        .terms-section {
            margin-top: 40px;
            padding-top: 20px;
            border-top: 1px solid <?php echo $theme === 'dark' ? '#4b5563' : '#e5e7eb'; ?>;
        }
        .terms-title {
            font-weight: bold;
            margin-bottom: 10px;
        }
        .terms-list {
            font-size: 12px;
            color: <?php echo $theme === 'dark' ? '#9ca3af' : '#6b7280'; ?>;
            line-height: 1.8;
        }
    </style>
</head>
<body>
    <div class="main-container">
        <div class="tabs">
            <button class="tab-button active" onclick="switchTab('request')">Original Request</button>
            <?php if ($quotation['total_amount'] > 0): ?>
            <button class="tab-button" onclick="switchTab('quotation')">Quotation</button>
            <?php endif; ?>
        </div>

        <div class="content-wrapper">
            <!-- Tab 1: Original Request -->
            <div id="request-tab" class="tab-content active">
                <div class="request-header">
                    <h1 style="font-size: 18px; margin-bottom: 8px; font-weight: 400; opacity: 0.8;">Quotation Request on Behalf of</h1>
                    <h2 style="font-size: 32px; font-weight: 700;"><?php echo strtoupper(htmlspecialchars($quotation['organization_name'] ?? 'Organization')); ?></h2>
                </div>

                <div class="section">
                    <h3>Organization Details</h3>
                    <div class="info-grid">
                        <div class="info-item">
                            <span class="info-label">Organization Name</span>
                            <span class="info-value"><?php echo htmlspecialchars($quotation['organization_name'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">Requested By</span>
                            <span class="info-value"><?php echo htmlspecialchars($quotation['requestor_name']); ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">Request Date</span>
                            <span class="info-value"><?php echo $quotation['formatted_date']; ?></span>
                        </div>
                    </div>
                </div>

                <div class="section">
                    <h3>Vehicle Information</h3>
                    <div class="info-grid">
                        <div class="info-item">
                            <span class="info-label">Registration Number</span>
                            <span class="info-value"><?php echo htmlspecialchars($quotation['registration_number']); ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">Vehicle Model</span>
                            <span class="info-value"><?php echo htmlspecialchars($quotation['vehicle_make_model'] ?? 'N/A'); ?></span>
                        </div>
                    </div>
                </div>

                <div class="section">
                    <h3>Service Request Details</h3>
                    <div class="info-grid">
                        <div class="info-item">
                            <span class="info-label">Priority Level</span>
                            <span class="info-value">
                                <span class="priority <?php echo strtolower($quotation['priority']); ?>">
                                    <?php echo ucfirst($quotation['priority']); ?>
                                </span>
                            </span>
                        </div>
                    </div>
                    <div class="info-item" style="margin-top: 15px;">
                        <span class="info-label">Problem Description</span>
                        <div class="problem-description">
                            <?php echo nl2br(htmlspecialchars($quotation['problem_description'])); ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tab 2: Quotation -->
            <div id="quotation-tab" class="tab-content">
                <?php if ($showBanner): ?>
                <div class="preview-banner">
                    QUOTATION PREVIEW - This has not been sent for approval.
                </div>
                <?php endif; ?>

                <div class="letterhead">
                    <h1 class="company-name">OM ENGINEERS</h1>
                    <p class="company-tagline">Professional Vehicle Maintenance & Repair Services</p>
                    <div class="company-contact">
                        Email: contact@om-engineers.com | Phone: +91-XXXXXXXXXX | Address: [Your Address Here]
                    </div>
                </div>

                <div class="quotation-header">
                    <div class="quotation-info">
                        <div class="section-title">Quotation Details</div>
                        <div class="info-row">
                            <span class="info-label">Date:</span>
                            <span><?php echo $quotation['formatted_date']; ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Quotation ID:</span>
                            <span><?php echo htmlspecialchars($quotation['display_request_id']); ?></span>
                        </div>
                    </div>

                    <div class="customer-info">
                        <div class="section-title">Customer Information</div>
                        <div class="info-row">
                            <span class="info-label">Name:</span>
                            <span><?php echo htmlspecialchars($quotation['requestor_name']); ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Email:</span>
                            <span><?php echo htmlspecialchars($quotation['requestor_email'] ?? 'Not provided'); ?></span>
                        </div>
                        <?php if (!empty($quotation['requestor_phone'])): ?>
                        <div class="info-row">
                            <span class="info-label">Phone:</span>
                            <span><?php echo htmlspecialchars($quotation['requestor_phone']); ?></span>
                        </div>
                        <?php endif; ?>
                        <div class="info-row">
                            <span class="info-label">Vehicle:</span>
                            <span><?php echo htmlspecialchars($quotation['registration_number']); ?></span>
                        </div>
                    </div>
                </div>

                <div class="service-description">
                    <div class="section-title">Service Required</div>
                    <p><?php echo htmlspecialchars($quotation['problem_description']); ?></p>
                </div>

                <table class="items-table">
                    <thead>
                        <tr>
                            <th>Description</th>
                            <th>Type</th>
                            <th class="text-right">Quantity</th>
                            <th class="text-right">Rate (₹)</th>
                            <th class="text-right">Amount (₹)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="base-service-row">
                            <td>Base Service Charge</td>
                            <td>Service</td>
                            <td class="text-right">1.00</td>
                            <td class="text-right"><?php echo number_format($quotation['base_service_charge'], 2); ?></td>
                            <td class="text-right"><?php echo number_format($quotation['base_service_charge'], 2); ?></td>
                        </tr>
                        <?php foreach ($items as $item): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($item['description']); ?></td>
                            <td><?php echo ucfirst($item['item_type']); ?></td>
                            <td class="text-right"><?php echo number_format($item['quantity'], 2); ?></td>
                            <td class="text-right"><?php echo number_format($item['rate'], 2); ?></td>
                            <td class="text-right"><?php echo number_format($item['amount'], 2); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="totals-section">
                    <table class="totals-table">
                        <tr>
                            <td class="total-label">Subtotal:</td>
                            <td class="text-right">₹<?php echo number_format($quotation['subtotal'], 2); ?></td>
                        </tr>
                        <tr>
                            <td class="total-label">SGST (<?php echo number_format($quotation['sgst_rate'], 2); ?>%):</td>
                            <td class="text-right">₹<?php echo number_format($quotation['sgst_amount'], 2); ?></td>
                        </tr>
                        <tr>
                            <td class="total-label">CGST (<?php echo number_format($quotation['cgst_rate'], 2); ?>%):</td>
                            <td class="text-right">₹<?php echo number_format($quotation['cgst_amount'], 2); ?></td>
                        </tr>
                        <tr class="grand-total">
                            <td>GRAND TOTAL:</td>
                            <td class="text-right">₹<?php echo number_format($quotation['total_amount'], 2); ?></td>
                        </tr>
                    </table>
                </div>

                <div class="terms-section">
                    <div class="terms-title">Terms & Conditions:</div>
                    <div class="terms-list">
                        1. This quotation is valid for a week from the date of issue.<br>
                        2. Payment terms: 50% advance, 50% on completion of work.<br>
                        3. Any additional work required will be charged separately.<br>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        function switchTab(tabName) {
            // Hide all tabs
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.remove('active');
            });
            document.querySelectorAll('.tab-button').forEach(btn => {
                btn.classList.remove('active');
            });

            // Show selected tab
            document.getElementById(tabName + '-tab').classList.add('active');
            event.target.classList.add('active');
        }
    </script>
</body>
</html>
    <?php
    $html = ob_get_clean();
    return $html;
}

function generateRequestBasedQuotationNumber($request_id) {
    // Using request ID based quotation number for traceability
    return 'QT-REQ-' . str_pad($request_id, 4, '0', STR_PAD_LEFT);
}

function updateQuotation() {
    global $db;

    // Only admin can update quotations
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

    if ($quotation_id <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid quotation ID']);
        return;
    }

    try {
        $db->beginTransaction();

        // Fetch existing quotation to verify ownership
        $existing = $db->fetch(
            "SELECT * FROM quotations_new WHERE id = ? AND organization_id = ?",
            [$quotation_id, $_SESSION['organization_id']]
        );

        if (!$existing) {
            throw new Exception('Quotation not found or access denied');
        }

        // Get form data
        $base_service_charge = (float)($_POST['base_service_charge'] ?? 0);
        $sgst_rate = (float)($_POST['sgst_rate'] ?? 9);
        $cgst_rate = (float)($_POST['cgst_rate'] ?? 9);
        $tax_rate = $sgst_rate + $cgst_rate;
        $subtotal = (float)($_POST['subtotal'] ?? 0);
        $sgst_amount = (float)($_POST['sgst_amount'] ?? 0);
        $cgst_amount = (float)($_POST['cgst_amount'] ?? 0);
        $tax_amount = $sgst_amount + $cgst_amount;
        $total_amount = (float)($_POST['total_amount'] ?? 0);
        $items = $_POST['items'] ?? [];

        // Restore inventory stock for existing items
        $existingItems = $db->fetchAll(
            "SELECT * FROM quotation_items_new WHERE quotation_id = ?",
            [$quotation_id]
        );

        foreach ($existingItems as $item) {
            if ($item['inventory_item_id']) {
                $db->query(
                    "UPDATE inventory_items SET quantity = quantity + ? WHERE id = ?",
                    [$item['quantity'], $item['inventory_item_id']]
                );
            }
        }

        // Delete existing quotation items
        $db->query("DELETE FROM quotation_items_new WHERE quotation_id = ?", [$quotation_id]);

        // Update quotation
        $db->query(
            "UPDATE quotations_new SET
                base_service_charge = ?,
                parts_total = ?,
                subtotal = ?,
                tax_rate = ?,
                tax_amount = ?,
                total_amount = ?,
                updated_at = NOW()
             WHERE id = ?",
            [
                $base_service_charge,
                $subtotal - $base_service_charge,
                $subtotal,
                $tax_rate,
                $tax_amount,
                $total_amount,
                $quotation_id
            ]
        );

        // Insert updated quotation items
        if (!empty($items)) {
            foreach ($items as $item) {
                $item_type = sanitize($item['type'] ?? 'misc');
                $description = sanitize($item['description'] ?? '');
                $quantity = (int)($item['quantity'] ?? 1);
                $rate = (float)($item['rate'] ?? 0);
                $amount = (float)($item['amount'] ?? 0);
                $inventory_item_id = (int)($item['inventory_item_id'] ?? 0);

                // Map item type
                $mappedItemType = ($item_type === 'parts') ? 'parts' : 'miscellaneous';

                // Deduct inventory if applicable
                if ($inventory_item_id > 0) {
                    $inventoryItem = $db->fetch(
                        "SELECT * FROM inventory_items WHERE id = ?",
                        [$inventory_item_id]
                    );

                    if ($inventoryItem && $inventoryItem['quantity'] >= $quantity) {
                        $db->query(
                            "UPDATE inventory_items SET quantity = quantity - ? WHERE id = ?",
                            [$quantity, $inventory_item_id]
                        );
                    }
                }

                // Insert item
                if ($inventory_item_id > 0) {
                    $db->query(
                        "INSERT INTO quotation_items_new (quotation_id, inventory_item_id, item_type, description, quantity, rate, amount)
                         VALUES (?, ?, ?, ?, ?, ?, ?)",
                        [$quotation_id, $inventory_item_id, $mappedItemType, $description, $quantity, $rate, $amount]
                    );
                } else {
                    $db->query(
                        "INSERT INTO quotation_items_new (quotation_id, item_type, description, quantity, rate, amount)
                         VALUES (?, ?, ?, ?, ?, ?)",
                        [$quotation_id, $mappedItemType, $description, $quantity, $rate, $amount]
                    );
                }
            }
        }

        $db->commit();

        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => 'Quotation updated successfully',
            'redirect' => 'quotation_manager.php?success=quotation_updated'
        ]);

    } catch (Exception $e) {
        $db->rollback();
        http_response_code(500);
        echo json_encode(['error' => 'Failed to update quotation: ' . $e->getMessage()]);
    }
}

function updateAndResendQuotation() {
    global $db;

    // Only admin can update and resend quotations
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

    if ($quotation_id <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid quotation ID']);
        return;
    }

    try {
        $db->beginTransaction();

        // Fetch existing quotation
        $existing = $db->fetch(
            "SELECT * FROM quotations_new WHERE id = ? AND organization_id = ?",
            [$quotation_id, $_SESSION['organization_id']]
        );

        if (!$existing) {
            throw new Exception('Quotation not found or access denied');
        }

        // Store original rejection reason for history
        $original_rejection_reason = $existing['rejection_reason'];

        // Get form data
        $base_service_charge = (float)($_POST['base_service_charge'] ?? 0);
        $sgst_rate = (float)($_POST['sgst_rate'] ?? 9);
        $cgst_rate = (float)($_POST['cgst_rate'] ?? 9);
        $tax_rate = $sgst_rate + $cgst_rate;
        $subtotal = (float)($_POST['subtotal'] ?? 0);
        $sgst_amount = (float)($_POST['sgst_amount'] ?? 0);
        $cgst_amount = (float)($_POST['cgst_amount'] ?? 0);
        $tax_amount = $sgst_amount + $cgst_amount;
        $total_amount = (float)($_POST['total_amount'] ?? 0);
        $items = $_POST['items'] ?? [];

        // Restore inventory stock for existing items
        $existingItems = $db->fetchAll(
            "SELECT * FROM quotation_items_new WHERE quotation_id = ?",
            [$quotation_id]
        );

        foreach ($existingItems as $item) {
            if ($item['inventory_item_id']) {
                $db->query(
                    "UPDATE inventory_items SET quantity = quantity + ? WHERE id = ?",
                    [$item['quantity'], $item['inventory_item_id']]
                );
            }
        }

        // Delete existing quotation items
        $db->query("DELETE FROM quotation_items_new WHERE quotation_id = ?", [$quotation_id]);

        // Update quotation and change status to 'sent'
        $db->query(
            "UPDATE quotations_new SET
                base_service_charge = ?,
                parts_total = ?,
                subtotal = ?,
                tax_rate = ?,
                tax_amount = ?,
                total_amount = ?,
                status = 'sent',
                sent_at = NOW(),
                rejection_reason = NULL,
                rejected_at = NULL,
                updated_at = NOW()
             WHERE id = ?",
            [
                $base_service_charge,
                $subtotal - $base_service_charge,
                $subtotal,
                $tax_rate,
                $tax_amount,
                $total_amount,
                $quotation_id
            ]
        );

        // Insert updated quotation items
        if (!empty($items)) {
            foreach ($items as $item) {
                $item_type = sanitize($item['type'] ?? 'misc');
                $description = sanitize($item['description'] ?? '');
                $quantity = (int)($item['quantity'] ?? 1);
                $rate = (float)($item['rate'] ?? 0);
                $amount = (float)($item['amount'] ?? 0);
                $inventory_item_id = (int)($item['inventory_item_id'] ?? 0);

                // Map item type
                $mappedItemType = ($item_type === 'parts') ? 'parts' : 'miscellaneous';

                // Deduct inventory if applicable
                if ($inventory_item_id > 0) {
                    $inventoryItem = $db->fetch(
                        "SELECT * FROM inventory_items WHERE id = ?",
                        [$inventory_item_id]
                    );

                    if ($inventoryItem && $inventoryItem['quantity'] >= $quantity) {
                        $db->query(
                            "UPDATE inventory_items SET quantity = quantity - ? WHERE id = ?",
                            [$quantity, $inventory_item_id]
                        );
                    }
                }

                // Insert item
                if ($inventory_item_id > 0) {
                    $db->query(
                        "INSERT INTO quotation_items_new (quotation_id, inventory_item_id, item_type, description, quantity, rate, amount)
                         VALUES (?, ?, ?, ?, ?, ?, ?)",
                        [$quotation_id, $inventory_item_id, $mappedItemType, $description, $quantity, $rate, $amount]
                    );
                } else {
                    $db->query(
                        "INSERT INTO quotation_items_new (quotation_id, item_type, description, quantity, rate, amount)
                         VALUES (?, ?, ?, ?, ?, ?)",
                        [$quotation_id, $mappedItemType, $description, $quantity, $rate, $amount]
                    );
                }
            }
        }

        // Log status change
        $resend_notes = "Quotation revised and resent after rejection. Original rejection reason: " . $original_rejection_reason;
        logStatusChange($quotation_id, 'rejected', 'sent', $_SESSION['user_id'], $resend_notes);
        logUserActivity($_SESSION['user_id'], 'quotation_resent', 'quotation', $quotation_id,
                       "Resent rejected quotation after revisions");

        $db->commit();

        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => 'Quotation updated and resent for approval',
            'redirect' => 'quotation_manager.php?success=quotation_resent'
        ]);

    } catch (Exception $e) {
        $db->rollback();
        http_response_code(500);
        echo json_encode(['error' => 'Failed to update and resend quotation: ' . $e->getMessage()]);
    }
}
?>

