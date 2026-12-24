<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # La cifra unica, le due scelte dello studio e i rilievi delle pagine (1.13.0-beta.6, tappa 5, decisioni 1614 e 1615)
 *
 * Il caso di tutte le prove: Anna Rossi, l'ordinaria con le rate 1, 2 e 3 da € 100,00 (05/01, 05/02 e 05/03/2027) emesse, e € 150,00 di credito
 * sull'ordinaria. Il 17/12/2026 la cifra di serie è la sola rata 1, e il credito la paga tutta; non è «coperta», perché il credito non arriva a tutte
 * le rate emesse della gestione (decisione 1536).
 *
 * - **«I condòmini possono usare il loro credito» (1614), acceso di serie:** la pagina dice «Non devi versare niente: il tuo credito paga la rata 1.» e
 *   chiede allo studio di usarlo; il server accetta l'importo a zero solo così, e il compito è «Usa il credito: Anna Rossi, rata 1». Spento: la cifra
 *   resta intera (€ 100,00), il credito si dice a parte, gestione per gestione, e la rotta non scrive `credito_richiesto`.
 * - **«I condòmini possono segnalare i bonifici» (1615), acceso di serie:** spento, le cifre restano, nessuna richiesta parte dal portale (la rotta nuova
 *   e quella di prima rifiutano), e le segnalazioni già in verifica restano.
 * - **U3:** una rata pagata con denaro e chiusa con il credito non dice «Pagata col credito». **U6:** la cifra di ogni bonifico è la somma delle rate di
 *   serie che la finestra spunta, e la causale è la loro. **C:** il portale non offre più il credito della rata 0 sulla rata (`credito_rata_zero`).
 *
 * Cosa NON copre: la grafica delle pagine (le prove di vitest), la chiusura della rata con il credito nello studio (`CreditoRataZeroSpesoTest`).
 */

use App\Enums\EventoTipo;
use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Controllers\Portale\BonificoDelPortaleController;
use App\Models\Evento;
use App\Models\ImpostazioniCondominio;
use App\Models\User;
use App\Support\Portale\CasaDelPortale;
use App\Support\Portale\PosizioneDelPortale;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

require_once __DIR__ . '/../../Support/portaleCreditoPerGestione.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-12-17 10:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Notification::fake();
    adbAdmin($this);
});

afterEach(function () {
    Carbon::setTestNow();
});

/** Anna: ordinaria con le rate 1, 2 e 3 emesse e € 150,00 di credito sull'ordinaria; le scelte dello studio come le vuole la prova. */
function cg2Anna($test, ?bool $usaCredito = null, ?bool $segnalazioni = null): array
{
    $s = pcgAnna('2027-01-05', 12);
    pcgEmetti($test, $s, [1, 2, 3]);
    pcgConguaglio($s, $s['g']->id, -15000);
    cg2Scelte($s, $usaCredito, $segnalazioni);

    return $s;
}

function cg2Scelte(array $s, ?bool $usaCredito, ?bool $segnalazioni): void
{
    $scelte = array_filter(['portale_usa_credito' => $usaCredito, 'portale_segnalazioni' => $segnalazioni], fn ($v) => $v !== null);
    if ($scelte !== []) {
        ImpostazioniCondominio::updateOrCreate(['condominio_id' => $s['c']->id], $scelte);
    }
}

function cg2Posizione($test, array $s, array $query = []): array
{
    return $test->actingAs($s['condomino'])->get(route('user.posizione', ['condominio' => $s['c']->id] + $query))->assertOk()->viewData('page')['props']['posizione'];
}

/** La segnalazione dalla rotta nuova; restituisce gli errori della sessione. */
function cg2Segnala($test, array $s, array $numeri, int $importo): array
{
    $test->actingAs($s['condomino'])->from(route('user.posizione', ['condominio' => $s['c']->id]))->post(route('user.posizione.bonifico'), [
        'condominio' => $s['c']->id, 'promemoria' => array_map(fn ($n) => pcgPromemoria($s['piano'], $n)->id, $numeri), 'importo' => $importo,
    ]);

    return session('errors')?->getBag('default')->all() ?? [];
}

