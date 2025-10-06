<?php
/**
 * Password Reset API Endpoint
 * Handles all password reset actions with comprehensive security
 *
 * Actions:
 * - request_reset: Initiate password reset request
 * - validate_token: Check if reset token is valid
 * - reset_password: Update password using valid token
 */

// Suppress errors for clean JSON output
error_reporting(E_ERROR | E_PARSE);
ini_set('display_errors', '0');

// Prevent direct access
if (!isset($_SERVER['HTTP_HOST'])) {
    die(json_encode(['success' => false, 'message' => 'Direct access not permitted']));
}

// Set headers for JSON API (before any output)
header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include dependencies
try {
    require_once __DIR__ . '/../includes/database.php';
    require_once __DIR__ . '/../includes/functions.php';
    require_once __DIR__ . '/../includes/password_reset_functions.php';
    require_once __DIR__ . '/../includes/email.php';
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'System error. Please try again later.'
    ]);
    error_log("Password reset API include error: " . $e->getMessage());
    exit;
}

// CORS headers (if needed for frontend)
// header('Access-Control-Allow-Origin: *');
// header('Access-Control-Allow-Methods: POST, GET, OPTIONS');

// ============================================================================
// REQUEST HANDLING
// ============================================================================

// Get request method
$method = $_SERVER['REQUEST_METHOD'];

// Handle OPTIONS request (CORS preflight)
if ($method === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Only accept POST requests
if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Method not allowed. Use POST.'
    ]);
    exit;
}

// Get action from request
$action = $_POST['action'] ?? $_GET['action'] ?? '';

// ============================================================================
// ACTION ROUTING
// ============================================================================

switch ($action) {

    // ------------------------------------------------------------------------
    // REQUEST PASSWORD RESET
    // ------------------------------------------------------------------------
    case 'request_reset':
        // Verify CSRF token
        if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
            http_response_code(403);
            echo json_encode([
                'success' => false,
                'message' => 'Invalid security token. Please refresh the page and try again.'
            ]);
            exit;
        }

        // Get username
        $username = trim($_POST['username'] ?? '');

        if (empty($username)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Username is required.'
            ]);
            exit;
        }

        // Create password reset request
        $result = createPasswordResetRequest($username);

        // Set appropriate HTTP status code
        if ($result['success']) {
            http_response_code(200);
        } else {
            http_response_code(400);
        }

        echo json_encode($result);
        break;

    // ------------------------------------------------------------------------
    // VALIDATE RESET TOKEN
    // ------------------------------------------------------------------------
    case 'validate_token':
        // Get token
        $token = trim($_POST['token'] ?? $_GET['token'] ?? '');

        if (empty($token)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'valid' => false,
                'message' => 'Reset token is required.'
            ]);
            exit;
        }

        // Validate token
        $validation = validatePasswordResetToken($token);

        // Prepare response
        $response = [
            'success' => $validation['valid'],
            'valid' => $validation['valid'],
            'message' => $validation['message']
        ];

        // Add username if token is valid
        if ($validation['valid'] && isset($validation['data']['username'])) {
            $response['username'] = $validation['data']['username'];
        }

        echo json_encode($response);
        break;

    // ------------------------------------------------------------------------
    // RESET PASSWORD
    // ------------------------------------------------------------------------
    case 'reset_password':
        // Verify CSRF token
        if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
            http_response_code(403);
            echo json_encode([
                'success' => false,
                'message' => 'Invalid security token. Please refresh the page and try again.'
            ]);
            exit;
        }

        // Get token and new password
        $token = trim($_POST['token'] ?? '');
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        // Validation
        if (empty($token)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Reset token is required.'
            ]);
            exit;
        }

        if (empty($newPassword)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'New password is required.'
            ]);
            exit;
        }

        if ($newPassword !== $confirmPassword) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Passwords do not match.'
            ]);
            exit;
        }

        if (strlen($newPassword) < 6) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Password must be at least 6 characters long.'
            ]);
            exit;
        }

        // Reset password
        $result = resetPasswordWithToken($token, $newPassword);

        // Set appropriate HTTP status code
        if ($result['success']) {
            http_response_code(200);
        } else {
            http_response_code(400);
        }

        echo json_encode($result);
        break;

    // ------------------------------------------------------------------------
    // GET PENDING MANUAL RESETS (Admin only)
    // ------------------------------------------------------------------------
    case 'get_pending_manual':
        // Check if user is logged in and is admin
        if (!isLoggedIn() || !hasRole('admin')) {
            http_response_code(403);
            echo json_encode([
                'success' => false,
                'message' => 'Access denied. Admin privileges required.'
            ]);
            exit;
        }

        $requests = getPendingManualResetRequests(50);

        echo json_encode([
            'success' => true,
            'count' => count($requests),
            'requests' => $requests
        ]);
        break;

    // ------------------------------------------------------------------------
    // CANCEL RESET REQUEST (Admin only)
    // ------------------------------------------------------------------------
    case 'cancel_request':
        // Check if user is logged in and is admin
        if (!isLoggedIn() || !hasRole('admin')) {
            http_response_code(403);
            echo json_encode([
                'success' => false,
                'message' => 'Access denied. Admin privileges required.'
            ]);
            exit;
        }

        // Verify CSRF token
        if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
            http_response_code(403);
            echo json_encode([
                'success' => false,
                'message' => 'Invalid security token.'
            ]);
            exit;
        }

        $requestId = (int)($_POST['request_id'] ?? 0);

        if ($requestId <= 0) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Invalid request ID.'
            ]);
            exit;
        }

        $success = cancelPasswordResetRequest($requestId);

        echo json_encode([
            'success' => $success,
            'message' => $success ? 'Reset request cancelled successfully.' : 'Failed to cancel request.'
        ]);
        break;

    // ------------------------------------------------------------------------
    // CANCEL RESET REQUESTS FOR USER (Admin only)
    // ------------------------------------------------------------------------
    case 'cancel_reset_for_user':
        // Check if user is logged in and is admin
        if (!isLoggedIn() || !hasRole('admin')) {
            http_response_code(403);
            echo json_encode([
                'success' => false,
                'message' => 'Access denied. Admin privileges required.'
            ]);
            exit;
        }

        // Verify CSRF token
        if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
            http_response_code(403);
            echo json_encode([
                'success' => false,
                'message' => 'Invalid security token.'
            ]);
            exit;
        }

        $userId = (int)($_POST['user_id'] ?? 0);

        if ($userId <= 0) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Invalid user ID.'
            ]);
            exit;
        }

        // Cancel all pending manual reset requests for this user
        $success = $db->query(
            "UPDATE password_reset_attempts
             SET status = 'cancelled'
             WHERE user_id = ?
             AND status = 'pending'
             AND request_type = 'manual_admin'",
            [$userId]
        );

        echo json_encode([
            'success' => (bool)$success,
            'message' => $success ? 'All reset requests cancelled successfully.' : 'Failed to cancel requests.'
        ]);
        break;

    // ------------------------------------------------------------------------
    // UNKNOWN ACTION
    // ------------------------------------------------------------------------
    default:
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Invalid action specified. Valid actions: request_reset, validate_token, reset_password'
        ]);
        break;
}
?>
