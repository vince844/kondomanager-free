<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, decisione 1274 (1), rilievi M1, B5 e M4 dello scettico della tappa 2: la fattura mista, con la scelta dell'amministratore.
 *
 * Il caso: l'idraulico fattura € 300,00 per la colonna rotta, urgente e fuori preventivo (la finestra «Fuori preventivo» con `gestione_corrente`), più
 * € 220,00 su «Manutenzione ordinaria», che ha un preventivo di € 100,00: € 120,00 oltre il preventivo.
 * - «Lavori urgenti»: non cambia niente da prima, la fattura si ratifica tutta (lo sforo è € 300,00 + € 120,00 = € 420,00).
 * - «Spesa ordinaria oltre il preventivo»: la spesa urgente si ratifica comunque (art. 1135 c.c.), con i due compiti, e la cifra da ratificare è
 *   € 300,00; i € 120,00 stanno in `override_budget.parte_con_il_rendiconto` e si approvano con il rendiconto.
 * - Il server non si fida della pagina: `strada = rendiconto` sull'intero sforo con l'imprevisto urgente è RIFIUTATO (non diventa urgente: la richiesta a
 *   mano non dice quale parte sia urgente, e la motivazione dell'urgenza sarebbe una dichiarazione che l'amministratore non ha fatto); la parte a parte
 *   senza l'imprevisto è rifiutata; la cifra da ratificare la riscrive il server dalle righe.
 * - Una scheda per voce nella pagina del piano dei conti (M4), con l'elenco delle fatture.
 *
 * Che cosa non copre: la finestra a video (`ModalOverrideBudgetFatturaMista.test.ts`).
 */

use App\Events\Gestionale\FatturaRegistrata;
use App\Http\Controllers\Assemblee\RatificaPerLePagine;
use App\Listeners\Gestionale\SyncScadenziarioWithFattura;
use App\Models\Evento;
use App\Models\Gestionale\FatturaPassiva;
use App\Services\Assemblee\PropostaDelPunto;
use App\Services\Gestionale\FattiDellaNota;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/SpesaNonPrevistaScenario.php';

uses(RefreshDatabase::class);

/** La scena: la gestione ordinaria con la voce «Manutenzione ordinaria» a € 100,00 di preventivo. */
function c1274Scena($t, string $strategiaImprevisto = 'conguaglio_fine_anno'): array
{
    $r = snpScenario($t);
    $r['g'] = $r['s']->gestioni['Ordinaria 2026']['g'];
    $r['pc'] = $r['s']->gestioni['Ordinaria 2026']['pc'];
    $s = $r['s'];
    $t->actingAs($s->admin)->post(route('admin.gestionale.esercizi.piani-conti.conti.store', [$s->c, $s->e, $r['pc']]), [
        'nome' => 'Manutenzione ordinaria', 'codice' => '', 'default_fornitore_id' => null, 'tipo_spesa' => 'standard', 'tipo' => 'spesa', 'importo' => '100,00', 'descrizione' => '', 'note' => '',
        'parent_id' => null, 'tabella_millesimale_id' => $s->tabelle['Proprietà']->id, 'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0, 'percentuale_usufruttuario' => 0,
        'isCapitolo' => false, 'isSottoConto' => false, 'richiedeGiaVersato' => false,
    ])->assertSessionHasNoErrors();
    $r['voce'] = \App\Models\Gestionale\Conto::where('piano_conto_id', $r['pc']->id)->where('nome', 'Manutenzione ordinaria')->sole();
    $r['finestra'] = [
        'nome_voce' => 'Riparazione colonna', 'tabella_millesimale_id' => $s->tabelle['Proprietà']->id, 'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0,
        'percentuale_usufruttuario' => 0, 'show_advanced_percentages' => false, 'origine_decisionale' => 'gestione_corrente', 'data_assemblea' => '',
        'strategia_rientro' => $strategiaImprevisto, 'fondo_patrimoniale_id' => null, 'motivazione_urgenza' => 'Colonna di scarico rotta, allagamento in corso',
        'tipo_ripartizione' => 'millesimale', 'is_ordinario' => true, 'richiede_copertura' => true, 'motivazione_sforo' => 'Colonna di scarico rotta, allagamento in corso',
    ];

    return $r;
}

