<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il logo online (decisione 1341, Coda 1072), nella card «Il logo online» di Impostazioni › Generali.
 *
 * - Il «Logo» va sopra le pagine di accesso, l'«Icona» nel menu e nella testa della pagina iniziale: le pagine li ricevono come `logo_online`, anche chi
 *   non è entrato. Senza, sono null e le pagine mostrano il «Km».
 * - Sono separati dal logo delle stampe: caricarne uno non tocca l'altro, e la pagina iniziale usa l'icona, non il logo delle stampe.
 * - Si riscrivono in PNG: il logo con il lato lungo al massimo 800 pixel, l'icona 256.
 * - Uno nuovo prende il posto del vecchio, che si cancella; «Togli» svuota l'impostazione e cancella il file.
 * - PNG o JPG: l'SVG e il GIF non passano, un'immagine di più di 4 milioni di pixel si rifiuta prima di aprirla. Chi non gestisce le impostazioni ha
 *   il 403. In tutti questi casi non si salva niente.
 */

use App\Models\User;
use App\Settings\GeneralSettings;
use App\Settings\PrintSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo(Permission::firstOrCreate(['name' => \App\Enums\Permission::MANAGE_GENERAL_SETTINGS->value, 'guard_name' => 'web']));
    $this->admin = User::factory()->create();
    $this->admin->assignRole($ruolo);
    Storage::fake('public');
});

/** Un PNG pieno, di un colore solo. */
function loPng(int $larghezza, int $altezza): string
{
    $im = imagecreatetruecolor($larghezza, $altezza);
    imagefilledrectangle($im, 0, 0, $larghezza - 1, $altezza - 1, imagecolorallocate($im, 30, 58, 95));
    ob_start();
    imagepng($im);
    imagedestroy($im);

    return (string) ob_get_clean();
}

function loFile(string $contenuto, string $nome = 'logo.png', string $tipo = 'image/png'): UploadedFile
{
    $percorso = tempnam(sys_get_temp_dir(), 'lo');
    file_put_contents($percorso, $contenuto);

    return new UploadedFile($percorso, $nome, $tipo, null, true);
}

function loSalva($test, array $campi)
{
    return $test->actingAs($test->admin)->post(route('impostazioni.generali.logo-online'), $campi);
}

it('di serie non c\'è niente: le pagine ricevono il logo e l\'icona null, anche chi non è entrato', function () {
    $this->get(route('login'))->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('logo_online.logo', null)->where('logo_online.icona', null));
    $this->actingAs($this->admin)->get(route('impostazioni.generali'))->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('logo_online_url', null)->where('icona_online_url', null)->has('limite_logo_online'));
});

it('il logo si riscrive in PNG con il lato lungo a 800 pixel, e arriva sopra le pagine di accesso, anche a chi non è entrato', function () {
    loSalva($this, ['logo_online' => loFile(loPng(2000, 1000))])->assertSessionHasNoErrors()
        ->assertSessionHas('message', fn ($m) => ($m['message'] ?? null) === 'Logo salvato.');

    $percorso = app(GeneralSettings::class)->refresh()->logo_online_path;
    expect($percorso)->toStartWith('settings/logo-online/')->toEndWith('.png');
    $im = imagecreatefromstring(Storage::disk('public')->get($percorso));
    expect([imagesx($im), imagesy($im)])->toBe([800, 400]);

    auth()->logout();
    $this->get(route('login'))->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('logo_online.logo', fn ($url) => str_contains((string) $url, $percorso))
        ->where('logo_online.icona', null));
});

it('l\'icona si riscrive con il lato lungo a 256 pixel; la pagina iniziale usa l\'icona, non il logo delle stampe', function () {
    $stampe = app(PrintSettings::class);
    $stampe->studio_nome = 'Studio Bianchi';
    $stampe->logo_stampe_path = 'settings/logo/delle-stampe.png';
    $stampe->save();
    Storage::disk('public')->put('settings/logo/delle-stampe.png', loPng(10, 10));

    // Senza l'icona la pagina iniziale non prende il logo delle stampe: ha le iniziali.
    $this->get('/')->assertOk()->assertInertia(fn (Assert $p) => $p->where('studio.logo_url', null));

    loSalva($this, ['icona_online' => loFile(loPng(1000, 1000))])->assertSessionHasNoErrors();
    $percorso = app(GeneralSettings::class)->refresh()->icona_online_path;
    expect($percorso)->toStartWith('settings/icona-online/');
    $im = imagecreatefromstring(Storage::disk('public')->get($percorso));
    expect([imagesx($im), imagesy($im)])->toBe([256, 256]);

    auth()->logout();
    $this->get('/')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('studio.logo_url', fn ($url) => str_contains((string) $url, $percorso))
        ->where('logo_online.icona', fn ($url) => str_contains((string) $url, $percorso)));
});

