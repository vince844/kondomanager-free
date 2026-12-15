<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2 (decisioni 1143 e 1146): la successione registrata dopo l'approvazione dell'anno della morte.
 *
 * Il caso: Rossi, proprietario dell'Interno 4 (600 millesimi su 1.000 di «Pulizie», € 1.200,00 nel 2026, quattro rate emesse e non pagate), muore il
 * 10/09/2026. Il 2026 è approvato, il 2027 in corso; la successione si registra il 15/03/2027, con Anna e Marco eredi al 50 %. Gli eredi entrano nei conti
 * dal 01/01/2027, il giorno del decesso resta in `subentri.data_atto`, e il 2026 non cambia. Le spese del 2026 dopo il decesso sono la cifra che il
 * conguaglio della stessa successione, registrata in tempo, darebbe agli eredi per il 2026: con «Restano a Rossi» non si scrive niente; con «Passano agli
 * eredi nel 2027» un conguaglio nei saldi del 2027, con il 2026 come esercizio d'origine. I lettori che leggono il giorno del decesso leggono `data_atto`.
 */

use App\Models\Gestionale\Subentro;
use App\Models\Saldo;
use App\Services\Gestionale\ConsuntivoPerPersona;
use App\Services\Subentro\SuccessioneTardiva;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

/** Rossi sull'Interno 4 e Verdi sull'Interno 5, il preventivo 2026 emesso per intero; il 2026 nello stato dato e il 2027 in corso; oggi il 15/03/2027. */
function b2stScenario($test, string $stato2026 = 'approvato'): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 120000, ['Proprietà' => 100]);
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05');
    $s->genera('Preventivo 2026');
    $test->travelTo('2026-12-10 10:00:00');
    $s->emetti('Preventivo 2026', '2026-12-31')->assertSessionHasNoErrors();
    $s->persona('anna');
    $s->persona('marco');
    apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, $stato2026);
    $test->travelTo('2027-03-15 10:00:00');

    return $s;
}

/** Il modulo della successione di Rossi del 10/09/2026, con Anna e Marco al 50 %, e la scelta sulle spese del 2026 dopo il decesso se data. */
function b2stModulo(Beta51Scenario $s, ?string $spese = null, string $arretrato = Subentro::ARRETRATO_AGLI_EREDI): array
{
    return $s->modulo('successione', '4', 'rossi', null, '2026-09-10', ['eredi' => ['anna' => 50, 'marco' => 50], 'riferimento' => 'anna', 'arretrato' => $arretrato])
        + ($spese !== null ? ['spese_dopo_il_decesso' => $spese] : []);
}

/** La registrazione dalla rotta vera, con l'anteprima; restituisce il passaggio padre. */
function b2stRegistra($test, Beta51Scenario $s, array $dati): Subentro
{
    $anteprima = $test->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['4']]), $dati)->assertOk()->json();
    if ($anteprima['cancello']['richiesto'] ?? false) {
        $dati += ['ho_letto' => true, 'nota_cancello' => 'Letto: la successione registrata tardi nella prova'];
    }
    $r = $test->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.store', [$s->c, $s->unita['4']]), $dati);
    expect($r->status())->toBeLessThan(400, mb_substr((string) $r->getContent(), 0, 1500));

    return Subentro::where('immobile_id', $s->unita['4']->id)->whereNull('subentro_padre_id')->latest('id')->firstOrFail();
}

/**
 * Le spese del 2026 dopo il decesso come le dà la successione registrata in tempo: con il 2026 ancora terminato, le coppie del conguaglio, per erede.
 * L'anteprima non scrive niente, quindi dopo si può portare il 2026 allo stato voluto nello stesso database.
 */
function b2stInTempo($test, Beta51Scenario $s): array
{
    $anteprima = $test->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['4']]), b2stModulo($s))->assertOk()->json();
    expect($anteprima['riferimento']['entrante_dal'])->toBe('2026-09-10');
    $perErede = [];
    foreach ($anteprima['rate']['conguaglio']['coppie'] as $c) {
        expect((int) $c['esercizio_id'])->toBe((int) $s->e->id);
        $perErede[$c['entrante_nome']] = ($perErede[$c['entrante_nome']] ?? 0) + (int) $c['importo'];
    }
    ksort($perErede);

    return $perErede;
}

