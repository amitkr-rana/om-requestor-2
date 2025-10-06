<?php
/**
 * Password Reset Page
 * Handles password reset using token from email
 */

session_start();

require_once 'includes/config.php';
require_once 'includes/functions.php';
require_once 'includes/password_reset_functions.php';

// Get token from URL
$token = $_GET['token'] ?? '';
$tokenValid = false;
$username = '';
$errorMessage = '';

// Validate token if provided
if (!empty($token)) {
    $validation = validatePasswordResetToken($token);
    $tokenValid = $validation['valid'];

    if ($tokenValid) {
        $username = $validation['data']['username'] ?? '';
    } else {
        $errorMessage = $validation['message'];
    }
} else {
    $errorMessage = 'No reset token provided.';
}

// Generate CSRF token
$csrfToken = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - <?php echo APP_NAME; ?></title>

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>

    <!-- Custom styles -->
    <style>
        .gradient-bg {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
    </style>
</head>
<body class="bg-gray-50 min-h-screen flex items-center justify-center p-4">
    <div class="w-full max-w-md">
        <!-- Logo/Header -->
        <div class="text-center mb-8">
            <h1 class="text-4xl font-bold gradient-bg bg-clip-text text-transparent">
                <?php echo APP_NAME; ?>
            </h1>
            <p class="text-gray-600 mt-2">Vehicle Maintenance System</p>
        </div>

        <!-- Reset Password Card -->
        <div class="bg-white rounded-lg shadow-xl overflow-hidden">
            <div class="gradient-bg p-6 text-white text-center">
                <h2 class="text-2xl font-bold">Reset Your Password</h2>
                <p class="mt-2 text-sm opacity-90">Enter your new password below</p>
            </div>

            <div class="p-8">
                <?php if ($tokenValid): ?>
                    <!-- Valid Token - Show Password Reset Form -->
                    <div class="mb-6 p-4 bg-blue-50 border border-blue-200 rounded-lg">
                        <p class="text-sm text-blue-800">
                            <strong>Username:</strong> <?php echo htmlspecialchars($username); ?>
                        </p>
                    </div>

                    <!-- Success Message -->
                    <div id="successMessage" class="hidden mb-6 p-4 bg-green-50 border border-green-200 rounded-lg">
                        <p class="text-sm text-green-800" id="successText"></p>
                    </div>

                    <!-- Error Message -->
                    <div id="errorMessage" class="hidden mb-6 p-4 bg-red-50 border border-red-200 rounded-lg">
                        <p class="text-sm text-red-800" id="errorText"></p>
                    </div>

                    <!-- Password Reset Form -->
                    <form id="resetPasswordForm" method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                        <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">

                        <div class="space-y-4">
                            <!-- New Password -->
                            <div>
                                <label for="new_password" class="block text-sm font-medium text-gray-700 mb-2">
                                    New Password
                                </label>
                                <input
                                    type="password"
                                    id="new_password"
                                    name="new_password"
                                    required
                                    minlength="6"
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent transition"
                                    placeholder="Enter new password (min. 6 characters)"
                                >
                            </div>

                            <!-- Confirm Password -->
                            <div>
                                <label for="confirm_password" class="block text-sm font-medium text-gray-700 mb-2">
                                    Confirm Password
                                </label>
                                <input
                                    type="password"
                                    id="confirm_password"
                                    name="confirm_password"
                                    required
                                    minlength="6"
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent transition"
                                    placeholder="Confirm new password"
                                >
                            </div>

                            <!-- Password Strength Indicator -->
                            <div id="passwordStrength" class="hidden">
                                <div class="flex items-center justify-between mb-1">
                                    <span class="text-xs text-gray-600">Password Strength:</span>
                                    <span id="strengthText" class="text-xs font-medium"></span>
                                </div>
                                <div class="w-full bg-gray-200 rounded-full h-2">
                                    <div id="strengthBar" class="h-2 rounded-full transition-all duration-300" style="width: 0%"></div>
                                </div>
                            </div>

                            <!-- Submit Button -->
                            <button
                                type="submit"
                                id="submitBtn"
                                class="w-full gradient-bg text-white py-3 rounded-lg font-semibold hover:opacity-90 transition duration-200 shadow-lg"
                            >
                                Reset Password
                            </button>
                        </div>
                    </form>

                <?php else: ?>
                    <!-- Invalid Token - Show Error -->
                    <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-lg">
                        <p class="text-sm text-red-800 font-medium">
                            <?php echo htmlspecialchars($errorMessage); ?>
                        </p>
                    </div>

                    <div class="text-center">
                        <p class="text-gray-600 mb-4">Please request a new password reset link.</p>
                        <a
                            href="index.php"
                            class="inline-block gradient-bg text-white px-6 py-3 rounded-lg font-semibold hover:opacity-90 transition"
                        >
                            Back to Login
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Back to Login Link -->
        <?php if ($tokenValid): ?>
            <div class="text-center mt-6">
                <a href="index.php" class="text-purple-600 hover:text-purple-800 font-medium">
                    Back to Login
                </a>
            </div>
        <?php endif; ?>
    </div>

    <script>
        // Password strength calculator
        function calculatePasswordStrength(password) {
            let strength = 0;
            if (password.length >= 6) strength += 25;
            if (password.length >= 10) strength += 25;
            if (/[a-z]/.test(password) && /[A-Z]/.test(password)) strength += 25;
            if (/\d/.test(password)) strength += 15;
            if (/[!@#$%^&*(),.?":{}|<>]/.test(password)) strength += 10;
            return Math.min(strength, 100);
        }

        // Update password strength indicator
        document.getElementById('new_password')?.addEventListener('input', function(e) {
            const password = e.target.value;
            const strengthIndicator = document.getElementById('passwordStrength');
            const strengthBar = document.getElementById('strengthBar');
            const strengthText = document.getElementById('strengthText');

            if (password.length > 0) {
                strengthIndicator.classList.remove('hidden');
                const strength = calculatePasswordStrength(password);

                // Update bar width
                strengthBar.style.width = strength + '%';

                // Update color and text
                if (strength < 40) {
                    strengthBar.className = 'h-2 rounded-full transition-all duration-300 bg-red-500';
                    strengthText.textContent = 'Weak';
                    strengthText.className = 'text-xs font-medium text-red-600';
                } else if (strength < 70) {
                    strengthBar.className = 'h-2 rounded-full transition-all duration-300 bg-yellow-500';
                    strengthText.textContent = 'Medium';
                    strengthText.className = 'text-xs font-medium text-yellow-600';
                } else {
                    strengthBar.className = 'h-2 rounded-full transition-all duration-300 bg-green-500';
                    strengthText.textContent = 'Strong';
                    strengthText.className = 'text-xs font-medium text-green-600';
                }
            } else {
                strengthIndicator.classList.add('hidden');
            }
        });

        // Form submission handler
        document.getElementById('resetPasswordForm')?.addEventListener('submit', async function(e) {
            e.preventDefault();

            const submitBtn = document.getElementById('submitBtn');
            const errorMessage = document.getElementById('errorMessage');
            const successMessage = document.getElementById('successMessage');
            const errorText = document.getElementById('errorText');
            const successText = document.getElementById('successText');

            // Hide messages
            errorMessage.classList.add('hidden');
            successMessage.classList.add('hidden');

            // Validate password match
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = document.getElementById('confirm_password').value;

            if (newPassword !== confirmPassword) {
                errorText.textContent = 'Passwords do not match.';
                errorMessage.classList.remove('hidden');
                return;
            }

            // Disable submit button
            submitBtn.disabled = true;
            submitBtn.textContent = 'Resetting Password...';

            try {
                const formData = new FormData(this);
                formData.append('action', 'reset_password');

                const response = await fetch('api/password_reset.php', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (data.success) {
                    // Show success message
                    successText.textContent = data.message;
                    successMessage.classList.remove('hidden');

                    // Hide form
                    this.style.display = 'none';

                    // Redirect to login after 3 seconds
                    setTimeout(() => {
                        window.location.href = 'index.php';
                    }, 3000);
                } else {
                    // Show error message
                    errorText.textContent = data.message;
                    errorMessage.classList.remove('hidden');

                    // Re-enable submit button
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Reset Password';
                }
            } catch (error) {
                console.error('Error:', error);
                errorText.textContent = 'An error occurred. Please try again.';
                errorMessage.classList.remove('hidden');

                // Re-enable submit button
                submitBtn.disabled = false;
                submitBtn.textContent = 'Reset Password';
            }
        });
    </script>
</body>
</html>
