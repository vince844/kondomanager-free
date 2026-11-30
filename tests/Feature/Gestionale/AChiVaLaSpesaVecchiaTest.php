<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «A chi va» la spesa di una sola unità senza periodo, con la data fuori dal periodo del piano da fatture.
 *
 * Via Verdi (lo scenario del consuntivo per persona): U2 è di Bianchi fino al 30/06/2026, di Rossi dal 01/07 (il passaggio registrato). La fattura del
 * fabbro di € 300,00 del 15/11/2025 sulla sola U2, senza periodo, nel piano da fatture della gestione ordinaria del 2026 (01/01–31/12/2026, 365 giorni).
 * Le cifre rifatte a mano dalla regola:
 *
 * - sui giorni del piano (la scelta già proposta): Bianchi 181 giorni (01/01–30/06), € 300,00 × 181/365 = € 148,767; Rossi 184 giorni, € 151,233;
 *   ai resti maggiori € 148,77 e € 151,23;
 * - a chi era titolare il giorno della fattura (15/11/2025): Bianchi € 300,00;
 * - a chi indica l'amministratore: Rossi € 300,00.
 *
 * La fattura di dopo la fine del periodo (20/01/2027, € 200,00, registrata nel 2026): sui giorni del piano € 200,00 × 181/365 = € 99,178 a Bianchi e
 * € 100,822 a Rossi, cioè € 99,18 e € 100,82; il giorno della fattura dà € 200,00 a Rossi (titolare il 20/01/2027); il consuntivo del 2026 la conta.
 *
 * Che cosa non copre: MySQL (la suite gira su SQLite); la pagina (la prova vitest del carrello).
 */

use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\SceltaSpesaSenzaPeriodo;
use App\Models\User;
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

/** Via Verdi con il passaggio di U2 dal 01/07/2026 e una fattura su un'unità; restituisce lo scenario con `riga` e `fattura`. */
function t4a5Scenario($test, string $data = '2025-11-15', int $importo = 30000, string $unita = 'U2', ?string $periodo = null): array
{
    $s = cpcViaVerdi($test);
    cpcPassaggio($test, $s);
    $test->travelTo('2026-07-10 10:00:00');
    $s['riga'] = cpcSpesaPersonale($s, $unita, $importo, $data, null, $periodo);
    $s['fattura'] = (int) DB::table('righe_fattura')->where('id', $s['riga'])->value('fattura_passiva_id');
    $s['importo'] = $importo;
    DB::table('fatture_passive')->where('id', $s['fattura'])->update(['is_pregresso' => false]);

    return $s;
}

/** Il carrello della gestione, per fattura. */
function t4a5Carrello($test, array $s): \Illuminate\Support\Collection
{
    return collect($test->actingAs($test->user)->getJson(route('admin.gestionale.fetch-fatture-straordinarie', $s['c']->id)
        . '?esercizio_id=' . $s['e']->id . '&gestione_id=' . $s['g']->id)->assertOk()->json())->keyBy('id');
}

/** Crea il piano da fatture dalla pagina, con le scelte date, e lo genera. */
function t4a5Crea($test, array $s, array $scelte = [], string $nome = 'Spese del fabbro'): PianoRate
{
    $test->actingAs($test->user)->post(route('admin.gestionale.esercizi.piani-rate.store', [$s['c'], $s['e']]), [
        'tipo' => 'straordinario', 'gestione_id' => $s['g']->id, 'nome' => $nome, 'metodo_distribuzione' => 'prima_rata', 'numero_rate' => 2,
        'giorno_scadenza' => 15, 'data_prima_scadenza' => '2026-08-15', 'genera_subito' => 1,
        'fatture_config' => [['id' => $s['fattura'], 'importo' => number_format($s['importo'] / 100, 2, ',', '.')]],
        'tipo_autorizzazione' => 'delibera', 'motivazione_autorizzazione' => 'Delibera di prova', 'data_delibera_assemblea' => '2026-07-08',
        'accetta_destinatari' => 1, 'nota_destinatari' => 'Il fabbro di U2, letto il pannello',
        'scelte_spese' => $scelte,
    ])->assertSessionHasNoErrors()->assertRedirect();

    return PianoRate::where('nome', $nome)->where('condominio_id', $s['c']->id)->firstOrFail();
}

