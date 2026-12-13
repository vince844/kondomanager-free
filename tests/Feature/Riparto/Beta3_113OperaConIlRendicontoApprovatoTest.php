<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'opera con il conguaglio già portato nel nuovo esercizio (1.13.0-beta.3, Coda 1038, decisione 1299). La facciata di `opxCaso`: Neri e Verdi a metà, € 30.000,00 chiesti a
 * testa nel 2026, spese € 40.000,00 nel 2026 e € 25.000,00 nel 2027. In tutto ognuno deve versare ancora € 2.500,00, qualunque strada si prenda:
 *
 * A. finita nel 2026, approvato: −10.000,00 nel 2026 e +12.500,00 nel 2027;
 * B. come A, con un secondo piano da € 5.000,00 nel 2027: −10.000,00, 2.500,00 chiesti con le rate, e +10.000,00 nel 2027;
 * C. il secondo piano è nato prima di «Approva»: −12.500,00, 2.500,00 chiesti, +12.500,00;
 * D. approvato con l'opera in corso, la fine nel 2027: +2.500,00 nel 2027.
 *
 * Il taglio è il riporto scritto da «Approva», non la versione approvata né lo stato: senza un riporto le cifre restano quelle di prima, per chi aggiorna e
 * per il piano a saldo fatto fra l'assemblea e il clic.
 */

use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RendicontoVersione;
use App\Models\User;
use App\Services\Gestionale\ConguaglioDelRendiconto;
use App\Services\Gestionale\ConsuntivoPerPersona;
use App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio;
use App\Services\Gestionale\VersioniDelRendiconto;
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
    foreach (['Accesso pannello amministratore', 'Modifica condomini', 'Modifica piani rate', 'Elimina piani rate'] as $permesso) {
        $ruolo->givePermissionTo(Permission::firstOrCreate(['name' => $permesso, 'guard_name' => 'web']));
    }
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
    $this->withoutVite();
});

/** Il 2026 termina e l'assemblea ne approva la versione, il giorno dato. */
function oraApprovato($test, array $s, string $giorno = '2027-02-01', array $attributi = []): RendicontoVersione
{
    $test->travelTo($giorno.' 10:00:00');
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'terminato']);

    return cdpVersione($s['e']->fresh(), $attributi);
}

/** «Approva il 2026»: il conguaglio va nel 2027. */
function oraRiporta($test, array $s, string $giorno = '2027-02-10'): void
{
    $test->travelTo($giorno.' 10:00:00');
    ChiusuraDellEsercizio::approva($s['c'], $s['e']->fresh(), ['rate_non_pagate' => 'restano', 'rate_mai_emesse' => 'nel_conguaglio'], $test->user);
}

/** [portato dal 2026 sulla facciata, quote chieste con i piani del 2027, conguaglio del 2027] di una persona, in centesimi. */
function oraConto(array $s, string $chi): array
{
    $aid = $s['persone'][$chi]->id;
    $g = $s['facciata']->id;
    $chieste = (int) DB::table('rate_quote as q')->join('rate as r', 'r.id', '=', 'q.rata_id')->join('piani_rate as p', 'p.id', '=', 'r.piano_rate_id')
        ->where('p.gestione_id', $g)->where('p.esercizio_id', $s['e27']->id)->where('q.anagrafica_id', $aid)->sum('q.importo');

    return [(int) DB::table('saldi')->whereNotNull('chiusura_id')->where('gestione_id', $g)->where('anagrafica_id', $aid)->sum('saldo_iniziale'), $chieste, oraConguaglio($s, $s['e27'], $chi)];
}

/** Il conguaglio della facciata di una persona in un esercizio. */
function oraConguaglio(array $s, Esercizio $e, string $chi): int
{
    return (int) (opxRiga((new ConsuntivoPerPersona())->perEsercizio($e->fresh()), $s, $chi)['conguaglio'] ?? 0);
}

