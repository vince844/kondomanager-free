<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 1247 — lo storico «Chi ha avuto questa unità» dice quello che taceva:
 * - i giorni in cui l'unità non ha nessun titolare, dopo una data corretta a mano (Bice fino al 14, Paolo dal 16: il 15 non è di nessuno);
 * - annullando un passaggio, che la copia autentica era già registrata e che chi era entrato resta fra le persone del condominio, senza unità;
 * - quanti passaggi sono annullati, per il pulsante che lo apre.
 * E la copia autentica libera «per» una persona, senza un participio al maschile.
 *
 * Che cosa NON copre: come la scheda li mostra (`TitolaritaSheetStorico.test.ts`).
 */

use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Gestionale\Subentro;
use App\Models\Immobile;
use App\Models\User;
use App\Services\Subentro\StoricoTitolarita;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

require_once __DIR__ . '/GestionaleTestHelpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-22 10:00:00');
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $this->user = User::factory()->create();
    foreach (['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Crea anagrafiche', 'Modifica anagrafiche', 'Elimina anagrafiche'] as $nome) {
        $this->user->givePermissionTo(Permission::firstOrCreate(['name' => $nome, 'guard_name' => 'web']));
    }
});

/** L'Interno 1 di un condominio senza piani, e le persone. */
function b6std_unita(): array
{
    $c = Condominio::factory()->create();
    \App\Models\Esercizio::factory()->create(['condominio_id' => $c->id, 'nome' => 'Esercizio 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'stato' => 'aperto']);

    return ['c' => $c, 'u' => Immobile::create(['condominio_id' => $c->id, 'tipo' => 'appartamento', 'codice_immobile' => 'BSTD-1', 'nome' => 'Interno 1', 'interno' => '1'])];
}

function b6std_persona(array $s, string $nome): Anagrafica
{
    static $n = 0;
    $n++;
    $a = Anagrafica::forceCreate(['nome' => $nome, 'email' => "b6std{$n}@test.it", 'indirizzo' => 'Via Roma 1', 'codice_fiscale' => 'BSTD' . str_pad((string) $n, 12, '0', STR_PAD_LEFT)]);
    $a->condomini()->syncWithoutDetaching([$s['c']->id]);

    return $a;
}

function b6std_riga(array $s, Anagrafica $a, string $dal, ?string $al = null, string $tipologia = 'proprietario', float $quota = 100): int
{
    return DB::table('anagrafica_immobile')->insertGetId(['anagrafica_id' => $a->id, 'immobile_id' => $s['u']->id, 'tipologia' => $tipologia, 'quota' => $quota, 'attivo' => true,
        'data_inizio' => $dal, 'data_fine' => $al, 'created_at' => now(), 'updated_at' => now()]);
}

function b6std_storico(array $s): array
{
    return app(StoricoTitolarita::class)->perImmobile($s['u']->fresh());
}

function b6std_vendi($test, array $s, int $riga, Anagrafica $a, string $il, array $extra = []): Subentro
{
    $test->actingAs($test->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['u']]), $extra + [
        'tipo' => 'vendita', 'riga_uscente_id' => $riga, 'anagrafica_entrante_id' => $a->id, 'decorrenza' => $il, 'quota' => 100, 'tipologia' => 'proprietario',
        'copia_autentica' => false, 'pertinenze' => [], 'ho_letto' => true, 'nota_cancello' => 'Rogito letto e controllato',
    ])->assertSessionHasNoErrors()->assertRedirect();

    return Subentro::latest('id')->firstOrFail();
}

it('una data corretta a mano che lascia un giorno senza titolare: lo storico dice quale', function () {
    $s = b6std_unita();
    b6std_riga($s, b6std_persona($s, 'Bice Viola'), '2026-03-01', '2026-12-14');
    b6std_riga($s, b6std_persona($s, 'Paolo Gialli'), '2026-12-16');

    expect(b6std_storico($s)['giorni_senza_titolare'])->toBe([[
        'dal' => '2026-12-15', 'al' => '2026-12-15', 'giorni' => 1,
        'frase' => 'Il 15 dicembre 2026 l\'unità non ha nessun titolare: la spesa di quel giorno non si chiede a nessuno. Se è una data sbagliata, correggi quella di chi c\'era prima o di chi è entrato dopo.',
    ]]);
});

