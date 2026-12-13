<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, tappa 3 (Coda 956, decisioni 1281–1288): la fotografia dei millesimi dell'esercizio e i suoi lettori.
 *
 * Il caso del riscaldamento annuale: nel 2026 la spesa è € 10.000,00, Rossi ha 100 millesimi su 1.000 e le rate chiedevano € 9.500,00 (Rossi € 950,00).
 * A gennaio 2027 i millesimi di Rossi vanno a 120 (Verdi a 880). Il 2026 fotografato resta con i suoi millesimi: Rossi deve ancora € 50,00. Con la
 * fotografia riscritta («Anche per il 2026») diventa € 250,00. Senza la fotografia (i dati di prima) legge i dati di oggi, come sempre.
 */

use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoRate;
use App\Services\Gestionale\MillesimiConIlTerminato;
use App\Services\Gestionale\MillesimiDellEsercizio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PianoRateScenario.php';
require_once __DIR__.'/ConguaglioMisuraScenario.php';

uses(RefreshDatabase::class);

/**
 * Rossi (Interno 4, 100) e Verdi (Interno 5, 900) sulla tabella «Riscaldamento»; la voce «Riscaldamento» a € 9.500,00 con il piano 2026 emesso per
 * intero; € 10.000,00 di spesa sul giornale del 2026; il 2026 terminato, il 2027 in corso.
 */
function b3fmScenario($test, string $stato2026 = 'terminato'): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Riscaldamento', ['4' => 100, '5' => 900])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Riscaldamento', 950000, ['Riscaldamento' => 100]);
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05');
    PianoRate::where('nome', 'Preventivo 2026')->where('condominio_id', $s->c->id)->firstOrFail()->capitoli()->attach($s->voci['Riscaldamento']['conto']->id, ['importo' => null, 'note' => null]);
    $s->genera('Preventivo 2026');
    $adesso = now()->format('Y-m-d H:i:s');
    $costi = DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'ruolo' => null, 'codice' => 'B3FM-COSTI', 'nome' => 'Costi', 'tipo' => 'costo', 'categoria' => 'costi',
        'created_at' => $adesso, 'updated_at' => $adesso]);
    $debiti = DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'ruolo' => null, 'codice' => 'B3FM-DEB', 'nome' => 'Debiti verso fornitori', 'tipo' => 'passivo',
        'categoria' => 'debiti', 'created_at' => $adesso, 'updated_at' => $adesso]);
    cgmSpesa($s->c, $s->e, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->voci['Riscaldamento']['conto']->id, 1000000, '2026-10-01', $costi, $debiti, null, $adesso);
    $test->travelTo('2026-12-10 10:00:00');
    $s->emetti('Preventivo 2026', '2026-12-31')->assertSessionHasNoErrors();
    apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, $stato2026);
    $test->travelTo('2027-01-15 10:00:00');

    return $s;
}

/** Rossi e Verdi con i millesimi nuovi, scritti sulla tabella come «Salva quote». */
function b3fmCambiaIMillesimi(Beta51Scenario $s, float $rossi = 120.0, float $verdi = 880.0): void
{
    DB::table('quote_tabella')->where('tabella_id', $s->tabelle['Riscaldamento']->id)->where('immobile_id', $s->unita['4']->id)->update(['valore' => $rossi]);
    DB::table('quote_tabella')->where('tabella_id', $s->tabelle['Riscaldamento']->id)->where('immobile_id', $s->unita['5']->id)->update(['valore' => $verdi]);
}

function b3fmRossi(Beta51Scenario $s): int
{
    return MillesimiConIlTerminato::conguagli($s->e->fresh())[$s->persona('rossi')->id] ?? 0;
}

function b3fmVoce(Beta51Scenario $s): int
{
    return (int) $s->voci['Riscaldamento']['conto']->id;
}

