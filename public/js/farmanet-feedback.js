(() => {
    const audio = document.getElementById('farmanet-chime');
    const intro = document.getElementById('farmanet-intro');
    const toggles = document.querySelectorAll('[data-farmanet-sound-toggle]');
    const preferenceKey = 'farmanet:sound-muted';
    const introKey = 'farmanet:intro-shown';
    const confirmation = ['login', 'sale'].includes(audio.dataset.event) ? audio.dataset.event : null;

    let muted = false;
    let pending = null;
    try {
        muted = localStorage.getItem(preferenceKey) === '1';
    } catch {
        // The control remains available for this page if storage is blocked.
    }

    function setMuted(value) {
        muted = value;
        if (muted) {
            audio.pause();
            pending = null;
        }
        for (const toggle of toggles) {
            toggle.setAttribute('aria-pressed', String(!muted));
            toggle.querySelector('[data-sound-icon]').textContent = muted ? '🔇' : '🔊';
        }
    }

    function play(name) {
        if (muted) return Promise.resolve(false);

        audio.src = audio.dataset[name];
        audio.volume = .55;
        return audio.play().then(() => true, () => false);
    }

    function rememberMuted(value) {
        setMuted(value);
        try {
            localStorage.setItem(preferenceKey, muted ? '1' : '0');
        } catch {
            // Saving is optional. Playback and the current choice still work.
        }
    }

    function playPending(event) {
        if (!pending || event.target.closest?.('[data-farmanet-sound-toggle]')) return;
        const sound = pending;
        pending = null;
        void play(sound);
    }

    setMuted(muted);
    for (const toggle of toggles) {
        toggle.hidden = false;
        toggle.addEventListener('click', () => rememberMuted(!muted));
    }

    let showIntro = false;
    if (typeof intro.showModal === 'function') {
        try {
            showIntro = !sessionStorage.getItem(introKey);
            if (showIntro) sessionStorage.setItem(introKey, '1');
        } catch {
            // Avoid repeating the intro on every navigation if storage is blocked.
        }
    }

    if (showIntro) {
        const primary = intro.querySelector('[data-intro-sound]');
        const sound = confirmation ?? 'welcome';
        const closeIntro = () => {
            if (intro.open) intro.close();
        };

        primary.addEventListener('click', () => {
            void play(sound);
            closeIntro();
        });

        intro.showModal();
        if (muted) {
            setTimeout(closeIntro, 1200);
        } else {
            void play(sound).then(played => {
                if (!intro.open) return;
                if (!played) primary.hidden = false;
                setTimeout(closeIntro, played ? 1400 : 5500);
            });
        }
    } else if (confirmation && !muted) {
        void play(confirmation).then(played => {
            if (played || muted) return;
            pending = confirmation;
            document.addEventListener('click', playPending, true);
            document.addEventListener('keydown', playPending, true);
        });
    }
})();
