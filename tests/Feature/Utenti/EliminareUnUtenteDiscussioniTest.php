<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Eliminato un condòmino, i suoi commenti restano, e nessuno legge ciò che prima non leggeva. Mario (Aurora) ha scritto nella discussione di una
 * comunicazione ai palazzi, nella sua discussione di una comunicazione a persone e in quella di una comunicazione privata scritta da lui; lo studio gli
 * ha risposto. Paolo (Aurora e Borea) legge dal portale; lo studio dalla scheda del pannello. Lo studio elimina Mario, poi cambia i destinatari: la
 * comunicazione a persone passa ai palazzi, la privata diventa pubblica. La discussione privata con Mario non arriva mai a Paolo. L'Inbox, la pagina
 * «Commenti», gli elenchi con i contatori e l'email del commento nuovo non si rompono.
 */

use App\Http\Resources\Documenti\DocumentoResource;
use App\Models\Comunicazione;
use App\Models\User;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../CommentiComunicazioni/CommentiScenario.php';

beforeEach(function () {
    ccmPrepara($this);
    $this->withoutVite();

    $this->aiPalazzi = ccmComunicazione([$this->aurora], $this->admin, ['subject' => 'Lavori al tetto']);
    ccmCommentoSalvato($this->aiPalazzi, $this->mario, 'Il tetto perde da marzo', $this->aurora);
    ccmCommentoSalvato($this->aiPalazzi, $this->mario, 'Aggiungo una foto', $this->aurora, null, 'in_attesa');

    $this->aPersone = ccmComunicazione([$this->aurora], $this->admin, ['subject' => 'Le rate arretrate'], [$this->mario, $this->paolo]);
    ccmCommentoSalvato($this->aPersone, $this->mario, 'Pagherò a rate', $this->aurora, $this->mario);
    ccmCommentoSalvato($this->aPersone, $this->admin, 'Le mando il piano di rientro', $this->aurora, $this->mario);

    $this->privata = ccmComunicazione([$this->aurora], $this->mario, ['subject' => 'Il mio vicino', 'is_private' => true]);
    ccmCommentoSalvato($this->privata, $this->mario, 'Il vicino fa rumore di notte', $this->aurora, $this->mario);
    ccmCommentoSalvato($this->privata, $this->admin, 'Gli scriviamo noi', $this->aurora, $this->mario);
});

/** Tutti i testi dei commenti che la scheda fa leggere, in ogni discussione; null se la scheda non si apre. */
function t6e_letti($test, User $chi, Comunicazione $c, string $porta = 'user'): ?array
{
    $props = ccmScheda($test, $chi, $c->fresh(), $porta);

    return $props === null ? null : collect($props['discussioni'] ?? [])->flatMap(fn ($d) => collect($d['commenti'] ?? [])->pluck('corpo'))->values()->all();
}

const T6E_PRIVATI = ['Pagherò a rate', 'Le mando il piano di rientro', 'Il vicino fa rumore di notte', 'Gli scriviamo noi'];

it('prima e dopo l\'eliminazione di Mario, e dopo il cambio dei destinatari, Paolo non legge mai le discussioni private con Mario', function () {
    $prima = collect([$this->aiPalazzi, $this->aPersone, $this->privata])->flatMap(fn ($c) => t6e_letti($this, $this->paolo, $c) ?? [])->all();
    expect($prima)->toContain('Il tetto perde da marzo');
    foreach (T6E_PRIVATI as $testo) {
        expect($prima)->not->toContain($testo);
    }

    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('utenti.destroy', ['utenti' => $this->mario->id]))->assertSessionHasNoErrors();
    expect(DB::table('commenti')->count())->toBe(6);

    $dopo = collect([$this->aiPalazzi, $this->aPersone, $this->privata])->flatMap(fn ($c) => t6e_letti($this, $this->paolo, $c) ?? [])->all();
    expect($dopo)->toContain('Il tetto perde da marzo');
    foreach (T6E_PRIVATI as $testo) {
        expect($dopo)->not->toContain($testo);
    }

    // Lo studio cambia i destinatari: la comunicazione a persone va al palazzo, la privata diventa pubblica.
    $this->aPersone->anagrafiche()->detach();
    DB::table('comunicazioni')->where('id', $this->privata->id)->update(['is_private' => false]);

    $cambiati = collect([$this->aiPalazzi, $this->aPersone, $this->privata])->flatMap(fn ($c) => t6e_letti($this, $this->paolo, $c) ?? [])->all();
    foreach (T6E_PRIVATI as $testo) {
        expect($cambiati)->not->toContain($testo);
    }
    // Il pannello: le schede si aprono, il commento pubblico di Mario c'è, con «utente eliminato».
    $scheda = ccmScheda($this, $this->admin, $this->aiPalazzi->fresh(), 'admin');
    $unica = ccmDiscussione($scheda, ccmChiaveUnica());
    expect(collect($unica['commenti'])->firstWhere('corpo', 'Il tetto perde da marzo')['autore']['name'])->toBe(DocumentoResource::AUTORE_ELIMINATO);
    expect(t6e_letti($this, $this->admin, $this->aPersone, 'admin'))->not->toBeNull()
        ->and(t6e_letti($this, $this->admin, $this->privata, 'admin'))->not->toBeNull();
});

it('eliminato Mario, l\'Inbox, la pagina «Commenti», gli elenchi con i contatori e l\'email del commento nuovo non si rompono', function () {
    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('utenti.destroy', ['utenti' => $this->mario->id]))->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->get(route('admin.inbox'))->assertOk();
    $pagina = $this->actingAs($this->admin)->get(route('admin.commenti.index', ['tipo' => 'comunicazioni']))->assertOk();
    expect(json_encode($pagina->viewData('page')['props'], JSON_UNESCAPED_UNICODE))->toContain(DocumentoResource::AUTORE_ELIMINATO)
        ->not->toContain('Pagherò a rate');
    $this->actingAs($this->admin)->get(route('admin.comunicazioni.index'))->assertOk();
    $elenco = $this->actingAs($this->paolo)->get(route('user.comunicazioni.index'))->assertOk();
    expect(json_encode($elenco->viewData('page')['props'], JSON_UNESCAPED_UNICODE))->not->toContain('Pagherò a rate');

    // Lo studio risponde nella discussione del palazzo: l'email parte, a chi la vede.
    ccmScrivi($this, $this->admin, $this->aiPalazzi, ccmChiaveUnica(), 'Mandiamo il lattoniere', 'admin')->assertSessionHasNoErrors();
    expect(DB::table('commenti')->where('corpo', 'Mandiamo il lattoniere')->exists())->toBeTrue();
});
