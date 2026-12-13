<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 2, punto B3 (decisioni 1113 e 1130): la titolarità in un esercizio approvato o bloccato non cambia.
 *
 * Il caso: Rossi è proprietario dell'Interno 4 dal 2019; il 2026 è bloccato, il 2027 in corso. Il 10/05/2027 arriva l'atto di vendita a Bianchi del
 * 15/06/2026. Nei conti il passaggio vale dal 01/01/2027: Rossi resta titolare fino al 31/12/2026, Bianchi lo è dal 01/01/2027, la data dell'atto resta
 * sul passaggio (`subentri.data_atto`). Il 2026 non cambia: il consuntivo per persona e lo stato patrimoniale al 31/12/2026 sono gli stessi prima e
 * dopo. L'anteprima e lo storico dicono le due date. «Modifica associazione», «Associa soggetto» e «Dissocia» con un giorno nel 2026 si rifiutano,
 * con la strada del passaggio.
 */

use App\Models\Gestionale\Subentro;
use App\Services\Gestionale\ConsuntivoPerPersona;
use App\Services\Gestionale\StatoPatrimonialePaginaService;
use App\Services\Subentro\StoricoTitolarita;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

const B2TAC_FRASE_ATTO = 'L\'atto è del 15/06/2026, nell\'«Esercizio 2026», bloccato: nei conti il passaggio vale dal 01/01/2027.';

/** Rossi proprietario dell'Interno 4 (e Verdi dell'Interno 5), il preventivo 2026 emesso per intero; poi il 2026 bloccato e il 2027 in corso. */
function b2tacScenario($test): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 120000, ['Proprietà' => 100]);
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05');
    $s->genera('Preventivo 2026');
    $test->travelTo('2026-12-10 10:00:00');
    $s->emetti('Preventivo 2026', '2026-12-31')->assertSessionHasNoErrors();
    $s->persona('bianchi');
    apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, 'bloccato');
    $test->travelTo('2027-05-10 10:00:00');

    return $s;
}

/** Il 2026 letto da chi lo guarda dopo: il consuntivo per persona e lo stato patrimoniale al 31/12/2026, senza i campi del momento del calcolo. */
function b2tacIl2026(Beta51Scenario $s): array
{
    $e = $s->e->fresh();
    $consuntivo = app(ConsuntivoPerPersona::class)->perEsercizio($e);
    $patrimoniale = app(StatoPatrimonialePaginaService::class)->costruisci($s->c, $e, '2026-12-31');

    return ['consuntivo' => $consuntivo, 'patrimoniale' => $patrimoniale];
}

/** La riga di titolarità della persona sull'unità, come la legge il database. */
function b2tacRiga(Beta51Scenario $s, string $unita, string $chi): object
{
    return DB::table('anagrafica_immobile')->where('immobile_id', $s->unita[$unita]->id)->where('anagrafica_id', $s->persona($chi)->id)->orderByDesc('id')->firstOrFail();
}

it('B3 (1113) — l\'atto del 15/06/2026 registrato il 10/05/2027 con il 2026 bloccato: Rossi fino al 31/12/2026, Bianchi dal 01/01/2027, la data dell\'atto resta, il 2026 non cambia', function () {
    $s = b2tacScenario($this);
    $prima = b2tacIl2026($s);

    $p = $s->passaggio('vendita', '4', 'rossi', 'bianchi', '2026-06-15');

    expect($p->decorrenza->toDateString())->toBe('2027-01-01')
        ->and($p->data_atto?->toDateString())->toBe('2026-06-15')
        ->and(substr((string) b2tacRiga($s, '4', 'rossi')->data_fine, 0, 10))->toBe('2026-12-31')
        ->and(substr((string) b2tacRiga($s, '4', 'bianchi')->data_inizio, 0, 10))->toBe('2027-01-01')
        ->and(b2tacRiga($s, '4', 'bianchi')->data_fine)->toBeNull();
    expect(b2tacIl2026($s))->toEqual($prima);
});

