<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La riga rapida in testa all'estratto conto di una persona: con l'esercizio in corso in testa dice subito quanto resta da pagare delle rate degli
 * anni prima (per anno) e quali saldi sono stati riportati nel nuovo esercizio, con l'anno d'origine. Con un altro esercizio in testa non c'è.
 *
 * Lo scenario, cifre fatte a mano: il 2025 con un piano di € 2.268,00 in 12 rate, cioè € 189,00 a rata per Ugo (100 % dell'unità); la rata 1 emessa il
 * 05/01/2025 e le altre in bozza. Il 2026 è l'esercizio in corso. Il 2025 non è più quello di oggi: si legge «bloccato».
 *
 * Che cosa NON copre: la grafica della riga (la prova del componente è in `RigaRapidaAnniPrima.test.ts`).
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
use App\Models\Saldo;
use App\Models\Tabella;
use App\Models\User;
use App\Services\Gestionale\Esercizi\RiepilogoDellApertura;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__ . '/../GestionaleTestHelpers.php';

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

/** Un condominio con l'Interno 1, la banca, i conti che servono e Ugo proprietario al 100 %. */
function rrec_condominio(): array
{
    static $seq = 0;
    $seq++;
    $c = Condominio::factory()->create();
    $unita = Immobile::create(['condominio_id' => $c->id, 'tipo' => 'appartamento', 'codice_immobile' => "RREC-{$seq}", 'nome' => 'Interno 1', 'interno' => '1']);
    $banca = ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.10', 'nome' => 'Banca', 'tipo' => 'attivo', 'ruolo' => 'banca', 'categoria' => 'liquidita']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.20', 'nome' => 'Crediti verso condomini', 'tipo' => 'attivo', 'ruolo' => 'crediti_condomini', 'categoria' => 'crediti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.10', 'nome' => 'Anticipi', 'tipo' => 'passivo', 'ruolo' => 'anticipi_condomini', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.20', 'nome' => 'Gestione rate', 'tipo' => 'passivo', 'ruolo' => 'gestione_rate', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '30.10', 'nome' => 'Passate gestioni', 'tipo' => 'passivo', 'ruolo' => 'passate_gestioni', 'categoria' => 'debiti']);
    $cassa = Cassa::create(['condominio_id' => $c->id, 'conto_contabile_id' => $banca->id, 'nome' => 'Banca principale', 'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 0]);
    $ugo = Anagrafica::forceCreate(['nome' => 'Ugo Uno', 'email' => "rrec-u{$seq}@test.it", 'indirizzo' => 'Via Roma 1', 'codice_fiscale' => 'RRECUGOXXXX' . str_pad((string) $seq, 5, '0', STR_PAD_LEFT)]);
    $ugo->condomini()->syncWithoutDetaching([$c->id]);
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $ugo->id, 'immobile_id' => $unita->id, 'tipologia' => 'proprietario', 'quota' => 100, 'attivo' => true, 'data_inizio' => '2019-01-01', 'created_at' => now(), 'updated_at' => now()]);

    return ['c' => $c, 'unita' => $unita, 'cassa' => $cassa, 'ugo' => $ugo];
}

/** L'esercizio `$anno` con la sua gestione ordinaria e un piano di `$totale` centesimi in 12 rate dal 05/01, approvato, senza i saldi. */
function rrec_anno(array &$s, int $anno, int $totale = 226800, ?string $dal = null, ?string $al = null): void
{
    $e = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => "Esercizio {$anno}", 'data_inizio' => $dal ?? "{$anno}-01-01", 'data_fine' => $al ?? "{$anno}-12-31", 'stato' => 'aperto']);
    $g = Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => "Ordinaria {$anno}", 'tipo' => 'ordinaria', 'data_inizio' => "{$anno}-01-01", 'data_fine' => "{$anno}-12-31"]);
    legaAEsercizio($e, $g->id);
    $pc = PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $g->id, 'nome' => "PC {$anno}"]);
    $conto = Conto::create(['piano_conto_id' => $pc->id, 'nome' => 'Spese generali', 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => $totale]);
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

function rrec_rata(array $s, int $anno, int $n): int
{
    return (int) DB::table('rate')->where('piano_rate_id', $s[$anno]['piano']->id)->where('numero_rata', $n)->value('id');
}

