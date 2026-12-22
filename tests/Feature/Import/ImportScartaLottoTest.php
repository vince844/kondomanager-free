<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\ImportBatch;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

/**
 * Chiudere un'importazione lasciata a metà.
 *
 * Senza, la schermata d'ingresso mostra **per sempre** l'ultimo lotto in corso: ogni volta che
 * si torna a importare, la prima cosa che si vede è un lavoro che si è deciso di non finire.
 *
 * ## Cosa questi test NON coprono
 *
 * - **La conferma in linea**: è due righe di stato in Vue, si guarda con gli occhi.
 * - **L'annullamento vero** (togliere dall'archivio ciò che è entrato): è un'altra cosa, ha una
 *   condizione da valutare, e arriva con la 1.10.1.
 */
function utenteScarto(): User
{
    Permission::firstOrCreate(['name' => 'Crea condomini', 'guard_name' => 'web']);

    $u = User::factory()->create();
    // ⚠️ **Dal 30/08/2026 serve «Importa dati», non più «Crea condomini».** L'amministratore lo ha
    // per costruzione; qui si concede esplicitamente perché il caso non passa da un ruolo.
    \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'Importa dati', 'guard_name' => 'web']);
    $u->givePermissionTo('Crea condomini');
    $u->givePermissionTo('Importa dati');
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $u;
}

function lottoDaScartare(string $stato = ImportBatch::STATO_IN_CORSO): ImportBatch
{
    $file = new UploadedFile(
        base_path('tests/Fixtures/import/danea/elenco_unita.xls'),
        'elenco_unita.xls', 'application/vnd.ms-excel', test: true,
    );

    $batch = app(App\Services\Import\ImportUploadService::class)->creaLotto([$file]);
    $batch->update(['stato' => $stato]);

    return $batch->fresh();
}

beforeEach(fn () => Storage::fake('local'));

it('toglie dalla schermata d\'ingresso il lotto abbandonato', function () {
    $utente = utenteScarto();
    $batch = lottoDaScartare();

    $this->actingAs($utente)->get(route('import.index'))
        ->assertInertia(fn ($p) => $p->where('interrotte.0.uuid', $batch->uuid));

    $this->actingAs($utente)->delete(route('import.scarta', $batch->uuid))
        ->assertRedirect(route('import.index'));

    expect($batch->fresh()->stato)->toBe(ImportBatch::STATO_ANNULLATO)
        ->and($batch->fresh()->annullato_at)->not->toBeNull();

    $this->actingAs($utente)->get(route('import.index'))
        ->assertInertia(fn ($p) => $p->where('interrotte', []));
});

it('cancella i file caricati, che sono dati altrui su un disco privato', function () {
    $utente = utenteScarto();
    $batch = lottoDaScartare();

    expect(Storage::disk('local')->exists('import/'.$batch->uuid))->toBeTrue();

    $this->actingAs($utente)->delete(route('import.scarta', $batch->uuid));

    expect(Storage::disk('local')->exists('import/'.$batch->uuid))->toBeFalse();
});

it('rifiuta di scartare un\'importazione già arrivata in fondo', function () {
    // Su un lotto completato «scarta» sarebbe una parola sbagliata per «annulla»: farebbe
    // credere che l'archivio torni indietro, e non torna.
    $utente = utenteScarto();
    $batch = lottoDaScartare(ImportBatch::STATO_COMPLETATO);

    $this->actingAs($utente)->delete(route('import.scarta', $batch->uuid))->assertStatus(422);

    expect($batch->fresh()->stato)->toBe(ImportBatch::STATO_COMPLETATO);
});

it('dice a che punto era arrivata, in numero e non solo per nome', function () {
    // «Arrivata a Tabelle» da solo non dice se manca poco o molto, ed è l'unica informazione
    // che serve per decidere se riprendere o ricominciare.
    $utente = utenteScarto();
    $batch = lottoDaScartare();
    $batch->update(['livello_corrente' => 'tabelle']);

    $this->actingAs($utente)->get(route('import.index'))
        ->assertInertia(fn ($p) => $p
            // Dalla 1.11.0-beta.4 i livelli sono otto: «Capitoli di spesa» sta terzo, subito
            // dopo gli esercizi, quindi «tabelle» è scivolato dal sesto al settimo posto.
            ->where('interrotte.0.posizione', 7)
            ->where('interrotte.0.livelli_totali', 8)
            ->where('interrotte.0.ha_scritto', false)
        );
});

