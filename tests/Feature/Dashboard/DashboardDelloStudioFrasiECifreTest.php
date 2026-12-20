<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Le frasi e le cifre della dashboard dello studio che dicevano un'altra cosa (1.13.0-beta.5, tappa 8)
 *
 * Mario, amministratore, guarda «Aurora» il 16/12/2026 alle 11:00 di Roma.
 *
 * - «1 scadenza passata» porta fra parentesi la somma delle sole voci scadute: la delega da € 3,39 scaduta a giugno, non anche quella da € 500,00 di
 *   gennaio (prima «€ 503,39»).
 * - «Saldo negativo» porta la cifra senza il meno (prima «€ -100,00»).
 * - Un'assemblea con due convocazioni è una voce sola nelle Scadenze: le sue sedute in agenda non contano di nuovo (prima tre voci).
 * - Una fattura scaduta da 30 giorni esatti è «attenzione»: «critico» è da più di 30 giorni (prima già critica).
 * - Nelle frasi del Monitoraggio fra «€» e la cifra c'è uno spazio che non va a capo.
 * - «Nessuna assemblea nell'anno» solo nei condomini che hanno già un'assemblea nel programma (decisione 1454 (2)), con una query per tutti i condomini.
 * - Gli F24 da versare portano anche, a parte, le ritenute non ancora in una delega (decisione 1454 (1)).
 *
 * Centesimi.
 */

use App\Enums\Assemblee\StatoAssemblea;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\StatoPagamentoFattura;
use App\Models\Assemblee\Assemblea;
use App\Models\Assemblee\SedutaDellAssemblea;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Fornitore;
use App\Models\Gestionale\DelegaF24;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\User;
use App\Services\Assemblee\AgendaDellAssemblea;
use App\Services\Dashboard\LetturaDelloStudio;
use App\Services\Dashboard\StudioMonitoraggioService;
use App\Services\Dashboard\StudioScadenzeService;
use App\Services\Gestionale\Debiti\ElencoRateScadute;
use App\Services\RecurrenceService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role as RuoloSpatie;

require_once __DIR__.'/../Treasury/TesoreriaScenario.php';

const DFC_NBSP = "\u{00A0}";

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    // Il 16/12/2026 alle 11:00 di Roma.
    Carbon::setTestNow(Carbon::parse('2026-12-16 10:00:00', 'UTC'));
    $this->mario = User::factory()->create(['email_verified_at' => now()]);
    $this->mario->assignRole(Role::AMMINISTRATORE->value);
    $this->mario = $this->mario->fresh();
});

afterEach(fn () => Carbon::setTestNow());

function dfcMonitoraggio(?int $condominioId, User $chi): array
{
    return (new StudioMonitoraggioService(app()->make(LetturaDelloStudio::class)))->calcola($condominioId, $chi);
}

function dfcScadenze(?int $condominioId, User $chi): array
{
    return (new StudioScadenzeService(app()->make(LetturaDelloStudio::class), app(ElencoRateScadute::class), app(RecurrenceService::class)))
        ->calcola($condominioId, true, $chi);
}

function dfcAnomalia(array $monitoraggio, string $nome, string $area): ?array
{
    $riga = collect($monitoraggio['condomini'])->firstWhere('nome', $nome);

    return $riga === null ? null : collect($riga['anomalie'])->firstWhere('area', $area);
}

function dfcEsercizio(Condominio $c): Esercizio
{
    return Esercizio::create(['condominio_id' => $c->id, 'nome' => '2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'stato' => Esercizio::IN_CORSO]);
}

function dfcDelega(Condominio $c, Esercizio $e, string $scadenza, int $cents, int $utente): DelegaF24
{
    return DelegaF24::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'condominio_id' => $c->id, 'esercizio_id' => $e->id, 'stato' => 'bozza',
        'plafond' => \App\Enums\Fiscale\PlafondRitenuta::cases()[0]->value, 'data_scadenza' => $scadenza, 'totale_debito' => $cents, 'saldo' => 0,
        'user_id' => $utente]);
}