/** Il secondo piano dell'opera, del 2027: € 5.000,00. */
function oraSecondoPiano($test, array $s, string $giorno, string $nome = 'Facciata 2027, a saldo', int $importo = 500000): PianoRate
{
    $test->travelTo($giorno.' 10:00:00');
    opxPiano($s, $s['e27'], $nome, $importo, '2027-01-10', '2027-04-10');

    return PianoRate::where('nome', $nome)->firstOrFail();
}

it('A: finita nel 2026 e approvata, le spese del 2027 si conguagliano nel 2027; in tutto € 2.500,00 a testa', function () {
    $s = opxCaso($this, '2026-11-30');
    oraApprovato($this, $s);
    oraRiporta($this, $s);

    foreach (['neri', 'verdi'] as $chi) {
        expect(oraConto($s, $chi))->toBe([-1000000, 0, 1250000]);
    }
});

it('B: il secondo piano nato dopo «Approva» conta nel 2027, e il 2026 non cambia', function () {
    $s = opxCaso($this, '2026-11-30');
    oraApprovato($this, $s);
    oraRiporta($this, $s);
    $piano = oraSecondoPiano($this, $s, '2027-03-01');

    foreach (['neri', 'verdi'] as $chi) {
        expect(oraConto($s, $chi))->toBe([-1000000, 250000, 1000000])->and(oraConguaglio($s, $s['e'], $chi))->toBe(-1000000);
    }
    $g = (new ConsuntivoPerPersona())->perEsercizio($s['e27']->fresh())['gestioni'][$s['facciata']->id];
    expect($g['finita_prima'])->toMatchArray(['speso_esercizio' => 2500000, 'chiesti' => 500000, 'approvato' => true])->and($g['piani'])->toBe([$piano->id]);
});

it('C: il secondo piano nato prima di «Approva», anche dopo l\'assemblea, è nel conguaglio del 2026 e nel 2027 non conta un\'altra volta', function (string $giorno) {
    $s = opxCaso($this, '2026-11-30');
    if ($giorno < '2027-02-01') {
        oraSecondoPiano($this, $s, $giorno);
        oraApprovato($this, $s);
    } else {
        oraApprovato($this, $s);
        oraSecondoPiano($this, $s, $giorno);
    }
    expect(oraConguaglio($s, $s['e27'], 'neri'))->toBe(1250000);
    oraRiporta($this, $s, '2027-03-01');

    foreach (['neri', 'verdi'] as $chi) {
        expect(oraConto($s, $chi))->toBe([-1250000, 250000, 1250000]);
    }

    // Un altro piano, nato dopo il riporto, conta nel 2027. Con le scelte da rifare torna tutto nel 2026.
    oraSecondoPiano($this, $s, '2027-05-01', 'Facciata 2027, secondo saldo', 100000);
    expect(oraConto($s, 'neri'))->toBe([-1250000, 300000, 1200000]);
    ChiusuraDellEsercizio::rifai($s['c'], $s['e']->fresh(), $this->user);
    expect(oraConto($s, 'neri'))->toBe([0, 300000, 1250000])->and(oraConguaglio($s, $s['e'], 'neri'))->toBe(-1300000);
})->with(['prima dell\'assemblea' => ['2027-01-15'], 'fra l\'assemblea e il clic' => ['2027-02-15']]);

it('D: approvata «in corso», con la fine nel 2027: un conguaglio solo, nel 2027', function () {
    $s = opxCaso($this, '2027-06-30');
    oraApprovato($this, $s);
    oraRiporta($this, $s);

    foreach (['neri', 'verdi'] as $chi) {
        expect(oraConto($s, $chi))->toBe([0, 0, 250000]);
    }
});

it('chi aggiorna non vede cambiare niente: senza un riporto il piano dell\'anno dopo resta nel conguaglio dell\'opera, anche con l\'anno approvato o bloccato', function (string $stato, bool $versione) {
    $s = opxCaso($this, '2026-11-30');
    if ($versione) {
        oraApprovato($this, $s);
    }
    oraSecondoPiano($this, $s, '2027-03-01');
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => $stato]);

    expect(oraConguaglio($s, $s['e'], 'neri'))->toBe(-1250000)->and(oraConguaglio($s, $s['e27'], 'neri'))->toBe(1250000);
})->with([['terminato', false], ['terminato', true], ['approvato', false], ['bloccato', false]]);

