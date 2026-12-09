<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La ritenuta di una fattura si versa una volta.
 *
 * Il caso: Edilnord, fattura € 20.000,00 + IVA in appalto al 4 %, ritenuta € 800,00 (€ 20.000,00 × 4 %), netto a pagare € 23.600,00
 * (€ 24.400,00 − € 800,00). La ritenuta si versa con la delega F24; il bonifico torna indietro e il pagamento si storna; il pagamento si rifà.
 * Prima nasceva una delega nuova da € 800,00 e, versata, l'Erario riceveva € 1.600,00 per una ritenuta di € 800,00. Ora il pagamento rifatto
 * riconosce la ritenuta già versata: nessuna delega nuova, i debiti verso l'Erario restano € 0,00, e fra lo storno e il pagamento rifatto la
 * fattura non ha ritenute da versare (il rendiconto e la situazione patrimoniale lo dicono già dopo lo storno).
 */

use App\Actions\Gestionale\Movimenti\GeneraDelegheF24Action;
use App\Enums\Fiscale\StatoDelegaF24;
use App\Enums\TipoAllocazioneFattura;
use App\Models\CategoriaEvento;
use App\Models\Esercizio;
use App\Models\Evento;
use App\Models\Gestionale\DelegaF24;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestionale\PagamentoFornitore;
use App\Models\User;
use App\Services\Gestionale\F24\PromemoriaDelleRitenute;
use App\Services\Gestionale\PagamentoFornitoreService;
use App\Services\Gestionale\PagatoAllaData;
use App\Services\Gestionale\StatoPatrimonialePaginaService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/GestionaleTestHelpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole('amministratore');
    CategoriaEvento::firstOrCreate(['name' => 'Scadenze amministrative'], ['description' => 'Promemoria tecnici per l\'amministratore']);
});

/** Il condominio, il fornitore in appalto al 4 % e una fattura con la ritenuta (di serie € 20.000,00 + IVA, ritenuta € 800,00). */
function rgvScenario(float $imponibile = 20000.00): array
{
    $ctx = setupPagamentiService();
    $ctx[3]->update(['soggetto_ritenuta' => true, 'perc_ritenuta' => 4, 'perc_imponibile_ritenuta' => 100, 'tipo_ritenuta' => 'appalto_4',
        'natura_percipiente' => 'persona_fisica_irpef']);
    $ctx[3]->refresh();
    $ctx[0]->update(['codice_fiscale' => '80012345678']);

    return [$ctx, rgvFattura($ctx, $imponibile, 'FT-1')];
}

function rgvFattura(array $ctx, float $imponibile, string $numero): FatturaPassiva
{
    return registraFatturaServiceTest($ctx, ['applica_ritenuta' => true, 'numero_documento' => $numero,
        'righe' => [['descrizione' => 'Manutenzione', 'importo_imponibile' => $imponibile, 'aliquota_iva' => 22, 'conto_id' => $ctx[5]->id, 'is_sopravvenienza' => false]]]);
}

/** Un pagamento dal servizio, con le allocazioni date (fattura => centesimi); senza, la fattura intera. */
function rgvPaga(array $ctx, FatturaPassiva $fattura, ?array $allocazioni = null, ?string $data = null): PagamentoFornitore
{
    $righe = $allocazioni === null ? [[$fattura->id, (int) $fattura->fresh()->netto_a_pagare]] : $allocazioni;

    return (new PagamentoFornitoreService)->registraPagamento(datiPagamento($ctx, $fattura->fresh(), [
        'data_pagamento' => $data ?? \App\Helpers\DateHelper::oggiUtente(),
        'esercizio_id' => $ctx[1]->id,
        'allocazioni' => array_map(fn ($r) => ['fattura_id' => $r[0], 'tipo' => TipoAllocazioneFattura::PAGAMENTO->value, 'importo_allocato_cents' => $r[1]], $righe),
    ]));
}

function rgvGenera($test, array $ctx): void
{
    $test->actingAs($test->admin)->post(route('admin.gestionale.f24.genera', $ctx[0]->id))->assertRedirect()->assertSessionHasNoErrors();
}

/** «Aggiorna scadenze» e il versamento della sola delega aperta. */
function rgvGeneraEVersa($test, array $ctx): DelegaF24
{
    rgvGenera($test, $ctx);
    $delega = DelegaF24::where('condominio_id', $ctx[0]->id)->aperte()->sole();
    rgvVersa($test, $ctx, $delega);

    return $delega->fresh();
}

