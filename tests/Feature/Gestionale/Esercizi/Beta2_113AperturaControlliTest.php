<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 3a: la pagina di «Apri il 2027», i controlli del passo 1 (nessuno ferma l'apertura), la proposta del passo 2 e le conseguenze del
 * passo 3. Ogni controllo con il suo caso, con le frasi della bozza approvata (`docs/design/apertura_esercizio_wizard_bozza.html`).
 */

use App\Models\Esercizio;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestionale\PianoRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta2_113ControlliInFrasi.php';

require_once __DIR__ . '/../Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

// Il clic scrive il riepilogo dell'apertura in PDF (1154): sul disco finto, non in quello della cartella.
beforeEach(fn () => \Illuminate\Support\Facades\Storage::fake('local'));

/** Il 2026 in corso con l'ordinaria e Pulizie a € 1.230,00; oggi il giorno dato (dopo il 31/12/2026). */
function ap3kScenario($test, string $oggi = '2027-01-04 10:00:00'): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100]);
    $test->travelTo($oggi);

    return $s;
}

/** Le props della pagina. */
function ap3kPagina($test, Beta51Scenario $s): array
{
    return $test->actingAs($s->admin)->get(route('admin.gestionale.esercizi.apertura', [$s->c]))->assertOk()->viewData('page')['props'];
}

/** Il controllo con la chiave, o null. */
function ap3kControllo(array $props, string $chiave): ?array
{
    return controlloInFrasi(collect($props['controlli'])->firstWhere('chiave', $chiave));
}

/** Le gestioni della proposta senza le date e il preventivo di ognuna (Coda 985), che le prove guardano a parte. */
function ap3kSenzaDate(array $gestioni): array
{
    return array_map(fn (array $g) => array_diff_key($g, array_flip(['dal', 'al', 'preventivo'])), $gestioni);
}

/** Una scrittura registrata nell'esercizio con la data, l'importo e la causale: dare sui costi, avere sui debiti. */
function ap3kScrittura(Beta51Scenario $s, Esercizio $esercizio, string $giorno, int $importo, string $causale): int
{
    $adesso = now()->format('Y-m-d H:i:s');
    $conti = DB::table('conti_contabili')->where('condominio_id', $s->c->id)->whereIn('codice', ['AP3K-C', 'AP3K-D'])->pluck('id', 'codice')->all();
    $costi = $conti['AP3K-C'] ?? DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'codice' => 'AP3K-C', 'nome' => 'Costi',
        'tipo' => 'costo', 'categoria' => 'costi', 'created_at' => $adesso, 'updated_at' => $adesso]);
    $debiti = $conti['AP3K-D'] ?? DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'codice' => 'AP3K-D', 'nome' => 'Debiti',
        'tipo' => 'passivo', 'categoria' => 'debiti', 'created_at' => $adesso, 'updated_at' => $adesso]);
    $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s->c->id, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'esercizio_id' => $esercizio->id,
        'data_registrazione' => $giorno, 'data_competenza' => $giorno, 'numero_protocollo' => 'AP3K-' . $giorno . '-' . $importo, 'causale' => $causale,
        'tipo_movimento' => 'altro', 'stato' => 'registrata', 'created_at' => $adesso, 'updated_at' => $adesso]);
    DB::table('righe_scritture')->insert([
        ['scrittura_id' => $sc, 'conto_contabile_id' => $costi, 'tipo_riga' => 'dare', 'importo' => $importo, 'created_at' => $adesso, 'updated_at' => $adesso],
        ['scrittura_id' => $sc, 'conto_contabile_id' => $debiti, 'tipo_riga' => 'avere', 'importo' => $importo, 'created_at' => $adesso, 'updated_at' => $adesso],
    ]);

    return $sc;
}

it('in un condominio senza niente da guardare: l\'in corso a posto, i passaggi da registrare e il termine del rendiconto, sempre', function () {
    $s = ap3kScenario($this, '2026-12-10 10:00:00');
    // Il preventivo 2026 tutto a rate ed emesso: niente che nessun piano chiede (1159 (b), 1160), niente da emettere.
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05', capitoli: true)->genera('Preventivo 2026');
    $s->emetti('Preventivo 2026', '2026-12-31')->assertSessionHasNoErrors();
    $this->travelTo('2027-01-04 10:00:00');

    $props = ap3kPagina($this, $s);

    expect(array_column($props['controlli'], 'chiave'))->toBe(['in_corso', 'passaggi_da_registrare', 'termini'])
        ->and(ap3kControllo($props, 'in_corso'))->toMatchArray(['livello' => 'a_posto', 'frase' => 'Il 2026 è l\'esercizio in corso ed è finito il 31/12/2026',
            'dettaglio' => null, 'collegamento' => null, 'righe' => [], 'altre' => 0])
        ->and(ap3kControllo($props, 'passaggi_da_registrare'))->toMatchArray(['livello' => 'per_sapere',
            'frase' => 'Se ci sono vendite o successioni del 2026 non ancora registrate, registrale prima che il rendiconto 2026 sia approvato',
            'collegamento' => ['etichetta' => 'Registra un passaggio', 'href' => '/admin/gestionale/' . $s->c->id . '/immobili']])
        ->and(ap3kControllo($props, 'termini'))->toMatchArray(['livello' => 'per_sapere',
            'frase' => 'Il rendiconto 2026 si presenta all\'assemblea entro il 29/06/2027',
            'collegamento' => ['etichetta' => 'Sei mesi per agire', 'href' => '/admin/gestionale/' . $s->c->id . '#rendiconto-' . $s->e->id]])
        ->and($props['uscente'])->toBe(['id' => (int) $s->e->id, 'nome' => 'Esercizio 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'stato' => 'aperto'])
        ->and($props['esistente'])->toBeNull()
        ->and($props['ritorno'])->toBeNull();
});

it('anni_terminati: «Il 2025 non è ancora approvato», con il rendiconto; un 2024 approvato non si dice', function () {
    $s = ap3kScenario($this);
    $e2025 = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => Esercizio::TERMINATO]);
    Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2024', 'data_inizio' => '2024-01-01', 'data_fine' => '2024-12-31', 'stato' => Esercizio::APPROVATO]);

    expect(ap3kControllo(ap3kPagina($this, $s), 'anni_terminati'))->toMatchArray(['livello' => 'per_sapere', 'frase' => 'Il 2025 non è ancora approvato',
        'collegamento' => ['etichetta' => 'Apri il rendiconto', 'href' => '/admin/gestionale/' . $s->c->id . '/esercizi/' . $e2025->id . '/rendiconto']]);
});

it('piani_in_bozza: «1 piano del 2026 in bozza, «Rate 2026 bis»: dopo l\'apertura non si approva e non si elimina», con il piano', function () {
    $s = ap3kScenario($this);
    $s->pianoOrdinario('Rate 2026 bis', 'Ordinaria', bozza: true);
    $piano = $s->piano('Rate 2026 bis');

    expect(ap3kControllo(ap3kPagina($this, $s), 'piani_in_bozza'))->toMatchArray(['livello' => 'da_guardare',
        'frase' => '1 piano del 2026 in bozza, «Rate 2026 bis»: dopo l\'apertura non si approva e non si elimina',
        'collegamento' => ['etichetta' => 'Apri il piano', 'href' => '/admin/gestionale/' . $s->c->id . '/esercizi/' . $s->e->id . '/piani-rate/' . $piano->id]]);
});