/** La registrazione dalla rotta vera: la riga «Fuori preventivo» da € 300,00 e la riga della manutenzione da € 220,00 (€ 120,00 oltre il preventivo). */
function c1274Registra($t, array $r, ?array $override, string $num = 'FT-IDR', array $extra = [])
{
    $s = $r['s'];

    return $t->actingAs($s->admin)->post(route('admin.gestionale.fatture.store', [$s->c]), array_merge([
        'fornitore_id' => $r['fornitoreId'], 'esercizio_id' => $s->e->id, 'gestione_id' => $r['g']->id, 'tipo_documento' => 'fattura', 'numero_documento' => $num,
        'data_documento' => '2026-10-20', 'data_scadenza' => '2026-11-20', 'modalita_pagamento' => 'bonifico', 'stato_approvazione' => 'approvata',
        'dati_extra' => ['fiscal' => [], 'competenza' => null, 'log_legale_sopravvenienza' => $r['finestra'], 'override_budget' => $override],
        'righe' => [
            ['descrizione' => 'Riparazione colonna', 'importo_imponibile' => 300.00, 'aliquota_iva' => 0, 'conto_id' => null, 'is_sopravvenienza' => true],
            ['descrizione' => 'Manutenzione ordinaria', 'importo_imponibile' => 220.00, 'aliquota_iva' => 0, 'conto_id' => $r['voce']->id, 'is_sopravvenienza' => false],
        ],
    ], $extra));
}

/** La giustificazione come la compone la pagina con la scelta «Lavori urgenti»: tutta la fattura, € 300,00 + € 120,00. */
function c1274ScelgoUrgenti(array $r): array
{
    return ['motivazione' => 'Colonna di scarico rotta, allagamento in corso — pulizie dopo il cantiere', 'importo_sforo' => 42000, 'budget_residuo_al_momento' => -12000,
        'timestamp' => '2026-10-20T10:00:00.000Z', 'strategia_rientro' => $r['finestra']['strategia_rientro'], 'fondo_patrimoniale_id' => null];
}

/** La giustificazione come la compone la pagina con la scelta «Spesa ordinaria oltre il preventivo»: la spesa urgente da ratificare e la parte a parte. */
function c1274ScelgoRendiconto(array $r, string $nota = 'aumento ISTAT'): array
{
    return ['motivazione' => $r['finestra']['motivazione_urgenza'], 'importo_sforo' => 30000, 'timestamp' => '2026-10-20T10:00:00.000Z',
        'strategia_rientro' => $r['finestra']['strategia_rientro'], 'fondo_patrimoniale_id' => null,
        'parte_con_il_rendiconto' => ['importo' => 12000, 'nota' => $nota, 'budget_residuo_al_momento' => -12000]];
}

function c1274Fattura(string $num = 'FT-IDR'): FatturaPassiva
{
    return FatturaPassiva::where('numero_documento', $num)->sole();
}

function c1274Compiti(array $r, FatturaPassiva $f): array
{
    (new SyncScadenziarioWithFattura())->handle(new FatturaRegistrata($f, $r['s']->admin->id));

    return ['convocazione' => Evento::where('meta->type', 'convocazione_urgenza')->count(), 'ratifica' => Evento::where('meta->type', 'ratifica_sforo')->count()];
}

beforeEach(function () {
    Event::fake([FatturaRegistrata::class]);
});

it('M1, «Lavori urgenti»: come prima, la fattura si ratifica tutta (€ 420,00), i due compiti, nessuna parte con il rendiconto', function () {
    $r = c1274Scena($this);

    c1274Registra($this, $r, c1274ScelgoUrgenti($r))->assertSessionHasNoErrors();

    $f = c1274Fattura();
    expect($f->stato_approvazione)->toBe('sforo_motivato')
        ->and((int) $f->dati_extra['override_budget']['importo_sforo'])->toBe(42000)
        ->and($f->parteConIlRendiconto())->toBeNull()
        ->and($f->haLaParteConIlRendiconto())->toBeFalse()
        ->and(RatificaPerLePagine::sforo($f)['oltre'])->toBe(42000)
        ->and(c1274Compiti($r, $f))->toBe(['convocazione' => 1, 'ratifica' => 1]);
});

