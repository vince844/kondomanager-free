<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 1366: il riscaldamento a cavallo di due esercizi, già a rate nel piano dell'anno in cui comincia, non si chiede una seconda volta nel nuovo esercizio.
 *
 * Il caso: «Riscaldamento 2026/27» dal 15/10/2026 al 15/04/2027, Gas € 6.000,00 e Caldaia € 1.000,00, tutte e due nel piano del 2026. Aperto il 2027, prima della
 * correzione «Nuovo piano rate» proponeva di nuovo € 7.000,00 e li salvava senza un avviso, scegliendo le voci o lasciando vuoto.
 *
 * La stagione si può dividere fra due piani: il secondo chiede quello che resta. L'ordinaria dell'anno non cambia: nel 2027 si richiede tutta.
 *
 * Le strade sono quelle della pagina: il clic di «Apri il 2027», le voci del selettore, la creazione. Non copre: l'aspetto della pagina (prova a video).
 */

use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    \Illuminate\Support\Facades\Storage::fake('local');
});

/**
 * Rossi 600 e Verdi 400. L'ordinaria (Pulizie € 960,00) e il riscaldamento (Gas € 6.000,00, Caldaia € 1.000,00). Il piano del 2026 chiede le voci date, con le
 * loro cifre; `$altro` aggiunge al 2026 prima dell'apertura. Restituisce lo scenario e il 2027 aperto con il clic, con dentro anche il riscaldamento.
 *
 * @param array<string, int> $chieste
 * @return array{0: Beta51Scenario, 1: Esercizio}
 */
function rgcCaso($test, array $chieste = ['Gas' => 600000, 'Caldaia' => 100000], ?callable $altro = null): array
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 96000, ['Proprietà' => 100]);
    $s->pianoOrdinario('Rate 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05', capitoli: true)->genera('Rate 2026');
    $s->gestione('Riscaldamento 2026/27')->voce('Riscaldamento 2026/27', 'Gas', 600000, ['Proprietà' => 100])->voce('Riscaldamento 2026/27', 'Caldaia', 100000, ['Proprietà' => 100]);
    DB::table('gestioni')->where('id', $s->gestioni['Riscaldamento 2026/27']['g']->id)->update(['data_inizio' => '2026-10-15', 'data_fine' => '2027-04-15']);
    if ($chieste !== []) {
        $s->pianoOrdinario('Riscaldamento', 'Riscaldamento 2026/27', numeroRate: 6, primaScadenza: '2026-11-05');
        foreach ($chieste as $voce => $importo) {
            $s->piano('Riscaldamento')->capitoli()->attach($s->voci[$voce]['conto']->id, ['importo' => $importo, 'note' => null]);
        }
        $s->genera('Riscaldamento');
    }
    $aperte = [$s->gestioni['Riscaldamento 2026/27']['g']->id, ...($altro === null ? [] : $altro($s))];

    $test->travelTo('2027-01-08 10:00:00');
    $test->actingAs($s->admin)->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), ['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01',
        'data_fine' => '2027-12-31', 'gestioni' => $aperte, 'preventivo' => 'importi'])->assertSessionHasNoErrors();

    return [$s, Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->sole()];
}

/** Le voci che «Nuovo piano rate» mostra per la gestione: nome => quanto ne resta in centesimi, o «spenta». */
function rgcSelettore($test, Beta51Scenario $s, Esercizio $e, string $gestione): array
{
    $voci = $test->actingAs($s->admin)->getJson(route('admin.gestionale.fetch-capitoli-gestione', ['condominio' => $s->c->id,
        'gestione_id' => $s->gestioni[$gestione]['g']->id, 'esercizio_id' => $e->id]))->assertOk()->json();

    return collect($voci)->mapWithKeys(fn (array $v) => [str_replace('[CAPITOLO] ', '', $v['nome']) => $v['disabled'] ? 'spenta' : (int) round($v['residuo'] * 100)])->sortKeys()->all();
}