it('buchi_titolarita: «Interno 7: nessun proprietario dal 01/12/2026 al 15/01/2027», con l\'unità; un box senza titolari suoi no', function () {
    $s = ap3kScenario($this, '2027-01-20 10:00:00');
    $s->unitaSeManca('7');
    $s->pertinenza('B7', '7');
    DB::table('anagrafica_immobile')->insert([
        ['anagrafica_id' => $s->persona('neri')->id, 'immobile_id' => $s->unita['7']->id, 'tipologia' => 'proprietario', 'quota' => 100, 'attivo' => true,
            'data_inizio' => '2019-01-01', 'data_fine' => '2026-11-30', 'created_at' => now(), 'updated_at' => now()],
        ['anagrafica_id' => $s->persona('gialli')->id, 'immobile_id' => $s->unita['7']->id, 'tipologia' => 'proprietario', 'quota' => 100, 'attivo' => true,
            'data_inizio' => '2027-01-16', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    expect(ap3kControllo(ap3kPagina($this, $s), 'buchi_titolarita'))->toMatchArray(['livello' => 'da_guardare',
        'frase' => 'Interno 7: nessun proprietario dal 01/12/2026 al 15/01/2027',
        'collegamento' => ['etichetta' => 'Apri l\'unità', 'href' => '/admin/gestionale/' . $s->c->id . '/immobili/' . $s->unita['7']->id]]);

    // Senza il nuovo proprietario il buco arriva a oggi.
    DB::table('anagrafica_immobile')->where('anagrafica_id', $s->persona('gialli')->id)->delete();
    expect(ap3kControllo(ap3kPagina($this, $s), 'buchi_titolarita')['frase'])->toBe('Interno 7: nessun proprietario dal 01/12/2026 a oggi');
});

it('oltre_il_confine_passano: «Al clic passano nel 2027: 3 registrazioni (€ 640,00)», per sapere, le righe e «Vedi le 3»; non resta niente da guardare', function () {
    $s = ap3kScenario($this);
    foreach (['2026-03-10', '2026-05-10', '2026-07-10', '2026-09-10'] as $giorno) {
        ap3kScrittura($s, $s->e, $giorno, 10000, 'Spesa del 2026');
    }
    $prima = ap3kScrittura($s, $s->e, '2027-01-02', 30000, 'Fattura Fabbro Srl');
    ap3kScrittura($s, $s->e, '2027-01-03', 20000, 'Fattura Pulizie Srl');
    ap3kScrittura($s, $s->e, '2027-01-04', 14000, 'Fattura Giardini Srl');

    $controllo = ap3kControllo(ap3kPagina($this, $s), 'oltre_il_confine_passano');

    expect(ap3kControllo(ap3kPagina($this, $s), 'oltre_il_confine'))->toBeNull()
        ->and($controllo)->toMatchArray(['livello' => 'per_sapere', 'frase' => 'Al clic passano nel 2027: 3 registrazioni (€ 640,00)',
        'collegamento' => ['etichetta' => 'Elenco completo', 'href' => '/admin/gestionale/' . $s->c->id . '/esercizi/' . $s->e->id . '/rendiconto/controlli']])
        ->and($controllo['righe'])->toHaveCount(3)
        ->and($controllo['altre'])->toBe(0)
        ->and($controllo['righe'][0])->toBe(['frase' => '02/01/2027, Fattura Fabbro Srl: € 300,00', 'href' => '/admin/gestionale/' . $s->c->id . '/scritture/' . $prima])
        ->and(ap3kControllo(ap3kPagina($this, $s), 'date_da_correggere'))->toBeNull();
});

it('oltre_il_confine: le registrazioni di un altro esercizio datate nel nuovo periodo restano da guardare; quelle che passano sono al più 8 righe', function () {
    $s = ap3kScenario($this);
    $e2025 = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => Esercizio::TERMINATO]);
    foreach (range(1, 12) as $n) {
        ap3kScrittura($s, $s->e, '2026-06-' . str_pad((string) $n, 2, '0', STR_PAD_LEFT), 1000, 'Spesa del 2026');
    }
    foreach (range(1, 9) as $n) {
        ap3kScrittura($s, $s->e, '2027-02-' . str_pad((string) $n, 2, '0', STR_PAD_LEFT), 1000, 'Spesa del 2027 nel 2026');
    }
    ap3kScrittura($s, $e2025, '2027-03-01', 5000, 'Spesa del 2027 nel 2025');

    $props = ap3kPagina($this, $s);
    $passano = ap3kControllo($props, 'oltre_il_confine_passano');
    $restano = ap3kControllo($props, 'oltre_il_confine');

    expect($passano['frase'])->toBe('Al clic passano nel 2027: 9 registrazioni (€ 90,00)')
        // Per tipo (1228): un gruppo solo, 9 registrazioni, le prime 5 e «e altre 4».
        ->and($passano['gruppi'])->toHaveCount(1)
        ->and($passano['gruppi'][0])->toMatchArray(['tipo' => 'altro', 'numero' => 9, 'dal' => '2027-02-01', 'al' => '2027-02-09', 'importo' => 9000, 'altre' => 4])
        ->and($passano['righe'])->toHaveCount(5)
        ->and($passano['altre'])->toBe(4)
        ->and($restano)->toMatchArray(['livello' => 'da_guardare', 'frase' => '1 registrazione datata nel 2027 e scritta in altri esercizi (€ 50,00)',
            'dettaglio' => 'Si stornano e si rifanno: la data le porta nel 2027'])
        ->and($restano['righe'][0]['frase'])->toContain('sono legate a registrazioni di un altro esercizio');
});

it('date_da_correggere: con più registrazioni fuori dal periodo che dentro, «Il 2026 tiene 3 registrazioni del 2027: correggi le date», con la modifica', function () {
    $s = ap3kScenario($this);
    ap3kScrittura($s, $s->e, '2026-12-20', 10000, 'Spesa del 2026');
    ap3kScrittura($s, $s->e, '2027-01-02', 30000, 'Fattura Fabbro Srl');
    ap3kScrittura($s, $s->e, '2027-01-03', 20000, 'Fattura Pulizie Srl');
    ap3kScrittura($s, $s->e, '2027-01-04', 14000, 'Fattura Giardini Srl');

    expect(ap3kControllo(ap3kPagina($this, $s), 'date_da_correggere'))->toMatchArray(['livello' => 'da_guardare',
        'frase' => 'Il 2026 tiene 3 registrazioni del 2027: correggi le date',
        'dettaglio' => 'Nel suo periodo ne tiene 1: se le date dell\'esercizio sono sbagliate, correggile prima di aprire il nuovo',
        'collegamento' => ['etichetta' => 'Correggi le date', 'href' => '/admin/gestionale/' . $s->c->id . '/esercizi/' . $s->e->id . '/edit']]);
});

it('piani_senza_esercizio: «1 piano rate senza esercizio, «Vecchio piano»: dagli il suo esercizio prima di aprire il nuovo»', function () {
    $s = ap3kScenario($this);
    $s->pianoOrdinario('Vecchio piano', 'Ordinaria');
    DB::table('piani_rate')->where('id', $s->piano('Vecchio piano')->id)->update(['esercizio_id' => null]);

    expect(ap3kControllo(ap3kPagina($this, $s), 'piani_senza_esercizio'))->toMatchArray(['livello' => 'da_guardare',
        'frase' => '1 piano rate senza esercizio, «Vecchio piano»: dagli il suo esercizio prima di aprire il nuovo']);
});

it('saldi_liberi: «€ 100,00 di saldi liberi del 2026: dopo l\'apertura li trovi già spuntati in «Saldi pregressi»…» (1229 (3)); un saldo applicato o del fornitore no', function () {
    $s = ap3kScenario($this);
    $s->saldo('rossi', '4', 'Ordinaria', 10000);
    $s->saldo('verdi', '5', 'Ordinaria', 7000, applicato: true);

    expect(ap3kControllo(ap3kPagina($this, $s), 'saldi_liberi'))->toMatchArray(['livello' => 'per_sapere',
        'frase' => '€ 100,00 di saldi liberi del 2026: dopo l\'apertura li trovi già spuntati in «Saldi pregressi», quando crei il piano rate del 2027; lì si possono togliere',
        'collegamento' => ['etichetta' => 'Saldi del 2026', 'href' => '/admin/gestionale/' . $s->c->id . '/saldi']]);

    $s->saldo('verdi', '5', 'Ordinaria', -4000);
    expect(ap3kControllo(ap3kPagina($this, $s), 'saldi_liberi')['frase'])
        ->toBe('€ 100,00 a debito e € 40,00 a credito di saldi liberi del 2026: dopo l\'apertura li trovi già spuntati in «Saldi pregressi», quando crei il piano rate del 2027; lì si possono togliere');
});

it('da_emettere: «2 rate del piano «Preventivo 2026» da emettere e 1 fattura da approvare», con le rate', function () {
    $s = ap3kScenario($this, '2026-06-10 10:00:00');
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05');
    PianoRate::where('nome', 'Preventivo 2026')->where('condominio_id', $s->c->id)->firstOrFail()->capitoli()
        ->attach($s->voci['Pulizie']['conto']->id, ['importo' => null, 'note' => null]);
    $s->genera('Preventivo 2026');
    $s->emetti('Preventivo 2026', '2026-03-31')->assertSessionHasNoErrors();
    $fornitore = DB::table('fornitori')->insertGetId(['ragione_sociale' => 'Fabbro Srl', 'soggetto_ritenuta' => false, 'ritenuta_decisa_il' => now(),
        'perc_imponibile_ritenuta' => 100, 'perc_ritenuta' => 4, 'giorni_scadenza' => 30, 'modalita_pagamento_default' => 'bonifico', 'created_at' => now(), 'updated_at' => now()]);
    FatturaPassiva::create(['condominio_id' => $s->c->id, 'fornitore_id' => $fornitore, 'esercizio_id' => $s->e->id, 'tipo_documento' => 'fattura',
        'numero_documento' => 'FT-AP3K', 'data_documento' => '2026-12-20', 'data_scadenza' => '2027-01-20', 'is_pregresso' => false, 'importo_imponibile' => 5000,
        'importo_iva' => 0, 'importo_ritenuta' => 0, 'totale_documento' => 5000, 'netto_a_pagare' => 5000, 'stato_pagamento' => 'aperta',
        'stato_approvazione' => 'da_approvare', 'modalita_pagamento' => 'bonifico']);
    $this->travelTo('2027-01-04 10:00:00');

    expect(ap3kControllo(ap3kPagina($this, $s), 'da_emettere'))->toMatchArray(['livello' => 'per_sapere',
        'frase' => '2 rate del piano «Preventivo 2026» da emettere e 1 fattura da approvare',
        'collegamento' => ['etichetta' => 'Apri il piano', 'href' => '/admin/gestionale/' . $s->c->id . '/esercizi/' . $s->e->id . '/piani-rate/'
            . PianoRate::where('nome', 'Preventivo 2026')->where('condominio_id', $s->c->id)->value('id')]]);
    // Le rate nelle righe (1229 (2)): rata, scadenza, importo, verso il piano; con un piano solo il nome non si ripete.
    $righe = ap3kControllo(ap3kPagina($this, $s), 'da_emettere')['righe'];
    expect(array_column($righe, 'descrizione'))->toBe(['Rata 3', 'Rata 4'])
        ->and(array_column($righe, 'data'))->toBe(['2026-04-05', '2026-05-05'])
        ->and(array_column($righe, 'nota'))->toBe([null, null]);
});

it('ritenute: «€ 340,00 di ritenute da versare entro il 16/01/2027», con lo scadenziario F24; una delega versata no', function () {
    $s = ap3kScenario($this);
    foreach ([['bozza', 34000, '2027-01-16', 'a'], ['versata', 99900, '2026-12-16', 'b']] as [$stato, $debito, $scadenza, $n]) {
        DB::table('deleghe_f24')->insert(['uuid' => '6f1c1c4e-6a52-4f64-9d57-1a43c4c7a00' . $n, 'condominio_id' => $s->c->id, 'esercizio_id' => $s->e->id,
            'stato' => $stato, 'plafond' => 'ritenute', 'data_scadenza' => $scadenza, 'totale_debito' => $debito, 'created_at' => now(), 'updated_at' => now()]);
    }

    expect(ap3kControllo(ap3kPagina($this, $s), 'ritenute'))->toMatchArray(['livello' => 'per_sapere',
        'frase' => '€ 340,00 di ritenute da versare entro il 16/01/2027',
        'collegamento' => ['etichetta' => 'Scadenze F24', 'href' => '/admin/gestionale/' . $s->c->id . '/f24']]);
});

it('un esercizio a cavallo di due anni si dice con il suo nome, senza ripetere «esercizio»: «L\'«Esercizio 2025/2026» è in corso…», «il piano dell\'«Esercizio 2026/2027»»', function () {
    $s = ap3kScenario($this);
    DB::table('esercizi')->where('id', $s->e->id)->update(['nome' => 'Esercizio 2025/2026', 'data_inizio' => '2025-07-01', 'data_fine' => '2026-06-30']);
    Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2024/2025', 'data_inizio' => '2024-07-01', 'data_fine' => '2025-06-30',
        'stato' => Esercizio::TERMINATO]);
    $s->saldo('rossi', '4', 'Ordinaria', 8500);

    $props = ap3kPagina($this, $s);

    expect(ap3kControllo($props, 'in_corso')['frase'])->toBe('L\'«Esercizio 2025/2026» è in corso ed è finito il 30/06/2026')
        ->and(ap3kControllo($props, 'anni_terminati')['frase'])->toBe('L\'«Esercizio 2024/2025» non è ancora approvato')
        ->and(ap3kControllo($props, 'saldi_liberi')['frase'])
        ->toBe('€ 85,00 di saldi liberi dell\'«Esercizio 2025/2026»: dopo l\'apertura li trovi già spuntati in «Saldi pregressi», quando crei il piano rate dell\'«Esercizio 2026/2027»; lì si possono togliere')
        ->and(ap3kControllo($props, 'passaggi_da_registrare')['frase'])->toBe('Se ci sono vendite o successioni del 2025/2026 non ancora registrate, '
            . 'registrale prima che il rendiconto dell\'«Esercizio 2025/2026» sia approvato')
        // Il 04/01/2027 il termine del 27/12/2026 è passato, e la frase lo dice (Coda 985, R6).
        ->and(ap3kControllo($props, 'termini')['frase'])->toBe('Il termine per presentare il rendiconto dell\'«Esercizio 2025/2026» all\'assemblea era il 27/12/2026: è passato. '
            . 'Convoca l\'assemblea appena puoi: l\'apertura del 2026/2027 non la aspetta')
        ->and([$props['proposta']['nome'], $props['proposta']['data_inizio'], $props['proposta']['data_fine']])->toBe(['Esercizio 2026/2027', '2026-07-01', '2027-06-30']);

    // Un nome che non comincia con «Esercizio» la parola la dice: «l'esercizio «2025/2026»».
    DB::table('esercizi')->where('id', $s->e->id)->update(['nome' => '2025/2026']);
    $props = ap3kPagina($this, $s);
    expect(ap3kControllo($props, 'in_corso')['frase'])->toBe('L\'esercizio «2025/2026» è in corso ed è finito il 30/06/2026')
        ->and(ap3kControllo($props, 'termini')['frase'])->toBe('Il termine per presentare il rendiconto dell\'esercizio «2025/2026» all\'assemblea era il 27/12/2026: è passato. '
            . 'Convoca l\'assemblea appena puoi: l\'apertura del 2026/2027 non la aspetta');

    // Controprova: aperto prima del termine, la frase resta al futuro.
    $this->travelTo('2026-12-27 10:00:00');
    expect(ap3kControllo(ap3kPagina($this, $s), 'termini')['frase'])->toBe('Il rendiconto dell\'esercizio «2025/2026» si presenta all\'assemblea entro il 27/12/2026');
});

