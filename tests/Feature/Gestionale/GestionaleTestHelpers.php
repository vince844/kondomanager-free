<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Helper condivisi per i test del modulo Gestionale.
 *
 * Incluso da:
 *   - tests/Feature/Gestionale/FatturaPassivaServiceTest.php
 *   - tests/Feature/Gestionale/PagamentoFornitoreServiceTest.php
 *
 * NON contiene nessun it() o test — solo funzioni di supporto.
 */

use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\FatturaPassiva;
use App\Services\Gestionale\FatturaPassivaService;
use App\Enums\MetodoPagamento;
use App\Enums\TipoAllocazioneFattura;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/**
 * Attacca una gestione a un esercizio, come fa il prodotto.
 *
 * ⚠️ **Serve ogni volta che un test crea un esercizio e un piano (conti o rate) separatamente.**
 * `PianoConto::factory()` si crea una gestione per conto suo, e quella gestione non finisce in
 * nessun esercizio: è uno stato che l'applicazione non sa produrre — una gestione nasce sempre
 * dentro un esercizio (`GestioneController@store`, `CondominioService`) — ma che le factory
 * producono senza dirlo.
 *
 * Finché nessuno leggeva `esercizio_gestione` non si vedeva. Dalla beta.66 lo scoping delle rotte
 * annidate risolve `{pianoConto}` e `{pianoRate}` *attraverso* quel pivot, quindi un contesto
 * senza legame fa rispondere **404 a richieste legittime** — e il test fallisce per una ragione
 * che non è quella che voleva provare.
 */
function legaAEsercizio(\App\Models\Esercizio $esercizio, int $gestioneId): void
{
    DB::table('esercizio_gestione')->insertOrIgnore([
        'esercizio_id' => $esercizio->id,
        'gestione_id'  => $gestioneId,
        'attiva'       => true,
        'created_at'   => now(),
        'updated_at'   => now(),
    ]);
}

/**
 * Il 2027 in corso, legato alla gestione, e l'esercizio di prima nello stato dato: dalla 1.13.0-beta.2 una data del 2027 chiede il suo esercizio
 * (decisione 1095), e due esercizi in corso non stanno insieme (decisione 1093).
 */