function b3fmFotografa(Beta51Scenario $s): int
{
    return MillesimiDellEsercizio::scatta($s->e->fresh(), MillesimiDellEsercizio::APERTURA);
}

it('1281 — riscaldamento: con la fotografia il 2026 resta € 50,00 anche dopo il cambio di Rossi a 120; con «riscrivi» diventa € 250,00', function () {
    $s = b3fmScenario($this);
    // Prima di ogni cambio, i dati di oggi e la fotografia dicono la stessa cosa: Rossi deve € 1.000,00 meno i € 950,00 delle rate.
    expect(b3fmRossi($s))->toBe(5000);

    expect(b3fmFotografa($s))->toBeGreaterThan(0);
    b3fmCambiaIMillesimi($s);

    // Il 2026 fotografato non si muove.
    expect(b3fmRossi($s))->toBe(5000);

    // «Anche per il 2026»: la fotografia si riscrive con i dati di oggi.
    MillesimiDellEsercizio::riscrivi($s->e->fresh(), MillesimiDellEsercizio::AGGIORNAMENTO, [(int) $s->tabelle['Riscaldamento']->id], [b3fmVoce($s)]);
    expect(b3fmRossi($s))->toBe(25000);
});

it('1281 — senza la fotografia (esercizio terminato prima dell\'aggiornamento) il 2026 legge i dati di oggi, come sempre', function () {
    $s = b3fmScenario($this);
    expect(b3fmRossi($s))->toBe(5000);

    b3fmCambiaIMillesimi($s);

    expect(DB::table('fotografie_dei_millesimi')->count())->toBe(0)
        ->and(b3fmRossi($s))->toBe(25000);
});

it('1281 — «comeSe» non lascia niente nel database né in memoria, anche se il calcolo solleva', function () {
    $s = b3fmScenario($this);
    b3fmFotografa($s);
    b3fmCambiaIMillesimi($s);
    $e = $s->e->fresh();
    $prima = [DB::table('fotografie_dei_millesimi')->count(), DB::table('fotografie_dei_valori')->count(), DB::table('fotografie_delle_divisioni')->count()];

    // Con i dati di oggi in prova, il 2026 si legge come se fosse riscritto: € 250,00.
    $visto = MillesimiDellEsercizio::comeSe($e, [(int) $s->tabelle['Riscaldamento']->id], [b3fmVoce($s)], null, fn () => b3fmRossi($s));
    expect($visto)->toBe(25000)
        ->and([DB::table('fotografie_dei_millesimi')->count(), DB::table('fotografie_dei_valori')->count(), DB::table('fotografie_delle_divisioni')->count()])->toBe($prima)
        // Fuori dalla prova, la fotografia vera è tornata: € 50,00.
        ->and(b3fmRossi($s))->toBe(5000);

    // Il calcolo che solleva lascia la memoria com'era.
    expect(fn () => MillesimiDellEsercizio::comeSe($e, [(int) $s->tabelle['Riscaldamento']->id], [b3fmVoce($s)], null, function () {
        throw new RuntimeException('il calcolo si ferma');
    }))->toThrow(RuntimeException::class, 'il calcolo si ferma');
    expect(b3fmRossi($s))->toBe(5000)
        ->and([DB::table('fotografie_dei_millesimi')->count(), DB::table('fotografie_dei_valori')->count(), DB::table('fotografie_delle_divisioni')->count()])->toBe($prima);
});

it('1281 — «scatta» non riscrive ciò che c\'è: la fotografia è quella del primo momento', function () {
    $s = b3fmScenario($this);
    $scritte = b3fmFotografa($s);
    b3fmCambiaIMillesimi($s);

    expect(b3fmFotografa($s))->toBe(0)
        ->and(DB::table('fotografie_dei_millesimi')->count())->toBe($scritte)
        ->and(b3fmRossi($s))->toBe(5000);
});

