<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Chi vede che cosa nella dashboard dello studio
 *
 * | chi | cifre dei soldi (Statistiche, Scadenze, Monitoraggio, F24) e i condomini | scheda «Pianificatore» | assemblee e sedute | segnalazioni |
 * | --- | --- | --- | --- | --- |
 * | amministratore | sì | sì, con il messaggio dell'errore e i link | sì | tutte |
 * | collaboratore | sì | sì, senza messaggio e link | sì | tutte |
 * | collaboratore senza le assemblee | sì | sì, senza messaggio e link | no: zero su zero, nessuna data, nessun luogo | tutte |
 * | un ruolo senza «Visualizza condomini» (il pannello e l'agenda) | no, nemmeno con una richiesta parziale scritta a mano | no | — | — |
 * | condòmino (ruolo «utente») | la dashboard dello studio non si apre | — | — | — |
 *
 * Le cifre dei soldi stanno fuori dalla risposta, non solo nascoste dalla pagina: una richiesta parziale (`X-Inertia-Partial-Data`) con i loro nomi non
 * le porta. Il condominio dell'indirizzo vale solo per chi vede i condomini.
 */

use App\Enums\Assemblee\StatoAssemblea;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Assemblee\Assemblea;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Evento;
use App\Models\Segnalazione;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Role as RuoloSpatie;

const DSC_DEI_SOLDI = ['statistiche', 'scadenze', 'monitoraggio', 'pianificatore_scheda', 'f24_aperti'];

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->travelTo(\Carbon\Carbon::parse('2026-09-10 08:00:00', 'UTC'));
    $this->c = Condominio::factory()->create(['nome' => 'Condominio Riservato']);
    Esercizio::factory()->create(['condominio_id' => $this->c->id, 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'stato' => Esercizio::IN_CORSO]);
    $this->assemblea = Assemblea::create(['condominio_id' => $this->c->id, 'ambito' => 'condominio', 'tipo' => 'ordinaria', 'origine' => 'programma',
        'stato' => StatoAssemblea::CONVOCATA->value, 'data' => '2026-09-20', 'luogo' => 'Sala Grimaldi, Via Riservata 9', 'modalita' => 'presenza']);
    // La seduta nell'agenda, come la scrive `AgendaDellAssemblea`: nascosta al portale, per lo studio.
    Evento::create(['title' => 'Seduta riservatissima', 'start_time' => '2026-09-20 18:00:00', 'end_time' => '2026-09-20 20:00:00', 'visibility' => 'hidden',
        'is_approved' => true, 'eventable_type' => (new Assemblea())->getMorphClass(), 'eventable_id' => $this->assemblea->id])->condomini()->attach($this->c->id);
    $autore = User::factory()->create();
    foreach (['chiusa', 'chiusa', 'aperta'] as $n => $stato) {
        Segnalazione::create(['subject' => "Guasto {$n}", 'description' => 'x', 'priority' => 'alta', 'stato' => $stato, 'condominio_id' => $this->c->id,
            'created_by' => $autore->id, 'is_private' => false, 'is_published' => true, 'is_approved' => true, 'is_featured' => false, 'can_comment' => true]);
    }
});

function dscUtente(string $ruolo): User
{
    $u = User::factory()->create(['email_verified_at' => now()]);
    $u->assignRole($ruolo);

    return $u->fresh();
}

/** Il collaboratore senza «Visualizza assemblee» e «Gestisci assemblee». */
function dscCollaboratoreSenzaAssemblee(): User
{
    $permessi = array_values(array_filter(Role::COLLABORATORE->permissions(),
        fn (Permission $p) => ! in_array($p, [Permission::VIEW_ASSEMBLEE, Permission::MANAGE_ASSEMBLEE], true)));
    RuoloSpatie::findOrCreate('Collaboratore senza assemblee', 'web')->syncPermissions(array_map(fn (Permission $p) => $p->value, $permessi));

    return dscUtente('Collaboratore senza assemblee');
}

