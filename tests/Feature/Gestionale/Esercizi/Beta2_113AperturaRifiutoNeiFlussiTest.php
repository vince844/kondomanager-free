<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 3a, dalla prova d'insieme con la pagina: il rifiuto «apri il 2027» arriva alla pagina con `perLaPagina()` (la chiave
 * `esercizio_da_aprire`, una riga sola, e il flash con i dati del pulsante) anche dai due flussi che lo perdevano:
 * - il già versato «ancora in cassa», che accredita la cassa con la data di oggi: oltre la fine dell'in corso diceva «Crea prima l'esercizio» sotto
 *   la cassa; senza un esercizio in corso lo dice ancora;
 * - la registrazione di un passaggio, che prendeva ogni errore sotto «passaggio».
 * La frase è quella della 1151: «Il 04/01/2027 non cade in nessun esercizio: il 2026 è finito il 31/12/2026. Apri il 2027 e registra di nuovo.»
 */

use App\Actions\Cassa\RegistraContributoInCassaAction;
use App\Exceptions\Gestionale\EsercizioDaAprireException;
use App\Models\Anagrafica;
use App\Models\Esercizio;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ContributoVersato;
use App\Models\Immobile;
use App\Models\Gestionale\Subentro;
use App\Models\Tabella;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

require_once __DIR__ . '/../GestionaleTestHelpers.php';
require_once __DIR__ . '/../Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

const AP3R_FRASE = 'Il 04/01/2027 non cade in nessun esercizio: il 2026 è finito il 31/12/2026. Apri il 2027 e registra di nuovo.';

/** Il rifiuto come la pagina lo riceve: la frase sotto il codice, sola; i dati del pulsante nel flash. */
function ap3rRifiutato($risposta): void
{
    $risposta->assertRedirect();
    expect(session('errors')?->getMessages())->toBe([EsercizioDaAprireException::CODICE => [AP3R_FRASE]])
        ->and(session(EsercizioDaAprireException::CODICE))->toBe(['da_aprire' => '2027', 'dal' => '2027-01-01', 'al' => '2027-12-31']);
}

/** Il 2026 in corso, una voce «da esercizio precedente» da € 1.100,00 su due unità e la banca; oggi il 10/12/2026. */
function ap3rContributi($test): object
{
    $test->travelTo('2026-12-10 10:00:00');
    $test->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole('amministratore');
    [$condominio, $esercizio, $gestione] = setupContabile();
    $pianoConto = DB::table('piani_conti')->where('gestione_id', $gestione->id)->first();
    $tabella = Tabella::create(['condominio_id' => $condominio->id, 'nome' => 'Millesimi Proprietà', 'tipo' => 'standard', 'quota' => 'millesimi', 'attiva' => true]);
    $conto = Conto::forceCreate(['piano_conto_id' => $pianoConto->id, 'nome' => 'Lavori ristrutturazione', 'importo' => 110_000, 'tipo' => 'spesa', 'attivo' => true,
        'richiede_gia_versato' => true]);
    $pivot = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $conto->id, 'tabella_id' => $tabella->id, 'coefficiente' => 100,
        'created_at' => now(), 'updated_at' => now()]);
    DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $pivot, 'soggetto' => 'proprietario', 'percentuale' => 100,
        'created_at' => now(), 'updated_at' => now()]);
    $unita = [];
    foreach ([1, 2] as $n) {
        $immobile = Immobile::forceCreate(['condominio_id' => $condominio->id, 'nome' => "Interno {$n}", 'descrizione' => 'App', 'interno' => (string) $n]);
        $persona = Anagrafica::forceCreate(['nome' => "Proprietario {$n}", 'email' => "ap3r{$n}@example.com", 'indirizzo' => 'Via Roma 1',
            'codice_fiscale' => 'APTREERRE' . str_pad((string) $n, 7, '0', STR_PAD_LEFT)]);
        DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $persona->id, 'immobile_id' => $immobile->id, 'tipologia' => 'proprietario', 'quota' => 100.0,
            'attivo' => true, 'data_inizio' => '2026-01-01']);
        DB::table('quote_tabella')->insert(['tabella_id' => $tabella->id, 'immobile_id' => $immobile->id, 'valore' => 500, 'created_at' => now(), 'updated_at' => now()]);
        $unita[] = $immobile;
    }
    $contoBanca = DB::table('conti_contabili')->insertGetId(['condominio_id' => $condominio->id, 'ruolo' => 'conto_bancario', 'codice' => 'BANCA.AP3R',
        'nome' => 'Banca della prova', 'tipo' => 'attivo', 'categoria' => 'liquidita', 'created_at' => now(), 'updated_at' => now()]);
    $cassa = Cassa::create(['condominio_id' => $condominio->id, 'nome' => 'Banca della prova', 'tipo' => 'banca', 'conto_contabile_id' => $contoBanca,
        'saldo_iniziale' => 0, 'attiva' => true]);

    return (object) compact('admin', 'condominio', 'esercizio', 'conto', 'unita', 'cassa');
}

