<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 2, punto B5 (decisione 1122): il preventivo dell'anno terminato è una fotografia, letta da una funzione sola.
 *
 * Il caso Pulizie: il preventivo 2026 della voce è € 1.230,00, con il piano 2026 emesso. Si apre il 2027 e si fotografano gli importi del 2026; dalla
 * pagina del 2027 la voce sale a € 1.300,00 (il piano 2026 emesso non lo blocca più), e il 2026 resta € 1.230,00 per chi lo legge: il riepilogo per
 * competenza, il piano dei conti, il piano rate, la copertura, le versioni del preventivo. Una fattura del 2026 da € 1.250,00 dice € 20,00 di sforo
 * sul 2026; con la rata integrativa la fotografia sale a € 1.250,00, e lo storno la riporta a € 1.230,00 senza toccare il 2027.
 */

use App\Models\Esercizio;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestionale\PianoRate;
use App\Services\Gestionale\BudgetCoverageService;
use App\Services\Gestionale\ImportoDellaVoce;
use App\Services\Gestionale\RiepilogoPerCompetenza;
use App\Services\PianoRateQuoteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

/** Pulizie a € 1.230,00, il preventivo 2026 emesso per intero; poi il 2026 terminato, il 2027 in corso e, se si chiede, la fotografia. */
function b2fpScenario($test, bool $fotografa = true): array
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100]);
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05');
    // La riga della voce nel piano senza cifra («lascia vuoto»): il piano chiede l'importo della voce, e la voce è tenuta dal piano emesso.
    PianoRate::where('nome', 'Preventivo 2026')->where('condominio_id', $s->c->id)->firstOrFail()->capitoli()->attach($s->voci['Pulizie']['conto']->id, ['importo' => null, 'note' => null]);
    $s->genera('Preventivo 2026');
    $test->travelTo('2026-12-10 10:00:00');
    $s->emetti('Preventivo 2026', '2026-12-31')->assertSessionHasNoErrors();
    $e2027 = apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, 'terminato');
    if ($fotografa) {
        $test->travel(1)->seconds(); // il clic dell'apertura viene dopo la nascita dell'anno
        expect(ImportoDellaVoce::fotografa($s->e->fresh(), $e2027))->toBe(1);
    }
    $test->travelTo('2027-01-20 10:00:00');

    return [$s, $e2027];
}

/** «Salva» della voce Pulizie dalla pagina del piano dei conti dell'esercizio dato, con l'importo in euro come lo scrive il modale. */
function b2fpSalvaVoce($test, Beta51Scenario $s, Esercizio $esercizio, string $importo)
{
    $voce = $s->voci['Pulizie']['conto'];

    return $test->actingAs($s->admin)->from('/piano-dei-conti')->put(route('admin.gestionale.esercizi.piani-conti.conti.update', [$s->c, $esercizio, $s->gestioni['Ordinaria']['pc'], $voce]), [
        'nome' => 'Pulizie', 'codice' => '', 'default_fornitore_id' => null, 'tipo_spesa' => 'standard', 'tipo' => 'spesa', 'importo' => $importo, 'descrizione' => '',
        'note' => '', 'parent_id' => null, 'tabella_millesimale_id' => $s->tabelle['Proprietà']->id, 'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0,
        'percentuale_usufruttuario' => 0, 'isCapitolo' => false, 'isSottoConto' => false, 'richiedeGiaVersato' => false, 'confermaConversioneCapitolo' => false,
    ]);
}

function b2fpVoce(Beta51Scenario $s): int
{
    return (int) $s->voci['Pulizie']['conto']->id;
}

/** Il totale del piano dei conti come lo mostra la pagina dell'esercizio. */
function b2fpTotaleDellaPagina($test, Beta51Scenario $s, Esercizio $esercizio): int
{
    return (int) $test->actingAs($s->admin)->get(route('admin.gestionale.esercizi.piani-conti.show', [$s->c, $esercizio, $s->gestioni['Ordinaria']['pc']]))
        ->assertOk()->viewData('page')['props']['pianoConti']['importo_totale'];
}

