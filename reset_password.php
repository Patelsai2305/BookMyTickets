<?php include 'includes/header.php'; ?>

<div class="container" style="padding: 5rem 5%; display: flex; justify-content: center;">
    <div class="auth-card" style="background: var(--card-dark); padding: 3rem; border-radius: 12px; width: 100%; max-width: 420px; border: 1px solid var(--border-color);">
        <h2 style="margin-bottom: 0.5rem; text-align: center;">Set a New Password</h2>
        <p id="reset-description" style="text-align: center; color: var(--text-muted); font-size: 0.9rem; margin-bottom: 2rem;">
            Verifying your password reset link...
        </p>

        <div id="reset-message" role="status" aria-live="polite" style="display: none; padding: 0.8rem; border-radius: 6px; margin-bottom: 1.5rem; font-size: 0.9rem; text-align: center;"></div>

        <form id="reset-form" style="display: none;">
            <div class="form-group mb-3">
                <label for="new-password">New Password</label>
                <input type="password" id="new-password" class="form-control" autocomplete="new-password" minlength="6" required>
            </div>
            <div class="form-group mb-4">
                <label for="confirm-password">Confirm New Password</label>
                <input type="password" id="confirm-password" class="form-control" autocomplete="new-password" minlength="6" required>
            </div>
            <button type="submit" id="reset-submit" class="btn btn-primary" style="width: 100%; padding: 0.9rem;">Update Password</button>
        </form>

        <p id="login-link" style="display: none; margin-top: 1.5rem; text-align: center;">
            <a href="login.php" style="color: var(--accent);">Continue to Sign In</a>
        </p>
    </div>
</div>

<script type="module">
    import {
        auth,
        verifyPasswordResetCode,
        confirmPasswordReset
    } from './assets/js/firebase-config.js?v=3';

    const resetForm = document.getElementById('reset-form');
    const resetMessage = document.getElementById('reset-message');
    const resetDescription = document.getElementById('reset-description');
    const submitButton = document.getElementById('reset-submit');
    const loginLink = document.getElementById('login-link');
    const actionParams = new URLSearchParams(window.location.search);
    const actionCode = actionParams.get('oobCode');
    let verifiedEmail = '';

    function showMessage(message, isError = false) {
        resetMessage.style.display = 'block';
        resetMessage.style.background = isError ? 'rgba(229, 9, 20, 0.15)' : 'rgba(16, 185, 129, 0.15)';
        resetMessage.style.color = isError ? '#e50914' : '#10b981';
        resetMessage.textContent = message;
    }

    function showInvalidLink() {
        resetForm.style.display = 'none';
        resetDescription.textContent = 'This password reset link is invalid or has expired. Request a new one to continue.';
        showMessage('Your reset link can no longer be used.', true);
        loginLink.style.display = 'block';
    }

    async function initializeReset() {
        if (actionParams.get('mode') !== 'resetPassword' || !actionCode) {
            showInvalidLink();
            return;
        }

        try {
            verifiedEmail = await verifyPasswordResetCode(auth, actionCode);
            resetDescription.textContent = `Choose a new password for ${verifiedEmail}.`;
            resetForm.style.display = 'block';
        } catch (error) {
            console.error('Password reset link verification failed:', error);
            showInvalidLink();
        }
    }

    resetForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const password = document.getElementById('new-password').value;
        const confirmation = document.getElementById('confirm-password').value;

        if (password !== confirmation) {
            showMessage('The passwords do not match.', true);
            return;
        }

        submitButton.disabled = true;
        submitButton.textContent = 'Updating...';
        try {
            await confirmPasswordReset(auth, actionCode, password);
            resetForm.style.display = 'none';
            resetDescription.textContent = 'Your password has been updated.';
            showMessage('Password changed successfully. Redirecting you to sign in...');
            loginLink.style.display = 'block';
            window.setTimeout(() => {
                window.location.replace('login.php?passwordReset=complete');
            }, 1800);
        } catch (error) {
            console.error('Password update failed:', error);
            if (error.code === 'auth/weak-password') {
                showMessage('Choose a stronger password with at least 6 characters.', true);
            } else if (error.code === 'auth/expired-action-code' || error.code === 'auth/invalid-action-code') {
                showInvalidLink();
            } else {
                showMessage('Unable to update your password. Please try again or request a new reset link.', true);
            }
        } finally {
            submitButton.disabled = false;
            submitButton.textContent = 'Update Password';
        }
    });

    initializeReset();
</script>

<?php include 'includes/footer.php'; ?>
