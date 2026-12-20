<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Enums\Role;
use App\Http\Requests\Segnalazione\SegnalazioneIndexRequest;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Segnalazione;
use App\Models\User;
use App\Services\SegnalazioneService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;

require_once __DIR__ . '/../../Support/elenchiDelPortale.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();

    $this->admin = User::factory()->create();
    $this->admin->assignRole('amministratore');
    $this->condominioA = Condominio::factory()->create(['nome' => 'Aurora']);
    $this->condominioZ = Condominio::factory()->create(['nome' => 'Zaffiro']);
});

test('admin.segnalazioni.index espone conteggi_stato corretti e data_riferimento ISO', function () {
    $aperta = Segnalazione::factory()->create([
        'condominio_id' => $this->condominioA->id,
        'created_by' => $this->admin->id,
        'subject' => 'Perdita box',
        'stato' => 'aperta',
        'priority' => 'urgente',
        'is_approved' => true,
        'is_published' => true,
        'created_at' => Carbon::parse('2026-11-28 09:30:00'),
    ]);
    Segnalazione::factory()->create([
        'condominio_id' => $this->condominioA->id,
        'created_by' => $this->admin->id,
        'subject' => 'Rumori scala A',
        'stato' => 'in lavorazione',
        'priority' => 'alta',
        'is_approved' => false,
        'is_published' => false,
    ]);
    Segnalazione::factory()->create([
        'condominio_id' => $this->condominioA->id,
        'created_by' => $this->admin->id,
        'subject' => 'Bozza interna',
        'stato' => 'aperta',
        'priority' => 'bassa',
        'is_approved' => true,
        'is_published' => false,
    ]);
    Segnalazione::factory()->create([
        'condominio_id' => $this->condominioZ->id,
        'created_by' => $this->admin->id,
        'subject' => 'Lampada sostituita',
        'stato' => 'chiusa',
        'priority' => 'media',
        'is_approved' => true,
        'is_published' => true,
    ]);

    $props = $this->actingAs($this->admin)
        ->get(route('admin.segnalazioni.index'))
        ->assertOk()
        ->viewData('page')['props'];

    expect($props['conteggi_stato'])->toBe([
        'tutte' => 4,
        'aperte' => 2,
        'in_lavorazione' => 1,
        'chiuse' => 1,
        'da_approvare' => 1,
        'bozze' => 1,
    ]);

    $righe = collect($props['segnalazioni'])->keyBy('id');
    expect($righe[$aperta->id]['data_riferimento'])->toBe('2026-11-28');
});

test('solo_private si combina in AND con stato e visibilità, e gli ordinamenti usano priorità e stato reali', function () {
    $apertaPubblica = Segnalazione::factory()->create([
        'condominio_id' => $this->condominioZ->id,
        'created_by' => $this->admin->id,
        'subject' => 'Aperta pubblica media',
        'stato' => 'aperta',
        'priority' => 'media',
        'is_approved' => true,
        'is_published' => true,
        'is_private' => false,
        'is_featured' => false,
    ]);
    $apertaPrivata = Segnalazione::factory()->create([
        'condominio_id' => $this->condominioA->id,
        'created_by' => $this->admin->id,
        'subject' => 'Aperta privata urgente',
        'stato' => 'aperta',
        'priority' => 'urgente',
        'is_approved' => true,
        'is_published' => true,
        'is_private' => true,
        'is_featured' => false,
    ]);
    $lavorazionePrivata = Segnalazione::factory()->create([
        'condominio_id' => $this->condominioA->id,
        'created_by' => $this->admin->id,
        'subject' => 'In lavorazione privata alta',
        'stato' => 'in lavorazione',
        'priority' => 'alta',
        'is_approved' => false,
        'is_published' => false,
        'is_private' => true,
        'is_featured' => false,
    ]);
    $chiusaPrivata = Segnalazione::factory()->create([
        'condominio_id' => $this->condominioZ->id,
        'created_by' => $this->admin->id,
        'subject' => 'Chiusa privata bassa',
        'stato' => 'chiusa',
        'priority' => 'bassa',
        'is_approved' => true,
        'is_published' => true,
        'is_private' => true,
        'is_featured' => false,
    ]);

    // Aperte AND solo_private -> solo $apertaPrivata
    $resApertePriv = $this->actingAs($this->admin)->get(route('admin.segnalazioni.index', [
        'stato' => ['aperta'],
        'solo_private' => 1,
    ]))->assertOk();
    expect(collect($resApertePriv->viewData('page')['props']['segnalazioni'])->pluck('id')->all())
        ->toBe([$apertaPrivata->id]);

    // Da approvare AND solo_private -> solo $lavorazionePrivata
    $resPendingPriv = $this->actingAs($this->admin)->get(route('admin.segnalazioni.index', [
        'visibility' => ['pending'],
        'solo_private' => 1,
    ]))->assertOk();
    expect(collect($resPendingPriv->viewData('page')['props']['segnalazioni'])->pluck('id')->all())
        ->toBe([$lavorazionePrivata->id]);

    // Priorità decrescente reale: urgente -> alta -> media -> bassa (non alfabetico)
    $resPrio = $this->actingAs($this->admin)->get(route('admin.segnalazioni.index', [
        'sort' => 'priority',
        'direction' => 'desc',
    ]))->assertOk();
    expect(collect($resPrio->viewData('page')['props']['segnalazioni'])->pluck('id')->all())
        ->toBe([$apertaPrivata->id, $lavorazionePrivata->id, $apertaPubblica->id, $chiusaPrivata->id]);

    // Stato lavorazione decrescente reale: aperta -> in lavorazione -> chiusa
    $resStato = $this->actingAs($this->admin)->get(route('admin.segnalazioni.index', [
        'sort' => 'stato',
        'direction' => 'desc',
    ]))->assertOk();
    $statiOrdinati = collect($resStato->viewData('page')['props']['segnalazioni'])->pluck('stato')->all();
    expect($statiOrdinati)->toBe(['aperta', 'aperta', 'in lavorazione', 'chiusa']);
});