/** Quanto un piano chiede a ognuno: [nome => centesimi], dalle righe del riparto. */
function t4a5Chiesto(array $s, PianoRate $piano): array
{
    $nomi = collect($s['persone'])->mapWithKeys(fn ($p, $nome) => [$p->id => $nome])->all();
    $esito = [];
    foreach (DB::table('righe_riparto')->where('piano_rate_id', $piano->id)->where('tipo', 'ad_personam')->get(['anagrafica_id', 'importo']) as $r) {
        $esito[$nomi[(int) $r->anagrafica_id]] = ($esito[$nomi[(int) $r->anagrafica_id]] ?? 0) + (int) $r->importo;
    }
    ksort($esito);

    return $esito;
}

/** Le cifre di una strada del menu: [nome => euro]. */
function t4a5Cifre(array $menu, string $scelta): array
{
    $esito = [];
    foreach ($menu['divisioni'][$scelta] as $d) {
        $esito[$d['nome']] = (float) $d['importo'];
    }
    ksort($esito);

    return $esito;
}

it('il carrello porta il menu «a chi va» con le cifre per persona delle tre strade, «sui giorni del piano» già scelto', function () {
    $s = t4a5Scenario($this);
    $menu = t4a5Carrello($this, $s)[$s['fattura']]['a_chi_va'];

    expect($menu)->toHaveCount(1);
    $m = $menu[0];
    expect($m['riga_fattura_id'])->toBe($s['riga'])
        ->and($m['scelta'])->toBe('giorni_del_piano')
        ->and($m['quando'])->toBe('prima')
        ->and($m['giorno'])->toBe('15/11/2025')
        ->and(t4a5Cifre($m, 'giorni_del_piano'))->toBe(['Bianchi' => 148.77, 'Rossi' => 151.23])
        ->and(t4a5Cifre($m, 'giorno_della_fattura'))->toBe(['Bianchi' => 300.0])
        ->and(array_column($m['persone'], 'nome'))->toBe(['Bianchi', 'Rossi'])
        ->and($m['passaggio'])->toBe('l\'unità è passata da Bianchi a Rossi il 01/07/2026')
        ->and($m['divisioni']['giorni_del_piano'][0]['perche'])->toBe('181 giorni su 365, dal 01/01 al 30/06/2026');
});

it('nessun menu sulla fattura dentro il periodo, su quella con il periodo scritto, e sull\'unità senza un passaggio di mezzo', function () {
    $s = t4a5Scenario($this);
    $dentro = cpcSpesaPersonale($s, 'U2', 12000, '2026-03-10');
    $conPeriodo = cpcSpesaPersonale($s, 'U2', 5000, '2025-12-01', null, '2025-12-01');
    $senzaPassaggio = cpcSpesaPersonale($s, 'U1', 8000, '2025-11-15');
    $id = fn (int $riga) => (int) DB::table('righe_fattura')->where('id', $riga)->value('fattura_passiva_id');
    DB::table('fatture_passive')->whereIn('id', [$id($dentro), $id($conPeriodo), $id($senzaPassaggio)])->update(['is_pregresso' => false]);

    $carrello = t4a5Carrello($this, $s);

    expect($carrello[$id($dentro)]['a_chi_va'])->toBe([])
        ->and($carrello[$id($conPeriodo)]['a_chi_va'])->toBe([])
        ->and($carrello[$id($senzaPassaggio)]['a_chi_va'])->toBe([])
        ->and($carrello[$s['fattura']]['a_chi_va'])->toHaveCount(1);
});

it('una pregressa non ha righe per unità: non ha il menu, la sua spesa sta sulle tabelle', function () {
    $s = t4a5Scenario($this);
    DB::table('fatture_passive')->where('id', $s['fattura'])->update(['is_pregresso' => true]);

    $carrello = t4a5Carrello($this, $s);

    expect($carrello->has($s['fattura']) ? $carrello[$s['fattura']]['a_chi_va'] : [])->toBe([]);
});

it('con la scelta già proposta il piano chiede le cifre di prima, e la scelta resta scritta', function () {
    $s = t4a5Scenario($this);
    $piano = t4a5Crea($this, $s);

    expect(t4a5Chiesto($s, $piano))->toBe(['Bianchi' => 14877, 'Rossi' => 15123]);
    $scelta = SceltaSpesaSenzaPeriodo::where('riga_fattura_id', $s['riga'])->firstOrFail();
    expect($scelta->scelta)->toBe('giorni_del_piano')
        ->and((int) $scelta->piano_rate_id)->toBe((int) $piano->id)
        ->and((int) $scelta->user_id)->toBe((int) $this->user->id);
});

