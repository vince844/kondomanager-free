<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le correzioni (1.13.0-beta.5) di «La mia posizione», della Casa del portale e della ricevuta, dalle rotte vere.
 *
 * - **Un incasso stornato** non gonfia né il dovuto né il versato della rata: la rata da € 100,00 pagata e poi stornata è «scaduta», dovuto
 *   € 100,00, versato zero (D2).
 * - **La prossima rata e la causale** seguono una regola sola (1500): la più vecchia emessa con qualcosa da pagare, anche scaduta (D3).
 * - **L'interruttore spento**: la Casa non parla di rate (D4), e la segnalazione del bonifico fatta a mano non passa (D5).
 * - **La lettera del piano** (1506) salta le parole comuni: «Piano rate spesa urgente non preventivata» è «S» (D6).
 * - **La ricevuta del portale** è la copia di quella emessa (1499), con il numero dell'originale (D7).
 *
 * Le cifre del riepilogo, accanto a quelle dell'estratto conto dello studio (D1), sono in `PortalePosizioneComeLoStudioTest`. Cifre in centesimi.
 * Prefisso `ppc`.
 */

use App\Enums\EventoTipo;
use App\Enums\Role;
use App\Enums\VisibilityStatus;
use App\Models\Evento;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RegistroInvio;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\ImpostazioniCondominio;
use App\Models\User;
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

function ppcCondomino($anagrafica): User
{
    $u = User::factory()->create(['email_verified_at' => now()]);
    $u->assignRole(Role::UTENTE->value);
    $anagrafica->forceFill(['user_id' => $u->id])->save();

    return $u;
}

function ppcAccendi(int $condominioId, bool $acceso = true): void
{
    ImpostazioniCondominio::updateOrCreate(['condominio_id' => $condominioId], ['portale_mostra_situazione' => $acceso]);
}

/** Lo scenario dei passaggi (dodici rate da € 100,00 il 5 del mese) con i conti e la cassa che l'incasso chiede, e il condòmino del portale. */
function ppcEmesso(): array
{
    $s = ruScenario('rata_zero', 0);
    $c = $s['c'];
    $banca = ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.10', 'nome' => 'Banca', 'tipo' => 'attivo', 'ruolo' => 'banca', 'categoria' => 'liquidita']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '10.20', 'nome' => 'Crediti verso condomini', 'tipo' => 'attivo', 'ruolo' => 'crediti_condomini', 'categoria' => 'crediti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.10', 'nome' => 'Anticipi', 'tipo' => 'passivo', 'ruolo' => 'anticipi_condomini', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '20.20', 'nome' => 'Gestione rate', 'tipo' => 'passivo', 'ruolo' => 'gestione_rate', 'categoria' => 'debiti']);
    ContoContabile::create(['condominio_id' => $c->id, 'codice' => '30.10', 'nome' => 'Passate gestioni', 'tipo' => 'passivo', 'ruolo' => 'passate_gestioni', 'categoria' => 'debiti']);
    $s['cassa'] = Cassa::create(['condominio_id' => $c->id, 'conto_contabile_id' => $banca->id, 'nome' => 'Banca principale', 'tipo' => 'banca', 'attiva' => true, 'saldo_iniziale' => 0]);
    $s['condomino'] = ppcCondomino($s['v']);

    return $s;
}

function ppcEmetti($test, array $s, array $numeri, string $il): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $s['piano']]), [
        'rate_ids' => array_map(fn ($n) => (int) DB::table('rate')->where('piano_rate_id', $s['piano']->id)->where('numero_rata', $n)->value('id'), $numeri),
        'data_emissione' => $il, 'invia_notifiche' => true,
    ])->assertSessionHasNoErrors();
}

function ppcQuota(array $s, int $numero): int
{
    return (int) DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $s['piano']->id)
        ->where('rate.numero_rata', $numero)->where('rate_quote.anagrafica_id', $s['v']->id)->value('rate_quote.id');
}