it('1122 — Pulizie: dalla pagina del 2027 la voce sale a € 1.300,00 con il piano 2026 emesso, e il 2026 legge ancora € 1.230,00', function () {
    [$s, $e2027] = b2fpScenario($this);

    b2fpSalvaVoce($this, $s, $e2027, '1.300,00')->assertSessionHasNoErrors();

    $piano2026 = PianoRate::where('condominio_id', $s->c->id)->where('nome', 'Preventivo 2026')->firstOrFail();
    expect((int) DB::table('conti')->where('id', b2fpVoce($s))->value('importo'))->toBe(130000)
        ->and(ImportoDellaVoce::nellEsercizio(b2fpVoce($s), $s->e))->toBe(123000)
        ->and(ImportoDellaVoce::nellEsercizio(b2fpVoce($s), $e2027))->toBe(130000)
        // Il piano dei conti, pagina per pagina.
        ->and(b2fpTotaleDellaPagina($this, $s, $s->e->fresh()))->toBe(123000)
        ->and(b2fpTotaleDellaPagina($this, $s, $e2027))->toBe(130000)
        // Il piano rate del 2026 chiede ancora il suo preventivo, ed è allineato.
        ->and(app(PianoRateQuoteService::class)->totaleAttesoCents($piano2026->fresh()))->toBe(123000)
        ->and(app(PianoRateQuoteService::class)->statoAllineamento($piano2026->fresh()))->toBe(PianoRateQuoteService::ALLINEATO);

    // Il riepilogo per competenza del 2026: il preventivo c'è (conservato), ed è quello del 2026.
    $riepilogo = app(RiepilogoPerCompetenza::class)->perEsercizio($s->c, $s->e->fresh(), '2027-01-20');
    $riga = collect(data_get($riepilogo, 'blocchi', []))->flatMap(fn ($g) => $g['spese'] ?? [])->firstWhere('voce_id', b2fpVoce($s));
    expect($riga['preventivo'] ?? null)->toBe(123000)->and($riga['preventivo_stato'] ?? null)->toBe('conservato');

    // La copertura con gli importi del 2026 e del 2027.
    $copertura = fn (Esercizio $e) => collect(app(BudgetCoverageService::class)->analyze($s->gestioni['Ordinaria']['g']->fresh(), [], [], null, (int) $e->id)['items'])
        ->firstWhere('id', b2fpVoce($s))['budget_teorico'];
    expect($copertura($s->e))->toBe(123000)->and($copertura($e2027))->toBe(130000);

    // Le versioni del preventivo leggono l'importo dell'esercizio della versione.
    $cifre = fn (?int $esercizioId) => (fn () => $this->cifre($s->gestioni['Ordinaria']['g']->fresh(), null, $esercizioId))
        ->call(app(\App\Services\Assemblee\Convocazione\VersioniDelPreventivo::class));
    expect($cifre((int) $s->e->id)['totale'])->toBe(123000)->and($cifre((int) $e2027->id)['totale'])->toBe(130000);
});

it('1122 — il blocco elastico conta solo i piani dell\'in corso: il 2027 scende a € 1.000,00, sotto i € 1.230,00 che il piano 2026 chiede', function () {
    [$s, $e2027] = b2fpScenario($this);

    b2fpSalvaVoce($this, $s, $e2027, '1.000,00')->assertSessionHasNoErrors();

    expect((int) DB::table('conti')->where('id', b2fpVoce($s))->value('importo'))->toBe(100000)
        ->and(ImportoDellaVoce::nellEsercizio(b2fpVoce($s), $s->e))->toBe(123000);
});

it('1122 — senza la fotografia (i dati di prima) il piano 2026 emesso blocca ancora l\'importo della voce', function () {
    [$s, $e2027] = b2fpScenario($this, fotografa: false);

    b2fpSalvaVoce($this, $s, $e2027, '1.300,00')->assertSessionHasErrors('importo');

    expect((int) DB::table('conti')->where('id', b2fpVoce($s))->value('importo'))->toBe(123000)
        ->and(ImportoDellaVoce::nellEsercizio(b2fpVoce($s), $s->e))->toBe(123000);
});