it('«a chi era titolare il giorno della fattura»: il piano chiede € 300,00 a Bianchi, come il consuntivo per persona, e il registro lo dice', function () {
    $s = t4a5Scenario($this);
    $piano = t4a5Crea($this, $s, [['riga_fattura_id' => $s['riga'], 'scelta' => 'giorno_della_fattura']]);

    expect(t4a5Chiesto($s, $piano))->toBe(['Bianchi' => 30000]);
    // La catena: le rate chiedono a Bianchi € 300,00, a Rossi niente.
    $rate = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $piano->id)
        ->groupBy('rate_quote.anagrafica_id')->selectRaw('rate_quote.anagrafica_id, SUM(rate_quote.importo) as totale')->pluck('totale', 'anagrafica_id')->map(fn ($v) => (int) $v)->all();
    expect($rate)->toBe([$s['persone']['Bianchi']->id => 30000]);
    // Nel registro delle modifiche del piano il campo «A chi va la spesa».
    $registro = DB::table('registro_modifiche')->where('oggetto_tipo', 'piano_rate')->where('oggetto_id', $piano->id)->pluck('campi')
        ->map(fn ($c) => collect(json_decode((string) $c, true) ?? [])->firstWhere('chiave', 'a_chi_va'))->filter()->first();
    expect($registro['etichetta'] ?? null)->toBe('A chi va la spesa')
        ->and($registro['dopo'] ?? '')->toBe('U2, fattura del 15/11/2025: a chi era titolare il giorno della fattura');

    // Il consuntivo per persona: la spesa è chiesta nel piano, e senza piano la stessa scelta la dà a Bianchi.
    $c = cpcLeggi($this, $s);
    expect(cpcDi($c, $s, 'Rossi', 'U2')['personali']['non_chieste'] ?? 0)->toBe(0);
    DB::table('piano_rate_fatture')->where('piano_rate_id', $piano->id)->delete();
    DB::table('righe_riparto')->where('piano_rate_id', $piano->id)->delete();
    $c = cpcLeggi($this, $s);
    expect(cpcDi($c, $s, 'Bianchi', 'U2')['personali']['non_chieste'] ?? 0)->toBe(30000)
        ->and(cpcDi($c, $s, 'Rossi', 'U2')['personali']['non_chieste'] ?? 0)->toBe(0);
});

it('«chi indico io» = Rossi: Rossi € 300,00 nel piano e nel consuntivo; «Ricalcola» dà lo stesso', function () {
    $s = t4a5Scenario($this);
    $piano = t4a5Crea($this, $s, [['riga_fattura_id' => $s['riga'], 'scelta' => 'persona', 'anagrafica_id' => $s['persone']['Rossi']->id]]);

    expect(t4a5Chiesto($s, $piano))->toBe(['Rossi' => 30000]);

    $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$s['c'], $s['e'], $piano]), [
        'accetta_destinatari' => 1, 'nota_destinatari' => 'Il fabbro di U2, letto il pannello',
    ])->assertSessionHasNoErrors();
    expect(t4a5Chiesto($s, $piano->fresh()))->toBe(['Rossi' => 30000]);

    DB::table('piano_rate_fatture')->where('piano_rate_id', $piano->id)->delete();
    DB::table('righe_riparto')->where('piano_rate_id', $piano->id)->delete();
    $c = cpcLeggi($this, $s);
    expect(cpcDi($c, $s, 'Rossi', 'U2')['personali']['non_chieste'] ?? 0)->toBe(30000)
        ->and(cpcDi($c, $s, 'Bianchi', 'U2')['personali']['non_chieste'] ?? 0)->toBe(0);
});

it('«chi indico io» con una persona che non è stata titolare dell\'unità nel tratto si rifiuta con la frase', function () {
    $s = t4a5Scenario($this);
    $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.piani-rate.store', [$s['c'], $s['e']]), [
        'tipo' => 'straordinario', 'gestione_id' => $s['g']->id, 'nome' => 'Spese del fabbro', 'metodo_distribuzione' => 'prima_rata', 'numero_rate' => 2,
        'giorno_scadenza' => 15, 'data_prima_scadenza' => '2026-08-15', 'genera_subito' => 1,
        'fatture_config' => [['id' => $s['fattura'], 'importo' => '300,00']],
        'tipo_autorizzazione' => 'delibera', 'motivazione_autorizzazione' => 'Delibera di prova', 'data_delibera_assemblea' => '2026-07-08',
        'scelte_spese' => [['riga_fattura_id' => $s['riga'], 'scelta' => 'persona', 'anagrafica_id' => $s['persone']['Neri']->id]],
    ])->assertSessionHasErrors('scelte_spese.' . $s['riga']);

    expect(PianoRate::where('nome', 'Spese del fabbro')->exists())->toBeFalse()
        ->and(SceltaSpesaSenzaPeriodo::count())->toBe(0);
});