/** Le righe di saldo di ogni persona, sommate: in centesimi, positivo = debito. */
function b2stSaldiPerPersona(Beta51Scenario $s): array
{
    $nomi = DB::table('anagrafiche')->pluck('nome', 'id');

    return Saldo::where('condominio_id', $s->c->id)->get()->groupBy('anagrafica_id')
        ->mapWithKeys(fn ($righe, $id) => [(string) ($nomi[$id] ?? $id) => (int) $righe->sum('saldo_iniziale')])->sortKeys()->all();
}

it('1143 — la successione con il decesso del 10/09/2026 e il 2026 approvato si registra: gli eredi dal 01/01/2027, il decesso in `data_atto`, il 2026 non cambia', function () {
    $s = b2stScenario($this);
    $prima = app(ConsuntivoPerPersona::class)->perEsercizio($s->e->fresh());

    $tutta = $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['4']]), b2stModulo($s))->assertOk()->json();
    expect($tutta['riferimento']['entrante_dal'])->toBe('2027-01-01')
        ->and($tutta['riferimento']['uscente_fino_al'])->toBe('2026-12-31')
        ->and($tutta['riferimento']['data_atto'])->toBe('2026-09-10')
        ->and($tutta['riferimento']['stato_atto'])->toBe('approvato')
        ->and($tutta['riferimento']['frase'])->not->toContain('il giorno prima del decesso')
        // La frase della bozza approvata (decisione 1146).
        ->and($tutta['riferimento']['frase_atto'])->toBe('Il decesso del 10/09/2026 è nel 2026, già approvato: nei conti Anna e Marco entrano dal 01/01/2027. '
            . 'Il giorno del decesso resta scritto e lo leggono interessi, debito ereditato e piano del defunto.');

    $p = b2stRegistra($this, $s, b2stModulo($s));

    expect($p->decorrenza->toDateString())->toBe('2027-01-01')
        ->and($p->data_atto?->toDateString())->toBe('2026-09-10')
        ->and(substr((string) DB::table('anagrafica_immobile')->where('immobile_id', $s->unita['4']->id)->where('anagrafica_id', $s->persona('rossi')->id)->value('data_fine'), 0, 10))->toBe('2026-12-31')
        ->and(DB::table('anagrafica_immobile')->where('immobile_id', $s->unita['4']->id)->whereIn('anagrafica_id', [$s->persona('anna')->id, $s->persona('marco')->id])
            ->pluck('data_inizio')->map(fn ($d) => substr((string) $d, 0, 10))->unique()->values()->all())->toBe(['2027-01-01'])
        ->and(app(ConsuntivoPerPersona::class)->perEsercizio($s->e->fresh()))->toEqual($prima);
    // Lo storico dice il decesso, non l'atto.
    $storico = app(\App\Services\Subentro\StoricoTitolarita::class)->perImmobile($s->unita['4']->fresh())['subentri'][0];
    expect($storico['data_atto'])->toBe('2026-09-10')->and($storico['frase_atto'])->toBe($tutta['riferimento']['frase_atto']);
});

