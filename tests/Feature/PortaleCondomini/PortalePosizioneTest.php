<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «La mia posizione» e le cifre della Casa del portale (1.13.0-beta.5, tappa 13; decisioni 1497–1508), dalle rotte vere.
 *
 * - **La linea del tempo della Casa** (1508): un punto per giorno di scadenza con la somma di tutti i piani della persona nel palazzo, senza il
 *   pregresso. Il caso di Cecilia Angeli del cantiere, rifatto qui con le sue quote: il 05/03/2026 € 218,95 + € 14,00 + € 8,66 = € 241,61, e la
 *   linea ha 13 punti. Con due piani che scadono in giorni diversi i punti sono quanti i giorni.
 * - **Il piano in bozza** (decisione 1509): non c'è, né nelle rate né nella linea; nel cantiere l'integrativo di Cecilia è in bozza, e il 05/03 fa
 *   € 218,95 + € 8,66 = € 227,61. Il versato sulle sue rate resta nei versamenti, e non è credito (1513).
 * - **L'interruttore spento e «Da fare per te»** (decisione 1510): nessuna rata, nemmeno senza importo.
 * - **Cifra per cifra con la lettura comune** ({@see \App\Services\Gestionale\Debiti\LetturaDebiti::perPersona()}): ogni rata emessa aperta ha le
 *   stesse cifre; le rate pagate, che la lettura comune non dà, ci sono con «pagata il».
 * - **La somma del server e quella della pagina**: le rate accorpate come le accorpa la pagina (`rateAccorpate()`, per promemoria) danno lo stesso
 *   da pagare del riepilogo.
 * - **Chi vede che cosa** e **l'interruttore spento** (1505): nessuna cifra in nessuna pagina del portale, la ricevuta e l'estratto conto 404.
 */

use App\Enums\EventoTipo;
use App\Enums\Role;
use App\Enums\VisibilityStatus;
use App\Models\Evento;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RegistroInvio;
use App\Models\Immobile;
use App\Models\ImpostazioniCondominio;
use App\Models\User;
use App\Services\Gestionale\Debiti\LetturaDebiti;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../../Support/agendaDelPortale.php';
require_once __DIR__ . '/../Gestionale/Support/ScenariPassaggi.php';
require_once __DIR__ . '/../Gestionale/AddebitiScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-12-17 10:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    adbAdmin($this);
});

afterEach(function () {
    Carbon::setTestNow();
});

/** Il condòmino del portale per l'anagrafica `$anagrafica`. */
function pdpCondomino($anagrafica): User
{
    $u = User::factory()->create(['email_verified_at' => now()]);
    $u->assignRole(Role::UTENTE->value);
    $anagrafica->forceFill(['user_id' => $u->id])->save();

    return $u;
}

function pdpAccendi(int $condominioId, bool $acceso = true): void
{
    ImpostazioniCondominio::updateOrCreate(['condominio_id' => $condominioId], ['portale_mostra_situazione' => $acceso]);
}

/** Un'unità in più della persona dello scenario. */
function pdpUnita(array $s, string $interno): Immobile
{
    $i = Immobile::create(['condominio_id' => $s['c']->id, 'tipo' => 'appartamento', 'codice_immobile' => "PDP-{$s['c']->id}-{$interno}", 'nome' => "Interno {$interno}", 'interno' => $interno]);
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $s['v']->id, 'immobile_id' => $i->id, 'tipologia' => 'proprietario', 'quota' => 100, 'attivo' => true,
        'data_inizio' => '2019-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);

    return $i;
}

/**
 * Le rate di un piano scritte come le lascia lo studio prima di emetterle: `$rate` è [numero, scadenza, [id unità => centesimi]].
 *
 * @param  list<array{0: int, 1: string, 2: array<int, int>}>  $rate
 */
