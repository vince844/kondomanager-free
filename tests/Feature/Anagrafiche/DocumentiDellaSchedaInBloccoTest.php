<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Scaricare un documento della persona e le azioni in blocco delle linguette «Documenti» della persona e del fornitore
 * (decisione 1006), dalla rotta come la pagina.
 *
 * - **Persona:** il nome del documento scarica il file con «Visualizza anagrafiche»; con le caselle «Scarica ZIP» (con
 *   «Visualizza»), «Pubblica», «Nascondi» ed «Elimina» (con «Modifica anagrafiche»).
 * - **Fornitore:** «Scarica ZIP» ed «Elimina», niente «Pubblica».
 * - **Il perimetro:** solo i documenti del proprietario dell'indirizzo; quello di un'altra persona, di un fornitore o
 *   dell'archivio scelto da qui è un «no», e non si tocca.
 *
 * Cosa NON copre: i permessi dei moduli e delle card (`DocumentiDellaPersonaPermessiTest.php`), le azioni in blocco
 * dell'archivio (`Documenti/DocumentiInBloccoTest.php`).
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Documento;
use App\Models\Fornitore;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role as RuoloSpatie;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('local');
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);

    $this->ada = Anagrafica::create(['nome' => 'Ada Conti', 'indirizzo' => 'Via Roma 1', 'codice_fiscale' => 'CNTDAA80A41H501X']);
    $this->altra = Anagrafica::create(['nome' => 'Bruno Neri', 'indirizzo' => 'Via Po 2', 'codice_fiscale' => 'NREBRN80A01H501Y']);
    $this->fornitore = Fornitore::create(['ragione_sociale' => 'Idraulica Rossi', 'partita_iva' => '01234567890']);

    $this->crea = function (string $nome, $proprietario, array $campi = []): Documento {
        $path = 'documenti/' . md5($nome) . '.pdf';
        Storage::disk('local')->put($path, "contenuto di {$nome}");
        $documento = Documento::create(array_merge(['name' => $nome, 'description' => $nome, 'path' => $path, 'mime_type' => 'application/pdf',
            'file_size' => 20, 'created_by' => $this->admin->id, 'is_published' => false, 'is_approved' => true], $campi));
        if ($proprietario !== null) {
            $documento->documentable()->associate($proprietario)->save();
        }

        return $documento;
    };
    $this->carta = ($this->crea)("Carta d'identità", $this->ada);
    $this->delega = ($this->crea)('Delega assemblea', $this->ada, ['is_published' => true]);
    $this->diBruno = ($this->crea)('Contratto di Bruno', $this->altra);
    $this->durc = ($this->crea)('DURC 2026', $this->fornitore);
    $this->polizza = ($this->crea)('Polizza RC', $this->fornitore);
    $this->dellArchivio = ($this->crea)('Regolamento', null);
});

function dsbMessaggio($risposta): array
{
    return $risposta->getSession()->get('message');
}

function dsbNomiNelloZip($risposta): array
{
    $zip = new ZipArchive;
    $zip->open($risposta->baseResponse->getFile()->getPathname());
    $nomi = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $nomi[] = $zip->getNameIndex($i);
    }
    sort($nomi);

    return $nomi;
}

function dsbSuMisura(array $permessi): User
{
    RuoloSpatie::findOrCreate('Su misura', 'web')->syncPermissions(array_merge([Permission::ACCESS_ADMIN_PANEL->value], $permessi));
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole('Su misura');

    return $user->fresh();
}