it('la persona indicata non è più titolare (la sua riga tolta): «Ricalcola» si ferma con la frase, e i piani che cambiano lo dicono', function () {
    $s = t4a5Scenario($this);
    $piano = t4a5Crea($this, $s, [['riga_fattura_id' => $s['riga'], 'scelta' => 'persona', 'anagrafica_id' => $s['persone']['Rossi']->id]]);
    // Come dopo l'annullamento del passaggio: Rossi non ha più una riga sull'unità, e Bianchi torna titolare.
    DB::table('anagrafica_immobile')->where('immobile_id', $s['unita']['U2']->id)->where('anagrafica_id', $s['persone']['Rossi']->id)->update(['attivo' => false]);
    DB::table('anagrafica_immobile')->where('id', $s['righe']['Bianchi'])->update(['data_fine' => null]);

    $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$s['c'], $s['e'], $piano]), [
        'accetta_destinatari' => 1, 'nota_destinatari' => 'Il fabbro di U2, letto il pannello',
    ]);
    expect(session('message')['message'] ?? '')->toContain('non risulta più titolare dell\'unità')
        ->and(session('message')['message'] ?? '')->toContain('Per scegliere di nuovo a chi va, elimina il piano in bozza e ricrealo dal carrello (se ha rate emesse, prima annulla le emissioni).')
        ->and(session('message')['message'] ?? '')->not->toContain('Scegli di nuovo a chi va nel carrello del piano')
        ->and(t4a5Chiesto($s, $piano->fresh()))->toBe(['Rossi' => 30000]);

    $cambiano = app(\App\Services\Gestionale\PianiCheCambiano::class)->perUnita($s['unita']['U2']);
    $suo = collect($cambiano)->firstWhere('piano_rate_id', $piano->id);
    expect($suo)->not->toBeNull()
        ->and($suo['fermo'] ?? '')->toContain('non risulta più titolare dell\'unità');
});

/**
 * Modifica la fattura del caso dal servizio, con la riga su U2 di `$euro` e la descrizione data, dopo aver riportato il piano in bozza; `$altro` sono
 * i campi in più della testata.
 */
function t4a5ModificaLaFattura(array $s, PianoRate $piano, string $euro, string $descrizione, array $altro = []): void
{
    DB::table('piani_rate')->where('id', $piano->id)->update(['stato' => 'bozza']);
    $f = \App\Models\Gestionale\FatturaPassiva::findOrFail($s['fattura']);
    app(\App\Services\Gestionale\FatturaPassivaService::class)->aggiornaFattura($f, array_replace([
        'gestione_id' => $s['g']->id, 'numero_documento' => $f->numero_documento, 'data_documento' => '2025-11-15', 'data_scadenza' => '2025-11-15',
        'modalita_pagamento' => 'bonifico', 'applica_ritenuta' => false,
        'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => null],
        'righe' => [['descrizione' => $descrizione, 'importo_imponibile' => $euro, 'aliquota_iva' => 0, 'conto_id' => null,
            'immobile_id' => $s['unita']['U2']->id, 'is_sopravvenienza' => false]],
    ], $altro));
}

it('la modifica della fattura che lascia la riga com\'era (unità, voce, importo) tiene la scelta «a chi va» sulla riga nuova', function () {
    $s = t4a5Scenario($this);
    $piano = t4a5Crea($this, $s, [['riga_fattura_id' => $s['riga'], 'scelta' => 'persona', 'anagrafica_id' => $s['persone']['Rossi']->id]]);
    $righePrimaDelRegistro = DB::table('registro_modifiche')->where('oggetto_tipo', 'piano_rate')->where('oggetto_id', $piano->id)->count();

    t4a5ModificaLaFattura($s, $piano, '300', 'Citofono, scritto meglio');

    $nuova = (int) DB::table('righe_fattura')->where('fattura_passiva_id', $s['fattura'])->value('id');
    expect($nuova)->not->toBe($s['riga']);
    $scelta = SceltaSpesaSenzaPeriodo::where('riga_fattura_id', $nuova)->first();
    expect($scelta?->scelta)->toBe('persona')
        ->and((int) $scelta->anagrafica_id)->toBe((int) $s['persone']['Rossi']->id)
        ->and((int) $scelta->piano_rate_id)->toBe((int) $piano->id)
        ->and(SceltaSpesaSenzaPeriodo::count())->toBe(1)
        // Nessuna riga nel registro del piano: la scelta non è cambiata.
        ->and(DB::table('registro_modifiche')->where('oggetto_tipo', 'piano_rate')->where('oggetto_id', $piano->id)->count())->toBe($righePrimaDelRegistro);

    // «Ricalcola» dà ancora € 300,00 a Rossi, non i giorni del piano (Bianchi € 148,77, Rossi € 151,23).
    $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$s['c'], $s['e'], $piano]), [
        'accetta_destinatari' => 1, 'nota_destinatari' => 'Il fabbro di U2, letto il pannello',
    ])->assertSessionHasNoErrors();
    expect(t4a5Chiesto($s, $piano->fresh()))->toBe(['Rossi' => 30000]);
});

