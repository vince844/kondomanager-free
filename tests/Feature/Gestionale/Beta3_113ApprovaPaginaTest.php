<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';

/**
 * La pagina «Approva il 2026» (1.13.0-beta.3, tappa 5): i passi, le proprietà e i gesti intorno al clic, dalla rotta come la chiama il browser.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = be52Utente();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

function apgUrl(array $s, string $rotta = 'esercizi.approvazione', ?Esercizio $e = null): string
{
    return route('admin.gestionale.' . $rotta, ['condominio' => $s['c']->id, 'esercizio' => ($e ?? $s['e26'])->id]);
}

/** Le proprietà della pagina, lette dalla risposta; le funzioni sono già calcolate. */
function apgPagina($test, array $s, array $query = []): array
{
    $r = $test->actingAs($test->user)->get(apgUrl($s) . ($query === [] ? '' : '?' . http_build_query($query)));
    $r->assertOk();
    $r->assertInertia(fn (Assert $p) => $p->component('gestionale/esercizi/ApprovaEsercizio'));

    return $r->viewData('page')['props'];
}

it('il caso di base ha i passi con i numeri di fila, e le fatture attese (senza una riga) e il prospetto differito', function () {
    $s = chiCaso($this);
    $p = apgPagina($this, $s);

    expect($p['modo'])->toBe('approva')->and(array_column($p['passi'], 'chiave'))->toBe(['delibera', 'controlli', 'rate', 'conferma'])
        ->and($p['fatture_attese']['righe'])->toBe([])->and($p['fatture_attese']['anno'])->toBe('2026')
        ->and($p['oggetto']['il'])->toBe('il 2026')->and($p['conferma']['pulsante'])->toBe('Approva il 2026')
        ->and($p['conferma']['si_puo'])->toBeFalse()
        ->and($p['rate_non_pagate']['totale'])->toBe(20000)->and($p['rate_non_pagate']['scelta'])->toBeNull()
        ->and($p['delibera']['riparto']['esito'])->toBe('si')->and($p['delibera']['versione']['numero'])->toBe(1);

    // Con le scelte il clic si può fare, e la conferma dice il riporto.
    $q = apgPagina($this, $s, ['scelte' => json_encode(chiScelte())]);
    expect($q['conferma']['si_puo'])->toBeTrue()->and($q['conferma']['riporto']['totale'])->toBe(40000)->and($q['conferma']['riporto']['persone'])->toBe(2);
});

it('il prospetto arriva differito, con la forma del suo docblock, e le fatture attese con quella delle fatture', function () {
    $s = chiCaso($this);
    $r = $this->actingAs($this->user)->get(apgUrl($s));
    $r->assertOk();
    $r->assertInertia(fn (Assert $p) => $p->component('gestionale/esercizi/ApprovaEsercizio')->missing('prospetto')->has('fatture_attese.righe')
        ->loadDeferredProps(fn (Assert $d) => $d->has('prospetto.da_guardare')->has('prospetto.voci')->where('prospetto.da.id', $s['e26']->id)->where('prospetto.a.id', $s['e27']->id)->has('prospetto.condomini')));
    $chiavi = array_keys($r->viewData('page')['props']['fatture_attese']);
    sort($chiavi);
    expect($chiavi)->toBe(['anno', 'anno_prima', 'confronto_non_fatto', 'righe']);
});

it('«Riporta il conguaglio» non ha il passo dei controlli: né fatture attese né prospetto', function () {
    $s = chiCaso($this, ['versione' => false]);
    cdpVersione($s['e26']->fresh(), ['riparto_approvato' => false]);
    chiApprova($this, $s);
    $this->actingAs($this->user)->post(apgUrl($s, 'esercizi.approvazione.riparto'), ['data_delibera' => '2027-02-10', 'numero_verbale' => '3'])->assertSessionHasNoErrors();
    $p = apgPagina($this, $s);

    expect($p['modo'])->toBe('riporta')->and($p['fatture_attese'])->toBeNull()->and($p['prospetto'] ?? null)->toBeNull();
});

