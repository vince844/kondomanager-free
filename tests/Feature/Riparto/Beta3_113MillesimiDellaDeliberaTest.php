<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Un'opera si divide tutta con i millesimi dell'anno della sua delibera (1.13.0-beta.3, Coda 1039, decisione 1300). La facciata di `opxCaso`: delibera del
 * 01/02/2026, Neri 500 e Verdi 500, € 30.000,00 chiesti a testa, spese € 40.000,00 nel 2026 e € 25.000,00 nel 2027, la fine nel 2027. Dal 2027 Neri 600 e
 * Verdi 400.
 *
 * E. Il conguaglio del 2027: € 32.500,00 − € 30.000,00 = € 2.500,00 a testa. Con i millesimi del 2027 sarebbe Neri 39.000,00 − 30.000,00 = 9.000,00 e Verdi
 *    26.000,00 − 30.000,00 = −4.000,00.
 * F. Un secondo piano da € 5.000,00: € 2.500,00 a testa (non 3.000,00 e 2.000,00), e il 2027 a € 0,00.
 * «Anche per il 2026»: Neri 9.000,00 e Verdi −4.000,00, scelti dall'amministratore.
 */

use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Models\User;
use App\Services\Gestionale\ConguaglioDelRendiconto;
use App\Services\Gestionale\ConsuntivoPerPersona;
use App\Services\Gestionale\MillesimiConIlTerminato;
use App\Services\Gestionale\MillesimiDellEsercizio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/../Gestionale/GestionaleTestHelpers.php';
require_once __DIR__.'/../Gestionale/LetturaDebitiProva.php';
require_once __DIR__.'/../../Support/Gestionale/ChiusuraDiProva.php';
require_once __DIR__.'/OperaSuPiuAnniScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    foreach (['Accesso pannello amministratore', 'Modifica condomini'] as $permesso) {
        $ruolo->givePermissionTo(Permission::firstOrCreate(['name' => $permesso, 'guard_name' => 'web']));
    }
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
    $this->withoutVite();
});

/** La facciata con il 2026 terminato e la sua fotografia, approvato o no. */
function mddCaso($test, ?string $fine = '2027-06-30', bool $approvato = false, string $giorno = '2027-02-01'): array
{
    $s = opxCaso($test, $fine);
    $test->travelTo($giorno.' 10:00:00');
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'terminato']);
    MillesimiDellEsercizio::scatta($s['e']->fresh(), MillesimiDellEsercizio::APERTURA);

    return $s + ['tabella' => (int) DB::table('tabelle')->where('condominio_id', $s['c']->id)->value('id'), 'versione' => $approvato ? cdpVersione($s['e']->fresh()) : null];
}

/** «Salva quote» dalla pagina della tabella: Neri e Verdi, e la scelta se c'è. Rende la finestra se il programma la mostra. */
function mddCambia($test, array $s, float $neri, float $verdi, ?string $dal = null): ?array
{
    $quote = DB::table('quote_tabella')->where('tabella_id', $s['tabella'])->pluck('id', 'immobile_id');
    $righe = array_map(fn (string $u, float $v) => ['id' => (int) $quote[$s['immobili'][$u]->id], 'immobile' => ['id' => $s['immobili'][$u]->id], 'valore' => $v], ['A', 'B'], [$neri, $verdi]);
    $test->actingAs($test->user)->from('/millesimi')->put(route('admin.gestionale.tabelle.quote.update', [$s['c'], $s['tabella']]),
        ['quote' => $righe, 'created_by' => $test->user->id, 'updated_by' => $test->user->id] + ($dal === null ? [] : ['dal' => $dal]))->assertRedirect()->assertSessionHasNoErrors();

    return session(MillesimiConIlTerminato::FLASH);
}

/** Il conguaglio della facciata per Neri e Verdi in un esercizio. */
function mddConguaglio(array $s, Esercizio $e): array
{
    $letto = (new ConsuntivoPerPersona())->perEsercizio($e->fresh());

    return [(int) (opxRiga($letto, $s, 'neri')['conguaglio'] ?? 0), (int) (opxRiga($letto, $s, 'verdi')['conguaglio'] ?? 0)];
}

/** Le quote di un piano per Neri e Verdi. */
function mddQuote(array $s, string $piano): array
{
    $per = DB::table('rate_quote as q')->join('rate as r', 'r.id', '=', 'q.rata_id')->join('piani_rate as p', 'p.id', '=', 'r.piano_rate_id')->where('p.nome', $piano)
        ->where('p.condominio_id', $s['c']->id)->selectRaw('q.anagrafica_id, sum(q.importo) as t')->groupBy('q.anagrafica_id')->pluck('t', 'anagrafica_id');

    return [(int) $per[$s['persone']['neri']->id], (int) $per[$s['persone']['verdi']->id]];
}

it('E e F: «Dal 2027» lascia l\'opera con i millesimi della delibera, nel conguaglio e nelle rate di un secondo piano', function (bool $approvato) {
    $s = mddCaso($this, '2027-06-30', $approvato);
    expect(mddConguaglio($s, $s['e27']))->toBe([250000, 250000]);
    mddCambia($this, $s, 600, 400, 'prossimo');
    expect(mddConguaglio($s, $s['e27']))->toBe([250000, 250000]);

    opxPiano($s, $s['e27'], 'Facciata 2027, a saldo', 500000, '2027-02-20', '2027-04-10');
    expect(mddQuote($s, 'Facciata 2027, a saldo'))->toBe([250000, 250000])->and(mddConguaglio($s, $s['e27']))->toBe([0, 0]);

    // I controlli e la scheda leggono gli stessi millesimi: le unità tornano, e nessuna tabella è «cambiata dopo il piano».
    $letto = app(ConguaglioDelRendiconto::class)->leggi($s['e27']->fresh(), [], true);
    $controlli = app(\App\Services\Gestionale\ControlliDelRendiconto::class)->perEsercizio($s['c'], $s['e27']->fresh(), '2027-12-31', [], null, null, [], $letto, null);
    expect(collect($controlli['controlli'])->whereIn('esito', ['non_torna', 'da_leggere'])->pluck('id')->filter(fn ($id) => str_contains((string) $id, 'unita') || str_contains((string) $id, 'riparto'))->values()->all())->toBe([]);
})->with(['il 2026 terminato' => [false], 'il 2026 approvato' => [true]]);

it('una gestione ordinaria nuova del 2027 si divide con i millesimi del 2027: la regola è solo dell\'opera', function () {
    $s = mddCaso($this);
    mddCambia($this, $s, 600, 400, 'prossimo');
    $valori = fn (MillesimiDellEsercizio $l) => array_map(fn ($r) => (float) $r['valore'], array_values($l->valori([$s['tabella']])[$s['tabella']]));
    $ordinaria = (int) DB::table('gestioni')->where('condominio_id', $s['c']->id)->where('tipo', 'ordinaria')->value('id');

    expect($valori(MillesimiDellEsercizio::per($s['e27'], (int) $s['facciata']->id)))->toBe([500.0, 500.0])
        ->and($valori(MillesimiDellEsercizio::propri($s['e27'], (int) $s['facciata']->id)))->toBe([600.0, 400.0])
        ->and($valori(MillesimiDellEsercizio::per($s['e27'], $ordinaria)))->toBe([600.0, 400.0])
        ->and($valori(MillesimiDellEsercizio::per($s['e27'])))->toBe([600.0, 400.0]);
});