function apriIl2027(int $condominioId, int $gestioneId, int $esercizioPrimaId, string $statoPrima = 'terminato'): \App\Models\Esercizio
{
    DB::table('esercizi')->where('id', $esercizioPrimaId)->update(['stato' => $statoPrima]);
    $e = \App\Models\Esercizio::factory()->create(['condominio_id' => $condominioId, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01',
        'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    legaAEsercizio($e, $gestioneId);

    return $e;
}

function setupContabile(): array
{
    // Disabilita listener che dipendono da tabelle non rilevanti per questi test
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);

    $condominio = \App\Models\Condominio::factory()->create();

    $esercizioId = DB::table('esercizi')->insertGetId([
        'condominio_id' => $condominio->id,
        'nome'          => 'Esercizio 2026',
        'stato'         => 'aperto',
        'data_inizio'   => '2026-01-01',
        'data_fine'     => '2026-12-31',
        'created_at'    => now(),
        'updated_at'    => now(),
    ]);

    $gestioneId = DB::table('gestioni')->insertGetId([
        'condominio_id' => $condominio->id,
        'nome'          => 'Gestione Ordinaria',
        'tipo'          => 'ordinaria',
        'attiva'        => true,
        'created_at'    => now(),
        'updated_at'    => now(),
    ]);

    // ⚠️ **La gestione va attaccata all'esercizio, e non è un dettaglio del test.**
    // Nel prodotto una gestione nasce sempre *dentro* un esercizio: `GestioneController@store` la
    // attacca appena creata e `CondominioService` fa lo stesso alla creazione del condominio. Non
    // esiste nessuna strada che produca una gestione staccata — verificato il 22/08/2026 sui dati
    // reali: 0 gestioni orfane su 8.
    //
    // Finché nessuno leggeva il pivot, ometterlo qui non si vedeva. Dalla beta.66 lo scoping delle
    // rotte annidate risolve `{pianoConto}` e `{pianoRate}` *attraverso* questo legame, quindi un
    // contesto senza pivot fa rispondere 404 a richieste che nel prodotto sono legittime.
    DB::table('esercizio_gestione')->insert([
        'esercizio_id' => $esercizioId,
        'gestione_id'  => $gestioneId,
        'attiva'       => true,
        'created_at'   => now(),
        'updated_at'   => now(),
    ]);

    $fornitoreId = DB::table('fornitori')->insertGetId([
        'ragione_sociale'            => 'Fornitore Test Srl',
        'soggetto_ritenuta'          => false,
        // ⚠️ **La posizione si dichiara, non si lascia in bianco** (Coda 116, 04/09/2026).
        // Dal 04/09 registrare una fattura di un fornitore su cui nessuno si è mai pronunciato
        // chiede una risposta: `soggetto_ritenuta = false` da solo non dice «non soggetto»,
        // dice «nessuno ha guardato», e sono due cose diverse. Qui il fornitore è uno sfondo,
        // non il soggetto della prova: la posizione è decisa, ed è «non soggetto».
        'ritenuta_decisa_il'         => now(),
        'perc_imponibile_ritenuta'   => 100,
        'perc_ritenuta'              => 4,
        'giorni_scadenza'            => 30,
        'modalita_pagamento_default' => 'bonifico',
        'created_at'                 => now(),
        'updated_at'                 => now(),
    ]);

    foreach (['debiti_fornitori','crediti_condomini','debiti_erario_ritenute','passate_gestioni','sopravvenienze_passive'] as $ruolo) {
        DB::table('conti_contabili')->insert([
            'condominio_id' => $condominio->id,
            'ruolo'         => $ruolo,
            'codice'        => strtoupper($ruolo),
            'nome'          => ucfirst(str_replace('_', ' ', $ruolo)),
            'tipo'          => 'passivo',
            'categoria'     => 'debiti',
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);
    }

    $contoFondoId = DB::table('conti_contabili')->insertGetId([
        'condominio_id' => $condominio->id,
        'ruolo'         => 'fondo_riserva',
        'codice'        => 'FONDO',
        'nome'          => 'Fondo Riserva',
        'tipo'          => 'passivo',
        'categoria'     => 'fondi',
        'created_at'    => now(),
        'updated_at'    => now(),
    ]);

    $contoContabileId = DB::table('conti_contabili')->insertGetId([
        'condominio_id' => $condominio->id,
        'ruolo'         => null,
        'codice'        => 'COSTO-TEST',
        'nome'          => 'Conto Costo Test',
        'tipo'          => 'attivo',
        'categoria'     => 'crediti',
        'created_at'    => now(),
        'updated_at'    => now(),
    ]);

    $pianoContoId = DB::table('piani_conti')->insertGetId([
        'gestione_id'   => $gestioneId,
        'condominio_id' => $condominio->id,
        'nome'          => 'Piano dei Conti Test',
        'created_at'    => now(),
        'updated_at'    => now(),
    ]);

    $capitoloId = DB::table('conti')->insertGetId([
        'piano_conto_id'     => $pianoContoId,
        'conto_contabile_id' => $contoContabileId,
        'nome'               => 'Manutenzione Test',
        'tipo'               => 'spesa',
        'importo'            => 500000,
        'is_tecnico'         => false,
        'created_at'         => now(),
        'updated_at'         => now(),
    ]);

    $immobileId = DB::table('immobili')->insertGetId([
        'condominio_id'   => $condominio->id,
        'interno'         => '1',
        'nome'            => 'Appartamento Test',
        'descrizione'     => '',
        // `immobili.codice_immobile` è UNIQUE a livello globale, non per condominio:
        // con un valore fisso, chiamare setupContabile() due volte nello stesso test
        // esplodeva, rendendo impossibile scrivere test multi-condominio (per esempio
        // le verifiche di scoping, che in un'app multi-tenant sono proprio quelle che
        // servono di più). Lo leghiamo al condominio, che è già univoco.
        'codice_immobile' => 'APP-TEST-'.$condominio->id,
        'attivo'          => true,
        'created_at'      => now(),
        'updated_at'      => now(),
    ]);

    $esercizio = \App\Models\Esercizio::find($esercizioId);
    $gestione  = \App\Models\Gestione::find($gestioneId);

    return [
        $condominio,
        $esercizio,
        $gestione,
        \App\Models\Fornitore::find($fornitoreId),
        Conto::find($capitoloId),
        ContoContabile::find($contoFondoId),
        $immobileId,
    ];
}

function assertQuadraturaPerfetta(int $scritturaId): void
{
    $dare  = DB::table('righe_scritture')->where('scrittura_id', $scritturaId)->where('tipo_riga', 'dare')->sum('importo');
    $avere = DB::table('righe_scritture')->where('scrittura_id', $scritturaId)->where('tipo_riga', 'avere')->sum('importo');

    expect((int) $dare)->toBeGreaterThan(0, 'Nessun movimento DARE')
        ->and((int) $avere)->toBeGreaterThan(0, 'Nessun movimento AVERE')
        ->and((int) $dare)->toEqual((int) $avere, "Sbilancio! DARE: $dare | AVERE: $avere");
}

function datiBase(array $ctx, array $extra = []): array
{
    [$condominio, $esercizio, $gestione, $fornitore] = $ctx;
    return array_merge([
        'fornitore_id'       => $fornitore->id,
        'esercizio_id'       => $esercizio->id,
        'gestione_id'        => $gestione->id,
        'tipo_documento'     => 'fattura',
        'numero_documento'   => 'FT-' . uniqid(),
        'data_documento'     => now()->format('Y-m-d'),
        'data_scadenza'      => now()->addDays(30)->format('Y-m-d'),
        'modalita_pagamento' => 'bonifico',
        'dati_extra'         => ['fiscal' => [], 'competenza' => null, 'override_budget' => null],
    ], $extra);
}if (!function_exists("setupPagamentiHttp")) { function setupPagamentiHttp(): array
{
    [$condominio, $esercizio, $gestione, $fornitore, $capitolo] = setupContabile();

    $contoCorrenteId = DB::table('conti_contabili')->insertGetId([
        'condominio_id' => $condominio->id,
        'ruolo'         => 'conto_bancario',
        'codice'        => 'BANCA-TEST',
        'nome'          => 'Conto Corrente Test',
        'tipo'          => 'attivo',
        'categoria'     => 'crediti',
        'created_at'    => now(),
        'updated_at'    => now(),
    ]);

    DB::table('casse')->insertGetId([
        'condominio_id'      => $condominio->id,
        'conto_contabile_id' => $contoCorrenteId,
        'nome'               => 'Conto Corrente Test',
        'created_at'         => now(),
        'updated_at'         => now(),
    ]);

    DB::table('conti_contabili')->insert([
        'condominio_id' => $condominio->id,
        'ruolo'         => 'spese_bancarie',
        'codice'        => 'SPESE-BANC',
        'nome'          => 'Spese Bancarie',
        'tipo'          => 'attivo',
        'categoria'     => 'crediti',
        'created_at'    => now(),
        'updated_at'    => now(),
    ]);

    return [$condominio, $esercizio, $gestione, $fornitore, $contoCorrenteId, $capitolo];
}
}
if (!function_exists("registraFatturaServiceTest")) { function registraFatturaServiceTest(array $ctx, array $override = []): FatturaPassiva
{
    [$condominio, $esercizio, $gestione, $fornitore, , $capitolo] = $ctx;

    return (new FatturaPassivaService())->registraFattura(
        array_merge(
            datiBase([$condominio, $esercizio, $gestione, $fornitore], [
                'righe' => [[
                    'descrizione'        => 'Servizio Test',
                    'importo_imponibile' => 1000,
                    'aliquota_iva'       => 22,
                    'conto_id'           => $capitolo->id,
                    'is_sopravvenienza'  => false,
                ]],
            ]),
            $override
        ),
        $condominio->id
    );
}
}

/**
 * Costruisce l'array input per PagamentoFornitoreService::registraPagamento().
 * Imposta allow_overdraft=true per default nei test (non stiamo testando la capienza).
 * Imposta iban_confermato_manualmente=true per bypassare la sentinella IBAN.
 * Imposta conferma_duplicato_verificato=true per bypassare il check duplicati.
 */
function datiPagamento(array $ctx, FatturaPassiva $fattura, array $extra = []): array
{
    [$condominio, $esercizio, , $fornitore, $contoCorrenteId] = $ctx;

    return array_merge([
        'fornitore_id'                  => $fornitore->id,
        'condominio_id'                 => $condominio->id,
        'esercizio_id'                  => $esercizio->id,
        'conto_corrente_id'             => $contoCorrenteId,
        'data_pagamento'                => now()->format('Y-m-d'),
        'metodo_pagamento'              => MetodoPagamento::BONIFICO->value,
        'iban_beneficiario'             => 'IT60X0542811101000000123456',
        'importo_commissioni_cents'     => 0,
        'bonifico_parlante'             => false,
        'allow_overdraft'               => true,
        'iban_confermato_manualmente'   => true,
        'conferma_duplicato_verificato' => true,
        'allocazioni'                   => [[
            'fattura_id'             => $fattura->id,
            'tipo'                   => TipoAllocazioneFattura::PAGAMENTO->value,
            'importo_allocato_cents' => $fattura->netto_a_pagare,
        ]],
    ], $extra);
}

if (!function_exists("setupPagamentiService")) { function setupPagamentiService(): array
{
    Event::fake([
        \App\Events\Gestionale\FatturaRegistrata::class,
        \App\Events\Gestionale\PagamentoRegistrato::class,
        \App\Events\Gestionale\PagamentoStornato::class,
    ]);

    [$condominio, $esercizio, $gestione, $fornitore, $capitolo] = setupContabile();

    // Conto corrente bancario
    // NOTA SQLite: 'attivo'/'crediti' invece di 'attivo'/'liquidita' e 'costo'/'costi'
    // perché il CHECK constraint SQLite include solo i valori dell'ENUM originale.
    // Il service trova il conto via ruolo, non via tipo/categoria.
    $contoCorrenteId = DB::table('conti_contabili')->insertGetId([
        'condominio_id' => $condominio->id,
        'ruolo'         => 'conto_bancario',
        'codice'        => 'BANCA-TEST',
        'nome'          => 'Conto Corrente Test',
        'tipo'          => 'attivo',
        'categoria'     => 'crediti',
        'created_at'    => now(),
        'updated_at'    => now(),
    ]);

    // Cassa collegata al conto — necessaria per cassa_id nelle righe scritture
    DB::table('casse')->insertGetId([
        'condominio_id'      => $condominio->id,
        'conto_contabile_id' => $contoCorrenteId,
        'nome'               => 'Conto Corrente Test',
        'created_at'         => now(),
        'updated_at'         => now(),
    ]);

    // Conto spese bancarie — 'attivo'/'crediti' per compatibilità CHECK constraint SQLite
    DB::table('conti_contabili')->insert([
        'condominio_id' => $condominio->id,
        'ruolo'         => 'spese_bancarie',
        'codice'        => 'SPESE-BANC',
        'nome'          => 'Spese Bancarie',
        'tipo'          => 'attivo',
        'categoria'     => 'crediti',
        'created_at'    => now(),
        'updated_at'    => now(),
    ]);

    return [$condominio, $esercizio, $gestione, $fornitore, $contoCorrenteId, $capitolo];
}
}

if (! function_exists('aGiornaleNeiTest')) {
    /**
     * Porta a giornale le quote delle rate date — o di tutte le rate «emesse» del piano — con una scrittura di emissione.
     * Dalla 1.11.0-beta.42 (decisione 34) una rata è emessa solo se è a giornale: lo stato «emessa» da solo non basta, e un
     * test che costruisce a mano una rata emessa costruisce anche la scrittura, come fa l'emissione vera.
     *
     * @param list<int>|null $rataIds
     */
    function aGiornaleNeiTest(int $pianoId, ?array $rataIds = null): int
    {
        static $n = 0;
        $n++;
        $piano = \Illuminate\Support\Facades\DB::table('piani_rate')->find($pianoId);
        $esercizioId = $piano->esercizio_id
            ?? \Illuminate\Support\Facades\DB::table('esercizi')->where('condominio_id', $piano->condominio_id)->orderByDesc('data_inizio')->value('id');
        $rataIds ??= \Illuminate\Support\Facades\DB::table('rate')->where('piano_rate_id', $pianoId)->where('stato', 'emessa')->pluck('id')->all();
        $scritturaId = \Illuminate\Support\Facades\DB::table('scritture_contabili')->insertGetId([
            'condominio_id' => $piano->condominio_id, 'esercizio_id' => $esercizioId, 'gestione_id' => $piano->gestione_id,
            'data_registrazione' => now(), 'data_competenza' => now(), 'numero_protocollo' => "TEST-AG-{$pianoId}-{$n}",
            'causale' => 'Emissione', 'tipo_movimento' => 'emissione_rata', 'stato' => 'registrata', 'created_at' => now(), 'updated_at' => now(),
        ]);
        \Illuminate\Support\Facades\DB::table('rate_quote')->whereIn('rata_id', $rataIds)->whereNull('scrittura_contabile_id')->update(['scrittura_contabile_id' => $scritturaId]);

        return $scritturaId;
    }
}
