<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Enums\Role;
use App\Helpers\MoneyHelper;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\PianoConto;
use App\Models\RegistroModifica;
use App\Models\Tabella;
use App\Models\User;
use App\Enums\Permission as PermissionEnum;
use App\Services\CondominioService;
use App\Services\Gestionale\Tabelle\TabellaConAlcuneUnita;
use App\Services\RegistroModifiche\ContestoDelRegistro;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role as RuoloSpatie;

require_once __DIR__ . '/../Beta52TotaliScenari.php';

/**
 * Coda 1016 (decisioni 1275 e 1276): «Una tabella con alcune unità». Il caso: Via Roma 12, il tetto dei box A e C, € 300,00. Box A 12.50 millesimi, Box C 17.50:
 * pagano € 125,00 e € 175,00; in parti uguali € 150,00 e € 150,00.
 *
 * Le cifre sono quelle del caso e le stesse del vitest della finestra (`tests/Fixtures/tabella_con_alcune_unita_casi.json`, letto da tutte e due): il
 * server calcola i valori, la pagina mostra l'anteprima con la stessa regola. Il giro intero passa dalla tabella nuova alla voce e al piano rate.
 *
 * L'anteprima e il motore hanno le stesse cifre **con un titolare solo per unità**; con due titolari in una unità il motore può dare il centesimo che avanza
 * a un'altra unità (caso `due_titolari` della fixture, provato sotto).
 */