function dfcFattura(Condominio $c, Esercizio $e, string $scadenza, string $numero): FatturaPassiva
{
    $f = Fornitore::firstOrCreate(['partita_iva' => '12345678901'], ['ragione_sociale' => 'Luigi Impianti']);

    return FatturaPassiva::create(['condominio_id' => $c->id, 'esercizio_id' => $e->id, 'fornitore_id' => $f->id, 'numero_documento' => $numero,
        'tipo_documento' => 'fattura', 'data_documento' => '2026-10-01', 'data_scadenza' => $scadenza, 'importo_imponibile' => 10000, 'importo_iva' => 0,
        'importo_ritenuta' => 0, 'totale_documento' => 10000, 'netto_a_pagare' => 10000, 'stato_approvazione' => 'approvata',
        'stato_pagamento' => StatoPagamentoFattura::APERTA->value]);
}

function dfcAssemblea(Condominio $c, ?string $data, StatoAssemblea $stato): Assemblea
{
    return Assemblea::create(['condominio_id' => $c->id, 'ambito' => 'condominio', 'tipo' => 'ordinaria', 'origine' => 'programma', 'stato' => $stato->value,
        'data' => $data, 'luogo' => 'Sala Aurora', 'modalita' => 'presenza']);
}

test('«1 scadenza passata» porta fra parentesi solo le voci scadute: € 3,39, non anche la delega da € 500,00 di gennaio', function () {
    $aurora = Condominio::factory()->create(['nome' => 'Aurora']);
    $e = dfcEsercizio($aurora);
    dfcDelega($aurora, $e, '2026-06-16', 339, $this->mario->id);
    dfcDelega($aurora, $e, '2027-01-16', 50000, $this->mario->id);

    $f24 = dfcAnomalia(dfcMonitoraggio($aurora->id, $this->mario), 'Aurora', 'f24');

    expect($f24)->toMatchArray(['gravita' => 'critico', 'testo' => '1 scadenza passata (€'.DFC_NBSP.'3,39)']);

    // Con due scadute: la somma delle due, sempre senza quella di gennaio.
    dfcDelega($aurora, $e, '2026-11-16', 1000, $this->mario->id);
    expect(dfcAnomalia(dfcMonitoraggio($aurora->id, $this->mario), 'Aurora', 'f24')['testo'])->toBe('2 scadenze passate (€'.DFC_NBSP.'13,39)');
});

test('nessuna scadenza passata: «versamenti da fare» porta tutto il da versare, come prima', function () {
    $aurora = Condominio::factory()->create(['nome' => 'Aurora']);
    $e = dfcEsercizio($aurora);
    dfcDelega($aurora, $e, '2027-01-16', 50000, $this->mario->id);
    dfcDelega($aurora, $e, '2027-02-16', 339, $this->mario->id);

    expect(dfcAnomalia(dfcMonitoraggio($aurora->id, $this->mario), 'Aurora', 'f24'))
        ->toMatchArray(['gravita' => 'attenzione', 'testo' => '2 versamenti da fare (€'.DFC_NBSP.'503,39 · scad. 16/01)']);
});

test('«Saldo negativo» porta la cifra senza il meno: «negativo» dice già il segno', function () {
    $s = tsrBase($this, '2026-12-16 10:00:00');
    $s['c']->update(['nome' => 'Aurora']);
    $banca = tsrCassa($s['c']->id, 'banca', 'Banca', '1010');
    tsrScrittura($s, '2026-02-01', 'pagamento_fornitore', $s['debiti'], $banca->conto_contabile_id, 9931222);

    $liquidita = dfcAnomalia(dfcMonitoraggio($s['c']->id, $this->mario), 'Aurora', 'liquidita');

    expect($liquidita)->toMatchArray(['gravita' => 'critico', 'testo' => 'Saldo negativo €'.DFC_NBSP.'99.312,22'])
        ->and($liquidita['testo'])->not->toContain('-');
});