it('M1, «Spesa ordinaria»: la spesa urgente si ratifica comunque (€ 300,00, con i due compiti), la parte di € 120,00 si approva con il rendiconto', function () {
    $r = c1274Scena($this);

    c1274Registra($this, $r, c1274ScelgoRendiconto($r))->assertSessionHasNoErrors();

    $f = c1274Fattura();
    $override = $f->dati_extra['override_budget'];
    expect($f->stato_approvazione)->toBe('sforo_motivato')
        ->and($override)->not->toHaveKey('strada')
        ->and((int) $override['importo_sforo'])->toBe(30000)
        ->and($override['motivazione'])->toBe('Colonna di scarico rotta, allagamento in corso')
        ->and($override['strategia_rientro'])->toBe('conguaglio_fine_anno')
        ->and($f->parteConIlRendiconto())->toBe(['importo' => 12000, 'nota' => 'aumento ISTAT', 'budget_residuo_al_momento' => -12000])
        ->and($f->eSforoOrdinario())->toBeFalse()
        ->and($f->haLaParteConIlRendiconto())->toBeTrue()
        // I compiti della ratifica nascono, come per ogni spesa urgente.
        ->and(c1274Compiti($r, $f))->toBe(['convocazione' => 1, 'ratifica' => 1]);

    // La cifra da ratificare è € 300,00, non € 420,00 o € 520,00: la riga della pagina, il punto dell'ordine del giorno, la nota del rendiconto.
    expect(RatificaPerLePagine::sforo($f)['oltre'])->toBe(30000)
        ->and(RatificaPerLePagine::perLaRiga($f, []))->toMatchArray(['aspetta_la_ratifica' => true, 'ratifica' => 'da_ratificare', 'oltre_il_preventivo' => true, 'parte_con_il_rendiconto' => 12000]);
    $punto = PropostaDelPunto::perLaScheda($f);
    expect($punto['importo'])->toBe(30000)->and($punto['testo'])->toContain('€ 300,00')->and($punto['testo'])->not->toContain('€ 520,00');
    $nota = FattiDellaNota::q5($f->esercizio);
    $frase = str_replace(FattiDellaNota::SPAZIO, ' ', $nota['frase']);
    expect($frase)->toContain('€ 300,00')->toContain('€ 120,00')->toContain('si approvano con il rendiconto')
        ->and(str_replace(FattiDellaNota::SPAZIO, ' ', $nota['voto']))->toBe('La ratifica della spesa urgente di € 300,00 fuori preventivo.');

    // Il registro dice le due cose.
    $riga = DB::table('registro_modifiche')->where('oggetto_tipo', 'fattura_passiva')->where('oggetto_id', $f->id)->orderBy('id')->first();
    expect($riga->riepilogo)->toContain('€ 300,00 da ratificare')->toContain('€ 120,00 oltre il preventivo che si approvano con il rendiconto');

    // Lo sforo ordinario, per la tappa 4, comprende anche questa fattura.
    expect(FatturaPassiva::sforiOrdinariDellEsercizio($f->esercizio_id)->pluck('id')->all())->toBe([$f->id]);
});

it('M1, la copertura della voce conta la parte con il rendiconto come attesa del conguaglio, una volta sola, anche con la rata integrativa per la spesa urgente', function () {
    $r = c1274Scena($this, 'rata_integrativa');
    c1274Registra($this, $r, c1274ScelgoRendiconto($r))->assertSessionHasNoErrors();

    // La voce «Manutenzione ordinaria»: speso € 220,00 sopra il preventivo di € 100,00. Solo i € 120,00 oltre il preventivo aspettano il conguaglio; il
    // resto, € 100,00, è il preventivo e il piano nuovo lo chiede (rilievo A3: prima la copertura contava la riga intera e il residuo era zero). Con la
    // strategia dell'imprevisto (rata integrativa) sulla riga della voce, la copertura sarebbe zero e il piano nuovo chiederebbe € 220,00.
    $voci = collect(snpSelettore($this, $r));
    $manutenzione = $voci->firstWhere('id', $r['voce']->id);
    expect($manutenzione['speso_reale'])->toEqual(220)->and($manutenzione['residuo'])->toEqual(100);

    // La riga della spesa urgente tiene la strategia della sua finestra.
    $extra = c1274Fattura()->dati_extra;
    expect(FatturaPassiva::strategiaDellaRigaInSforo($extra, true))->toBe('rata_integrativa')
        ->and(FatturaPassiva::strategiaDellaRigaInSforo($extra, false))->toBe('conguaglio_fine_anno');
});

it('B5, il server non si fida della pagina: «solo rendiconto» sull\'intero sforo con l\'imprevisto urgente è rifiutato, e niente si scrive', function () {
    $r = c1274Scena($this);

    c1274Registra($this, $r, ['strada' => 'rendiconto', 'motivazione' => 'aumento ISTAT', 'importo_sforo' => 42000, 'strategia_rientro' => 'conguaglio_fine_anno'])
        ->assertSessionHasErrors('dati_extra.override_budget.strada');

    expect(FatturaPassiva::where('condominio_id', $r['s']->c->id)->count())->toBe(0);
});

