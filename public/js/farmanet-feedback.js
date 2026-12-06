(() => {
    const audio = document.getElementById('farmanet-chime');
    const welcome = document.getElementById('farmanet-welcome-chime');
    const intro = document.getElementById('farmanet-intro');
    const toggles = document.querySelectorAll('[data-farmanet-sound-toggle]');
    const preferenceKey = 'farmanet:sound-muted';
    const introKey = 'farmanet:intro-shown';
    const introVersion = '3';
    const introDuration = 1100;
    const confirmation = audio && ['login', 'sale'].includes(audio.dataset.event) ? audio.dataset.event : null;

    let muted = false;
    try {
        muted = localStorage.getItem(preferenceKey) === '1';
    } catch {
        // The confirmation preference remains available for this page.
    }

    function setMuted(value) {
        muted = value;
        if (muted && audio) audio.pause();

        for (const toggle of toggles) {
            toggle.setAttribute('aria-pressed', String(!muted));
        }
    }

    function playConfirmation() {
        if (!confirmation || muted) return;

        audio.src = audio.dataset[confirmation];
        audio.volume = .55;
        void audio.play().catch(error => {
            if (error.name !== 'NotAllowedError' || muted) return;

            const listeners = new AbortController();
            const options = { capture: true, signal: listeners.signal };
            function retry(event) {
                if (event.target.closest?.('[data-farmanet-sound-toggle]')) return;
                if (navigator.userActivation?.isActive === false) return;

                listeners.abort();
                if (!muted) void audio.play().catch(() => {});
            }
            document.addEventListener('click', retry, options);
            document.addEventListener('keydown', retry, options);
        });
    }

    setMuted(muted);
    for (const toggle of toggles) {
        toggle.hidden = false;
        toggle.addEventListener('click', () => {
            setMuted(!muted);
            try {
                localStorage.setItem(preferenceKey, muted ? '1' : '0');
            } catch {
                // The current confirmation preference still applies.
            }
        });
    }

    let introSeen = false;
    try {
        introSeen = sessionStorage.getItem(introKey) === introVersion;
    } catch {
        // Play the welcome even when session storage is unavailable.
    }

    if (introSeen || typeof intro?.showModal !== 'function') {
        playConfirmation();
        return;
    }

    const action = intro.querySelector('.farmanet-intro-action');
    const continueButton = action.querySelector('button');
    const closeIntro = () => {
        if (intro.open) intro.close();
    };
    const showContinue = () => {
        action.hidden = false;
        continueButton.focus();
    };

    intro.addEventListener('cancel', event => event.preventDefault());
    intro.addEventListener('close', () => {
        try {
            sessionStorage.setItem(introKey, introVersion);
        } catch {
            // The intro can still close when session storage is unavailable.
        }
        playConfirmation();
    }, { once: true });

    intro.showModal();
    welcome.volume = .55;

    const playbackTimeout = setTimeout(showContinue, 2000);
    continueButton.addEventListener('click', () => {
        continueButton.disabled = true;
        void welcome.play().catch(() => {});
        setTimeout(closeIntro, introDuration);
    }, { once: true });

    void welcome.play().then(() => {
        clearTimeout(playbackTimeout);
        setTimeout(closeIntro, introDuration);
    }, error => {
        clearTimeout(playbackTimeout);
        if (error.name === 'NotAllowedError') {
            showContinue();
        } else {
            setTimeout(closeIntro, introDuration);
        }
    });
})();