it('con il riparto non approvato il riporto aspetta, e un piano nato intanto è ancora nel conguaglio del 2026', function () {
    $s = opxCaso($this, '2026-11-30');
    oraApprovato($this, $s, '2027-02-01', ['riparto_approvato' => false]);
    oraRiporta($this, $s);
    oraSecondoPiano($this, $s, '2027-03-01');
    expect(oraConto($s, 'neri'))->toBe([0, 250000, 1250000])->and(oraConguaglio($s, $s['e'], 'neri'))->toBe(-1250000);
});

it('un piano ancora senza rate quando si approva conta nel suo anno, quando le rate ci sono', function () {
    $s = opxCaso($this, '2026-11-30');
    $piano = oraSecondoPiano($this, $s, '2027-01-15');
    $righe = DB::table('righe_riparto')->where('piano_rate_id', $piano->id)->get();
    $rate = DB::table('rate')->where('piano_rate_id', $piano->id)->get();
    $quote = DB::table('rate_quote')->whereIn('rata_id', $rate->pluck('id'))->get();
    foreach (['righe_riparto', 'rate'] as $tabella) {
        DB::table($tabella)->where('piano_rate_id', $piano->id)->delete();
    }
    oraApprovato($this, $s);
    oraRiporta($this, $s);
    foreach ([['rate', $rate], ['rate_quote', $quote], ['righe_riparto', $righe]] as [$tabella, $elenco]) {
        DB::table($tabella)->insertOrIgnore($elenco->map(fn ($r) => (array) $r)->all());
    }

    expect(oraConto($s, 'neri'))->toBe([-1000000, 250000, 1000000]);
});

it('un piano del 2027 e uno del 2028, con il 2026 approvato: ognuno nel suo anno', function () {
    $s = opxCaso($this, '2026-11-30');
    oraApprovato($this, $s);
    oraRiporta($this, $s);
    $e28 = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2028', 'data_inizio' => '2028-01-01', 'data_fine' => '2028-12-31', 'stato' => 'aperto']);
    legaAEsercizio($e28, $s['facciata']->id);
    oraSecondoPiano($this, $s, '2027-03-01');
    $this->travelTo('2028-03-01 10:00:00');
    opxPiano($s, $e28, 'Facciata 2028', 100000, '2028-02-20', '2028-04-10');

    // 2028: nessuna spesa, € 500,00 chiesti a testa: si restituiscono lì.
    expect(oraConto($s, 'neri'))->toBe([-1000000, 250000, 1000000])->and(oraConguaglio($s, $e28, 'neri'))->toBe(-50000);
});

it('il secondo piano a nome di chi ha comprato nel 2027: chi ha comprato riprende ciò che ha versato, chi ha venduto paga la sua metà', function () {
    $s = opxCaso($this, '2026-11-30');
    oraApprovato($this, $s);
    oraRiporta($this, $s, '2027-02-01');
    $gialli = opxPassaggioConCoppia($s, $s['e27'], '2027-02-15');
    DB::table('saldi')->where('gestione_id', $s['facciata']->id)->whereNotNull('subentro_id')->delete();
    DB::table('subentri')->delete();
    $this->travelTo('2027-03-01 10:00:00');
    opxPiano($s, $s['e27'], 'Facciata 2027, a saldo', 500000, '2027-02-20', '2027-04-10');
    $s['persone']['gialli'] = $gialli;

    // Le spese vanno alla delibera che ha approvato l'opera (01/02/2026, Verdi); il piano del 2027 a chi c'era il 20/02/2027 (Gialli).
    expect(oraConguaglio($s, $s['e27'], 'verdi'))->toBe(1250000)->and(oraConguaglio($s, $s['e27'], 'gialli'))->toBe(-250000);
});

