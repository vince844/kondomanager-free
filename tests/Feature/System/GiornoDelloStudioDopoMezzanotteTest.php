<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il giorno di oggi è quello dello studio (`DateHelper::oggiUtente`), anche fra mezzanotte e l'una di Roma (le due d'estate), quando
 * `now()` è ancora il giorno prima:
 *
 * - le unità in corso di «Togli da un condominio» in blocco e della sua finestra (`AnagraficheInBlocco::unitaInCorso`): una titolarità
 *   finita ieri non è più in corso, come per la regola della scheda;
 * - la card «Senza unità» dell'elenco delle persone (`CardElencoAnagrafiche::senzaUnita`): chi ha finito la titolarità ieri c'è, chi la
 *   finisce oggi no, come nella finestra;
 * - il filtro «Scadute» dell'elenco dei fornitori (`CardElencoFornitori`): una fattura che scadeva ieri è scaduta.
 *
 * Il tempo è fermo alle 00:30 di Roma del 4 dicembre 2026, cioè le 23:30 UTC del 3.
 *
 * Che cosa non copre: `AnagraficaController::senzaUnita` del core, che legge ancora `now()` e che nessuno chiama più.
 */

use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Fornitore;
use App\Models\Immobile;
use App\Models\User;
use App\Services\Anagrafiche\DatiDellaPersonaNeiCondomini;
use App\Services\RegistroModifiche\ContestoDelRegistro;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    ContestoDelRegistro::azzera();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-12-04 00:30:00', 'Europe/Rome'));

    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->admin = $this->admin->fresh();
    $this->aurora = Condominio::factory()->create(['nome' => 'Aurora']);
});

test('l\'ora è quella giusta: alle 00:30 di Roma del 4 dicembre now() dice ancora il 3', function () {
    expect(now()->toDateString())->toBe('2026-12-03')
        ->and(\App\Helpers\DateHelper::oggiUtente())->toBe('2026-12-04');
});

/**
 * Ada e Bruno, persone dell'Aurora con l'Interno 1: Ada finisce la titolarità oggi (il 4), Bruno l'ha finita ieri (il 3).
 *
 * @return array{0: Anagrafica, 1: Anagrafica}
 */
function gdsAdaEBruno($test): array
{
    $ada = Anagrafica::query()->create(['nome' => 'Ada Bassi', 'indirizzo' => 'Via Aurora 1']);
    $bruno = Anagrafica::query()->create(['nome' => 'Bruno Conti', 'indirizzo' => 'Via Aurora 1']);
    $interno = Immobile::forceCreate(['condominio_id' => $test->aurora->id, 'codice_immobile' => 'GDS-AUR-1', 'nome' => 'Interno 1', 'descrizione' => '', 'interno' => '1']);
    foreach ([[$ada, '2026-12-04'], [$bruno, '2026-12-03']] as [$persona, $fine]) {
        $persona->condomini()->attach($test->aurora->id);
        DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $persona->id, 'immobile_id' => $interno->id, 'tipologia' => 'proprietario', 'quota' => 50,
            'attivo' => true, 'data_inizio' => '2020-01-01', 'data_fine' => $fine, 'created_at' => now(), 'updated_at' => now()]);
    }

    return [$ada, $bruno];
}

test('«Togli da un condominio» dopo mezzanotte: chi ha finito la titolarità ieri esce, chi la finisce oggi resta; la finestra e la scheda dicono lo stesso', function () {
    [$ada, $bruno] = gdsAdaEBruno($this);

    // La finestra riceve le unità in corso: solo quella di Ada.
    $this->actingAs($this->admin)->get(route('admin.anagrafiche.index'))
        ->assertInertia(fn (AssertableInertia $p) => $p->reloadOnly(['unita_in_corso'], fn (AssertableInertia $r) => $r
            ->where('unita_in_corso', [['anagrafica_id' => $ada->id, 'condominio_id' => $this->aurora->id]])));

    // La regola della scheda: Ada no (è titolare), Bruno sì.
    expect(DatiDellaPersonaNeiCondomini::fraseDelCondominioConDati($ada, [$this->aurora->id]))->toContain('Ada Bassi è titolare di Interno 1 in «Aurora»')
        ->and(DatiDellaPersonaNeiCondomini::fraseDelCondominioConDati($bruno, [$this->aurora->id]))->toBeNull();

    $this->actingAs($this->admin)->from('/admin/anagrafiche')
        ->post(route('admin.anagrafiche.togli-condominio-in-blocco'), ['ids' => [$ada->id, $bruno->id], 'condominio_id' => $this->aurora->id]);

    expect(session('message'))->toBe(['type' => 'warning', 'message' => '1 persona tolta da «Aurora»: Bruno Conti. Per Ada Bassi no: ha unità in questo condominio.'])
        ->and($ada->condomini()->count())->toBe(1)
        ->and($bruno->condomini()->count())->toBe(0);
});

test('la card «Senza unità» dopo mezzanotte: c\'è chi ha finito la titolarità ieri, non chi la finisce oggi', function () {
    [, $bruno] = gdsAdaEBruno($this);

    $tutte = $this->actingAs($this->admin)->get(route('admin.anagrafiche.index'))->assertOk()->viewData('page')['props'];
    $senzaUnita = $this->actingAs($this->admin)->get(route('admin.anagrafiche.index', ['senza_unita' => 1]))->assertOk()->viewData('page')['props'];

    expect($tutte['conteggi_card']['senza_unita'])->toBe(1)
        ->and($tutte['senza_unita'])->toBe(['totale' => 1, 'condomini' => [['id' => $this->aurora->id, 'nome' => 'Aurora', 'persone' => 1]]])
        ->and(collect($senzaUnita['anagrafiche'])->pluck('id')->all())->toBe([$bruno->id]);
});

test('«Scadute» dei fornitori dopo mezzanotte: la fattura che scadeva ieri è scaduta, quella che scade oggi no', function () {
    $esercizio = DB::table('esercizi')->insertGetId([
        'condominio_id' => $this->aurora->id, 'nome' => '2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $fornitore = fn (string $nome) => Fornitore::create([
        'ragione_sociale' => $nome, 'stato' => 'attivo', 'giorni_scadenza' => 30, 'modalita_pagamento_default' => 'bonifico',
        'soggetto_ritenuta' => false, 'perc_imponibile_ritenuta' => 100,
    ]);
    $fattura = fn (Fornitore $f, string $scadenza) => DB::table('fatture_passive')->insert([
        'condominio_id' => $this->aurora->id, 'fornitore_id' => $f->id, 'esercizio_id' => $esercizio,
        'tipo_documento' => 'fattura', 'numero_documento' => 'FT-' . uniqid(), 'data_documento' => '2026-11-01', 'data_scadenza' => $scadenza,
        'importo_imponibile' => 10000, 'importo_iva' => 0, 'totale_documento' => 10000, 'netto_a_pagare' => 10000,
        'stato_pagamento' => 'aperta', 'stato_approvazione' => 'approvata', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $fattura($fornitore('Alfa Impianti'), '2026-12-03');
    $fattura($fornitore('Beta Energia'), '2026-12-04');

    $props = null;
    $this->actingAs($this->admin)->get(route('admin.fornitori.index', ['filtri' => ['scadute']]))->assertOk()
        ->assertInertia(function ($pagina) use (&$props) {
            $props = $pagina->toArray()['props'];
        });

    expect(collect($props['fornitori'])->pluck('ragione_sociale')->all())->toBe(['Alfa Impianti'])
        ->and($props['conteggi_filtri']['scadute'])->toBe(1);
});
