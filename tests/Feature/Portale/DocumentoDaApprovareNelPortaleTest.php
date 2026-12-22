<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Il documento caricato dal condòmino: il file nuovo torna da approvare, e chi l'ha caricato lo vede in attesa (19/12/2026)
 *
 * Due scelte del titolare sui documenti dell'archivio caricati dal portale.
 *
 * - **Il file nuovo torna da approvare.** Fino a oggi il condòmino con «Modifica propri documenti archivio» sostituiva il file di un documento già
 *   approvato e il documento restava pubblicato senza che lo studio lo rivedesse (Coda 303, decisione 127.2). Ora, quando cambia il file e chi
 *   modifica non ha «Pubblica documenti archivio» (lo stesso permesso che decide alla creazione, `CreateDocumentoRequest`), il documento torna non
 *   pubblicato e non approvato, e lo studio lo ritrova come un documento nuovo da approvare: il compito «Documento da approvare» nell'Action inbox,
 *   datato al giorno del file nuovo, l'evento della creazione (`NotifyAdminOfCreatedDocumento`), la riga del registro delle modifiche. Cambiare solo
 *   il nome, la descrizione o le cartelle non tocca l'approvazione; chi pubblica da sé non cambia comportamento.
 * - **Chi l'ha caricato lo vede in attesa, con «Da approvare»**, come la Coda 389 (decisione 262) per le segnalazioni e le comunicazioni: la regola
 *   dell'elenco è quella dello scaricamento (`DocumentoPolicy::view`), pubblicati e approvati più i propri in ogni stato. Vale nella pagina dei
 *   documenti, nelle cartelle, nella ricerca e nella Casa; un documento non ancora uscito non è «Nuovo» e non entra nei numeri dei nuovi. Il vicino
 *   dello stesso palazzo non lo vede, non lo conta e non lo scarica. Dopo «Salva» il messaggio dice che il documento aspetta lo studio.
 *
 * Marta e Gino abitano nel Condominio Via Roma 12. Marta carica e modifica i propri documenti, senza il permesso di pubblicare; Laura è lo studio.
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Events\Documenti\NotifyAdminOfCreatedDocumento;
use App\Models\Anagrafica;
use App\Models\CategoriaDocumento;
use App\Models\Condominio;
use App\Models\Documento;
use App\Models\Evento;
use App\Models\RegistroModifica;
use App\Models\User;
use App\Services\RegistroModifiche\ContestoDelRegistro;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    Event::fake([NotifyAdminOfCreatedDocumento::class]);
    $this->withoutVite();
    config(['kondomanager.disco_documenti' => 'local']);
    Storage::fake('local');
    Storage::disk('local')->put('documenti/ricevuta.pdf', '%PDF-1.4');
    ContestoDelRegistro::azzera();

    $this->roma = Condominio::factory()->create(['nome' => 'Condominio Via Roma 12']);
    $this->laura = User::factory()->create(['name' => 'Laura Studio', 'email_verified_at' => now()]);
    $this->laura->assignRole(Role::AMMINISTRATORE->value);
    $this->ricevute = CategoriaDocumento::create(['name' => 'Ricevute dei lavori', 'description' => 'Le ricevute delle ditte']);

    $this->marta = ddaCondomino('Marta Acciaioli', $this->roma, [Permission::CREATE_ARCHIVE_DOCUMENTS, Permission::EDIT_OWN_ARCHIVE_DOCUMENTS]);
    $this->gino = ddaCondomino('Gino Rossi', $this->roma);
});

function ddaCondomino(string $nome, Condominio $palazzo, array $permessi = []): User
{
    $user = User::factory()->create(['name' => $nome, 'email_verified_at' => now()]);
    $user->assignRole(Role::UTENTE->value);
    if ($permessi !== []) {
        $user->givePermissionTo(array_map(fn (Permission $p) => $p->value, $permessi));
    }
    Anagrafica::factory()->create(['user_id' => $user->id, 'nome' => $nome])->condomini()->attach($palazzo->id);

    return $user->fresh();
}

/** Un documento della cartella «Ricevute dei lavori» per Via Roma, caricato tanti giorni fa: di serie da Marta, approvato e pubblicato. */
function ddaDocumento($test, string $nome, ?User $autore = null, bool $approvato = true, bool $pubblicato = true, int $giorniFa = 40): Documento
{
    $d = Documento::create([
        'name' => $nome, 'description' => 'La ricevuta della ditta.', 'created_by' => ($autore ?? $test->marta)->id,
        'is_published' => $pubblicato, 'is_approved' => $approvato,
        'path' => 'documenti/ricevuta.pdf', 'mime_type' => 'application/pdf', 'file_size' => 1024,
    ]);
    $d->categorie()->attach($test->ricevute->id);
    $d->condomini()->attach($test->roma->id);
    $d->forceFill(['created_at' => now()->subDays($giorniFa), 'updated_at' => now()->subDays($giorniFa)])->saveQuietly();

    return $d->fresh();
}

