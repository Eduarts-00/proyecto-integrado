@props(['showIntro' => false])

<audio id="farmanet-chime" preload="none"
       data-login="{{ asset('audio/farmanet-login.wav') }}"
       data-sale="{{ asset('audio/farmanet-sale.wav') }}"
       data-event="{{ session('ui_chime', '') }}"></audio>

@if($showIntro)
    <audio id="farmanet-welcome-chime" preload="none" src="{{ asset('audio/farmanet-welcome.wav') }}"></audio>
    <dialog id="farmanet-intro" class="farmanet-intro" aria-labelledby="farmanet-intro-title">
        <div class="farmanet-intro-content">
            <span class="farmanet-intro-mark" aria-hidden="true">Rx</span>
            <h2 id="farmanet-intro-title">FarmaNet <span>Pro</span></h2>
            <div class="farmanet-intro-action" hidden>
                <button type="button" data-farmanet-continue>Continuar</button>
            </div>
        </div>
    </dialog>
@endif