function cg2Compito(): ?Evento
{
    return Evento::query()->where('tipo', EventoTipo::VERIFICA_PAGAMENTO->value)->latest('id')->first();
}

function cg2VoceDellaCasa($test, array $s): ?array
{
    return collect($test->actingAs($s['condomino'])->get(route('user.dashboard'))->assertOk()->viewData('page')['props']['da_fare'])
        ->first(fn ($v) => str_starts_with((string) $v['id'], 'bonifico-' . $s['c']->id . '-'));
}

// --- A. «I condòmini possono usare il loro credito» (decisione 1614) ---

test('acceso, di serie: il credito paga tutta la rata 1, e la pagina lo dice con le sue sigle, nel bonifico e in «Da pagare adesso»', function () {
    $s = cg2Anna($this);

    $p = cg2Posizione($this, $s);
    $b = $p['bonifici'][0];

    expect([$b['cifra'], $b['numero_rate'], $b['paga_il_credito']])->toBe([0, 1, ['1']])
        ->and([$b['rate'][0]['dal_credito_ora'], $b['rate'][0]['da_versare'], $b['rate'][0]['coperta']])->toBe([10000, 0, false])
        ->and($p['da_pagare_adesso']['paga_il_credito'])->toBe(['1'])
        ->and([$p['usa_credito'], $p['segnalazioni'], $p['crediti_a_parte']])->toBe([true, true, []]);
});

test('acceso: «Chiedi allo studio di usare il credito» con l\'importo a zero diventa il compito «Usa il credito: Anna Rossi, rata 1», che porta all\'incasso con il credito', function () {
    $s = cg2Anna($this);

    $errori = cg2Segnala($this, $s, [1], 0);

    $compito = cg2Compito();
    $meta = pcgPromemoria($s['piano'], 1)->fresh()->meta;
    expect($errori)->toBe([])
        ->and(session('message')['message'])->toBe(BonificoDelPortaleController::CREDITO_CHIESTO)
        ->and($compito?->title)->toBe('Usa il credito: Anna Rossi, rata 1')
        ->and((string) $compito?->description)->toContain('Anna Rossi chiede dal portale di usare il suo credito per la rata, senza bonifico:')
        ->and((string) $compito?->description)->toContain('Registra l\'incasso con il credito.')
        // La strada dello studio è quella della richiesta di solo credito di prima: il modulo dell'incasso a zero, con il credito da usare.
        ->and((string) ($compito?->meta['action_url'] ?? ''))->toContain('prefill_importo=0')
        ->and((string) ($compito?->meta['action_url'] ?? ''))->toContain('intent_usa_credito=true')
        ->and([$meta['status'], $meta['importo_segnalato'] ?? null, $meta['credito_richiesto'] ?? null, $meta['intent_usa_credito'] ?? null])->toBe(['reported', 0, 10000, true]);
});

test('acceso: la Casa dice «Niente da versare», «Non devi versare niente: il tuo credito paga la rata 1.», e porta alla finestra', function () {
    $s = cg2Anna($this);

    $voce = cg2VoceDellaCasa($this, $s);

    expect($voce)->not->toBeNull()
        ->and([$voce['titolo'], $voce['testo'], $voce['importo'], $voce['stato']])->toBe([CasaDelPortale::TITOLO_PAGA_IL_CREDITO, 'Non devi versare niente: il tuo credito paga la rata 1.', null, null])
        ->and(array_column($voce['azioni'], 'etichetta'))->toBe(['portale.bonifico.chiedi_il_credito'])
        ->and($voce['azioni'][0]['href'])->toBe(route('user.posizione', ['condominio' => $s['c']->id, 'bonifico' => 'palazzo']));
});