/** Un versamento dalla rotta vera: `$righe` è [numero della rata, centesimi]. Restituisce l'id dell'incasso. */
function ppcVersa($test, array $s, array $righe, string $il): int
{
    $euro = fn (int $c) => sprintf('%d.%02d', intdiv($c, 100), $c % 100);
    $test->actingAs($test->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'pagante_id' => $s['v']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => $il, 'importo_totale' => $euro(array_sum(array_column($righe, 1))),
        'descrizione' => 'Bonifico', 'eccedenza' => '0.00',
        'dettaglio_pagamenti' => array_map(fn ($r) => ['rata_id' => ppcQuota($s, $r[0]), 'importo' => $euro($r[1])], $righe),
    ])->assertSessionHasNoErrors();

    return (int) DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'incasso_rata')->max('id');
}

function ppcStorna($test, array $s, int $incasso): void
{
    $test->actingAs($test->user)->from('/incassi')->post(route('admin.gestionale.movimenti-rate.storno', [$s['c'], $incasso]), stornoVersamentoTornato())
        ->assertSessionHasNoErrors();
}

/** Il promemoria della rata `$numero`, come lo scrive l'emissione. */
function ppcPromemoria($test, array $s, int $numero, int $restante): Evento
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

function ppcCasa($test, User $u): array
{
    return $test->actingAs($u)->get(route('user.dashboard'))->assertOk()->viewData('page')['props'];
}

function ppcPosizione($test, User $u, array $query = []): array
{
    return $test->actingAs($u)->get(route('user.posizione', $query))->assertOk()->viewData('page')['props'];
}

/** Le righe delle rate della pagina, di tutte le unità. */
function ppcRighe(array $props): \Illuminate\Support\Collection
{
    return collect($props['posizione']['unita'])->flatMap(fn ($u) => $u['rate'])->values();
}

// --- D2: un incasso stornato -----------------------------------------------------------------------------------------------

test('D2: la rata da € 100,00 pagata e poi stornata è «scaduta», dovuto € 100,00, versato zero, e il punto della linea non ha versato', function () {
    $s = ppcEmesso();
    ppcEmetti($this, $s, [1, 2], '2026-01-02');
    $incasso = ppcVersa($this, $s, [[1, 10000]], '2026-01-20');
    ppcStorna($this, $s, $incasso);
    ppcAccendi($s['c']->id);

    $p = ppcPosizione($this, $s['condomino'], ['condominio' => $s['c']->id]);
    $rata1 = ppcRighe($p)->first(fn ($r) => $r['numero'] === 1);
    $casa = ppcCasa($this, $s['condomino']);

    expect([$rata1['dovuto'], $rata1['versato'], $rata1['residuo'], $rata1['credito'], $rata1['stato']])->toBe([10000, 0, 10000, 0, 'scaduta'])
        ->and(\Illuminate\Support\Arr::except(collect($casa['rate_grafico'])->firstWhere('etichetta', '05/01'), ['parti']))
        // `pagata_col_credito` (Coda 1147) e `a_parte` (decisione 1611 (3)) dalla 1.13.0-beta.6.
        ->toBe(['etichetta' => '05/01', 'importo' => 10000, 'stato' => 'scaduta', 'versato' => 0, 'pagata_il' => null, 'pagata_col_credito' => false, 'passata' => true,
            'giorno' => '2026-01-05', 'a_parte' => false])
        // L'incasso stornato non è un versamento.
        ->and($p['posizione']['versamenti'])->toBe([])
        ->and($p['palazzi'][0]['riepilogo']['da_pagare'])->toBe(20000);
});

