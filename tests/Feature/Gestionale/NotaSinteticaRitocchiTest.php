<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I ritocchi della nota sintetica (Coda 648): le parti con prima quelle della legge e i criteri in fondo; nei criteri le tabelle di riparto usate
 * nell'esercizio; per i lavori straordinari in corso la delibera con la data e l'importo, e quanto è pagato; nelle questioni pendenti le tre righe
 * «Azioni legali», «Sinistri», «Liti», che se vuote non si stampano.
 */

use App\Models\Gestionale\NotaSintetica;
use App\Models\User;
use App\Services\Gestionale\ConguaglioDelRendiconto;
use App\Services\Gestionale\FattiDellaNota;
use App\Services\Gestionale\NotaSinteticaDelRendiconto;
use App\Services\Gestionale\SpesaPerVoceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/../Riparto/ConsuntivoPerPersonaPosizioneScenario.php';
require_once __DIR__.'/NotaSinteticaRitocchiScenario.php';

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    foreach (\App\Enums\Permission::cases() as $permesso) {
        Permission::findOrCreate($permesso->value, 'web');
    }
    foreach (['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Crea anagrafiche', 'Modifica anagrafiche', 'Elimina anagrafiche'] as $nome) {
        $ruolo->givePermissionTo(Permission::firstOrCreate(['name' => $nome, 'guard_name' => 'web']));
    }
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
    Storage::fake('local');
    Storage::fake('public');
});

/** Via Verdi come nelle prove dei fatti della nota (`NotaSinteticaFattiTest`), al 01/03/2027. */
function nrtViaVerdi($test): array
{
    $s = cpcViaVerdi($test);
    cpcRateEIncassi($test, $s);
    cpcPassaggio($test, $s);
    DB::table('conti_contabili')->where('id', $s['giornale']['costi'])->update(['tipo' => 'costo', 'categoria' => 'costi']);
    cpmSpesa($s, $s['giornale'], $s['pulizie'], 330000, []);
    cpmSpesa($s, $s['giornale'], $s['manutenzioni'], 90000, []);
    cpcSpesaPersonale($s, 'U3', 8000, '2026-09-10');
    $test->travelTo(\Carbon\Carbon::parse('2027-03-01 10:00', 'Europe/Rome'));

    return $s;
}

/** I fatti proposti per chiave, l'ordine delle chiavi, i non proposti con il perché. */
function nrtFatti(array $s): array
{
    $letture = app(NotaSinteticaDelRendiconto::class)->letture($s['c'], $s['e']);
    $f = app(FattiDellaNota::class)->perEsercizio($s['c'], $s['e'], $letture);

    return ['fatti' => collect($f['fatti'])->keyBy('chiave')->all(), 'chiavi' => array_column($f['fatti'], 'chiave'),
        'parti' => array_column($f['fatti'], 'parte'), 'non' => array_column($f['non_proposti'], 'perche', 'chiave')];
}

/** La stampa della nota di oggi. */
function nrtStampa(array $s): array
{
    $nota = app(NotaSinteticaDelRendiconto::class);

    return $nota->perLaStampa($s['c'], $s['e'], $nota->letture($s['c'], $s['e'], null, null, false));
}

/** La cifra come la scrivono le frasi: il simbolo dell'euro legato alla cifra. */
function nrtE(string $cifra): string
{
    return '€'.FattiDellaNota::SPAZIO.$cifra;
}

/** La frase di R1 della Facciata, con le parti date; `$previsti` null quando la cifra è già quella delle rate della sola delibera. */
function nrtR1(string $delibera, string $spesi, ?string $previsti, string $pagati): string
{
    return 'Lavori «Facciata» (gestione straordinaria): in corso (la gestione non ha la data di fine)'.$delibera.'; spesi finora '.nrtE($spesi)
        .($previsti === null ? '' : ', previsti con le rate '.nrtE($previsti)).$pagati.'.';
}

const NRT_DELIBERA = '; deliberati dall\'assemblea del 12/03/2026 (verbale n. 3); rate per €'."\u{00A0}".'8.000,00';

