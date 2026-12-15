<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Actions\Gestionale\Movimenti\StoreIncassoRateAction;
use App\Actions\Gestionale\Movimenti\StornoIncassoRateAction;
use App\Enums\NaturaStorno;
use App\Exceptions\Gestionale\GestioneIncassoDaScegliereException;
use App\Exceptions\Gestionale\GestioneParteInPiuNonValidaException;
use App\Exceptions\Gestionale\GestioneParteInPiuDaScegliereException;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\Rata;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\RigaScrittura;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\Gestione;
use App\Models\Immobile;
use App\Services\Gestionale\GestioniDellaScrittura;
use App\Services\Gestionale\Incassi\OrdineImputazione;
use App\Services\Gestionale\StatoPatrimonialeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * L'incasso su più gestioni (1.13.0-beta.3). Rossi deve € 120,00 sull'ordinaria e € 80,00 sul tetto, tutte e due con scadenza 30/06/2026. Senza il
 * filtro «Gestione» l'incasso non chiede a quale va: lo intesta il programma alla gestione che riceve di più, a parità l'ordinaria; il registro e
 * l'estratto conto dicono quanto è andato a ognuna, dalle righe. Il file si regge da solo: gli aiuti hanno il prefisso `pg`.
 */
function pgScenario(): object
{
    $condominio = Condominio::create([
        'nome' => 'Condominio Via dei Pini', 'uuid' => (string) Str::uuid(),
        'indirizzo' => 'Via dei Pini 5', 'citta' => 'Roma', 'cap' => '00100', 'provincia' => 'RM',
    ]);
    $esercizio = Esercizio::create([
        'condominio_id' => $condominio->id, 'nome' => '2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'stato' => 'aperto',
    ]);
    $conto = fn (string $codice, string $nome, string $tipo, string $ruolo, string $categoria) => ContoContabile::create([
        'condominio_id' => $condominio->id, 'codice' => $codice, 'nome' => $nome, 'tipo' => $tipo, 'ruolo' => $ruolo, 'categoria' => $categoria,
    ]);
    $banca = $conto('10.10', 'Banca', 'attivo', 'banca', 'liquidita');
    $conto('10.20', 'Crediti vs Condomini', 'attivo', 'crediti_condomini', 'crediti');
    $conto('30.10', 'Passate gestioni', 'passivo', 'passate_gestioni', 'debiti');
    $cassa = Cassa::create(['condominio_id' => $condominio->id, 'conto_contabile_id' => $banca->id, 'nome' => 'Banca', 'tipo' => 'banca', 'attiva' => true]);

    $rossi = pgPersona('Mario Rossi');
    $immobile = Immobile::create([
        'condominio_id' => $condominio->id, 'nome' => 'Interno 1', 'descrizione' => 'Appartamento', 'interno' => '1', 'foglio' => '1', 'particella' => '1', 'subalterno' => '1',
    ]);
    $immobile->anagrafiche()->attach($rossi->id, ['tipologia' => 'proprietario', 'quota' => 100, 'attivo' => true, 'data_inizio' => '2020-01-01']);
    $rossi->condomini()->attach($condominio->id);

    $s = (object) compact('condominio', 'esercizio', 'cassa', 'rossi', 'immobile');
    $s->ordinaria = pgGestione($s, 'Ordinaria', 'ordinaria');
    $s->tetto = pgGestione($s, 'Tetto', 'straordinaria');
    $s->qOrdinaria = pgQuota($s, $s->ordinaria, 12000);
    $s->qTetto = pgQuota($s, $s->tetto, 8000);

    return $s;
}

/** Una persona con il codice fiscale e l'email che non si ripetono fra gli scenari di uno stesso test. */
function pgPersona(string $nome): Anagrafica
{
    static $n = 0;
    $n++;

    return Anagrafica::create([
        'nome' => $nome, 'email' => 'pg' . $n . '@test.it', 'indirizzo' => 'Via dei Pini 5', 'cap' => '00100', 'citta' => 'Roma', 'provincia' => 'RM',
        'codice_fiscale' => sprintf('PGZZZZ80A01H%03dX', $n),
    ]);
}

/** Una gestione dell'esercizio con il suo piano. */
function pgGestione(object $s, string $nome, string $tipo): object
{
    $gestione = Gestione::create(['condominio_id' => $s->condominio->id, 'nome' => $nome, 'tipo' => $tipo, 'data_inizio' => '2026-01-01']);
    $gestione->esercizi()->attach($s->esercizio->id, ['attiva' => true]);
    $piano = PianoRate::create(['condominio_id' => $s->condominio->id, 'gestione_id' => $gestione->id, 'nome' => 'Piano ' . $nome, 'numero_rate' => 3]);

    return (object) compact('gestione', 'piano');
}

/** Una rata emessa della gestione, con la quota di Rossi (o di un'altra persona). */
function pgQuota(object $s, object $g, int $importo, string $scadenza = '2026-06-30', int $numero = 1, ?Anagrafica $di = null): RataQuote
{
    $rata = Rata::create(['piano_rate_id' => $g->piano->id, 'numero_rata' => $numero, 'data_scadenza' => $scadenza, 'importo_totale' => $importo, 'stato' => 'emessa']);

    return RataQuote::create([
        'rata_id' => $rata->id, 'anagrafica_id' => ($di ?? $s->rossi)->id, 'immobile_id' => $s->immobile->id,
        'importo' => $importo, 'importo_pagato' => 0, 'stato' => 'da_pagare', 'data_scadenza' => $scadenza,
    ]);
}

/** Un incasso come lo manda il modulo, in euro: [quota => euro]. Senza filtro «Gestione». */
function pgIncassa(object $s, array $righe, ?float $totale = null, array $campi = []): ScritturaContabile
{
    $dettaglio = [];
    foreach ($righe as $quota => $euro) {
        $dettaglio[] = ['rata_id' => $quota, 'importo' => $euro];
    }
    $totale ??= array_sum(array_filter($righe, fn ($v) => $v > 0));

    return app(StoreIncassoRateAction::class)->execute(array_merge([
        'pagante_id' => $s->rossi->id, 'cassa_id' => $s->cassa->id, 'gestione_id' => null, 'data_pagamento' => '2026-07-10',
        'importo_totale' => $totale, 'descrizione' => 'Bonifico', 'eccedenza' => max(0, $totale - array_sum(array_filter($righe, fn ($v) => $v > 0))),
        'dettaglio_pagamenti' => $dettaglio,
    ], $campi), $s->condominio, $s->esercizio);
}

/** I crediti verso i condòmini per gestione, come li legge lo stato patrimoniale. */
function pgCrediti(object $s): array
{
    return app(StatoPatrimonialeService::class)->perGestione($s->condominio, $s->esercizio, '2026-12-31')['crediti'];
}

