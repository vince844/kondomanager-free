<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # La scheda «Statistiche» della dashboard dello studio, con le cifre del gestionale
 *
 * Le richieste vengono dalla prova della scheda scritta per la grafica nuova; le cifre sono quelle delle letture del gestionale
 * (`App\Services\Dashboard\LetturaDelloStudio`), non quelle di prima, calcolate sulle quote delle rate e sui saldi delle casse. Dove le due cifre
 * differiscono, la prova scrive tutte e due: la cifra «di prima» si calcola qui con la stessa regola di allora, per dire il caso.
 *
 * - le ritenute: le deleghe aperte e le ritenute dei pagamenti non ancora in una delega (€ 300,00 di ritenuta senza delega: prima € 0,00);
 * - le fatture al residuo (€ 1.000,00 pagata per € 400,00: € 600,00; prima € 1.000,00);
 * - la liquidità di «Disponibile oggi», senza i fondi vincolati (€ 100.000,00 in banca, € 30.000,00 nel fondo facciata: € 70.000,00; prima € 100.000,00);
 * - la riscossione dal giornale: una rata emessa con una data dopo oggi, o segnata «emessa» senza la scrittura, non è emessa (prima sì);
 * - le persone con rate scadute contate per condominio: chi deve in due condomini conta due (prima una);
 * - «oltre i sei mesi» con la regola dei sei mesi dalla fine dell'esercizio (`SeiMesiPerAgire`), per persona;
 * - il grafico per mese dal registro di contabilità: un versamento stornato nello stesso mese non conta; i mesi sono quelli di Roma;
 * - la stessa regola della morosità per le «Statistiche» e il «Monitoraggio».
 *
 * Centesimi.
 */

use App\Actions\Gestionale\Movimenti\GeneraDelegheF24Action;
use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Comunicazione;
use App\Models\Condominio;
use App\Models\Documento;
use App\Models\Evento;
use App\Models\Gestionale\DelegaF24;
use App\Models\Segnalazione;
use App\Models\User;
use App\Enums\VisibilityStatus;
use App\Services\Dashboard\LetturaDelloStudio;
use App\Services\Dashboard\StudioMonitoraggioService;
use App\Services\Dashboard\StudioScadenzeService;
use App\Services\Dashboard\StudioStatisticheService;
use App\Services\Gestionale\PagamentoFornitoreService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Gestionale/LetturaDebitiProva.php';
require_once __DIR__.'/../Gestionale/GestionaleTestHelpers.php';
require_once __DIR__.'/../Treasury/TesoreriaScenario.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->user = User::factory()->create(['email_verified_at' => now()]);
    $this->user->assignRole(Role::AMMINISTRATORE->value);
    $this->user = $this->user->fresh();
});

/** Una lettura nuova dello studio: ogni lettura tiene le sue cifre per la richiesta, e la prova cambia i dati fra una lettura e l'altra. */
function dasLettura(): LetturaDelloStudio
{
    return app()->make(LetturaDelloStudio::class);
}

function dasStatistiche(?int $condominioId, ?User $chi): array
{
    return (new StudioStatisticheService(dasLettura(), app(\App\Services\Gestionale\RegistroContabilitaService::class)))->calcola($condominioId, 12, $chi);
}

/** La riscossione di prima: le quote delle rate non in bozza, il pagato fino all'importo, lo scaduto dalla scadenza della quota. */
function dasRiscossioneDiPrima(int $condominioId, string $oggi): array
{
    $r = DB::table('rate_quote as rq')->join('rate as r', 'r.id', '=', 'rq.rata_id')->join('piani_rate as pr', 'pr.id', '=', 'r.piano_rate_id')
        ->where('pr.condominio_id', $condominioId)->where('r.stato', '!=', 'bozza')->where('rq.importo', '>', 0)
        ->selectRaw('SUM(rq.importo) as emesso')
        ->selectRaw('SUM(CASE WHEN rq.importo_pagato > rq.importo THEN rq.importo WHEN rq.importo_pagato < 0 THEN 0 ELSE rq.importo_pagato END) as incassato')
        ->selectRaw('SUM(CASE WHEN rq.data_scadenza < ? AND rq.importo > rq.importo_pagato THEN rq.importo - rq.importo_pagato ELSE 0 END) as scaduto', [$oggi])
        ->first();

    return ['emesso' => (int) $r->emesso, 'incassato' => (int) $r->incassato, 'scaduto' => (int) $r->scaduto];
}

