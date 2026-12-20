<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Anna Rossi nel portale, con due gestioni nello stesso palazzo: lo scenario delle prove del credito per gestione e della segnalazione del bonifico
 * (1.13.0-beta.5, decisione 1554 (4) e (5)). Sta qui e non in un file di prova perché lo usano più file. Le prove che lo usano chiedono anche
 * `ScenariPassaggi.php` e `AddebitiScenario.php`, e preparano l'amministratore con `adbAdmin()`. Prefisso `pcg`.
 */

use App\Enums\EventoTipo;
use App\Enums\Role;
use App\Models\Condominio;
use App\Models\Evento;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestione;
use App\Models\ImpostazioniCondominio;
use App\Models\Saldo;
use App\Models\User;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../Feature/Gestionale/Support/ScenariPassaggi.php';
require_once __DIR__ . '/../Feature/Gestionale/AddebitiScenario.php';

/**
 * Anna Rossi nel palazzo dello scenario dei passaggi: la gestione ordinaria «Ordinaria 2026» con il piano «Preventivo 2026» (rate da € 100,00 dal giorno
 * dato), i conti e la cassa che l'emissione e l'incasso chiedono, il palazzo acceso e il suo accesso al portale.
 */
function pcgAnna(string $primaScadenza = '2026-01-05', int $numeroRate = 12): array
{
    $s = ruScenario('rata_zero', 0, primaScadenza: $primaScadenza, numeroRate: $numeroRate);
    $c = $s['c'];
    $s['v']->forceFill(['nome' => 'Anna Rossi'])->save();
    $s['cassa'] = pcgContiECassa($c);
    $u = User::factory()->create(['email_verified_at' => now()]);
    $u->assignRole(Role::UTENTE->value);
    $s['v']->forceFill(['user_id' => $u->id])->save();
    $s['condomino'] = $u;

    return $s;
}

/** I conti e la cassa che l'emissione e l'incasso chiedono, con il palazzo acceso nel portale. */
function pcgContiECassa(Condominio $c): Cassa
{
    $banca = ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.10', 'nome' => 'Banca', 'tipo' => 'attivo', 'ruolo' => 'banca', 'categoria' => 'liquidita']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.20', 'nome' => 'Crediti verso condomini', 'tipo' => 'attivo', 'ruolo' => 'crediti_condomini', 'categoria' => 'crediti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.10', 'nome' => 'Anticipi', 'tipo' => 'passivo', 'ruolo' => 'anticipi_condomini', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.20', 'nome' => 'Gestione rate', 'tipo' => 'passivo', 'ruolo' => 'gestione_rate', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '30.10', 'nome' => 'Passate gestioni', 'tipo' => 'passivo', 'ruolo' => 'passate_gestioni', 'categoria' => 'debiti']);
    ImpostazioniCondominio::updateOrCreate(['condominio_id' => $c->id], ['portale_mostra_situazione' => true]);

    return Cassa::create(['condominio_id' => $c->id, 'conto_contabile_id' => $banca->id, 'nome' => 'Banca principale', 'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 0]);
}

/** L'id della quota di `$anagraficaId` sulla rata `$numero` del piano: la riga che l'incasso paga. */
function pcgQuota(PianoRate $piano, int $numero, int $anagraficaId): int
{
    return (int) DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $piano->id)->where('rate.numero_rata', $numero)
        ->where('rate_quote.anagrafica_id', $anagraficaId)->value('rate_quote.id');
}

/** L'incasso dalla rotta della pagina degli incassi, nel palazzo dello scenario: [numero della rata del piano => centesimi], pagati da `$pagante`. */
function pcgIncassa($test, array $s, int $pagante, array $righe, string $giorno = '2026-12-17'): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'pagante_id' => $pagante, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => $giorno, 'importo_totale' => number_format(array_sum($righe) / 100, 2, '.', ''),
        'descrizione' => 'Bonifico', 'eccedenza' => '0.00',
        'dettaglio_pagamenti' => array_map(fn ($n, $c) => ['rata_id' => pcgQuota($s['piano'], $n, $pagante), 'importo' => number_format($c / 100, 2, '.', '')],
            array_keys($righe), array_values($righe)),
    ])->assertSessionHasNoErrors();
}

/**
 * La gestione straordinaria «Lavori facciata» nello stesso palazzo e nello stesso esercizio, con il suo piano e una rata da € 100,00 dell'unità di Anna per
 * ogni scadenza data; con `$emetti` lo studio le emette dalla rotta vera, visibili ai condòmini.
 *
 * @param  list<string>  $scadenze
 */