it('B3 (1113) — l\'anteprima dice le due date: chi entra dal 01/01/2027, e l\'atto del 15/06/2026 nel 2026 bloccato', function () {
    $s = b2tacScenario($this);

    $tutta = $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['4']]), $s->modulo('vendita', '4', 'rossi', 'bianchi', '2026-06-15'))
        ->assertOk()->json();
    $ant = $tutta['riferimento'];

    // La solidarietà dell'art. 63 guarda l'anno dell'atto: il 2026 e il 2025, non il 2027.
    expect(implode(' ', $tutta['obbligati']['frasi']))->toContain('relativi all\'esercizio 2026 e all\'esercizio 2025');
    expect($ant['uscente_fino_al'])->toBe('2026-12-31')
        ->and($ant['entrante_dal'])->toBe('2027-01-01')
        ->and($ant['data_atto'])->toBe('2026-06-15')
        ->and($ant['frase_atto'])->toBe(B2TAC_FRASE_ATTO);
});

it('B3 (1113) — lo storico dell\'unità dice la data dell\'atto accanto alla decorrenza; un atto in un esercizio che cambia ancora non ha la frase', function () {
    $s = b2tacScenario($this);
    $s->passaggio('vendita', '4', 'rossi', 'bianchi', '2026-06-15');
    $s->passaggio('vendita', '5', 'verdi', 'rossi', '2027-03-01');

    $storico4 = app(StoricoTitolarita::class)->perImmobile($s->unita['4']->fresh())['subentri'][0];
    $storico5 = app(StoricoTitolarita::class)->perImmobile($s->unita['5']->fresh())['subentri'][0];

    expect($storico4['decorrenza'])->toBe('2027-01-01')
        ->and($storico4['data_atto'])->toBe('2026-06-15')
        ->and($storico4['frase_atto'])->toBe(B2TAC_FRASE_ATTO)
        ->and($storico5['decorrenza'])->toBe('2027-03-01')
        ->and($storico5['data_atto'])->toBeNull()
        ->and($storico5['frase_atto'])->toBeNull();
    // Nello storico la solidarietà dice gli esercizi dell'atto.
    expect(implode(' ', app(\App\Services\Subentro\FrasiObbligati::class)->daSubentro(Subentro::where('immobile_id', $s->unita['4']->id)->firstOrFail())))
        ->toContain('relativi all\'esercizio 2026 e all\'esercizio 2025');
});

it('B3 (1113) — un passaggio del 2027 resta del suo giorno, e la colonna `data_atto` è vuota (vale la decorrenza)', function () {
    $s = b2tacScenario($this);

    $p = $s->passaggio('vendita', '4', 'rossi', 'bianchi', '2027-03-01');

    expect($p->decorrenza->toDateString())->toBe('2027-03-01')
        ->and($p->data_atto)->toBeNull()
        ->and($p->dataDellAtto()?->toDateString())->toBe('2027-03-01')
        ->and(substr((string) b2tacRiga($s, '4', 'rossi')->data_fine, 0, 10))->toBe('2027-02-28');
});

it('B3 (1113) — «Modifica associazione» che chiude la riga di Rossi al 30/06/2026 si rifiuta con la strada del passaggio; al 31/03/2027 passa', function () {
    $s = b2tacScenario($this);
    $riga = b2tacRiga($s, '4', 'rossi');
    $dati = ['anagrafica_id' => $s->persona('rossi')->id, 'tipologia' => 'proprietario', 'quota' => 100, 'data_inizio' => '2019-01-01', 'note' => null];

    $this->actingAs($s->admin)->from('/associazione')->put(route('admin.gestionale.immobili.anagrafiche.update', [$s->c, $s->unita['4'], $riga->id]), $dati + ['data_fine' => '2026-06-30'])
        ->assertSessionHasErrors(['data_fine' => 'Il 01/07/2026 è nell\'«Esercizio 2026», bloccato: la titolarità può cambiare dal 01/01/2027. Per un atto di quella data usa il passaggio.']);
    expect(b2tacRiga($s, '4', 'rossi')->data_fine)->toBeNull();

    $this->actingAs($s->admin)->from('/associazione')->put(route('admin.gestionale.immobili.anagrafiche.update', [$s->c, $s->unita['4'], $riga->id]), $dati + ['data_fine' => '2027-03-31'])
        ->assertSessionHasNoErrors();
    expect(substr((string) b2tacRiga($s, '4', 'rossi')->data_fine, 0, 10))->toBe('2027-03-31');
});

