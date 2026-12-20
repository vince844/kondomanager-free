<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il caricamento del logo online (decisione 1341) visto dalla parte della sicurezza: queste immagini stanno su pagine che vede anche chi non è entrato.
 * Il funzionamento è in `LogoOnlineTest.php`; qui i rifiuti e le difese.
 *
 * - **Il tipo si legge dal contenuto**, non dal nome né dal tipo che dichiara il browser: un PNG che si chiama `.txt` passa, un testo che si chiama
 *   `.png` no, e nemmeno un SVG travestito da PNG.
 * - **Un tetto di grandezza** (2 MB) e uno di pixel (4 milioni, letto dall'intestazione prima di aprire l'immagine).
 * - **SVG, GIF e WEBP rifiutati**; ciò che passa si riscrive in PNG: quello che arriva al disco l'ha scritto il programma, e ciò che c'era dopo
 *   l'immagine (un pezzo di codice incollato in coda) non ci arriva.
 * - **Il nome del file lo decide il programma**: 40 lettere e cifre a caso, `.png`, nella cartella dell'immagine; il nome caricato non conta.
 * - **Il percorso non esce dalla sua cartella**: un percorso scritto in altro modo nelle impostazioni non si mostra e non si cancella, né al cambio
 *   né con «Togli».
 * - **Il permesso**: solo chi gestisce le impostazioni generali; chi non è entrato va all'accesso. Venti caricamenti al minuto per persona.
 * - **Lo vede anche chi non è entrato**: l'indirizzo arriva alle pagine di accesso e alla pagina iniziale.
 */

use App\Http\Controllers\Impostazioni\ImpostazioniLogoOnlineController;
use App\Models\User;
use App\Settings\GeneralSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo(Permission::firstOrCreate(['name' => \App\Enums\Permission::MANAGE_GENERAL_SETTINGS->value, 'guard_name' => 'web']));
    $this->admin = User::factory()->create();
    $this->admin->assignRole($ruolo);
    Storage::fake('public');
});

/** Un PNG pieno, di un colore solo. */
function losPng(int $larghezza = 40, int $altezza = 20): string
{
    $im = imagecreatetruecolor($larghezza, $altezza);
    imagefilledrectangle($im, 0, 0, $larghezza - 1, $altezza - 1, imagecolorallocate($im, 30, 58, 95));
    ob_start();
    imagepng($im);
    imagedestroy($im);

    return (string) ob_get_clean();
}

function losFile(string $contenuto, string $nome = 'logo.png', string $tipo = 'image/png'): UploadedFile
{
    $percorso = tempnam(sys_get_temp_dir(), 'los');
    file_put_contents($percorso, $contenuto);

    return new UploadedFile($percorso, $nome, $tipo, null, true);
}

function losSalva($test, array $campi)
{
    return $test->actingAs($test->admin)->post(route('impostazioni.generali.logo-online'), $campi);
}

/** Il percorso che scrive il caricamento: la cartella dell'immagine, 40 lettere e cifre, `.png`. */
function losPercorsoDelProgramma(string $cartella): string
{
    return '#^'.preg_quote($cartella, '#').'/[A-Za-z0-9]{40}\.png$#';
}

it('il tipo si legge dal contenuto: un PNG che si chiama «.txt» e si dichiara testo passa, e diventa un PNG', function () {
    losSalva($this, ['logo_online' => losFile(losPng(), 'il-mio-logo.txt', 'text/plain')])->assertSessionHasNoErrors();

    $percorso = app(GeneralSettings::class)->refresh()->logo_online_path;
    expect($percorso)->toMatch(losPercorsoDelProgramma('settings/logo-online'))
        ->and(substr(Storage::disk('public')->get($percorso), 0, 8))->toBe("\x89PNG\r\n\x1a\n");
});

