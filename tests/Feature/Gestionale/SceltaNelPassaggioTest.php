<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La spesa che l'amministratore ha dato a una persona nel piano («chi indico io»), quando quella persona vende: la scelta nel passaggio.
 *
 * Il caso: U2 di Gialli fino al 28/02/2026 e di Bianchi dal 01/03/2026; la fattura del 15/11/2025 di € 300,00 sulla sola U2 («Citofono»); il piano da
 * fatture «Spese Interno 5» sulla gestione ordinaria 2026, con «chi indico io» = Bianchi, in due rate da € 150,00; la vendita di U2 a Rossi dal
 * 01/10/2026. Il tratto di Bianchi è 01/03–31/12 (306 giorni): 214 suoi (fino al 30/09), 92 di Rossi. Le quattro scelte, rifatte a mano:
 *
 * - resta tutta a Bianchi: € 300,00 / € 0,00;
 * - per giorni: 30000 × 92 / 306 = 9019,6 → € 90,20 a Rossi, € 209,80 a Bianchi;
 * - passa tutta a Rossi: € 0,00 / € 300,00;
 * - a mano: € 250,00 / € 50,00.
 *
 * Piano A: la rata 1 emessa, la 2 in bozza (il piano non si ricalcola più): la parte di Rossi va nella coppia; con «passa tutta» e la rata 2 che scade
 * dopo il rogito, la bozza di € 150,00 passa a Rossi e la coppia è l'altra metà. Piano B: tutte e due in bozza: niente coppia, la prende «Ricalcola».
 */

use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\SceltaSpesaNelPassaggio;
use App\Models\Gestionale\Subentro;
use App\Models\User;
use App\Services\Subentro\SpeseAssegnateNelPassaggio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__ . '/../Riparto/ConsuntivoPerPersonaPosizioneScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    foreach (['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Crea anagrafiche', 'Modifica anagrafiche', 'Elimina anagrafiche'] as $nome) {
        $ruolo->givePermissionTo(Permission::firstOrCreate(['name' => $nome, 'guard_name' => 'web']));
    }
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
});

/** Il caso; con `$emetti` la rata 1 emessa (piano A), senza tutte e due in bozza (piano B). Con `$dichiarata` la fattura ha il periodo scritto e nessuna scelta. */
function t4pScenario($test, bool $emetti, bool $dichiarata = false, string $primaScadenza = '2026-08-15'): array
{
    $s = cpcViaVerdi($test);
    $gialli = \App\Models\Anagrafica::forceCreate(['nome' => 'Gialli', 'email' => 'gialli-t4p@test.it', 'indirizzo' => 'Via Verdi 1', 'codice_fiscale' => 'T4PGIALLI0000001']);
    $gialli->condomini()->syncWithoutDetaching([$s['c']->id]);
    DB::table('anagrafica_immobile')->where('id', $s['righe']['Bianchi'])->update(['data_inizio' => '2026-03-01']);
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $gialli->id, 'immobile_id' => $s['unita']['U2']->id, 'tipologia' => 'proprietario', 'quota' => 100,
        'attivo' => true, 'data_inizio' => '2020-01-01', 'data_fine' => '2026-02-28', 'created_at' => now(), 'updated_at' => now()]);
    $s['persone']['Gialli'] = $gialli;
    $test->travelTo('2026-07-10 10:00:00');
    $s['riga'] = cpcSpesaPersonale($s, 'U2', 30000, '2025-11-15');
    $s['fattura'] = (int) DB::table('righe_fattura')->where('id', $s['riga'])->value('fattura_passiva_id');
    DB::table('fatture_passive')->where('id', $s['fattura'])->update(['is_pregresso' => false]
        + ($dichiarata ? ['data_documento' => '2026-03-15', 'competenza_dal' => '2026-03-01', 'competenza_al' => '2026-12-31'] : []));
    $test->actingAs($test->user)->post(route('admin.gestionale.esercizi.piani-rate.store', [$s['c'], $s['e']]), [
        'tipo' => 'straordinario', 'gestione_id' => $s['g']->id, 'nome' => 'Spese Interno 5', 'metodo_distribuzione' => 'prima_rata', 'numero_rate' => 2,
        'giorno_scadenza' => 15, 'data_prima_scadenza' => $primaScadenza, 'genera_subito' => 1,
        'fatture_config' => [['id' => $s['fattura'], 'importo' => '300,00']],
        'tipo_autorizzazione' => 'delibera', 'motivazione_autorizzazione' => 'Delibera di prova', 'data_delibera_assemblea' => '2026-07-08',
        'accetta_destinatari' => 1, 'nota_destinatari' => 'Il citofono di U2, letto il pannello',
        'scelte_spese' => $dichiarata ? [] : [['riga_fattura_id' => $s['riga'], 'scelta' => 'persona', 'anagrafica_id' => $s['persone']['Bianchi']->id]],
    ])->assertSessionHasNoErrors()->assertRedirect();
    $s['pianoF'] = PianoRate::where('nome', 'Spese Interno 5')->where('condominio_id', $s['c']->id)->firstOrFail();
    if ($emetti) {
        $prima = DB::table('rate')->where('piano_rate_id', $s['pianoF']->id)->where('numero_rata', 1)->value('id');
        $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s['pianoF']]), [
            'rate_ids' => [$prima], 'data_emissione' => '2026-07-10', 'invia_notifiche' => false,
        ])->assertSessionHas('message.type', 'success');
    }

    return $s;
}

