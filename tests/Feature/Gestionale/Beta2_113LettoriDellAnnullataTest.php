<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 2 (A5) — i lettori di «annullata». Con l'incasso in un esercizio approvato o bloccato lo storno non segna l'originale
 * «annullata» (decisione 1081): l'originale resta «registrata» e lo storno si riconosce dalla rettifica figlia con la causale «Storno: »
 * (`StornoIncassoRateAction::giaStornata`). Ogni lettore che guardava solo lo stato va riletto con l'originale «registrata» in un anno chiuso.
 *
 * Il caso (K85 della tabella): Bianca, una rata da € 300,00 con scadenza 30/11/2026, versata il 10/12/2026; il 2026 bloccato, il 2027 in corso; il
 * 15/01/2027 l'incasso si storna come errore di registrazione, e la rettifica va nel 2027 al suo primo giorno (decisione 1096).
 */

use App\Models\Esercizio;
use App\Models\User;
use App\Services\Gestionale\RegistroContabilitaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/LetturaDebitiProva.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
});

/** Il caso K85: l'incasso del 10/12/2026 stornato il 15/01/2027 con il 2026 bloccato. */
function lanK85($test, string $stato = 'bloccato'): array
{
    $test->travelTo('2026-10-30 09:00:00');
    $s = lcdScenario(['B' => ['bianca', 1000]], 1, 'prima_rata', [], 30000, '2026-11-30', 30);
    $test->travelTo('2026-11-01 10:00:00');
    lcdEmetti($test, $s, [1], '2026-11-01');
    $test->travelTo('2026-12-10 10:00:00');
    $s['incasso'] = lcdIncassa($test, $s, 'bianca', [lcdQuota($s, 'bianca', 1) => 30000], '2026-12-10');

    $s['e2027'] = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    legaAEsercizio($s['e2027'], $s['g']->id);
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => $stato]);
    $test->travelTo('2027-01-15 11:00:00');
    lcdStorna($test, $s, $s['incasso'], ['natura_storno' => 'errore_registrazione']);
    $s['rettifica'] = (int) DB::table('scritture_contabili')->where('scrittura_padre_id', $s['incasso'])->where('tipo_movimento', 'rettifica')->value('id');

    return $s;
}

it('K85, il registro di contabilità del 2026 bloccato: l\'incasso stornato nel 2027 ha la marca «stornata» anche se resta «registrata»; il saldo del 2026 non cambia', function () {
    $s = lanK85($this);
    expect(DB::table('scritture_contabili')->where('id', $s['incasso'])->value('stato'))->toBe('registrata')
        ->and((int) DB::table('scritture_contabili')->where('id', $s['rettifica'])->value('esercizio_id'))->toBe((int) $s['e2027']->id);

    $del2026 = app(RegistroContabilitaService::class)->registroConRiepilogo(Esercizio::findOrFail($s['e']->id));
    $righe = collect($del2026['righe'])->where('scrittura_id', $s['incasso']);
    expect($righe)->not->toBeEmpty()
        ->and($righe->pluck('stornata')->unique()->values()->all())->toBe([true]);

    // Nel 2027 la rettifica è lo storno, non una scrittura stornata.
    $del2027 = app(RegistroContabilitaService::class)->registroConRiepilogo(Esercizio::findOrFail($s['e2027']->id));
    expect(collect($del2027['righe'])->where('scrittura_id', $s['rettifica'])->pluck('stornata')->unique()->values()->all())->toBe([false]);
});

it('K85, una rettifica che non è uno storno (la causale non comincia con «Storno: ») non segna stornata la sua madre', function () {
    $s = lanK85($this);
    DB::table('scritture_contabili')->where('id', $s['rettifica'])->update(['causale' => 'Riallineamento dei crediti']);

    $del2026 = app(RegistroContabilitaService::class)->registroConRiepilogo(Esercizio::findOrFail($s['e']->id));
    expect(collect($del2026['righe'])->where('scrittura_id', $s['incasso'])->pluck('stornata')->unique()->values()->all())->toBe([false]);
});

it('K85, la lettura dei debiti e l\'estratto conto di Bianca: dopo lo storno la rata torna da pagare una volta sola, come quando l\'incasso è «annullata» nel terminato', function () {
    $terminato = lanK85($this, 'terminato');
    $bloccato = lanK85($this, 'bloccato');
    $leggi = fn (array $s) => array_intersect_key(lcdRiga(lcdLeggi($s, 'bianca', '2027-01-31'), $s, 'B', 1), array_flip(['dovuto', 'versato', 'residuo']));

    // Nel terminato l'errore si storna alla sua data e l'incasso diventa «annullata»; nel bloccato resta «registrata» e la rettifica sta nel 2027.
    expect(DB::table('scritture_contabili')->where('id', $terminato['incasso'])->value('stato'))->toBe('annullata')
        ->and(DB::table('scritture_contabili')->where('id', $bloccato['incasso'])->value('stato'))->toBe('registrata')
        ->and($leggi($bloccato))->toBe($leggi($terminato))->and($leggi($bloccato)['residuo'])->toBe(30000)
        ->and(lcdEstratto($this, $bloccato, 'bianca'))->toBe(30000)->and(lcdEstratto($this, $terminato, 'bianca'))->toBe(30000);
});
