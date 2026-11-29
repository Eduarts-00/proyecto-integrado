<audio id="farmanet-chime" preload="none"
       data-welcome="{{ asset('audio/farmanet-welcome.wav') }}"
       data-login="{{ asset('audio/farmanet-login.wav') }}"
       data-sale="{{ asset('audio/farmanet-sale.wav') }}"
       data-event="{{ session('ui_chime', '') }}"></audio>

<dialog id="farmanet-intro" class="farmanet-intro" aria-labelledby="farmanet-intro-title">
    <div class="farmanet-intro-content">
        <span class="farmanet-intro-mark" aria-hidden="true">Rx</span>
        <h2 id="farmanet-intro-title">FarmaNet <span>Pro</span></h2>
        <div class="farmanet-intro-actions">
            <button type="button" data-intro-sound hidden>Entrar con sonido</button>
            <form method="dialog">
                <button type="submit" autofocus>Continuar</button>
            </form>
        </div>
    </div>
</dialog>
