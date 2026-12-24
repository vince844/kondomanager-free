<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Le schede «Scadenze» e «Monitoraggio» della dashboard dello studio, con le cifre del gestionale
 *
 * Le richieste vengono dalla prova delle due schede scritta per la grafica nuova; le cifre sono quelle delle letture del gestionale
 * (`App\Services\Dashboard\LetturaDelloStudio`). Le due schede sono differite, ognuna nel suo gruppo; la pagina le chiede dopo.
 *
 * - Scadenze: le cinque fonti (fatture al residuo, deleghe e ritenute fuori delega, rate in scadenza dall'elenco «Rate scadute», assemblee, agenda) e il
 *   riepilogo su tutte le voci, anche oltre le 120 fatture che prima si leggevano;
 * - Monitoraggio: le soglie delle cinque aree, scritte anche in `criterio`; il rendiconto con la regola dei 180 giorni dalla fine dell'esercizio;
 *   «nessuna assemblea nell'anno» solo dopo il 30 giugno di Roma.
 *
 * Centesimi.
 */

use App\Enums\Assemblee\StatoAssemblea;
use App\Enums\Role;
use App\Enums\StatoPagamentoFattura;
use App\Models\Assemblee\Assemblea;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Fornitore;
use App\Models\Gestionale\DelegaF24;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\User;
use App\Services\Dashboard\LetturaDelloStudio;
use App\Services\Dashboard\StudioMonitoraggioService;
use App\Services\Dashboard\StudioScadenzeService;
use App\Services\Gestionale\Debiti\ElencoRateScadute;
use App\Services\RecurrenceService;
use Database\Seeders\RolesAndPermissionsSeeder;

require_once __DIR__.'/../Gestionale/LetturaDebitiProva.php';
require_once __DIR__.'/../Treasury/TesoreriaScenario.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->user = User::factory()->create(['email_verified_at' => now()]);
    $this->user->assignRole(Role::AMMINISTRATORE->value);
    $this->user = $this->user->fresh();
});

function dsmScadenze(?int $condominioId, User $chi, bool $agenda = true): array
{
    return (new StudioScadenzeService(app()->make(LetturaDelloStudio::class), app(ElencoRateScadute::class), app(RecurrenceService::class)))->calcola($condominioId, $agenda, $chi);
}

function dsmMonitoraggio(?int $condominioId, User $chi): array
{
    return (new StudioMonitoraggioService(app()->make(LetturaDelloStudio::class)))->calcola($condominioId, $chi);
}

function dsmFattura(Condominio $c, string $scadenza, int $netto, string $numero, array $altro = []): FatturaPassiva
{
    $fornitore = Fornitore::firstOrCreate(['partita_iva' => '12345678901'], ['ragione_sociale' => 'Termoidraulica Rossi Srl']);
    $esercizio = Esercizio::where('condominio_id', $c->id)->first() ?? Esercizio::factory()->create(['condominio_id' => $c->id, 'stato' => 'aperto']);

    return FatturaPassiva::create($altro + [
        'condominio_id' => $c->id, 'esercizio_id' => $esercizio->id, 'fornitore_id' => $fornitore->id, 'numero_documento' => $numero, 'tipo_documento' => 'fattura',
        'data_documento' => '2026-01-10', 'data_scadenza' => $scadenza, 'importo_imponibile' => $netto, 'importo_iva' => 0, 'importo_ritenuta' => 0,
        'totale_documento' => $netto, 'netto_a_pagare' => $netto, 'stato_approvazione' => 'approvata', 'stato_pagamento' => StatoPagamentoFattura::APERTA->value,
    ]);
}

function dsmAssemblea(Condominio $c, string $data, StatoAssemblea $stato, string $luogo = 'Sala condominiale, Via Roma 1'): Assemblea
{
    return Assemblea::create(['condominio_id' => $c->id, 'ambito' => 'condominio', 'tipo' => 'ordinaria', 'origine' => 'programma', 'stato' => $stato->value,
        'data' => $data, 'luogo' => $luogo, 'modalita' => 'presenza']);
}

