<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Immobile;
use App\Models\ImportBatch;
use App\Models\Saldo;
use App\Models\Tabella;
use App\Models\User;
use App\Services\Import\Livelli\LivelloSaldi;
use Database\Seeders\TipologieImmobiliSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Il saldo del riparto con un numero che corrisponde a più unità: lo sceglie l'amministratore nella schermata di conferma.
 *
 * Il riparto di Danea porta solo il numero dell'unità («01»). Con due unità «1» nella stessa palazzina (gruppo A e gruppo B) il saldo non
 * sa dove andare. La schermata di conferma mostra un menu per saldo, vuoto, e sotto l'unità consigliata: l'unica in cui compare la persona
 * del saldo. «Importa» resta spento finché ogni saldo non ha la sua unità; «Usa i consigli» le prende tutte insieme; «Importa senza i saldi»
 * resta. La scelta si salva sul lotto e il saldo entra sull'unità scelta, con importo e segno del file.
 *
 * E l'unità che a una seconda importazione non si sa riconoscere si dice nella verifica, prima di scrivere qualunque cosa.
 *
 * Il riparto è quello della prova; l'Elenco unità si scrive qui, con nomi inventati.
 */
function sudsUtente(): User
{
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    foreach (['Accesso pannello amministratore', 'Importa dati', 'Crea condomini', 'Modifica condomini', 'Modifica anagrafiche'] as $nome) {
        Permission::firstOrCreate(['name' => $nome, 'guard_name' => 'web']);
    }
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo('Accesso pannello amministratore');
    $u = User::factory()->create();
    $u->assignRole($ruolo);
    $u->givePermissionTo(['Importa dati', 'Crea condomini', 'Modifica condomini', 'Modifica anagrafiche']);
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

    return $u->fresh();
}

/** Copia la fixture e sostituisce le righe sotto l'intestazione (e, se data, l'intestazione). */
function sudsFile(string $base, array $righe, ?array $intestazione = null): UploadedFile
{
    $libro = IOFactory::load(base_path('tests/Fixtures/import/danea/'.$base));
    $foglio = $libro->getSheet(0);
    $foglio->removeRow(2, max(1, $foglio->getHighestRow()));
    if ($intestazione !== null) {
        $foglio->removeColumn('A', 40);
        $foglio->fromArray([$intestazione], null, 'A1');
    }
    foreach ($righe as $i => $riga) {
        foreach (array_values($riga) as $c => $v) {
            if ($v !== null) {
                $foglio->setCellValueExplicit(Coordinate::stringFromColumnIndex($c + 1).($i + 2), (string) $v, DataType::TYPE_STRING);
            }
        }
    }
    $percorso = tempnam(sys_get_temp_dir(), 'suds_').'.xls';
    IOFactory::createWriter($libro, 'Xls')->save($percorso);

    return new UploadedFile($percorso, $base, 'application/vnd.ms-excel', test: true);
}

/** [palazzina, gruppo, progressivo, ruolo, nome] → righe dell'Elenco unità. */
function sudsElenco(array $unita): UploadedFile
{
    return sudsFile('elenco_unita.xls', array_map(fn (array $u) => [
        $u[0], $u[1], $u[2], null, null, null, 'Appartamento', $u[3], '0', $u[4], null, 'Via delle Fixture 1', '00100', 'Roma', 'RM',
    ], $unita));
}

function sudsRiparto(): UploadedFile
{
    return new UploadedFile(base_path('tests/Fixtures/import/danea/riparto_consuntivo.xls'), 'riparto_consuntivo.xls', 'application/vnd.ms-excel', test: true);
}

/**
 * Il riparto della prova (unità 01: ROSSI MARIA GRAZIA € 169,57 a credito e due titolari cessati; 02; 03) e un Elenco unità con due
 * unità «1» nella palazzina 1: gruppo A, di ROSSI MARIA GRAZIA, e gruppo B, di BLU CARLA.
 */
function sudsCarica(User $chi): ImportBatch
{
    test()->actingAs($chi)->post(route('import.store'), ['file' => [
        sudsRiparto(),
        sudsElenco([
            ['1', 'A', '1', 'Pr', 'ROSSI MARIA GRAZIA'],
            ['1', 'B', '1', 'Pr', 'BLU CARLA'],
            ['1', 'A', '2', 'Pr', 'NERI GIUSEPPE'],
            ['1', 'A', '3', 'Pr', 'GIALLI FRANCESCA'],
            ['1', 'A', '3', 'Co', 'RUSSO LUCA'],
        ]),
    ]])->assertSessionHasNoErrors()->assertRedirect();

    return ImportBatch::latest('id')->first();
}