it('la finestra compare per l\'opera ancora aperta, con il 2026 terminato: le due scelte dicono che cosa succede alla facciata', function () {
    $s = mddCaso($this, '2027-06-30', false, '2027-07-15');
    $f = mddCambia($this, $s, 600, 400);

    expect($f)->not->toBeNull()->and($f['sottotitolo'])->toContain('Il 2026 è terminato e non è ancora approvato.')
        ->and($f['scelte'][0]['titolo'])->toBe('Dal 2027')
        ->and($f['scelte'][0]['testo'])->toBe('Il 2026 si divide ancora con i millesimi di prima. «Facciata» resta divisa tutta con i millesimi di prima, anche le spese del 2027.')
        ->and($f['scelte'][0]['cifre'])->toBe([])
        ->and($f['scelte'][1]['titolo'])->toBe('Anche per il 2026')
        ->and($f['scelte'][1]['testo'])->toBe('È la correzione di un errore. «Facciata» si divide tutta con i millesimi nuovi.')
        ->and($f['scelte'][1]['cifre'])->toBe([['titolo' => 'Conguaglio della gestione «Facciata», nel rendiconto 2027', 'righe' => [
            ['nome' => $s['persone']['neri']->nome, 'prima' => 'da versare € 2.500,00', 'dopo' => 'da versare € 9.000,00'],
            ['nome' => $s['persone']['verdi']->nome, 'prima' => 'da versare € 2.500,00', 'dopo' => 'a credito € 4.000,00']], 'altre' => null]]);

    mddCambia($this, $s, 600, 400, 'anche_terminato');
    expect(mddConguaglio($s, $s['e27']))->toBe([900000, -400000]);
});

it('con il 2026 approvato la scelta è «Per tutta la gestione «Facciata»», e le altre spese del 2026 non cambiano', function () {
    $s = mddCaso($this, '2027-06-30', true, '2027-07-15');
    $f = mddCambia($this, $s, 600, 400);

    expect($f['scelte'][0]['titolo'])->toBe('Solo dal 2027')
        ->and($f['scelte'][0]['testo'])->toBe('«Facciata» resta divisa tutta con i millesimi di prima, anche le spese del 2027.')
        ->and($f['scelte'][1]['titolo'])->toBe('Per tutta la gestione «Facciata»')
        ->and($f['scelte'][1]['testo'])->toBe('«Facciata» si divide tutta con i millesimi nuovi.')
        ->and($f['sottotitolo'])->toContain('Il 2026 è approvato. «Facciata» si divide con i millesimi dell\'anno della delibera, il 2026, e non è ancora conguagliata.')
        ->and($f['nota'])->toBe('Il rendiconto 2026 approvato non cambia: non aveva ancora diviso quella spesa. Le rate già chieste non cambiano.');

    mddCambia($this, $s, 600, 400, 'anche_terminato');
    $neri = fn (?int $g) => (float) MillesimiDellEsercizio::per($s['e'], $g)->valori([$s['tabella']])[$s['tabella']][$s['immobili']['A']->id]['valore'];
    expect(mddConguaglio($s, $s['e27']))->toBe([900000, -400000])
        ->and($neri(null))->toBe(500.0)->and($neri((int) $s['facciata']->id))->toBe(600.0);
});

it('con i lavori in corso la finestra mostra le spese di oggi; senza spese compare lo stesso, senza cifre', function () {
    $s = mddCaso($this, null, true);
    // A febbraio 2027 il giornale ha anche la fattura di maggio: le spese della facciata sono 65.000,00.
    $f = mddCambia($this, $s, 600, 400);
    expect($f['scelte'][1]['cifre'])->toBe([['titolo' => 'Spese della gestione «Facciata» fino a oggi', 'righe' => [
        ['nome' => $s['persone']['neri']->nome, 'prima' => '€ 32.500,00', 'dopo' => '€ 39.000,00'],
        ['nome' => $s['persone']['verdi']->nome, 'prima' => '€ 32.500,00', 'dopo' => '€ 26.000,00']], 'altre' => null]]);

    DB::table('righe_scritture')->where('voce_spesa_id', $s['voce']->id)->delete();
    $f = mddCambia($this, $s, 600, 400);
    expect($f)->not->toBeNull()->and($f['scelte'][1]['titolo'])->toBe('Per tutta la gestione «Facciata»')->and($f['scelte'][1]['cifre'])->toBe([]);
});

it('l\'opera già conguagliata in un rendiconto approvato non fa comparire la domanda', function () {
    $s = mddCaso($this, '2026-11-30', true);

    expect(mddCambia($this, $s, 600, 400))->toBeNull()
        // Le spese scritte dopo la fine restano divise con i millesimi della delibera.
        ->and(mddConguaglio($s, $s['e27']))->toBe([1250000, 1250000]);
});

it('la tabella compilata l\'anno dopo la delibera: nella fotografia è vuota, e l\'opera legge i millesimi del 2027', function () {
    $s = mddCaso($this);
    $ids = DB::table('fotografie_dei_millesimi')->where('esercizio_id', $s['e']->id)->where('tipo', 'tabella')->where('oggetto_id', $s['tabella'])->pluck('id');
    DB::table('fotografie_dei_valori')->whereIn('fotografia_id', $ids)->update(['valore' => 0]);
    DB::table('quote_tabella')->where('tabella_id', $s['tabella'])->where('immobile_id', $s['immobili']['A']->id)->update(['valore' => 600]);
    DB::table('quote_tabella')->where('tabella_id', $s['tabella'])->where('immobile_id', $s['immobili']['B']->id)->update(['valore' => 400]);
    expect(mddConguaglio($s, $s['e27']))->toBe([900000, -400000]);

    // La voce senza tabelle nella fotografia legge quelle di oggi.
    $voci = DB::table('fotografie_dei_millesimi')->where('esercizio_id', $s['e']->id)->where('tipo', 'voce')->where('oggetto_id', $s['voce']->id)->pluck('id');
    DB::table('fotografie_delle_divisioni')->whereIn('fotografia_id', $voci)->delete();
    expect(mddConguaglio($s, $s['e27']))->toBe([900000, -400000]);
});

it('quale anno: la delibera fuori dagli esercizi dell\'opera vale per il primo piano, quella dei lavori urgenti per il suo giorno, senza delibera ogni anno i suoi', function () {
    $s = mddCaso($this);
    mddCambia($this, $s, 600, 400, 'prossimo');
    $neri = fn () => (float) MillesimiDellEsercizio::per($s['e27'], (int) $s['facciata']->id)->valori([$s['tabella']])[$s['tabella']][$s['immobili']['A']->id]['valore'];

    DB::table('piani_rate')->where('id', $s['piano_facciata']->id)->update(['data_delibera_assemblea' => '2025-11-20']);
    expect($neri())->toBe(500.0);
    DB::table('piani_rate')->where('id', $s['piano_facciata']->id)->update(['esercizio_id' => $s['e27']->id]);
    expect($neri())->toBe(600.0);
    // Deliberata nel 2026, con il piano del 2027: vale la delibera.
    DB::table('piani_rate')->where('id', $s['piano_facciata']->id)->update(['data_delibera_assemblea' => '2026-11-20']);
    expect($neri())->toBe(500.0);
    DB::table('piani_rate')->where('id', $s['piano_facciata']->id)->update(['data_delibera_assemblea' => null]);
    expect($neri())->toBe(600.0);
});