it('la modifica della fattura che cambia la riga (l\'importo) toglie la scelta e lo scrive nel registro del piano', function () {
    $s = t4a5Scenario($this);
    $piano = t4a5Crea($this, $s, [['riga_fattura_id' => $s['riga'], 'scelta' => 'persona', 'anagrafica_id' => $s['persone']['Rossi']->id]]);

    t4a5ModificaLaFattura($s, $piano, '250', 'Citofono');

    expect(SceltaSpesaSenzaPeriodo::count())->toBe(0);
    $campo = DB::table('registro_modifiche')->where('oggetto_tipo', 'piano_rate')->where('oggetto_id', $piano->id)->orderByDesc('id')->pluck('campi')
        ->map(fn ($c) => collect(json_decode((string) $c, true) ?? [])->firstWhere('chiave', 'a_chi_va'))->filter()->first();
    expect($campo['prima'] ?? '')->toBe('U2, fattura del 15/11/2025: a Rossi')
        ->and($campo['dopo'] ?? '')->toBe('U2, fattura del 15/11/2025: tolta con la modifica della fattura (la riga è cambiata), di nuovo sui giorni del piano');
});

it('la modifica che scrive il periodo di competenza sulla fattura toglie la scelta, lo scrive nel registro, e il conguaglio non la dice più data dall\'amministratore', function () {
    // «Chi indico io» = Bianchi; poi la fattura riceve la competenza 01/01–30/06/2026 con la stessa riga (U2, € 300,00). Vale il periodo della fattura:
    // tutto prima del passaggio del 01/07, € 300,00 a Bianchi, e la ragione è quella della fattura, non la scelta del carrello.
    $s = t4a5Scenario($this);
    $piano = t4a5Crea($this, $s, [['riga_fattura_id' => $s['riga'], 'scelta' => 'persona', 'anagrafica_id' => $s['persone']['Bianchi']->id]]);

    t4a5ModificaLaFattura($s, $piano, '300', 'Citofono', ['competenza_dal' => '2026-01-01', 'competenza_al' => '2026-06-30']);

    expect(SceltaSpesaSenzaPeriodo::count())->toBe(0);
    $campo = DB::table('registro_modifiche')->where('oggetto_tipo', 'piano_rate')->where('oggetto_id', $piano->id)->orderByDesc('id')->pluck('campi')
        ->map(fn ($c) => collect(json_decode((string) $c, true) ?? [])->firstWhere('chiave', 'a_chi_va'))->filter()->first();
    expect($campo['prima'] ?? '')->toBe('U2, fattura del 15/11/2025: a Bianchi')
        ->and($campo['dopo'] ?? '')->toBe('U2, fattura del 15/11/2025: tolta con la modifica della fattura (ora ha il periodo di competenza), vale quel periodo');

    $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$s['c'], $s['e'], $piano]), [
        'accetta_destinatari' => 1, 'nota_destinatari' => 'Il fabbro di U2, letto il pannello',
    ])->assertSessionHasNoErrors();
    expect(t4a5Chiesto($s, $piano->fresh()))->toBe(['Bianchi' => 30000]);

    DB::table('piani_rate')->where('id', $piano->id)->update(['stato' => 'approvato']);
    $prima = DB::table('rate')->where('piano_rate_id', $piano->id)->where('numero_rata', 1)->value('id');
    $this->actingAs($this->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $piano]), [
        'rate_ids' => [$prima], 'data_emissione' => '2026-07-10', 'invia_notifiche' => false,
    ])->assertSessionHas('message.type', 'success');

    $esito = app(\App\Services\Subentro\ConguaglioPassaggio::class)->calcola($s['persone']['Bianchi'], $s['persone']['Rossi'], [$s['unita']['U2']->id],
        \Carbon\CarbonImmutable::parse('2026-07-01'), riassegnaBozze: true);

    expect((int) $esito['totale_entrante'])->toBe(0)
        ->and(implode("\n", $esito['frasi']))->toContain('competenza dichiarata')
        ->and(implode("\n", $esito['frasi']))->not->toContain('dall\'amministratore');
});

