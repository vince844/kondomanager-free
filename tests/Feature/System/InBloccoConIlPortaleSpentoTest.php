<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le azioni in blocco di documenti, anagrafiche, fornitori e utenti con il portale dei condòmini spento (decisione
 * 1108 (2) e (5)): ognuna fa quello che fa la card, o l'azione singola, con il portale spento.
 *
 * - **«Approva» dei documenti** (decisione 1438): con il portale spento la card (`DocumentoApprovalController`) approva ma non
 *   pubblica e non manda nessun avviso, come le comunicazioni; il blocco fa lo stesso, con la stessa frase. Con il portale
 *   acceso tutti e due approvano, pubblicano e mandano gli stessi avvisi alle stesse persone.
 * - **Le altre**: la card non guarda il portale (categorie, sposta, ZIP, elimina, il condominio delle persone, pubblica e
 *   nascondi della persona, la categoria dei fornitori, i CSV, sospendi e riattiva), quindi nemmeno il blocco.
 *
 * Le tre che con il portale spento non partono («Invia l'accesso» a chi non ha il pannello, «Rinnova» degli inviti, da
 * soli o in blocco) le prova `Users/UtentiEInvitiInBloccoGuardieTest.php`.
 */

use App\Enums\NotificationType;
use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\CategoriaDocumento;
use App\Models\CategoriaFornitore;
use App\Models\Condominio;
use App\Models\Documento;
use App\Models\Fornitore;
use App\Models\User;
use App\Notifications\Documenti\ApprovedDocumentoNotification;
use App\Notifications\Documenti\NewDocumentoNotification;
use App\Settings\GeneralSettings;
use App\Support\PortaleCondomini;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Notification::fake();
    Storage::fake('local');

    $impostazioni = app(GeneralSettings::class);
    $impostazioni->portale_condomini = false;
    $impostazioni->save();

    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->admin = $this->admin->fresh();
    $this->aurora = Condominio::factory()->create(['nome' => 'Aurora']);
    $this->platani = Condominio::factory()->create(['nome' => 'Platani']);
    $this->verbali = CategoriaDocumento::create(['name' => 'Verbali', 'description' => 'Assemblee']);
    $this->bilanci = CategoriaDocumento::create(['name' => 'Bilanci', 'description' => 'Conti']);

    $this->documento = function (string $nome, array $campi = [], ?\Illuminate\Database\Eloquent\Model $proprietario = null): Documento {
        $path = 'documenti/' . md5($nome) . '.pdf';
        Storage::disk('local')->put($path, "contenuto di {$nome}");
        $documento = Documento::create(array_merge(['name' => $nome, 'description' => $nome, 'path' => $path, 'mime_type' => 'application/pdf',
            'file_size' => 20, 'created_by' => $this->admin->id, 'is_published' => true, 'is_approved' => true], $campi));
        if ($proprietario !== null) {
            $documento->documentable()->associate($proprietario)->save();
        } else {
            $documento->categorie()->attach($this->verbali->id);
        }

        return $documento;
    };
});

