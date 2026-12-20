<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # I documenti del portale (1.13.0-beta.5, tappa 12)
 *
 * Marta e Gino nel Condominio Via Roma 12, Luigi in Via Roma e in Via dei Pini 3; Laura dello studio ha il pannello e un'anagrafica in Via Roma.
 * - La pagina ha le prop di `PaginaDocumenti`: le cartelle in ordine di nome, le vuote nascoste (700), i nuovi degli ultimi 30 giorni (P9), il totale
 *   senza doppioni; il documento in «Bilanci» e in «Verbali» compare una volta, con «Bilanci», fra i nuovi e nella ricerca (P11), e in tutte e due
 *   le cartelle quando si aprono.
 * - **Il riservato non si vede mai**: il documento privato (non pubblicato), quello non approvato, quello mandato al solo Gino e quello dei Pini
 *   non sono nelle righe, nei numeri, nella ricerca, nel menu; con l'id nell'indirizzo lo scaricamento è negato (403) e la cartella è un 404.
 * - La cartella manda tutti i documenti, senza pagine (P12); il palazzo non suo nell'indirizzo è un 404.
 * - Il numero del menu conta i nuovi del solo palazzo scelto (1494).
 * - Chi ha il pannello vede nel portale solo ciò che vede un condòmino (D3 della tappa 11); lo scaricamento resta della policy. Dal 19/12/2026 la
 *   regola del condòmino comprende i propri non ancora usciti, con «Bozza» o «Da approvare» (`DocumentoDaApprovareNelPortaleTest`): i riservati di
 *   qui li carica Laura, e li vede solo lei.
 * - Tappa 16: «Carica documento» in alto (dalla cartella con la cartella già scelta) e «Modifica» nella scheda solo a chi il controller apre il
 *   modulo: «Crea documenti archivio» per il primo, l'autore o il perimetro per il secondo; mai un indirizzo che porta a un 403.
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\CategoriaDocumento;
use App\Models\Condominio;
use App\Models\Documento;
use App\Models\User;
use App\Support\Portale\TestoDelPortale;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->withoutVite();

    $this->roma = Condominio::factory()->create(['nome' => 'Condominio Via Roma 12']);
    $this->pini = Condominio::factory()->create(['nome' => 'Condominio Via dei Pini 3']);
    $this->marta = pdoCondomino('marta@example.com', 'Marta Acciaioli', [$this->roma]);
    $this->gino = pdoCondomino('gino@example.com', 'Gino Rossi', [$this->roma]);
    $this->luigi = pdoCondomino('luigi@example.com', 'Luigi Verdi', [$this->roma, $this->pini]);
    $this->admin = User::factory()->create(['name' => 'Laura Studio', 'email' => 'laura@example.com', 'email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);

    $this->bilanci = CategoriaDocumento::where('name', 'Bilanci')->firstOrFail();
    $this->verbali = CategoriaDocumento::where('name', 'Verbali')->firstOrFail();
    $this->contratti = CategoriaDocumento::where('name', 'Contratti')->firstOrFail();
});

function pdoCondomino(string $email, string $nome, array $palazzi): User
{
    $user = User::factory()->create(['name' => $nome, 'email' => $email, 'email_verified_at' => now()]);
    $user->assignRole(Role::UTENTE->value);
    Anagrafica::create(['user_id' => $user->id, 'nome' => $nome, 'indirizzo' => 'Via Roma 12', 'email' => null])
        ->condomini()->attach(array_map(fn (Condominio $c) => $c->id, $palazzi));

    return $user->fresh();
}

/** Un documento dell'archivio, pubblicato e approvato, per i palazzi dati (o per le persone date), caricato tanti giorni fa. */
function pdoDocumento(string $nome, array $cartelle, array $palazzi, int $giorniFa = 2, array $campi = [], array $persone = []): Documento
{
    $d = Documento::create($campi + [
        'name' => $nome, 'description' => 'Documento di prova.', 'path' => 'documenti/' . md5($nome) . '.pdf', 'mime_type' => 'application/pdf',
        'file_size' => 2048, 'created_by' => User::where('email', 'laura@example.com')->value('id'), 'is_published' => true, 'is_approved' => true,
    ]);
    $d->categorie()->attach(array_map(fn (CategoriaDocumento $c) => $c->id, $cartelle));
    $d->condomini()->attach(array_map(fn (Condominio $c) => $c->id, $palazzi));
    if ($persone !== []) {
        $d->anagrafiche()->attach(array_map(fn (User $u) => $u->anagrafica->id, $persone));
    }
    $d->forceFill(['created_at' => now()->subDays($giorniFa)])->saveQuietly();

    return $d->fresh();
}

