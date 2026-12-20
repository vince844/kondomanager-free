<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # L'agenda nella scheda «Scadenze», con il condominio scelto
 *
 * La scheda legge l'agenda con `RecurrenceService::getEventsInNextDays()` e, con un condominio scelto, il filtro `condominio_id`. Il filtro restringe
 * agli eventi di quel condominio; le regole dell'agenda restano: le sedute solo a chi vede le assemblee, «adesso» è l'ora di Roma, una serie
 * cominciata anni fa si legge ancora.
 */

use App\Enums\Assemblee\StatoAssemblea;
use App\Enums\CategoriaEventoEnum;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\VisibilityStatus;
use App\Models\Assemblee\Assemblea;
use App\Models\CategoriaEvento;
use App\Models\Condominio;
use App\Models\Evento;
use App\Models\RicorrenzaEvento;
use App\Models\User;
use App\Services\RecurrenceService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role as RuoloSpatie;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    // Il 13/01/2027 alle 11:00 di Roma (le 10:00 a Greenwich).
    Carbon::setTestNow(Carbon::parse('2027-01-13 10:00:00', 'UTC'));
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->admin = $this->admin->fresh();
    $this->aurora = Condominio::factory()->create(['nome' => 'Aurora']);
    $this->borgo = Condominio::factory()->create(['nome' => 'Borgo']);
    $this->categoria = CategoriaEvento::diSerie(CategoriaEventoEnum::GENERICHE);
});

afterEach(fn () => Carbon::setTestNow());

/** Un evento pubblico, con l'ora scritta come si legge a Roma; con `$serie` ogni giorno dalla data. */
function adcEvento($test, Condominio $c, string $titolo, string $quando, bool $serie = false): Evento
{
    $evento = Evento::create([
        'title' => $titolo, 'start_time' => $quando, 'end_time' => Carbon::parse($quando)->addMinutes(30), 'created_by' => $test->admin->id,
        'category_id' => $test->categoria->id, 'visibility' => VisibilityStatus::PUBLIC->value, 'is_approved' => true, 'timezone' => 'UTC',
    ]);
    $evento->condomini()->attach($c->id);
    if ($serie) {
        $regola = (new \Recurr\Rule())->setStartDate(new \DateTime($quando, new \DateTimeZone('UTC')))->setTimezone('UTC')->setFreq('DAILY')->setInterval(1);
        $ricorrenza = RicorrenzaEvento::create(['frequency' => 'daily', 'interval' => 1, 'type' => 'rrule', 'rrule' => $regola->getString(), 'timezone' => 'UTC']);
        $evento->update(['recurrence_id' => $ricorrenza->id]);
    }

    return $evento;
}

/** La seduta di un'assemblea di Aurora, come la scrive `AgendaDellAssemblea`: nascosta al portale, per lo studio. */
function adcSeduta($test, string $quando): void
{
    $assemblea = Assemblea::create(['condominio_id' => $test->aurora->id, 'ambito' => 'condominio', 'tipo' => 'ordinaria', 'origine' => 'programma',
        'stato' => StatoAssemblea::CONVOCATA->value, 'data' => substr($quando, 0, 10), 'luogo' => 'Sala Aurora', 'modalita' => 'presenza']);
    Evento::create(['title' => 'Seduta di Aurora', 'start_time' => $quando, 'end_time' => Carbon::parse($quando)->addHours(2), 'visibility' => 'hidden',
        'is_approved' => true, 'eventable_type' => $assemblea->getMorphClass(), 'eventable_id' => $assemblea->id])->condomini()->attach($test->aurora->id);
}

/** @return list<string> i titoli dell'agenda nella scheda «Scadenze», per chi legge e con il condominio scelto. */
function adcAgendaDellaScheda($test, User $chi, ?Condominio $c): array
{
    $query = $c !== null ? ['condominio' => $c->id] : [];
    $iniziale = $test->actingAs($chi)->get(route('admin.dashboard', $query))->assertOk()->viewData('page');
    $voci = $test->actingAs($chi)->get(route('admin.dashboard', $query), [
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) $iniziale['version'],
        'X-Inertia-Partial-Component' => 'dashboard/Dashboard', 'X-Inertia-Partial-Data' => 'scadenze',
    ])->assertOk()->json('props.scadenze.voci');

    return collect($voci)->where('tipo', 'agenda')->pluck('titolo')->unique()->sort()->values()->all();
}

