<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il credito che il condòmino dichiara di usare nella segnalazione del pagamento ha un tetto: il credito della Rata 0 del piano ancora spendibile
 * (`CreditoService::nettoSpendibile`, riletto sotto lock) e il restante della rata. Fuori dal tetto la segnalazione si rifiuta con la cifra, senza
 * compito e senza toccare la rata.
 *
 * Il caso: Elena, rata da € 100,00, con € 30,00 di credito sulla Rata 0 dello stesso piano.
 */

use App\Enums\EventoTipo;
use App\Enums\Role;
use App\Enums\VisibilityStatus;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Evento;
use App\Models\Gestione;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\Rata;
use App\Models\Gestionale\RataQuote;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Gestionale/LetturaDebitiProva.php';
require_once __DIR__ . '/../../Support/agendaDelPortale.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    // Le cifre del portale accese: con l'interruttore spento la segnalazione del bonifico è un 404 (1505).
    cifreDelPortaleAccese();
    $this->seed(RolesAndPermissionsSeeder::class);
});

/** Elena con la sua rata da € 100,00 e, se `$credito` > 0, una Rata 0 a credito sullo stesso piano. */
function t6d_elena(int $credito = 3000, int $restante = 10000, bool $conPiano = true): array
{
    $condominio = Condominio::factory()->create();
    $staff = User::factory()->create(['email_verified_at' => now()]);
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole(Role::UTENTE->value);
    $elena = Anagrafica::factory()->create(['user_id' => $user->id, 'nome' => 'Elena']);
    $elena->condomini()->attach($condominio->id);

    $gestione = Gestione::create(['condominio_id' => $condominio->id, 'nome' => 'Ordinaria', 'tipo' => 'ordinaria', 'data_inizio' => '2026-01-01']);
    $piano = PianoRate::create(['condominio_id' => $condominio->id, 'gestione_id' => $gestione->id, 'nome' => 'Preventivo 2026', 'numero_rate' => 1]);
    $zero = Rata::create(['piano_rate_id' => $piano->id, 'numero_rata' => 0, 'data_scadenza' => '2026-01-01', 'importo_totale' => -$credito, 'stato' => 'emessa', 'descrizione' => 'Saldo pregresso']);
    $quotaZero = null;
    if ($credito > 0) {
        $quotaZero = RataQuote::create(['rata_id' => $zero->id, 'anagrafica_id' => $elena->id, 'importo' => -$credito, 'importo_pagato' => 0, 'stato' => 'da_pagare']);
    }

    $evento = Evento::create([
        'title' => 'Scadenza rata 1 - Preventivo 2026', 'start_time' => now()->addDays(10), 'end_time' => now()->addDays(10)->endOfDay(),
        'created_by' => $staff->id, 'description' => 'Promemoria di prova', 'visibility' => VisibilityStatus::PRIVATE->value, 'is_approved' => true,
        'tipo' => EventoTipo::SCADENZA_RATA_CONDOMINO,
        'meta' => [
            'type' => EventoTipo::SCADENZA_RATA_CONDOMINO->value, 'status' => 'pending', 'importo_originale' => $restante, 'importo_pagato' => 0,
            'importo_restante' => $restante, 'condominio_nome' => $condominio->nome,
            'context' => $conPiano ? ['piano_rate_id' => $piano->id, 'rata_id' => null] : [],
        ],
    ]);
    $evento->anagrafiche()->attach($elena->id);
    $evento->condomini()->attach($condominio->id);

    return compact('user', 'evento', 'quotaZero');
}

function t6d_segnala($test, array $s, int $credito)
{
    return $test->actingAs($s['user'])->from('/agenda')->post(route('user.eventi.report_payment', $s['evento']), [
        'intent_usa_credito' => true, 'credito_richiesto' => $credito,
    ]);
}

function t6d_nessunCompito(array $s): void
{
    expect(Evento::where('meta->type', EventoTipo::VERIFICA_PAGAMENTO->value)->count())->toBe(0)
        ->and($s['evento']->fresh()->meta['status'])->toBe('pending');
}

it('un credito negativo si rifiuta: nessun compito, la rata come prima', function () {
    $s = t6d_elena();
    t6d_segnala($this, $s, -50000)->assertRedirect('/agenda')->assertSessionHasErrors(['evento' => 'Il credito da usare deve essere più di zero.']);
    t6d_nessunCompito($s);
});

