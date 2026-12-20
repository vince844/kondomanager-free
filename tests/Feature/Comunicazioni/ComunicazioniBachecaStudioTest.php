<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Enums\Role;
use App\Http\Requests\Comunicazione\ComunicazioneIndexRequest;
use App\Models\Anagrafica;
use App\Models\Comunicazione;
use App\Models\ComunicazioneLettura;
use App\Models\Condominio;
use App\Models\User;
use App\Services\ComunicazioneService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();

    $this->admin = User::factory()->create();
    $this->admin->assignRole('amministratore');
    $this->condominio = Condominio::factory()->create();
});

test('admin.comunicazioni.index espone conteggi_stato corretti e data_riferimento ISO per la bacheca studio', function () {
    $pubblicata = Comunicazione::factory()->create([
        'created_by' => $this->admin->id,
        'subject' => 'Avviso pubblicato',
        'priority' => 'urgente',
        'is_approved' => true,
        'is_published' => true,
        'pubblicata_il' => Carbon::parse('2026-11-28 09:30:00'),
    ]);
    $programmata = Comunicazione::factory()->create([
        'created_by' => $this->admin->id,
        'subject' => 'Avviso programmato',
        'priority' => 'alta',
        'is_approved' => true,
        'is_published' => false,
        'programmata_per' => Carbon::parse('2026-12-05 09:00:00'),
    ]);
    Comunicazione::factory()->create([
        'created_by' => $this->admin->id,
        'subject' => 'Bozza interna',
        'priority' => 'bassa',
        'is_approved' => true,
        'is_published' => false,
        'programmata_per' => null,
    ]);
    Comunicazione::factory()->create([
        'created_by' => $this->admin->id,
        'subject' => 'In attesa di via libera',
        'priority' => 'media',
        'is_approved' => false,
        'is_published' => false,
    ]);

    $props = $this->actingAs($this->admin)
        ->get(route('admin.comunicazioni.index'))
        ->assertOk()
        ->viewData('page')['props'];

    expect($props['conteggi_stato'])->toBe([
        'tutte' => 4,
        'pubblicate' => 1,
        'programmate' => 1,
        'bozze' => 1,
        'da_approvare' => 1,
    ]);

    $righe = collect($props['comunicazioni'])->keyBy('id');
    expect($righe[$pubblicata->id]['data_riferimento'])->toBe('2026-11-28')
        ->and($righe[$programmata->id]['data_riferimento'])->toBe('2026-12-05');
});

test('solo_private si combina in AND con lo stato selezionato e l\'ordinamento supporta priorità reale e letture', function () {
    $pubPubblica = Comunicazione::factory()->create([
        'created_by' => $this->admin->id,
        'subject' => 'Pubblica media',
        'priority' => 'media',
        'is_approved' => true,
        'is_published' => true,
        'is_private' => false,
        'is_featured' => false,
    ]);
    $pubPrivata = Comunicazione::factory()->create([
        'created_by' => $this->admin->id,
        'subject' => 'Privata urgente',
        'priority' => 'urgente',
        'is_approved' => true,
        'is_published' => true,
        'is_private' => true,
        'is_featured' => false,
    ]);
    $bozzaPrivata = Comunicazione::factory()->create([
        'created_by' => $this->admin->id,
        'subject' => 'Bozza privata bassa',
        'priority' => 'bassa',
        'is_approved' => true,
        'is_published' => false,
        'is_private' => true,
        'is_featured' => false,
    ]);

    // Pubblicate AND solo_private -> solo $pubPrivata
    $res = $this->actingAs($this->admin)->get(route('admin.comunicazioni.index', [
        'visibility' => ['published'],
        'solo_private' => 1,
    ]))->assertOk();
    $ids = collect($res->viewData('page')['props']['comunicazioni'])->pluck('id')->all();
    expect($ids)->toBe([$pubPrivata->id]);

    // Ordinamento per priorità decrescente: urgente -> media -> bassa (non alfabetico!)
    $resPrio = $this->actingAs($this->admin)->get(route('admin.comunicazioni.index', [
        'sort' => 'priority',
        'direction' => 'desc',
    ]))->assertOk();
    $idsPrio = collect($resPrio->viewData('page')['props']['comunicazioni'])->pluck('id')->all();
    expect($idsPrio)->toBe([$pubPrivata->id, $pubPubblica->id, $bozzaPrivata->id]);

    // Ordinamento per letture decrescente: mette in cima quella con aperture
    $lettore = User::factory()->create();
    ComunicazioneLettura::create([
        'comunicazione_id' => $pubPubblica->id,
        'user_id' => $lettore->id,
        'aperta_il' => now(),
    ]);
    $resLetture = $this->actingAs($this->admin)->get(route('admin.comunicazioni.index', [
        'sort' => 'letture',
        'direction' => 'desc',
    ]))->assertOk();
    $idsLetture = collect($resLetture->viewData('page')['props']['comunicazioni'])->pluck('id')->all();
    expect($idsLetture[0])->toBe($pubPubblica->id);
});