test('spento: la cifra resta intera, il credito si dice a parte gestione per gestione, e niente frase del credito nel piede', function () {
    $s = cg2Anna($this, usaCredito: false);

    $p = cg2Posizione($this, $s);
    $b = $p['bonifici'][0];

    expect([$b['cifra'], $b['numero_rate'], $b['paga_il_credito']])->toBe([10000, 1, []])
        ->and([$b['rate'][0]['dal_credito_ora'], $b['rate'][0]['da_versare'], $b['rate'][0]['residuo']])->toBe([0, 10000, 10000])
        ->and(collect($b['rate'])->every(fn ($r) => $r['dal_credito_ora'] === 0 && $r['coperta'] === false))->toBeTrue()
        ->and($p['usa_credito'])->toBeFalse()
        ->and($p['crediti_a_parte'])->toHaveCount(1)
        ->and($p['crediti_a_parte'][0]['importo'])->toBe(15000)
        ->and($p['crediti_a_parte'][0]['gestione'])->not->toBeNull()
        ->and([$p['da_pagare_adesso']['copre'], $p['da_pagare_adesso']['credito'], $p['da_pagare_adesso']['cifra'], $p['da_pagare_adesso']['dal_credito_ora']])->toBe([null, 0, 10000, 0]);
});

test('spento: il bonifico di € 100,00 si segnala senza credito, e la rotta non scrive `credito_richiesto`', function () {
    $s = cg2Anna($this, usaCredito: false);

    $errori = cg2Segnala($this, $s, [1], 10000);

    $meta = pcgPromemoria($s['piano'], 1)->fresh()->meta;
    expect($errori)->toBe([])
        ->and(cg2Compito()?->title)->toBe('Verifica incasso: Anna Rossi, € 100,00 per 1 rata')
        ->and((string) (cg2Compito()?->meta['action_url'] ?? ''))->not->toContain('intent_usa_credito')
        ->and([$meta['status'], $meta['importo_segnalato'] ?? null])->toBe(['reported', 10000])
        ->and($meta)->not->toHaveKey('credito_richiesto')
        ->and((bool) ($meta['intent_usa_credito'] ?? false))->toBeFalse();
});

test('spento: l\'importo a zero non passa, nessun compito, e la rata resta da pagare', function () {
    $s = cg2Anna($this, usaCredito: false);

    $errori = cg2Segnala($this, $s, [1], 0);

    expect($errori)->not->toBe([])
        ->and(pcgCompiti())->toBe(0)
        ->and(pcgPromemoria($s['piano'], 1)->fresh()->meta['status'] ?? 'pending')->toBe('pending');
});

test('l\'importo a zero non passa nemmeno acceso, se una rata scelta non è pagata dal credito: la rata 2 ha € 50,00 di credito e € 50,00 da versare', function () {
    $s = cg2Anna($this);

    // La rata 1 si paga con il credito, la 2 no: insieme fanno € 50,00, e chi manda zero non dice quello che versa.
    $errori = cg2Segnala($this, $s, [1, 2], 0);

    expect($errori)->not->toBe([])->and(pcgCompiti())->toBe(0);
});

test('la riga senza le impostazioni vale accesa, tutte e due le scelte', function () {
    $s = pcgAnna('2027-01-05', 12);
    ImpostazioniCondominio::query()->where('condominio_id', $s['c']->id)->delete();

    expect(PosizioneDelPortale::scelte($s['c']->id))->toBe(['usa_credito' => true, 'segnalazioni' => true])
        ->and(ImpostazioniCondominio::delCondominio($s['c']->id)->perIlPortale())->toMatchArray(['usa_credito' => true, 'segnalazioni' => true]);
});