/* ───────── L'ordine delle parti ───────── */

it('le parti nell\'ordine: la gestione, i rapporti, le questioni, le altre informazioni, i criteri; anche per una bozza salvata prima', function () {
    expect(FattiDellaNota::PARTI)->toBe(['gestione' => '1. La gestione dell\'anno', 'rapporti' => '2. I rapporti in corso',
        'questioni' => '3. Le questioni pendenti', 'altre' => '4. Altre informazioni', 'criteri' => '5. I criteri del rendiconto']);
    $s = nrtViaVerdi($this);
    // Una bozza scritta con l'ordine di prima: le parti sono per chiave, nessuna conversione.
    NotaSintetica::create(['esercizio_id' => $s['e']->id, 'condominio_id' => $s['c']->id, 'contenuto' => [
        'parti' => ['criteri' => ['testo' => 'Il mio criterio.'], 'gestione' => ['testo' => 'La mia gestione.']],
        'fatti' => ['K1' => ['stato' => 'tenuto'], 'G1' => ['stato' => 'tenuto'], 'N4' => ['stato' => 'tenuto']],
    ]]);
    $stampa = nrtStampa($s);
    expect(array_column($stampa['parti'], 'chiave'))->toBe(['gestione', 'altre', 'criteri'])
        ->and(array_column($stampa['parti'], 'titolo'))->toBe(['1. La gestione dell\'anno', '4. Altre informazioni', '5. I criteri del rendiconto'])
        ->and($stampa['parti'][2]['testo'])->toBe('Il mio criterio.')
        ->and(array_column($stampa['parti'][2]['fatti'], 'chiave'))->toBe(['K1']);
    $nota = app(NotaSinteticaDelRendiconto::class);
    expect(array_column($nota->perLaScheda($s['c'], $s['e'], $nota->letture($s['c'], $s['e']))['parti'], 'chiave'))
        ->toBe(['gestione', 'rapporti', 'questioni', 'altre', 'criteri'])
        // I fatti proposti seguono le parti.
        ->and(array_values(array_unique(nrtFatti($s)['parti'])))->toBe(['gestione', 'rapporti', 'questioni', 'altre', 'criteri']);
});

/* ───────── K6: le tabelle di riparto usate ───────── */

it('nei criteri, dopo il primo, le tabelle di riparto usate nell\'esercizio: quelle del consuntivo per tabella', function () {
    $s = nrtViaVerdi($this);
    expect(nrtFatti($s)['fatti']['K6']['frase'])->toBe('Le spese sono ripartite con la tabella: Generali.');

    // Una seconda tabella usata, e una collegata a una voce senza spese, che non si nomina.
    $scala = cpmTabella($s, 'Scala A', ['U1' => 600, 'U2' => 400]);
    $ascensore = cpmTabella($s, 'Ascensore', ['U1' => 500, 'U3' => 500]);
    cpmSpesa($s, $s['giornale'], cpmVoce($s, 'Pulizia della scala', [[$scala, 100]], 'spesa', 0), 12000, []);
    cpmVoce($s, 'Manutenzione ascensore', [[$ascensore, 100]], 'spesa', 0);
    $f = nrtFatti($s);
    expect($f['fatti']['K6'])->toMatchArray(['parte' => 'criteri', 'frase' => 'Le spese sono ripartite con le tabelle: Generali, Scala A.',
        'fonte' => 'Il conguaglio, tabella per tabella', 'scheda' => 'conguaglio'])
        ->and(array_search('K6', $f['chiavi'], true))->toBe(array_search('K1', $f['chiavi'], true) + 1);
    // Le stesse tabelle della stampa «Consuntivo per tabella».
    $conguaglio = app(ConguaglioDelRendiconto::class);
    $perTabella = $conguaglio->perTabella($s['c'], $s['e'], $conguaglio->leggi($s['e'], [], true));
    expect(collect($perTabella['gestioni'])->flatMap(fn ($g) => array_column($g['tabelle'], 'nome'))->unique()->values()->all())->toBe(['Generali', 'Scala A']);

    // Solo K6 tenuto: la stampa legge il conguaglio e la frase si stampa.
    NotaSinteticaDelRendiconto::salva($s['e'], NotaSinteticaDelRendiconto::normalizza(['fatti' => ['K6' => ['stato' => 'tenuto']]]), $this->user);
    expect(NotaSinteticaDelRendiconto::chiedeIlConguaglio($s['e']))->toBeTrue()
        ->and(collect(nrtStampa($s)['parti'])->flatMap(fn ($p) => array_column($p['fatti'], 'testo'))->all())
        ->toBe(['Le spese sono ripartite con le tabelle: Generali, Scala A.']);
});