it('un\'opera deliberata nel 2027 legge i millesimi di oggi anche per la parte del 2026', function () {
    $s = mddCaso($this);
    mddCambia($this, $s, 600, 400, 'prossimo');
    DB::table('piani_rate')->where('id', $s['piano_facciata']->id)->update(['data_delibera_assemblea' => '2027-01-20', 'esercizio_id' => $s['e27']->id]);

    expect((float) MillesimiDellEsercizio::per($s['e'], (int) $s['facciata']->id)->valori([$s['tabella']])[$s['tabella']][$s['immobili']['A']->id]['valore'])->toBe(600.0)
        ->and(mddConguaglio($s, $s['e27']))->toBe([900000, -400000]);
});

/** L'opera deliberata a dicembre, senza ancora né spese né rate. */
function mddAncoraDaDividere(array $s): void
{
    DB::table('righe_scritture')->where('voce_spesa_id', $s['voce']->id)->delete();
    DB::table('righe_riparto')->where('piano_rate_id', $s['piano_facciata']->id)->delete();
    DB::table('rate')->where('piano_rate_id', $s['piano_facciata']->id)->delete();
    DB::table('piani_rate')->where('id', $s['piano_facciata']->id)->update(['data_delibera_assemblea' => '2026-12-10']);
}

/** I millesimi di Neri e Verdi con cui la facciata si divide nel 2027. */
function mddDellaFacciata(array $s): array
{
    $v = MillesimiDellEsercizio::per($s['e27'], (int) $s['facciata']->id)->valori([$s['tabella']])[$s['tabella']];

    return [(float) ($v[$s['immobili']['A']->id]['valore'] ?? 0), (float) ($v[$s['immobili']['B']->id]['valore'] ?? 0)];
}

it('la tabella compilata a metà il 31 dicembre e finita a febbraio: la domanda c\'è, e la scelta già segnata dà all\'opera la tabella finita', function (bool $approvato) {
    $s = opxCaso($this, null);
    mddAncoraDaDividere($s);
    DB::table('quote_tabella')->where('tabella_id', $s['tabella'] = (int) DB::table('tabelle')->where('condominio_id', $s['c']->id)->value('id'))->where('immobile_id', $s['immobili']['B']->id)->update(['valore' => 0]);
    $this->travelTo('2027-02-01 10:00:00');
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'terminato']);
    MillesimiDellEsercizio::scatta($s['e']->fresh(), MillesimiDellEsercizio::APERTURA);
    if ($approvato) {
        cdpVersione($s['e']->fresh());
    }

    $f = mddCambia($this, $s, 500, 500);
    expect($f)->not->toBeNull()->and($f['predefinita'])->toBe('anche_terminato')->and($f['scelte'][0]['valore'])->toBe('anche_terminato')
        ->and($f['scelte'][0]['cifre'])->toBe([])->and($f['sottotitolo'])->toEndWith('«Facciata» non ha ancora spese né rate.');

    mddCambia($this, $s, 500, 500, 'anche_terminato');
    expect(mddDellaFacciata($s))->toBe([500.0, 500.0]);
})->with(['il 2026 terminato' => [false], 'il 2026 approvato' => [true]]);

it('la tabella ancora vuota nell\'anno della delibera si compila senza domande, e l\'opera legge quella; corretta dopo, la domanda c\'è', function () {
    $s = opxCaso($this, null);
    mddAncoraDaDividere($s);
    $s['tabella'] = (int) DB::table('tabelle')->where('condominio_id', $s['c']->id)->value('id');
    DB::table('quote_tabella')->where('tabella_id', $s['tabella'])->update(['valore' => 0]);
    $this->travelTo('2027-02-01 10:00:00');
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'terminato']);
    MillesimiDellEsercizio::scatta($s['e']->fresh(), MillesimiDellEsercizio::APERTURA);

    expect(mddCambia($this, $s, 600, 400))->toBeNull()->and(mddDellaFacciata($s))->toBe([600.0, 400.0])
        ->and(mddCambia($this, $s, 500, 500))->toBeNull()->and(mddDellaFacciata($s))->toBe([500.0, 500.0]);
});

it('la tabella nata nel 2027 con un errore e poi corretta: la domanda c\'è, e la correzione arriva all\'opera', function () {
    $s = opxCaso($this, null);
    mddAncoraDaDividere($s);
    $s['tabella'] = (int) DB::table('tabelle')->where('condominio_id', $s['c']->id)->value('id');
    $this->travelTo('2027-02-01 10:00:00');
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'terminato']);
    // Nel 2026 non c'era: la fotografia non la ha.
    MillesimiDellEsercizio::scatta($s['e']->fresh(), MillesimiDellEsercizio::APERTURA);
    $ids = DB::table('fotografie_dei_millesimi')->where('esercizio_id', $s['e']->id)->where('tipo', 'tabella')->where('oggetto_id', $s['tabella'])->pluck('id');
    DB::table('fotografie_dei_valori')->whereIn('fotografia_id', $ids)->delete();
    DB::table('fotografie_dei_millesimi')->whereIn('id', $ids)->delete();
    DB::table('quote_tabella')->where('tabella_id', $s['tabella'])->where('immobile_id', $s['immobili']['A']->id)->update(['valore' => 600]);
    DB::table('quote_tabella')->where('tabella_id', $s['tabella'])->where('immobile_id', $s['immobili']['B']->id)->update(['valore' => 400]);

    expect(mddCambia($this, $s, 500, 500)['predefinita'] ?? null)->toBe('anche_terminato');
    mddCambia($this, $s, 500, 500, 'anche_terminato');
    expect(mddDellaFacciata($s))->toBe([500.0, 500.0]);
});