it('1146 — il riquadro «Le spese del 2026 dopo il decesso» ha la cifra del conguaglio della successione registrata in tempo, dal 10/09/2026 al 31/12/2026, divisa per quota', function () {
    $s = b2stScenario($this, 'terminato');
    $inTempo = b2stInTempo($this, $s);
    expect($inTempo)->toHaveKeys(['Anna', 'Marco'])->and($inTempo['Anna'])->toBeGreaterThan(0);
    $totale = array_sum($inTempo);
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => 'approvato']);

    $r = $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['4']]), b2stModulo($s))->assertOk()->json();
    $box = $r['rate']['spese_dopo_il_decesso'];

    expect($box['importo'])->toBe($totale)
        ->and($box['scelta'])->toBe(SuccessioneTardiva::RESTANO)
        ->and($box['dal'])->toBe('2026-09-10')->and($box['al'])->toBe('2026-12-31')
        ->and(collect($box['per_erede'])->mapWithKeys(fn ($e) => [$e['nome'] => $e['importo']])->sortKeys()->all())->toBe($inTempo)
        // Le frasi della bozza approvata (decisione 1146).
        ->and($box['titolo'])->toBe('Le spese del 2026 dopo il decesso')
        ->and($box['frase'])->toBe(\App\Helpers\MoneyHelper::format($totale) . ' dell\'unità «Interno 4», dal 10/09/2026 al 31/12/2026. Nel rendiconto approvato sono di Rossi.')
        ->and($box['etichetta_restano'])->toBe('Restano a Rossi')->and($box['etichetta_agli_eredi'])->toBe('Passano agli eredi nel 2027')
        ->and($box['frase_restano'])->toBe('Il 2026 non cambia. Se non le ha pagate, vanno agli eredi con l\'arretrato, come scegli sotto.')
        ->and($box['frase_agli_eredi'])->toBe('Un conguaglio nei saldi del 2027: − ' . \App\Helpers\MoneyHelper::format($totale) . ' a Rossi, + '
            . \App\Helpers\MoneyHelper::format($inTempo['Anna']) . ' ad Anna e a Marco.');
    // Il pannello «Cosa cambierà» dice la scelta.
    expect($box['frase_cosa_cambia'])->toBe('Le spese del 2026 dopo il decesso, ' . \App\Helpers\MoneyHelper::format($totale) . ', restano a Rossi: il 2026 non cambia.')
        ->and($r['rate']['frasi'])->toContain($box['frase_cosa_cambia']);
});

it('1146 — «Restano a Rossi» non scrive niente in più; «Passano agli eredi nel 2027» scrive il conguaglio nei saldi del 2027 con il 2026 d\'origine, e con l\'arretrato agli eredi le due strade danno le stesse cifre', function () {
    $s = b2stScenario($this);
    $prima = app(ConsuntivoPerPersona::class)->perEsercizio($s->e->fresh());
    $restano = b2stRegistra($this, $s, b2stModulo($s, SuccessioneTardiva::RESTANO));
    $conRestano = b2stSaldiPerPersona($s);
    expect($restano->registro['spese_dopo_il_decesso']['scelta'] ?? null)->toBe(SuccessioneTardiva::RESTANO)
        ->and(Saldo::where('subentro_id', $restano->id)->where('descrizione', 'like', '%dopo il decesso%')->count())->toBe(0);
    $s->annulla('4')->assertRedirect()->assertSessionHasNoErrors();

    $p = b2stRegistra($this, $s, b2stModulo($s, SuccessioneTardiva::AGLI_EREDI));
    $e2027 = \App\Models\Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->firstOrFail();
    $righe = Saldo::where('subentro_id', $p->id)->where('descrizione', 'like', 'Spese del%dopo il decesso%')->get();
    $box = $p->registro['spese_dopo_il_decesso'];

    expect($box['scelta'])->toBe(SuccessioneTardiva::AGLI_EREDI)->and($box['importo'])->toBeGreaterThan(0)
        ->and($righe)->toHaveCount(4)
        ->and($righe->pluck('esercizio_id')->unique()->values()->all())->toBe([(int) $e2027->id])
        ->and($righe->pluck('esercizio_origine_id')->unique()->values()->all())->toBe([(int) $s->e->id])
        ->and((int) $righe->sum('saldo_iniziale'))->toBe(0)
        ->and((int) $righe->where('anagrafica_id', $s->persona('rossi')->id)->sum('saldo_iniziale'))->toBe(-$box['importo'])
        ->and((int) $righe->firstWhere('anagrafica_id', $s->persona('anna')->id)->saldo_iniziale + (int) $righe->firstWhere('anagrafica_id', $s->persona('marco')->id)->saldo_iniziale)->toBe($box['importo'])
        ->and(app(ConsuntivoPerPersona::class)->perEsercizio($s->e->fresh()))->toEqual($prima);
    // Decisione 1146 (2): con l'arretrato agli eredi le due strade portano alla stessa cifra per ciascuno.
    expect(b2stSaldiPerPersona($s))->toBe($conRestano);

    // L'annullamento del passaggio toglie anche quelle righe.
    $s->annulla('4')->assertRedirect()->assertSessionHasNoErrors();
    expect(Saldo::where('subentro_id', $p->id)->count())->toBe(0);
});