it('il nome nelle frasi: con «Esercizio» in testa la parola non si ripete, senza si dice; il solare resta «il 2026»', function () {
    $nominato = fn (string $nome, string $come = 'il') => \App\Services\Gestionale\Esercizi\AperturaDellEsercizio::nominato($nome, $come);

    expect($nominato('Esercizio 2025/2026'))->toBe('l\'«Esercizio 2025/2026»')
        ->and($nominato('Esercizio 2025/2026', 'del'))->toBe('dell\'«Esercizio 2025/2026»')
        ->and($nominato('esercizio 2025/2026', 'nel'))->toBe('nell\'«esercizio 2025/2026»')
        ->and($nominato('2024/2025'))->toBe('l\'esercizio «2024/2025»')
        ->and($nominato('2024/2025', 'del'))->toBe('dell\'esercizio «2024/2025»')
        ->and($nominato('Esercizi condominiali 2025', 'del'))->toBe('dell\'esercizio «Esercizi condominiali 2025»')
        ->and($nominato('Esercizio 2026', 'un'))->toBe('un «Esercizio 2026»')
        ->and($nominato('Anno 2026', 'un'))->toBe('un esercizio «Anno 2026»');
});

it('la proposta: l\'ordinaria «Sempre», la facciata «Continua» con 3 rate su 6 dopo il 31/12/2026, l\'ascensore «Finita»; il preventivo dell\'ordinaria; le conseguenze (le rate del 2026 non pagate, le casse al 31/12/2026)', function () {
    $this->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')
        ->gestione('Ordinaria')->gestione('Rifacimento facciata', 'straordinaria')->gestione('Sostituzione ascensore', 'straordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->cassa();
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100])->voce('Ordinaria', 'Giardino', 40000, ['Proprietà' => 100])
        ->voce('Rifacimento facciata', 'Ponteggi', 6000000, ['Proprietà' => 100])->voce('Sostituzione ascensore', 'Cabina', 2400000, ['Proprietà' => 100]);
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05', capitoli: true)->genera('Preventivo 2026');
    $s->pianoStraordinario('Facciata', 'Rifacimento facciata', ['Ponteggi' => 6000000], '2026-09-15', 6, '2026-10-05')->genera('Facciata');
    $s->pianoStraordinario('Ascensore', 'Sostituzione ascensore', ['Cabina' => 2400000], '2026-03-15', 6, '2026-04-05')->genera('Ascensore');
    $this->travelTo('2026-12-10 10:00:00');
    $s->emetti('Preventivo 2026', '2026-12-31')->assertSessionHasNoErrors();
    $s->emetti('Facciata', '2026-12-31')->assertSessionHasNoErrors();
    $s->emetti('Ascensore', '2026-12-31')->assertSessionHasNoErrors();
    $this->travelTo('2027-01-04 10:00:00');

    $props = ap3kPagina($this, $s);

    $facciata = $s->gestioni['Rifacimento facciata']['g'];
    $ascensore = $s->gestioni['Sostituzione ascensore']['g'];
    expect(ap3kSenzaDate($props['proposta']['gestioni']))->toBe([
        ['id' => (int) $s->gestioni['Ordinaria']['g']->id, 'nome' => 'Ordinaria', 'tipo' => 'ordinaria', 'sempre' => true, 'spuntata' => true, 'badge' => 'Sempre',
            'motivo' => 'Sempre, dal 01/01/2027 al 31/12/2027'],
        ['id' => (int) $facciata->id, 'nome' => 'Rifacimento facciata', 'tipo' => 'straordinaria', 'sempre' => false, 'spuntata' => true, 'badge' => 'Continua',
            'motivo' => '3 rate su 6 scadono dopo il 31/12/2026'],
        ['id' => (int) $ascensore->id, 'nome' => 'Sostituzione ascensore', 'tipo' => 'straordinaria', 'sempre' => false, 'spuntata' => false, 'badge' => 'Finita',
            'motivo' => 'L\'ultima rata è scaduta il 05/09/2026'],
    ])
        ->and($props['proposta']['preventivo'])->toBe(['totale_cents' => 163000, 'voci' => 2,
            'prime' => [['nome' => 'Pulizie', 'importo_cents' => 123000], ['nome' => 'Giardino', 'importo_cents' => 40000]],
            // Le voci che nessun piano chiede (1160): qui nessuna.
            'non_a_rate' => ['voci' => [], 'non_a_rate_cents' => 0, 'da_recuperare_cents' => 0, 'piani' => null]])
        ->and(collect($props['conseguenze']['casse'])->map(fn ($c) => array_diff_key($c, ['cassa_id' => 1]))->all())->toBe([['nome' => 'Banca della prova', 'saldo_cents' => 1000000, 'da_apertura' => false]])
        // Coda 985 (R1, R3): ogni gestione porta le sue date e il suo preventivo; l'ordinaria quello del passo. R7: nessun anno prima con rate da incassare.
        ->and($props['proposta']['gestioni'][0]['preventivo'])->toBe(['totale_cents' => 163000, 'voci' => 2,
            'prime' => [['nome' => 'Pulizie', 'importo_cents' => 123000], ['nome' => 'Giardino', 'importo_cents' => 40000]]])
        ->and($props['proposta']['gestioni'][1])->toMatchArray(['dal' => $facciata->data_inizio?->toDateString(), 'al' => $facciata->data_fine?->toDateString()])
        ->and($props['proposta']['gestioni'][1]['preventivo'])->toBe(['totale_cents' => 6000000, 'voci' => 1, 'prime' => [['nome' => 'Ponteggi', 'importo_cents' => 6000000]]])
        ->and($props['conseguenze']['rate_prima'])->toBe([]);

    // Le rate a giornale del 2026 non pagate: le quote di Rossi e Verdi, con il residuo.
    $attese = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')
        ->where('piani_rate.esercizio_id', $s->e->id)->whereNotNull('rate_quote.scrittura_contabile_id')->selectRaw('COUNT(*) as n, SUM(rate_quote.importo) as t')->first();
    expect($props['conseguenze']['rate_non_pagate'])->toBe(['numero' => 26, 'totale_cents' => 163000 + 3000000 + 2400000])
        ->and([(int) $attese->n, (int) $attese->t])->toBe([26, 163000 + 3000000 + 2400000]);

    // Rossi paga la sua prima rata del preventivo: le rate non pagate scendono di una.
    $quota = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $s->piano('Preventivo 2026')->id)
        ->where('rate_quote.anagrafica_id', $s->persona('rossi')->id)->orderBy('rate.numero_rata')->first(['rate_quote.id', 'rate_quote.importo']);
    DB::table('rate_quote')->where('id', $quota->id)->update(['importo_pagato' => $quota->importo]);
    expect(ap3kPagina($this, $s)['conseguenze']['rate_non_pagate'])->toBe(['numero' => 25, 'totale_cents' => 163000 + 3000000 + 2400000 - (int) $quota->importo]);
});

