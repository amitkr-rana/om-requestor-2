/**
 * Password Reset Modal - Om Engineers
 * Handles forgot password functionality with Material Design
 */

class PasswordResetModal {
    constructor() {
        this.modal = null;
        this.form = null;
        this.isOpen = false;
        this.csrfToken = null;
        this.init();
    }

    init() {
        // Wait for DOM to be ready
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', () => this.setupModal());
        } else {
            this.setupModal();
        }
    }

    setupModal() {
        // Get modal element
        this.modal = document.getElementById('passwordResetModal');
        this.form = document.getElementById('passwordResetForm');

        if (!this.modal || !this.form) {
            console.error('Password reset modal or form not found');
            return;
        }

        // Setup event listeners
        this.attachEventListeners();

        // Get CSRF token from page
        this.csrfToken = this.getCSRFToken();
    }

    attachEventListeners() {
        // Open modal link
        const forgotPasswordLink = document.getElementById('forgotPasswordLink');
        if (forgotPasswordLink) {
            forgotPasswordLink.addEventListener('click', (e) => {
                e.preventDefault();
                this.open();
            });
        }

        // Close button
        const closeBtn = this.modal.querySelector('.modal-close-btn');
        if (closeBtn) {
            closeBtn.addEventListener('click', () => this.close());
        }

        // Overlay click
        const overlay = this.modal.querySelector('.modal-overlay-bg');
        if (overlay) {
            overlay.addEventListener('click', () => this.close());
        }

        // Form submission
        this.form.addEventListener('submit', (e) => {
            e.preventDefault();
            this.handleSubmit();
        });

        // ESC key to close
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && this.isOpen) {
                this.close();
            }
        });

        // Focus trap
        this.setupFocusTrap();
    }

    setupFocusTrap() {
        const modalContent = this.modal.querySelector('.modal-content-wrapper');
        if (!modalContent) return;

        modalContent.addEventListener('keydown', (e) => {
            if (e.key !== 'Tab' || !this.isOpen) return;

            const focusableElements = modalContent.querySelectorAll(
                'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'
            );

            const firstElement = focusableElements[0];
            const lastElement = focusableElements[focusableElements.length - 1];

            if (e.shiftKey && document.activeElement === firstElement) {
                e.preventDefault();
                lastElement.focus();
            } else if (!e.shiftKey && document.activeElement === lastElement) {
                e.preventDefault();
                firstElement.focus();
            }
        });
    }

    open() {
        if (!this.modal) return;

        this.isOpen = true;
        this.modal.classList.add('modal-active');
        document.body.style.overflow = 'hidden';

        // Reset form
        this.resetForm();

        // Focus username input
        setTimeout(() => {
            const usernameInput = this.modal.querySelector('#resetUsername');
            if (usernameInput) {
                usernameInput.focus();
            }
        }, 100);

        // Announce to screen readers
        this.announceToScreenReader('Password reset dialog opened');
    }

    close() {
        if (!this.modal) return;

        this.isOpen = false;
        this.modal.classList.remove('modal-active');
        document.body.style.overflow = '';

        // Reset form after animation
        setTimeout(() => this.resetForm(), 300);

        // Return focus to forgot password link
        const forgotPasswordLink = document.getElementById('forgotPasswordLink');
        if (forgotPasswordLink) {
            forgotPasswordLink.focus();
        }

        // Announce to screen readers
        this.announceToScreenReader('Password reset dialog closed');
    }

    resetForm() {
        if (!this.form) return;

        this.form.reset();
        this.hideMessage();
        this.setButtonState('default');

        // Clear Material Design input states
        const inputs = this.form.querySelectorAll('input');
        inputs.forEach(input => {
            input.classList.remove('has-value');
            const inputField = input.closest('.input-field');
            if (inputField) {
                inputField.classList.remove('focused');
            }
        });
    }

    async handleSubmit() {
        const username = document.getElementById('resetUsername').value.trim();

        // Validation
        if (!username) {
            this.showMessage('Please enter your username', 'error');
            return;
        }

        // Update UI to loading state
        this.setButtonState('loading');
        this.hideMessage();

        try {
            // Make API request
            const response = await this.sendResetRequest(username);

            if (response.success) {
                this.showMessage(
                    response.message || 'If your username exists, you will receive reset instructions.',
                    'success'
                );
                this.setButtonState('success');

                // Auto-close after 3 seconds
                setTimeout(() => {
                    this.close();
                }, 3000);
            } else {
                this.showMessage(
                    response.message || 'An error occurred. Please try again.',
                    'error'
                );
                this.setButtonState('default');
            }
        } catch (error) {
            console.error('Password reset error:', error);
            this.showMessage(
                'Unable to connect to the server. Please check your internet connection and try again.',
                'error'
            );
            this.setButtonState('default');
        }
    }

    async sendResetRequest(username) {
        const formData = new FormData();
        formData.append('action', 'request_reset');
        formData.append('username', username);
        formData.append('csrf_token', this.csrfToken);

        const response = await fetch('api/password_reset.php', {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        });

        if (!response.ok) {
            // Try to parse error response
            try {
                const errorData = await response.json();
                return errorData;
            } catch (e) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
        }

        return await response.json();
    }

    setButtonState(state) {
        const button = this.form.querySelector('.submit-btn');
        const buttonText = button.querySelector('.btn-text');
        const buttonIcon = button.querySelector('.material-icons');

        if (!button || !buttonText || !buttonIcon) return;

        switch (state) {
            case 'loading':
                button.disabled = true;
                button.classList.add('btn-loading');
                buttonIcon.textContent = 'hourglass_empty';
                buttonIcon.classList.add('spinning');
                buttonText.textContent = 'Sending...';
                break;

            case 'success':
                button.disabled = true;
                button.classList.remove('btn-loading');
                button.classList.add('btn-success-state');
                buttonIcon.textContent = 'check_circle';
                buttonIcon.classList.remove('spinning');
                buttonText.textContent = 'Sent';
                break;

            case 'default':
            default:
                button.disabled = false;
                button.classList.remove('btn-loading', 'btn-success-state');
                buttonIcon.textContent = 'send';
                buttonIcon.classList.remove('spinning');
                buttonText.textContent = 'Request Reset';
                break;
        }
    }

    showMessage(message, type = 'info') {
        const messageContainer = this.modal.querySelector('.modal-message');
        if (!messageContainer) return;

        const iconMap = {
            success: 'check_circle',
            error: 'error',
            warning: 'warning',
            info: 'info'
        };

        const icon = iconMap[type] || iconMap.info;

        messageContainer.innerHTML = `
            <span class="material-icons">${icon}</span>
            <span class="message-text">${this.escapeHtml(message)}</span>
        `;

        messageContainer.className = `modal-message modal-message-${type} modal-message-visible`;

        // Announce to screen readers
        this.announceToScreenReader(message);
    }

    hideMessage() {
        const messageContainer = this.modal.querySelector('.modal-message');
        if (messageContainer) {
            messageContainer.classList.remove('modal-message-visible');
            messageContainer.innerHTML = '';
        }
    }

    getCSRFToken() {
        // Try to get from hidden input in the login form
        const csrfInput = document.querySelector('input[name="csrf_token"]');
        if (csrfInput) {
            return csrfInput.value;
        }

        // Fallback: try to get from meta tag
        const csrfMeta = document.querySelector('meta[name="csrf-token"]');
        if (csrfMeta) {
            return csrfMeta.getAttribute('content');
        }

        console.warn('CSRF token not found');
        return '';
    }

    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    announceToScreenReader(message) {
        // Create or update ARIA live region
        let liveRegion = document.getElementById('password-reset-announcer');

        if (!liveRegion) {
            liveRegion = document.createElement('div');
            liveRegion.id = 'password-reset-announcer';
            liveRegion.setAttribute('role', 'status');
            liveRegion.setAttribute('aria-live', 'polite');
            liveRegion.setAttribute('aria-atomic', 'true');
            liveRegion.style.cssText = `
                position: absolute;
                left: -10000px;
                width: 1px;
                height: 1px;
                overflow: hidden;
            `;
            document.body.appendChild(liveRegion);
        }

        liveRegion.textContent = message;

        // Clear after announcement
        setTimeout(() => {
            liveRegion.textContent = '';
        }, 1000);
    }
}

// Add spinning animation for loading icon
if (!document.querySelector('#password-reset-styles')) {
    const style = document.createElement('style');
    style.id = 'password-reset-styles';
    style.textContent = `
        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        .material-icons.spinning {
            animation: spin 1s linear infinite;
        }

        .btn-loading {
            opacity: 0.7;
            cursor: wait;
        }

        .btn-success-state {
            background-color: var(--md-sys-color-success) !important;
        }
    `;
    document.head.appendChild(style);
}

// Initialize on load
const passwordResetModal = new PasswordResetModal();

// Export for global access
window.PasswordResetModal = passwordResetModal;