beforeEach(function () {
    ContestoDelRegistro::azzera();
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->andrea = User::factory()->create(['name' => 'Andrea Costa']);
    $this->andrea->assignRole(Role::AMMINISTRATORE->value);
    $this->user = $this->andrea;
    b52tSqliteJson();

    $this->c = Condominio::factory()->create(['nome' => 'Via Roma 12']);
    $this->altro = Condominio::factory()->create(['nome' => 'Via Verdi 3']);
    $this->scalaA = DB::table('scale')->insertGetId(['condominio_id' => $this->c->id, 'name' => 'Scala A', 'created_at' => now(), 'updated_at' => now()]);

    // Le unità, ciascuna con il suo titolare: tre interni della scala A e quattro box.
    $this->unita = [];
    $this->persone = [];
    foreach ([['Interno 1', 'Rossi Mario', 180, true], ['Interno 2', 'Bianchi Anna', 160, true], ['Interno 3', 'Verdi Luca', 170, true],
        ['Box A', 'Rossi Mario', 12.5, false], ['Box B', 'Bianchi Anna', 10, false], ['Box C', 'Verdi Luca', 17.5, false], ['Box D', 'Neri Paola', 20, false]] as $i => [$nome, $chi, $mill, $inScala]) {
        $this->unita[$nome] = DB::table('immobili')->insertGetId(['condominio_id' => $this->c->id, 'scala_id' => $inScala ? $this->scalaA : null, 'codice_immobile' => 'V' . $i,
            'nome' => $nome, 'interno' => null, 'attivo' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->persone[$chi] ??= DB::table('anagrafiche')->insertGetId(['nome' => $chi, 'email' => 'p' . count($this->persone) . '@test.it', 'indirizzo' => 'Via Roma 1',
            'codice_fiscale' => 'CF' . str_pad((string) count($this->persone), 14, '0'), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $this->persone[$chi], 'immobile_id' => $this->unita[$nome], 'tipologia' => 'proprietario', 'quota' => 100,
            'attivo' => true, 'data_inizio' => '2019-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);
        $mille[$nome] = $mill;
    }

    $this->proprieta = Tabella::query()->create(['condominio_id' => $this->c->id, 'nome' => 'Proprietà', 'tipo' => 'standard', 'quota' => 'millesimi', 'numero_decimali' => 2, 'attiva' => true]);
    foreach ($this->unita as $nome => $id) {
        DB::table('quote_tabella')->insert(['tabella_id' => $this->proprieta->id, 'immobile_id' => $id, 'valore' => $mille[$nome], 'created_at' => now(), 'updated_at' => now()]);
    }
});

function creaConAlcuneUnita($test, array $dati, ?User $chi = null, ?Condominio $condominio = null, bool $json = false)
{
    $risposta = $test->actingAs($chi ?? $test->andrea);

    return $json
        ? $risposta->postJson(route('admin.gestionale.tabelle.con-alcune-unita.store', ($condominio ?? $test->c)->id), $dati)
        : $risposta->post(route('admin.gestionale.tabelle.con-alcune-unita.store', ($condominio ?? $test->c)->id), $dati);
}

/** La richiesta del caso: i box A e C con i loro millesimi di «Proprietà». */
function richiestaBoxAeC($test, array $cambia = []): array
{
    return array_merge(['unita' => [$test->unita['Box A'], $test->unita['Box C']], 'modo' => 'millesimi', 'tabella_partenza_id' => $test->proprieta->id,
        'riporta_a_1000' => false, 'nome' => 'Box A e C'], $cambia);
}

function quoteDi(int $tabella): array
{
    return DB::table('quote_tabella')->where('tabella_id', $tabella)->orderBy('id')->pluck('valore', 'immobile_id')->map(fn ($v) => number_format((float) $v, 2, '.', ''))->all();
}

// ─── I casi condivisi con la finestra ─────────────────────────────────────────────────────────────────────────────

it('i casi condivisi con la finestra: stessi valori, stesse unità senza millesimi, stesse cifre in euro del motore (un titolare per unità)', function () {
    $casi = json_decode(file_get_contents(base_path('tests/Fixtures/tabella_con_alcune_unita_casi.json')), true, 512, JSON_THROW_ON_ERROR);
    expect($casi['valori'])->not->toBeEmpty();

    foreach ($casi['valori'] as $caso) {
        // Una tabella di partenza con le sue righe: le unità dei casi hanno id 11, 12, 13, 14.
        $partenza = Tabella::query()->create(['condominio_id' => $this->c->id, 'nome' => 'Partenza ' . $caso['che_cosa'], 'tipo' => 'standard', 'quota' => 'millesimi',
            'numero_decimali' => $caso['decimali']]);
        foreach ($caso['partenza'] as $id => $valore) {
            DB::table('immobili')->insertOrIgnore(['id' => (int) $id, 'condominio_id' => $this->c->id, 'codice_immobile' => 'F' . $id, 'nome' => 'Unità ' . $id, 'attivo' => true,
                'created_at' => now(), 'updated_at' => now()]);
            DB::table('quote_tabella')->insert(['tabella_id' => $partenza->id, 'immobile_id' => (int) $id, 'valore' => $valore, 'created_at' => now(), 'updated_at' => now()]);
        }

        $calcolo = TabellaConAlcuneUnita::valori($caso['unita'], $caso['modo'], $caso['riporta'], $partenza);
        $atteso = array_combine(array_map('intval', array_keys($caso['valori'])), array_values($caso['valori']));
        expect($calcolo['valori'])->toBe($atteso, $caso['che_cosa'])
            ->and($calcolo['senza_valore'])->toBe($caso['senza_valore'], $caso['che_cosa']);

        // Le cifre in euro come il motore le calcola: i pesi normalizzati, il metodo dei resti maggiori (`CalcoloQuoteService::distribuisciSuTabelle`).
        $pesi = array_map('floatval', $calcolo['valori']);
        $somma = array_sum($pesi);
        $normalizzati = array_map(fn ($p) => $p / $somma, $pesi);
        expect(array_values(MoneyHelper::distribuisciPesiNormalizzati($normalizzati, $caso['importo_centesimi'])))->toBe($caso['euro'], $caso['che_cosa']);
        expect(array_sum($caso['euro']))->toBe($caso['importo_centesimi']);
    }
});

it('«Riporta a 1000»: i casi condivisi, con il totale sempre di 1000 esatti ai decimali della tabella', function () {
    $casi = json_decode(file_get_contents(base_path('tests/Fixtures/tabella_con_alcune_unita_casi.json')), true, 512, JSON_THROW_ON_ERROR);
    expect($casi['riporta'])->not->toBeEmpty();

    foreach ($casi['riporta'] as $caso) {
        $interi = array_map(fn ($v) => TabellaConAlcuneUnita::intero($v), $caso['valori']);
        $riportati = TabellaConAlcuneUnita::riportaA1000($interi, $caso['decimali']);
        // Le caselle senza valore positivo restano com'erano (nella griglia sono le stringhe di prima): si confrontano le sole positive.
        foreach ($caso['atteso'] as $i => $atteso) {
            if ($interi[$i] > 0) {
                expect(TabellaConAlcuneUnita::testo($riportati[$i], $caso['decimali']))->toBe($atteso, $caso['che_cosa']);
            }
        }
        if ($caso['puo']) {
            expect(array_sum($riportati))->toBe(1000 * 100000, $caso['che_cosa']);
        } else {
            expect($riportati)->toBe($interi, $caso['che_cosa']);
        }
    }
});

it('«Riporta a 1000»: i valori che andrebbero a zero, come li dice la finestra', function () {
    $casi = json_decode(file_get_contents(base_path('tests/Fixtures/tabella_con_alcune_unita_casi.json')), true, 512, JSON_THROW_ON_ERROR);
    expect($casi['riporta_a_zero'])->not->toBeEmpty();

    foreach ($casi['riporta_a_zero'] as $caso) {
        $partenza = Tabella::query()->create(['condominio_id' => $this->c->id, 'nome' => 'Zero ' . $caso['che_cosa'], 'tipo' => 'standard', 'quota' => 'millesimi', 'numero_decimali' => $caso['decimali']]);
        foreach ($caso['partenza'] as $id => $valore) {
            DB::table('immobili')->insertOrIgnore(['id' => (int) $id, 'condominio_id' => $this->c->id, 'codice_immobile' => 'Z' . $id, 'nome' => 'Unità ' . $id, 'attivo' => true,
                'created_at' => now(), 'updated_at' => now()]);
            DB::table('quote_tabella')->insert(['tabella_id' => $partenza->id, 'immobile_id' => (int) $id, 'valore' => $valore, 'created_at' => now(), 'updated_at' => now()]);
        }

        expect(TabellaConAlcuneUnita::valori($caso['unita'], 'millesimi', true, $partenza)['azzerate'])->toBe($caso['azzerate'], $caso['che_cosa'])
            ->and(TabellaConAlcuneUnita::valori($caso['unita'], 'millesimi', false, $partenza)['azzerate'])->toBe([], $caso['che_cosa']);
    }
});

// ─── Le due strade ────────────────────────────────────────────────────────────────────────────────────────────────

it('con i loro millesimi: Box A 12.50 e Box C 17.50, la tabella nasce con le due unità e i loro valori', function () {
    $risposta = creaConAlcuneUnita($this, richiestaBoxAeC($this));

    $tabella = Tabella::query()->where('nome', 'Box A e C')->firstOrFail();
    $risposta->assertRedirect(route('admin.gestionale.tabelle.quote.index', [$this->c->id, $tabella->id]));
    expect(quoteDi($tabella->id))->toBe([$this->unita['Box A'] => '12.50', $this->unita['Box C'] => '17.50'])
        ->and($tabella->condominio_id)->toBe($this->c->id)
        ->and($tabella->quota)->toBe('millesimi')
        ->and($tabella->tipo)->toBe('standard')
        ->and($tabella->numero_decimali)->toBe(2)
        ->and($tabella->attiva)->toBeTrue()
        ->and($tabella->created_by)->toBe($this->andrea->id)
        // La tabella di partenza non si tocca.
        ->and(DB::table('quote_tabella')->where('tabella_id', $this->proprieta->id)->count())->toBe(7);
});

it('in parti uguali: 1 a testa', function () {
    creaConAlcuneUnita($this, richiestaBoxAeC($this, ['modo' => 'uguali', 'tabella_partenza_id' => null, 'nome' => 'Box A e C, alla pari']))->assertSessionHasNoErrors();

    $tabella = Tabella::query()->where('nome', 'Box A e C, alla pari')->firstOrFail();
    expect(quoteDi($tabella->id))->toBe([$this->unita['Box A'] => '1.00', $this->unita['Box C'] => '1.00']);
});

it('«Riporta a 1000»: 416.67 e 583.33, il totale fa 1000 esatti', function () {
    creaConAlcuneUnita($this, richiestaBoxAeC($this, ['riporta_a_1000' => true, 'nome' => 'Box A e C a 1000']))->assertSessionHasNoErrors();

    $tabella = Tabella::query()->where('nome', 'Box A e C a 1000')->firstOrFail();
    expect(quoteDi($tabella->id))->toBe([$this->unita['Box A'] => '416.67', $this->unita['Box C'] => '583.33']);
});

it('le tre unità in parti uguali con «Riporta a 1000»: 333.34, 333.33, 333.33', function () {
    creaConAlcuneUnita($this, ['unita' => [$this->unita['Interno 1'], $this->unita['Interno 2'], $this->unita['Interno 3']], 'modo' => 'uguali', 'riporta_a_1000' => true,
        'tabella_partenza_id' => $this->proprieta->id, 'nome' => 'Scala A'])->assertSessionHasNoErrors();

    $tabella = Tabella::query()->where('nome', 'Scala A')->firstOrFail();
    expect(array_values(quoteDi($tabella->id)))->toBe(['333.34', '333.33', '333.33']);
});

it('dalla finestra della voce (richiesta JSON) la risposta è la tabella nata, senza cambiare pagina', function () {
    $risposta = creaConAlcuneUnita($this, richiestaBoxAeC($this), json: true);

    $tabella = Tabella::query()->where('nome', 'Box A e C')->firstOrFail();
    $risposta->assertCreated()->assertExactJson(['id' => $tabella->id, 'nome' => 'Box A e C']);
});

it('il nome è obbligatorio', function () {
    $prima = Tabella::query()->count();

    creaConAlcuneUnita($this, richiestaBoxAeC($this, ['nome' => '   ']))->assertSessionHasErrors('nome');

    expect(Tabella::query()->count())->toBe($prima);
});

// ─── Le guardie ───────────────────────────────────────────────────────────────────────────────────────────────────

it('un\'unità senza millesimi nella tabella di partenza (assente o a zero) ferma la creazione e la nomina; scegliendo «In parti uguali» passa', function () {
    // Box D a zero e un'unità nuova (Interno 4) che nella tabella non c'è.
    DB::table('quote_tabella')->where('tabella_id', $this->proprieta->id)->where('immobile_id', $this->unita['Box D'])->update(['valore' => 0]);
    $nuova = DB::table('immobili')->insertGetId(['condominio_id' => $this->c->id, 'codice_immobile' => 'V99', 'nome' => 'Interno 4', 'attivo' => true, 'created_at' => now(), 'updated_at' => now()]);
    $prima = Tabella::query()->count();

    $r = creaConAlcuneUnita($this, richiestaBoxAeC($this, ['unita' => [$this->unita['Box A'], $this->unita['Box D'], $nuova]]));
    $r->assertSessionHasErrors(['unita' => 'Box D e Interno 4 non hanno millesimi in «Proprietà»: toglile dalla scelta o scegli «In parti uguali».']);
    expect(Tabella::query()->count())->toBe($prima);

    // Una sola: la frase è al singolare.
    creaConAlcuneUnita($this, richiestaBoxAeC($this, ['unita' => [$this->unita['Box A'], $this->unita['Box D']]]))
        ->assertSessionHasErrors(['unita' => 'Box D non ha millesimi in «Proprietà»: toglila dalla scelta o scegli «In parti uguali».']);

    // Con «In parti uguali» il valore non dipende dalla tabella di partenza.
    creaConAlcuneUnita($this, richiestaBoxAeC($this, ['unita' => [$this->unita['Box A'], $this->unita['Box D']], 'modo' => 'uguali']))->assertSessionHasNoErrors();
    expect(Tabella::query()->count())->toBe($prima + 1);
});

it('un\'unità di un altro condominio non si accetta, e non nasce niente', function () {
    $estranea = DB::table('immobili')->insertGetId(['condominio_id' => $this->altro->id, 'codice_immobile' => 'X1', 'nome' => 'Box A', 'attivo' => true, 'created_at' => now(), 'updated_at' => now()]);
    $prima = Tabella::query()->count();

    creaConAlcuneUnita($this, richiestaBoxAeC($this, ['unita' => [$this->unita['Box A'], $estranea]]))->assertSessionHasErrors('unita.1');

    expect(Tabella::query()->count())->toBe($prima);
});

it('una tabella di partenza di un altro condominio non si accetta, e non nasce niente', function () {
    $estranea = Tabella::query()->create(['condominio_id' => $this->altro->id, 'nome' => 'Proprietà', 'tipo' => 'standard', 'quota' => 'millesimi', 'numero_decimali' => 2]);
    $prima = Tabella::query()->count();

    creaConAlcuneUnita($this, richiestaBoxAeC($this, ['tabella_partenza_id' => $estranea->id]))->assertSessionHasErrors('tabella_partenza_id');

    expect(Tabella::query()->count())->toBe($prima);
});

it('nessuna unità, e la stessa unità due volte, si rifiutano', function () {
    $prima = Tabella::query()->count();

    creaConAlcuneUnita($this, richiestaBoxAeC($this, ['unita' => []]))->assertSessionHasErrors('unita');
    creaConAlcuneUnita($this, richiestaBoxAeC($this, ['unita' => [$this->unita['Box A'], $this->unita['Box A']]]))->assertSessionHasErrors('unita.1');
    // Con i millesimi la tabella di partenza è obbligatoria.
    creaConAlcuneUnita($this, richiestaBoxAeC($this, ['tabella_partenza_id' => null]))->assertSessionHasErrors('tabella_partenza_id');

    expect(Tabella::query()->count())->toBe($prima);
});

// ─── «Riporta a 1000»: i decimali e lo zero (Coda 1016, scettico 2b M3) ───────────────────────────────────────────

/** Una tabella di partenza a zero decimali con i valori dati (nome unità => valore). */
function partenzaSenzaDecimali($test, array $valori, int $decimali = 0): Tabella
{
    $t = Tabella::query()->create(['condominio_id' => $test->c->id, 'nome' => 'Interi ' . $decimali, 'tipo' => 'standard', 'quota' => 'millesimi', 'numero_decimali' => $decimali, 'attiva' => true]);
    foreach ($valori as $nome => $valore) {
        DB::table('quote_tabella')->insert(['tabella_id' => $t->id, 'immobile_id' => $test->unita[$nome], 'valore' => $valore, 'created_at' => now(), 'updated_at' => now()]);
    }

    return $t;
}

it('con «Riporta a 1000» la tabella nuova ha due decimali anche se quella di partenza ne ha zero: 12 e 17 diventano 413.79 e 586.21', function () {
    $interi = partenzaSenzaDecimali($this, ['Box A' => 12, 'Box C' => 17]);

    creaConAlcuneUnita($this, richiestaBoxAeC($this, ['tabella_partenza_id' => $interi->id, 'riporta_a_1000' => true, 'nome' => 'Box A e C interi']))->assertSessionHasNoErrors();

    $nuova = Tabella::query()->where('nome', 'Box A e C interi')->firstOrFail();
    expect($nuova->numero_decimali)->toBe(2)
        ->and(array_values(quoteDi($nuova->id)))->toBe(['413.79', '586.21'])
        ->and(round(array_sum(array_map('floatval', quoteDi($nuova->id))), 2))->toBe(1000.0);

    // Senza «Riporta a 1000» la tabella resta com'è oggi: zero decimali, i valori di partenza.
    creaConAlcuneUnita($this, richiestaBoxAeC($this, ['tabella_partenza_id' => $interi->id, 'riporta_a_1000' => false, 'nome' => 'Box A e C interi, senza riporto']))->assertSessionHasNoErrors();
    $senza = Tabella::query()->where('nome', 'Box A e C interi, senza riporto')->firstOrFail();
    expect($senza->numero_decimali)->toBe(0)
        ->and(array_values(DB::table('quote_tabella')->where('tabella_id', $senza->id)->orderBy('id')->pluck('valore')->map(fn ($v) => (float) $v)->all()))->toBe([12.0, 17.0]);
});

it('in parti uguali con «Riporta a 1000» e una tabella senza decimali: due decimali, 333.34, 333.33, 333.33', function () {
    $interi = partenzaSenzaDecimali($this, ['Box A' => 1]);

    creaConAlcuneUnita($this, ['unita' => [$this->unita['Box A'], $this->unita['Box B'], $this->unita['Box C']], 'modo' => 'uguali', 'riporta_a_1000' => true,
        'tabella_partenza_id' => $interi->id, 'nome' => 'Tre box alla pari'])->assertSessionHasNoErrors();

    $nuova = Tabella::query()->where('nome', 'Tre box alla pari')->firstOrFail();
    expect($nuova->numero_decimali)->toBe(2)
        ->and(array_values(quoteDi($nuova->id)))->toBe(['333.34', '333.33', '333.33']);
});

it('5997, 4000 e 3 su € 10.000,00 con «Riporta a 1000»: la cantina da 3 resta 0.30, la tabella nasce', function () {
    $interi = partenzaSenzaDecimali($this, ['Interno 1' => 5997, 'Interno 2' => 4000, 'Interno 3' => 3]);

    creaConAlcuneUnita($this, ['unita' => [$this->unita['Interno 1'], $this->unita['Interno 2'], $this->unita['Interno 3']], 'modo' => 'millesimi', 'riporta_a_1000' => true,
        'tabella_partenza_id' => $interi->id, 'nome' => 'Decimillesimi'])->assertSessionHasNoErrors();

    expect(array_values(quoteDi(Tabella::query()->where('nome', 'Decimillesimi')->firstOrFail()->id)))->toBe(['599.70', '400.00', '0.30']);
});

it('un valore maggiore di zero che «Riporta a 1000» porterebbe a zero ferma la creazione e la nomina; senza «Riporta a 1000» passa', function () {
    $piccola = partenzaSenzaDecimali($this, ['Box A' => '1000.00', 'Box C' => '0.001'], 2);
    $prima = Tabella::query()->count();
    $dati = richiestaBoxAeC($this, ['tabella_partenza_id' => $piccola->id, 'riporta_a_1000' => true, 'nome' => 'Box piccoli']);

    creaConAlcuneUnita($this, $dati)->assertSessionHasErrors(['unita' => 'Con «Riporta a 1000» Box C andrebbe a 0 e non pagherebbe niente: togli «Riporta a 1000» o toglila dalla scelta.']);
    creaConAlcuneUnita($this, $dati, json: true)->assertStatus(422)
        ->assertJsonValidationErrors(['unita' => 'Con «Riporta a 1000» Box C andrebbe a 0 e non pagherebbe niente: togli «Riporta a 1000» o toglila dalla scelta.']);
    expect(Tabella::query()->count())->toBe($prima);

    // «controlla» lo dice a parole e non propone nessuna tabella.
    $this->actingAs($this->andrea)->postJson(route('admin.gestionale.tabelle.con-alcune-unita.controlla', $this->c->id), $dati)->assertOk()
        ->assertJsonPath('azzerate', [$this->unita['Box C']])
        ->assertJsonPath('frase_azzerate', 'Con «Riporta a 1000» Box C andrebbe a 0 e non pagherebbe niente: togli «Riporta a 1000» o toglila dalla scelta.')
        ->assertJsonPath('esistente', null);

    creaConAlcuneUnita($this, array_merge($dati, ['riporta_a_1000' => false]))->assertSessionHasNoErrors();
    expect(Tabella::query()->count())->toBe($prima + 1);
});

// ─── La lettura delle unità e la rete caduta (Coda 1016, scettico 2b B11, B7) ─────────────────────────────────────

it('«controlla» legge le unità del condominio una volta sola, qualunque sia il numero delle unità scelte', function () {
    $letture = function (array $unita) {
        $quante = 0;
        DB::listen(function ($q) use (&$quante) {
            if (preg_match('/from\s+["`]immobili["`]/i', $q->sql)) {
                $quante++;
            }
        });
        $this->actingAs($this->andrea)->postJson(route('admin.gestionale.tabelle.con-alcune-unita.controlla', $this->c->id), richiestaBoxAeC($this, ['unita' => $unita]))->assertOk();

        return $quante;
    };

    $due = $letture([$this->unita['Box A'], $this->unita['Box C']]);
    $sette = $letture(array_values($this->unita));

    expect($due)->toBe($sette)->and($sette)->toBeLessThanOrEqual(1);
});

it('senza «Modifica condomini» la risposta è 403 per le tre rotte e non nasce niente', function () {
    $ruolo = RuoloSpatie::create(['name' => 'Segreteria', 'guard_name' => 'web']);
    $ruolo->givePermissionTo(PermissionEnum::ACCESS_ADMIN_PANEL->value);
    $segreteria = User::factory()->create(['email_verified_at' => now()]);
    $segreteria->assignRole($ruolo);
    $prima = Tabella::query()->count();

    creaConAlcuneUnita($this, richiestaBoxAeC($this), $segreteria)->assertForbidden();
    $this->actingAs($segreteria)->getJson(route('admin.gestionale.tabelle.con-alcune-unita.dati', $this->c->id))->assertForbidden();
    $this->actingAs($segreteria)->postJson(route('admin.gestionale.tabelle.con-alcune-unita.controlla', $this->c->id), richiestaBoxAeC($this))->assertForbidden();

    expect(Tabella::query()->count())->toBe($prima);
});

// ─── La tabella che c'è già ───────────────────────────────────────────────────────────────────────────────────────

it('la tabella che c\'è già, con le stesse unità e gli stessi valori, si propone; con valori diversi no', function () {
    $controlla = fn (array $cambia = []) => $this->actingAs($this->andrea)->postJson(route('admin.gestionale.tabelle.con-alcune-unita.controlla', $this->c->id), richiestaBoxAeC($this, $cambia));

    $controlla()->assertOk()->assertJsonPath('esistente', null);

    creaConAlcuneUnita($this, richiestaBoxAeC($this))->assertSessionHasNoErrors();
    $box = Tabella::query()->where('nome', 'Box A e C')->firstOrFail();

    $controlla()->assertJsonPath('esistente.id', $box->id)->assertJsonPath('esistente.nome', 'Box A e C')
        ->assertJsonPath('valori.' . $this->unita['Box A'], '12.50');
    // Le stesse proporzioni con altri valori (416.67 e 583.33) sono un'altra tabella.
    $controlla(['riporta_a_1000' => true])->assertJsonPath('esistente', null)->assertJsonPath('valori.' . $this->unita['Box A'], '416.67');
    // Le stesse unità in parti uguali: un'altra tabella.
    $controlla(['modo' => 'uguali'])->assertJsonPath('esistente', null);
    // Unità diverse: un'altra tabella.
    $controlla(['unita' => [$this->unita['Box A'], $this->unita['Box B']]])->assertJsonPath('esistente', null);

    // Dopo «Crea lo stesso» le tabelle uguali sono due, e la finestra ne propone la prima.
    creaConAlcuneUnita($this, richiestaBoxAeC($this, ['nome' => 'Box A e C (2)']))->assertSessionHasNoErrors();
    $controlla()->assertJsonPath('esistente.id', $box->id);
    expect(Tabella::query()->whereIn('nome', ['Box A e C', 'Box A e C (2)'])->count())->toBe(2);
});

it('«controlla» dice a parole le unità senza millesimi e non propone nessuna tabella', function () {
    DB::table('quote_tabella')->where('tabella_id', $this->proprieta->id)->where('immobile_id', $this->unita['Box C'])->update(['valore' => null]);

    $this->actingAs($this->andrea)->postJson(route('admin.gestionale.tabelle.con-alcune-unita.controlla', $this->c->id), richiestaBoxAeC($this))->assertOk()
        ->assertJsonPath('senza_valore', [$this->unita['Box C']])
        ->assertJsonPath('frase_senza_valore', 'Box C non ha millesimi in «Proprietà»: toglila dalla scelta o scegli «In parti uguali».')
        ->assertJsonPath('esistente', null);
});

// ─── I dati della finestra ────────────────────────────────────────────────────────────────────────────────────────

it('i dati della finestra: le unità con scala e titolari, i valori di ogni tabella in millesimi, la tabella generale proposta', function () {
    $r = $this->actingAs($this->andrea)->getJson(route('admin.gestionale.tabelle.con-alcune-unita.dati', $this->c->id))->assertOk();

    $unita = collect($r->json('unita'));
    expect($unita)->toHaveCount(7)
        ->and($unita->firstWhere('nome', 'Interno 2')['scala'])->toBe(['id' => $this->scalaA, 'nome' => 'Scala A'])
        ->and($unita->firstWhere('nome', 'Box A')['scala'])->toBeNull()
        ->and($unita->firstWhere('nome', 'Box A')['proprietari'])->toBe(['Rossi Mario'])
        // L'ordine della bozza approvata: prima la scala A, **in fondo** chi non ha scala (i box); dentro, per nome.
        ->and($unita->pluck('nome')->all())->toBe(['Interno 1', 'Interno 2', 'Interno 3', 'Box A', 'Box B', 'Box C', 'Box D']);
    $tabelle = collect($r->json('tabelle'));
    expect($tabelle)->toHaveCount(1)
        ->and($tabelle[0]['nome'])->toBe('Proprietà')
        ->and($tabelle[0]['decimali'])->toBe(2)
        ->and($tabelle[0]['valori'][(string) $this->unita['Box C']])->toBe('17.50')
        ->and($r->json('predefinita'))->toBe($this->proprieta->id);
});

it('la tabella generale proposta è quella scelta per le assemblee, se c\'è', function () {
    $altra = Tabella::query()->create(['condominio_id' => $this->c->id, 'nome' => 'Generale', 'tipo' => 'standard', 'quota' => 'millesimi', 'numero_decimali' => 2]);
    DB::table('condomini')->where('id', $this->c->id)->update(['tabella_proprieta_id' => $altra->id]);

    $this->actingAs($this->andrea)->getJson(route('admin.gestionale.tabelle.con-alcune-unita.dati', $this->c->id))->assertJsonPath('predefinita', $altra->id);
});

// ─── Il registro delle modifiche ──────────────────────────────────────────────────────────────────────────────────

it('scrive una riga sola nel registro delle modifiche, per la creazione e non per ogni quota', function () {
    $prima = RegistroModifica::query()->max('id') ?? 0;

    creaConAlcuneUnita($this, richiestaBoxAeC($this, ['riporta_a_1000' => true]))->assertSessionHasNoErrors();

    $tabella = Tabella::query()->where('nome', 'Box A e C')->firstOrFail();
    $righe = RegistroModifica::query()->where('id', '>', $prima)->where('autore_tipo', 'persona')->get();
    expect($righe)->toHaveCount(1)
        ->and($righe[0]->area)->toBe('millesimi')
        ->and($righe[0]->oggetto_tipo)->toBe('tabella')
        ->and((int) $righe[0]->oggetto_id)->toBe($tabella->id)
        ->and($righe[0]->oggetto_nome)->toBe('Tabella «Box A e C»')
        ->and($righe[0]->riepilogo)->toBe('Tabella «Box A e C» creata con alcune unità: 2 unità, millesimi di «Proprietà», riportati a 1000')
        ->and($righe[0]->condomini())->toBe([$this->c->id => 'Via Roma 12'])
        ->and(ContestoDelRegistro::scrittureFuoriGesto())->toBe([]);
});

it('un rifiuto non lascia righe nel registro', function () {
    $prima = RegistroModifica::query()->max('id') ?? 0;

    creaConAlcuneUnita($this, richiestaBoxAeC($this, ['unita' => []]))->assertSessionHasErrors('unita');

    expect(RegistroModifica::query()->where('id', '>', $prima)->where('autore_tipo', 'persona')->count())->toBe(0);
});

// ─── Il giro intero: la tabella nuova, la voce, il piano rate ─────────────────────────────────────────────────────

/** Il condominio del giro: quattro unità (A, B, C, D) con quattro proprietari, l'esercizio 2026 e il piano dei conti vuoto. */
function giroDelTetto($test): array
{
    $s = b52tCondominio();
    $e = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'stato' => 'aperto']);
    $g = app(CondominioService::class)->createDefaultGestione($s['c'], $e);
    b52tUnita($s, 'A', 'rossi', $s['tabella'], 12.5);
    b52tUnita($s, 'B', 'bianchi', $s['tabella'], 10.0);
    b52tUnita($s, 'C', 'verdi', $s['tabella'], 17.5);
    b52tUnita($s, 'D', 'neri', $s['tabella'], 20.0);
    $pc = PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $g->id, 'nome' => 'Piano dei conti 2026']);

    return $s + ['e' => $e, 'g' => $g, 'pc' => $pc];
}

