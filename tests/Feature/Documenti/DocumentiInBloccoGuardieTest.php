<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le guardie delle azioni in blocco dell'archivio (decisione 946) e delle linguette, card e filtri dell'elenco (decisioni
 * 927, 933 e 965), dalla parte di chi ha meno permessi.
 *
 * - **«Modifica i propri documenti»**: «Sposta in» e «Aggiungi categoria» toccano solo i documenti di chi li chiede;
 *   quelli degli altri sono un «no» (`DocumentoPolicy::update`, per ognuno).
 * - **Senza «Approva documenti archivio»** nessun documento si approva, e nessun avviso parte.
 * - **Lo ZIP** lascia fuori il documento che chi lo chiede non può aprire (`DocumentoPolicy::view`).
 * - **Il condòmino**: linguette, card e filtri passano da `DocumentoService::applyFilters`, che è di tutti; sulla base del
 *   condòmino (pubblicati e approvati, `getUserBaseQuery`) restringono e basta, non mostrano niente di più.
 *
 * Cosa NON copre: il lavoro delle azioni per l'amministratore (`DocumentiInBloccoTest.php`), le linguette dello studio
 * (`ElencoArchivioCardEFiltriTest.php`).
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Events\Documenti\NotifyUserOfApprovedDocumento;
use App\Models\Anagrafica;
use App\Models\CategoriaDocumento;
use App\Models\Condominio;
use App\Models\Documento;
use App\Models\User;
use App\Services\DocumentoService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role as RuoloSpatie;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('local');
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->verbali = CategoriaDocumento::create(['name' => 'Verbali', 'description' => 'Assemblee']);
    $this->bilanci = CategoriaDocumento::create(['name' => 'Bilanci', 'description' => 'Conti']);

    $this->crea = function (string $nome, User $autore, array $campi = []): Documento {
        $path = 'documenti/' . md5($nome) . '.pdf';
        Storage::disk('local')->put($path, "contenuto di {$nome}");
        $documento = Documento::create(array_merge(['name' => $nome, 'description' => $nome, 'path' => $path, 'mime_type' => 'application/pdf',
            'file_size' => 20, 'created_by' => $autore->id, 'is_published' => true, 'is_approved' => true], $campi));
        $documento->categorie()->attach($this->verbali->id);

        return $documento;
    };
});

/** Un utente del pannello con un ruolo su misura e solo i permessi dati. */
function digUtente(string $ruolo, array $permessi): User
{
    RuoloSpatie::create(['name' => $ruolo])->givePermissionTo([Permission::ACCESS_ADMIN_PANEL->value, ...array_map(fn (Permission $p) => $p->value, $permessi)]);
    $utente = User::factory()->create(['email_verified_at' => now()]);
    $utente->assignRole($ruolo);

    return $utente->fresh();
}

function digMessaggio($risposta): array
{
    return $risposta->getSession()->get('message');
}

it('con «Modifica i propri documenti» «Sposta in» sposta solo i suoi: quello di un altro resta dov\'è', function () {
    $segreteria = digUtente('Segreteria', [Permission::VIEW_ARCHIVE_DOCUMENTS, Permission::EDIT_OWN_ARCHIVE_DOCUMENTS]);
    $mio = ($this->crea)('Avviso della segreteria', $segreteria);
    $altrui = ($this->crea)('Regolamento', $this->admin);

    $risposta = $this->actingAs($segreteria)->post(route('admin.documenti.sposta-in-blocco'), ['ids' => [$mio->id, $altrui->id], 'categoria_id' => $this->bilanci->id]);

    expect(digMessaggio($risposta))->toBe(['type' => 'warning', 'message' => '1 documento spostato in «Bilanci». Per 1 no: non hai il permesso.'])
        ->and($mio->fresh()->categorie->pluck('name')->all())->toBe(['Bilanci'])
        ->and($altrui->fresh()->categorie->pluck('name')->all())->toBe(['Verbali']);
});