/** Il modulo della vendita di U2 da Bianchi a Rossi dal 01/10/2026, con la scelta sulla spesa del citofono (`$spesa`: scelta, importi, nota). */
function t4pVendita(array $s, ?array $spesa = null, array $extra = []): array
{
    return array_merge([
        'tipo' => 'vendita', 'riga_uscente_id' => $s['righe']['Bianchi'], 'anagrafica_entrante_id' => $s['persone']['Rossi']->id, 'decorrenza' => '2026-10-01',
        'quota' => 100, 'tipologia' => 'proprietario', 'copia_autentica' => true, 'copia_autentica_il' => '2026-10-03',
        'estremi_titolo' => 'atto', 'pertinenze' => [], 'ho_letto' => true, 'nota_cancello' => 'Rogito del 01/10, letto il pannello',
    ], $spesa === null ? [] : ['spese_assegnate' => [['riga_fattura_id' => $s['riga']] + $spesa]], $extra);
}

/** Registra il modulo dalla pagina, il 05/10/2026, e restituisce il passaggio. */
function t4pRegistra($test, array $s, array $dati, string $unita = 'U2', string $quando = '2026-10-05 10:00:00'): Subentro
{
    $test->travelTo($quando);
    $test->actingAs($test->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['unita'][$unita]]), $dati)->assertSessionHasNoErrors()->assertRedirect();

    return Subentro::where('immobile_id', $s['unita'][$unita]->id)->latest('id')->firstOrFail();
}

/** Le righe del riparto della spesa del citofono nel piano: «persona importo dal–al». */
function t4pRighe(array $s): array
{
    $nomi = collect($s['persone'])->mapWithKeys(fn ($p, $n) => [$p->id => $n])->all();

    return DB::table('righe_riparto')->where('piano_rate_id', $s['pianoF']->id)->where('tipo', 'ad_personam')->orderBy('competenza_dal')->get(['anagrafica_id', 'importo', 'competenza_dal', 'competenza_al'])
        ->map(fn ($r) => $nomi[(int) $r->anagrafica_id] . ' ' . $r->importo . ' ' . substr((string) $r->competenza_dal, 0, 10) . '–' . substr((string) $r->competenza_al, 0, 10))->all();
}

/** La coppia del passaggio sulla gestione del caso: persona => saldo. */
function t4pCoppia(array $s, Subentro $sub): array
{
    $nomi = collect($s['persone'])->mapWithKeys(fn ($p, $n) => [$p->id => $n])->all();

    return DB::table('saldi')->where('subentro_id', $sub->id)->orderBy('id')->get(['anagrafica_id', 'saldo_iniziale'])
        ->groupBy('anagrafica_id')->mapWithKeys(fn ($g, $aid) => [$nomi[(int) $aid] => (int) $g->sum('saldo_iniziale')])->all();
}