it('più giorni e più buchi: uno per riga, con il periodo e i giorni contati', function () {
    $s = b6std_unita();
    b6std_riga($s, b6std_persona($s, 'Ada'), '2024-01-01', '2025-12-28');
    b6std_riga($s, b6std_persona($s, 'Bice'), '2026-01-03', '2026-06-30');
    b6std_riga($s, b6std_persona($s, 'Carla'), '2026-07-11');

    $buchi = b6std_storico($s)['giorni_senza_titolare'];
    expect(array_map(fn ($b) => [$b['dal'], $b['al'], $b['giorni']], $buchi))->toBe([['2025-12-29', '2026-01-02', 5], ['2026-07-01', '2026-07-10', 10]])
        ->and($buchi[0]['frase'])->toStartWith('Dal 29 dicembre 2025 al 2 gennaio 2026 (5 giorni) l\'unità non ha nessun titolare: la spesa di quei giorni non si chiede a nessuno.')
        ->and($buchi[1]['frase'])->toStartWith('Dal 1 luglio 2026 al 10 luglio 2026 (10 giorni) l\'unità');
});

it('niente avviso senza buchi: un comproprietario copre i giorni; l\'inquilino no, e un usufruttuario solo le sue voci', function () {
    $s = b6std_unita();
    $a = b6std_persona($s, 'Ada');
    b6std_riga($s, $a, '2024-01-01', '2026-06-30', quota: 50);
    b6std_riga($s, b6std_persona($s, 'Bice'), '2024-01-01', null, quota: 50);
    b6std_riga($s, b6std_persona($s, 'Carla'), '2026-07-11', null, quota: 50);
    expect(b6std_storico($s)['giorni_senza_titolare'])->toBe([]);

    $s = b6std_unita();
    b6std_riga($s, b6std_persona($s, 'Dino'), '2024-01-01', '2026-06-30');
    b6std_riga($s, b6std_persona($s, 'Elio'), '2026-07-11');
    b6std_riga($s, b6std_persona($s, 'Tina'), '2024-01-01', null, 'inquilino');
    expect(b6std_storico($s)['giorni_senza_titolare'])->toHaveCount(1);

    // Con l'usufruttuario i giorni hanno un titolare, ma le voci sul «Proprietario» non vanno a lui: l'avviso resta uno, e dice quali.
    b6std_riga($s, b6std_persona($s, 'Ugo'), '2020-01-01', null, 'usufruttuario');
    expect(b6std_storico($s)['giorni_senza_titolare'])->toHaveCount(1)
        ->and(b6std_storico($s)['giorni_senza_titolare'][0]['frase'])->toStartWith('Dal 1 luglio 2026 al 10 luglio 2026 (10 giorni) l\'unità ha solo l\'usufruttuario, e nessun proprietario:');
});

it('un giorno senza nudo proprietario, con l\'usufruttuario in carica: lo storico dice le voci che restano senza nessuno', function () {
    $s = b6std_unita();
    b6std_riga($s, b6std_persona($s, 'Ada'), '2019-01-01', '2026-06-07', 'nuda_proprietario');
    b6std_riga($s, b6std_persona($s, 'Bea'), '2026-06-09', null, 'nuda_proprietario');
    b6std_riga($s, b6std_persona($s, 'Ugo'), '2019-01-01', null, 'usufruttuario');

    expect(b6std_storico($s)['giorni_senza_titolare'])->toBe([[
        'dal' => '2026-06-08', 'al' => '2026-06-08', 'giorni' => 1,
        'frase' => 'L\'8 giugno 2026 l\'unità ha solo l\'usufruttuario, e nessun proprietario: la spesa di quel giorno delle voci sul «Proprietario» non si chiede a nessuno. '
            . 'Se è una data sbagliata, correggi quella di chi c\'era prima o di chi è entrato dopo.',
    ]]);
});