// Il giorno del caricamento come lo scrive il server, nel fuso dell'installazione: fra mezzanotte e l'una in Italia il giorno UTC è quello prima.
function pdoGiorno(int $giorniFa): string
{
    return TestoDelPortale::giorno(now()->subDays($giorniFa));
}

function pdoPagina($test, User $user, array $query = []): array
{
    $pagina = $test->actingAs($user)->get(route('user.categorie-documenti.index', $query))->assertOk()->viewData('page');
    expect($pagina['component'])->toBe('portale/documenti/Documenti');

    return $pagina['props'];
}

function pdoCartella($test, User $user, CategoriaDocumento $cartella, array $query = []): array
{
    $pagina = $test->actingAs($user)->get(route('user.categorie-documenti.show', ['categoriaDocumento' => $cartella->id] + $query))->assertOk()
        ->viewData('page');
    expect($pagina['component'])->toBe('portale/documenti/Cartella');

    return $pagina['props'];
}

/** I documenti che nessuno in Via Roma deve vedere tranne chi li riceve: il privato, quello in attesa, quello di Gino, quello dei Pini. */
function pdoRiservati($test): array
{
    return [
        'privato' => pdoDocumento('Bilancio privato dello studio', [$test->contratti], [$test->roma], campi: ['is_published' => false]),
        'in_attesa' => pdoDocumento('Bilancio non approvato', [$test->contratti], [$test->roma], campi: ['is_approved' => false]),
        'di_gino' => pdoDocumento('Bilancio della causa di Gino', [$test->contratti], [$test->roma], persone: [$test->gino]),
        'dei_pini' => pdoDocumento('Bilancio dei Pini', [$test->contratti], [$test->pini]),
    ];
}

