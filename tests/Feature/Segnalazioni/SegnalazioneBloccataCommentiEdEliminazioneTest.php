<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/*
 * # «Blocca segnalazione»: anche i commenti già scritti e l'eliminazione (Coda 1122, 1.13.0-beta.5, tappa 4)
 *
 * Una segnalazione bloccata è ferma per il portale. Oltre a ciò che prova `SegnalazioneBloccataTest` (commenti nuovi,
 * allegati, modifica dell'autore), chi non ha il pannello non modifica più i commenti che ha già scritto e, se ne è
 * l'autore, non elimina la segnalazione. Il rifiuto ha la sua frase; a chi la regola rifiuterebbe comunque non la dice.
 * Lo studio può tutto, come prima. Restano come prima le strade di un ruolo su misura senza il pannello («Modifica
 * segnalazioni», «Elimina segnalazioni», limitate ai suoi condomini). Eliminare i propri commenti, rimasto aperto con la
 * tappa 4, dalla tappa 12 è fermo anche quello (decisione 1489: «Blocca» ferma tutto dal portale).
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Commento;
use App\Models\Segnalazione;
use App\Support\Segnalazioni\SegnalazioneBloccata;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

require_once __DIR__ . '/../Allegati/AllegatiScenario.php';

beforeEach(function () {
    algPrepara($this);
    $this->withoutVite();
    $this->mario = algUtente([$this->aurora->id], 'Mario Rossi');
    $this->mario->givePermissionTo([
        Permission::COMMENT_SEGNALAZIONI->value,
        Permission::EDIT_OWN_COMMENTS_SEGNALAZIONI->value,
        Permission::DELETE_OWN_COMMENTS_SEGNALAZIONI->value,
        Permission::DELETE_OWN_SEGNALAZIONI->value,
    ]);
    // Un vicino dello stesso palazzo, che vede la segnalazione ma non ne è l'autore.
    $this->luca = algUtente([$this->aurora->id], 'Luca Verdi');
    $this->luca->givePermissionTo([Permission::EDIT_OWN_COMMENTS_SEGNALAZIONI->value, Permission::DELETE_OWN_SEGNALAZIONI->value]);
    $this->collaboratore = algUtente([$this->aurora->id], 'Elena Studio', Role::COLLABORATORE->value);
    $this->segnalazione = algSegnalazione($this->aurora, $this->mario);
    $this->commento = sbcScritto($this, $this->mario, $this->segnalazione, 'user', 'Il cancello è ancora aperto.');
});

/** Un commento scritto dalla scheda, con la sbloccata: l'id del commento. */
function sbcScritto($test, $user, Segnalazione $s, string $porta, string $corpo): int
{
    $test->actingAs($user)->post(route($porta . '.segnalazioni.commenti.store', $s), ['corpo' => $corpo])->assertRedirect();

    return (int) DB::table('commenti')->where('user_id', $user->id)->where('commentable_id', $s->id)->latest('id')->value('id');
}

function sbcBlocca(Segnalazione $s, bool $bloccata = true): void
{
    $s->forceFill(['is_locked' => $bloccata])->saveQuietly();
}

function sbcModifica($test, $user, int $commento, string $porta = 'user')
{
    return $test->actingAs($user)->patch(route($porta . '.commenti.update', ['commento' => $commento]), ['corpo' => 'Testo cambiato.']);
}

function sbcCorpo(int $commento): string
{
    return (string) DB::table('commenti')->where('id', $commento)->value('corpo');
}

test('sbloccata, il condòmino modifica il suo commento ed elimina la sua segnalazione, come prima', function () {
    sbcModifica($this, $this->mario, $this->commento)->assertRedirect()->assertSessionHasNoErrors();
    expect(sbcCorpo($this->commento))->toBe('Testo cambiato.');

    $this->actingAs($this->mario)->delete(route('user.segnalazioni.destroy', $this->segnalazione))->assertRedirect();
    expect(Segnalazione::find($this->segnalazione->id))->toBeNull();
});

test('bloccata, il condòmino non modifica il commento che ha già scritto e legge perché; la scheda non gli offre «Modifica»', function () {
    sbcBlocca($this->segnalazione);

    sbcModifica($this, $this->mario, $this->commento)
        ->assertForbidden()->assertSee(SegnalazioneBloccata::messaggio('modifica_commenti'));
    // Dalla 1.13.0-beta.5 il commento della scheda del portale ha «Modifica» in `modifica_url` (contratto `CommentoDellaSegnalazione`).
    $commento = collect(algScheda($this, $this->mario, $this->segnalazione)['segnalazione']['commenti']['elenco'])->firstWhere('id', $this->commento);

    expect(sbcCorpo($this->commento))->toBe('Il cancello è ancora aperto.')
        ->and($commento)->not->toBeNull()
        ->and($commento['modifica_url'])->toBeNull()
        ->and(Gate::forUser($this->mario)->allows('update', Commento::find($this->commento)))->toBeFalse();
});