test('il filtro condominio restringe cifre e blocchi al condominio scelto; un id che non c\'è, o non intero, non sceglie niente', function () {
    $admin = $this->user;
    $magnolie = Condominio::factory()->create(['nome' => 'Condominio delle Magnolie']);
    $tigli = Condominio::factory()->create(['nome' => 'Condominio dei Tigli']);
    foreach ([[$magnolie, 'Guasto luce Magnolie', 'Avviso caldaia Magnolie', 'Verbale Magnolie.pdf', 2048, 'Assemblea Magnolie', 2],
        [$tigli, 'Guasto cancello Tigli', 'Avviso pulizie Tigli', 'Polizza Tigli.pdf', 4096, 'Verifica ascensore Tigli', 3]] as [$c, $seg, $com, $doc, $byte, $ev, $giorni]) {
        Segnalazione::create(['subject' => $seg, 'description' => 'x', 'priority' => 'alta', 'stato' => 'aperta', 'condominio_id' => $c->id, 'created_by' => $admin->id,
            'is_private' => false, 'is_published' => true, 'is_approved' => true, 'is_featured' => false, 'can_comment' => true]);
        Comunicazione::create(['subject' => $com, 'description' => 'x', 'priority' => 'media', 'created_by' => $admin->id, 'is_private' => false, 'is_published' => true,
            'is_approved' => true, 'is_featured' => false, 'can_comment' => false])->condomini()->attach($c->id);
        Documento::create(['name' => $doc, 'description' => 'x', 'path' => 'doc/'.$byte.'.pdf', 'mime_type' => 'application/pdf', 'file_size' => $byte,
            'created_by' => $admin->id, 'is_published' => true, 'is_approved' => true])->condomini()->attach($c->id);
        Evento::create(['title' => $ev, 'start_time' => now()->addDays($giorni), 'end_time' => now()->addDays($giorni)->addHour(), 'created_by' => $admin->id,
            'visibility' => VisibilityStatus::PUBLIC->value, 'is_approved' => true])->condomini()->attach($c->id);
    }

    $tutti = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->viewData('page')['props'];
    expect($tutti['condominio_scelto'])->toBeNull()
        ->and($tutti['stats']['total_condomini'])->toBe(2)
        ->and($tutti['stats']['segnalazioni_aperte'])->toBe(2)
        ->and($tutti['stats']['scadenze_imminenti'])->toBe(2)
        ->and($tutti['stats']['storage']['total_files'])->toBe(2)
        ->and(collect($tutti['condomini'])->pluck('nome')->all())->toBe(['Condominio dei Tigli', 'Condominio delle Magnolie']);

    $paginaFiltrata = $this->actingAs($admin)->get(route('admin.dashboard', ['condominio' => $magnolie->id]))->assertOk()->viewData('page');
    $filtrata = $paginaFiltrata['props'];
    // «Statistiche» è differita: arriva con la richiesta del suo gruppo, come la chiede la pagina.
    $filtrataStatistiche = $this->actingAs($admin)->get(route('admin.dashboard', ['condominio' => $magnolie->id]), [
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) $paginaFiltrata['version'],
        'X-Inertia-Partial-Component' => 'dashboard/Dashboard', 'X-Inertia-Partial-Data' => 'statistiche',
    ])->assertOk()->json('props.statistiche');
    expect($filtrata['condominio_scelto'])->toBe($magnolie->id)
        ->and($filtrata['stats']['segnalazioni_aperte'])->toBe(1)
        ->and($filtrata['stats']['scadenze_imminenti'])->toBe(1)
        ->and($filtrata['stats']['storage']['total_files'])->toBe(1)
        ->and($filtrata['stats']['storage']['used_bytes'])->toBe(2048)
        ->and(json_encode($filtrata['segnalazioni']))->toContain('Guasto luce Magnolie')->not->toContain('Guasto cancello Tigli')
        ->and(json_encode($filtrata['comunicazioni']))->toContain('Avviso caldaia Magnolie')->not->toContain('Avviso pulizie Tigli')
        ->and(json_encode($filtrata['documenti']))->toContain('Verbale Magnolie.pdf')->not->toContain('Polizza Tigli.pdf')
        ->and(json_encode($filtrata['eventi']))->toContain('Assemblea Magnolie')->not->toContain('Verifica ascensore Tigli')
        ->and(collect($filtrataStatistiche['condomini_salute'])->pluck('id')->all())->toBe([$magnolie->id]);

    // Un id che non c'è, una cifra con la virgola (prima «1.5» diventava il condominio 1), un testo, un elenco: nessun condominio, la pagina di tutti.
    foreach ([999999, $magnolie->id.'.5', 'abc', '-'.$magnolie->id, '0'] as $chiesto) {
        $props = $this->actingAs($admin)->get(route('admin.dashboard').'?condominio='.urlencode((string) $chiesto))->assertOk()->viewData('page')['props'];
        expect($props['condominio_scelto'])->toBeNull()
            ->and($props['stats']['segnalazioni_aperte'])->toBe(2);
    }
    $this->actingAs($admin)->get(route('admin.dashboard').'?condominio[]='.$magnolie->id)->assertOk();
});