it('ricorda tutte le importazioni a metà, non solo l\'ultima', function () {
    // ⚠️ **Chiesto da un amministratore vero: «e se sto importando più di un condominio?».**
    //
    // Qui c'era un `first()`: chi ne stava migrando tre — che all'inizio di uno studio è il caso
    // normale, non un caso limite — se ne vedeva ricordare **una sola**. Le altre restavano in
    // archivio con i loro file, senza che nessuna schermata le nominasse: la promessa «ti ricordo
    // il lavoro a metà» valeva per uno solo dei tre lavori a metà.
    $utente = utenteScarto();

    $uuid = collect(range(1, 3))->map(function () use ($utente) {
        return ImportBatch::create([
            'user_id' => $utente->id,
            'sorgente' => 'danea',
            'stato' => ImportBatch::STATO_IN_CORSO,
        ])->uuid;
    });

    $this->actingAs($utente)->get(route('import.index'))
        ->assertInertia(fn ($p) => $p->has('interrotte', 3));

    // E scartarne una lascia in pace le altre due.
    $this->actingAs($utente)->delete(route('import.scarta', $uuid->first()));

    $this->actingAs($utente)->get(route('import.index'))
        ->assertInertia(fn ($p) => $p->has('interrotte', 2));
});

// ─── Coda 1203: due importazioni ferme con gli stessi file, e dove porta «Riprendi» ─────────────────────────────────────────────────────────

it('riprende dal riconoscimento un\'importazione senza scelte, e dalla conferma quella dove si era già scelto', function () {
    $utente = utenteScarto();
    $this->actingAs($utente);
    $senza = lottoDaScartare();
    $con = lottoDaScartare();

    // Il condominio scelto a mano si sceglie nella verifica: non è una scelta della conferma, e non lo sono le due decisioni che ne vengono da sole
    // (`decisioniImplicite()`: il condominio e il suo esercizio, tutti e due «salta»). Da soli non portano lì.
    $senza->update(['decisioni' => [App\Services\Import\ImportVerificaService::DESTINAZIONE_CONDOMINIO => 7, 'condominio:#7' => 'salta', 'esercizi:Esercizio 2026' => 'salta']]);
    // «Unisci» su quelle stesse chiavi l'ha scelto l'amministratore, quando un file dopo ha dichiarato il condominio: porta alla conferma.
    $unito = lottoDaScartare();
    $unito->update(['decisioni' => [App\Services\Import\ImportVerificaService::DESTINAZIONE_CONDOMINIO => 7, 'condominio:#7' => 'salta', 'condominio:91234560123' => 'unisci']]);
    $con->update(['decisioni' => ['soggetto:rossi' => 'dividi', 'soggetti:ABC' => 'unisci', App\Services\Import\ImportVerificaService::DESTINAZIONE_CONDOMINIO => 7]]);

    $righe = collect($this->get(route('import.index'))->viewData('page')['props']['interrotte'])->keyBy('uuid');
    expect($righe[$senza->uuid])->toMatchArray(['con_scelte' => false, 'riprendi' => route('import.riconoscimento', $senza->uuid)])
        ->and($righe[$unito->uuid])->toMatchArray(['con_scelte' => true, 'riprendi' => route('import.anteprima', $unito->uuid)])
        ->and($righe[$con->uuid])->toMatchArray(['con_scelte' => true, 'riprendi' => route('import.anteprima', $con->uuid)]);

    // L'esito di un'importazione interrotta dice la stessa pagina.
    $con->update(['stato' => ImportBatch::STATO_PARZIALE]);
    $this->get(route('import.esito', $con->uuid))->assertInertia(fn ($p) => $p->where('lotto.riprendi', route('import.anteprima', $con->uuid)));
});

it('dice il nome del file dei saldi, che distingue due importazioni con gli stessi primi file', function () {
    $utente = utenteScarto();
    $this->actingAs($utente);
    $danea = fn (string $vero, string $nome) => new UploadedFile(base_path('tests/Fixtures/import/danea/' . $vero), $nome, 'application/vnd.ms-excel', test: true);
    $servizio = app(App\Services\Import\ImportUploadService::class);
    $primo = $servizio->creaLotto([$danea('elenco_unita.xls', 'elenco_unita.xls'), $danea('riparto_consuntivo.xls', 'riparto.xls')]);
    $secondo = $servizio->creaLotto([$danea('elenco_unita.xls', 'elenco_unita.xls'), $danea('riparto_consuntivo.xls', 'riparto_ritoccato.xls')]);
    $senzaSaldi = lottoDaScartare();

    $righe = collect($this->get(route('import.index'))->viewData('page')['props']['interrotte'])->keyBy('uuid');
    expect($righe[$primo->uuid]['file_dei_saldi'])->toBe('riparto.xls')
        ->and($righe[$secondo->uuid]['file_dei_saldi'])->toBe('riparto_ritoccato.xls')
        ->and($righe[$senzaSaldi->uuid]['file_dei_saldi'])->toBeNull();
});