test('in evidenza è sempre prima nella bacheca dello studio con qualsiasi voce di Ordina, ma non cambia dashboard né condòmino', function () {
    $normaleRecente = Comunicazione::factory()->create([
        'created_by' => $this->admin->id,
        'subject' => 'Aaa recente urgente',
        'priority' => 'urgente',
        'is_approved' => true,
        'is_published' => true,
        'is_private' => false,
        'is_featured' => false,
    ]);
    $normaleRecente->condomini()->attach($this->condominio->id);
    // Pubblicata quando è stata scritta: nel portale l'ordine di serie è il giorno di uscita (1.12.0).
    $normaleRecente->forceFill(['created_at' => Carbon::parse('2026-11-30 12:00:00'), 'pubblicata_il' => Carbon::parse('2026-11-30 12:00:00')])->saveQuietly();

    $inEvidenzaVecchia = Comunicazione::factory()->create([
        'created_by' => $this->admin->id,
        'subject' => 'Zzz vecchia in evidenza',
        'priority' => 'bassa',
        'is_approved' => true,
        'is_published' => true,
        'is_private' => false,
        'is_featured' => true,
    ]);
    $inEvidenzaVecchia->condomini()->attach($this->condominio->id);
    $inEvidenzaVecchia->forceFill(['created_at' => Carbon::parse('2026-10-01 09:00:00'), 'pubblicata_il' => Carbon::parse('2026-10-01 09:00:00')])->saveQuietly();

    $inEvidenzaSeconda = Comunicazione::factory()->create([
        'created_by' => $this->admin->id,
        'subject' => 'Mmm bozza in evidenza',
        'priority' => 'media',
        'is_approved' => true,
        'is_published' => false,
        'is_private' => false,
        'is_featured' => true,
    ]);
    $inEvidenzaSeconda->condomini()->attach($this->condominio->id);
    $inEvidenzaSeconda->forceFill(['created_at' => Carbon::parse('2026-11-15 10:00:00')])->saveQuietly();

    $lettore = User::factory()->create();
    ComunicazioneLettura::create([
        'comunicazione_id' => $normaleRecente->id,
        'user_id' => $lettore->id,
        'aperta_il' => now(),
    ]);

    // Ordine predefinito nello studio: prima le due in evidenza (più recente prima), poi la normale
    $predefinito = $this->actingAs($this->admin)
        ->get(route('admin.comunicazioni.index'))
        ->assertOk();
    expect(collect($predefinito->viewData('page')['props']['comunicazioni'])->pluck('id')->all())
        ->toBe([$inEvidenzaSeconda->id, $inEvidenzaVecchia->id, $normaleRecente->id]);

    // Con ogni voce del menu «Ordina» (asc e desc), le due in evidenza precedono sempre quella normale
    foreach (array_keys(ComunicazioneIndexRequest::colonneOrdinabili()) as $colonna) {
        foreach (['asc', 'desc'] as $verso) {
            $risposta = $this->actingAs($this->admin)
                ->get(route('admin.comunicazioni.index', ['sort' => $colonna, 'direction' => $verso]))
                ->assertOk();
            $ids = collect($risposta->viewData('page')['props']['comunicazioni'])->pluck('id')->all();
            expect(array_slice($ids, 0, 2))
                ->toEqualCanonicalizing([$inEvidenzaVecchia->id, $inEvidenzaSeconda->id], "Ordine {$colonna} {$verso}")
                ->and($ids[2])->toBe($normaleRecente->id, "Ordine {$colonna} {$verso}");
        }
    }

    // Tra voci in evidenza vale l'ordine scelto nel menu
    $perTitoloAsc = $this->actingAs($this->admin)
        ->get(route('admin.comunicazioni.index', ['sort' => 'subject', 'direction' => 'asc']))
        ->assertOk();
    expect(collect($perTitoloAsc->viewData('page')['props']['comunicazioni'])->pluck('id')->all())
        ->toBe([$inEvidenzaSeconda->id, $inEvidenzaVecchia->id, $normaleRecente->id]);

    $perTitoloDesc = $this->actingAs($this->admin)
        ->get(route('admin.comunicazioni.index', ['sort' => 'subject', 'direction' => 'desc']))
        ->assertOk();
    expect(collect($perTitoloDesc->viewData('page')['props']['comunicazioni'])->pluck('id')->all())
        ->toBe([$inEvidenzaVecchia->id, $inEvidenzaSeconda->id, $normaleRecente->id]);

    // Dashboard (ramo con $limit): invariata, comanda created_at DESC (la normale più recente è prima)
    $this->actingAs($this->admin);
    $dashboard = app(ComunicazioneService::class)->getComunicazioni(limit: 5);
    expect($dashboard->pluck('id')->all())
        ->toBe([$normaleRecente->id, $inEvidenzaSeconda->id, $inEvidenzaVecchia->id]);

    // Condòmino (portale): dalla 1.13.0-beta.5 la bacheca del portale (`portale/bacheca/Bacheca`) ha le sue righe in evidenza in cima, poi per data
    // (contratto `ComunicazioneNellaBacheca`, come l'anteprima della pagina), e non ha un ordine da scegliere: `sort` e `direction` non contano.
    $residente = User::factory()->create(['email_verified_at' => now()]);
    $residente->assignRole(Role::UTENTE->value);
    $anagrafica = Anagrafica::factory()->create(['user_id' => $residente->id]);
    $anagrafica->condomini()->attach($this->condominio->id);

    $portaleDefault = $this->actingAs($residente)
        ->get(route('user.comunicazioni.index'))
        ->assertOk()
        ->viewData('page')['props']['comunicazioni'];
    expect(collect($portaleDefault['data'] ?? $portaleDefault)->pluck('id')->all())
        ->toBe([$inEvidenzaVecchia->id, $normaleRecente->id]);

    $portaleTitolo = $this->actingAs($residente)
        ->get(route('user.comunicazioni.index', ['sort' => 'subject', 'direction' => 'asc']))
        ->assertOk()
        ->viewData('page')['props']['comunicazioni'];
    expect(collect($portaleTitolo['data'] ?? $portaleTitolo)->pluck('id')->all())
        ->toBe([$inEvidenzaVecchia->id, $normaleRecente->id]);
});