/** Crea la tabella dalla rotta e la dà indietro, come la finestra della voce la riceve. */
function tabellaDelGiro($test, array $s, array $unita, string $modo, string $nome): Tabella
{
    $id = $test->actingAs($test->user)->postJson(route('admin.gestionale.tabelle.con-alcune-unita.store', $s['c']->id), [
        'unita' => array_map(fn ($sigla) => $s['unita'][$sigla]->id, $unita), 'modo' => $modo, 'tabella_partenza_id' => $s['tabella']->id, 'riporta_a_1000' => false, 'nome' => $nome,
    ])->assertCreated()->json('id');

    return Tabella::query()->findOrFail($id);
}

it('il giro intero: dalla tabella nuova alla voce al piano rate, € 125,00 e € 175,00 nelle rate, zero per gli altri', function () {
    $s = giroDelTetto($this);
    $nuova = tabellaDelGiro($this, $s, ['A', 'C'], 'millesimi', 'Box A e C');
    b52tVoce($this, $s, 'Tetto dei box', 'spesa', '300,00', $nuova);

    b52tPiano($this, $s);
    $piano = \App\Models\Gestionale\PianoRate::query()->where('gestione_id', $s['g']->id)->firstOrFail();
    $somme = b52tSommeQuote($piano);

    expect($somme['Rossi'] ?? 0)->toBe(12500)
        ->and($somme['Verdi'] ?? 0)->toBe(17500)
        ->and($somme['Bianchi'] ?? 0)->toBe(0)
        ->and($somme['Neri'] ?? 0)->toBe(0)
        ->and(b52tQuoteDelMotore($piano))->toBe(30000);
});