function pcgLavori($test, array $s, array $scadenze, bool $emetti = true): array
{
    $g = Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Lavori facciata', 'tipo' => 'straordinaria', 'data_inizio' => '2026-01-01',
        'data_fine' => '2026-12-31']);
    legaAEsercizio($s['e'], $g->id);
    $piano = PianoRate::create(['gestione_id' => $g->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id, 'nome' => 'Lavori facciata', 'stato' => 'approvato',
        'tipo' => 'straordinario', 'numero_rate' => count($scadenze), 'giorno_scadenza' => 5, 'data_prima_scadenza' => $scadenze[0], 'metodo_distribuzione' => 'rata_zero',
        'applica_saldi' => false]);
    $rate = [];
    foreach ($scadenze as $i => $scadenza) {
        $rate[] = $rataId = DB::table('rate')->insertGetId(['piano_rate_id' => $piano->id, 'numero_rata' => $i + 1, 'data_scadenza' => $scadenza, 'importo_totale' => 10000,
            'stato' => 'bozza', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('rate_quote')->insert(['rata_id' => $rataId, 'anagrafica_id' => $s['v']->id, 'immobile_id' => $s['unita']->id, 'importo' => 10000, 'importo_pagato' => 0,
            'stato' => 'da_pagare', 'tipo' => 'ordinaria', 'created_at' => now(), 'updated_at' => now()]);
    }
    if ($emetti) {
        $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $piano]), [
            'rate_ids' => $rate, 'data_emissione' => '2026-01-02', 'invia_notifiche' => true,
        ])->assertSessionHasNoErrors();
    }

    return ['g' => $g, 'piano' => $piano];
}

/** Lo studio emette le rate `$numeri` del piano ordinario dello scenario, visibili ai condòmini (l'agenda del portale le mostra). */
function pcgEmetti($test, array $s, array $numeri): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s['piano']]), [
        'rate_ids' => array_map(fn ($n) => (int) DB::table('rate')->where('piano_rate_id', $s['piano']->id)->where('numero_rata', $n)->value('id'), $numeri),
        'data_emissione' => '2026-01-02', 'invia_notifiche' => true,
    ])->assertSessionHasNoErrors();
}

/** Il conguaglio a credito o a debito di un passaggio del 15/11/2026 nella gestione data, come lo scrive il passaggio (`$importo` con il segno dei saldi). */
function pcgConguaglio(array $s, int $gestioneId, int $importo): void
{
    $passaggio = DB::table('subentri')->insertGetId(['condominio_id' => $s['c']->id, 'immobile_id' => $s['unita']->id, 'tipologia' => 'proprietario', 'tipo_passaggio' => 'vendita',
        'decorrenza' => '2026-11-15', 'data_atto' => '2026-11-15', 'created_at' => now(), 'updated_at' => now()]);
    Saldo::create(['esercizio_id' => $s['e']->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => $s['v']->id, 'immobile_id' => $s['unita']->id, 'gestione_id' => $gestioneId,
        'saldo_iniziale' => $importo, 'origine' => 'automatico', 'is_applicato' => false, 'subentro_id' => $passaggio, 'descrizione' => 'Conguaglio passaggio del 15 novembre 2026']);
}

/** «La mia posizione» di Anna, e le cifre dell'estratto conto dello studio per lei. */
function pcgPosizione($test, array $s): array
{
    $props = $test->actingAs($s['condomino'])->get(route('user.posizione', ['condominio' => $s['c']->id]))->assertOk()->viewData('page')['props'];
    $stats = $test->actingAs($test->user)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $s['v']]))->assertOk()->viewData('page')['props']['stats'];

    return [
        'riepilogo' => $props['palazzi'][0]['riepilogo'],
        'adesso' => $props['posizione']['da_pagare_adesso'],
        'righe' => collect($props['posizione']['unita'])->flatMap(fn ($u) => $u['rate'])->values(),
        'estratto' => ['credito' => (int) $stats['credito_disponibile_raw'], 'da_versare' => (int) $stats['credito_da_versare_raw']],
    ];
}

function pcgCasa($test, array $s): array
{
    $props = $test->actingAs($s['condomino'])->get(route('user.dashboard'))->assertOk()->viewData('page')['props'];

    return ['da_fare' => collect($props['da_fare'])->where('tipo', 'rata')->values()->all(), 'agenda' => collect($props['agenda'] ?? [])->where('tipo', 'rata')->values()->all()];
}

function pcgAgenda($test, array $s): array
{
    return collect($test->actingAs($s['condomino'])->get(route('user.eventi.index', ['condominio' => $s['c']->id, 'filtro' => 'rate']))->assertOk()
        ->viewData('page')['props']['voci'])->where('tipo', 'rata')->values()->all();
}

/** Il promemoria della rata `$numero` del piano, come lo scrive l'emissione. */
function pcgPromemoria(PianoRate $piano, int $numero): Evento
{
    $rata = (int) DB::table('rate')->where('piano_rate_id', $piano->id)->where('numero_rata', $numero)->value('id');

    return Evento::query()->where('tipo', EventoTipo::SCADENZA_RATA_CONDOMINO->value)->where('meta->context->rata_id', $rata)->firstOrFail();
}

function pcgCompiti(): int
{
    return Evento::query()->where('tipo', EventoTipo::VERIFICA_PAGAMENTO->value)->count();
}