it('1281 — una tabella, una voce e un\'unità nate dopo la fotografia non ci sono: si leggono come oggi', function () {
    $s = b3fmScenario($this);
    b3fmFotografa($s);
    $e = $s->e->fresh();

    $nuova = $s->tabella('Scale', ['4' => 500, '5' => 500])->tabelle['Scale'];
    $s->voce('Ordinaria', 'Scale lavate', 10000, ['Scale' => 100]);
    $unita6 = $s->unitaSeManca('6');
    DB::table('quote_tabella')->insert(['tabella_id' => $s->tabelle['Riscaldamento']->id, 'immobile_id' => $unita6->id, 'valore' => 50.0, 'created_at' => now(), 'updated_at' => now()]);

    $lettore = MillesimiDellEsercizio::per($e, (int) $s->gestioni['Ordinaria']['g']->id);
    $nuovaVoce = (int) $s->voci['Scale lavate']['conto']->id;
    expect($lettore->haLaTabella((int) $s->tabelle['Riscaldamento']->id))->toBeTrue()
        ->and($lettore->haLaTabella((int) $nuova->id))->toBeFalse()
        ->and($lettore->haLaVoce(b3fmVoce($s)))->toBeTrue()
        ->and($lettore->haLaVoce($nuovaVoce))->toBeFalse()
        // La tabella fotografata non ha l'unità nata dopo; quella nuova legge i dati di oggi.
        ->and(array_keys($lettore->valori([(int) $s->tabelle['Riscaldamento']->id])[(int) $s->tabelle['Riscaldamento']->id]))->not->toContain((int) $unita6->id)
        ->and(array_keys($lettore->valori([(int) $nuova->id])[(int) $nuova->id]))->toContain((int) $s->unita['4']->id);
});

it('1281 — l\'apertura scatta la fotografia nella stessa transazione: se l\'apertura fallisce non ne resta traccia', function () {
    $s = b3fmScenario($this);
    $e = $s->e->fresh();

    try {
        DB::transaction(function () use ($e) {
            MillesimiDellEsercizio::scatta($e, MillesimiDellEsercizio::APERTURA);
            expect(DB::table('fotografie_dei_millesimi')->count())->toBeGreaterThan(0);
            throw new RuntimeException('l\'apertura si ferma');
        });
    } catch (RuntimeException) {
    }

    expect(DB::table('fotografie_dei_millesimi')->count())->toBe(0)
        ->and(DB::table('fotografie_dei_valori')->count())->toBe(0)
        ->and(DB::table('fotografie_delle_divisioni')->count())->toBe(0);
});

it('1281 — l\'apertura vera scrive la fotografia dell\'esercizio che si chiude, con l\'origine «apertura»', function () {
    $s = b3fmScenario($this);
    $sorgente = file_get_contents(app_path('Services/Gestionale/Esercizi/AperturaDellEsercizio.php'));
    $posizioneImporti = strpos($sorgente, 'ImportoDellaVoce::fotografa($uscente, $nuovo);');
    $posizioneMillesimi = strpos($sorgente, 'MillesimiDellEsercizio::scatta($uscente, MillesimiDellEsercizio::APERTURA);');

    // Dentro la stessa chiusura della transazione, subito dopo la fotografia degli importi.
    expect($posizioneImporti)->not->toBeFalse()->and($posizioneMillesimi)->toBeGreaterThan($posizioneImporti)
        ->and($posizioneMillesimi - $posizioneImporti)->toBeLessThan(900);

    b3fmFotografa($s);
    expect(DB::table('fotografie_dei_millesimi')->where('esercizio_id', $s->e->id)->pluck('origine')->unique()->values()->all())->toBe(['apertura']);
});