/** «Ricalcola» del piano da fatture, dalla pagina. */
function t4pRicalcola($test, array $s): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$s['c'], $s['e'], $s['pianoF']]), [
        'accetta_destinatari' => 1, 'nota_destinatari' => 'Dopo la vendita, letto il pannello',
    ])->assertSessionHasNoErrors();
}

it('il riquadro del passaggio elenca la spesa data a Bianchi, con «Resta» già scelta e le cifre delle quattro strade', function () {
    $s = t4pScenario($this, true);
    $this->travelTo('2026-10-05 10:00:00');

    $r = $this->actingAs($this->user)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s['c'], $s['unita']['U2']]), t4pVendita($s))->assertOk()->json();

    expect($r['spese_assegnate'])->toHaveCount(1);
    $b = $r['spese_assegnate'][0];
    expect($b['riga_fattura_id'])->toBe($s['riga'])
        ->and($b['descrizione'])->toBe('Citofono')
        ->and($b['uscente'])->toBe('Bianchi')
        ->and($b['entrante'])->toBe('Rossi')
        ->and($b['piano'])->toBe('Spese Interno 5')
        ->and($b['fattura_del'])->toBe('15/11/2025')
        ->and($b['scelta'])->toBe('resta')
        ->and($b['consigliata'])->toBe('resta')
        ->and($b['parte'])->toBe(30000)
        ->and($b['scelte']['resta'])->toMatchArray(['uscente' => 30000, 'entrante' => 0])
        ->and($b['scelte']['giorni'])->toMatchArray(['uscente' => 20980, 'entrante' => 9020, 'giorni_uscente' => 214, 'giorni_entrante' => 92])
        ->and($b['scelte']['passa'])->toMatchArray(['uscente' => 0, 'entrante' => 30000])
        ->and($b['nella_coppia'])->toBe(0)
        ->and($b['frasi'])->toContain('Citofono, € 300,00: resta tutta a Bianchi.')
        // «Resta»: il conguaglio non divide la spesa per giorni, come facevano motore e consuntivo già.
        ->and($r['rate']['conguaglio']['totale_entrante'] ?? 0)->toBe(0);
});

dataset('t4p_scelte_piano_a', [
    'resta tutta a Bianchi' => [['scelta' => 'resta'], 30000, 0, 0, [], 'Bianchi'],
    'per giorni' => [['scelta' => 'giorni'], 20980, 9020, 9020, ['Bianchi' => -9020, 'Rossi' => 9020], 'Bianchi'],
    // La rata 2 scade il 15/09, prima del rogito: resta a Bianchi anche così, e la coppia è tutta la spesa.
    'passa tutta a Rossi' => [['scelta' => 'passa'], 0, 30000, 30000, ['Bianchi' => -30000, 'Rossi' => 30000], 'Bianchi'],
    'due importi a mano' => [['scelta' => 'a_mano', 'importo_uscente' => '250,00', 'importo_entrante' => '50,00'], 25000, 5000, 5000, ['Bianchi' => -5000, 'Rossi' => 5000], 'Bianchi'],
]);