/** Il già versato di € 500,00 sull'Interno 1, «i soldi sono ancora in cassa». */
function ap3rGiaVersato($test, object $s)
{
    return $test->actingAs($s->admin)->from('/contributi')->put("/admin/gestionale/{$s->condominio->id}/contributi/{$s->conto->id}", [
        'natura' => 'fondo_vincolato',
        'righe' => [['immobile_id' => $s->unita[0]->id, 'gia_versato' => 50_000]],
        'liquidita_stato' => 'registrata_in_cassa',
        'cassa_id' => $s->cassa->id,
    ]);
}

it('il già versato «ancora in cassa» il 04/01/2027, con il solo 2026 in corso: il rifiuto «apri il 2027» con i dati del pulsante, non «Crea prima l\'esercizio»; niente salvato', function () {
    $s = ap3rContributi($this);
    $this->travelTo('2027-01-04 10:00:00');

    ap3rRifiutato(ap3rGiaVersato($this, $s));

    expect(ContributoVersato::count())->toBe(0)
        ->and(DB::table('scritture_contabili')->count())->toBe(0);

    // L'azione dice lo stesso rifiuto a chi la chiama: non lo nasconde più dietro «nessun esercizio».
    expect(fn () => RegistraContributoInCassaAction::motivoDelRifiuto($s->cassa->fresh()))->toThrow(EsercizioDaAprireException::class, AP3R_FRASE);
});

it('il già versato «ancora in cassa» senza un esercizio in corso: la frase di oggi sotto la cassa; con il 2026 in corso il 10/12/2026 la cassa sale di € 500,00', function () {
    $s = ap3rContributi($this);
    DB::table('esercizi')->where('id', $s->esercizio->id)->update(['stato' => Esercizio::TERMINATO]);
    $this->travelTo('2027-01-04 10:00:00');

    ap3rGiaVersato($this, $s)->assertSessionHasErrors(['cassa_id' => RegistraContributoInCassaAction::SENZA_ESERCIZIO]);
    expect(session(EsercizioDaAprireException::CODICE))->toBeNull()
        ->and(ContributoVersato::count())->toBe(0);

    // La controprova: nel suo anno l'accredito si scrive come prima.
    DB::table('esercizi')->where('id', $s->esercizio->id)->update(['stato' => Esercizio::IN_CORSO]);
    $this->travelTo('2026-12-10 10:00:00');
    ap3rGiaVersato($this, $s)->assertSessionHasNoErrors();
    expect(DB::table('scritture_contabili')->where('tipo_movimento', 'accantonamento')->count())->toBe(1);
});

/** L'Interno 4 di Rossi e Verdi, metà per uno, con il 2026 in corso; oggi il 04/01/2027. */
function ap3rPassaggi($test): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 1000])->titolare('4', 'rossi', quota: 50)->titolare('4', 'verdi', quota: 50)
        ->gestione('Ordinaria');
    $s->persona('bianchi');
    $test->travelTo('2027-01-04 10:00:00');

    return $s;
}

/**
 * Il passaggio come lo manda la pagina: l'anteprima prima, con le sue impronte e la spunta se il pannello la chiede. `$guasto`, fra l'anteprima e la
 * registrazione, fa nascere l'errore alla creazione del passaggio (l'anteprima crea il passaggio anche lei, a secco, e lo toglie).
 */