it('1122 — la fattura del 2026 da € 1.250,00: € 20,00 di sforo sul 2026; la rata integrativa alza la fotografia a € 1.250,00, lo storno la riporta a € 1.230,00, il 2027 resta € 1.300,00', function () {
    [$s, $e2027] = b2fpScenario($this);
    b2fpSalvaVoce($this, $s, $e2027, '1.300,00')->assertSessionHasNoErrors();
    // Il già versato del 2026 sulla voce: la rata integrativa porta l'importo della voce alla spesa solo dove c'è (beta.27).
    $this->actingAs($s->admin)->from('/gia-versato')->put(route('admin.gestionale.contributi.update', [$s->c, $s->voci['Pulizie']['conto']]), [
        'natura' => 'fondo_vincolato', 'liquidita_stato' => \App\Models\Gestionale\ContributoVersato::LIQUIDITA_GIA_IN_APERTURA, 'vale_per' => $s->e->id,
        'righe' => [['immobile_id' => $s->unita['4']->id, 'anagrafica_id' => $s->persona('rossi')->id, 'gia_versato' => 10000]],
    ])->assertSessionHasNoErrors();

    // Il modulo della fattura: il residuo della voce nel 2026 è € 1.230,00, nel 2027 € 1.300,00. € 1.250,00 sul 2026 sono € 20,00 di sforo.
    $conti = collect($this->actingAs($s->admin)->get(route('admin.gestionale.fatture.create', [$s->c]))->assertOk()->viewData('page')['props']['conti'])->keyBy('id');
    $residui = (array) $conti[b2fpVoce($s)]['residuo_per_esercizio'];
    expect($residui[(string) $s->e->id])->toBe(123000)->and($residui[(string) $e2027->id])->toBe(130000)
        ->and(125000 - $residui[(string) $s->e->id])->toBe(2000);

    $fornitore = DB::table('fornitori')->insertGetId(['ragione_sociale' => 'Pulizie Srl', 'soggetto_ritenuta' => false, 'ritenuta_decisa_il' => now(),
        'perc_imponibile_ritenuta' => 100, 'perc_ritenuta' => 4, 'giorni_scadenza' => 30, 'modalita_pagamento_default' => 'bonifico', 'created_at' => now(), 'updated_at' => now()]);
    \Illuminate\Support\Facades\Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
    $this->actingAs($s->admin)->from('/fatture')->post(route('admin.gestionale.fatture.store', [$s->c]), [
        'fornitore_id' => $fornitore, 'esercizio_id' => $s->e->id, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'tipo_documento' => 'fattura',
        'numero_documento' => 'FT-PUL-12', 'data_documento' => '2026-12-15', 'data_scadenza' => '2027-01-15', 'modalita_pagamento' => 'bonifico',
        'stato_approvazione' => 'approvata',
        'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => [
            'motivazione' => 'Pulizie straordinarie di dicembre', 'importo_sforo' => 2000, 'strategia_rientro' => 'rata_integrativa',
        ]],
        'righe' => [['descrizione' => 'Pulizie di dicembre', 'importo_imponibile' => 1250.00, 'aliquota_iva' => 0, 'conto_id' => b2fpVoce($s), 'is_sopravvenienza' => false]],
    ])->assertSessionHasNoErrors();

    $fattura = FatturaPassiva::where('numero_documento', 'FT-PUL-12')->firstOrFail();
    expect((int) $fattura->esercizio_id)->toBe((int) $s->e->id)
        ->and(ImportoDellaVoce::nellEsercizio(b2fpVoce($s), $s->e))->toBe(125000)
        ->and((int) DB::table('conti')->where('id', b2fpVoce($s))->value('importo'))->toBe(130000)
        ->and($fattura->dati_extra['rata_integrativa_bump'][0]['fotografia_esercizio_id'] ?? null)->toBe((int) $s->e->id);

    $this->actingAs($s->admin)->from('/fatture')->post(route('admin.gestionale.fatture.storno', [$s->c, $fattura]))->assertSessionHasNoErrors();
    expect(session('message')['type'] ?? null)->toBe('success');

    expect(ImportoDellaVoce::nellEsercizio(b2fpVoce($s), $s->e))->toBe(123000)
        ->and((int) DB::table('conti')->where('id', b2fpVoce($s))->value('importo'))->toBe(130000);
});

it('1122 — il preventivo fermato trattiene l\'esercizio dalla cancellazione, con la frase', function () {
    [$s, $e2027] = b2fpScenario($this, fotografa: false);
    $e2025 = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31',
        'stato' => 'approvato']);
    legaAEsercizio($e2025, (int) $s->gestioni['Ordinaria']['g']->id);
    $this->travel(1)->seconds(); // il clic dell'apertura viene dopo la nascita dell'anno
    expect(ImportoDellaVoce::fotografa($e2025, $s->e->fresh()))->toBe(1);

    $this->actingAs($s->admin)->delete(route('admin.gestionale.esercizi.destroy', [$s->c, $e2025]))->assertRedirect();

    expect(session('message')['message'] ?? '')->toContain('il preventivo fermato all\'apertura dell\'esercizio successivo (1 voce)')
        ->and(Esercizio::whereKey($e2025->id)->exists())->toBeTrue();
});

/*
 * Decisione 1138: la fotografia vale per tutti i lettori. Una voce nuova ha € 0,00 negli esercizi già fotografati; l'importo non si cambia dalla pagina
 * dell'esercizio terminato; la voce a € 0,00 «fuori preventivo» legge l'importo dell'esercizio della fattura.
 */

const B2FPC_FRASE = 'Il preventivo dell\'esercizio «Esercizio 2026», terminato, è fermato all\'apertura del 2027: lo cambia solo la rata integrativa di una fattura '
    . 'del 2026. L\'importo di oggi si cambia dalla pagina dell\'esercizio in corso.';

/** «Salva» della voce Pulizie dalla pagina dell'esercizio dato, con l'importo e il nome. */
function b2fpcSalva($test, Beta51Scenario $s, Esercizio $esercizio, string $importo, string $nome = 'Pulizie')
{
    $voce = $s->voci['Pulizie']['conto'];

    return $test->actingAs($s->admin)->from('/piano-dei-conti')->put(route('admin.gestionale.esercizi.piani-conti.conti.update', [$s->c, $esercizio, $s->gestioni['Ordinaria']['pc'], $voce]), [
        'nome' => $nome, 'codice' => '', 'default_fornitore_id' => null, 'tipo_spesa' => 'standard', 'tipo' => 'spesa', 'importo' => $importo, 'descrizione' => '',
        'note' => '', 'parent_id' => null, 'tabella_millesimale_id' => $s->tabelle['Proprietà']->id, 'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0,
        'percentuale_usufruttuario' => 0, 'isCapitolo' => false, 'isSottoConto' => false, 'richiedeGiaVersato' => false, 'confermaConversioneCapitolo' => false,
    ]);
}

