<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Lo sforo coperto da un fondo: il conguaglio è lordo, e la scheda «Conguaglio» dice la copertura indicata sulla fattura; se la copertura è già eseguita con
 * un giroconto dal fondo, dice che il fondo ha già pagato e che approvando il conguaglio lordo il fondo si ricostituisce. La scelta di usare il fondo la fa
 * l'assemblea quando approva.
 *
 * Il caso è Via Verdi (`ConsuntivoPerPersonaPosizioneScenario.php`): Pulizie a preventivo € 3.000,00, spese € 3.300,00 con una fattura che indica la copertura
 * dello sforo, € 300,00, con il «Fondo di riserva». A mano: Neri Pulizie 1.650,00 + Manutenzioni 450,00 − quote 2.000,00 = +100,00, lordo (al netto della
 * copertura sarebbe Pulizie su 3.000,00: 1.500,00 + 450,00 − 2.000,00 = −50,00).
 */

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/../Riparto/ConsuntivoPerPersonaPosizioneScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo(Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']));
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
    $this->withoutVite();
});

/** Via Verdi con la fattura delle Pulizie che indica la copertura dello sforo con il fondo; `$eseguita`: il giroconto dal fondo c'è. */
function cfxCaso($test, bool $eseguita, bool $conGiroconto = true): array
{
    $s = cpcViaVerdi($test);
    cpcRateEIncassi($test, $s);
    $fattura = cpmSpesa($s, $s['giornale'], $s['pulizie'], 330000, ['competenza_dal' => null, 'competenza_al' => null]);
    cpmSpesa($s, $s['giornale'], $s['manutenzioni'], 90000);
    $fondo = DB::table('conti_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'codice' => '15.10', 'nome' => 'Fondo di riserva', 'tipo' => 'attivo', 'categoria' => 'liquidita',
        'created_at' => now(), 'updated_at' => now()]);
    $giroconto = null;
    if ($eseguita && $conGiroconto) {
        $giroconto = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'gestione_id' => $s['g']->id, 'esercizio_id' => $s['e']->id, 'data_registrazione' => '2026-10-20',
            'data_competenza' => '2026-10-20', 'numero_protocollo' => 'CFX-G', 'causale' => 'giroconto', 'tipo_movimento' => 'giroconto', 'stato' => 'registrata', 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('fattura_coperture')->insert(['fattura_passiva_id' => $fattura, 'tipo_copertura' => 'fondo_riserva', 'importo' => 30000, 'stato' => $eseguita ? 'confermata' : 'pianificata',
        'fondo_id' => $fondo, 'scrittura_giroconto_id' => $giroconto, 'nota_amministratore' => 'Copertura sforo budget (Art. 1135 c.c.): prova', 'created_at' => now(), 'updated_at' => now()]);
    $test->travelTo('2027-01-10 10:00:00');
    $p = $test->actingAs($test->user)->get(route('admin.gestionale.esercizi.rendiconto.conguaglio', [$s['c'], $s['e']]))->assertOk()->viewData('page')['props']['conguaglio'];

    return [$s, $p, DB::table('fatture_passive')->where('id', $fattura)->value('numero_documento')];
}

it('la copertura indicata sulla fattura: il conguaglio resta lordo, Neri +100,00, e la scheda dice la copertura', function () {
    [$s, $p, $numero] = cfxCaso($this, false);
    $neri = collect($p['righe'])->first(fn ($r) => ! $r['subtotale'] && $r['anagrafica_id'] === $s['persone']['Neri']->id);
    $gestione = collect($p['gestioni'])->firstWhere('id', $s['g']->id);

    expect($neri['conguaglio'])->toBe(10000)
        ->and($gestione['coperture'])->toBe(['Pulizie: la fattura n. '.$numero.' indica la copertura dello sforo con il fondo «Fondo di riserva», € 300,00. Il conguaglio è lordo: '
            .'se usare il fondo lo decide l\'assemblea quando approva. Al netto della copertura il conguaglio del condominio sarebbe € 300,00 più basso.']);
});

it('la copertura già eseguita con un giroconto dal fondo: il fondo ha già pagato, i condòmini li rimettono con il conguaglio lordo, e la cifra netta', function () {
    [$s, $p, $numero] = cfxCaso($this, true);
    $neri = collect($p['righe'])->first(fn ($r) => ! $r['subtotale'] && $r['anagrafica_id'] === $s['persone']['Neri']->id);
    $gestione = collect($p['gestioni'])->firstWhere('id', $s['g']->id);

    expect($neri['conguaglio'])->toBe(10000)
        // Il fondo ha già pagato: che cosa succede lo decide l'assemblea, lordo o netto; la frase dice tutte e due le strade.
        ->and($gestione['coperture'])->toBe(['Pulizie: la fattura n. '.$numero.' indica la copertura dello sforo con il fondo «Fondo di riserva», € 300,00. Il fondo ha già pagato € 300,00. '
            .'Se l\'assemblea approva il conguaglio lordo, i condòmini li rimettono e tornano al fondo con un giroconto dalla banca; se lo approva al netto, il fondo resta com\'è. '
            .'Al netto della copertura il conguaglio del condominio sarebbe € 300,00 più basso.']);
});

