for (const form of document.querySelectorAll('form[data-csrf-url]')) {
    const submit = form.querySelector('[type="submit"]');
    const error = form.querySelector('[data-pin-error]');

    function reset() {
        submit.disabled = false;
        error.hidden = true;
    }

    window.addEventListener('pageshow', reset);
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (submit.disabled) return;

        submit.disabled = true;
        error.hidden = true;

        const destination = form.action;
        const pin = form.elements.pin_acceso.value;
        try {
            const response = await fetch(form.dataset.csrfUrl, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
            });
            if (!response.ok) throw new Error('CSRF');
            const { token } = await response.json();
            if (typeof token !== 'string' || !token) throw new Error('CSRF');

            if (form.action !== destination || form.elements.pin_acceso.value !== pin || !form.getClientRects().length) {
                reset();
                return;
            }
            form.elements._token.value = token;
            form.submit();
        } catch {
            submit.disabled = false;
            error.textContent = 'No se pudo actualizar la sesión. Vuelve a intentar.';
            error.hidden = false;
        }
    });
}