it('l\'appartamento diviso in due dopo la delibera: il secondo piano si ferma e dice che cosa aveva nel 2026', function () {
    $s = mddCaso($this);
    $b = $s['immobili']['B']->id;
    mddCambia($this, $s, 500, 0, 'prossimo');
    DB::table('anagrafica_immobile')->where('immobile_id', $b)->delete();

    $piano = \App\Models\Gestionale\PianoRate::create(['gestione_id' => $s['facciata']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'nome' => 'A saldo', 'stato' => 'bozza',
        'tipo' => 'ordinario', 'numero_rate' => 1, 'giorno_scadenza' => 10, 'data_prima_scadenza' => '2027-04-10', 'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => false, 'data_delibera_assemblea' => '2027-02-20']);
    DB::table('piano_rate_capitoli')->insert(['piano_rate_id' => $piano->id, 'conto_id' => $s['voce']->id, 'importo' => 500000, 'created_at' => now(), 'updated_at' => now()]);
    try {
        app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e27']);
        $scoperti = [];
    } catch (\App\Exceptions\Gestionale\ScopertiNonAccettatiException $e) {
        $scoperti = $e->getScoperti();
    }

    expect($scoperti)->toHaveCount(1)->and($scoperti[0])->toMatchArray(['immobile_id' => $b, 'importo' => 250000, 'della_delibera' => ['anno' => '2026', 'millesimi' => '500.00']]);
});

it('la scheda del 2027 dice con quali millesimi è divisa l\'opera, solo quando sono diversi dai suoi', function (string $fine, string $inizio) {
    $s = mddCaso($this, $fine, $fine < '2027-01-01', '2027-07-15');
    $frase = function () use ($s) {
        $servizio = app(ConguaglioDelRendiconto::class);
        $g = collect($servizio->righe($s['c'], $s['e27']->fresh(), $servizio->leggi($s['e27']->fresh()))['gestioni'])->firstWhere('id', $s['facciata']->id);

        return $g['in_corso']['frase'] ?? $g['opera_finita'];
    };
    $diversi = 'I millesimi del 2027 sono diversi: l\'opera è divisa con quelli del 2026, l\'anno della delibera.';
    expect($frase())->toStartWith($inizio)->not->toContain($diversi);
    mddCambia($this, $s, 600, 400, 'prossimo');
    expect($frase())->toStartWith($inizio)->toEndWith(' '.$diversi);
    if ($fine > '2027-01-01') {
        mddCambia($this, $s, 600, 400, 'anche_terminato');
        expect($frase())->not->toContain($diversi);
    }
})->with([['2027-06-30', 'Opera finita il 30/06/2027: il conguaglio è sull\'intera gestione'], ['2026-11-30', 'Opera finita il 30/11/2026: il conguaglio dell\'opera è nel rendiconto di «Esercizio 2026», che è approvato']]);

it('«Usa questi anche per il 2026» sull\'opera che non ha ancora diviso niente: chiede, e al sì l\'opera prende quelli nuovi', function () {
    $s = mddCaso($this);
    mddAncoraDaDividere($s);
    mddCambia($this, $s, 600, 400, 'prossimo');
    expect(mddDellaFacciata($s))->toBe([500.0, 500.0]);

    $rotta = route('admin.gestionale.tabelle.quote.usa-anche', [$s['c'], $s['tabella']]);
    $this->actingAs($this->user)->from('/millesimi')->post($rotta)->assertSessionHasNoErrors();
    expect(session(MillesimiConIlTerminato::FLASH))->not->toBeNull()->and(mddDellaFacciata($s))->toBe([500.0, 500.0]);
    $this->actingAs($this->user)->from('/millesimi')->post($rotta, ['dal' => 'anche_terminato'])->assertSessionHasNoErrors();
    expect(mddDellaFacciata($s))->toBe([600.0, 400.0]);
});

it('la voce che cambia tabella: «Dal 2027» lascia l\'opera con la tabella della delibera, «Anche per il 2026» la porta su quella nuova', function (bool $approvato) {
    $s = mddCaso($this, '2027-06-30', $approvato);
    $altra = \App\Models\Tabella::find($s['tabella'])->replicate()->fill(['nome' => 'Solo facciata']);
    $altra->save();
    foreach (['A' => 800, 'B' => 200] as $u => $v) {
        DB::table('quote_tabella')->insert(['tabella_id' => $altra->id, 'immobile_id' => $s['immobili'][$u]->id, 'valore' => (float) $v, 'created_at' => now(), 'updated_at' => now()]);
    }
    $pc = \App\Models\Gestionale\PianoConto::find($s['voce']->piano_conto_id);
    $manda = fn (?string $dal) => $this->actingAs($this->user)->from('/voci')->put(route('admin.gestionale.esercizi.piani-conti.conti.update', [$s['c'], $s['e27'], $pc, $s['voce']]), [
        'nome' => 'Facciata', 'tipo' => 'spesa', 'isCapitolo' => false, 'isSottoConto' => false, 'importo' => '60000,00', 'tabella_millesimale_id' => $altra->id,
        'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0, 'percentuale_usufruttuario' => 0] + ($dal === null ? [] : ['dal' => $dal]))->assertSessionHasNoErrors();

    $manda(null);
    expect(session(MillesimiConIlTerminato::FLASH))->not->toBeNull()->and(mddConguaglio($s, $s['e27']))->toBe([250000, 250000]);
    $manda('prossimo');
    expect((int) DB::table('conto_tabella_millesimale')->where('conto_id', $s['voce']->id)->value('tabella_id'))->toBe($altra->id)
        ->and(mddConguaglio($s, $s['e27']))->toBe([250000, 250000]);

    $this->actingAs($this->user)->from('/voci')->post(route('admin.gestionale.esercizi.piani-conti.conti.usa-anche', [$s['c'], $s['e27'], $pc, $s['voce']]), ['dal' => 'anche_terminato'])->assertSessionHasNoErrors();
    // € 65.000,00 per 800 e 200, meno € 30.000,00 di rate a testa.
    expect(mddConguaglio($s, $s['e27']))->toBe([2200000, -1700000]);
})->with(['il 2026 terminato' => [false], 'il 2026 approvato' => [true]]);

it('la parte dell\'inquilino tolta nel 2027: per l\'opera resta quella dell\'anno della delibera', function () {
    $s = opxCaso($this, '2027-06-30');
    $legame = (int) DB::table('conto_tabella_millesimale')->where('conto_id', $s['voce']->id)->value('id');
    DB::table('conto_tabella_ripartizioni')->where('conto_tabella_millesimale_id', $legame)->update(['percentuale' => 70]);
    DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $legame, 'soggetto' => 'inquilino', 'percentuale' => 30, 'created_at' => now(), 'updated_at' => now()]);
    $this->travelTo('2027-02-01 10:00:00');
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'terminato']);
    MillesimiDellEsercizio::scatta($s['e']->fresh(), MillesimiDellEsercizio::APERTURA);
    DB::table('conto_tabella_ripartizioni')->where('conto_tabella_millesimale_id', $legame)->where('soggetto', 'inquilino')->delete();
    DB::table('conto_tabella_ripartizioni')->where('conto_tabella_millesimale_id', $legame)->update(['percentuale' => 100]);

    $a = (int) $s['immobili']['A']->id;
    $parti = (new ReflectionMethod(ConsuntivoPerPersona::class, 'partiDellInquilino'))->invoke(new ConsuntivoPerPersona(), [$a], [], null, $s['e27']->fresh());
    expect($parti['per_gestione'])->toBe([(int) $s['facciata']->id => [$a => true]])->and($parti['per_conto'])->toHaveKey((int) $s['voce']->id);
});

/** Un esercizio nuovo con la facciata, e quello dato chiuso con la sua fotografia. */
function mddApre($test, array $s, int $anno, Esercizio $chiuso, string $giorno): Esercizio
{
    $e = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio '.$anno, 'data_inizio' => $anno.'-01-01', 'data_fine' => $anno.'-12-31', 'stato' => 'aperto']);
    legaAEsercizio($e, $s['facciata']->id);
    $test->travelTo($giorno.' 10:00:00');
    DB::table('esercizi')->where('id', $chiuso->id)->update(['stato' => 'terminato']);
    MillesimiDellEsercizio::scatta($chiuso->fresh(), MillesimiDellEsercizio::APERTURA);

    return $e;
}