test('D2: con un incasso stornato e uno buono la rata ha il versato del solo incasso buono', function () {
    $s = ppcEmesso();
    ppcEmetti($this, $s, [1], '2026-01-02');
    $primo = ppcVersa($this, $s, [[1, 10000]], '2026-01-20');
    ppcStorna($this, $s, $primo);
    ppcVersa($this, $s, [[1, 4000]], '2026-02-10');
    ppcAccendi($s['c']->id);

    $rata1 = ppcRighe(ppcPosizione($this, $s['condomino'], ['condominio' => $s['c']->id]))->first(fn ($r) => $r['numero'] === 1);

    expect([$rata1['dovuto'], $rata1['versato'], $rata1['residuo'], $rata1['stato']])->toBe([10000, 4000, 6000, 'scaduta']);
});

// --- D5: l'interruttore spento e la segnalazione del bonifico -------------------------------------------------------------

test('D5: con l\'interruttore spento la segnalazione scritta a mano è un 404, il promemoria resta «pending» e lo studio non ha compiti', function () {
    $s = ppcEmesso();
    ppcEmetti($this, $s, [1], '2026-01-02');
    $evento = ppcPromemoria($this, $s, 1, 10000);

    $this->actingAs($s['condomino'])->post(route('user.eventi.report_payment', $evento), ['intent_usa_credito' => false])->assertNotFound();

    expect($evento->fresh()->meta['status'])->toBe('pending')
        ->and(Evento::query()->where('tipo', EventoTipo::VERIFICA_PAGAMENTO)->count())->toBe(0);

    // Acceso, la stessa richiesta passa e apre il compito.
    ppcAccendi($s['c']->id);
    $this->actingAs($s['condomino'])->from('/user/agenda')->post(route('user.eventi.report_payment', $evento), ['intent_usa_credito' => false])
        ->assertSessionHasNoErrors();
    expect($evento->fresh()->meta['status'])->toBe('reported')
        ->and(Evento::query()->where('tipo', EventoTipo::VERIFICA_PAGAMENTO)->count())->toBe(1);
});

test('D5: con l\'interruttore spento l\'agenda non manda lo stato della rata, né «scaduta» né «pagata»', function () {
    $s = ppcEmesso();
    ppcEmetti($this, $s, [1, 2], '2026-01-02');
    ppcVersa($this, $s, [[1, 10000]], '2026-01-20');
    $pagata = ppcPromemoria($this, $s, 1, 0);
    $pagata->forceFill(['meta' => ['status' => 'paid', 'importo_pagato' => 10000] + $pagata->meta])->save();
    ppcPromemoria($this, $s, 2, 10000);

    $voci = vociNellAgendaDelPortale($s['condomino'])->where('tipo', 'rata')->values();

    expect($voci)->not->toBeEmpty()
        ->and($voci->pluck('stato_rata')->filter()->all())->toBe([])
        ->and($voci->pluck('importo')->filter()->all())->toBe([])
        ->and($voci->pluck('dettaglio')->filter(fn ($d) => preg_match('/scadut|pagat|da pagare/i', (string) $d) === 1)->all())->toBe([]);
});

// --- D3: la prossima rata e la causale, una regola sola ----------------------------------------------------------------------

