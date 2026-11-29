<audio id="farmanet-welcome-chime" preload="none" src="{{ asset('audio/farmanet-welcome.wav') }}"></audio>
<audio id="farmanet-chime" preload="none"
       data-login="{{ asset('audio/farmanet-login.wav') }}"
       data-sale="{{ asset('audio/farmanet-sale.wav') }}"
       data-event="{{ session('ui_chime', '') }}"></audio>

<dialog id="farmanet-intro" class="farmanet-intro" aria-labelledby="farmanet-intro-title">
    <div class="farmanet-intro-content">
        <div class="farmanet-intro-brand">
            <span class="farmanet-intro-mark" aria-hidden="true">Rx</span>
            <div>
                <h2 id="farmanet-intro-title">FarmaNet <span>Pro</span></h2>
                <p>Gestión farmacéutica</p>
            </div>
        </div>
        <div class="farmanet-intro-action" hidden>
            <button type="button" data-farmanet-continue>Continuar</button>
        </div>
    </div>
</dialog>