test('€ 200,00 senza gestione: registrato, quote € 120,00 e € 80,00, crediti per gestione −€ 120,00 e −€ 80,00, intestazione ordinaria', function () {
    $s = pgScenario();
    // Le quote si emettono con la scrittura di emissione: qui basta il saldo dei crediti, che parte da zero.
    $incasso = pgIncassa($s, [$s->qOrdinaria->id => 120.00, $s->qTetto->id => 80.00]);

    expect($incasso->gestione_id)->toBe($s->ordinaria->gestione->id)
        ->and($s->qOrdinaria->refresh()->importo_pagato)->toBe(12000)
        ->and($s->qTetto->refresh()->importo_pagato)->toBe(8000)
        ->and(pgCrediti($s))->toBe([$s->ordinaria->gestione->id => -12000, $s->tetto->gestione->id => -8000]);
});

test('le stesse rate in ordine inverso: stesso risultato', function () {
    $s = pgScenario();
    $incasso = pgIncassa($s, [$s->qTetto->id => 80.00, $s->qOrdinaria->id => 120.00]);

    expect($incasso->gestione_id)->toBe($s->ordinaria->gestione->id)
        ->and($s->qOrdinaria->refresh()->importo_pagato)->toBe(12000)
        ->and($s->qTetto->refresh()->importo_pagato)->toBe(8000)
        ->and(pgCrediti($s))->toBe([$s->ordinaria->gestione->id => -12000, $s->tetto->gestione->id => -8000]);
});

test('riceve di più il tetto: l\'incasso è intestato al tetto', function () {
    $s = pgScenario();
    $s->qOrdinaria->update(['importo' => 5000]);

    expect(pgIncassa($s, [$s->qOrdinaria->id => 50.00, $s->qTetto->id => 80.00])->gestione_id)->toBe($s->tetto->gestione->id);
});

test('a parità di cifra l\'ordinaria, anche con l\'id della gestione più alto', function () {
    $s = pgScenario();
    // Il tetto ha l'id più basso fra due gestioni alla pari: senza la regola dell'ordinaria vincerebbe lui.
    $s2 = pgScenario();
    $s2->qTetto->update(['importo' => 12000]);

    expect(StoreIncassoRateAction::gestioneDellIntestazione([9 => 100, 3 => 100], [9 => 'ordinaria', 3 => 'straordinaria']))->toBe(9)
        ->and(StoreIncassoRateAction::gestioneDellIntestazione([9 => 100, 3 => 100], [9 => 'straordinaria', 3 => 'straordinaria']))->toBe(3)
        ->and(StoreIncassoRateAction::gestioneDellIntestazione([], []))->toBeNull()
        ->and(pgIncassa($s2, [$s2->qTetto->id => 120.00, $s2->qOrdinaria->id => 120.00])->gestione_id)->toBe($s2->ordinaria->gestione->id);
});

test('€ 220,00 verso l\'ordinaria: il credito di € 20,00 sta sulla gestione scelta, e solo lì; poi verso il tetto', function () {
    $s = pgScenario();
    pgIncassa($s, [$s->qOrdinaria->id => 120.00, $s->qTetto->id => 80.00], 220.00, ['gestione_parte_in_piu_id' => $s->ordinaria->gestione->id]);

    expect($s->qOrdinaria->refresh()->importo_pagato)->toBe(14000)
        ->and($s->qTetto->refresh()->importo_pagato)->toBe(8000)
        ->and(pgCrediti($s))->toBe([$s->ordinaria->gestione->id => -14000, $s->tetto->gestione->id => -8000]);

    $s = pgScenario();
    pgIncassa($s, [$s->qOrdinaria->id => 120.00, $s->qTetto->id => 80.00], 220.00, ['gestione_parte_in_piu_id' => $s->tetto->gestione->id]);

    expect($s->qOrdinaria->refresh()->importo_pagato)->toBe(12000)
        ->and($s->qTetto->refresh()->importo_pagato)->toBe(10000)
        ->and(pgCrediti($s))->toBe([$s->ordinaria->gestione->id => -12000, $s->tetto->gestione->id => -10000]);
});

// La lente «decide l'amministratore» della chiusura della beta (R1) e la decisione 1317 (2), «si chiede solo ciò che il programma non può sapere: con
// € 220,00, a quale gestione vanno i € 20,00 in più». Con le rate di più gestioni la parte in più la sceglie l'amministratore, e il server non la sceglie
// al suo posto: senza la scelta (una richiesta che non viene dalla pagina, o una pagina che non ha visto la parte in più) l'incasso si rifiuta sul campo e
// non scrive niente. Prima andava sull'ultima riga, cioè dipendeva dall'ordine delle righe.
test('senza la gestione della parte in più, con le rate di due gestioni, l\'incasso si rifiuta e non scrive niente, in qualunque ordine', function () {
    foreach ([fn ($s) => [$s->qOrdinaria->id => 120.00, $s->qTetto->id => 80.00], fn ($s) => [$s->qTetto->id => 80.00, $s->qOrdinaria->id => 120.00]] as $righe) {
        $s = pgScenario();
        $errore = null;
        try {
            pgIncassa($s, $righe($s), 220.00);
        } catch (GestioneParteInPiuDaScegliereException $e) {
            $errore = $e;
        }
        expect($errore)->not->toBeNull()
            ->and($errore->campo())->toBe('gestione_parte_in_piu_id')
            ->and($errore->getMessage())->toBe('Avanzano € 20,00 e le rate sono di più gestioni (Ordinaria, Tetto): scegli a quale va la parte in più.')
            ->and(ScritturaContabile::count())->toBe(0)
            ->and($s->qOrdinaria->refresh()->importo_pagato)->toBe(0)
            ->and($s->qTetto->refresh()->importo_pagato)->toBe(0);
    }
});

// Il secondo giro della lente «decide» (R-F): con la proposta del server, fra due ordinarie o fra due straordinarie i € 20,00 andavano sull'ultima
// riga mandata. Con il rifiuto il tipo delle gestioni non conta: due gestioni pagate e nessuna scelta, l'incasso si ferma in qualunque ordine.
test('due ordinarie o due straordinarie, senza la scelta: si rifiuta in tutti e due gli ordini, niente scritto', function () {
    foreach (['ordinaria', 'straordinaria'] as $tipo) {
        foreach ([false, true] as $rovescio) {
            $s = pgScenario();
            $giardino = pgGestione($s, 'Giardino', $tipo);
            $qGiardino = pgQuota($s, $giardino, 8000);
            $prima = $tipo === 'ordinaria' ? $s->qOrdinaria : $s->qTetto;
            $righe = $rovescio ? [$qGiardino->id => 80.00, $prima->id => ($tipo === 'ordinaria' ? 120.00 : 80.00)] : [$prima->id => ($tipo === 'ordinaria' ? 120.00 : 80.00), $qGiardino->id => 80.00];
            $errore = null;
            try {
                pgIncassa($s, $righe, array_sum($righe) + 20.00);
            } catch (GestioneParteInPiuDaScegliereException $e) {
                $errore = $e;
            }
            expect($errore)->not->toBeNull()
                ->and($errore->campo())->toBe('gestione_parte_in_piu_id')
                ->and(ScritturaContabile::count())->toBe(0)
                ->and($qGiardino->refresh()->importo_pagato)->toBe(0)
                ->and($prima->refresh()->importo_pagato)->toBe(0);
        }
    }
});