test('i blocchi delle ultime segnalazioni, comunicazioni e documenti ne portano cinque, quante ne mostra la pagina', function () {
    $c = Condominio::factory()->create();
    foreach (range(1, 7) as $n) {
        Segnalazione::create(['subject' => "Segnalazione {$n}", 'description' => 'x', 'priority' => 'alta', 'stato' => 'aperta', 'condominio_id' => $c->id,
            'created_by' => $this->user->id, 'is_private' => false, 'is_published' => true, 'is_approved' => true, 'is_featured' => false, 'can_comment' => true]);
    }

    $props = $this->actingAs($this->user)->get(route('admin.dashboard'))->assertOk()->viewData('page')['props'];
    expect(count($props['segnalazioni']))->toBe(5);
});

test('cifra 1 — le ritenute: € 300,00 di ritenuta di un pagamento senza delega sono da versare (prima € 0,00); con la delega, sempre € 300,00, una volta', function () {
    $ctx = setupPagamentiService();
    [$condominio] = $ctx;
    $this->travelTo('2026-03-10 10:00:00');
    $ctx[3]->update(['soggetto_ritenuta' => true, 'perc_ritenuta' => 4, 'perc_imponibile_ritenuta' => 100, 'natura_percipiente' => 'persona_fisica_irpef']);
    $ctx[3]->refresh();
    // € 7.500,00 di imponibile al 4 %: € 300,00 di ritenuta, trattenuti al pagamento del 10/03.
    $fattura = registraFatturaServiceTest($ctx, ['applica_ritenuta' => true,
        'righe' => [['descrizione' => 'Servizio', 'importo_imponibile' => 7500, 'aliquota_iva' => 22, 'conto_id' => $ctx[5]->id, 'is_sopravvenienza' => false]]]);
    (new PagamentoFornitoreService)->registraPagamento(datiPagamento($ctx, $fattura, ['data_pagamento' => '2026-03-10']));
    $this->travelTo('2026-03-20 10:00:00');

    $stat = dasStatistiche(null, $this->user);
    $diPrima = (int) DelegaF24::query()->aperte()->sum('saldo');
    expect($stat['operativita']['f24_aperti_cents'])->toBe(30000)
        ->and($stat['operativita']['f24_aperti_count'])->toBe(1)
        ->and($diPrima)->toBe(0)
        // La parte non ancora in una delega anche da sola, con la pagina «Ritenute e F24» del suo condominio (decisione 1454 (1)).
        ->and($stat['operativita']['f24_fuori_delega_cents'])->toBe(30000)
        ->and($stat['operativita']['f24_fuori_delega_condomini'])->toBe(1)
        ->and($stat['operativita']['f24_fuori_delega_url'])->toBe(route('admin.gestionale.f24.index', ['condominio' => $condominio->id]));

    // Con la delega generata: la stessa ritenuta, dalla delega, mai due volte.
    app(GeneraDelegheF24Action::class)->esegui($condominio, $ctx[1]->id);
    $stat = dasStatistiche(null, $this->user);
    expect(DelegaF24::query()->aperte()->count())->toBe(1)
        ->and($stat['operativita']['f24_aperti_cents'])->toBe(30000)
        ->and($stat['operativita']['f24_fuori_delega_cents'])->toBe(0)
        ->and($stat['operativita']['f24_fuori_delega_condomini'])->toBe(0)
        ->and($stat['operativita']['f24_fuori_delega_url'])->toBeNull()
        ->and($stat['operativita']['f24_aperti_count'])->toBe(1)
        ->and($stat['operativita']['prossime_f24'][0]['saldo_cents'])->toBe(30000);
});