test('le due scelte le salva lo studio del condominio, restano nel registro delle modifiche, e il condòmino non può cambiarle', function () {
    $s = cg2Anna($this);

    $this->actingAs($this->user)->patch(route('admin.gestionale.impostazioni.portale', $s['c']), [
        'portale_mostra_situazione' => true, 'portale_conto_corrente_id' => null, 'portale_usa_credito' => false, 'portale_segnalazioni' => false,
    ])->assertSessionHasNoErrors();

    expect(ImpostazioniCondominio::delCondominio($s['c']->id)->perIlPortale())->toMatchArray(['usa_credito' => false, 'segnalazioni' => false])
        ->and(collect(DB::table('registro_modifiche')->get())->contains(fn ($r) => str_contains((string) json_encode($r), 'portale_usa_credito')))->toBeTrue()
        ->and(collect(DB::table('registro_modifiche')->get())->contains(fn ($r) => str_contains((string) json_encode($r), 'portale_segnalazioni')))->toBeTrue();

    // Il condòmino non arriva alle impostazioni dello studio: niente cambia.
    $risposta = $this->actingAs($s['condomino'])->patch(route('admin.gestionale.impostazioni.portale', $s['c']), [
        'portale_mostra_situazione' => true, 'portale_conto_corrente_id' => null, 'portale_usa_credito' => true, 'portale_segnalazioni' => true,
    ]);
    expect($risposta->status())->toBeIn([302, 403])
        ->and(ImpostazioniCondominio::delCondominio($s['c']->id)->perIlPortale())->toMatchArray(['usa_credito' => false, 'segnalazioni' => false]);

    // Nello studio, chi vede il condominio ma non lo modifica: 403, e niente cambia.
    \Spatie\Permission\Models\Role::findOrCreate('Consultazione', 'web')->syncPermissions([Permission::ACCESS_ADMIN_PANEL->value, Permission::VIEW_CONDOMINI->value]);
    $consulta = User::factory()->create(['email_verified_at' => now()]);
    $consulta->assignRole('Consultazione');
    $this->actingAs($consulta->fresh())->patch(route('admin.gestionale.impostazioni.portale', $s['c']), [
        'portale_mostra_situazione' => true, 'portale_conto_corrente_id' => null, 'portale_usa_credito' => true, 'portale_segnalazioni' => true,
    ])->assertForbidden();
    expect(ImpostazioniCondominio::delCondominio($s['c']->id)->perIlPortale())->toMatchArray(['usa_credito' => false, 'segnalazioni' => false]);

    // Un valore che non è acceso né spento si rifiuta; senza i due campi non cambiano.
    $this->actingAs($this->user)->patch(route('admin.gestionale.impostazioni.portale', $s['c']), [
        'portale_mostra_situazione' => true, 'portale_conto_corrente_id' => null, 'portale_usa_credito' => 'forse',
    ])->assertSessionHasErrors(['portale_usa_credito']);
    $this->actingAs($this->user)->patch(route('admin.gestionale.impostazioni.portale', $s['c']), [
        'portale_mostra_situazione' => true, 'portale_conto_corrente_id' => null,
    ])->assertSessionHasNoErrors();
    expect(ImpostazioniCondominio::delCondominio($s['c']->id)->perIlPortale())->toMatchArray(['usa_credito' => false, 'segnalazioni' => false]);
});

test('la pagina delle impostazioni riceve le due scelte, accese di serie', function () {
    $s = cg2Anna($this);

    $portale = $this->actingAs($this->user)->get(route('admin.gestionale.impostazioni.index', $s['c']))->assertOk()->viewData('page')['props']['portale'];

    expect([$portale['usa_credito'], $portale['segnalazioni']])->toBe([true, true]);
});

// --- A2. «I condòmini possono segnalare i bonifici» (decisione 1615) ---