function ap3rRegistra($test, Beta51Scenario $s, array $dati, \Throwable $guasto)
{
    $pannello = $test->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['4']]), $dati)->assertOk()->json();
    if (isset($dati['righe_uscenti'])) {
        $dati += ['impronta_del_gruppo' => $pannello['impronta']];
    }
    if ($pannello['cancello']['richiesto'] ?? false) {
        $dati += ['ho_letto' => true, 'nota_cancello' => 'Letto: il pannello è stato controllato nella prova'];
    }
    if (($pannello['ordinaria']['impronta'] ?? null) !== null) {
        $dati += ['ordinaria_impronta' => $pannello['ordinaria']['impronta']];
    }
    Subentro::creating(fn () => throw $guasto);

    // Nei test `ErroriDiagnosticabili` rilancia ogni errore, e il rifiuto si mostrerebbe da sé con il suo `render`: la registrazione gira come in
    // un'installazione, dove il `catch` generico lo metteva sotto «passaggio». Il registro degli errori non si scrive; il gettone del modulo, che fuori
    // dai test si controlla, qui non c'è.
    Log::spy();
    $test->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class);
    $ambiente = app()['env'];
    app()['env'] = 'production';
    try {
        return $test->actingAs($s->admin)->from('/passaggio')->post(route('admin.gestionale.immobili.passaggi.store', [$s->c, $s->unita['4']]), $dati);
    } finally {
        app()['env'] = $ambiente;
    }
}

/**
 * Oggi nessun punto del passaggio chiede l'esercizio della data al servizio: il rifiuto si fa nascere alla creazione del passaggio, dentro la transazione,
 * dove arriverebbe da un punto che scrive con la data (il conguaglio, un incasso). Il `catch` generico lo metteva sotto «passaggio».
 */
it('il passaggio di una persona che incontra il rifiuto «apri il 2027»: torna con il codice e i dati del pulsante, non sotto «passaggio»; niente scritto', function () {
    $s = ap3rPassaggi($this);
    $dati = $s->modulo('vendita', '4', 'rossi', 'bianchi', '2026-11-16');

    ap3rRifiutato(ap3rRegistra($this, $s, $dati, EsercizioDaAprireException::perLaData($s->e->fresh(), '2027-01-04')));

    expect(Subentro::count())->toBe(0)
        ->and(DB::table('anagrafica_immobile')->where('immobile_id', $s->unita['4']->id)->whereNull('data_fine')->count())->toBe(2);
});

it('i passaggi registrati insieme che incontrano il rifiuto «apri il 2027»: lo stesso, non sotto «passaggio»; niente scritto', function () {
    $s = ap3rPassaggi($this);
    $righe = DB::table('anagrafica_immobile')->where('immobile_id', $s->unita['4']->id)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

    ap3rRifiutato(ap3rRegistra($this, $s, [
        'tipo' => 'vendita', 'righe_uscenti' => $righe, 'riga_uscente_id' => null, 'anagrafica_entrante_id' => $s->persona('bianchi')->id,
        'decorrenza' => '2026-11-16', 'quota' => 100, 'tipologia' => 'proprietario', 'copia_autentica' => true, 'copia_autentica_il' => '2026-11-16',
        'estremi_titolo' => 'Rogito del notaio Verdi, rep. 4521', 'pertinenze' => [],
    ], EsercizioDaAprireException::perLaData($s->e->fresh(), '2027-01-04')));

    expect(Subentro::count())->toBe(0)
        ->and(DB::table('anagrafica_immobile')->where('immobile_id', $s->unita['4']->id)->whereNull('data_fine')->count())->toBe(2);
});

it('un altro errore del passaggio resta sotto «passaggio», come prima', function () {
    $s = ap3rPassaggi($this);
    ap3rRegistra($this, $s, $s->modulo('vendita', '4', 'rossi', 'bianchi', '2026-11-16'), new \RuntimeException('guasto della prova'))
        ->assertSessionHasErrors(['passaggio']);
    expect(session(EsercizioDaAprireException::CODICE))->toBeNull()->and(Subentro::count())->toBe(0);
});