it('la modifica che porta la data della fattura dentro il periodo del piano toglie la scelta, lo scrive nel registro, e il conguaglio non la dice più data dall\'amministratore', function () {
    // «Chi indico io» = Rossi per la fattura del 15/11/2025; poi la data diventa il 15/03/2026, dentro il periodo del piano: il motore guarda il giorno
    // della fattura (titolare Bianchi, € 300,00) e la scelta non conta più, quindi non resta scritta e nessuna frase la nomina.
    $s = t4a5Scenario($this);
    $piano = t4a5Crea($this, $s, [['riga_fattura_id' => $s['riga'], 'scelta' => 'persona', 'anagrafica_id' => $s['persone']['Rossi']->id]]);

    t4a5ModificaLaFattura($s, $piano, '300', 'Citofono', ['data_documento' => '2026-03-15', 'data_scadenza' => '2026-03-15']);

    expect(SceltaSpesaSenzaPeriodo::count())->toBe(0);
    $campo = DB::table('registro_modifiche')->where('oggetto_tipo', 'piano_rate')->where('oggetto_id', $piano->id)->orderByDesc('id')->pluck('campi')
        ->map(fn ($c) => collect(json_decode((string) $c, true) ?? [])->firstWhere('chiave', 'a_chi_va'))->filter()->first();
    expect($campo['prima'] ?? '')->toBe('U2, fattura del 15/11/2025: a Rossi')
        ->and($campo['dopo'] ?? '')->toBe('U2, fattura del 15/11/2025: tolta con la modifica della fattura (ora la data è dentro il periodo del piano), vale il giorno della fattura');

    $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$s['c'], $s['e'], $piano]), [
        'accetta_destinatari' => 1, 'nota_destinatari' => 'Il fabbro di U2, letto il pannello',
    ])->assertSessionHasNoErrors();
    expect(t4a5Chiesto($s, $piano->fresh()))->toBe(['Bianchi' => 30000]);

    DB::table('piani_rate')->where('id', $piano->id)->update(['stato' => 'approvato']);
    $prima = DB::table('rate')->where('piano_rate_id', $piano->id)->where('numero_rata', 1)->value('id');
    $this->actingAs($this->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $piano]), [
        'rate_ids' => [$prima], 'data_emissione' => '2026-07-10', 'invia_notifiche' => false,
    ])->assertSessionHas('message.type', 'success');

    $esito = app(\App\Services\Subentro\ConguaglioPassaggio::class)->calcola($s['persone']['Bianchi'], $s['persone']['Rossi'], [$s['unita']['U2']->id],
        \Carbon\CarbonImmutable::parse('2026-07-01'), riassegnaBozze: true);

    expect(implode("\n", $esito['frasi']))->not->toContain('dall\'amministratore');
});

it('la persona indicata non è più titolare: il consuntivo per persona fa come il motore, sui giorni del periodo, e non le addebita la spesa', function () {
    $s = t4a5Scenario($this);
    $piano = t4a5Crea($this, $s, [['riga_fattura_id' => $s['riga'], 'scelta' => 'persona', 'anagrafica_id' => $s['persone']['Rossi']->id]]);
    // Il passaggio annullato: Rossi non ha più la riga su U2, Bianchi torna titolare per tutto il 2026. Sui giorni del periodo la spesa è tutta
    // di Bianchi (365 giorni su 365): € 300,00 a Bianchi, niente a Rossi, che non è più condòmino di U2.
    DB::table('anagrafica_immobile')->where('immobile_id', $s['unita']['U2']->id)->where('anagrafica_id', $s['persone']['Rossi']->id)->update(['attivo' => false]);
    DB::table('anagrafica_immobile')->where('id', $s['righe']['Bianchi'])->update(['data_fine' => null]);
    DB::table('piano_rate_fatture')->where('piano_rate_id', $piano->id)->delete();
    DB::table('righe_riparto')->where('piano_rate_id', $piano->id)->delete();

    $c = cpcLeggi($this, $s);

    expect(cpcDi($c, $s, 'Rossi', 'U2')['personali']['non_chieste'] ?? 0)->toBe(0)
        ->and(cpcDi($c, $s, 'Bianchi', 'U2')['personali']['non_chieste'] ?? 0)->toBe(30000);
});