it('un esercizio senza spese ripartite: la frase delle tabelle non si propone, e la pagina dice perché', function () {
    $s = vrmBase($this);
    $f = nrtFatti($s);
    expect($f['chiavi'])->not->toContain('K6')
        ->and($f['non']['K6'])->toBe('Nell\'esercizio nessuna spesa è ripartita con una tabella.');
});

/* ───────── R1: i lavori straordinari in corso ───────── */

it('i lavori in corso: la delibera con la data e il verbale, le rate con il loro importo, e quanto è pagato all\'impresa; tutto pagato, il pagato è lo speso', function () {
    $s = nrtFacciata($this);
    vrmGiorno($this, '2026-05-10');
    // € 3.000,00 con la ritenuta del 4 %: € 120,00 di ritenuta, € 2.880,00 all'impresa. La contestata non è né speso né pagato.
    $ft = vrmFattura($this, $s['sf'], $s['idraulico'], 'FAC-1', [[$s['voce_facciata']->id, 3000.00]], '2026-05-10');
    vrmFattura($this, $s['sf'], $s['idraulico'], 'FAC-X', [[$s['voce_facciata']->id, 500.00]], '2026-05-10', ['stato_approvazione' => 'contestata']);
    vrmGiorno($this, '2026-06-10');
    vrmPaga($this, $s, $s['idraulico'], [[$ft, 'pagamento', 100000]], '2026-06-10');
    vrmGiorno($this, '2027-03-01');
    $f = nrtFatti($s)['fatti']['R1'];
    expect($f['frase'])->toBe(nrtR1(NRT_DELIBERA, '3.000,00', null, ', pagati all\'impresa '.nrtE('1.000,00')))
        ->and($f['parte'])->toBe('rapporti');

    // Il resto pagato, la ritenuta non ancora versata: la differenza è la ritenuta.
    vrmGiorno($this, '2026-07-10');
    vrmPaga($this, $s, $s['idraulico'], [[$ft, 'pagamento', 188000]], '2026-07-10');
    vrmGiorno($this, '2027-03-01');
    expect(nrtFatti($s)['fatti']['R1']['frase'])->toBe(nrtR1(NRT_DELIBERA, '3.000,00', null, ', pagati all\'impresa '.nrtE('2.880,00')));

    // Con la ritenuta versata con l'F24 tutto è pagato: all'impresa più all'Erario è lo speso.
    vrmGiorno($this, '2026-12-16');
    vrmVersaF24($s, '2026-12-16');
    vrmGiorno($this, '2027-03-01');
    $speso = app(SpesaPerVoceService::class)->cumulatoDellaGestione($s['facciata']->id, '2026-01-01')['consuntivo'];
    expect($speso)->toBe(300000)->and(288000 + 12000)->toBe($speso)
        ->and(nrtFatti($s)['fatti']['R1']['frase'])->toBe(nrtR1(NRT_DELIBERA, '3.000,00', null,
            ', pagati all\'impresa '.nrtE('2.880,00').' (più '.nrtE('120,00').' di ritenute versate all\'Erario)'));
});