test('una visita parziale Inertia sui filtri restituisce solo segnalazioni, meta, filters, sort e direction', function () {
    Segnalazione::factory()->create([
        'condominio_id' => $this->condominioA->id,
        'created_by' => $this->admin->id,
        'subject' => 'Verifica parziale',
        'stato' => 'aperta',
        'priority' => 'alta',
    ]);

    $versione = $this->actingAs($this->admin)
        ->get(route('admin.segnalazioni.index'))
        ->assertOk()
        ->viewData('page')['version'];

    $json = $this->actingAs($this->admin)
        ->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) $versione,
            'X-Inertia-Partial-Component' => 'segnalazioni/SegnalazioniList',
            'X-Inertia-Partial-Data' => 'segnalazioni,meta,filters,sort,direction',
        ])
        ->get(route('admin.segnalazioni.index', ['stato' => ['aperta']]))
        ->assertOk()
        ->json('props');

    expect($json)->toHaveKeys(['segnalazioni', 'meta', 'filters', 'sort', 'direction'])
        ->and($json)->not->toHaveKeys(['stats', 'conteggi_stato', 'assegnatari']);
});

test('in evidenza è sempre prima nell\'elenco dello studio con qualsiasi voce di Ordina, ma non cambia dashboard né condòmino', function () {
    $collaboratoreA = User::factory()->create(['name' => 'Anna Collaboratrice']);
    $collaboratoreZ = User::factory()->create(['name' => 'Zeno Collaboratore']);

    $normaleRecente = Segnalazione::factory()->create([
        'condominio_id' => $this->condominioA->id,
        'created_by' => $this->admin->id,
        'assigned_to' => $collaboratoreA->id,
        'subject' => 'Aaa recente urgente',
        'stato' => 'aperta',
        'priority' => 'urgente',
        'is_approved' => true,
        'is_published' => true,
        'is_private' => false,
        'is_featured' => false,
    ]);
    $normaleRecente->forceFill(['created_at' => Carbon::parse('2026-11-30 12:00:00')])->saveQuietly();

    $inEvidenzaVecchia = Segnalazione::factory()->create([
        'condominio_id' => $this->condominioZ->id,
        'created_by' => $this->admin->id,
        'assigned_to' => $collaboratoreZ->id,
        'subject' => 'Zzz vecchia in evidenza',
        'stato' => 'chiusa',
        'priority' => 'bassa',
        'is_approved' => true,
        'is_published' => true,
        'is_private' => false,
        'is_featured' => true,
    ]);
    $inEvidenzaVecchia->forceFill(['created_at' => Carbon::parse('2026-10-01 09:00:00')])->saveQuietly();

    $inEvidenzaSeconda = Segnalazione::factory()->create([
        'condominio_id' => $this->condominioA->id,
        'created_by' => $this->admin->id,
        'assigned_to' => $collaboratoreA->id,
        'subject' => 'Mmm media in evidenza',
        'stato' => 'in lavorazione',
        'priority' => 'media',
        'is_approved' => true,
        'is_published' => false,
        'is_private' => false,
        'is_featured' => true,
    ]);
    $inEvidenzaSeconda->forceFill(['created_at' => Carbon::parse('2026-11-15 10:00:00')])->saveQuietly();

    // Ordine predefinito nello studio: prima le due in evidenza (più recente prima), poi la normale
    $predefinito = $this->actingAs($this->admin)
        ->get(route('admin.segnalazioni.index'))
        ->assertOk();
    expect(collect($predefinito->viewData('page')['props']['segnalazioni'])->pluck('id')->all())
        ->toBe([$inEvidenzaSeconda->id, $inEvidenzaVecchia->id, $normaleRecente->id]);

    // Con ogni voce del menu «Ordina» (asc e desc), le due in evidenza precedono sempre quella normale
    foreach (array_keys(SegnalazioneIndexRequest::colonneOrdinabili()) as $colonna) {
        foreach (['asc', 'desc'] as $verso) {
            $risposta = $this->actingAs($this->admin)
                ->get(route('admin.segnalazioni.index', ['sort' => $colonna, 'direction' => $verso]))
                ->assertOk();
            $ids = collect($risposta->viewData('page')['props']['segnalazioni'])->pluck('id')->all();
            expect(array_slice($ids, 0, 2))
                ->toEqualCanonicalizing([$inEvidenzaVecchia->id, $inEvidenzaSeconda->id], "Ordine {$colonna} {$verso}")
                ->and($ids[2])->toBe($normaleRecente->id, "Ordine {$colonna} {$verso}");
        }
    }

    // Anche tra voci in evidenza vale l'ordine scelto nel menu
    $perTitoloAsc = $this->actingAs($this->admin)
        ->get(route('admin.segnalazioni.index', ['sort' => 'subject', 'direction' => 'asc']))
        ->assertOk();
    expect(collect($perTitoloAsc->viewData('page')['props']['segnalazioni'])->pluck('id')->all())
        ->toBe([$inEvidenzaSeconda->id, $inEvidenzaVecchia->id, $normaleRecente->id]);

    $perTitoloDesc = $this->actingAs($this->admin)
        ->get(route('admin.segnalazioni.index', ['sort' => 'subject', 'direction' => 'desc']))
        ->assertOk();
    expect(collect($perTitoloDesc->viewData('page')['props']['segnalazioni'])->pluck('id')->all())
        ->toBe([$inEvidenzaVecchia->id, $inEvidenzaSeconda->id, $normaleRecente->id]);

    // Dashboard (ramo con $limit): invariata, comanda created_at DESC (la normale più recente è prima)
    $this->actingAs($this->admin);
    $dashboard = app(SegnalazioneService::class)->getSegnalazioni(limit: 5);
    expect($dashboard->pluck('id')->all())
        ->toBe([$normaleRecente->id, $inEvidenzaSeconda->id, $inEvidenzaVecchia->id]);

    // Condòmino (portale): «in evidenza» non c'entra. Dalla 1.13.0-beta.5 l'elenco del portale (`portale/segnalazioni/Elenco`) è per palazzo, in due
    // schede, dall'ultima aggiornata, e la riga non ha «in evidenza» (contratto `SegnalazioneNellElenco`); non ha un ordine da scegliere: `sort` e
    // `direction` non contano. Si chiede a ogni palazzo e a ogni scheda (`tests/Support/elenchiDelPortale.php`).
    $residente = User::factory()->create(['email_verified_at' => now()]);
    $residente->assignRole(Role::UTENTE->value);
    $anagrafica = Anagrafica::factory()->create(['user_id' => $residente->id]);
    $anagrafica->condomini()->attach([$this->condominioA->id, $this->condominioZ->id]);

    $portaleDefault = righeNegliElenchiDelPortale($residente, 'segnalazioni');
    expect(array_keys($portaleDefault))->toEqualCanonicalizing([$normaleRecente->id, $inEvidenzaVecchia->id])
        ->and(collect($portaleDefault)->contains(fn (array $riga) => array_key_exists('in_evidenza', $riga) || array_key_exists('is_featured', $riga)))->toBeFalse();

    $portaleTitolo = righeNegliElenchiDelPortale($residente, 'segnalazioni', ['sort' => 'subject', 'direction' => 'asc']);
    expect(array_keys($portaleTitolo))->toBe(array_keys($portaleDefault));
});
