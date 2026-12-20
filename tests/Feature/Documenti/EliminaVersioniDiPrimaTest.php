<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Enums\Role;
use App\Models\Documento;
use App\Models\DocumentoVersione;
use App\Models\RegistroModifica;
use App\Models\User;
use App\Services\Documenti\SpazioDocumenti;
use App\Services\RegistroModifiche\ContestoDelRegistro;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Coda 921 (decisioni 922 (1) e 933): le versioni di prima di un documento si eliminano una per una o tutte insieme, solo dall'amministratore. Il file si
 * toglie dal disco dopo il commit, lo spazio dello studio scende, il registro scrive una riga con nome, grandezza e impronta di ogni file che se ne va.
 * Le versioni di un altro documento non si toccano.
 *
 * Che cosa non copre: il clic vero sulla pagina e la finestra di conferma (a video); il disco S3 (le stesse chiamate di `ArchivioDocumenti`).
 */

beforeEach(function () {
    ContestoDelRegistro::azzera();
    Notification::fake();
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->andrea = User::factory()->create(['name' => 'Andrea Costa', 'email_verified_at' => now()]);
    $this->andrea->assignRole(Role::AMMINISTRATORE->value);

    $this->documento = evpDocumento($this, 'Verbale 12/2026', 'verbale.pdf', '%PDF-1.4 il verbale');
    $this->altro = evpDocumento($this, 'Polizza 2026', 'polizza.pdf', '%PDF-1.4 la polizza');

    // Due sostituzioni del verbale e una della polizza: tre versioni di prima, vere, nate dal percorso di sempre.
    evpSostituisci($this, $this->documento, 'verbale-bozza.pdf', 2);
    evpSostituisci($this, $this->documento, 'verbale-firmato.pdf', 3);
    evpSostituisci($this, $this->altro, 'polizza-nuova.pdf', 2);

    $this->versioni = DocumentoVersione::query()->where('documento_id', $this->documento->id)->orderBy('id')->get();
    $this->versioneAltro = DocumentoVersione::query()->where('documento_id', $this->altro->id)->sole();
});

function evpDocumento($test, string $nome, string $file, string $contenuto): Documento
{
    Storage::disk('local')->put("documenti/{$file}", $contenuto);

    return Documento::query()->create(['name' => $nome, 'description' => 'Per la prova', 'created_by' => $test->andrea->id,
        'is_published' => true, 'is_approved' => true, 'path' => "documenti/{$file}", 'mime_type' => 'application/pdf',
        'file_size' => strlen($contenuto)]);
}

function evpSostituisci($test, Documento $documento, string $nome, int $kb): void
{
    $test->actingAs($test->andrea)->put(route('admin.documenti.update', $documento), [
        'name' => $documento->name, 'description' => $documento->description, 'is_published' => true,
        'file' => UploadedFile::fake()->create($nome, $kb, 'application/pdf'),
    ])->assertRedirect();
    $documento->refresh();
}

it('«Elimina» toglie una versione sola: la riga e il file, e lo spazio dello studio scende della sua grandezza', function () {
    expect($this->versioni)->toHaveCount(2);
    [$prima, $seconda] = $this->versioni->all();
    $spazioPrima = app(SpazioDocumenti::class)->usatoByte();

    $this->actingAs($this->andrea)
        ->from(route('admin.documenti.edit', $this->documento))
        ->delete(route('admin.documenti.versioni.destroy', ['documento' => $this->documento->id, 'versione' => $prima->id]))
        ->assertRedirect(route('admin.documenti.edit', $this->documento))
        ->assertSessionHas('message.type', 'success');

    expect(DocumentoVersione::query()->find($prima->id))->toBeNull()
        ->and(Storage::disk('local')->exists($prima->path))->toBeFalse()
        ->and(DocumentoVersione::query()->find($seconda->id))->not->toBeNull()
        ->and(Storage::disk('local')->exists($seconda->path))->toBeTrue()
        ->and(app(SpazioDocumenti::class)->usatoByte())->toBe($spazioPrima - (int) $prima->file_size);
});