/** Pulizie a € 0,00 nel 2026, senza piani; il 2026 terminato e fotografato, il 2027 in corso, e dalla pagina del 2027 Pulizie sale a € 1.300,00. */
function b2fpcVoceAZero($test): array
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 0, ['Proprietà' => 100]);
    $e2027 = apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, 'terminato');
    $test->travel(1)->seconds(); // il clic dell'apertura viene dopo la nascita dell'anno
    expect(ImportoDellaVoce::fotografa($s->e->fresh(), $e2027))->toBe(1);
    $test->travelTo('2027-01-20 10:00:00');
    b2fpcSalva($test, $s, $e2027, '1.300,00')->assertSessionHasNoErrors();

    return [$s, $e2027];
}

/** Una fattura di € 400,00 sulla voce Pulizie, nell'esercizio dato. */
function b2fpcFattura(Beta51Scenario $s, Esercizio $esercizio, string $numero, string $data): FatturaPassiva
{
    $fornitore = DB::table('fornitori')->insertGetId(['ragione_sociale' => 'Pulizie Srl ' . $numero, 'soggetto_ritenuta' => false, 'ritenuta_decisa_il' => now(),
        'perc_imponibile_ritenuta' => 100, 'perc_ritenuta' => 4, 'giorni_scadenza' => 30, 'modalita_pagamento_default' => 'bonifico', 'created_at' => now(), 'updated_at' => now()]);
    $f = FatturaPassiva::create(['condominio_id' => $s->c->id, 'fornitore_id' => $fornitore, 'esercizio_id' => $esercizio->id, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id,
        'tipo_documento' => 'fattura', 'numero_documento' => $numero, 'data_documento' => $data, 'data_scadenza' => $data, 'is_pregresso' => false,
        'importo_imponibile' => 40000, 'importo_iva' => 0, 'importo_ritenuta' => 0, 'totale_documento' => 40000, 'netto_a_pagare' => 40000,
        'stato_pagamento' => 'aperta', 'stato_approvazione' => 'approvata', 'modalita_pagamento' => 'bonifico']);
    DB::table('righe_fattura')->insert(['fattura_passiva_id' => $f->id, 'conto_id' => $s->voci['Pulizie']['conto']->id, 'immobile_id' => null, 'descrizione' => 'Pulizie',
        'importo_imponibile' => 40000, 'aliquota_iva' => 0, 'importo_iva' => 0, 'is_sopravvenienza' => false, 'is_rateizzata' => false, 'created_at' => now(), 'updated_at' => now()]);

    return $f->refresh();
}

it('1138 — una voce nuova dalla pagina del 2027, dopo la fotografia: € 0,00 nel 2026, € 400,00 nel 2027; il piano dei conti del 2026 resta € 1.230,00', function () {
    [$s, $e2027] = b2fpScenario($this);

    $this->actingAs($s->admin)->from('/piano-dei-conti')->post(route('admin.gestionale.esercizi.piani-conti.conti.store', [$s->c, $e2027, $s->gestioni['Ordinaria']['pc']]), [
        'nome' => 'Giardino', 'codice' => '', 'default_fornitore_id' => null, 'tipo_spesa' => 'standard', 'tipo' => 'spesa', 'importo' => '400,00', 'descrizione' => '',
        'note' => '', 'parent_id' => null, 'tabella_millesimale_id' => $s->tabelle['Proprietà']->id, 'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0,
        'percentuale_usufruttuario' => 0, 'isCapitolo' => false, 'isSottoConto' => false, 'richiedeGiaVersato' => false,
    ])->assertSessionHasNoErrors();

    $giardino = (int) DB::table('conti')->where('nome', 'Giardino')->value('id');
    expect(ImportoDellaVoce::fotografia($s->e, [$giardino]))->toBe([$giardino => 0])
        ->and(ImportoDellaVoce::nellEsercizio($giardino, $s->e))->toBe(0)
        ->and(ImportoDellaVoce::nellEsercizio($giardino, $e2027))->toBe(40000)
        ->and(b2fpTotaleDellaPagina($this, $s, $s->e->fresh()))->toBe(123000)
        ->and(b2fpTotaleDellaPagina($this, $s, $e2027))->toBe(163000);
});

