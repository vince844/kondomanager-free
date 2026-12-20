<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Enums\Permission;
use App\Models\Anagrafica;
use App\Models\CategoriaDocumento;
use App\Models\Condominio;
use App\Models\Documento;
use App\Models\User;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission as SpatiePermission;

/**
 * L'elenco dell'archivio dello studio con le linguette, le card e il menu «Filtri» (decisioni 927, 933 e 965).
 *
 * - Le linguette «Pubblicati», «Non pubblicati», «Da approvare» (`stato`), la card «Questo mese» (`card`) e i loro numeri,
 *   che contano solo i documenti dell'archivio. Linguetta e card valgono insieme.
 * - Il menu «Filtri»: «Per persone scelte», insieme alla linguetta.
 * - L'ordine di serie «Più recenti prima», detto alla pagina; «Nome» resta.
 * - `?search=` dei collegamenti da fuori diventa `name`, il filtro della casella di ricerca.
 * - I numeri accanto a categorie e condomini, sempre sull'archivio.
 * - «Togli l'approvazione»: il documento esce dal portale e torna fra «Da approvare», e il messaggio dice proprio questo.
 *
 * Che cosa non copre: la pagina a schermo (le card, i menu, le etichette dei filtri accesi), che si prova a video.
 */
beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00', 'Europe/Rome'));

    $this->admin = User::factory()->create();
    foreach ([Permission::ACCESS_ADMIN_PANEL->value, Permission::VIEW_ARCHIVE_DOCUMENTS->value] as $nome) {
        SpatiePermission::firstOrCreate(['name' => $nome, 'guard_name' => 'web']);
        $this->admin->givePermissionTo($nome);
    }
    $this->actingAs($this->admin);

    $this->gelsi = Condominio::factory()->create();
    $this->tigli = Condominio::factory()->create();
    $this->verbali = CategoriaDocumento::where('name', 'Verbali')->firstOrFail();
    $this->persona = Anagrafica::factory()->create();

    $crea = function (string $nome, array $dati = [], ?Condominio $condominio = null, ?string $quando = null) {
        $documento = Documento::create(array_merge([
            'name' => $nome, 'description' => 'Per la prova.', 'path' => 'documenti/' . md5($nome) . '.pdf',
            'mime_type' => 'application/pdf', 'file_size' => 1024, 'created_by' => $this->admin->id,
            'is_published' => true, 'is_approved' => true,
        ], $dati));
        $documento->forceFill(['created_at' => Carbon::parse($quando ?? '2026-11-20 09:00:00')])->saveQuietly();
        $documento->condomini()->attach(($condominio ?? $this->gelsi)->id);
        $documento->categorie()->attach($this->verbali->id);

        return $documento;
    };

    $this->pubblicato = $crea('Verbale di ottobre', [], null, '2026-10-05 09:00:00');
    $this->bozza = $crea('Preventivo 2027', ['is_published' => false], null, '2026-11-28 09:00:00');
    $this->daApprovare = $crea('Foto del contatore', ['is_approved' => false], $this->tigli, '2026-12-03 09:00:00');
    $this->perPersona = $crea('Ricevuta del fondo', [], $this->tigli, '2026-12-10 09:00:00');
    $this->perPersona->anagrafiche()->attach($this->persona->id);

    // Un allegato della scheda di una persona: sta nella sua scheda, non nell'archivio, e non si conta.
    $allegato = Documento::create(['name' => 'Documento di identità', 'description' => 'Per la prova.', 'path' => 'documenti/id.pdf',
        'mime_type' => 'application/pdf', 'file_size' => 1024, 'created_by' => $this->admin->id, 'is_published' => false, 'is_approved' => false]);
    // Il proprietario non si assegna in massa (lo scrive il programma): si mette a mano.
    $allegato->forceFill(['documentable_type' => Anagrafica::class, 'documentable_id' => $this->persona->id])->saveQuietly();
    $allegato->condomini()->attach($this->gelsi->id);
    $allegato->categorie()->attach($this->verbali->id);
});

afterEach(function () {
    Carbon::setTestNow();
});