it('«Elimina tutte» toglie tutte le versioni del documento, e quella di un altro documento resta con il suo file', function () {
    $this->actingAs($this->andrea)
        ->delete(route('admin.documenti.versioni.destroy-tutte', ['documento' => $this->documento->id]))
        ->assertRedirect()
        ->assertSessionHas('message.type', 'success');

    expect(DocumentoVersione::query()->where('documento_id', $this->documento->id)->count())->toBe(0);
    foreach ($this->versioni as $versione) {
        expect(Storage::disk('local')->exists($versione->path))->toBeFalse();
    }
    expect(DocumentoVersione::query()->find($this->versioneAltro->id))->not->toBeNull()
        ->and(Storage::disk('local')->exists($this->versioneAltro->path))->toBeTrue()
        // Il documento resta, con il suo file di adesso.
        ->and(Storage::disk('local')->exists($this->documento->refresh()->path))->toBeTrue();
});

it('la versione di un altro documento, chiesta dall\'indirizzo di questo, risponde 404 e non si tocca', function () {
    $this->actingAs($this->andrea)
        ->delete(route('admin.documenti.versioni.destroy', ['documento' => $this->documento->id, 'versione' => $this->versioneAltro->id]))
        ->assertNotFound();

    expect(DocumentoVersione::query()->find($this->versioneAltro->id))->not->toBeNull()
        ->and(Storage::disk('local')->exists($this->versioneAltro->path))->toBeTrue();
});

it('il registro scrive una riga sola con nome, grandezza e impronta di ogni file tolto, mai il percorso', function () {
    $dalRegistro = (int) RegistroModifica::query()->max('id');

    $this->actingAs($this->andrea)
        ->delete(route('admin.documenti.versioni.destroy-tutte', ['documento' => $this->documento->id]))
        ->assertRedirect();

    $righe = RegistroModifica::query()->where('id', '>', $dalRegistro)->get();
    expect($righe)->toHaveCount(1);
    $riga = $righe->first();
    $campi = collect($riga->campi);
    expect($riga->oggetto_tipo)->toBe('documento')
        ->and($riga->oggetto_id)->toBe($this->documento->id)
        ->and($riga->autore_nome)->toBe('Andrea Costa')
        ->and($riga->riepilogo)->toBe('2 versioni di prima eliminate: i loro file sono tolti dal disco e non si possono riavere.')
        ->and($campi)->toHaveCount(2)
        ->and(json_encode($riga->campi))->not->toContain('documenti/');
    foreach ($this->versioni as $versione) {
        $campo = $campi->firstWhere('chiave', 'versione_' . $versione->id);
        expect($campo)->not->toBeNull()
            ->and($campo['prima'])->toContain($versione->nome_originale)
            ->and($campo['prima'])->toContain('impronta ' . substr($versione->impronta, 0, 12))
            ->and($campo['dopo'])->toBeNull();
    }
});

it('il collaboratore non le elimina: 403, e le versioni restano con i loro file', function () {
    $collaboratore = User::factory()->create(['email_verified_at' => now()]);
    $collaboratore->assignRole(Role::COLLABORATORE->value);
    [$prima] = $this->versioni->all();

    $this->actingAs($collaboratore)
        ->delete(route('admin.documenti.versioni.destroy', ['documento' => $this->documento->id, 'versione' => $prima->id]))
        ->assertForbidden();
    $this->actingAs($collaboratore)
        ->delete(route('admin.documenti.versioni.destroy-tutte', ['documento' => $this->documento->id]))
        ->assertForbidden();

    expect(DocumentoVersione::query()->where('documento_id', $this->documento->id)->count())->toBe(2)
        ->and(Storage::disk('local')->exists($prima->path))->toBeTrue();
});

it('se la transazione cade, le versioni e i loro file restano dove sono', function () {
    DocumentoVersione::deleting(function () {
        throw new RuntimeException('Il database non risponde');
    });

    $this->actingAs($this->andrea)
        ->delete(route('admin.documenti.versioni.destroy-tutte', ['documento' => $this->documento->id]))
        ->assertRedirect()
        ->assertSessionHas('message.type', 'error');

    expect(DocumentoVersione::query()->where('documento_id', $this->documento->id)->count())->toBe(2);
    foreach ($this->versioni as $versione) {
        expect(Storage::disk('local')->exists($versione->path))->toBeTrue();
    }
});