it('piano a giornale: la scelta decide la coppia e la bozza, e il consuntivo non la disfa', function (array $spesa, int $uscente, int $entrante, int $nellaCoppia, array $coppia, string $bozzaA) {
    $s = t4pScenario($this, true);
    $sub = t4pRegistra($this, $s, t4pVendita($s, $spesa));

    $scelta = SceltaSpesaNelPassaggio::where('subentro_id', $sub->id)->firstOrFail();
    expect($scelta->scelta)->toBe($spesa['scelta'])
        ->and($scelta->importo_uscente)->toBe($uscente)
        ->and($scelta->importo_entrante)->toBe($entrante)
        ->and($scelta->importo_nella_coppia)->toBe($nellaCoppia)
        ->and(t4pCoppia($s, $sub))->toBe($coppia)
        ->and(SpeseAssegnateNelPassaggio::perRiga($s['riga']))->toBe(array_filter([$s['persone']['Bianchi']->id => $uscente, $s['persone']['Rossi']->id => $entrante]));
    // La rata 2, in bozza: passa a Rossi solo se la spesa è tutta sua.
    $intestataria = (int) DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $s['pianoF']->id)
        ->where('rate.numero_rata', 2)->where('rate_quote.importo', '>', 0)->value('rate_quote.anagrafica_id');
    expect($intestataria)->toBe((int) $s['persone'][$bozzaA]->id);

    // Il consuntivo per persona: la spesa personale chiesta non è né in A né nelle quote, e la sua parte della coppia nemmeno. Rossi non ha altro
    // nella gestione: il conguaglio è zero, e il saldo è la coppia (fuori dalle rate) più la bozza passata.
    $c = cpcLeggi($this, $s);
    $rossi = cpcDi($c, $s, 'Rossi', 'U2');
    $bianchi = cpcDi($c, $s, 'Bianchi', 'U2');
    expect($rossi === null ? 0 : $rossi['b']['coppie'])->toBe(0)
        ->and($rossi === null ? 0 : $rossi['conguaglio'])->toBe(0)
        ->and($bianchi['b']['coppie'])->toBe(0);
})->with('t4p_scelte_piano_a');

it('passa tutta a Rossi con la rata in bozza che scade dopo il rogito: la bozza passa a Rossi, e la coppia è l\'altra metà', function () {
    $s = t4pScenario($this, true, primaScadenza: '2026-09-15');
    $sub = t4pRegistra($this, $s, t4pVendita($s, ['scelta' => 'passa']));

    expect(SceltaSpesaNelPassaggio::where('subentro_id', $sub->id)->value('importo_nella_coppia'))->toBe(15000)
        ->and(t4pCoppia($s, $sub))->toBe(['Bianchi' => -15000, 'Rossi' => 15000])
        ->and((int) DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $s['pianoF']->id)
            ->where('rate.numero_rata', 2)->where('rate_quote.importo', '>', 0)->value('rate_quote.anagrafica_id'))->toBe((int) $s['persone']['Rossi']->id);
    $rossi = cpcDi(cpcLeggi($this, $s), $s, 'Rossi', 'U2');
    expect($rossi['b']['coppie'])->toBe(0)->and($rossi['conguaglio'])->toBe(0);
});

dataset('t4p_scelte_piano_b', [
    'resta tutta a Bianchi' => [['scelta' => 'resta'], ['Bianchi 30000 2026-03-01–2026-09-30']],
    'per giorni' => [['scelta' => 'giorni'], ['Bianchi 20980 2026-03-01–2026-09-30', 'Rossi 9020 2026-10-01–2026-12-31']],
    'passa tutta a Rossi' => [['scelta' => 'passa'], ['Rossi 30000 2026-10-01–2026-12-31']],
    'due importi a mano' => [['scelta' => 'a_mano', 'importo_uscente' => '250,00', 'importo_entrante' => '50,00'], ['Bianchi 25000 2026-03-01–2026-09-30', 'Rossi 5000 2026-10-01–2026-12-31']],
]);

it('piano in bozza: niente coppia, e «Ricalcola» chiede le cifre della scelta', function (array $spesa, array $righe) {
    $s = t4pScenario($this, false);
    $sub = t4pRegistra($this, $s, t4pVendita($s, $spesa));
    expect(t4pCoppia($s, $sub))->toBe([])
        ->and(SceltaSpesaNelPassaggio::where('subentro_id', $sub->id)->value('importo_nella_coppia'))->toBe(0);

    t4pRicalcola($this, $s);

    expect(t4pRighe($s))->toBe($righe);
})->with('t4p_scelte_piano_b');