function sudsAnteprima(User $chi, ImportBatch $batch): array
{
    return test()->actingAs($chi)->get(route('import.anteprima', $batch->uuid))->assertOk()->viewData('page')['props'];
}

/** Il saldo da assegnare di una persona (`null`: i saldi senza persona). */
function sudsSaldi(array $props, ?string $persona): array
{
    return array_values(array_filter($props['saldi_da_assegnare'], fn (array $s) => $s['persona'] === $persona));
}

beforeEach(function () {
    test()->seed(TipologieImmobiliSeeder::class);
    Storage::fake('local');
    $this->withoutVite();
});

it('l\'anteprima mostra i saldi da assegnare, con le unità candidate, le loro persone e il consiglio giusto', function () {
    $chi = sudsUtente();
    $props = sudsAnteprima($chi, sudsCarica($chi));

    $rossi = sudsSaldi($props, 'ROSSI MARIA GRAZIA');
    $senzaPersona = sudsSaldi($props, null);

    expect($props['saldi_da_assegnare'])->toHaveCount(3)
        ->and($rossi)->toHaveCount(1)
        ->and($rossi[0]['unita_del_riparto'])->toBe('01')
        ->and($rossi[0]['importo'])->toBe('€ 169,57')
        ->and($rossi[0]['verso'])->toBe('credito')
        ->and($rossi[0]['candidate'])->toBe([
            ['chiave' => '1-A-1', 'descrizione' => 'Palazzina 1 · gruppo A · n. 1', 'persone' => ['ROSSI MARIA GRAZIA']],
            ['chiave' => '1-B-1', 'descrizione' => 'Palazzina 1 · gruppo B · n. 1', 'persone' => ['BLU CARLA']],
        ])
        ->and($rossi[0]['consigliata'])->toBe('1-A-1')
        // Il consiglio è solo indicato: la scelta resta vuota.
        ->and($rossi[0]['scelta'])->toBeNull()
        // I saldi dei titolari cessati vanno sull'unità, senza persona: nessun consiglio.
        ->and($senzaPersona)->toHaveCount(2)
        ->and(array_column($senzaPersona, 'consigliata'))->toBe([null, null])
        ->and($props['confermabile'])->toBeFalse()
        ->and($props['senza_saldi']['possibile'])->toBeTrue()
        ->and(array_column($props['senza_saldi']['motivi'], 'codice'))->toBe(['saldi.unita_da_scegliere'])
        ->and($props['senza_saldi']['motivi'][0]['motivo'])->toBe('Resta da scegliere l\'unità di 3 saldi.');

    // Nella verifica: da decidere, non un errore, e il testo dice dove si sceglie.
    $verifica = $this->actingAs($chi)->get(route('import.verifica', sudsCarica($chi)->uuid))->viewData('page')['props'];
    $rilievo = collect(collect($verifica['livelli'])->firstWhere('chiave', 'saldi')['da_decidere'])->firstWhere('codice', 'saldi.unita_da_scegliere');
    expect($verifica['senza_errori'])->toBeTrue()
        ->and($rilievo['rimedio'] ?? $rilievo['strada'] ?? '')->toContain('nella schermata di conferma')
        ->and(json_encode($verifica, JSON_UNESCAPED_UNICODE))->not->toContain('palazzina alla volta')
        ->and(json_encode($verifica, JSON_UNESCAPED_UNICODE))->not->toContain('Indica tu');
});

it('senza la scelta la conferma non parte e non scrive niente', function () {
    $chi = sudsUtente();
    $batch = sudsCarica($chi);

    $this->actingAs($chi)->post(route('import.conferma', $batch->uuid))
        ->assertRedirect(route('import.anteprima', $batch->uuid))
        ->assertSessionHas('message', fn ($m) => ($m['type'] ?? null) === 'error' && str_contains($m['message'], 'Resta da scegliere l\'unità di 3 saldi'));

    expect(Condominio::count())->toBe(0)
        ->and($batch->fresh()->stato)->toBe(ImportBatch::STATO_IN_CORSO);
});

