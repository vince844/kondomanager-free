<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Http\Controllers\Gestionale\Esercizi\ApprovazioneEsercizioController;
use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta3_113ApprovaCombinazioniScenario.php';

/**
 * Le correzioni dello scettico ai ritocchi della tappa 5 di «Approva il 2026» (1.13.0-beta.3), dal lato del server: ogni prova fallirebbe senza la sua correzione.
 * Le cifre sono scritte a mano nei commenti, dalle costanti dei casi A e B ({@see apcCasoA()}, {@see apcCasoB()}).
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = be52Utente();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

// --- G1: la carta dell'accordo sta nel passo «Rate non pagate» ---------------------------------------------------------------------------------------

it('G1: con «Vanno nel saldo» la carta dell\'accordo è nel passo delle rate, non in «Da decidere», e la conferma manda lì', function () {
    [$s, $accordo, $mano] = apcCasoB($this);
    // Il saldo a mano è scelto, l'accordo no: il caso B del 290 che non ha un accordo, con «Nel saldo» delle rate non pagate.
    $p = apcPagina($this, $s, ['rate_non_pagate' => 'nel_saldo', 'rate_mai_emesse' => ChiusuraEsercizio::NEL_CONGUAGLIO, 'saldi' => [$mano => 'tieni']]);

    expect(array_column($p['rate_non_pagate']['carte'], 'chiave'))->toBe(['accordo'])
        ->and($p['rate_non_pagate']['carte'][0]['accordo_id'])->toBe($accordo)->and($p['rate_non_pagate']['carte'][0]['da_scegliere'])->toBeTrue()
        ->and($p['rate_non_pagate']['carte'][0]['titolo'])->toBe('Bianchi ha un accordo di rientro');
    // «Da decidere» non la mostra (e, senza altre carte da scegliere, non c'è nemmeno il passo: resta il saldo a mano, già scelto).
    expect(array_column($p['decidere']['carte'], 'chiave'))->not->toContain('accordo')->and($p['decidere']['da_scegliere'])->toBe(0);
    $m = collect($p['conferma']['mancano'])->firstWhere('chiave', 'accordi');
    expect($m['passo'])->toBe('rate')->and($m['breve'])->toBe('L\'accordo di rientro di Bianchi: restano sull\'accordo o vanno nel saldo')->and($p['conferma']['si_puo'])->toBeFalse();
    expect(array_column($p['passi'], 'chiave'))->toContain('rate');

    // Scelto l'accordo, la carta ha la sua scelta e la conferma non manca più di niente.
    $dopo = apcPagina($this, $s, ['rate_non_pagate' => 'nel_saldo', 'rate_mai_emesse' => ChiusuraEsercizio::NEL_CONGUAGLIO, 'saldi' => [$mano => 'tieni'], 'accordi' => [$accordo => 'restano']]);
    expect($dopo['rate_non_pagate']['carte'][0]['da_scegliere'])->toBeFalse()->and($dopo['rate_non_pagate']['carte'][0]['scelta'])->toBe('restano')
        ->and($dopo['conferma']['mancano'])->toBe([])->and($dopo['conferma']['si_puo'])->toBeTrue();
});

it('G1: senza il saldo a mano il passo «Da decidere» non c\'è, perché la sola carta era l\'accordo', function () {
    [$s, , $mano] = apcCasoB($this);
    \App\Models\Saldo::whereKey($mano)->delete();
    $p = apcPagina($this, $s, ['rate_non_pagate' => 'nel_saldo', 'rate_mai_emesse' => ChiusuraEsercizio::NEL_CONGUAGLIO]);

    expect(array_column($p['passi'], 'chiave'))->not->toContain('decidere')->and(array_column($p['passi'], 'chiave'))->toContain('rate')
        ->and($p['rate_non_pagate']['carte'])->toHaveCount(1);
});

it('G1: con «Restano» la carta dell\'accordo non c\'è', function () {
    [$s, , $mano] = apcCasoB($this);
    $p = apcPagina($this, $s, ['rate_non_pagate' => 'restano', 'rate_mai_emesse' => ChiusuraEsercizio::NEL_CONGUAGLIO, 'saldi' => [$mano => 'tieni']]);

    expect($p['rate_non_pagate']['carte'])->toBe([])->and($p['conferma']['mancano'])->toBe([]);
});

// --- D1: «Due importi» senza importo non approva l'inquilino a € 0,00 -----------------------------------------------------------------------------------

it('D1: il controller legge «Due importi» vuoto o non numerico come una scelta non fatta, e un importo vero in centesimi', function () {
    $legge = fn ($importo) => ApprovazioneEsercizioController::scelteMandate(['inquilini' => [['gestione_id' => 1, 'immobile_id' => 2, 'anagrafica_id' => 3, 'scelta' => 'due_importi',
        'importo_inquilino' => $importo]]])['inquilini'][0]['importo_inquilino'];

    expect($legge(''))->toBeNull()->and($legge('   '))->toBeNull()->and($legge('abc'))->toBeNull()->and($legge(null))->toBeNull()
        ->and($legge('50,00'))->toBe(5000)->and($legge('1.250,50'))->toBe(125050)->and($legge('0,00'))->toBe(0)->and($legge(50))->toBe(5000);
});

it('D1: «Due importi» senza importo resta fra le scelte che mancano, e il clic non approva l\'inquilino a € 0,00', function (mixed $vuoto) {
    $s = apcCasoA($this);
    $c = ['riparto' => 'riporta', 'inquilino' => 'due', 'mai_emesse' => 'conguaglio', 'gestione' => 'ordinaria', 'non_pagate' => 'restano'];
    $scelte = apcScelte($s, $c);
    $scelte['inquilini'][0]['importo_inquilino'] = $vuoto;

    $p = apcPagina($this, $s, $scelte);
    $m = collect($p['conferma']['mancano'])->firstWhere('chiave', 'inquilini');
    expect($m['passo'])->toBe('decidere')->and($p['conferma']['si_puo'])->toBeFalse()->and(collect($p['decidere']['carte'])->firstWhere('chiave', 'inquilino')['da_scegliere'])->toBeTrue();

    apcGesto($this, $s, '', ['scelte' => $scelte])->assertSessionHasErrors('rifiuto');
    expect($s['e26']->fresh()->stato)->toBe(Esercizio::TERMINATO);
})->with(['campo vuoto' => [''], 'non è un importo' => ['abc']]);

// --- D5: l'esempio «prima e dopo» dice le cifre che il motore scrive -----------------------------------------------------------------------------------

/**
 * Il caso A con il tetto «Sull'ordinaria» e le rate del tetto mai emesse «Nel conguaglio» (come il 292 visto a video). Rossi, l'unico con una rata non pagata (la quarta,
 * € 240,00), sull'ordinaria ha: il conguaglio dell'ordinaria € 224,00 (spese € 1.064,00 meno preventivo € 960,00, più l'acqua € 120,00, a 400 millesimi), il conguaglio
 * del tetto € 96,00 (€ 2.496,00 meno € 2.400,00) e la seconda rata del tetto mai emessa, € 1.200,00 (€ 6.000,00 a 400 millesimi, in due rate). Con «Restano»:
 * 224,00 + 96,00 + 1.200,00 = € 1.520,00; con «Nel saldo» si aggiunge la quarta rata: € 1.760,00. L'esempio vecchio diceva € 224,00 e € 464,00, cioè il solo conguaglio
 * dell'ordinaria e la rata, senza le righe che sulla stessa gestione porta il tetto.
 */