test('con le rate di una gestione sola non chiede niente: la parte in più va sull\'ultima quota toccata, come prima', function () {
    $s = pgScenario();
    pgIncassa($s, [$s->qTetto->id => 80.00], 100.00);

    expect($s->qTetto->refresh()->importo_pagato)->toBe(10000)
        ->and($s->qOrdinaria->refresh()->importo_pagato)->toBe(0);
});

test('€ 220,00 verso una gestione non pagata, o di un altro condominio: errore sul campo, niente scritto', function () {
    $s = pgScenario();
    $scale = pgGestione($s, 'Scale', 'straordinaria');
    $altro = pgScenario();

    $dati = [$s->qOrdinaria->id => 120.00];
    $errore = null;
    try {
        pgIncassa($s, $dati, 220.00, ['gestione_parte_in_piu_id' => $scale->gestione->id]);
    } catch (GestioneParteInPiuNonValidaException $e) {
        $errore = $e;
    }
    expect($errore)->not->toBeNull()->and($errore->campo())->toBe('gestione_parte_in_piu_id')
        ->and(ScritturaContabile::count())->toBe(0)
        ->and($s->qOrdinaria->refresh()->importo_pagato)->toBe(0);
    // La frase dice la gestione scelta e la causa (Coda 1088): con una gestione pagata, dove resterà la parte in più.
    expect($errore->getMessage())->toBe('La parte in più non può andare su Scale: questo incasso non paga rate di Scale, forse cambiate dopo che hai aperto la pagina. '
        . 'Ricaricala: la parte in più resterà a credito su Ordinaria.');

    // Con due gestioni pagate (Ordinaria e Tetto) e Scale scelta: la frase le elenca.
    $errore = null;
    try {
        pgIncassa($s, [$s->qOrdinaria->id => 120.00, $s->qTetto->id => 80.00], 220.00, ['gestione_parte_in_piu_id' => $scale->gestione->id]);
    } catch (GestioneParteInPiuNonValidaException $e) {
        $errore = $e;
    }
    expect($errore?->getMessage())->toBe('La parte in più non può andare su Scale: questo incasso paga rate di Ordinaria e Tetto, non di Scale. Ricarica la pagina e '
        . 'scegli fra Ordinaria e Tetto.')
        ->and(ScritturaContabile::count())->toBe(0);

    // Di un altro condominio la rifiuta già la richiesta, sullo stesso campo.
    $regole = (new \App\Http\Requests\Gestionale\Movimenti\StoreIncassoRateRequest())->setRouteResolver(fn () => new class($s->condominio) {
        public function __construct(private $c) {}
        public function parameter($n, $d = null) { return $this->c; }
    })->rules();
    $esito = \Illuminate\Support\Facades\Validator::make(['gestione_parte_in_piu_id' => $altro->ordinaria->gestione->id], ['gestione_parte_in_piu_id' => $regole['gestione_parte_in_piu_id']]);
    expect($esito->fails())->toBeTrue();
});

test('la gestione del filtro deve ancora essere una di quelle pagate', function () {
    $s = pgScenario();

    expect(fn () => pgIncassa($s, [$s->qOrdinaria->id => 120.00], null, ['gestione_id' => $s->tetto->gestione->id]))
        ->toThrow(GestioneIncassoDaScegliereException::class, 'L\'incasso non può essere intestato a Tetto: paga rate di Ordinaria, non di Tetto, forse cambiate dopo '
            . 'che hai aperto la pagina. Ricaricala: l\'incasso sarà intestato a Ordinaria.');
    expect(ScritturaContabile::count())->toBe(0);
});

test('con «Versato da», due gestioni, filtro vuoto: la proposta del server parte dalla gestione che intesta l\'incasso', function () {
    $s = pgScenario();
    $figlio = pgPersona('Paolo Rossi');
    $figlio->condomini()->attach($s->condominio->id);
    $s->immobile->anagrafiche()->attach($figlio->id, ['tipologia' => 'proprietario', 'quota' => 0, 'attivo' => true, 'data_inizio' => '2020-01-01']);
    $sueOrdinaria = pgQuota($s, $s->ordinaria, 5000, '2026-08-31', 2, $figlio);
    $sueTetto = pgQuota($s, $s->tetto, 5000, '2026-08-31', 2, $figlio);

    // € 220,00: l'ordinaria riceve di più (€ 120,00 contro € 80,00): la parte in più, € 20,00, va sulla rata di Paolo nell'ordinaria.
    pgIncassa($s, [$s->qOrdinaria->id => 120.00, $s->qTetto->id => 80.00], 220.00, ['versato_da_id' => $figlio->id]);

    expect($sueOrdinaria->refresh()->importo_pagato)->toBe(2000)
        ->and($sueTetto->refresh()->importo_pagato)->toBe(0);
    // La rata scelta in una gestione che l'incasso paga: nessuna nota «scelta dall'amministratore».
    expect(RigaScrittura::where('note', 'like', '%scelta dall\'amministratore%')->count())->toBe(0);

    // Con la rata scelta a mano in una gestione che l'incasso non paga la nota c'è. Qui l'incasso paga solo l'ordinaria.
    $s = pgScenario();
    $figlio2 = pgPersona('Anna Rossi');
    $figlio2->condomini()->attach($s->condominio->id);
    $s->immobile->anagrafiche()->attach($figlio2->id, ['tipologia' => 'proprietario', 'quota' => 0, 'attivo' => true, 'data_inizio' => '2020-01-01']);
    $suaTetto = pgQuota($s, $s->tetto, 5000, '2026-08-31', 2, $figlio2);
    pgIncassa($s, [$s->qOrdinaria->id => 120.00], 140.00, ['versato_da_id' => $figlio2->id, 'quota_parte_in_piu_id' => $suaTetto->id]);

    expect(RigaScrittura::where('note', 'like', '%scelta dall\'amministratore%')->count())->toBe(1);
});

test('storno dell\'incasso su due gestioni: ogni quota torna com\'era, e il registro divide anche lo storno', function () {
    $s = pgScenario();
    $incasso = pgIncassa($s, [$s->qOrdinaria->id => 120.00, $s->qTetto->id => 80.00]);

    app(StornoIncassoRateAction::class)->execute($incasso, $s->condominio, NaturaStorno::ERRORE_REGISTRAZIONE);

    expect($s->qOrdinaria->refresh()->importo_pagato)->toBe(0)
        ->and($s->qTetto->refresh()->importo_pagato)->toBe(0);

    $rettifica = ScritturaContabile::where('tipo_movimento', 'rettifica')->sole()->load(['righe.rata.pianoRate.gestione', 'gestione', 'padre']);
    $gestioni = GestioniDellaScrittura::di($rettifica);
    expect($gestioni)->toBe([
        ['id' => $s->ordinaria->gestione->id, 'nome' => 'Ordinaria', 'importo' => 12000],
        ['id' => $s->tetto->gestione->id, 'nome' => 'Tetto', 'importo' => 8000],
    ]);
});