it('1138 — la voce delle sopravvenienze nata dopo la fotografia (con il suo capitolo) ha € 0,00 nel 2026; il suo importo resta all\'esercizio dopo', function () {
    [$s, $e2027] = b2fpScenario($this);
    $fornitore = DB::table('fornitori')->insertGetId(['ragione_sociale' => 'Fabbro Srl', 'soggetto_ritenuta' => false, 'ritenuta_decisa_il' => now(),
        'perc_imponibile_ritenuta' => 100, 'perc_ritenuta' => 4, 'giorni_scadenza' => 30, 'modalita_pagamento_default' => 'bonifico', 'created_at' => now(), 'updated_at' => now()]);

    $voce = app(\App\Services\Gestionale\FatturaPassivaService::class)->creaContoDinamicoSopravvenienza((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, $fornitore,
        ['nome_voce' => 'Cancello rotto', 'tipo_ripartizione' => 'millesimale', 'tabella_millesimale_id' => $s->tabelle['Proprietà']->id], 5000);

    $capitolo = (int) DB::table('conti')->where('id', $voce)->value('parent_id');
    expect(ImportoDellaVoce::fotografia($s->e, [$voce, $capitolo]))->toEqual([$voce => 0, $capitolo => 0])
        ->and(ImportoDellaVoce::nellEsercizio($voce, $e2027))->toBe(5000)
        // L'esercizio in corso non ha fotografia: nessuna riga per lui.
        ->and(ImportoDellaVoce::fotografia($e2027))->toBe([]);
});

it('1138 — dalla pagina del 2026 terminato l\'importo della voce si rifiuta con la frase; salvare senza cambiarlo non tocca l\'importo del 2027', function () {
    [$s, $e2027] = b2fpScenario($this);
    b2fpcSalva($this, $s, $e2027, '1.300,00')->assertSessionHasNoErrors();

    b2fpcSalva($this, $s, $s->e, '1.250,00')->assertSessionHasErrors(['importo' => B2FPC_FRASE]);
    expect(ImportoDellaVoce::nellEsercizio(b2fpVoce($s), $s->e))->toBe(123000)
        ->and((int) DB::table('conti')->where('id', b2fpVoce($s))->value('importo'))->toBe(130000);

    // Il modale del 2026 manda l'importo che mostra, € 1.230,00: il nome cambia, l'importo del 2027 resta € 1.300,00.
    b2fpcSalva($this, $s, $s->e, '1.230,00', 'Pulizie scale')->assertSessionHasNoErrors();
    expect(DB::table('conti')->where('id', b2fpVoce($s))->value('nome'))->toBe('Pulizie scale')
        ->and((int) DB::table('conti')->where('id', b2fpVoce($s))->value('importo'))->toBe(130000)
        ->and(ImportoDellaVoce::nellEsercizio(b2fpVoce($s), $s->e))->toBe(123000);
});

it('1138 — Pulizie a € 0,00 nel 2026 (fotografia) e a € 1.300,00 nel 2027: una fattura del 2026 resta «fuori preventivo», una del 2027 no', function () {
    [$s, $e2027] = b2fpcVoceAZero($this);
    expect(ImportoDellaVoce::nellEsercizio((int) $s->voci['Pulizie']['conto']->id, $s->e))->toBe(0)
        ->and((int) DB::table('conti')->where('id', $s->voci['Pulizie']['conto']->id)->value('importo'))->toBe(130000);

    $f2026 = b2fpcFattura($s, $s->e, 'FT-2026', '2026-12-15');
    $f2027 = b2fpcFattura($s, $e2027, 'FT-2027', '2027-01-15');

    expect(\App\Services\Gestionale\VoceFuoriDalPreventivo::idDellaFattura((int) $f2026->id))->toHaveCount(1)
        ->and(\App\Services\Gestionale\VoceFuoriDalPreventivo::idDellaFattura((int) $f2027->id))->toBe([])
        ->and(\App\Services\Gestionale\VoceFuoriDalPreventivo::vociAZero([(int) $s->voci['Pulizie']['conto']->id], (int) $s->e->id))->toBe([(int) $s->voci['Pulizie']['conto']->id])
        ->and(\App\Services\Gestionale\VoceFuoriDalPreventivo::vociAZero([(int) $s->voci['Pulizie']['conto']->id], (int) $e2027->id))->toBe([]);
    expect(\App\Services\Gestionale\SpesaDaMettereARate::perLaFattura($f2026, $s->admin))
        ->toMatchArray(['fuori' => 40000, 'scheda' => 'fuori_preventivo', 'frase' => 'La voce «Pulizie» non è nel preventivo: € 400,00 da mettere a rate'])
        ->and(\App\Services\Gestionale\SpesaDaMettereARate::perLaFattura($f2027, $s->admin)['scheda'])->toBe('dalle_voci');
});

/*
 * Lo scettico della tappa 2, M1 e B8 (decisioni 1122 e 1138): sulla fotografia decide la fotografia che c'è, non il momento in cui la fattura è stata
 * registrata. La rata integrativa di dicembre, scritta con il 2026 in corso, è già dentro la fotografia; lo storno di gennaio la riporta lì.
 */

/** Pulizie a € 1.230,00 con il già versato del 2026, nessun piano; il 16/12/2026, con il 2026 in corso, la fattura da € 1.250,00 con la rata integrativa. */
function b2fpdFatturaDiDicembre($test): array
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100]);
    $test->actingAs($s->admin)->from('/gia-versato')->put(route('admin.gestionale.contributi.update', [$s->c, $s->voci['Pulizie']['conto']]), [
        'natura' => 'fondo_vincolato', 'liquidita_stato' => \App\Models\Gestionale\ContributoVersato::LIQUIDITA_GIA_IN_APERTURA, 'vale_per' => $s->e->id,
        'righe' => [['immobile_id' => $s->unita['4']->id, 'anagrafica_id' => $s->persona('rossi')->id, 'gia_versato' => 10000]],
    ])->assertSessionHasNoErrors();

    $test->travelTo('2026-12-16 10:00:00');
    $fornitore = DB::table('fornitori')->insertGetId(['ragione_sociale' => 'Pulizie Srl', 'soggetto_ritenuta' => false, 'ritenuta_decisa_il' => now(),
        'perc_imponibile_ritenuta' => 100, 'perc_ritenuta' => 4, 'giorni_scadenza' => 30, 'modalita_pagamento_default' => 'bonifico', 'created_at' => now(), 'updated_at' => now()]);
    \Illuminate\Support\Facades\Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
    $test->actingAs($s->admin)->from('/fatture')->post(route('admin.gestionale.fatture.store', [$s->c]), [
        'fornitore_id' => $fornitore, 'esercizio_id' => $s->e->id, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'tipo_documento' => 'fattura',
        'numero_documento' => 'FT-PUL-12', 'data_documento' => '2026-12-15', 'data_scadenza' => '2027-01-15', 'modalita_pagamento' => 'bonifico',
        'stato_approvazione' => 'approvata',
        'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => [
            'motivazione' => 'Pulizie straordinarie di dicembre', 'importo_sforo' => 2000, 'strategia_rientro' => 'rata_integrativa',
        ]],
        'righe' => [['descrizione' => 'Pulizie di dicembre', 'importo_imponibile' => 1250.00, 'aliquota_iva' => 0, 'conto_id' => b2fpVoce($s), 'is_sopravvenienza' => false]],
    ])->assertSessionHasNoErrors();

    return [$s, FatturaPassiva::where('numero_documento', 'FT-PUL-12')->firstOrFail()];
}

