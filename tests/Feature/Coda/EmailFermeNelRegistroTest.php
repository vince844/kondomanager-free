<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\EmailFerma;
use App\Models\Esercizio;
use App\Models\Gestionale\RegistroInvio;
use App\Notifications\Gestionale\RicevutaIncassoNotification;
use App\Services\Gestionale\InvioDeiFogli;
use App\Services\Gestionale\Lettere\RegistroLettere;
use App\Support\Coda\FermeNelRegistro;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

require_once __DIR__ . '/../Gestionale/RicevutaIncassoScenario.php';

uses(RefreshDatabase::class);

/**
 * Le schermate del registro degli invii con un'email ferma: la riga resta «in coda», ma la schermata non la conta più fra quelle «in coda da più di
 * un'ora» e dice da quando è ferma, con il collegamento all'Action inbox, dove si decide (la finestra si apre da sola con `email_ferme` nell'indirizzo).
 *
 * - le ricevute: il conto della pagina (`email_ferme`) e la riga dell'emissione nella pagina dell'incasso (`ferma`);
 * - le lettere: il conto di «Rate scadute» (`lettere_ferme`) e la riga della corrispondenza (`ferma`);
 * - i fogli di conguaglio: lo stato della scheda (`ferme`).
 *
 * Che cosa NON copre: il fermo stesso e le decisioni (`EmailFermeTest`), le parole a video (le prove vitest delle pagine).
 */

/** Una ricevuta per email mandata 4 giorni fa e rimasta in coda, e la sua email ferma. */
function efrRicevutaFerma($test): array
{
    Notification::fake();
    $s = scenarioRicevutaIncasso();
    $incasso = incassaPerRicevuta($s, $s->anna, [[$s->anna1, 150.00]], '2026-02-01', 150.00);
    $test->travelTo('2026-11-30 09:30:00');
    $test->actingAs(amministratoreRicevute())
        ->postJson(route('admin.gestionale.ricevute.invia-una', ['condominio' => $s->condominio->id, 'scrittura' => $incasso->id]),
            ['destinatari' => [['anagrafica_id' => $s->anna->id, 'tipi' => ['email']]], 'bollo' => 'assolta'])
        ->assertOk();
    $riga = RegistroInvio::sole();
    $test->travelTo('2026-12-07 08:15:00');
    EmailFerma::create([
        'condominio_id' => $s->condominio->id, 'classe' => RicevutaIncassoNotification::class, 'connessione' => 'database', 'coda' => 'default',
        'payload' => '{}', 'accodata_il' => '2026-11-30 09:30:00', 'ferma_dal' => now(), 'righe_registro' => [$riga->id], 'argomento' => 'Ricevuta n. 1 — Anna',
        'destinatari' => 1,
    ]);

    return [$s, $incasso, $riga];
}

function efrInbox(int $condominio): string
{
    return route('admin.inbox', ['condominio_id' => $condominio, 'email_ferme' => $condominio], false);
}