test('registro: un incasso vecchio intestato al tetto dice le due cifre, e la somma è l\'importo', function () {
    $s = pgScenario();
    // Come prima del cambiamento: l'intestazione sul tetto con le due quote pagate dalle stesse righe.
    $incasso = pgIncassa($s, [$s->qOrdinaria->id => 120.00, $s->qTetto->id => 80.00], null, ['gestione_id' => $s->tetto->gestione->id]);
    expect($incasso->gestione_id)->toBe($s->tetto->gestione->id);

    $incasso->load(['righe.rata.pianoRate.gestione', 'gestione', 'padre']);
    $gestioni = GestioniDellaScrittura::di($incasso);

    expect($gestioni)->toBe([
        ['id' => $s->ordinaria->gestione->id, 'nome' => 'Ordinaria', 'importo' => 12000],
        ['id' => $s->tetto->gestione->id, 'nome' => 'Tetto', 'importo' => 8000],
    ])->and(array_sum(array_column($gestioni, 'importo')))->toBe((int) $incasso->righe->where('tipo_riga', 'dare')->sum('importo'));
});

test('registro: con una gestione sola non cambia niente, e la rotta manda l\'elenco e il dettaglio con le cifre senza una query per riga', function () {
    $s = pgScenario();
    $uno = pgIncassa($s, [$s->qOrdinaria->id => 120.00]);
    $due = pgIncassa($s, [$s->qTetto->id => 80.00], null, ['importo_totale' => 80.00]);

    expect(GestioniDellaScrittura::di($uno->load(['righe.rata.pianoRate.gestione', 'gestione', 'padre'])))->toBeNull()
        ->and(GestioniDellaScrittura::di($due->load(['righe.rata.pianoRate.gestione', 'gestione', 'padre'])))->toBeNull();

    $s2 = pgScenario();
    $incasso = pgIncassa($s2, [$s2->qOrdinaria->id => 120.00, $s2->qTetto->id => 80.00]);
    $utente = pgAmministratore();

    $elenco = $this->actingAs($utente)->get(route('admin.gestionale.esercizi.scritture.index', [$s2->condominio, $s2->esercizio]))->assertOk()->viewData('page')['props'];
    $riga = collect($elenco['scritture']['data'])->firstWhere('id', $incasso->id);
    expect($riga['gestioni'])->toHaveCount(2)->and($riga['gestioni'][0]['importo'])->toBe(12000)->and($riga['importo'])->toBe(20000);

    $dettaglio = $this->actingAs($utente)->get(route('admin.gestionale.scritture.show', [$s2->condominio, $incasso]))->assertOk()->viewData('page')['props'];
    expect($dettaglio['scrittura']['gestioni'])->toHaveCount(2);

    // Niente query per riga: con molti incassi su due gestioni le query dell'elenco non crescono.
    for ($i = 0; $i < 6; $i++) {
        $x = pgQuota($s2, $s2->ordinaria, 1000, '2026-09-30', 5 + $i);
        $y = pgQuota($s2, $s2->tetto, 1000, '2026-09-30', 5 + $i);
        pgIncassa($s2, [$x->id => 10.00, $y->id => 10.00]);
    }
    \Illuminate\Support\Facades\DB::flushQueryLog();
    \Illuminate\Support\Facades\DB::enableQueryLog();
    $this->actingAs($utente)->get(route('admin.gestionale.esercizi.scritture.index', [$s2->condominio, $s2->esercizio]))->assertOk();
    $conMolte = count(\Illuminate\Support\Facades\DB::getQueryLog());
    \Illuminate\Support\Facades\DB::disableQueryLog();

    $s3 = pgScenario();
    pgIncassa($s3, [$s3->qOrdinaria->id => 120.00, $s3->qTetto->id => 80.00]);
    \Illuminate\Support\Facades\DB::flushQueryLog();
    \Illuminate\Support\Facades\DB::enableQueryLog();
    $this->actingAs($utente)->get(route('admin.gestionale.esercizi.scritture.index', [$s3->condominio, $s3->esercizio]))->assertOk();
    $conUna = count(\Illuminate\Support\Facades\DB::getQueryLog());
    \Illuminate\Support\Facades\DB::disableQueryLog();

    expect($conMolte)->toBeLessThanOrEqual($conUna + 2);
});

function pgAmministratore(): \App\Models\User
{
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'amministratore', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    foreach (['Visualizza anagrafiche', 'Crea anagrafiche', 'Modifica anagrafiche', 'Elimina anagrafiche'] as $nome) {
        $ruolo->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate(['name' => $nome, 'guard_name' => 'web']));
    }
    $utente = \App\Models\User::factory()->create();
    $utente->assignRole($ruolo);

    return $utente;
}

test('estratto conto di Rossi: ogni riga con la gestione della sua rata, anche se l\'incasso è intestato a una sola', function () {
    $s = pgScenario();
    pgIncassa($s, [$s->qOrdinaria->id => 120.00, $s->qTetto->id => 80.00]);

    $props = test()->actingAs(pgAmministratore())
        ->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s->condominio, $s->rossi]))
        ->assertOk()->viewData('page')['props'];

    $righeIncasso = collect($props['timeline'])->filter(fn ($r) => str_starts_with((string) ($r['note'] ?? ''), 'Incasso rata'));
    expect($righeIncasso->pluck('gestione')->sort()->values()->all())->toBe(['Ordinaria', 'Tetto']);
});

test('proporzione: € 150,00 su € 120,00 e € 80,00 con la stessa scadenza dà € 90,00 e € 60,00, e non è fuori ordine', function () {
    $s = pgScenario();
    $incasso = pgIncassa($s, [$s->qOrdinaria->id => 90.00, $s->qTetto->id => 60.00]);

    expect($s->qOrdinaria->refresh()->importo_pagato)->toBe(9000)
        ->and($s->qTetto->refresh()->importo_pagato)->toBe(6000)
        ->and($incasso->imputazione)->toBe(OrdineImputazione::ORDINE_SCADENZE);
});