it('una copertura confermata senza il giroconto non dice che il fondo ha già pagato', function () {
    [$s, $p, $numero] = cfxCaso($this, true, false);
    $gestione = collect($p['gestioni'])->firstWhere('id', $s['g']->id);

    expect($gestione['coperture'][0])->not->toContain('ha già pagato')->toContain('se usare il fondo lo decide l\'assemblea quando approva');
});

/**
 * La fattura stornata con la sua copertura dal fondo e la nota dello storno, che ricopia la copertura col segno meno, come le scrive lo storno
 * (`StornoFatturaController`): la fattura «stornata» con `dati_extra.stornata_da_id`, la nota con `dati_extra.nota_storno`. `$notaVecchia`: la nota
 * delle versioni più vecchie, senza la sua chiave (si riconosce dall'id scritto sulla fattura).
 */
function cfxStornata($test, array $s, bool $notaVecchia = false): void
{
    $fattura = cpmSpesa($s, $s['giornale'], $s['pulizie'], 330000, ['competenza_dal' => null, 'competenza_al' => null]);
    $nota = cpmSpesa($s, $s['giornale'], $s['pulizie'], -330000, ['tipo' => 'nota_credito']);
    $fondo = DB::table('conti_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'codice' => '15.11', 'nome' => 'Fondo lavori', 'tipo' => 'attivo', 'categoria' => 'liquidita',
        'created_at' => now(), 'updated_at' => now()]);
    foreach ([[$fattura, 30000], [$nota, -30000]] as [$id, $importo]) {
        DB::table('fattura_coperture')->insert(['fattura_passiva_id' => $id, 'tipo_copertura' => 'fondo_riserva', 'importo' => $importo, 'stato' => 'pianificata', 'fondo_id' => $fondo,
            'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('fatture_passive')->where('id', $fattura)->update(['stato_pagamento' => 'stornata', 'dati_extra' => json_encode(['is_stornata' => true, 'stornata_da_id' => $nota])]);
    DB::table('fatture_passive')->where('id', $nota)->update(['dati_extra' => json_encode($notaVecchia ? [] : ['nota_storno' => 'Storno automatico'])]);
}

it('la copertura dal fondo di una fattura stornata non resta fra le frasi del conguaglio, né quella della nota dello storno', function (bool $notaVecchia) {
    $s = cpcViaVerdi($this);
    cpcRateEIncassi($this, $s);
    cfxStornata($this, $s, $notaVecchia);

    expect(app(\App\Services\Gestionale\ConguaglioDelRendiconto::class)->copertureDaiFondi($s['e']))->toBe([]);
})->with(['la nota con la sua chiave' => false, 'la nota delle versioni più vecchie' => true]);

it('accanto alla fattura stornata, la copertura di una fattura viva resta, sola', function () {
    [$s, $p, $numero] = cfxCaso($this, false);
    cfxStornata($this, $s);
    $coperture = app(\App\Services\Gestionale\ConguaglioDelRendiconto::class)->copertureDaiFondi($s['e']);

    expect($coperture[$s['g']->id] ?? [])->toHaveCount(1)
        ->and($coperture[$s['g']->id][0])->toContain('la fattura n. '.$numero.' indica la copertura');
});

it('la fattura stornata nell\'esercizio dopo: il rendiconto del suo esercizio, dove la spesa resta, dice ancora la copertura dal fondo', function () {
    $s = cpcViaVerdi($this);
    cpcRateEIncassi($this, $s);
    cfxStornata($this, $s);
    // Lo storno nel 2027: la scrittura della nota va nell'esercizio dopo, la competenza della fattura resta nel 2026.
    $dopo = \App\Models\Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => '2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    $stornata = DB::table('fatture_passive')->where('condominio_id', $s['c']->id)->where('stato_pagamento', 'stornata')->first(['id', 'numero_documento', 'dati_extra']);
    $nota = (int) json_decode($stornata->dati_extra, true)['stornata_da_id'];
    DB::table('scritture_contabili')->whereIn('id', DB::table('fattura_scrittura')->where('fattura_passiva_id', $nota)->pluck('scrittura_contabile_id'))
        ->update(['esercizio_id' => $dopo->id, 'data_competenza' => '2027-01-15', 'data_registrazione' => '2027-01-15']);

    $coperture = app(\App\Services\Gestionale\ConguaglioDelRendiconto::class)->copertureDaiFondi($s['e']);
    expect($coperture[$s['g']->id] ?? [])->toHaveCount(1)
        ->and($coperture[$s['g']->id][0])->toContain('la fattura n. '.$stornata->numero_documento.' indica la copertura dello sforo con il fondo «Fondo lavori», € 300,00.')
        // Nell'esercizio dello storno non c'è la spesa: niente frase.
        ->and(app(\App\Services\Gestionale\ConguaglioDelRendiconto::class)->copertureDaiFondi($dopo))->toBe([]);
});