function pdpRate(PianoRate $piano, array $s, array $rate): void
{
    foreach ($rate as [$numero, $scadenza, $quote]) {
        $rataId = DB::table('rate')->insertGetId(['piano_rate_id' => $piano->id, 'numero_rata' => $numero, 'data_scadenza' => $scadenza, 'importo_totale' => array_sum($quote),
            'stato' => 'bozza', 'created_at' => now(), 'updated_at' => now()]);
        foreach ($quote as $immobileId => $importo) {
            DB::table('rate_quote')->insert(['rata_id' => $rataId, 'anagrafica_id' => $s['v']->id, 'immobile_id' => $immobileId, 'importo' => $importo, 'importo_pagato' => 0,
                'stato' => 'da_pagare', 'tipo' => $numero === 0 ? 'saldo_iniziale' : 'ordinaria', 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}

function pdpPiano(array $s, string $nome, string $tipo, ?string $natura = null, string $stato = 'approvato'): PianoRate
{
    return PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id, 'nome' => $nome, 'stato' => $stato, 'tipo' => $tipo,
        'natura' => $natura, 'numero_rate' => 12, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2026-01-05', 'metodo_distribuzione' => 'rata_zero', 'applica_saldi' => false]);
}

/**
 * Il caso di Cecilia Angeli del cantiere, con le sue quote: tre unità (1A, 1B, 1C), il piano della gestione ordinaria con la situazione a inizio
 * gestione e dodici rate, un piano integrativo, un piano straordinario, tutti il 5 di ogni mese, e un addebito individuale il 18/11. Nessuna rata emessa.
 *
 * @return array<string, mixed>
 */
function pdpCecilia(string $integrativo = 'approvato'): array
{
    $s = ruScenario('rata_zero', 0, genera: false);
    $s['v']->forceFill(['nome' => 'Cecilia Angeli'])->save();
    $a = $s['unita'];
    $a->forceFill(['interno' => '1A', 'nome' => 'Interno 1A'])->save();
    $b = pdpUnita($s, '1B');
    $c = pdpUnita($s, '1C');
    $mesi = fn (array $quote) => array_map(fn (int $n) => [$n, sprintf('2026-%02d-05', $n), $quote], range(1, 12));
    pdpRate($s['piano'], $s, [[0, '2026-01-05', [$a->id => 10000]], ...$mesi([$a->id => 4099, $b->id => 6558, $c->id => 11238])]);
    pdpRate(pdpPiano($s, 'Integrativo pulizie generali', 'ordinario', stato: $integrativo), $s, $mesi([$a->id => 200, $b->id => 320, $c->id => 880]));
    pdpRate(pdpPiano($s, 'Piano rate spesa urgente', 'straordinario'), $s, $mesi([$a->id => 382, $b->id => 204, $c->id => 280]));
    pdpRate(pdpPiano($s, 'Addebiti individuali', 'ordinario', PianoRate::NATURA_ADDEBITI), $s, [[3, '2026-11-18', [$a->id => 21, $c->id => 53, $b->id => 35]]]);
    $s['condomino'] = pdpCondomino($s['v']);

    return $s;
}

/** Il caso dello scenario dei passaggi con i conti e la cassa che l'incasso chiede, e il condòmino del portale. */
function pdpEmesso(): array
{
    $s = ruScenario('rata_zero', 0);
    $c = $s['c'];
    $banca = ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.10', 'nome' => 'Banca', 'tipo' => 'attivo', 'ruolo' => 'banca', 'categoria' => 'liquidita']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.20', 'nome' => 'Crediti verso condomini', 'tipo' => 'attivo', 'ruolo' => 'crediti_condomini', 'categoria' => 'crediti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.10', 'nome' => 'Anticipi', 'tipo' => 'passivo', 'ruolo' => 'anticipi_condomini', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.20', 'nome' => 'Gestione rate', 'tipo' => 'passivo', 'ruolo' => 'gestione_rate', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '30.10', 'nome' => 'Passate gestioni', 'tipo' => 'passivo', 'ruolo' => 'passate_gestioni', 'categoria' => 'debiti']);
    $s['cassa'] = Cassa::create(['condominio_id' => $c->id, 'conto_contabile_id' => $banca->id, 'nome' => 'Banca principale', 'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 0]);
    $s['condomino'] = pdpCondomino($s['v']);

    return $s;
}

function pdpEmetti($test, array $s, array $numeri, string $il): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s['piano']]), [
        'rate_ids' => array_map(fn ($n) => (int) DB::table('rate')->where('piano_rate_id', $s['piano']->id)->where('numero_rata', $n)->value('id'), $numeri),
        'data_emissione' => $il, 'invia_notifiche' => true,
    ])->assertSessionHasNoErrors();
}

/** Un versamento dalla rotta vera: `$righe` è [numero della rata, centesimi]. Restituisce l'id dell'incasso. */
function pdpVersa($test, array $s, array $righe, string $il): int
{
    $quota = fn (int $n) => (int) DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $s['piano']->id)
        ->where('rate.numero_rata', $n)->where('rate_quote.anagrafica_id', $s['v']->id)->value('rate_quote.id');
    $euro = fn (int $c) => sprintf('%d.%02d', intdiv($c, 100), $c % 100);
    $test->actingAs($test->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'pagante_id' => $s['v']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => $il, 'importo_totale' => $euro(array_sum(array_column($righe, 1))),
        'descrizione' => 'Bonifico', 'eccedenza' => '0.00',
        'dettaglio_pagamenti' => array_map(fn ($r) => ['rata_id' => $quota($r[0]), 'importo' => $euro($r[1])], $righe),
    ])->assertSessionHasNoErrors();

    return (int) DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'incasso_rata')->max('id');
}

