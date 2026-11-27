const consentEndpoint = new URL('../../cookie-consent.php', import.meta.url);
const policyUrl = new URL('../../cookie-policy.php', import.meta.url);

function createChoiceForm(choice, label, returnTo) {
    const form = document.createElement('form');
    form.method = 'post';
    form.action = consentEndpoint.href;
    form.append(...[
        ['return_to', returnTo],
        ['choice', choice]
    ].map(([name, value]) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        return input;
    }));

    const button = document.createElement('button');
    button.className = choice === 'all' ? 'btn btn-primary' : 'btn btn-outline';
    button.type = 'submit';
    button.textContent = label;
    form.append(button);
    return form;
}

function createCookieBanner(consentState) {
    const banner = document.createElement('section');
    banner.id = 'cookie-consent-banner';
    banner.className = 'cookie-consent-banner';
    banner.setAttribute('role', 'region');
    banner.setAttribute('aria-live', 'polite');
    banner.setAttribute('aria-labelledby', 'cookie-consent-title');
    banner.setAttribute('aria-describedby', 'cookie-consent-description');
    banner.hidden = consentState.saved;

    const content = document.createElement('div');
    content.className = 'cookie-consent-content';

    const description = document.createElement('div');
    description.innerHTML = '<h2 id="cookie-consent-title">Cookie notice</h2><p id="cookie-consent-description">We use essential cookies to keep sign-in working. Optional cookies are not currently used.</p>';
    const policyLink = document.createElement('a');
    policyLink.href = policyUrl.href;
    policyLink.textContent = 'Cookie details';
    description.querySelector('p').append(' ', policyLink);
    content.append(description);

    const returnTo = window.location.pathname + window.location.search;
    const actions = document.createElement('div');
    actions.className = 'cookie-consent-actions';
    actions.append(
        createChoiceForm('all', 'Accept all cookies', returnTo),
        createChoiceForm('necessary', 'Necessary only', returnTo)
    );
    content.append(actions);

    banner.append(content);

    document.body.append(banner);
    return banner;
}

async function initializeCookieConsent() {
    const existingBanner = document.getElementById('cookie-consent-banner');
    if (existingBanner) return;

    const response = await fetch(consentEndpoint, {
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { Accept: 'application/json' }
    });
    if (!response.ok) {
        throw new Error('Cookie choices could not be loaded.');
    }

    const consentState = await response.json();
    createCookieBanner(consentState);
}

initializeCookieConsent().catch((error) => {
    console.error('Unable to initialize cookie choices:', error);
});