it('l\'usufruttuario copre solo l\'inizio del buco: ogni giorno si legge una volta, con la sua frase', function () {
    $s = b6std_unita();
    b6std_riga($s, b6std_persona($s, 'Ada'), '2019-01-01', '2026-05-31', 'nuda_proprietario');
    b6std_riga($s, b6std_persona($s, 'Ugo'), '2019-01-01', '2026-06-10', 'usufruttuario');
    b6std_riga($s, b6std_persona($s, 'Bea'), '2026-06-21', null, 'nuda_proprietario');

    $buchi = b6std_storico($s)['giorni_senza_titolare'];
    expect(array_map(fn ($b) => [$b['dal'], $b['al'], $b['giorni']], $buchi))->toBe([['2026-06-01', '2026-06-10', 10], ['2026-06-11', '2026-06-20', 10]])
        ->and($buchi[0]['frase'])->toContain('ha solo l\'usufruttuario, e nessun proprietario')
        ->and($buchi[1]['frase'])->toStartWith('Dall\'11 giugno 2026 al 20 giugno 2026 (10 giorni) l\'unità non ha nessun titolare');
});

it('controprova: un proprietario che costituisce l\'usufrutto e resta nudo proprietario non lascia giorni scoperti', function () {
    $s = b6std_unita();
    $ada = b6std_persona($s, 'Ada');
    b6std_riga($s, $ada, '2019-01-01', '2026-06-07');
    b6std_riga($s, $ada, '2026-06-08', null, 'nuda_proprietario');
    b6std_riga($s, b6std_persona($s, 'Ugo'), '2026-06-08', null, 'usufruttuario');

    expect(b6std_storico($s)['giorni_senza_titolare'])->toBe([]);
});

it('una riga sola e una vendita registrata non lasciano buchi', function () {
    $s = b6std_unita();
    $riga = b6std_riga($s, b6std_persona($s, 'Ada'), '2019-01-01');
    expect(b6std_storico($s)['giorni_senza_titolare'])->toBe([]);
    b6std_vendi($this, $s, $riga, b6std_persona($s, 'Bice'), '2026-06-15');
    expect(b6std_storico($s)['giorni_senza_titolare'])->toBe([]);
});

it('una riga chiusa a quota zero ha già il suo avviso: i suoi giorni non si dicono due volte', function () {
    $s = b6std_unita();
    b6std_riga($s, b6std_persona($s, 'Costruzioni Srl'), '2026-01-01', '2026-06-30', quota: 0);
    b6std_riga($s, b6std_persona($s, 'Bice'), '2026-07-01');

    expect(b6std_storico($s)['giorni_senza_titolare'])->toBe([]);
});

it('annullare una vendita con la copia autentica già registrata: prima e dopo si legge che resta sul passaggio annullato, e chi resta senza unità', function () {
    $s = b6std_unita();
    $riga = b6std_riga($s, b6std_persona($s, 'Ada Rossi'), '2019-01-01');
    $subentro = b6std_vendi($this, $s, $riga, b6std_persona($s, 'Bice Viola'), '2026-06-15');
    $this->actingAs($this->user)->patch(route('admin.gestionale.immobili.passaggi.copia-autentica', [$s['c'], $s['u'], $subentro]), ['copia_autentica_il' => '2026-12-20'])
        ->assertSessionHas('message', fn ($m) => str_contains($m['message'], 'dal 20 dicembre 2026 la liberazione verso il condominio per i contributi successivi vale per Ada Rossi'));

    $voce = b6std_storico($s)['subentri'][0];
    $copia = 'La copia autentica del titolo, ricevuta il 20 dicembre 2026, resta scritta sul passaggio annullato: se lo registri di nuovo, indicala anche lì.';
    $resta = 'Bice Viola resta fra le persone del condominio, senza nessuna unità.';
    expect($voce['annullabile']['effetti'])->toContain($copia)->toContain($resta)
        ->and(implode(' ', $voce['obbligati']))->toContain('vale per Ada Rossi')->not->toContain('è liberato');

    $this->actingAs($this->user)->delete(route('admin.gestionale.immobili.passaggi.annulla', [$s['c'], $s['u'], $subentro]), ['nota_annullamento' => 'Registrato con la data sbagliata'])
        ->assertSessionHas('message', fn ($m) => $m['type'] === 'success' && str_contains($m['message'], $copia) && str_contains($m['message'], $resta));
    expect(b6std_storico($s)['annullati'])->toBe(1);
});

