<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\PianoRate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

require_once __DIR__.'/GestionaleTestHelpers.php';

uses(RefreshDatabase::class);

/**
 * Il codice di una voce del piano dei conti: facoltativo, ma unico dentro il piano (capitoli e voci insieme, di spesa e di entrata), senza badare a
 * maiuscole e spazi. Si controlla solo quando il codice è nuovo o cambia: una voce già doppia si salva se il codice non si tocca. Il rifiuto sta sotto il
 * campo e nomina la voce che lo usa. La pagina del piano riceve i codici già doppi.
 */
beforeEach(function () {
    app()[PermissionRegistrar::class]->forgetCachedPermissions();

    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);

    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);

    $this->condominio = Condominio::factory()->create();
    $this->piano = PianoConto::factory()->create(['condominio_id' => $this->condominio->id]);
    $this->esercizio = Esercizio::factory()->create(['condominio_id' => $this->condominio->id, 'stato' => 'aperto']);
    legaAEsercizio($this->esercizio, $this->piano->gestione_id);
    $this->tabella = DB::table('tabelle')->insertGetId(['condominio_id' => $this->condominio->id, 'nome' => 'A']);

    // La voce che usa già il codice, quella che il messaggio deve nominare.
    $this->pulizia = Conto::factory()->create(['piano_conto_id' => $this->piano->id, 'nome' => 'Pulizia e manutenzione scale', 'codice' => 'PU.10', 'importo' => 234500]);
});

/** Il corpo della finestra «Nuova voce» e «Modifica voce», con ciò che le prove cambiano. */
function corpoDellaVoce(object $test, array $campi = []): array
{
    return array_merge([
        'nome' => 'Pulizia scale voce singola', 'codice' => '', 'tipo' => 'spesa', 'tipo_spesa' => 'standard', 'importo' => '2000.00', 'descrizione' => '', 'note' => '',
        'default_fornitore_id' => null, 'parent_id' => null, 'tabella_millesimale_id' => $test->tabella,
        'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0, 'percentuale_usufruttuario' => 0,
        'isCapitolo' => false, 'isSottoConto' => false, 'richiedeGiaVersato' => false,
    ], $campi);
}

function creaVoceCodice(object $test, array $campi, ?PianoConto $piano = null)
{
    $piano ??= $test->piano;

    return $test->actingAs($test->user)
        ->from(route('admin.gestionale.esercizi.piani-conti.show', [$test->condominio, $test->esercizio, $piano]))
        ->post(route('admin.gestionale.esercizi.piani-conti.conti.store', [$test->condominio, $test->esercizio, $piano]), corpoDellaVoce($test, $campi));
}

function modificaVoceCodice(object $test, Conto $voce, array $campi)
{
    return $test->actingAs($test->user)
        ->from(route('admin.gestionale.esercizi.piani-conti.show', [$test->condominio, $test->esercizio, $test->piano]))
        ->put(route('admin.gestionale.esercizi.piani-conti.conti.update', [$test->condominio, $test->esercizio, $test->piano, $voce]), corpoDellaVoce($test, $campi));
}

const GIA_USATO = 'Codice già usato da «Pulizia e manutenzione scale».';

test('creazione con un codice già usato nel piano: errore sotto il campo che nomina la voce, e la voce non nasce', function () {
    creaVoceCodice($this, ['codice' => 'PU.10'])
        ->assertRedirect()
        ->assertSessionHasErrors(['codice' => GIA_USATO]);

    expect(Conto::where('nome', 'Pulizia scale voce singola')->exists())->toBeFalse();
});

test('maiuscole e spazi non contano', function (string $codice) {
    creaVoceCodice($this, ['codice' => $codice])->assertSessionHasErrors(['codice' => GIA_USATO]);

    expect(Conto::where('piano_conto_id', $this->piano->id)->count())->toBe(1);
})->with(['pu.10', '  PU.10  ', 'PU . 10', 'Pu. 10']);

test('capitoli e voci, spese ed entrate: il codice è uno solo per tutti', function () {
    // Un capitolo che chiede il codice di una voce.
    creaVoceCodice($this, ['nome' => 'Capitolo pulizie', 'codice' => 'PU.10', 'isCapitolo' => true, 'importo' => '', 'tabella_millesimale_id' => null])
        ->assertSessionHasErrors(['codice' => GIA_USATO]);

    // Una voce di entrata che chiede il codice di una spesa.
    creaVoceCodice($this, ['nome' => 'Rimborso pulizie', 'codice' => 'PU.10', 'tipo' => 'entrata'])
        ->assertSessionHasErrors(['codice' => GIA_USATO]);

    // Una voce che chiede il codice di un capitolo.
    Conto::factory()->create(['piano_conto_id' => $this->piano->id, 'nome' => 'Capitolo generale', 'codice' => 'AM', 'is_capitolo' => true]);
    creaVoceCodice($this, ['codice' => 'am'])->assertSessionHasErrors(['codice' => 'Codice già usato da «Capitolo generale».']);
});