test('D3: con due rate emesse e scadute e nessuna dopo oggi la prossima rata è la più vecchia da pagare, «scaduta», la stessa della causale', function () {
    $s = ppcEmesso();
    // Tutte le dodici rate emesse: il 17/12/2026 nessuna scade dopo oggi. La rata 1 pagata, la 2 in parte.
    ppcEmetti($this, $s, range(1, 12), '2026-01-02');
    ppcVersa($this, $s, [[1, 10000], [2, 4000]], '2026-01-20');
    ppcAccendi($s['c']->id);
    $conto = \App\Models\ContoCorrente::forceCreate(['contable_type' => (new \App\Models\Gestionale\Cassa())->getMorphClass(), 'contable_id' => $s['cassa']->id,
        'intestatario' => 'Condominio di prova', 'iban' => 'IT60X0542811101000000123456', 'predefinito' => true]);
    ImpostazioniCondominio::updateOrCreate(['condominio_id' => $s['c']->id], ['portale_conto_corrente_id' => $conto->id]);

    $p = ppcPosizione($this, $s['condomino'], ['condominio' => $s['c']->id]);
    $prossima = $p['palazzi'][0]['riepilogo']['prossima_rata'];
    $casa = ppcCasa($this, $s['condomino']);

    expect($prossima)->toBe(['numero' => 2, 'titolo' => 'Rata 2', 'scadenza' => '2026-02-05', 'importo' => 6000, 'emessa' => true, 'scaduta' => true])
        // Dalla 1.13.0-beta.6 (cifra unica, decisione 1611) la causale è quella della cifra di serie: tutte le rate scadute, non la prossima sola.
        ->and($p['posizione']['come_pagare']['causale'])->toBe('Venditore Ugo, int. 1, rate 2, 3, 4, 5, 6, 7, 8, 9, 10, 11 e 12')
        ->and($casa['situazione']['riepilogo']['prossima_rata'])->toBe($prossima)
        // Niente «fra N giorni» sotto una rata scaduta: ha già i giorni di ritardo.
        ->and(ppcRighe($p)->first(fn ($r) => $r['numero'] === 2)['nota'])->toBeNull();
});

test('D3: la prossima rata non ancora scaduta resta «entro il», con «fra N giorni» sotto', function () {
    $s = ppcEmesso();
    ppcEmetti($this, $s, [1, 2], '2026-01-02');
    ppcVersa($this, $s, [[1, 10000], [2, 10000]], '2026-01-20');
    DB::table('rate')->where('piano_rate_id', $s['piano']->id)->where('numero_rata', 12)->update(['data_scadenza' => '2026-12-27']);
    ppcEmetti($this, $s, [12], '2026-01-02');
    ppcAccendi($s['c']->id);

    $p = ppcPosizione($this, $s['condomino'], ['condominio' => $s['c']->id]);

    expect($p['palazzi'][0]['riepilogo']['prossima_rata'])->toMatchArray(['numero' => 12, 'scadenza' => '2026-12-27', 'emessa' => true, 'scaduta' => false])
        ->and(ppcRighe($p)->first(fn ($r) => $r['numero'] === 12)['nota'])->toBe('fra 10 giorni');
});

test('D3: la prossima rata di un piano che non è il principale ha il nome della causale, «Rata A2», non «Rata 2»', function () {
    $s = ppcEmesso();
    ppcEmetti($this, $s, range(1, 12), '2026-01-02');
    ppcVersa($this, $s, [[1, 10000]], '2026-01-20');
    // Il piano diventa quello degli addebiti: non è più il principale della gestione, e la sua lettera è «A».
    $s['piano']->forceFill(['nome' => 'Addebiti individuali', 'natura' => PianoRate::NATURA_ADDEBITI])->save();
    ppcAccendi($s['c']->id);
    $conto = \App\Models\ContoCorrente::forceCreate(['contable_type' => (new \App\Models\Gestionale\Cassa())->getMorphClass(), 'contable_id' => $s['cassa']->id,
        'intestatario' => 'Condominio di prova', 'iban' => 'IT60X0542811101000000123456', 'predefinito' => true]);
    ImpostazioniCondominio::updateOrCreate(['condominio_id' => $s['c']->id], ['portale_conto_corrente_id' => $conto->id]);

    $p = ppcPosizione($this, $s['condomino'], ['condominio' => $s['c']->id]);

    expect($p['palazzi'][0]['riepilogo']['prossima_rata'])->toMatchArray(['numero' => 2, 'titolo' => 'Rata A2', 'scaduta' => true])
        // Dalla 1.13.0-beta.6 (cifra unica) la causale ha tutte le rate scadute, con le sigle della causale: «rate A2, A3, … e A12».
        ->and($p['posizione']['come_pagare']['causale'])->toEndWith(', rate A2, A3, A4, A5, A6, A7, A8, A9, A10, A11 e A12');
});

// --- D4: l'interruttore spento e «Niente da fare per te» --------------------------------------------------------------------