it('M1 — la rata integrativa scritta con il 2026 in corso e stornata dopo la fotografia: il 2026 torna a € 1.230,00, il 2027 resta € 1.300,00', function () {
    [$s, $fattura] = b2fpdFatturaDiDicembre($this);
    // Il bump è di prima della fotografia: scrive `conti.importo` e non porta l'esercizio della fotografia.
    expect((int) DB::table('conti')->where('id', b2fpVoce($s))->value('importo'))->toBe(125000)
        ->and($fattura->dati_extra['rata_integrativa_bump'][0] ?? [])->not->toHaveKey('fotografia_esercizio_id');

    // L'apertura del 2027 con la fotografia (il clic del wizard): il 2026 è fermato a € 1.250,00; dalla pagina del 2027 Pulizie va a € 1.300,00.
    $e2027 = apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, 'terminato');
    $this->travel(1)->seconds(); // il clic dell'apertura viene dopo la nascita dell'anno
    ImportoDellaVoce::fotografa($s->e->fresh(), $e2027);
    $this->travelTo('2027-01-20 10:00:00');
    b2fpSalvaVoce($this, $s, $e2027, '1.300,00')->assertSessionHasNoErrors();
    expect(ImportoDellaVoce::nellEsercizio(b2fpVoce($s), $s->e))->toBe(125000);

    // Il 20/01/2027 lo storno della fattura del 2026.
    $this->actingAs($s->admin)->from('/fatture')->post(route('admin.gestionale.fatture.storno', [$s->c, $fattura]))->assertSessionHasNoErrors();

    expect(ImportoDellaVoce::nellEsercizio(b2fpVoce($s), $s->e))->toBe(123000)
        ->and((int) DB::table('conti')->where('id', b2fpVoce($s))->value('importo'))->toBe(130000);
});

it('M1 — senza la fotografia lo storno riporta `conti.importo`, come prima', function () {
    [$s, $fattura] = b2fpdFatturaDiDicembre($this);
    $this->travelTo('2026-12-20 10:00:00');

    $this->actingAs($s->admin)->from('/fatture')->post(route('admin.gestionale.fatture.storno', [$s->c, $fattura]))->assertSessionHasNoErrors();

    expect((int) DB::table('conti')->where('id', b2fpVoce($s))->value('importo'))->toBe(123000)
        ->and(ImportoDellaVoce::fotografia($s->e))->toBe([]);
});