function rrec_emetti($test, array $s, int $anno, string $il): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s[$anno]['piano']]), [
        'rate_ids' => [rrec_rata($s, $anno, 1)], 'data_emissione' => $il, 'invia_notifiche' => false,
    ])->assertSessionHasNoErrors();
}

/** Un versamento di Ugo sulla rata 1 del 2025, registrato nel 2025. */
function rrec_incassa(array $s, string $il, float $euro): void
{
    $quota = (int) DB::table('rate_quote')->where('rata_id', rrec_rata($s, 2025, 1))->value('id');
    app(StoreIncassoRateAction::class)->execute([
        'pagante_id' => $s['ugo']->id, 'cassa_id' => $s['cassa']->id, 'gestione_id' => $s[2025]['g']->id, 'data_pagamento' => $il, 'importo_totale' => $euro,
        'descrizione' => 'Bonifico di Ugo', 'dettaglio_pagamenti' => [['rata_id' => $quota, 'importo' => $euro]],
    ], $s['c'], $s[2025]['e']);
}

/** Il 2025 con la rata 1 emessa da € 189,00 (se `$emessa`), il 2026 in corso. */
function rrec_dueAnni($test, bool $emessa = true): array
{
    $s = rrec_condominio();
    rrec_anno($s, 2025);
    if ($emessa) {
        rrec_emetti($test, $s, 2025, '2025-01-05');
    }
    rrec_anno($s, 2026);
    DB::table('esercizi')->where('id', $s[2025]['e']->id)->update(['stato' => 'bloccato']);

    return $s;
}

function rrec_riga($test, array $s, ?Anagrafica $persona = null, ?string $esercizi = null): ?array
{
    $url = route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $persona ?? $s['ugo']]) . ($esercizi !== null ? "?esercizi={$esercizi}" : '');

    return $test->actingAs($test->user)->get($url)->assertOk()->viewData('page')['props']['riga_rapida'];
}

it('con il 2026 in testa, una rata del 2025 emessa e non pagata (€ 189,00) è nella riga rapida, con l\'anno e l\'id dell\'esercizio', function () {
    $s = rrec_dueAnni($this);

    $riga = rrec_riga($this, $s);

    expect($riga['rate'])->toBe([['esercizio_id' => (int) $s[2025]['e']->id, 'anno' => '2025', 'numero' => 1, 'totale_cents' => 18900]])
        ->and($riga['rate_totale_cents'])->toBe(18900)
        ->and($riga['saldi'])->toBe([]);
});

it('un pagamento parziale conta il residuo: € 50,00 versati sui € 189,00 lasciano € 139,00', function () {
    $s = rrec_dueAnni($this);
    rrec_incassa($s, '2025-03-20', 50.00);

    $riga = rrec_riga($this, $s);

    expect($riga['rate'][0]['totale_cents'])->toBe(13900)->and($riga['rate_totale_cents'])->toBe(13900);
});

it('una rata non emessa (senza scrittura contabile) non conta: senza rate emesse e senza saldi la riga non c\'è', function () {
    $s = rrec_dueAnni($this, emessa: false);

    expect(rrec_riga($this, $s))->toBeNull();
});

it('una rata pagata per intero non conta: la riga non c\'è', function () {
    $s = rrec_dueAnni($this);
    rrec_incassa($s, '2025-03-20', 189.00);

    expect(rrec_riga($this, $s))->toBeNull();
});

it('Verdi, che non ha rate né saldi, non ha la riga: le rate di Ugo non sono sue', function () {
    $s = rrec_dueAnni($this);
    $verdi = Anagrafica::forceCreate(['nome' => 'Vera Verdi', 'email' => 'rrec-verdi@test.it', 'indirizzo' => 'Via Roma 2', 'codice_fiscale' => 'RRECVERXXXX00001']);
    $verdi->condomini()->syncWithoutDetaching([$s['c']->id]);

    expect(rrec_riga($this, $s, $verdi))->toBeNull()
        ->and(rrec_riga($this, $s))->not->toBeNull();
});

it('con il 2025 in testa (?esercizi=) la riga non c\'è, anche se la persona ha una rata non pagata', function () {
    $s = rrec_dueAnni($this);

    expect(rrec_riga($this, $s, esercizi: (string) $s[2025]['e']->id))->toBeNull()
        ->and(rrec_riga($this, $s, esercizi: $s[2026]['e']->id . ',' . $s[2025]['e']->id))->not->toBeNull();
});