test('un\'assemblea con due convocazioni è una voce sola nelle Scadenze, non tre: con il sopralluogo in agenda «Prossimi 7 giorni» conta 2', function () {
    $aurora = Condominio::factory()->create(['nome' => 'Aurora']);
    $a = dfcAssemblea($aurora, '2026-12-23', StatoAssemblea::CONVOCATA);
    SedutaDellAssemblea::create(['assemblea_id' => $a->id, 'convocazione' => 'prima', 'numero' => 1, 'fissata_il' => '2026-12-22 23:00:00']);
    SedutaDellAssemblea::create(['assemblea_id' => $a->id, 'convocazione' => 'seconda', 'numero' => 1, 'fissata_il' => '2026-12-23 18:00:00']);
    AgendaDellAssemblea::sincronizza($a->fresh());
    // Un appuntamento qualsiasi dell'agenda resta.
    \App\Models\Evento::create(['title' => 'Sopralluogo tetto', 'start_time' => '2026-12-18 09:30:00', 'end_time' => '2026-12-18 10:30:00',
        'created_by' => $this->mario->id, 'visibility' => 'public', 'is_approved' => true])->condomini()->attach($aurora->id);
    // Le due sedute sono in agenda, con `meta.seduta_id`.
    expect(\App\Models\Evento::query()->whereNotNull('meta')->get()->filter(fn ($e) => isset($e->meta['seduta_id']))->count())->toBe(2);
    $this->actingAs($this->mario);

    $s = dfcScadenze(null, $this->mario);
    $voci = collect($s['voci'])->whereIn('tipo', ['assemblee', 'agenda'])->map(fn ($v) => $v['tipo'].' '.$v['data'].' '.$v['titolo'])->values()->all();

    expect($voci)->toBe(['agenda 2026-12-18 Sopralluogo tetto', 'assemblee 2026-12-23 Assemblea Ordinaria'])
        ->and($s['riepilogo']['prossimi_7gg_count'])->toBe(2)
        ->and($s['riepilogo']['prossimi_30gg_count'])->toBe(2);
});

test('chi non vede le assemblee non riceve né l\'assemblea né le sue sedute, come prima; l\'appuntamento dell\'agenda sì', function () {
    RuoloSpatie::findOrCreate('Studio senza assemblee', 'web')->syncPermissions([Permission::ACCESS_ADMIN_PANEL->value,
        Permission::VIEW_CONDOMINI->value, Permission::VIEW_EVENTS->value]);
    $luigi = User::factory()->create(['email_verified_at' => now()]);
    $luigi->assignRole('Studio senza assemblee');
    $luigi = $luigi->fresh();
    $aurora = Condominio::factory()->create(['nome' => 'Aurora']);
    $a = dfcAssemblea($aurora, '2026-12-23', StatoAssemblea::CONVOCATA);
    SedutaDellAssemblea::create(['assemblea_id' => $a->id, 'convocazione' => 'prima', 'numero' => 1, 'fissata_il' => '2026-12-22 23:00:00']);
    SedutaDellAssemblea::create(['assemblea_id' => $a->id, 'convocazione' => 'seconda', 'numero' => 1, 'fissata_il' => '2026-12-23 18:00:00']);
    AgendaDellAssemblea::sincronizza($a->fresh());
    \App\Models\Evento::create(['title' => 'Sopralluogo tetto', 'start_time' => '2026-12-18 09:30:00', 'end_time' => '2026-12-18 10:30:00',
        'created_by' => $this->mario->id, 'visibility' => 'public', 'is_approved' => true])->condomini()->attach($aurora->id);
    $this->actingAs($luigi);

    $s = dfcScadenze(null, $luigi);

    expect(collect($s['voci'])->map(fn ($v) => $v['tipo'].' '.$v['titolo'])->all())->toBe(['agenda Sopralluogo tetto'])
        ->and($s['riepilogo']['prossimi_7gg_count'])->toBe(1);
});

test('una fattura scaduta da 30 giorni esatti è «attenzione»; da 31 è «critico», come dice il criterio', function () {
    $aurora = Condominio::factory()->create(['nome' => 'Aurora']);
    $e = dfcEsercizio($aurora);
    $fattura = dfcFattura($aurora, $e, '2026-11-16', 'FT-30');

    $trenta = dfcAnomalia(dfcMonitoraggio($aurora->id, $this->mario), 'Aurora', 'fornitori');
    $criterio = collect(dfcMonitoraggio($aurora->id, $this->mario)['aree'])->firstWhere('key', 'fornitori')['criterio'];
    expect($trenta)->toMatchArray(['gravita' => 'attenzione', 'testo' => '1 fattura scaduta (€'.DFC_NBSP.'100,00)'])
        ->and($criterio)->toContain('da più di 30 giorni');

    $fattura->update(['data_scadenza' => '2026-11-15']);
    expect(dfcAnomalia(dfcMonitoraggio($aurora->id, $this->mario), 'Aurora', 'fornitori')['gravita'])->toBe('critico');
});