it('B3 (1113) — «Associa soggetto» con un inizio nel 2026 bloccato si rifiuta; «Dissocia» di una riga che copre il 2026 si rifiuta', function () {
    $s = b2tacScenario($this);

    $this->actingAs($s->admin)->from('/associa')->post(route('admin.gestionale.immobili.anagrafiche.store', [$s->c, $s->unita['4']]),
        ['anagrafica_id' => $s->persona('bianchi')->id, 'tipologia' => 'inquilino', 'quota' => 100, 'data_inizio' => '2026-09-01'])
        ->assertSessionHasErrors(['data_inizio' => 'Il 01/09/2026 è nell\'«Esercizio 2026», bloccato: la titolarità può cambiare dal 01/01/2027. Per un atto di quella data usa il passaggio.']);
    expect(DB::table('anagrafica_immobile')->where('anagrafica_id', $s->persona('bianchi')->id)->exists())->toBeFalse();

    $riga = b2tacRiga($s, '5', 'verdi');
    $this->actingAs($s->admin)->from('/associa')->delete(route('admin.gestionale.immobili.anagrafiche.destroy', [$s->c, $s->unita['5'], $riga->id]))
        ->assertSessionHasErrors(['titolarita' => 'Il 01/01/2026 è nell\'«Esercizio 2026», bloccato: la titolarità può cambiare dal 01/01/2027. Per un atto di quella data usa il passaggio.']);
    expect(DB::table('anagrafica_immobile')->where('id', $riga->id)->exists())->toBeTrue();
});

it('B3 (1113) — senza un esercizio in corso l\'atto nel 2026 bloccato non si sposta: la registrazione si rifiuta e non scrive niente', function () {
    $s = b2tacScenario($this);
    DB::table('esercizi')->where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->delete();
    $dati = $s->modulo('vendita', '4', 'rossi', 'bianchi', '2026-06-15');

    $r = $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.store', [$s->c, $s->unita['4']]), $dati + ['ho_letto' => true, 'nota_cancello' => 'Letto nella prova']);

    $r->assertStatus(422);
    // La frase del passaggio stesso dice di aprire l'esercizio, non «usa il passaggio».
    expect(json_encode($r->json('errors'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))->toContain('Il 15/06/2026 è nell\'«Esercizio 2026», bloccato, e non c\'è un esercizio in corso da cui il passaggio possa valere nei conti. Apri il nuovo esercizio, poi registra il passaggio')
        ->not->toContain('usa il passaggio');
    expect(Subentro::where('immobile_id', $s->unita['4']->id)->count())->toBe(0)
        ->and(b2tacRiga($s, '4', 'rossi')->data_fine)->toBeNull();
});

it('1137 — «Modifica associazione» che porta Rossi dal 100 % al 50 % con il 2026 bloccato si rifiuta sotto la quota, e il consuntivo per persona del 2026 non cambia; con il 2026 terminato passa', function () {
    $s = b2tacScenario($this);
    $riga = b2tacRiga($s, '4', 'rossi');
    $dati = ['anagrafica_id' => $s->persona('rossi')->id, 'tipologia' => 'proprietario', 'quota' => 50, 'data_inizio' => '2019-01-01', 'data_fine' => null, 'note' => null];
    $prima = b2tacIl2026($s);

    $this->actingAs($s->admin)->from('/associazione')->put(route('admin.gestionale.immobili.anagrafiche.update', [$s->c, $s->unita['4'], $riga->id]), $dati)
        ->assertSessionHasErrors(['quota' => 'Questa riga vale anche nell\'«Esercizio 2026», bloccato, e lì la quota non cambia più. Per una quota diversa dal 01/01/2027 registra il passaggio, o chiudi questa riga al 31/12/2026 e registra da «Associa soggetto» la quota nuova dal 01/01/2027. Se nell\'anno chiuso era sbagliata, i conti si pareggiano con due saldi nell\'anno in corso: la guida dei saldi lo spiega in «Un errore in un anno chiuso».']);
    expect((float) b2tacRiga($s, '4', 'rossi')->quota)->toBe(100.0)
        ->and(b2tacIl2026($s))->toEqual($prima);

    // Nel terminato la titolarità si corregge ancora (1113): la quota passa.
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => 'terminato']);
    $this->actingAs($s->admin)->from('/associazione')->put(route('admin.gestionale.immobili.anagrafiche.update', [$s->c, $s->unita['4'], $riga->id]), $dati)
        ->assertSessionHasNoErrors();
    expect((float) b2tacRiga($s, '4', 'rossi')->quota)->toBe(50.0);
});