it('B5, la parte a parte senza una spesa urgente nella fattura è rifiutata; con la delibera al posto dell\'urgenza anche', function () {
    $r = c1274Scena($this);

    // Senza la finestra «Fuori preventivo»: solo la riga della voce.
    $s = $r['s'];
    $this->actingAs($s->admin)->post(route('admin.gestionale.fatture.store', [$s->c]), [
        'fornitore_id' => $r['fornitoreId'], 'esercizio_id' => $s->e->id, 'gestione_id' => $r['g']->id, 'tipo_documento' => 'fattura', 'numero_documento' => 'FT-SOLA',
        'data_documento' => '2026-10-20', 'data_scadenza' => '2026-11-20', 'modalita_pagamento' => 'bonifico', 'stato_approvazione' => 'approvata',
        'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => c1274ScelgoRendiconto($r)],
        'righe' => [['descrizione' => 'Manutenzione ordinaria', 'importo_imponibile' => 220.00, 'aliquota_iva' => 0, 'conto_id' => $r['voce']->id, 'is_sopravvenienza' => false]],
    ])->assertSessionHasErrors('dati_extra.override_budget.parte_con_il_rendiconto');

    // Con la delibera dell'assemblea: la spesa fuori preventivo è già deliberata, non c'è niente da ratificare.
    $r['finestra'] = array_merge($r['finestra'], ['origine_decisionale' => 'delibera_assembleare', 'data_assemblea' => '2026-10-15', 'is_ordinario' => false, 'motivazione_urgenza' => '']);
    c1274Registra($this, $r, array_merge(c1274ScelgoRendiconto($r), ['motivazione' => 'Spesa deliberata dall\'assemblea']), 'FT-DELIBERA')->assertSessionHasErrors('dati_extra.override_budget.parte_con_il_rendiconto');

    expect(FatturaPassiva::where('condominio_id', $s->c->id)->count())->toBe(0);
});

it('B5, la cifra da ratificare la riscrive il server dalle righe, qualunque cifra mandi la pagina', function () {
    $r = c1274Scena($this);
    $override = c1274ScelgoRendiconto($r);
    $override['importo_sforo'] = 99999;

    c1274Registra($this, $r, $override)->assertSessionHasNoErrors();

    expect((int) c1274Fattura()->dati_extra['override_budget']['importo_sforo'])->toBe(30000);
});

it('M4, una scheda per voce: due fatture ordinarie oltre il preventivo portano lo speso a € 2.820,00, una scheda da € 420,00 con l\'elenco delle fatture', function () {
    $r = snpScenario($this);
    $r['g'] = $r['s']->gestioni['Ordinaria 2026']['g'];
    $r['pc'] = $r['s']->gestioni['Ordinaria 2026']['pc'];
    $st = $r['s'];
    $this->actingAs($st->admin)->post(route('admin.gestionale.esercizi.piani-conti.conti.store', [$st->c, $st->e, $r['pc']]), [
        'nome' => 'Pulizia scale', 'codice' => '', 'default_fornitore_id' => null, 'tipo_spesa' => 'standard', 'tipo' => 'spesa', 'importo' => '2.400,00', 'descrizione' => '', 'note' => '',
        'parent_id' => null, 'tabella_millesimale_id' => $st->tabelle['Proprietà']->id, 'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0, 'percentuale_usufruttuario' => 0,
        'isCapitolo' => false, 'isSottoConto' => false, 'richiedeGiaVersato' => false,
    ])->assertSessionHasNoErrors();
    $pulizia = \App\Models\Gestionale\Conto::where('piano_conto_id', $r['pc']->id)->where('nome', 'Pulizia scale')->sole();

    $fattura = fn (float $euro, array $override, string $num) => $this->actingAs($st->admin)->post(route('admin.gestionale.fatture.store', [$st->c]), [
        'fornitore_id' => $r['fornitoreId'], 'esercizio_id' => $st->e->id, 'gestione_id' => $r['g']->id, 'tipo_documento' => 'fattura', 'numero_documento' => $num,
        'data_documento' => '2026-10-20', 'data_scadenza' => '2026-11-20', 'modalita_pagamento' => 'bonifico', 'stato_approvazione' => 'approvata',
        'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => $override],
        'righe' => [['descrizione' => 'Pulizia', 'importo_imponibile' => $euro, 'aliquota_iva' => 0, 'conto_id' => $pulizia->id, 'is_sopravvenienza' => false]],
    ])->assertSessionHasNoErrors();
    // Lo speso arriva a € 2.820,00: la prima fattura € 2.520,00 (€ 120,00 oltre, con la nota), la seconda € 300,00 (altri € 300,00, senza nota).
    $fattura(2520.00, ['strada' => 'rendiconto', 'motivazione' => 'aumento ISTAT', 'importo_sforo' => 12000, 'strategia_rientro' => 'conguaglio_fine_anno'], 'FT-1');
    $fattura(300.00, ['strada' => 'rendiconto', 'motivazione' => '', 'importo_sforo' => 30000, 'strategia_rientro' => 'conguaglio_fine_anno'], 'FT-2');

    $pagina = $this->actingAs($st->admin)->get(route('admin.gestionale.esercizi.piani-conti.show', [$st->c, $st->e, $r['pc']]))->assertOk()->viewData('page')['props'];
    $schede = [];
    $cerca = function ($nodo) use (&$cerca, &$schede, $pulizia) {
        if (! is_array($nodo)) {
            return;
        }
        if (($nodo['id'] ?? null) === $pulizia->id && array_key_exists('strategie_sforo', $nodo)) {
            $schede = $nodo['strategie_sforo'];
        }
        foreach ($nodo as $figlio) {
            $cerca($figlio);
        }
    };
    $cerca($pagina);

    expect($schede)->toHaveCount(1)
        ->and($schede[0]['importo'])->toBe(42000)
        ->and($schede[0]['strategia'])->toBe('conguaglio_fine_anno')
        ->and($schede[0]['fatture'])->toHaveCount(2)
        ->and(collect($schede[0]['fatture'])->map(fn ($f) => [$f['numero'], $f['data'], $f['importo'], $f['strada'], $f['nota']])->all())->toBe([
            ['FT-1', '20/10/2026', 252000, 'rendiconto', 'aumento ISTAT'],
            ['FT-2', '20/10/2026', 30000, 'rendiconto', null],
        ])
        // B4: la nota vuota non lascia un paragrafo vuoto; con una nota scritta, è quella.
        ->and($schede[0]['motivazione'])->toBe('aumento ISTAT');
});

