<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 3a: i quattro casi della fotografia del preventivo che il clic dell'apertura rende raggiungibili (verbale della tappa 2, «Ciò che
 * resta, e dove va», primo punto; referto della tappa 2, B2 e B8). Ogni caso parte dal clic vero, non da `ImportoDellaVoce::fotografa` chiamata a mano.
 *
 * 1. La voce con un importo nella fotografia di un **terminato** si elimina e la fotografia cade a cascata (I31): si trattiene, con la frase della 1138.
 * 2. La sopravvenienza di una fattura del terminato (B8): la spesa del 2026 sta nella fotografia del 2026, non nel preventivo del 2027.
 * 3. Il ripianamento del deficit di un terminato fotografato, che scrive in `conti`.
 * 4. «Nei piani della voce» per una fattura del 2026 propone il piano del 2026, non quello del 2027 (`SpesaDaMettereARate::ultimoPiano`).
 */

use App\Events\Gestionale\FatturaRegistrata;
use App\Listeners\Gestionale\SyncScadenziarioWithFattura;
use App\Models\Esercizio;
use App\Models\Evento;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestionale\PianoRate;
use App\Models\Saldo;
use App\Services\Gestionale\FatturaPassivaService;
use App\Services\Gestionale\ImportoDellaVoce;
use App\Services\Gestionale\SpesaDaMettereARate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__ . '/../Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

// Il clic scrive il riepilogo dell'apertura in PDF (1154): sul disco finto, non in quello della cartella.
beforeEach(fn () => \Illuminate\Support\Facades\Storage::fake('local'));

/** Pulizie € 1.230,00 e Giardino € 400,00 nel preventivo 2026, il piano 2026 emesso con la riga di Pulizie; oggi il 04/01/2027, il 2027 non ancora aperto. */
function ap3fScenario($test): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100])->voce('Ordinaria', 'Giardino', 40000, ['Proprietà' => 100]);
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05');
    $s->piano('Preventivo 2026')->capitoli()->attach($s->voci['Pulizie']['conto']->id, ['importo' => null, 'note' => null]);
    $s->genera('Preventivo 2026');
    $test->travelTo('2026-12-10 10:00:00');
    $s->emetti('Preventivo 2026', '2026-12-31')->assertSessionHasNoErrors();
    $test->travelTo('2027-01-04 10:00:00');

    return $s;
}

/** Il clic di «Apri il 2027», senza straordinarie; restituisce il 2027. */
function ap3fApri($test, Beta51Scenario $s, string $preventivo = 'importi'): Esercizio
{
    $test->actingAs($s->admin)->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), ['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01',
        'data_fine' => '2027-12-31', 'gestioni' => [], 'preventivo' => $preventivo])->assertSessionHasNoErrors();
    expect($s->e->fresh()->stato)->toBe(Esercizio::TERMINATO);

    return Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->sole();
}

function ap3fVoce(Beta51Scenario $s, string $nome): int
{
    return (int) $s->voci[$nome]['conto']->id;
}

function ap3fElimina($test, Beta51Scenario $s, Esercizio $esercizio, string $nome)
{
    return $test->actingAs($s->admin)->from('/piano-dei-conti')
        ->delete(route('admin.gestionale.esercizi.piani-conti.conti.destroy', [$s->c, $esercizio, $s->gestioni['Ordinaria']['pc'], $s->voci[$nome]['conto']]));
}

// --- 1. La voce del terminato che si elimina (I31) ---------------------------------------------------------------------------------

it('caso 1 — Giardino, € 400,00 nella fotografia del 2026 terminato, non si elimina dal 2027: la frase della 1138, la fotografia resta', function (string $preventivo) {
    $s = ap3fScenario($this);
    $e2027 = ap3fApri($this, $s, $preventivo);

    ap3fElimina($this, $s, $e2027, 'Giardino');

    expect(session('message'))->toBe(['type' => 'error', 'message' => 'La voce «Giardino» ha il preventivo dell\'esercizio «Esercizio 2026», terminato, '
        . 'fermato all\'apertura del 2027: eliminata, quel preventivo perderebbe € 400,00. Lasciala nel piano dei conti.'])
        ->and(DB::table('conti')->where('id', ap3fVoce($s, 'Giardino'))->exists())->toBeTrue()
        ->and(ImportoDellaVoce::nellEsercizio(ap3fVoce($s, 'Giardino'), $s->e->fresh()))->toBe(40000);
})->with(['importi', 'vuoto']);

