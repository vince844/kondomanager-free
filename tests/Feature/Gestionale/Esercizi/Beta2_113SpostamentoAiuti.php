<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Gli aiutanti delle prove sullo spostamento al nuovo esercizio (decisione 1126): il condominio, le registrazioni, le fatture, le deleghe e le letture.
 *
 * Non è un test: il nome non finisce in `Test.php` e Pest non lo raccoglie. Lo caricano con `require_once` i file `Beta2_113Spostamento*Test.php`, così ognuno
 * passa anche lanciato da solo.
 */

use App\Models\Esercizio;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta2_113ControlliInFrasi.php';

require_once __DIR__ . '/../Beta51PianoRateScenario.php';

/** Il condominio: il 2026 in corso con l'ordinaria e l'«Ascensore» (straordinaria); oggi il 20/02/2027. */
function spocScenario($test): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')
        ->gestione('Ordinaria')->gestione('Ascensore', 'straordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100]);
    $test->travelTo('2027-02-20 10:00:00');

    return $s;
}

/** I conti della prova: un costo e un debito (le righe di una registrazione). */
function spocConti(Beta51Scenario $s): array
{
    $adesso = now()->format('Y-m-d H:i:s');
    $conti = [];
    foreach (['SPOC-C' => ['Costi', 'costo', 'costi'], 'SPOC-D' => ['Debiti', 'passivo', 'debiti']] as $codice => [$nome, $tipo, $categoria]) {
        $conti[$codice] = DB::table('conti_contabili')->where('condominio_id', $s->c->id)->where('codice', $codice)->value('id')
            ?? DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'codice' => $codice, 'nome' => $nome, 'tipo' => $tipo, 'categoria' => $categoria,
                'created_at' => $adesso, 'updated_at' => $adesso]);
    }

    return $conti;
}

/** Una registrazione scritta nell'esercizio con la data, l'importo e il tipo: dare sui costi, avere sui debiti. Restituisce l'id. */
function spocScrittura(Beta51Scenario $s, int $esercizio, string $giorno, int $importo, string $tipo = 'altro', string $gestione = 'Ordinaria', ?int $padre = null,
    string $causale = 'Registrazione'): int
{
    static $n = 0;
    $adesso = now()->format('Y-m-d H:i:s');
    $conti = spocConti($s);
    $id = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s->c->id, 'gestione_id' => $s->gestioni[$gestione]['g']->id, 'esercizio_id' => $esercizio,
        'data_registrazione' => $giorno, 'data_competenza' => $giorno, 'numero_protocollo' => 'SPOC-' . (++$n), 'causale' => $causale, 'tipo_movimento' => $tipo,
        'scrittura_padre_id' => $padre, 'stato' => 'registrata', 'created_at' => $adesso, 'updated_at' => $adesso]);
    DB::table('righe_scritture')->insert([
        ['scrittura_id' => $id, 'conto_contabile_id' => $conti['SPOC-C'], 'tipo_riga' => 'dare', 'importo' => $importo, 'created_at' => $adesso, 'updated_at' => $adesso],
        ['scrittura_id' => $id, 'conto_contabile_id' => $conti['SPOC-D'], 'tipo_riga' => 'avere', 'importo' => $importo, 'created_at' => $adesso, 'updated_at' => $adesso],
    ]);

    return $id;
}

/** Una fattura legata alla sua scrittura di competenza (e, se si dà, a quella del pagamento). Restituisce l'id della fattura. */
function spocFattura(Beta51Scenario $s, int $esercizio, string $giorno, int $importo, array $competenze, ?int $gestione = null, array $pagamenti = [], array $campi = []): int
{
    static $n = 0;
    $adesso = now()->format('Y-m-d H:i:s');
    $fornitore = DB::table('fornitori')->where('ragione_sociale', 'Ditta Prova')->value('id')
        ?? DB::table('fornitori')->insertGetId(['ragione_sociale' => 'Ditta Prova', 'soggetto_ritenuta' => false, 'modalita_pagamento_default' => 'bonifico',
            'created_at' => $adesso, 'updated_at' => $adesso]);
    $id = DB::table('fatture_passive')->insertGetId(array_merge(['condominio_id' => $s->c->id, 'esercizio_id' => $esercizio, 'fornitore_id' => $fornitore, 'gestione_id' => $gestione,
        'tipo_documento' => 'fattura', 'numero_documento' => 'FT-SPOC-' . (++$n), 'data_documento' => $giorno, 'data_scadenza' => $giorno, 'importo_imponibile' => $importo,
        'importo_iva' => 0, 'netto_a_pagare' => $importo, 'totale_documento' => $importo, 'stato_approvazione' => 'approvata', 'stato_pagamento' => 'aperta',
        'created_at' => $adesso, 'updated_at' => $adesso], $campi));
    foreach ($competenze as $scrittura) {
        DB::table('fattura_scrittura')->insert(['fattura_passiva_id' => $id, 'scrittura_contabile_id' => $scrittura, 'importo_allocato' => $importo, 'tipo' => 'competenza',
            'created_at' => $adesso, 'updated_at' => $adesso]);
    }
    foreach ($pagamenti as $scrittura) {
        DB::table('fattura_scrittura')->insert(['fattura_passiva_id' => $id, 'scrittura_contabile_id' => $scrittura, 'importo_allocato' => $importo, 'tipo' => 'pagamento',
            'created_at' => $adesso, 'updated_at' => $adesso]);
    }

    return $id;
}

