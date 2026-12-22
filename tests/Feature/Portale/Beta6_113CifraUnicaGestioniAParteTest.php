<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Le gestioni che si pagano a parte» (1.13.0-beta.6, Coda 1054, decisione 1611 (3)): una gestione col segno ha un bonifico suo, sul suo conto.
 *
 * Anna Rossi, il 17/12/2026: la rata 1 dell'ordinaria e la rata 1 dei lavori della facciata, € 100,00 ciascuna, entro il 05/01/2027. Di serie un
 * bonifico solo, € 200,00. Lo studio segna i lavori «a parte» con il conto della BCC (i lavori hanno un conto dedicato): il portale mostra due bonifici,
 * l'ordinaria (€ 100,00) sul conto del palazzo e i lavori (€ 100,00) sulla BCC; la Casa ha due voci; «Da pagare adesso» ha solo l'ordinaria; le rate dei
 * lavori sono `a_parte` nel grafico. Le rate dei due bonifici non si segnalano insieme.
 *
 * Il segno sta nella gestione (`portale_a_parte`, `portale_conto_corrente_id`, migrazione `2026_12_21_100000_add_portale_a_parte_to_gestioni`, nel
 * dataset di `UpgradeMigrationsRerunTest`); si salva con «Salva» della sezione «Il portale dei condòmini», e la gestione e il conto devono essere di
 * questo condominio.
 *
 * Cifre in centesimi. Prefisso `cug`.
 */

use App\Http\Controllers\Gestionale\Struttura\ImpostazioniCondominioController;
use App\Http\Controllers\Portale\BonificoDelPortaleController;
use App\Models\ContoCorrente;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestione;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;

require_once __DIR__ . '/../../Support/portaleCreditoPerGestione.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-12-17 10:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Notification::fake();
    adbAdmin($this);
});

afterEach(function () {
    Carbon::setTestNow();
});