it('il riquadro del periodo che lascia fuori un titolare dice chi paga e quanto: con «giorno della fattura» Bianchi € 300,00; «chi indico io» non lo apre', function () {
    $crea = function (array $s, array $riga, string $nome) {
        // Senza la presa d'atto: se il periodo cambia chi paga, la generazione si ferma e mostra il riquadro.
        $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.piani-rate.store', [$s['c'], $s['e']]), [
            'tipo' => 'straordinario', 'gestione_id' => $s['g']->id, 'nome' => $nome, 'metodo_distribuzione' => 'prima_rata', 'numero_rate' => 2,
            'giorno_scadenza' => 15, 'data_prima_scadenza' => '2026-08-15', 'genera_subito' => 1,
            'fatture_config' => [['id' => $s['fattura'], 'importo' => '300,00']],
            'tipo_autorizzazione' => 'delibera', 'motivazione_autorizzazione' => 'Delibera di prova', 'data_delibera_assemblea' => '2026-07-08',
            'scelte_spese' => [$riga],
        ]);

        return collect(session('destinatari_warning') ?? [])->firstWhere('motivo', 'fuori_periodo');
    };

    $s = t4a5Scenario($this);
    $cancello = $crea($s, ['riga_fattura_id' => $s['riga'], 'scelta' => 'giorno_della_fattura'], 'Fabbro del giorno');
    expect($cancello)->not->toBeNull()
        ->and(array_column($cancello['anagrafiche_escluse'], 'anagrafica_nome'))->toBe(['Rossi'])
        ->and($cancello['paganti'] ?? null)->toBe([['anagrafica_id' => (int) $s['persone']['Bianchi']->id, 'anagrafica_nome' => 'Bianchi', 'importo' => 30000]]);

    // «Chi indico io» = Bianchi: la spesa va solo a lei sul suo tratto, e il piano nasce senza il riquadro.
    $s = t4a5Scenario($this);
    expect($crea($s, ['riga_fattura_id' => $s['riga'], 'scelta' => 'persona', 'anagrafica_id' => $s['persone']['Bianchi']->id], 'Fabbro di Bianchi'))->toBeNull();
    expect(t4a5Chiesto($s, PianoRate::where('nome', 'Fabbro di Bianchi')->firstOrFail()))->toBe(['Bianchi' => 30000]);
});

it('il conguaglio del passaggio dice la ragione vera di «chi indico io»: la spesa l\'ha data l\'amministratore, non la competenza della fattura', function () {
    // «Chi indico io» = Bianchi: il piano le chiede € 300,00 sul suo tratto (15/11/2025–30/06/2026), tutto prima del passaggio del 01/07/2026. Il
    // conguaglio di quel passaggio, calcolato dopo la creazione del piano, lascia la quota in bozza a Bianchi (le cifre non cambiano: conguaglio zero);
    // la frase non dice più «la competenza dichiarata sulla fattura», che la fattura non ha.
    $s = t4a5Scenario($this);
    $piano = t4a5Crea($this, $s, [['riga_fattura_id' => $s['riga'], 'scelta' => 'persona', 'anagrafica_id' => $s['persone']['Bianchi']->id]]);
    expect(t4a5Chiesto($s, $piano))->toBe(['Bianchi' => 30000]);
    // La prima rata emessa: il piano non si ricalcola più, e il conguaglio del passaggio lo legge (la seconda resta in bozza).
    $prima = DB::table('rate')->where('piano_rate_id', $piano->id)->where('numero_rata', 1)->value('id');
    $this->actingAs($this->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $piano]), [
        'rate_ids' => [$prima], 'data_emissione' => '2026-07-10', 'invia_notifiche' => false,
    ])->assertSessionHas('message.type', 'success');

    $esito = app(\App\Services\Subentro\ConguaglioPassaggio::class)->calcola($s['persone']['Bianchi'], $s['persone']['Rossi'], [$s['unita']['U2']->id],
        \Carbon\CarbonImmutable::parse('2026-07-01'), riassegnaBozze: true);
    $testo = implode("\n", $esito['frasi']);

    expect((int) $esito['totale_entrante'])->toBe(0)
        ->and(collect($esito['quote'])->where('piano_rate_id', $piano->id)->every(fn ($q) => ! $q['passa']))->toBeTrue()
        ->and($testo)->toContain('l\'amministratore l\'ha data a Bianchi nel piano, con «A chi va»: la spesa è sua.')
        ->and($testo)->toContain('· Citofono: € 300,00, data a Bianchi dall\'amministratore nel piano, per i giorni 15 novembre 2025–30 giugno 2026 — resta a Bianchi')
        ->and($testo)->not->toContain('competenza dichiarata');
});

