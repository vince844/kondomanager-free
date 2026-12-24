<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Una rata emessa subito dopo l'approvazione del piano (Coda 873, 1.13.0-beta.3). I compiti «Emettere rata» e i promemoria dei condòmini nascono con
 * l'approvazione, ma in coda: con il cron passa fino a un minuto. Chi emetteva prima trovava il compito «Emettere rata 1» per una rata già emessa, e il
 * condòmino la vedeva «In attesa di emissione» per sempre, senza poter segnalare il pagamento né usare il credito.
 *
 * - Emessa la rata, i promemoria che mancano li crea l'emissione, con la scelta «Rendi visibili ai condòmini»; la coda, dopo, non ne aggiunge altri.
 * - Il compito «Emettere rata» non nasce per una rata già emessa.
 * - Il piano riportato in bozza e approvato di nuovo lascia i promemoria delle rate emesse com'erano, con le segnalazioni dei condòmini.
 *
 * Il caso: Aurora, piano «Preventivo 2026» di Ugo e Ada, € 60,00 e € 40,00 a rata, 12 rate mensili dal 05/01/2026.
 *
 * Cosa NON copre: le due transazioni insieme su MySQL (le prove girano su sqlite, che non ha i blocchi delle righe).
 */

use App\Enums\EventoTipo;
use App\Enums\Role;
use App\Enums\StatoPianoRate;
use App\Enums\VisibilityStatus;
use App\Events\Gestionale\PianoRateStatusUpdated;
use App\Models\Evento;
use App\Models\User;
use App\Services\Gestionale\ApprovazioneDelPiano;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/LetturaDebitiProva.php';
require_once __DIR__ . '/../../Support/agendaDelPortale.php';

beforeEach(function () {
    // Le cifre del portale accese: con l'interruttore spento la segnalazione del bonifico è un 404 (1505).
    cifreDelPortaleAccese();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->user = User::factory()->create(['name' => 'Vincenzo', 'email_verified_at' => now()]);
    $this->user->assignRole(Role::AMMINISTRATORE->value);
    $this->user = $this->user->fresh();
    DB::connection()->getPdo()->sqliteCreateFunction('JSON_UNQUOTE', fn ($x) => $x);
    $this->travelTo('2026-01-02 10:00:00');
    $this->s = lcdScenario(['A' => ['ugo', 600], 'B' => ['ada', 400]], 12, 'prima_rata');
});

/** La coda dell'approvazione, quando passa. */
function repcPassaLaCoda($test): void
{
    PianoRateStatusUpdated::dispatch($test->s['c'], $test->s['e'], $test->s['piano'], $test->user, StatoPianoRate::BOZZA, StatoPianoRate::APPROVATO);
}

/** Gli eventi di un tipo per la rata n; i promemoria, se serve, di una persona sola. */
function repcEventi(array $s, EventoTipo $tipo, int $n, ?string $chi = null)
{
    return Evento::where('tipo', $tipo->value)->get()
        ->filter(fn (Evento $e) => (int) ($e->meta['context']['rata_id'] ?? 0) === (int) lcdRata($s, $n))
        ->filter(fn (Evento $e) => $chi === null || $e->anagrafiche()->whereKey($s['persone'][$chi]->id)->exists())
        ->values();
}

function repcEmetti($test, int $n, bool $visibili): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$test->s['c'], $test->s['piano']]), [
        'rate_ids' => [lcdRata($test->s, $n)], 'data_emissione' => '2026-01-02', 'invia_notifiche' => $visibili,
    ])->assertSessionHasNoErrors()->assertSessionHas('message.type', 'success');
}

it('emessa prima che la coda passi, la rata 1 non ha il compito «Emettere rata», e i due condòmini la vedono emessa', function () {
    repcEmetti($this, 1, visibili: true);
    repcPassaLaCoda($this);

    expect(repcEventi($this->s, EventoTipo::EMISSIONE_RATA, 1))->toHaveCount(0)
        ->and(Evento::where('tipo', EventoTipo::EMISSIONE_RATA->value)->count())->toBe(11);
    foreach (['ugo' => 6000, 'ada' => 4000] as $chi => $importo) {
        $promemoria = repcEventi($this->s, EventoTipo::SCADENZA_RATA_CONDOMINO, 1, $chi);
        expect($promemoria)->toHaveCount(1)
            ->and($promemoria[0]->meta['is_emitted'])->toBeTrue()
            ->and($promemoria[0]->meta['is_published'])->toBeTrue()
            ->and($promemoria[0]->meta['importo_restante'])->toBe($importo)
            ->and($promemoria[0]->visibility)->toBe(VisibilityStatus::PRIVATE->value)
            // Le rate in bozza restano «In attesa di emissione».
            ->and(repcEventi($this->s, EventoTipo::SCADENZA_RATA_CONDOMINO, 2, $chi)->sole()->meta['is_emitted'])->toBeFalse();
    }
});

