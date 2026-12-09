<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'estratto conto della persona si legge per esercizio: di serie quello aperto, con `?esercizi=<id>` uno qualunque dello stesso condominio
 * (un esercizio di un altro condominio risponde 404, come la persona di un altro condominio). Senza un esercizio aperto si legge l'ultimo, con
 * la riga che lo dice. Mai un errore del server. Il rimborso si registra nell'esercizio aperto: sugli
 * altri il modulo non c'è. La pagina e il PDF leggono lo stesso esercizio.
 *
 * Lo scenario: Ugo proprietario dell'Interno 1; il 2025 con un piano di € 1.200,00 in 12 rate da € 100,00, la rata 1 emessa e incassata;
 * il 2026 aperto, con un piano uguale e la rata 1 emessa, non incassata.
 */

use App\Actions\Gestionale\Movimenti\StoreIncassoRateAction;
use App\Actions\PianoRate\GeneratePianoRateAction;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestione;
use App\Models\Immobile;
use App\Models\Tabella;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/GestionaleTestHelpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-02-15 10:00:00');
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
});

// ─── Aiuti (prefisso t4e_ef) ─────────────────────────────────────────────────────────────────────────────────────────────────

function t4e_efCondominio(): array
{
    static $seq = 0;
    $seq++;
    $c = Condominio::factory()->create();
    $unita = Immobile::create(['condominio_id' => $c->id, 'tipo' => 'appartamento', 'codice_immobile' => "T4EEF-{$seq}", 'nome' => 'Interno 1', 'interno' => '1']);
    $banca = ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.10', 'nome' => 'Banca', 'tipo' => 'attivo', 'ruolo' => 'banca', 'categoria' => 'liquidita']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.20', 'nome' => 'Crediti verso condomini', 'tipo' => 'attivo', 'ruolo' => 'crediti_condomini', 'categoria' => 'crediti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.10', 'nome' => 'Anticipi', 'tipo' => 'passivo', 'ruolo' => 'anticipi_condomini', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.20', 'nome' => 'Gestione rate', 'tipo' => 'passivo', 'ruolo' => 'gestione_rate', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '30.10', 'nome' => 'Passate gestioni', 'tipo' => 'passivo', 'ruolo' => 'passate_gestioni', 'categoria' => 'debiti']);
    $cassa = Cassa::create(['condominio_id' => $c->id, 'conto_contabile_id' => $banca->id, 'nome' => 'Banca principale', 'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 0]);
    $ugo = Anagrafica::forceCreate(['nome' => 'Ugo Uno', 'email' => "t4eef-u{$seq}@test.it", 'indirizzo' => 'Via Roma 1', 'codice_fiscale' => 'T4EEFUGOXXX' . str_pad((string) $seq, 5, '0', STR_PAD_LEFT)]);
    $ugo->condomini()->syncWithoutDetaching([$c->id]);
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $ugo->id, 'immobile_id' => $unita->id, 'tipologia' => 'proprietario', 'quota' => 100, 'attivo' => true, 'data_inizio' => '2019-01-01', 'created_at' => now(), 'updated_at' => now()]);

    return ['c' => $c, 'unita' => $unita, 'cassa' => $cassa, 'ugo' => $ugo, 'seq' => $seq];
}