it('due ordinarie (S29, 1180, 1186): la prima attiva si aggancia sempre; l\'altra, che finisce con l\'esercizio, è «Da scegliere» e non spuntata', function () {
    $s = ap3kScenario($this);
    $s->gestione('Ordinaria bis');

    $gestioni = ap3kPagina($this, $s)['proposta']['gestioni'];

    expect($gestioni)->toHaveCount(2)
        ->and(ap3kSenzaDate($gestioni)[0])->toBe(['id' => (int) $s->gestioni['Ordinaria']['g']->id, 'nome' => 'Ordinaria', 'tipo' => 'ordinaria', 'sempre' => true, 'spuntata' => true,
            'badge' => 'Sempre', 'motivo' => 'Sempre, dal 01/01/2027 al 31/12/2027'])
        ->and(ap3kSenzaDate($gestioni)[1])->toBe(['id' => (int) $s->gestioni['Ordinaria bis']['g']->id, 'nome' => 'Ordinaria bis', 'tipo' => 'ordinaria', 'sempre' => false, 'spuntata' => false,
            'badge' => 'Da scegliere', 'motivo' => 'Finisce il 31/12/2026, con l\'esercizio: spuntala se continua nel nuovo']);
});

it('1180: un\'altra ordinaria che continua (il riscaldamento dal 01/10/2026 al 30/09/2027) è spuntata, con il motivo, e il clic la aggancia con le date del periodo; senza spunta no', function () {
    $s = ap3kScenario($this);
    $s->gestione('Riscaldamento');
    DB::table('gestioni')->where('id', $s->gestioni['Riscaldamento']['g']->id)->update(['data_inizio' => '2026-10-01', 'data_fine' => '2027-09-30']);

    $gestioni = collect(ap3kPagina($this, $s)['proposta']['gestioni']);

    expect($gestioni->pluck('nome')->all())->toBe(['Ordinaria', 'Riscaldamento'])
        ->and($gestioni[1])->toMatchArray(['tipo' => 'ordinaria', 'sempre' => false, 'spuntata' => true, 'badge' => 'Continua', 'motivo' => 'La gestione va fino al 30/09/2027']);

    $dati = ['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'preventivo' => 'importi'];
    $this->actingAs($s->admin)->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), $dati + ['gestioni' => [(int) $s->gestioni['Riscaldamento']['g']->id]])
        ->assertSessionHasNoErrors();

    $nuovo = Esercizio::where('condominio_id', $s->c->id)->where('stato', Esercizio::IN_CORSO)->first();
    $pivot = DB::table('esercizio_gestione')->where('esercizio_id', $nuovo->id)->where('gestione_id', $s->gestioni['Riscaldamento']['g']->id)->first();
    expect($pivot)->not->toBeNull()
        ->and([(bool) $pivot->attiva, substr((string) $pivot->data_inizio, 0, 10), substr((string) $pivot->data_fine, 0, 10)])->toBe([true, '2027-01-01', '2027-09-30']);
});