it('1281 — la fotografia si legge nell\'ordine giusto: valori della tabella e divisioni della voce', function () {
    $s = b3fmScenario($this);
    b3fmFotografa($s);
    b3fmCambiaIMillesimi($s);
    $lettore = MillesimiDellEsercizio::per($s->e->fresh(), (int) $s->gestioni['Ordinaria']['g']->id);
    $tab = (int) $s->tabelle['Riscaldamento']->id;

    $valori = $lettore->valori([$tab])[$tab];
    expect((float) $valori[(int) $s->unita['4']->id]['valore'])->toBe(100.0)
        ->and((float) $valori[(int) $s->unita['5']->id]['valore'])->toBe(900.0);

    $legami = $lettore->legami([b3fmVoce($s)])[b3fmVoce($s)];
    expect($legami)->toHaveCount(1)
        ->and((int) $legami[0]->tabella_id)->toBe($tab)
        ->and((float) $legami[0]->coefficiente)->toBe(100.0)
        ->and(collect($legami[0]->ripartizioni)->mapWithKeys(fn ($r) => [$r->soggetto => (float) $r->percentuale])->all())->toBe(['proprietario' => 100.0]);
});

it('1288 — la fotografia di una gestione (la stagione) vince sulla riga di tutte per quella gestione, e le altre gestioni non la vedono', function () {
    $s = b3fmScenario($this);
    $s->gestione('Riscaldamento stagione');
    $g1 = (int) $s->gestioni['Ordinaria']['g']->id;
    $g2 = (int) $s->gestioni['Riscaldamento stagione']['g']->id;
    DB::table('esercizio_gestione')->insertOrIgnore(['esercizio_id' => $s->e->id, 'gestione_id' => $g2, 'attiva' => true, 'created_at' => now(), 'updated_at' => now()]);
    $tab = (int) $s->tabelle['Riscaldamento']->id;

    // La riga di tutte, con Rossi a 100; poi Rossi a 120 e la fotografia della sola seconda gestione.
    b3fmFotografa($s);
    b3fmCambiaIMillesimi($s);
    MillesimiDellEsercizio::riscrivi($s->e->fresh(), MillesimiDellEsercizio::AGGIORNAMENTO, [$tab], [], $g2);

    $rossi = (int) $s->unita['4']->id;
    $letto = fn (int $g) => (float) MillesimiDellEsercizio::per($s->e->fresh(), $g)->valori([$tab])[$tab][$rossi]['valore'];
    expect($letto($g2))->toBe(120.0)
        ->and($letto($g1))->toBe(100.0)
        // Senza gestione la riga è quella di tutte.
        ->and((float) MillesimiDellEsercizio::per($s->e->fresh(), null)->valori([$tab])[$tab][$rossi]['valore'])->toBe(100.0);

    // «Anche per il 2026» senza gestione riscrive la riga di tutte e toglie quella della singola stagione.
    MillesimiDellEsercizio::riscrivi($s->e->fresh(), MillesimiDellEsercizio::AGGIORNAMENTO, [$tab], []);
    expect($letto($g1))->toBe(120.0)->and($letto($g2))->toBe(120.0)
        ->and(DB::table('fotografie_dei_millesimi')->where('esercizio_id', $s->e->id)->where('tipo', 'tabella')->where('oggetto_id', $tab)->where('gestione_id', '!=', 0)->count())->toBe(0);
});