it('la coppia di un passaggio conta nel 2027 solo se ha preso il piano che conta lì, non le rate già conguagliate con l\'opera', function (bool $delSecondo, array $attesi) {
    $s = opxCaso($this, '2026-11-30');
    oraApprovato($this, $s);
    oraRiporta($this, $s, '2027-02-01');
    $secondo = oraSecondoPiano($this, $s, '2027-03-01');
    $this->travelTo('2027-05-01 10:00:00');
    $s['persone']['gialli'] = opxPassaggioConCoppia($s, $s['e27'], '2027-04-20');
    DB::table('subentri')->update(['registro' => json_encode(['piani_presi' => [$delSecondo ? $secondo->id : $s['piano_facciata']->id]])]);

    // Verdi: 12.500,00 − 2.500,00 di rate, e 1.000,00 in più se la coppia è del secondo piano (chi ha venduto la riceve, chi ha comprato la versa).
    expect([oraConguaglio($s, $s['e27'], 'verdi'), oraConguaglio($s, $s['e27'], 'gialli')])->toBe($attesi);
})->with([[true, [1100000, -100000]], [false, [1000000, 0]]]);

it('il piano che il riporto ha contato si incassa ma non si elimina, non si ricalcola e non cambia voci né esercizio; annullata l\'approvazione sì', function () {
    $s = opxCaso($this, '2026-11-30');
    $piano = oraSecondoPiano($this, $s, '2027-01-15');
    oraApprovato($this, $s);
    $frase = 'Il piano è nel conguaglio di «Facciata» del 2026, già portato nel 2027: si emette e si incassa, ma le sue quote non cambiano più. Per cambiarle annulla prima l\'approvazione del 2026.';
    expect($piano->fresh()->fraseDelleQuoteFerme())->toBeNull();
    oraRiporta($this, $s);
    $dopo = oraSecondoPiano($this, $s, '2027-03-01', 'Facciata 2027, secondo saldo', 100000);

    expect($piano->fresh()->fraseDelleQuoteFerme())->toBe($frase)->and($dopo->fresh()->fraseDelleQuoteFerme())->toBeNull()
        ->and($piano->fresh()->fraseDellEsercizio())->toBeNull()
        ->and($piano->fresh()->fermoPerLaPagina())->toBe(['ragioni' => ['è nel conguaglio di «Facciata» del 2026, già portato nel 2027: si emette e si incassa, ma le sue quote non cambiano più'],
            'passaggi' => [], 'rimedi' => ['per cambiarle annulla prima l\'approvazione del 2026']]);

    PianoRate::whereKey($piano->id)->update(['stato' => 'bozza']);
    $nomi = ['condominio' => $s['c']->id, 'esercizio' => $s['e27']->id, 'pianoRate' => $piano->id];
    $rate = fn () => DB::table('rate_quote')->whereIn('rata_id', DB::table('rate')->where('piano_rate_id', $piano->id)->select('id'))->orderBy('id')->pluck('importo', 'id')->all();
    $prima = $rate();
    $rifiuto = fn () => session('message')['message'] ?? null;
    $this->actingAs($this->user)->delete(route('admin.gestionale.esercizi.piani-rate.destroy', $nomi));
    expect($rifiuto())->toBe($frase)->and($rate())->toBe($prima);
    $this->post(route('admin.gestionale.esercizi.piani-rate.regenerate', $nomi));
    expect($rifiuto())->toBe($frase)->and($rate())->toBe($prima);
    $this->delete(route('admin.gestionale.piani-rate.capitoli.detach', $nomi + ['capitolo' => $s['voce']->id]));
    expect($rifiuto())->toBe($frase)->and($rate())->toBe($prima);
    $this->put(route('admin.gestionale.esercizi.piani-rate.update-esercizio', $nomi), ['esercizio_id' => $s['e']->id]);
    expect($rifiuto())->toBe($frase)->and((int) $piano->fresh()->esercizio_id)->toBe((int) $s['e27']->id);

    ChiusuraDellEsercizio::rifai($s['c'], $s['e']->fresh(), $this->user);
    expect($piano->fresh()->fraseDelleQuoteFerme())->toBeNull();
});