it('scelta l\'unità di ogni saldo, la conferma scrive il saldo sull\'unità scelta, con l\'importo e il segno del file', function () {
    $chi = sudsUtente();
    $batch = sudsCarica($chi);
    $props = sudsAnteprima($chi, $batch);

    // ROSSI sull'unità del gruppo B, contro il consiglio: vale la scelta di chi importa. I due saldi senza persona sul gruppo A.
    $this->actingAs($chi)->put(route('import.decisione', $batch->uuid), ['chiave' => sudsSaldi($props, 'ROSSI MARIA GRAZIA')[0]['chiave'], 'scelta' => '1-B-1'])
        ->assertSessionHasNoErrors()->assertRedirect();
    foreach (sudsSaldi($props, null) as $s) {
        $this->actingAs($chi)->put(route('import.decisione', $batch->uuid), ['chiave' => $s['chiave'], 'scelta' => '1-A-1'])
            ->assertSessionHasNoErrors()->assertRedirect();
    }

    $dopo = sudsAnteprima($chi, $batch);
    expect(array_column($dopo['saldi_da_assegnare'], 'scelta'))->toEqualCanonicalizing(['1-B-1', '1-A-1', '1-A-1'])
        ->and($dopo['confermabile'])->toBeTrue()
        ->and($dopo['senza_saldi']['motivi'])->toBe([]);

    $this->actingAs($chi)->post(route('import.conferma', $batch->uuid))->assertRedirect(route('import.esito', $batch->uuid));

    $gruppoA = Immobile::where('descrizione', 'Palazzina 1 · gruppo A · n. 1')->sole();
    $gruppoB = Immobile::where('descrizione', 'Palazzina 1 · gruppo B · n. 1')->sole();
    $rossi = Anagrafica::where('nome', 'ROSSI MARIA GRAZIA')->sole();

    expect($batch->fresh()->stato)->toBe(ImportBatch::STATO_COMPLETATO)
        ->and(Saldo::where('anagrafica_id', $rossi->id)->sole()->only(['immobile_id', 'saldo_iniziale']))
        ->toBe(['immobile_id' => $gruppoB->id, 'saldo_iniziale' => -16957])
        // I due titolari cessati, +74,28 e −43,75, in un saldo solo sull'unità scelta: € 30,53 a credito.
        ->and(Saldo::whereNull('anagrafica_id')->sole()->only(['immobile_id', 'saldo_iniziale']))
        ->toBe(['immobile_id' => $gruppoA->id, 'saldo_iniziale' => -3053]);
});

it('«Usa i consigli» sceglie la consigliata dei saldi che ce l\'hanno, e lascia vuoti gli altri', function () {
    $chi = sudsUtente();
    $batch = sudsCarica($chi);

    $this->actingAs($chi)->put(route('import.decisione', $batch->uuid), ['chiave' => LivelloSaldi::USA_I_CONSIGLI, 'scelta' => 'usa'])
        ->assertSessionHasNoErrors()->assertRedirect();

    $props = sudsAnteprima($chi, $batch);
    expect(sudsSaldi($props, 'ROSSI MARIA GRAZIA')[0]['scelta'])->toBe('1-A-1')
        ->and(array_column(sudsSaldi($props, null), 'scelta'))->toBe([null, null])
        ->and($props['confermabile'])->toBeFalse()
        ->and($props['senza_saldi']['motivi'][0]['motivo'])->toBe('Resta da scegliere l\'unità di 2 saldi.')
        ->and(array_keys($batch->fresh()->decisioni))->not->toContain(LivelloSaldi::USA_I_CONSIGLI);
});

it('«Importa senza i saldi» funziona anche con i saldi da assegnare', function () {
    $chi = sudsUtente();
    $batch = sudsCarica($chi);

    $this->actingAs($chi)->post(route('import.conferma', $batch->uuid), ['senza_saldi' => true])->assertRedirect(route('import.esito', $batch->uuid));

    expect($batch->fresh()->stato)->toBe(ImportBatch::STATO_COMPLETATO)
        ->and(Immobile::count())->toBe(4)
        ->and(Saldo::count())->toBe(0);
});

