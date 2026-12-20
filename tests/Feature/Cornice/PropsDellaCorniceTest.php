<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/*
 * Le tre prop condivise che la cornice nuova legge (menu in alto, barra di lato, pagine di accesso):
 *
 * - `studio_nome`: il nome dello studio delle impostazioni di stampa, in cima alla barra; solo a chi ha fatto l'accesso, null se non è scritto.
 * - `logo_online`: gli indirizzi del logo e dell'icona online delle impostazioni generali (decisione 1341), a tutti, anche a chi non è entrato,
 *   perché il logo sta sopra le pagine di accesso; ognuno null se non c'è, e le pagine mostrano il «Km».
 * - `commenti_in_attesa`: il numero accanto a «Commenti», quello della linguetta «In attesa» dei tipi che chi guarda modera, nel suo perimetro.
 */

use App\Models\Commento;
use App\Models\User;
use App\Settings\GeneralSettings;
use App\Settings\PrintSettings;
use Illuminate\Support\Facades\Storage;

require_once __DIR__ . '/../CommentiPagina/CommentiPaginaScenario.php';

beforeEach(function () {
    ccmPrepara($this);
    $this->withoutVite();
});

/** Le prop condivise di una pagina, come array: la dashboard del pannello per lo studio, quella del portale per il condòmino, il login per l'ospite. */
function pdcProps($test, ?User $user, string $rotta): array
{
    $risposta = $user ? $test->actingAs($user)->get(route($rotta)) : $test->get(route($rotta));
    $risposta->assertOk();

    return json_decode(json_encode($risposta->viewData('page')['props']), true);
}

function pdcNomeDelloStudio(?string $nome): void
{
    $impostazioni = app(PrintSettings::class);
    $impostazioni->studio_nome = $nome;
    $impostazioni->save();
}

test('il nome dello studio arriva a chi ha fatto l\'accesso, senza gli spazi ai lati; all\'ospite no', function () {
    pdcNomeDelloStudio('  Studio Bianchi & Figli  ');

    expect(pdcProps($this, $this->admin, 'admin.dashboard')['studio_nome'])->toBe('Studio Bianchi & Figli')
        ->and(pdcProps($this, $this->collaboratrice, 'admin.dashboard')['studio_nome'])->toBe('Studio Bianchi & Figli')
        ->and(pdcProps($this, $this->mario, 'user.dashboard')['studio_nome'])->toBe('Studio Bianchi & Figli');

    $this->post(route('logout'));
    $ospite = pdcProps($this, null, 'login');
    expect($ospite)->toHaveKey('studio_nome')
        ->and($ospite['studio_nome'])->toBeNull();
});

test('senza il nome dello studio, o con soli spazi, la prop è null: la barra mostra il nome del programma', function (?string $nome) {
    pdcNomeDelloStudio($nome);

    $props = pdcProps($this, $this->admin, 'admin.dashboard');
    expect($props)->toHaveKey('studio_nome')
        ->and($props['studio_nome'])->toBeNull()
        ->and($props['name'])->toBe(config('app.name'));
})->with([
    'mai scritto' => [null],
    'vuoto' => [''],
    'soli spazi' => ['   '],
]);

test('senza logo né icona caricati il logo online è null per tutti: le pagine di accesso e il menu mostrano il «Km»', function () {
    $vuoto = ['logo' => null, 'icona' => null];
    expect(pdcProps($this, $this->admin, 'admin.dashboard'))->toHaveKey('logo_online')
        ->and(pdcProps($this, $this->admin, 'admin.dashboard')['logo_online'])->toBe($vuoto)
        ->and(pdcProps($this, $this->mario, 'user.dashboard')['logo_online'])->toBe($vuoto);

    $this->post(route('logout'));
    $ospite = pdcProps($this, null, 'login');
    expect($ospite)->toHaveKey('logo_online')
        ->and($ospite['logo_online'])->toBe($vuoto);
});

test('con il logo e l\'icona caricati arrivano i loro indirizzi a tutti, anche a chi non è entrato; un percorso fuori dalla sua cartella no', function () {
    Storage::fake('public');
    $logo = 'settings/logo-online/'.str_repeat('a', 40).'.png';
    $icona = 'settings/icona-online/'.str_repeat('b', 40).'.png';
    Storage::disk('public')->put($logo, 'png');
    Storage::disk('public')->put($icona, 'png');
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->logo_online_path = $logo;
    $impostazioni->icona_online_path = $icona;
    $impostazioni->save();

    $atteso = ['logo' => Storage::disk('public')->url($logo), 'icona' => Storage::disk('public')->url($icona)];
    expect(pdcProps($this, $this->admin, 'admin.dashboard')['logo_online'])->toBe($atteso)
        ->and(pdcProps($this, $this->mario, 'user.dashboard')['logo_online'])->toBe($atteso);

    $this->post(route('logout'));
    expect(pdcProps($this, null, 'login')['logo_online'])->toBe($atteso);

    // Un percorso che non ha scritto il caricamento (un'altra cartella, `..`) non diventa un indirizzo.
    $impostazioni->logo_online_path = 'settings/logo-online/../../.env';
    $impostazioni->icona_online_path = 'documenti/'.str_repeat('c', 40).'.png';
    $impostazioni->save();
    expect(pdcProps($this, null, 'login')['logo_online'])->toBe(['logo' => null, 'icona' => null]);
});