it('D5: l\'esempio dice la somma di ciò che il riporto scrive per quella persona sulla gestione di arrivo, con «Restano» e con «Nel saldo»', function (string $scelta, int $scritto) {
    $s = apcCasoA($this);
    $c = ['riparto' => 'riporta', 'inquilino' => 'rimborsa', 'mai_emesse' => 'conguaglio', 'gestione' => 'ordinaria', 'non_pagate' => $scelta];
    $p = apcPagina($this, $s, apcScelte($s, $c));
    $e = $p['rate_non_pagate']['esempio'];

    expect($e['nome'])->toBe('Rossi')->and($e['rate'])->toBe('La rata 4 del 2026')->and($e['non_pagate'])->toBe(24000)
        ->and($e['saldo_gestione'])->toBe($s['g']->nome)->and($e['restano'])->toBe(152000)->and($e['nel_saldo'])->toBe(176000);
    // Il clic scrive per Rossi, sull'ordinaria, quello che l'esempio diceva per la scelta fatta.
    apcApprova($this, $s, apcScelte($s, $c));
    expect(apcSaldi($s, 'rossi')['ord'])->toBe($scritto)->and($scritto)->toBe($e[$scelta]);
})->with(['Restano' => ['restano', 152000], 'Nel saldo' => ['nel_saldo', 176000]]);