test('con il condominio scelto restano solo i suoi eventi, nella lettura dell\'agenda e nella scheda', function () {
    adcEvento($this, $this->aurora, 'Pulizia scale Aurora', '2027-01-20 09:00:00');
    adcEvento($this, $this->borgo, 'Verifica ascensore Borgo', '2027-01-21 09:00:00');

    $this->actingAs($this->admin);
    $lettura = fn (array $filtri) => collect(app(RecurrenceService::class)->getEventsInNextDays(days: 30, filters: $filtri))->pluck('title')->sort()->values()->all();

    expect($lettura([]))->toBe(['Pulizia scale Aurora', 'Verifica ascensore Borgo'])
        ->and($lettura(['condominio_id' => $this->aurora->id]))->toBe(['Pulizia scale Aurora'])
        ->and($lettura(['condominio_id' => $this->borgo->id]))->toBe(['Verifica ascensore Borgo'])
        ->and(adcAgendaDellaScheda($this, $this->admin, null))->toBe(['Pulizia scale Aurora', 'Verifica ascensore Borgo'])
        ->and(adcAgendaDellaScheda($this, $this->admin, $this->aurora))->toBe(['Pulizia scale Aurora'])
        ->and(adcAgendaDellaScheda($this, $this->admin, $this->borgo))->toBe(['Verifica ascensore Borgo']);
});

test('con il condominio scelto le sedute restano solo a chi vede le assemblee', function () {
    adcSeduta($this, '2027-01-25 18:00:00');
    $permessi = array_values(array_filter(Role::COLLABORATORE->permissions(),
        fn (Permission $p) => ! in_array($p, [Permission::VIEW_ASSEMBLEE, Permission::MANAGE_ASSEMBLEE], true)));
    RuoloSpatie::findOrCreate('Collaboratore senza assemblee', 'web')->syncPermissions(array_map(fn (Permission $p) => $p->value, $permessi));
    $senza = User::factory()->create(['email_verified_at' => now()]);
    $senza->assignRole('Collaboratore senza assemblee');

    expect(adcAgendaDellaScheda($this, $this->admin, $this->aurora))->toBe(['Seduta di Aurora'])
        ->and(adcAgendaDellaScheda($this, $senza->fresh(), $this->aurora))->toBe([])
        ->and(adcAgendaDellaScheda($this, $senza->fresh(), null))->toBe([]);
});

test('con il condominio scelto «adesso» è l\'ora di Roma: alle 11:00 la riunione delle 10:30 è passata, quella delle 11:30 no', function () {
    adcEvento($this, $this->aurora, 'Riunione delle 10:30', '2027-01-13 10:30:00');
    adcEvento($this, $this->aurora, 'Riunione delle 11:30', '2027-01-13 11:30:00');

    expect(adcAgendaDellaScheda($this, $this->admin, $this->aurora))->toBe(['Riunione delle 11:30']);
});

test('con il condominio scelto una serie cominciata nel 2024 si legge ancora nel 2027', function () {
    adcEvento($this, $this->aurora, 'Apertura della portineria', '2024-01-01 08:00:00', true);
    adcEvento($this, $this->borgo, 'Apertura del cancello', '2024-01-01 08:00:00', true);

    $this->actingAs($this->admin);
    $date = collect(app(RecurrenceService::class)->getEventsInNextDays(days: 30, filters: ['condominio_id' => $this->aurora->id]))
        ->map(fn ($e) => substr((string) ($e->occurs_at ?? $e->start_time), 0, 10))->unique()->values();

    expect($date->first())->toBe('2027-01-14')
        ->and($date->count())->toBeGreaterThanOrEqual(29)
        ->and(adcAgendaDellaScheda($this, $this->admin, $this->aurora))->toBe(['Apertura della portineria']);
});