it('più fornitori e una nota di credito compensata: «ai fornitori», il solo denaro uscito; tutto pagato, è lo speso', function () {
    $s = nrtFacciata($this);
    vrmGiorno($this, '2026-05-10');
    $ft = vrmFattura($this, $s['sf'], $s['fornitore'], 'FAC-1', [[$s['voce_facciata']->id, 3000.00]], '2026-05-10');
    $nc = vrmFattura($this, $s['sf'], $s['fornitore'], 'NC-1', [[$s['voce_facciata']->id, 500.00]], '2026-05-10', ['tipo_documento' => 'nota_credito']);
    $altro = \App\Models\Fornitore::find(DB::table('fornitori')->insertGetId(['ragione_sociale' => 'Geometra Prova', 'soggetto_ritenuta' => false, 'ritenuta_decisa_il' => now(),
        'perc_imponibile_ritenuta' => 100, 'perc_ritenuta' => 4, 'giorni_scadenza' => 30, 'modalita_pagamento_default' => 'bonifico', 'created_at' => now(), 'updated_at' => now()]));
    $tecnico = vrmFattura($this, $s['sf'], $altro, 'G-1', [[$s['voce_facciata']->id, 400.00]], '2026-05-10');
    vrmGiorno($this, '2026-06-10');
    vrmPaga($this, $s, $s['fornitore'], [[$ft, 'pagamento', 200000], [$ft, 'compensazione', 50000], [$nc, 'compensazione', 50000]], '2026-06-10');
    vrmGiorno($this, '2027-03-01');
    // Speso 3.000 − 500 + 400 = 2.900; usciti 2.000 (la compensazione non è denaro).
    expect(nrtFatti($s)['fatti']['R1']['frase'])->toBe(nrtR1(NRT_DELIBERA, '2.900,00', null, ', pagati ai fornitori '.nrtE('2.000,00')));

    vrmGiorno($this, '2026-07-10');
    vrmPaga($this, $s, $s['fornitore'], [[$ft, 'pagamento', 50000]], '2026-07-10');
    vrmPaga($this, $s, $altro, [[$tecnico, 'pagamento', 40000]], '2026-07-10');
    vrmGiorno($this, '2027-03-01');
    expect(nrtFatti($s)['fatti']['R1']['frase'])->toBe(nrtR1(NRT_DELIBERA, '2.900,00', null, ', pagati ai fornitori '.nrtE('2.900,00')));
});

it('senza la data della delibera la riga non la dice; senza fatture non dice il pagato; due delibere, ognuna con le sue rate', function () {
    $s = nrtFacciata($this, null, null);
    vrmGiorno($this, '2026-06-30');
    // Una spesa pagata senza fattura: il programma non indovina quanto è andato all'impresa.
    $this->actingAs($this->user)->post(route('admin.gestionale.regolazioni-immediate.store', [$s['c']]), [
        'gestione_id' => $s['facciata']->id, 'esercizio_id' => $s['e']->id, 'conto_id' => $s['voce_facciata']->id, 'cassa_id' => $s['cassa']->id, 'fornitore_id' => null,
        'data_operazione' => '2026-06-30', 'causale' => 'Diritti comunali', 'importo' => 96.00,
    ])->assertSessionHasNoErrors();
    vrmGiorno($this, '2027-03-01');
    expect(nrtFatti($s)['fatti']['R1']['frase'])->toBe(nrtR1('', '96,00', '8.000,00', ''));

    DB::table('piani_rate')->where('id', $s['piano_facciata']->id)->update(['data_delibera_assemblea' => '2026-03-12', 'numero_verbale' => '3']);
    vrmGiorno($this, '2026-06-05');
    $tetto = nrtVoceStraordinaria($s, 'Lavori tetto', 200000);
    nrtPianoStraordinario($this, $s, 'Facciata, il tetto', $tetto, 200000, '2026-06-05', null);
    vrmGiorno($this, '2027-03-01');
    // Con tutti i piani deliberati, le rate delle delibere fanno la cifra prevista con le rate.
    expect(nrtFatti($s)['fatti']['R1']['frase'])->toBe(nrtR1(
        NRT_DELIBERA.'; e dall\'assemblea del 05/06/2026; rate per '.nrtE('2.000,00'), '96,00', '10.000,00', ''));

    // Due piani con la stessa delibera (l'acconto e il saldo): una delibera sola, con la somma.
    vrmGiorno($this, '2026-06-05');
    nrtPianoStraordinario($this, $s, 'Facciata, le grondaie', nrtVoceStraordinaria($s, 'Grondaie', 100000), 100000, '2026-06-05', null);
    vrmGiorno($this, '2027-03-01');
    expect(nrtFatti($s)['fatti']['R1']['frase'])->toBe(nrtR1(
        NRT_DELIBERA.'; e dall\'assemblea del 05/06/2026; rate per '.nrtE('3.000,00'), '96,00', '11.000,00', ''));
});