it('1137 — la strada che la frase della quota dice funziona: la riga di Rossi chiusa al 31/12/2026, poi Rossi al 50 % dal 01/01/2027 da «Associa soggetto»; il 2026 non cambia', function () {
    $s = b2tacScenario($this);
    $riga = b2tacRiga($s, '4', 'rossi');
    $prima = b2tacIl2026($s);

    $this->actingAs($s->admin)->from('/associazione')->put(route('admin.gestionale.immobili.anagrafiche.update', [$s->c, $s->unita['4'], $riga->id]),
        ['anagrafica_id' => $s->persona('rossi')->id, 'tipologia' => 'proprietario', 'quota' => 100, 'data_inizio' => '2019-01-01', 'data_fine' => '2026-12-31', 'note' => null])
        ->assertSessionHasNoErrors();
    $this->actingAs($s->admin)->from('/associa')->post(route('admin.gestionale.immobili.anagrafiche.store', [$s->c, $s->unita['4']]),
        ['anagrafica_id' => $s->persona('rossi')->id, 'tipologia' => 'proprietario', 'quota' => 50, 'data_inizio' => '2027-01-01'])
        ->assertSessionHasNoErrors();

    $righe = DB::table('anagrafica_immobile')->where('immobile_id', $s->unita['4']->id)->where('anagrafica_id', $s->persona('rossi')->id)->orderBy('id')->get();
    expect($righe->map(fn ($r) => [substr((string) $r->data_inizio, 0, 10), $r->data_fine === null ? null : substr((string) $r->data_fine, 0, 10), (float) $r->quota])->all())
        ->toBe([['2019-01-01', '2026-12-31', 100.0], ['2027-01-01', null, 50.0]])
        ->and(b2tacIl2026($s))->toEqual($prima);
});

it('1137 — «Modifica associazione» che cambia la tipologia di Verdi (da proprietario a usufruttuario) con il 2026 bloccato si rifiuta sotto la tipologia; una riga che comincia nel 2027 cambia', function () {
    $s = b2tacScenario($this);
    $riga = b2tacRiga($s, '5', 'verdi');
    $dati = ['anagrafica_id' => $s->persona('verdi')->id, 'tipologia' => 'usufruttuario', 'quota' => 100, 'data_inizio' => '2019-01-01', 'data_fine' => null, 'note' => null];

    $this->actingAs($s->admin)->from('/associazione')->put(route('admin.gestionale.immobili.anagrafiche.update', [$s->c, $s->unita['5'], $riga->id]), $dati)
        ->assertSessionHasErrors(['tipologia' => 'Questa riga vale anche nell\'«Esercizio 2026», bloccato, e lì la tipologia non cambia più. Per una tipologia diversa dal 01/01/2027 registra il passaggio, o chiudi questa riga al 31/12/2026 e registra da «Associa soggetto» la tipologia nuova dal 01/01/2027. Se nell\'anno chiuso era sbagliata, i conti si pareggiano con due saldi nell\'anno in corso: la guida dei saldi lo spiega in «Un errore in un anno chiuso».']);
    expect(b2tacRiga($s, '5', 'verdi')->tipologia)->toBe('proprietario');

    // Una riga tutta nel 2027 in corso: la tipologia e la quota si correggono.
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $s->persona('bianchi')->id, 'immobile_id' => $s->unita['5']->id, 'tipologia' => 'inquilino', 'quota' => 100,
        'attivo' => true, 'data_inizio' => '2027-02-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);
    $nuova = b2tacRiga($s, '5', 'bianchi');
    $this->actingAs($s->admin)->from('/associazione')->put(route('admin.gestionale.immobili.anagrafiche.update', [$s->c, $s->unita['5'], $nuova->id]),
        ['anagrafica_id' => $s->persona('bianchi')->id, 'tipologia' => 'inquilino', 'quota' => 50, 'data_inizio' => '2027-02-01', 'data_fine' => null, 'note' => null])
        ->assertSessionHasNoErrors();
    expect((float) b2tacRiga($s, '5', 'bianchi')->quota)->toBe(50.0);
});

