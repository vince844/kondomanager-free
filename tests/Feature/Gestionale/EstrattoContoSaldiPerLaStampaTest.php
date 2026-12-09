<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I saldi della finestra «Stampa l'estratto conto»: la pagina li chiede solo quando la finestra si apre (`saldi_per_stampa`, visita parziale), e solo per
 * gli esercizi che non mostra. La cifra di ognuno è la chiusura del suo blocco: l'esercizio letto da solo.
 *
 * Lo scenario, cifre fatte a mano: Ugo proprietario dell'Interno 1 (100 %). Il 2024 senza movimenti: si chiude in pari. Il 2025: la rata 1 di € 100,00
 * emessa il 05/01/2025, € 40,00 versati il 20/03/2025: si chiude a € 60,00 di debito. Il 2026 aperto: la rata 1 di € 100,00 emessa il 05/01/2026,
 * € 160,00 versati il 12/02/2026 (il debito del 2025 e la rata): oggi è in pari.
 */

use App\Actions\Gestionale\Movimenti\StoreIncassoRateAction;
use App\Actions\PianoRate\GeneratePianoRateAction;
use App\Http\Middleware\HandleInertiaRequests;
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
    $this->travelTo('2026-03-15 10:00:00');
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
    $this->withoutVite();
});

// ─── Aiuti (prefisso t4d_) ───────────────────────────────────────────────────────────────────────────────────────────────────

function t4d_condominio(): array
{
    static $seq = 0;
    $seq++;
    $c = Condominio::factory()->create();
    $unita = Immobile::create(['condominio_id' => $c->id, 'tipo' => 'appartamento', 'codice_immobile' => "T4D-{$seq}", 'nome' => 'Interno 1', 'interno' => '1']);
    $banca = ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.10', 'nome' => 'Banca', 'tipo' => 'attivo', 'ruolo' => 'banca', 'categoria' => 'liquidita']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.20', 'nome' => 'Crediti verso condomini', 'tipo' => 'attivo', 'ruolo' => 'crediti_condomini', 'categoria' => 'crediti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.10', 'nome' => 'Anticipi', 'tipo' => 'passivo', 'ruolo' => 'anticipi_condomini', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.20', 'nome' => 'Gestione rate', 'tipo' => 'passivo', 'ruolo' => 'gestione_rate', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '30.10', 'nome' => 'Passate gestioni', 'tipo' => 'passivo', 'ruolo' => 'passate_gestioni', 'categoria' => 'debiti']);
    $cassa = Cassa::create(['condominio_id' => $c->id, 'conto_contabile_id' => $banca->id, 'nome' => 'Banca principale', 'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 0]);
    $ugo = Anagrafica::forceCreate(['nome' => 'Ugo Uno', 'email' => "t4d-u{$seq}@test.it", 'indirizzo' => 'Via Roma 1', 'codice_fiscale' => 'T4DUGOXXXXX' . str_pad((string) $seq, 5, '0', STR_PAD_LEFT)]);
    $ugo->condomini()->syncWithoutDetaching([$c->id]);
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $ugo->id, 'immobile_id' => $unita->id, 'tipologia' => 'proprietario', 'quota' => 100, 'attivo' => true, 'data_inizio' => '2019-01-01', 'created_at' => now(), 'updated_at' => now()]);

    return ['c' => $c, 'unita' => $unita, 'cassa' => $cassa, 'ugo' => $ugo, 'seq' => $seq];
}

/** L'esercizio `$anno` con la sua gestione ordinaria e un piano di € 1.200,00 in 12 rate dal 05/01, approvato, senza i saldi. */
function t4d_anno(array &$s, int $anno): void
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
    $s[$anno] = ['e' => $e, 'g' => $g, 'piano' => $piano];
}

function t4d_rata(array $s, int $anno): int
{
    return (int) DB::table('rate')->where('piano_rate_id', $s[$anno]['piano']->id)->where('numero_rata', 1)->value('id');
}

function t4d_emetti($test, array $s, int $anno): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s[$anno]['piano']]), [
        'rate_ids' => [t4d_rata($s, $anno)], 'data_emissione' => "{$anno}-01-05", 'invia_notifiche' => false,
    ])->assertSessionHasNoErrors();
}

/** Un versamento di Ugo sulla rata 1 dell'anno `$anno`, registrato nell'esercizio `$nell`. */
function t4d_incassa(array $s, int $anno, string $il, float $euro, int $nell): void
{
    $quota = (int) DB::table('rate_quote')->where('rata_id', t4d_rata($s, $anno))->value('id');
    app(StoreIncassoRateAction::class)->execute([
        'pagante_id' => $s['ugo']->id, 'cassa_id' => $s['cassa']->id, 'gestione_id' => $s[$anno]['g']->id, 'data_pagamento' => $il, 'importo_totale' => $euro,
        'descrizione' => 'Bonifico di Ugo', 'dettaglio_pagamenti' => [['rata_id' => $quota, 'importo' => $euro]],
    ], $s['c'], $s[$nell]['e']);
}

