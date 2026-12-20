<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Scarica ZIP» in blocco (`ZipDeiDocumenti`, per l'archivio, la persona e il fornitore) tiene in memoria un documento alla volta, non la somma.
 *
 * Prima ogni file si leggeva intero (`leggi`) e restava in memoria fino alla chiusura dello ZIP (`addFromString`): sei PDF da 16 MB facevano
 * crescere la richiesta di 112 MB, e con il limite di PHP di 128 MB la richiesta finiva in «Allowed memory size exhausted». Ora ogni file
 * passa dal disco a un file temporaneo a pezzi e lo ZIP lo legge da lì (`addFile`), come `ArchivioAPezzi` e lo ZIP degli allegati.
 *
 * - la memoria: sei file da 16 MB, la crescita resta sotto i 32 MB (prima 112 MB);
 * - i nomi nello ZIP sono quelli di prima: il nome dello scaricamento, e «nome (2).pdf» per il secondo uguale;
 * - i file temporanei si tolgono dopo la chiusura, e anche quando il disco si ferma a metà; con loro, dopo un errore, lo ZIP.
 *
 * Che cosa non copre: S3 (lo stesso `readStream`, lo prova `DocumentiSuS3Test` per lo scaricamento singolo) e i dischi pieni.
 */

use App\Enums\Role;
use App\Models\CategoriaDocumento;
use App\Models\Documento;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Storage::fake('local');
    $this->user = User::factory()->create(['email_verified_at' => now()]);
    $this->user->assignRole(Role::AMMINISTRATORE->value);
    $this->user = $this->user->fresh();
    $this->verbali = CategoriaDocumento::create(['name' => 'Verbali', 'description' => 'Assemblee']);
});

afterEach(function () {
    // I file grandi della prova non restano sul disco finto.
    Storage::disk('local')->deleteDirectory('documenti');
});

function zudDocumento($test, string $nome, string $path, int $byte): Documento
{
    $d = Documento::create(['name' => $nome, 'description' => 'x', 'path' => $path, 'mime_type' => 'application/pdf', 'file_size' => $byte,
        'created_by' => $test->user->id, 'is_published' => true, 'is_approved' => true]);
    $d->categorie()->attach($test->verbali->id);

    return $d;
}

/** I file temporanei dello ZIP e dei suoi pezzi, nella cartella temporanea. */
function zudTemporanei(): array
{
    $pezzi = glob(sys_get_temp_dir() . '/documenti_pezzo_*') ?: [];
    $zip = glob(sys_get_temp_dir() . '/documenti_zip_*') ?: [];

    return ['pezzi' => count($pezzi), 'zip' => count($zip)];
}

test('sei file da 16 MB: la memoria cresce meno di 32 MB, e lo ZIP ha tutti i file, interi, con i nomi di prima', function () {
    $mb = 16;
    $nomi = ['Verbale', 'Verbale', 'Bilancio 2026', 'bilancio 2026', 'Avviso: ascensore', 'Foto/cancello'];
    $ids = [];
    foreach ($nomi as $i => $nome) {
        $path = "documenti/grande{$i}.pdf";
        Storage::disk('local')->put($path, str_repeat(chr(65 + $i), $mb * 1048576));
        $ids[] = zudDocumento($this, $nome, $path, $mb * 1048576)->id;
    }
    $temporaneiPrima = zudTemporanei();
    gc_collect_cycles();
    $prima = memory_get_usage();
    memory_reset_peak_usage();

    $r = $this->actingAs($this->user)->get(route('admin.documenti.zip-in-blocco', ['ids' => $ids]));
    $crescita = memory_get_peak_usage() - $prima;
    $temporaneiDopo = zudTemporanei();

    expect($r->getStatusCode())->toBe(200)
        ->and($crescita)->toBeLessThan(32 * 1048576);

    $file = $r->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive;
    expect($zip->open($file))->toBeTrue();
    $dentro = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $voce = $zip->statIndex($i);
        $dentro[$voce['name']] = $voce['size'];
    }
    $primo = $zip->getFromName('Verbale.pdf');
    $zip->close();
    @unlink($file);

    expect($dentro)->toBe([
        'Verbale.pdf' => $mb * 1048576,
        'Verbale (2).pdf' => $mb * 1048576,
        'Bilancio 2026.pdf' => $mb * 1048576,
        'bilancio 2026 (2).pdf' => $mb * 1048576,
        'Avviso- ascensore.pdf' => $mb * 1048576,
        'Foto-cancello.pdf' => $mb * 1048576,
    ])
        ->and($primo)->toBe(str_repeat('A', $mb * 1048576))
        // I pezzi si tolgono dopo la chiusura; lo ZIP resta, e lo toglie l'invio al browser.
        ->and($temporaneiDopo)->toBe(['pezzi' => $temporaneiPrima['pezzi'], 'zip' => $temporaneiPrima['zip'] + 1]);
});

test('il disco si ferma al terzo file: la richiesta fallisce, e non resta nessun file temporaneo, né i pezzi né lo ZIP', function () {
    $ids = [];
    foreach (['Uno', 'Due', 'Tre', 'Quattro'] as $i => $nome) {
        $ids[] = zudDocumento($this, $nome, "documenti/piccolo{$i}.pdf", 10)->id;
    }

    // Un disco che dà i primi due file e poi si ferma, letto per intero (`get`) o a pezzi (`readStream`).
    $letti = 0;
    $leggi = function () use (&$letti) {
        if (++$letti === 3) {
            throw new RuntimeException('Il disco non risponde.');
        }

        return "contenuto {$letti}";
    };
    $disco = Mockery::mock(Filesystem::class);
    $disco->shouldReceive('exists')->andReturn(true);
    $disco->shouldReceive('get')->andReturnUsing($leggi);
    $disco->shouldReceive('readStream')->andReturnUsing(function () use ($leggi) {
        $flusso = fopen('php://temp', 'r+');
        fwrite($flusso, $leggi());
        rewind($flusso);

        return $flusso;
    });
    Storage::set('local', $disco);
    $prima = zudTemporanei();

    $this->actingAs($this->user)->get(route('admin.documenti.zip-in-blocco', ['ids' => $ids]))->assertStatus(500);

    expect($letti)->toBe(3)
        ->and(zudTemporanei())->toBe($prima);

    // Il disco finto di sempre, per `afterEach`.
    Storage::fake('local');
});