it('caso 1 — una voce a € 0,00 nella fotografia del 2026 terminato si elimina come prima', function () {
    $s = ap3fScenario($this);
    DB::table('conti')->where('id', ap3fVoce($s, 'Giardino'))->update(['importo' => 0]);
    $e2027 = ap3fApri($this, $s);

    ap3fElimina($this, $s, $e2027, 'Giardino');

    expect(session('message')['type'] ?? null)->toBe('success')->and(DB::table('conti')->where('id', ap3fVoce($s, 'Giardino'))->exists())->toBeFalse();
});

// --- 2. La sopravvenienza di una fattura del terminato (B8) ------------------------------------------------------------------------

it('caso 2 — la pregressa scoperta da € 50,00 registrata nel 2026 terminato dopo il clic: la voce vale € 50,00 nella fotografia del 2026 e € 0,00 nel 2027', function () {
    $s = ap3fScenario($this);
    $e2027 = ap3fApri($this, $s);
    DB::table('conti_contabili')->updateOrInsert(['condominio_id' => $s->c->id, 'ruolo' => 'passate_gestioni'], ['codice' => 'PASS-GEST', 'nome' => 'Passate gestioni',
        'tipo' => 'passivo', 'categoria' => 'debiti', 'attivo' => true, 'created_at' => now(), 'updated_at' => now()]);
    $fornitore = DB::table('fornitori')->insertGetId(['ragione_sociale' => 'Fabbro Srl', 'soggetto_ritenuta' => false, 'ritenuta_decisa_il' => now(),
        'perc_imponibile_ritenuta' => 100, 'perc_ritenuta' => 4, 'giorni_scadenza' => 30, 'modalita_pagamento_default' => 'bonifico', 'created_at' => now(), 'updated_at' => now()]);
    $this->actingAs($s->admin);

    $fattura = app(FatturaPassivaService::class)->registraFattura([
        'fornitore_id' => $fornitore, 'esercizio_id' => $s->e->id, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'tipo_documento' => 'fattura',
        'numero_documento' => 'FT-CANC-PREG', 'data_documento' => '2026-11-30', 'data_scadenza' => '2026-12-31', 'modalita_pagamento' => 'bonifico',
        'applica_ritenuta' => false, 'is_pregresso' => true, 'imponibile_pregresso' => 50.00, 'aliquota_iva_pregressa' => 0,
        'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => null,
            'log_legale_sopravvenienza' => ['nome_voce' => 'Cancello rotto', 'motivazione' => 'Fattura emersa dopo la chiusura']],
        'righe' => [],
    ], (int) $s->c->id);

    $voce = (int) $fattura->coperture()->where('tipo_copertura', 'sopravvenienza')->value('conto_id');
    expect($voce)->toBeGreaterThan(0)
        ->and(ImportoDellaVoce::nellEsercizio($voce, $s->e->fresh()))->toBe(5000)
        ->and((int) DB::table('conti')->where('id', $voce)->value('importo'))->toBe(0)
        ->and(ImportoDellaVoce::nellEsercizio($voce, $e2027))->toBe(0);
});

// --- 3. Il ripianamento del deficit ------------------------------------------------------------------------------------------------