it('emessa prima che la coda passi senza «Rendi visibili ai condòmini», resta nascosta, e la pagina del piano offre di renderla visibile', function () {
    repcEmetti($this, 1, visibili: false);
    repcPassaLaCoda($this);

    $promemoria = repcEventi($this->s, EventoTipo::SCADENZA_RATA_CONDOMINO, 1, 'ugo')->sole();
    expect($promemoria->visibility)->toBe(VisibilityStatus::HIDDEN->value)
        ->and($promemoria->meta['is_emitted'])->toBeTrue()
        ->and($promemoria->meta['is_published'])->toBeFalse();

    $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.piani-rate.show', [$this->s['c'], $this->s['e'], $this->s['piano']]))
        ->assertInertia(fn ($p) => $p->where('has_unpublished_rates', true));
});

it('il condòmino segnala il pagamento della rata emessa prima che la coda passasse', function () {
    $ugo = User::factory()->create(['email_verified_at' => now()]);
    $ugo->assignRole(Role::UTENTE->value);
    $this->s['persone']['ugo']->forceFill(['user_id' => $ugo->id])->save();
    repcEmetti($this, 1, visibili: true);
    repcPassaLaCoda($this);
    $promemoria = repcEventi($this->s, EventoTipo::SCADENZA_RATA_CONDOMINO, 1, 'ugo')->sole();

    $this->actingAs($ugo->fresh())->from('/agenda')->post(route('user.eventi.report_payment', $promemoria), ['intent_usa_credito' => false])->assertSessionHasNoErrors();

    expect($promemoria->fresh()->meta['status'])->toBe('reported');
});

it('nell\'ordine di sempre non cambia niente: la coda, poi l\'emissione, un promemoria per persona', function () {
    repcPassaLaCoda($this);
    $prima = repcEventi($this->s, EventoTipo::SCADENZA_RATA_CONDOMINO, 1, 'ugo')->sole();
    repcEmetti($this, 1, visibili: true);

    expect(repcEventi($this->s, EventoTipo::SCADENZA_RATA_CONDOMINO, 1))->toHaveCount(2)
        ->and($prima->fresh()->meta['is_emitted'])->toBeTrue()
        ->and(repcEventi($this->s, EventoTipo::EMISSIONE_RATA, 1))->toHaveCount(0);
});

it('riportato in bozza e approvato di nuovo, la rata emessa tiene il suo promemoria con la segnalazione, e non torna da emettere', function () {
    repcPassaLaCoda($this);
    repcEmetti($this, 1, visibili: true);
    $segnalata = repcEventi($this->s, EventoTipo::SCADENZA_RATA_CONDOMINO, 1, 'ugo')->sole();
    $segnalata->update(['meta' => ['status' => 'reported'] + $segnalata->meta]);

    $url = route('admin.gestionale.piani-rate.update-stato', ['condominio' => $this->s['c']->id, 'esercizio' => $this->s['e']->id, 'pianoRate' => $this->s['piano']->id]);
    // Fino alla 1.13.0-beta.6 la rotta lo riportava in bozza anche con delle rate emesse, e quei piani ci sono ancora: ora lo rifiuta, e qui passa dal servizio.
    ApprovazioneDelPiano::cambiaStato($this->s['piano']->fresh(), false, null, null, null, null, $this->user, $this->s['e']);
    expect(repcEventi($this->s, EventoTipo::SCADENZA_RATA_CONDOMINO, 1))->toHaveCount(2)
        ->and(repcEventi($this->s, EventoTipo::SCADENZA_RATA_CONDOMINO, 2))->toHaveCount(0);
    $this->actingAs($this->user)->put($url, ['approvato' => true, 'data_delibera_assemblea' => '2026-01-01'])->assertSessionHasNoErrors();

    expect(repcEventi($this->s, EventoTipo::SCADENZA_RATA_CONDOMINO, 1, 'ugo')->sole()->id)->toBe($segnalata->id)
        ->and($segnalata->fresh()->meta['status'])->toBe('reported')
        ->and($segnalata->fresh()->meta['is_emitted'])->toBeTrue()
        ->and(repcEventi($this->s, EventoTipo::EMISSIONE_RATA, 1))->toHaveCount(0)
        ->and(repcEventi($this->s, EventoTipo::EMISSIONE_RATA, 2))->toHaveCount(1)
        ->and(repcEventi($this->s, EventoTipo::SCADENZA_RATA_CONDOMINO, 2))->toHaveCount(2);
});

it('una rata emessa rimasta senza promemoria, dalla nuova approvazione di una versione di prima: rinasce emessa', function () {
    repcPassaLaCoda($this);
    repcEmetti($this, 1, visibili: true);
    repcEventi($this->s, EventoTipo::SCADENZA_RATA_CONDOMINO, 1)->each->delete();
    repcPassaLaCoda($this);

    expect(repcEventi($this->s, EventoTipo::SCADENZA_RATA_CONDOMINO, 1, 'ugo')->sole()->meta['is_emitted'])->toBeTrue()
        ->and(repcEventi($this->s, EventoTipo::EMISSIONE_RATA, 1))->toHaveCount(0);
});
