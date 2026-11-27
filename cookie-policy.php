<?php include 'includes/header.php'; ?>

<main class="container py-5">
    <article class="auth-card cookie-policy">
        <h1 class="h2 mb-3">Cookie and session information</h1>
        <p>
            BookMyTicket uses essential storage to keep sign-in and core site functions working.
            When shown, the cookie notice lets you accept all cookies or allow necessary cookies only.
        </p>

        <h2 class="h5 mt-4">Essential session</h2>
        <p>
            After a verified Firebase sign-in, the site creates a server-side PHP session.
            Its HttpOnly, SameSite=Lax cookie contains only a session identifier; account details
            stay on the server. The session expires after inactivity and when the browser session ends.
            This cookie is required for sign-in and cannot be disabled while using an account.
        </p>

        <h2 class="h5 mt-4">Firebase authentication</h2>
        <p>
            Firebase Authentication remains the account and identity provider. Its web SDK uses
            browser storage to preserve sign-in state; this is required for login and is not an
            advertising or analytics cookie.
        </p>

        <h2 class="h5 mt-4">Cookie choices</h2>
        <p>
            A separate HttpOnly cookie remembers your choice for 180 days.
            This consent record is necessary so the site does not ask on every page. Optional
            analytics and preference cookies are not currently active, and no analytics or
            advertising scripts are loaded by this site.
        </p>

    </article>
</main>

<?php include 'includes/footer.php'; ?>