/** Gli id dei documenti nell'ordine in cui l'elenco li ha restituiti. */
function eacIds($risposta): array
{
    $ids = [];
    $risposta->assertOk()->assertInertia(function ($pagina) use (&$ids) {
        $ids = collect($pagina->toArray()['props']['documenti'])->pluck('id')->all();
    });

    return $ids;
}

it('i numeri delle card contano solo i documenti dell\'archivio', function () {
    $this->get(route('admin.documenti.index'))
        ->assertOk()
        ->assertInertia(fn ($pagina) => $pagina
            ->where('conteggi_card.tutti', 4)
            ->where('conteggi_card.pubblicati', 3)
            ->where('conteggi_card.non_pubblicati', 1)
            ->where('conteggi_card.da_approvare', 1)
            // Dal primo dicembre (Roma): la foto del 03/12 e la ricevuta del 10/12.
            ->where('conteggi_card.questo_mese', 2)
            ->where('conteggi_filtri.per_persone', 1)
            ->missing('conteggi_filtri.pubblicati')
        );
});

it('ogni linguetta mostra i suoi documenti, e i numeri restano quelli di tutto l\'archivio', function () {
    expect(eacIds($this->get(route('admin.documenti.index', ['stato' => 'pubblicati']))))
        ->toBe([$this->perPersona->id, $this->daApprovare->id, $this->pubblicato->id])
        ->and(eacIds($this->get(route('admin.documenti.index', ['stato' => 'non_pubblicati']))))->toBe([$this->bozza->id])
        ->and(eacIds($this->get(route('admin.documenti.index', ['stato' => 'da_approvare']))))->toBe([$this->daApprovare->id]);

    $this->get(route('admin.documenti.index', ['stato' => 'non_pubblicati']))
        ->assertInertia(fn ($pagina) => $pagina->where('conteggi_card.tutti', 4)->where('filters.stato', 'non_pubblicati'));
});

it('«Questo mese» vale insieme alla linguetta e alla categoria', function () {
    expect(eacIds($this->get(route('admin.documenti.index', ['card' => 'questo_mese']))))->toBe([$this->perPersona->id, $this->daApprovare->id])
        ->and(eacIds($this->get(route('admin.documenti.index', ['card' => 'questo_mese', 'stato' => 'da_approvare']))))->toBe([$this->daApprovare->id])
        ->and(eacIds($this->get(route('admin.documenti.index', ['card' => 'questo_mese', 'stato' => 'non_pubblicati']))))->toBe([])
        ->and(eacIds($this->get(route('admin.documenti.index', ['card' => 'questo_mese', 'category_id' => [$this->verbali->id]]))))
        ->toBe([$this->perPersona->id, $this->daApprovare->id]);

    $this->get(route('admin.documenti.index', ['card' => 'questo_mese', 'stato' => 'da_approvare']))
        ->assertInertia(fn ($pagina) => $pagina->where('filters.card', 'questo_mese')->where('filters.stato', 'da_approvare'));
});

it('«Per persone scelte» vale insieme alla linguetta', function () {
    expect(eacIds($this->get(route('admin.documenti.index', ['filtri' => ['per_persone']]))))->toBe([$this->perPersona->id])
        ->and(eacIds($this->get(route('admin.documenti.index', ['filtri' => ['per_persone'], 'stato' => 'pubblicati']))))->toBe([$this->perPersona->id])
        ->and(eacIds($this->get(route('admin.documenti.index', ['filtri' => ['per_persone'], 'stato' => 'da_approvare']))))->toBe([]);
});

it('una linguetta, una card o una voce che non esiste viene rifiutata, non ignorata', function () {
    $this->get(route('admin.documenti.index', ['stato' => 'bozze']))->assertSessionHasErrors('stato');
    $this->get(route('admin.documenti.index', ['card' => 'tutto']))->assertSessionHasErrors('card');
    // Prima della decisione 965 erano card e voci del menu: adesso sono linguette.
    $this->get(route('admin.documenti.index', ['card' => 'da_approvare']))->assertSessionHasErrors('card');
    $this->get(route('admin.documenti.index', ['filtri' => ['pubblicati']]))->assertSessionHasErrors('filtri.0');
    $this->get(route('admin.documenti.index', ['filtri' => ['senza_categoria']]))->assertSessionHasErrors('filtri.0');
});