test('le ricevute: la ferma non è più «in coda da più di un\'ora»; la pagina dice quante sono ferme, da quando e porta all\'Action inbox', function () {
    [$s, $incasso] = efrRicevutaFerma($this);

    $this->actingAs(amministratoreRicevute())
        ->get(route('admin.gestionale.ricevute.index', ['condominio' => $s->condominio->id, 'ricevuta' => 'tutte']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('in_coda_da_tempo', 0)
            ->where('email_ferme', ['quante' => 1, 'dal' => '2026-11-30', 'url' => efrInbox($s->condominio->id)]));

    $this->actingAs(amministratoreRicevute())
        ->get(route('admin.gestionale.movimenti-rate.show', ['condominio' => $s->condominio->id, 'scrittura' => $incasso->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('emissioni.0.in_coda_da_tempo', false)
            ->where('emissioni.0.ferma', ['dal' => '2026-11-30', 'url' => efrInbox($s->condominio->id)]));
});

test('le ricevute: senza email ferme la pagina non cambia, e una in coda da due ore resta «in coda da più di un\'ora»', function () {
    [$s, , $riga] = efrRicevutaFerma($this);
    EmailFerma::query()->delete();

    $this->actingAs(amministratoreRicevute())
        ->get(route('admin.gestionale.ricevute.index', ['condominio' => $s->condominio->id, 'ricevuta' => 'tutte']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('in_coda_da_tempo', 1)->where('email_ferme', null));
    expect($riga->fresh()->stato)->toBe(RegistroInvio::STATO_IN_CODA);
});

test('le lettere: «Rate scadute» conta la ferma a parte, e la corrispondenza la dice sulla sua riga', function () {
    [$s, , $riga] = efrRicevutaFerma($this);
    $riga->update(['tipo' => 'sollecito', 'dati' => ['lettera' => 'L-1', 'righe' => [], 'totale' => 15000]]);

    $this->actingAs(amministratoreRicevute())
        ->get(route('admin.gestionale.rate-scadute.index', ['condominio' => $s->condominio->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('lettere_in_coda_da_tempo', 0)
            ->where('lettere_ferme', ['quante' => 1, 'dal' => '2026-11-30', 'url' => efrInbox($s->condominio->id)]));

    $lettere = app(RegistroLettere::class)->perPersona($s->condominio, $s->anna);
    expect($lettere[0]['righe'][0]['ferma'])->toBe(['dal' => '2026-11-30', 'url' => efrInbox($s->condominio->id)]);
});

test('i fogli di conguaglio: lo stato della scheda conta la ferma a parte', function () {
    [$s, , $riga] = efrRicevutaFerma($this);
    $riga->update(['tipo' => InvioDeiFogli::TIPO, 'documentabile_type' => Esercizio::class, 'documentabile_id' => $s->esercizio->id, 'dati' => ['foglio' => 'F-1']]);

    $stato = app(InvioDeiFogli::class)->perLaScheda($s->condominio, $s->esercizio, []);
    expect($stato['in_coda_da_tempo'])->toBe(0)
        ->and($stato['ferme'])->toBe(['quante' => 1, 'dal' => '2026-11-30', 'url' => efrInbox($s->condominio->id)]);
});

test('il riassunto conta come la schermata conta (una ricevuta a due indirizzi è una) e prende il giorno della più vecchia', function () {
    [$s, , $riga] = efrRicevutaFerma($this);
    $seconda = $riga->replicate();
    $seconda->destinatario = 'altra@example.test';
    $seconda->save();
    EmailFerma::query()->update(['righe_registro' => json_encode([$riga->id, $seconda->id])]);

    $esito = FermeNelRegistro::dividi(RegistroInvio::all(), (int) $s->condominio->id, fn (RegistroInvio $r) => $r->documentabile_id);
    expect($esito)->toBe(['in_coda_da_tempo' => 0, 'ferme' => ['quante' => 1, 'dal' => '2026-11-30', 'url' => efrInbox($s->condominio->id)]]);
});

test('l\'elenco della finestra porta l\'importo in centesimi: la ricevuta quanto è entrato in cassa, la lettera il totale chiesto; un\'email senza registro no', function () {
    [$s, , $riga] = efrRicevutaFerma($this);
    $admin = amministratoreRicevute();

    $righe = collect(app(\App\Services\Coda\EmailFerme::class)->elenco($admin, (int) $s->condominio->id)['righe']);
    expect($righe->sole()['importo'])->toBe(15000);
    // La stessa ricevuta a un secondo indirizzo nello stesso messaggio: una volta sola.
    $copia = $riga->replicate();
    $copia->destinatario = 'altra@example.test';
    $copia->save();
    EmailFerma::query()->update(['righe_registro' => json_encode([$riga->id, $copia->id])]);
    expect(app(\App\Services\Coda\EmailFerme::class)->elenco($admin, (int) $s->condominio->id)['righe'][0]['importo'])->toBe(15000);
    EmailFerma::query()->update(['righe_registro' => json_encode([$riga->id])]);
    $copia->delete();

    $riga->update(['tipo' => 'sollecito', 'dati' => ['lettera' => 'L-1', 'righe' => [], 'totale' => 64000]]);
    EmailFerma::query()->update(['classe' => \App\Notifications\Gestionale\LetteraNotification::class]);
    expect(app(\App\Services\Coda\EmailFerme::class)->elenco($admin, (int) $s->condominio->id)['righe'][0]['importo'])->toBe(64000);

    EmailFerma::query()->update(['righe_registro' => null]);
    expect(app(\App\Services\Coda\EmailFerme::class)->elenco($admin, (int) $s->condominio->id)['righe'][0]['importo'])->toBeNull();
});

test('la riga di una lettera ferma dice che lettera è: «Lettera di sollecito», «di diffida», «di messa in mora», «di promemoria»', function (string $tipo, string $parole) {
    [$s, , $riga] = efrRicevutaFerma($this);
    $riga->update(['tipo' => $tipo, 'dati' => ['lettera' => 'L-1', 'righe' => [], 'totale' => 64000]]);
    $comando = new \Illuminate\Notifications\SendQueuedNotifications(collect([$s->anna]), new \App\Notifications\Gestionale\LetteraNotification([$riga->id]), ['mail']);

    $descrizione = app(\App\Services\Coda\EmailFerme::class)->descrivi(['data' => ['command' => serialize($comando)]], \App\Notifications\Gestionale\LetteraNotification::class);

    expect($descrizione['argomento'])->toStartWith($parole . ' — ');
})->with([['sollecito', 'Lettera di sollecito'], ['diffida', 'Lettera di diffida'], ['messa_in_mora', 'Lettera di messa in mora'], ['promemoria', 'Lettera di promemoria']]);