it('le rate della stessa persona in un altro condominio non contano', function () {
    $s = rrec_dueAnni($this);
    $altro = rrec_condominio();
    rrec_anno($altro, 2025);
    rrec_emetti($this, $altro, 2025, '2025-01-05');
    rrec_anno($altro, 2026);
    DB::table('esercizi')->where('id', $altro[2025]['e']->id)->update(['stato' => 'bloccato']);
    // La quota emessa nell'altro condominio è dello stesso Ugo di questo.
    DB::table('rate_quote')->whereIn('rata_id', DB::table('rate')->where('piano_rate_id', $altro[2025]['piano']->id)->pluck('id'))->update(['anagrafica_id' => $s['ugo']->id]);

    $riga = rrec_riga($this, $s);

    expect($riga['rate'])->toHaveCount(1)->and($riga['rate_totale_cents'])->toBe(18900);
});

it('più anni: le rate di ogni esercizio finito prima, dal più vecchio, con il totale', function () {
    $s = rrec_condominio();
    rrec_anno($s, 2024, 156000);
    rrec_emetti($this, $s, 2024, '2024-01-05');
    rrec_anno($s, 2025);
    rrec_emetti($this, $s, 2025, '2025-01-05');
    rrec_anno($s, 2026);
    DB::table('esercizi')->whereIn('id', [$s[2024]['e']->id, $s[2025]['e']->id])->update(['stato' => 'bloccato']);

    $riga = rrec_riga($this, $s);

    expect(array_column($riga['rate'], 'anno'))->toBe(['2024', '2025'])
        ->and(array_column($riga['rate'], 'totale_cents'))->toBe([13000, 18900])
        ->and($riga['rate_totale_cents'])->toBe(31900);
});

it('un saldo di € 450,00 a debito nel 2026 con origine dichiarata il 2023 si legge «pregresso dell\'esercizio 2023», con l\'anno d\'origine', function () {
    $s = rrec_dueAnni($this, emessa: false);
    $e2023 = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2023', 'data_inizio' => '2023-01-01', 'data_fine' => '2023-12-31', 'stato' => 'bloccato']);
    Saldo::create(['esercizio_id' => $s[2026]['e']->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => $s['ugo']->id, 'immobile_id' => $s['unita']->id,
        'gestione_id' => $s[2026]['g']->id, 'saldo_iniziale' => 45000, 'origine' => 'manuale', 'is_applicato' => false,
        'origine_dichiarata' => 'esercizio', 'esercizio_origine_id' => $e2023->id]);

    $riga = rrec_riga($this, $s);

    expect($riga['rate'])->toBe([])->and($riga['rate_totale_cents'])->toBe(0)
        ->and($riga['saldi'])->toBe([['importo_cents' => 45000, 'etichetta' => 'pregresso dell\'esercizio 2023', 'esercizio_origine_anno' => '2023', 'unita' => null]]);
});

it('un saldo non dichiarato dice «origine non dichiarata»; due saldi con la stessa origine e lo stesso segno si sommano', function () {
    $s = rrec_dueAnni($this, emessa: false);
    foreach ([10000, 5000] as $importo) {
        Saldo::create(['esercizio_id' => $s[2026]['e']->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => $s['ugo']->id, 'immobile_id' => $s['unita']->id,
            'gestione_id' => $s[2026]['g']->id, 'saldo_iniziale' => $importo, 'origine' => 'manuale', 'is_applicato' => false]);
    }

    expect(rrec_riga($this, $s)['saldi'])->toBe([['importo_cents' => 15000, 'etichetta' => 'origine non dichiarata', 'esercizio_origine_anno' => null, 'unita' => null]]);
});