it('D5: con il tetto «Su una gestione sua» il saldo dell\'esempio è quello della gestione dove arriva la rata, senza le righe del tetto', function () {
    $s = apcCasoA($this);
    $c = ['riparto' => 'riporta', 'inquilino' => 'rimborsa', 'mai_emesse' => 'conguaglio', 'gestione' => 'sua', 'non_pagate' => 'nel_saldo'];
    $e = apcPagina($this, $s, apcScelte($s, $c))['rate_non_pagate']['esempio'];

    // Sull'ordinaria restano il conguaglio € 224,00 e, con «Nel saldo», la quarta rata € 240,00.
    expect($e['restano'])->toBe(22400)->and($e['nel_saldo'])->toBe(46400);
    apcApprova($this, $s, apcScelte($s, $c));
    expect(apcSaldi($s, 'rossi')['ord'])->toBe(46400);
});

it('D5: se le sole rate non pagate sono di un inquilino, che le passa ai proprietari, o di chi ha un accordo di rientro, l\'esempio non c\'è', function () {
    $s = chiRataDellInquilino($this);
    // Bianchi, che non è più titolare, ha le prime tre rate non pagate: le segno pagate, così la sola persona con rate non pagate è Verdi (€ 150,00 della quarta).
    foreach ([1, 2, 3] as $n) {
        DB::table('rate_quote')->where('rata_id', lcdRata($s, $n))->where('anagrafica_id', $s['persone']['bianchi']->id)->update(['importo_pagato' => DB::raw('importo')]);
    }
    $p = apcPagina($this, $s, ['rate_non_pagate' => 'nel_saldo']);
    // Verdi è inquilino della quarta rata: nel saldo i € 150,00 vanno a Galli e Neri, e non sono rate «sue».
    expect(array_column($p['rate_non_pagate']['chi'], 'nome'))->toBe(['Verdi'])->and($p['rate_non_pagate']['esempio'])->toBeNull();

    [$b, $accordo] = apcCasoB($this);
    $q = apcPagina($this, $b, ['rate_non_pagate' => 'nel_saldo', 'accordi' => [$accordo => 'restano']]);
    expect($q['rate_non_pagate']['persone'])->toBe(1)->and($q['rate_non_pagate']['esempio'])->toBeNull();
});

// --- Coda 1301: le rate dell'inquilino che «nel saldo» passano ai proprietari, dette prima del clic ----------------------------------------------------

/** Le tre rate di Bianchi, che non è più titolare, segnate pagate: resta non pagata la sola quarta di Verdi, inquilino di Galli (60%) e Neri (40%), € 150,00. */
function apcSoloVerdi($test): array
{
    $s = chiRataDellInquilino($test);
    foreach ([1, 2, 3] as $n) {
        DB::table('rate_quote')->where('rata_id', lcdRata($s, $n))->where('anagrafica_id', $s['persone']['bianchi']->id)->update(['importo_pagato' => DB::raw('importo')]);
    }

    return $s;
}