/** Il 2024 vuoto e chiuso, il 2025 chiuso a € 60,00 di debito, il 2026 aperto e in pari (vedi la testa del file). */
function t4d_treAnni($test): array
{
    $s = t4d_condominio();
    $s[2024] = ['e' => Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2024', 'data_inizio' => '2024-01-01', 'data_fine' => '2024-12-31', 'stato' => 'bloccato'])];
    t4d_anno($s, 2025);
    t4d_emetti($test, $s, 2025);
    t4d_incassa($s, 2025, '2025-03-20', 40.00, 2025);
    t4d_anno($s, 2026);
    DB::table('esercizi')->where('id', $s[2025]['e']->id)->update(['stato' => 'bloccato']);
    t4d_emetti($test, $s, 2026);
    t4d_incassa($s, 2025, '2026-02-12', 60.00, 2026);
    t4d_incassa($s, 2026, '2026-02-12', 100.00, 2026);

    return $s;
}

function t4d_indirizzo(array $s, ?Anagrafica $chi = null, ?string $esercizi = null): string
{
    return route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $chi ?? $s['ugo']]) . ($esercizi !== null ? "?esercizi={$esercizi}" : '');
}

/** La visita parziale che fa la finestra di stampa quando si apre: solo i saldi. */
function t4d_parziale(): array
{
    return ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'gestionale/pianiRate/EstrattoContoAnagrafica', 'X-Inertia-Partial-Data' => 'saldi_per_stampa'];
}

// ─── Le prove ────────────────────────────────────────────────────────────────────────────────────────────────────────────────

it('la pagina non calcola i saldi della stampa finché la finestra non li chiede', function () {
    $s = t4d_treAnni($this);

    $props = $this->actingAs($this->user)->get(t4d_indirizzo($s))->assertOk()->viewData('page')['props'];
    expect($props)->not->toHaveKey('saldi_per_stampa')
        ->and($props)->toHaveKey('blocchi');
});

it('chiesti, danno la chiusura di ogni esercizio non a video, dal più recente: quella del blocco di quell\'esercizio', function () {
    $s = t4d_treAnni($this);

    // Di serie la pagina mostra il 2026: la finestra chiede il 2025 (100 − 40 = € 60,00 di debito) e il 2024 (niente).
    $saldi = $this->actingAs($this->user)->get(t4d_indirizzo($s), t4d_parziale())->assertOk()->json('props.saldi_per_stampa');
    expect($saldi)->toBe([
        ['id' => $s[2025]['e']->id, 'di_oggi' => false, 'fine' => '31/12/2025', 'chiusura_raw' => 6000, 'chiusura' => '€ 60,00'],
        ['id' => $s[2024]['e']->id, 'di_oggi' => false, 'fine' => '31/12/2024', 'chiusura_raw' => 0, 'chiusura' => '€ 0,00'],
    ]);

    // La stessa cifra che la pagina mostra quando il 2025 è a video.
    $blocco = $this->actingAs($this->user)->get(t4d_indirizzo($s, esercizi: (string) $s[2025]['e']->id))->assertOk()->viewData('page')['props']['blocchi'][0];
    expect($blocco['chiusura_raw'])->toBe(6000);

    // Con il 2025 e il 2024 a video resta il 2026, quello di oggi.
    $saldi = $this->actingAs($this->user)->get(t4d_indirizzo($s, esercizi: "{$s[2025]['e']->id},{$s[2024]['e']->id}"), t4d_parziale())->assertOk()->json('props.saldi_per_stampa');
    expect($saldi)->toBe([['id' => $s[2026]['e']->id, 'di_oggi' => true, 'fine' => '31/12/2026', 'chiusura_raw' => 0, 'chiusura' => '€ 0,00']]);

    // Con tutti a video non c'è niente da calcolare.
    $tutti = "{$s[2026]['e']->id},{$s[2025]['e']->id},{$s[2024]['e']->id}";
    expect($this->actingAs($this->user)->get(t4d_indirizzo($s, esercizi: $tutti), t4d_parziale())->assertOk()->json('props.saldi_per_stampa'))->toBe([]);
});

it('la persona o l\'esercizio di un altro condominio rispondono 404 anche alla visita dei saldi', function () {
    $s = t4d_treAnni($this);
    $altro = t4d_condominio();
    t4d_anno($altro, 2026);

    $this->actingAs($this->user)->get(t4d_indirizzo($s, $altro['ugo']), t4d_parziale())->assertNotFound();
    $this->actingAs($this->user)->get(t4d_indirizzo($s, esercizi: (string) $altro[2026]['e']->id), t4d_parziale())->assertNotFound();
});

it('senza nessun esercizio i saldi della stampa sono vuoti', function () {
    $s = t4d_condominio();

    expect($this->actingAs($this->user)->get(t4d_indirizzo($s), t4d_parziale())->assertOk()->json('props.saldi_per_stampa'))->toBe([]);
});