it('un credito di € 120,00 nel 2026 esce negativo, e un saldo di un passaggio (subentro_id) non conta', function () {
    $s = rrec_dueAnni($this, emessa: false);
    $e2025 = $s[2025]['e'];
    Saldo::create(['esercizio_id' => $s[2026]['e']->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => $s['ugo']->id, 'immobile_id' => $s['unita']->id,
        'gestione_id' => $s[2026]['g']->id, 'saldo_iniziale' => -12000, 'origine' => 'manuale', 'is_applicato' => false,
        'origine_dichiarata' => 'esercizio', 'esercizio_origine_id' => $e2025->id]);
    $dellPassaggio = Saldo::create(['esercizio_id' => $s[2026]['e']->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => $s['ugo']->id, 'immobile_id' => $s['unita']->id,
        'gestione_id' => $s[2026]['g']->id, 'saldo_iniziale' => 77700, 'origine' => 'manuale', 'is_applicato' => false]);
    $subentro = \App\Models\Gestionale\Subentro::forceCreate(['condominio_id' => $s['c']->id, 'immobile_id' => $s['unita']->id, 'tipologia' => 'proprietario',
        'tipo_passaggio' => 'vendita', 'anagrafica_uscente_id' => $s['ugo']->id, 'decorrenza' => '2026-02-01']);
    DB::table('saldi')->where('id', $dellPassaggio->id)->update(['subentro_id' => $subentro->id]);

    $saldi = rrec_riga($this, $s)['saldi'];

    expect($saldi)->toBe([['importo_cents' => -12000, 'etichetta' => 'pregresso dell\'esercizio 2025', 'esercizio_origine_anno' => '2025', 'unita' => null]]);
});

it('i saldi di un altro esercizio o di un\'altra persona non entrano nella riga', function () {
    $s = rrec_dueAnni($this, emessa: false);
    $altra = Anagrafica::forceCreate(['nome' => 'Vera Verdi', 'email' => 'rrec-verdi2@test.it', 'indirizzo' => 'Via Roma 2', 'codice_fiscale' => 'RRECVERXXXX00002']);
    $altra->condomini()->syncWithoutDetaching([$s['c']->id]);
    Saldo::create(['esercizio_id' => $s[2026]['e']->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => $altra->id, 'immobile_id' => $s['unita']->id,
        'gestione_id' => $s[2026]['g']->id, 'saldo_iniziale' => 9900, 'origine' => 'manuale', 'is_applicato' => false]);
    DB::table('esercizi')->where('id', $s[2025]['e']->id)->update(['stato' => 'aperto']);
    Saldo::create(['esercizio_id' => $s[2025]['e']->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => $s['ugo']->id, 'immobile_id' => $s['unita']->id,
        'gestione_id' => $s[2025]['g']->id, 'saldo_iniziale' => 8800, 'origine' => 'manuale', 'is_applicato' => false]);
    DB::table('esercizi')->where('id', $s[2025]['e']->id)->update(['stato' => 'bloccato']);

    expect(rrec_riga($this, $s))->toBeNull();
});

it('rateDegliAnniPrima restituisce come prima: il 2025 con € 189,00, detto «del 2025»', function () {
    $s = rrec_dueAnni($this);

    expect(RiepilogoDellApertura::rateDegliAnniPrima($s[2026]['e']))->toBe([['esercizio' => 'del 2025', 'numero' => 1, 'totale_cents' => 18900]]);
});

it('un piano di prima, senza l\'esercizio scritto (esercizio_id nullo), conta con l\'esercizio che se ne deduce: € 189,00 (2025), nella riga e nel riepilogo', function () {
    $s = rrec_dueAnni($this);
    DB::table('piani_rate')->where('id', $s[2025]['piano']->id)->update(['esercizio_id' => null]);

    $riga = rrec_riga($this, $s);

    expect($riga['rate'])->toBe([['esercizio_id' => (int) $s[2025]['e']->id, 'anno' => '2025', 'numero' => 1, 'totale_cents' => 18900]])
        ->and(RiepilogoDellApertura::rateDegliAnniPrima($s[2026]['e']))->toBe([['esercizio' => 'del 2025', 'numero' => 1, 'totale_cents' => 18900]]);
});

it('un esercizio a cavallo si scrive «2024/2025» nella riga', function () {
    $s = rrec_condominio();
    rrec_anno($s, 2024, 226800, '2024-07-01', '2025-06-30');
    rrec_emetti($this, $s, 2024, '2024-07-05');
    rrec_anno($s, 2026);
    DB::table('esercizi')->where('id', $s[2024]['e']->id)->update(['stato' => 'bloccato']);

    expect(rrec_riga($this, $s)['rate'][0])->toMatchArray(['anno' => '2024/2025', 'totale_cents' => 18900]);
});