it('un credito più alto di quello spendibile si rifiuta con la cifra', function () {
    $s = t6d_elena();
    t6d_segnala($this, $s, 50000)->assertSessionHasErrors(['evento' => 'Puoi usare al massimo € 30,00 di credito su questa rata. Ricarica la pagina.']);
    t6d_nessunCompito($s);
});

it('un credito più alto del restante della rata si rifiuta con il restante', function () {
    $s = t6d_elena(credito: 50000, restante: 10000);
    t6d_segnala($this, $s, 20000)->assertSessionHasErrors(['evento' => 'Puoi usare al massimo € 100,00 di credito su questa rata. Ricarica la pagina.']);
    t6d_nessunCompito($s);
});

it('senza credito o senza il piano nel promemoria il credito non si usa', function () {
    $s = t6d_elena(credito: 0);
    t6d_segnala($this, $s, 1000)->assertSessionHasErrors(['evento' => 'Su questa rata il credito non si può usare.']);
    t6d_nessunCompito($s);

    $t = t6d_elena(conPiano: false);
    t6d_segnala($this, $t, 1000)->assertSessionHasErrors(['evento' => 'Su questa rata il credito non si può usare.']);
});

it('il credito usato dall\'amministratore fra l\'apertura e l\'invio: la segnalazione si rifiuta con quello che resta', function () {
    $s = t6d_elena();
    // La pagina del portale proponeva € 30,00; intanto un incasso ne ha compensati € 20,00.
    $s['quotaZero']->update(['importo_pagato' => -2000]);
    t6d_segnala($this, $s, 3000)->assertSessionHasErrors(['evento' => 'Puoi usare al massimo € 10,00 di credito su questa rata. Ricarica la pagina.']);
    t6d_nessunCompito($s);
});

it('il credito giusto passa come oggi: il compito dice € 30,00 dal credito e € 70,00 in banca', function () {
    $s = t6d_elena();
    t6d_segnala($this, $s, 3000)->assertSessionHasNoErrors()->assertRedirect('/agenda');

    $compito = Evento::where('meta->type', EventoTipo::VERIFICA_PAGAMENTO->value)->sole();
    expect($compito->description)->toContain('€ 30,00')->toContain('€ 70,00')
        ->and($compito->meta['importo_dichiarato'])->toBe(7000)
        ->and($s['evento']->fresh()->meta['status'])->toBe('reported');
});

/** Un'altra rata da € 100,00 dello stesso piano per la stessa persona, ancora da pagare. */
function t6x_altraRata(array $s, array $meta = []): Evento
{
    $altra = $s['evento']->replicate();
    $altra->title = 'Scadenza rata 2 - Preventivo 2026';
    $altra->meta = array_merge($s['evento']->meta, $meta);
    $altra->save();
    $altra->anagrafiche()->attach($s['evento']->anagrafiche->first()->id);
    $altra->condomini()->attach($s['evento']->condomini->first()->id);

    return $altra;
}

function t6x_compiti(): \Illuminate\Support\Collection
{
    return Evento::where('meta->type', EventoTipo::VERIFICA_PAGAMENTO->value)->orderBy('id')->get();
}

it('il credito già dichiarato su un\'altra rata non si dichiara due volte', function () {
    $s = t6d_elena();
    $seconda = t6x_altraRata($s);
    t6d_segnala($this, $s, 3000)->assertSessionHasNoErrors();

    t6d_segnala($this, ['evento' => $seconda] + $s, 3000)
        ->assertSessionHasErrors(['evento' => "Il tuo credito è già dichiarato su un'altra rata. Ricarica la pagina."]);

    expect(t6x_compiti())->toHaveCount(1)
        ->and($seconda->fresh()->meta['status'])->toBe('pending');
});

it('resta da dichiarare solo il credito che le altre segnalazioni non hanno chiesto', function () {
    $s = t6d_elena(credito: 5000);
    $seconda = t6x_altraRata($s);
    t6d_segnala($this, $s, 3000)->assertSessionHasNoErrors();

    t6d_segnala($this, ['evento' => $seconda] + $s, 3000)
        ->assertSessionHasErrors(['evento' => 'Puoi usare al massimo € 20,00 di credito su questa rata. Ricarica la pagina.']);
    t6d_segnala($this, ['evento' => $seconda] + $s, 2000)->assertSessionHasNoErrors();

    expect(t6x_compiti())->toHaveCount(2);
});

