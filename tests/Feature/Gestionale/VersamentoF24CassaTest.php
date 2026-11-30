<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il versamento F24 e la sua cassa, e le sue date.
 *
 * La cassa del versamento si ricava dal conto da cui esce il denaro (una cassa per conto), come nel pagamento di una fattura. Una richiesta senza
 * la cassa lasciava la riga della banca senza cassa: nell'esercizio dopo il riporto per conto e quello per cassa differivano di € 800,00, e nessun
 * controllo lo diceva. Con la cassa di un altro conto (i contanti, pagando dalla banca) il registro mostrava l'uscita sui contanti. Le righe già
 * scritte così le dice il controllo «Liquidità e cassa» della situazione patrimoniale.
 *
 * Il versamento e il suo storno si annotano oggi: la data del versamento e quella dello storno sono le date del fatto.
 */

use App\Models\CategoriaEvento;
use App\Models\Esercizio;
use App\Models\Gestionale\DelegaF24;
use App\Models\User;
use App\Services\Gestionale\PagamentoFornitoreService;
use App\Services\Gestionale\RiportoDiCassa;
use App\Services\Gestionale\StatoPatrimonialePaginaService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/GestionaleTestHelpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole('amministratore');
    CategoriaEvento::firstOrCreate(['name' => 'Scadenze amministrative'], ['description' => 'Promemoria tecnici per l\'amministratore']);
});

/** Un pagamento con € 800,00 di ritenuta (€ 20.000,00 × 4 %) e la sua delega in bozza; in più la cassa dei contanti, su un altro conto. */
function vfcCassaScenario($test): array
{
    $ctx = setupPagamentiService();
    $ctx[3]->update(['soggetto_ritenuta' => true, 'perc_ritenuta' => 4, 'perc_imponibile_ritenuta' => 100, 'tipo_ritenuta' => 'appalto_4', 'natura_percipiente' => 'persona_fisica_irpef']);
    $ctx[0]->update(['codice_fiscale' => '80012345678']);
    $fattura = registraFatturaServiceTest($ctx, ['applica_ritenuta' => true, 'righe' => [['descrizione' => 'Manutenzione', 'importo_imponibile' => 20000.00, 'aliquota_iva' => 22,
        'conto_id' => $ctx[5]->id, 'is_sopravvenienza' => false]]]);
    (new PagamentoFornitoreService)->registraPagamento(datiPagamento($ctx, $fattura, ['data_pagamento' => now()->toDateString(), 'esercizio_id' => $ctx[1]->id]));
    $test->actingAs($test->admin)->post(route('admin.gestionale.f24.genera', $ctx[0]->id))->assertRedirect()->assertSessionHasNoErrors();
    $delega = DelegaF24::where('condominio_id', $ctx[0]->id)->sole();
    $contoContanti = DB::table('conti_contabili')->insertGetId(['condominio_id' => $ctx[0]->id, 'ruolo' => null, 'codice' => 'CASSA-CONT', 'nome' => 'Contanti',
        'tipo' => 'attivo', 'categoria' => 'crediti', 'created_at' => now(), 'updated_at' => now()]);
    $contanti = DB::table('casse')->insertGetId(['condominio_id' => $ctx[0]->id, 'conto_contabile_id' => $contoContanti, 'nome' => 'Cassa contanti', 'tipo' => 'contanti',
        'created_at' => now(), 'updated_at' => now()]);

    return [$ctx, $delega, (int) DB::table('casse')->where('conto_contabile_id', $ctx[4])->value('id'), $contanti];
}

function vfcVersa($test, array $ctx, DelegaF24 $delega, array $extra = [])
{
    return $test->actingAs($test->admin)->from(route('admin.gestionale.f24.show', [$ctx[0]->id, $delega->id]))
        ->post(route('admin.gestionale.f24.versa', [$ctx[0]->id, $delega->id]), array_merge([
            'data_versamento' => now()->toDateString(), 'conto_corrente_id' => $ctx[4],
        ], $extra))->assertRedirect();
}

function vfcRigaDellaBanca(DelegaF24 $delega): object
{
    return DB::table('righe_scritture')->where('scrittura_id', $delega->fresh()->scrittura_contabile_id)->where('tipo_riga', 'avere')->first();
}

it('senza la cassa nella richiesta, la riga della banca prende la cassa del conto, e i due riporti dell\'esercizio dopo coincidono', function () {
    [$ctx, $delega, $cassaDelConto] = vfcCassaScenario($this);
    vfcVersa($this, $ctx, $delega)->assertSessionHasNoErrors();
    expect((int) vfcRigaDellaBanca($delega)->cassa_id)->toBe($cassaDelConto)
        ->and((int) $delega->fresh()->cassa_id)->toBe($cassaDelConto);

    $e = $ctx[1]->fresh();
    $dopo = Esercizio::factory()->create(['condominio_id' => $ctx[0]->id, 'nome' => 'Dopo', 'data_inizio' => Carbon::parse($e->data_fine)->addDay()->toDateString(),
        'data_fine' => Carbon::parse($e->data_fine)->addYear()->toDateString(), 'stato' => 'aperto']);
    $riporto = app(RiportoDiCassa::class);
    $perConto = $riporto->perConto($dopo);
    $perCassa = collect($riporto->perCassaReale($dopo)['per_cassa'])->keyBy('cassa_id');
    // Il conto della banca: € 23.600,00 al fornitore e € 800,00 all'Erario, − € 24.400,00 per conto e per cassa.
    expect((int) ($perConto[$ctx[4]] ?? 0))->toBe(-2440000)
        ->and((int) ($perCassa[$cassaDelConto]['riporto'] ?? 0))->toBe(-2440000);
});