/** Un fornitore per le sopravvenienze. */
function b2fpdFabbro(): int
{
    return (int) DB::table('fornitori')->insertGetId(['ragione_sociale' => 'Fabbro Srl', 'soggetto_ritenuta' => false, 'ritenuta_decisa_il' => now(),
        'perc_imponibile_ritenuta' => 100, 'perc_ritenuta' => 4, 'giorni_scadenza' => 30, 'modalita_pagamento_default' => 'bonifico', 'created_at' => now(), 'updated_at' => now()]);
}

it('B8 — la spesa fuori preventivo «Cancello rotto» di € 50,00 su una fattura del 2026 terminato: la voce nasce a € 0,00 nel 2026 e nel 2027', function () {
    [$s, $e2027] = b2fpScenario($this);
    \Illuminate\Support\Facades\Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
    $this->actingAs($s->admin)->from('/fatture')->post(route('admin.gestionale.fatture.store', [$s->c]), [
        'fornitore_id' => b2fpdFabbro(), 'esercizio_id' => $s->e->id, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'tipo_documento' => 'fattura',
        'numero_documento' => 'FT-CANC', 'data_documento' => '2026-12-20', 'data_scadenza' => '2027-01-20', 'modalita_pagamento' => 'bonifico', 'stato_approvazione' => 'approvata',
        'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => null, 'log_legale_sopravvenienza' => [
            'nome_voce' => 'Cancello rotto', 'origine_decisionale' => 'gestione_corrente', 'tipo_ripartizione' => 'millesimale', 'motivazione_sforo' => 'Cancello rotto',
            'is_ordinario' => true, 'richiede_copertura' => false,
            'motivazione_urgenza' => 'Cancello rotto', 'tabella_millesimale_id' => $s->tabelle['Proprietà']->id, 'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0,
            'percentuale_usufruttuario' => 0,
        ]],
        'righe' => [['descrizione' => 'Cancello rotto', 'importo_imponibile' => 50.00, 'aliquota_iva' => 0, 'conto_id' => null, 'is_sopravvenienza' => true]],
    ])->assertSessionHasNoErrors();

    $voce = (int) DB::table('conti')->where('nome', 'Cancello rotto')->value('id');
    expect($voce)->toBeGreaterThan(0)
        ->and(ImportoDellaVoce::nellEsercizio($voce, $s->e))->toBe(0)
        ->and((int) DB::table('conti')->where('id', $voce)->value('importo'))->toBe(0);
});

it('B8 — la pregressa scoperta da € 50,00 registrata nel 2026 terminato: la voce vale € 50,00 nella fotografia del 2026 e € 0,00 nel 2027', function () {
    [$s, $e2027] = b2fpScenario($this);
    DB::table('conti_contabili')->insert(['condominio_id' => $s->c->id, 'ruolo' => 'passate_gestioni', 'codice' => 'PASS-GEST', 'nome' => 'Passate gestioni',
        'tipo' => 'passivo', 'categoria' => 'debiti', 'attivo' => true, 'created_at' => now(), 'updated_at' => now()]);

    $fattura = app(\App\Services\Gestionale\FatturaPassivaService::class)->registraFattura([
        'fornitore_id' => b2fpdFabbro(), 'esercizio_id' => $s->e->id, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'tipo_documento' => 'fattura',
        'numero_documento' => 'FT-CANC-PREG', 'data_documento' => '2026-11-30', 'data_scadenza' => '2026-12-31', 'modalita_pagamento' => 'bonifico',
        'applica_ritenuta' => false, 'is_pregresso' => true, 'imponibile_pregresso' => 50.00, 'aliquota_iva_pregressa' => 0,
        'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => null,
            'log_legale_sopravvenienza' => ['nome_voce' => 'Cancello rotto', 'motivazione' => 'Fattura emersa dopo la chiusura']],
        'righe' => [],
    ], (int) $s->c->id);

    $voce = (int) $fattura->coperture()->where('tipo_copertura', 'sopravvenienza')->value('conto_id');
    expect($voce)->toBeGreaterThan(0)
        ->and(ImportoDellaVoce::nellEsercizio($voce, $s->e))->toBe(5000)
        ->and((int) DB::table('conti')->where('id', $voce)->value('importo'))->toBe(0)
        ->and(ImportoDellaVoce::nellEsercizio($voce, $e2027))->toBe(0);

    // Lo storno della pregressa: la voce che la fattura aveva creato torna a € 0,00 nella fotografia del 2026, e il 2027 resta € 0,00.
    $this->actingAs($s->admin)->from('/fatture')->post(route('admin.gestionale.fatture.storno', [$s->c, $fattura]))->assertSessionHasNoErrors();
    expect(session('message')['type'] ?? null)->toBe('success')
        ->and(ImportoDellaVoce::nellEsercizio($voce, $s->e))->toBe(0)
        ->and((int) DB::table('conti')->where('id', $voce)->value('importo'))->toBe(0);
});