it('alla creazione la scelta di una riga di fattura di un altro condominio è un 404, e il piano non nasce', function () {
    $s = t4a5Scenario($this);
    $altro = t4a5Scenario($this);

    $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.piani-rate.store', [$s['c'], $s['e']]), [
        'tipo' => 'straordinario', 'gestione_id' => $s['g']->id, 'nome' => 'Spese del fabbro', 'metodo_distribuzione' => 'prima_rata', 'numero_rate' => 2,
        'giorno_scadenza' => 15, 'data_prima_scadenza' => '2026-08-15', 'genera_subito' => 1,
        'fatture_config' => [['id' => $s['fattura'], 'importo' => '300,00']],
        'tipo_autorizzazione' => 'delibera', 'motivazione_autorizzazione' => 'Delibera di prova', 'data_delibera_assemblea' => '2026-07-08',
        'accetta_destinatari' => 1, 'nota_destinatari' => 'Il fabbro di U2, letto il pannello',
        'scelte_spese' => [['riga_fattura_id' => $altro['riga'], 'scelta' => 'giorno_della_fattura']],
    ])->assertNotFound();

    expect(PianoRate::where('nome', 'Spese del fabbro')->exists())->toBeFalse()
        ->and(SceltaSpesaSenzaPeriodo::count())->toBe(0);
});

it('sul piano già creato la scelta non si cambia da una rotta: la frase del ricalcolo fermo dice di ricrearlo dal carrello', function () {
    expect(\Illuminate\Support\Facades\Route::has('admin.gestionale.esercizi.piani-rate.scelte-spese'))->toBeFalse();
});

it('la fattura di dopo la fine del periodo ha lo stesso menu, con «sui giorni del piano» già scelto; il consuntivo del 2026 la conta', function () {
    $s = t4a5Scenario($this, '2027-01-20', 20000);
    $m = t4a5Carrello($this, $s)[$s['fattura']]['a_chi_va'][0];

    expect($m['quando'])->toBe('dopo')
        ->and($m['scelta'])->toBe('giorni_del_piano')
        ->and(t4a5Cifre($m, 'giorni_del_piano'))->toBe(['Bianchi' => 99.18, 'Rossi' => 100.82])
        ->and(t4a5Cifre($m, 'giorno_della_fattura'))->toBe(['Rossi' => 200.0]);

    // Il piano con la scelta proposta: le cifre dei giorni (prima la dava tutta a Rossi, il titolare del 20/01/2027).
    $piano = t4a5Crea($this, $s);
    expect(t4a5Chiesto($s, $piano))->toBe(['Bianchi' => 9918, 'Rossi' => 10082]);

    // Senza il piano, il consuntivo del 2026 la conta, con la stessa scelta.
    DB::table('piano_rate_fatture')->where('piano_rate_id', $piano->id)->delete();
    DB::table('righe_riparto')->where('piano_rate_id', $piano->id)->delete();
    $c = cpcLeggi($this, $s);
    expect(cpcDi($c, $s, 'Bianchi', 'U2')['personali']['non_chieste'] ?? 0)->toBe(9918)
        ->and(cpcDi($c, $s, 'Rossi', 'U2')['personali']['non_chieste'] ?? 0)->toBe(10082);
});

it('l\'anteprima del carrello e le righe del riparto danno le stesse cifre al centesimo, per le tre strade', function () {
    foreach ([['giorni_del_piano', null], ['giorno_della_fattura', null], ['persona', 'Bianchi']] as [$scelta, $chi]) {
        $s = t4a5Scenario($this, '2025-11-15', 30001);
        $m = t4a5Carrello($this, $s)[$s['fattura']]['a_chi_va'][0];
        $attese = $scelta === 'persona' ? [$chi => 30001] : array_map(fn ($e) => (int) round($e * 100), t4a5Cifre($m, $scelta));
        $piano = t4a5Crea($this, $s, [['riga_fattura_id' => $s['riga'], 'scelta' => $scelta] + ($chi === null ? [] : ['anagrafica_id' => $s['persone'][$chi]->id])], 'Piano ' . $scelta);

        expect(t4a5Chiesto($s, $piano))->toBe($attese);
    }
});