it('1180: tolta la spunta, l\'altra ordinaria non si aggancia; una gestione fuori dalla proposta è rifiutata con la frase del wizard', function () {
    $s = ap3kScenario($this);
    $s->gestione('Riscaldamento');
    DB::table('gestioni')->where('id', $s->gestioni['Riscaldamento']['g']->id)->update(['data_inizio' => '2026-10-01', 'data_fine' => '2027-09-30']);
    $dati = ['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'preventivo' => 'importi', 'gestioni' => []];

    $this->actingAs($s->admin)->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), $dati)->assertSessionHasNoErrors();

    $nuovo = Esercizio::where('condominio_id', $s->c->id)->where('stato', Esercizio::IN_CORSO)->first();
    expect(DB::table('esercizio_gestione')->where('esercizio_id', $nuovo->id)->where('gestione_id', $s->gestioni['Riscaldamento']['g']->id)->exists())->toBeFalse();
});

it('1180: una vecchia ordinaria con le rate generate e mai emesse (Acqua) resta fuori, non spuntata, e il controllo da_emettere la nomina', function () {
    $s = ap3kScenario($this);
    $s->gestione('Acqua')->voce('Acqua', 'Consumi', 80000, ['Proprietà' => 100]);
    $s->pianoOrdinario('Preventivo acqua', 'Acqua', numeroRate: 4, primaScadenza: '2026-02-05', capitoli: true)->genera('Preventivo acqua');
    // Finita prima dell'anno (1186: una che finisce il 31/12 è «Da scegliere»).
    DB::table('gestioni')->where('id', $s->gestioni['Acqua']['g']->id)->update(['data_fine' => '2026-09-30']);

    $props = ap3kPagina($this, $s);
    $acqua = collect($props['proposta']['gestioni'])->firstWhere('nome', 'Acqua');

    expect($acqua)->toMatchArray(['spuntata' => false, 'badge' => 'Finita', 'motivo' => 'È finita il 30/09/2026'])
        ->and(ap3kControllo($props, 'da_emettere')['frase'])->toContain('4 rate del piano «Preventivo acqua» da emettere');
});

it('un\'ordinaria annuale (fino al 31/12/2026) con 4 rate mai emesse è «Da scegliere», non spuntata, con ordinarie_che_finiscono e da_emettere che nomina le 4 rate', function () {
    $s = ap3kScenario($this);
    $s->gestione('Acqua')->voce('Acqua', 'Consumi', 80000, ['Proprietà' => 100]);
    $s->pianoOrdinario('Preventivo acqua', 'Acqua', numeroRate: 4, primaScadenza: '2026-02-05', capitoli: true)->genera('Preventivo acqua');

    $props = ap3kPagina($this, $s);
    $acqua = collect($props['proposta']['gestioni'])->firstWhere('nome', 'Acqua');

    expect($acqua)->toMatchArray(['spuntata' => false, 'badge' => 'Da scegliere', 'motivo' => 'Finisce il 31/12/2026, con l\'esercizio: spuntala se continua nel nuovo'])
        ->and(ap3kControllo($props, 'ordinarie_che_finiscono')['frase'])->toContain('«Acqua» finisce con il 2026')
        ->and(ap3kControllo($props, 'da_emettere')['frase'])->toContain('4 rate del piano «Preventivo acqua» da emettere');
});

it('1180: un riscaldamento 01/10/2025–30/09/2026 finito, con 2 rate emesse e non pagate, resta fuori', function () {
    $s = ap3kScenario($this);
    $s->gestione('Vecchio riscaldamento')->voce('Vecchio riscaldamento', 'Gasolio', 60000, ['Proprietà' => 100]);
    DB::table('gestioni')->where('id', $s->gestioni['Vecchio riscaldamento']['g']->id)->update(['data_inizio' => '2025-10-01', 'data_fine' => '2026-09-30']);
    $s->pianoOrdinario('Rate riscaldamento', 'Vecchio riscaldamento', numeroRate: 2, primaScadenza: '2026-02-05', capitoli: true)->genera('Rate riscaldamento');
    $s->emetti('Rate riscaldamento', '2026-12-31')->assertSessionHasNoErrors();

    $r = collect(ap3kPagina($this, $s)['proposta']['gestioni'])->firstWhere('nome', 'Vecchio riscaldamento');

    expect($r)->toMatchArray(['spuntata' => false, 'badge' => 'Finita', 'motivo' => 'È finita il 30/09/2026']);
});

/** Via Roma con la generale (Pulizie € 1.230,00), il riscaldamento ordinario (Gasolio € 6.000,00, fino al 30/09/2027) e la straordinaria «Tetto» (Ponteggi € 9.000,00, fino al 30/06/2027). */
function ap3kConRiscaldamentoETetto($test): Beta51Scenario
{
    $s = ap3kScenario($test);
    $s->gestione('Riscaldamento')->voce('Riscaldamento', 'Gasolio', 600000, ['Proprietà' => 100]);
    $s->gestione('Tetto', 'straordinaria')->voce('Tetto', 'Ponteggi', 900000, ['Proprietà' => 100]);
    DB::table('gestioni')->where('id', $s->gestioni['Riscaldamento']['g']->id)->update(['data_inizio' => '2026-10-01', 'data_fine' => '2027-09-30']);
    DB::table('gestioni')->where('id', $s->gestioni['Tetto']['g']->id)->update(['data_inizio' => '2026-03-01', 'data_fine' => '2027-06-30']);

    return $s;
}

function ap3kApriCon($test, Beta51Scenario $s, string $preventivo): void
{
    $test->actingAs($s->admin)->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), ['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31',
        'gestioni' => [(int) $s->gestioni['Riscaldamento']['g']->id, (int) $s->gestioni['Tetto']['g']->id], 'preventivo' => $preventivo])->assertSessionHasNoErrors();
}

it('«Parti vuoto» porta a € 0,00 solo le voci della prima ordinaria: il riscaldamento e la straordinaria portati tengono il loro preventivo', function () {
    $s = ap3kConRiscaldamentoETetto($this);

    ap3kApriCon($this, $s, 'vuoto');

    expect([(int) $s->voci['Pulizie']['conto']->fresh()->importo, (int) $s->voci['Gasolio']['conto']->fresh()->importo, (int) $s->voci['Ponteggi']['conto']->fresh()->importo])
        ->toBe([0, 600000, 900000]);
});

/** Le palazzine A e B (ordinarie annuali) con le loro voci; `senzaGenerale` toglie la generale dall'esercizio che finisce. */
function ap3kPalazzine($test, bool $senzaGenerale): Beta51Scenario
{
    $s = ap3kScenario($test);
    $s->gestione('Palazzina A')->voce('Palazzina A', 'Ascensore A', 500000, ['Proprietà' => 100]);
    $s->gestione('Palazzina B')->voce('Palazzina B', 'Giardino B', 300000, ['Proprietà' => 100]);
    if ($senzaGenerale) {
        DB::table('esercizio_gestione')->where('esercizio_id', $s->e->id)->where('gestione_id', $s->gestioni['Ordinaria']['g']->id)->delete();
    }

    return $s;
}

function ap3kApriPalazzine($test, Beta51Scenario $s, array $nomi, string $preventivo): array
{
    $test->actingAs($s->admin)->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), ['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31',
        'gestioni' => array_map(fn ($n) => (int) $s->gestioni[$n]['g']->id, $nomi), 'preventivo' => $preventivo])->assertSessionHasNoErrors();

    return array_map(fn ($v) => (int) $s->voci[$v]['conto']->fresh()->importo, ['Pulizie', 'Ascensore A', 'Giardino B']);
}