/*
 * Decisione 1140: dalla pagina del terminato il preventivo non cambia nemmeno creando una voce o facendola capitolo; il residuo di una fattura del
 * terminato conta solo i piani del suo esercizio.
 */

it('1140 — dalla pagina del 2026 terminato Pulizie non diventa un capitolo: la frase della 1138 sotto «capitolo», il 2027 resta € 1.300,00', function () {
    // Nessun piano tiene la voce: oggi la conversione passerebbe, e porterebbe a € 0,00 l'importo del 2027.
    [$s, $e2027] = b2fpcVoceAZero($this);
    $voce = $s->voci['Pulizie']['conto'];

    $this->actingAs($s->admin)->from('/piano-dei-conti')->put(route('admin.gestionale.esercizi.piani-conti.conti.update', [$s->c, $s->e, $s->gestioni['Ordinaria']['pc'], $voce]), [
        'nome' => 'Pulizie', 'codice' => '', 'default_fornitore_id' => null, 'tipo_spesa' => 'standard', 'tipo' => 'spesa', 'importo' => '0', 'descrizione' => '',
        'note' => '', 'parent_id' => null, 'tabella_millesimale_id' => null, 'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0,
        'percentuale_usufruttuario' => 0, 'isCapitolo' => true, 'isSottoConto' => false, 'richiedeGiaVersato' => false, 'confermaConversioneCapitolo' => true,
    ])->assertSessionHasErrors(['isCapitolo' => B2FPC_FRASE]);

    expect((bool) DB::table('conti')->where('id', b2fpVoce($s))->value('is_capitolo'))->toBeFalse()
        ->and((int) DB::table('conti')->where('id', b2fpVoce($s))->value('importo'))->toBe(130000)
        ->and(DB::table('conto_tabella_millesimale')->where('conto_id', b2fpVoce($s))->exists())->toBeTrue()
        ->and(ImportoDellaVoce::nellEsercizio(b2fpVoce($s), $s->e))->toBe(0);
});

it('1140 — dalla pagina del 2026 terminato una voce nuova con € 400,00 si rifiuta con la frase della 1138; a € 0,00 nasce', function () {
    [$s, $e2027] = b2fpScenario($this);
    $nuova = fn (string $importo) => $this->actingAs($s->admin)->from('/piano-dei-conti')
        ->post(route('admin.gestionale.esercizi.piani-conti.conti.store', [$s->c, $s->e, $s->gestioni['Ordinaria']['pc']]), [
            'nome' => 'Giardino', 'codice' => '', 'default_fornitore_id' => null, 'tipo_spesa' => 'standard', 'tipo' => 'spesa', 'importo' => $importo, 'descrizione' => '',
            'note' => '', 'parent_id' => null, 'tabella_millesimale_id' => $s->tabelle['Proprietà']->id, 'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0,
            'percentuale_usufruttuario' => 0, 'isCapitolo' => false, 'isSottoConto' => false, 'richiedeGiaVersato' => false,
        ]);

    $nuova('400,00')->assertSessionHasErrors(['importo' => B2FPC_FRASE]);
    expect(DB::table('conti')->where('nome', 'Giardino')->exists())->toBeFalse();

    $nuova('0,00')->assertSessionHasNoErrors();
    $giardino = (int) DB::table('conti')->where('nome', 'Giardino')->value('id');
    expect((int) DB::table('conti')->where('id', $giardino)->value('importo'))->toBe(0)
        ->and(ImportoDellaVoce::fotografia($s->e, [$giardino]))->toBe([$giardino => 0]);
});

it('1140 — il residuo di una fattura del 2026 conta solo i piani del 2026: il piano 2027 sulla stessa voce non lo toglie', function () {
    [$s, $e2027] = b2fpcVoceAZero($this);
    // Pulizie a € 1.300,00 nel preventivo del 2026 terminato (la fotografia, come se l'apertura l'avesse fermata così), € 1.300,00 nel 2027; un piano 2027
    // in bozza con la riga della voce chiede i € 1.300,00 del 2027.
    ImportoDellaVoce::scriviNellaFotografia((int) $s->e->id, b2fpVoce($s), 130000);
    $piano = PianoRate::create(['condominio_id' => $s->c->id, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'esercizio_id' => $e2027->id, 'nome' => 'Preventivo 2027',
        'tipo' => 'ordinario', 'stato' => 'bozza', 'numero_rate' => 4, 'attivo' => true]);
    $piano->capitoli()->attach(b2fpVoce($s), ['importo' => null, 'note' => null]);

    $f2026 = b2fpcFattura($s, $s->e, 'FT-2026', '2026-12-15');

    expect(\App\Services\Gestionale\SpesaDaMettereARate::perLaFattura($f2026, $s->admin))
        ->toMatchArray(['fuori' => 130000, 'scheda' => 'dalle_voci', 'frase' => '€ 1.300,00 ancora fuori dai piani della voce']);
});