it('1146 — con l\'arretrato a nome del defunto e «Passano agli eredi nel 2027», a Rossi resta la sua posizione meno le spese passate', function () {
    $s = b2stScenario($this);
    $restano = $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['4']]),
        b2stModulo($s, SuccessioneTardiva::RESTANO, Subentro::ARRETRATO_AL_DEFUNTO))->assertOk()->json();
    $passano = $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['4']]),
        b2stModulo($s, SuccessioneTardiva::AGLI_EREDI, Subentro::ARRETRATO_AL_DEFUNTO))->assertOk()->json();
    $cifra = $passano['rate']['spese_dopo_il_decesso']['importo'];

    expect($passano['rate']['arretrato']['resta'])->toBe($restano['rate']['arretrato']['resta'] - $cifra)
        ->and($passano['rate']['arretrato']['resta_senza_conguaglio'])->toBe($restano['rate']['arretrato']['resta_senza_conguaglio'] - $cifra);
});

it('1143 — una successione con il decesso nel 2026 terminato resta al giorno del decesso, senza il riquadro', function () {
    $s = b2stScenario($this, 'terminato');

    $r = $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['4']]), b2stModulo($s))->assertOk()->json();

    expect($r['riferimento']['entrante_dal'])->toBe('2026-09-10')->and($r['riferimento']['data_atto'])->toBeNull()
        ->and($r['rate']['spese_dopo_il_decesso'] ?? null)->toBeNull();
});