it('un file che non è un\'immagine non passa, anche se si chiama «.png» e si dichiara PNG; e non si salva niente', function (string $contenuto, string $nome) {
    losSalva($this, ['logo_online' => losFile($contenuto, $nome, 'image/png')])->assertSessionHasErrors(['logo_online' => 'Il logo va caricato come PNG o JPG.']);

    expect(app(GeneralSettings::class)->refresh()->logo_online_path)->toBeNull()
        ->and(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'codice PHP' => ['<?php echo "ciao"; ?>', 'logo.png'],
    'una pagina HTML' => ['<!doctype html><html><body><script>alert(1)</script></body></html>', 'logo.png'],
    'un SVG travestito da PNG' => ['<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script></svg>', 'logo.png'],
    'un PDF' => ["%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF", 'icona.png'],
]);

it('il WEBP non passa, come l\'SVG e il GIF: PNG o JPG soltanto', function () {
    if (! function_exists('imagewebp')) {
        $this->markTestSkipped('GD senza WEBP su questa macchina.');
    }
    $im = imagecreatetruecolor(10, 10);
    ob_start();
    imagewebp($im);
    $webp = (string) ob_get_clean();

    losSalva($this, ['icona_online' => losFile($webp, 'icona.webp', 'image/webp')])->assertSessionHasErrors(['icona_online' => 'L\'icona va caricata come PNG o JPG.']);
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

it('il JPG passa e si riscrive in PNG', function () {
    $im = imagecreatetruecolor(30, 30);
    ob_start();
    imagejpeg($im);
    $jpg = (string) ob_get_clean();

    losSalva($this, ['icona_online' => losFile($jpg, 'icona.jpg', 'image/jpeg')])->assertSessionHasNoErrors();
    $percorso = app(GeneralSettings::class)->refresh()->icona_online_path;
    expect($percorso)->toMatch(losPercorsoDelProgramma('settings/icona-online'))
        ->and(substr(Storage::disk('public')->get($percorso), 0, 8))->toBe("\x89PNG\r\n\x1a\n");
});

it('più di 2 MB non passa, anche se è un PNG vero: la frase dice il tetto', function () {
    // Un PNG piccolo con 2,1 MB di zeri in coda: resta un'immagine che si legge, ma il file pesa più del tetto. Il tetto si misura sul file arrivato:
    // la rotta è fra quelle che `TogliIDatiDelleFoto` lascia com'è, perché la riscrive lei.
    $grosso = losPng().str_repeat("\0", (int) (2.1 * 1024 * 1024));

    losSalva($this, ['logo_online' => losFile($grosso)])->assertSessionHasErrors(['logo_online' => 'Il logo può essere grande al massimo 2 MB.']);
    expect(app(GeneralSettings::class)->refresh()->logo_online_path)->toBeNull()
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

it('ciò che c\'è in coda all\'immagine non arriva al disco: il file salvato è un PNG riscritto dal programma', function () {
    $conCoda = losPng().'<?php system($_GET["c"]); ?><script>alert(1)</script>';

    losSalva($this, ['logo_online' => losFile($conCoda)])->assertSessionHasNoErrors();
    $salvato = Storage::disk('public')->get(app(GeneralSettings::class)->refresh()->logo_online_path);
    expect($salvato)->not->toContain('<?php')
        ->and($salvato)->not->toContain('<script>')
        ->and(imagecreatefromstring($salvato))->not->toBeFalse();
});

it('il nome del file lo decide il programma: il nome caricato, anche con «..» e un\'estensione doppia, non conta', function () {
    losSalva($this, ['logo_online' => losFile(losPng(), '../../../public/index.php.png')])->assertSessionHasNoErrors();

    $percorso = app(GeneralSettings::class)->refresh()->logo_online_path;
    expect($percorso)->toMatch(losPercorsoDelProgramma('settings/logo-online'))
        ->and($percorso)->not->toContain('index')
        ->and(Storage::disk('public')->allFiles())->toBe([$percorso]);
});

it('un percorso nelle impostazioni che esce dalla cartella non si mostra, non si cancella al cambio e non si cancella con «Togli»', function (string $percorso) {
    // Un file che non è del logo, sul disco dei file pubblici: niente del logo deve poterlo toccare.
    Storage::disk('public')->put($percorso, 'non è del logo');
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->logo_online_path = $percorso;
    $impostazioni->icona_online_path = $percorso;
    $impostazioni->save();

    auth()->logout();
    $this->get(route('login'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('logo_online.logo', null)->where('logo_online.icona', null));

    // Un logo nuovo prende il posto dell'impostazione, ma il file di prima resta dov'è.
    losSalva($this, ['logo_online' => losFile(losPng())])->assertSessionHasNoErrors();
    expect(Storage::disk('public')->exists($percorso))->toBeTrue()
        ->and(app(GeneralSettings::class)->refresh()->logo_online_path)->toMatch(losPercorsoDelProgramma('settings/logo-online'));

    // «Togli» svuota l'impostazione, e il file resta.
    losSalva($this, ['togli' => 'icona_online'])->assertSessionHasNoErrors();
    expect(app(GeneralSettings::class)->refresh()->icona_online_path)->toBeNull()
        ->and(Storage::disk('public')->exists($percorso))->toBeTrue();
})->with([
    'un documento in un\'altra cartella' => ['documenti/'.str_repeat('a', 40).'.png'],
    'il logo delle stampe' => ['settings/logo/delle-stampe.png'],
    'un nome scelto da fuori nella cartella giusta' => ['settings/logo-online/scelto.png'],
    'una cartella sotto quella giusta' => ['settings/logo-online/sotto/'.str_repeat('b', 40).'.png'],
]);

it('il controllo del percorso: solo la cartella della sua immagine, 40 lettere e cifre, «.png»', function (?string $percorso, bool $buono) {
    expect(ImpostazioniLogoOnlineController::percorsoNellaCartella($percorso, 'settings/logo-online'))->toBe($buono ? $percorso : null);
})->with([
    'quello del programma' => ['settings/logo-online/'.str_repeat('Ab1', 13).'x.png', true],
    'vuoto' => ['', false],
    'null' => [null, false],
    'con «..»' => ['settings/logo-online/../../.env', false],
    'con «..» e il nome giusto' => ['settings/logo-online/../'.str_repeat('a', 40).'.png', false],
    'assoluto' => ['/settings/logo-online/'.str_repeat('a', 40).'.png', false],
    'la cartella dell\'icona' => ['settings/icona-online/'.str_repeat('a', 40).'.png', false],
    'un\'altra estensione' => ['settings/logo-online/'.str_repeat('a', 40).'.php', false],
    'un a capo in fondo' => ['settings/logo-online/'.str_repeat('a', 40).".png\n.php", false],
    '39 lettere' => ['settings/logo-online/'.str_repeat('a', 39).'.png', false],
]);

it('«togli» accetta solo i due nomi; un altro valore si rifiuta e non tocca niente', function () {
    losSalva($this, ['logo_online' => losFile(losPng())])->assertSessionHasNoErrors();
    $percorso = app(GeneralSettings::class)->refresh()->logo_online_path;

    losSalva($this, ['togli' => 'logo_stampe_path'])->assertSessionHasErrors('togli');
    expect(app(GeneralSettings::class)->refresh()->logo_online_path)->toBe($percorso)
        ->and(Storage::disk('public')->exists($percorso))->toBeTrue();
});

it('chi ha soltanto un permesso diverso ha il 403; chi non è entrato va all\'accesso; in tutti e due i casi non si salva niente', function () {
    $condomini = User::factory()->create();
    $condomini->givePermissionTo(Permission::firstOrCreate(['name' => \App\Enums\Permission::VIEW_CONDOMINI->value, 'guard_name' => 'web']));
    $this->actingAs($condomini)->post(route('impostazioni.generali.logo-online'), ['logo_online' => losFile(losPng())])->assertForbidden();

    auth()->logout();
    $this->post(route('impostazioni.generali.logo-online'), ['logo_online' => losFile(losPng())])->assertRedirect(route('login'));

    expect(app(GeneralSettings::class)->refresh()->logo_online_path)->toBeNull()
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

it('venti caricamenti al minuto per persona: il ventunesimo ha il 429', function () {
    for ($i = 0; $i < 20; $i++) {
        losSalva($this, ['togli' => 'logo_online'])->assertSessionHasNoErrors();
    }
    losSalva($this, ['togli' => 'logo_online'])->assertStatus(429);

    // Un minuto dopo si ricomincia.
    $this->travel(61)->seconds();
    losSalva($this, ['togli' => 'logo_online'])->assertSessionHasNoErrors();
});

it('chi non è entrato vede il logo sopra le pagine di accesso e l\'icona nella pagina iniziale', function () {
    losSalva($this, ['logo_online' => losFile(losPng(400, 100)), 'icona_online' => losFile(losPng(64, 64))])->assertSessionHasNoErrors();
    $impostazioni = app(GeneralSettings::class)->refresh();
    $logo = Storage::disk('public')->url($impostazioni->logo_online_path);
    $icona = Storage::disk('public')->url($impostazioni->icona_online_path);

    auth()->logout();
    foreach (['login', 'password.request'] as $rotta) {
        $this->get(route($rotta))->assertOk()->assertInertia(fn (Assert $p) => $p->where('logo_online.logo', $logo)->where('logo_online.icona', $icona));
    }
    $this->get('/')->assertOk()->assertInertia(fn (Assert $p) => $p->where('studio.logo_url', $icona));
});