/*
 * Secondo giro di correzioni della tappa 2 (rilievi A1, A2 e A3 dello scettico delle correzioni, decisi da chi coordina).
 */

/** Il condominio della mista con in più la voce «Pulizia scale» a € 1.000,00 di preventivo (la voce che non sfora). */
function c1274ConLaPulizia($t): array
{
    $r = c1274Scena($t);
    $s = $r['s'];
    $t->actingAs($s->admin)->post(route('admin.gestionale.esercizi.piani-conti.conti.store', [$s->c, $s->e, $r['pc']]), [
        'nome' => 'Pulizia scale', 'codice' => '', 'default_fornitore_id' => null, 'tipo_spesa' => 'standard', 'tipo' => 'spesa', 'importo' => '1.000,00', 'descrizione' => '', 'note' => '',
        'parent_id' => null, 'tabella_millesimale_id' => $s->tabelle['Proprietà']->id, 'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0, 'percentuale_usufruttuario' => 0,
        'isCapitolo' => false, 'isSottoConto' => false, 'richiedeGiaVersato' => false,
    ])->assertSessionHasNoErrors();
    $r['pulizia'] = \App\Models\Gestionale\Conto::where('piano_conto_id', $r['pc']->id)->where('nome', 'Pulizia scale')->sole();

    return $r;
}

/** Il residuo di una voce nel selettore del piano nuovo, in euro. */
function c1274Residuo($t, array $r, int $contoId)
{
    return collect(snpSelettore($t, $r))->firstWhere('id', $contoId)['residuo'] ?? null;
}

it('A3: una fattura con due righe, una su una voce dentro il preventivo e una su una voce oltre: conta solo la parte oltre il preventivo', function () {
    $r = c1274ConLaPulizia($this);
    $s = $r['s'];

    // La pulizia da € 200,00 (preventivo € 1.000,00, dentro) e la manutenzione da € 220,00 (preventivo € 100,00, € 120,00 oltre), con la strada ordinaria.
    $this->actingAs($s->admin)->post(route('admin.gestionale.fatture.store', [$s->c]), [
        'fornitore_id' => $r['fornitoreId'], 'esercizio_id' => $s->e->id, 'gestione_id' => $r['g']->id, 'tipo_documento' => 'fattura', 'numero_documento' => 'FT-DUE',
        'data_documento' => '2026-10-20', 'data_scadenza' => '2026-11-20', 'modalita_pagamento' => 'bonifico', 'stato_approvazione' => 'approvata',
        'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => ['strada' => 'rendiconto', 'motivazione' => 'aumento ISTAT', 'importo_sforo' => 12000,
            'strategia_rientro' => 'conguaglio_fine_anno']],
        'righe' => [
            ['descrizione' => 'Pulizia', 'importo_imponibile' => 200.00, 'aliquota_iva' => 0, 'conto_id' => $r['pulizia']->id, 'is_sopravvenienza' => false],
            ['descrizione' => 'Manutenzione', 'importo_imponibile' => 220.00, 'aliquota_iva' => 0, 'conto_id' => $r['voce']->id, 'is_sopravvenienza' => false],
        ],
    ])->assertSessionHasNoErrors();

    // La pulizia non sfora: la riga non è una copertura, e il piano nuovo la chiede tutta (€ 1.000,00, il suo preventivo; prima € 800,00).
    // La manutenzione sfora di € 120,00: il piano chiede € 100,00 (il suo preventivo; prima zero).
    expect(c1274Residuo($this, $r, $r['pulizia']->id))->toEqual(1000)
        ->and(c1274Residuo($this, $r, $r['voce']->id))->toEqual(100);
});