it('la spesa con il periodo scritto sulla fattura: il consuntivo per persona non disfa più la coppia del passaggio', function () {
    // Il passaggio divide per giorni la spesa di U2 con la competenza 01/03–31/12/2026: € 90,20 a Rossi. Prima il consuntivo la toglieva dalle quote ma
    // non dalla coppia, e il rendiconto proponeva di restituire a Rossi € 90,20.
    $s = t4pScenario($this, true, dichiarata: true);
    $sub = t4pRegistra($this, $s, t4pVendita($s));
    expect(t4pCoppia($s, $sub))->toBe(['Bianchi' => -9020, 'Rossi' => 9020]);

    $c = cpcLeggi($this, $s);
    $rossi = cpcDi($c, $s, 'Rossi', 'U2');
    expect($rossi['b']['coppie'])->toBe(0)
        ->and($rossi['conguaglio'])->toBe(0)
        ->and($rossi['fuori_dalle_rate'])->toBe(9020)
        ->and($rossi['saldo'])->toBe(9020)
        ->and(cpcDi($c, $s, 'Bianchi', 'U2')['b']['coppie'])->toBe(0);
});

it('due importi a mano: la somma sbagliata e gli importi fuori da zero e dal totale si rifiutano, con le cifre', function (array $spesa, string $frase) {
    $s = t4pScenario($this, true);
    $this->travelTo('2026-10-05 10:00:00');

    $this->actingAs($this->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['unita']['U2']]), t4pVendita($s, $spesa))
        ->assertSessionHasErrors(['spese_assegnate.' . $s['riga'] => $frase]);
    expect(Subentro::count())->toBe(0)->and(SceltaSpesaNelPassaggio::count())->toBe(0);
})->with([
    'la somma non fa € 300,00' => [['scelta' => 'a_mano', 'importo_uscente' => '250,00', 'importo_entrante' => '40,00'],
        'La somma dei due importi della spesa «Citofono» deve fare € 300,00: hai scritto € 250,00 e € 40,00.'],
    'un importo sopra il totale' => [['scelta' => 'a_mano', 'importo_uscente' => '350,00', 'importo_entrante' => '0'],
        'Ognuno dei due importi della spesa «Citofono» va da € 0,00 a € 300,00.'],
    'un importo mancante' => [['scelta' => 'a_mano', 'importo_uscente' => '300,00'],
        'Scrivi i due importi della spesa «Citofono»: a Bianchi e a Rossi.'],
]);

it('un importo negativo non passa la regola del campo', function () {
    $s = t4pScenario($this, true);
    $this->travelTo('2026-10-05 10:00:00');

    $this->actingAs($this->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['unita']['U2']]),
        t4pVendita($s, ['scelta' => 'a_mano', 'importo_uscente' => '-50,00', 'importo_entrante' => '350,00']))
        ->assertSessionHasErrors('spese_assegnate.0.importo_uscente');
});

it('la nota resta nel passaggio e nel registro delle modifiche', function () {
    $s = t4pScenario($this, true);
    $sub = t4pRegistra($this, $s, t4pVendita($s, ['scelta' => 'giorni', 'nota' => 'Nel rogito le parti hanno deciso di dividere le spese dell\'anno per giorni.']));

    expect(SceltaSpesaNelPassaggio::where('subentro_id', $sub->id)->value('nota'))->toBe('Nel rogito le parti hanno deciso di dividere le spese dell\'anno per giorni.')
        ->and($sub->registro['spese_assegnate'][0])->toMatchArray(['scelta' => 'giorni', 'importo_uscente' => 20980, 'importo_entrante' => 9020, 'nella_coppia' => 9020,
            'nota' => 'Nel rogito le parti hanno deciso di dividere le spese dell\'anno per giorni.']);
    $riga = DB::table('registro_modifiche')->where('oggetto_tipo', 'passaggio')->where('oggetto_id', $sub->id)->latest('id')->first();
    expect($riga)->not->toBeNull()
        ->and((string) $riga->riepilogo)->toContain('Citofono, € 300,00: divisa per giorni')
        ->and((string) $riga->perche)->toBe("Citofono: Nel rogito le parti hanno deciso di dividere le spese dell'anno per giorni.\nPerché è stato registrato così: Rogito del 01/10, letto il pannello");
});