test('proporzione con i resti: € 100,00 su tre rate uguali, € 33,34, € 33,33, € 33,33, è secondo l\'ordine', function () {
    $s = pgScenario();
    $s->qOrdinaria->update(['importo' => 5000]);
    $s->qTetto->update(['importo' => 5000]);
    $terza = pgQuota($s, $s->ordinaria, 5000, '2026-06-30', 2);
    $incasso = pgIncassa($s, [$s->qOrdinaria->id => 33.34, $s->qTetto->id => 33.33, $terza->id => 33.33]);

    expect($incasso->imputazione)->toBe(OrdineImputazione::ORDINE_SCADENZE)
        ->and($s->qOrdinaria->refresh()->importo_pagato + $s->qTetto->refresh()->importo_pagato + $terza->refresh()->importo_pagato)->toBe(10000);
});

test('proporzione con una rata già scaduta prima: quella per intera, poi il resto in proporzione, ancora secondo l\'ordine', function () {
    $s = pgScenario();
    $prima = pgQuota($s, $s->ordinaria, 4000, '2026-05-31', 0);
    // La rata di prima è pagata per intero; le due di giugno dividono il resto.
    $incasso = pgIncassa($s, [$prima->id => 40.00, $s->qOrdinaria->id => 90.00, $s->qTetto->id => 60.00]);

    expect($incasso->imputazione)->toBe(OrdineImputazione::ORDINE_SCADENZE);
});

test('lasciare aperta una rata di prima per dividere le due di dopo resta fuori ordine', function () {
    $s = pgScenario();
    $prima = pgQuota($s, $s->ordinaria, 4000, '2026-05-31', 2);
    $incasso = pgIncassa($s, [$s->qOrdinaria->id => 90.00, $s->qTetto->id => 60.00]);

    expect($incasso->imputazione)->toBe(OrdineImputazione::FUORI_ORDINE)
        ->and($prima->refresh()->importo_pagato)->toBe(0);
});

test('più quote della stessa rata (due unità): la somma torna al centesimo', function () {
    $s = pgScenario();
    $seconda = Immobile::create([
        'condominio_id' => $s->condominio->id, 'nome' => 'Interno 2', 'descrizione' => 'Box', 'interno' => '2', 'foglio' => '1', 'particella' => '1', 'subalterno' => '2',
    ]);
    $seconda->anagrafiche()->attach($s->rossi->id, ['tipologia' => 'proprietario', 'quota' => 100, 'attivo' => true, 'data_inizio' => '2020-01-01']);
    $quotaBox = RataQuote::create([
        'rata_id' => $s->qOrdinaria->rata_id, 'anagrafica_id' => $s->rossi->id, 'immobile_id' => $seconda->id,
        'importo' => 3333, 'importo_pagato' => 0, 'stato' => 'da_pagare', 'data_scadenza' => '2026-06-30',
    ]);
    $residuoOrdinaria = 12000 + 3333;

    // € 70,01 in proporzione fra la rata dell'ordinaria (€ 153,33 in due unità) e quella del tetto (€ 80,00): € 46,01 e € 24,00, coi resti più grandi.
    $incasso = pgIncassa($s, [$s->qOrdinaria->id => 46.01, $s->qTetto->id => 24.00]);

    $pagato = $s->qOrdinaria->refresh()->importo_pagato + $quotaBox->refresh()->importo_pagato + $s->qTetto->refresh()->importo_pagato;
    expect($pagato)->toBe(7001)
        ->and($incasso->imputazione)->toBe(OrdineImputazione::ORDINE_SCADENZE)
        ->and((int) $incasso->righe->where('tipo_riga', 'avere')->sum('importo'))->toBe(7001)
        ->and($residuoOrdinaria)->toBeGreaterThan(4601);
});

/** Un interesse addebitato a Rossi nell'ordinaria, con la voce di entrata su cui va quando è versato. */
function pgInteresse(object $s, int $centesimi): RataQuote
{
    $mastro = ContoContabile::create([
        'condominio_id' => $s->condominio->id, 'codice' => '70.10', 'nome' => 'Interessi attivi', 'tipo' => 'ricavo', 'ruolo' => 'ricavi', 'categoria' => 'ricavi',
    ]);
    $piano = \App\Models\Gestionale\PianoConto::create(['condominio_id' => $s->condominio->id, 'gestione_id' => $s->ordinaria->gestione->id, 'nome' => 'Piano dei conti']);
    $voce = \App\Models\Gestionale\Conto::create([
        'piano_conto_id' => $piano->id, 'conto_contabile_id' => $mastro->id, 'nome' => 'Interessi di mora', 'tipo' => 'entrata', 'importo' => 0,
    ]);
    $rata = Rata::create([
        'piano_rate_id' => $s->ordinaria->piano->id, 'numero_rata' => 9, 'data_scadenza' => '2026-06-30', 'importo_totale' => $centesimi, 'stato' => 'emessa',
        'descrizione' => 'Interessi di mora',
    ]);

    $quota = RataQuote::create([
        'rata_id' => $rata->id, 'anagrafica_id' => $s->rossi->id, 'immobile_id' => $s->immobile->id, 'importo' => $centesimi, 'importo_pagato' => 0,
        'stato' => 'da_pagare', 'data_scadenza' => '2026-06-30', 'regole_calcolo' => ['addebito' => ['conto_id' => $voce->id]],
    ]);
    // `tipo` non è fra i campi riempibili: si scrive a parte.
    \Illuminate\Support\Facades\DB::table('rate_quote')->where('id', $quota->id)->update(['tipo' => RataQuote::TIPO_ACCESSORIO]);

    return $quota->refresh();
}

test('registro: gli interessi versati non si contano due volte; Tetto € 100,00 e interessi € 10,00 fanno € 110,00, nell\'incasso e nello storno', function () {
    $s = pgScenario();
    $s->qTetto->update(['importo' => 10000]);
    $s->qOrdinaria->delete();
    $interessi = pgInteresse($s, 1000);

    $incasso = pgIncassa($s, [$s->qTetto->id => 100.00, $interessi->id => 10.00]);
    $incasso->load(array_merge(['gestione', 'padre'], GestioniDellaScrittura::RELAZIONI));
    $gestioni = GestioniDellaScrittura::di($incasso);

    expect($gestioni)->toBe([
        ['id' => $s->tetto->gestione->id, 'nome' => 'Tetto', 'importo' => 10000],
        ['id' => $s->ordinaria->gestione->id, 'nome' => 'Ordinaria', 'importo' => 1000],
    ])->and(array_sum(array_column($gestioni, 'importo')))->toBe(11000);

    app(StornoIncassoRateAction::class)->execute($incasso, $s->condominio, NaturaStorno::ERRORE_REGISTRAZIONE);
    $rettifica = ScritturaContabile::where('tipo_movimento', 'rettifica')->sole()->load(array_merge(['gestione', 'padre'], GestioniDellaScrittura::RELAZIONI));
    $storno = GestioniDellaScrittura::di($rettifica);

    expect(array_sum(array_column($storno, 'importo')))->toBe(11000)
        ->and(array_column($storno, 'importo'))->toBe([10000, 1000]);
});