test('il numero accanto a «Commenti» è quello della linguetta «In attesa» di chi modera tutti e due i tipi', function () {
    $sc = cpScenario($this);

    $inAttesa = cpIds($this, $this->admin, ['stato' => 'in_attesa', 'per_page' => 100]);
    expect($inAttesa)->toHaveCount(4)
        ->and(pdcProps($this, $this->admin, 'admin.dashboard')['commenti_in_attesa'])->toBe(4);

    // Approvato uno, il numero scende; uno eliminato non conta.
    $this->actingAs($this->admin)->post(route('admin.commenti.approva', Commento::findOrFail($sc['id']['s_att'])))->assertSessionHasNoErrors();
    expect(pdcProps($this, $this->admin, 'admin.dashboard')['commenti_in_attesa'])->toBe(3);

    Commento::query()->whereKey($sc['id']['c_bor_att'])->delete();
    expect(pdcProps($this, $this->admin, 'admin.dashboard')['commenti_in_attesa'])->toBe(2);
});

test('chi non modera ha zero, anche con un suo commento in attesa: approvarlo non tocca a lui', function () {
    $sc = cpScenario($this);
    ccmCommentoSalvato($sc['c'], $this->collaboratrice->fresh(), 'Il mio, ancora in attesa', $this->aurora, null, 'in_attesa');

    expect(cpIds($this, $this->collaboratrice->fresh(), ['stato' => 'in_attesa', 'per_page' => 100]))->toHaveCount(1)
        ->and(pdcProps($this, $this->collaboratrice->fresh(), 'admin.dashboard')['commenti_in_attesa'])->toBe(0);
});

test('chi modera un tipo solo conta solo quello, e solo nel suo perimetro', function () {
    cpScenario($this);

    // Modera i commenti delle segnalazioni e vede tutte le segnalazioni: il commento in attesa della segnalazione, non i tre delle comunicazioni.
    $segnalazioni = cpStudioConRuolo('Nino', [
        'Accesso pannello amministratore', 'Visualizza segnalazioni', CCM_PERMESSI_SEGNALAZIONI['visualizza'], CCM_PERMESSI_SEGNALAZIONI['approva'],
        CCM_PERMESSI['visualizza'],
    ]);
    expect(pdcProps($this, $segnalazioni->fresh(), 'admin.dashboard')['commenti_in_attesa'])->toBe(1);

    // Modera i commenti delle comunicazioni: i tre delle comunicazioni (due nella discussione dei palazzi, uno in quella a persone).
    $comunicazioni = cpStudioConRuolo('Olga', [
        'Accesso pannello amministratore', 'Visualizza comunicazioni', CCM_PERMESSI['visualizza'], CCM_PERMESSI['approva'],
    ]);
    expect(pdcProps($this, $comunicazioni->fresh(), 'admin.dashboard')['commenti_in_attesa'])->toBe(3);

    // Modera i commenti delle segnalazioni ma vede solo le segnalazioni sue: quella del condòmino non è nel suo perimetro.
    $soloLeSue = cpStudioConRuolo('Piero', [
        'Accesso pannello amministratore', 'Visualizza proprie segnalazioni', CCM_PERMESSI_SEGNALAZIONI['visualizza'], CCM_PERMESSI_SEGNALAZIONI['approva'],
    ]);
    expect(pdcProps($this, $soloLeSue->fresh(), 'admin.dashboard')['commenti_in_attesa'])->toBe(0);
});

test('il condòmino e l\'ospite non ricevono il numero: zero, anche con un commento loro in attesa', function () {
    $sc = cpScenario($this);
    expect(Commento::query()->whereKey($sc['id']['s_att'])->value('user_id'))->toBe($this->mario->id);

    expect(pdcProps($this, $this->mario, 'user.dashboard')['commenti_in_attesa'])->toBe(0);

    $this->post(route('logout'));
    expect(pdcProps($this, null, 'login')['commenti_in_attesa'])->toBe(0);
});
