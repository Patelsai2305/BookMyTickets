<?php include 'includes/header.php'; ?>

<div class="container d-flex justify-content-center align-items-center" style="min-height: 70vh;">
    <div class="auth-card">
        <h2 class="text-center mb-4">Login to BookMyTicket</h2>
        <form id="login-form">
            <div class="form-group mb-3">
                <label class="form-label">Email Address</label>
                <input type="email" id="email" name="email" class="form-control" autocomplete="username" required placeholder="name@example.com">
            </div>
            <div class="form-group mb-4">
                <label class="form-label">Password</label>
                <input type="password" id="password" name="password" class="form-control" autocomplete="current-password" required placeholder="••••••••">
                <div class="text-end mt-2">
                    <a href="forgot_password.php" class="text-danger small text-decoration-none">Forgot password?</a>
                </div>
            </div>
            <button id="login-submit" type="submit" class="btn btn-primary w-100 py-3 fw-bold">Login</button>
        </form>

        <div id="loginError" class="alert alert-danger d-none mt-3 small text-center" role="alert" aria-live="assertive"></div>

        <p class="text-center mt-4 text-muted small">
            Don't have an account? <a href="register.php" class="text-danger fw-bold text-decoration-none">Sign Up</a>
        </p>
    </div>
</div>

<script type="module">
    import { auth, db, doc, getDoc, onAuthStateChanged, signInWithEmailAndPassword, sendEmailVerification, signOut, clearPhpSession, syncPhpSession } from './assets/js/firebase-config.js?v=3';

    const loginForm = document.getElementById('login-form');
    const loginButton = document.getElementById('login-submit');
    const errorDiv = document.getElementById('loginError');
    let loginAttemptInProgress = false;
    let initialAuthResolved = false;

    function getPostLoginUrl() {
        const redirect = new URLSearchParams(window.location.search).get('redirect');
        if (!redirect) return new URL('index.php', window.location.href).href;

        const target = new URL(redirect, window.location.href);
        return target.origin === window.location.origin
            ? target.href
            : new URL('index.php', window.location.href).href;
    }

    function getLoginErrorMessage(error) {
        const authErrors = {
            'auth/invalid-credential': 'Email or password is incorrect.',
            'auth/wrong-password': 'Email or password is incorrect.',
            'auth/user-not-found': 'Email or password is incorrect.',
            'auth/invalid-email': 'Enter a valid email address.',
            'auth/user-disabled': 'This account is disabled. Contact support.',
            'auth/too-many-requests': 'Too many sign-in attempts. Wait a few minutes and try again.',
            'auth/network-request-failed': 'Could not reach the sign-in service. Check your internet connection and try again.'
        };
        return authErrors[error?.code] || `Sign-in failed: ${error?.message || 'Please try again.'}`;
    }

    onAuthStateChanged(auth, (user) => {
        if (initialAuthResolved) return;
        initialAuthResolved = true;
        if (!user || loginAttemptInProgress) return;

        if (!user.emailVerified) {
            window.location.replace('verify_email.php');
            return;
        }

        window.location.replace(getPostLoginUrl());
    });

    loginForm.onsubmit = async (e) => {
        e.preventDefault();
        const email = document.getElementById('email').value.trim();
        const password = document.getElementById('password').value;

        errorDiv.classList.add('d-none');
        errorDiv.textContent = '';
        loginAttemptInProgress = true;
        loginButton.disabled = true;
        loginButton.textContent = 'Signing in...';
        let signedInUser = null;

        try {
            const cred = await signInWithEmailAndPassword(auth, email, password);
            signedInUser = cred.user;

            if (!cred.user.emailVerified) {
                await sendEmailVerification(cred.user);
                window.location.href = 'verify_email.php';
                return;
            }

            await syncPhpSession(cred.user);

            let isAdmin = false;
            try {
                const userDoc = await getDoc(doc(db, 'Users', cred.user.uid));
                const userData = userDoc.exists() ? userDoc.data() : {};
                isAdmin = userData.role === 'admin' || userData.isAdmin === true || userData.isAdmin === 'true';
            } catch (profileError) {
                console.error('Sign-in succeeded, but the user profile could not be loaded:', profileError);
            }

            if (isAdmin) {
                window.location.replace('admin/index.php');
                return;
            }

            window.location.replace(getPostLoginUrl());
        } catch (error) {
            if (signedInUser && auth.currentUser && auth.currentUser.uid === signedInUser.uid) {
                await clearPhpSession().catch((cleanupError) => {
                    console.error('Unable to clear the server session after a failed sign-in:', cleanupError);
                });
                await signOut(auth).catch((cleanupError) => {
                    console.error('Unable to sign out after a failed sign-in:', cleanupError);
                });
            }
            errorDiv.textContent = getLoginErrorMessage(error);
            errorDiv.classList.remove('d-none');
        } finally {
            loginAttemptInProgress = false;
            loginButton.disabled = false;
            loginButton.textContent = 'Login';
        }
    };
</script>

<?php include 'includes/footer.php'; ?>