test('lo stesso codice in due piani diversi si può usare', function () {
    $altro = PianoConto::factory()->create(['condominio_id' => $this->condominio->id]);
    legaAEsercizio($this->esercizio, $altro->gestione_id);

    creaVoceCodice($this, ['codice' => 'PU.10'], $altro)->assertSessionHasNoErrors()->assertRedirect();

    expect(Conto::where('piano_conto_id', $altro->id)->value('codice'))->toBe('PU.10');
});

test('il codice resta facoltativo: due voci senza codice si creano', function () {
    creaVoceCodice($this, ['nome' => 'Uno', 'codice' => ''])->assertSessionHasNoErrors();
    creaVoceCodice($this, ['nome' => 'Due', 'codice' => '   '])->assertSessionHasNoErrors();

    expect(Conto::whereIn('nome', ['Uno', 'Due'])->whereNull('codice')->count())->toBe(2);
});

test('modifica che cambia il codice in uno già usato: errore, e il codice di prima resta', function () {
    $voce = Conto::factory()->create(['piano_conto_id' => $this->piano->id, 'nome' => 'Pulizia scale voce singola', 'codice' => 'PU.2', 'importo' => 200000]);

    modificaVoceCodice($this, $voce, ['codice' => ' pu.10'])
        ->assertRedirect()
        ->assertSessionHasErrors(['codice' => GIA_USATO]);

    expect($voce->fresh()->codice)->toBe('PU.2');
});

test('modifica che dà un codice a una voce senza: il controllo vale anche lì', function () {
    $voce = Conto::factory()->create(['piano_conto_id' => $this->piano->id, 'nome' => 'Pulizia scale voce singola', 'codice' => null, 'importo' => 200000]);

    modificaVoceCodice($this, $voce, ['codice' => 'PU.10'])->assertSessionHasErrors(['codice' => GIA_USATO]);
});