test('cifra 1, in due condomini — la parte fuori delega somma i due; nessuna pagina sola, perché sono due (decisione 1454 (1))', function () {
    $this->travelTo('2026-03-10 10:00:00');
    $ritenuta = function (): array {
        $ctx = setupPagamentiService();
        $ctx[3]->update(['soggetto_ritenuta' => true, 'perc_ritenuta' => 4, 'perc_imponibile_ritenuta' => 100, 'natura_percipiente' => 'persona_fisica_irpef']);
        $ctx[3]->refresh();
        $fattura = registraFatturaServiceTest($ctx, ['applica_ritenuta' => true,
            'righe' => [['descrizione' => 'Servizio', 'importo_imponibile' => 7500, 'aliquota_iva' => 22, 'conto_id' => $ctx[5]->id, 'is_sopravvenienza' => false]]]);
        (new PagamentoFornitoreService)->registraPagamento(datiPagamento($ctx, $fattura, ['data_pagamento' => '2026-03-10']));

        return $ctx;
    };
    $primo = $ritenuta();
    $ritenuta();
    $this->travelTo('2026-03-20 10:00:00');

    $op = dasStatistiche(null, $this->user)['operativita'];
    expect($op['f24_aperti_cents'])->toBe(60000)
        ->and($op['f24_fuori_delega_cents'])->toBe(60000)
        ->and($op['f24_fuori_delega_condomini'])->toBe(2)
        ->and($op['f24_fuori_delega_url'])->toBeNull();

    // Con un condominio scelto, la sua parte e la sua pagina.
    $uno = dasStatistiche($primo[0]->id, $this->user)['operativita'];
    expect($uno['f24_fuori_delega_cents'])->toBe(30000)
        ->and($uno['f24_fuori_delega_url'])->toBe(route('admin.gestionale.f24.index', ['condominio' => $primo[0]->id]));
});

test('cifra 2 — le fatture al residuo: € 1.000,00 pagata per € 400,00 restano € 600,00, nelle Statistiche, nelle Scadenze e nel Monitoraggio (prima € 1.000,00)', function () {
    $ctx = setupPagamentiService();
    [$condominio] = $ctx;
    $this->travelTo('2026-03-10 10:00:00');
    $fattura = registraFatturaServiceTest($ctx, ['data_scadenza' => '2026-03-20',
        'righe' => [['descrizione' => 'Manutenzione ascensore', 'importo_imponibile' => 1000, 'aliquota_iva' => 0, 'conto_id' => $ctx[5]->id, 'is_sopravvenienza' => false]]]);
    expect((int) $fattura->netto_a_pagare)->toBe(100000);
    (new PagamentoFornitoreService)->registraPagamento(datiPagamento($ctx, $fattura, ['data_pagamento' => '2026-03-10',
        'allocazioni' => [['fattura_id' => $fattura->id, 'tipo' => \App\Enums\TipoAllocazioneFattura::PAGAMENTO->value, 'importo_allocato_cents' => 40000]]]));
    $this->travelTo('2026-03-15 10:00:00');

    $stat = dasStatistiche(null, $this->user);
    $scad = (new StudioScadenzeService(dasLettura(), app(\App\Services\Gestionale\Debiti\ElencoRateScadute::class), app(\App\Services\RecurrenceService::class)))
        ->calcola(null, false, $this->user);
    $mon = (new StudioMonitoraggioService(dasLettura()))->calcola(null, $this->user);
    $voce = collect($scad['voci'])->firstWhere('tipo', 'fornitori');
    $fornitori = collect($mon['condomini'][0]['anomalie'])->firstWhere('area', 'fornitori');

    expect($fattura->fresh()->residuo)->toBe(60000)
        ->and($stat['operativita']['fatture_scadenza_30gg_cents'])->toBe(60000)
        ->and($stat['operativita']['fatture_scadenza_30gg_count'])->toBe(1)
        ->and($voce['importo_cents'])->toBe(60000)
        ->and($voce['dettaglio'])->toBe('Pagamento parziale · saldo residuo')
        ->and($scad['riepilogo']['uscite_previste_cents'])->toBe(60000)
        ->and($fornitori['testo'])->toBe("1 fattura in scadenza entro 15 gg (€\u{00A0}600,00)")
        ->and($fornitori['gravita'])->toBe('attenzione');
});