it('con la cassa dei contanti, pagando dalla banca, la richiesta è rifiutata sul campo della cassa e non si scrive niente', function () {
    [$ctx, $delega, , $contanti] = vfcCassaScenario($this);
    $scritture = DB::table('scritture_contabili')->count();

    vfcVersa($this, $ctx, $delega, ['cassa_id' => $contanti])->assertSessionHasErrors(['cassa_id' => 'La cassa scelta non è quella del conto da cui paghi.']);
    expect(DB::table('scritture_contabili')->count())->toBe($scritture)
        ->and($delega->fresh()->stato->value)->toBe('bozza');
});

it('la cassa del conto, mandata dalla pagina, passa come prima', function () {
    [$ctx, $delega, $cassaDelConto] = vfcCassaScenario($this);
    vfcVersa($this, $ctx, $delega, ['cassa_id' => $cassaDelConto])->assertSessionHasNoErrors();
    expect((int) vfcRigaDellaBanca($delega)->cassa_id)->toBe($cassaDelConto);
});

it('una riga di cassa scritta senza la sua cassa (da una versione di prima): il controllo «Liquidità e cassa» la dice, con la registrazione', function () {
    [$ctx, $delega, , $contanti] = vfcCassaScenario($this);
    vfcVersa($this, $ctx, $delega)->assertSessionHasNoErrors();
    $controllo = fn () => collect(app(StatoPatrimonialePaginaService::class)->costruisci($ctx[0], $ctx[1])['controlli'])->firstWhere('id', 'R2');
    expect($controllo())->not->toHaveKey('righe_senza_cassa');

    DB::table('righe_scritture')->where('scrittura_id', $delega->fresh()->scrittura_contabile_id)->where('tipo_riga', 'avere')->update(['cassa_id' => null]);
    $r2 = $controllo();
    $scrittura = DB::table('scritture_contabili')->find($delega->fresh()->scrittura_contabile_id);

    expect($r2['esito'])->toBe('non_quadra')
        ->and($r2['righe_senza_cassa'])->toBe([['scrittura_id' => (int) $scrittura->id, 'protocollo' => $scrittura->numero_protocollo,
            'data' => now()->toDateString(), 'cassa' => 'Conto Corrente Test', 'importo' => 80000]])
        ->and($r2['nota'])->toContain('Una registrazione ha una riga sul conto di una cassa senza la sua cassa, o con la cassa di un altro conto (€ 800,00)')
        ->and($r2['rimedio'])->toContain(StatoPatrimonialePaginaService::RIMEDIO_RIGHE_SENZA_CASSA)
        // Con i totali diversi le due cifre dicono già che cosa non va.
        ->and($r2)->not->toHaveKey('cifra_testo');

    // La cassa di un altro conto: i due totali coincidono, e in grande c'è che cosa non va, non due cifre uguali.
    // Il conto della banca come conto di liquidità (come nei condomìni veri): la situazione e le entrate e uscite contano lo stesso totale.
    DB::table('conti_contabili')->where('id', $ctx[4])->update(['ruolo' => 'cassa', 'categoria' => 'liquidita']);
    DB::table('righe_scritture')->where('scrittura_id', $delega->fresh()->scrittura_contabile_id)->where('tipo_riga', 'avere')->update(['cassa_id' => $contanti]);
    $r2 = $controllo();
    expect($r2['esito'])->toBe('non_quadra')
        ->and($r2['segno'] ?? null)->toBe('=')
        ->and($r2['cifra_testo'] ?? null)->toBe('1 registrazione sulla cassa sbagliata (€ 800,00)');
});

it('il versamento del 16/11 annotato il 28/11, e il suo storno del 20/11 annotato il 02/12: la data di registrazione è il giorno in cui si annotano', function () {
    $this->travelTo(Carbon::parse('2026-11-10 10:00', 'Europe/Rome'));
    [$ctx, $delega] = vfcCassaScenario($this);
    $this->travelTo(Carbon::parse('2026-11-28 10:00', 'Europe/Rome'));
    vfcVersa($this, $ctx, $delega, ['data_versamento' => '2026-11-16'])->assertSessionHasNoErrors();
    $versamento = DB::table('scritture_contabili')->find($delega->fresh()->scrittura_contabile_id);
    expect(substr((string) $versamento->data_registrazione, 0, 10))->toBe('2026-11-28')
        ->and(substr((string) $versamento->data_competenza, 0, 10))->toBe('2026-11-16');

    $this->travelTo(Carbon::parse('2026-12-02 10:00', 'Europe/Rome'));
    $this->actingAs($this->admin)->post(route('admin.gestionale.f24.storna', [$ctx[0]->id, $delega->id]), ['motivo' => 'Delega respinta', 'data_storno' => '2026-11-20'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $storno = DB::table('scritture_contabili')->where('scrittura_padre_id', $versamento->id)->where('tipo_movimento', 'storno_pagamento_f24')->first();
    expect(substr((string) $storno->data_registrazione, 0, 10))->toBe('2026-12-02')
        ->and(substr((string) $storno->data_competenza, 0, 10))->toBe('2026-11-20');
});