it('Coda 1301: la scheda «Vanno nel saldo» dice che la rata dell\'inquilino va nei saldi dei proprietari, anche prima di scegliere', function (?string $scelta) {
    $s = apcSoloVerdi($this);
    $p = apcPagina($this, $s, $scelta === null ? [] : ['rate_non_pagate' => $scelta]);

    expect($p['rate_non_pagate']['inquilini'])->toBe(['Verdi è l\'inquilino: i suoi € 150,00 vanno nei saldi di Galli e Neri, i proprietari.']);
})->with(['nessuna scelta' => [null], 'nel saldo' => ['nel_saldo'], 'restano' => ['restano']]);

it('Coda 1301: con un proprietario solo la frase è al singolare', function () {
    $s = chiCaso($this, ['versione' => false, 'spesa' => 240000, 'pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 15000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000]]]);
    $verdi = bstPersona($s['c'], 'verdi', 990);
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $verdi->id, 'immobile_id' => $s['immobili']['1']->id, 'tipologia' => 'inquilino', 'quota' => 100, 'attivo' => true,
        'data_inizio' => '2020-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('rate_quote')->where('id', lcdQuota($s, 'bianchi', 4))->update(['anagrafica_id' => $verdi->id]);
    DB::table('righe_scritture')->where('rata_id', lcdRata($s, 4))->where('anagrafica_id', $s['persone']['bianchi']->id)->update(['anagrafica_id' => $verdi->id]);
    DB::table('righe_riparto')->where('rata_id', lcdRata($s, 4))->where('anagrafica_id', $s['persone']['bianchi']->id)->delete();
    $s['versione'] = cdpVersione($s['e26']->fresh());
    $p = apcPagina($this, $s, chiScelte());

    expect($p['rate_non_pagate']['inquilini'])->toBe(['Verdi è l\'inquilino: i suoi € 150,00 vanno nel saldo di Bianchi, il proprietario.'])
        ->and($p['conferma']['rate_degli_inquilini'])->toBe([['nome' => 'Verdi', 'frase' => 'È l\'inquilino: € 150,00 di rate non pagate vanno nel saldo di Bianchi, il proprietario.']]);
});

it('Coda 1301: la conferma lo ripete solo con «nel saldo», e i saldi scritti al clic sono quelli detti', function () {
    $s = apcSoloVerdi($this);
    expect(apcPagina($this, $s, chiScelte(['rate_non_pagate' => 'restano']))['conferma']['rate_degli_inquilini'])->toBe([]);

    $con = apcPagina($this, $s, chiScelte())['conferma'];
    expect($con['rate_degli_inquilini'])->toBe([['nome' => 'Verdi', 'frase' => 'È l\'inquilino: € 150,00 di rate non pagate vanno nei saldi di Galli e Neri, i proprietari.']]);

    chiApprova($this, $s);
    $righe = collect(ChiusuraEsercizio::dellEsercizio((int) $s['e26']->id)->righe['persone'])->keyBy('nome');
    // € 150,00 per 60 e per 40: a Galli € 90,00, a Neri € 60,00. Nella riga di Verdi, che ha un conguaglio suo, le rate non pagate non ci sono.
    expect($righe['Galli']['non_pagate'])->toBe(9000)->and($righe['Neri']['non_pagate'])->toBe(6000)->and($righe['Verdi']['non_pagate'])->toBe(0);
});

it('Coda 1301: chi non ha inquilini con rate da pagare non legge niente di più', function () {
    [$s] = apcCasoB($this);
    $p = apcPagina($this, $s, ['rate_non_pagate' => 'nel_saldo']);

    expect($p['rate_non_pagate']['inquilini'])->toBe([])->and($p['conferma']['rate_degli_inquilini'])->toBe([]);
});

it('Coda 1301: se ai proprietari va solo una parte la frase dice quale, e oltre cinque inquilini l\'ultima riga conta gli altri', function () {
    $m = new ReflectionMethod(\App\Services\Gestionale\Esercizi\ApprovazioneDellEsercizio::class, 'frasiDegliInquilini');
    $uno = fn (string $nome, int $importo) => ['nome' => $nome, 'importo' => $importo, 'proprietari' => [9 => 'Neri']];

    expect($m->invoke(null, [1 => $uno('Verdi', 15000)], [1 => 50000]))->toBe(['Verdi è l\'inquilino: € 150,00 delle sue rate vanno nel saldo di Neri, il proprietario.']);

    $cinque = array_combine(range(1, 5), array_map(fn (int $n) => $uno("P$n", 1000), range(1, 5)));
    expect($m->invoke(null, $cinque, array_fill(1, 5, 1000)))->toHaveCount(5)->each->toContain('i suoi € 10,00');

    $sette = array_combine(range(1, 7), array_map(fn (int $n) => $uno("P$n", 1000), range(1, 7)));
    $frasi = $m->invoke(null, $sette, array_fill(1, 7, 1000));
    expect($frasi)->toHaveCount(5)->and($frasi[4])->toBe('Lo stesso per altri 3 inquilini: € 30,00 nei saldi dei loro proprietari.');
});

// --- M1: una parte a credito non si scrive come un debito -------------------------------------------------------------------------------------------

it('M1: le cifre di «Approva il …» tengono il segno: un credito è «− € 78,00», mai «€ 78,00»', function () {
    expect(\App\Services\Gestionale\Esercizi\ApprovazioneDellEsercizio::euro(-7800))->toBe('− € 78,00')
        ->and(\App\Services\Gestionale\Esercizi\ApprovazioneDellEsercizio::euro(7800))->toBe('€ 78,00')
        ->and(\App\Services\Gestionale\Esercizi\ApprovazioneDellEsercizio::euro(123456))->toBe('€ 1.234,56');
});

it('M1: la parte a credito di un inquilino senza rate ha una frase sua, coerente con «Comprende un credito di …» del foglio della persona', function (string $scelta, ?int $importo, string $attesa) {
    $m = new ReflectionMethod(\App\Services\Gestionale\Esercizi\ApprovazioneDellEsercizio::class, 'fraseDelCredito');
    $frase = $m->invoke(null, ['scelta' => $scelta, 'importo' => $importo], -7800, 'Paola Galli', 'Giuseppe Verdi');

    expect($frase)->toBe($attesa)->and($frase)->not->toContain('rimborsare');
})->with([
    'al condominio' => [\App\Models\Gestionale\SceltaInquilinoSenzaRate::AL_CONDOMINIO, null, 'Un credito di € 78,00 nel suo saldo.'],
    'fra loro' => [\App\Models\Gestionale\SceltaInquilinoSenzaRate::FRA_LORO, null, 'Un credito di € 78,00 compreso nel saldo di Paola Galli, regolato fra voi.'],
    'rimborsa' => [\App\Models\Gestionale\SceltaInquilinoSenzaRate::RIMBORSA, null, 'Un credito di € 78,00 compreso nel saldo di Paola Galli, che spetta a Giuseppe Verdi.'],
]);

// --- M2: le righe del confronto non inventano zeri -------------------------------------------------------------------------------------------------

it('M2: una cifra che nel confronto manca è `null`, non zero, e una riga «di cui» senza la voce madre non c\'è', function () {
    $m = new ReflectionMethod(\App\Services\Gestionale\VersioniDelRendiconto::class, 'confronta');
    $base = fn (array $prospetto, array $voci) => ['giornale' => ['per_scrittura' => [], 'prima' => 0], 'alla' => '2026-12-31', 'prospetto' => $prospetto,
        'riepilogo' => ['gestioni' => [['gestione_id' => 1, 'voci' => $voci]]], 'situazione' => [], 'conguaglio' => ['righe' => []], 'registro' => [], 'esito' => 'x'];
    $prima = $base(['quote_pagate' => 5000], [7 => ['voce_id' => 7, 'nome' => 'Pulizia scale', 'consuntivo' => 100000]]);
    $oggi = $base(['quote_pagate' => 5000, 'costi' => 90000], [7 => ['voce_id' => 7, 'nome' => 'Pulizia scale', 'consuntivo' => 130000]]);
    $voci = $m->invoke(null, $prima, $oggi)['voci'];

    // «Spese dell'esercizio» c'è solo oggi: prima è `null` («—»), non € 0,00; «di cui» la segue.
    $spese = collect($voci)->firstWhere('etichetta', 'Spese dell\'esercizio');
    expect($spese['prima'])->toBeNull()->and($spese['oggi'])->toBe(90000)
        ->and(collect($voci)->firstWhere('etichetta', 'di cui Pulizia scale')['sotto'])->toBeTrue();

    // Senza la riga delle spese non c'è la madre: la riga «di cui» non si manda.
    $voci2 = $m->invoke(null, $base(['quote_pagate' => 5000], [7 => ['voce_id' => 7, 'nome' => 'Pulizia scale', 'consuntivo' => 100000]]),
        $base(['quote_pagate' => 6000], [7 => ['voce_id' => 7, 'nome' => 'Pulizia scale', 'consuntivo' => 130000]]))['voci'];
    expect(collect($voci2)->pluck('etichetta')->all())->toBe(['Quote pagate']);
});

// --- M3: la tabella «Come si compone» ha le parole della bozza -------------------------------------------------------------------------------------

it('M3: la conferma dice chi ha le rate non pagate che entrano nel saldo e quale rata mai emessa va nel conguaglio', function () {
    $s = apcCasoA($this);
    $c = ['riparto' => 'riporta', 'inquilino' => 'rimborsa', 'mai_emesse' => 'conguaglio', 'gestione' => 'ordinaria', 'non_pagate' => 'nel_saldo'];
    $riporto = apcPagina($this, $s, apcScelte($s, $c))['conferma']['riporto'];

    expect($riporto['chi_non_pagate'])->toBe('Rossi')->and($riporto['rate_mai_emesse'])->toBe('rata 2')->and($riporto['persone_degli_inquilini'])->toBe(0);
});

it('«E poi» della conferma dice che cosa fa il clic dell\'accordo di rientro e del saldo scritto a mano, per ogni scelta; senza la scelta, niente riga', function () {
    [$s, $accordo, $mano] = apcCasoB($this);
    $righe = fn (array $c) => apcPagina($this, $s, apcScelteB($s, $accordo, $mano, $c))['conferma']['accordi_e_saldi'];

    // «Nel saldo» delle rate dell'anno: l'accordo si chiude, € 100,00 (APC_B_ACCORDO) vanno nel saldo; il saldo a mano di € −50,00 (APC_B_A_MANO) si toglie.
    $chiude = $righe(['non_pagate' => 'nel_saldo', 'accordo' => 'nel_saldo', 'a_mano' => 'sostituisci']);
    expect($chiude)->toHaveCount(2)
        ->and($chiude[0]['frase'])->toBe('L\'accordo di rientro del 20/01/2027 si chiude: i suoi € 100,00 vanno nel saldo del 2027, e l\'accordo porta la nota «Rate portate nel 2027 con la chiusura del 2026».')
        ->and($chiude[1]['frase'])->toBe('Il saldo scritto a mano, − € 50,00 («Acconto»), si toglie: resta il riporto.');

    $resta = $righe(['non_pagate' => 'nel_saldo', 'accordo' => 'restano', 'a_mano' => 'tieni']);
    expect(array_column($resta, 'frase'))->toBe(['L\'accordo di rientro del 20/01/2027 resta: i suoi € 100,00 restano sulle rate, con le date concordate.',
        'Il saldo scritto a mano, − € 50,00 («Acconto»), resta accanto al riporto.']);

    // Con «Restano» delle rate dell'anno l'accordo non si chiede: resta solo la riga del saldo a mano. Senza la scelta del saldo, nessuna riga.
    expect(array_column($righe(['non_pagate' => 'restano', 'accordo' => 'nel_saldo', 'a_mano' => 'tieni']), 'frase'))->toBe(['Il saldo scritto a mano, − € 50,00 («Acconto»), resta accanto al riporto.'])
        ->and(apcPagina($this, $s, ['rate_non_pagate' => 'restano', 'rate_mai_emesse' => \App\Models\Gestionale\ChiusuraEsercizio::NEL_CONGUAGLIO])['conferma']['accordi_e_saldi'])->toBe([]);
});