it('A1: la mista, poi «Paga per l\'urgenza»: il residuo della manutenzione e la Dashboard non cambiano; la riga dell\'imprevisto esce come per l\'urgente puro', function () {
    $r = c1274Scena($this);
    $s = $r['s'];
    c1274Registra($this, $r, c1274ScelgoRendiconto($r))->assertSessionHasNoErrors();
    $f = c1274Fattura();

    $dashboard = fn () => $this->actingAs($s->admin)->get("/admin/gestionale/{$s->c->id}")->assertOk()->viewData('page')['props']['copertura'];
    $righeInSforo = fn () => DB::table('righe_fattura')->join('fatture_passive', 'fatture_passive.id', '=', 'righe_fattura.fattura_passiva_id')
        ->where(FatturaPassiva::condizioneSforoPerLaCopertura())->orderBy('righe_fattura.id')->pluck('righe_fattura.descrizione')->all();

    // Prima: la fattura è in sforo, tutte e due le righe sono nella copertura; i € 120,00 oltre il preventivo aspettano il conguaglio, il piano chiede € 100,00.
    $prima = $dashboard();
    expect($righeInSforo())->toBe(['Riparazione colonna', 'Manutenzione ordinaria'])
        ->and(c1274Residuo($this, $r, $r['voce']->id))->toEqual(100);

    // «Paga per l'urgenza»: da `sforo_motivato` ad `approvata`, con la nota dello sblocco.
    $this->actingAs($s->admin)->post(route('admin.gestionale.fatture.approva-sforo', [$s->c, $f]), ['note' => 'Colonna rotta'])->assertSessionHasNoErrors();
    expect($f->fresh()->stato_approvazione)->toBe('approvata');

    // Dopo: la parte con il rendiconto resta nella copertura (la manutenzione, € 120,00, non cade nel deficit); la riga dell'imprevisto no, come la riga
    // di una spesa urgente pura dopo lo stesso passo (decisione 1274 (1)).
    $dopo = $dashboard();
    expect($righeInSforo())->toBe(['Manutenzione ordinaria'])
        ->and(c1274Residuo($this, $r, $r['voce']->id))->toEqual(100)
        // La copertura virtuale della Dashboard: prima la manutenzione (€ 120,00) e l'imprevisto (€ 300,00), dopo la sola manutenzione.
        ->and($prima['virtuale'])->toBe(42000)->and($dopo['virtuale'])->toBe(12000);
});

it('A2: dopo «Paga per l\'urgenza» il punto proposto chiede la ratifica di € 300,00, non di € 520,00', function () {
    $r = c1274Scena($this);
    $s = $r['s'];
    c1274Registra($this, $r, c1274ScelgoRendiconto($r))->assertSessionHasNoErrors();
    $f = c1274Fattura();
    $this->actingAs($s->admin)->post(route('admin.gestionale.fatture.approva-sforo', [$s->c, $f]), ['note' => 'Colonna rotta'])->assertSessionHasNoErrors();
    $f = $f->fresh();

    $punto = PropostaDelPunto::perLaScheda($f);
    expect($punto['importo'])->toBe(30000)
        ->and($punto['testo'])->toContain('Comunicazione dei lavori urgenti e ratifica della spesa urgente fuori preventivo di € 300,00')
        ->and($punto['testo'])->not->toContain('€ 520,00');

    $punti = (new ReflectionMethod(\App\Services\Assemblee\ProposteDellOrdineDelGiorno::class, 'dalProgramma'))->invoke(null, $s->c);
    $dellaFattura = collect($punti)->filter(fn ($p) => $p['chiave_fonte'] === 'fattura:'.$f->id)->values();
    expect($dellaFattura)->toHaveCount(1)->and($dellaFattura[0]['importo'])->toBe(30000)->and($dellaFattura[0]['testo'])->not->toContain('€ 520,00');
});

/*
 * Rilievo M1 dello scettico delle correzioni: la cifra della parte con il rendiconto la calcola il server dalle righe, la cifra della pagina non conta.
 */