function rgvVersa($test, array $ctx, DelegaF24 $delega): void
{
    $test->actingAs($test->admin)->post(route('admin.gestionale.f24.versa', [$ctx[0]->id, $delega->id]), [
        'data_versamento' => \App\Helpers\DateHelper::oggiUtente(), 'conto_corrente_id' => $ctx[4],
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($delega->fresh()->stato)->toBe(StatoDelegaF24::VERSATA);
}

function rgvStorna($test, array $ctx, PagamentoFornitore $pagamento)
{
    return $test->actingAs($test->admin)
        ->from(route('admin.gestionale.pagamenti-fornitori.index', $ctx[0]->id))
        // Il bonifico respinto è un versamento tornato: vale da oggi (decisione 1099); senza la natura lo storno avrebbe la data del pagamento.
        ->post(route('admin.gestionale.pagamenti-fornitori.storno', [$ctx[0]->id, $pagamento->id]), ['motivo' => 'Bonifico respinto dalla banca', 'natura' => 'versamento_tornato'])
        ->assertRedirect();
}

/** I debiti verso l'Erario per le ritenute (avere − dare del conto 2202), in centesimi. */
function rgvErario(int $condominioId): int
{
    $conto = DB::table('conti_contabili')->where('condominio_id', $condominioId)->where('ruolo', 'debiti_erario_ritenute')->value('id');

    return (int) DB::table('righe_scritture')->where('conto_contabile_id', $conto)
        ->selectRaw("COALESCE(SUM(CASE WHEN tipo_riga='avere' THEN importo ELSE -importo END), 0) as s")->value('s');
}

function rgvScoperte(array $ctx): int
{
    return (int) app(GeneraDelegheF24Action::class)->ritenuteDaVersare($ctx[0])->sum('importo');
}

function rgvAperte(array $ctx): array
{
    return DelegaF24::where('condominio_id', $ctx[0]->id)->aperte()->orderBy('id')->get()->map(fn (DelegaF24 $d) => [$d->stato->value, (int) $d->totale_debito])->all();
}

it('versata, stornata, rifatta per intero: nessuna delega nuova, l\'Erario resta a € 0,00, e la fattura non ha ritenute da versare già dopo lo storno', function () {
    [$ctx, $fattura] = rgvScenario();
    expect((int) $fattura->importo_ritenuta)->toBe(80000)->and((int) $fattura->netto_a_pagare)->toBe(2360000);
    $primo = rgvPaga($ctx, $fattura);
    $delega = rgvGeneraEVersa($this, $ctx);
    $versata = $delega->data_versamento->format('d/m/Y');
    expect(rgvErario($ctx[0]->id))->toBe(0);

    // Lo storno passa, e il messaggio dice che il pagamento rifatto la riconosce.
    rgvStorna($this, $ctx, $primo)->assertSessionHas('message', [
        'type' => 'warning',
        'message' => 'Storno eseguito con successo. Le fatture collegate sono state riaperte e il saldo del conto è stato ripristinato. '
            ."La ritenuta di questo pagamento (€ 800,00) è già stata versata con la delega F24 del {$versata}: il pagamento rifatto della stessa fattura la riconosce, e non entra in una delega nuova. "
            .'Vale anche se storni la fattura e la registri di nuovo con lo stesso numero e la stessa data; con un altro numero o un\'altra data il pagamento nuovo non la riconosce.',
    ]);

    // Fra lo storno e il pagamento rifatto: la ritenuta è all'Erario, la fattura non ne ha da versare; il pagato è la ritenuta versata.
    $oggi = \App\Helpers\DateHelper::oggiUtente();
    $pagato = app(PagatoAllaData::class)->perFatture($ctx[0]->id, $oggi)[$fattura->id];
    expect($pagato['ritenute_da_versare'])->toBe(0)->and($pagato['pagato'])->toBe(80000)
        ->and(rgvScoperte($ctx))->toBe(0)
        ->and(app(StatoPatrimonialePaginaService::class)->costruisci($ctx[0], $ctx[1])['debiti']['erario_su_fatture_non_pagate'])->toBe(0);

    // Il pagamento rifatto, dalla pagina: il messaggio dice la ritenuta già versata.
    $this->actingAs($this->admin)->post(route('admin.gestionale.pagamenti-fornitori.store', $ctx[0]->id), datiPagamento($ctx, $fattura->fresh(), [
        'data_pagamento' => $oggi, 'esercizio_id' => $ctx[1]->id,
    ]))->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('message', [
        'type' => 'success',
        'message' => "Pagamento registrato con successo. La ritenuta di € 800,00 di questa fattura è già stata versata con la delega del {$versata}: non entra in una delega nuova.",
    ]);
    expect(PagamentoFornitore::where('condominio_id', $ctx[0]->id)->whereNull('pagamento_padre_id')->count())->toBe(2);

    // Lo scadenzario: niente da calcolare, «Aggiorna scadenze» non crea deleghe e lo dice.
    $indice = $this->actingAs($this->admin)->get(route('admin.gestionale.f24.index', $ctx[0]->id))->assertOk()->viewData('page')['props'];
    expect($indice['da_calcolare'])->toBe(['numero' => 0, 'totale_cents' => 0])
        ->and(rgvScoperte($ctx))->toBe(0);
    $this->actingAs($this->admin)->post(route('admin.gestionale.f24.genera', $ctx[0]->id))->assertSessionHas('message', [
        'type' => 'success', 'message' => 'Nessuna ritenuta da versare: tutte quelle operate risultano già versate.',
    ]);
    expect(rgvAperte($ctx))->toBe([])->and(rgvErario($ctx[0]->id))->toBe(0);

    // Il compito «Prepara le deleghe F24» non resta aperto.
    app(PromemoriaDelleRitenute::class)->allinea($ctx[0]);
    expect(Evento::where('meta->type', PromemoriaDelleRitenute::TIPO)->where('meta->context->prepara_deleghe', true)->where('is_completed', false)->count())->toBe(0);

    // La fattura: pagata, con il pagato pari al totale e nessuna ritenuta da versare (rendiconto e situazione patrimoniale).
    $pagato = app(PagatoAllaData::class)->perFatture($ctx[0]->id, $oggi, $ctx[1]->id)[$fattura->id];
    expect($fattura->fresh()->stato_pagamento->value)->toBe('pagata')
        ->and($pagato['pagato'])->toBe(2440000)->and($pagato['ritenute_da_versare'])->toBe(0)->and($pagato['da_pagare'])->toBe(0);
});

it('una bozza nata prima con la ritenuta intera del pagamento rifatto si rifà con «Aggiorna scadenze»; una confermata resta con l\'avviso', function () {
    [$ctx, $fattura] = rgvScenario();
    $primo = rgvPaga($ctx, $fattura);
    $delega = rgvGeneraEVersa($this, $ctx);
    rgvStorna($this, $ctx, $primo);
    $rifatto = rgvPaga($ctx, $fattura);

    // La bozza di prima, come la scriveva la versione precedente: la ritenuta intera del pagamento rifatto.
    $scriviBozza = function (StatoDelegaF24 $stato) use ($ctx, $rifatto): DelegaF24 {
        $d = DelegaF24::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'condominio_id' => $ctx[0]->id, 'esercizio_id' => $ctx[1]->id, 'stato' => $stato,
            'plafond' => 'soglia_500_tre_finestre', 'data_scadenza' => now()->addMonth()->day(16)->toDateString(), 'cf_contribuente' => '80012345678', 'denominazione_contribuente' => 'X',
            'totale_debito' => 80000, 'saldo' => 80000, 'motivo_codice' => 'termine_di_legge']);
        $riga = \App\Models\Gestionale\RigaF24::create(['delega_f24_id' => $d->id, 'ordine' => 1, 'sezione' => 'erario', 'codice_tributo' => '1019',
            'rateazione_mese_rif' => sprintf('00%02d', (int) substr(\App\Helpers\DateHelper::oggiUtente(), 5, 2)), 'anno_riferimento' => substr(\App\Helpers\DateHelper::oggiUtente(), 0, 4), 'importo_debito' => 80000]);
        $riga->pagamenti()->attach($rifatto->id, ['importo' => 80000]);

        return $d;
    };
    $bozza = $scriviBozza(StatoDelegaF24::BOZZA);
    $avviso = "La ritenuta della fattura n. FT-1 di {$ctx[3]->ragione_sociale} è già stata versata con la delega del {$delega->data_versamento->format('d/m/Y')} "
        .'(il pagamento è stato poi stornato): non versarla di nuovo.';
    expect($bozza->avvisiRitenuteGiaVersate())->toBe([$avviso]);
    rgvGenera($this, $ctx);
    expect(DelegaF24::find($bozza->id))->toBeNull()->and(rgvAperte($ctx))->toBe([]);

    $confermata = $scriviBozza(StatoDelegaF24::CONFERMATA);
    rgvGenera($this, $ctx);
    expect(rgvAperte($ctx))->toBe([['confermata', 80000]])->and($confermata->fresh()->avvisiRitenuteGiaVersate())->toBe([$avviso]);
});

