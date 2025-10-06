<?php
/**
 * Password Reset System - Core Functions
 * Implements secure password reset with dual-flow email routing
 *
 * Security Features:
 * - Rate limiting (3 attempts per hour per username)
 * - Cryptographically secure tokens (64 chars)
 * - Token expiration (15 minutes)
 * - Username enumeration prevention
 * - IP and user agent logging
 * - CSRF protection
 */

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/config.php';

// ============================================================================
// CONSTANTS - Defined in config.php
// ============================================================================

// All password reset constants are now defined in includes/config.php:
// - PASSWORD_RESET_MAX_ATTEMPTS
// - PASSWORD_RESET_RATE_LIMIT_HOURS
// - PASSWORD_RESET_TOKEN_LENGTH
// - PASSWORD_RESET_TOKEN_EXPIRY_MINUTES
// - PASSWORD_RESET_ADMIN_EMAIL
// - PASSWORD_RESET_ADMIN_NAME
// - PASSWORD_RESET_SUCCESS_MESSAGE
// - PASSWORD_RESET_MANUAL_MESSAGE

// ============================================================================
// SECURITY FUNCTIONS
// ============================================================================

/**
 * Generate cryptographically secure reset token
 *
 * @return string 64-character hexadecimal token
 */
function generatePasswordResetToken() {
    return bin2hex(random_bytes(PASSWORD_RESET_TOKEN_LENGTH));
}

/**
 * Get client IP address (supports proxy headers)
 *
 * @return string Client IP address
 */
function getClientIP() {
    if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
        return $_SERVER['HTTP_CLIENT_IP'];
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        return $_SERVER['HTTP_X_FORWARDED_FOR'];
    } else {
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
}

/**
 * Get user agent
 *
 * @return string User agent string
 */
function getUserAgent() {
    return $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
}

/**
 * Calculate token expiration time
 *
 * @return string MySQL timestamp for token expiration
 */
function getTokenExpirationTime() {
    return date('Y-m-d H:i:s', strtotime('+' . PASSWORD_RESET_TOKEN_EXPIRY_MINUTES . ' minutes'));
}

// ============================================================================
// RATE LIMITING
// ============================================================================

/**
 * Check if user has exceeded rate limit
 *
 * @param string $username Username to check
 * @return bool True if rate limit exceeded, false otherwise
 */
function isPasswordResetRateLimited($username) {
    global $db;

    $cutoffTime = date('Y-m-d H:i:s', strtotime('-' . PASSWORD_RESET_RATE_LIMIT_HOURS . ' hours'));

    $count = $db->fetch(
        "SELECT COUNT(*) as attempt_count
         FROM password_reset_attempts
         WHERE username = ?
         AND created_at >= ?",
        [$username, $cutoffTime]
    );

    return ($count && $count['attempt_count'] >= PASSWORD_RESET_MAX_ATTEMPTS);
}

/**
 * Get remaining attempts before rate limit
 *
 * @param string $username Username to check
 * @return int Remaining attempts
 */
function getRemainingPasswordResetAttempts($username) {
    global $db;

    $cutoffTime = date('Y-m-d H:i:s', strtotime('-' . PASSWORD_RESET_RATE_LIMIT_HOURS . ' hours'));

    $count = $db->fetch(
        "SELECT COUNT(*) as attempt_count
         FROM password_reset_attempts
         WHERE username = ?
         AND created_at >= ?",
        [$username, $cutoffTime]
    );

    $attempts = $count ? $count['attempt_count'] : 0;
    return max(0, PASSWORD_RESET_MAX_ATTEMPTS - $attempts);
}

// ============================================================================
// USER LOOKUP
// ============================================================================

/**
 * Find user by username
 *
 * @param string $username Username to search
 * @return array|null User data or null if not found
 */
function findUserByUsername($username) {
    global $db;

    return $db->fetch(
        "SELECT u.id, u.username, u.email, u.full_name, u.phone, u.is_active, u.organization_id,
                o.name as organization_name
         FROM users_new u
         LEFT JOIN organizations_new o ON u.organization_id = o.id
         WHERE u.username = ?
         AND u.is_active = 1",
        [$username]
    );
}

/**
 * Check if user has a valid email address
 *
 * @param array $user User data array
 * @return bool True if user has valid email, false otherwise
 */
function userHasEmail($user) {
    return !empty($user['email']) && filter_var($user['email'], FILTER_VALIDATE_EMAIL);
}

// ============================================================================
// PASSWORD RESET REQUEST
// ============================================================================

/**
 * Create password reset request
 *
 * @param string $username Username requesting reset
 * @return array Response with success status and message
 */