it('con il riparto «no» il conguaglio resta una proposta e non ci sono né le scelte né le rate non pagate', function () {
    $s = chiCaso($this, ['versione' => false]);
    cdpVersione($s['e26']->fresh(), ['riparto_approvato' => false]);
    $p = apgPagina($this, $s);

    expect(array_column($p['passi'], 'chiave'))->toBe(['delibera', 'controlli', 'conferma'])->and($p['riparto'])->toBe('no')
        ->and($p['conferma']['rinviato'])->toBeTrue()->and($p['conferma']['si_puo'])->toBeTrue()->and($p['conferma']['riporto'])->toBeNull();

    $this->actingAs($this->user)->post(apgUrl($s, 'esercizi.approvazione.store'), [])->assertRedirect();
    expect(ChiusuraEsercizio::dellEsercizio($s['e26']->id)->stato)->toBe(ChiusuraEsercizio::RIPORTO_RINVIATO)->and($s['e26']->fresh()->stato)->toBe(Esercizio::APPROVATO);
});

it('con il riparto non detto la scelta è la prima carta e il clic la chiede', function () {
    $s = chiCaso($this, ['versione' => false]);
    cdpVersione($s['e26']->fresh(), ['riparto_approvato' => null]);
    $p = apgPagina($this, $s, ['scelte' => json_encode(chiScelte())]);

    expect($p['riparto'])->toBe('non_detto')->and($p['decidere']['carte'][0]['chiave'])->toBe('riparto')->and($p['decidere']['carte'][0]['da_scegliere'])->toBeTrue()
        ->and($p['decidere']['carte'][0]['avviso'])->toContain('art. 63')->and($p['conferma']['si_puo'])->toBeFalse()
        ->and($p['delibera']['riparto']['esito'])->toBe('non_detto');

    $this->actingAs($this->user)->post(apgUrl($s, 'esercizi.approvazione.store'), ['scelte' => chiScelte()])->assertSessionHasErrors('rifiuto');
    expect(ChiusuraEsercizio::count())->toBe(0);

    $aspetta = apgPagina($this, $s, ['scelte' => json_encode(chiScelte(['riparto' => 'aspetta']))]);
    expect($aspetta['conferma']['rinviato'])->toBeTrue()->and($aspetta['conferma']['si_puo'])->toBeTrue();
});

it('il clic approva, porta all\'elenco con la riga verde e un rifiuto non scrive niente', function () {
    $s = chiCaso($this);
    $this->actingAs($this->user)->post(apgUrl($s, 'esercizi.approvazione.store'), ['scelte' => []])->assertSessionHasErrors('rifiuto');
    expect(ChiusuraEsercizio::count())->toBe(0);

    $this->actingAs($this->user)->post(apgUrl($s, 'esercizi.approvazione.store'), ['scelte' => chiScelte()])
        ->assertRedirect(route('admin.gestionale.esercizi.index', $s['c']->id))->assertSessionHas('esercizio_approvato');
    expect($s['e26']->fresh()->stato)->toBe(Esercizio::APPROVATO);

    // Approvato e riportato: la pagina non c'è più, e si torna all'elenco con la frase.
    $this->actingAs($this->user)->get(apgUrl($s))->assertRedirect(route('admin.gestionale.esercizi.index', $s['c']->id));
});

it('l\'esercizio in corso non si approva: la pagina torna all\'elenco con la frase', function () {
    $s = chiCaso($this);
    \Illuminate\Support\Facades\DB::table('esercizi')->where('id', $s['e26']->id)->update(['stato' => Esercizio::IN_CORSO]);
    $this->actingAs($this->user)->get(apgUrl($s))->assertRedirect(route('admin.gestionale.esercizi.index', $s['c']->id));
});

