<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le ore scritte dal server si leggono nel fuso dell'utente (`app.user_timezone`), non in UTC.
 *
 * I timestamp restano in UTC nel database. Una pagina, una stampa o un file che scrive il giorno e l'ora di un istante li converte con
 * `DateHelper::istanteUtente()`: un'importazione finita alle 23:30 UTC del 15/12 si legge «16/12/2026 00:30», d'estate con due ore in più.
 *
 * La catena: l'importazione completata → la pagina di esito, i controlli dopo l'importazione e il rapporto in PDF dicono la stessa ora.
 *
 * Cosa NON copre: gli orari scritti a mano (sedute, consegne della PEC, agenda), che sono salvati come si leggono e non si convertono; i
 * punti che mostrano solo il giorno.
 */

use App\Helpers\DateHelper;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\ImportBatch;
use App\Models\Saldo;
use App\Models\User;
use App\Services\Gestionale\SaldoEsercizioService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Database\Seeders\RolesAndPermissionsSeeder;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/../Allegati/AllegatiScenario.php';
require_once __DIR__.'/../Pdf/Support/CartaDelloStudio.php';

/** L'istante in UTC e come lo legge l'amministratore a Roma: d'inverno un'ora in più, d'estate due. */
dataset('ore_istanti', [
    'inverno' => ['2026-12-15 23:30:00', '16/12/2026 00:30'],
    'estate' => ['2026-07-15 23:30:00', '16/07/2026 01:30'],
]);

afterEach(function () {
    Carbon::setTestNow();
});

function oreAmministratore(): User
{
    (new RolesAndPermissionsSeeder())->run();
    app()[PermissionRegistrar::class]->forgetCachedPermissions();
    $utente = User::factory()->create(['email_verified_at' => now()]);
    $utente->assignRole('amministratore');

    return $utente;
}

/** Un'importazione arrivata in fondo, completata all'istante dato (UTC). */
function oreImportazione(Condominio $condominio, string $istante): ImportBatch
{
    return ImportBatch::create([
        'sorgente' => 'danea',
        'stato' => ImportBatch::STATO_COMPLETATO,
        'condominio_id' => $condominio->id,
        'completato_at' => Carbon::parse($istante, 'UTC'),
        'rapporto' => [
            'livelli' => [['livello' => 'tabelle', 'etichetta' => 'Tabelle millesimali', 'creati' => 1, 'uniti' => 0, 'saltati' => 0,
                'riuscito' => true, 'gia_a_posto' => false, 'prerequisiti_mancanti' => [], 'avvisi' => []]],
            'generato_il' => Carbon::parse($istante, 'UTC')->toIso8601String(),
        ],
    ]);
}

it('la fine di un\'importazione ha la stessa ora in esito, nei controlli e nel rapporto in PDF', function (string $istante, string $atteso) {
    Storage::fake('local');
    Storage::fake('public');
    $this->withoutVite();
    $this->travelTo(Carbon::parse($istante, 'UTC'));
    $utente = oreAmministratore();
    $condominio = Condominio::factory()->create(['nome' => 'Condominio Le Querce']);
    $lotto = oreImportazione($condominio, $istante);

    $this->actingAs($utente)->get(route('import.esito', $lotto->uuid))->assertOk()
        ->assertInertia(fn ($pagina) => $pagina->where('lotto.completato_at', $atteso));

    $this->actingAs($utente)->get(route('admin.gestionale.controlli-import.index', $condominio))->assertOk()
        ->assertInertia(fn ($pagina) => $pagina->where('importazioni.0.quando', $atteso));

    $pdf = (string) $this->actingAs($utente)->get(route('import.rapporto', $lotto->uuid))->assertOk()->getContent();
    expect(cdsTesto($pdf, 1))->toContain($atteso);
})->with('ore_istanti');

it('un\'importazione rimasta a metà dice a che ora è cominciata nell\'ora dell\'amministratore', function (string $istante, string $atteso) {
    $this->withoutVite();
    $this->travelTo(Carbon::parse($istante, 'UTC'));
    $utente = oreAmministratore();
    ImportBatch::create(['sorgente' => 'danea', 'stato' => ImportBatch::STATO_IN_CORSO, 'user_id' => $utente->id]);

    $this->actingAs($utente)->get(route('import.index'))->assertOk()
        ->assertInertia(fn ($pagina) => $pagina->where('interrotte.0.iniziata_il', $atteso));
})->with('ore_istanti');