test('spente le segnalazioni, le cifre restano e nessuna pagina del portale chiede la segnalazione', function () {
    $s = cg2Anna($this, usaCredito: false, segnalazioni: false);

    $p = cg2Posizione($this, $s, ['bonifico' => 'palazzo']);
    $voce = cg2VoceDellaCasa($this, $s);
    $agenda = collect(pcgAgenda($this, $s));

    expect([$p['segnalazioni'], $p['bonifici'][0]['cifra'], $p['apri_bonifico']])->toBe([false, 10000, null])
        ->and($p['come_pagare'] === null || is_array($p['come_pagare']))->toBeTrue()
        ->and(collect($p['unita'])->flatMap(fn ($u) => $u['rate'])->contains(fn ($r) => $r['segnalabile']))->toBeFalse()
        ->and($voce)->not->toBeNull()
        ->and($voce['importo'])->toBe(10000)
        ->and(array_column($voce['azioni'], 'etichetta'))->toBe(['portale.casa.azioni.come_pagare'])
        ->and($agenda)->not->toBeEmpty()
        ->and($agenda->contains(fn ($v) => $v['segnalabile']))->toBeFalse()
        ->and($agenda->filter(fn ($v) => $v['promemoria'] !== null)->every(fn ($v) => $v['promemoria']['scelte_del_portale'] === ['usa_credito' => false, 'segnalazioni' => false]))->toBeTrue();
});

test('spente le segnalazioni, la rotta nuova e quella di prima rifiutano con una frase che si legge, e non scrivono niente', function () {
    $s = cg2Anna($this, usaCredito: false, segnalazioni: false);
    $rata1 = pcgPromemoria($s['piano'], 1);

    $errori = cg2Segnala($this, $s, [1], 10000);
    $this->actingAs($s['condomino'])->from(route('user.posizione', ['condominio' => $s['c']->id]))->post(route('user.eventi.report_payment', $rata1), []);
    $diPrima = session('errors')?->getBag('default')->all() ?? [];

    expect($errori)->toBe([__('portale.bonifico.segnalazioni_spente')])
        ->and($diPrima)->toBe([__('portale.bonifico.segnalazioni_spente')])
        ->and(__('portale.bonifico.segnalazioni_spente'))->not->toBe('portale.bonifico.segnalazioni_spente')
        ->and(pcgCompiti())->toBe(0)
        ->and($rata1->fresh()->meta['status'] ?? 'pending')->toBe('pending');
});

test('spente le segnalazioni con il credito acceso che paga tutto: «Il tuo credito paga la rata 1: non devi versare niente adesso», senza pulsanti', function () {
    $s = cg2Anna($this, segnalazioni: false);

    $voce = cg2VoceDellaCasa($this, $s);
    $p = cg2Posizione($this, $s);

    expect($voce['testo'])->toBe('Il tuo credito paga la rata 1: non devi versare niente adesso.')
        ->and($voce['azioni'])->toBe([])
        ->and([$p['segnalazioni'], $p['bonifici'][0]['paga_il_credito']])->toBe([false, ['1']])
        ->and(cg2Segnala($this, $s, [1], 0))->toBe([__('portale.bonifico.segnalazioni_spente')]);
});

test('una segnalazione già in verifica resta quando lo studio spegne le segnalazioni, con il suo compito', function () {
    $s = cg2Anna($this, usaCredito: false);
    expect(cg2Segnala($this, $s, [1], 10000))->toBe([]);

    cg2Scelte($s, null, false);
    $p = cg2Posizione($this, $s);

    expect(pcgCompiti())->toBe(1)
        ->and(pcgPromemoria($s['piano'], 1)->fresh()->meta['status'])->toBe('reported')
        ->and($p['bonifici'][0]['in_verifica'])->toHaveCount(1)
        ->and($p['bonifici'][0]['in_verifica'][0]['importo'])->toBe(10000);
});