it('1139 — l\'unità con un millesimo nella fotografia di un esercizio non in corso non si elimina: con l\'approvato la frase della 1139, con il terminato la strada', function () {
    $s = b3fmScenario($this, 'approvato');
    // Un'unità senza registrazioni: la sola cosa che la trattiene è il suo millesimo nella fotografia.
    $s->unitaSeManca('6');
    DB::table('quote_tabella')->insert(['tabella_id' => $s->tabelle['Riscaldamento']->id, 'immobile_id' => $s->unita['6']->id, 'valore' => 50.0, 'created_at' => now(), 'updated_at' => now()]);
    b3fmFotografa($s);
    \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'Modifica condomini', 'guard_name' => 'web']);
    $s->admin->givePermissionTo('Modifica condomini');
    $frase = 'L\'unità «Interno 6» ha millesimi nell\'esercizio ' . $s->e->fresh()->nomeEStato() . ', che non cambia più: eliminata, quei millesimi sparirebbero dalle tabelle di quell\'anno. Lasciala in elenco.';

    $this->actingAs($s->admin)->delete(route('admin.gestionale.immobili.destroy', [$s->c, $s->unita['6']]))->assertSessionHas('message', ['type' => 'error', 'message' => $frase]);
    expect(DB::table('immobili')->where('id', $s->unita['6']->id)->exists())->toBeTrue()
        ->and(MillesimiDellEsercizio::rifiutoDellEliminazioneDellUnita($s->unita['6']))->toBe($frase);

    // Con il 2026 terminato la strada è portare a zero, per quell'anno, e poi eliminare.
    $terminato = b3fmScenario($this, 'terminato');
    $terminato->unitaSeManca('6');
    DB::table('quote_tabella')->insert(['tabella_id' => $terminato->tabelle['Riscaldamento']->id, 'immobile_id' => $terminato->unita['6']->id, 'valore' => 50.0, 'created_at' => now(), 'updated_at' => now()]);
    b3fmFotografa($terminato);
    expect(MillesimiDellEsercizio::rifiutoDellEliminazioneDellUnita($terminato->unita['6']))->toContain('Porta a zero i suoi millesimi');
});