test('D4: le frasi di «Niente da fare per te» a interruttore spento non parlano delle rate', function () {
    foreach (['it', 'en', 'es', 'pt'] as $lingua) {
        $parole = require lang_path($lingua . '/portale.php');
        $spenta = [$parole['casa']['da_fare']['niente_testo_spenta'], $parole['casa']['da_fare']['niente_testo_spenta_assemblea']];
        expect(preg_grep('/\b(rat|install|cuot|quot)/iu', $spenta))->toBe([]);
    }
    $it = require lang_path('it/portale.php');
    expect($it['casa']['da_fare']['niente_testo_spenta'])->toBe('Non ci sono assemblee in arrivo.');
});

// --- D6: la lettera del piano ------------------------------------------------------------------------------------------------

test('D6: la lettera del piano salta le parole comuni: «Piano rate spesa urgente non preventivata» è «S», l\'ordinaria resta «R»', function () {
    expect(\App\Support\Portale\PosizioneDelPortale::letteraDelPiano('Piano rate spesa urgente non preventivata'))->toBe('S')
        ->and(\App\Support\Portale\PosizioneDelPortale::letteraDelPiano('Rate sostituzione ascensore'))->toBe('S')
        ->and(\App\Support\Portale\PosizioneDelPortale::letteraDelPiano('Addebiti individuali – Gestione ordinaria 2026-2027'))->toBe('A')
        ->and(\App\Support\Portale\PosizioneDelPortale::letteraDelPiano('Piano rate per l\'ascensore'))->toBe('A')
        ->and(\App\Support\Portale\PosizioneDelPortale::letteraDelPiano('Piano rate 2026'))->toBe('P');

    // Nella pagina: l'ordinaria «R», la spesa urgente «S», e con una seconda «S» il numero, come prima.
    $s = ruScenario('rata_zero', 0, genera: false);
    $s['condomino'] = ppcCondomino($s['v']);
    $u = $s['unita']->id;
    $rate = function (PianoRate $piano, array $righe) use ($s) {
        foreach ($righe as [$numero, $scadenza, $importo]) {
            $rataId = DB::table('rate')->insertGetId(['piano_rate_id' => $piano->id, 'numero_rata' => $numero, 'data_scadenza' => $scadenza, 'importo_totale' => $importo,
                'stato' => 'bozza', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('rate_quote')->insert(['rata_id' => $rataId, 'anagrafica_id' => $s['v']->id, 'immobile_id' => $s['unita']->id, 'importo' => $importo,
                'importo_pagato' => 0, 'stato' => 'da_pagare', 'tipo' => 'ordinaria', 'created_at' => now(), 'updated_at' => now()]);
        }
    };
    $piano = fn (string $nome, string $tipo) => PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id, 'nome' => $nome,
        'stato' => 'approvato', 'tipo' => $tipo, 'numero_rate' => 1, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2026-01-05', 'metodo_distribuzione' => 'rata_zero',
        'applica_saldi' => false]);
    $rate($s['piano'], [[1, '2026-01-05', 10000]]);
    $rate($piano('Piano rate spesa urgente non preventivata', 'straordinario'), [[1, '2026-02-05', 2000]]);
    $rate($piano('Rate sostituzione ascensore', 'straordinario'), [[1, '2026-03-05', 3000]]);
    ppcAccendi($s['c']->id);

    $sigle = ppcRighe(ppcPosizione($this, $s['condomino'], ['condominio' => $s['c']->id]))->pluck('sigla')->all();

    expect($sigle)->toBe(['R1', 'S1', 'S2·1']);
});

// --- D7: la ricevuta del portale è la copia di quella emessa -----------------------------------------------------------------

/** I dati con cui il programma ha reso il modello della ricevuta, una volta per ogni PDF fatto. */
function ppcRicevuteRese(): \ArrayObject
{
    $resi = new \ArrayObject;
    \Illuminate\Support\Facades\View::composer('pdf.gestionale.ricevute_incasso', function ($vista) use ($resi) {
        $resi[] = $vista->getData();
    });

    return $resi;
}