it('«Parti vuoto» azzera anche le altre ordinarie di tutto l\'anno: senza la generale, Ascensore A e Giardino B vanno tutte e due a € 0,00', function () {
    $s = ap3kPalazzine($this, true);

    expect(collect(ap3kPagina($this, $s)['proposta']['gestioni'])->pluck('badge', 'nome')->all())->toMatchArray(['Palazzina A' => 'Sempre', 'Palazzina B' => 'Da scegliere']);
    expect(ap3kApriPalazzine($this, $s, ['Palazzina B'], 'vuoto'))->toBe([123000, 0, 0]);
});

it('«Parti vuoto» con la generale e le due palazzine spuntate: tutte a € 0,00; «Parti dagli importi» lascia tutto', function () {
    $s = ap3kPalazzine($this, false);
    expect(ap3kApriPalazzine($this, $s, ['Palazzina A', 'Palazzina B'], 'vuoto'))->toBe([0, 0, 0]);

    $s2 = ap3kPalazzine($this, false);
    expect(ap3kApriPalazzine($this, $s2, ['Palazzina A', 'Palazzina B'], 'importi'))->toBe([123000, 500000, 300000]);
});

it('«Parti dagli importi» lascia tutte e tre le voci', function () {
    $s = ap3kConRiscaldamentoETetto($this);

    ap3kApriCon($this, $s, 'importi');

    expect([(int) $s->voci['Pulizie']['conto']->fresh()->importo, (int) $s->voci['Gasolio']['conto']->fresh()->importo, (int) $s->voci['Ponteggi']['conto']->fresh()->importo])
        ->toBe([123000, 600000, 900000]);
});

it('una data di fine che manca è un confine aperto: l\'ordinaria «Senza fine» e la straordinaria «Senza date» continuano, spuntate, e entrano per tutto il 2027', function () {
    $s = ap3kScenario($this);
    $s->gestione('Senza fine');
    $s->gestione('Senza date', 'straordinaria');
    DB::table('gestioni')->where('id', $s->gestioni['Senza fine']['g']->id)->update(['data_fine' => null]);
    DB::table('gestioni')->where('id', $s->gestioni['Senza date']['g']->id)->update(['data_inizio' => null, 'data_fine' => null]);

    $gestioni = collect(ap3kPagina($this, $s)['proposta']['gestioni'])->keyBy('nome');

    expect($gestioni['Senza fine'])->toMatchArray(['spuntata' => true, 'badge' => 'Continua', 'motivo' => 'La gestione non ha una data di fine'])
        ->and($gestioni['Senza date'])->toMatchArray(['spuntata' => true, 'badge' => 'Continua', 'motivo' => 'Nessuna rata, e la gestione non ha una data di fine']);

    $this->actingAs($s->admin)->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), ['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31',
        'gestioni' => [(int) $s->gestioni['Senza fine']['g']->id, (int) $s->gestioni['Senza date']['g']->id], 'preventivo' => 'importi'])->assertSessionHasNoErrors();
    $nuovo = Esercizio::where('condominio_id', $s->c->id)->where('stato', Esercizio::IN_CORSO)->first();
    foreach (['Senza fine', 'Senza date'] as $nome) {
        $pivot = DB::table('esercizio_gestione')->where('esercizio_id', $nuovo->id)->where('gestione_id', $s->gestioni[$nome]['g']->id)->first();
        expect([substr((string) $pivot->data_inizio, 0, 10), substr((string) $pivot->data_fine, 0, 10)], $nome)->toBe(['2027-01-01', '2027-12-31']);
    }
});

it('le rate di un piano in bozza non fanno continuare una straordinaria, e il motivo conta le stesse rate di da_emettere', function () {
    $s = ap3kScenario($this);
    // Il piano si genera sulla gestione ordinaria (una straordinaria chiede la delibera); poi la gestione è straordinaria e il piano torna in bozza.
    $s->gestione('Tetto')->voce('Tetto', 'Ponteggi', 900000, ['Proprietà' => 100]);
    $s->pianoOrdinario('Rate tetto', 'Tetto', numeroRate: 4, primaScadenza: '2026-02-05', capitoli: true)->genera('Rate tetto');
    DB::table('gestioni')->where('id', $s->gestioni['Tetto']['g']->id)->update(['tipo' => 'straordinaria']);
    DB::table('piani_rate')->where('id', $s->piani['Rate tetto']['p']->id)->update(['stato' => 'bozza']);

    $props = ap3kPagina($this, $s);
    $tetto = collect($props['proposta']['gestioni'])->firstWhere('nome', 'Tetto');

    expect($tetto['spuntata'])->toBeFalse()
        ->and($tetto['motivo'])->not->toContain('non sono ancora emesse')
        ->and(ap3kControllo($props, 'da_emettere'))->toBeNull();
});

it('i controlli non fermano: con un piano in bozza e le registrazioni oltre il confine il clic apre il 2027', function () {
    $s = ap3kScenario($this);
    $s->pianoOrdinario('Rate 2026 bis', 'Ordinaria', bozza: true);
    ap3kScrittura($s, $s->e, '2026-12-20', 10000, 'Spesa del 2026');
    ap3kScrittura($s, $s->e, '2027-01-02', 30000, 'Fattura Fabbro Srl');

    $this->actingAs($s->admin)->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), ['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01',
        'data_fine' => '2027-12-31', 'gestioni' => [], 'preventivo' => 'importi'])->assertSessionHasNoErrors();

    expect($s->e->fresh()->stato)->toBe(Esercizio::TERMINATO)
        ->and(Esercizio::where('condominio_id', $s->c->id)->where('stato', Esercizio::IN_CORSO)->value('nome'))->toBe('Esercizio 2027');
});

it('senza_ordinaria (1149): il 2026 con la sola facciata, «Il condominio non ha una gestione ordinaria: il 2027 si apre senza preventivo», con le gestioni del 2026; il clic apre lo stesso', function () {
    $this->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')
        ->gestione('Rifacimento facciata', 'straordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $this->travelTo('2027-01-04 10:00:00');

    $props = ap3kPagina($this, $s);

    expect(ap3kControllo($props, 'senza_ordinaria'))->toBe(['chiave' => 'senza_ordinaria', 'livello' => 'da_guardare',
        'frase' => 'Il condominio non ha una gestione ordinaria: il 2027 si apre senza preventivo', 'dettaglio' => null,
        'collegamento' => ['etichetta' => 'Gestioni del 2026', 'href' => '/admin/gestionale/' . $s->c->id . '/esercizi/' . $s->e->id . '/gestioni'], 'righe' => [], 'altre' => 0, 'gruppi' => null, 'motivo' => null])
        ->and(array_column($props['controlli'], 'chiave'))->toBe(['in_corso', 'senza_ordinaria', 'passaggi_da_registrare', 'termini'])
        ->and(array_column($props['proposta']['gestioni'], 'tipo'))->toBe(['straordinaria'])
        ->and($props['proposta']['preventivo'])->toBe(['totale_cents' => 0, 'voci' => 0, 'prime' => [],
            'non_a_rate' => ['voci' => [], 'non_a_rate_cents' => 0, 'da_recuperare_cents' => 0, 'piani' => null]]);

    $this->actingAs($s->admin)->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), ['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01',
        'data_fine' => '2027-12-31', 'gestioni' => [], 'preventivo' => 'importi'])->assertSessionHasNoErrors();

    $e2027 = Esercizio::where('condominio_id', $s->c->id)->where('stato', Esercizio::IN_CORSO)->sole();
    expect($e2027->nome)->toBe('Esercizio 2027')
        ->and($s->e->fresh()->stato)->toBe(Esercizio::TERMINATO)
        ->and(DB::table('esercizio_gestione')->where('esercizio_id', $e2027->id)->count())->toBe(0);
});