it('l\'annullamento del passaggio riporta la spesa a «resta»: motore e consuntivo tornano a Bianchi, la scelta resta col passaggio annullato', function () {
    $s = t4pScenario($this, false);
    $sub = t4pRegistra($this, $s, t4pVendita($s, ['scelta' => 'giorni']));
    expect(SpeseAssegnateNelPassaggio::perRiga($s['riga']))->toBe([$s['persone']['Bianchi']->id => 20980, $s['persone']['Rossi']->id => 9020]);

    $this->actingAs($this->user)->deleteJson(route('admin.gestionale.immobili.passaggi.annulla', [$s['c'], $s['unita']['U2'], $sub]), ['nota_annullamento' => 'Rogito registrato per errore'])
        ->assertRedirect();

    expect((string) DB::table('registro_modifiche')->where('oggetto_tipo', 'passaggio')->where('oggetto_id', $sub->id)->latest('id')->value('riepilogo'))
        ->toContain('Citofono, € 300,00: torna tutta a Bianchi');
    expect(Subentro::conAnnullati()->find($sub->id)->annullato())->toBeTrue()
        ->and(SceltaSpesaNelPassaggio::where('subentro_id', $sub->id)->exists())->toBeTrue()
        ->and(SpeseAssegnateNelPassaggio::perRiga($s['riga']))->toBe([$s['persone']['Bianchi']->id => 30000]);
    t4pRicalcola($this, $s);
    expect(t4pRighe($s))->toBe(['Bianchi 30000 2026-03-01–2026-12-31']);
});

it('il secondo passaggio sulla stessa unità riapre la scelta per la parte di chi ora vende: per giorni 61 e 31 giorni', function () {
    // Bianchi vende a Rossi dal 01/10 «per giorni» (Rossi € 90,20, nella coppia: il piano è a giornale); Rossi vende a Verdi dal 01/12. Il tratto di
    // Rossi è 01/10–31/12 (92 giorni): 61 suoi, 31 di Verdi. 9020 × 31 / 92 = 3039,35 → € 30,39 a Verdi, € 59,81 a Rossi.
    $s = t4pScenario($this, true);
    $primo = t4pRegistra($this, $s, t4pVendita($s, ['scelta' => 'giorni']));
    $rigaRossi = (int) DB::table('anagrafica_immobile')->where('immobile_id', $s['unita']['U2']->id)->where('anagrafica_id', $s['persone']['Rossi']->id)->value('id');
    $dati = [
        'tipo' => 'vendita', 'riga_uscente_id' => $rigaRossi, 'anagrafica_entrante_id' => $s['persone']['Verdi']->id, 'decorrenza' => '2026-12-01',
        'quota' => 100, 'tipologia' => 'proprietario', 'copia_autentica' => true, 'copia_autentica_il' => '2026-12-03',
        'estremi_titolo' => 'atto', 'pertinenze' => [], 'ho_letto' => true, 'nota_cancello' => 'Rogito del 01/12, letto il pannello',
    ];
    $this->travelTo('2026-12-05 10:00:00');
    $b = $this->actingAs($this->user)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s['c'], $s['unita']['U2']]), $dati)->assertOk()->json('spese_assegnate.0');
    expect($b['uscente'])->toBe('Rossi')->and($b['entrante'])->toBe('Verdi')->and($b['parte'])->toBe(9020)
        ->and($b['scelte']['giorni'])->toMatchArray(['uscente' => 5981, 'entrante' => 3039, 'giorni_uscente' => 61, 'giorni_entrante' => 31]);

    $secondo = t4pRegistra($this, $s, $dati + ['spese_assegnate' => [['riga_fattura_id' => $s['riga'], 'scelta' => 'giorni']]], quando: '2026-12-05 10:00:00');

    expect(t4pCoppia($s, $primo))->toBe(['Bianchi' => -9020, 'Rossi' => 9020])
        ->and(t4pCoppia($s, $secondo))->toBe(['Rossi' => -3039, 'Verdi' => 3039])
        ->and(SpeseAssegnateNelPassaggio::perRiga($s['riga']))->toBe([$s['persone']['Bianchi']->id => 20980, $s['persone']['Rossi']->id => 5981, $s['persone']['Verdi']->id => 3039]);
});