/** Il debito ereditato verso Idraulica Bianchi nel 2026 (€ 2.000,00, € 800,00 già nella rata 0): il compito dice € 1.200,00 scoperti. */
function ap3fDebito($test): array
{
    Event::fake([FatturaRegistrata::class]);
    $test->travelTo('2026-12-05 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['A' => 600, 'B' => 400])->titolare('A', 'ugo')->titolare('B', 'bice')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->cassa();
    \App\Models\CategoriaEvento::firstOrCreate(['name' => 'Scadenze amministrative'], ['description' => 'Auto']);
    $g = $s->gestioni['Ordinaria']['g'];
    $fornitoreId = DB::table('fornitori')->insertGetId(['ragione_sociale' => 'Idraulica Bianchi', 'soggetto_ritenuta' => false, 'ritenuta_decisa_il' => now(),
        'perc_imponibile_ritenuta' => 100, 'perc_ritenuta' => 4, 'giorni_scadenza' => 30, 'modalita_pagamento_default' => 'bonifico', 'created_at' => now(), 'updated_at' => now()]);
    $debito = Saldo::forceCreate(['condominio_id' => $s->c->id, 'esercizio_id' => $s->e->id, 'gestione_id' => $g->id, 'fornitore_id' => $fornitoreId,
        'saldo_iniziale' => -200000, 'is_applicato' => false, 'descrizione' => 'Riparazione della colonna non pagata']);
    $s->saldo('ugo', 'A', 'Ordinaria', 50000, true);
    $s->saldo('bice', 'B', 'Ordinaria', 30000, true);
    $test->actingAs($s->admin);
    $fattura = (new FatturaPassivaService())->registraFattura([
        'fornitore_id' => $fornitoreId, 'esercizio_id' => $s->e->id, 'gestione_id' => $g->id, 'tipo_documento' => 'fattura', 'numero_documento' => 'IB-77',
        'data_documento' => '2025-11-20', 'data_scadenza' => '2025-12-20', 'modalita_pagamento' => 'bonifico', 'is_pregresso' => true, 'imponibile_pregresso' => 2000.00,
        'aliquota_iva_pregressa' => 0, 'saldo_patrimoniale_id' => $debito->id, 'righe' => [],
        'coperture' => [['tipo_copertura' => 'rata_0', 'importo' => 2000.00, 'fonte_id' => $debito->id]],
        'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => null],
    ], $s->c->id);
    (new SyncScadenziarioWithFattura())->handle(new FatturaRegistrata($fattura, $s->admin->id));
    $compito = Evento::query()->where('meta->type', 'pianifica_ripianamento_deficit')->where('meta->context->saldo_id', $debito->id)->sole();

    return compact('s', 'g', 'fattura', 'compito');
}

/** «Prepara il piano di ripianamento» dalla pagina dell'esercizio dato, con € 1.200,00. */
function ap3fRipiana($test, array $r, Esercizio $esercizio)
{
    return $test->actingAs($r['s']->admin)->from('/nuovo-piano')->post(route('admin.gestionale.esercizi.piani-rate.store', [$r['s']->c, $esercizio]), [
        'tipo' => 'straordinario', 'gestione_id' => $r['g']->id, 'nome' => 'Ripianamento Idraulica Bianchi', 'metodo_distribuzione' => 'prima_rata', 'numero_rate' => 2,
        'giorno_scadenza' => 30, 'data_prima_scadenza' => $esercizio->data_inizio->copy()->addMonths(2)->format('Y-m-d'), 'tipo_autorizzazione' => 'delibera',
        'motivazione_autorizzazione' => 'Verbale del 15/11/2026, punto 3', 'fatture_config' => [], 'genera_subito' => 1, 'accetta_destinatari' => 1,
        'nota_destinatari' => 'Letto: il ripianamento del debito ereditato',
        'ripianamento' => ['compito_id' => $r['compito']->id, 'importo' => '1.200,00', 'tabella_id' => $r['s']->tabelle['Proprietà']->id],
    ]);
}

it('caso 3 — il ripianamento preparato nel 2026 in corso: il clic fotografa € 1.200,00 nel 2026; il piano del 2026 terminato non si elimina, e la fotografia resta', function () {
    $r = ap3fDebito($this);
    $s = $r['s'];
    ap3fRipiana($this, $r, $s->e)->assertSessionHasNoErrors();
    $voce = Conto::query()->where('nome', 'Ripianamento del debito verso Idraulica Bianchi')->sole();
    $piano = PianoRate::query()->where('condominio_id', $s->c->id)->where('nome', 'Ripianamento Idraulica Bianchi')->sole();
    $this->travelTo('2027-01-04 10:00:00');

    $e2027 = ap3fApri($this, $s, 'vuoto');

    expect(ImportoDellaVoce::fotografia($s->e, [(int) $voce->id]))->toBe([(int) $voce->id => 120000])
        ->and(ImportoDellaVoce::nellEsercizio((int) $voce->id, $e2027))->toBe(0);

    // Il piano del 2026 terminato non si elimina (1117): `RipianamentoDelDeficit::togli`, che scriverebbe in `conti`, non si raggiunge.
    $this->actingAs($s->admin)->from('/piani')->delete(route('admin.gestionale.esercizi.piani-rate.destroy', [$s->c, $s->e, $piano]));
    expect(session('message')['type'] ?? null)->toBe('error')
        ->and(PianoRate::whereKey($piano->id)->exists())->toBeTrue()
        ->and(ImportoDellaVoce::fotografia($s->e, [(int) $voce->id]))->toBe([(int) $voce->id => 120000])
        ->and((int) DB::table('conti')->where('id', $voce->id)->value('importo'))->toBe(0);
});

it('caso 3 — anche con «Parti dagli importi» la voce tecnica del ripianamento 2026 va a € 0,00 nel 2027 (1148): il 2026 legge € 1.200,00 dalla fotografia', function () {
    $r = ap3fDebito($this);
    $s = $r['s'];
    ap3fRipiana($this, $r, $s->e)->assertSessionHasNoErrors();
    $voce = Conto::query()->where('nome', 'Ripianamento del debito verso Idraulica Bianchi')->sole();
    $this->travelTo('2027-01-04 10:00:00');

    $e2027 = ap3fApri($this, $s);

    expect(ImportoDellaVoce::fotografia($s->e, [(int) $voce->id]))->toBe([(int) $voce->id => 120000])
        ->and(ImportoDellaVoce::nellEsercizio((int) $voce->id, $s->e->fresh()))->toBe(120000)
        ->and(ImportoDellaVoce::nellEsercizio((int) $voce->id, $e2027))->toBe(0)
        ->and((int) DB::table('conti')->where('id', $voce->id)->value('importo'))->toBe(0);
});

it('caso 3 — dopo il clic il ripianamento del debito del 2026 terminato si rifiuta, dalla pagina del 2027 e da quella del 2026: niente in conti, niente nella fotografia', function () {
    $r = ap3fDebito($this);
    $s = $r['s'];
    $this->travelTo('2027-01-04 10:00:00');
    $e2027 = ap3fApri($this, $s);
    $prima = [DB::table('conti')->orderBy('id')->pluck('importo', 'id')->all(), DB::table('fotografie_del_preventivo')->orderBy('id')->get()->map(fn ($f) => (array) $f)->all()];

    foreach ([$e2027, $s->e->fresh()] as $esercizio) {
        ap3fRipiana($this, $r, $esercizio)->assertSessionHasErrors(['ripianamento']);
        expect(session('errors')->first('ripianamento'))->toContain('è registrato nell\'esercizio «Esercizio 2026», terminato. Il ripianamento si prepara nell\'anno in corso');
    }

    expect([DB::table('conti')->orderBy('id')->pluck('importo', 'id')->all(), DB::table('fotografie_del_preventivo')->orderBy('id')->get()->map(fn ($f) => (array) $f)->all()])
        ->toBe($prima)
        ->and(PianoRate::query()->where('condominio_id', $s->c->id)->where('nome', 'Ripianamento Idraulica Bianchi')->exists())->toBeFalse();
});

// --- 4. «Nei piani della voce» (ultimoPiano) ---------------------------------------------------------------------------------------

it('caso 4 — la fattura del 2026 su Pulizie, tutta nei piani: «Apri il piano» porta al Preventivo 2026, non al piano del 2027 sulla stessa voce', function () {
    $s = ap3fScenario($this);
    $e2027 = ap3fApri($this, $s);
    $piano2027 = PianoRate::create(['condominio_id' => $s->c->id, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'esercizio_id' => $e2027->id,
        'nome' => 'Preventivo 2027', 'tipo' => 'ordinario', 'stato' => 'bozza', 'numero_rate' => 4, 'attivo' => true]);
    $piano2027->capitoli()->attach(ap3fVoce($s, 'Pulizie'), ['importo' => null, 'note' => null]);
    $fornitore = DB::table('fornitori')->insertGetId(['ragione_sociale' => 'Pulizie Srl', 'soggetto_ritenuta' => false, 'ritenuta_decisa_il' => now(),
        'perc_imponibile_ritenuta' => 100, 'perc_ritenuta' => 4, 'giorni_scadenza' => 30, 'modalita_pagamento_default' => 'bonifico', 'created_at' => now(), 'updated_at' => now()]);
    $f2026 = FatturaPassiva::create(['condominio_id' => $s->c->id, 'fornitore_id' => $fornitore, 'esercizio_id' => $s->e->id, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id,
        'tipo_documento' => 'fattura', 'numero_documento' => 'FT-2026', 'data_documento' => '2026-12-15', 'data_scadenza' => '2027-01-15', 'is_pregresso' => false,
        'importo_imponibile' => 40000, 'importo_iva' => 0, 'importo_ritenuta' => 0, 'totale_documento' => 40000, 'netto_a_pagare' => 40000,
        'stato_pagamento' => 'aperta', 'stato_approvazione' => 'approvata', 'modalita_pagamento' => 'bonifico']);
    DB::table('righe_fattura')->insert(['fattura_passiva_id' => $f2026->id, 'conto_id' => ap3fVoce($s, 'Pulizie'), 'immobile_id' => null, 'descrizione' => 'Pulizie',
        'importo_imponibile' => 40000, 'aliquota_iva' => 0, 'importo_iva' => 0, 'is_sopravvenienza' => false, 'is_rateizzata' => false, 'created_at' => now(), 'updated_at' => now()]);

    $esito = SpesaDaMettereARate::perLaFattura($f2026->refresh(), $s->admin);

    expect($esito)->toMatchArray(['fuori' => 0, 'scheda' => 'dalle_voci', 'frase' => 'Nei piani della voce'])
        ->and($esito['piano'])->toBe(['nome' => 'Preventivo 2026',
            'url' => '/admin/gestionale/' . $s->c->id . '/esercizi/' . $s->e->id . '/piani-rate/' . $s->piano('Preventivo 2026')->id]);
});

// --- 5. «Residuo da Sposta Spesa» per esercizio (1159) -----------------------------------------------------------------------------

it('caso 5 — «Sposta spesa» di € 200,00 da Pulizie a Giardino nel piano 2026: dopo il clic il 2026 dice «Residuo da Sposta Spesa: € 200,00», il 2027 '
    . '«Disp: € 1.230,00», nel selettore e nella pagina del piano; lo spostamento sul piano del 2026 terminato si rifiuta', function () {
    $this->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100])->voce('Ordinaria', 'Giardino', 40000, ['Proprietà' => 100]);
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05', capitoli: true)->genera('Preventivo 2026');
    $sposta = fn () => $this->actingAs($s->admin)->from('/piano')->post(route('admin.gestionale.piani-rate.move-budget', [$s->c, $s->piano('Preventivo 2026')]),
        ['source_id' => ap3fVoce($s, 'Pulizie'), 'destination_id' => ap3fVoce($s, 'Giardino'), 'amount' => '200.00', 'reason' => 'Il giardino costa di più']);
    $sposta()->assertSessionHasNoErrors();
    $this->travelTo('2027-01-04 10:00:00');
    $e2027 = ap3fApri($this, $s);
    $gestione = $s->gestioni['Ordinaria']['g']->id;
    $nelSelettore = fn (Esercizio $e) => \Illuminate\Support\Arr::only(collect($this->actingAs($s->admin)
        ->getJson(route('admin.gestionale.fetch-capitoli-gestione', [$s->c]) . '?gestione_id=' . $gestione . '&esercizio_id=' . $e->id)->assertOk()->json())
        ->firstWhere('id', ap3fVoce($s, 'Pulizie')), ['da_sposta_spesa', 'note']);

    expect($nelSelettore($s->e->fresh()))->toBe(['da_sposta_spesa' => true, 'note' => 'Residuo da Sposta Spesa: € 200,00'])
        ->and($nelSelettore($e2027))->toBe(['da_sposta_spesa' => false, 'note' => 'Disp: € 1.230,00']);

    // La pagina del piano: Pulizie scoperta nel piano 2026 per lo spostamento; nel piano 2027 (solo Giardino) scoperta, ma non per uno spostamento.
    $piano2027 = PianoRate::create(['condominio_id' => $s->c->id, 'gestione_id' => $gestione, 'esercizio_id' => $e2027->id,
        'nome' => 'Preventivo 2027', 'tipo' => 'ordinario', 'stato' => 'bozza', 'numero_rate' => 4, 'attivo' => true]);
    $piano2027->capitoli()->attach(ap3fVoce($s, 'Giardino'), ['importo' => null, 'note' => null]);
    $orfano = fn (Esercizio $e, PianoRate $p) => collect($this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.piani-rate.show', [$s->c, $e, $p]))
        ->assertOk()->viewData('page')['props']['copertura']['orfani'])->firstWhere('id', ap3fVoce($s, 'Pulizie'));
    expect($orfano($s->e->fresh(), $s->piano('Preventivo 2026'))['da_sposta_spesa'])->toBeTrue()
        ->and($orfano($e2027, $piano2027)['da_sposta_spesa'])->toBeFalse();

    $sposta()->assertSessionHasErrors(['piano' => 'Il piano è dell\'esercizio «Esercizio 2026», terminato: si incassa e si emette, ma non si cambia.']);
    expect(DB::table('budget_movements')->count())->toBe(1);
});