it('buco_prima_del_nuovo (1150): l\'«Esercizio 2027» già creato dal 01/03/2027 lascia scoperti 59 giorni; la proposta con il buco; il clic lo porta in corso con le sue date, e il 15/01/2027 va nel 2027 al 01/03/2027', function () {
    $s = ap3kScenario($this);
    expect(ap3kPagina($this, $s)['proposta']['buco'])->toBeNull();

    $esistente = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2027', 'descrizione' => 'Esercizio 2027',
        'data_inizio' => '2027-03-01', 'data_fine' => '2027-12-31', 'stato' => Esercizio::BLOCCATO]);

    $props = ap3kPagina($this, $s);

    expect(array_intersect_key($props['proposta'], array_flip(['nome', 'data_inizio', 'data_fine', 'buco'])))
        ->toBe(['nome' => 'Esercizio 2027', 'data_inizio' => '2027-03-01', 'data_fine' => '2027-12-31', 'buco' => ['dal' => '2027-01-01', 'al' => '2027-02-28']])
        ->and(ap3kControllo($props, 'buco_prima_del_nuovo'))->toBe(['chiave' => 'buco_prima_del_nuovo', 'livello' => 'per_sapere',
            'frase' => 'Fra il 31/12/2026 e il 01/03/2027 restano scoperti 59 giorni: le registrazioni di quei giorni vanno nel 2027 al 01/03/2027. '
                . 'Dopo l\'apertura puoi correggere le date dell\'«Esercizio 2027»', 'dettaglio' => null, 'collegamento' => null, 'righe' => [], 'altre' => 0, 'gruppi' => null, 'motivo' => null])
        // Pulizie, senza un piano, è la parte del preventivo che nessun piano chiede (1159 (b)).
        ->and(array_column($props['controlli'], 'chiave'))->toBe(['in_corso', 'buco_prima_del_nuovo', 'preventivo_non_a_rate', 'passaggi_da_registrare', 'termini']);

    $this->actingAs($s->admin)->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), ['nome' => 'Esercizio 2027', 'data_inizio' => '2027-03-01',
        'data_fine' => '2027-12-31', 'gestioni' => [], 'preventivo' => 'importi'])->assertSessionHasNoErrors();

    $esistente->refresh();
    $esito = \App\Services\Gestionale\Esercizi\EsercizioDellaData::per((int) $s->c->id, '2027-01-15');
    expect([$esistente->stato, $esistente->data_inizio->toDateString(), $esistente->data_fine->toDateString()])->toBe([Esercizio::IN_CORSO, '2027-03-01', '2027-12-31'])
        ->and(Esercizio::where('condominio_id', $s->c->id)->count())->toBe(2)
        ->and([(int) $esito->esercizio->id, $esito->dataNelGiornale, $esito->dataDelDocumento])->toBe([(int) $esistente->id, '2027-03-01', '2027-01-15']);
});

it('buco_prima_del_nuovo con un giorno solo: «resta scoperto 1 giorno: le registrazioni di quel giorno…»', function () {
    $s = ap3kScenario($this);
    Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-02', 'data_fine' => '2027-12-31',
        'stato' => Esercizio::BLOCCATO]);

    $props = ap3kPagina($this, $s);

    expect($props['proposta']['buco'])->toBe(['dal' => '2027-01-01', 'al' => '2027-01-01'])
        ->and(ap3kControllo($props, 'buco_prima_del_nuovo')['frase'])->toBe('Fra il 31/12/2026 e il 02/01/2027 resta scoperto 1 giorno: le registrazioni di quel '
            . 'giorno vanno nel 2027 al 02/01/2027. Dopo l\'apertura puoi correggere le date dell\'«Esercizio 2027»');
});

it('passaggi_da_registrare (1143 (3)) con i passaggi del 2026: «2 vendite o successioni registrate nel 2026. Se ce ne sono altre…»; una locazione, un passaggio annullato e uno del 2025 no', function () {
    $s = ap3kScenario($this, '2026-10-01 10:00:00');
    $s->titolare('6', 'gialli')->titolare('7', 'blu');
    $s->passaggio('vendita', '4', 'rossi', 'bianchi', '2026-06-15');
    $s->passaggio('successione', '5', 'verdi', null, '2026-09-01', ['eredi' => ['neri' => 100], 'arretrato' => 'eredi', 'riferimento' => 'neri']);
    $s->passaggio('inizio_locazione', '4', null, 'viola', '2026-07-01');
    $annullato = $s->passaggio('vendita', '6', 'gialli', 'marroni', '2026-08-01');
    DB::table('subentri')->where('id', $annullato->id)->update(['annullato_il' => now()]);
    $delPrima = $s->passaggio('vendita', '7', 'blu', 'grigi', '2026-03-01');
    DB::table('subentri')->where('id', $delPrima->id)->update(['decorrenza' => '2025-12-20', 'data_atto' => null]);
    $this->travelTo('2027-01-04 10:00:00');

    expect(ap3kControllo(ap3kPagina($this, $s), 'passaggi_da_registrare'))->toMatchArray(['livello' => 'per_sapere',
        'frase' => '2 vendite o successioni registrate nel 2026. Se ce ne sono altre, registrale prima che il rendiconto 2026 sia approvato',
        'collegamento' => ['etichetta' => 'Registra un passaggio', 'href' => '/admin/gestionale/' . $s->c->id . '/immobili'], 'righe' => [], 'altre' => 0]);

    // Una sola: al singolare.
    DB::table('subentri')->where('tipo_passaggio', 'successione')->where('condominio_id', $s->c->id)->update(['annullato_il' => now()]);
    expect(ap3kControllo(ap3kPagina($this, $s), 'passaggi_da_registrare')['frase'])
        ->toBe('1 vendita o successione registrata nel 2026. Se ce ne sono altre, registrale prima che il rendiconto 2026 sia approvato');
});

it('saldi_liberi (1156): prima i saldi liberi senza i passaggi, poi «in più 4 saldi dei passaggi (vendite e successioni), che sull\'unità si compensano»; '
    . 'i saldi di una straordinaria finita non entrano', function () {
    $s = ap3kScenario($this);
    $s->gestione('Rifacimento facciata', 'straordinaria')->gestione('Sostituzione ascensore', 'straordinaria');
    DB::table('gestioni')->where('id', $s->gestioni['Rifacimento facciata']['g']->id)->update(['data_fine' => '2027-06-30']);
    $s->saldo('rossi', '4', 'Ordinaria', 8500);
    $s->saldo('verdi', '5', 'Ordinaria', -4000);
    $s->saldo('verdi', '5', 'Rifacimento facciata', 5000);
    // L'ascensore è finito e non si aggancia al 2027: nessun piano del 2027 prende il suo saldo.
    $s->saldo('rossi', '4', 'Sostituzione ascensore', 25000);
    // La coppia di un passaggio (subentro_id) e quella di un versamento degli eredi (passaggio_id, automatica): si compensano sull'unità.
    $this->travelTo('2026-10-01 10:00:00');
    $vendita = $s->passaggio('vendita', '4', 'rossi', 'bianchi', '2026-06-15');
    $this->travelTo('2027-01-04 10:00:00');
    $coppia = fn (array $campi, string $chi, int $importo) => \App\Models\Saldo::create(['esercizio_id' => $s->e->id, 'condominio_id' => $s->c->id,
        'anagrafica_id' => $s->persona($chi)->id, 'immobile_id' => $s->unita['4']->id, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id,
        'saldo_iniziale' => $importo, 'origine' => 'automatico', 'is_applicato' => false] + $campi);
    $coppia(['subentro_id' => $vendita->id], 'rossi', -12000);
    $coppia(['subentro_id' => $vendita->id], 'bianchi', 12000);
    $coppia(['passaggio_id' => $vendita->id], 'rossi', -3000);
    $coppia(['passaggio_id' => $vendita->id], 'bianchi', 3000);

    expect(ap3kControllo(ap3kPagina($this, $s), 'saldi_liberi'))->toMatchArray(['livello' => 'per_sapere',
        'frase' => '€ 135,00 a debito e € 40,00 a credito di saldi liberi del 2026: dopo l\'apertura li trovi già spuntati in «Saldi pregressi», quando crei il piano rate del 2027; lì si possono togliere; '
            . 'in più 4 saldi dei passaggi (vendite e successioni), che sull\'unità si compensano',
        'collegamento' => ['etichetta' => 'Saldi del 2026', 'href' => '/admin/gestionale/' . $s->c->id . '/saldi']]);

    // Solo i saldi dei passaggi: una frase sola, su quelli.
    DB::table('saldi')->whereNull('subentro_id')->whereNull('passaggio_id')->delete();
    expect(ap3kControllo(ap3kPagina($this, $s), 'saldi_liberi')['frase'])
        ->toBe('4 saldi dei passaggi (vendite e successioni) del 2026, che sull\'unità si compensano: dopo l\'apertura li trovi già spuntati in «Saldi pregressi», quando crei il piano rate del 2027; lì si possono togliere');

    // Solo il saldo dell'ascensore finito: niente da dire.
    DB::table('saldi')->delete();
    $s->saldo('rossi', '4', 'Sostituzione ascensore', 25000);
    expect(ap3kControllo(ap3kPagina($this, $s), 'saldi_liberi'))->toBeNull();
});

