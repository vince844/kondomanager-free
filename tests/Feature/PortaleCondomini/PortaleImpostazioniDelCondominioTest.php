<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La sezione «Il portale dei condòmini» delle impostazioni del condominio (1.13.0-beta.5, tappa 13; decisione 1505): l'interruttore «I condòmini
 * vedono la loro posizione», spento di serie, e «Il conto per i bonifici», nessuno di serie, scelto solo fra i conti delle casse di quel condominio
 * (`ContoCorrente` è polimorfico: il conto di un fornitore o di un altro condominio si rifiuta). Il cambio resta nel registro delle modifiche.
 */

use App\Models\ContoCorrente;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\ContoContabile;
use App\Models\ImpostazioniCondominio;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../Gestionale/Support/ScenariPassaggi.php';
require_once __DIR__ . '/../Gestionale/AddebitiScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    adbAdmin($this);
});

/** Il conto corrente di una cassa del condominio. */
function picConto(int $condominioId, string $iban, bool $predefinito = false): ContoCorrente
{
    $cc = ContoContabile::create(['condominio_id' => $condominioId, 'codice' => '10.' . random_int(10, 99), 'nome' => 'Banca', 'tipo' => 'attivo', 'ruolo' => 'banca', 'categoria' => 'liquidita']);
    $cassa = Cassa::create(['condominio_id' => $condominioId, 'conto_contabile_id' => $cc->id, 'nome' => 'Banca', 'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 0]);

    return ContoCorrente::forceCreate(['contable_type' => $cassa->getMorphClass(), 'contable_id' => $cassa->id, 'intestatario' => 'Condominio', 'iban' => $iban,
        'istituto' => 'Banca di prova', 'predefinito' => $predefinito]);
}

function picPagina($test, $condominio): array
{
    return $test->actingAs($test->user)->get(route('admin.gestionale.impostazioni.index', $condominio))->assertOk()->viewData('page')['props']['portale'];
}

test('di serie l\'interruttore è spento e nessun conto è scelto; il menu ha solo i conti delle casse del condominio', function () {
    $s = ruScenario('rata_zero', 0, genera: false);
    $mio = picConto($s['c']->id, 'IT60X0542811101000000123456', true);
    picConto(ruScenario('rata_zero', 0, genera: false)['c']->id, 'IT02A0300203280000400162854');

    $portale = picPagina($this, $s['c']);

    expect($portale['mostra_situazione'])->toBeFalse()
        ->and($portale['conto_corrente_id'])->toBeNull()
        ->and($portale['conti'])->toBe([['value' => (string) $mio->id, 'label' => 'Banca di prova · IT60 X054 2811 1010 0000 0123 456 (predefinito)']])
        ->and($portale['adesso']['spento'])->toBe('Adesso: nessun condòmino di ' . $s['c']->nome . ' vede cifre nel portale.')
        ->and(ImpostazioniCondominio::delCondominio($s['c']->id)->perIlPortale())->toBe(['mostra_situazione' => false, 'conto_corrente_id' => null, 'usa_credito' => true, 'segnalazioni' => true]);
});

test('«Salva» accende l\'interruttore e sceglie il conto del condominio, e il cambio resta nel registro delle modifiche', function () {
    $s = ruScenario('rata_zero', 0, genera: false);
    $mio = picConto($s['c']->id, 'IT60X0542811101000000123456');

    $this->actingAs($this->user)->patch(route('admin.gestionale.impostazioni.portale', $s['c']), [
        'portale_mostra_situazione' => true, 'portale_conto_corrente_id' => $mio->id,
    ])->assertSessionHasNoErrors();

    expect(ImpostazioniCondominio::delCondominio($s['c']->id)->perIlPortale())->toBe(['mostra_situazione' => true, 'conto_corrente_id' => $mio->id, 'usa_credito' => true, 'segnalazioni' => true])
        ->and(collect(DB::table('registro_modifiche')->get())->contains(fn ($r) => str_contains((string) json_encode($r), 'portale_conto_corrente_id')))->toBeTrue();
});

test('il conto di un altro condominio o di un fornitore si rifiuta, e non si salva niente', function () {
    $s = ruScenario('rata_zero', 0, genera: false);
    $altro = picConto(ruScenario('rata_zero', 0, genera: false)['c']->id, 'IT02A0300203280000400162854');
    $fornitore = ContoCorrente::forceCreate(['contable_type' => 'fornitore', 'contable_id' => 1, 'intestatario' => 'Impresa', 'iban' => 'IT40S0542811101000000123456', 'predefinito' => true]);

    foreach ([$altro->id, $fornitore->id] as $id) {
        $this->actingAs($this->user)->patch(route('admin.gestionale.impostazioni.portale', $s['c']), [
            'portale_mostra_situazione' => true, 'portale_conto_corrente_id' => $id,
        ])->assertSessionHasErrors(['portale_conto_corrente_id' => 'Il conto per i bonifici dev\'essere un conto di una cassa di questo condominio.']);
    }

    expect(ImpostazioniCondominio::query()->where('condominio_id', $s['c']->id)->exists())->toBeFalse();
});