test('cifra 3 — la liquidità è «Disponibile oggi»: € 100.000,00 in banca con € 30.000,00 nel fondo facciata vincolato fanno € 70.000,00 (prima € 100.000,00)', function () {
    $s = tsrBase($this);
    $banca = tsrCassa($s['c']->id, 'banca', 'Banca Intesa', '1010');
    $fondo = tsrCassa($s['c']->id, 'fondo', 'Fondo facciata', '1300');
    tsrScrittura($s, '2026-01-01', 'apertura', $banca->conto_contabile_id, $s['passate'], 10_000_000);
    tsrScrittura($s, '2026-03-01', 'giroconto', $fondo->conto_contabile_id, $banca->conto_contabile_id, 3_000_000);
    tsrTipo($fondo, 'vincolato_lavori', 'rifacimento della facciata');

    // Prima: le casse attive, il saldo iniziale più il dare meno l'avere dei loro conti, fondo compreso.
    $diPrima = 0;
    foreach (\App\Models\Gestionale\Cassa::where('condominio_id', $s['c']->id)->where('attiva', true)->get() as $cassa) {
        $diPrima += (int) $cassa->saldo_iniziale + (int) DB::table('righe_scritture as rs')->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')
            ->where('rs.conto_contabile_id', $cassa->conto_contabile_id)->whereNull('sc.deleted_at')
            ->selectRaw("COALESCE(SUM(CASE WHEN rs.tipo_riga = 'dare' THEN rs.importo ELSE -rs.importo END), 0) as n")->value('n');
    }
    $stat = dasStatistiche(null, $this->user);

    expect($stat['riepilogo']['liquidita_cents'])->toBe(7_000_000)
        ->and($stat['condomini_salute'][0]['liquidita_cents'])->toBe(7_000_000)
        ->and($diPrima)->toBe(10_000_000);
});

test('cifra 3 — il caso di prima, rifatto: € 2.000,00 di saldo iniziale scritto solo sulla cassa, più € 500,00 incassati e meno € 200,00 pagati', function () {
    $s = tsrBase($this);
    $banca = tsrCassa($s['c']->id, 'banca', 'Conto corrente Magnolie', '1010', true, ['saldo_iniziale' => 200000]);
    tsrScrittura($s, '2026-11-15', 'incasso_rata', $banca->conto_contabile_id, $s['crediti'], 50000);
    tsrScrittura($s, '2026-11-15', 'pagamento_fornitore', $s['debiti'], $banca->conto_contabile_id, 20000);

    // «Disponibile oggi» conta il saldo iniziale non ancora a giornale (la fotografia lo dice «non contabilizzato»): € 2.300,00, come prima.
    expect(dasStatistiche(null, $this->user)['riepilogo']['liquidita_cents'])->toBe(230000);
});