it('1143 (tolto il rifiuto di M4) — la successione con il decesso del 15/06/2026 e il 2026 bloccato, registrata il 20/01/2027: Bianchi entra dal 01/01/2027, il decesso resta in `data_atto`, il consuntivo per persona del 2026 non cambia; annullata e con il 2026 terminato resta al giorno del decesso', function () {
    $s = b2tacScenario($this);
    $this->travelTo('2027-01-20 10:00:00');
    $prima = b2tacIl2026($s);
    $dati = $s->modulo('successione', '4', 'rossi', null, '2026-06-15', ['eredi' => ['bianchi' => 100]]);

    $anteprima = $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['4']]), $dati)->assertOk()->json();
    expect($anteprima['riferimento']['entrante_dal'])->toBe('2027-01-01')
        ->and($anteprima['riferimento']['frase_atto'])->toBe('Il decesso del 15/06/2026 è nel 2026, già bloccato: nei conti Bianchi entra dal 01/01/2027. '
            . 'Il giorno del decesso resta scritto e lo leggono interessi, debito ereditato e piano del defunto.');
    $p = $s->passaggio('successione', '4', 'rossi', null, '2026-06-15', ['eredi' => ['bianchi' => 100]]);
    expect($p->decorrenza->toDateString())->toBe('2027-01-01')
        ->and($p->data_atto?->toDateString())->toBe('2026-06-15')
        ->and(substr((string) b2tacRiga($s, '4', 'rossi')->data_fine, 0, 10))->toBe('2026-12-31')
        ->and(b2tacIl2026($s))->toEqual($prima);

    // Annullata, e con il 2026 terminato la titolarità cambia ancora (1113): la successione resta al giorno del decesso, come prima.
    $s->annulla('4')->assertRedirect()->assertSessionHasNoErrors();
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => 'terminato']);
    $p = $s->passaggio('successione', '4', 'rossi', null, '2026-06-15', ['eredi' => ['bianchi' => 100]]);
    expect($p->decorrenza->toDateString())->toBe('2026-06-15')
        ->and($p->data_atto)->toBeNull()
        ->and(substr((string) b2tacRiga($s, '4', 'rossi')->data_fine, 0, 10))->toBe('2026-06-14');
});

it('1143 (tolto il rifiuto di M4) — con un 2026 «chiuso» rimasto la successione con il decesso del 15/06/2026 si registra allo stesso modo, dal 01/01/2027', function () {
    $s = b2tacScenario($this);
    $this->travelTo('2027-01-20 10:00:00');
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => 'chiuso']);
    $dati = $s->modulo('successione', '4', 'rossi', null, '2026-06-15', ['eredi' => ['bianchi' => 100]]);

    $anteprima = $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['4']]), $dati)->assertOk()->json();
    expect($anteprima['riferimento']['entrante_dal'])->toBe('2027-01-01')
        ->and($anteprima['riferimento']['data_atto'])->toBe('2026-06-15')
        ->and($anteprima['riferimento']['frase_atto'])->toStartWith('Il decesso del 15/06/2026 è nel 2026, già chiuso: nei conti Bianchi entra dal 01/01/2027.');
});