it('annullando il 2026 con il 2027 già votato lo dice: il suo piano torna nel 2026, e al 2027 serve una versione nuova', function () {
    $s = opxCaso($this, '2026-11-30');
    oraApprovato($this, $s);
    oraRiporta($this, $s);
    oraSecondoPiano($this, $s, '2027-03-01');
    $e28 = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2028', 'data_inizio' => '2028-01-01', 'data_fine' => '2028-12-31', 'stato' => 'aperto']);
    legaAEsercizio($e28, $s['facciata']->id);
    DB::table('esercizi')->where('id', $s['e27']->id)->update(['stato' => 'terminato']);
    $this->travelTo('2028-02-01 10:00:00');
    cdpVersione($s['e27']->fresh());

    expect(ChiusuraDellEsercizio::annulla($s['c'], $s['e']->fresh(), 'errore_materiale', null, $this->user)['avvisi'])->toContain('L\'assemblea ha già approvato il rendiconto 2027, che per «Facciata» '
        .'conta il piano «Facciata 2027, a saldo»: adesso torna nel conguaglio del 2026, e per il 2027 serve una versione nuova.');
});

it('il 2027 approvato con un piano suo si porta nel 2028: le quote dell\'opera finita prima non la fanno sembrare cambiata', function () {
    $s = opxCaso($this, '2026-11-30');
    oraApprovato($this, $s);
    oraRiporta($this, $s);
    oraSecondoPiano($this, $s, '2027-03-01');
    $e28 = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2028', 'data_inizio' => '2028-01-01', 'data_fine' => '2028-12-31', 'stato' => 'aperto']);
    legaAEsercizio($e28, $s['facciata']->id);
    DB::table('esercizi')->where('id', $s['e27']->id)->update(['stato' => 'terminato']);
    $this->travelTo('2028-02-01 10:00:00');
    cdpVersione($s['e27']->fresh());
    $chiusura = ChiusuraDellEsercizio::approva($s['c'], $s['e27']->fresh(), ['rate_non_pagate' => 'restano', 'rate_mai_emesse' => 'nel_conguaglio'], $this->user);

    // Il conguaglio del 2027 (12.500,00 − 2.500,00) e la rata del secondo piano, mai emessa, che si porta con lui.
    expect((int) DB::table('saldi')->where('chiusura_id', $chiusura->id)->where('gestione_id', $s['facciata']->id)->where('anagrafica_id', $s['persone']['neri']->id)->sum('saldo_iniziale'))->toBe(1000000 + 250000);
});

it('la versione approvata con l\'opera in corso non «sembra cambiata» quando si scrive la fine nel 2027', function () {
    $s = opxCaso($this, null);
    $v = oraApprovato($this, $s);
    DB::table('gestioni')->where('id', $s['facciata']->id)->update(['data_fine' => '2027-06-30']);
    $oggi = cdpVersione($s['e']->fresh());

    expect(VersioniDelRendiconto::differenze($v->fresh()->cifre, $oggi->cifre))->toBe([]);
});

it('la scheda del 2027 dice le spese e le rate arrivate dopo, e non manda a spostare la fine di un anno approvato', function () {
    $s = opxCaso($this, '2026-11-30');
    $frase = function () use ($s) {
        $l = app(ConguaglioDelRendiconto::class)->leggi($s['e27']->fresh(), [], true);

        return collect(app(ConguaglioDelRendiconto::class)->righe($s['c'], $s['e27']->fresh(), $l)['gestioni'])->firstWhere('id', $s['facciata']->id)['in_corso'];
    };
    $this->travelTo('2027-06-01 10:00:00');
    expect($frase())->toMatchArray(['frase' => 'Opera finita il 30/11/2026: il conguaglio dell\'opera è nel rendiconto di «Esercizio 2026»; qui le spese scritte dopo la fine, € 25.000,00. '
        .'Se l\'opera non era finita, sposta la data di fine della gestione.', 'sposta_data_fine' => true]);

    oraApprovato($this, $s);
    expect($frase())->toMatchArray(['frase' => 'Opera finita il 30/11/2026: il conguaglio dell\'opera è nel rendiconto di «Esercizio 2026», che è approvato; '
        .'qui le spese scritte dopo la fine, € 25.000,00.', 'sposta_data_fine' => false]);

    oraRiporta($this, $s);
    oraSecondoPiano($this, $s, '2027-03-01');
    expect($frase()['frase'])->toBe('Opera finita il 30/11/2026: il conguaglio dell\'opera è nel rendiconto di «Esercizio 2026», che è approvato; '
        .'qui le spese scritte dopo la fine, € 25.000,00, e le rate chieste dopo, € 5.000,00.');
});