it('rifiutata la prima segnalazione, il suo credito torna dichiarabile', function () {
    $s = t6d_elena();
    $seconda = t6x_altraRata($s);
    t6d_segnala($this, $s, 3000)->assertSessionHasNoErrors();

    app(\App\Services\Gestionale\RispostePromemoria::class)->nonServeDelCompito(t6x_compiti()->sole(), 'Non risulta il bonifico', null);
    expect($s['evento']->fresh()->meta['status'])->toBe('rejected');

    t6d_segnala($this, ['evento' => $seconda] + $s, 3000)->assertSessionHasNoErrors();
});

it('registrato l\'incasso della prima, il credito usato non si toglie due volte', function () {
    $s = t6d_elena(credito: 6000);
    $seconda = t6x_altraRata($s);
    t6d_segnala($this, $s, 3000)->assertSessionHasNoErrors();

    // L'incasso registrato: la Rata 0 ha speso € 30,00 e la segnalazione si chiude.
    $s['quotaZero']->update(['importo_pagato' => -3000]);
    app(\App\Services\Gestionale\SegnalazioneDelBonifico::class)->chiusa(t6x_compiti()->sole());
    expect($s['evento']->fresh()->meta['status'])->not->toBe('reported');

    t6d_segnala($this, ['evento' => $seconda] + $s, 3000)->assertSessionHasNoErrors();
});

it('il salvadanaio del portale non propone il credito già dichiarato su un\'altra rata', function () {
    $s = t6d_elena(credito: 5000);
    $s['user']->setRelation('anagrafica', $s['evento']->anagrafiche->first());
    $seconda = t6x_altraRata($s, ['credito_rata_zero' => 5000]);
    t6d_segnala($this, $s, 3000)->assertSessionHasNoErrors();

    $this->actingAs($s['user']);
    $servito = (new \App\Http\Resources\Evento\EventoResource($seconda->fresh()))->toArray(request());

    expect($servito['meta']['credito_rata_zero'])->toBe(2000);
});

/*
 * Con gli incassi veri. Ugo ha € 60,00 di credito sulla Rata 0 e le rate da € 100,00 emesse; segnala la rata 3 con € 30,00 di credito. L'amministratore
 * registra dalla pagina degli incassi, senza «Registra l'incasso»: ciò che usa su un'altra rata lascia la segnalazione in verifica.
 */
function t6x_flusso($test): object
{
    $test->user = User::factory()->create(['name' => 'Vincenzo', 'email_verified_at' => now()]);
    $test->user->assignRole(Role::AMMINISTRATORE->value);
    $test->user = $test->user->fresh();
    DB::connection()->getPdo()->sqliteCreateFunction('JSON_UNQUOTE', fn ($x) => $x);
    $test->travelTo('2026-01-02 10:00:00');
    $s = lcdScenario(['A' => ['ugo', 1000]], 12, 'rata_zero', [['ugo', 'A', -6000]]);
    \App\Events\Gestionale\PianoRateStatusUpdated::dispatch($s['c'], $s['e'], $s['piano'], $test->user, \App\Enums\StatoPianoRate::BOZZA, \App\Enums\StatoPianoRate::APPROVATO);
    lcdEmetti($test, $s, [0, 1, 2, 3], '2026-01-02');
    $condomino = User::factory()->create(['email_verified_at' => now()]);
    $condomino->assignRole(Role::UTENTE->value);
    $s['persone']['ugo']->update(['user_id' => $condomino->id]);
    $test->travelTo('2026-03-10 10:00:00');

    return (object) ['s' => $s, 'condomino' => $condomino];
}

function t6x_promemoria(object $f, int $n): Evento
{
    return Evento::where('tipo', EventoTipo::SCADENZA_RATA_CONDOMINO->value)->where('meta->context->rata_id', lcdRata($f->s, $n))->firstOrFail();
}

function t6x_dalPortale($test, object $f, int $n, ?int $credito)
{
    return $test->actingAs($f->condomino)->from('/agenda')->post(route('user.eventi.report_payment', t6x_promemoria($f, $n)),
        $credito === null ? [] : ['intent_usa_credito' => true, 'credito_richiesto' => $credito]);
}

