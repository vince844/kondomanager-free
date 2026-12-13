<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Exceptions\Gestionale\EsercizioDaAprireException;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\RegistroModifica;
use App\Services\CondominioService;
use App\Services\Gestionale\Esercizi\CreazioneDellEsercizio;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Tappa 4a, una porta sola (G2-02; decisioni 1120, 1123, 1125): un esercizio nasce da `CreazioneDellEsercizio`, da qualunque dei tre punti. Il quarto,
 * la pagina «Nuovo esercizio», non c'è più (decisione 1216): il suo indirizzo porta al wizard del condominio.
 */
function t4aCondominioCon(array $esercizi): Condominio
{
    $c = Condominio::factory()->create();
    foreach ($esercizi as [$nome, $dal, $al, $stato]) {
        Esercizio::create(['condominio_id' => $c->id, 'nome' => $nome, 'descrizione' => $nome, 'data_inizio' => $dal, 'data_fine' => $al, 'stato' => $stato]);
    }

    return $c;
}

function t4aDati(string $nome, string $dal, string $al): array
{
    return ['nome' => $nome, 'descrizione' => $nome, 'data_inizio' => $dal, 'data_fine' => $al];
}

it('i tre punti che creano un esercizio chiamano la funzione unica e nessuno scrive la riga da sé', function () {
    $punti = [
        'app/Services/CondominioService.php',
        'app/Services/Import/Livelli/LivelloEsercizi.php',
        'app/Services/Gestionale/Esercizi/AperturaDellEsercizio.php',
    ];
    foreach ($punti as $file) {
        $codice = file_get_contents(base_path($file));
        expect($codice)->toContain('CreazioneDellEsercizio')
            ->and($codice)->not->toContain('Esercizio::create(');
    }

    // La regola dello stato vive in una funzione sola: la porta la chiama e non la copia. La Request di «Nuovo esercizio», che la chiamava anche lei,
    // non c'è più (decisione 1216), e il controller degli esercizi non crea niente.
    $porta = file_get_contents(base_path('app/Services/Gestionale/Esercizi/CreazioneDellEsercizio.php'));
    expect($porta)->toContain('StatoDellEsercizioNuovo::per(')
        ->and($porta)->not->toContain('Esercizio::TERMINATO')
        ->and($porta)->not->toContain('Esercizio::BLOCCATO');
    expect(file_exists(base_path('app/Http/Requests/Gestionale/Esercizio/CreateEsercizioRequest.php')))->toBeFalse();
    $controller = file_get_contents(base_path('app/Http/Controllers/Gestionale/Esercizi/EsercizioController.php'));
    expect($controller)->not->toContain('function store(')
        ->and($controller)->not->toContain('CreazioneDellEsercizio')
        ->and($controller)->not->toContain('Esercizio::create(');

    // Il clic dell'apertura dichiara il suo stato.
    expect(file_get_contents(base_path($punti[2])))->toContain('Esercizio::IN_CORSO, $ordinaria');
});

it('nessun altro punto di app/ o dei seeder scrive un esercizio: solo la funzione unica', function () {
    $eccezioni = ['app/Services/Gestionale/Esercizi/CreazioneDellEsercizio.php' => 'la porta', 'app/Services/Gestionale/Esercizi/AperturaDellEsercizio.php' => 'new Esercizio(): il transitorio, mai salvato'];
    $trovati = [];
    foreach ([app_path(), database_path('seeders')] as $radice) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($radice, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $relativo = str_replace(base_path().'/', '', $file->getPathname());
            if (isset($eccezioni[$relativo])) {
                continue;
            }
            if (preg_match("/\bEsercizio::(create|insert|forceCreate)\(|new Esercizio\(|table\('esercizi'\)->insert/", (string) file_get_contents($file->getPathname())) === 1) {
                $trovati[] = $relativo;
            }
        }
    }
    expect($trovati)->toBe([]);
});