/** Il 2028 con la facciata, e il 2027 terminato e votato. */
function oraApreIl2028($test, array $s): Esercizio
{
    $e = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2028', 'data_inizio' => '2028-01-01', 'data_fine' => '2028-12-31', 'stato' => 'aperto']);
    legaAEsercizio($e, $s['facciata']->id);
    $test->travelTo('2028-02-01 10:00:00');
    DB::table('esercizi')->where('id', $s['e27']->id)->update(['stato' => 'terminato']);
    cdpVersione($s['e27']->fresh());

    return $e;
}

it('il piano a saldo del 2028, fatto fra l\'assemblea sul 2027 e «Approva il 2027», non chiede due volte le spese arrivate dopo la fine', function (?string $giorno, array $attesi) {
    $s = opxCaso($this, '2026-11-30');
    oraApprovato($this, $s);
    oraRiporta($this, $s);
    $e28 = oraApreIl2028($this, $s);
    expect(oraConguaglio($s, $s['e27'], 'neri'))->toBe(1250000);
    $piano = function () use ($s, $e28, $giorno) {
        $this->travelTo($giorno.' 10:00:00');
        opxPiano($s, $e28, 'A saldo del 2027', 2500000, '2028-02-01', '2028-04-10');
    };
    if ($giorno === '2028-02-05') {
        $piano();
    }
    $this->travelTo('2028-02-10 10:00:00');
    $c = ChiusuraDellEsercizio::approva($s['c'], $s['e27']->fresh(), ['rate_non_pagate' => 'restano', 'rate_mai_emesse' => 'nel_conguaglio'], $this->user);
    if ($giorno === '2028-03-01') {
        $piano();
    }
    $neri = $s['persone']['neri']->id;
    $portato = (int) DB::table('saldi')->where('chiusura_id', $c->id)->where('gestione_id', $s['facciata']->id)->where('anagrafica_id', $neri)->sum('saldo_iniziale');
    $chieste = (int) DB::table('rate_quote as q')->join('rate as r', 'r.id', '=', 'q.rata_id')->join('piani_rate as p', 'p.id', '=', 'r.piano_rate_id')
        ->where('p.esercizio_id', $e28->id)->where('q.anagrafica_id', $neri)->sum('q.importo');
    expect([$portato, $chieste, oraConguaglio($s, $e28, 'neri')])->toBe($attesi)->and(oraConguaglio($s, $s['e'], 'neri'))->toBe(-1000000);
})->with([
    'nessun piano' => [null, [1250000, 0, 0]],
    'fra l\'assemblea e «Approva»' => ['2028-02-05', [0, 1250000, 0]],
    'dopo «Approva»: il portato e le rate, e il credito nel 2028' => ['2028-03-01', [1250000, 1250000, -1250000]],
]);

it('un piano del 2028 con il 2027 senza spese dell\'opera conta nel 2028, non si ferma in mezzo', function () {
    $s = opxCaso($this, '2026-11-30');
    DB::table('righe_scritture')->whereIn('scrittura_id', DB::table('scritture_contabili')->where('gestione_id', $s['facciata']->id)->where('esercizio_id', $s['e27']->id)->pluck('id'))->delete();
    oraApprovato($this, $s);
    oraRiporta($this, $s);
    $e28 = oraApreIl2028($this, $s);
    $this->travelTo('2028-02-05 10:00:00');
    opxPiano($s, $e28, 'Nel 2028', 500000, '2028-02-01', '2028-04-10');
    expect([oraConguaglio($s, $s['e'], 'neri'), oraConguaglio($s, $s['e27'], 'neri'), oraConguaglio($s, $e28, 'neri')])->toBe([-1000000, 0, -250000]);
});