/** Il salvataggio di «Nuovo piano rate» con le voci scelte (nome => euro, null senza cifra) o lasciando vuoto. Restituisce il messaggio del rifiuto, o null. */
function rgcCrea($test, Beta51Scenario $s, Esercizio $e, string $gestione, ?array $voci, string $nome = 'Piano 2027'): ?string
{
    session()->forget(['message', 'errors']);
    $test->actingAs($s->admin)->from('/crea')->post(route('admin.gestionale.esercizi.piani-rate.store', [$s->c, $e]), [
        'tipo' => 'ordinario', 'gestione_id' => $s->gestioni[$gestione]['g']->id, 'nome' => $nome, 'metodo_distribuzione' => 'tutte_rate', 'numero_rate' => 2,
        'giorno_scadenza' => 5, 'data_prima_scadenza' => '2027-02-05', 'genera_subito' => 1, 'accetta_destinatari' => true, 'nota_destinatari' => 'Piano di prova',
    ] + ($s->gestioni[$gestione]['tipo'] === 'straordinaria' ? ['data_delibera_assemblea' => '2026-01-09'] : [])
      + ($voci === null ? [] : ['capitoli_config' => collect($voci)->map(fn ($euro, $voce) => ['id' => $s->voci[$voce]['conto']->id, 'importo' => $euro])->values()->all()]))
        ->assertSessionHasNoErrors();
    $m = session('message');

    return ($m['type'] ?? null) === 'error' ? $m['message'] : null;
}

/** Le voci del piano con la loro cifra; null se il piano non c'è. */
function rgcVoci(Beta51Scenario $s, string $nome = 'Piano 2027'): ?array
{
    $piano = PianoRate::where('condominio_id', $s->c->id)->where('nome', $nome)->first();

    return $piano === null ? null : DB::table('piano_rate_capitoli')->join('conti', 'conti.id', '=', 'piano_rate_capitoli.conto_id')->where('piano_rate_id', $piano->id)
        ->orderBy('conti.nome')->pluck('piano_rate_capitoli.importo', 'conti.nome')->map(fn ($c) => $c === null ? null : (int) $c)->all();
}

/** Quanto chiedono le rate di tutti i piani della gestione, di ogni esercizio. */
function rgcChiestoInTutto(Beta51Scenario $s, string $gestione): int
{
    return (int) DB::table('rate_quote as q')->join('rate as r', 'r.id', '=', 'q.rata_id')->join('piani_rate as p', 'p.id', '=', 'r.piano_rate_id')
        ->where('p.gestione_id', $s->gestioni[$gestione]['g']->id)->sum('q.importo');
}

/** Una spesa della voce sul giornale dell'esercizio. */
function rgcSpesa(Beta51Scenario $s, Esercizio $e, string $voce, int $importo, string $giorno): void
{
    static $n = 0;
    $n++;
    $conto = fn (string $ruolo) => DB::table('conti_contabili')->where('condominio_id', $s->c->id)->where('ruolo', $ruolo)->value('id');
    $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s->c->id, 'gestione_id' => $s->gestioni[$s->voci[$voce]['gestione']]['g']->id, 'esercizio_id' => $e->id,
        'data_registrazione' => $giorno, 'data_competenza' => $giorno, 'numero_protocollo' => 'RGC-' . $n, 'causale' => 'fattura', 'tipo_movimento' => 'fattura_acquisto',
        'stato' => 'registrata', 'created_at' => now(), 'updated_at' => now()]);
    $debiti = $conto('debiti_fornitori');
    foreach ([['dare', $s->voci[$voce]['conto']->id], ['avere', null]] as [$lato, $voceId]) {
        DB::table('righe_scritture')->insert(['scrittura_id' => $sc, 'conto_contabile_id' => $debiti, 'voce_spesa_id' => $voceId, 'tipo_riga' => $lato, 'importo' => $importo,
            'created_at' => now(), 'updated_at' => now()]);
    }
}

const RGC = 'Riscaldamento 2026/27';

it('«Nuovo piano rate» nel 2027 mostra Gas e Caldaia già finanziate; Pulizie, dell\'ordinaria, resta da chiedere', function () {
    [$s, $e2027] = rgcCaso($this);

    expect(rgcSelettore($this, $s, $e2027, RGC))->toBe(['Caldaia' => 'spenta', 'Gas' => 'spenta'])
        ->and(rgcSelettore($this, $s, $e2027, 'Ordinaria'))->toBe(['Pulizie' => 96000]);
});