it('la porta prende il lucchetto sul condominio prima di leggere gli esercizi, e lo stato lo sceglie sotto il lucchetto', function () {
    $c = t4aCondominioCon([['Esercizio 2026', '2026-01-01', '2026-12-31', Esercizio::IN_CORSO]]);
    $query = [];
    \Illuminate\Support\Facades\DB::listen(function ($q) use (&$query) {
        $query[] = $q->sql;
    });

    app(CreazioneDellEsercizio::class)->crea($c, t4aDati('Esercizio 2025', '2025-01-01', '2025-12-31'), annoPassato: true);

    $tabelle = array_map(fn (string $sql) => preg_match('/from "?(\w+)"?/i', $sql, $m) === 1 ? $m[1] : '', $query);
    $primaDelCondominio = array_search('condomini', $tabelle, true);
    $primaDegliEsercizi = array_search('esercizi', $tabelle, true);
    expect($primaDelCondominio)->not->toBeFalse()
        ->and($primaDegliEsercizi)->not->toBeFalse()
        ->and($primaDelCondominio)->toBeLessThan($primaDegliEsercizi);
    // Il lucchetto è quello del clic: la stessa istruzione.
    expect(file_get_contents(base_path('app/Services/Gestionale/Esercizi/CreazioneDellEsercizio.php')))->toContain('lockForUpdate()');
});

it('lo stato non si porta dalla validazione: sotto il lucchetto la porta rilegge gli esercizi', function () {
    // Lo stato letto prima era «in corso», con il condominio vuoto; prima del salvataggio un'altra richiesta ha creato il suo in corso.
    $c = Condominio::factory()->create();
    expect(CreazioneDellEsercizio::statoPer($c->id, '2025-01-01'))->toBe(Esercizio::IN_CORSO);
    app(CreazioneDellEsercizio::class)->crea($c, t4aDati('Esercizio 2026', '2026-01-01', '2026-12-31'));

    $nato = app(CreazioneDellEsercizio::class)->crea($c, t4aDati('Esercizio 2025', '2025-01-01', '2025-12-31'), annoPassato: true);

    expect($nato->esercizio->stato)->toBe(Esercizio::TERMINATO)
        ->and(Esercizio::where('condominio_id', $c->id)->where('stato', Esercizio::IN_CORSO)->count())->toBe(1);
});

it('la porta rifiuta le sovrapposizioni sotto il lucchetto', function () {
    $c = Condominio::factory()->create();
    $primo = app(CreazioneDellEsercizio::class)->crea($c, t4aDati('Esercizio 2026', '2026-01-01', '2026-12-31'))->esercizio;

    // Due prime visite insieme: la seconda trova l'esercizio dell'anno già scritto, con le stesse date, e non ne fa un secondo.
    try {
        app(CreazioneDellEsercizio::class)->crea($c, t4aDati('Esercizio anno 2026', '2026-01-01', '2026-12-31'), rifiutaSovrapposizioni: true);
        $this->fail('Doveva rifiutare.');
    } catch (\App\Exceptions\Gestionale\EsercizioSovrappostoException $e) {
        expect($e->esercizio->id)->toBe($primo->id);
    }
    expect(Esercizio::where('condominio_id', $c->id)->count())->toBe(1);
});

it('senza esercizi nasce in corso, con l\'ordinaria agganciata con le date dell\'esercizio e la riga del registro', function () {
    $c = Condominio::factory()->create();

    $nato = app(CreazioneDellEsercizio::class)->crea($c, t4aDati('Esercizio 2026', '2026-01-01', '2026-12-31'));

    expect($nato->esercizio->stato)->toBe(Esercizio::IN_CORSO)
        ->and($nato->gestione->tipo)->toBe('ordinaria');
    $pivot = $nato->gestione->esercizi()->whereKey($nato->esercizio->id)->first()->pivot;
    expect((bool) $pivot->attiva)->toBeTrue()
        ->and(substr((string) $pivot->data_inizio, 0, 10))->toBe('2026-01-01')
        ->and(substr((string) $pivot->data_fine, 0, 10))->toBe('2026-12-31');
    expect(RegistroModifica::where('oggetto_id', $nato->esercizio->id)->where('oggetto_nome', 'like', '%Esercizio 2026%')->exists())->toBeTrue();
});