it('chi aveva già un\'altra unità, e la vendita senza copia autentica: nessuna delle due frasi', function () {
    $s = b6std_unita();
    $riga = b6std_riga($s, b6std_persona($s, 'Ada Rossi'), '2019-01-01');
    $bice = b6std_persona($s, 'Bice Viola');
    $altra = Immobile::create(['condominio_id' => $s['c']->id, 'tipo' => 'box', 'codice_immobile' => 'BSTD-2', 'nome' => 'Box 9']);
    b6std_riga(['u' => $altra] + $s, $bice, '2019-01-01');
    b6std_vendi($this, $s, $riga, $bice, '2026-06-15');

    $effetti = implode(' ', b6std_storico($s)['subentri'][0]['annullabile']['effetti']);
    expect($effetti)->not->toContain('copia autentica')->not->toContain('senza nessuna unità')
        ->and(b6std_storico($s)['annullati'])->toBe(0);
});

it('la copia autentica ricevuta l\'8 o l\'11 del mese: «ricevuta l\'8 luglio», «dall\'11 agosto»', function () {
    $s = b6std_unita();
    $riga = b6std_riga($s, b6std_persona($s, 'Ada Rossi'), '2019-01-01');
    $subentro = b6std_vendi($this, $s, $riga, b6std_persona($s, 'Bice Viola'), '2026-06-15');
    $copia = fn (string $il) => $this->actingAs($this->user)->patch(route('admin.gestionale.immobili.passaggi.copia-autentica', [$s['c'], $s['u'], $subentro]), ['copia_autentica_il' => $il]);

    $copia('2026-08-11')->assertSessionHas('message', fn ($m) => str_starts_with($m['message'], 'Copia autentica registrata: dall\'11 agosto 2026 la liberazione'));
    expect(implode(' ', b6std_storico($s)['subentri'][0]['annullabile']['effetti']))->toContain('La copia autentica del titolo, ricevuta l\'11 agosto 2026, resta scritta')
        ->and(implode(' ', b6std_storico($s)['subentri'][0]['obbligati']))->toContain('Copia autentica del titolo ricevuta l\'11 agosto 2026: da quel giorno')
        ->and(b6std_storico($s)['subentri'][0]['copia_autentica_a_parole'])->toBe('l\'11 agosto 2026')
        ->and(collect(b6std_storico($s)['righe'])->pluck('subentro.copia_autentica_il')->filter()->unique()->values()->all())->toBe(['l\'11 agosto 2026']);
});

it('annullare la vendita al comproprietario: torna alla sua quota, e nessuna frase dice che resta senza unità', function () {
    $s = b6std_unita();
    $marco = b6std_riga($s, b6std_persona($s, 'Marco Neri'), '2019-01-01', quota: 60);
    $sofia = b6std_persona($s, 'Sofia Blu');
    b6std_riga($s, $sofia, '2019-01-01', quota: 40);
    $subentro = b6std_vendi($this, $s, $marco, $sofia, '2026-06-15', ['quota' => 60]);

    expect(implode(' ', b6std_storico($s)['subentri'][0]['annullabile']['effetti']))->not->toContain('senza nessuna unità');
    $this->actingAs($this->user)->delete(route('admin.gestionale.immobili.passaggi.annulla', [$s['c'], $s['u'], $subentro]), ['nota_annullamento' => 'Registrato con la data sbagliata'])
        ->assertSessionHas('message', fn ($m) => $m['type'] === 'success' && ! str_contains($m['message'], 'senza nessuna unità'));
    expect(DB::table('anagrafica_immobile')->where('anagrafica_id', $sofia->id)->where('attivo', true)->whereNull('data_fine')->count())->toBe(1);
});