/** Il promemoria della rata `$numero`, come lo scrive l'emissione: a nome della persona, nel palazzo, il giorno della scadenza. */
function pdpPromemoria($test, array $s, int $numero, int $restante): Evento
{
    $rata = \App\Models\Gestionale\Rata::where('piano_rate_id', $s['piano']->id)->where('numero_rata', $numero)->firstOrFail();
    $evento = Evento::create([
        'title' => "Scadenza rata {$numero}", 'start_time' => $rata->data_scadenza->copy()->setTime(0, 0), 'end_time' => $rata->data_scadenza->copy()->setTime(23, 59),
        'created_by' => $test->user->id, 'visibility' => VisibilityStatus::PRIVATE->value, 'is_approved' => true, 'tipo' => EventoTipo::SCADENZA_RATA_CONDOMINO,
        'meta' => ['type' => EventoTipo::SCADENZA_RATA_CONDOMINO->value, 'status' => 'pending', 'is_emitted' => true, 'importo_originale' => $restante, 'importo_pagato' => 0,
            'importo_restante' => $restante, 'condominio_nome' => $s['c']->nome, 'numero_rata' => $numero, 'context' => ['piano_rate_id' => $s['piano']->id, 'rata_id' => $rata->id]],
    ]);
    $evento->anagrafiche()->attach($s['v']->id);
    $evento->condomini()->attach($s['c']->id);

    return $evento;
}

function pdpCasa($test, User $u): array
{
    return $test->actingAs($u)->get(route('user.dashboard'))->assertOk()->viewData('page')['props'];
}

function pdpPosizione($test, User $u, array $query = []): array
{
    return $test->actingAs($u)->get(route('user.posizione', $query))->assertOk()->viewData('page')['props'];
}

test('la linea della Casa ha un punto per giorno con tutti i piani: il 05/03 di Cecilia fa € 241,61, la linea ha 13 punti e il pregresso resta fuori', function () {
    $s = pdpCecilia();
    pdpAccendi($s['c']->id);

    $props = pdpCasa($this, $s['condomino']);
    $punti = collect($props['rate_grafico'])->keyBy('etichetta');

    expect($props['rate_grafico'])->toHaveCount(13)
        ->and($punti->keys()->all())->toBe(['05/01', '05/02', '05/03', '05/04', '05/05', '05/06', '05/07', '05/08', '05/09', '05/10', '05/11', '18/11', '05/12'])
        // 4099 + 6558 + 11238 (ordinaria) + 200 + 320 + 880 (integrativo) + 382 + 204 + 280 (straordinario)
        ->and(\Illuminate\Support\Arr::except($punti['05/03'], ['parti']))
        // `pagata_col_credito` (Coda 1147) e `a_parte` (decisione 1611 (3)) dalla 1.13.0-beta.6.
        ->toBe(['etichetta' => '05/03', 'importo' => 24161, 'stato' => 'non_emessa', 'versato' => 0, 'pagata_il' => null, 'pagata_col_credito' => false, 'passata' => true,
            'giorno' => '2026-03-05', 'a_parte' => false])
        // La situazione a inizio gestione (€ 100,00, lo stesso giorno) non è nel punto del 05/01.
        ->and($punti['05/01']['importo'])->toBe(24161)
        ->and($punti['18/11']['importo'])->toBe(21 + 53 + 35)
        ->and($props['situazione']['disponibile'])->toBeTrue()
        ->and($props['anno'])->toBe('2026');
});