test('accese le segnalazioni (di serie) tutto è come prima: il pulsante sulla riga e nell\'agenda, e la segnalazione passa', function () {
    $s = cg2Anna($this, usaCredito: false);

    $p = cg2Posizione($this, $s);

    expect(collect($p['unita'])->flatMap(fn ($u) => $u['rate'])->contains(fn ($r) => $r['segnalabile']))->toBeTrue()
        ->and(collect(pcgAgenda($this, $s))->contains(fn ($v) => $v['segnalabile']))->toBeTrue()
        ->and(cg2Segnala($this, $s, [1], 10000))->toBe([]);
});

// --- B. I rilievi delle pagine ---

/** Un incasso dalla rotta vera: `$denaro` versati, [numero della rata => centesimi], il negativo è il credito della rata 0. */
function cg2Incassa($test, array $s, string $giorno, int $denaro, array $righe): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'pagante_id' => $s['v']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => $giorno, 'importo_totale' => number_format($denaro / 100, 2, '.', ''),
        'descrizione' => $denaro === 0 ? 'Compensazione' : 'Bonifico', 'eccedenza' => '0.00',
        'dettaglio_pagamenti' => array_map(fn ($n, $c) => ['rata_id' => pcgQuota($s['piano'], $n, $s['v']->id), 'importo' => number_format($c / 100, 2, '.', '')],
            array_keys($righe), array_values($righe)),
    ])->assertSessionHasNoErrors();
}

test('U3: la rata 3 pagata € 60,00 in denaro e chiusa con € 40,00 di credito dice «Pagata il 15/12/2026, € 40,00 dal tuo credito», non «Pagata col credito»', function () {
    $s = ruScenario('rata_zero', -45000, primaScadenza: '2026-11-05');
    $s['v']->forceFill(['nome' => 'Anna Rossi'])->save();
    $s['cassa'] = pcgContiECassa($s['c']);
    $s['condomino'] = User::factory()->create(['email_verified_at' => now()]);
    $s['condomino']->assignRole(Role::UTENTE->value);
    $s['v']->forceFill(['user_id' => $s['condomino']->id])->save();
    pcgEmetti($this, $s, [0, 1, 2, 3]);
    cg2Incassa($this, $s, '2026-12-10', 6000, [3 => 6000]);
    cg2Incassa($this, $s, '2026-12-15', 0, [3 => 4000, 0 => -4000]);

    $p = cg2Posizione($this, $s);
    $rata3 = collect($p['unita'])->flatMap(fn ($u) => $u['rate'])->first(fn ($r) => (int) $r['numero'] === 3);
    $nelGrafico = collect($p['rate_grafico'])->first(fn ($r) => str_contains(json_encode($r, JSON_UNESCAPED_UNICODE), '"pagata_col_credito":true'));

    expect($rata3['stato'])->toBe('pagata')
        ->and($rata3['pagata_col_credito_il'])->toBeNull()
        ->and($rata3['pagata_anche_col_credito'])->toBe(['giorno' => '2026-12-15', 'credito' => 4000])
        ->and($nelGrafico)->toBeNull();
});

test('U3: la rata chiusa tutta dal credito resta «Pagata col credito il …», senza la riga del denaro', function () {
    $s = ruScenario('rata_zero', -45000, primaScadenza: '2026-11-05');
    $s['cassa'] = pcgContiECassa($s['c']);
    $s['condomino'] = User::factory()->create(['email_verified_at' => now()]);
    $s['condomino']->assignRole(Role::UTENTE->value);
    $s['v']->forceFill(['user_id' => $s['condomino']->id])->save();
    pcgEmetti($this, $s, [0, 1, 2, 3]);
    $dovuto = (int) DB::table('rate_quote')->where('id', pcgQuota($s['piano'], 3, $s['v']->id))->value('importo');
    cg2Incassa($this, $s, '2026-12-15', 0, [3 => $dovuto, 0 => -$dovuto]);

    $rata3 = collect(cg2Posizione($this, $s)['unita'])->flatMap(fn ($u) => $u['rate'])->first(fn ($r) => (int) $r['numero'] === 3);

    expect([$rata3['stato'], $rata3['pagata_col_credito_il'], $rata3['pagata_anche_col_credito']])->toBe(['pagata', '2026-12-15', null]);
});