test('registro: con le righe di una gestione sola diversa dall\'intestazione dice la gestione delle righe', function () {
    $s = pgScenario();
    // L'incasso paga solo l'ordinaria, ma l'intestazione è sul tetto (come quando il credito del tetto fa pesare di più il tetto).
    $incasso = pgIncassa($s, [$s->qOrdinaria->id => 120.00]);
    \Illuminate\Support\Facades\DB::table('scritture_contabili')->where('id', $incasso->id)->update(['gestione_id' => $s->tetto->gestione->id]);
    $incasso->refresh()->load(array_merge(['gestione', 'padre'], GestioniDellaScrittura::RELAZIONI));

    expect(GestioniDellaScrittura::di($incasso))->toBe([['id' => $s->ordinaria->gestione->id, 'nome' => 'Ordinaria', 'importo' => 12000]]);

    // Quando l'intestazione è la gestione delle righe, il registro dice quella di sempre.
    \Illuminate\Support\Facades\DB::table('scritture_contabili')->where('id', $incasso->id)->update(['gestione_id' => $s->ordinaria->gestione->id]);
    expect(GestioniDellaScrittura::di($incasso->refresh()->load(array_merge(['gestione', 'padre'], GestioniDellaScrittura::RELAZIONI))))->toBeNull();
});

test('alla pari scade solo la divisione di serie o in proporzione: ogni altra divisione resta fuori ordine, e la dichiarazione di chi ha versato si scrive', function () {
    $s = pgScenario();
    $facciata = pgGestione($s, 'Facciata', 'straordinaria');
    $qFacciata = pgQuota($s, $facciata, 10000);

    // € 80,00 tutti sul tetto, con l'ordinaria e la facciata ancora aperte: non è una divisione, è una scelta.
    $incasso = pgIncassa($s, [$s->qTetto->id => 80.00]);
    expect($incasso->imputazione)->toBe(OrdineImputazione::FUORI_ORDINE);

    // La dichiarazione di chi ha versato, con la sua nota, si scrive sull'incasso.
    $s2 = pgScenario();
    $f2 = pgGestione($s2, 'Facciata', 'straordinaria');
    pgQuota($s2, $f2, 10000);
    $dichiarato = pgIncassa($s2, [$s2->qTetto->id => 80.00], null, ['imputazione_scelta' => OrdineImputazione::INDICATA_DAL_VERSANTE, 'imputazione_nota' => 'Causale: tetto']);
    expect($dichiarato->imputazione)->toBe(OrdineImputazione::INDICATA_DAL_VERSANTE)->and($dichiarato->imputazione_nota)->toBe('Causale: tetto');

    // € 1,00 e € 79,00 messi a mano: nemmeno questa è la divisione in proporzione.
    $s3 = pgScenario();
    expect(pgIncassa($s3, [$s3->qOrdinaria->id => 1.00, $s3->qTetto->id => 79.00])->imputazione)->toBe(OrdineImputazione::FUORI_ORDINE);

    // € 150,00 su € 120,00 e € 80,00: € 90,00 e € 60,00 è la proporzione; € 90,01 e € 59,99 no.
    $s4 = pgScenario();
    expect(pgIncassa($s4, [$s4->qOrdinaria->id => 90.00, $s4->qTetto->id => 60.00])->imputazione)->toBe(OrdineImputazione::ORDINE_SCADENZE);
    $s5 = pgScenario();
    expect(pgIncassa($s5, [$s5->qOrdinaria->id => 90.01, $s5->qTetto->id => 59.99])->imputazione)->toBe(OrdineImputazione::FUORI_ORDINE);

    // La divisione di serie, € 120,00 e poi € 30,00, è l'ordine che propone il programma.
    $s6 = pgScenario();
    expect(pgIncassa($s6, [$s6->qOrdinaria->id => 120.00, $s6->qTetto->id => 30.00])->imputazione)->toBe(OrdineImputazione::ORDINE_SCADENZE);
});

/** I numeri degli incassi che l'elenco delle ricevute dà per un filtro «Gestione». */
function pgRicevutePer(object $s, int $gestione): array
{
    return app(\App\Services\Gestionale\Ricevute\ElencoRicevute::class)
        ->righe($s->condominio, ['gestione_id' => $gestione, 'ricevuta' => 'tutte', 'data_da' => '2026-01-01', 'data_a' => '2026-12-31'])->pluck('id')->all();
}

test('il filtro «Gestione» delle ricevute guarda le gestioni delle rate pagate, poi l\'intestazione per le righe senza rata', function () {
    $s = pgScenario();
    $incasso = pgIncassa($s, [$s->qOrdinaria->id => 120.00, $s->qTetto->id => 80.00]);
    $scale = pgGestione($s, 'Scale', 'straordinaria');

    // L'intestazione è l'ordinaria; il tetto, pagato, si trova anche filtrando il tetto (prima: 0 righe).
    expect($incasso->gestione_id)->toBe($s->ordinaria->gestione->id)
        ->and(pgRicevutePer($s, $s->ordinaria->gestione->id))->toBe([$incasso->id])
        ->and(pgRicevutePer($s, $s->tetto->gestione->id))->toBe([$incasso->id])
        ->and(pgRicevutePer($s, $scale->gestione->id))->toBe([]);

    // Un incasso di righe tutte dell'ordinaria, intestato (come prima) al tetto: filtrando il tetto non c'è, filtrando l'ordinaria sì.
    $s2 = pgScenario();
    $solo = pgIncassa($s2, [$s2->qOrdinaria->id => 120.00]);
    \Illuminate\Support\Facades\DB::table('scritture_contabili')->where('id', $solo->id)->update(['gestione_id' => $s2->tetto->gestione->id]);
    expect(pgRicevutePer($s2, $s2->tetto->gestione->id))->toBe([])->and(pgRicevutePer($s2, $s2->ordinaria->gestione->id))->toBe([$solo->id]);

    // Una riga senza rata (la parte in più senza rate pagate) conta per l'intestazione.
    $s3 = pgScenario();
    $anticipo = app(StoreIncassoRateAction::class)->execute([
        'pagante_id' => $s3->rossi->id, 'cassa_id' => $s3->cassa->id, 'gestione_id' => $s3->tetto->gestione->id, 'data_pagamento' => '2026-07-10', 'importo_totale' => 50.00,
        'descrizione' => 'Anticipo', 'eccedenza' => 50.00, 'dettaglio_pagamenti' => [],
    ], $s3->condominio, $s3->esercizio);
    expect(pgRicevutePer($s3, $s3->tetto->gestione->id))->toBe([$anticipo->id])->and(pgRicevutePer($s3, $s3->ordinaria->gestione->id))->toBe([]);
});