test('le schede sono differite, Statistiche e Monitoraggio nello stesso gruppo, e arrivano quando la pagina le chiede', function () {
    Condominio::factory()->create();
    $iniziale = $this->actingAs($this->user)->get(route('admin.dashboard'))->assertOk()->viewData('page');

    expect($iniziale['deferredProps'] ?? [])->toMatchArray(['scadenze' => ['scadenze'], 'monitoraggio' => ['statistiche', 'monitoraggio'], 'pianificatore' => ['pianificatore_scheda']])
        ->and($iniziale['props'])->not->toHaveKeys(['statistiche', 'scadenze', 'monitoraggio', 'pianificatore_scheda'])
        ->and($iniziale['props']['vede_le_schede'])->toBeTrue();

    $parziale = $this->actingAs($this->user)->get(route('admin.dashboard'), [
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) $iniziale['version'],
        'X-Inertia-Partial-Component' => 'dashboard/Dashboard', 'X-Inertia-Partial-Data' => 'scadenze,monitoraggio',
    ])->assertOk()->json('props');
    expect($parziale)->toHaveKeys(['scadenze', 'monitoraggio'])
        ->and($parziale)->not->toHaveKey('statistiche')
        ->and($parziale['scadenze'])->toHaveKeys(['oggi', 'riepilogo', 'voci'])
        ->and($parziale['monitoraggio'])->toHaveKeys(['riepilogo', 'aree', 'condomini']);
});

test('il gruppo «monitoraggio», come lo chiede la pagina, porta Statistiche e Monitoraggio con una lettura sola dei condomini', function () {
    Condominio::factory()->count(2)->create();
    $iniziale = $this->actingAs($this->user)->get(route('admin.dashboard'))->assertOk()->viewData('page');
    $letture = 0;
    $this->app->resolving(\App\Services\Dashboard\LetturaDelloStudio::class, function () use (&$letture) {
        $letture++;
    });

    $gruppo = $this->actingAs($this->user)->get(route('admin.dashboard'), [
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) $iniziale['version'],
        'X-Inertia-Partial-Component' => 'dashboard/Dashboard', 'X-Inertia-Partial-Data' => implode(',', $iniziale['deferredProps']['monitoraggio']),
    ])->assertOk()->json('props');

    expect($gruppo)->toHaveKeys(['statistiche', 'monitoraggio'])
        ->and($gruppo)->not->toHaveKeys(['scadenze', 'pianificatore_scheda'])
        ->and($gruppo['statistiche'])->toHaveKeys(['riepilogo', 'operativita', 'condomini_salute'])
        ->and($gruppo['monitoraggio'])->toHaveKeys(['riepilogo', 'aree', 'condomini'])
        ->and($letture)->toBe(1);
});

test('Scadenze: le cinque fonti del gestionale, in ordine di data, e il filtro del condominio', function () {
    $this->travelTo('2026-01-02 10:00:00');
    $s = lcdScenario(['A' => ['ugo', 600], 'B' => ['eva', 400]], 12, 'prima_rata');
    lcdEmetti($this, $s, [1, 2, 3, 4], '2026-01-02');
    $this->travelTo('2026-03-20 10:00:00');
    // La rata 4 (05/04) di Ugo pagata in parte: restano € 20,00 dei suoi € 60,00; quella di Eva tutta.
    lcdIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 4) => 4000], '2026-03-20');
    $c = $s['c'];
    $altro = Condominio::factory()->create(['nome' => 'Condominio dei Tigli']);
    dsmFattura($c, '2026-03-01', 145000, 'FT-1');
    dsmFattura($altro, '2026-03-25', 9000, 'FT-9');
    DelegaF24::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'condominio_id' => $c->id, 'esercizio_id' => $s['e']->id, 'stato' => 'confermata',
        'plafond' => \App\Enums\Fiscale\PlafondRitenuta::cases()[0]->value, 'data_scadenza' => '2026-03-23', 'totale_debito' => 64000, 'saldo' => 0, 'user_id' => $this->user->id]);
    dsmAssemblea($c, '2026-04-10', StatoAssemblea::CONVOCATA);
    \App\Models\Evento::create(['title' => 'Sopralluogo tetto', 'start_time' => '2026-03-26 09:30:00', 'end_time' => '2026-03-26 10:30:00', 'created_by' => $this->user->id,
        'visibility' => 'public', 'is_approved' => true])->condomini()->attach($c->id);

    $this->actingAs($this->user);
    $tutte = dsmScadenze(null, $this->user);
    $voci = collect($tutte['voci']);

    expect($tutte['oggi'])->toBe('2026-03-20')
        ->and($voci->pluck('tipo')->unique()->sort()->values()->all())->toBe(['agenda', 'assemblee', 'f24', 'fornitori', 'rate'])
        ->and($voci->pluck('data')->all())->toBe($voci->pluck('data')->sort()->values()->all())
        // La delega al suo totale a debito (€ 640,00), non al saldo.
        ->and($voci->firstWhere('tipo', 'f24')['importo_cents'])->toBe(64000)
        // La rata 4: € 20,00 di Ugo e € 40,00 di Eva ancora da incassare.
        ->and($voci->firstWhere('tipo', 'rate'))->toMatchArray(['data' => '2026-04-05', 'importo_cents' => 6000, 'dettaglio' => 'Da incassare · 2 persone', 'uscita' => false])
        ->and($voci->firstWhere('tipo', 'assemblee')['dettaglio'])->toContain('Sala condominiale')
        ->and($voci->firstWhere('tipo', 'agenda')['dettaglio'])->toBe('Appuntamento in agenda · ore 09:30')
        ->and($tutte['riepilogo'])->toMatchArray(['scadute_count' => 1, 'scadute_cents' => 145000, 'uscite_previste_cents' => 145000 + 64000 + 9000, 'uscite_previste_count' => 3]);

    $soloTigli = dsmScadenze($altro->id, $this->user);
    expect(collect($soloTigli['voci'])->pluck('titolo')->all())->toBe(['Fattura FT-9 · Termoidraulica Rossi Srl']);
});