function createPasswordResetRequest($username) {
    global $db;

    // Sanitize input
    $username = trim($username);

    if (empty($username)) {
        return [
            'success' => false,
            'message' => 'Username is required.'
        ];
    }

    // Check rate limit
    if (isPasswordResetRateLimited($username)) {
        return [
            'success' => false,
            'message' => 'Too many reset attempts. Please try again in ' . PASSWORD_RESET_RATE_LIMIT_HOURS . ' hour(s).'
        ];
    }

    // Find user
    $user = findUserByUsername($username);

    // Generate token
    $token = generatePasswordResetToken();
    $expiresAt = getTokenExpirationTime();
    $ipAddress = getClientIP();
    $userAgent = getUserAgent();

    // Determine request type based on email availability
    $requestType = 'manual_admin';
    $email = null;
    $userId = null;

    if ($user) {
        $userId = $user['id'];
        if (userHasEmail($user)) {
            $requestType = 'auto_email';
            $email = $user['email'];
        }
    }

    // Insert reset request
    $result = $db->query(
        "INSERT INTO password_reset_attempts
         (user_id, username, email, reset_token, token_expires_at, request_type, ip_address, user_agent)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
        [$userId, $username, $email, $token, $expiresAt, $requestType, $ipAddress, $userAgent]
    );

    if (!$result) {
        return [
            'success' => false,
            'message' => 'An error occurred. Please try again later.'
        ];
    }

    // Get the inserted record
    $requestId = $db->lastInsertId();

    // Route to appropriate email flow
    if ($user) {
        if ($requestType === 'auto_email') {
            // Send reset link to user's email
            $emailSent = sendPasswordResetEmail($user, $token);

            return [
                'success' => true,
                'message' => PASSWORD_RESET_SUCCESS_MESSAGE,
                'request_id' => $requestId,
                'request_type' => 'auto_email'
            ];
        } else {
            // Send notification to admin for manual reset
            $emailSent = sendManualResetNotification($user, $requestId);

            return [
                'success' => true,
                'message' => PASSWORD_RESET_MANUAL_MESSAGE,
                'request_id' => $requestId,
                'request_type' => 'manual_admin'
            ];
        }
    } else {
        // User not found - still return generic success message (prevent enumeration)
        return [
            'success' => true,
            'message' => PASSWORD_RESET_SUCCESS_MESSAGE,
            'request_id' => null,
            'request_type' => 'unknown'
        ];
    }
}

// ============================================================================
// TOKEN VALIDATION
// ============================================================================

/**
 * Validate password reset token
 *
 * @param string $token Reset token to validate
 * @return array Response with validity status and data
 */
function validatePasswordResetToken($token) {
    global $db;

    if (empty($token)) {
        return [
            'valid' => false,
            'message' => 'Invalid reset token.'
        ];
    }

    // Find token
    $resetRequest = $db->fetch(
        "SELECT pra.*, u.username, u.full_name, u.email
         FROM password_reset_attempts pra
         LEFT JOIN users_new u ON pra.user_id = u.id
         WHERE pra.reset_token = ?
         AND pra.status = 'pending'",
        [$token]
    );

    if (!$resetRequest) {
        return [
            'valid' => false,
            'message' => 'Invalid or already used reset token.'
        ];
    }

    // Check expiration
    if (strtotime($resetRequest['token_expires_at']) < time()) {
        // Mark as expired
        $db->query(
            "UPDATE password_reset_attempts
             SET status = 'expired'
             WHERE id = ?",
            [$resetRequest['id']]
        );

        return [
            'valid' => false,
            'message' => 'Reset token has expired. Please request a new one.'
        ];
    }

    // Token is valid
    return [
        'valid' => true,
        'message' => 'Token is valid.',
        'data' => $resetRequest
    ];
}

// ============================================================================
// PASSWORD RESET
// ============================================================================

/**
 * Reset user password using token
 *
 * @param string $token Reset token
 * @param string $newPassword New password
 * @return array Response with success status and message
 */