it('1143 — i lettori del giorno del decesso leggono `data_atto`: gli interessi del defunto, il debito ereditato, il versamento degli eredi, la pagina dell\'incasso, l\'estratto conto, il Wallet, il piano del defunto', function () {
    $s = b2stScenario($this);
    // Un saldo libero di Rossi nel 2027: l'arretrato agli eredi lo legge fra le sue fonti, e il Wallet lo dice.
    $e2027 = \App\Models\Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->firstOrFail();
    $libero = Saldo::create(['esercizio_id' => $e2027->id, 'condominio_id' => $s->c->id, 'anagrafica_id' => $s->persona('rossi')->id, 'immobile_id' => $s->unita['4']->id,
        'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'saldo_iniziale' => 5000, 'origine' => 'manuale', 'is_applicato' => false]);
    $p = b2stRegistra($this, $s, b2stModulo($s) + ['interessi_del_defunto' => Subentro::INTERESSI_AL_DECESSO]);
    $rossi = (int) $s->persona('rossi')->id;
    expect($p->decorrenza->toDateString())->toBe('2027-01-01')->and($p->interessi_del_defunto)->toBe(Subentro::INTERESSI_AL_DECESSO);

    // Gli interessi del defunto si fermano al giorno prima del decesso.
    $fermi = \App\Services\Gestionale\Accessori\PropostaInteressi::fermiAlDecesso((int) $s->c->id, [$rossi]);
    expect($fermi[$rossi][(int) $s->unita['4']->id]['decesso'])->toBe('2026-09-10')
        ->and($fermi[$rossi][(int) $s->unita['4']->id]['ultimo'])->toBe('2026-09-09');

    // Il debito ereditato: le successioni a catena si ordinano per il giorno del decesso.
    $de = new \App\Services\Gestionale\Accessori\DebitoEreditato();
    expect($de->successioni((int) $s->c->id)->pluck('id')->all())->toBe([(int) $p->id]);
    // La lettura dei debiti: nel 2026 approvato le rate di Rossi restano sue (le righe dell'arretrato sono nel 2027); oggi le quattro rate sono passate.
    expect($de->perLaLettura((int) $s->c->id, '2026-11-30')['nascosti'])->toBe([])
        ->and(array_values((new \App\Services\Gestionale\Accessori\DebitoEreditato())->perLaLettura((int) $s->c->id, '2027-03-15')['nascosti'][$rossi] ?? []))->toBe([18000, 18000, 18000, 18000]);

    // Il versamento degli eredi: sulla rata di Rossi la successione dice il decesso.
    $rata = DB::table('rate_quote')->where('anagrafica_id', $rossi)->where('immobile_id', $s->unita['4']->id)->value('rata_id');
    $delDefunto = app(\App\Services\Gestionale\Accessori\VersamentoDegliEredi::class)->delDefunto((int) $s->c->id, $rossi, [(int) $rata]);
    expect($delDefunto)->not->toBe([])->and($delDefunto[0]['decesso'])->toBe('2026-09-10');

    // La pagina dell'incasso: «decesso del 10/09/2026».
    $this->actingAs($s->admin)->get(route('admin.gestionale.movimenti-rate.create', [$s->c]))
        ->assertInertia(fn ($x) => $x->where('successioni_dei_defunti.' . $rossi . '.0.subentro_id', $p->id)->where('successioni_dei_defunti.' . $rossi . '.0.decesso', '10/09/2026')->etc());

    // Il Wallet: il saldo libero letto dall'arretrato dice la successione del 10 settembre 2026.
    expect($libero->fresh()->fraseFonteDellArretrato())->toContain('con la successione del 10 settembre 2026');

    // Il piano del defunto: i giorni dei decessi sono quelli dell'atto.
    $decessi = (new ReflectionMethod(\App\Services\Subentro\DefuntoNelPiano::class, 'decessi'))->invoke(null, [$p]);
    expect($decessi)->toBe(['2026-09-10']);

    // L'addebito passato agli eredi: l'elenco degli addebiti di Rossi dice la successione del decesso, non il 01/01/2027.
    $rataAddebito = app(\App\Services\Gestionale\Addebiti\AddebitiIndividuali::class)->registra($s->c, $s->gestioni['Ordinaria']['g'], $e2027, [[
        'anagrafica_id' => $rossi, 'immobile_id' => (int) $s->unita['4']->id, 'importo' => 5000, 'causale' => 'Duplicato chiavi', 'scadenza' => '2027-03-15']])[0];
    $p->update(['registro' => array_replace_recursive($p->registro, ['arretrato' => ['addebiti' => ['rate' => [(int) $rataAddebito->id]]]])]);
    $addebito = collect(app(\App\Services\Gestionale\Addebiti\AddebitiIndividuali::class)->dellaPersona((int) $s->c->id, $rossi))->firstWhere('rata_id', (int) $rataAddebito->id);
    expect($addebito['perche_resta'])->toBe(sprintf(\App\Services\Gestionale\Addebiti\AddebitiIndividuali::FRASE_PASSATO_AGLI_EREDI, '10/09/2026'));
});

/** La registrazione dalla rotta vera che deve rifiutarsi, con «Ho letto cosa cambierà» spuntato: la risposta, con gli errori. */
function b2stRifiutata($test, Beta51Scenario $s, array $dati): \Illuminate\Testing\TestResponse
{
    return $test->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.store', [$s->c, $s->unita['4']]),
        $dati + ['ho_letto' => true, 'nota_cancello' => 'Letto: la successione registrata tardi nella prova']);
}

/** Dopo un rifiuto non c'è niente di scritto: nessun passaggio sull'Interno 4, Rossi ancora titolare senza fine, i saldi di prima. */
function b2stNienteScritto(Beta51Scenario $s, array $saldiDiPrima): void
{
    expect(Subentro::where('immobile_id', $s->unita['4']->id)->count())->toBe(0)
        ->and(DB::table('anagrafica_immobile')->where('immobile_id', $s->unita['4']->id)->where('anagrafica_id', $s->persona('rossi')->id)->value('data_fine'))->toBeNull()
        ->and(Saldo::where('condominio_id', $s->c->id)->where('descrizione', 'like', 'Spese del%dopo il decesso%')->count())->toBe(0)
        ->and(b2stSaldiPerPersona($s))->toBe($saldiDiPrima);
}

it('1146 e 1407 — senza l\'esercizio in corso, con il 2027 terminato, «Passano agli eredi» si rifiuta: non c\'è dove scrivere le spese del 2026, e non scrive niente', function () {
    $s = b2stScenario($this);
    DB::table('esercizi')->where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->update(['stato' => 'terminato']);
    $prima = b2stSaldiPerPersona($s);

    $r = b2stRifiutata($this, $s, b2stModulo($s, SuccessioneTardiva::AGLI_EREDI));

    // Decisione 1407: il 2027 terminato non è chiuso, e gli eredi possono entrare dal 01/01/2027 (con «Restano a Rossi» la successione si registra,
    // `Beta4_113AnnoTerminatoInMezzoTest`). Il conguaglio delle spese del 2026 invece si scrive nell'in corso, che non c'è: la frase dice che cosa fare.
    $r->assertStatus(422)->assertJsonPath('errors.spese_dopo_il_decesso.0', 'Non c\'è un esercizio in corso su cui scrivere le spese del 2026 dopo il decesso: '
        . 'la successione non è stata registrata. Apri il nuovo esercizio, o scegli «Restano a Rossi».')
        ->assertJsonMissingPath('errors.decorrenza');
    b2stNienteScritto($s, $prima);
});

it('1407 — senza l\'esercizio in corso, con il 2027 terminato e «Restano a Rossi»: la successione si registra, e gli eredi entrano dal 01/01/2027', function () {
    $s = b2stScenario($this);
    DB::table('esercizi')->where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->update(['stato' => 'terminato']);

    // Prima della decisione 1407 si rifiutava («non c'è un esercizio in corso»): il 2027 terminato non è chiuso, e la titolarità può cambiare lì.
    // «Passano agli eredi» invece è spenta, con la frase: il conguaglio si scrive nell'in corso, che non c'è (scettico della Coda 1098).
    $riquadro = $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['4']]), b2stModulo($s, SuccessioneTardiva::RESTANO))
        ->assertOk()->json('rate.spese_dopo_il_decesso');
    expect($riquadro['agli_eredi_possibile'])->toBeFalse()
        ->and($riquadro['frase_agli_eredi'])->toBe('Si scrive nei saldi dell\'esercizio in corso, che non c\'è: prima apri il nuovo esercizio.');
    $p = b2stRegistra($this, $s, b2stModulo($s, SuccessioneTardiva::RESTANO));

    expect($p->decorrenza->toDateString())->toBe('2027-01-01')->and($p->data_atto?->toDateString())->toBe('2026-09-10');
});

