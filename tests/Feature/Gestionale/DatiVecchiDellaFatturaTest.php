<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le fatture già scritte da strade che ora si chiudono, mostrate all'amministratore: sulla scheda della fattura una riga che dice che cosa non va e
 * che cosa fare, e nel comando in sola lettura `kondomanager:verifica-pregresse` due liste in più. Niente si corregge da solo.
 *
 * - La pregressa con la data dentro la sua gestione: la pagina la spuntava da sola guardando l'inizio dell'esercizio, non quello della gestione
 *   (gestione 01/11/2025–31/10/2026, fattura del 15/11/2025). La via: storno e registrazione nuova.
 * - La fattura su una gestione che non è del suo esercizio: il server la accettava. La via: Modifica.
 * - La pregressa coperta da un fondo che non si usa per le spese impreviste (senza tipo, vincolato ai lavori): il server la accettava. La via: storno.
 *
 * I dati si costruiscono come li scriveva il codice di prima, poi si leggono dalla rotta della scheda e dal comando.
 */

use App\Models\Gestionale\FatturaPassiva;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Beta52VoceEntrataScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

function dvfScheda($test, array $s, FatturaPassiva $ft): array
{
    return $test->actingAs($test->user)->get(route('admin.gestionale.fatture.show', [$s['c'], $ft]))->assertOk()->viewData('page')['props']['avvisiSulDato'];
}

function dvfPregressa($test, array $s, \App\Models\Fornitore $f, string $num, array $extra = []): FatturaPassiva
{
    $test->actingAs($test->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadPregressa($s, $f, $extra, $num))->assertSessionHasNoErrors();

    return FatturaPassiva::where('numero_documento', $num)->firstOrFail();
}

it('la pregressa con la data dentro la sua gestione: la scheda lo dice, e il comando la elenca', function () {
    $s = be52Scenario($this);
    be52MastriPregresso($s);
    $f = be52Fornitore();
    DB::table('gestioni')->where('id', $s['g']->id)->update(['nome' => 'Ordinaria 2025/26', 'data_inizio' => '2025-11-01', 'data_fine' => '2026-10-31']);
    $ft = dvfPregressa($this, $s, $f, 'PREG-192');
    // La data come la spuntava la pagina: prima dell'esercizio (01/01/2026) ma dentro la gestione.
    DB::table('fatture_passive')->where('id', $ft->id)->update(['data_documento' => '2025-11-15']);
    $giusta = dvfPregressa($this, $s, $f, 'PREG-OK');

    expect(dvfScheda($this, $s, $ft->fresh()))->toBe(['Segnata come pregressa, ma la data è dentro la gestione «Ordinaria 2025/26» (01/11/2025 – 31/10/2026): '
        . 'se è una spesa di questa gestione, stornala e registrala di nuovo.'])
        ->and(dvfScheda($this, $s, $giusta))->toBe([]);

    expect(Artisan::call('kondomanager:verifica-pregresse'))->toBe(0);
    $uscita = Artisan::output();
    expect($uscita)->toContain('PREG-192')->toContain('Data dentro la gestione «Ordinaria 2025/26»')->not->toContain('PREG-OK');
});