/** Una vendita dell'Interno 4 da Rossi a Bianchi dalla rotta vera, con l'anteprima; con la riserva d'usufrutto se chiesta. */
function b2tacVendita($test, Beta51Scenario $s, string $atto, bool $riserva = false): Subentro
{
    $dati = $s->modulo('vendita', '4', 'rossi', 'bianchi', $atto)
        + ($riserva ? ['sottotipo' => Subentro::RISERVA_USUFRUTTO, 'ordinaria_dopo_atto' => 'usufruttuario'] : []);
    if ($riserva) {
        $dati['tipologia'] = 'nuda_proprietario';
    }
    $anteprima = $test->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['4']]), $dati)->assertOk()->json();
    $dati += ['ho_letto' => true, 'nota_cancello' => 'Rogito letto nella prova']
        + (($anteprima['ordinaria']['impronta'] ?? null) !== null ? ['ordinaria_impronta' => $anteprima['ordinaria']['impronta']] : []);
    $r = $test->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.store', [$s->c, $s->unita['4']]), $dati);
    expect($r->status())->toBeLessThan(400);

    return Subentro::where('immobile_id', $s->unita['4']->id)->whereNull('subentro_padre_id')->latest('id')->firstOrFail();
}

/** Il non pagato di Rossi sull'Interno 4, in centesimi, con scadenza prima del giorno dato e da quel giorno in poi. */
function b2tacNonPagate(Beta51Scenario $s, string $giorno): array
{
    $righe = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate_quote.anagrafica_id', $s->persona('rossi')->id)
        ->where('rate_quote.immobile_id', $s->unita['4']->id)->where('rate_quote.stato', '!=', 'annullata')->whereRaw('rate_quote.importo > rate_quote.importo_pagato')
        ->get(['rate.data_scadenza', DB::raw('rate_quote.importo - rate_quote.importo_pagato as residuo')]);

    return [(int) $righe->filter(fn ($r) => substr((string) $r->data_scadenza, 0, 10) < $giorno)->sum('residuo'),
        (int) $righe->filter(fn ($r) => substr((string) $r->data_scadenza, 0, 10) >= $giorno)->sum('residuo')];
}

it('B6 (1130 (1)) — la vendita con riserva d\'usufrutto con l\'atto del 15/03/2026 e il 2026 bloccato: la nota taglia al giorno dell\'atto, non al 01/01/2027', function () {
    $s = b2tacScenario($this);
    // Le quattro rate del 2026 scadono il 05/02, il 05/03, il 05/04 e il 05/05: con l'atto del 15/03/2026 due sono prima e due dopo.
    $p = b2tacVendita($this, $s, '2026-03-15', riserva: true);
    [$prima, $dopo] = b2tacNonPagate($s, '2026-03-15');

    expect($p->decorrenza->toDateString())->toBe('2027-01-01')->and($p->data_atto?->toDateString())->toBe('2026-03-15')
        ->and($prima)->toBeGreaterThan(0)->and($dopo)->toBeGreaterThan(0);
    $nota = app(\App\Services\Subentro\NotaSolidarieta::class)->per($s->c, $s->persona('bianchi'));
    // Le rate con scadenza dal 15/03/2026 sono del tempo in cui Rossi è usufruttuario: solidarietà certa (art. 67), non arretrato dell'art. 63 co. 4.
    expect($nota)->toHaveCount(1)
        ->and($nota[0]['residuo_uscente_cents'])->toBe($prima)
        ->and($nota[0]['testo'])->toContain('Dal 15 marzo 2026 Bianchi, nudo proprietario, e Rossi, usufruttuario, rispondono in solido')
        ->toContain('ne risultano oggi ' . \App\Helpers\MoneyHelper::format($dopo) . ' non pagati, con scadenza da quel giorno in poi')
        ->toContain('con scadenza prima del 15 marzo 2026')
        ->not->toContain('1 gennaio 2027');
});

it('B6 (1130 (1)) — la vendita con l\'atto del 15/06/2025, il 2025 e il 2026 chiusi e il 2027 in corso: fuori dalla finestra della solidarietà (dal 01/01/2026), nessuna nota', function () {
    $s = b2tacScenario($this);
    \App\Models\Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'descrizione' => 'Esercizio 2025',
        'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => 'bloccato']);
    $p = b2tacVendita($this, $s, '2025-06-15');

    expect($p->decorrenza->toDateString())->toBe('2027-01-01')->and($p->data_atto?->toDateString())->toBe('2025-06-15');
    // Sulla decorrenza (01/01/2027) la nota c'era, e diceva «esercizi 2025 e 2024», fuori dalla finestra.
    expect(app(\App\Services\Subentro\NotaSolidarieta::class)->per($s->c, $s->persona('bianchi')))->toBe([]);
});