/** Una delega F24 versata, con la scrittura del versamento. Restituisce l'id della delega. */
function spocDelega(Beta51Scenario $s, int $esercizio, string $giorno, ?int $scrittura, ?int $padre = null): int
{
    static $n = 0;
    $adesso = now()->format('Y-m-d H:i:s');

    return DB::table('deleghe_f24')->insertGetId(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'condominio_id' => $s->c->id, 'esercizio_id' => $esercizio,
        'scrittura_contabile_id' => $scrittura, 'delega_padre_id' => $padre, 'stato' => 'versata', 'plafond' => 'ritenute', 'protocollo' => 'F24-SPOC-' . (++$n),
        'data_scadenza' => $giorno, 'data_versamento' => $giorno, 'created_at' => $adesso, 'updated_at' => $adesso]);
}

/** Il caso di Via Bianchi in piccolo, con gli id di ciò che passa e di ciò che resta. */
function spocViaBianchi(Beta51Scenario $s): array
{
    $e = (int) $s->e->id;
    $d = ['spesa_2026' => spocScrittura($s, $e, '2026-06-10', 10000, 'fattura_acquisto', causale: 'Spesa del 2026')];

    // Passano: l'incasso del 15/01/2027, la fattura del 20/01/2027 con il pagamento del 05/02/2027, l'F24 versato il 16/02/2027.
    $d['incasso'] = spocScrittura($s, $e, '2027-01-15', 30000, 'incasso_rata', causale: 'Incasso della rata');
    $d['fattura_scrittura'] = spocScrittura($s, $e, '2027-01-20', 50000, 'fattura_acquisto', causale: 'Fattura di gennaio');
    $d['pagamento'] = spocScrittura($s, $e, '2027-02-05', 50000, 'pagamento_fornitore', causale: 'Pagamento della fattura');
    $d['fattura'] = spocFattura($s, $e, '2027-01-20', 50000, [$d['fattura_scrittura']], pagamenti: [$d['pagamento']]);
    $d['f24_scrittura'] = spocScrittura($s, $e, '2027-02-16', 4000, 'pagamento_f24', causale: 'Versamento F24');
    $d['delega'] = spocDelega($s, $e, '2027-02-16', $d['f24_scrittura']);

    // Restano: lo storno del 12/01/2027 di un incasso del 20/12/2026 (date miste), e la fattura di gennaio con il costo maturato a dicembre.
    $d['incasso_dicembre'] = spocScrittura($s, $e, '2026-12-20', 10000, 'incasso_rata', causale: 'Incasso di dicembre');
    $d['storno'] = spocScrittura($s, $e, '2027-01-12', 10000, 'rettifica', padre: $d['incasso_dicembre'], causale: 'Storno dell\'incasso di dicembre');
    // La scrittura di una fattura ha la data del documento: il costo maturato a dicembre sta nella competenza della fattura (1103).
    $d['costo_dicembre'] = spocScrittura($s, $e, '2027-01-20', 7000, 'fattura_acquisto', causale: 'Costo maturato a dicembre');
    $d['fattura_dicembre'] = spocFattura($s, $e, '2027-01-20', 7000, [$d['costo_dicembre']], campi: ['competenza_dal' => '2026-12-01', 'competenza_al' => '2026-12-31']);

    return $d;
}

/** Il clic come lo manda la pagina: le gestioni spuntate, i piani rate che passano (di partenza tutti quelli dell'uscente; `false` = il campo non parte) e la scelta del preventivo. */
function spocClic($test, Beta51Scenario $s, array $gestioni = [], array|false|null $piani = null, string $preventivo = 'importi')
{
    // La pagina manda sempre i piani che passano: di partenza tutti quelli dell'uscente. Con `false` il campo manca, come in una richiesta vecchia.
    if ($piani === null) {
        $piani = DB::table('piani_rate')->where('condominio_id', $s->c->id)->where('esercizio_id', $s->e->id)->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    return $test->actingAs($s->admin)->from('/admin/gestionale/' . $s->c->id . '/esercizi/apertura')
        ->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), ['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31',
            'gestioni' => $gestioni, 'preventivo' => $preventivo, 'ritorno' => null] + ($piani === false ? [] : ['piani' => $piani]));
}

/** L'esercizio di ogni scrittura data, per id. */
function spocDove(array $ids): array
{
    return DB::table('scritture_contabili')->whereIn('id', $ids)->orderBy('id')->pluck('esercizio_id', 'id')->map(fn ($e) => (int) $e)->all();
}

function spocNuovo(Beta51Scenario $s): Esercizio
{
    return Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->firstOrFail();
}

function spocPagina($test, Beta51Scenario $s): array
{
    return $test->actingAs($s->admin)->get(route('admin.gestionale.esercizi.apertura', [$s->c]))->assertOk()->viewData('page')['props'];
}

function spocControllo(array $props, string $chiave): ?array
{
    return controlloInFrasi(collect($props['controlli'])->firstWhere('chiave', $chiave));
}