it('senza esercizi nasce in corso; dopo l\'ultimo senza in corso nasce in corso; prima di un esercizio no (1123, 1137)', function () {
    $c = t4aCondominioCon([['Esercizio 2026', '2026-01-01', '2026-12-31', Esercizio::TERMINATO]]);
    expect(CreazioneDellEsercizio::statoPer($c->id, '2025-01-01'))->toBe(Esercizio::TERMINATO)
        ->and(CreazioneDellEsercizio::statoPer($c->id, '2027-01-01'))->toBe(Esercizio::IN_CORSO);

    $c2 = t4aCondominioCon([['Esercizio 2026', '2026-01-01', '2026-12-31', Esercizio::APPROVATO]]);
    expect(CreazioneDellEsercizio::statoPer($c2->id, '2025-01-01'))->toBe(Esercizio::BLOCCATO)
        ->and(CreazioneDellEsercizio::statoPer($c2->id, '2027-01-01'))->toBe(Esercizio::IN_CORSO);
});

it('un anno prima dell\'in corso nasce terminato dall\'importazione; con dopo di sé un approvato, bloccato; un secondo in corso non nasce', function () {
    $c = t4aCondominioCon([['Esercizio 2026', '2026-01-01', '2026-12-31', Esercizio::IN_CORSO]]);

    $terminato = app(CreazioneDellEsercizio::class)->crea($c, t4aDati('Esercizio 2025', '2025-01-01', '2025-12-31'), annoPassato: true)->esercizio;
    expect($terminato->stato)->toBe(Esercizio::TERMINATO);

    $c2 = t4aCondominioCon([['Esercizio 2025', '2025-01-01', '2025-12-31', Esercizio::APPROVATO], ['Esercizio 2026', '2026-01-01', '2026-12-31', Esercizio::IN_CORSO]]);
    $bloccato = app(CreazioneDellEsercizio::class)->crea($c2, t4aDati('Esercizio 2024', '2024-01-01', '2024-12-31'), annoPassato: true)->esercizio;
    expect($bloccato->stato)->toBe(Esercizio::BLOCCATO);

    // Chi dichiara «in corso» con un in corso già presente non lo ottiene: un secondo in corso non nasce mai.
    expect(fn () => app(CreazioneDellEsercizio::class)->crea($c, t4aDati('Esercizio 2023', '2023-01-01', '2023-12-31'), Esercizio::IN_CORSO))
        ->toThrow(\LogicException::class);
    expect(Esercizio::where('condominio_id', $c->id)->where('stato', Esercizio::IN_CORSO)->count())->toBe(1)
        ->and(Esercizio::where('condominio_id', $c->id)->where('nome', 'Esercizio 2023')->exists())->toBeFalse();
});

it('la porta rifiuta un anno prima di un esercizio che c\'è già, per chi non è l\'importazione: con un in corso e senza', function () {
    $c = t4aCondominioCon([['Esercizio 2026', '2026-01-01', '2026-12-31', Esercizio::IN_CORSO]]);
    $senza = t4aCondominioCon([['Esercizio 2026', '2026-01-01', '2026-12-31', Esercizio::TERMINATO]]);

    foreach ([$c, $senza] as $condominio) {
        try {
            app(CreazioneDellEsercizio::class)->crea($condominio, t4aDati('Esercizio 2025', '2025-01-01', '2025-12-31'));
            $this->fail('Doveva rifiutare.');
        } catch (\App\Exceptions\Gestionale\AnnoPassatoNonSiCreaException $e) {
            expect($e->getMessage())->toBe('Il 2025 viene prima dell\'«Esercizio 2026»: un anno passato non si crea a mano. Le fatture rimaste del 2025 si registrano come pregresse nel 2026, '
                .'i debiti dell\'anno prima si scrivono nella pagina dei saldi, e la storia degli anni passati entra con l\'importazione.');
        }
        expect(Esercizio::where('condominio_id', $condominio->id)->count())->toBe(1);
    }
    // Il primo esercizio di un condominio senza esercizi si crea come prima.
    $vuoto = Condominio::factory()->create();
    expect(app(CreazioneDellEsercizio::class)->crea($vuoto, t4aDati('Esercizio 2025', '2025-01-01', '2025-12-31'))->esercizio->stato)->toBe(Esercizio::IN_CORSO);
});