it('rifatto in due metà da € 11.800,00: le due ritenute da € 400,00 sono riconosciute tutte e due, e non nasce nessuna delega', function () {
    [$ctx, $fattura] = rgvScenario();
    $primo = rgvPaga($ctx, $fattura);
    rgvGeneraEVersa($this, $ctx);
    rgvStorna($this, $ctx, $primo);

    $a = rgvPaga($ctx, $fattura, [[$fattura->id, 1180000]]);
    $b = rgvPaga($ctx, $fattura, [[$fattura->id, 1180000]]);
    expect((int) $a->importo_ritenuta)->toBe(40000)->and((int) $b->importo_ritenuta)->toBe(40000)
        ->and(rgvScoperte($ctx))->toBe(0);
    rgvGenera($this, $ctx);
    expect(rgvAperte($ctx))->toBe([])->and(rgvErario($ctx[0]->id))->toBe(0);
});

it('la ritenuta versata di una fattura non si riconosce al pagamento di un\'altra fattura dello stesso fornitore', function () {
    [$ctx, $fattura] = rgvScenario();
    $altra = rgvFattura($ctx, 20000.00, 'FT-2');
    $primo = rgvPaga($ctx, $fattura);
    rgvGeneraEVersa($this, $ctx);
    rgvStorna($this, $ctx, $primo);

    rgvPaga($ctx, $altra);
    expect(rgvScoperte($ctx))->toBe(80000);
    rgvGenera($this, $ctx);
    expect(rgvAperte($ctx))->toBe([['bozza', 80000]]);
});

it('stornato il versamento F24 dopo il pagamento rifatto, il riconoscimento cade e la ritenuta torna da versare', function () {
    [$ctx, $fattura] = rgvScenario();
    $primo = rgvPaga($ctx, $fattura);
    $delega = rgvGeneraEVersa($this, $ctx);
    rgvStorna($this, $ctx, $primo);
    rgvPaga($ctx, $fattura);
    expect(rgvScoperte($ctx))->toBe(0);

    $this->actingAs($this->admin)->post(route('admin.gestionale.f24.storna', [$ctx[0]->id, $delega->id]), ['motivo' => 'Versamento registrato due volte'])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($delega->fresh()->stato)->toBe(StatoDelegaF24::STORNATA)
        ->and(rgvScoperte($ctx))->toBe(80000)
        ->and(rgvErario($ctx[0]->id))->toBe(80000)
        ->and(app(PagatoAllaData::class)->perFatture($ctx[0]->id, \App\Helpers\DateHelper::oggiUtente())[$fattura->id]['ritenute_da_versare'])->toBe(80000);
    rgvGenera($this, $ctx);
    expect(rgvAperte($ctx))->toBe([['bozza', 80000]]);
});