it('scegliendo Gas il piano non si crea: la frase dice quale piano la chiede e di quale esercizio, e la stagione resta chiesta una volta', function (?string $cifra) {
    [$s, $e2027] = rgcCaso($this);

    expect(rgcCrea($this, $s, $e2027, RGC, ['Gas' => $cifra]))->toBe('La voce «Gas» vale € 6.000,00 ed è già chiesta dal piano «Riscaldamento» dell\'esercizio «' . $s->e->nome
            . '» (€ 6.000,00): restano € 0,00 da chiedere. Toglila da questo piano: chiesta di nuovo, i condòmini la pagherebbero due volte. '
            . 'Se la spesa è più alta del preventivo, registra prima la fattura: lo speso alza il tetto.')
        ->and(rgcVoci($s))->toBeNull()->and(rgcChiestoInTutto($s, RGC))->toBe(700000);
})->with(['senza una cifra' => [null], 'con la cifra intera' => ['6.000,00']]);

it('lasciando vuoto il piano non si crea, e la frase dice il piano e il suo esercizio', function () {
    [$s, $e2027] = rgcCaso($this);

    expect(rgcCrea($this, $s, $e2027, RGC, null))->toBe('Impossibile generare il piano rate: tutte le voci di questa gestione sono già nel piano «Riscaldamento» dell\'esercizio «'
            . $s->e->nome . '», attivo nella stessa gestione, e un piano creato senza scegliere le voci prende solo quelle che nessun altro piano attivo della stessa gestione ha già: '
            . 'non resta nessuna voce intera. Se di una voce resta una parte da chiedere, crea il piano scegliendo quella voce.')
        ->and(rgcVoci($s))->toBeNull()->and(rgcChiestoInTutto($s, RGC))->toBe(700000);
});

it('lasciando vuoto con Gas chiesto in parte, € 4.000,00 su € 6.000,00, la frase indica la strada, e la strada funziona: € 2.000,00', function () {
    [$s, $e2027] = rgcCaso($this, ['Gas' => 400000, 'Caldaia' => 100000]);

    expect(rgcCrea($this, $s, $e2027, RGC, null))->toContain('non resta nessuna voce intera. Se di una voce resta una parte da chiedere, crea il piano scegliendo quella voce.')
        ->and(rgcVoci($s))->toBeNull()
        ->and(rgcCrea($this, $s, $e2027, RGC, ['Gas' => '2.000,00']))->toBeNull()
        ->and(rgcVoci($s))->toBe(['Gas' => 200000])->and(rgcChiestoInTutto($s, RGC))->toBe(700000);
});

it('lasciando vuoto il piano prende solo la voce della stagione che nessuno chiede: Caldaia, € 1.000,00', function () {
    [$s, $e2027] = rgcCaso($this, ['Gas' => 600000]);
    expect(rgcSelettore($this, $s, $e2027, RGC))->toBe(['Caldaia' => 100000, 'Gas' => 'spenta']);

    expect(rgcCrea($this, $s, $e2027, RGC, null))->toBeNull()
        ->and(rgcVoci($s))->toBe(['Caldaia' => 100000])->and(rgcChiestoInTutto($s, RGC))->toBe(700000);
});

it('la stagione divisa in due piani: il secondo chiede quello che resta, € 3.000,00, e non € 4.000,00', function () {
    [$s, $e2027] = rgcCaso($this, ['Gas' => 300000]);
    expect(rgcSelettore($this, $s, $e2027, RGC))->toBe(['Caldaia' => 100000, 'Gas' => 300000]);

    expect(rgcCrea($this, $s, $e2027, RGC, ['Gas' => '4.000,00']))->toBe('La voce «Gas» vale € 6.000,00 ed è già chiesta dal piano «Riscaldamento» dell\'esercizio «' . $s->e->nome
            . '» (€ 3.000,00): restano € 3.000,00 da chiedere, e questo piano ne chiede € 4.000,00. Chiedila con al massimo € 3.000,00, o toglila da questo piano.')
        ->and(rgcCrea($this, $s, $e2027, RGC, ['Gas' => null]))->toBeNull()
        ->and(rgcVoci($s))->toBe(['Gas' => 300000])->and(rgcChiestoInTutto($s, RGC))->toBe(600000)
        ->and(rgcSelettore($this, $s, $e2027, RGC))->toBe(['Caldaia' => 100000, 'Gas' => 'spenta']);

    // La pagina del secondo piano propone solo Caldaia.
    $piano = PianoRate::where('condominio_id', $s->c->id)->where('nome', 'Piano 2027')->sole();
    $p = $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.piani-rate.show', [$s->c, $e2027, $piano]))->assertOk()->viewData('page')['props'];
    expect(array_column(json_decode(json_encode($p['copertura']['orfani']), true), 'importo', 'nome'))->toBe(['Caldaia' => 100000]);
});