it('la costituzione dell\'usufrutto offre la scelta con «Resta» già scelta; la riserva lo dice sotto le scelte', function () {
    $s = t4pScenario($this, true);
    $this->travelTo('2026-10-05 10:00:00');
    $costituzione = t4pVendita($s, null, ['tipo' => 'usufrutto', 'sottotipo' => 'costituzione', 'ordinaria_dopo_atto' => 'usufruttuario', 'tipologia' => 'usufruttuario',
        'copia_autentica' => false]);

    $b = $this->actingAs($this->user)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s['c'], $s['unita']['U2']]), $costituzione)->assertOk()->json('spese_assegnate.0');
    expect($b['uscente'])->toBe('Bianchi')->and($b['entrante'])->toBe('Rossi')->and($b['scelta'])->toBe('resta')->and($b['riserva'])->toBeFalse();

    $riserva = t4pVendita($s, null, ['sottotipo' => 'riserva_usufrutto', 'ordinaria_dopo_atto' => 'usufruttuario', 'tipologia' => 'nuda_proprietario']);
    $b = $this->actingAs($this->user)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s['c'], $s['unita']['U2']]), $riserva)->assertOk()->json('spese_assegnate.0');
    expect($b['uscente'])->toBe('Bianchi')->and($b['entrante'])->toBe('Rossi')->and($b['riserva'])->toBeTrue();
});

it('con la costituzione e con la riserva d\'usufrutto la scelta «per giorni» scrive la sua coppia, anche dove l\'ordinaria resta per legge a chi vende', function (array $atto) {
    $s = t4pScenario($this, true);
    $sub = t4pRegistra($this, $s, t4pVendita($s, ['scelta' => 'giorni'], $atto));

    expect(t4pCoppia($s, $sub))->toBe(['Bianchi' => -9020, 'Rossi' => 9020])
        ->and(SpeseAssegnateNelPassaggio::perRiga($s['riga']))->toBe([$s['persone']['Bianchi']->id => 20980, $s['persone']['Rossi']->id => 9020]);
    $rossi = cpcDi(cpcLeggi($this, $s), $s, 'Rossi', 'U2');
    expect($rossi['b']['coppie'])->toBe(0)->and($rossi['conguaglio'])->toBe(0);
})->with([
    'costituzione' => [['tipo' => 'usufrutto', 'sottotipo' => 'costituzione', 'ordinaria_dopo_atto' => 'usufruttuario', 'tipologia' => 'usufruttuario', 'copia_autentica' => false]],
    'riserva' => [['sottotipo' => 'riserva_usufrutto', 'ordinaria_dopo_atto' => 'usufruttuario', 'tipologia' => 'nuda_proprietario']],
]);

it('nella successione la scelta non c\'è: la spesa resta al defunto, e un valore mandato a mano si rifiuta', function () {
    $s = t4pScenario($this, true);
    $this->travelTo('2026-10-05 10:00:00');
    $successione = ['tipo' => 'successione', 'riga_uscente_id' => $s['righe']['Bianchi'], 'decorrenza' => '2026-10-01', 'quota' => 100, 'tipologia' => 'proprietario',
        'eredi' => [['anagrafica_id' => $s['persone']['Rossi']->id, 'quota' => 100]], 'arretrato' => 'eredi', 'erede_di_riferimento' => $s['persone']['Rossi']->id,
        'copia_autentica' => false, 'estremi_titolo' => 'dichiarazione di successione', 'pertinenze' => [], 'ho_letto' => true, 'nota_cancello' => 'Dichiarazione di successione letta'];

    $r = $this->actingAs($this->user)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s['c'], $s['unita']['U2']]), $successione)->assertOk()->json();
    expect($r['spese_assegnate'])->toBe([]);
    $this->actingAs($this->user)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s['c'], $s['unita']['U2']]),
        $successione + ['spese_assegnate' => [['riga_fattura_id' => $s['riga'], 'scelta' => 'passa']]])->assertStatus(422)->assertJsonValidationErrors('spese_assegnate');
});