/** Un saldo del 2026 sull'unità, senza la persona (`anagrafica_id` nullo). */
function rrec_saldoDellUnita(array $s, int $importo, ?int $unita = null, array $altro = []): Saldo
{
    return Saldo::create(['esercizio_id' => $s[2026]['e']->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => null, 'immobile_id' => $unita ?? $s['unita']->id,
        'gestione_id' => $s[2026]['g']->id, 'saldo_iniziale' => $importo, 'origine' => 'manuale', 'is_applicato' => false] + $altro);
}

it('un saldo dell\'unità senza persona entra con il nome dell\'unità come lo scrive la card; un credito esce negativo', function () {
    $s = rrec_dueAnni($this, emessa: false);
    $e2023 = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2023', 'data_inizio' => '2023-01-01', 'data_fine' => '2023-12-31', 'stato' => 'bloccato']);
    rrec_saldoDellUnita($s, 45000, altro: ['origine_dichiarata' => 'esercizio', 'esercizio_origine_id' => $e2023->id]);
    $s['unita']->update(['piano' => 'terra']);

    expect(rrec_riga($this, $s)['saldi'])->toBe([['importo_cents' => 45000, 'etichetta' => 'pregresso dell\'esercizio 2023', 'esercizio_origine_anno' => '2023', 'unita' => 'Int. 1 - P. terra']]);
});

it('con due unità i saldi si tengono separati per unità; quelli di un\'unità di altri non entrano', function () {
    $s = rrec_dueAnni($this, emessa: false);
    $seconda = Immobile::create(['condominio_id' => $s['c']->id, 'tipo' => 'appartamento', 'codice_immobile' => 'RREC-B', 'nome' => 'Box', 'interno' => null]);
    $altrui = Immobile::create(['condominio_id' => $s['c']->id, 'tipo' => 'appartamento', 'codice_immobile' => 'RREC-C', 'nome' => 'Interno 9', 'interno' => '9']);
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $s['ugo']->id, 'immobile_id' => $seconda->id, 'tipologia' => 'proprietario', 'quota' => 100, 'attivo' => true, 'data_inizio' => '2019-01-01', 'created_at' => now(), 'updated_at' => now()]);
    rrec_saldoDellUnita($s, 10000);
    rrec_saldoDellUnita($s, 20000, $seconda->id);
    rrec_saldoDellUnita($s, 30000, $altrui->id);

    $saldi = collect(rrec_riga($this, $s)['saldi'])->pluck('importo_cents', 'unita')->all();

    expect($saldi)->toBe(['Int. 1' => 10000, 'Box' => 20000]);
});

it('una riga legata a un passaggio (passaggio_id) non conta, né sulla persona né sull\'unità', function () {
    $s = rrec_dueAnni($this, emessa: false);
    $subentro = \App\Models\Gestionale\Subentro::forceCreate(['condominio_id' => $s['c']->id, 'immobile_id' => $s['unita']->id, 'tipologia' => 'proprietario',
        'tipo_passaggio' => 'vendita', 'anagrafica_uscente_id' => $s['ugo']->id, 'decorrenza' => '2026-02-01']);
    $riga = rrec_saldoDellUnita($s, 5000);
    $riga2 = Saldo::create(['esercizio_id' => $s[2026]['e']->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => $s['ugo']->id, 'immobile_id' => $s['unita']->id,
        'gestione_id' => $s[2026]['g']->id, 'saldo_iniziale' => 6000, 'origine' => 'manuale', 'is_applicato' => false]);
    DB::table('saldi')->whereIn('id', [$riga->id, $riga2->id])->update(['passaggio_id' => $subentro->id]);

    expect(rrec_riga($this, $s))->toBeNull();
});

it('l\'origine «dovuto con questo piano» si dice «chiesto con le rate del 2026»', function () {
    $s = rrec_dueAnni($this, emessa: false);
    Saldo::create(['esercizio_id' => $s[2026]['e']->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => $s['ugo']->id, 'immobile_id' => $s['unita']->id,
        'gestione_id' => $s[2026]['g']->id, 'saldo_iniziale' => 7000, 'origine' => 'manuale', 'is_applicato' => false, 'origine_dichiarata' => 'con_il_piano']);

    expect(rrec_riga($this, $s)['saldi'])->toBe([['importo_cents' => 7000, 'etichetta' => 'chiesto con le rate del 2026', 'esercizio_origine_anno' => null, 'unita' => null]]);
});