/** Una spesa ordinaria di € 1.000,00 sulla stessa tabella della facciata. */
function mddOrdinaria(array $s, Esercizio $e, string $giorno): void
{
    $ord = \App\Models\Gestione::where('condominio_id', $s['c']->id)->where('tipo', 'ordinaria')->firstOrFail();
    $voce = Conto::whereIn('piano_conto_id', DB::table('piani_conti')->where('gestione_id', $ord->id)->pluck('id'))->get()
        ->first(fn ($c) => DB::table('conto_tabella_millesimale')->where('conto_id', $c->id)->exists());
    if (! DB::table('esercizio_gestione')->where('esercizio_id', $e->id)->where('gestione_id', $ord->id)->exists()) {
        legaAEsercizio($e, $ord->id);
    }
    opxSpesa($s, $e, $ord, $voce, $s['giornale'], 100000, $giorno);
}

/** La facciata con le due fatture nel 2027, la tabella a zero il 31/12/2026 (la delibera è del 10/12/2026) e 500 e 500 scritti nel 2027. */
function mddCompilataNel2027($test): array
{
    $s = opxCaso($test, '2028-06-30');
    DB::table('piani_rate')->where('id', $s['piano_facciata']->id)->update(['data_delibera_assemblea' => '2026-12-10']);
    DB::table('scritture_contabili')->where('gestione_id', $s['facciata']->id)->where('tipo_movimento', 'fattura_acquisto')->update(['esercizio_id' => $s['e27']->id]);
    $test->travelTo('2027-01-15 10:00:00');
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'terminato']);
    MillesimiDellEsercizio::scatta($s['e']->fresh(), MillesimiDellEsercizio::APERTURA);
    $s['tabella'] = (int) DB::table('tabelle')->where('condominio_id', $s['c']->id)->value('id');
    $foto = DB::table('fotografie_dei_millesimi')->where('esercizio_id', $s['e']->id)->where('tipo', 'tabella')->where('oggetto_id', $s['tabella'])->pluck('id');
    DB::table('fotografie_dei_valori')->whereIn('fotografia_id', $foto)->update(['valore' => 0]);

    return $s;
}

it('i lavori finiti nel 2026 e ratificati nel 2027: l\'opera legge i millesimi del 2026, che un cambio del 2027 non tocca', function (bool $approvato) {
    $s = opxCaso($this, '2026-11-30');
    DB::table('piani_rate')->where('id', $s['piano_facciata']->id)->update(['data_delibera_assemblea' => '2027-01-20', 'esercizio_id' => $s['e27']->id]);
    $this->travelTo('2027-02-01 10:00:00');
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'terminato']);
    MillesimiDellEsercizio::scatta($s['e']->fresh(), MillesimiDellEsercizio::APERTURA);
    $s['tabella'] = (int) DB::table('tabelle')->where('condominio_id', $s['c']->id)->value('id');
    if ($approvato) {
        cdpVersione($s['e']->fresh());
        \App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio::approva($s['c'], $s['e']->fresh(), ['rate_non_pagate' => 'restano', 'rate_mai_emesse' => 'nel_conguaglio'], $this->user);
    }
    expect(mddConguaglio($s, $s['e']))->toBe([-1000000, -1000000]);
    $finestra = mddCambia($this, $s, 600, 400);
    if ($approvato) {
        expect($finestra)->toBeNull()->and(mddConguaglio($s, $s['e']))->toBe([-1000000, -1000000]);

        return;
    }
    // Solo terminato: l'assemblea deve ancora votarlo, e si chiede.
    expect(array_column($finestra['scelte'], 'titolo'))->toBe(['Dal 2027', 'Anche per il 2026']);
    mddCambia($this, $s, 600, 400, 'prossimo');
    expect(mddConguaglio($s, $s['e']))->toBe([-1000000, -1000000]);
    expect(mddCambia($this, $s, 600.5, 399.5, 'anche_terminato'))->toBeNull()->and(mddConguaglio($s, $s['e']))->toBe([-598000, -1402000]);
})->with([[true], [false]]);

it('«Anche per il 2026», scelto per una spesa ordinaria, non cambia l\'opera già conguagliata nel 2027 approvato', function () {
    $s = mddCaso($this, '2027-06-30');
    mddOrdinaria($s, $s['e'], '2026-10-01');
    mddApre($this, $s, 2028, $s['e27'], '2028-01-20');
    cdpVersione($s['e27']->fresh());
    expect(mddConguaglio($s, $s['e27']))->toBe([250000, 250000]);

    $finestra = mddCambia($this, $s, 600, 400);
    expect($finestra['nota'])->toContain('Un anno approvato non cambia mai')->and(json_encode($finestra, JSON_UNESCAPED_UNICODE))->not->toContain('Facciata');
    mddCambia($this, $s, 600, 400, 'anche_terminato');
    $righe = fn () => DB::table('fotografie_dei_valori as v')->join('fotografie_dei_millesimi as f', 'f.id', '=', 'v.fotografia_id')->where('f.esercizio_id', $s['e']->id)
        ->where('f.tipo', 'tabella')->where('f.oggetto_id', $s['tabella'])->where('v.immobile_id', $s['immobili']['A']->id)->orderBy('f.gestione_id')->pluck('v.valore', 'f.gestione_id')
        ->map(fn ($v) => (float) $v)->all();
    expect(mddConguaglio($s, $s['e27']))->toBe([250000, 250000])->and($righe())->toBe([0 => 600.0, $s['facciata']->id => 500.0]);
    // Una seconda correzione: la riga dell'opera resta quella di prima.
    mddCambia($this, $s, 610, 390, 'anche_terminato');
    expect(mddConguaglio($s, $s['e27']))->toBe([250000, 250000])->and($righe())->toBe([0 => 610.0, $s['facciata']->id => 500.0]);
});

it('la tabella vuota alla delibera e compilata nel 2027: l\'opera tiene i millesimi del 2027 anche nel 2028, e il cambio si chiede', function (bool $conUnOrdinaria) {
    $s = mddCompilataNel2027($this);
    if ($conUnOrdinaria) {
        mddOrdinaria($s, $s['e27'], '2027-10-01');
    }
    $e28 = mddApre($this, $s, 2028, $s['e27'], '2028-01-20');
    expect(mddConguaglio($s, $e28))->toBe([250000, 250000]);

    $finestra = mddCambia($this, $s, 600, 400);
    $testi = array_column($finestra['scelte'], 'testo', 'titolo');
    expect(array_keys($testi))->toBe(['Dal 2028', 'Anche per il 2027'])->and($testi['Dal 2028'])->toContain('«Facciata» resta divisa tutta con i millesimi di prima, anche le spese del 2028.');
    mddCambia($this, $s, 600, 400, 'prossimo');
    expect(mddConguaglio($s, $e28))->toBe([250000, 250000]);
    $servizio = app(ConguaglioDelRendiconto::class);
    $scheda = json_encode(collect($servizio->righe($s['c'], $e28->fresh(), $servizio->leggi($e28->fresh()))['gestioni'])->firstWhere('id', $s['facciata']->id), JSON_UNESCAPED_UNICODE);
    expect($scheda)->toContain('I millesimi del 2028 sono diversi: l\'opera è divisa con quelli del 2027, il primo anno in cui la tabella era compilata.');
    mddCambia($this, $s, 610, 390, 'anche_terminato');
    expect(mddConguaglio($s, $e28))->toBe([965000, -465000]);
})->with([[false], [true]]);

