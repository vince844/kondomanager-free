<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La «Verifica incassi» di una rata nasce quando la rata è emessa, non quando si approva il piano: una sola per rata, anche con l'emissione ripetuta;
 * se l'emissione si annulla, quella aperta se ne va. L'incasso pieno la chiude, lo storno la riapre. Il piano riportato in bozza e approvato di nuovo
 * ridà la sua a ogni rata già emessa; la riemissione riapre quella chiusa senza risposta. Le verifiche nate prima all'approvazione per
 * rate ancora in bozza si tolgono una volta sola, salvo quelle con un «Ricordamelo» o una nota.
 *
 * Il caso: Aurora, piano «Preventivo 2026» di Ugo, 12 rate mensili da € 100,00 dal 05/01/2026, approvato il 02/01.
 */

use App\Enums\EventoTipo;
use App\Enums\Role;
use App\Enums\StatoPianoRate;
use App\Events\Gestionale\PianoRateStatusUpdated;
use App\Models\Evento;
use App\Models\User;
use App\Services\Gestionale\ApprovazioneDelPiano;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/LetturaDebitiProva.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->user = User::factory()->create(['name' => 'Vincenzo', 'email_verified_at' => now()]);
    $this->user->assignRole(Role::AMMINISTRATORE->value);
    $this->user = $this->user->fresh();
    DB::connection()->getPdo()->sqliteCreateFunction('JSON_UNQUOTE', fn ($x) => $x);

    $this->travelTo('2026-01-02 10:00:00');
    $this->s = lcdScenario(['A' => ['ugo', 1000]], 12, 'prima_rata');
    PianoRateStatusUpdated::dispatch($this->s['c'], $this->s['e'], $this->s['piano'], $this->user, StatoPianoRate::BOZZA, StatoPianoRate::APPROVATO);
});

/** Le «Verifica incassi» della rata n (tutte, o solo quelle aperte). */
function t6e_verifiche(array $s, ?int $n = null, bool $soloAperte = false)
{
    return Evento::query()->where('tipo', EventoTipo::CONTROLLO_INCASSI->value)
        ->when($n !== null, fn ($q) => $q->where(fn ($w) => $w->where('meta->context->rata_id', lcdRata($s, $n))->orWhere('meta->context->rata_id', (string) lcdRata($s, $n))))
        ->when($soloAperte, fn ($q) => $q->where('is_completed', false))
        ->get();
}

function t6e_annulla($test, int $n): void
{
    $test->actingAs($test->user)->delete(route('admin.gestionale.piani-rate.annulla-emissione', ['condominio' => $test->s['c']->id,
        'pianoRate' => $test->s['piano']->id, 'rata' => lcdRata($test->s, $n)]))->assertSessionHasNoErrors()->assertSessionHas('message.type', 'success');
}

it('all\'approvazione del piano nessuna «Verifica incassi»; il compito «Emettere rata» sì', function () {
    expect(t6e_verifiche($this->s))->toHaveCount(0)
        ->and(Evento::query()->where('tipo', EventoTipo::EMISSIONE_RATA->value)->count())->toBe(12);
});

it('emesse le rate 1 e 2, due verifiche, con la data e il condominio; emesse di nuovo, nessuna in più', function () {
    lcdEmetti($this, $this->s, [1, 2], '2026-01-02');

    expect(t6e_verifiche($this->s))->toHaveCount(2)
        ->and(t6e_verifiche($this->s, 1))->toHaveCount(1)
        ->and(t6e_verifiche($this->s, 2))->toHaveCount(1)
        ->and(t6e_verifiche($this->s, 1)->first()->start_time->format('Y-m-d'))->toBe('2026-01-09')
        ->and(t6e_verifiche($this->s, 1)->first()->condomini()->pluck('condomini.id')->all())->toBe([$this->s['c']->id]);

    lcdEmetti($this, $this->s, [1, 2, 3], '2026-01-02');
    expect(t6e_verifiche($this->s))->toHaveCount(3)
        ->and(t6e_verifiche($this->s, 1))->toHaveCount(1);
});

it('l\'annullamento dell\'emissione della rata 2 toglie la sua verifica aperta; la rata 1 tiene la sua; riemessa, torna una sola', function () {
    lcdEmetti($this, $this->s, [1, 2], '2026-01-02');
    t6e_annulla($this, 2);

    expect(t6e_verifiche($this->s, 2))->toHaveCount(0)
        ->and(t6e_verifiche($this->s, 1))->toHaveCount(1);

    lcdEmetti($this, $this->s, [2], '2026-01-03');
    expect(t6e_verifiche($this->s, 2))->toHaveCount(1);
});