it('la vendita della nuda proprietà con l\'atto del 15/06/2026 e il 2026 bloccato: la nota nomina l\'usufruttuario del giorno dell\'atto (Ugo, fino al 31/10/2026), non quello del 01/01/2027', function () {
    $s = b2tacScenario($this);
    // Il modulo con la riga di Rossi; poi Rossi nudo proprietario dell'Interno 4 e Ugo usufruttuario fino al 31/10/2026: al giorno dell'atto
    // l'usufrutto c'è, alla decorrenza nei conti no.
    $dati = $s->modulo('vendita', '4', 'rossi', 'bianchi', '2026-06-15');
    $dati['tipologia'] = 'nuda_proprietario';
    DB::table('anagrafica_immobile')->where('id', $dati['riga_uscente_id'])->update(['tipologia' => 'nuda_proprietario']);
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $s->persona('ugo')->id, 'immobile_id' => $s->unita['4']->id, 'tipologia' => 'usufruttuario', 'quota' => 100,
        'attivo' => true, 'data_inizio' => '2019-01-01', 'data_fine' => '2026-10-31', 'created_at' => now(), 'updated_at' => now()]);
    $anteprima = $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['4']]), $dati)->assertOk()->json();
    $dati += ['ho_letto' => true, 'nota_cancello' => 'Rogito letto nella prova']
        + (($anteprima['ordinaria']['impronta'] ?? null) !== null ? ['ordinaria_impronta' => $anteprima['ordinaria']['impronta']] : []);
    $r = $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.store', [$s->c, $s->unita['4']]), $dati);
    expect($r->status())->toBeLessThan(400, mb_substr((string) $r->getContent(), 0, 1500));
    $p = Subentro::where('immobile_id', $s->unita['4']->id)->whereNull('subentro_padre_id')->latest('id')->firstOrFail();
    expect($p->decorrenza->toDateString())->toBe('2027-01-01')->and($p->data_atto?->toDateString())->toBe('2026-06-15');

    $nota = app(\App\Services\Subentro\NotaSolidarieta::class)->per($s->c, $s->persona('bianchi'));
    expect($nota)->toHaveCount(1)
        ->and($nota[0]['testo'])->toContain('Dal 15 giugno 2026 Bianchi, nudo proprietario, e Ugo, usufruttuario, rispondono in solido per i contributi di');
});

it('965 — con un nome che non comincia per «Esercizio» le frasi della titolarità dicono la parola una volta sola: «nell\'esercizio «2026/A»»', function () {
    $s = b2tacScenario($this);
    DB::table('esercizi')->where('id', $s->e->id)->update(['nome' => '2026/A']);
    $riga = b2tacRiga($s, '4', 'rossi');
    $dati = ['anagrafica_id' => $s->persona('rossi')->id, 'tipologia' => 'proprietario', 'quota' => 100, 'data_inizio' => '2019-01-01', 'note' => null];

    $this->actingAs($s->admin)->from('/associazione')->put(route('admin.gestionale.immobili.anagrafiche.update', [$s->c, $s->unita['4'], $riga->id]), $dati + ['data_fine' => '2026-06-30'])
        ->assertSessionHasErrors(['data_fine' => 'Il 01/07/2026 è nell\'esercizio «2026/A», bloccato: la titolarità può cambiare dal 01/01/2027. Per un atto di quella data usa il passaggio.']);
    expect(\App\Services\Subentro\TitolaritaNellAnnoChiuso::fraseDellAtto((int) $s->c->id, \Carbon\CarbonImmutable::parse('2026-06-15'), \Carbon\CarbonImmutable::parse('2027-01-01')))
        ->toBe('L\'atto è del 15/06/2026, nell\'esercizio «2026/A», bloccato: nei conti il passaggio vale dal 01/01/2027.');
});