describe('la persona', function () {
    it('il nome scarica il file del documento; quello di un\'altra persona, da qui, non c\'è', function () {
        $this->actingAs($this->admin)
            ->get(route('admin.anagrafiche.documenti.download', ['anagrafica' => $this->ada->id, 'documento' => $this->carta->id]))
            ->assertOk()
            ->assertDownload();

        $this->actingAs($this->admin)
            ->get(route('admin.anagrafiche.documenti.download', ['anagrafica' => $this->ada->id, 'documento' => $this->diBruno->id]))
            ->assertNotFound();
    });

    it('scaricare chiede «Visualizza anagrafiche»', function () {
        $senza = dsbSuMisura([]);

        $this->actingAs($senza)
            ->get(route('admin.anagrafiche.documenti.download', ['anagrafica' => $this->ada->id, 'documento' => $this->carta->id]))
            ->assertForbidden();
        $this->actingAs($senza)
            ->get(route('admin.anagrafiche.documenti.zip-in-blocco', ['anagrafica' => $this->ada->id, 'ids' => [$this->carta->id]]))
            ->assertForbidden();
    });

    it('scarica ZIP: i file dei documenti scelti della persona, non quelli degli altri', function () {
        $risposta = $this->actingAs(dsbSuMisura([Permission::VIEW_ANAGRAFICHE->value]))->get(route('admin.anagrafiche.documenti.zip-in-blocco', [
            'anagrafica' => $this->ada->id,
            'ids' => [$this->carta->id, $this->delega->id, $this->diBruno->id, $this->durc->id, $this->dellArchivio->id],
        ]));

        $risposta->assertOk()->assertHeader('content-type', 'application/zip');
        expect(dsbNomiNelloZip($risposta))->toHaveCount(2)
            ->and(implode('|', dsbNomiNelloZip($risposta)))->toContain('Carta')->toContain('Delega')->not->toContain('Bruno')->not->toContain('DURC');
    });

    it('pubblica: la persona li vede; quello già pubblicato si conta, quello di un altro è un «no»', function () {
        $risposta = $this->actingAs($this->admin)->post(route('admin.anagrafiche.documenti.pubblica-in-blocco', ['anagrafica' => $this->ada->id]), [
            'ids' => [$this->carta->id, $this->delega->id, $this->diBruno->id],
        ]);

        expect(dsbMessaggio($risposta))->toBe(['type' => 'warning', 'message' => '1 documento pubblicato: la persona lo vede nella sua area riservata. 1 lo era già. Per 1 no: non hai il permesso.'])
            ->and((bool) $this->carta->fresh()->is_published)->toBeTrue()
            ->and((bool) $this->delega->fresh()->is_published)->toBeTrue()
            ->and((bool) $this->diBruno->fresh()->is_published)->toBeFalse();
    });

    it('nascondi: restano solo allo studio', function () {
        $risposta = $this->actingAs($this->admin)->post(route('admin.anagrafiche.documenti.nascondi-in-blocco', ['anagrafica' => $this->ada->id]), [
            'ids' => [$this->carta->id, $this->delega->id],
        ]);

        expect(dsbMessaggio($risposta))->toBe(['type' => 'success', 'message' => '1 documento non più pubblicato: resta solo allo studio. 1 non lo era già.'])
            ->and((bool) $this->delega->fresh()->is_published)->toBeFalse()
            ->and((bool) $this->carta->fresh()->is_published)->toBeFalse();
    });

    it('elimina i documenti scelti della persona con i loro file; quello di un altro resta', function () {
        $path = $this->carta->path;

        $risposta = $this->actingAs($this->admin)->post(route('admin.anagrafiche.documenti.elimina-in-blocco', ['anagrafica' => $this->ada->id]), [
            'ids' => [$this->carta->id, $this->diBruno->id, $this->dellArchivio->id],
        ]);

        expect(dsbMessaggio($risposta))->toBe(['type' => 'warning', 'message' => '1 documento eliminato, con le sue versioni di prima. Per 2 no: non hai il permesso.'])
            ->and(Documento::find($this->carta->id))->toBeNull()
            ->and(Documento::find($this->diBruno->id))->not->toBeNull()
            ->and(Documento::find($this->dellArchivio->id))->not->toBeNull();
        Storage::disk('local')->assertMissing($path);
    });

    it('pubblica, nascondi ed elimina chiedono «Modifica anagrafiche»: con la sola consultazione niente cambia', function () {
        $lettore = dsbSuMisura([Permission::VIEW_ANAGRAFICHE->value]);

        foreach (['pubblica-in-blocco', 'nascondi-in-blocco', 'elimina-in-blocco'] as $azione) {
            $this->actingAs($lettore)
                ->post(route("admin.anagrafiche.documenti.{$azione}", ['anagrafica' => $this->ada->id]), ['ids' => [$this->carta->id, $this->delega->id]])
                ->assertForbidden();
        }

        expect((bool) $this->carta->fresh()->is_published)->toBeFalse()
            ->and((bool) $this->delega->fresh()->is_published)->toBeTrue()
            ->and(Documento::whereIn('id', [$this->carta->id, $this->delega->id])->count())->toBe(2);
    });
});

describe('il fornitore', function () {
    it('scarica ZIP: i file dei documenti scelti del fornitore, non quelli della persona', function () {
        $risposta = $this->actingAs($this->admin)->get(route('admin.fornitori.documenti.zip-in-blocco', [
            'fornitore' => $this->fornitore->id,
            'ids' => [$this->durc->id, $this->polizza->id, $this->carta->id],
        ]));

        $risposta->assertOk()->assertHeader('content-type', 'application/zip');
        expect(implode('|', dsbNomiNelloZip($risposta)))->toContain('DURC')->toContain('Polizza')->not->toContain('Carta');
    });

    it('elimina i documenti scelti del fornitore; quello della persona resta', function () {
        $risposta = $this->actingAs($this->admin)->post(route('admin.fornitori.documenti.elimina-in-blocco', ['fornitore' => $this->fornitore->id]), [
            'ids' => [$this->durc->id, $this->polizza->id, $this->carta->id],
        ]);

        expect(dsbMessaggio($risposta))->toBe(['type' => 'warning', 'message' => '2 documenti eliminati, con le loro versioni di prima. Per 1 no: non hai il permesso.'])
            ->and(Documento::whereIn('id', [$this->durc->id, $this->polizza->id])->count())->toBe(0)
            ->and(Documento::find($this->carta->id))->not->toBeNull();
    });

    it('elimina chiede «Modifica anagrafiche», lo ZIP «Visualizza anagrafiche»', function () {
        $lettore = dsbSuMisura([Permission::VIEW_ANAGRAFICHE->value]);

        $this->actingAs($lettore)
            ->post(route('admin.fornitori.documenti.elimina-in-blocco', ['fornitore' => $this->fornitore->id]), ['ids' => [$this->durc->id]])
            ->assertForbidden();
        $this->actingAs($lettore)
            ->get(route('admin.fornitori.documenti.zip-in-blocco', ['fornitore' => $this->fornitore->id, 'ids' => [$this->durc->id]]))
            ->assertOk();
        $this->actingAs(dsbSuMisura([]))
            ->get(route('admin.fornitori.documenti.zip-in-blocco', ['fornitore' => $this->fornitore->id, 'ids' => [$this->durc->id]]))
            ->assertForbidden();

        expect(Documento::find($this->durc->id))->not->toBeNull();
    });
});
