<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 476: «Sincronizza e ricalcola» aggiunge a un piano del nuovo esercizio la voce che la sua pagina propone, anche se l'ha chiesta il piano dell'anno prima.
 *
 * Il caso: Pulizie € 960,00 e Giardino € 400,00, tutte e due nel piano del 2026. Aperto il 2027, il suo piano chiede solo Giardino, e la pagina propone Pulizie.
 * Prima della correzione la voce non entrava, perché il piano del 2026 l'aveva già, e il messaggio dava la ragione delle sottovoci.
 *
 * Restano fuori, com'erano: la voce che un altro piano dello stesso esercizio chiede già, quella della straordinaria che continua (decisione 1147) e quella
 * della stagione a cavallo (Coda 987), perché i condòmini la pagherebbero due volte.
 *
 * Non copre: la finestra con le caselle (prova a video).
 */

use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    // Il clic dell'apertura scrive il riepilogo in PDF: sul disco finto.
    \Illuminate\Support\Facades\Storage::fake('local');
});

/** Rossi 600 e Verdi 400; Pulizie € 960,00 e Giardino € 400,00 nell'ordinaria, tutte e due nel piano del 2026. */
function sneCaso($test, ?callable $altro = null): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 96000, ['Proprietà' => 100])->voce('Ordinaria', 'Giardino', 40000, ['Proprietà' => 100]);
    if ($altro !== null) {
        $altro($s);
    }
    $s->pianoOrdinario('Rate 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05', capitoli: true)->genera('Rate 2026');

    return $s;
}

/** Il clic di «Apri il 2027», l'8/1/2027, con le altre gestioni spuntate; restituisce il 2027. */
function sneApri($test, Beta51Scenario $s, array $gestioni = []): Esercizio
{
    $test->travelTo('2027-01-08 10:00:00');
    $test->actingAs($s->admin)->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), ['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01',
        'data_fine' => '2027-12-31', 'gestioni' => $gestioni, 'preventivo' => 'importi'])->assertSessionHasNoErrors();

    return Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->sole();
}

/** Un piano del 2027 «Dalle voci», generato, con ogni voce per il suo importo. @param array<string, int> $voci */
function snePiano(Beta51Scenario $s, Esercizio $e2027, string $gestione, array $voci, string $nome = 'Rate 2027'): PianoRate
{
    $piano = PianoRate::create(['condominio_id' => $s->c->id, 'gestione_id' => $s->gestioni[$gestione]['g']->id, 'esercizio_id' => $e2027->id, 'nome' => $nome, 'tipo' => 'ordinario',
        'stato' => 'bozza', 'numero_rate' => 4, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2027-02-05', 'metodo_distribuzione' => 'prima_rata', 'applica_saldi' => false,
        'data_delibera_assemblea' => $s->gestioni[$gestione]['tipo'] === 'straordinaria' ? '2026-01-09' : null]);
    foreach ($voci as $voce => $importo) {
        $piano->capitoli()->attach($s->voci[$voce]['conto']->id, ['importo' => $importo, 'note' => null]);
    }
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $e2027);

    return $piano->fresh();
}

/** Le voci che la pagina del piano propone in «Sincronizza e ricalcola»: nome => centesimi. */
function sneProposte($test, Beta51Scenario $s, PianoRate $piano): array
{
    $p = $test->actingAs($s->admin)->get(route('admin.gestionale.esercizi.piani-rate.show', [$s->c, $piano->esercizio_id, $piano]))->assertOk()->viewData('page')['props'];

    return array_column(json_decode(json_encode($p['copertura']['orfani']), true), 'importo', 'nome');
}

/** Il clic di «Sincronizza e ricalcola» con le voci spuntate; dà il messaggio. */
function sneSincronizza($test, Beta51Scenario $s, PianoRate $piano, array $voci): array
{
    session()->forget(['message', 'errors']);
    $test->actingAs($s->admin)->from('/piano')->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$s->c, $piano->esercizio_id, $piano]), [
        'orphan_ids' => array_map(fn (string $v) => $s->voci[$v]['conto']->id, $voci), 'accetta_destinatari' => true, 'nota_destinatari' => 'Piano di prova',
    ])->assertSessionHasNoErrors();

    return session('message');
}

/** Le voci del piano con la loro cifra. */
function sneVoci(PianoRate $piano): array
{
    return DB::table('piano_rate_capitoli')->join('conti', 'conti.id', '=', 'piano_rate_capitoli.conto_id')->where('piano_rate_id', $piano->id)->orderBy('conti.nome')
        ->pluck('piano_rate_capitoli.importo', 'conti.nome')->map(fn ($c) => (int) $c)->all();
}

/** Quanto chiedono le rate del piano. */
function sneChiesto(PianoRate $piano): int
{
    return (int) DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $piano->id)->sum('rate_quote.importo');
}

const SNE_NESSUNA = 'Ricalcolo eseguito, ma nessuna delle voci selezionate è stata inclusa nel piano: da qui entrano solo le voci di primo livello ancora '
    . 'da chiedere per intero. Per includere un sotto-conto, elimina il piano e ricrealo selezionando la voce. Per la parte che manca a una voce, crea un altro piano «Dalle voci '
    . 'del preventivo».';