test('decisione 1533 (5): ogni punto della linea porta le sue rate, una per piano, che sommate danno il punto; niente unità per la rata di più unità', function () {
    $s = pdpCecilia();
    pdpAccendi($s['c']->id);

    $punti = collect(pdpCasa($this, $s['condomino'])['rate_grafico'])->keyBy('etichetta');
    $marzo = collect($punti['05/03']['parti']);
    $novembre = collect($punti['18/11']['parti']);

    expect($marzo)->toHaveCount(3)
        ->and($marzo->sum('importo'))->toBe(24161)
        ->and($marzo->first())->toHaveKeys(['id', 'titolo', 'unita', 'piano', 'importo', 'versato', 'residuo', 'stato', 'pagata_il', 'giorni_ritardo'])
        // La rata 3 del piano principale si chiama «Rata 3», quelle degli altri piani con la loro lettera.
        ->and($marzo->first()['titolo'])->toBe('Rata 3')
        ->and($marzo->pluck('unita')->unique()->all())->toBe([null])
        ->and($marzo->pluck('stato')->unique()->all())->toBe(['non_emessa'])
        // Il 18/11 è un addebito solo, diviso su tre unità: niente unità accanto al nome.
        ->and($novembre)->toHaveCount(1)
        ->and($novembre->first()['importo'])->toBe(21 + 53 + 35)
        ->and($novembre->first()['unita'])->toBeNull()
        // Qui le rate non sono ancora emesse: niente giorni di ritardo.
        ->and($novembre->first()['stato'])->toBe('non_emessa')
        ->and($novembre->first()['giorni_ritardo'])->toBeNull()
        ->and(collect($punti)->every(fn ($p) => collect($p['parti'])->sum('importo') === $p['importo']))->toBeTrue();
});

test('due piani con scadenze diverse: i punti della linea sono quanti i giorni, e lo stesso giorno si somma', function () {
    $s = ruScenario('rata_zero', 0, genera: false);
    $s['condomino'] = pdpCondomino($s['v']);
    $u = $s['unita']->id;
    pdpRate($s['piano'], $s, [[1, '2026-01-05', [$u => 10000]], [2, '2026-02-05', [$u => 10000]], [3, '2026-03-05', [$u => 10000]]]);
    pdpRate(pdpPiano($s, 'Lavori al tetto', 'straordinario'), $s, [[1, '2026-01-15', [$u => 2500]], [2, '2026-02-15', [$u => 2500]], [3, '2026-03-05', [$u => 3000]]]);
    pdpAccendi($s['c']->id);

    $punti = collect(pdpCasa($this, $s['condomino'])['rate_grafico'])->map(fn ($p) => [$p['etichetta'], $p['importo']])->all();

    expect($punti)->toBe([['05/01', 10000], ['15/01', 2500], ['05/02', 10000], ['15/02', 2500], ['05/03', 13000]]);

    // Decisione 1533 (5): il 05/03 sono due rate, una per piano, ognuna della sola unità della persona, che il cassetto nomina.
    $parti = collect(collect(pdpCasa($this, $s['condomino'])['rate_grafico'])->firstWhere('etichetta', '05/03')['parti']);
    expect($parti->pluck('importo')->all())->toBe([10000, 3000])
        ->and($parti->pluck('piano')->last())->toBe('Lavori al tetto · straordinaria')
        ->and($parti->pluck('unita')->filter()->count())->toBe(2);
});