it('un anno dopo l\'in corso si rifiuta con il codice e i dati del pulsante, e non nasce niente', function () {
    $c = t4aCondominioCon([['Esercizio 2026', '2026-01-01', '2026-12-31', Esercizio::IN_CORSO]]);

    try {
        app(CreazioneDellEsercizio::class)->crea($c, t4aDati('Esercizio 2027', '2027-01-01', '2027-12-31'));
        $this->fail('Doveva rifiutare.');
    } catch (EsercizioDaAprireException $e) {
        expect($e->codice())->toBe('esercizio_da_aprire')
            ->and($e->perIlPulsante())->toBe(['da_aprire' => '2027', 'dal' => '2027-01-01', 'al' => '2027-12-31']);
    }
    expect(Esercizio::where('condominio_id', $c->id)->count())->toBe(1);
});

it('i percorsi senza pagina non creano mai un secondo in corso', function () {
    $servizio = app(CondominioService::class);

    // Un in corso di un altro anno: il percorso lo restituisce, non ne crea uno per l'anno di oggi.
    $c = t4aCondominioCon([['Esercizio 2019', '2019-01-01', '2019-12-31', Esercizio::IN_CORSO]]);
    expect($servizio->createEsercizioForCondominio($c)->nome)->toBe('Esercizio 2019')
        ->and(Esercizio::where('condominio_id', $c->id)->count())->toBe(1);

    // Senza esercizi: nasce uno solo, in corso, e la seconda chiamata lo ritrova.
    $nuovo = Condominio::factory()->create();
    $primo = $servizio->createEsercizioForCondominio($nuovo);
    $secondo = $servizio->createEsercizioForCondominio($nuovo);
    expect($primo->stato)->toBe(Esercizio::IN_CORSO)
        ->and($secondo->id)->toBe($primo->id)
        ->and(Esercizio::where('condominio_id', $nuovo->id)->where('stato', Esercizio::IN_CORSO)->count())->toBe(1);

    // Un condominio con tutti gli esercizi chiusi alla scrittura riceve quello dell'anno di oggi, in corso, dopo l'ultimo.
    $chiuso = t4aCondominioCon([['Esercizio 2019', '2019-01-01', '2019-12-31', Esercizio::BLOCCATO]]);
    expect($servizio->createEsercizioForCondominio($chiuso)->stato)->toBe(Esercizio::IN_CORSO);
});

it('S9: il 2025 creato il 10/02/2026 con il 2026 in corso legge € 1.230,00 e una fattura di € 100,00 non apre la finestra dello sforo', function () {
    require_once base_path('tests/Feature/Gestionale/Beta51PianoRateScenario.php');
    $this->travelTo('2026-02-10 10:00:00');
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100]);
    $voce = (int) $s->voci['Pulizie']['conto']->id;

    $nato = app(CreazioneDellEsercizio::class)->crea($s->c, t4aDati('Esercizio 2025', '2025-01-01', '2025-12-31'), rifiutaSovrapposizioni: true, annoPassato: true)->esercizio;
    expect($nato->stato)->toBe(Esercizio::TERMINATO);

    $conti = collect($this->actingAs($s->admin)->get(route('admin.gestionale.fatture.create', [$s->c]))->assertOk()->viewData('page')['props']['conti'])->keyBy('id');
    $residui = (array) $conti[$voce]['residuo_per_esercizio'];
    expect($residui[(string) $nato->id])->toBe(123000)
        // € 100,00 di Pulizie nel 2025: nessuno sforo, il residuo resta positivo.
        ->and($residui[(string) $nato->id] - 10000)->toBeGreaterThan(0);
});