function resetPasswordWithToken($token, $newPassword) {
    global $db;

    // Validate token first
    $validation = validatePasswordResetToken($token);

    if (!$validation['valid']) {
        return [
            'success' => false,
            'message' => $validation['message']
        ];
    }

    // Validate password
    if (empty($newPassword) || strlen($newPassword) < 6) {
        return [
            'success' => false,
            'message' => 'Password must be at least 6 characters long.'
        ];
    }

    $resetRequest = $validation['data'];

    if (!$resetRequest['user_id']) {
        return [
            'success' => false,
            'message' => 'Invalid reset request.'
        ];
    }

    // Hash new password
    $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

    // Start transaction
    $db->beginTransaction();

    try {
        // Update user password
        $db->query(
            "UPDATE users_new
             SET password = ?,
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = ?",
            [$hashedPassword, $resetRequest['user_id']]
        );

        // Mark token as used
        $db->query(
            "UPDATE password_reset_attempts
             SET status = 'used',
                 used_at = CURRENT_TIMESTAMP
             WHERE id = ?",
            [$resetRequest['id']]
        );

        // Invalidate all other pending tokens for this user
        $db->query(
            "UPDATE password_reset_attempts
             SET status = 'cancelled'
             WHERE user_id = ?
             AND status = 'pending'
             AND id != ?",
            [$resetRequest['user_id'], $resetRequest['id']]
        );

        $db->commit();

        return [
            'success' => true,
            'message' => 'Password has been reset successfully. You can now log in with your new password.'
        ];

    } catch (Exception $e) {
        $db->rollback();
        error_log("Password reset error: " . $e->getMessage());

        return [
            'success' => false,
            'message' => 'An error occurred while resetting your password. Please try again.'
        ];
    }
}

// ============================================================================
// ADMIN FUNCTIONS
// ============================================================================

/**
 * Get count of pending manual reset requests
 *
 * @return int Count of pending manual requests
 */
function getPendingManualResetCount() {
    global $db;

    $result = $db->fetch(
        "SELECT COUNT(*) as count
         FROM password_reset_attempts
         WHERE request_type = 'manual_admin'
         AND status = 'pending'"
    );

    return $result ? (int)$result['count'] : 0;
}

/**
 * Get all pending manual reset requests
 *
 * @param int $limit Maximum number of records to return
 * @return array List of pending manual reset requests
 */
function getPendingManualResetRequests($limit = 50) {
    global $db;

    return $db->fetchAll(
        "SELECT pra.*, u.full_name, u.email, u.phone
         FROM password_reset_attempts pra
         LEFT JOIN users_new u ON pra.user_id = u.id
         WHERE pra.request_type = 'manual_admin'
         AND pra.status = 'pending'
         ORDER BY pra.created_at DESC
         LIMIT ?",
        [$limit]
    );
}

/**
 * Cancel a password reset request (admin action)
 *
 * @param int $requestId Request ID to cancel
 * @return bool Success status
 */
function cancelPasswordResetRequest($requestId) {
    global $db;

    return $db->query(
        "UPDATE password_reset_attempts
         SET status = 'cancelled'
         WHERE id = ?",
        [$requestId]
    );
}

// ============================================================================
// EMAIL HELPER WRAPPERS
// ============================================================================

/**
 * Send password reset email to user
 * Note: Actual implementation is in email.php
 *
 * @param array $user User data
 * @param string $token Reset token
 * @return bool Success status
 */
function sendPasswordResetEmail($user, $token) {
    global $emailService;

    if (isset($emailService) && method_exists($emailService, 'sendPasswordResetEmail')) {
        return $emailService->sendPasswordResetEmail($user, $token);
    }

    return false;
}

/**
 * Send manual reset notification to admin
 * Note: Actual implementation is in email.php
 *
 * @param array $user User data
 * @param int $requestId Request ID
 * @return bool Success status
 */
function sendManualResetNotification($user, $requestId) {
    global $emailService;

    if (isset($emailService) && method_exists($emailService, 'sendManualResetNotification')) {
        return $emailService->sendManualResetNotification($user, $requestId);
    }

    return false;
}

// ============================================================================
// CLEANUP FUNCTIONS (Optional - for maintenance)
// ============================================================================

/**
 * Clean up expired tokens (can be run via cron job)
 *
 * @return int Number of tokens cleaned up
 */
function cleanupExpiredPasswordResetTokens() {
    global $db;

    $result = $db->query(
        "UPDATE password_reset_attempts
         SET status = 'expired'
         WHERE status = 'pending'
         AND token_expires_at < NOW()"
    );

    return $result ? $result->rowCount() : 0;
}

/**
 * Delete old password reset attempts (older than 30 days)
 *
 * @param int $daysOld Number of days to keep (default 30)
 * @return int Number of records deleted
 */
function deleteOldPasswordResetAttempts($daysOld = 30) {
    global $db;

    $cutoffDate = date('Y-m-d H:i:s', strtotime('-' . $daysOld . ' days'));

    $result = $db->query(
        "DELETE FROM password_reset_attempts
         WHERE created_at < ?",
        [$cutoffDate]
    );

    return $result ? $result->rowCount() : 0;
}
?>