it('un piano del 2027 senza voci, di prima della correzione, non si ricalcola sulle voci del 2026: la frase dice il piano e il suo esercizio', function () {
    [$s, $e2027] = rgcCaso($this);
    $s->pianoOrdinario('Senza voci', RGC, numeroRate: 2, primaScadenza: '2027-02-05');
    $s->piano('Senza voci')->update(['esercizio_id' => $e2027->id]);

    expect(fn () => app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($s->piano('Senza voci')->fresh(), accettaDestinatari: true, notaDestinatari: 'Piano di prova',
        esercizio: $e2027))->toThrow(RuntimeException::class, "Impossibile generare il piano rate: tutte le voci di questa gestione sono già nel piano «Riscaldamento» dell'esercizio «Esercizio 2026»");
});

it('la selezione rapida, senza una cifra, prende quello che resta della stagione: € 2.000,00 di Gas', function () {
    [$s, $e2027] = rgcCaso($this, ['Gas' => 400000, 'Caldaia' => 100000]);
    $this->actingAs($s->admin)->from('/crea')->post(route('admin.gestionale.esercizi.piani-rate.store', [$s->c, $e2027]), [
        'tipo' => 'ordinario', 'gestione_id' => $s->gestioni[RGC]['g']->id, 'nome' => 'Piano 2027', 'metodo_distribuzione' => 'tutte_rate', 'numero_rate' => 2,
        'giorno_scadenza' => 5, 'data_prima_scadenza' => '2027-02-05', 'genera_subito' => 1, 'accetta_destinatari' => true, 'nota_destinatari' => 'Piano di prova',
        'capitoli_ids' => [$s->voci['Gas']['conto']->id],
    ])->assertSessionHasNoErrors();

    expect(rgcVoci($s))->toBe(['Gas' => 200000])->and(rgcChiestoInTutto($s, RGC))->toBe(700000);
});

it('il preventivo della stagione alzato nel 2027: resta da chiedere la differenza, € 500,00', function () {
    [$s, $e2027] = rgcCaso($this);
    DB::table('conti')->where('id', $s->voci['Gas']['conto']->id)->update(['importo' => 650000]);

    expect(rgcSelettore($this, $s, $e2027, RGC))->toBe(['Caldaia' => 'spenta', 'Gas' => 50000])
        ->and(rgcCrea($this, $s, $e2027, RGC, ['Gas' => null]))->toBeNull()
        ->and(rgcVoci($s))->toBe(['Gas' => 50000])->and(rgcChiestoInTutto($s, RGC))->toBe(750000);
});

it('lo speso della stagione conta nei due esercizi: € 3.500,00 e € 4.000,00 su € 6.000,00 lasciano € 1.500,00 da chiedere', function () {
    [$s, $e2027] = rgcCaso($this, altro: function (Beta51Scenario $s) {
        rgcSpesa($s, $s->e, 'Gas', 350000, '2026-12-10');

        return [];
    });
    rgcSpesa($s, $e2027, 'Gas', 400000, '2027-01-07');

    expect(rgcSelettore($this, $s, $e2027, RGC))->toBe(['Caldaia' => 'spenta', 'Gas' => 150000])
        ->and(rgcCrea($this, $s, $e2027, RGC, ['Gas' => null]))->toBeNull()
        ->and(rgcVoci($s))->toBe(['Gas' => 150000])->and(rgcChiestoInTutto($s, RGC))->toBe(850000);
});