/** Un condòmino dell'Aurora con gli avvisi accesi, come lo lascia la registrazione. */
function ipsCondomino(Condominio $condominio, string $nome): User
{
    $user = User::factory()->create(['email_verified_at' => now(), 'name' => $nome]);
    $user->assignRole(Role::UTENTE->value);
    foreach (NotificationType::cases() as $tipo) {
        DB::table('notification_preferences')->insert(['user_id' => $user->id, 'type' => $tipo->value, 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
    Anagrafica::factory()->create(['user_id' => $user->id, 'nome' => $nome])->condomini()->attach($condominio->id);

    return $user->fresh();
}

/**
 * Gli avvisi partiti per un documento: chi li riceve e quali, in un ordine fisso.
 *
 * @param  list<object>  $destinatari
 * @return list<string>
 */
function ipsAvvisiDel(Documento $documento, array $destinatari): array
{
    $avvisi = [];
    foreach ($destinatari as $chi) {
        foreach ([ApprovedDocumentoNotification::class, NewDocumentoNotification::class] as $classe) {
            $quanti = Notification::sent($chi, $classe, fn ($n) => (int) $n->documento->id === (int) $documento->id)->count();
            if ($quanti > 0) {
                $avvisi[] = class_basename($chi) . ' ' . $chi->getKey() . ': ' . class_basename($classe) . ' × ' . $quanti;
            }
        }
    }

    return $avvisi;
}

/**
 * «Approva» dalla card e in blocco su due foto di Mario, condòmino dell'Aurora (Luigi è il vicino): i messaggi, gli avvisi e lo stato.
 *
 * @return array{card: array, blocco: array, avvisi_card: list<string>, avvisi_blocco: list<string>, stato_card: list<bool>, stato_blocco: list<bool>, mario: User, luigi: User}
 */
function ipsApprovaDallaCardEInBlocco($test): array
{
    $mario = ipsCondomino($test->aurora, 'Mario Rossi');
    $luigi = ipsCondomino($test->aurora, 'Luigi Verdi');
    $dallaCard = ($test->documento)('Foto del cancello', ['created_by' => $mario->id, 'is_published' => false, 'is_approved' => false]);
    $inBlocco = ($test->documento)('Foto del portone', ['created_by' => $mario->id, 'is_published' => false, 'is_approved' => false]);
    $dallaCard->condomini()->attach($test->aurora->id);
    $inBlocco->condomini()->attach($test->aurora->id);

    $card = $test->actingAs($test->admin)->put(route('admin.documenti.toggle-approval', $dallaCard))->assertRedirect()->getSession()->get('message');
    $blocco = $test->actingAs($test->admin)->post(route('admin.documenti.approva-in-blocco'), ['ids' => [$inBlocco->id]])->assertRedirect()->getSession()->get('message');

    $destinatari = [$mario, $luigi, $mario->anagrafica, $luigi->anagrafica];

    return [
        'card' => $card,
        'blocco' => $blocco,
        'avvisi_card' => ipsAvvisiDel($dallaCard, $destinatari),
        'avvisi_blocco' => ipsAvvisiDel($inBlocco, $destinatari),
        'stato_card' => [(bool) $dallaCard->fresh()->is_approved, (bool) $dallaCard->fresh()->is_published],
        'stato_blocco' => [(bool) $inBlocco->fresh()->is_approved, (bool) $inBlocco->fresh()->is_published],
        'mario' => $mario,
        'luigi' => $luigi,
    ];
}

it('«Approva» con il portale spento, dalla card e in blocco: approvato, non pubblicato, nessun avviso, e la frase del portale', function () {
    $e = ipsApprovaDallaCardEInBlocco($this);

    expect($e['avvisi_card'])->toBe([])
        ->and($e['avvisi_blocco'])->toBe([])
        ->and($e['stato_card'])->toBe([true, false])
        ->and($e['stato_blocco'])->toBe([true, false])
        ->and($e['card'])->toBe(['type' => 'warning', 'message' => PortaleCondomini::DOCUMENTO_APPROVATO_NON_PUBBLICATO])
        ->and($e['blocco'])->toBe($e['card']);
    Notification::assertNothingSent();
});

it('«Approva» con il portale acceso, dalla card e in blocco: approvato, pubblicato, e gli stessi avvisi alle stesse persone', function () {
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->portale_condomini = true;
    $impostazioni->save();

    $e = ipsApprovaDallaCardEInBlocco($this);

    expect($e['avvisi_card'])->toBe([
        'User ' . $e['mario']->id . ': ApprovedDocumentoNotification × 1',
        // Dalla 1.13.0-beta.5 (decisione 1477) l'avviso al vicino parte al suo account, non alla sua anagrafica.
        'User ' . $e['luigi']->id . ': NewDocumentoNotification × 1',
    ])
        ->and($e['avvisi_blocco'])->toBe($e['avvisi_card'])
        ->and($e['stato_card'])->toBe([true, true])
        ->and($e['stato_blocco'])->toBe([true, true])
        ->and($e['card'])->toBe(['type' => 'success', 'message' => __('documenti.success_approve_document')])
        ->and($e['blocco'])->toBe(['type' => 'success', 'message' => '1 documento approvato e pubblicato: l\'avviso parte come dalla card.']);
});

it('con il portale spento l\'azione in blocco lavora come la card, che non guarda il portale', function (Closure $prova) {
    $prova->call($this);
})->with([
    'documenti: aggiungi categoria' => [function () {
        $d = ($this->documento)('Regolamento');
        $this->actingAs($this->admin)->post(route('admin.documenti.categoria-in-blocco'), ['ids' => [$d->id], 'categoria_id' => $this->bilanci->id])
            ->assertSessionHas('message.type', 'success');
        expect($d->fresh()->categorie->pluck('name')->sort()->values()->all())->toBe(['Bilanci', 'Verbali']);
    }],
    'documenti: sposta in' => [function () {
        $d = ($this->documento)('Regolamento');
        $this->actingAs($this->admin)->post(route('admin.documenti.sposta-in-blocco'), ['ids' => [$d->id], 'categoria_id' => $this->bilanci->id])
            ->assertSessionHas('message.type', 'success');
        expect($d->fresh()->categorie->pluck('name')->all())->toBe(['Bilanci']);
    }],
    'documenti: sposta in dalla finestra della categoria' => [function () {
        $d = ($this->documento)('Regolamento');
        $this->actingAs($this->admin)->post(route('admin.categorie.sposta', $this->verbali), ['a' => $this->bilanci->id, 'ids' => [$d->id]])
            ->assertSessionHas('message.type', 'success');
        expect($d->fresh()->categorie->pluck('name')->all())->toBe(['Bilanci']);
    }],
    'documenti: ZIP' => [function () {
        $d = ($this->documento)('Regolamento');
        $this->actingAs($this->admin)->get(route('admin.documenti.zip-in-blocco', ['ids' => [$d->id]]))
            ->assertOk()->assertHeader('content-type', 'application/zip');
    }],
    'documenti: elimina' => [function () {
        $d = ($this->documento)('Regolamento');
        $this->actingAs($this->admin)->post(route('admin.documenti.elimina-in-blocco'), ['ids' => [$d->id]])->assertSessionHas('message.type', 'success');
        expect(Documento::find($d->id))->toBeNull();
    }],
    'anagrafiche: aggiungi e togli il condominio' => [function () {
        $ada = Anagrafica::create(['nome' => 'Ada Conti', 'indirizzo' => 'Via Roma 1']);
        $this->actingAs($this->admin)->post(route('admin.anagrafiche.aggiungi-condominio-in-blocco'), ['ids' => [$ada->id], 'condominio_id' => $this->platani->id])
            ->assertSessionHas('message.type', 'success');
        expect($ada->condomini()->pluck('nome')->all())->toBe(['Platani']);
        $this->actingAs($this->admin)->post(route('admin.anagrafiche.togli-condominio-in-blocco'), ['ids' => [$ada->id], 'condominio_id' => $this->platani->id])
            ->assertSessionHas('message.type', 'success');
        expect($ada->condomini()->count())->toBe(0);
    }],
    'anagrafiche: CSV' => [function () {
        $ada = Anagrafica::create(['nome' => 'Ada Conti', 'indirizzo' => 'Via Roma 1']);
        expect($this->actingAs($this->admin)->get(route('admin.anagrafiche.esporta-in-blocco', ['ids' => [$ada->id]]))->assertOk()->streamedContent())
            ->toContain('Ada Conti');
    }],
    'documenti della persona: ZIP, pubblica, nascondi, elimina' => [function () {
        $ada = Anagrafica::create(['nome' => 'Ada Conti', 'indirizzo' => 'Via Roma 1']);
        $carta = ($this->documento)("Carta d'identità", ['is_published' => false], $ada);
        $parametri = ['anagrafica' => $ada->id];
        $this->actingAs($this->admin)->get(route('admin.anagrafiche.documenti.zip-in-blocco', [...$parametri, 'ids' => [$carta->id]]))->assertOk();
        $this->actingAs($this->admin)->post(route('admin.anagrafiche.documenti.pubblica-in-blocco', $parametri), ['ids' => [$carta->id]])->assertSessionHas('message.type', 'success');
        expect((bool) $carta->fresh()->is_published)->toBeTrue();
        $this->actingAs($this->admin)->post(route('admin.anagrafiche.documenti.nascondi-in-blocco', $parametri), ['ids' => [$carta->id]])->assertSessionHas('message.type', 'success');
        expect((bool) $carta->fresh()->is_published)->toBeFalse();
        $this->actingAs($this->admin)->post(route('admin.anagrafiche.documenti.elimina-in-blocco', $parametri), ['ids' => [$carta->id]])->assertSessionHas('message.type', 'success');
        expect(Documento::find($carta->id))->toBeNull();
    }],
    'fornitori: categoria e CSV' => [function () {
        $rossi = Fornitore::create(['ragione_sociale' => 'Idraulica Rossi']);
        $idraulico = CategoriaFornitore::create(['name' => 'Idraulico']);
        $this->actingAs($this->admin)->post(route('admin.fornitori.categoria-in-blocco'), ['ids' => [$rossi->id], 'categoria_id' => $idraulico->id])
            ->assertSessionHas('message.type', 'success');
        expect((int) $rossi->fresh()->categoria_id)->toBe($idraulico->id)
            ->and($this->actingAs($this->admin)->get(route('admin.fornitori.esporta-in-blocco', ['ids' => [$rossi->id]]))->assertOk()->streamedContent())
            ->toContain('Idraulica Rossi');
    }],
    'documenti del fornitore: ZIP ed elimina' => [function () {
        $rossi = Fornitore::create(['ragione_sociale' => 'Idraulica Rossi']);
        $durc = ($this->documento)('DURC 2026', [], $rossi);
        $this->actingAs($this->admin)->get(route('admin.fornitori.documenti.zip-in-blocco', ['fornitore' => $rossi->id, 'ids' => [$durc->id]]))->assertOk();
        $this->actingAs($this->admin)->post(route('admin.fornitori.documenti.elimina-in-blocco', ['fornitore' => $rossi->id]), ['ids' => [$durc->id]])
            ->assertSessionHas('message.type', 'success');
        expect(Documento::find($durc->id))->toBeNull();
    }],
    'utenti: sospendi, riattiva e CSV' => [function () {
        $bruno = ipsCondomino($this->aurora, 'Bruno Neri');
        $this->actingAs($this->admin)->post(route('utenti.sospendi-in-blocco'), ['ids' => [$bruno->id]])->assertSessionHas('message.type', 'success');
        expect($bruno->fresh()->suspended_at)->not->toBeNull();
        $this->actingAs($this->admin)->post(route('utenti.riattiva-in-blocco'), ['ids' => [$bruno->id]])->assertSessionHas('message.type', 'success');
        expect($bruno->fresh()->suspended_at)->toBeNull()
            ->and($this->actingAs($this->admin)->get(route('utenti.esporta-in-blocco', ['ids' => [$bruno->id]]))->assertOk()->streamedContent())
            ->toContain('Bruno Neri');
    }],
]);