it('«Annulla l\'approvazione» vuole il motivo, e «Rifai le scelte» riapre la pagina con le scelte di prima', function () {
    $s = chiCaso($this);
    chiApprova($this, $s);
    $this->actingAs($this->user)->post(apgUrl($s, 'esercizi.approvazione.annulla'), [])->assertSessionHasErrors('motivo');
    expect($s['e26']->fresh()->stato)->toBe(Esercizio::APPROVATO);

    $this->actingAs($this->user)->post(apgUrl($s, 'esercizi.approvazione.rifai'))->assertRedirect(apgUrl($s));
    expect($s['e26']->fresh()->stato)->toBe(Esercizio::TERMINATO);
    $p = apgPagina($this, $s);
    expect($p['scelte']['rate_non_pagate'])->toBe('nel_saldo')->and($p['conferma']['si_puo'])->toBeTrue();

    chiApprova($this, $s);
    $this->actingAs($this->user)->post(apgUrl($s, 'esercizi.approvazione.annulla'), ['motivo' => 'errore_materiale', 'nota' => 'cifra sbagliata'])
        ->assertRedirect(route('admin.gestionale.esercizi.index', $s['c']->id));
    expect($s['e26']->fresh()->stato)->toBe(Esercizio::TERMINATO)->and(ChiusuraEsercizio::dellEsercizio($s['e26']->id))->toBeNull();
});

it('«Blocca» chiede la conferma con le righe fuori, e «Registra l\'approvazione del riparto» vuole il giorno', function () {
    $s = chiCaso($this, ['versione' => false]);
    cdpVersione($s['e26']->fresh(), ['riparto_approvato' => false]);
    chiApprova($this, $s);
    $this->actingAs($this->user)->post(apgUrl($s, 'esercizi.approvazione.blocca'))->assertSessionHasErrors('rifiuto');
    expect($s['e26']->fresh()->stato)->toBe(Esercizio::APPROVATO);

    $this->actingAs($this->user)->post(apgUrl($s, 'esercizi.approvazione.riparto'), [])->assertSessionHasErrors('data_delibera');
    $this->actingAs($this->user)->post(apgUrl($s, 'esercizi.approvazione.riparto'), ['data_delibera' => '2027-02-10', 'numero_verbale' => '3'])->assertSessionHasNoErrors();

    // Approvato il riparto, la pagina si apre in «riporta» e il clic riporta.
    $p = apgPagina($this, $s);
    expect($p['modo'])->toBe('riporta')->and(array_column($p['passi'], 'chiave'))->toBe(['rate', 'conferma'])->and($p['conferma']['pulsante'])->toBe('Riporta il conguaglio');
    $this->actingAs($this->user)->post(apgUrl($s, 'esercizi.approvazione.store'), ['scelte' => chiScelte()])->assertRedirect();
    expect(ChiusuraEsercizio::dellEsercizio($s['e26']->id)->stato)->toBe(ChiusuraEsercizio::APPROVATA);
});

// --- Le carte di «Da decidere» e le righe fuori ----------------------------------------------------------------------------------------------

/** Una riga della versione approvata resa «senza cifra», come la lascia un passaggio regolato fra le parti senza la cifra nel registro. */
function apgSenzaCifra(array $s, int $persona): void
{
    $v = \App\Models\Gestionale\RendicontoVersione::findOrFail($s['versione']->id);
    $cifre = $v->cifre;
    foreach ($cifre['conguaglio']['righe'] as $i => $r) {
        if ((int) $r['anagrafica_id'] === $persona) {
            $cifre['conguaglio']['righe'][$i]['conguaglio'] = null;
            $cifre['conguaglio']['righe'][$i]['non_disponibile'] = 'Il passaggio non ha la cifra.';
        }
    }
    \Illuminate\Support\Facades\DB::table('rendiconto_versioni')->where('id', $v->id)->update(['cifre' => json_encode($cifre)]);
}