test('Scadenze: il riepilogo conta tutte le voci, anche oltre le 120 fatture che prima si leggevano', function () {
    $this->travelTo('2026-03-20 10:00:00');
    $c = Condominio::factory()->create();
    foreach (range(1, 125) as $n) {
        dsmFattura($c, '2026-03-01', 1000, 'FT-'.$n);
    }

    $scad = dsmScadenze(null, $this->user, false);
    expect($scad['riepilogo']['scadute_count'])->toBe(125)
        ->and($scad['riepilogo']['scadute_cents'])->toBe(125000)
        ->and($scad['voci'])->toHaveCount(125);
});

test('Monitoraggio: le soglie della liquidità, dei fornitori, delle ritenute; ogni area dice il suo criterio', function () {
    $this->travelTo('2026-03-20 10:00:00');
    // Tre condomini: in rosso, con € 0,00, con € 1.500,00.
    $casi = [];
    foreach (['Rosso' => -10000, 'Zero' => 0, 'Pieno' => 150000] as $nome => $saldo) {
        $s = tsrBase($this, '2026-03-20 10:00:00');
        $s['c']->update(['nome' => "Condominio {$nome}"]);
        $banca = tsrCassa($s['c']->id, 'banca', 'Banca', '1010');
        if ($saldo > 0) {
            tsrScrittura($s, '2026-01-01', 'apertura', $banca->conto_contabile_id, $s['passate'], $saldo);
        } elseif ($saldo < 0) {
            tsrScrittura($s, '2026-02-01', 'pagamento_fornitore', $s['debiti'], $banca->conto_contabile_id, -$saldo);
        }
        $casi[$nome] = $s;
    }
    // Rosso: una fattura scaduta da 35 giorni; Zero: una scaduta da 5 giorni; Pieno: una che scade fra 10 giorni e una delega scaduta.
    dsmFattura($casi['Rosso']['c'], '2026-02-13', 30000, 'R-1');
    dsmFattura($casi['Zero']['c'], '2026-03-15', 20000, 'Z-1');
    dsmFattura($casi['Pieno']['c'], '2026-03-30', 10000, 'P-1');
    DelegaF24::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'condominio_id' => $casi['Pieno']['c']->id, 'esercizio_id' => $casi['Pieno']['e']->id,
        'stato' => 'bozza', 'plafond' => \App\Enums\Fiscale\PlafondRitenuta::cases()[0]->value, 'data_scadenza' => '2026-03-16', 'totale_debito' => 5000, 'saldo' => 0,
        'user_id' => $this->user->id]);

    $mon = dsmMonitoraggio(null, $this->user);
    // Fra «€» e la cifra lo spazio che non va a capo; «Saldo negativo» senza il meno.
    $nb = "\u{00A0}";
    $per = collect($mon['condomini'])->keyBy('nome')->map(fn ($c) => collect($c['anomalie'])->keyBy('area')->map(fn ($a) => [$a['gravita'], $a['testo']])->all());

    expect($per['Condominio Rosso'])->toMatchArray([
        'liquidita' => ['critico', "Saldo negativo €{$nb}100,00"],
        'fornitori' => ['critico', "1 fattura scaduta (€{$nb}300,00)"],
    ])->and($per['Condominio Zero'])->toMatchArray([
        'liquidita' => ['attenzione', "Disponibilità ridotta (€{$nb}0,00)"],
        'fornitori' => ['attenzione', "1 fattura scaduta (€{$nb}200,00)"],
    ])->and($per['Condominio Pieno'])->toMatchArray([
        'f24' => ['critico', "1 scadenza passata (€{$nb}50,00)"],
        'fornitori' => ['attenzione', "1 fattura in scadenza entro 15 gg (€{$nb}100,00)"],
    ])->and($per['Condominio Pieno'])->not->toHaveKey('liquidita')
        ->and(collect($mon['aree'])->pluck('criterio', 'key')->all())->toBe(StudioMonitoraggioService::CRITERI)
        ->and($mon['riepilogo'])->toMatchArray(['totale_condomini' => 3, 'critici' => 2, 'attenzione' => 1, 'regolari' => 0]);
});