it('una sola delibera con le rate della stessa cifra: la cifra si scrive una volta sola; con un piano senza delibera le due cifre differiscono e si dicono tutte e due', function () {
    $s = nrtFacciata($this);
    vrmGiorno($this, '2027-03-01');
    expect(nrtFatti($s)['fatti']['R1']['frase'])->toBe(nrtR1(NRT_DELIBERA, '0,00', null, ''))
        ->and(substr_count(nrtFatti($s)['fatti']['R1']['frase'], nrtE('8.000,00')))->toBe(1);

    // Un secondo piano senza la data della delibera: le rate della delibera (€ 8.000,00) non sono più tutto il previsto (€ 10.000,00).
    vrmGiorno($this, '2026-06-05');
    nrtPianoStraordinario($this, $s, 'Facciata, il tetto', nrtVoceStraordinaria($s, 'Lavori tetto', 200000), 200000, null, null);
    vrmGiorno($this, '2027-03-01');
    expect(nrtFatti($s)['fatti']['R1']['frase'])->toBe(nrtR1(NRT_DELIBERA, '0,00', '10.000,00', ''));
});

it('quando le rate non sono l\'importo deliberato (il già versato tolto, quote non assegnate) la riga dice la sola data', function () {
    $s = nrtFacciata($this);
    vrmGiorno($this, '2026-03-20');
    $voce = nrtVoceStraordinaria($s, 'Lavori tetto', 200000);
    // Ugo aveva già versato € 300,00 per il tetto: il piano li toglie, e le sue rate non sono più l'importo deliberato.
    \App\Models\Gestionale\ContributoVersato::create(['condominio_id' => $s['c']->id, 'target_type' => \App\Models\Gestionale\Conto::class, 'target_id' => $voce->id,
        'immobile_id' => $s['unita']['A']->id, 'anagrafica_id' => $s['persone']['ugo']->id, 'importo_cents' => 30000, 'natura' => 'fondo_vincolato', 'origine' => 'migrazione',
        'esercizio_id' => $s['e']->id]);
    $piano = nrtPianoStraordinario($this, $s, 'Facciata, il tetto', $voce, 200000, '2026-03-20', null);
    expect(DB::table('righe_riparto')->where('piano_rate_id', $piano->id)->where('tipo', 'netting')->exists())->toBeTrue();
    vrmGiorno($this, '2027-03-01');
    $frase = nrtFatti($s)['fatti']['R1']['frase'];
    expect($frase)->toStartWith('Lavori «Facciata» (gestione straordinaria): in corso (la gestione non ha la data di fine)'.NRT_DELIBERA
        .'; e dall\'assemblea del 20/03/2026; spesi finora ');

    // Lo stesso con le quote non assegnate che la generazione ha registrato.
    DB::table('piani_rate')->where('id', $s['piano_facciata']->id)->update(['quote_non_assegnate' => json_encode(['voci' => [['chiave' => 'x']], 'scarto_cents' => 100])]);
    expect(nrtFatti($s)['fatti']['R1']['frase'])->toContain('; deliberati dall\'assemblea del 12/03/2026 (verbale n. 3) e dall\'assemblea del 20/03/2026; spesi finora ');
});

/* ───────── Le tre righe delle questioni pendenti ───────── */