test('il badge dell\'elenco incassi dice tutte le gestioni pagate, e il dettaglio e l\'elenco non fanno una query per riga', function () {
    $s = pgScenario();
    $due = pgIncassa($s, [$s->qOrdinaria->id => 120.00, $s->qTetto->id => 80.00]);
    $servizio = app(\App\Services\Gestionale\IncassoRateService::class);

    $formattato = $servizio->formatMovimentoForFrontend($servizio->getIncassiQuery($s->condominio)->findOrFail($due->id));
    expect($formattato['gestioni_nomi'])->toBe(['Ordinaria', 'Tetto'])->and($formattato['gestione_nome'])->toBe('Ordinaria, Tetto');

    // Con una gestione sola il badge dice quella di sempre.
    $s2 = pgScenario();
    $uno = pgIncassa($s2, [$s2->qTetto->id => 80.00]);
    $f = $servizio->formatMovimentoForFrontend($servizio->getIncassiQuery($s2->condominio)->findOrFail($uno->id));
    expect($f['gestione_nome'])->toBe('Tetto')->and($f['gestioni_nomi'])->toBe([]);

    // L'incasso intestato al tetto con le sole righe dell'ordinaria dice «Ordinaria».
    \Illuminate\Support\Facades\DB::table('scritture_contabili')->where('id', $uno->id)->update(['gestione_id' => $s2->ordinaria->gestione->id]);
    $f = $servizio->formatMovimentoForFrontend($servizio->getIncassiQuery($s2->condominio)->findOrFail($uno->id));
    expect($f['gestione_nome'])->toBe('Tetto');
});

test('le rate dell\'elenco e del dettaglio dicono quale rata e di quale gestione: due «n. 1» restano due, e il badge conta anche la gestione coperta dal credito', function () {
    $s = pgScenario();
    $due = pgIncassa($s, [$s->qOrdinaria->id => 120.00, $s->qTetto->id => 80.00]);
    $servizio = app(\App\Services\Gestionale\IncassoRateService::class);

    $rate = collect($servizio->formatMovimentoForFrontend($servizio->getIncassiQuery($s->condominio)->findOrFail($due->id))['dettagli_rate']);
    expect($rate->pluck('numero')->unique()->all())->toBe([1])
        ->and($rate->pluck('gestione')->sort()->values()->all())->toBe(['Ordinaria', 'Tetto'])
        ->and($rate->pluck('rata_id')->sort()->values()->all())->toBe(collect([$s->qOrdinaria->rata_id, $s->qTetto->rata_id])->sort()->values()->all());

    // € 30,00 di credito dell'ordinaria coprono la rata del tetto, e il denaro paga l'altra rata dell'ordinaria.
    $s2 = pgScenario();
    pgIncassa($s2, [$s2->qOrdinaria->id => 120.00], 150.00);
    $seconda = pgQuota($s2, $s2->ordinaria, 5000, '2026-06-30', 2);
    $misto = pgIncassa($s2, [$s2->qOrdinaria->id => -30.00, $seconda->id => 50.00, $s2->qTetto->id => 30.00], 50.00, ['importo_totale' => 50.00, 'eccedenza' => 0.00, 'credito_fra_gestioni' => true]);
    $f = $servizio->formatMovimentoForFrontend($servizio->getIncassiQuery($s2->condominio)->findOrFail($misto->id));
    expect(collect($f['dettagli_rate'])->pluck('gestione')->unique()->sort()->values()->all())->toBe(['Ordinaria', 'Tetto'])
        ->and(collect($f['gestioni_nomi'])->sort()->values()->all())->toBe(['Ordinaria', 'Tetto']);
});

test('il filtro «Gestione» degli avvisi di compensazione guarda le rate coperte dal credito, non l\'intestazione', function () {
    $s = pgScenario();
    // Rossi versa € 150,00 sull'ordinaria (€ 120,00): € 30,00 di credito; poi lo usa sulla rata del tetto, con un incasso senza denaro.
    pgIncassa($s, [$s->qOrdinaria->id => 120.00], 150.00);
    $compensazione = pgIncassa($s, [$s->qOrdinaria->id => -30.00, $s->qTetto->id => 30.00], 0.00, ['importo_totale' => 0.00, 'eccedenza' => 0.00, 'credito_fra_gestioni' => true]);
    // L'intestazione del movimento e della sua compensazione è l'ordinaria; le rate coperte sono del tetto.
    \Illuminate\Support\Facades\DB::table('scritture_contabili')->where('id', $compensazione->id)->orWhere('scrittura_padre_id', $compensazione->id)
        ->update(['gestione_id' => $s->ordinaria->gestione->id]);
    $avvisi = app(\App\Services\Gestionale\Ricevute\AvvisiCompensazione::class);
    $per = fn (int $g) => $avvisi->righe($s->condominio, ['gestione_id' => $g])->pluck('incasso_id')->all();

    expect($avvisi->righe($s->condominio)->pluck('incasso_id')->all())->toBe([$compensazione->id])
        ->and($per($s->tetto->gestione->id))->toBe([$compensazione->id])
        ->and($per($s->ordinaria->gestione->id))->toBe([]);
});

test('«Versato da» e la rata scelta è dell\'altra gestione che l\'incasso paga: nessuna nota «scelta dall\'amministratore»', function () {
    $s = pgScenario();
    $figlio = pgPersona('Paolo Rossi');
    $figlio->condomini()->attach($s->condominio->id);
    $s->immobile->anagrafiche()->attach($figlio->id, ['tipologia' => 'proprietario', 'quota' => 0, 'attivo' => true, 'data_inizio' => '2020-01-01']);
    $sueOrdinaria = pgQuota($s, $s->ordinaria, 5000, '2026-08-31', 2, $figlio);
    $sueTetto = pgQuota($s, $s->tetto, 5000, '2026-08-31', 2, $figlio);

    // L'intestazione è l'ordinaria (€ 120,00 contro € 80,00); la rata scelta è del tetto, una gestione che l'incasso paga: nessuna nota.
    pgIncassa($s, [$s->qOrdinaria->id => 120.00, $s->qTetto->id => 80.00], 220.00, ['versato_da_id' => $figlio->id, 'quota_parte_in_piu_id' => $sueTetto->id]);

    expect($sueTetto->refresh()->importo_pagato)->toBe(2000)
        ->and($sueOrdinaria->refresh()->importo_pagato)->toBe(0)
        ->and(RigaScrittura::where('note', 'like', '%scelta dall\'amministratore%')->count())->toBe(0);
});

test('il gruppo alla pari dell\'ordine: la rata 0, le emesse e gli interessi già scaduti non sono alla pari con le rate della stessa scadenza', function () {
    // La rata 0 (il pregresso) viene prima delle altre, a pari scadenza: dividerle in proporzione non è l'ordine.
    $s = pgScenario();
    \Illuminate\Support\Facades\DB::table('rate')->where('id', $s->qTetto->rata_id)->update(['numero_rata' => 0]);
    expect(pgIncassa($s, [$s->qOrdinaria->id => 90.00, $s->qTetto->id => 60.00])->imputazione)->toBe(OrdineImputazione::FUORI_ORDINE);

    // Un interesse già scaduto sta in testa a tutto, per l'art. 1194 c.c.: non è alla pari con la rata della stessa scadenza.
    $s2 = pgScenario();
    $s2->qTetto->delete();
    $interessi = pgInteresse($s2, 8000);
    expect(pgIncassa($s2, [$s2->qOrdinaria->id => 90.00, $interessi->id => 60.00])->imputazione)->toBe(OrdineImputazione::FUORI_ORDINE);
});