test('Monitoraggio: il rendiconto non approvato chiede attenzione nei 60 giorni prima dei 180 dalla fine dell\'esercizio, ed è critico dopo', function () {
    $this->travelTo('2027-01-02 10:00:00');
    $c = Condominio::factory()->create();
    $esercizio = Esercizio::factory()->create(['condominio_id' => $c->id, 'nome' => 'Esercizio 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31',
        'stato' => Esercizio::TERMINATO]);
    $data = \App\Services\Gestionale\Debiti\SeiMesiPerAgire::dataDelRendiconto('2026-12-31');
    $adempimenti = function (string $oggi) use ($c) {
        $this->travelTo($oggi.' 10:00:00');

        return collect(dsmMonitoraggio($c->id, $this->user)['condomini'][0]['anomalie'])->firstWhere('area', 'adempimenti');
    };

    // Il giorno dopo la fine dell'esercizio: niente (prima «scaduto e ancora aperto», critico).
    expect($adempimenti('2027-01-02'))->toBeNull();
    $vicina = $adempimenti(\Carbon\CarbonImmutable::parse($data)->subDays(30)->format('Y-m-d'));
    $passata = $adempimenti(\Carbon\CarbonImmutable::parse($data)->addDay()->format('Y-m-d'));
    $dataIt = \Carbon\CarbonImmutable::parse($data)->format('d/m/Y');

    expect($vicina)->toMatchArray(['gravita' => 'attenzione', 'testo' => "Rendiconto «Esercizio 2026» da portare in assemblea entro il {$dataIt}"])
        ->and($vicina['url'])->toContain('/esercizi/'.$esercizio->id.'/rendiconto')
        ->and($passata)->toMatchArray(['gravita' => 'critico', 'testo' => "Rendiconto «Esercizio 2026» non approvato: i 180 giorni sono finiti il {$dataIt}"]);
});

test('Monitoraggio: «nessuna assemblea nell\'anno» solo dopo il 30 giugno di Roma, e non a chi non vede le assemblee', function () {
    $c = Condominio::factory()->create();
    Esercizio::factory()->create(['condominio_id' => $c->id, 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'stato' => Esercizio::IN_CORSO]);
    // Il condominio usa le assemblee del programma: ne ha una dell'anno prima (decisione 1454 (2); senza, l'avviso non c'è mai).
    dsmAssemblea($c, '2025-05-10', StatoAssemblea::CHIUSA);
    $assemblea = fn () => collect(dsmMonitoraggio(null, $this->user)['condomini'][0]['anomalie'])->firstWhere('area', 'adempimenti');

    // Le 21:30 del 30/06 a Greenwich sono le 23:30 a Roma: ancora giugno. Le 22:30 sono le 00:30 del 1° luglio.
    $this->travelTo(\Carbon\Carbon::parse('2026-06-30 21:30:00', 'UTC'));
    expect($assemblea())->toBeNull();
    $this->travelTo(\Carbon\Carbon::parse('2026-06-30 22:30:00', 'UTC'));
    expect($assemblea())->toMatchArray(['gravita' => 'attenzione', 'testo' => 'Nessuna assemblea registrata nell’anno corrente', 'label' => 'Assemblee']);

    // Con un'assemblea dell'anno, anche solo convocata, niente; un'annullata non conta.
    $annullata = dsmAssemblea($c, '2026-03-10', StatoAssemblea::ANNULLATA);
    expect($assemblea())->not->toBeNull();
    $annullata->update(['stato' => StatoAssemblea::CONVOCATA->value]);
    expect($assemblea())->toBeNull();
});
