    <?php
    require_once __DIR__ . '/site-cookies.php';
    $bmtConsent = bmtCookieConsent();
    $bmtReturnTo = (string) ($_SERVER['REQUEST_URI'] ?? bmtAppBasePath());
    $bmtEscape = static function (string $value): string {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    };
    ?>
    <footer>
        <div class="footer-content">
            <p>&copy; 2024 BookMyTicket. All rights reserved.</p>
            <p>Syncing your entertainment across Web & Mobile.</p>
        </div>
    </footer>
    <section
        id="cookie-consent-banner"
        class="cookie-consent-banner"
        role="region"
        aria-live="polite"
        aria-labelledby="cookie-consent-title"
        aria-describedby="cookie-consent-description"
        <?= $bmtConsent['saved'] ? 'hidden' : '' ?>
    >
        <div class="cookie-consent-content">
            <div>
                <h2 id="cookie-consent-title">Cookie notice</h2>
                <p id="cookie-consent-description">
                    We use essential cookies to keep sign-in working. Optional cookies are not currently used.
                    <a href="<?= $bmtEscape(bmtAppBasePath() . 'cookie-policy.php') ?>">Cookie details</a>
                </p>
            </div>
            <div class="cookie-consent-actions">
                <form method="post" action="<?= $bmtEscape(bmtAppBasePath() . 'cookie-consent.php') ?>">
                    <input type="hidden" name="return_to" value="<?= $bmtEscape($bmtReturnTo) ?>">
                    <button class="btn btn-primary" type="submit" name="choice" value="all">Accept all cookies</button>
                </form>
                <form method="post" action="<?= $bmtEscape(bmtAppBasePath() . 'cookie-consent.php') ?>">
                    <input type="hidden" name="return_to" value="<?= $bmtEscape($bmtReturnTo) ?>">
                    <button class="btn btn-outline" type="submit" name="choice" value="necessary">Necessary only</button>
                </form>
            </div>
        </div>
    </section>
    <?php
    $bmtScriptDirectory = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? ''))), '/');
    if ($bmtScriptDirectory === '.' || $bmtScriptDirectory === '/') {
        $bmtScriptDirectory = '';
    }
    $bmtSyncTriggerUrl = $bmtScriptDirectory . '/sync/auto-sync.php';
    ?>
    <script>
        (() => {
            const localHosts = ['localhost', '127.0.0.1', '[::1]'];
            if (!localHosts.includes(window.location.hostname)) return;

            const triggerUrl = <?= json_encode($bmtSyncTriggerUrl, JSON_UNESCAPED_SLASHES) ?>;
            const storageKey = 'bmt-sql-sync-trigger-at';
            const triggerIfDue = () => {
                const previousAttempt = Number(sessionStorage.getItem(storageKey) || 0);
                if (Date.now() - previousAttempt < 30000) return;
                sessionStorage.setItem(storageKey, String(Date.now()));
                fetch(triggerUrl, {
                    method: 'POST',
                    headers: { 'X-BMT-Sync': '1' },
                    credentials: 'same-origin',
                    keepalive: true
                }).catch(() => {});
            };

            triggerIfDue();
            window.setInterval(triggerIfDue, 30000);
        })();
    </script>
</body>
</html>