it('nel piano del 2027 entra Pulizie, che la pagina propone e che il piano del 2026 aveva chiesto: € 1.360,00 di rate, e il 2026 non cambia', function () {
    $s = sneCaso($this);
    $piano = snePiano($s, sneApri($this, $s), 'Ordinaria', ['Giardino' => 40000]);
    expect(sneProposte($this, $s, $piano))->toBe(['Pulizie' => 96000])->and(sneChiesto($piano))->toBe(40000);

    $messaggio = sneSincronizza($this, $s, $piano, ['Pulizie']);

    expect($messaggio['message'])->toBe('Sincronizzazione completata: inclusi 1 nuovi capitoli di spesa.')->and($messaggio['type'])->toBe('success')
        ->and(sneVoci($piano))->toBe(['Giardino' => 40000, 'Pulizie' => 96000])
        ->and(sneChiesto($piano))->toBe(136000)
        ->and(sneProposte($this, $s, $piano))->toBe([])
        ->and(sneVoci($s->piano('Rate 2026')))->toBe(['Giardino' => 40000, 'Pulizie' => 96000])
        ->and(sneChiesto($s->piano('Rate 2026')))->toBe(136000);
});

it('la voce entra con il preventivo del 2027, non con quello del 2026', function () {
    $s = sneCaso($this);
    $piano = snePiano($s, sneApri($this, $s), 'Ordinaria', ['Giardino' => 40000]);
    DB::table('conti')->where('id', $s->voci['Pulizie']['conto']->id)->update(['importo' => 100000]);
    expect(sneProposte($this, $s, $piano))->toBe(['Pulizie' => 100000]);

    sneSincronizza($this, $s, $piano, ['Pulizie']);

    expect(sneVoci($piano))->toBe(['Giardino' => 40000, 'Pulizie' => 100000])->and(sneChiesto($piano))->toBe(140000);
});

it('una voce che un altro piano del 2027 chiede in parte non entra una seconda volta, e il messaggio dice perché e che cosa fare', function () {
    $s = sneCaso($this);
    $e2027 = sneApri($this, $s);
    snePiano($s, $e2027, 'Ordinaria', ['Pulizie' => 50000], 'Primo semestre 2027');
    $piano = snePiano($s, $e2027, 'Ordinaria', ['Giardino' => 40000]);
    expect(sneProposte($this, $s, $piano))->toBe(['Pulizie' => 46000]);

    $messaggio = sneSincronizza($this, $s, $piano, ['Pulizie']);

    expect($messaggio['message'])->toBe(SNE_NESSUNA)->and($messaggio['type'])->toBe('error')
        ->and(sneVoci($piano))->toBe(['Giardino' => 40000])->and(sneChiesto($piano))->toBe(40000);
});

it('la straordinaria che continua: Ponteggi, chiesta nel 2026, non si propone e non entra nel piano del 2027', function () {
    $s = sneCaso($this, function (Beta51Scenario $s) {
        $s->gestione('Rifacimento facciata', 'straordinaria')->voce('Rifacimento facciata', 'Ponteggi', 6000000, ['Proprietà' => 100]);
        $s->pianoOrdinario('Facciata', 'Rifacimento facciata', numeroRate: 6, primaScadenza: '2026-10-05', capitoli: true);
        // Il riparto di una straordinaria vuole la data della delibera.
        $s->piano('Facciata')->update(['data_delibera_assemblea' => '2026-01-09']);
        $s->genera('Facciata')->voce('Rifacimento facciata', 'Collaudo', 100000, ['Proprietà' => 100]);
        DB::table('gestioni')->where('id', $s->gestioni['Rifacimento facciata']['g']->id)->update(['data_fine' => '2027-06-30']);
    });
    $e2027 = sneApri($this, $s, [$s->gestioni['Rifacimento facciata']['g']->id]);
    $piano = snePiano($s, $e2027, 'Rifacimento facciata', ['Collaudo' => 100000]);
    expect(sneProposte($this, $s, $piano))->toBe([]);

    expect(sneSincronizza($this, $s, $piano, ['Ponteggi'])['message'])->toBe(SNE_NESSUNA)
        ->and(sneVoci($piano))->toBe(['Collaudo' => 100000])->and(sneChiesto($piano))->toBe(100000);
});

it('la stagione a cavallo: Gasolio, chiesto dal piano cominciato nel 2026, non entra in un secondo piano della stagione nel 2027', function () {
    $s = sneCaso($this, function (Beta51Scenario $s) {
        $s->gestione('Riscaldamento 2026/27')->voce('Riscaldamento 2026/27', 'Gasolio', 600000, ['Proprietà' => 100]);
        DB::table('gestioni')->where('id', $s->gestioni['Riscaldamento 2026/27']['g']->id)->update(['data_inizio' => '2026-10-15', 'data_fine' => '2027-04-15']);
        $s->pianoOrdinario('Riscaldamento', 'Riscaldamento 2026/27', numeroRate: 6, primaScadenza: '2026-11-05', capitoli: true)->genera('Riscaldamento');
        $s->voce('Riscaldamento 2026/27', 'Caldaia', 50000, ['Proprietà' => 100]);
    });
    $e2027 = sneApri($this, $s, [$s->gestioni['Riscaldamento 2026/27']['g']->id]);
    $piano = snePiano($s, $e2027, 'Riscaldamento 2026/27', ['Caldaia' => 50000]);

    expect(sneSincronizza($this, $s, $piano, ['Gasolio'])['message'])->toBe(SNE_NESSUNA)
        ->and(sneVoci($piano))->toBe(['Caldaia' => 50000])->and(sneChiesto($piano))->toBe(50000);
});