it('il giro intero in parti uguali: € 150,00 e € 150,00, zero per gli altri', function () {
    $s = giroDelTetto($this);
    $nuova = tabellaDelGiro($this, $s, ['A', 'C'], 'uguali', 'Box A e C alla pari');
    b52tVoce($this, $s, 'Tetto dei box', 'spesa', '300,00', $nuova);

    b52tPiano($this, $s);
    $somme = b52tSommeQuote(\App\Models\Gestionale\PianoRate::query()->where('gestione_id', $s['g']->id)->firstOrFail());

    expect($somme['Rossi'] ?? 0)->toBe(15000)
        ->and($somme['Verdi'] ?? 0)->toBe(15000)
        ->and($somme['Bianchi'] ?? 0)->toBe(0)
        ->and($somme['Neri'] ?? 0)->toBe(0);
});

it('lo stesso caso del vitest: tre unità, € 100,00 in parti uguali, le cifre del motore sono 33,34, 33,33 e 33,33', function () {
    $s = giroDelTetto($this);
    $nuova = tabellaDelGiro($this, $s, ['A', 'B', 'C'], 'uguali', 'Tre box');
    b52tVoce($this, $s, 'Cancello', 'spesa', '100,00', $nuova);

    b52tPiano($this, $s);
    $somme = b52tSommeQuote(\App\Models\Gestionale\PianoRate::query()->where('gestione_id', $s['g']->id)->firstOrFail());

    // Il caso sta nella fixture con l'ordine delle unità della tabella: la prima prende il centesimo.
    $caso = collect(json_decode(file_get_contents(base_path('tests/Fixtures/tabella_con_alcune_unita_casi.json')), true)['valori'])
        ->firstWhere('che_cosa', 'Tre unità in parti uguali su 100,00 euro: 33,34 e due da 33,33');
    expect($caso['euro'])->toBe([3334, 3333, 3333])
        ->and([$somme['Rossi'] ?? 0, $somme['Bianchi'] ?? 0, $somme['Verdi'] ?? 0])->toBe($caso['euro'])
        ->and($somme['Neri'] ?? 0)->toBe(0);
});