test('D7: la ricevuta del portale è la copia dell\'emessa: il numero e il giorno dell\'originale, senza «ANTEPRIMA», e il registro non cambia', function () {
    $s = ppcEmesso();
    ppcEmetti($this, $s, [1], '2026-01-02');
    $incasso = ppcVersa($this, $s, [[1, 10000]], '2026-01-20');
    ppcAccendi($s['c']->id);
    $numero = app(\App\Services\Gestionale\Ricevute\RicevutaIncasso::class)->per(ScritturaContabile::findOrFail($incasso))['numero'];
    RegistroInvio::create(['condominio_id' => $s['c']->id, 'anagrafica_id' => $s['v']->id, 'tipo' => RegistroInvio::TIPO_RICEVUTA, 'canale' => 'stampa',
        'documentabile_type' => ScritturaContabile::class, 'documentabile_id' => $incasso, 'numero' => $numero, 'stato' => 'stampata', 'dati' => [],
        'emesso_il' => '2026-11-20 10:00:00']);
    $resi = ppcRicevuteRese();

    $risposta = $this->actingAs($s['condomino'])->get(route('user.ricevute.show', ['incasso' => $incasso]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $voce = $resi[0]['ricevute'][0];
    $html = \Illuminate\Support\Facades\View::make('pdf.gestionale.ricevute_incasso', ['condominio' => $s['c'], 'ricevute' => [$voce]])->render();

    expect($voce['etichetta'] ?? null)->toBeNull()
        ->and($voce['copia_per_il_portale'])->toBeTrue()
        ->and($voce['emessa_il'])->toBe('20/11/2026')
        ->and($voce['contenuto']['numero'])->toBe($numero)
        ->and($risposta->headers->get('Content-Disposition'))->toContain('filename="ricevuta-' . $numero . '-copia.pdf"')
        ->and($html)->toContain('Copia — l\'originale è stato emesso il <strong>20/11/2026</strong>')
        ->and($html)->not->toContain('non è una ricevuta')
        ->and($html)->not->toContain('Non emessa')
        ->and(RegistroInvio::count())->toBe(1);
});

test('D7: l\'anteprima dello studio resta com\'era: «ANTEPRIMA — non è una ricevuta» e «Non emessa», e non scrive il registro', function () {
    $s = ppcEmesso();
    ppcEmetti($this, $s, [1], '2026-01-02');
    $incasso = ppcVersa($this, $s, [[1, 10000]], '2026-01-20');
    $resi = ppcRicevuteRese();

    $esito = app(\App\Services\Gestionale\Ricevute\EmissioneRicevute::class)
        ->stampa($s['c'], collect([ScritturaContabile::findOrFail($incasso)]), [], null, 'persona', anteprima: true);
    $voce = $resi[0]['ricevute'][0];
    $html = \Illuminate\Support\Facades\View::make('pdf.gestionale.ricevute_incasso', ['condominio' => $s['c'], 'ricevute' => [$voce]])->render();

    expect($voce['etichetta'])->toBe('ANTEPRIMA')
        ->and($voce['copia_per_il_portale'] ?? null)->toBeNull()
        ->and($esito['nome'])->toStartWith('anteprima-ricevuta')
        ->and($html)->toContain('ANTEPRIMA — non è una ricevuta')
        ->and($html)->toContain('Non emessa')
        ->and($html)->not->toContain('Copia — l\'originale')
        ->and(RegistroInvio::count())->toBe(0);

    // Senza l'originale il portale non ha una copia da dare.
    expect(fn () => app(\App\Services\Gestionale\Ricevute\EmissioneRicevute::class)
        ->stampa($s['c'], collect([ScritturaContabile::findOrFail($incasso)]), [], null, 'persona', copia: true))
        ->toThrow(\App\Exceptions\Gestionale\RicevutaNonEmettibileException::class);
});