it('M1: la voce già oltre il preventivo di € 50,00 porta in questa fattura € 220,00 con il rendiconto, non € 270,00; una richiesta a mano con 999999999 dà la cifra vera', function () {
    $r = c1274Scena($this);
    $s = $r['s'];

    // Una bolletta di prima, registrata con il rendiconto: la manutenzione (preventivo € 100,00) è già a € 150,00, oltre di € 50,00.
    $this->actingAs($s->admin)->post(route('admin.gestionale.fatture.store', [$s->c]), [
        'fornitore_id' => $r['fornitoreId'], 'esercizio_id' => $s->e->id, 'gestione_id' => $r['g']->id, 'tipo_documento' => 'fattura', 'numero_documento' => 'FT-PRIMA',
        'data_documento' => '2026-09-10', 'data_scadenza' => '2026-10-10', 'modalita_pagamento' => 'bonifico', 'stato_approvazione' => 'approvata',
        'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => ['strada' => 'rendiconto', 'motivazione' => '', 'importo_sforo' => 5000, 'strategia_rientro' => 'conguaglio_fine_anno']],
        'righe' => [['descrizione' => 'Manutenzione ordinaria', 'importo_imponibile' => 150.00, 'aliquota_iva' => 0, 'conto_id' => $r['voce']->id, 'is_sopravvenienza' => false]],
    ])->assertSessionHasNoErrors();

    // La mista della pagina vecchia: la cifra con lo sforo di prima (€ 220,00 + € 50,00 = € 270,00) e, a mano, una cifra assurda.
    $override = c1274ScelgoRendiconto($r);
    $override['parte_con_il_rendiconto']['importo'] = 999999999;
    c1274Registra($this, $r, $override)->assertSessionHasNoErrors();

    $f = c1274Fattura();
    expect($f->parteConIlRendiconto()['importo'])->toBe(22000)
        ->and((int) $f->dati_extra['override_budget']['importo_sforo'])->toBe(30000);
});

it('M1: una parte con il rendiconto senza nessuna voce oltre il preventivo è rifiutata, e niente si scrive', function () {
    $r = c1274ConLaPulizia($this);
    $s = $r['s'];

    // Una sola riga ordinaria, dentro il preventivo della pulizia (€ 200,00 su € 1.000,00), più l'imprevisto: niente da approvare con il rendiconto.
    $this->actingAs($s->admin)->post(route('admin.gestionale.fatture.store', [$s->c]), [
        'fornitore_id' => $r['fornitoreId'], 'esercizio_id' => $s->e->id, 'gestione_id' => $r['g']->id, 'tipo_documento' => 'fattura', 'numero_documento' => 'FT-DENTRO',
        'data_documento' => '2026-10-20', 'data_scadenza' => '2026-11-20', 'modalita_pagamento' => 'bonifico', 'stato_approvazione' => 'approvata',
        'dati_extra' => ['fiscal' => [], 'competenza' => null, 'log_legale_sopravvenienza' => $r['finestra'], 'override_budget' => c1274ScelgoRendiconto($r)],
        'righe' => [
            ['descrizione' => 'Riparazione colonna', 'importo_imponibile' => 300.00, 'aliquota_iva' => 0, 'conto_id' => null, 'is_sopravvenienza' => true],
            ['descrizione' => 'Pulizia', 'importo_imponibile' => 200.00, 'aliquota_iva' => 0, 'conto_id' => $r['pulizia']->id, 'is_sopravvenienza' => false],
        ],
    ])->assertSessionHasErrors('dati_extra.override_budget.parte_con_il_rendiconto');

    expect(FatturaPassiva::where('condominio_id', $s->c->id)->count())->toBe(0);
});

/*
 * Rilievo M3 dello scettico delle correzioni: la riga «Fuori preventivo» ha la strategia della sua finestra in tutti i lettori della copertura, e nella
 * mista il server copia strategia, fondo e motivazione dai dati della finestra.
 */