it('un\'unità creata per errore prima dell\'aggiornamento si elimina: la fotografia di un esercizio finito prima di lei, e senza spese, non la trattiene', function () {
    $s = b3fmScenario($this, 'terminato');
    $s->unitaSeManca('6');
    DB::table('quote_tabella')->insert(['tabella_id' => $s->tabelle['Riscaldamento']->id, 'immobile_id' => $s->unita['6']->id, 'valore' => 50.0, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('fotografie_dei_millesimi')->where('esercizio_id', $s->e->id)->delete();
    $vecchio = \App\Models\Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2020', 'data_inizio' => '2020-01-01', 'data_fine' => '2020-12-31', 'stato' => 'chiuso']);
    MillesimiDellEsercizio::scatta($vecchio, MillesimiDellEsercizio::AGGIORNAMENTO);
    expect(MillesimiDellEsercizio::rifiutoDellEliminazioneDellUnita($s->unita['6']))->toBeNull();

    // Con una spesa nel 2020, o se l'unità c'era già, i millesimi restano.
    DB::table('immobili')->where('id', $s->unita['6']->id)->update(['created_at' => '2020-05-01 10:00:00']);
    expect(MillesimiDellEsercizio::rifiutoDellEliminazioneDellUnita($s->unita['6']))->toContain('Esercizio 2020');
    DB::table('immobili')->where('id', $s->unita['6']->id)->update(['created_at' => '2026-05-01 10:00:00']);
    $scrittura = DB::table('righe_scritture')->whereNotNull('voce_spesa_id')->value('scrittura_id');
    expect($scrittura)->not->toBeNull();
    DB::table('scritture_contabili')->where('id', $scrittura)->update(['esercizio_id' => $vecchio->id]);
    expect(MillesimiDellEsercizio::rifiutoDellEliminazioneDellUnita($s->unita['6']))->toContain('Esercizio 2020');
});

it('1281 — la tabella e la voce fotografate: la tabella non si elimina; la voce senza spese sì, e la sua fotografia se ne va', function () {
    $s = b3fmScenario($this);
    b3fmFotografa($s);
    $tab = $s->tabelle['Riscaldamento'];
    expect(MillesimiDellEsercizio::rifiutoDellEliminazioneDellaTabella($tab))->toContain('è la tabella della voce «Riscaldamento»');

    // La voce con spese in quell'esercizio resta.
    expect(MillesimiDellEsercizio::rifiutoDellEliminazioneDellaVoce($s->voci['Riscaldamento']['conto']))->toContain('ha spese nell\'esercizio');

    // Una voce nuova, fotografata e senza spese: si elimina e la fotografia se ne va.
    $nuova = $s->voce('Ordinaria', 'Senza spese', 0, ['Riscaldamento' => 100])->voci['Senza spese']['conto'];
    MillesimiDellEsercizio::riscrivi($s->e->fresh(), MillesimiDellEsercizio::AGGIORNAMENTO, [], [(int) $nuova->id]);
    expect(DB::table('fotografie_dei_millesimi')->where('tipo', 'voce')->where('oggetto_id', $nuova->id)->count())->toBe(1)
        ->and(MillesimiDellEsercizio::rifiutoDellEliminazioneDellaVoce($nuova))->toBeNull();
    MillesimiDellEsercizio::togli(MillesimiDellEsercizio::VOCE, (int) $nuova->id);
    expect(DB::table('fotografie_dei_millesimi')->where('tipo', 'voce')->where('oggetto_id', $nuova->id)->count())->toBe(0)
        ->and(DB::table('fotografie_delle_divisioni')->count())->toBe(1);
});

it('1281 — la fotografia non trattiene l\'eliminazione dell\'esercizio: se ne va con lui', function () {
    $s = b3fmScenario($this);
    b3fmFotografa($s);
    expect(DB::table('fotografie_dei_millesimi')->where('esercizio_id', $s->e->id)->count())->toBeGreaterThan(0);

    $sorgente = file_get_contents(app_path('Http/Controllers/Gestionale/Esercizi/EsercizioController.php'));
    expect($sorgente)->not->toContain('fotografie_dei_millesimi');

    DB::table('fotografie_dei_millesimi')->where('esercizio_id', $s->e->id)->count();
    DB::statement('PRAGMA foreign_keys = ON');
    DB::table('esercizi')->where('id', $s->e->id)->delete();
    expect(DB::table('fotografie_dei_millesimi')->where('esercizio_id', $s->e->id)->count())->toBe(0)
        ->and(DB::table('fotografie_dei_valori')->count())->toBe(0)
        ->and(DB::table('fotografie_delle_divisioni')->count())->toBe(0);
});

it('«approvato» è l\'esercizio chiuso alla scrittura o con una versione approvata', function () {
    $s = b3fmScenario($this);
    $e = $s->e->fresh();
    expect(MillesimiDellEsercizio::approvato($e))->toBeFalse();

    DB::table('esercizi')->where('id', $e->id)->update(['stato' => 'approvato']);
    expect(MillesimiDellEsercizio::approvato($e->fresh()))->toBeTrue();

    DB::table('esercizi')->where('id', $e->id)->update(['stato' => 'bloccato']);
    expect(MillesimiDellEsercizio::approvato($e->fresh()))->toBeTrue();
});

it('0.3 — la tabella o il coefficiente di una voce con la fotografia del 2026 si cambiano con il piano 2026 approvato; senza la fotografia resta bloccata', function () {
    $s = b3fmScenario($this);
    $voce = $s->voci['Riscaldamento']['conto'];

    // Senza la fotografia: il piano 2026 approvato tiene la voce.
    expect(\App\Services\Gestionale\BloccoDellaVoce::rifiutoPerLaVoce($voce))->not->toBeNull();

    // Con la fotografia di quella voce nel 2026 (terminato): il piano 2026 legge le tabelle di allora, e il cambio non lo tocca.
    b3fmFotografa($s);
    expect(\App\Services\Gestionale\BloccoDellaVoce::rifiutoPerLaVoce($voce))->toBeNull();

    // Il piano di un esercizio in corso resta fuori dall'eccezione: la fotografia vale per gli esercizi che non lo sono.
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => 'aperto']);
    expect(\App\Services\Gestionale\BloccoDellaVoce::rifiutoPerLaVoce($voce))->not->toBeNull();
});