it('1146 — se l\'in corso non c\'è più quando si scrive, «Passano agli eredi» rifiuta la successione con la frase, senza un avviso e senza scrivere niente', function () {
    $s = b2stScenario($this);
    $prima = b2stSaldiPerPersona($s);
    // L'anteprima e i controlli vedono il 2027 in corso; appena nasce il passaggio, il 2027 non lo è più (un'altra pagina l'ha portato a terminato).
    Subentro::created(fn () => DB::table('esercizi')->where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->update(['stato' => 'terminato']));

    $r = b2stRifiutata($this, $s, b2stModulo($s, SuccessioneTardiva::AGLI_EREDI));

    $r->assertStatus(422)->assertJsonPath('errors.spese_dopo_il_decesso.0',
        'Non c\'è un esercizio in corso su cui scrivere le spese del 2026 dopo il decesso: la successione non è stata registrata. Apri il nuovo esercizio, o scegli «Restano a Rossi».');
    b2stNienteScritto($s, $prima);
});

it('1146 — le righe di «Passano agli eredi» passano dalla guardia sui saldi: con il 2027 bloccato mentre si scrive, la successione si rifiuta con la frase e non scrive niente', function () {
    $s = b2stScenario($this);
    $prima = b2stSaldiPerPersona($s);
    // La prima riga del conguaglio entra nel 2027; subito dopo il 2027 diventa bloccato, e la riga seguente la ferma la guardia del modello.
    Saldo::created(function (Saldo $saldo) use ($s) {
        if (str_starts_with((string) $saldo->descrizione, 'Spese del 2026 dopo il decesso')) {
            DB::table('esercizi')->where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->update(['stato' => 'bloccato']);
        }
    });

    $r = b2stRifiutata($this, $s, b2stModulo($s, SuccessioneTardiva::AGLI_EREDI));

    $r->assertStatus(422)->assertJsonPath('errors.' . \App\Exceptions\Gestionale\ScritturaInEsercizioChiusoException::CODICE . '.0',
        'L\'esercizio «Esercizio 2027» è bloccato: non accetta più registrazioni.');
    b2stNienteScritto($s, $prima);
    expect(DB::table('esercizi')->where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->value('stato'))->toBe('aperto');
});