/** L'esercizio `$anno` con la sua gestione ordinaria e un piano di € 1.200,00 in 12 rate dal 05/01, approvato. */
function t4e_efAnno(array &$s, int $anno, string $stato): void
{
    $e = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => "Esercizio {$anno}", 'data_inizio' => "{$anno}-01-01", 'data_fine' => "{$anno}-12-31", 'stato' => 'aperto']);
    $g = Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => "Ordinaria {$anno}", 'tipo' => 'ordinaria', 'data_inizio' => "{$anno}-01-01", 'data_fine' => "{$anno}-12-31"]);
    legaAEsercizio($e, $g->id);
    $pc = PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $g->id, 'nome' => "PC {$anno}"]);
    $conto = Conto::create(['piano_conto_id' => $pc->id, 'nome' => 'Spese generali', 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => 120000]);
    $t = Tabella::create(['condominio_id' => $s['c']->id, 'nome' => "Proprietà {$anno}", 'tipo' => 'standard', 'quota' => 'millesimi', 'attiva' => true]);
    $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $conto->id, 'tabella_id' => $t->id, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => 'proprietario', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('quote_tabella')->insert(['tabella_id' => $t->id, 'immobile_id' => $s['unita']->id, 'valore' => 1000.0, 'created_at' => now(), 'updated_at' => now()]);
    $piano = PianoRate::create([
        'gestione_id' => $g->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $e->id, 'nome' => "Preventivo {$anno}", 'stato' => 'approvato', 'tipo' => 'ordinario',
        'numero_rate' => 12, 'giorno_scadenza' => 5, 'data_prima_scadenza' => "{$anno}-01-05", 'metodo_distribuzione' => 'prima_rata', 'applica_saldi' => false,
    ]);
    app(GeneratePianoRateAction::class)->execute($piano, esercizio: $e);
    $s[$anno] = ['e' => $e, 'g' => $g, 'piano' => $piano, 'stato' => $stato];
}

function t4e_efRata(array $s, int $anno, int $n): int
{
    return (int) DB::table('rate')->where('piano_rate_id', $s[$anno]['piano']->id)->where('numero_rata', $n)->value('id');
}

function t4e_efEmetti($test, array $s, int $anno, string $il): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s[$anno]['piano']]), [
        'rate_ids' => [t4e_efRata($s, $anno, 1)], 'data_emissione' => $il, 'invia_notifiche' => false,
    ])->assertSessionHasNoErrors();
}

function t4e_efIncassa(array $s, int $anno, string $il): void
{
    $quota = (int) DB::table('rate_quote')->where('rata_id', t4e_efRata($s, $anno, 1))->value('id');
    app(StoreIncassoRateAction::class)->execute([
        'pagante_id' => $s['ugo']->id, 'cassa_id' => $s['cassa']->id, 'gestione_id' => $s[$anno]['g']->id, 'data_pagamento' => $il, 'importo_totale' => 100.00,
        'descrizione' => 'Rata 1', 'dettaglio_pagamenti' => [['rata_id' => $quota, 'importo' => 100.00]],
    ], $s['c'], $s[$anno]['e']);
}

/** Il 2025 con la rata 1 emessa e incassata; il 2026 con la rata 1 emessa. Gli stati si mettono alla fine, come li lascia la chiusura. */
function t4e_efDueAnni($test): array
{
    $s = t4e_efCondominio();
    t4e_efAnno($s, 2025, 'bloccato');
    t4e_efEmetti($test, $s, 2025, '2025-01-05');
    t4e_efIncassa($s, 2025, '2025-01-10');
    t4e_efAnno($s, 2026, 'aperto');
    DB::table('esercizi')->where('id', $s[2025]['e']->id)->update(['stato' => 'bloccato']);
    t4e_efEmetti($test, $s, 2026, '2026-01-05');

    return $s;
}

function t4e_efPagina($test, array $s, ?int $esercizioId = null)
{
    return $test->actingAs($test->user)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $s['ugo']]) . ($esercizioId ? "?esercizi={$esercizioId}" : ''));
}

function t4e_efStampa($test, array $s, ?int $esercizioId = null)
{
    return $test->actingAs($test->user)->get(route('admin.gestionale.anagrafiche.estratto-conto.print', [$s['c'], $s['ugo']]) . ($esercizioId ? "?esercizi={$esercizioId}" : ''));
}

// ─── Le prove ────────────────────────────────────────────────────────────────────────────────────────────────────────────────