it('le righe senza cifra stanno fuori dal riporto: la pagina le legge nella delibera e nella conferma, e «Avanti» non si ferma', function () {
    $s = chiRataDellInquilino($this);
    apgSenzaCifra($s, $s['persone']['galli']->id);
    $p = apgPagina($this, $s, ['scelte' => json_encode(chiScelte())]);

    expect($p['delibera']['fuori'])->not->toBe([])->and($p['delibera']['fuori'][0]['perche'])->toBe('proprietario_fuori')->and($p['delibera']['fuori'][0]['href'])->toContain('/rendiconto/conguaglio')
        ->and($p['conferma']['fuori'])->not->toBe([])->and($p['conferma']['blocco']['perche'])->toBe('righe_fuori')->and($p['conferma']['si_puo'])->toBeTrue();
});

it('una gestione che il nuovo esercizio non ha è una carta «Da scegliere», e il clic si ferma finché non è scelta', function () {
    $s = chiCaso($this, ['agganciata' => false]);
    $p = apgPagina($this, $s, ['scelte' => json_encode(chiScelte())]);
    $carte = array_values(array_filter($p['decidere']['carte'], fn (array $c) => $c['chiave'] === 'gestione'));

    expect($carte)->toHaveCount(1)->and($carte[0]['da_scegliere'])->toBeTrue()->and($carte[0]['possibili'])->toContain('sua')->and(array_column($p['passi'], 'chiave'))->toContain('decidere')
        ->and($p['conferma']['si_puo'])->toBeFalse();

    $con = apgPagina($this, $s, ['scelte' => json_encode(chiScelte(['gestioni' => [$s['g']->id => 'sua']]))]);
    expect($con['conferma']['si_puo'])->toBeTrue()->and($con['conferma']['gestioni_finite'][0]['dove'])->toBe('su una gestione sua');
});

it('senza l\'ordinaria nel nuovo esercizio la strada è una sola: è già scelta, la carta dice perché, e il clic va', function () {
    $s = chiCaso($this, ['agganciata' => false]);
    DB::table('esercizio_gestione')->where('esercizio_id', $s['e27']->id)->delete();
    $p = apgPagina($this, $s, ['scelte' => json_encode(chiScelte())]);
    $carta = collect($p['decidere']['carte'])->firstWhere('chiave', 'gestione');

    expect($carta['da_scegliere'])->toBeFalse()->and($carta['possibili'])->toBe(['sua'])->and($carta['scelta'])->toBe('sua')
        ->and($carta['caso'])->toContain('Il 2027 non ha una gestione ordinaria: resta su una gestione sua.')->toContain('crea prima quella del 2027')
        ->and($carta['frase'])->toContain('va su una gestione sua.')->not->toContain('ordinaria')
        ->and($p['conferma']['si_puo'])->toBeTrue()->and($p['conferma']['gestioni_finite'][0]['dove'])->toBe('su una gestione sua');

    chiApprova($this, $s);
    expect($s['e26']->fresh()->stato)->toBe(Esercizio::APPROVATO)
        ->and(DB::table('esercizio_gestione')->where('esercizio_id', $s['e27']->id)->pluck('gestione_id')->all())->toBe([$s['g']->id])
        ->and(DB::table('saldi')->whereNotNull('chiusura_id')->pluck('gestione_id')->unique()->all())->toBe([$s['g']->id]);
});