it('M3: l\'imprevisto deliberato con la rata integrativa, più la manutenzione con «Spesa ordinaria»: la voce dell\'imprevisto resta da chiedere (€ 500,00) nel selettore del piano, come dice la Dashboard', function () {
    $r = c1274Scena($this, 'rata_integrativa');
    $s = $r['s'];
    $r['finestra'] = array_merge($r['finestra'], ['origine_decisionale' => 'delibera_assembleare', 'data_assemblea' => '2026-10-15', 'is_ordinario' => false,
        'motivazione_urgenza' => '', 'motivazione_sforo' => 'Deliberato dall\'assemblea']);

    // L'imprevisto è deliberato (niente da ratificare): la fattura ha la sola strada ordinaria sull'intero, e il server forza il conguaglio su tutto lo sforo.
    $this->actingAs($s->admin)->post(route('admin.gestionale.fatture.store', [$s->c]), [
        'fornitore_id' => $r['fornitoreId'], 'esercizio_id' => $s->e->id, 'gestione_id' => $r['g']->id, 'tipo_documento' => 'fattura', 'numero_documento' => 'FT-DELIB',
        'data_documento' => '2026-10-20', 'data_scadenza' => '2026-11-20', 'modalita_pagamento' => 'bonifico', 'stato_approvazione' => 'approvata',
        'dati_extra' => ['fiscal' => [], 'competenza' => null, 'log_legale_sopravvenienza' => $r['finestra'],
            'override_budget' => ['strada' => 'rendiconto', 'motivazione' => 'aumento ISTAT', 'importo_sforo' => 12000, 'strategia_rientro' => 'conguaglio_fine_anno']],
        'righe' => [
            ['descrizione' => 'Riparazione colonna', 'importo_imponibile' => 500.00, 'aliquota_iva' => 0, 'conto_id' => null, 'is_sopravvenienza' => true],
            ['descrizione' => 'Manutenzione ordinaria', 'importo_imponibile' => 220.00, 'aliquota_iva' => 0, 'conto_id' => $r['voce']->id, 'is_sopravvenienza' => false],
        ],
    ])->assertSessionHasNoErrors();
    $f = c1274Fattura('FT-DELIB');
    expect($f->dati_extra['override_budget']['strategia_rientro'])->toBe('conguaglio_fine_anno');

    // La riga dell'imprevisto ha la strategia della sua finestra, non quella dell'intero sforo.
    expect(FatturaPassiva::strategiaDellaRigaInSforo((array) $f->dati_extra, true))->toBe('rata_integrativa')
        ->and(FatturaPassiva::strategiaDellaRigaInSforo((array) $f->dati_extra, false))->toBe('conguaglio_fine_anno');

    // La pagina di un piano della gestione («Voci da finanziare»): la voce dell'imprevisto non è coperta dal conguaglio, e il piano la chiede (€ 500,00).
    // Il selettore del piano nuovo non la mostra (le voci generate dal programma sono nascoste), la pagina del piano sì: la copertura è la stessa.
    $piano = \App\Models\Gestionale\PianoRate::create(['gestione_id' => $r['g']->id, 'condominio_id' => $s->c->id, 'esercizio_id' => $s->e->id,
        'nome' => 'Piano', 'stato' => 'bozza', 'tipo' => 'ordinario', 'numero_rate' => 1]);
    $piano->capitoli()->attach($r['voce']->id, ['importo' => 10000]);
    $orfani = collect($this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.piani-rate.show', [$s->c, $s->e, $piano]))->assertOk()->viewData('page')['props']['copertura']['orfani']);
    $imprevisto = \App\Models\Gestionale\Conto::where('piano_conto_id', $r['pc']->id)->where('is_tecnico', true)->where('parent_id', '!=', null)->sole();
    expect($orfani->firstWhere('id', $imprevisto->id)['importo'] ?? null)->toBe(50000);
});

it('M3: nella mista il server copia strategia, fondo e motivazione dai dati della finestra «Fuori preventivo», qualunque cosa mandi la pagina', function () {
    $r = c1274Scena($this, 'rata_integrativa');
    $override = c1274ScelgoRendiconto($r);
    // La richiesta a mano manda altro nell'override: il server legge la finestra.
    $override['strategia_rientro'] = 'conguaglio_fine_anno';
    $override['fondo_patrimoniale_id'] = null;
    $override['motivazione'] = 'una frase diversa';

    c1274Registra($this, $r, $override)->assertSessionHasNoErrors();

    $o = c1274Fattura()->dati_extra['override_budget'];
    expect($o['strategia_rientro'])->toBe('rata_integrativa')
        ->and($o['motivazione'])->toBe('Colonna di scarico rotta, allagamento in corso')
        ->and($o['fondo_patrimoniale_id'])->toBeNull();
});

/*
 * Rilievo B2 dello scettico delle correzioni: le frasi della mista nominano le cose giuste.
 */

it('B2: con la riga della voce ordinaria per prima, il punto dice «per riparazione colonna» (la spesa urgente), e Q5 nomina solo la voce ordinaria per i € 120,00', function () {
    $r = c1274Scena($this);
    $righe = [
        ['descrizione' => 'Manutenzione ordinaria', 'importo_imponibile' => 220.00, 'aliquota_iva' => 0, 'conto_id' => $r['voce']->id, 'is_sopravvenienza' => false],
        ['descrizione' => 'Riparazione colonna', 'importo_imponibile' => 300.00, 'aliquota_iva' => 0, 'conto_id' => null, 'is_sopravvenienza' => true],
    ];
    c1274Registra($this, $r, c1274ScelgoRendiconto($r), 'FT-IDR', ['righe' => $righe])->assertSessionHasNoErrors();
    $f = c1274Fattura();

    $punto = PropostaDelPunto::perLaScheda($f);
    expect($punto['testo'])->toContain('€ 300,00 per riparazione colonna')->and($punto['testo'])->not->toContain('per manutenzione ordinaria');

    $frase = str_replace(FattiDellaNota::SPAZIO, ' ', FattiDellaNota::q5($f->esercizio)['frase']);
    expect($frase)->toContain('€ 120,00 oltre il preventivo della voce Manutenzione ordinaria')->and($frase)->not->toContain('Riparazione colonna');
});