/** La compensazione dalla pagina degli incassi, nessun denaro: [numero della rata => centesimi presi dal credito]. Rende la scrittura dell'incasso. */
function t6x_compensa($test, object $f, array $rate): int
{
    $righe = [['rata_id' => lcdQuota($f->s, 'ugo', 0), 'importo' => number_format(-array_sum($rate) / 100, 2, '.', '')]];
    foreach ($rate as $n => $cent) {
        $righe[] = ['rata_id' => lcdQuota($f->s, 'ugo', $n), 'importo' => number_format($cent / 100, 2, '.', '')];
    }
    $test->actingAs($test->user)->post(route('admin.gestionale.movimenti-rate.store', [$f->s['c']]), [
        'pagante_id' => $f->s['persone']['ugo']->id, 'data_pagamento' => '2026-03-10', 'importo_totale' => '0', 'descrizione' => 'Compensazione', 'eccedenza' => '0.00',
        'gestione_id' => $f->s['g']->id, 'dettaglio_pagamenti' => $righe,
    ])->assertSessionHasNoErrors()->assertRedirect();

    return (int) DB::table('scritture_contabili')->where('condominio_id', $f->s['c']->id)->where('tipo_movimento', 'incasso_rata')->max('id');
}

it('il credito usato dall\'amministratore su un\'altra rata non si toglie due volte, e lo storno lo rimette in conto', function () {
    $f = t6x_flusso($this);
    t6x_dalPortale($this, $f, 3, 3000)->assertSessionHasNoErrors();
    $incasso = t6x_compensa($this, $f, [1 => 3000]);
    expect(t6x_promemoria($f, 3)->meta['status'])->toBe('reported');

    app()->forgetScopedInstances();
    $this->actingAs($f->condomino->fresh());
    expect((new \App\Http\Resources\Evento\EventoResource(t6x_promemoria($f, 2)))->toArray(request())['meta']['credito_rata_zero'])->toBe(3000);

    // Stornato l'incasso il credito torna sulla Rata 0, e la richiesta sulla rata 3 è di nuovo tutta da compensare.
    lcdStorna($this, $f->s, $incasso);
    t6x_dalPortale($this, $f, 2, 6000)->assertSessionHasErrors(['evento' => 'Puoi usare al massimo € 30,00 di credito su questa rata. Ricarica la pagina.']);
});

it('compensata solo in parte, resta dichiarata la differenza', function () {
    $f = t6x_flusso($this);
    t6x_dalPortale($this, $f, 3, 3000)->assertSessionHasNoErrors();
    t6x_compensa($this, $f, [1 => 1000]);

    // Sulla Rata 0 restano € 50,00, di cui € 20,00 ancora chiesti per la rata 3.
    t6x_dalPortale($this, $f, 2, 5000)->assertSessionHasErrors(['evento' => 'Puoi usare al massimo € 30,00 di credito su questa rata. Ricarica la pagina.']);
    t6x_dalPortale($this, $f, 2, 3000)->assertSessionHasNoErrors();
});

it('il credito usato sulla rata di un\'altra segnalazione non libera quella ancora in verifica', function () {
    $f = t6x_flusso($this);
    t6x_dalPortale($this, $f, 3, 3000)->assertSessionHasNoErrors();
    t6x_dalPortale($this, $f, 2, 3000)->assertSessionHasNoErrors();
    t6x_compensa($this, $f, [2 => 3000]);
    expect(t6x_promemoria($f, 2)->meta['status'])->toBe('partial')
        ->and(t6x_promemoria($f, 3)->meta['status'])->toBe('reported');

    t6x_dalPortale($this, $f, 1, 3000)->assertSessionHasErrors(['evento' => "Il tuo credito è già dichiarato su un'altra rata. Ricarica la pagina."]);

    // La rata 2 risegnalata senza credito non porta con sé la richiesta di prima, e il suo credito usato resta suo.
    t6x_dalPortale($this, $f, 2, null)->assertSessionHasNoErrors();
    t6x_dalPortale($this, $f, 1, 3000)->assertSessionHasErrors(['evento' => "Il tuo credito è già dichiarato su un'altra rata. Ricarica la pagina."]);
});