it('la scheda di una scrittura e le sue scritture collegate hanno l\'ora di registrazione nel fuso dell\'amministratore', function (string $istante, string $atteso) {
    $this->withoutVite();
    $this->travelTo(Carbon::parse($istante, 'UTC'));
    [$condominio, $esercizio, $gestione] = setupContabile();
    $utente = oreAmministratore();
    $dati = [
        'condominio_id' => $condominio->id, 'esercizio_id' => $esercizio->id, 'gestione_id' => $gestione->id,
        'data_registrazione' => '2026-07-15', 'data_competenza' => '2026-07-15', 'causale' => 'Scrittura di prova',
        'tipo_movimento' => \App\Enums\TipoMovimentoContabile::RETTIFICA->value, 'stato' => 'registrata',
    ];
    $padre = ScritturaContabile::create($dati);
    ScritturaContabile::create($dati + ['scrittura_padre_id' => $padre->id]);

    $this->actingAs($utente)->get(route('admin.gestionale.scritture.show', [$condominio, $padre]))->assertOk()
        ->assertInertia(fn ($pagina) => $pagina
            ->where('scrittura.created_at', $atteso)
            ->where('scrittura.figlie.0.created_at', $atteso));
})->with('ore_istanti');

it('la nota del saldo processato porta l\'ora dell\'amministratore', function (string $istante, string $atteso) {
    $this->travelTo(Carbon::parse($istante, 'UTC'));
    [$condominio, $esercizio, $gestione, , , , $immobileId] = setupContabile();
    Saldo::create([
        'esercizio_id' => $esercizio->id, 'condominio_id' => $condominio->id, 'gestione_id' => $gestione->id,
        'anagrafica_id' => Anagrafica::factory()->create()->id, 'immobile_id' => $immobileId,
        'saldo_iniziale' => 30000, 'origine' => 'manuale', 'is_applicato' => true,
    ]);

    app(SaldoEsercizioService::class)->allineaFlagGestione($gestione, 30000);

    expect($gestione->fresh()->nota_saldo)->toEndWith('processato il ' . $atteso);
})->with('ore_istanti');

it('l\'elenco dello ZIP degli allegati scrive «Caricato il» nell\'ora dell\'amministratore', function (string $istante, string $atteso) {
    $this->travelTo(Carbon::parse($istante, 'UTC'));
    algPrepara($this);
    $this->withoutVite();
    $autore = algUtente([$this->aurora->id], 'Mario Rossi');
    algAllegatoSalvato(algSegnalazione($this->aurora, $autore), $autore, 'foto.jpg');

    $risposta = $this->actingAs($this->admin)->get(route('admin.allegati.zip'))->assertOk();
    $file = $risposta->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive();
    expect($zip->open($file))->toBeTrue();
    $csv = (string) $zip->getFromName('elenco.csv');
    $zip->close();
    $riga = str_getcsv(explode("\n", trim($csv))[1], ';', '"', '');

    expect($riga[5])->toBe(CarbonImmutable::createFromFormat('d/m/Y H:i', $atteso)->format('Y-m-d H:i') . ':00');
})->with('ore_istanti');

it('il conto di una cassa eliminata è archiviato con il giorno e l\'ora dell\'amministratore', function (string $istante, string $atteso) {
    $this->travelTo(Carbon::parse($istante, 'UTC'));
    [$condominio] = setupContabile();
    $this->actingAs(oreAmministratore());
    $this->post(route('admin.gestionale.casse.store', $condominio->id), ['nome' => 'Cassa di prova', 'tipo' => 'contanti'])
        ->assertSessionHasNoErrors();
    $cassa = Cassa::where('condominio_id', $condominio->id)->where('nome', 'Cassa di prova')->latest('id')->firstOrFail();
    $contoId = (int) $cassa->conto_contabile_id;

    $this->delete(route('admin.gestionale.casse.destroy', [$condominio->id, $cassa->id]))->assertRedirect();

    $conto = ContoContabile::findOrFail($contoId);
    expect($conto->note)->toBe('Cassa eliminata in data ' . $atteso)
        ->and($conto->nome)->toEndWith('(Archiviato ' . substr($atteso, 0, 10) . ')');
})->with('ore_istanti');