it('le righe oltre le otto (1158): ogni controllo ha `altre`; 10 unità con un buco danno tutte e 10 le righe, perché nessuna pagina le elenca; i controlli con le righe hanno un collegamento all\'elenco', function () {
    $s = ap3kScenario($this, '2027-01-20 10:00:00');
    foreach (range(10, 19) as $n) {
        $s->unitaSeManca((string) $n);
        DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $s->persona('p' . $n)->id, 'immobile_id' => $s->unita[(string) $n]->id,
            'tipologia' => 'proprietario', 'quota' => 100, 'attivo' => true, 'data_inizio' => '2019-01-01', 'data_fine' => '2026-11-30',
            'created_at' => now(), 'updated_at' => now()]);
    }
    Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2024', 'data_inizio' => '2024-01-01', 'data_fine' => '2024-12-31', 'stato' => Esercizio::TERMINATO]);
    Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => Esercizio::TERMINATO]);
    $this->travelTo('2026-01-10 10:00:00');
    $s->pianoOrdinario('Vecchio piano', 'Ordinaria')->pianoOrdinario('Vecchio piano bis', 'Ordinaria');
    $this->travelTo('2027-01-20 10:00:00');
    DB::table('piani_rate')->whereIn('id', [$s->piano('Vecchio piano')->id, $s->piano('Vecchio piano bis')->id])->update(['esercizio_id' => null]);

    $props = ap3kPagina($this, $s);
    $c = $s->c->id;

    expect(collect($props['controlli'])->every(fn ($k) => is_int($k['altre'] ?? null)))->toBeTrue()
        ->and(ap3kControllo($props, 'buchi_titolarita'))->toMatchArray(['frase' => '10 unità hanno giorni senza proprietario fra il 01/12/2026 e oggi', 'altre' => 0,
            'collegamento' => null])
        ->and(ap3kControllo($props, 'buchi_titolarita')['righe'])->toHaveCount(10)
        ->and(ap3kControllo($props, 'anni_terminati'))->toMatchArray(['frase' => 'Il 2024 e il 2025 non sono ancora approvati', 'altre' => 0,
            'collegamento' => ['etichetta' => 'Vedi gli esercizi', 'href' => '/admin/gestionale/' . $c . '/esercizi']])
        ->and(ap3kControllo($props, 'anni_terminati')['righe'])->toHaveCount(2)
        ->and(ap3kControllo($props, 'piani_senza_esercizio'))->toMatchArray(['frase' => '2 piani rate senza esercizio: dagli il loro esercizio prima di aprire il nuovo',
            'altre' => 0, 'collegamento' => ['etichetta' => 'Apri i piani', 'href' => '/admin/gestionale/' . $c . '/esercizi/' . $s->e->id . '/piani-rate']])
        ->and(ap3kControllo($props, 'piani_senza_esercizio')['righe'])->toHaveCount(2);

    // Un piano senza esercizio che l'elenco dei piani del 2026 non mostra (la sua gestione non è nel 2026): nessun collegamento all'elenco.
    $s->gestione('Vecchia');
    DB::table('esercizio_gestione')->where('gestione_id', $s->gestioni['Vecchia']['g']->id)->delete();
    DB::table('piani_rate')->where('id', $s->piano('Vecchio piano bis')->id)->update(['gestione_id' => $s->gestioni['Vecchia']['g']->id]);
    expect(ap3kControllo(ap3kPagina($this, $s), 'piani_senza_esercizio'))->toMatchArray(['collegamento' => null, 'altre' => 0]);
});

/** Via dei Tigli 51 (1186): le ordinarie A, B, C e D, tutte dal 01/01 al 31/12/2026 (la A è «Ordinaria»), e un riscaldamento già finito nel 2025. */
function ap3kTigli($test): Beta51Scenario
{
    $s = ap3kScenario($test);
    foreach (['Scala B', 'Scala C', 'Scala D'] as $nome) {
        $s->gestione($nome);
    }
    $s->gestione('Riscaldamento');
    DB::table('gestioni')->where('id', $s->gestioni['Riscaldamento']['g']->id)->update(['data_inizio' => '2024-10-01', 'data_fine' => '2025-09-30']);

    return $s;
}

it('1186: Via dei Tigli 51, le ordinarie B, C e D che finiscono il 31/12/2026 sono «Da scegliere», non spuntate, con la frase; il riscaldamento 2024/25 resta «Finita»', function () {
    $s = ap3kTigli($this);

    $p = ap3kPagina($this, $s);
    $gestioni = collect($p['proposta']['gestioni'])->keyBy('nome');

    expect($gestioni['Ordinaria'])->toMatchArray(['sempre' => true, 'spuntata' => true, 'badge' => 'Sempre'])
        ->and($gestioni['Scala B'])->toMatchArray(['sempre' => false, 'spuntata' => false, 'badge' => 'Da scegliere', 'motivo' => 'Finisce il 31/12/2026, con l\'esercizio: spuntala se continua nel nuovo'])
        ->and($gestioni['Scala C'])->toMatchArray(['spuntata' => false, 'badge' => 'Da scegliere'])
        ->and($gestioni['Scala D'])->toMatchArray(['spuntata' => false, 'badge' => 'Da scegliere'])
        ->and($gestioni['Riscaldamento'])->toMatchArray(['spuntata' => false, 'badge' => 'Finita', 'motivo' => 'È finita il 30/09/2025']);

    $c = ap3kControllo($p, 'ordinarie_che_finiscono');
    expect($c)->not->toBeNull()
        ->and($c['livello'])->toBe('da_guardare')
        ->and($c['frase'])->toBe('3 ordinarie finiscono con il 2026, «Scala B», «Scala C» e «Scala D»: scegli quali continuano nel 2027');
});

it('1186: senza altre ordinarie che finiscono con l\'anno (un riscaldamento già finito, o che continua) il controllo non c\'è', function () {
    $s = ap3kScenario($this);
    $s->gestione('Riscaldamento');
    DB::table('gestioni')->where('id', $s->gestioni['Riscaldamento']['g']->id)->update(['data_inizio' => '2024-10-01', 'data_fine' => '2025-09-30']);
    expect(ap3kControllo(ap3kPagina($this, $s), 'ordinarie_che_finiscono'))->toBeNull();

    DB::table('gestioni')->where('id', $s->gestioni['Riscaldamento']['g']->id)->update(['data_inizio' => '2026-10-01', 'data_fine' => '2027-09-30']);
    expect(ap3kControllo(ap3kPagina($this, $s), 'ordinarie_che_finiscono'))->toBeNull();
});

it('1186: il clic con la B e la C spuntate le aggancia al 2027 senza periodo (tutto l\'esercizio); la D no, e il controllo non ferma l\'apertura', function () {
    $s = ap3kTigli($this);
    $id = fn (string $nome) => (int) $s->gestioni[$nome]['g']->id;

    $this->actingAs($s->admin)->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), ['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31',
        'preventivo' => 'importi', 'gestioni' => [$id('Scala B'), $id('Scala C')]])->assertSessionHasNoErrors();

    $nuovo = Esercizio::where('condominio_id', $s->c->id)->where('stato', Esercizio::IN_CORSO)->first();
    expect($nuovo)->not->toBeNull();
    foreach (['Scala B', 'Scala C'] as $nome) {
        $pivot = DB::table('esercizio_gestione')->where('esercizio_id', $nuovo->id)->where('gestione_id', $id($nome))->first();
        expect($pivot, $nome)->not->toBeNull()
            ->and([(bool) $pivot->attiva, $pivot->data_inizio, $pivot->data_fine], $nome)->toBe([true, null, null]);
    }
    foreach (['Scala D', 'Riscaldamento'] as $nome) {
        expect(DB::table('esercizio_gestione')->where('esercizio_id', $nuovo->id)->where('gestione_id', $id($nome))->exists(), $nome)->toBeFalse();
    }
});