/** Come l'utente 96 di prova: il pannello e l'agenda, senza «Visualizza condomini». */
function dscSenzaCondomini(): User
{
    RuoloSpatie::findOrCreate('Pannello e agenda', 'web')->syncPermissions([Permission::ACCESS_ADMIN_PANEL->value, Permission::VIEW_EVENTS->value,
        Permission::CREATE_EVENTS->value, Permission::EDIT_EVENTS->value, Permission::DELETE_EVENTS->value]);

    return dscUtente('Pannello e agenda');
}

/** La pagina intera, e le prop differite chieste come le chiede la pagina, o come le scriverebbe a mano chi prova. */
function dscPagina($test, User $chi, array $chieste = [], array $query = []): array
{
    $iniziale = $test->actingAs($chi)->get(route('admin.dashboard', $query))->assertOk()->viewData('page');
    if ($chieste === []) {
        return $iniziale;
    }
    $parziale = $test->actingAs($chi)->get(route('admin.dashboard', $query), [
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) $iniziale['version'],
        'X-Inertia-Partial-Component' => 'dashboard/Dashboard', 'X-Inertia-Partial-Data' => implode(',', $chieste),
    ])->assertOk();

    return ['props' => $parziale->json('props'), 'contenuto' => $parziale->getContent(), 'deferredProps' => $iniziale['deferredProps'] ?? []];
}

test('l\'amministratore e il collaboratore ricevono le cifre dei soldi, le assemblee e le sedute; il messaggio e i link del pianificatore solo l\'amministratore', function (string $ruolo, bool $impostazioni) {
    $chi = dscUtente($ruolo);
    $pagina = dscPagina($this, $chi);
    $differite = dscPagina($this, $chi, ['statistiche', 'scadenze', 'monitoraggio', 'pianificatore_scheda']);
    $op = $differite['props']['statistiche']['operativita'];

    expect($pagina['props'])->toHaveKeys(['vede_le_schede', 'f24_aperti'])
        ->and($pagina['deferredProps'])->toHaveKeys(['scadenze', 'monitoraggio', 'pianificatore'])
        ->and($pagina['props']['condomini'])->toBe([['id' => $this->c->id, 'nome' => 'Condominio Riservato']])
        ->and([$op['assemblee_anno_tenute'], $op['assemblee_anno_totali'], $op['assemblee_visibili']])->toBe([0, 1, true])
        ->and([$op['segnalazioni_chiuse_30gg'], $op['segnalazioni_totali_30gg']])->toBe([2, 3])
        ->and(collect($differite['props']['scadenze']['voci'])->pluck('tipo')->all())->toContain('assemblee')
        ->and($differite['contenuto'])->toContain('Sala Grimaldi')->toContain('Seduta riservatissima')
        ->and($differite['props']['pianificatore_scheda']['link_automazione'] !== null)->toBe($impostazioni);
})->with([
    'amministratore' => [Role::AMMINISTRATORE->value, true],
    'collaboratore' => [Role::COLLABORATORE->value, false],
]);

test('il collaboratore senza le assemblee: zero su zero, nessuna assemblea nelle Scadenze, nessuna seduta, nessun luogo, nessun «nessuna assemblea»', function () {
    $chi = dscCollaboratoreSenzaAssemblee();
    // L'assemblea del 20/09, fra dieci giorni: per chi le vede è nelle Scadenze e nelle Statistiche.
    $scadenze = dscPagina($this, $chi, ['scadenze']);
    $op = dscPagina($this, $chi, ['statistiche'])['props']['statistiche']['operativita'];

    expect([$op['assemblee_anno_tenute'], $op['assemblee_anno_totali'], $op['assemblee_visibili']])->toBe([0, 0, false])
        ->and(collect($scadenze['props']['scadenze']['voci'])->pluck('tipo')->all())->not->toContain('assemblee')
        ->and($scadenze['contenuto'])->not->toContain('Sala Grimaldi')->not->toContain('Seduta riservatissima');

    // Senza assemblee nell'anno il Monitoraggio direbbe «nessuna assemblea»: la si sposta al 2027, e per chi le vede la riga c'è.
    $this->assemblea->update(['data' => '2027-01-15']);
    $monitoraggio = dscPagina($this, $chi, ['monitoraggio']);
    $admin = dscPagina($this, dscUtente(Role::AMMINISTRATORE->value), ['monitoraggio']);

    expect($monitoraggio['contenuto'])->not->toContain('Nessuna assemblea')
        ->and($admin['contenuto'])->toContain('Nessuna assemblea registrata');
});