it('il logo online e quello delle stampe sono separati: caricarne uno non tocca l\'altro', function () {
    $stampe = app(PrintSettings::class);
    $stampe->logo_stampe_path = 'settings/logo/delle-stampe.png';
    $stampe->save();

    loSalva($this, ['logo_online' => loFile(loPng(300, 100)), 'icona_online' => loFile(loPng(64, 64))])->assertSessionHasNoErrors();

    $generali = app(GeneralSettings::class)->refresh();
    expect(app(PrintSettings::class)->refresh()->logo_stampe_path)->toBe('settings/logo/delle-stampe.png')
        ->and($generali->logo_online_path)->not->toBeNull()
        ->and($generali->icona_online_path)->not->toBeNull()
        ->and($generali->logo_online_path)->not->toBe($generali->icona_online_path);
});

it('un logo nuovo prende il posto del vecchio, che si cancella; «Togli» svuota l\'impostazione, cancella il file e lascia l\'altra immagine', function () {
    loSalva($this, ['logo_online' => loFile(loPng(600, 300)), 'icona_online' => loFile(loPng(64, 64))])->assertSessionHasNoErrors();
    $vecchio = app(GeneralSettings::class)->refresh()->logo_online_path;
    $icona = app(GeneralSettings::class)->icona_online_path;

    loSalva($this, ['logo_online' => loFile(loPng(400, 200))])->assertSessionHasNoErrors();
    $nuovo = app(GeneralSettings::class)->refresh()->logo_online_path;
    expect($nuovo)->not->toBe($vecchio)
        ->and(Storage::disk('public')->exists($vecchio))->toBeFalse()
        ->and(Storage::disk('public')->exists($nuovo))->toBeTrue()
        ->and(app(GeneralSettings::class)->icona_online_path)->toBe($icona);

    loSalva($this, ['togli' => 'logo_online'])->assertSessionHasNoErrors()
        ->assertSessionHas('message', fn ($m) => ($m['message'] ?? null) === 'Logo tolto: torna quello di KondoManager.');
    expect(app(GeneralSettings::class)->refresh()->logo_online_path)->toBeNull()
        ->and(Storage::disk('public')->exists($nuovo))->toBeFalse()
        ->and(app(GeneralSettings::class)->icona_online_path)->toBe($icona)
        ->and(Storage::disk('public')->exists($icona))->toBeTrue();

    loSalva($this, ['togli' => 'icona_online'])->assertSessionHasNoErrors();
    expect(app(GeneralSettings::class)->refresh()->icona_online_path)->toBeNull()
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

it('PNG o JPG soltanto: l\'SVG e il GIF non passano, né come logo né come icona, e non si salva niente', function (string $campo, string $contenuto, string $nome, string $tipo, string $frase) {
    loSalva($this, [$campo => loFile($contenuto, $nome, $tipo)])->assertSessionHasErrors([$campo => $frase]);
    expect(app(GeneralSettings::class)->refresh()->{$campo.'_path'})->toBeNull()
        ->and(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'un SVG come logo' => ['logo_online', '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script></svg>', 'logo.svg', 'image/svg+xml', 'Il logo va caricato come PNG o JPG.'],
    'un SVG come icona' => ['icona_online', '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>', 'icona.svg', 'image/svg+xml', 'L\'icona va caricata come PNG o JPG.'],
    'un GIF come logo' => ['logo_online', base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'), 'logo.gif', 'image/gif', 'Il logo va caricato come PNG o JPG.'],
]);

it('un\'immagine di più di 4 milioni di pixel si rifiuta prima di aprirla', function () {
    // Solo l'intestazione di un PNG di 3.000 × 2.000: la misura si legge, i pixel non ci sono.
    $ihdr = pack('NNCCCCC', 3000, 2000, 8, 2, 0, 0, 0);
    $pezzo = fn (string $tipo, string $dati) => pack('N', strlen($dati)).$tipo.$dati.pack('N', crc32($tipo.$dati));
    $png = "\x89PNG\r\n\x1a\n".$pezzo('IHDR', $ihdr).$pezzo('IDAT', gzcompress("\x00\x00\x00\x00")).$pezzo('IEND', '');

    loSalva($this, ['logo_online' => loFile($png)])->assertSessionHasErrors('logo_online');
    expect(app(GeneralSettings::class)->refresh()->logo_online_path)->toBeNull();
});

it('chi non gestisce le impostazioni ha il 403, e non si salva niente', function () {
    $altro = User::factory()->create();
    $this->actingAs($altro)->post(route('impostazioni.generali.logo-online'), ['logo_online' => loFile(loPng(100, 100))])->assertForbidden();
    $this->actingAs($altro)->post(route('impostazioni.generali.logo-online'), ['togli' => 'logo_online'])->assertForbidden();
    expect(app(GeneralSettings::class)->refresh()->logo_online_path)->toBeNull()
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});