it('l\'opera finita nel 2026 senza un piano: «Approva» non la porta, e il piano della ratifica nel 2027 la conguaglia nel 2026', function (int $importo, int $atteso) {
    $s = opxCaso($this, '2026-11-30');
    $fatture = DB::table('scritture_contabili')->where('gestione_id', $s['facciata']->id)->pluck('id');
    DB::table('righe_scritture')->whereIn('scrittura_id', $fatture)->delete();
    DB::table('rate')->where('piano_rate_id', $s['piano_facciata']->id)->delete();
    foreach (['righe_riparto', 'piano_rate_capitoli'] as $t) {
        DB::table($t)->where('piano_rate_id', $s['piano_facciata']->id)->delete();
    }
    DB::table('piani_rate')->where('id', $s['piano_facciata']->id)->delete();
    opxSpesa($s, $s['e'], $s['facciata'], $s['voce'], $s['giornale'], 4000000, '2026-10-16');
    oraApprovato($this, $s, '2027-01-15');
    oraRiporta($this, $s, '2027-01-20');
    $chiusura = \App\Models\Gestionale\ChiusuraEsercizio::where('esercizio_id', $s['e']->id)->latest('id')->firstOrFail();
    expect($chiusura->righe['piani'] ?? [])->not->toHaveKey($s['facciata']->id);

    // La ratifica: nel 2027 si paga, e nessuno riceve indietro ciò che ha speso.
    $this->travelTo('2027-02-15 10:00:00');
    opxPiano($s, $s['e27'], 'Ratifica', $importo, '2027-02-10', '2027-04-10');
    expect([oraConguaglio($s, $s['e'], 'neri'), oraConguaglio($s, $s['e27'], 'neri')])->toBe([$atteso, 0]);
})->with([[4000000, 0], [3600000, 200000]]);

it('la ratifica scritta fra l\'assemblea e «Approva»: le sue rate non tornano a credito', function (int $anno) {
    $s = opxCaso($this, '2026-11-30');
    DB::table('righe_scritture')->whereIn('scrittura_id', DB::table('scritture_contabili')->where('gestione_id', $s['facciata']->id)->pluck('id'))->delete();
    DB::table('rate')->where('piano_rate_id', $s['piano_facciata']->id)->delete();
    foreach (['righe_riparto', 'piano_rate_capitoli'] as $t) {
        DB::table($t)->where('piano_rate_id', $s['piano_facciata']->id)->delete();
    }
    DB::table('piani_rate')->where('id', $s['piano_facciata']->id)->delete();
    [$chiude, $nuovo] = [$s['e'], $s['e27']];
    opxSpesa($s, $anno === 2026 ? $s['e'] : $s['e27'], $s['facciata'], $s['voce'], $s['giornale'], 4000000, $anno . '-10-16');
    oraApprovato($this, $s, '2027-01-15');
    if ($anno === 2027) {
        oraRiporta($this, $s, '2027-01-20');
        [$chiude, $nuovo] = [$s['e27'], oraApreIl2028($this, $s)];
    }
    $y = $anno + 1;
    $this->travelTo($y . '-02-05 10:00:00');
    opxPiano($s, $nuovo, 'Ratifica', 4000000, $y . '-01-15', $y . '-04-10');
    $this->travelTo($y . '-02-10 10:00:00');
    $c = ChiusuraDellEsercizio::approva($s['c'], $chiude->fresh(), ['rate_non_pagate' => 'restano', 'rate_mai_emesse' => 'nel_conguaglio'], $this->user);
    expect((int) DB::table('saldi')->where('chiusura_id', $c->id)->where('gestione_id', $s['facciata']->id)->sum('saldo_iniziale'))->toBe(0)
        ->and($c->righe['piani'] ?? [])->not->toHaveKey($s['facciata']->id)
        ->and([oraConguaglio($s, $chiude, 'neri'), oraConguaglio($s, $nuovo, 'neri')])->toBe([0, 0]);
})->with([[2026], [2027]]);