test('chi non ha «Visualizza condomini» non riceve le cifre dei soldi né i condomini, nemmeno con una richiesta parziale scritta a mano', function () {
    $chi = dscSenzaCondomini();
    $pagina = dscPagina($this, $chi, [], ['condominio' => $this->c->id]);
    $aMano = dscPagina($this, $chi, [...DSC_DEI_SOLDI, 'vede_le_schede', 'condomini', 'condominio_scelto'], ['condominio' => $this->c->id]);

    expect($pagina['props'])->not->toHaveKeys([...DSC_DEI_SOLDI, 'vede_le_schede'])
        ->and($pagina['deferredProps'] ?? [])->toBe([])
        ->and($pagina['props']['condomini'])->toBe([])
        ->and($pagina['props']['condominio_scelto'])->toBeNull()
        ->and($aMano['props'])->not->toHaveKeys([...DSC_DEI_SOLDI, 'vede_le_schede'])
        ->and($aMano['props']['condomini'] ?? [])->toBe([])
        ->and($aMano['contenuto'])->not->toContain('Condominio Riservato')->not->toContain('Sala Grimaldi');
});

test('il condòmino non apre la dashboard dello studio', function () {
    $condomino = dscUtente(Role::UTENTE->value);
    Anagrafica::create(['user_id' => $condomino->id, 'nome' => 'Mario Rossi', 'indirizzo' => 'Via Roma 1', 'codice_fiscale' => 'RSSMRA80A01H501U'])
        ->condomini()->attach($this->c->id);

    $risposta = $this->actingAs($condomino)->get(route('admin.dashboard'));
    expect($risposta->status())->toBeIn([302, 403])
        ->and($risposta->getContent())->not->toContain('Condominio Riservato');
});

test('le segnalazioni delle Statistiche seguono la pagina delle segnalazioni: con le sole proprie, solo le sue', function () {
    RuoloSpatie::findOrCreate('Condomini e proprie segnalazioni', 'web')->syncPermissions([Permission::ACCESS_ADMIN_PANEL->value, Permission::VIEW_CONDOMINI->value,
        Permission::VIEW_OWN_SEGNALAZIONI->value]);
    $chi = dscUtente('Condomini e proprie segnalazioni');
    Segnalazione::create(['subject' => 'La mia', 'description' => 'x', 'priority' => 'alta', 'stato' => 'chiusa', 'condominio_id' => $this->c->id,
        'created_by' => $chi->id, 'is_private' => false, 'is_published' => true, 'is_approved' => true, 'is_featured' => false, 'can_comment' => true]);
    RuoloSpatie::findOrCreate('Condomini senza segnalazioni', 'web')->syncPermissions([Permission::ACCESS_ADMIN_PANEL->value, Permission::VIEW_CONDOMINI->value]);
    $senza = dscUtente('Condomini senza segnalazioni');

    $op = dscPagina($this, $chi, ['statistiche'])['props']['statistiche']['operativita'];
    $opSenza = dscPagina($this, $senza, ['statistiche'])['props']['statistiche']['operativita'];
    expect([$op['segnalazioni_chiuse_30gg'], $op['segnalazioni_totali_30gg'], $op['segnalazioni_visibili']])->toBe([1, 1, true])
        ->and([$opSenza['segnalazioni_chiuse_30gg'], $opSenza['segnalazioni_totali_30gg'], $opSenza['segnalazioni_visibili']])->toBe([0, 0, false]);
});