test('U6: la cifra di ogni bonifico è la somma delle rate di serie che la finestra spunta, e la causale è la loro', function (string $variante) {
    // Adesso: la rata 1 dell'ordinaria (05/12, scaduta) e la rata 1 dei lavori (20/12, il prossimo giorno di scadenza).
    $s = pcgAnna('2026-12-05', 12);
    pcgEmetti($this, $s, [1, 2, 3]);
    $lavori = pcgLavori($this, $s, ['2026-12-20', '2027-01-20']);
    if ($variante === 'promemoria tolto') {
        // Il caso di R6: il promemoria della rata dei lavori tolto a mano. La rata resta nella finestra con il suo motivo, ma non si spunta: non entra
        // nella cifra, che altrimenti chiederebbe € 100,00 in più di quanto la finestra fa segnalare.
        pcgPromemoria($lavori['piano'], 1)->forceDelete();
    }
    if ($variante === 'in verifica') {
        // La rata 1, scaduta il 05/12, già segnalata: resta nella finestra, ma non si spunta.
        expect(cg2Segnala($this, $s, [1], (int) collect(cg2Posizione($this, $s)['bonifici'][0]['rate'])->firstWhere('sigla', '1')['da_versare']))->toBe([]);
    }

    $p = cg2Posizione($this, $s);
    $persona = $s['v']->fresh();
    foreach ($p['bonifici'] as $b) {
        $spuntate = array_values(array_filter($b['rate'], fn ($r) => $r['di_serie'] && $r['segnalabile'] && $r['chiave'] !== null));
        $interni = array_values(array_filter($b['causale']['interni'], fn ($i) => in_array($i, array_merge([], ...array_column($spuntate, 'interni')), true)));
        expect($b['cifra'])->toBe(array_sum(array_column($spuntate, 'da_versare')), "cifra del bonifico {$b['chiave']}")
            ->and($b['numero_rate'])->toBe(count($spuntate))
            ->and($b['causale']['testo'])->toBe($spuntate === [] ? null : PosizioneDelPortale::testoDellaCausale((string) $persona->nome, $interni, array_column($spuntate, 'sigla')));
    }
})->with(['tutte da segnalare' => 'niente', 'con la rata 1 in verifica' => 'in verifica', 'con il promemoria dei lavori tolto a mano' => 'promemoria tolto']);

// --- C. Il credito della rata 0 non si offre più nel portale ---

test('C: il promemoria del portale non porta più l\'offerta del credito sulla rata (`credito_rata_zero`), né nell\'agenda né in «La mia posizione»', function () {
    $s = cg2Anna($this);
    $promemoria = pcgPromemoria($s['piano'], 1);
    $meta = $promemoria->meta;
    $meta['credito_rata_zero'] = 15000;
    $promemoria->forceFill(['meta' => $meta])->save();

    $agenda = collect(pcgAgenda($this, $s))->filter(fn ($v) => $v['promemoria'] !== null);
    $righe = collect(cg2Posizione($this, $s)['unita'])->flatMap(fn ($u) => $u['rate'])->filter(fn ($r) => $r['promemoria'] !== null);

    expect($agenda)->not->toBeEmpty()
        ->and($righe)->not->toBeEmpty()
        ->and($agenda->contains(fn ($v) => array_key_exists('credito_rata_zero', (array) $v['promemoria']['meta'])))->toBeFalse()
        ->and($righe->contains(fn ($r) => array_key_exists('credito_rata_zero', (array) $r['promemoria']['meta'])))->toBeFalse()
        // Lo studio ha il suo promemoria com'era.
        ->and((new \App\Http\Resources\Evento\EventoResource($promemoria->fresh()))->toArray(request())['meta'])->toHaveKey('credito_rata_zero');
});