it('istanteUtente converte nel fuso configurato, non tocca l\'istante di partenza e lascia vuoto ciò che è vuoto', function () {
    $istante = CarbonImmutable::parse('2026-12-15 23:30:00', 'UTC');
    $mutabile = Carbon::parse('2026-12-15 23:30:00', 'UTC');

    expect(DateHelper::istanteUtente($istante))->toBe('16/12/2026 00:30')
        ->and(DateHelper::istanteUtente($mutabile, 'H:i'))->toBe('00:30')
        ->and($mutabile->format('Y-m-d H:i e'))->toBe('2026-12-15 23:30 UTC')
        ->and(DateHelper::istanteUtente(null))->toBeNull();

    config(['app.user_timezone' => 'America/New_York']);
    expect(DateHelper::istanteUtente($istante))->toBe('15/12/2026 18:30');
});

/**
 * Un `_at` formattato con le ore senza passare da un cambio di fuso: `$x->created_at?->format('d/m/Y H:i')`, anche spezzato su più righe o
 * dentro `Carbon::parse(…)`. Restituisce i pezzi di codice trovati.
 *
 * @return list<string>
 */
function oreSenzaFuso(string $codice): array
{
    // Gli argomenti di una chiamata, con le parentesi fino a due livelli.
    $argomenti = '\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\)';
    $passo = '\s*\??->\s*\w+\s*';
    $trovati = [];
    preg_match_all(
        '/\w+_at\b\)*((?:' . $passo . $argomenti . ')*?)\s*\??->\s*format\(\s*([\'"])(?:(?!\2).)*?H:i(?:(?!\2).)*\2/',
        $codice,
        $pezzi,
        PREG_SET_ORDER,
    );
    foreach ($pezzi as $pezzo) {
        if (preg_match('/->\s*(setTimezone|timezone|tz)\s*\(/', $pezzo[1]) !== 1) {
            $trovati[] = $pezzo[0];
        }
    }

    return $trovati;
}

it('guardia — la ricerca riconosce un\'ora senza fuso e lascia stare quella convertita', function () {
    expect(oreSenzaFuso("\$b->completato_at?->format('d/m/Y H:i')"))->toHaveCount(1)
        ->and(oreSenzaFuso("\$b->created_at\n    ->copy()\n    ->format('H:i')"))->toHaveCount(1)
        ->and(oreSenzaFuso("Carbon::parse(\$r->created_at)->format('d/m/Y \\a\\l\\l\\e H:i')"))->toHaveCount(1)
        ->and(oreSenzaFuso("\$s->created_at?->timezone((string) config('app.user_timezone', 'Europe/Rome'))->format('d/m/Y H:i')"))->toBe([])
        ->and(oreSenzaFuso("\$s->created_at->copy()->setTimezone(config('app.user_timezone', 'Europe/Rome'))->format('H:i')"))->toBe([])
        ->and(oreSenzaFuso("\$s->created_at?->format('d/m/Y')"))->toBe([]);
});

it('guardia — in app/Http, in app/Livewire e nelle viste nessun istante _at si scrive con le ore senza il fuso dell\'utente', function () {
    $trovati = [];
    foreach ([base_path('app/Http'), base_path('app/Livewire'), base_path('resources/views')] as $cartella) {
        $file = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($cartella, FilesystemIterator::SKIP_DOTS));
        foreach ($file as $f) {
            if ($f->getExtension() !== 'php') {
                continue;
            }
            foreach (oreSenzaFuso((string) file_get_contents($f->getPathname())) as $pezzo) {
                $trovati[] = str_replace(base_path() . '/', '', $f->getPathname()) . ': ' . $pezzo;
            }
        }
    }

    expect($trovati)->toBe([], 'Usare DateHelper::istanteUtente() per le ore di un istante del database.');
});