test('bloccata, l\'autore con «Elimina le proprie segnalazioni» non la elimina, e legge perché', function () {
    expect(Gate::forUser($this->mario)->allows('delete', $this->segnalazione))->toBeTrue();
    sbcBlocca($this->segnalazione);

    $this->actingAs($this->mario)->delete(route('user.segnalazioni.destroy', $this->segnalazione))
        ->assertForbidden()->assertSee(SegnalazioneBloccata::messaggio('elimina'));

    expect(Segnalazione::find($this->segnalazione->id))->not->toBeNull()
        ->and(Gate::forUser($this->mario)->inspect('delete', $this->segnalazione)->message())->toBe(SegnalazioneBloccata::messaggio('elimina'));
});

test('bloccata, a chi la regola rifiuterebbe comunque il rifiuto non dice che è bloccata', function () {
    sbcBlocca($this->segnalazione);

    // Il vicino: il commento non è suo, la segnalazione nemmeno.
    sbcModifica($this, $this->luca, $this->commento)
        ->assertForbidden()->assertDontSee(SegnalazioneBloccata::messaggio('modifica_commenti'));
    $this->actingAs($this->luca)->delete(route('user.segnalazioni.destroy', $this->segnalazione))
        ->assertForbidden()->assertDontSee(SegnalazioneBloccata::messaggio('elimina'));

    expect(sbcCorpo($this->commento))->toBe('Il cancello è ancora aperto.')
        ->and(Segnalazione::find($this->segnalazione->id))->not->toBeNull();
});

test('bloccata, il condòmino non elimina nemmeno i suoi commenti, e legge perché (decisione 1489, D6 dello scettico della tappa 12)', function () {
    sbcBlocca($this->segnalazione);

    $this->actingAs($this->mario)->delete(route('user.commenti.destroy', ['commento' => $this->commento]))
        ->assertForbidden()->assertSee(SegnalazioneBloccata::messaggio('elimina_commenti'));

    expect(DB::table('commenti')->where('id', $this->commento)->value('deleted_at'))->toBeNull()
        ->and(SegnalazioneBloccata::messaggio('elimina_commenti'))->toBe('La segnalazione è bloccata dallo studio: i commenti già scritti non si possono eliminare.');

    // Sbloccata, lo elimina come prima.
    sbcBlocca($this->segnalazione, false);
    $this->actingAs($this->mario)->delete(route('user.commenti.destroy', ['commento' => $this->commento]))->assertRedirect();
    expect(DB::table('commenti')->where('id', $this->commento)->value('deleted_at'))->not->toBeNull();
});

test('bloccata, lo studio modifica i suoi commenti e quelli dei condòmini, ed elimina la segnalazione', function () {
    $suo = sbcScritto($this, $this->admin, $this->segnalazione, 'admin', 'Il tecnico passa domani.');
    sbcBlocca($this->segnalazione);

    sbcModifica($this, $this->admin, $suo, 'admin')->assertRedirect()->assertSessionHasNoErrors();
    sbcModifica($this, $this->admin, $this->commento, 'admin')->assertRedirect()->assertSessionHasNoErrors();
    expect(sbcCorpo($suo))->toBe('Testo cambiato.')
        ->and(sbcCorpo($this->commento))->toBe('Testo cambiato.');

    $this->actingAs($this->admin)->delete(route('admin.segnalazioni.destroy', $this->segnalazione))->assertRedirect();
    expect(Segnalazione::find($this->segnalazione->id))->toBeNull();
});

test('bloccata, il collaboratore può ciò che poteva da sbloccata: il blocco non gli toglie niente', function () {
    $suo = sbcScritto($this, $this->collaboratore, $this->segnalazione, 'admin', 'Ho chiamato il fabbro.');
    $permessi = fn () => [
        'modifica il suo commento' => Gate::forUser($this->collaboratore)->allows('update', Commento::find($suo)),
        'modifica il commento del condòmino' => Gate::forUser($this->collaboratore)->allows('update', Commento::find($this->commento)),
        'elimina il suo commento' => Gate::forUser($this->collaboratore)->allows('delete', Commento::find($suo)),
        'modifica la segnalazione' => Gate::forUser($this->collaboratore)->allows('update', $this->segnalazione->fresh()),
        'elimina la segnalazione' => Gate::forUser($this->collaboratore)->allows('delete', $this->segnalazione->fresh()),
    ];
    $sbloccata = $permessi();
    sbcBlocca($this->segnalazione);

    expect($permessi())->toBe($sbloccata)
        ->and($sbloccata['modifica il suo commento'])->toBeTrue();

    sbcModifica($this, $this->collaboratore, $suo, 'admin')->assertRedirect()->assertSessionHasNoErrors();
    expect(sbcCorpo($suo))->toBe('Testo cambiato.');
});

test('bloccata, un ruolo su misura senza il pannello con «Modifica segnalazioni» ed «Elimina segnalazioni» può ancora: resta come prima (da provare con Vincenzo)', function () {
    $ruolo = algRuolo('Consigliere di prova', [
        Permission::VIEW_SEGNALAZIONI->value, Permission::EDIT_SEGNALAZIONI->value, Permission::DELETE_SEGNALAZIONI->value,
    ]);
    $consigliere = algUtente([$this->aurora->id], 'Paola Consigliera', $ruolo);
    sbcBlocca($this->segnalazione);

    expect(Gate::forUser($consigliere)->allows('update', $this->segnalazione->fresh()))->toBeTrue()
        ->and(Gate::forUser($consigliere)->allows('delete', $this->segnalazione->fresh()))->toBeTrue();
});