test('cifra per cifra con la lettura comune: le rate emesse aperte hanno le stesse cifre, la pagata ha «pagata il» e i versamenti dicono la rata', function () {
    $s = pdpEmesso();
    pdpEmetti($this, $s, [1, 2, 3], '2026-01-02');
    pdpVersa($this, $s, [[1, 10000]], '2026-01-20');
    pdpVersa($this, $s, [[2, 4000]], '2026-02-10');
    pdpAccendi($s['c']->id);

    $p = pdpPosizione($this, $s['condomino'], ['condominio' => $s['c']->id]);
    $righe = collect($p['posizione']['unita'])->flatMap(fn ($u) => $u['rate'])->keyBy('id');
    $comune = app(LetturaDebiti::class)->perPersona($s['c']->id, $s['v']->id);

    expect($comune['rate'])->not->toBeEmpty();
    foreach ($comune['rate'] as $r) {
        $mia = $righe[$r['rata_id'] . '-' . $r['immobile_id']];
        expect([$mia['dovuto'], $mia['versato'], $mia['residuo'], $mia['credito']])->toBe([(int) $r['dovuto'], (int) $r['versato'], (int) $r['residuo'], (int) $r['credito']]);
    }
    $rata = fn (int $n) => $righe->first(fn ($r) => $r['numero'] === $n);
    expect([$rata(1)['stato'], $rata(1)['dovuto'], $rata(1)['versato'], $rata(1)['residuo']])->toBe(['pagata', 10000, 10000, 0])
        ->and([$rata(2)['stato'], $rata(2)['versato'], $rata(2)['residuo']])->toBe(['scaduta', 4000, 6000])
        ->and($rata(4)['stato'])->toBe('non_emessa')
        ->and($rata(4)['nota'])->toBe('lo studio la chiederà più avanti')
        ->and($p['palazzi'][0]['riepilogo']['scaduto'])->toBe((int) $comune['totali']['scaduto'])
        ->and($p['palazzi'][0]['riepilogo']['da_pagare'])->toBe(6000 + 10000)
        ->and(collect($p['posizione']['versamenti'])->map(fn ($v) => [$v['giorno'], $v['importo'], $v['descrizione']])->all())
        ->toBe([['2026-02-10', 4000, 'Bonifico · acconto sulla rata 2'], ['2026-01-20', 10000, 'Bonifico · rata 1']])
        ->and($p['posizione']['versato_anno'])->toBe(14000)
        ->and(\Illuminate\Support\Arr::except(collect(pdpCasa($this, $s['condomino'])['rate_grafico'])->firstWhere('etichetta', '05/01'), ['parti']))
        ->toBe(['etichetta' => '05/01', 'importo' => 10000, 'stato' => 'pagata', 'versato' => 10000, 'pagata_il' => '2026-01-20', 'pagata_col_credito' => false, 'passata' => true,
            'giorno' => '2026-01-05', 'a_parte' => false]);
});

test('la somma del server è la somma della pagina: le rate accorpate per promemoria danno il da pagare del riepilogo', function () {
    $s = pdpEmesso();
    $seconda = pdpUnita($s, '2');
    DB::table('quote_tabella')->insert(['tabella_id' => DB::table('tabelle')->where('condominio_id', $s['c']->id)->value('id'), 'immobile_id' => $seconda->id, 'valore' => 1000.0,
        'created_at' => now(), 'updated_at' => now()]);
    DB::table('rate_quote')->whereIn('rata_id', DB::table('rate')->where('piano_rate_id', $s['piano']->id)->pluck('id'))->delete();
    DB::table('rate')->where('piano_rate_id', $s['piano']->id)->delete();
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($s['piano'], forzaApplicazioneSaldi: true, esercizio: $s['e']);
    pdpEmetti($this, $s, [1, 2], '2026-01-02');
    pdpAccendi($s['c']->id);

    $p = pdpPosizione($this, $s['condomino'], ['condominio' => $s['c']->id]);
    expect($p['posizione']['unita'])->toHaveCount(2);
    // `rateAccorpate()` della pagina: le righe con lo stesso promemoria sono una rata, con le cifre sommate.
    $accorpate = [];
    foreach ($p['posizione']['unita'] as $u) {
        foreach ($u['rate'] as $r) {
            $k = $r['promemoria']['id'] ?? $r['id'];
            $accorpate[$k] = ($accorpate[$k] ?? 0) + ($r['stato'] === 'non_emessa' ? 0 : $r['residuo']);
        }
    }
    expect(array_sum($accorpate))->toBe($p['palazzi'][0]['riepilogo']['da_pagare'])
        ->and(collect($p['posizione']['unita'])->flatMap(fn ($u) => $u['rate'])->where('numero', 1)->pluck('promemoria.id')->filter()->unique()->count())->toBe(1)
        ->and(collect($p['posizione']['unita'])->flatMap(fn ($u) => $u['rate'])->where('numero', 2)->pluck('segnalabile')->all())->toBe([true, true]);
});