test('la pagina ha le prop di PaginaDocumenti: cartelle in ordine di nome, nuovi a 30 giorni, il documento in due cartelle una volta sola', function () {
    $verbale = pdoDocumento('Verbale che approva il bilancio', [$this->verbali, $this->bilanci], [$this->roma], giorniFa: 3);
    $vecchio = pdoDocumento('Regolamento di condominio', [$this->verbali], [$this->roma], giorniFa: 45, campi: ['description' => null,
        'path' => 'documenti/regolamento.docx', 'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']);
    $foglio = pdoDocumento('Riparto acqua', [$this->bilanci], [$this->roma], giorniFa: 10, campi: ['path' => 'documenti/riparto.xlsx',
        'mime_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'file_size' => 5120]);

    $props = pdoPagina($this, $this->marta);

    expect($props)->toHaveKeys(['palazzi', 'scelto', 'palazzo', 'cerca', 'totale_documenti', 'nuovi', 'cartelle', 'risultati', 'conteggi_menu'])
        // L'ultimo caricamento e l'altro palazzo nel vuoto non arrivano più: nessuna pagina li leggeva (decisione 1538 (8), tappa 16).
        ->and($props)->not->toHaveKey('ultimo_caricamento')
        ->and($props)->not->toHaveKey('altro_condominio')
        ->and($props['palazzo'])->toBe('Condominio Via Roma 12')
        ->and($props['cerca'])->toBe('')
        ->and($props['totale_documenti'])->toBe(3)
        ->and($props['risultati'])->toBe([])
        ->and($props['conteggi_menu'])->toBe(['assemblee' => 0, 'documenti' => 2])
        ->and($props['conteggi'])->toBe(['assemblee' => 0, 'documenti' => 2]);
    // I nuovi: il verbale una volta, con la prima cartella in ordine di nome (P11); il regolamento di 45 giorni fa no.
    expect(collect($props['nuovi'])->pluck('id')->all())->toBe([$verbale->id, $foglio->id])
        ->and($props['nuovi'][0])->toBe([
            'id' => $verbale->id, 'nome' => 'Verbale che approva il bilancio', 'descrizione' => 'Documento di prova.', 'tipo' => 'pdf', 'peso' => 2048,
            'caricato_il' => pdoGiorno(3), 'nuovo' => true, 'cartella_id' => $this->bilanci->id, 'cartella_nome' => 'Bilanci',
            'scarica_url' => route('user.documenti.download', $verbale->id),
            // Tappa 16: Marta, condòmina con i permessi di serie, non cambia il documento dello studio.
            'modifica_href' => null,
            // Uscito: nessun segno. «Da approvare» o «Bozza» solo sui propri non ancora usciti (19/12/2026).
            'stato' => null,
        ])
        ->and($props['nuovi'][1]['tipo'])->toBe('foglio');
    // Le cartelle: in ordine di nome, ognuna conta i suoi (il verbale in tutte e due); «Contratti» è vuota e non c'è.
    expect($props['cartelle'])->toBe([
        ['id' => $this->bilanci->id, 'nome' => 'Bilanci', 'descrizione' => 'Documenti relativi ai bilanci economici', 'documenti' => 2, 'nuovi' => 2,
            'href' => route('user.categorie-documenti.show', ['categoriaDocumento' => $this->bilanci->id, 'condominio' => $this->roma->id])],
        ['id' => $this->verbali->id, 'nome' => 'Verbali', 'descrizione' => 'Verbali delle assemblee e riunioni', 'documenti' => 2, 'nuovi' => 1,
            'href' => route('user.categorie-documenti.show', ['categoriaDocumento' => $this->verbali->id, 'condominio' => $this->roma->id])],
    ]);

    // Dentro le cartelle il verbale c'è in tutte e due, con la cartella aperta; il regolamento senza descrizione è un documento di testo.
    $verbali = pdoCartella($this, $this->marta, $this->verbali);
    expect(collect($verbali['documenti'])->pluck('id')->all())->toBe([$verbale->id, $vecchio->id])
        ->and(collect($verbali['documenti'])->pluck('cartella_nome')->unique()->all())->toBe(['Verbali'])
        ->and($verbali['documenti'][1])->toMatchArray(['descrizione' => null, 'tipo' => 'testo', 'nuovo' => false])
        ->and(collect(pdoCartella($this, $this->marta, $this->bilanci)['documenti'])->pluck('id')->all())->toBe([$verbale->id, $foglio->id]);
});

test('il riservato non si vede mai: né nelle righe, né nei numeri, né nella ricerca, né con l\'id nell\'indirizzo', function () {
    $pubblico = pdoDocumento('Bilancio consuntivo 2026', [$this->bilanci], [$this->roma]);
    $riservati = pdoRiservati($this);

    $props = pdoPagina($this, $this->marta);
    $cercati = pdoPagina($this, $this->marta, ['cerca' => 'Bilancio']);

    expect($props['totale_documenti'])->toBe(1)
        ->and(collect($props['nuovi'])->pluck('id')->all())->toBe([$pubblico->id])
        ->and(collect($props['cartelle'])->pluck('nome')->all())->toBe(['Bilanci'])
        ->and($props['conteggi_menu']['documenti'])->toBe(1)
        ->and(collect($cercati['risultati'])->pluck('id')->all())->toBe([$pubblico->id]);
    // «Contratti» ha solo documenti riservati per Marta: è un 404, non una cartella vuota.
    $this->actingAs($this->marta)->get(route('user.categorie-documenti.show', $this->contratti))->assertNotFound();
    foreach ($riservati as $chi => $documento) {
        $this->actingAs($this->marta)->get(route('user.documenti.download', $documento))->assertForbidden();
    }

    // Gino vede il suo, solo lui; Luigi vede quello dei Pini solo nei Pini.
    expect(collect(pdoCartella($this, $this->gino, $this->contratti)['documenti'])->pluck('id')->all())->toBe([$riservati['di_gino']->id])
        ->and(collect(pdoPagina($this, $this->luigi)['nuovi'])->pluck('id')->all())->toBe([$pubblico->id])
        ->and(collect(pdoPagina($this, $this->luigi, ['condominio' => $this->pini->id])['nuovi'])->pluck('id')->all())->toBe([$riservati['dei_pini']->id]);
});

test('la ricerca guarda il nome, la descrizione e la cartella, dopo la regola di chi vede che cosa', function () {
    $acqua = pdoDocumento('Riparto acqua', [$this->bilanci], [$this->roma], campi: ['description' => 'Letture dei contatori di novembre']);
    $verbale = pdoDocumento('Assemblea del 12 ottobre', [$this->verbali], [$this->roma], giorniFa: 60);
    pdoDocumento('Contatori del vicino', [$this->bilanci], [$this->roma], persone: [$this->gino]);

    expect(collect(pdoPagina($this, $this->marta, ['cerca' => 'contatori'])['risultati'])->pluck('id')->all())->toBe([$acqua->id])
        ->and(collect(pdoPagina($this, $this->marta, ['cerca' => 'verbali'])['risultati'])->pluck('id')->all())->toBe([$verbale->id])
        ->and(pdoPagina($this, $this->marta, ['cerca' => 'vicino'])['risultati'])->toBe([])
        ->and(pdoPagina($this, $this->marta, ['cerca' => '  acqua '])['cerca'])->toBe('acqua')
        // Nella cartella si cerca nel nome e nella descrizione.
        ->and(collect(pdoCartella($this, $this->marta, $this->bilanci, ['cerca' => 'novembre'])['documenti'])->pluck('id')->all())->toBe([$acqua->id])
        ->and(pdoCartella($this, $this->marta, $this->bilanci, ['cerca' => 'vicino'])['documenti'])->toBe([]);
});

test('la cartella manda tutti i documenti senza pagine; il palazzo non suo è un 404, il ritorno porta il palazzo scelto', function () {
    foreach (range(1, 14) as $n) {
        pdoDocumento("Verbale numero {$n}", [$this->verbali], [$this->roma], giorniFa: $n);
    }

    $props = pdoCartella($this, $this->luigi, $this->verbali);

    expect($props)->toHaveKeys(['palazzo', 'cartella', 'cerca', 'documenti', 'documenti_href', 'conteggi_menu'])
        ->and($props['documenti'])->toHaveCount(14)
        ->and($props['documenti'][0]['nome'])->toBe('Verbale numero 1')
        ->and($props['cartella'])->toBe(['id' => $this->verbali->id, 'nome' => 'Verbali', 'descrizione' => 'Verbali delle assemblee e riunioni'])
        ->and($props['palazzo'])->toBe('Condominio Via Roma 12')
        ->and($props['documenti_href'])->toBe(route('user.categorie-documenti.index', ['condominio' => $this->roma->id]));
    // Nei Pini la cartella non ha niente per Luigi.
    $this->actingAs($this->luigi)->get(route('user.categorie-documenti.show', ['categoriaDocumento' => $this->verbali->id, 'condominio' => $this->pini->id]))
        ->assertNotFound();
    // Un palazzo non suo: 404, dal telaio, su tutte e due le pagine.
    $this->actingAs($this->marta)->get(route('user.categorie-documenti.index', ['condominio' => $this->pini->id]))->assertNotFound();
    $this->actingAs($this->marta)->get(route('user.categorie-documenti.show', ['categoriaDocumento' => $this->verbali->id, 'condominio' => $this->pini->id]))
        ->assertNotFound();
});

test('il palazzo scelto: il vuoto propone l\'altro palazzo, e il numero del menu conta solo il palazzo scelto (1494)', function () {
    pdoDocumento('Polizza dei Pini', [$this->contratti], [$this->pini]);
    pdoDocumento('Preventivo dei Pini', [$this->bilanci], [$this->pini]);
    pdoDocumento('Verbale di Via Roma', [$this->verbali], [$this->roma]);
    pdoDocumento('Verbale vecchio di Via Roma', [$this->verbali], [$this->roma], giorniFa: 90);

    $roma = pdoPagina($this, $this->luigi, ['condominio' => $this->roma->id]);
    $pini = pdoPagina($this, $this->luigi, ['condominio' => $this->pini->id]);

    expect($roma['conteggi_menu']['documenti'])->toBe(1)
        ->and($roma['totale_documenti'])->toBe(2)
        ->and($pini['conteggi_menu']['documenti'])->toBe(2)
        ->and($pini['totale_documenti'])->toBe(2)
        // Il palazzo resta in sessione: la Casa dice lo stesso numero della pagina.
        ->and($this->actingAs($this->luigi)->get(route('user.dashboard'))->viewData('page')['props']['conteggi']['documenti'])->toBe(2);

    $vuoto = pdoCondomino('ugo@example.com', 'Ugo Neri', [$this->roma, $this->pini]);
    Documento::query()->whereHas('condomini', fn ($q) => $q->where('condomini.id', $this->roma->id))->get()->each->delete();
    // Il vuoto del palazzo scelto non propone più l'altro palazzo (decisione 1538 (8)).
    $nelVuoto = pdoPagina($this, $vuoto, ['condominio' => $this->roma->id]);
    expect($nelVuoto['totale_documenti'])->toBe(0)
        ->and($nelVuoto)->not->toHaveKey('altro_condominio');
});

test('chi ha il pannello e un\'anagrafica vede nel portale solo ciò che vede un condòmino; senza il permesso dell\'archivio la pagina è negata', function () {
    Anagrafica::create(['user_id' => $this->admin->id, 'nome' => 'Laura Studio', 'indirizzo' => 'Via Roma 12'])->condomini()->attach($this->roma->id);
    $pubblico = pdoDocumento('Bilancio consuntivo 2026', [$this->bilanci], [$this->roma]);
    $riservati = pdoRiservati($this);

    $props = pdoPagina($this, $this->admin->fresh());

    // Dal 19/12/2026 la regola del condòmino mostra anche i propri non ancora usciti, con il loro segno (come la Coda 389 per le segnalazioni e le
    // comunicazioni): il documento non pubblicato e quello non approvato li ha caricati Laura, e nel portale li vede lei, «Bozza» e «Da approvare».
    // Quello mandato al solo Gino e quello dei Pini no; il numero del menu conta solo il pubblico, l'unico uscito.
    expect($props['totale_documenti'])->toBe(3)
        ->and(collect($props['nuovi'])->pluck('stato', 'id')->all())->toEqual([
            $pubblico->id => null, $riservati['privato']->id => 'bozza', $riservati['in_attesa']->id => 'da_approvare',
        ])
        ->and($props['conteggi_menu']['documenti'])->toBe(1)
        ->and(collect(pdoCartella($this, $this->admin->fresh(), $this->contratti)['documenti'])->pluck('id')->all())
        ->toEqualCanonicalizing([$riservati['privato']->id, $riservati['in_attesa']->id]);

    // Senza «Visualizza documenti archivio» la pagina è negata, come prima, e nella Casa il riquadro non c'è.
    $senza = User::factory()->create(['email_verified_at' => now()]);
    Anagrafica::create(['user_id' => $senza->id, 'nome' => 'Senza Permessi', 'indirizzo' => 'Via Roma 12'])->condomini()->attach($this->roma->id);
    $this->actingAs($senza->fresh())->get(route('user.categorie-documenti.index'))->assertForbidden();
    expect($this->actingAs($senza->fresh())->get(route('user.dashboard'))->assertOk()->viewData('page')['props']['documenti'])->toBeNull();
});

test('tappa 16: «Carica documento» in alto e «Modifica» nella scheda solo a chi il controller apre il modulo: il permesso, l\'autore, il perimetro', function () {
    $bilancio = pdoDocumento('Bilancio consuntivo 2026', [$this->bilanci], [$this->roma]);
    $foto = pdoDocumento('Foto del cortile allagato', [$this->bilanci], [$this->roma], campi: ['created_by' => $this->marta->id]);
    $regolamento = pdoDocumento('Regolamento comune ai due palazzi', [$this->bilanci], [$this->roma, $this->pini]);
    $modifiche = fn (User $u) => collect(pdoCartella($this, $u->fresh(), $this->bilanci)['documenti'])->pluck('modifica_href', 'id')->all();

    // Marta con i permessi di serie del condòmino: né «Carica documento» né «Modifica», neanche sulla foto che ha caricato lei.
    $pagina = pdoPagina($this, $this->marta);
    expect($pagina['carica_href'])->toBeNull()
        ->and(pdoCartella($this, $this->marta, $this->bilanci)['carica_href'])->toBeNull()
        ->and(collect($pagina['nuovi'])->pluck('modifica_href')->filter()->all())->toBe([])
        ->and(array_filter($modifiche($this->marta)))->toBe([]);

    // «Crea documenti archivio»: dalla pagina senza cartella (il modulo la chiede), dalla cartella con la cartella; i due moduli si aprono.
    $this->marta->givePermissionTo(Permission::CREATE_ARCHIVE_DOCUMENTS->value);
    $marta = $this->marta->fresh();
    expect(pdoPagina($this, $marta)['carica_href'])->toBe(route('user.documenti.create'))
        ->and(pdoCartella($this, $marta, $this->bilanci)['carica_href'])->toBe(route('user.documenti.create', ['categoria' => $this->bilanci->id]));
    $senza = $this->actingAs($marta)->get(route('user.documenti.create'))->assertOk()->viewData('page');
    $dalla = $this->actingAs($marta)->get(route('user.documenti.create', ['categoria' => $this->bilanci->id]))->assertOk()->viewData('page');
    expect($senza['component'])->toBe('documenti/user/DocumentiNew')
        ->and($senza['props']['categoria'])->toBeNull()
        ->and($dalla['props']['categoria'])->toBe($this->bilanci->id);

    // «Modifica propri documenti archivio»: solo la foto caricata da lei, anche fra i nuovi; il modulo si apre, quello del bilancio risponde 403.
    $marta->givePermissionTo(Permission::EDIT_OWN_ARCHIVE_DOCUMENTS->value);
    expect($modifiche($marta))->toEqual([$bilancio->id => null, $foto->id => route('user.documenti.edit', $foto->id), $regolamento->id => null])
        ->and(collect(pdoPagina($this, $marta->fresh())['nuovi'])->pluck('modifica_href', 'id')->filter()->all())
        ->toBe([$foto->id => route('user.documenti.edit', $foto->id)]);
    $this->actingAs($marta->fresh())->get(route('user.documenti.edit', $foto->id))->assertOk();
    $this->actingAs($marta->fresh())->get(route('user.documenti.edit', $bilancio->id))->assertForbidden();

    // «Modifica documenti archivio» senza pannello vale nel perimetro: Luigi, a Roma e ai Pini, cambia anche il regolamento dei due palazzi; Gino,
    // solo a Roma, il bilancio e la foto ma non il regolamento.
    $this->luigi->givePermissionTo(Permission::EDIT_ARCHIVE_DOCUMENTS->value);
    $this->gino->givePermissionTo(Permission::EDIT_ARCHIVE_DOCUMENTS->value);
    expect($modifiche($this->luigi)[$regolamento->id])->toBe(route('user.documenti.edit', $regolamento->id))
        ->and($modifiche($this->gino))->toEqual([
            $bilancio->id => route('user.documenti.edit', $bilancio->id), $foto->id => route('user.documenti.edit', $foto->id), $regolamento->id => null,
        ]);
    $this->actingAs($this->luigi->fresh())->get(route('user.documenti.edit', $regolamento->id))->assertOk();
    $this->actingAs($this->gino->fresh())->get(route('user.documenti.edit', $regolamento->id))->assertForbidden();

    // Laura dello studio, con il pannello e un'anagrafica a Roma: «Carica documento» e «Modifica» su tutti.
    Anagrafica::create(['user_id' => $this->admin->id, 'nome' => 'Laura Studio', 'indirizzo' => 'Via Roma 12'])->condomini()->attach($this->roma->id);
    expect(pdoPagina($this, $this->admin->fresh())['carica_href'])->toBe(route('user.documenti.create'))
        ->and(array_filter($modifiche($this->admin)))->toHaveCount(3);
});