it('una segnalazione senza credito, dopo una con il credito rifiutata, non tiene impegnato il credito', function () {
    $s = t6d_elena();
    $seconda = t6x_altraRata($s);
    t6d_segnala($this, $s, 3000)->assertSessionHasNoErrors();
    app(\App\Services\Gestionale\RispostePromemoria::class)->nonServeDelCompito(t6x_compiti()->sole(), 'Non risulta il bonifico', null);
    $this->actingAs($s['user'])->from('/agenda')->post(route('user.eventi.report_payment', $s['evento']))->assertSessionHasNoErrors();
    expect($s['evento']->fresh()->meta['status'])->toBe('reported');

    t6d_segnala($this, ['evento' => $seconda] + $s, 3000)->assertSessionHasNoErrors();
});

it('la segnalazione di una rata con l\'emissione annullata non tiene impegnato il credito', function () {
    $s = t6d_elena();
    $seconda = t6x_altraRata($s);
    t6d_segnala($this, $s, 3000)->assertSessionHasNoErrors();
    // Come lascia il promemoria l'annullamento dell'emissione.
    $prima = $s['evento']->fresh();
    $prima->update(['meta' => array_merge($prima->meta, ['is_emitted' => false, 'is_published' => false])]);

    t6d_segnala($this, ['evento' => $seconda] + $s, 3000)->assertSessionHasNoErrors();
});

// Coda 877: il portale non offre la segnalazione di una rata che lo studio non ha ancora emesso, e il server la rifiuta allo stesso modo.
function t877_nonEmessa(array $s, mixed $isEmitted): void
{
    $s['evento']->update(['meta' => array_merge($s['evento']->meta, ['is_emitted' => $isEmitted])]);
}

it('la segnalazione di una rata non emessa si rifiuta: nessun compito, la rata come prima', function (mixed $nonEmessa, bool $conCredito) {
    $s = t6d_elena();
    t877_nonEmessa($s, $nonEmessa);

    $this->actingAs($s['user'])->from('/agenda')
        ->post(route('user.eventi.report_payment', $s['evento']), $conCredito ? ['intent_usa_credito' => true, 'credito_richiesto' => 3000] : [])
        ->assertRedirect('/agenda')
        ->assertSessionHasErrors(['evento' => 'La rata non è ancora emessa: la puoi segnalare quando lo studio la emette.']);

    t6d_nessunCompito($s);
})->with([
    'falso, senza credito' => [false, false],
    'falso, con il credito' => [false, true],
    'zero come stringa' => ['0', false],
    'zero come numero' => [0, false],
    'la parola false' => ['false', false],
]);

it('una rata emessa, o un promemoria scritto prima del campo, si segnalano come oggi', function (array $meta) {
    $s = t6d_elena();
    $s['evento']->update(['meta' => array_merge($s['evento']->meta, $meta)]);

    $this->actingAs($s['user'])->from('/agenda')->post(route('user.eventi.report_payment', $s['evento']))->assertSessionHasNoErrors();

    expect($s['evento']->fresh()->meta['status'])->toBe('reported');
})->with([
    'emessa' => [['is_emitted' => true]],
    'senza il campo' => [[]],
]);

it('una segnalazione rifiutata si rifà anche con la rata non emessa: il portale la offre', function () {
    $s = t6d_elena();
    $s['evento']->update(['meta' => array_merge($s['evento']->meta, ['is_emitted' => false, 'status' => 'rejected', 'rejection_reason' => 'Non trovato'])]);

    $this->actingAs($s['user'])->from('/agenda')->post(route('user.eventi.report_payment', $s['evento']))->assertSessionHasNoErrors();

    expect($s['evento']->fresh()->meta['status'])->toBe('reported');
});

it('un promemoria già segnalato su una rata non emessa resta com\'è: la rotta non lo tocca', function () {
    $s = t6d_elena();
    $s['evento']->update(['meta' => array_merge($s['evento']->meta, ['is_emitted' => false, 'status' => 'reported'])]);

    $this->actingAs($s['user'])->from('/agenda')->post(route('user.eventi.report_payment', $s['evento']))
        ->assertSessionHas('info', 'Già segnalato.');

    expect($s['evento']->fresh()->meta['status'])->toBe('reported');
});