it('la catena: l\'incasso pieno della rata 1 chiude la verifica, lo storno la riapre', function () {
    lcdEmetti($this, $this->s, [1], '2026-01-02');
    $scrittura = lcdIncassa($this, $this->s, 'ugo', [lcdQuota($this->s, 'ugo', 1) => 10000], '2026-01-02');
    expect(t6e_verifiche($this->s, 1, true))->toHaveCount(0)
        ->and(t6e_verifiche($this->s, 1))->toHaveCount(1);

    lcdStorna($this, $this->s, $scrittura);
    expect(t6e_verifiche($this->s, 1, true))->toHaveCount(1);
});

/** Il piano riportato in bozza e approvato di nuovo. */
function t6x_bozzaEApprovato($test, ?\Closure $inBozza = null): void
{
    $url = route('admin.gestionale.piani-rate.update-stato', ['condominio' => $test->s['c']->id, 'esercizio' => $test->s['e']->id, 'pianoRate' => $test->s['piano']->id]);
    // Fino alla 1.13.0-beta.6 la rotta lo riportava in bozza anche con delle rate emesse, e quei piani ci sono ancora: ora lo rifiuta, e qui passa dal servizio.
    ApprovazioneDelPiano::cambiaStato($test->s['piano']->fresh(), false, null, null, null, null, $test->user, $test->s['e']);
    expect($test->s['piano']->fresh()->stato)->toBe(StatoPianoRate::BOZZA);
    if ($inBozza !== null) {
        $inBozza();
    }
    $test->actingAs($test->user)->put($url, ['approvato' => true, 'data_delibera_assemblea' => '2026-01-01'])->assertSessionHasNoErrors();
    expect($test->s['piano']->fresh()->stato)->toBe(StatoPianoRate::APPROVATO);
}

it('approvato di nuovo il piano, la rata già emessa riha la sua verifica aperta; le rate in bozza no', function () {
    lcdEmetti($this, $this->s, [1], '2026-01-02');
    // Il piano messo in bozza da una versione di prima, che toglieva anche le verifiche delle rate emesse.
    t6x_bozzaEApprovato($this, fn () => t6e_verifiche($this->s, 1)->each->delete());

    expect(t6e_verifiche($this->s))->toHaveCount(1)
        ->and(t6e_verifiche($this->s, 1, true))->toHaveCount(1);
});

it('chiusa con una risposta, la verifica di una rata emessa resta la stessa dopo bozza e nuova approvazione', function (string $risposta) {
    lcdEmetti($this, $this->s, [1], '2026-01-02');
    lcdIncassa($this, $this->s, 'ugo', [lcdQuota($this->s, 'ugo', 1) => 4000], '2026-01-02');
    $verifica = t6e_verifiche($this->s, 1)->sole();
    $risposte = app(\App\Services\Gestionale\RispostePromemoria::class);
    $risposta === 'non serve'
        ? $risposte->nonServeDelCompito($verifica, 'Il resto lo porta a mano', $this->user)
        : $risposte->fattoDelCompito($verifica, 'Controllato con la banca', $this->user);

    t6x_bozzaEApprovato($this, fn () => expect(t6e_verifiche($this->s, 1)->sole()->id)->toBe($verifica->id));

    expect(t6e_verifiche($this->s))->toHaveCount(1)
        ->and(t6e_verifiche($this->s, 1)->sole()->id)->toBe($verifica->id)
        ->and(t6e_verifiche($this->s, 1, true))->toHaveCount(0)
        ->and(DB::table('condominio_evento')->where('evento_id', $verifica->id)->exists())->toBeTrue();
})->with(['non serve', 'fatto con la nota']);

it('approvato di nuovo il piano, la rata emessa e pagata per intero ha la verifica già chiusa, e lo storno la riapre', function () {
    lcdEmetti($this, $this->s, [1], '2026-01-02');
    $scrittura = lcdIncassa($this, $this->s, 'ugo', [lcdQuota($this->s, 'ugo', 1) => 10000], '2026-01-02');
    t6x_bozzaEApprovato($this);

    expect(t6e_verifiche($this->s, 1))->toHaveCount(1)
        ->and(t6e_verifiche($this->s, 1, true))->toHaveCount(0);

    lcdStorna($this, $this->s, $scrittura);
    expect(t6e_verifiche($this->s, 1, true))->toHaveCount(1);
});