it('il pagamento rifatto stornato a sua volta e rifatto una terza volta: la ritenuta si riconosce una volta sola', function () {
    [$ctx, $fattura] = rgvScenario();
    $primo = rgvPaga($ctx, $fattura);
    rgvGeneraEVersa($this, $ctx);
    rgvStorna($this, $ctx, $primo);
    $secondo = rgvPaga($ctx, $fattura);
    rgvStorna($this, $ctx, $secondo);
    $terzo = rgvPaga($ctx, $fattura);

    $lettura = app(\App\Services\Gestionale\F24\RitenuteGiaVersateDelleFatture::class)->leggi($ctx[0]->id);
    expect($lettura['riconosciuta'])->toBe([$terzo->id => 80000])
        ->and($lettura['versata'][$fattura->id])->toBe(80000)
        ->and(rgvScoperte($ctx))->toBe(0);
    rgvGenera($this, $ctx);
    expect(rgvAperte($ctx))->toBe([])->and(rgvErario($ctx[0]->id))->toBe(0);
});

it('la stessa ritenuta già versata due volte prima di questa regola: lo scadenzario lo dice, con la cifra da recuperare', function () {
    [$ctx, $fattura] = rgvScenario();
    $primo = rgvPaga($ctx, $fattura);
    rgvGeneraEVersa($this, $ctx);
    rgvStorna($this, $ctx, $primo);
    $rifatto = rgvPaga($ctx, $fattura);

    // Il secondo versamento come lo faceva la versione di prima: una delega con la ritenuta intera del pagamento rifatto, versata.
    $seconda = DelegaF24::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'condominio_id' => $ctx[0]->id, 'esercizio_id' => $ctx[1]->id,
        'stato' => StatoDelegaF24::BOZZA, 'plafond' => 'soglia_500_tre_finestre', 'data_scadenza' => now()->addMonth()->day(16)->toDateString(), 'cf_contribuente' => '80012345678',
        'denominazione_contribuente' => 'X', 'totale_debito' => 80000, 'saldo' => 80000, 'motivo_codice' => 'termine_di_legge']);
    \App\Models\Gestionale\RigaF24::create(['delega_f24_id' => $seconda->id, 'ordine' => 1, 'sezione' => 'erario', 'codice_tributo' => '1019',
        'rateazione_mese_rif' => sprintf('00%02d', (int) substr(\App\Helpers\DateHelper::oggiUtente(), 5, 2)), 'anno_riferimento' => substr(\App\Helpers\DateHelper::oggiUtente(), 0, 4), 'importo_debito' => 80000])
        ->pagamenti()->attach($rifatto->id, ['importo' => 80000]);
    rgvVersa($this, $ctx, $seconda);
    expect(rgvErario($ctx[0]->id))->toBe(-80000);

    // Nessun altro credito: niente da versare, e la fattura ha la ritenuta versata una volta.
    expect(rgvScoperte($ctx))->toBe(0)
        ->and(app(PagatoAllaData::class)->perFatture($ctx[0]->id, \App\Helpers\DateHelper::oggiUtente())[$fattura->id]['pagato'])->toBe(2440000);

    $indice = $this->actingAs($this->admin)->get(route('admin.gestionale.f24.index', $ctx[0]->id))->assertOk()->viewData('page')['props'];
    expect($indice['avvisi_ritenute_gia_versate'])->toBe([[
        'delega_id' => $seconda->id,
        'messaggio' => "La ritenuta della fattura n. FT-1 di {$ctx[3]->ragione_sociale} è stata versata due volte: € 800,00 in più all'Erario con la delega del "
            .$seconda->fresh()->data_versamento->format('d/m/Y').'. È un credito verso l\'Erario: si recupera in compensazione con un F24.',
    ]]);
});

it('la ritenuta parziale: versati € 31,73 con un pagamento poi stornato, rifatto con € 32,00, la delega nuova è di € 0,27', function () {
    [$ctx, $fattura] = rgvScenario(1000.00);
    expect((int) $fattura->importo_ritenuta)->toBe(4000)->and((int) $fattura->netto_a_pagare)->toBe(118000);
    // Il primo pagamento copre € 936,00 (la nota senza ritenuta ne aveva compensati € 244,00): ritenuta € 40,00 × 936 / 1.180 = € 31,73.
    $primo = rgvPaga($ctx, $fattura, [[$fattura->id, 93600]]);
    expect((int) $primo->importo_ritenuta)->toBe(3173);
    rgvGeneraEVersa($this, $ctx);
    rgvStorna($this, $ctx, $primo);

    // Rifatto per € 944,00: ritenuta € 40,00 × 944 / 1.180 = € 32,00; già versati € 31,73.
    $rifatto = rgvPaga($ctx, $fattura, [[$fattura->id, 94400]]);
    expect((int) $rifatto->importo_ritenuta)->toBe(3200)->and(rgvScoperte($ctx))->toBe(27);
    rgvGenera($this, $ctx);
    expect(rgvAperte($ctx))->toBe([['bozza', 27]]);
    // La delega nuova porta solo la differenza: non avvisa di una ritenuta già versata.
    expect(DelegaF24::where('condominio_id', $ctx[0]->id)->aperte()->sole()->avvisiRitenuteGiaVersate())->toBe([]);
});