it('un piano del 2028 per altri lavori non si sposta nel 2027 per una fattura da € 100,00, né per una fattura e la sua nota di credito', function (int $fattura, int $nota, int $atteso) {
    $s = opxCaso($this, '2026-11-30');
    $del2027 = DB::table('scritture_contabili')->where('gestione_id', $s['facciata']->id)->where('esercizio_id', $s['e27']->id)->where('tipo_movimento', 'fattura_acquisto')->pluck('id');
    DB::table('righe_scritture')->whereIn('scrittura_id', $del2027)->delete();
    oraApprovato($this, $s);
    oraRiporta($this, $s);
    $e28 = oraApreIl2028($this, $s);
    opxSpesa($s, $e28, $s['facciata'], $s['voce'], $s['giornale'], 2000000, '2028-01-24');
    $this->travelTo('2028-02-05 10:00:00');
    opxPiano($s, $e28, 'Lavori del 2028', 2000000, '2028-02-01', '2028-04-10');
    $this->travelTo('2028-02-06 10:00:00');
    opxSpesa($s, $s['e27'], $s['facciata'], $s['voce'], $s['giornale'], $fattura, '2027-12-20');
    if ($nota !== 0) {
        $id = opxSpesa($s, $s['e27'], $s['facciata'], $s['voce'], $s['giornale'], $nota, '2027-12-30');
        $ultima = DB::table('scritture_contabili')->where('gestione_id', $s['facciata']->id)->max('id');
        DB::table('righe_scritture')->where('scrittura_id', $ultima)->update(['tipo_riga' => DB::raw("case when tipo_riga = 'dare' then 'avere' else 'dare' end")]);
    }
    cdpVersione($s['e27']->fresh());
    $this->travelTo('2028-02-10 10:00:00');
    ChiusuraDellEsercizio::approva($s['c'], $s['e27']->fresh(), ['rate_non_pagate' => 'restano', 'rate_mai_emesse' => 'nel_conguaglio'], $this->user);
    expect([oraConguaglio($s, $s['e27'], 'neri'), oraConguaglio($s, $e28, 'neri')])->toBe([$atteso, 0]);
})->with([[10000, 0, 5000], [2500000, 2500000, 0]]);

it('annullata l\'approvazione del 2027, il piano a saldo resta nel 2027, anche con una versione nuova', function () {
    $s = opxCaso($this, '2026-11-30');
    oraApprovato($this, $s);
    oraRiporta($this, $s);
    $e28 = oraApreIl2028($this, $s);
    $this->travelTo('2028-02-05 10:00:00');
    opxPiano($s, $e28, 'A saldo del 2027', 2500000, '2028-02-01', '2028-04-10');
    $approva = function (string $giorno) use ($s) {
        $this->travelTo($giorno . ' 10:00:00');
        ChiusuraDellEsercizio::approva($s['c'], $s['e27']->fresh(), ['rate_non_pagate' => 'restano', 'rate_mai_emesse' => 'nel_conguaglio'], $this->user);
    };
    $conto = fn () => [oraConguaglio($s, $s['e'], 'neri'), oraConguaglio($s, $s['e27'], 'neri'), oraConguaglio($s, $e28, 'neri')];
    $approva('2028-02-10');
    expect($conto())->toBe([-1000000, 0, 0]);
    ChiusuraDellEsercizio::annulla($s['c'], $s['e27']->fresh(), 'errore_materiale', null, $this->user);
    expect($conto())->toBe([-1000000, 0, 0]);
    cdpVersione($s['e27']->fresh());
    $approva('2028-02-20');
    expect($conto())->toBe([-1000000, 0, 0]);
});