it('le tre righe delle questioni pendenti si salvano dalla pagina, si stampano solo quelle scritte, e non si copiano', function () {
    $s = nrtViaVerdi($this);
    $rotta = route('admin.gestionale.esercizi.rendiconto.nota.update', [$s['c'], $s['e']]);
    $this->actingAs($this->user)->put($rotta, ['contenuto' => ['questioni' => ['tracce' => [
        'legali' => '  Un decreto ingiuntivo contro un fornitore ', 'sinistri' => '', 'liti' => 'Una lite sul tetto.', 'altro' => 'non esiste']]]])
        ->assertSessionHasNoErrors();
    $c = NotaSinteticaDelRendiconto::contenuto($s['e']);
    expect($c['questioni']['tracce'])->toBe(['legali' => 'Un decreto ingiuntivo contro un fornitore', 'sinistri' => '', 'liti' => 'Una lite sul tetto.'])
        ->and(NotaSinteticaDelRendiconto::bozzaVuota($c))->toBeFalse();

    $stampa = nrtStampa($s);
    expect(array_column($stampa['parti'], 'chiave'))->toBe(['questioni'])
        ->and($stampa['parti'][0]['tracce'])->toBe([
            ['chiave' => 'legali', 'titolo' => 'Azioni legali', 'testo' => 'Un decreto ingiuntivo contro un fornitore.'],
            ['chiave' => 'liti', 'titolo' => 'Liti', 'testo' => 'Una lite sul tetto.'],
        ])
        ->and(NotaSinteticaDelRendiconto::mancanze($c, []))->not->toContain(
            'La parte «Le questioni pendenti» non ha né fatti tenuti né testo: tieni un suo fatto o scrivi il testo, in quella parte della nota.')
        ->and(NotaSinteticaDelRendiconto::parole($stampa)['parole'])->toBeGreaterThan(5);
    $html = view('pdf.gestionale.rendiconto_nota', ['condominio' => $s['c'], 'esercizio' => $s['e'], 'nota' => $stampa,
        'gruppo_carta' => \App\Services\PDF\GruppoCarta::RENDICONTO_E_ASSEMBLEA])->render();
    expect($html)->toContain('<b>Azioni legali:</b> Un decreto ingiuntivo contro un fornitore.')->toContain('<b>Liti:</b> Una lite sul tetto.')
        ->not->toContain('<b>Sinistri:</b>');

    // Una riga per campo: oltre i 500 caratteri si rifiuta.
    $this->actingAs($this->user)->put($rotta, ['contenuto' => ['questioni' => ['tracce' => ['legali' => str_repeat('a', 501)]]]])
        ->assertSessionHasErrors('contenuto.questioni.tracce.legali');

    // Le tre righe sono di quell'anno: dall'anno prima e da un altro condominio non si copiano.
    expect(NotaSinteticaDelRendiconto::copiabile($s['e'])['contenuto']['questioni']['tracce'])->toBe(['legali' => '', 'sinistri' => '', 'liti' => '']);

    // Tutte vuote: niente da stampare.
    $this->actingAs($this->user)->put($rotta, ['contenuto' => ['questioni' => ['tracce' => ['legali' => '', 'sinistri' => '  ', 'liti' => '']]]])->assertSessionHasNoErrors();
    expect(nrtStampa($s)['vuota'])->toBeTrue()->and(NotaSinteticaDelRendiconto::bozzaVuota(NotaSinteticaDelRendiconto::contenuto($s['e'])))->toBeTrue();
});

/* ───────── Una riga scritta toglie dalla stampa la risposta «nessuna» che la contraddice ───────── */

const NRT_CAUSE = 'non ci sono cause in corso, né del condominio né contro il condominio';
const NRT_IMPUGNAZIONI = 'nessuna delibera dell\'assemblea è stata impugnata';
const NRT_SINISTRI = 'non ci sono sinistri aperti';

/** La nota salvata con le tre risposte e le righe date, e la parte delle questioni pendenti com'è stampata. */
function nrtQuestioni(array $s, array $tracce, array $risposte = []): array
{
    $dichiarazione = collect(['liti', 'impugnazioni', 'sinistri'])->mapWithKeys(fn ($k) => [$k => ['stato' => $risposte[$k] ?? 'nessuna']])->all();
    NotaSinteticaDelRendiconto::salva($s['e'], NotaSinteticaDelRendiconto::normalizza(['dichiarazione' => $dichiarazione, 'questioni' => ['tracce' => $tracce]]), null);
    $stampa = nrtStampa($s);

    return ['stampa' => $stampa, 'parte' => collect($stampa['parti'])->firstWhere('chiave', 'questioni')];
}