/** Il corpo che la pagina di modifica del portale manda con un file nuovo (FormData), o senza (`$file` a false). */
function ddaModulo(Documento $d, array $campi = [], bool $file = true): array
{
    return $campi + [
        'name' => $d->name, 'description' => $d->description,
        'categorie' => $d->categorie()->pluck('categorie_documento.id')->all(), 'categorie_nel_modulo' => '1',
    ] + ($file ? ['file' => UploadedFile::fake()->create('ricevuta-corretta.pdf', 12, 'application/pdf')] : []);
}

/** Il compito «da moderare» ancora aperto del documento, o `null`. */
function ddaCompitoAperto(Documento $d): ?Evento
{
    return Evento::query()->where('tipo', 'da_moderare')->where('eventable_type', $d->getMorphClass())->where('eventable_id', $d->id)
        ->where('is_completed', false)->first();
}

/** @return array<string, mixed> */
function ddaProps($test, User $user, string $url): array
{
    return $test->actingAs($user)->get($url)->assertOk()->viewData('page')['props'];
}

// ─── Scelta 1: il file nuovo torna da approvare ──────────────────────────────────────────────

test('il file sostituito da chi non pubblica da sé torna da approvare, come un documento nuovo: compito di oggi, evento, registro', function () {
    $d = ddaDocumento($this, 'Ricevuta pulizia grondaie');
    expect(ddaCompitoAperto($d))->toBeNull();

    $this->actingAs($this->marta)->post(route('user.documenti.update', $d), ddaModulo($d))
        ->assertRedirect(route('user.categorie-documenti.index'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('message', ['type' => 'info', 'message' => __('documenti.success_update_document_in_moderation')]);

    $d->refresh();
    expect((bool) $d->is_approved)->toBeFalse()
        ->and((bool) $d->is_published)->toBeFalse()
        ->and((int) $d->created_by)->toBe($this->marta->id)
        ->and((int) $d->updated_by)->toBe($this->marta->id);

    // Lo studio lo trova dove trova un documento nuovo da approvare: il compito dell'Action inbox, datato al file nuovo e non al caricamento di
    // quaranta giorni fa, e l'evento della creazione, che avvisa chi pubblica i documenti.
    $compito = ddaCompitoAperto($d);
    expect($compito)->not->toBeNull()
        ->and($compito->title)->toBe('Documento da approvare — Ricevuta pulizia grondaie')
        ->and($compito->start_time->greaterThan(now()->subDay()))->toBeTrue();
    Event::assertDispatchedTimes(NotifyAdminOfCreatedDocumento::class, 1);
    Event::assertDispatched(NotifyAdminOfCreatedDocumento::class, fn (NotifyAdminOfCreatedDocumento $e) => $e->documento->is($d) && $e->fileCambiato
        && (int) $e->validated['created_by'] === $this->marta->id && ! array_key_exists('file', $e->validated));

    // Il registro delle modifiche dice che l'approvazione è stata tolta.
    $righe = RegistroModifica::query()->where('oggetto_tipo', 'documento')->where('oggetto_id', $d->id)->where('azione', 'modificata')->get();
    $approvazione = $righe->flatMap(fn (RegistroModifica $r) => $r->campi ?? [])->firstWhere('chiave', 'is_approved');
    expect($approvazione)->not->toBeNull()
        ->and([$approvazione['prima'], $approvazione['dopo']])->toBe(['Approvato', 'Non approvato'])
        ->and($righe->flatMap(fn (RegistroModifica $r) => $r->campi ?? [])->pluck('chiave')->all())->toContain('file');

    // Il vicino non lo vede più e non lo scarica.
    $this->actingAs($this->gino)->get(route('user.documenti.download', $d))->assertForbidden();
    expect(ddaProps($this, $this->gino, route('user.categorie-documenti.index'))['totale_documenti'])->toBe(0);
});

test('cambiare solo il nome, la descrizione o le cartelle non tocca l\'approvazione', function () {
    $d = ddaDocumento($this, 'Ricevuta pulizia grondaie');
    $altra = CategoriaDocumento::create(['name' => 'Lavori del 2026', 'description' => 'x']);

    $this->actingAs($this->marta)->post(route('user.documenti.update', $d), ddaModulo($d, [
        'name' => 'Ricevuta grondaie, scala B', 'description' => 'Con la data giusta.', 'categorie' => [$this->ricevute->id, $altra->id],
    ], file: false))
        ->assertRedirect(route('user.categorie-documenti.index'))
        ->assertSessionHas('message', ['type' => 'success', 'message' => __('documenti.success_update_document')]);

    $d->refresh();
    expect($d->name)->toBe('Ricevuta grondaie, scala B')
        ->and((bool) $d->is_approved)->toBeTrue()
        ->and((bool) $d->is_published)->toBeTrue()
        ->and(ddaCompitoAperto($d))->toBeNull();
    Event::assertNotDispatched(NotifyAdminOfCreatedDocumento::class);
    $this->actingAs($this->gino)->get(route('user.documenti.download', $d))->assertOk();
});

test('chi pubblica da sé sostituisce il file e il documento resta pubblicato e approvato', function () {
    $this->marta->givePermissionTo(Permission::PUBLISH_ARCHIVE_DOCUMENTS->value);
    $d = ddaDocumento($this, 'Ricevuta pulizia grondaie');
    $prima = $d->path;

    $this->actingAs($this->marta->fresh())->post(route('user.documenti.update', $d), ddaModulo($d))
        ->assertRedirect(route('user.categorie-documenti.index'))
        ->assertSessionHas('message', ['type' => 'success', 'message' => __('documenti.success_update_document')]);

    $d->refresh();
    expect($d->path)->not->toBe($prima)
        ->and((bool) $d->is_approved)->toBeTrue()
        ->and((bool) $d->is_published)->toBeTrue()
        ->and(ddaCompitoAperto($d))->toBeNull();
    Event::assertNotDispatched(NotifyAdminOfCreatedDocumento::class);
});

test('il compito torna anche se lo studio aveva chiuso a mano quello del primo caricamento', function () {
    // Marta carica dal portale: il documento nasce da approvare, con il suo compito.
    $this->actingAs($this->marta)->post(route('user.documenti.store'), [
        'name' => 'Ricevuta pulizia grondaie', 'description' => 'La ricevuta della ditta.', 'categorie' => [$this->ricevute->id],
        'condomini_ids' => [$this->roma->id], 'is_private' => false,
        'file' => UploadedFile::fake()->create('ricevuta.pdf', 12, 'application/pdf'),
    ])->assertSessionHasNoErrors();
    $d = Documento::query()->latest('id')->firstOrFail();
    $primo = ddaCompitoAperto($d);
    expect($primo)->not->toBeNull();

    // Lo studio risponde «Fatto» al compito, poi approva il documento.
    $primo->forceFill(['is_completed' => true, 'completed_at' => now()])->save();
    $this->actingAs($this->laura)->put(route('admin.documenti.toggle-approval', $d))->assertRedirect();
    expect((bool) $d->fresh()->is_approved)->toBeTrue()
        ->and(ddaCompitoAperto($d))->toBeNull();

    // Il giorno dopo Marta sostituisce il file: è una cosa nuova, e il compito torna.
    $this->travel(1)->days();
    $this->actingAs($this->marta)->post(route('user.documenti.update', $d), ddaModulo($d->fresh()))->assertSessionHasNoErrors();

    expect((bool) $d->fresh()->is_approved)->toBeFalse()
        ->and(ddaCompitoAperto($d))->not->toBeNull();
});

// ─── Scelta 2: chi l'ha caricato lo vede in attesa, con «Da approvare» ──────────────────────

test('dopo «Salva» il messaggio dice che il documento aspetta lo studio; chi pubblica da sé ha il messaggio di sempre', function () {
    // Le due chiavi nuove ci sono, nelle quattro lingue, e dicono «In attesa dello studio» con le parole del segno di ogni lingua.
    foreach (['it', 'en', 'es', 'pt'] as $lingua) {
        foreach (['success_create_document_in_moderation', 'success_update_document_in_moderation'] as $chiave) {
            $frase = trans("documenti.{$chiave}", [], $lingua);
            expect($frase)->not->toBe("documenti.{$chiave}")
                ->and($frase)->toContain(trans('portale.documenti.in_attesa', [], $lingua));
        }
    }

    $corpo = fn (string $nome) => [
        'name' => $nome, 'description' => 'La ricevuta della ditta.', 'categorie' => [$this->ricevute->id],
        'condomini_ids' => [$this->roma->id], 'is_private' => false,
        'file' => UploadedFile::fake()->create('ricevuta.pdf', 12, 'application/pdf'),
    ];

    $this->actingAs($this->marta)->post(route('user.documenti.store'), $corpo('Ricevuta pulizia grondaie'))
        ->assertRedirect(route('user.categorie-documenti.index'))
        ->assertSessionHas('message', ['type' => 'info', 'message' => __('documenti.success_create_document_in_moderation')]);
    expect((bool) Documento::query()->latest('id')->firstOrFail()->is_approved)->toBeFalse();

    $this->marta->givePermissionTo(Permission::PUBLISH_ARCHIVE_DOCUMENTS->value);
    $this->actingAs($this->marta->fresh())->post(route('user.documenti.store'), $corpo('Ricevuta del giardiniere'))
        ->assertRedirect(route('user.categorie-documenti.index'))
        ->assertSessionHas('message', ['type' => 'success', 'message' => __('documenti.success_create_document')]);
});

test('chi l\'ha caricato vede il suo documento in attesa, con «In attesa dello studio»: nella pagina, nella cartella, nella ricerca e nella Casa, e lo scarica', function () {
    $pubblico = ddaDocumento($this, 'Ricevuta del giardiniere', autore: $this->laura, giorniFa: 3);
    $this->actingAs($this->marta)->post(route('user.documenti.store'), [
        'name' => 'Ricevuta pulizia grondaie', 'description' => 'La ricevuta della ditta.', 'categorie' => [$this->ricevute->id],
        'condomini_ids' => [$this->roma->id], 'is_private' => false,
        'file' => UploadedFile::fake()->create('ricevuta.pdf', 12, 'application/pdf'),
    ])->assertSessionHasNoErrors();
    $suo = Documento::query()->latest('id')->firstOrFail();

    $pagina = ddaProps($this, $this->marta, route('user.categorie-documenti.index'));
    $nuovi = collect($pagina['nuovi'])->keyBy('id');
    expect($pagina['totale_documenti'])->toBe(2)
        ->and($nuovi->keys()->all())->toBe([$suo->id, $pubblico->id])
        ->and($nuovi[$suo->id])->toMatchArray(['stato' => 'da_approvare', 'nuovo' => false])
        ->and($nuovi[$pubblico->id])->toMatchArray(['stato' => null, 'nuovo' => true])
        // La cartella conta anche il suo; i nuovi e il numero del menu no: un documento che aspetta lo studio non è una cosa nuova da aprire.
        ->and($pagina['cartelle'])->toHaveCount(1)
        ->and($pagina['cartelle'][0])->toMatchArray(['documenti' => 2, 'nuovi' => 1])
        ->and($pagina['conteggi_menu']['documenti'])->toBe(1);

    $cercati = ddaProps($this, $this->marta, route('user.categorie-documenti.index', ['cerca' => 'grondaie']))['risultati'];
    expect(collect($cercati)->pluck('stato', 'id')->all())->toBe([$suo->id => 'da_approvare']);

    $cartella = ddaProps($this, $this->marta, route('user.categorie-documenti.show', $this->ricevute));
    expect(collect($cartella['documenti'])->pluck('stato', 'id')->all())->toBe([$suo->id => 'da_approvare', $pubblico->id => null]);

    $casa = ddaProps($this, $this->marta, route('user.dashboard'));
    expect(collect($casa['documenti'])->pluck('stato', 'id')->all())->toBe([$suo->id => 'da_approvare', $pubblico->id => null])
        ->and($casa['linguette']['documenti'])->toBe(1);

    $this->actingAs($this->marta)->get(route('user.documenti.download', $suo))->assertOk();
});

test('un altro condòmino dello stesso palazzo non vede il documento in attesa, non lo conta e non lo scarica', function () {
    $pubblico = ddaDocumento($this, 'Ricevuta del giardiniere', autore: $this->laura, giorniFa: 3);
    $soloSuo = CategoriaDocumento::create(['name' => 'Preventivi', 'description' => 'x']);
    $this->actingAs($this->marta)->post(route('user.documenti.store'), [
        'name' => 'Ricevuta pulizia grondaie', 'description' => 'La ricevuta della ditta.', 'categorie' => [$this->ricevute->id, $soloSuo->id],
        'condomini_ids' => [$this->roma->id], 'is_private' => false,
        'file' => UploadedFile::fake()->create('ricevuta.pdf', 12, 'application/pdf'),
    ])->assertSessionHasNoErrors();
    $suo = Documento::query()->latest('id')->firstOrFail();

    $pagina = ddaProps($this, $this->gino, route('user.categorie-documenti.index'));
    expect($pagina['totale_documenti'])->toBe(1)
        ->and(collect($pagina['nuovi'])->pluck('id')->all())->toBe([$pubblico->id])
        ->and(collect($pagina['cartelle'])->map(fn ($c) => [$c['nome'], $c['documenti'], $c['nuovi']])->all())->toBe([['Ricevute dei lavori', 1, 1]])
        ->and($pagina['conteggi_menu']['documenti'])->toBe(1)
        ->and(ddaProps($this, $this->gino, route('user.categorie-documenti.index', ['cerca' => 'grondaie']))['risultati'])->toBe([])
        ->and(collect(ddaProps($this, $this->gino, route('user.categorie-documenti.show', $this->ricevute))['documenti'])->pluck('id')->all())
        ->toBe([$pubblico->id]);
    // La cartella che ha solo il suo, per Gino non c'è.
    $this->actingAs($this->gino)->get(route('user.categorie-documenti.show', $soloSuo))->assertNotFound();

    $casa = ddaProps($this, $this->gino, route('user.dashboard'));
    expect(collect($casa['documenti'])->pluck('id')->all())->toBe([$pubblico->id])
        ->and($casa['linguette']['documenti'])->toBe(1)
        ->and($casa['conteggi']['documenti'])->toBe(1);

    $this->actingAs($this->gino)->get(route('user.documenti.download', $suo))->assertForbidden();
});

test('la regola è quella dello scaricamento: i propri in ogni stato, «Bozza» quando lo studio l\'ha approvato e non pubblicato', function () {
    $bozza = ddaDocumento($this, 'Ricevuta tenuta in bozza', approvato: true, pubblicato: false, giorniFa: 2);
    $delVicino = ddaDocumento($this, 'Ricevuta del vicino', autore: $this->gino, approvato: false, pubblicato: false, giorniFa: 2);

    $marta = collect(ddaProps($this, $this->marta, route('user.categorie-documenti.index'))['nuovi'])->pluck('stato', 'id')->all();
    expect($marta)->toBe([$bozza->id => 'bozza'])
        ->and(collect(ddaProps($this, $this->gino, route('user.categorie-documenti.index'))['nuovi'])->pluck('stato', 'id')->all())
        ->toBe([$delVicino->id => 'da_approvare']);
    $this->actingAs($this->marta)->get(route('user.documenti.download', $bozza))->assertOk();
    $this->actingAs($this->marta)->get(route('user.documenti.download', $delVicino))->assertForbidden();
});

test('la mail allo studio di un documento tornato da approvare dice che il file è cambiato, non che il documento è nuovo', function () {
    $d = ddaDocumento($this, 'Ricevuta pulizia grondaie', $this->marta, approvato: false, pubblicato: false);

    $nuovo = (new \App\Notifications\Documenti\ApproveDocumentoNotification($d))->toMail($this->laura);
    $cambiato = (new \App\Notifications\Documenti\ApproveDocumentoNotification($d, fileCambiato: true))->toMail($this->laura);

    expect($nuovo->subject)->toBe(__('notifications.approve_document.subject'))
        ->and($nuovo->introLines[0])->toContain('nuovo documento')
        ->and($cambiato->subject)->toBe('Documento archivio da approvare di nuovo: il file è cambiato')
        ->and($cambiato->introLines[0])->toBe("L'utente Marta Acciaioli ha cambiato il file di un documento in archivio che era già approvato: è tornato da approvare.");
});

test('Coda 1156 (b) — il documento caricato dal portale è, nell\'elenco dello studio, di chi l\'ha caricato e non dello studio', function () {
    $this->actingAs($this->marta)->post(route('user.documenti.store'), [
        'name' => 'Ricevuta pulizia grondaie', 'description' => 'La ricevuta della ditta.', 'categorie' => [$this->ricevute->id],
        'condomini_ids' => [$this->roma->id], 'is_private' => false,
        'file' => UploadedFile::fake()->create('ricevuta.pdf', 12, 'application/pdf'),
    ])->assertSessionHasNoErrors();
    $d = Documento::query()->latest('id')->firstOrFail();
    expect($d->created_by)->toBe($this->marta->id);

    // La card dello studio legge `created_by.user.name` (`CardDocumentoStudio.vue`, «Caricato il … da …»).
    $this->actingAs($this->laura)->get(route('admin.documenti.index'))
        ->assertOk()
        ->assertInertia(fn ($pagina) => $pagina->where('documenti', fn ($documenti) => collect($documenti)
            ->firstWhere('id', $d->id)['created_by']['user']['name'] === 'Marta Acciaioli'));
});