it('la tabella vuota alla delibera e compilata nel 2027, con il 2027 approvato: la finestra dice da quale anno legge l\'opera', function () {
    $s = mddCompilataNel2027($this);
    mddApre($this, $s, 2028, $s['e27'], '2028-01-20');
    cdpVersione($s['e27']->fresh());
    expect(mddCambia($this, $s, 600, 400)['sottotitolo'])->toContain('Il 2027 è approvato. «Facciata» si divide con i millesimi del 2027, il primo anno in cui la tabella era compilata, e non è ancora conguagliata.');
});

it('la tabella corretta a febbraio prima che il piano ci sia: la domanda c\'è, e il piano con la delibera di dicembre prende ciò che si è scelto', function (float $neri, float $verdi, bool $approvato, string $dal, array $rate, array $conguaglio) {
    $s = opxCaso($this, '2027-06-30');
    mddAncoraDaDividere($s);
    DB::table('piano_rate_capitoli')->where('piano_rate_id', $s['piano_facciata']->id)->delete();
    DB::table('piani_rate')->where('id', $s['piano_facciata']->id)->delete();
    $s['tabella'] = (int) DB::table('tabelle')->where('condominio_id', $s['c']->id)->value('id');
    foreach (['A' => $neri, 'B' => $verdi] as $u => $v) {
        DB::table('quote_tabella')->where('tabella_id', $s['tabella'])->where('immobile_id', $s['immobili'][$u]->id)->update(['valore' => $v]);
    }
    $this->travelTo('2027-01-10 10:00:00');
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'terminato']);
    MillesimiDellEsercizio::scatta($s['e']->fresh(), MillesimiDellEsercizio::APERTURA);
    if ($approvato) {
        cdpVersione($s['e']->fresh());
    }
    $this->travelTo('2027-02-01 10:00:00');
    $finestra = mddCambia($this, $s, 500, 500);
    expect($finestra['predefinita'])->toBe('anche_terminato')
        ->and($finestra['scelte'][0]['testo'])->toContain('Con la delibera nel 2026, «Facciata» si dividerà con i millesimi nuovi.')
        ->and($finestra['scelte'][1]['testo'])->toContain('Con la delibera nel 2026, «Facciata» si dividerà con i millesimi di prima.');
    if ($approvato) {
        expect($finestra['sottotitolo'])->toContain('Il 2026 è approvato. «Facciata» non ha ancora la data della delibera: se è del 2026, si dividerà con i millesimi del 2026.');
    }
    mddCambia($this, $s, 500, 500, $dal);
    $this->travelTo('2027-02-15 10:00:00');
    opxPiano($s, $s['e27'], 'Facciata', 6000000, '2026-12-10', '2027-03-10');
    opxSpesa($s, $s['e27'], $s['facciata'], $s['voce'], $s['giornale'], 6500000, '2027-05-16');
    $per = DB::table('rate_quote as q')->join('rate as r', 'r.id', '=', 'q.rata_id')->join('piani_rate as p', 'p.id', '=', 'r.piano_rate_id')->where('p.nome', 'Facciata')
        ->where('p.condominio_id', $s['c']->id)->selectRaw('q.anagrafica_id, sum(q.importo) as t')->groupBy('q.anagrafica_id')->pluck('t', 'anagrafica_id');
    expect([(int) ($per[$s['persone']['neri']->id] ?? 0), (int) ($per[$s['persone']['verdi']->id] ?? 0)])->toBe($rate)->and(mddConguaglio($s, $s['e27']))->toBe($conguaglio);
})->with([
    'a metà' => [500, 0, false, 'anche_terminato', [3000000, 3000000], [250000, 250000]],
    'sbagliata' => [600, 400, false, 'anche_terminato', [3000000, 3000000], [250000, 250000]],
    'sbagliata, 2026 approvato' => [600, 400, true, 'anche_terminato', [3000000, 3000000], [250000, 250000]],
    'lasciata, 2026 approvato' => [600, 400, true, 'prossimo', [3600000, 2400000], [300000, 200000]],
]);

it('la pagina «Già versato» mostra la quota con cui l\'opera si divide, non quella dei millesimi di oggi', function () {
    $s = mddCaso($this, '2027-06-30');
    mddCambia($this, $s, 600, 400, 'prossimo');
    $rotta = collect(\Illuminate\Support\Facades\Route::getRoutes())->first(fn ($r) => str_contains((string) $r->getActionName(), 'ContributoVersatoController@edit'))->getName();
    $props = $this->actingAs($this->user)->get(route($rotta, [$s['c'], $s['voce']]))->viewData('page')['props'];
    expect(array_column($props['righe'], 'quota_lorda'))->toBe([3000000, 3000000])->and(array_column($props['righe'], 'millesimi'))->toBe([500.0, 500.0]);
});

/** Via il piano della facciata, con le sue rate: l'opera c'è, con le sue fatture, e la delibera non è ancora scritta da nessuna parte. */
function mddSenzaPiano(array $s): void
{
    DB::table('righe_riparto')->where('piano_rate_id', $s['piano_facciata']->id)->delete();
    DB::table('rate')->where('piano_rate_id', $s['piano_facciata']->id)->delete();
    DB::table('piano_rate_capitoli')->where('piano_rate_id', $s['piano_facciata']->id)->delete();
    DB::table('piani_rate')->where('id', $s['piano_facciata']->id)->delete();
}

function mddSenzaLeSpeseDel(array $s, Esercizio $e): void
{
    DB::table('righe_scritture')->whereIn('scrittura_id', DB::table('scritture_contabili')->where('gestione_id', $s['facciata']->id)->where('esercizio_id', $e->id)
        ->where('tipo_movimento', 'fattura_acquisto')->pluck('id'))->delete();
}

