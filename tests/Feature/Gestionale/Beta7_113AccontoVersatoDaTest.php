<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'acconto con «Versato da». Bianchi non ha rate nella gestione e il bonifico di € 200,00 lo fa Rossi: prima il modulo faceva scegliere Rossi e la scelta
 * si perdeva, e l'acconto risultava versato da Bianchi. Ora chi ha versato arriva dove arriva per un incasso di rate, e l'acconto resta di Bianchi.
 */

use App\Models\Anagrafica;
use App\Models\Gestionale\ScritturaContabile;
use App\Services\Gestionale\AccontiDellePersone;
use App\Services\Gestionale\ChiDellaScrittura;
use App\Services\Gestionale\IncassoRateService;
use App\Services\Gestionale\Ricevute\RicevutaIncasso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Beta52VoceEntrataScenari.php';
require_once __DIR__.'/Beta3_113StagioneScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
    $this->s = bstCaso($this, ['stagione' => ['2026-01-01', '2026-12-31'], 'rate' => 4, 'prima_scadenza' => '2026-02-15', 'preventivo' => 240000]);
    $this->travelTo('2027-04-20 10:00:00');
});

/** «Registra l'acconto di € 200,00» per Bianchi, dalla rotta della pagina. */
function b7avVersa($test, ?int $versatoDa, string $chi = 'bianchi')
{
    $s = $test->s;

    return $test->actingAs($test->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'acconto' => true, 'pagante_id' => $s['persone'][$chi]->id, 'versato_da_id' => $versatoDa, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2027-04-20',
        'importo_totale' => '200.00', 'descrizione' => 'Bonifico', 'gestione_id' => $s['ordinaria']->id, 'dettaglio_pagamenti' => [],
    ]);
}

function b7avAcconto($test): ScritturaContabile
{
    return ScritturaContabile::with(['righe.anagrafica', 'righe.cassa', 'righe.riferimento', 'figlie.righe.anagrafica', 'gestione'])
        ->where('condominio_id', $test->s['c']->id)->where('tipo_movimento', 'incasso_rata')->latest('id')->first();
}

it('l\'acconto è di Bianchi, e le righe dicono che l\'ha versato Rossi', function () {
    [$bianchi, $rossi] = [$this->s['persone']['bianchi'], $this->s['persone']['rossi']];
    b7avVersa($this, $rossi->id)->assertSessionHasNoErrors()->assertRedirect();
    $acconto = b7avAcconto($this);
    [$cassa, $avere] = [$acconto->righe->firstWhere('tipo_riga', 'dare'), $acconto->righe->firstWhere('tipo_riga', 'avere')];

    expect($cassa->note)->toBe("Acconto versato da {$rossi->nome} per conto di {$bianchi->nome}")
        ->and((int) $cassa->importo)->toBe(20000)
        ->and([(int) $avere->anagrafica_id, $avere->riferimento_type, (int) $avere->riferimento_id])->toBe([$bianchi->id, Anagrafica::class, $rossi->id])
        ->and($avere->note)->toEndWith(", versato da {$rossi->nome}")
        ->and(app(AccontiDellePersone::class)->saldoDi((int) $this->s['c']->id, $bianchi->id))->toBe(20000)
        ->and(app(AccontiDellePersone::class)->saldoDi((int) $this->s['c']->id, $rossi->id))->toBe(0)
        ->and(session('message.message'))->toContain("Acconto di € 200,00 di {$bianchi->nome}, versato da {$rossi->nome}, registrato");
});

it('l\'elenco degli incassi, il giornale, la ricevuta e i due estratti conto lo dicono come per un incasso di rate', function () {
    [$bianchi, $rossi] = [$this->s['persone']['bianchi'], $this->s['persone']['rossi']];
    b7avVersa($this, $rossi->id)->assertSessionHasNoErrors();
    $acconto = b7avAcconto($this);
    $riga = app(IncassoRateService::class)->formatMovimentoForFrontend($acconto);
    $ricevuta = app(RicevutaIncasso::class)->per($acconto);
    $estratto = fn (Anagrafica $a) => $this->actingAs($this->user)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$this->s['c'], $a]))->assertOk()->viewData('page')['props'];
    [$suo, $diRossi] = [$estratto($bianchi), $estratto($rossi)];

    expect([$riga['pagante']['principale'], $riga['pagante']['versato_da'], $riga['acconto']])->toBe([$bianchi->nome, $rossi->nome, true])
        ->and(ChiDellaScrittura::di($acconto))->toBe("{$rossi->nome} per conto di {$bianchi->nome}")
        ->and(collect(app(\App\Services\Gestionale\RegistroContabilitaService::class)->registro($this->s['e27']))->pluck('controparte')->all())->toBe(["{$rossi->nome} per conto di {$bianchi->nome}"])
        ->and([$ricevuta['posizione']['id'], $ricevuta['versato_da']['id'], $ricevuta['acconto']['importo']])->toBe([$bianchi->id, $rossi->id, 20000])
        ->and(collect($suo['timeline'])->pluck('note')->filter()->implode(' | '))->toContain("versato da {$rossi->nome}")
        ->and($suo['versamenti_per_altri'])->toBe([])
        ->and($diRossi['versamenti_per_altri'])->toHaveCount(1)
        ->and($diRossi['versamenti_per_altri'][0])->toMatchArray(['per_conto_di' => $bianchi->nome, 'importo_formattato' => '€ 200,00', 'stornato' => false])
        // Il conto di Rossi non cambia: la riga non è sua.
        ->and(collect($diRossi['timeline'])->where('scrittura_id', $acconto->id))->toBeEmpty();
});

it('lo storno toglie l\'acconto a Bianchi, e l\'estratto conto di Rossi segna il versamento stornato', function () {
    [$bianchi, $rossi] = [$this->s['persone']['bianchi'], $this->s['persone']['rossi']];
    b7avVersa($this, $rossi->id)->assertSessionHasNoErrors();
    $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.storno', [$this->s['c'], b7avAcconto($this)]), ['natura_storno' => 'errore_registrazione'])->assertSessionHasNoErrors();

    expect(app(AccontiDellePersone::class)->saldoDi((int) $this->s['c']->id, $bianchi->id))->toBe(0)
        ->and(app(\App\Services\Gestionale\VersamentiPerContoDiAltri::class)->per($this->s['c'], $rossi)[0]['stornato'])->toBeTrue();
});

it('senza «Versato da», o con la stessa persona, l\'acconto è quello di prima; una persona di un altro condominio è rifiutata', function () {
    $bianchi = $this->s['persone']['bianchi'];
    foreach ([null, $bianchi->id] as $versatoDa) {
        b7avVersa($this, $versatoDa)->assertSessionHasNoErrors();
        $righe = b7avAcconto($this)->righe;
        expect($righe->firstWhere('tipo_riga', 'dare')->note)->toBe("Acconto di {$bianchi->nome}")
            ->and($righe->firstWhere('tipo_riga', 'avere')->riferimento_id)->toBeNull()
            ->and($righe->firstWhere('tipo_riga', 'avere')->note)->not->toContain('versato da');
    }
    $prima = DB::table('scritture_contabili')->count();
    b7avVersa($this, Anagrafica::factory()->create()->id)->assertSessionHasErrors('versato_da_id');
    expect(DB::table('scritture_contabili')->count())->toBe($prima);
});