test('nelle frasi e nei criteri del Monitoraggio fra «€» e la cifra c\'è lo spazio che non va a capo, mai quello normale', function () {
    $s = tsrBase($this, '2026-12-16 10:00:00');
    $s['c']->update(['nome' => 'Aurora']);
    $banca = tsrCassa($s['c']->id, 'banca', 'Banca', '1010');
    tsrScrittura($s, '2026-01-01', 'apertura', $banca->conto_contabile_id, $s['passate'], 50000);
    dfcDelega($s['c'], $s['e'], '2026-12-20', 339, $this->mario->id);
    dfcFattura($s['c'], $s['e'], '2026-12-10', 'FT-1');

    $m = dfcMonitoraggio($s['c']->id, $this->mario);
    $frasi = [...collect($m['condomini'][0]['anomalie'])->pluck('testo')->all(), ...collect($m['aree'])->pluck('criterio')->all()];
    $conEuro = array_values(array_filter($frasi, fn ($f) => str_contains($f, '€')));

    expect(collect($m['condomini'][0]['anomalie'])->pluck('testo', 'area')->all())->toMatchArray([
        'liquidita' => 'Disponibilità ridotta (€'.DFC_NBSP.'500,00)',
        'f24' => '1 versamento da fare (€'.DFC_NBSP.'3,39 · scad. 20/12)',
        'fornitori' => '1 fattura scaduta (€'.DFC_NBSP.'100,00)',
    ])->and(count($conEuro))->toBe(4);
    foreach ($conEuro as $frase) {
        expect($frase)->not->toContain('€ ')->and($frase)->toContain('€'.DFC_NBSP);
    }
});

test('«Nessuna assemblea nell\'anno» solo nei condomini che hanno già un\'assemblea nel programma, di qualunque anno e non annullata', function () {
    $senza = Condominio::factory()->create(['nome' => 'Aurora']);
    $annoScorso = Condominio::factory()->create(['nome' => 'Borgo']);
    $soloAnnullata = Condominio::factory()->create(['nome' => 'Cedri']);
    $quest = Condominio::factory()->create(['nome' => 'Dalie']);
    foreach ([$senza, $annoScorso, $soloAnnullata, $quest] as $c) {
        dfcEsercizio($c);
    }
    dfcAssemblea($annoScorso, '2025-05-10', StatoAssemblea::CHIUSA);
    dfcAssemblea($soloAnnullata, '2025-05-10', StatoAssemblea::ANNULLATA);
    dfcAssemblea($quest, '2025-05-10', StatoAssemblea::CHIUSA);
    dfcAssemblea($quest, '2026-12-28', StatoAssemblea::CONVOCATA);

    $query = [];
    DB::listen(function ($q) use (&$query) {
        if (preg_match('/from "assemblee"/', $q->sql)) {
            $query[] = $q->sql;
        }
    });
    $m = dfcMonitoraggio(null, $this->mario);
    $avviso = fn (string $nome) => dfcAnomalia($m, $nome, 'adempimenti');

    expect($avviso('Aurora'))->toBeNull()
        ->and($avviso('Borgo'))->toMatchArray(['gravita' => 'attenzione', 'testo' => 'Nessuna assemblea registrata nell’anno corrente'])
        ->and($avviso('Cedri'))->toBeNull()
        ->and($avviso('Dalie'))->toBeNull()
        // Una lettura delle assemblee per tutti i condomini, non una per condominio.
        ->and($query)->toHaveCount(1)
        ->and(collect($m['aree'])->firstWhere('key', 'adempimenti')['criterio'])->toContain('dove le assemblee si tengono nel programma');
});

test('«Nessuna assemblea nell\'anno» dopo il 30 giugno anche con un\'assemblea senza data ancora in preparazione; prima del 1° luglio niente', function () {
    $aurora = Condominio::factory()->create(['nome' => 'Aurora']);
    dfcEsercizio($aurora);
    dfcAssemblea($aurora, null, StatoAssemblea::IN_PREPARAZIONE);

    expect(dfcAnomalia(dfcMonitoraggio(null, $this->mario), 'Aurora', 'adempimenti')['testo'])->toBe('Nessuna assemblea registrata nell’anno corrente');

    Carbon::setTestNow(Carbon::parse('2026-06-30 10:00:00', 'UTC'));
    expect(dfcAnomalia(dfcMonitoraggio(null, $this->mario), 'Aurora', 'adempimenti'))->toBeNull();
});