it('l\'ordine di serie è «Più recenti prima», e la pagina lo sa', function () {
    $risposta = $this->get(route('admin.documenti.index'));

    expect(eacIds($risposta))->toBe([$this->perPersona->id, $this->daApprovare->id, $this->bozza->id, $this->pubblicato->id]);
    $risposta->assertInertia(fn ($pagina) => $pagina->where('sort', 'created_at')->where('direction', 'desc'));

    expect(eacIds($this->get(route('admin.documenti.index', ['sort' => 'created_at', 'direction' => 'asc']))))
        ->toBe([$this->pubblicato->id, $this->bozza->id, $this->daApprovare->id, $this->perPersona->id])
        ->and(eacIds($this->get(route('admin.documenti.index', ['sort' => 'name', 'direction' => 'asc']))))
        ->toBe([$this->daApprovare->id, $this->bozza->id, $this->perPersona->id, $this->pubblicato->id]);
});

it('`?search=` dei collegamenti da fuori filtra e torna come `name`, quello che la casella di ricerca rilegge', function () {
    $risposta = $this->get(route('admin.documenti.index', ['search' => 'contatore']));

    expect(eacIds($risposta))->toBe([$this->daApprovare->id]);
    $risposta->assertInertia(fn ($pagina) => $pagina->where('filters.name', 'contatore')->missing('filters.search'));
});

it('i numeri accanto a categorie e condomini contano solo l\'archivio', function () {
    $this->get(route('admin.documenti.index'))
        ->assertInertia(fn ($pagina) => $pagina
            ->where("documenti_per_categoria.{$this->verbali->id}", 4)
            ->where("documenti_per_condominio.{$this->gelsi->id}", 2)
            ->where("documenti_per_condominio.{$this->tigli->id}", 2)
            ->has('categorie')
        );
});

it('la card di un documento dice quante versioni di prima ha', function () {
    \App\Models\DocumentoVersione::withoutEvents(fn () => \App\Models\DocumentoVersione::query()->insert([
        'documento_id' => $this->pubblicato->id, 'path' => 'documenti/versioni/x.pdf', 'nome_originale' => 'Verbale.pdf',
        'mime_type' => 'application/pdf', 'file_size' => 10, 'impronta' => str_repeat('a', 64), 'sostituita_il' => now(),
    ]));

    $this->get(route('admin.documenti.index', ['sort' => 'name']))
        ->assertInertia(fn ($pagina) => $pagina
            ->where('documenti.3.id', $this->pubblicato->id)
            ->where('documenti.3.versioni_count', 1)
            ->where('documenti.0.versioni_count', 0)
        );
});

it('«Togli l\'approvazione» lo toglie dal portale e lo rimette fra «Da approvare», e il messaggio dice questo', function () {
    \Illuminate\Support\Facades\Bus::fake();
    SpatiePermission::firstOrCreate(['name' => Permission::APPROVE_ARCHIVE_DOCUMENTS->value, 'guard_name' => 'web']);
    $this->admin->givePermissionTo(Permission::APPROVE_ARCHIVE_DOCUMENTS->value);

    $this->from(route('admin.documenti.index'))
        ->put(route('admin.documenti.toggle-approval', $this->pubblicato))
        ->assertSessionHas('message', fn ($m) => $m['message'] === __('documenti.success_unapprove_document'));

    expect((bool) $this->pubblicato->fresh()->is_approved)->toBeFalse()
        ->and((bool) $this->pubblicato->fresh()->is_published)->toBeFalse();
    $this->get(route('admin.documenti.index'))
        ->assertInertia(fn ($pagina) => $pagina->where('conteggi_card.da_approvare', 2));

    // Approvarlo di nuovo lo ripubblica, con il messaggio di sempre.
    $this->from(route('admin.documenti.index'))
        ->put(route('admin.documenti.toggle-approval', $this->pubblicato))
        ->assertSessionHas('message', fn ($m) => $m['message'] === __('documenti.success_approve_document'));
    expect((bool) $this->pubblicato->fresh()->is_approved)->toBeTrue()
        ->and((bool) $this->pubblicato->fresh()->is_published)->toBeTrue();
});
