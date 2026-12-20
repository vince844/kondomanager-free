<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/*
 * # «Blocca segnalazione» ferma il portale, non lo studio (Coda 1122, 1.13.0-beta.5, tappa 4)
 *
 * Fino alla 1.13.0-beta.4 il pulsante scriveva `is_locked` e la scheda mostrava «Bloccata», ma nessuna regola lo leggeva.
 * Ora, bloccata, chi non ha il pannello non scrive commenti, non carica, non rinomina e non elimina allegati e, se ne è
 * l'autore, non modifica la segnalazione; il rifiuto ha la sua frase (`SegnalazioneBloccata`), che la pagina d'errore
 * mostra. A chi non vede la segnalazione la frase non si dice. Lo studio può tutto, come prima; sbloccata, tutto torna.
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Segnalazione;
use App\Support\Segnalazioni\SegnalazioneBloccata;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

require_once __DIR__ . '/../Allegati/AllegatiScenario.php';

beforeEach(function () {
    algPrepara($this);
    $this->withoutVite();
    $this->mario = algUtente([$this->aurora->id], 'Mario Rossi');
    $this->mario->givePermissionTo(Permission::EDIT_OWN_SEGNALAZIONI->value);
    $this->carla = algUtente([$this->borea->id], "Carla D'Amico");
    $this->collaboratore = algUtente([$this->aurora->id], 'Elena Studio', Role::COLLABORATORE->value);
    $this->segnalazione = algSegnalazione($this->aurora, $this->mario);
    $this->foto = algAllegatoSalvato($this->segnalazione, $this->mario, 'foto.jpg');
});

function sbBlocca(Segnalazione $s, bool $bloccata = true): void
{
    $s->forceFill(['is_locked' => $bloccata])->saveQuietly();
}

function sbCommenta($test, $user, Segnalazione $s, string $porta = 'user')
{
    return $test->actingAs($user)->post(route($porta . '.segnalazioni.commenti.store', $s), ['corpo' => 'Ci sono novità?']);
}

function sbCommenti(Segnalazione $s): int
{
    return DB::table('commenti')->where('commentable_type', $s->getMorphClass())->where('commentable_id', $s->id)->count();
}

test('sbloccata, il condòmino commenta e carica come sempre', function () {
    sbCommenta($this, $this->mario, $this->segnalazione)->assertRedirect();
    algCarica($this, $this->mario, $this->segnalazione, [algFoto()])->assertRedirect();

    expect(sbCommenti($this->segnalazione))->toBe(1)
        ->and(algRighe($this->segnalazione))->toHaveCount(2);
});

test('bloccata, il condòmino non scrive commenti e legge perché; la scheda non gli offre il modulo', function () {
    sbBlocca($this->segnalazione);

    sbCommenta($this, $this->mario, $this->segnalazione)->assertForbidden()->assertSee(SegnalazioneBloccata::messaggio('commenti'));
    $props = algScheda($this, $this->mario, $this->segnalazione);

    // Dalla 1.13.0-beta.5 la scheda del portale (Coda 1122): `commenti.chiusi` e niente `manda_url`, `aggiungi_foto` nullo, e la foto senza
    // «Elimina» (`elimina_url` nullo); nel portale i file non si rinominano (decisione 702), quindi «Modifica» non c'è mai.
    $foto = collect($props['segnalazione']['foto'])->firstWhere('id', $this->foto);
    expect(sbCommenti($this->segnalazione))->toBe(0)
        ->and($props['segnalazione']['commenti']['chiusi'])->toBeTrue()
        ->and($props['segnalazione']['commenti']['manda_url'])->toBeNull()
        ->and($props['segnalazione']['aggiungi_foto'])->toBeNull()
        ->and($foto)->not->toBeNull()
        ->and($foto)->not->toHaveKey('modifica_url')
        ->and($foto['elimina_url'])->toBeNull();
});

test('bloccata, il condòmino non carica, non rinomina e non elimina i suoi allegati', function () {
    sbBlocca($this->segnalazione);
    $frase = SegnalazioneBloccata::messaggio('allegati');

    algCarica($this, $this->mario, $this->segnalazione, [algFoto()])->assertForbidden()->assertSee($frase);
    $this->actingAs($this->mario)->patch(route('user.allegati.update', ['allegato' => $this->foto]), ['nome' => 'altro.jpg'])
        ->assertForbidden()->assertSee($frase);
    $this->actingAs($this->mario)->delete(route('user.allegati.destroy', ['allegato' => $this->foto]))
        ->assertForbidden()->assertSee($frase);

    expect(algRighe($this->segnalazione)->pluck('name')->all())->toBe(['foto.jpg']);
});

test('bloccata, l\'autore con «Modifica le proprie segnalazioni» non la modifica', function () {
    expect(Gate::forUser($this->mario)->allows('update', $this->segnalazione))->toBeTrue();
    sbBlocca($this->segnalazione);

    $this->actingAs($this->mario)->get(route('user.segnalazioni.edit', $this->segnalazione))
        ->assertForbidden()->assertSee(SegnalazioneBloccata::messaggio('modifica'));
    $this->actingAs($this->mario)->put(route('user.segnalazioni.update', $this->segnalazione), ['subject' => 'Cambiato', 'description' => 'Testo'])
        ->assertForbidden();

    expect($this->segnalazione->fresh()->subject)->toBe('Il cancello non chiude');
});

test('a chi non vede la segnalazione il rifiuto non dice che è bloccata', function () {
    sbBlocca($this->segnalazione);

    sbCommenta($this, $this->carla, $this->segnalazione)->assertForbidden()->assertDontSee(SegnalazioneBloccata::messaggio('commenti'));
    algCarica($this, $this->carla, $this->segnalazione, [algFoto()])->assertForbidden()->assertDontSee(SegnalazioneBloccata::messaggio('allegati'));
});

test('bloccata, lo studio può tutto: commenti, allegati, modifica', function (string $chi) {
    $studio = $chi === 'amministratore' ? $this->admin : $this->collaboratore;
    sbBlocca($this->segnalazione);

    sbCommenta($this, $studio, $this->segnalazione, 'admin')->assertRedirect()->assertSessionHasNoErrors();
    algCarica($this, $studio, $this->segnalazione, [algPdf()], 'admin')->assertRedirect();
    $suo = (int) algRighe($this->segnalazione)->last()->id;
    $this->actingAs($studio)->patch(route('admin.allegati.update', ['allegato' => $suo]), ['nome' => 'preventivo-firmato.pdf'])->assertRedirect();

    expect(sbCommenti($this->segnalazione))->toBe(1)
        ->and(algRighe($this->segnalazione)->pluck('name')->all())->toBe(['foto.jpg', 'preventivo-firmato.pdf'])
        ->and(Gate::forUser($studio)->allows('update', $this->segnalazione))->toBeTrue()
        ->and(algScheda($this, $studio, $this->segnalazione, 'admin')['commenti_config']['can_create'])->toBeTrue();
})->with(['amministratore', 'collaboratore']);

test('lo studio la blocca e la sblocca dalla scheda; sbloccata, il condòmino torna a commentare', function () {
    $this->actingAs($this->admin)->post(route('admin.segnalazioni.toggleResolve', $this->segnalazione))->assertRedirect();
    expect((bool) $this->segnalazione->fresh()->is_locked)->toBeTrue();
    sbCommenta($this, $this->mario, $this->segnalazione->fresh())->assertForbidden();

    $this->actingAs($this->admin)->post(route('admin.segnalazioni.toggleResolve', $this->segnalazione))->assertRedirect();
    expect((bool) $this->segnalazione->fresh()->is_locked)->toBeFalse();
    sbCommenta($this, $this->mario, $this->segnalazione->fresh())->assertRedirect();
    expect(sbCommenti($this->segnalazione))->toBe(1);
});