it('la tabella corretta prima del piano, con una fattura già registrata: le cifre non cambiano, e la domanda c\'è lo stesso', function (float $neri, float $verdi, string $delibera, ?string $fine, string $frase, bool $approvato) {
    $s = opxCaso($this, $fine);
    mddSenzaPiano($s);
    mddSenzaLeSpeseDel($s, $s['e27']);
    $s['tabella'] = (int) DB::table('tabelle')->where('condominio_id', $s['c']->id)->value('id');
    foreach (['A' => $neri, 'B' => $verdi] as $u => $v) {
        DB::table('quote_tabella')->where('tabella_id', $s['tabella'])->where('immobile_id', $s['immobili'][$u]->id)->update(['valore' => $v]);
    }
    $this->travelTo('2027-01-10 10:00:00');
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'terminato']);
    MillesimiDellEsercizio::scatta($s['e']->fresh(), MillesimiDellEsercizio::APERTURA);
    if ($approvato) {
        cdpVersione($s['e']->fresh());
    }
    $finestra = mddCambia($this, $s, 500, 500);
    expect($finestra['predefinita'])->toBe('anche_terminato')->and($finestra['scelte'][0]['testo'])->toContain($frase)->and($finestra['scelte'][0]['cifre'])->toBe([]);
    mddCambia($this, $s, 500, 500, 'anche_terminato');
    $this->travelTo('2027-02-15 10:00:00');
    opxPiano($s, $s['e27'], 'Facciata', 6000000, $delibera, '2027-03-10');
    expect(mddQuote($s, 'Facciata'))->toBe([3000000, 3000000]);
})->with([
    'a metà' => [500, 0, '2026-12-10', '2027-06-30', 'Con la delibera nel 2026, «Facciata» si dividerà con i millesimi nuovi.', true],
    'senza fine' => [600, 400, '2026-12-10', null, 'Con la delibera nel 2026, «Facciata» si dividerà con i millesimi nuovi.', false],
    'finita nel 2026, ratificata nel 2027' => [600, 400, '2027-02-10', '2026-11-30', '«Facciata», finita nel 2026, si dividerà con i millesimi nuovi quando ci sarà la delibera.', true],
]);

it('una straordinaria senza delibera di due anni fa, mai usata, non fa comparire la domanda', function () {
    $s = opxCaso($this, '2027-06-30');
    mddAncoraDaDividere($s);
    mddSenzaPiano($s);
    DB::table('esercizio_gestione')->where('gestione_id', $s['facciata']->id)->where('esercizio_id', $s['e27']->id)->delete();
    $s['tabella'] = (int) DB::table('tabelle')->where('condominio_id', $s['c']->id)->value('id');
    $this->travelTo('2027-01-10 10:00:00');
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'terminato']);
    MillesimiDellEsercizio::scatta($s['e']->fresh(), MillesimiDellEsercizio::APERTURA);
    Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2028', 'data_inizio' => '2028-01-01', 'data_fine' => '2028-12-31', 'stato' => 'aperto']);
    $this->travelTo('2028-01-20 10:00:00');
    DB::table('esercizi')->where('id', $s['e27']->id)->update(['stato' => 'terminato']);
    MillesimiDellEsercizio::scatta($s['e27']->fresh(), MillesimiDellEsercizio::APERTURA);
    expect(mddCambia($this, $s, 600, 400))->toBeNull();
});

it('l\'opera senza delibera ma con la competenza sulle fatture, conguagliata nel 2026 approvato, non si tocca', function () {
    $s = opxCaso($this, '2026-11-30');
    DB::table('piani_rate')->where('id', $s['piano_facciata']->id)->update(['data_delibera_assemblea' => null]);
    mddSenzaLeSpeseDel($s, $s['e27']);
    $colonne = array_flip(\Illuminate\Support\Facades\Schema::getColumnListing('fornitori'));
    $fornitore = DB::table('fornitori')->insertGetId(array_intersect_key(['nome' => 'Impresa', 'ragione_sociale' => 'Impresa', 'denominazione' => 'Impresa', 'created_at' => now(), 'updated_at' => now()], $colonne));
    $scrittura = DB::table('scritture_contabili')->where('gestione_id', $s['facciata']->id)->where('esercizio_id', $s['e']->id)->where('tipo_movimento', 'fattura_acquisto')->first();
    $fattura = DB::table('fatture_passive')->insertGetId(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id, 'fornitore_id' => $fornitore, 'tipo_documento' => 'fattura', 'numero_documento' => 'F-1',
        'data_documento' => '2026-09-15', 'data_scadenza' => '2026-09-15', 'importo_imponibile' => 1, 'importo_iva' => 0, 'totale_documento' => 1, 'netto_a_pagare' => 1, 'stato_approvazione' => 'approvata',
        'competenza_dal' => '2026-09-15', 'competenza_al' => '2026-09-15', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('fattura_scrittura')->insert(['fattura_passiva_id' => $fattura, 'scrittura_contabile_id' => $scrittura->id, 'importo_allocato' => 1, 'tipo' => 'competenza', 'created_at' => now(), 'updated_at' => now()]);
    $this->travelTo('2027-02-01 10:00:00');
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'terminato']);
    MillesimiDellEsercizio::scatta($s['e']->fresh(), MillesimiDellEsercizio::APERTURA);
    $s['tabella'] = (int) DB::table('tabelle')->where('condominio_id', $s['c']->id)->value('id');
    cdpVersione($s['e']->fresh());
    $prima = mddConguaglio($s, $s['e']);
    expect($prima)->toBe([-1000000, -1000000])->and(mddCambia($this, $s, 600, 400))->toBeNull();
    $riga = MillesimiConIlTerminato::perLaRiga((int) $s['c']->id, \App\Models\Tabella::find($s['tabella']))->riga();
    expect($riga['puo_usarli'])->toBeFalse()->and(mddConguaglio($s, $s['e']))->toBe($prima);
});