it('chiusa a mano e senza risposta, l\'emissione annullata e rifatta la riapre, e la riga dice che è tornata', function (string $come) {
    lcdEmetti($this, $this->s, [2], '2026-01-02');
    $verifica = t6e_verifiche($this->s, 2)->sole();
    $come === 'fatto'
        ? app(\App\Services\Gestionale\RispostePromemoria::class)->fattoDelCompito($verifica, null, $this->user)
        : $verifica->update(['is_completed' => true, 'completed_at' => now()]);
    t6e_annulla($this, 2);

    $this->travelTo('2026-01-03 10:00:00');
    lcdEmetti($this, $this->s, [2], '2026-01-03');

    expect(t6e_verifiche($this->s, 2))->toHaveCount(1)
        ->and(t6e_verifiche($this->s, 2, true))->toHaveCount(1)
        ->and($verifica->fresh()->completed_at)->toBeNull()
        ->and($verifica->fresh()->meta['riaperto_il'] ?? null)->not->toBeNull();
})->with(['senza risposta' => 'a mano', '«Fatto» senza nota' => 'fatto']);

it('chiusa con una nota, l\'emissione annullata e rifatta la lascia chiusa', function () {
    lcdEmetti($this, $this->s, [2], '2026-01-02');
    $verifica = t6e_verifiche($this->s, 2)->sole();
    app(\App\Services\Gestionale\RispostePromemoria::class)->fattoDelCompito($verifica, 'Controllato con la banca', $this->user);
    t6e_annulla($this, 2);
    lcdEmetti($this, $this->s, [2], '2026-01-03');

    expect(t6e_verifiche($this->s, 2))->toHaveCount(1)
        ->and(t6e_verifiche($this->s, 2, true))->toHaveCount(0);
});

it('la correzione una volta sola: via le verifiche aperte di rate in bozza nate all\'approvazione, restano quelle con una risposta, quelle chiuse e quelle di rate emesse', function () {
    lcdEmetti($this, $this->s, [1], '2026-01-02');
    // Com'era prima: le verifiche nate all'approvazione per tutte le rate.
    $nate = collect([2, 3, 4, 5])->mapWithKeys(fn (int $n) => [$n => \App\Services\Gestionale\InboxService::createTask(tipo: EventoTipo::CONTROLLO_INCASSI,
        title: "Verifica incassi - Rata {$n}", description: 'Controlla', scadenza: now()->addDays(30 * $n), createdByUserId: $this->user->id,
        condominioId: $this->s['c']->id, context: ['piano_rate_id' => $this->s['piano']->id, 'rata_id' => lcdRata($this->s, $n)])]);
    // La 3 ha un «Ricordamelo», la 4 una nota, la 5 è chiusa a mano.
    DB::table('risposte_promemoria')->insert([
        ['argomento' => 'compito', 'evento_id' => $nate[3]->id, 'chiave' => 'compito|' . $nate[3]->id, 'stato' => 'ricordamelo', 'nota' => null,
            'condominio_id' => $this->s['c']->id, 'created_at' => now(), 'updated_at' => now()],
        ['argomento' => 'compito', 'evento_id' => $nate[4]->id, 'chiave' => 'compito|' . $nate[4]->id, 'stato' => null, 'nota' => 'Chiedere alla banca',
            'condominio_id' => $this->s['c']->id, 'created_at' => now(), 'updated_at' => now()],
    ]);
    $nate[5]->update(['is_completed' => true, 'completed_at' => now()]);

    $migrazione = require database_path('migrations/2026_11_29_190000_togli_le_verifiche_incassi_di_rate_mai_emesse.php');
    $migrazione->up();
    $migrazione->up();

    expect(t6e_verifiche($this->s, 2))->toHaveCount(0)
        ->and(DB::table('condominio_evento')->where('evento_id', $nate[2]->id)->exists())->toBeFalse()
        ->and(t6e_verifiche($this->s, 3))->toHaveCount(1)
        ->and(t6e_verifiche($this->s, 4))->toHaveCount(1)
        ->and(t6e_verifiche($this->s, 5))->toHaveCount(1)
        ->and(t6e_verifiche($this->s, 1))->toHaveCount(1)
        ->and(Evento::query()->where('tipo', EventoTipo::EMISSIONE_RATA->value)->count())->toBe(11);
});
