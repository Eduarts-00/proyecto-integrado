<?php

namespace Tests\Feature;

use App\Models\Medication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FarmanetSoundFeedbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_successful_sign_in_plays_the_login_chime_once(): void
    {
        $this->seed();
        $seller = User::where('email', 'ana.torres@farmanet.cl')->firstOrFail();

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('id="farmanet-intro"', false)
            ->assertSee('audio/farmanet-welcome.wav')
            ->assertSee(route('login.csrf'));

        $this->getJson(route('login.csrf'))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('token', session()->token());

        $this->from(route('login'))->post(route('login.submit'), [
            'rut' => $seller->rut,
            'password' => 'incorrecta',
        ])->assertSessionHasErrors('rut')->assertSessionMissing('ui_chime');

        $this->post(route('login.submit'), [
            'rut' => $seller->rut,
            'password' => 'Password123!',
        ])->assertRedirect(route('pos.index'))->assertSessionHas('ui_chime', 'login');

        $this->get(route('pos.index'))->assertOk()->assertSee('data-event="login"', false);
        $this->get(route('pos.index'))->assertOk()->assertDontSee('data-event="login"', false);

        $this->post(route('login.demo', $seller->id_usuario), ['pin_acceso' => '1234'])
            ->assertRedirect(route('pos.index'))
            ->assertSessionHas('ui_chime', 'login');
    }

    public function test_the_welcome_opens_the_login_form_even_when_a_seller_session_exists(): void
    {
        $this->seed();
        $seller = User::where('email', 'ana.torres@farmanet.cl')->firstOrFail();

        $this->actingAs($seller)->get('/')->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertSee('id="farmanet-intro"', false)
            ->assertSee('id="login-input-rut"', false);
        $this->get(route('pos.index'))->assertOk()->assertDontSee('id="farmanet-intro"', false);
    }

    public function test_the_checkout_chime_is_sent_only_after_a_sale_is_recorded(): void
    {
        $this->seed();
        $seller = User::where('email', 'ana.torres@farmanet.cl')->firstOrFail();
        $shampoo = Medication::where('codigo_barras', '2000000000015')->firstOrFail();

        $this->actingAs($seller)->post(route('pos.checkout'))
            ->assertRedirect(route('pos.index'))->assertSessionMissing('ui_chime');

        $this->post(route('pos.add'), ['codigo_barras' => $shampoo->codigo_barras, 'cantidad' => 1])
            ->assertRedirect();

        $this->post(route('pos.checkout'))
            ->assertRedirect(route('pos.index'))
            ->assertSessionHas('boleta_emitida')
            ->assertSessionHas('ui_chime', 'sale');

        $this->get(route('pos.index'))->assertOk()->assertSee('data-event="sale"', false)
            ->assertDontSee('Correo del cliente')->assertDontSee('Enviar boleta')->assertSee('Descargar PDF');
        $this->get(route('pos.index'))->assertOk()->assertDontSee('data-event="sale"', false);
    }
}