it('un inquilino senza rate ha le sue quattro scelte e «Due importi» manda l\'importo in euro, che il server porta in centesimi', function () {
    $s = chiCaso($this, ['versione' => false, 'prima_di_terminare' => function (array $s) {
        $acqua = \App\Models\Gestionale\Conto::create(['piano_conto_id' => $s['voce']->piano_conto_id, 'nome' => 'Acqua', 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => 0]);
        $tabella = \Illuminate\Support\Facades\DB::table('conto_tabella_millesimale')->where('conto_id', $s['voce']->id)->value('tabella_id');
        $ctm = \Illuminate\Support\Facades\DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $acqua->id, 'tabella_id' => $tabella, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
        \Illuminate\Support\Facades\DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => 'inquilino', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);
        $verdi = bstPersona($s['c'], 'verdi', 951);
        \Illuminate\Support\Facades\DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $verdi->id, 'immobile_id' => $s['immobili']['1']->id, 'tipologia' => 'inquilino', 'quota' => 100,
            'attivo' => true, 'data_inizio' => '2020-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);
        bstSpesa($s, $s['e'], 16000, '2026-12-10', null, $acqua);
    }]);
    $s['versione'] = cdpVersione($s['e26']->fresh());
    $s['persone']['verdi'] = \App\Models\Anagrafica::where('nome', 'Verdi')->latest('id')->first();

    $p = apgPagina($this, $s, ['scelte' => json_encode(chiScelte())]);
    $carta = collect($p['decidere']['carte'])->firstWhere('chiave', 'inquilino');
    expect($carta['nome'])->toBe('Verdi')->and($carta['parte'])->toBe(8000)->and(array_keys($carta['scelte']))->toBe(['proprietario_rimborsa', 'inquilino', 'fra_loro', 'due_importi']);

    $scelta = ['gestione_id' => $s['g']->id, 'immobile_id' => $s['immobili']['1']->id, 'anagrafica_id' => $s['persone']['verdi']->id, 'scelta' => 'due_importi', 'importo_inquilino' => '50,00', 'nota' => ''];
    $this->actingAs($this->user)->post(apgUrl($s, 'esercizi.approvazione.store'), ['scelte' => chiScelte(['inquilini' => [$scelta]])])->assertRedirect(route('admin.gestionale.esercizi.index', $s['c']->id));
    expect(chiSaldi($s, 'verdi'))->toBe([5000]);
});

// --- Decisione 1309 --------------------------------------------------------------------------------------------------------------------------

it('l\'anno prima con il conguaglio ancora da riportare avvisa nella delibera e non ferma il clic', function () {
    $s = chiCaso($this);
    $prima = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => Esercizio::APPROVATO]);
    ChiusuraEsercizio::create(['condominio_id' => $s['c']->id, 'esercizio_id' => $prima->id, 'versione_id' => cdpVersione($prima)->id, 'nuovo_esercizio_id' => null, 'stato' => ChiusuraEsercizio::RIPORTO_RINVIATO,
        'scelte' => [], 'righe' => ['persone' => [], 'fuori' => []], 'tolto' => [], 'approvata_il' => now()]);
    // L'anno prima è terminato dopo l'approvazione: il 2026 si approva lo stesso.
    $p = apgPagina($this, $s, ['scelte' => json_encode(chiScelte())]);

    expect($p['delibera']['avviso_dell_anno_prima']['etichetta'])->toBe('Riporta il conguaglio del 2025')->and($p['delibera']['avviso_dell_anno_prima']['href'])->toContain('/esercizi/' . $prima->id . '/approva')
        ->and($p['conferma']['si_puo'])->toBeTrue();

    ChiusuraEsercizio::where('esercizio_id', $prima->id)->update(['stato' => ChiusuraEsercizio::APPROVATA, 'righe' => json_encode(['persone' => [], 'fuori' => []])]);
    expect(apgPagina($this, $s)['delibera']['avviso_dell_anno_prima'])->toBeNull();
});

it('le rate mai emesse sono una carta che ferma finché non si conferma «Nel conguaglio», con «Emettile adesso» verso i piani', function () {
    $s = chiCaso($this, ['emesse' => [1, 2, 3]]);
    $p = apgPagina($this, $s, ['scelte' => json_encode(['rate_non_pagate' => 'nel_saldo'])]);
    $carta = collect($p['decidere']['carte'])->firstWhere('chiave', 'rate_mai_emesse');

    expect($carta['da_scegliere'])->toBeTrue()->and($carta['importo'])->toBeGreaterThan(0)->and($p['decidere']['indirizzo_emissione'])->toContain('/piani-rate')->and($p['conferma']['si_puo'])->toBeFalse();

    $con = apgPagina($this, $s, ['scelte' => json_encode(chiScelte())]);
    expect(collect($con['decidere']['carte'])->firstWhere('chiave', 'rate_mai_emesse')['da_scegliere'])->toBeFalse()->and($con['conferma']['si_puo'])->toBeTrue();
});