test('chi vede che cosa: un altro condòmino non vede le cifre, la ricevuta e l\'estratto conto di un altro sono 404', function () {
    $s = pdpEmesso();
    pdpEmetti($this, $s, [1], '2026-01-02');
    $incasso = pdpVersa($this, $s, [[1, 10000]], '2026-01-20');
    pdpAccendi($s['c']->id);
    RegistroInvio::create(['condominio_id' => $s['c']->id, 'anagrafica_id' => $s['v']->id, 'tipo' => RegistroInvio::TIPO_RICEVUTA, 'canale' => 'stampa',
        'documentabile_type' => \App\Models\Gestionale\ScritturaContabile::class, 'documentabile_id' => $incasso, 'numero' => 1, 'stato' => 'stampata', 'dati' => [], 'emesso_il' => now()]);
    $altro = pdpCondomino($s['a']);

    $mia = pdpPosizione($this, $s['condomino'], ['condominio' => $s['c']->id]);
    expect($mia['posizione']['versamenti'][0]['ricevuta_url'])->toBe(route('user.ricevute.show', ['incasso' => $incasso]))
        ->and($mia['posizione']['estratto_conto_url'])->toBe(route('user.estratto-conto', ['condominio' => $s['c']->id]));
    $this->actingAs($s['condomino'])->get(route('user.ricevute.show', ['incasso' => $incasso]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs($s['condomino'])->get(route('user.estratto-conto', ['condominio' => $s['c']->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $suo = pdpPosizione($this, $altro, ['condominio' => $s['c']->id]);
    expect($suo['palazzi'][0]['disponibile'])->toBeFalse()
        ->and($suo['palazzi'][0]['motivo'])->toBe('senza_piano')
        ->and($suo['posizione'])->toBeNull()
        ->and(json_encode($suo))->not->toContain('Venditore Ugo');
    $this->actingAs($altro)->get(route('user.ricevute.show', ['incasso' => $incasso]))->assertNotFound();
    $this->actingAs($s['condomino'])->get(route('user.estratto-conto', ['condominio' => ruScenario('rata_zero', 0, genera: false)['c']->id]))->assertNotFound();
});

test('con l\'interruttore spento nessuna cifra: Casa, posizione, agenda, ricevuta ed estratto conto', function () {
    $s = pdpEmesso();
    pdpEmetti($this, $s, [1, 2], '2026-01-02');
    $incasso = pdpVersa($this, $s, [[1, 10000]], '2026-01-20');
    pdpPromemoria($this, $s, 2, 10000);
    RegistroInvio::create(['condominio_id' => $s['c']->id, 'anagrafica_id' => $s['v']->id, 'tipo' => RegistroInvio::TIPO_RICEVUTA, 'canale' => 'stampa',
        'documentabile_type' => \App\Models\Gestionale\ScritturaContabile::class, 'documentabile_id' => $incasso, 'numero' => 1, 'stato' => 'stampata', 'dati' => [], 'emesso_il' => now()]);

    $casa = pdpCasa($this, $s['condomino']);
    $rate = collect($casa['da_fare'])->where('tipo', 'rata');
    expect($casa['situazione']['disponibile'])->toBeFalse()
        ->and($casa['situazione']['motivo'])->toBe('spenta')
        ->and($casa['situazione']['riepilogo'])->toBeNull()
        ->and([$casa['rate_grafico'], $casa['ultimo_versamento'], $casa['anno']])->toBe([[], null, null])
        // Nessuna rata in «Da fare per te», nemmeno senza importo (decisione 1510): la scadenza resta solo nell'agenda.
        ->and($rate)->toBeEmpty()
        ->and(json_encode($casa, JSON_UNESCAPED_UNICODE))->not->toContain('€');
    $voci = vociNellAgendaDelPortale($s['condomino'])->where('tipo', 'rata');
    expect($voci)->not->toBeEmpty()
        ->and($voci->pluck('importo')->filter()->all())->toBe([])
        ->and($voci->pluck('promemoria')->filter()->all())->toBe([])
        ->and($voci->pluck('segnalabile')->filter()->all())->toBe([]);
    $p = pdpPosizione($this, $s['condomino'], ['condominio' => $s['c']->id]);
    expect($p['posizione'])->toBeNull()->and($p['palazzi'][0]['motivo'])->toBe('spenta');
    $this->actingAs($s['condomino'])->get(route('user.ricevute.show', ['incasso' => $incasso]))->assertNotFound();
    $this->actingAs($s['condomino'])->get(route('user.estratto-conto', ['condominio' => $s['c']->id]))->assertNotFound();
});

test('un piano in bozza non c\'è nel portale: il 05/03 di Cecilia fa € 227,61, niente rate né lettera del piano, i punti restano 13', function () {
    $s = pdpCecilia(integrativo: 'bozza');
    pdpAccendi($s['c']->id);

    $punti = collect(pdpCasa($this, $s['condomino'])['rate_grafico'])->keyBy('etichetta');
    $p = pdpPosizione($this, $s['condomino'], ['condominio' => $s['c']->id]);
    $righe = collect($p['posizione']['unita'])->flatMap(fn ($u) => $u['rate']);

    // 4099 + 6558 + 11238 (ordinaria) + 382 + 204 + 280 (straordinario); l'integrativo in bozza (200 + 320 + 880) non c'è.
    expect($punti)->toHaveCount(13)
        ->and($punti['05/03']['importo'])->toBe(22761)
        ->and($punti['05/01']['importo'])->toBe(22761)
        ->and($righe->pluck('gestione')->unique()->values()->all())->not->toContain('Integrativo pulizie generali')
        ->and($righe->filter(fn ($r) => preg_match('/^I\d/', $r['sigla']) === 1)->all())->toBe([])
        ->and(collect($p['posizione']['unita'])->flatMap(fn ($u) => $u['gestioni'])->pluck('nome')->unique()->values()->all())->not->toContain('Integrativo pulizie generali')
        // 12 rate dell'ordinaria, 12 della straordinaria, 1 degli addebiti; il pregresso no.
        ->and($p['palazzi'][0]['riepilogo']['rate_totali'])->toBe(25)
        ->and($p['palazzi'][0]['riepilogo']['credito'])->toBe(0);
});

test('il versato su una rata di un piano in bozza resta nei versamenti con il suo importo; non è credito (1513), e la rata non c\'è', function () {
    $s = pdpEmesso();
    $bozza = pdpPiano($s, 'Integrativo pulizie generali', 'ordinario', stato: 'bozza');
    pdpRate($bozza, $s, [[1, '2026-01-05', [$s['unita']->id => 1080]], [2, '2026-02-05', [$s['unita']->id => 1080]]]);
    pdpEmetti($this, $s, [1], '2026-01-02');
    $quota = (int) DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $bozza->id)
        ->where('rate.numero_rata', 1)->value('rate_quote.id');
    $principale = (int) DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $s['piano']->id)
        ->where('rate.numero_rata', 1)->where('rate_quote.anagrafica_id', $s['v']->id)->value('rate_quote.id');
    $this->actingAs($this->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'pagante_id' => $s['v']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-01-20', 'importo_totale' => '110.80', 'descrizione' => 'Bonifico',
        'eccedenza' => '0.00', 'dettaglio_pagamenti' => [['rata_id' => $principale, 'importo' => '100.00'], ['rata_id' => $quota, 'importo' => '10.80']],
    ])->assertSessionHasNoErrors();
    pdpAccendi($s['c']->id);

    $p = pdpPosizione($this, $s['condomino'], ['condominio' => $s['c']->id]);
    $righe = collect($p['posizione']['unita'])->flatMap(fn ($u) => $u['rate']);

    expect(collect($p['posizione']['versamenti'])->map(fn ($v) => [$v['importo'], $v['descrizione']])->all())
        ->toBe([[11080, 'Bonifico · rata 1 · di cui € 10,80 versati su una rata non ancora emessa']])
        ->and($p['posizione']['versato_anno'])->toBe(11080)
        ->and($righe->pluck('gestione')->all())->not->toContain('Integrativo pulizie generali')
        // Il versato su una rata non ancora emessa non è credito (1513), come nell'estratto conto dello studio.
        ->and($p['palazzi'][0]['riepilogo']['credito'])->toBe(0);
});

test('con l\'interruttore spento «Da fare per te» non ha nessuna rata, nemmeno senza importo; acceso la rata c\'è con l\'importo', function () {
    $s = pdpEmesso();
    pdpEmetti($this, $s, [1], '2026-01-02');
    pdpPromemoria($this, $s, 1, 10000);

    $spenta = collect(pdpCasa($this, $s['condomino'])['da_fare'])->where('tipo', 'rata');
    expect($spenta)->toBeEmpty()
        ->and(vociNellAgendaDelPortale($s['condomino'])->where('tipo', 'rata'))->not->toBeEmpty();

    pdpAccendi($s['c']->id);
    $accesa = collect(pdpCasa($this, $s['condomino'])['da_fare'])->where('tipo', 'rata')->values();
    expect($accesa)->toHaveCount(1)
        ->and($accesa[0]['importo'])->toBe(10000)
        ->and($accesa[0]['stato'])->toBe('scaduta');
});

test('con scelto un condominio non attivo «Da fare per te» tiene il bonifico dell\'altro, con il suo nome (decisione 1675)', function () {
    // Il caso di Cecilia: sceglie «Condominio Via delle Acacie 12», che non ha la situazione attiva, e il bonifico dell'altro condominio resta in cima.
    $s = pdpEmesso();
    pdpEmetti($this, $s, [1], '2026-01-02');
    pdpPromemoria($this, $s, 1, 10000);
    pdpAccendi($s['c']->id);
    $acacie = \App\Models\Condominio::factory()->create(['nome' => 'Condominio Via delle Acacie 12']);
    $s['condomino']->anagrafica->condomini()->syncWithoutDetaching([$acacie->id]);

    $casa = $this->actingAs($s['condomino'])->get(route('user.dashboard', ['condominio' => $acacie->id]))->assertOk()->viewData('page')['props'];
    $rate = collect($casa['da_fare'])->where('tipo', 'rata')->values();

    expect([$casa['situazione']['id'], $casa['situazione']['disponibile'], $casa['situazione']['motivo']])->toBe([$acacie->id, false, 'spenta'])
        ->and($casa['rate_grafico'])->toBeEmpty()
        ->and($rate)->toHaveCount(1)
        ->and([$rate[0]['importo'], $rate[0]['palazzo']])->toBe([10000, $s['c']->nome]);
});

test('su una rata pagata una segnalazione rifiutata di prima non vale più: la riga è «Pagata», senza «Da rivedere»', function () {
    $s = pdpEmesso();
    pdpEmetti($this, $s, [1, 2], '2026-01-02');
    pdpVersa($this, $s, [[1, 10000]], '2026-01-20');
    // Come per Cecilia: il promemoria della rata dice ancora «rifiutata» anche dopo il versamento che la paga.
    Evento::query()->where('tipo', EventoTipo::SCADENZA_RATA_CONDOMINO)->get()->each(fn (Evento $e) => $e->forceFill(['meta' => array_merge($e->meta, ['status' => 'rejected', 'rejected_at' => '2026-01-25T10:00:00+00:00'])])->save());
    pdpAccendi($s['c']->id);

    $righe = collect(pdpPosizione($this, $s['condomino'], ['condominio' => $s['c']->id])['posizione']['unita'])->flatMap(fn ($u) => $u['rate']);
    $rata = fn (int $n) => $righe->first(fn ($r) => $r['numero'] === $n);

    expect([$rata(1)['stato'], $rata(1)['segnalazione']])->toBe(['pagata', null])
        ->and([$rata(2)['stato'], $rata(2)['segnalazione']])->toBe(['scaduta', 'rifiutata']);
});