it('una riga scritta toglie dalla stampa la sola risposta «nessuna» che la contraddice; quella sulle delibere impugnate resta', function () {
    $s = nrtViaVerdi($this);
    $dichiara = fn (string ...$parti) => ['L\'amministratore dichiara che '.(count($parti) === 1 ? $parti[0]
        : implode(', che ', array_slice($parti, 0, -1)).' e che '.end($parti)).'.'];
    $di = fn (array $tracce, array $risposte = []) => nrtQuestioni($s, $tracce, $risposte)['parte']['dichiarazione'];

    expect($di([]))->toBe($dichiara(NRT_CAUSE, NRT_IMPUGNAZIONI, NRT_SINISTRI))
        // Solo spazi: la riga è vuota, non toglie niente.
        ->and($di(['legali' => '  ', 'sinistri' => '']))->toBe($dichiara(NRT_CAUSE, NRT_IMPUGNAZIONI, NRT_SINISTRI))
        ->and($di(['legali' => 'Un decreto ingiuntivo']))->toBe($dichiara(NRT_IMPUGNAZIONI, NRT_SINISTRI))
        ->and($di(['liti' => 'Una lite sul tetto']))->toBe($dichiara(NRT_IMPUGNAZIONI, NRT_SINISTRI))
        ->and($di(['sinistri' => 'Un\'infiltrazione dal tetto']))->toBe($dichiara(NRT_CAUSE, NRT_IMPUGNAZIONI))
        ->and($di(['legali' => 'a', 'sinistri' => 'b', 'liti' => 'c']))->toBe($dichiara(NRT_IMPUGNAZIONI))
        // Chi ha risposto «ci sono» non si contraddice: la sua frase resta.
        ->and($di(['sinistri' => 'Un\'infiltrazione'], ['liti' => 'ci_sono', 'sinistri' => 'ci_sono']))
        ->toBe([...$dichiara(NRT_IMPUGNAZIONI), 'Ci sono cause in corso.', 'Ci sono sinistri aperti.']);
});

it('tolta l\'unica risposta, il titolo della dichiarazione non resta solo; la bozza non cambia e la nota fermata prima si stampa com\'era', function () {
    $s = nrtViaVerdi($this);
    $q = nrtQuestioni($s, ['sinistri' => 'Un\'infiltrazione dal tetto'], ['liti' => 'ci_sono', 'impugnazioni' => 'ci_sono']);
    expect($q['parte']['dichiarazione'])->toBe(['Ci sono cause in corso.', 'Ci sono delibere impugnate.']);

    NotaSinteticaDelRendiconto::salva($s['e'], NotaSinteticaDelRendiconto::normalizza(['dichiarazione' => ['sinistri' => ['stato' => 'nessuna']],
        'questioni' => ['tracce' => ['sinistri' => 'Un\'infiltrazione dal tetto']]]), $this->user);
    $stampa = nrtStampa($s);
    expect($stampa['parti'][0]['dichiarazione'])->toBe([])->and($stampa['parti'][0]['tracce'])->toHaveCount(1)
        // La risposta resta nella bozza: tolta la riga, torna.
        ->and(NotaSinteticaDelRendiconto::contenuto($s['e'])['dichiarazione']['sinistri']['stato'])->toBe('nessuna');
    $html = fn (array $nota) => view('pdf.gestionale.rendiconto_nota', ['condominio' => $s['c'], 'esercizio' => $s['e'], 'nota' => $nota,
        'gruppo_carta' => \App\Services\PDF\GruppoCarta::RENDICONTO_E_ASSEMBLEA])->render();
    expect($html($stampa))->toContain('<b>Sinistri:</b>')->not->toContain('Liti, impugnazioni e sinistri')->not->toContain('non ci sono sinistri aperti');

    // Una nota fermata prima porta le sue frasi: la stampa non le rilegge.
    $fermata = $stampa;
    $fermata['parti'][0]['dichiarazione'] = ['L\'amministratore dichiara che '.NRT_SINISTRI.'.'];
    expect($html($fermata))->toContain('non ci sono sinistri aperti');
});