test('cifra 4 — la riscossione dal giornale: una rata emessa con una data dopo oggi, o «emessa» senza la scrittura, non è ancora emessa', function () {
    $this->travelTo('2026-01-02 10:00:00');
    $s = lcdScenario(['A' => ['ugo', 1000]], 12, 'prima_rata');
    lcdEmetti($this, $s, [1, 2, 3], '2026-01-02');
    $this->travelTo('2026-01-10 10:00:00');
    lcdIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 1) => 10000], '2026-01-10');
    // Il versamento della rata 2, stornato due giorni dopo: la rata torna da pagare, nel giornale e nella quota.
    $this->travelTo('2026-02-10 10:00:00');
    $versamento = lcdIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 2) => 10000], '2026-02-10');
    $this->travelTo('2026-02-12 10:00:00');
    lcdStorna($this, $s, $versamento);
    // Il 20/03 la rata 4 si emette con la data del 28/03; la rata 6 è segnata «emessa» senza la scrittura (come le rate della 1.9 e della 1.10).
    $this->travelTo('2026-03-20 10:00:00');
    lcdEmetti($this, $s, [4], '2026-03-28');
    DB::table('rate')->where('id', lcdRata($s, 6))->update(['stato' => 'emessa']);

    $r = dasLettura()->riscossione($s['c']);
    $diPrima = dasRiscossioneDiPrima((int) $s['c']->id, '2026-03-20');
    // Il giornale: tre rate da € 100,00 emesse al 20/03, una pagata (lo storno non conta), le altre due scadute.
    expect($r)->toMatchArray(['emesso' => 30000, 'incassato' => 10000, 'residuo' => 20000, 'tasso' => 33.3, 'insoluto' => 20000, 'posizioni' => 1])
        // Prima: anche la rata 4 e la rata 6, cinque rate; la riscossione al 20%.
        ->and($diPrima)->toBe(['emesso' => 50000, 'incassato' => 10000, 'scaduto' => 20000]);

    $stat = dasStatistiche(null, $this->user);
    expect($stat['riepilogo']['emesso_cents'])->toBe(30000)
        ->and($stat['riepilogo']['incassato_cents'])->toBe(10000)
        ->and($stat['riepilogo']['tasso_riscossione'])->toBe(33.3)
        ->and($stat['riepilogo']['insoluto_cents'])->toBe(20000)
        ->and($stat['riepilogo']['posizioni_scadute'])->toBe(1)
        ->and($stat['condomini_salute'][0]['stato'])->toBe('critico');
});

test('cifra 5 — chi ha rate scadute in due condomini conta due volte, una per condominio (prima una)', function () {
    $this->travelTo('2026-01-02 10:00:00');
    $uno = lcdScenario(['A' => ['ugo', 1000]], 12, 'prima_rata');
    $due = lcdScenario(['A' => ['ugo', 1000]], 12, 'prima_rata');
    // La stessa persona nei due condomini: la seconda anagrafica diventa la prima, in ogni tabella che la nomina.
    $ugo = (int) $uno['persone']['ugo']->id;
    $altro = (int) $due['persone']['ugo']->id;
    foreach (['rate_quote', 'anagrafica_immobile', 'anagrafica_condominio', 'saldi'] as $tabella) {
        DB::table($tabella)->where('anagrafica_id', $altro)->update(['anagrafica_id' => $ugo]);
    }
    $due['persone']['ugo'] = $uno['persone']['ugo'];
    lcdEmetti($this, $uno, [1], '2026-01-02');
    lcdEmetti($this, $due, [1], '2026-01-02');
    $this->travelTo('2026-03-20 10:00:00');

    $diPrima = DB::table('rate_quote as rq')->join('rate as r', 'r.id', '=', 'rq.rata_id')->where('r.stato', '!=', 'bozza')
        ->whereColumn('rq.importo', '>', 'rq.importo_pagato')->where('rq.data_scadenza', '<', '2026-03-20')->distinct()->count('rq.anagrafica_id');
    $stat = dasStatistiche(null, $this->user);

    expect(DB::table('righe_scritture')->where('anagrafica_id', $altro)->count())->toBe(0)
        ->and($stat['riepilogo']['posizioni_scadute'])->toBe(2)
        ->and($stat['riepilogo']['insoluto_cents'])->toBe(20000)
        ->and($diPrima)->toBe(1);
});

test('«oltre i sei mesi»: le persone ancora da seguire con la data dei sei mesi dalla fine dell\'esercizio già passata, non le rate scadute da sei mesi', function () {
    $this->travelTo('2026-01-02 10:00:00');
    $s = lcdScenario(['A' => ['ugo', 600], 'B' => ['eva', 400]], 12, 'prima_rata');
    lcdEmetti($this, $s, [1, 2, 3], '2026-01-02');

    // Il 20/09/2026 le rate di gennaio sono scadute da più di sei mesi, ma l'esercizio 2026 non è finito: la data dei sei mesi è il 30/06/2027.
    $this->travelTo('2026-09-20 10:00:00');
    $settembre = dasStatistiche(null, $this->user)['riepilogo']['scadute_oltre_6_mesi'];
    $diPrima = DB::table('rate_quote as rq')->join('rate as r', 'r.id', '=', 'rq.rata_id')->where('r.stato', '!=', 'bozza')
        ->whereColumn('rq.importo', '>', 'rq.importo_pagato')->where('rq.data_scadenza', '<=', '2026-03-20')->count();

    // Il 10/07/2027 la data è passata per le due persone.
    $this->travelTo('2027-07-10 10:00:00');
    $luglio = dasLettura()->seiMesi($s['c']);

    expect($settembre)->toBe(0)
        ->and($diPrima)->toBe(6)
        ->and($luglio['oltre'])->toBe(2)
        ->and(dasStatistiche(null, $this->user)['riepilogo']['scadute_oltre_6_mesi'])->toBe(2);
});