it('la pregressa con la data dentro la gestione coperta per intero dai saldi iniziali (il condominio preso a metà anno): niente avviso, sulla scheda e nel comando', function () {
    $s = be52Scenario($this);
    be52MastriPregresso($s);
    $f = be52Fornitore();
    // La gestione dal 01/01/2026, i saldi iniziali al 01/06: le fatture di marzo non pagate sono il debito d'apertura.
    DB::table('gestioni')->where('id', $s['g']->id)->update(['nome' => 'Ordinaria 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    $coperta = dvfPregressa($this, $s, $f, 'PREG-MARZO');
    $parziale = dvfPregressa($this, $s, $f, 'PREG-APRILE');
    DB::table('fatture_passive')->whereIn('id', [$coperta->id, $parziale->id])->update(['data_documento' => '2026-03-15']);
    $totale = abs((int) $coperta->fresh()->totale_documento);
    expect($totale)->toBe(61000);
    // La copertura dal debito d'apertura, come la scrive la finestra: per intero la prima, per metà la seconda.
    DB::table('fattura_coperture')->insert([
        ['fattura_passiva_id' => $coperta->id, 'tipo_copertura' => 'rata_0', 'importo' => $totale, 'stato' => 'confermata', 'created_at' => now(), 'updated_at' => now()],
        ['fattura_passiva_id' => $parziale->id, 'tipo_copertura' => 'rata_0', 'importo' => 30500, 'stato' => 'confermata', 'created_at' => now(), 'updated_at' => now()],
    ]);

    expect(dvfScheda($this, $s, $coperta->fresh()))->toBe([])
        ->and(dvfScheda($this, $s, $parziale->fresh()))->toBe(['Segnata come pregressa, ma la data è dentro la gestione «Ordinaria 2026» (01/01/2026 – 31/12/2026): '
            . 'se è una spesa di questa gestione, stornala e registrala di nuovo.']);

    expect(Artisan::call('kondomanager:verifica-pregresse'))->toBe(0);
    $uscita = Artisan::output();
    expect($uscita)->toContain('PREG-APRILE')->not->toContain('PREG-MARZO');
});

it('la fattura su una gestione di un altro esercizio: la scheda lo dice e manda a Modifica', function () {
    $s = be52Scenario($this);
    $f = be52Fornitore();
    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, $f, $s['spesa']->id, 300.00, [], 'FT-195'))->assertSessionHasNoErrors();
    $ft = FatturaPassiva::where('numero_documento', 'FT-195')->firstOrFail();
    $e2027 = \App\Models\Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    $g2027 = $s['c']->gestioni()->create(['nome' => 'Ordinaria 2027', 'tipo' => 'ordinaria', 'attiva' => true, 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31']);
    $g2027->esercizi()->attach($e2027->id);

    expect(dvfScheda($this, $s, $ft))->toBe([]);
    DB::table('fatture_passive')->where('id', $ft->id)->update(['gestione_id' => $g2027->id]);

    expect(dvfScheda($this, $s, $ft->fresh()))->toBe(['La gestione «Ordinaria 2027» non è dell\'esercizio «Esercizio 2026»: la spesa non entra nei conti di questo '
        . 'esercizio. Correggi la gestione da Modifica.']);
});

it('la pregressa coperta da un fondo che non si usa per le spese impreviste: il comando la elenca e dice perché', function () {
    $s = be52Scenario($this);
    be52MastriPregresso($s);
    $f = be52Fornitore();
    $senzaTipo = be52Fondo($s, 'Fondo senza tipo');
    $lavori = be52Fondo($s, 'Fondo tetto');
    $generico = be52Fondo($s, 'Fondo generico');
    $a = dvfPregressa($this, $s, $f, 'PREG-700A', ['coperture' => [['tipo_copertura' => 'fondo_riserva', 'importo' => 610.00, 'fonte_id' => $senzaTipo->id]]]);
    $b = dvfPregressa($this, $s, $f, 'PREG-700B', ['coperture' => [['tipo_copertura' => 'fondo_riserva', 'importo' => 610.00, 'fonte_id' => $lavori->id]]]);
    dvfPregressa($this, $s, $f, 'PREG-700C', ['coperture' => [['tipo_copertura' => 'fondo_riserva', 'importo' => 610.00, 'fonte_id' => $generico->id]]]);
    // Il tipo dei due fondi, come era possibile prima: senza tipo, e vincolato ai lavori.
    DB::table('casse')->where('conto_contabile_id', $senzaTipo->id)->update(['sottotipo_fondo' => null]);
    DB::table('casse')->where('conto_contabile_id', $lavori->id)->update(['sottotipo_fondo' => 'vincolato_lavori', 'vincolo_descrizione' => 'Tetto']);
    expect(DB::table('fattura_coperture')->whereIn('fattura_passiva_id', [$a->id, $b->id])->where('tipo_copertura', 'fondo_riserva')->count())->toBe(2);

    expect(Artisan::call('kondomanager:verifica-pregresse'))->toBe(0);
    $uscita = Artisan::output();
    expect($uscita)->toContain('PREG-700A')->toContain('PREG-700B')->not->toContain('PREG-700C')
        ->toContain('Copertura dal fondo «Fondo senza tipo», che non si usa: non ha un tipo')
        ->toContain('Copertura dal fondo «Fondo tetto», che non si usa: è vincolato ai lavori («Tetto»)');
});

it('la scheda passa sulla riga di un\'unità la voce dell\'addebito, con il suo capitolo', function () {
    $s = be52Scenario($this);
    $f = be52Fornitore();
    $unita = $s['unita']['A']->id;
    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, $f, $s['spesa']->id, 120.00, [
        'righe' => [be52Riga($s['spesa']->id, 120.00, ['immobile_id' => $unita, 'is_sopravvenienza' => false, 'descrizione' => 'Serratura'])],
    ], 'FT-816'))->assertSessionHasNoErrors();
    $ft = FatturaPassiva::where('numero_documento', 'FT-816')->firstOrFail();

    $riga = $this->actingAs($this->user)->get(route('admin.gestionale.fatture.show', [$s['c'], $ft]))->assertOk()->viewData('page')['props']['fattura']['righe'][0];
    expect($riga['conto'])->toBeNull()
        ->and($riga['immobile_id'])->toBe($unita)
        ->and($riga['conto_addebito']['id'] ?? null)->toBe($s['spesa']->id)
        ->and(array_key_exists('parent', $riga['conto_addebito']))->toBeTrue();
});