it('con «Modifica i propri documenti» «Aggiungi categoria» tocca solo i suoi', function () {
    $segreteria = digUtente('Segreteria', [Permission::VIEW_ARCHIVE_DOCUMENTS, Permission::EDIT_OWN_ARCHIVE_DOCUMENTS]);
    $mio = ($this->crea)('Avviso della segreteria', $segreteria);
    $altrui = ($this->crea)('Regolamento', $this->admin);

    $this->actingAs($segreteria)->post(route('admin.documenti.categoria-in-blocco'), ['ids' => [$mio->id, $altrui->id], 'categoria_id' => $this->bilanci->id]);

    expect($mio->fresh()->categorie->pluck('name')->sort()->values()->all())->toBe(['Bilanci', 'Verbali'])
        ->and($altrui->fresh()->categorie->pluck('name')->all())->toBe(['Verbali']);
});

it('senza «Approva documenti archivio» nessun documento si approva, e nessun avviso parte', function () {
    Event::fake([NotifyUserOfApprovedDocumento::class]);
    $redazione = digUtente('Redazione', [Permission::VIEW_ARCHIVE_DOCUMENTS, Permission::EDIT_ARCHIVE_DOCUMENTS]);
    $daApprovare = ($this->crea)('Verbale di marzo', $this->admin, ['is_published' => false, 'is_approved' => false]);

    $risposta = $this->actingAs($redazione)->post(route('admin.documenti.approva-in-blocco'), ['ids' => [$daApprovare->id]]);

    expect(digMessaggio($risposta))->toBe(['type' => 'error', 'message' => 'Nessun documento cambiato. Per 1 no: non hai il permesso.'])
        ->and((bool) $daApprovare->fresh()->is_approved)->toBeFalse()
        ->and((bool) $daApprovare->fresh()->is_published)->toBeFalse();
    Event::assertNotDispatched(NotifyUserOfApprovedDocumento::class);
});

it('lo ZIP lascia fuori i documenti che chi lo chiede non può aprire: senza «Visualizza documenti archivio» non scarica niente', function () {
    $senzaArchivio = digUtente('Contabilità', [Permission::EDIT_OWN_ARCHIVE_DOCUMENTS]);
    $regolamento = ($this->crea)('Regolamento', $this->admin);

    $this->actingAs($senzaArchivio)->from(route('admin.documenti.index'))
        ->get(route('admin.documenti.zip-in-blocco', ['ids' => [$regolamento->id]]))
        ->assertRedirect(route('admin.documenti.index'))
        ->assertSessionHas('message', ['type' => 'error', 'message' => 'Fra i documenti scelti non c\'è nessun file da scaricare.']);
});

it('il condòmino che manda linguetta, card o filtri non vede niente di più: la sua base resta pubblicati e approvati', function () {
    $aurora = Condominio::factory()->create(['nome' => 'Aurora']);
    $condomino = User::factory()->create(['email_verified_at' => now()]);
    $condomino->assignRole(Role::UTENTE->value);
    $anagrafica = Anagrafica::factory()->create(['user_id' => $condomino->id]);
    $anagrafica->condomini()->attach($aurora->id);

    $visibile = ($this->crea)('Regolamento', $this->admin);
    $bozza = ($this->crea)('Bozza del bilancio', $this->admin, ['is_published' => false]);
    $daApprovare = ($this->crea)('Caricato da un vicino', $this->admin, ['is_approved' => false]);
    $aUnAltro = ($this->crea)('Lettera per un altro', $this->admin);
    $altro = Anagrafica::factory()->create();
    $aUnAltro->anagrafiche()->attach($altro->id);
    foreach ([$visibile, $bozza, $daApprovare, $aUnAltro] as $d) {
        $d->condomini()->attach($aurora->id);
    }

    $this->actingAs($condomino->fresh());
    $leggi = fn (array $validated) => app(DocumentoService::class)
        ->getDocumenti($anagrafica, collect([$aurora->id]), $validated + ['per_page' => 50])
        ->getCollection()->pluck('id')->sort()->values()->all();

    expect($leggi([]))->toBe([$visibile->id])
        ->and($leggi(['stato' => 'da_approvare']))->toBe([])
        ->and($leggi(['stato' => 'non_pubblicati']))->toBe([])
        ->and($leggi(['stato' => 'pubblicati']))->toBe([$visibile->id])
        ->and($leggi(['card' => 'questo_mese']))->toBe([$visibile->id])
        ->and($leggi(['filtri' => ['per_persone']]))->toBe([]);
});