it('con due titolari in una unità il motore dà il centesimo che avanza a quella unità, e l\'anteprima alla prima: la differenza è di un centesimo', function () {
    $caso = json_decode(file_get_contents(base_path('tests/Fixtures/tabella_con_alcune_unita_casi.json')), true, 512, JSON_THROW_ON_ERROR)['due_titolari'][0];
    $s = giroDelTetto($this);
    // La seconda unità (B) ha due titolari al 50 per cento: Bianchi e un'altra persona.
    $b = $s['unita']['B'];
    DB::table('anagrafica_immobile')->where('immobile_id', $b->id)->update(['quota' => 50]);
    $altra = \App\Models\Anagrafica::forceCreate(['nome' => 'Gialli', 'email' => 'gialli@test.it', 'indirizzo' => 'Via Roma 1', 'codice_fiscale' => 'GLLXXX0000000099']);
    $altra->condomini()->syncWithoutDetaching([$s['c']->id]);
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $altra->id, 'immobile_id' => $b->id, 'tipologia' => 'proprietario', 'quota' => 50, 'attivo' => true,
        'data_inizio' => '2019-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);

    $nuova = tabellaDelGiro($this, $s, ['A', 'B', 'C'], 'uguali', 'Tre box, uno in due');
    b52tVoce($this, $s, 'Cancello', 'spesa', '100,00', $nuova);
    b52tPiano($this, $s);
    $somme = b52tSommeQuote(\App\Models\Gestionale\PianoRate::query()->where('gestione_id', $s['g']->id)->firstOrFail());

    // Per unità: A = Rossi, B = Bianchi + Gialli, C = Verdi.
    $motore = [$somme['Rossi'] ?? 0, ($somme['Bianchi'] ?? 0) + ($somme['Gialli'] ?? 0), $somme['Verdi'] ?? 0];
    expect($motore)->toBe($caso['motore_per_unita'])
        ->and(array_sum($motore))->toBe($caso['importo_centesimi'])
        ->and($caso['anteprima'])->not->toBe($motore);
    foreach ($motore as $i => $cifra) {
        expect(abs($cifra - $caso['anteprima'][$i]))->toBeLessThanOrEqual(1);
    }
});