/* ───────── La stampa, sul caso di Via Verdi ───────── */

it('Via Verdi in stampa: le parti nell\'ordine nuovo con i criteri in fondo, le tabelle, le righe scritte', function () {
    if (trim((string) shell_exec('command -v pdftotext')) === '') {
        $this->markTestSkipped('pdftotext non c\'è');
    }
    $s = nrtViaVerdi($this);
    $tutti = array_fill_keys(nrtFatti($s)['chiavi'], ['stato' => 'tenuto']);
    NotaSinteticaDelRendiconto::salva($s['e'], NotaSinteticaDelRendiconto::normalizza(['fatti' => $tutti,
        'questioni' => ['tracce' => ['sinistri' => 'Un\'infiltrazione dal tetto, denunciata il 10/12/2026']]]), $this->user);
    $r = $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.rendiconto.nota.stampa', [$s['c'], $s['e']]))->assertOk();
    $leggi = function (string $pdf): array {
        $file = tempnam(sys_get_temp_dir(), 'nrt').'.pdf';
        file_put_contents($file, $pdf);
        $testo = (string) shell_exec('pdftotext -layout '.escapeshellarg($file).' - 2>/dev/null');
        @unlink($file);

        return array_map(fn ($p) => preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $p)), explode("\f", $testo));
    };
    $testo = implode(' ', $leggi((string) $r->getContent()));

    $titoli = ['1. La gestione dell\'anno', '2. I rapporti in corso', '3. Le questioni pendenti', '4. Altre informazioni', '5. I criteri del rendiconto'];
    $posizioni = array_map(fn ($t) => strpos($testo, $t), $titoli);
    expect($posizioni)->each->toBeInt();
    $ordinate = $posizioni;
    sort($ordinate);
    expect($posizioni)->toBe($ordinate)
        ->and($testo)->toContain('Le spese sono ripartite con la tabella: Generali.')
        ->toContain('Sinistri: Un\'infiltrazione dal tetto, denunciata il 10/12/2026.')
        ->not->toContain('Azioni legali:')->not->toContain('Liti:');

    // Nel fascicolo la nota è la prima parte dopo il frontespizio, con la gestione in testa.
    $fascicolo = $leggi(app(\App\Services\Gestionale\FascicoloDelRendiconto::class)->genera($s['c'], $s['e'], ['nota'])['pdf']);
    expect($fascicolo[1])->toContain('1. La gestione dell\'anno')->and(implode(' ', array_slice($fascicolo, 1)))->toContain('5. I criteri del rendiconto')
        ->toContain('Sinistri: Un\'infiltrazione dal tetto');
});

it('una nota fermata prima, con i titoli di allora e senza le tre righe, si stampa com\'era', function () {
    $s = nrtViaVerdi($this);
    $allora = ['parti' => [['chiave' => 'criteri', 'titolo' => '1. I criteri del rendiconto', 'fatti' => [], 'testo' => 'Il criterio di allora.'],
        ['chiave' => 'questioni', 'titolo' => '4. Le questioni pendenti', 'fatti' => [], 'testo' => '', 'dichiarazione' => [], 'debiti_certi' => [], 'da_decidere' => ['Il tetto.']]],
        'vuota' => false, 'spiegati' => 0];
    $html = view('pdf.gestionale.rendiconto_nota', ['condominio' => $s['c'], 'esercizio' => $s['e'], 'nota' => $allora,
        'gruppo_carta' => \App\Services\PDF\GruppoCarta::RENDICONTO_E_ASSEMBLEA])->render();
    expect($html)->toContain('<h2>1. I criteri del rendiconto</h2>')->toContain('<h2>4. Le questioni pendenti</h2>')->toContain('Il criterio di allora.');
});