it('due fatture con la ritenuta in un bonifico, versato e stornato: il pagamento rifatto di tutte e due riconosce le due ritenute, quello di una sola la sua', function () {
    [$ctx, $a] = rgvScenario(10000.00);
    $b = rgvFattura($ctx, 5000.00, 'FT-2');
    expect((int) $a->importo_ritenuta)->toBe(40000)->and((int) $b->importo_ritenuta)->toBe(20000);
    $primo = rgvPaga($ctx, $a, [[$a->id, (int) $a->netto_a_pagare], [$b->id, (int) $b->netto_a_pagare]]);
    expect((int) $primo->importo_ritenuta)->toBe(60000);
    rgvGeneraEVersa($this, $ctx);
    rgvStorna($this, $ctx, $primo);

    // Rifatta solo la prima: riconosciuti € 400,00; la seconda, non rifatta, resta un credito e non chiede niente.
    $soloA = rgvPaga($ctx, $a);
    expect(rgvScoperte($ctx))->toBe(0);
    rgvStorna($this, $ctx, $soloA);

    // Rifatte tutte e due in un bonifico: € 600,00 riconosciuti.
    rgvPaga($ctx, $a, [[$a->id, (int) $a->netto_a_pagare], [$b->id, (int) $b->netto_a_pagare]]);
    expect(rgvScoperte($ctx))->toBe(0);
    rgvGenera($this, $ctx);
    expect(rgvAperte($ctx))->toBe([])->and(rgvErario($ctx[0]->id))->toBe(0);
});