it('un\'unità che non è fra le candidate del saldo si rifiuta, e anche un saldo che non c\'è', function () {
    $chi = sudsUtente();
    $batch = sudsCarica($chi);
    $chiave = sudsSaldi(sudsAnteprima($chi, $batch), 'ROSSI MARIA GRAZIA')[0]['chiave'];

    // «1-A-2» è un'unità dei file, ma non ha il numero del saldo.
    $this->actingAs($chi)->put(route('import.decisione', $batch->uuid), ['chiave' => $chiave, 'scelta' => '1-A-2'])->assertSessionHasErrors('scelta');
    $this->actingAs($chi)->put(route('import.decisione', $batch->uuid), ['chiave' => LivelloSaldi::SCELTA_UNITA.'0000000000000000', 'scelta' => '1-A-1'])
        ->assertSessionHasErrors('scelta');

    expect($batch->fresh()->decisioni ?? [])->toBe([]);
});

it('una scelta rimasta sul lotto di un saldo che non c\'è più, o un\'unità non candidata scritta a mano, non vale e non rompe niente', function () {
    $chi = sudsUtente();
    $batch = sudsCarica($chi);
    $chiave = sudsSaldi(sudsAnteprima($chi, $batch), 'ROSSI MARIA GRAZIA')[0]['chiave'];
    $batch->update(['decisioni' => [LivelloSaldi::SCELTA_UNITA.'ffffffffffffffff' => '1-A-1', $chiave => '1-A-2']]);

    $props = sudsAnteprima($chi, $batch);

    expect(sudsSaldi($props, 'ROSSI MARIA GRAZIA')[0]['scelta'])->toBeNull()
        ->and($props['saldi_da_assegnare'])->toHaveCount(3)
        ->and($props['confermabile'])->toBeFalse();
});

it('l\'unità che a una seconda importazione non si sa riconoscere si dice nella verifica, e la conferma non scrive niente', function () {
    $chi = sudsUtente();
    $primo = sudsCarica($chi);
    $this->actingAs($chi)->post(route('import.conferma', $primo->uuid), ['senza_saldi' => true])->assertRedirect(route('import.esito', $primo->uuid));
    $persone = Anagrafica::count();

    // I soli millesimi, con un gruppo «C» che nessuna delle due unità «1» ha, e il riparto per la testata del condominio.
    $this->actingAs($chi)->post(route('import.store'), ['file' => [
        sudsFile('anagrafica_millesimi.xls', [['1', 'C', '1', 'VERDI ANNA', '700']], ['Palazzina', 'Gruppo', 'Progressivo', 'Proprietario', 'Generale']),
        sudsRiparto(),
    ]])->assertSessionHasNoErrors();
    $batch = ImportBatch::latest('id')->first();

    $verifica = $this->actingAs($chi)->get(route('import.verifica', $batch->uuid))->viewData('page')['props'];
    $unita = collect($verifica['livelli'])->firstWhere('chiave', 'unita');
    expect($verifica['senza_errori'])->toBeFalse()
        ->and(collect($unita['errori'] ?? [])->pluck('codice')->all())->toContain('unita.ambigua')
        ->and(json_encode($unita, JSON_UNESCAPED_UNICODE))->toContain('1-C-1')
        ->and(collect($verifica['passi'])->firstWhere('chiave', 'unita')['stato'])->toBe('errori');

    $props = sudsAnteprima($chi, $batch);
    foreach ($props['anteprima']['collisioni']['voci'] as $v) {
        $this->actingAs($chi)->put(route('import.decisione', $batch->uuid), ['chiave' => $v['chiave_decisione'], 'scelta' => 'salta'])->assertRedirect();
    }
    expect(sudsAnteprima($chi, $batch)['confermabile'])->toBeFalse();

    $this->actingAs($chi)->post(route('import.conferma', $batch->uuid))->assertRedirect(route('import.anteprima', $batch->uuid));
    $this->actingAs($chi)->post(route('import.conferma', $batch->uuid), ['senza_saldi' => true])->assertRedirect(route('import.anteprima', $batch->uuid));

    expect($batch->fresh()->stato)->toBe(ImportBatch::STATO_IN_CORSO)
        ->and($batch->fresh()->items()->count())->toBe(0)
        ->and(Anagrafica::count())->toBe($persone)
        ->and(Immobile::count())->toBe(4)
        ->and(Tabella::count())->toBe(0);
});
