<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La domanda del wizard «Dove installi KondoManager?», sotto l'indirizzo, e l'ultima pagina.
 *
 * - Arriva già scelta secondo l'indirizzo (`RilevatoreDelLocale::dove()`), con la ragione scritta; la scelta di chi installa vince sul rilevatore, anche se
 *   l'indirizzo cambia dopo, e si conserva nel progresso del wizard.
 * - Il passo la manda con gli altri dati; dopo i seeder diventa i due interruttori: «su questo computer» spegne il portale e accende il pianificatore
 *   interno, «su un server» lascia i valori di serie. Senza una risposta non cambia niente.
 * - L'ultima pagina ha la quarta scheda «Su questo computer» (aperta per chi ha risposto così), e la scheda cPanel ha le due righe come Plesk.
 */

use App\Livewire\Installer\FixedEnvironmentSettings;
use App\Livewire\Installer\InstallerWizard;
use App\Settings\GeneralSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->cartella = storage_path('framework/testing/dove-installi-'.uniqid());
    File::makeDirectory($this->cartella, 0755, true);
    config([
        'installer.options.progress_file' => $this->cartella.'/progress.json',
        'installer.requirements.environment.database' => false,
    ]);
});

afterEach(function () {
    File::deleteDirectory($this->cartella);
});

function wdiScriviDoveInstalli(?string $dove): void
{
    $wizard = app(InstallerWizard::class);
    $metodo = new ReflectionMethod($wizard, 'scriviDoveInstalli');
    $metodo->setAccessible(true);
    $metodo->invoke($wizard, $dove);
    app()->forgetInstance(GeneralSettings::class);
}

it('con «kondomanager.test» la risposta arriva su «su questo computer», con la ragione', function () {
    Livewire::test(FixedEnvironmentSettings::class)
        ->set('appUrl', 'http://kondomanager.test')
        ->assertSet('doveInstalli', 'questo_computer')
        ->assertSee('Dove installi KondoManager?')
        ->assertSee('Su questo computer, senza accessi da fuori')
        ->assertSee('Su un server raggiungibile da internet')
        ->assertSee('La prima è già scelta perché «kondomanager.test» è un indirizzo di questo computer.');
});

it('con un indirizzo pubblico la risposta arriva su «su un server»; senza indirizzo non c\'è una risposta e il passo la chiede', function () {
    Livewire::test(FixedEnvironmentSettings::class)
        ->set('appUrl', 'https://studio-bianchi.it')
        ->assertSet('doveInstalli', 'server')
        ->assertSee('La seconda è già scelta perché «studio-bianchi.it» è un indirizzo che si raggiunge da internet.');

    Livewire::test(FixedEnvironmentSettings::class)
        ->set('appName', 'Studio Bianchi')
        ->assertSet('doveInstalli', '')
        ->dispatch('completeStep')
        ->assertHasErrors(['appUrl', 'doveInstalli']);
});

it('la scelta di chi installa vince sul rilevatore, anche se l\'indirizzo cambia dopo, e la ragione sparisce', function () {
    Livewire::test(FixedEnvironmentSettings::class)
        ->set('appUrl', 'http://kondomanager.test')
        ->set('doveInstalli', 'server')
        ->set('appUrl', 'http://localhost:8000')
        ->assertSet('doveInstalli', 'server')
        ->assertDontSee('è già scelta perché');
});

it('il passo manda la risposta con gli altri dati, e rientrando nel wizard la ritrova scelta', function () {
    Livewire::test(FixedEnvironmentSettings::class)
        ->set('appName', 'Studio Bianchi')
        ->set('appUrl', 'http://kondomanager.test')
        ->set('appLocale', 'it')
        ->dispatch('completeStep')
        ->assertHasNoErrors()
        ->assertDispatched('wizard.stepCompleted', fn (string $nome, array $parametri) => ($parametri[0]['data']['dove_installi'] ?? null) === 'questo_computer');

    File::put(config('installer.options.progress_file'), json_encode(['data' => ['environment' => [
        'app_name' => 'Studio Bianchi', 'app_url' => 'http://kondomanager.test', 'app_locale' => 'it', 'dove_installi' => 'server',
    ]]]));

    Livewire::test(FixedEnvironmentSettings::class)
        ->assertSet('doveInstalli', 'server')
        ->assertSet('doveScelto', true)
        ->assertDontSee('è già scelta perché');
});

it('«su questo computer» spegne il portale e accende il pianificatore interno; «su un server» lascia i valori di serie; senza risposta niente cambia', function () {
    wdiScriviDoveInstalli('questo_computer');
    expect(app(GeneralSettings::class)->portale_condomini)->toBeFalse()
        ->and(app(GeneralSettings::class)->pianificatore_interno)->toBeTrue();

    wdiScriviDoveInstalli('server');
    expect(app(GeneralSettings::class)->portale_condomini)->toBeTrue()
        ->and(app(GeneralSettings::class)->pianificatore_interno)->toBeFalse();

    $impostazioni = app(GeneralSettings::class);
    $impostazioni->portale_condomini = false;
    $impostazioni->save();
    wdiScriviDoveInstalli(null);
    wdiScriviDoveInstalli('altro');
    expect(app(GeneralSettings::class)->portale_condomini)->toBeFalse();
});

it('la risposta si scrive dopo i seeder, quando la tabella delle impostazioni c\'è', function () {
    $sorgente = File::get(app_path('Livewire/Installer/InstallerWizard.php'));
    $inizio = strpos($sorgente, 'private function runEnvironmentSetup');
    $passo = substr($sorgente, $inizio, strpos($sorgente, 'private function runMailSetup') - $inizio);

    expect(strpos($passo, '$prepara->seed();'))->toBeInt()
        ->and(strpos($passo, "\$this->scriviDoveInstalli(\$data['dove_installi'] ?? null);"))->toBeGreaterThan(strpos($passo, '$prepara->seed();'));
});

it('l\'ultima pagina ha la scheda «Su questo computer», aperta per chi ha risposto così, e cPanel ha le due righe', function () {
    $locale = view('installer.finish', ['settings' => ['environment' => ['data' => ['dove_installi' => 'questo_computer']]]])->render();
    $server = view('installer.finish', ['settings' => ['environment' => ['data' => ['dove_installi' => 'server']]]])->render();

    expect($locale)->toContain("tab: 'locale'")
        ->toContain('Su questo computer')
        ->toContain('Non devi fare niente')
        ->toContain('Il pianificatore gira mentre usi il programma. Il controllo degli aggiornamenti e i promemoria saltati a computer spento partono alla prima pagina del pannello che apri.')
        ->toContain('le email in attesa da più di 3 giorni non partono da sole: le decidi in «Da fare»')
        ->and($server)->toContain("tab: 'webhook'")
        ->and(substr_count($server, 'data-scheda='))->toBe(4)
        ->and($server)->toContain('public_html/artisan schedule:run')
        ->toContain('/usr/local/bin/php /home/tuosito/public_html/artisan queue:work --stop-when-empty --max-time=55 --tries=3')
        ->toContain('Riga 2 — Lavori in attesa')
        ->toContain('Con la stessa chiamata partono anche i lavori in attesa');
});