test('la ricevuta di un incasso su due gestioni: testa «Di cui», parole nuove della tabella, gestione sulla parte in più', function () {
    $s = pgScenario();
    $incasso = pgIncassa($s, [$s->qOrdinaria->id => 120.00, $s->qTetto->id => 80.00], 230.00, ['gestione_parte_in_piu_id' => $s->tetto->gestione->id]);

    $contenuto = app(\App\Services\Gestionale\Ricevute\RicevutaIncasso::class)->per($incasso->fresh());
    $html = fn (array $c) => \Illuminate\Support\Facades\View::make('pdf.gestionale.ricevute_incasso', [
        'condominio' => $s->condominio, 'ricevute' => [['contenuto' => $c, 'bollo' => 'non_dovuta', 'nota' => null, 'emessa_il' => '05/11/2026', 'indirizzo_per_posta' => false]],
    ])->render();
    $testo = html_entity_decode($html($contenuto));

    expect($contenuto['forma'])->toBe(2)
        ->and(array_column($contenuto['gestioni'], 'importo', 'nome'))->toBe(['Ordinaria' => 12000, 'Tetto' => 11000])
        ->and(array_sum(array_column($contenuto['gestioni'], 'importo')))->toBe($contenuto['importo_versato'])
        ->and($testo)->toContain('Di cui')->toContain('Ordinaria: ')->toContain('Tetto: ')
        ->and($testo)->toContain('Le rate pagate con questo versamento')->toContain('Pagato ora')->toContain('Pagate in ordine di scadenza, dalla più vecchia.')
        ->and($testo)->not->toContain('Quote a cui')->not->toContain('Imputazione:')
        ->and($contenuto['eccedenze'][0]['gestione'])->toBe('Tetto');
});

test('la ricevuta con una gestione sola resta con «Gestione», e una copia di un originale senza il segno resta con le parole di prima', function () {
    $s = pgScenario();
    $incasso = pgIncassa($s, [$s->qOrdinaria->id => 120.00], 120.00);
    $contenuto = app(\App\Services\Gestionale\Ricevute\RicevutaIncasso::class)->per($incasso->fresh());
    $html = fn (array $c) => html_entity_decode(\Illuminate\Support\Facades\View::make('pdf.gestionale.ricevute_incasso', [
        'condominio' => $s->condominio, 'ricevute' => [['contenuto' => $c, 'bollo' => 'non_dovuta', 'nota' => null, 'emessa_il' => '05/11/2026', 'indirizzo_per_posta' => false]],
    ])->render());

    expect($contenuto['gestioni'])->toBe([])
        ->and($html($contenuto))->toContain('>Gestione<')->not->toContain('Di cui');

    // L'originale emesso prima: senza `forma`, con la frase di prima salvata nel contenuto.
    $vecchio = $contenuto;
    unset($vecchio['forma'], $vecchio['gestioni']);
    $vecchio['imputazione'] = 'Imputazione: secondo l\'ordine delle scadenze.';
    $copia = app(\App\Services\Gestionale\Ricevute\RicevutaIncasso::class)->daIstantanea($vecchio, $incasso->fresh());
    $testo = $html($copia);

    expect($testo)->toContain('Quote a cui è imputato il versamento')->toContain('Imputato')->toContain('Imputazione: secondo l\'ordine delle scadenze.')
        ->and($testo)->not->toContain('Le rate pagate')->not->toContain('Pagato ora')->not->toContain('Di cui');
});

test('la ricevuta dice la gestione dove va il denaro, non quella dell\'intestazione, quando è una sola', function () {
    $html = fn (object $s, array $c) => html_entity_decode(\Illuminate\Support\Facades\View::make('pdf.gestionale.ricevute_incasso', [
        'condominio' => $s->condominio, 'ricevute' => [['contenuto' => $c, 'bollo' => 'non_dovuta', 'nota' => null, 'emessa_il' => '05/11/2026', 'indirizzo_per_posta' => false]],
    ])->render());
    $ricevuta = fn (ScritturaContabile $i) => app(\App\Services\Gestionale\Ricevute\RicevutaIncasso::class)->per($i->fresh());
    $testa = fn (string $testo) => preg_match('#>Gestione</td>\s*<td[^>]*>([^<]*)<#', $testo, $m) ? trim($m[1]) : null;

    // Rossi ha € 300,00 di credito sul tetto: coprono la rata del tetto, e i € 100,00 versati vanno tutti all'ordinaria. L'intestazione è il tetto (conta il credito).
    $s = pgScenario();
    $s->qOrdinaria->update(['importo' => 10000]);
    pgIncassa($s, [$s->qTetto->id => 80.00], 380.00);
    $rataTetto = pgQuota($s, $s->tetto, 30000, '2026-06-30', 2);
    $incasso = pgIncassa($s, [$s->qTetto->id => -300.00, $s->qOrdinaria->id => 100.00, $rataTetto->id => 300.00], 100.00, ['eccedenza' => 0.00]);
    $contenuto = $ricevuta($incasso);
    expect($incasso->gestione_id)->toBe($s->tetto->gestione->id)
        ->and($contenuto['gestioni'])->toBe([])
        ->and($contenuto['gestione'])->toBe('Ordinaria')
        ->and($testa($html($s, $contenuto)))->toBe('Ordinaria');

    // Paolo versa € 30,00 per Rossi, che paga la sua ordinaria con il credito: i € 30,00 vanno tutti sulla rata di Paolo, che è della facciata.
    $s2 = pgScenario();
    $facciata = pgGestione($s2, 'Facciata', 'straordinaria');
    $paolo = pgPersona('Paolo Rossi');
    $paolo->condomini()->attach($s2->condominio->id);
    $sua = pgQuota($s2, $facciata, 5000, '2026-08-31', 2, $paolo);
    pgIncassa($s2, [$s2->qOrdinaria->id => 120.00], 240.00);
    $seconda = pgQuota($s2, $s2->ordinaria, 12000, '2026-06-30', 2);
    $perConto = pgIncassa($s2, [$s2->qOrdinaria->id => -120.00, $seconda->id => 120.00], 30.00, ['eccedenza' => 30.00, 'versato_da_id' => $paolo->id, 'quota_parte_in_piu_id' => $sua->id, 'credito_prima' => true]);
    $contenuto = $ricevuta($perConto);
    expect($perConto->gestione_id)->toBe($s2->ordinaria->gestione->id)
        ->and($contenuto['gestione'])->toBe('Facciata')
        ->and($testa($html($s2, $contenuto)))->toBe('Facciata');
});