it('annullare l\'estinzione dell\'usufrutto: il nudo proprietario torna nudo proprietario, non «senza nessuna unità»', function () {
    $s = b6std_unita();
    $usu = b6std_riga($s, b6std_persona($s, 'Ugo Verdi'), '2019-01-01', tipologia: 'usufruttuario');
    b6std_riga($s, b6std_persona($s, 'Nora Gialli'), '2019-01-01', tipologia: 'nuda_proprietario');
    $this->actingAs($this->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['u']]), [
        'tipo' => 'usufrutto', 'sottotipo' => 'estinzione', 'riga_uscente_id' => $usu, 'decorrenza' => '2026-06-15', 'quota' => 100, 'tipologia' => 'proprietario',
        'copia_autentica' => false, 'pertinenze' => [], 'ho_letto' => true, 'nota_cancello' => 'Atto letto e controllato',
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect(implode(' ', b6std_storico($s)['subentri'][0]['annullabile']['effetti']))->not->toContain('senza nessuna unità');
});

it('due usufruttuari in carica e nessun nudo proprietario: la frase dice «gli usufruttuari»; con uno solo in quei giorni resta «l\'usufruttuario»', function () {
    $s = b6std_unita();
    b6std_riga($s, b6std_persona($s, 'Ada'), '2019-01-01', '2026-06-07', 'nuda_proprietario');
    b6std_riga($s, b6std_persona($s, 'Bea'), '2026-06-09', null, 'nuda_proprietario');
    b6std_riga($s, b6std_persona($s, 'Ugo'), '2019-01-01', null, 'usufruttuario', 50);
    b6std_riga($s, b6std_persona($s, 'Ines'), '2019-01-01', null, 'usufruttuario', 50);
    expect(b6std_storico($s)['giorni_senza_titolare'][0]['frase'])->toStartWith('L\'8 giugno 2026 l\'unità ha solo gli usufruttuari, e nessun proprietario:');

    // Il secondo usufrutto comincia dopo il buco: quel giorno c'è solo Ugo.
    DB::table('anagrafica_immobile')->where('immobile_id', $s['u']->id)->where('tipologia', 'usufruttuario')->orderByDesc('id')->limit(1)->update(['data_inizio' => '2026-07-01']);
    expect(b6std_storico($s)['giorni_senza_titolare'][0]['frase'])->toStartWith('L\'8 giugno 2026 l\'unità ha solo l\'usufruttuario, e nessun proprietario:');
});

it('l\'articolo davanti all\'8 e all\'11: nel periodo di chi c\'è e in quello di chi c\'era, e nel passaggio registrato', function () {
    $s = b6std_unita();
    $riga = b6std_riga($s, b6std_persona($s, 'Ada'), '2019-01-01');
    b6std_vendi($this, $s, $riga, b6std_persona($s, 'Bea'), '2026-07-08');
    expect(collect(b6std_storico($s)['righe'])->pluck('periodo')->sort()->values()->all())->toBe(['dal 1 gennaio 2019 al 7 luglio 2026', 'dall\'8 luglio 2026 · in corso'])
        ->and(b6std_storico($s)['subentri'][0]['decorrenza_a_parole'])->toBe('dall\'8 luglio 2026');

    $s = b6std_unita();
    b6std_riga($s, b6std_persona($s, 'Carla'), '2019-01-01', '2026-08-11');
    expect(b6std_storico($s)['righe'][0]['periodo'])->toBe('dal 1 gennaio 2019 all\'11 agosto 2026');
});