test('il grafico per mese: dal registro di contabilità, un versamento stornato nello stesso mese non conta; i giroconti non sono entrate né uscite', function () {
    $this->travelTo('2026-01-02 10:00:00');
    $s = lcdScenario(['A' => ['ugo', 1000]], 12, 'prima_rata');
    lcdEmetti($this, $s, [1, 2, 3], '2026-01-02');
    $this->travelTo('2026-03-10 10:00:00');
    lcdIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 1) => 10000], '2026-03-10');
    $this->travelTo('2026-03-11 10:00:00');
    $stornato = lcdIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', 2) => 10000], '2026-03-11');
    lcdStorna($this, $s, $stornato);
    $contanti = tsrCassa($s['c']->id, 'contanti', 'Cassa contanti', '1011');
    $banca = (int) $s['cassa']->conto_contabile_id;
    tsrScrittura(['c' => $s['c'], 'e' => $s['e'], 'g' => $s['g']], '2026-03-12', 'giroconto', $contanti->conto_contabile_id, $banca, 5000);
    $this->travelTo('2026-03-20 10:00:00');

    $serie = collect(dasStatistiche(null, $this->user)['serie_mensile'])->keyBy('chiave');
    expect($serie)->toHaveCount(12)
        ->and($serie->keys()->last())->toBe('2026-03')
        ->and($serie['2026-03']['incassi_cents'])->toBe(10000)
        ->and($serie['2026-03']['uscite_cents'])->toBe(0);
});

test('a mezzanotte e mezza di Roma del 1° aprile (le 22:30 del 31 marzo a Greenwich) il grafico finisce con aprile', function () {
    Condominio::factory()->create();
    $this->travelTo(\Carbon\Carbon::parse('2026-03-31 22:30:00', 'UTC'));

    $serie = dasStatistiche(null, $this->user)['serie_mensile'];
    expect(end($serie)['chiave'])->toBe('2026-04')
        ->and($serie[0]['chiave'])->toBe('2025-05')
        ->and(dasLettura()->oggi())->toBe('2026-04-01');
});

test('la regola della morosità è una sola: con il 60% riscosso il condominio chiede attenzione nelle Statistiche e nel Monitoraggio', function () {
    $this->travelTo('2026-01-02 10:00:00');
    $s = lcdScenario(['A' => ['ugo', 1000]], 12, 'prima_rata');
    lcdEmetti($this, $s, [1, 2, 3, 4, 5], '2026-01-02');
    $this->travelTo('2026-05-20 10:00:00');
    foreach ([1, 2, 3] as $n) {
        lcdIncassa($this, $s, 'ugo', [lcdQuota($s, 'ugo', $n) => 10000], '2026-05-20');
    }

    $stat = dasStatistiche(null, $this->user)['condomini_salute'][0];
    $mon = (new StudioMonitoraggioService(dasLettura()))->calcola(null, $this->user)['condomini'][0];
    $morosita = collect($mon['anomalie'])->firstWhere('area', 'morosita');

    expect($stat['tasso_riscossione'])->toBe(60.0)
        ->and($stat['stato'])->toBe('attenzione')
        ->and($morosita['gravita'])->toBe('attenzione')
        ->and($morosita['testo'])->toBe("60% riscosso · scaduto €\u{00A0}200,00")
        ->and(LetturaDelloStudio::statoMorosita(100, 49.9, 0))->toBe('critico')
        ->and(LetturaDelloStudio::statoMorosita(100, 74.9, 0))->toBe('attenzione')
        ->and(LetturaDelloStudio::statoMorosita(100, 75.0, 0))->toBeNull()
        ->and(LetturaDelloStudio::statoMorosita(0, 0.0, 0))->toBeNull()
        ->and(LetturaDelloStudio::statoMorosita(0, 0.0, 1))->toBe('attenzione')
        ->and(LetturaDelloStudio::statoMorosita(100, 100.0, 2))->toBe('critico');
});
