<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La migrazione `2026_12_11_090000_segna_emessi_i_promemoria_delle_rate_gia_emesse` (Coda 1068, 1.13.0-beta.3): le rate rimaste «In attesa di emissione» nel
 * portale, e da emettere fra i compiti, perché emesse prima che la coda dell'approvazione passasse.
 *
 * Il caso: Aurora, piano «Preventivo 2026» di Ugo e Ada, € 60,00 e € 40,00 a rata, 12 rate mensili dal 05/01/2026. Le rate 1, 2 e 3 sono emesse. I dati di
 * una versione di prima si rifanno dal vero: emessa la rata, il promemoria e il compito si riscrivono come li lasciava la coda passata dopo.
 *
 * Cosa NON copre: MySQL, dove la migrazione è provata a mano sui dati del cantiere (le prove girano su sqlite).
 */

use App\Enums\EventoTipo;
use App\Enums\Role;
use App\Enums\StatoPianoRate;
use App\Enums\VisibilityStatus;
use App\Events\Gestionale\PianoRateStatusUpdated;
use App\Models\Evento;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/LetturaDebitiProva.php';
require_once __DIR__ . '/../../Support/agendaDelPortale.php';

beforeEach(function () {
    // Le cifre del portale accese: con l'interruttore spento la segnalazione del bonifico è un 404 (1505).
    cifreDelPortaleAccese();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->user = User::factory()->create(['name' => 'Vincenzo', 'email_verified_at' => now()]);
    $this->user->assignRole(Role::AMMINISTRATORE->value);
    $this->user = $this->user->fresh();
    DB::connection()->getPdo()->sqliteCreateFunction('JSON_UNQUOTE', fn ($x) => $x);
    $this->travelTo('2026-01-02 10:00:00');
    $this->s = lcdScenario(['A' => ['ugo', 600], 'B' => ['ada', 400]], 12, 'prima_rata');
    PianoRateStatusUpdated::dispatch($this->s['c'], $this->s['e'], $this->s['piano'], $this->user, StatoPianoRate::BOZZA, StatoPianoRate::APPROVATO);
    // I compiti come li lascia l'approvazione: servono per rimettere quelli delle rate emesse.
    $this->compiti = DB::table('eventi')->where('tipo', EventoTipo::EMISSIONE_RATA->value)->get()->keyBy(fn ($e) => (int) json_decode($e->meta, true)['context']['rata_id']);
});

/** Gli eventi di un tipo per la rata n. */
function rraEventi(array $s, EventoTipo $tipo, int $n)
{
    return Evento::where('tipo', $tipo->value)->get()->filter(fn (Evento $e) => (int) ($e->meta['context']['rata_id'] ?? 0) === (int) lcdRata($s, $n))->values();
}

function rraEmetti($test, int $n, bool $visibili = true): void
{
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$test->s['c'], $test->s['piano']]), [
        'rate_ids' => [lcdRata($test->s, $n)], 'data_emissione' => '2026-01-02', 'invia_notifiche' => $visibili,
    ])->assertSessionHasNoErrors()->assertSessionHas('message.type', 'success');
}

/** La rata n, emessa, come la lasciava una versione di prima: i promemoria non emessi e il compito di nuovo aperto. Il numero della rata anche come testo. */
function rraRimastaFerma($test, int $n, bool $numeroComeTesto = false, mixed $falso = false): void
{
    foreach (rraEventi($test->s, EventoTipo::SCADENZA_RATA_CONDOMINO, $n) as $e) {
        $meta = $e->meta;
        $meta['is_emitted'] = $falso;
        unset($meta['is_published']);
        if ($numeroComeTesto) {
            $meta['context']['rata_id'] = (string) $meta['context']['rata_id'];
        }
        $e->update(['meta' => $meta, 'visibility' => VisibilityStatus::PRIVATE->value]);
    }
    $compito = (array) $test->compiti[(int) lcdRata($test->s, $n)];
    DB::table('eventi')->insert($compito);
    DB::table('condominio_evento')->insert(['evento_id' => $compito['id'], 'condominio_id' => $test->s['c']->id]);
}

function rraMigra(): void
{
    (require database_path('migrations/2026_12_11_090000_segna_emessi_i_promemoria_delle_rate_gia_emesse.php'))->up();
}