it('il 2025 chiuso si legge con ?esercizi: le sue righe, il saldo a zero, il menu con i due esercizi, e niente rimborso; il PDF risponde', function () {
    $s = t4e_efDueAnni($this);

    $props = t4e_efPagina($this, $s, $s[2025]['e']->id)->assertOk()->viewData('page')['props'];
    // A mano: la rata 1 del 2025, € 100,00, e il suo incasso pesano zero; il saldo iniziale del 2025 è zero. Il 2025 letto da solo si ferma al
    // suo anno: la rata 1 del 2026 è di un esercizio dopo e non entra. Il saldo al 31/12/2025 è zero.
    expect($props['esercizio']['id'])->toBe($s[2025]['e']->id)
        ->and($props['stats']['saldo_raw'])->toBe(0)
        ->and($props['stats']['saldo_iniziale_raw'])->toBe(0)
        ->and(collect($props['timeline'])->pluck('data')->all())->toBe(['05/01/2025', '10/01/2025'])
        ->and(collect($props['esercizi'])->pluck('id')->all())->toBe([$s[2026]['e']->id, $s[2025]['e']->id])
        ->and($props['esercizio_aperto_id'])->toBe($s[2026]['e']->id)
        ->and($props['rimborso']['quote'])->toBe([])
        ->and($props['rimborso']['altro_esercizio'])->toBeTrue()
        ->and($props['avviso_esercizio'])->toBeNull();

    $pdf = t4e_efStampa($this, $s, $s[2025]['e']->id)->assertOk();
    expect($pdf->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($pdf->headers->get('Content-Disposition'))->toContain('2025');
});

it('senza il parametro si legge l\'esercizio aperto, come prima, con il rimborso', function () {
    $s = t4e_efDueAnni($this);

    $props = t4e_efPagina($this, $s)->assertOk()->viewData('page')['props'];
    expect($props['esercizio']['id'])->toBe($s[2026]['e']->id)
        ->and($props['rimborso']['altro_esercizio'])->toBeFalse()
        ->and($props['stats']['saldo_raw'])->toBe(10000);
});

it('l\'esercizio di un altro condominio risponde 404, in pagina e nel PDF; un valore che non è un numero anche', function () {
    $s = t4e_efDueAnni($this);
    $altro = t4e_efCondominio();
    t4e_efAnno($altro, 2026, 'aperto');

    t4e_efPagina($this, $s, $altro[2026]['e']->id)->assertNotFound();
    t4e_efStampa($this, $s, $altro[2026]['e']->id)->assertNotFound();
    $this->actingAs($this->user)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $s['ugo']]) . '?esercizi=abc')->assertNotFound();
    $this->actingAs($this->user)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $s['ugo']]) . '?esercizi[]=1')->assertNotFound();
});

it('con il solo 2026 chiuso la pagina e il PDF rispondono, sul 2026, con la riga che dice che non c\'è un esercizio aperto', function () {
    $s = t4e_efCondominio();
    t4e_efAnno($s, 2026, 'bloccato');
    t4e_efEmetti($this, $s, 2026, '2026-01-05');
    DB::table('esercizi')->where('id', $s[2026]['e']->id)->update(['stato' => 'bloccato']);

    $props = t4e_efPagina($this, $s)->assertOk()->viewData('page')['props'];
    expect($props['esercizio']['id'])->toBe($s[2026]['e']->id)
        ->and($props['stats']['saldo_raw'])->toBe(10000)
        ->and($props['esercizio_aperto_id'])->toBeNull()
        ->and($props['avviso_esercizio'])->toBe('Il condominio non ha un esercizio aperto: stai leggendo «Esercizio 2026», chiuso.')
        ->and($props['rimborso']['quote'])->toBe([]);
    t4e_efStampa($this, $s)->assertOk();
});

it('il rimborso dal modulo resta nell\'esercizio aperto: il controller del rimborso lo registra lì', function () {
    $s = t4e_efDueAnni($this);
    // Un credito di Ugo sul 2026: € 30,00 versati in più sulla rata 1 emessa, scritti come eccedenza.
    $quota = DB::table('rate_quote')->where('rata_id', t4e_efRata($s, 2026, 1))->value('id');
    DB::table('rate_quote')->where('id', $quota)->update(['importo_pagato' => 13000]);

    $props = t4e_efPagina($this, $s)->assertOk()->viewData('page')['props'];
    expect(collect($props['rimborso']['quote'])->pluck('credito_cents')->all())->toBe([3000]);
    $props = t4e_efPagina($this, $s, $s[2025]['e']->id)->assertOk()->viewData('page')['props'];
    expect($props['rimborso']['quote'])->toBe([]);
});