it('il pagamento rifatto nell\'esercizio dopo (dicembre, poi gennaio): il riconoscimento vale anche con il mese e l\'anno diversi', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-10 10:00', 'Europe/Rome'));
    [$ctx, $fattura] = rgvScenario();
    $ctx[1]->update(['data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    $primo = rgvPaga($ctx, $fattura, null, '2026-12-10');
    rgvGeneraEVersa($this, $ctx);
    rgvStorna($this, $ctx, $primo);

    $this->travelTo(\Carbon\Carbon::parse('2027-01-12 10:00', 'Europe/Rome'));
    $nuovo = Esercizio::factory()->create(['condominio_id' => $ctx[0]->id, 'nome' => '2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    DB::table('esercizio_gestione')->insertOrIgnore(['esercizio_id' => $nuovo->id, 'gestione_id' => $ctx[2]->id]);
    (new PagamentoFornitoreService)->registraPagamento(datiPagamento($ctx, $fattura->fresh(), ['data_pagamento' => '2027-01-12', 'esercizio_id' => $nuovo->id]));

    expect(rgvScoperte($ctx))->toBe(0);
    rgvGenera($this, $ctx);
    expect(rgvAperte($ctx))->toBe([])->and(rgvErario($ctx[0]->id))->toBe(0);
});

/*
 * Lo stesso documento dopo lo storno della fattura: la fattura sbagliata già pagata si corregge stornando il pagamento e la fattura,
 * registrandola di nuovo e pagandola di nuovo. Il documento è lo stesso (fornitore, numero e data): la fattura stornata e la fattura viva
 * con la stessa chiave. La ritenuta versata con il pagamento della stornata si riconosce al pagamento della viva, mai oltre la ritenuta
 * della viva; il numero di un altro fornitore o di un altro condominio non si lega.
 */

/** Lo storno della fattura dalla pagina: passa, e la fattura è stornata. */
function rgvStornaFattura($test, array $ctx, FatturaPassiva $fattura)
{
    $risposta = $test->actingAs($test->admin)->from(route('admin.gestionale.fatture.index', $ctx[0]->id))
        ->post(route('admin.gestionale.fatture.storno', [$ctx[0]->id, $fattura->id]))
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($fattura->fresh()->stato_pagamento->value)->toBe('stornata');

    return $risposta;
}

/** Il primo giro: FT-1 pagata, la ritenuta versata, il pagamento stornato, la fattura stornata. */
function rgvVersataEStornata($test): array
{
    [$ctx, $fattura] = rgvScenario();
    $primo = rgvPaga($ctx, $fattura);
    $delega = rgvGeneraEVersa($test, $ctx);
    rgvStorna($test, $ctx, $primo);

    return [$ctx, $fattura, $delega];
}

it('la fattura stornata e registrata di nuovo con lo stesso numero e la stessa data: il pagamento nuovo riconosce la ritenuta già versata', function () {
    [$ctx, $fattura, $delega] = rgvVersataEStornata($this);
    $versata = $delega->data_versamento->format('d/m/Y');

    // Allo storno della fattura il messaggio dice la cifra, e che cosa succede registrandola di nuovo.
    rgvStornaFattura($this, $ctx, $fattura)->assertSessionHas('message', fn ($m) => $m['type'] === 'warning'
        && str_contains($m['message'], "La ritenuta di € 800,00 di questa fattura è già stata versata con la delega F24 del {$versata}: se registri di nuovo la fattura "
            .'con lo stesso numero, la stessa data e la ritenuta, il suo pagamento la riconosce e non entra in una delega nuova; con un altro numero, un\'altra '
            .'data o senza la ritenuta non la riconosce, e la ritenuta versata resta un credito verso l\'Erario.'));

    $nuova = rgvFattura($ctx, 20000.00, 'FT-1');
    expect($nuova->id)->not->toBe($fattura->id)->and((int) $nuova->importo_ritenuta)->toBe(80000);
    $pagamento = rgvPaga($ctx, $nuova);

    $lettura = app(\App\Services\Gestionale\F24\RitenuteGiaVersateDelleFatture::class)->leggi($ctx[0]->id);
    expect($lettura['riconosciuta'])->toBe([$pagamento->id => 80000])
        ->and($lettura['versata'])->toBe([$nuova->id => 80000])
        ->and($lettura['versata_in_piu'])->toBe([])
        ->and(rgvScoperte($ctx))->toBe(0);
    rgvGenera($this, $ctx);
    expect(rgvAperte($ctx))->toBe([])->and(rgvErario($ctx[0]->id))->toBe(0);

    // La fattura viva: pagata, con la ritenuta all'Erario; la situazione patrimoniale non ha ritenute da versare.
    $pagato = app(PagatoAllaData::class)->perFatture($ctx[0]->id, \App\Helpers\DateHelper::oggiUtente());
    expect($pagato[$nuova->id]['pagato'])->toBe(2440000)->and($pagato[$nuova->id]['ritenute_da_versare'])->toBe(0)
        // La stornata e la sua nota si annullano: niente pagato, niente ritenuta da versare (la nota toglie la ritenuta dall'Erario).
        ->and($pagato[$fattura->id]['pagato'])->toBe(0)->and($pagato[$fattura->id]['ritenute_da_versare'])->toBe(0)
        ->and(collect($pagato)->sum('ritenute_da_versare'))->toBe(0)
        ->and(collect($pagato)->sum('da_pagare'))->toBe(0)
        ->and(app(StatoPatrimonialePaginaService::class)->costruisci($ctx[0], $ctx[1])['debiti']['erario_su_fatture_non_pagate'])->toBe(0);
});

it('una delega nata prima con la ritenuta intera del pagamento della fattura registrata di nuovo avvisa', function () {
    [$ctx, $fattura, $delega] = rgvVersataEStornata($this);
    rgvStornaFattura($this, $ctx, $fattura);
    $nuova = rgvFattura($ctx, 20000.00, 'FT-1');
    $pagamento = rgvPaga($ctx, $nuova);

    $bozza = DelegaF24::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'condominio_id' => $ctx[0]->id, 'esercizio_id' => $ctx[1]->id, 'stato' => StatoDelegaF24::CONFERMATA,
        'plafond' => 'soglia_500_tre_finestre', 'data_scadenza' => now()->addMonth()->day(16)->toDateString(), 'cf_contribuente' => '80012345678', 'denominazione_contribuente' => 'X',
        'totale_debito' => 80000, 'saldo' => 80000, 'motivo_codice' => 'termine_di_legge']);
    \App\Models\Gestionale\RigaF24::create(['delega_f24_id' => $bozza->id, 'ordine' => 1, 'sezione' => 'erario', 'codice_tributo' => '1019',
        'rateazione_mese_rif' => sprintf('00%02d', (int) substr(\App\Helpers\DateHelper::oggiUtente(), 5, 2)), 'anno_riferimento' => substr(\App\Helpers\DateHelper::oggiUtente(), 0, 4), 'importo_debito' => 80000])
        ->pagamenti()->attach($pagamento->id, ['importo' => 80000]);

    expect($bozza->avvisiRitenuteGiaVersate())->toBe(["La ritenuta della fattura n. FT-1 di {$ctx[3]->ragione_sociale} è già stata versata con la delega del "
        .$delega->data_versamento->format('d/m/Y').' (il pagamento è stato poi stornato): non versarla di nuovo.']);
});

it('registrata di nuovo con una ritenuta più bassa: si riconosce la ritenuta della fattura nuova, e la parte in più è un credito verso l\'Erario che lo scadenzario dice', function () {
    [$ctx, $fattura, $delega] = rgvVersataEStornata($this);
    rgvStornaFattura($this, $ctx, $fattura);
    // € 10.000,00 × 4 % = € 400,00 di ritenuta; versati € 800,00.
    $nuova = rgvFattura($ctx, 10000.00, 'FT-1');
    expect((int) $nuova->importo_ritenuta)->toBe(40000);
    $pagamento = rgvPaga($ctx, $nuova);

    $lettura = app(\App\Services\Gestionale\F24\RitenuteGiaVersateDelleFatture::class)->leggi($ctx[0]->id);
    expect($lettura['riconosciuta'])->toBe([$pagamento->id => 40000])->and($lettura['versata'])->toBe([$nuova->id => 40000])
        ->and(rgvScoperte($ctx))->toBe(0);

    $indice = $this->actingAs($this->admin)->get(route('admin.gestionale.f24.index', $ctx[0]->id))->assertOk()->viewData('page')['props'];
    expect($indice['avvisi_ritenute_gia_versate'])->toBe([[
        'delega_id' => $delega->id,
        'messaggio' => "La ritenuta della fattura n. FT-1 di {$ctx[3]->ragione_sociale} è di € 400,00, e con la delega del ".$delega->data_versamento->format('d/m/Y')
            .' ne sono stati versati € 800,00 per la stessa fattura registrata prima e poi stornata: € 400,00 in più all\'Erario. È un credito verso l\'Erario: si recupera in compensazione con un F24.',
    ]]);
    expect(app(PagatoAllaData::class)->perFatture($ctx[0]->id, \App\Helpers\DateHelper::oggiUtente())[$nuova->id]['ritenute_da_versare'])->toBe(0);
});

it('registrata di nuovo con una ritenuta più alta: si riconoscono gli € 800,00 versati, e la delega nuova porta solo i € 400,00 che mancano', function () {
    [$ctx, $fattura] = rgvVersataEStornata($this);
    rgvStornaFattura($this, $ctx, $fattura);
    // € 30.000,00 × 4 % = € 1.200,00 di ritenuta; versati € 800,00.
    $nuova = rgvFattura($ctx, 30000.00, 'FT-1');
    expect((int) $nuova->importo_ritenuta)->toBe(120000);
    $pagamento = rgvPaga($ctx, $nuova);

    expect(app(\App\Services\Gestionale\F24\RitenuteGiaVersateDelleFatture::class)->leggi($ctx[0]->id)['riconosciuta'])->toBe([$pagamento->id => 80000])
        ->and(rgvScoperte($ctx))->toBe(40000);
    rgvGenera($this, $ctx);
    expect(rgvAperte($ctx))->toBe([['bozza', 40000]])
        ->and(app(PagatoAllaData::class)->perFatture($ctx[0]->id, \App\Helpers\DateHelper::oggiUtente())[$nuova->id]['ritenute_da_versare'])->toBe(40000);
});

it('due volte di fila storno e registrazione di nuovo: la ritenuta si riconosce una volta sola, al pagamento della terza', function () {
    [$ctx, $fattura] = rgvVersataEStornata($this);
    rgvStornaFattura($this, $ctx, $fattura);
    $seconda = rgvFattura($ctx, 20000.00, 'FT-1');
    $pagSeconda = rgvPaga($ctx, $seconda);
    expect(rgvScoperte($ctx))->toBe(0);
    rgvStorna($this, $ctx, $pagSeconda);

    // La seconda non ha versato niente da sé, ma il documento sì: lo storno lo dice.
    rgvStornaFattura($this, $ctx, $seconda)->assertSessionHas('message', fn ($m) => $m['type'] === 'warning' && str_contains($m['message'], 'La ritenuta di € 800,00 di questa fattura è già stata versata'));
    $terza = rgvFattura($ctx, 20000.00, 'FT-1');
    $pagTerza = rgvPaga($ctx, $terza);

    $lettura = app(\App\Services\Gestionale\F24\RitenuteGiaVersateDelleFatture::class)->leggi($ctx[0]->id);
    expect($lettura['riconosciuta'])->toBe([$pagTerza->id => 80000])->and($lettura['versata'])->toBe([$terza->id => 80000])
        ->and(rgvScoperte($ctx))->toBe(0);
    rgvGenera($this, $ctx);
    expect(rgvAperte($ctx))->toBe([])->and(rgvErario($ctx[0]->id))->toBe(0);
});

it('registrata di nuovo con un altro numero: il riconoscimento non c\'è, e la ritenuta si chiede alla fattura nuova', function () {
    [$ctx, $fattura] = rgvVersataEStornata($this);
    rgvStornaFattura($this, $ctx, $fattura);
    rgvPaga($ctx, rgvFattura($ctx, 20000.00, 'FT-1/A'));
    expect(rgvScoperte($ctx))->toBe(80000);
});

it('lo stesso numero e la stessa data di un altro fornitore o in un altro condominio non si legano alla fattura stornata', function () {
    [$ctx, $fattura] = rgvVersataEStornata($this);
    rgvStornaFattura($this, $ctx, $fattura);

    // Un altro fornitore, nello stesso condominio, con la stessa FT-1 e la stessa data.
    $altroId = DB::table('fornitori')->insertGetId(['ragione_sociale' => 'Altra Ditta Srl', 'soggetto_ritenuta' => true, 'ritenuta_decisa_il' => now(),
        'perc_imponibile_ritenuta' => 100, 'perc_ritenuta' => 4, 'tipo_ritenuta' => 'appalto_4', 'natura_percipiente' => 'persona_fisica_irpef',
        'giorni_scadenza' => 30, 'modalita_pagamento_default' => 'bonifico', 'created_at' => now(), 'updated_at' => now()]);
    $ctxAltro = $ctx;
    $ctxAltro[3] = \App\Models\Fornitore::find($altroId);
    rgvPaga($ctxAltro, rgvFattura($ctxAltro, 20000.00, 'FT-1'));
    expect(rgvScoperte($ctx))->toBe(80000);

    // Lo stesso fornitore in un altro condominio, con la stessa FT-1 e la stessa data.
    $ctx2 = setupPagamentiService();
    $ctx2[3] = $ctx[3];
    $ctx2[0]->update(['codice_fiscale' => '80012345679']);
    rgvPaga($ctx2, rgvFattura($ctx2, 20000.00, 'FT-1'));
    expect(rgvScoperte($ctx2))->toBe(80000);
});

it('due metà, la prima versata e stornata, la seconda non ancora in una delega: il riconoscimento va al pagamento rifatto, non alla seconda metà', function () {
    [$ctx, $fattura] = rgvScenario();
    $meta = (int) ($fattura->netto_a_pagare / 2);
    $p1 = rgvPaga($ctx, $fattura, [[$fattura->id, $meta]], now()->subDays(40)->toDateString());
    rgvGeneraEVersa($this, $ctx);
    $p2 = rgvPaga($ctx, $fattura, [[$fattura->id, $meta]], now()->subDays(5)->toDateString());
    rgvStorna($this, $ctx, $p1);
    $p1b = rgvPaga($ctx, $fattura, [[$fattura->id, $meta]], \App\Helpers\DateHelper::oggiUtente());

    expect(app(\App\Services\Gestionale\F24\RitenuteGiaVersateDelleFatture::class)->leggi($ctx[0]->id)['riconosciuta'])->toBe([$p1b->id => 40000]);
    $scoperte = app(GeneraDelegheF24Action::class)->ritenuteDaVersare($ctx[0]);
    expect($scoperte->map(fn ($r) => [$r['pagamento']->id, (int) $r['importo']])->values()->all())->toBe([[$p2->id, 40000]]);
});

it('il rendiconto del 2026 non cambia quando la fattura stornata nel 2026 si registra di nuovo nel 2027: gli € 800,00 versati restano nel 2026', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-12-10 10:00', 'Europe/Rome'));
    [$ctx, $fattura] = rgvScenario();
    $ctx[1]->update(['data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    $primo = rgvPaga($ctx, $fattura, null, '2026-12-10');
    rgvGeneraEVersa($this, $ctx);
    rgvStorna($this, $ctx, $primo);
    rgvStornaFattura($this, $ctx, $fattura);
    $prima = app(PagatoAllaData::class)->perFatture($ctx[0]->id, '2026-12-31', $ctx[1]->id);
    // La stornata ha la ritenuta versata come pagato: € 800,00, da pagare € 24.400,00 − € 800,00 = € 23.600,00; la nota € −24.400,00.
    expect($prima[$fattura->id]['pagato'])->toBe(80000)->and($prima[$fattura->id]['da_pagare'])->toBe(2360000)
        ->and($prima[$fattura->id]['ritenute_da_versare'])->toBe(0);

    $this->travelTo(\Carbon\Carbon::parse('2027-01-12 10:00', 'Europe/Rome'));
    $nuovo = Esercizio::factory()->create(['condominio_id' => $ctx[0]->id, 'nome' => '2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    DB::table('esercizio_gestione')->insertOrIgnore(['esercizio_id' => $nuovo->id, 'gestione_id' => $ctx[2]->id]);
    $ctx2 = $ctx;
    $ctx2[1] = $nuovo;
    $viva = registraFatturaServiceTest($ctx2, ['applica_ritenuta' => true, 'numero_documento' => 'FT-1', 'data_documento' => '2026-12-10', 'data_scadenza' => '2027-01-31',
        'data_registrazione' => '2027-01-12', 'data_competenza' => '2027-01-12',
        'righe' => [['descrizione' => 'Manutenzione', 'importo_imponibile' => 20000.00, 'aliquota_iva' => 22, 'conto_id' => $ctx[5]->id, 'is_sopravvenienza' => false]]]);

    $dopo = app(PagatoAllaData::class)->perFatture($ctx[0]->id, '2026-12-31', $ctx[1]->id);
    expect($dopo)->not->toHaveKey($viva->id)
        ->and($dopo[$fattura->id]['pagato'])->toBe($prima[$fattura->id]['pagato'])
        ->and(collect($dopo)->sum('da_pagare'))->toBe(collect($prima)->sum('da_pagare'));
    // Nel 2027 la viva ha la ritenuta già all'Erario: pagato € 800,00, nessuna ritenuta da versare; pagata, il riconoscimento.
    expect(app(PagatoAllaData::class)->perFatture($ctx[0]->id, '2027-01-31', $nuovo->id)[$viva->id]['ritenute_da_versare'])->toBe(0);
    rgvPaga($ctx2, $viva, null, '2027-01-12');
    expect(rgvScoperte($ctx))->toBe(0);
});

it('due storni di fila: la lettura a una data fra i due lega la prima stornata alla seconda, viva a quella data', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-10-01 10:00', 'Europe/Rome'));
    [$ctx, $prima] = rgvScenario();
    $ctx[1]->update(['data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    $p1 = rgvPaga($ctx, $prima);
    rgvGeneraEVersa($this, $ctx);
    rgvStorna($this, $ctx, $p1);
    rgvStornaFattura($this, $ctx, $prima);
    $nuova = fn () => registraFatturaServiceTest($ctx, ['applica_ritenuta' => true, 'numero_documento' => 'FT-1', 'data_documento' => '2026-10-01', 'data_scadenza' => '2026-11-01',
        'righe' => [['descrizione' => 'Manutenzione', 'importo_imponibile' => 20000.00, 'aliquota_iva' => 22, 'conto_id' => $ctx[5]->id, 'is_sopravvenienza' => false]]]);

    $this->travelTo(\Carbon\Carbon::parse('2026-10-10 10:00', 'Europe/Rome'));
    $seconda = $nuova();
    $p2 = rgvPaga($ctx, $seconda, null, '2026-10-10');
    $allora = app(PagatoAllaData::class)->perFatture($ctx[0]->id, '2026-10-12')[$seconda->id];
    expect($allora['pagato'])->toBe(2440000)->and($allora['ritenute_da_versare'])->toBe(0);

    $this->travelTo(\Carbon\Carbon::parse('2026-10-15 10:00', 'Europe/Rome'));
    rgvStorna($this, $ctx, $p2);
    rgvStornaFattura($this, $ctx, $seconda);
    $this->travelTo(\Carbon\Carbon::parse('2026-10-20 10:00', 'Europe/Rome'));
    rgvPaga($ctx, $nuova(), null, '2026-10-20');

    // Letta dopo, la data del 12/10 dice lo stesso: al 12/10 la seconda era la viva, con la ritenuta riconosciuta.
    $ora = app(PagatoAllaData::class)->perFatture($ctx[0]->id, '2026-10-12')[$seconda->id];
    expect([$ora['pagato'], $ora['ritenute_da_versare']])->toBe([$allora['pagato'], $allora['ritenute_da_versare']])
        ->and(app(\App\Services\Gestionale\F24\RitenuteGiaVersateDelleFatture::class)->leggi($ctx[0]->id, '2026-10-12')['riconosciuta'])->toBe([$p2->id => 80000])
        ->and(rgvScoperte($ctx))->toBe(0);
});