/** La voce della facciata passa alla tabella nuova «Solo facciata», 800 e 200, dalla scheda della voce del 2027. */
function mddVoceSuUnAltraTabella($test, array $s, string $dal): void
{
    $altra = \App\Models\Tabella::find($s['tabella'])->replicate()->fill(['nome' => 'Solo facciata']);
    $altra->save();
    foreach (['A' => 800, 'B' => 200] as $u => $v) {
        DB::table('quote_tabella')->insert(['tabella_id' => $altra->id, 'immobile_id' => $s['immobili'][$u]->id, 'valore' => $v, 'created_at' => now(), 'updated_at' => now()]);
    }
    $test->actingAs($test->user)->from('/voci')->put(route('admin.gestionale.esercizi.piani-conti.conti.update', [$s['c'], $s['e27'], $s['voce']->piano_conto_id, $s['voce']]), [
        'nome' => 'Facciata', 'tipo' => 'spesa', 'isCapitolo' => false, 'isSottoConto' => false, 'importo' => '60000,00', 'tabella_millesimale_id' => $altra->id,
        'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0, 'percentuale_usufruttuario' => 0, 'dal' => $dal])->assertSessionHasNoErrors();
}

it('la voce passata a un\'altra tabella legge ancora quella della delibera: correggendo la vecchia tabella la finestra nomina l\'opera, e un anno approvato resta fermo', function (bool $approvato) {
    $s = mddCaso($this, '2027-06-30');
    mddOrdinaria($s, $s['e'], '2026-10-01');
    mddVoceSuUnAltraTabella($this, $s, 'prossimo');
    mddApre($this, $s, 2028, $s['e27'], '2028-01-20');
    if ($approvato) {
        cdpVersione($s['e27']->fresh());
    }
    expect(mddConguaglio($s, $s['e27']))->toBe([250000, 250000]);
    $finestra = mddCambia($this, $s, 600, 400);
    $testo = json_encode($finestra, JSON_UNESCAPED_UNICODE);
    mddCambia($this, $s, 600, 400, 'anche_terminato');
    if ($approvato) {
        expect($testo)->not->toContain('Facciata')->and(mddConguaglio($s, $s['e27']))->toBe([250000, 250000]);
    } else {
        expect($testo)->toContain('«Facciata» si divide tutta con i millesimi nuovi.')->and(mddConguaglio($s, $s['e27']))->toBe([900000, -400000]);
    }
})->with([[true], [false]]);

it('annullata l\'approvazione del 2027, «Usa questi anche per…» riscrive anche la riga che l\'opera aveva tenuto', function () {
    $s = mddCaso($this, '2027-06-30');
    mddOrdinaria($s, $s['e'], '2026-10-01');
    mddApre($this, $s, 2028, $s['e27'], '2028-01-20');
    $versione = cdpVersione($s['e27']->fresh());
    mddCambia($this, $s, 600, 400, 'anche_terminato');
    expect(mddConguaglio($s, $s['e27']))->toBe([250000, 250000]);
    DB::table('rendiconto_versioni')->where('id', $versione->id)->update(['stato' => 'annullata']);
    $rotta = route('admin.gestionale.tabelle.quote.usa-anche', [$s['c'], $s['tabella']]);
    $this->actingAs($this->user)->from('/millesimi')->post($rotta)->assertSessionHasNoErrors();
    expect(array_column(session(MillesimiConIlTerminato::FLASH)['scelte'], 'titolo'))->toContain('Anche per il 2026 e il 2027');
    $this->actingAs($this->user)->from('/millesimi')->post($rotta, ['dal' => 'anche_terminato'])->assertSessionHasNoErrors();
    expect(mddConguaglio($s, $s['e27']))->toBe([900000, -400000]);
});

it('le spese arrivate dopo la fine, conguagliate nel 2027 approvato, non cambiano con «Anche per il 2026»', function (bool $conUnOrdinaria) {
    $s = mddCaso($this, '2026-11-30');
    if ($conUnOrdinaria) {
        mddOrdinaria($s, $s['e'], '2026-10-01');
    }
    mddApre($this, $s, 2028, $s['e27'], '2028-01-20');
    cdpVersione($s['e27']->fresh());
    expect(mddConguaglio($s, $s['e27']))->toBe([1250000, 1250000]);
    $finestra = mddCambia($this, $s, 600, 400);
    if ($conUnOrdinaria) {
        expect($finestra['scelte'][1]['testo'])->toContain('«Facciata» resta con i millesimi di prima: è già conguagliata nel 2027, che è approvato.')
            // Neri nel 2026: € 10.000,00 a credito della facciata, che restano, e l'ordinaria da € 100,00 a credito a zero.
            ->and(array_slice($finestra['scelte'][1]['cifre'][0]['righe'][0], 1))->toBe(['prima' => '€ 10.100,00', 'dopo' => '€ 10.000,00']);
    } else {
        expect($finestra)->toBeNull();
    }
    mddCambia($this, $s, 600, 400, 'anche_terminato');
    expect(mddConguaglio($s, $s['e27']))->toBe([1250000, 1250000])->and(mddConguaglio($s, $s['e']))->toBe([-1000000, -1000000]);
})->with([[false], [true]]);

it('la fine spostata cambia l\'anno dei millesimi: il messaggio lo dice, solo quando i due anni hanno millesimi diversi', function (float $neri, bool $loDice) {
    $s = mddCaso($this, '2026-11-30');
    mddSenzaPiano($s);
    opxPiano($s, $s['e27'], 'Ratifica', 6500000, '2027-01-20', '2027-03-10');
    if ($neri !== 500.0) {
        mddCambia($this, $s, $neri, 1000 - $neri, 'prossimo');
    }
    // Coda 1037: la fine di una straordinaria si sposta riaprendo i lavori, e chiudendoli con l'altro giorno. Con i lavori riaperti l'anno è quello della
    // delibera: lo dicono la finestra, prima, e il messaggio, dopo; la chiusura nel 2027 non lo ripete.
    $lavori = fn (string $rotta, array $campi = []) => $this->actingAs($this->user)->from('/g')
        ->post(route('admin.gestionale.esercizi.gestioni.' . $rotta, [$s['c'], $s['e27'], $s['facciata']]), $campi)->assertSessionHasNoErrors()->getSession()->get('message')['message'];
    $frase = 'Con questa data «Facciata» si divide con i millesimi del 2027, l\'anno della delibera, e non più con quelli del 2026: le rate già chieste non cambiano, il conguaglio sì.';
    $finestra = $this->actingAs($this->user)->getJson(route('admin.gestionale.esercizi.gestioni.lavori', [$s['c'], $s['e27'], $s['facciata']]) . '?riapri=1')->json('avvisi');
    $messaggio = $lavori('riapri-i-lavori');
    expect(in_array($frase, $finestra, true))->toBe($loDice)
        ->and(str_contains($messaggio, $frase))->toBe($loDice)->and(str_contains($messaggio, 'millesimi'))->toBe($loDice)
        ->and($lavori('chiudi-i-lavori', ['data_fine' => '2027-01-31']))->not->toContain('millesimi');
})->with([[600.0, true], [500.0, false]]);

it('la finestra con due opere, una con la delibera e una senza: ogni frase va alla sua', function () {
    $s = opxCaso($this, '2027-06-30');
    $tetto = \App\Models\Gestione::create(['condominio_id' => $s['c']->id, 'nome' => 'Tetto', 'tipo' => 'straordinaria', 'descrizione' => 'Tetto', 'attiva' => true, 'data_inizio' => '2026-01-01', 'data_fine' => null]);
    legaAEsercizio($s['e'], $tetto->id);
    $pc = \App\Models\Gestionale\PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $tetto->id, 'nome' => 'Tetto']);
    $voce = Conto::create(['piano_conto_id' => $pc->id, 'nome' => 'Tetto', 'tipo' => 'spesa', 'natura_spesa' => 'straordinaria', 'importo' => 1000000]);
    $s['tabella'] = (int) DB::table('tabelle')->where('condominio_id', $s['c']->id)->value('id');
    DB::table('conto_tabella_millesimale')->insert(['conto_id' => $voce->id, 'tabella_id' => $s['tabella'], 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
    $this->travelTo('2027-02-01 10:00:00');
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'terminato']);
    MillesimiDellEsercizio::scatta($s['e']->fresh(), MillesimiDellEsercizio::APERTURA);
    cdpVersione($s['e']->fresh());
    $finestra = mddCambia($this, $s, 600, 400);
    expect(array_column($finestra['scelte'], 'titolo'))->toBe(['Solo dal 2027', 'Anche per la gestione «Facciata» e la gestione «Tetto»'])
        ->and($finestra['sottotitolo'])->toContain('«Facciata» si divide con i millesimi dell\'anno della delibera, il 2026, e non è ancora conguagliata. «Tetto» non ha ancora la data della delibera: se è del 2026, si dividerà con i millesimi del 2026.')
        ->and($finestra['scelte'][1]['testo'])->toBe('«Facciata» si divide tutta con i millesimi nuovi. Con la delibera nel 2026, «Tetto» si dividerà con i millesimi nuovi.');
});