it('la rata emessa rimasta «In attesa di emissione» diventa emessa e visibile, con le sue cifre, e il compito «Emettere rata 1» se ne va', function () {
    rraEmetti($this, 1);
    rraRimastaFerma($this, 1);
    $prima = rraEventi($this->s, EventoTipo::SCADENZA_RATA_CONDOMINO, 1)->keyBy('id');
    $compito = rraEventi($this->s, EventoTipo::EMISSIONE_RATA, 1)->sole();

    rraMigra();

    $dopo = rraEventi($this->s, EventoTipo::SCADENZA_RATA_CONDOMINO, 1);
    expect($dopo)->toHaveCount(2)->and($dopo->pluck('meta.importo_restante')->sort()->values()->all())->toBe([4000, 6000]);
    foreach ($dopo as $e) {
        expect($e->meta['is_emitted'])->toBeTrue()->and($e->meta['is_published'])->toBeTrue()->and($e->visibility)->toBe(VisibilityStatus::PRIVATE->value)
            ->and(collect($e->meta)->except(['is_emitted', 'is_published'])->all())->toEqual(collect($prima[$e->id]->meta)->except('is_emitted')->all())
            ->and($e->title)->toBe($prima[$e->id]->title)->and($e->description)->toBe($prima[$e->id]->description);
    }
    expect(rraEventi($this->s, EventoTipo::EMISSIONE_RATA, 1))->toHaveCount(0)
        ->and(DB::table('condominio_evento')->where('evento_id', $compito->id)->exists())->toBeFalse();
});

it('le rate in bozza restano «In attesa di emissione», con il loro compito', function () {
    rraEmetti($this, 1);
    rraRimastaFerma($this, 1);
    rraMigra();

    expect(rraEventi($this->s, EventoTipo::SCADENZA_RATA_CONDOMINO, 2)->every(fn ($e) => $e->meta['is_emitted'] === false))->toBeTrue()
        ->and(Evento::where('tipo', EventoTipo::EMISSIONE_RATA->value)->count())->toBe(11);
});

it('la rata che l\'amministratore ha scelto di non mostrare resta nascosta', function () {
    rraEmetti($this, 2, visibili: false);
    rraMigra();

    foreach (rraEventi($this->s, EventoTipo::SCADENZA_RATA_CONDOMINO, 2) as $e) {
        expect($e->visibility)->toBe(VisibilityStatus::HIDDEN->value)->and($e->meta['is_published'])->toBeFalse();
    }
});

it('trova la rata anche con il numero scritto come testo e «non emessa» scritto 0; il promemoria senza il campo resta com\'era', function () {
    rraEmetti($this, 1);
    rraRimastaFerma($this, 1, numeroComeTesto: true, falso: 0);
    rraEmetti($this, 3);
    $vecchio = rraEventi($this->s, EventoTipo::SCADENZA_RATA_CONDOMINO, 3)->first();
    $vecchio->update(['meta' => collect($vecchio->meta)->except(['is_emitted', 'is_published'])->all()]);

    rraMigra();

    expect(rraEventi($this->s, EventoTipo::SCADENZA_RATA_CONDOMINO, 1)->every(fn ($e) => $e->meta['is_emitted'] === true))->toBeTrue()
        ->and($vecchio->fresh()->meta)->not->toHaveKey('is_emitted');
});

it('un compito già chiuso resta fra quelli chiusi', function () {
    rraEmetti($this, 1);
    rraRimastaFerma($this, 1);
    $compito = rraEventi($this->s, EventoTipo::EMISSIONE_RATA, 1)->sole();
    $compito->update(['is_completed' => true, 'completed_at' => now()]);
    rraMigra();

    expect($compito->fresh())->not->toBeNull();
});

it('rilanciata non cambia niente', function () {
    rraEmetti($this, 1);
    rraRimastaFerma($this, 1);
    rraMigra();
    $foto = fn () => DB::table('eventi')->orderBy('id')->get()->map(fn ($e) => (array) $e)->all();
    $dopo = $foto();
    rraMigra();

    expect($foto())->toBe($dopo);
});

it('dopo la migrazione il condòmino segnala il pagamento, che prima era rifiutato', function () {
    $ugo = User::factory()->create(['email_verified_at' => now()]);
    $ugo->assignRole(Role::UTENTE->value);
    $this->s['persone']['ugo']->forceFill(['user_id' => $ugo->id])->save();
    rraEmetti($this, 1);
    rraRimastaFerma($this, 1);
    $suo = rraEventi($this->s, EventoTipo::SCADENZA_RATA_CONDOMINO, 1)->first(fn ($e) => $e->anagrafiche()->whereKey($this->s['persone']['ugo']->id)->exists());
    $segnala = fn () => $this->actingAs($ugo->fresh())->from('/agenda')->post(route('user.eventi.report_payment', $suo), ['intent_usa_credito' => false]);

    $segnala();
    expect($suo->fresh()->meta['status'])->toBe('pending');
    rraMigra();
    $segnala()->assertSessionHasNoErrors();
    expect($suo->fresh()->meta['status'])->toBe('reported');
});
