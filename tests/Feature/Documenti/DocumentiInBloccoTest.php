<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le azioni in blocco dell'archivio «Documenti» (decisione 946), dalla rotta come la pagina: solo i documenti dell'archivio,
 * e a ognuno la regola della card. «Approva» solo quelli da approvare; «Aggiungi una categoria» aggiunge e non toglie;
 * «Scarica ZIP» i file che chi guarda può scaricare; «Elimina» con le versioni di prima.
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Events\Documenti\NotifyUserOfApprovedDocumento;
use App\Models\CategoriaDocumento;
use App\Models\Documento;
use App\Models\Fornitore;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('local');
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->verbali = CategoriaDocumento::create(['name' => 'Verbali', 'description' => 'Assemblee']);
    $this->bilanci = CategoriaDocumento::create(['name' => 'Bilanci', 'description' => 'Conti']);

    $crea = function (string $nome, array $campi = []) {
        $path = 'documenti/' . md5($nome) . '.pdf';
        Storage::disk('local')->put($path, "contenuto di {$nome}");

        return Documento::create(array_merge(['name' => $nome, 'description' => $nome, 'path' => $path, 'mime_type' => 'application/pdf', 'file_size' => 20,
            'created_by' => $this->admin->id, 'is_published' => true, 'is_approved' => true], $campi));
    };
    $this->regolamento = $crea('Regolamento');
    $this->verbale = $crea('Verbale di marzo', ['is_published' => false, 'is_approved' => false]);
    $this->verbale->categorie()->attach($this->verbali->id);
    $this->ids = [$this->regolamento->id, $this->verbale->id];

    // Il documento di un fornitore non è dell'archivio: le rotte dell'elenco non lo toccano.
    $fornitore = Fornitore::create(['ragione_sociale' => 'Idraulica Rossi', 'partita_iva' => '01234567890']);
    $this->delFornitore = $crea('Fattura del fornitore', ['is_approved' => false]);
    $this->delFornitore->forceFill(['documentable_type' => $fornitore->getMorphClass(), 'documentable_id' => $fornitore->id])->save();
});

function dibMessaggio($risposta): array
{
    return $risposta->getSession()->get('message');
}

it('approva quello da approvare, con l\'avviso; quello già approvato resta com\'è', function () {
    Event::fake([NotifyUserOfApprovedDocumento::class]);

    $risposta = $this->actingAs($this->admin)->post(route('admin.documenti.approva-in-blocco'), ['ids' => $this->ids]);

    expect(dibMessaggio($risposta))->toBe(['type' => 'success', 'message' => '1 documento approvato e pubblicato: l\'avviso parte come dalla card. 1 lo era già.'])
        ->and((bool) $this->verbale->fresh()->is_approved)->toBeTrue()
        ->and((bool) $this->verbale->fresh()->is_published)->toBeTrue()
        ->and((bool) $this->regolamento->fresh()->is_approved)->toBeTrue();
    Event::assertDispatchedTimes(NotifyUserOfApprovedDocumento::class, 1);
});

it('aggiungi una categoria: si aggiunge alle altre, e chi l\'aveva già si conta', function () {
    $risposta = $this->actingAs($this->admin)->post(route('admin.documenti.categoria-in-blocco'), ['ids' => $this->ids, 'categoria_id' => $this->verbali->id]);
    expect(dibMessaggio($risposta)['message'])->toBe('Categoria «Verbali» aggiunta a 1 documento. 1 l\'aveva già.');

    $this->actingAs($this->admin)->post(route('admin.documenti.categoria-in-blocco'), ['ids' => $this->ids, 'categoria_id' => $this->bilanci->id]);
    expect($this->verbale->fresh()->categorie->pluck('name')->sort()->values()->all())->toBe(['Bilanci', 'Verbali'])
        ->and($this->regolamento->fresh()->categorie->pluck('name')->sort()->values()->all())->toBe(['Bilanci', 'Verbali']);
});

it('il documento di un fornitore non è dell\'archivio: per lui è un «no»', function () {
    $risposta = $this->actingAs($this->admin)->post(route('admin.documenti.approva-in-blocco'), ['ids' => [$this->delFornitore->id]]);

    expect(dibMessaggio($risposta))->toBe(['type' => 'error', 'message' => 'Nessun documento cambiato. Per 1 no: non hai il permesso.'])
        ->and((bool) $this->delFornitore->fresh()->is_approved)->toBeFalse();
});

it('scarica ZIP: i file dei documenti scelti, con il loro nome', function () {
    $risposta = $this->actingAs($this->admin)->get(route('admin.documenti.zip-in-blocco', ['ids' => [...$this->ids, $this->delFornitore->id]]));

    $risposta->assertOk()->assertHeader('content-type', 'application/zip');
    $zip = new ZipArchive;
    $zip->open($risposta->baseResponse->getFile()->getPathname());
    $nomi = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $nomi[] = $zip->getNameIndex($i);
    }
    expect($nomi)->toHaveCount(2)
        ->and(implode('|', $nomi))->toContain('Regolamento')
        ->and(implode('|', $nomi))->not->toContain('fornitore');
});

it('elimina i documenti scelti con i loro file', function () {
    $path = $this->regolamento->path;

    $risposta = $this->actingAs($this->admin)->post(route('admin.documenti.elimina-in-blocco'), ['ids' => [$this->regolamento->id]]);

    expect(dibMessaggio($risposta))->toBe(['type' => 'success', 'message' => '1 documento eliminato, con le sue versioni di prima.'])
        ->and(Documento::find($this->regolamento->id))->toBeNull();
    Storage::disk('local')->assertMissing($path);
});

it('senza il permesso niente cambia', function () {
    $lettore = User::factory()->create(['email_verified_at' => now()]);
    $lettore->givePermissionTo([Permission::ACCESS_ADMIN_PANEL->value]);

    $risposta = $this->actingAs($lettore->fresh())->post(route('admin.documenti.elimina-in-blocco'), ['ids' => $this->ids]);

    expect(dibMessaggio($risposta)['type'])->toBe('error')
        ->and(Documento::whereIn('id', $this->ids)->count())->toBe(2);
});