test('una voce già doppia si salva se il codice non si tocca, anche con il corpo della finestra così com\'è', function () {
    $doppia = Conto::factory()->create(['piano_conto_id' => $this->piano->id, 'nome' => 'Pulizia scale voce singola', 'codice' => 'PU.10', 'importo' => 200000]);

    modificaVoceCodice($this, $doppia, ['codice' => 'PU.10', 'importo' => '2100.00', 'note' => 'Aggiornata'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($doppia->fresh())->importo->toBe(210000)->note->toBe('Aggiornata')->codice->toBe('PU.10');

    // Anche l'altra delle due.
    modificaVoceCodice($this, $this->pulizia, ['nome' => 'Pulizia e manutenzione scale', 'codice' => 'PU.10', 'importo' => '2345.00'])->assertSessionHasNoErrors();
});

test('cambiare solo maiuscole o spazi del codice di una voce già doppia non è un codice nuovo', function () {
    $doppia = Conto::factory()->create(['piano_conto_id' => $this->piano->id, 'nome' => 'Pulizia scale voce singola', 'codice' => 'PU.10', 'importo' => 200000]);

    modificaVoceCodice($this, $doppia, ['codice' => 'pu.10'])->assertSessionHasNoErrors();

    expect($doppia->fresh()->codice)->toBe('pu.10');
});

test('una voce con il codice scritto con gli spazi da una versione di prima si salva senza toccarlo', function () {
    $doppia = Conto::factory()->create(['piano_conto_id' => $this->piano->id, 'nome' => 'Pulizia scale voce singola', 'codice' => ' PU.10 ', 'importo' => 200000]);

    // La finestra rimanda il codice com'è scritto; il server toglie gli spazi ai lati prima della validazione.
    modificaVoceCodice($this, $doppia, ['codice' => ' PU.10 '])->assertSessionHasNoErrors();
});

test('una voce che tiene il suo codice, senza doppioni, si salva', function () {
    modificaVoceCodice($this, $this->pulizia, ['nome' => 'Pulizia e manutenzione scale', 'codice' => 'PU.10', 'importo' => '2400.00'])->assertSessionHasNoErrors();

    expect($this->pulizia->fresh()->importo)->toBe(240000);
});

test('un capitolo già doppio si salva con il corpo di un capitolo', function () {
    $capitolo = Conto::factory()->create(['piano_conto_id' => $this->piano->id, 'nome' => 'Capitolo pulizie', 'codice' => 'PU.10', 'is_capitolo' => true]);

    modificaVoceCodice($this, $capitolo, [
        'nome' => 'Capitolo pulizie rinominato', 'codice' => 'PU.10', 'isCapitolo' => true, 'importo' => 0, 'tabella_millesimale_id' => null,
        'percentuale_proprietario' => null, 'percentuale_inquilino' => null, 'percentuale_usufruttuario' => null,
    ])->assertSessionHasNoErrors();

    expect($capitolo->fresh()->nome)->toBe('Capitolo pulizie rinominato');
});

test('la pagina del piano riceve i codici ripetuti, con le voci di ogni codice, a ogni livello e senza quelle di altri piani', function () {
    $capitolo = Conto::factory()->create(['piano_conto_id' => $this->piano->id, 'nome' => 'Spese generali', 'codice' => 'AM', 'is_capitolo' => true]);
    $sotto = Conto::factory()->create(['piano_conto_id' => $this->piano->id, 'parent_id' => $capitolo->id, 'nome' => 'Pulizia scale voce singola', 'codice' => 'pu.10 ']);
    $entrata = Conto::factory()->create(['piano_conto_id' => $this->piano->id, 'nome' => 'Interessi', 'codice' => 'am', 'tipo' => 'entrata']);
    // Una voce senza codice, due voci senza codice, e una che non ha doppioni: non compaiono.
    Conto::factory()->create(['piano_conto_id' => $this->piano->id, 'nome' => 'Senza uno', 'codice' => null]);
    Conto::factory()->create(['piano_conto_id' => $this->piano->id, 'nome' => 'Senza due', 'codice' => '']);
    Conto::factory()->create(['piano_conto_id' => $this->piano->id, 'nome' => 'Senza tre', 'codice' => '   ']);
    Conto::factory()->create(['piano_conto_id' => $this->piano->id, 'nome' => 'Sola', 'codice' => 'ZZ']);
    // Un altro piano con lo stesso codice non fa doppioni.
    $altro = PianoConto::factory()->create(['condominio_id' => $this->condominio->id]);
    Conto::factory()->create(['piano_conto_id' => $altro->id, 'nome' => 'Altrove', 'codice' => 'ZZ']);

    $this->actingAs($this->user)
        ->get(route('admin.gestionale.esercizi.piani-conti.show', [$this->condominio, $this->esercizio, $this->piano]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('codiciRipetuti', [
            // Il codice come lo scrive la voce più vecchia («AM» del capitolo), le voci in ordine di nome.
            ['codice' => 'AM', 'voci' => [['id' => $entrata->id, 'nome' => 'Interessi'], ['id' => $capitolo->id, 'nome' => 'Spese generali']]],
            ['codice' => 'PU.10', 'voci' => [['id' => $this->pulizia->id, 'nome' => 'Pulizia e manutenzione scale'], ['id' => $sotto->id, 'nome' => 'Pulizia scale voce singola']]],
        ]));
});

test('senza doppioni la pagina riceve un elenco vuoto, e la catena crea, rifiuta, modifica si chiude senza doppioni', function () {
    creaVoceCodice($this, ['codice' => 'PU.20'])->assertSessionHasNoErrors();
    creaVoceCodice($this, ['nome' => 'Terza', 'codice' => 'pu.20'])->assertSessionHasErrors(['codice' => 'Codice già usato da «Pulizia scale voce singola».']);

    $seconda = Conto::where('nome', 'Pulizia scale voce singola')->firstOrFail();
    modificaVoceCodice($this, $seconda, ['codice' => 'PU.21'])->assertSessionHasNoErrors();

    $this->actingAs($this->user)
        ->get(route('admin.gestionale.esercizi.piani-conti.show', [$this->condominio, $this->esercizio, $this->piano]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('codiciRipetuti', []));
});

test('una voce doppia che un piano rate approvato tiene cambia codice: il pulsante «cambia» non porta a un vicolo cieco', function () {
    creaVoceCodice($this, ['codice' => 'PU.2'])->assertSessionHasNoErrors();
    $voce = Conto::where('nome', 'Pulizia scale voce singola')->firstOrFail();
    DB::table('conti')->where('id', $voce->id)->update(['codice' => 'PU.10']);

    $piano = PianoRate::create([
        'gestione_id' => $this->piano->gestione_id, 'condominio_id' => $this->condominio->id, 'esercizio_id' => $this->esercizio->id, 'nome' => 'Preventivo', 'stato' => 'bozza',
        'tipo' => 'ordinario', 'numero_rate' => 1, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2026-06-05', 'metodo_distribuzione' => 'prima_rata',
    ]);
    DB::table('piano_rate_capitoli')->insert(['piano_rate_id' => $piano->id, 'conto_id' => $voce->id, 'importo' => 200000, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('piani_rate')->where('id', $piano->id)->update(['stato' => 'approvato']);

    expect(Conto::pianiCheBloccanoLaVoce([(int) $voce->id])[(int) $voce->id] ?? [])->not->toBe([]);

    modificaVoceCodice($this, $voce->fresh(), ['codice' => 'PU.3'])->assertSessionHasNoErrors();

    expect($voce->fresh()->codice)->toBe('PU.3');
});

test('il codice cambiato in uno libero esce dall\'elenco dei ripetuti', function () {
    $doppia = Conto::factory()->create(['piano_conto_id' => $this->piano->id, 'nome' => 'Pulizia scale voce singola', 'codice' => 'PU.10', 'importo' => 200000]);

    modificaVoceCodice($this, $doppia, ['codice' => 'PU.2'])->assertSessionHasNoErrors();

    $this->actingAs($this->user)
        ->get(route('admin.gestionale.esercizi.piani-conti.show', [$this->condominio, $this->esercizio, $this->piano]))
        ->assertInertia(fn ($page) => $page->where('codiciRipetuti', []));
});