/** Un conto corrente su una cassa nuova del condominio. */
function cugConto(int $condominioId, string $iban, string $banca): ContoCorrente
{
    // Il codice cresce a ogni conto: due conti dello stesso condominio non hanno mai lo stesso codice (con un numero a caso si ripeteva, una volta su sette).
    static $numero = 30;
    $cc = ContoContabile::create(['condominio_id' => $condominioId, 'codice' => '10.' . $numero++, 'nome' => $banca, 'tipo' => 'attivo', 'ruolo' => 'banca',
        'categoria' => 'liquidita']);
    $cassa = Cassa::create(['condominio_id' => $condominioId, 'conto_contabile_id' => $cc->id, 'nome' => $banca, 'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 0]);

    return ContoCorrente::forceCreate(['contable_type' => $cassa->getMorphClass(), 'contable_id' => $cassa->id, 'intestatario' => 'Condominio Via Roma', 'iban' => $iban,
        'istituto' => $banca]);
}

/** Anna con l'ordinaria e i lavori del 05/01, il conto del palazzo e il conto BCC; i lavori non ancora a parte. */
function cugAnna($test): array
{
    $s = pcgAnna('2027-01-05', 12);
    pcgEmetti($test, $s, [1]);
    $s['lavori'] = pcgLavori($test, $s, ['2027-01-05']);
    $s['ordinaria1'] = pcgPromemoria($s['piano'], 1);
    $s['lavori1'] = pcgPromemoria($s['lavori']['piano'], 1);
    $s['conto_palazzo'] = cugConto($s['c']->id, 'IT60X0542811101000000123456', 'Banca del palazzo');
    $s['bcc'] = cugConto($s['c']->id, 'IT02A0300203280000400162854', 'BCC');
    \App\Models\ImpostazioniCondominio::query()->where('condominio_id', $s['c']->id)->update(['portale_conto_corrente_id' => $s['conto_palazzo']->id]);

    return $s;
}

/** «Salva» della sezione del portale, con le righe delle gestioni. */
function cugSalva($test, array $s, array $gestioni)
{
    return $test->actingAs($test->user)->from(route('admin.gestionale.impostazioni.index', $s['c']))->patch(route('admin.gestionale.impostazioni.portale', $s['c']), [
        'portale_mostra_situazione' => true, 'portale_conto_corrente_id' => $s['conto_palazzo']->id, 'gestioni' => $gestioni,
    ]);
}

function cugPosizione($test, array $s): array
{
    return $test->actingAs($s['condomino'])->get(route('user.posizione', ['condominio' => $s['c']->id]))->assertOk()->viewData('page')['props']['posizione'];
}

test('la migrazione: due colonne sulla gestione, spenta e senza conto di serie', function () {
    expect(Schema::hasColumns('gestioni', ['portale_a_parte', 'portale_conto_corrente_id']))->toBeTrue();

    $s = pcgAnna('2027-01-05', 12);
    $g = Gestione::query()->findOrFail($s['g']->id);
    expect([$g->portale_a_parte, $g->portale_conto_corrente_id])->toBe([false, null]);
});

test('le impostazioni: la sezione elenca le gestioni aperte, «Salva» segna i lavori a parte con la BCC, e il cambio resta nel registro', function () {
    $s = cugAnna($this);
    $gestioni = $this->actingAs($this->user)->get(route('admin.gestionale.impostazioni.index', $s['c']))->assertOk()->viewData('page')['props']['portale']['gestioni'];
    expect(collect($gestioni)->map(fn ($g) => [$g['id'], $g['a_parte'], $g['conto_corrente_id']])->sortBy(0)->values()->all())
        ->toBe([[$s['g']->id, false, null], [$s['lavori']['g']->id, false, null]]);

    cugSalva($this, $s, [['id' => $s['lavori']['g']->id, 'a_parte' => true, 'conto_corrente_id' => $s['bcc']->id]])->assertSessionHasNoErrors();

    $lavori = $s['lavori']['g']->fresh();
    expect([$lavori->portale_a_parte, $lavori->portale_conto_corrente_id])->toBe([true, $s['bcc']->id])
        ->and([$s['g']->fresh()->portale_a_parte])->toBe([false])
        ->and(collect(DB::table('registro_modifiche')->get())->contains(fn ($r) => str_contains((string) json_encode($r), 'portale_a_parte')))->toBeTrue();

    // Spenta, torna al conto del palazzo: il suo conto si toglie.
    cugSalva($this, $s, [['id' => $s['lavori']['g']->id, 'a_parte' => false, 'conto_corrente_id' => $s['bcc']->id]])->assertSessionHasNoErrors();
    expect([$s['lavori']['g']->fresh()->portale_a_parte, $s['lavori']['g']->fresh()->portale_conto_corrente_id])->toBe([false, null]);
});

test('le impostazioni rifiutano la gestione o il conto di un altro condominio, e non salvano niente', function () {
    $s = cugAnna($this);
    $altro = pcgAnna('2027-01-05', 12);
    $contoAltro = cugConto($altro['c']->id, 'IT40S0542811101000000123456', 'Banca di un altro');

    cugSalva($this, $s, [['id' => $altro['g']->id, 'a_parte' => true, 'conto_corrente_id' => null]])
        ->assertSessionHasErrors(['gestioni.0.id' => ImpostazioniCondominioController::FRASE_GESTIONE]);
    cugSalva($this, $s, [['id' => $s['lavori']['g']->id, 'a_parte' => true, 'conto_corrente_id' => $contoAltro->id]])
        ->assertSessionHasErrors(['gestioni.0.conto_corrente_id' => 'Il conto per i bonifici dev\'essere un conto di una cassa di questo condominio.']);

    expect([$altro['g']->fresh()->portale_a_parte, $s['lavori']['g']->fresh()->portale_a_parte])->toBe([false, false]);
});

test('il portale: due bonifici, ognuno col suo conto; «Da pagare adesso» e la Casa li separano; il grafico segna i lavori a parte', function () {
    $s = cugAnna($this);
    // Di serie, un bonifico solo.
    expect(array_column(cugPosizione($this, $s)['bonifici'], 'cifra'))->toBe([20000]);

    cugSalva($this, $s, [['id' => $s['lavori']['g']->id, 'a_parte' => true, 'conto_corrente_id' => $s['bcc']->id]])->assertSessionHasNoErrors();
    $p = cugPosizione($this, $s);

    expect(array_map(fn ($b) => [$b['chiave'], $b['a_parte'], $b['gestione'], $b['cifra'], $b['numero_rate'], $b['conto']['iban'] ?? null], $p['bonifici']))->toBe([
        ['palazzo', false, null, 10000, 1, 'IT60 X054 2811 1010 0000 0123 456'],
        ['gestione-' . $s['lavori']['g']->id, true, 'Lavori facciata', 10000, 1, 'IT02 A030 0203 2800 0040 0162 854'],
    ])
        ->and(array_column($p['bonifici'][1]['rate'], 'chiave'))->toBe([(int) $s['lavori1']->id])
        // «Da pagare adesso» è il bonifico del palazzo: i lavori hanno il loro.
        ->and([$p['da_pagare_adesso']['cifra'], $p['da_pagare_adesso']['numero_rate']])->toBe([10000, 1]);

    $voci = pcgCasa($this, $s)['da_fare'];
    // Due voci, nello stesso giorno: quella del palazzo prima, poi la gestione a parte (cifra unica, Coda 1054).
    expect(collect($voci)->map(fn ($v) => [$v['bonifico'], $v['importo']])->all())
        ->toBe([['palazzo', 10000], ['gestione-' . $s['lavori']['g']->id, 10000]]);

    $parti = collect($this->actingAs($s['condomino'])->get(route('user.dashboard'))->viewData('page')['props']['rate_grafico'])->firstWhere('giorno', '2027-01-05')['parti'];
    expect(collect($parti)->map(fn ($x) => (bool) $x['a_parte'])->sort()->values()->all())->toBe([false, true]);

    // Un conto tolto dalle casse: il bonifico dei lavori usa il conto del palazzo.
    $s['bcc']->delete();
    expect(cugPosizione($this, $s)['bonifici'][1]['conto']['iban'] ?? null)->toBe('IT60 X054 2811 1010 0000 0123 456');
});

test('le rate di due bonifici non si segnalano insieme; ognuno da solo sì', function () {
    $s = cugAnna($this);
    cugSalva($this, $s, [['id' => $s['lavori']['g']->id, 'a_parte' => true, 'conto_corrente_id' => $s['bcc']->id]])->assertSessionHasNoErrors();

    $this->actingAs($s['condomino'])->post(route('user.posizione.bonifico'), ['condominio' => $s['c']->id, 'promemoria' => [$s['ordinaria1']->id, $s['lavori1']->id],
        'importo' => 20000])->assertSessionHasErrors(['bonifico' => BonificoDelPortaleController::MESCOLATE]);
    expect(pcgCompiti())->toBe(0);

    foreach ([$s['ordinaria1'], $s['lavori1']] as $e) {
        $this->actingAs($s['condomino'])->post(route('user.posizione.bonifico'), ['condominio' => $s['c']->id, 'promemoria' => [$e->id], 'importo' => 10000])
            ->assertSessionHasNoErrors();
    }
    expect(pcgCompiti())->toBe(2);
});