it('quello che il piano del 2026 ha ricevuto con «Sposta spesa» non conta nemmeno per il piano del 2027 della stagione', function (string $cifra, bool $passa) {
    [$s, $e2027] = rgcCaso($this);
    // Nel 2026 € 500,00 spostati da Caldaia a Gas: il piano chiede € 6.500,00 di Gas. Nel 2027 Gas sale a € 7.000,00: il tetto del piano nuovo è € 1.000,00.
    $piano = $s->piano('Riscaldamento');
    foreach (['Gas' => 650000, 'Caldaia' => 50000] as $voce => $importo) {
        DB::table('piano_rate_capitoli')->where('piano_rate_id', $piano->id)->where('conto_id', $s->voci[$voce]['conto']->id)->update(['importo' => $importo]);
    }
    DB::table('budget_movements')->insert(['piano_rate_id' => $piano->id, 'source_conto_id' => $s->voci['Caldaia']['conto']->id, 'destination_conto_id' => $s->voci['Gas']['conto']->id,
        'amount' => 50000, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('conti')->where('id', $s->voci['Gas']['conto']->id)->update(['importo' => 700000]);

    expect(rgcCrea($this, $s, $e2027, RGC, ['Gas' => $cifra]) === null)->toBe($passa);
})->with(['€ 1.000,00' => ['1.000,00', true], '€ 1.001,00' => ['1.001,00', false]]);

it('una spesa oltre il preventivo del 2026 che aspetta il conguaglio non si propone nel 2027', function () {
    [$s, $e2027] = rgcCaso($this, altro: function (Beta51Scenario $s) {
        rgcSpesa($s, $s->e, 'Gas', 650000, '2026-12-10');
        $fornitore = DB::table('fornitori')->insertGetId(['ragione_sociale' => 'Gas Srl', 'soggetto_ritenuta' => false, 'ritenuta_decisa_il' => now(), 'perc_imponibile_ritenuta' => 100,
            'perc_ritenuta' => 4, 'giorni_scadenza' => 30, 'modalita_pagamento_default' => 'bonifico', 'created_at' => now(), 'updated_at' => now()]);
        $f = DB::table('fatture_passive')->insertGetId(['condominio_id' => $s->c->id, 'esercizio_id' => $s->e->id, 'fornitore_id' => $fornitore, 'tipo_documento' => 'fattura',
            'numero_documento' => 'GAS-1', 'data_documento' => '2026-12-10', 'data_scadenza' => '2026-12-31', 'importo_imponibile' => 650000, 'importo_iva' => 0, 'totale_documento' => 650000,
            'netto_a_pagare' => 650000, 'stato_approvazione' => 'sforo_motivato', 'dati_extra' => json_encode(['override_budget' => ['strategia_rientro' => 'conguaglio_fine_anno']]),
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('righe_fattura')->insert(['fattura_passiva_id' => $f, 'conto_id' => $s->voci['Gas']['conto']->id, 'descrizione' => 'Gas', 'aliquota_iva' => 0, 'importo_imponibile' => 650000,
            'importo_iva' => 0, 'is_sopravvenienza' => false, 'is_rateizzata' => false, 'created_at' => now(), 'updated_at' => now()]);

        return [];
    });

    expect(rgcSelettore($this, $s, $e2027, RGC))->toBe(['Caldaia' => 'spenta', 'Gas' => 'spenta']);
});

it('la rata della differenza guarda tutta la stagione: Gas diviso in due piani e salito di € 500,00 ne chiede € 500,00, non € 3.500,00', function () {
    [$s, $e2027] = rgcCaso($this, ['Gas' => 300000, 'Caldaia' => 100000]);
    expect(rgcCrea($this, $s, $e2027, RGC, ['Gas' => null]))->toBeNull();
    $piano = PianoRate::where('condominio_id', $s->c->id)->where('nome', 'Piano 2027')->sole();
    // Il piano del 2027 è approvato, con la prima rata emessa e la seconda no: è il caso in cui la pagina propone la differenza.
    DB::table('piani_rate')->where('id', $piano->id)->update(['stato' => 'approvato']);
    DB::table('rate')->where('piano_rate_id', $piano->id)->where('numero_rata', 1)->update(['stato' => 'emessa']);
    DB::table('conti')->where('id', $s->voci['Gas']['conto']->id)->update(['importo' => 650000]);

    $differenza = \App\Services\Gestionale\PianoDellaDifferenza::calcola($e2027, $s->gestioni[RGC]['pc']->fresh());
    expect(array_column($differenza['voci'], 'differenza', 'nome'))->toBe(['Gas' => 50000]);
});

it('l\'ordinaria dell\'anno: nel 2027 Pulizie si chiede di nuovo per intero, scegliendola o lasciando vuoto', function (?array $voci) {
    [$s, $e2027] = rgcCaso($this);

    expect(rgcCrea($this, $s, $e2027, 'Ordinaria', $voci))->toBeNull()
        ->and(rgcVoci($s))->toBe(['Pulizie' => 96000])->and(rgcChiestoInTutto($s, 'Ordinaria'))->toBe(192000);
})->with(['scelta' => [['Pulizie' => '960,00']], 'lasciando vuoto' => [null]]);

it('il riscaldamento usato di nuovo per la stagione dopo, con le date spostate: il piano della stagione finita non conta', function () {
    [$s, $e2027] = rgcCaso($this, []);
    // Il piano della stagione 2025/26, nel 2025; poi la stessa gestione prende le date del 2026/27.
    $e2025 = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => 'chiuso']);
    $g = $s->gestioni[RGC]['g'];
    DB::table('esercizio_gestione')->insert(['esercizio_id' => $e2025->id, 'gestione_id' => $g->id, 'attiva' => true, 'created_at' => now(), 'updated_at' => now()]);
    $vecchio = PianoRate::create(['condominio_id' => $s->c->id, 'gestione_id' => $g->id, 'esercizio_id' => $e2025->id, 'nome' => 'Riscaldamento 2025/26', 'tipo' => 'ordinario',
        'stato' => 'approvato', 'numero_rate' => 2, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2025-11-05', 'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => false]);
    $vecchio->capitoli()->attach($s->voci['Gas']['conto']->id, ['importo' => 600000, 'note' => null]);

    expect(rgcSelettore($this, $s, $e2027, RGC))->toBe(['Caldaia' => 100000, 'Gas' => 600000])
        ->and(rgcCrea($this, $s, $e2027, RGC, null))->toBeNull()
        ->and(rgcVoci($s))->toBe(['Caldaia' => 100000, 'Gas' => 600000]);
});

it('la straordinaria che continua: Ponteggi, tutta a rate nel 2026, non si chiede di nuovo', function (?array $voci) {
    [$s, $e2027] = rgcCaso($this, altro: function (Beta51Scenario $s) {
        $s->gestione('Rifacimento facciata', 'straordinaria')->voce('Rifacimento facciata', 'Ponteggi', 6000000, ['Proprietà' => 100]);
        $s->pianoOrdinario('Facciata', 'Rifacimento facciata', numeroRate: 6, primaScadenza: '2026-10-05', capitoli: true);
        $s->piano('Facciata')->update(['data_delibera_assemblea' => '2026-01-09']);
        $s->genera('Facciata');
        DB::table('gestioni')->where('id', $s->gestioni['Rifacimento facciata']['g']->id)->update(['data_fine' => '2027-06-30']);

        return [$s->gestioni['Rifacimento facciata']['g']->id];
    });
    expect(rgcSelettore($this, $s, $e2027, 'Rifacimento facciata'))->toBe(['Ponteggi' => 'spenta']);

    $rifiuto = rgcCrea($this, $s, $e2027, 'Rifacimento facciata', $voci);
    expect($rifiuto)->not->toBeNull()->and(rgcVoci($s))->toBeNull()->and(rgcChiestoInTutto($s, 'Rifacimento facciata'))->toBe(6000000);
})->with(['scelta' => [['Ponteggi' => null]], 'lasciando vuoto' => [null]]);

it('la straordinaria con una spesa del 2026 oltre il preventivo: nel 2027 si chiede la differenza, € 5.000,00, e non un euro di più', function (string $cifra, bool $passa) {
    [$s, $e2027] = rgcCaso($this, altro: function (Beta51Scenario $s) {
        $s->gestione('Rifacimento facciata', 'straordinaria')->voce('Rifacimento facciata', 'Ponteggi', 6000000, ['Proprietà' => 100]);
        $s->pianoOrdinario('Facciata', 'Rifacimento facciata', numeroRate: 6, primaScadenza: '2026-10-05', capitoli: true);
        $s->piano('Facciata')->update(['data_delibera_assemblea' => '2026-01-09']);
        $s->genera('Facciata');
        rgcSpesa($s, $s->e, 'Ponteggi', 6500000, '2026-12-10');
        DB::table('gestioni')->where('id', $s->gestioni['Rifacimento facciata']['g']->id)->update(['data_fine' => '2027-06-30']);

        return [$s->gestioni['Rifacimento facciata']['g']->id];
    });

    $rifiuto = rgcCrea($this, $s, $e2027, 'Rifacimento facciata', ['Ponteggi' => $cifra]);
    expect($rifiuto === null)->toBe($passa)->and(rgcChiestoInTutto($s, 'Rifacimento facciata'))->toBe($passa ? 6500000 : 6000000);
})->with(['€ 5.000,00' => ['5.000,00', true], '€ 5.001,00' => ['5.001,00', false]]);