it('niente riquadro per un periodo finito prima dell\'atto, né in un esercizio chiuso', function () {
    $s = t4pScenario($this, true);
    $servizio = app(SpeseAssegnateNelPassaggio::class);
    $u2 = [(int) $s['unita']['U2']->id];
    $bianchi = (int) $s['persone']['Bianchi']->id;

    expect($servizio->elenco($bianchi, $u2, \Carbon\CarbonImmutable::parse('2026-10-01'), 'vendita', null, (int) $s['persone']['Rossi']->id, 'Rossi'))->toHaveCount(1)
        // Il piano è del 2026: una vendita del 15/02/2027 non riapre la spesa, resta com'è.
        ->and($servizio->elenco($bianchi, $u2, \Carbon\CarbonImmutable::parse('2027-02-15'), 'vendita', null, (int) $s['persone']['Rossi']->id, 'Rossi'))->toBe([]);

    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'bloccato']);
    expect($servizio->elenco($bianchi, $u2, \Carbon\CarbonImmutable::parse('2026-10-01'), 'vendita', null, (int) $s['persone']['Rossi']->id, 'Rossi'))->toBe([]);
});

it('la modifica della fattura che lascia la riga com\'era riporta la scelta del passaggio sulla riga nuova', function () {
    $s = t4pScenario($this, false);
    $sub = t4pRegistra($this, $s, t4pVendita($s, ['scelta' => 'giorni', 'nota' => 'Accordo nel rogito']));
    DB::table('piani_rate')->where('id', $s['pianoF']->id)->update(['stato' => 'bozza']);
    $f = \App\Models\Gestionale\FatturaPassiva::findOrFail($s['fattura']);

    app(\App\Services\Gestionale\FatturaPassivaService::class)->aggiornaFattura($f, [
        'gestione_id' => $s['g']->id, 'numero_documento' => $f->numero_documento, 'data_documento' => '2025-11-15', 'data_scadenza' => '2025-11-15',
        'modalita_pagamento' => 'bonifico', 'applica_ritenuta' => false, 'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => null],
        'righe' => [['descrizione' => 'Citofono, scritto meglio', 'importo_imponibile' => '300', 'aliquota_iva' => 0, 'conto_id' => null,
            'immobile_id' => $s['unita']['U2']->id, 'is_sopravvenienza' => false]],
    ]);

    $nuova = (int) DB::table('righe_fattura')->where('fattura_passiva_id', $s['fattura'])->value('id');
    expect($nuova)->not->toBe($s['riga']);
    $scelta = SceltaSpesaNelPassaggio::where('riga_fattura_id', $nuova)->first();
    expect($scelta?->scelta)->toBe('giorni')
        ->and((int) $scelta->subentro_id)->toBe((int) $sub->id)
        ->and($scelta->nota)->toBe('Accordo nel rogito')
        ->and(SpeseAssegnateNelPassaggio::perRiga($nuova))->toBe([$s['persone']['Bianchi']->id => 20980, $s['persone']['Rossi']->id => 9020]);

    // Con l'importo cambiato la riga non combacia: la scelta del carrello va via, e con lei quella del passaggio.
    $f = $f->fresh();
    app(\App\Services\Gestionale\FatturaPassivaService::class)->aggiornaFattura($f, [
        'gestione_id' => $s['g']->id, 'numero_documento' => $f->numero_documento, 'data_documento' => '2025-11-15', 'data_scadenza' => '2025-11-15',
        'modalita_pagamento' => 'bonifico', 'applica_ritenuta' => false, 'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => null],
        'righe' => [['descrizione' => 'Citofono', 'importo_imponibile' => '320', 'aliquota_iva' => 0, 'conto_id' => null,
            'immobile_id' => $s['unita']['U2']->id, 'is_sopravvenienza' => false]],
    ]);
    expect(SceltaSpesaNelPassaggio::count())->toBe(0);
});
