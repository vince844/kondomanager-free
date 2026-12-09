<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2: i piani rate al clic di «Apri il 2027» (decisione 1126). Un piano dell'esercizio uscente con tutte le rate nel periodo del nuovo passa
 * nel nuovo, con le sue emissioni e le loro catene, se nessun motivo lo tiene nel vecchio e se il ricalcolo in prova con il periodo del nuovo dà le
 * stesse quote, persona per persona e unità per unità. Altrimenti resta, e prima del clic la pagina dice perché.
 *
 * Il caso, in piccolo (come `Beta2_113SpostamentoAlNuovoEsercizioTest`: Via Bianchi il 20/02/2027, il 2026 ancora in corso, l'unità 4 a Rossi 600 ‰ e la
 * 5 a Verdi 400 ‰): il piano «Rate 2027» sull'ordinaria, tre rate al 31/01, 28/02 e 31/03/2027, € 1.230,00 (Rossi € 738,00, Verdi € 492,00), la prima
 * emessa il 10/01/2027 (€ 410,00).
 */

use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RendicontoVersione;
use App\Services\Gestionale\Esercizi\AperturaDellEsercizio;
use App\Services\Gestionale\Esercizi\PianiDelNuovoPeriodo;
use App\Services\Riparto\CompetenzaDelPiano;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;

require_once __DIR__ . '/Beta2_113SpostamentoAiuti.php';

uses(RefreshDatabase::class);

beforeEach(fn () => Storage::fake('local'));

/** Il piano «Rate 2027» sull'ordinaria, generato nel 2026 (l'esercizio in corso): tre rate, le voci scelte una per una. */
function spdpPiano(Beta51Scenario $s, string $nome = 'Rate 2027', int $rate = 3, string $prima = '2027-01-31'): Beta51Scenario
{
    return $s->pianoOrdinario($nome, 'Ordinaria', $rate, $prima, 'tutte_rate', capitoli: true)->genera($nome);
}

/** Due piani sulla stessa gestione, ognuno sulla sua voce (le Pulizie e il Giardino): insieme non chiedono due volte la stessa voce. */
function spdpDuePiani(Beta51Scenario $s): Beta51Scenario
{
    $s->voce('Ordinaria', 'Giardino', 50000, ['Proprietà' => 100]);
    spdpPiano($s);
    spdpPiano($s, 'Altre rate 2027', 2, '2027-05-31');
    DB::table('piano_rate_capitoli')->where('piano_rate_id', $s->piano('Rate 2027')->id)->where('conto_id', $s->voci['Giardino']['conto']->id)->delete();
    DB::table('piano_rate_capitoli')->where('piano_rate_id', $s->piano('Altre rate 2027')->id)->where('conto_id', $s->voci['Pulizie']['conto']->id)->delete();

    return $s;
}

/** L'emissione di una rata del piano, scritta il giorno dato: una registrazione `emissione_rata` che le sue quote portano a giornale. Restituisce l'id. */
function spdpEmissione(Beta51Scenario $s, string $piano, int $numero, string $giorno): int
{
    $rata = DB::table('rate')->where('piano_rate_id', $s->piano($piano)->id)->where('numero_rata', $numero)->first();
    $scrittura = spocScrittura($s, (int) $s->e->id, $giorno, (int) $rata->importo_totale, 'emissione_rata', causale: 'Emissione della rata ' . $numero);
    DB::table('rate_quote')->where('rata_id', $rata->id)->update(['scrittura_contabile_id' => $scrittura]);
    DB::table('rate')->where('id', $rata->id)->update(['stato' => 'emessa']);

    return $scrittura;
}

/** L'ascensore (straordinaria): un piano da una fattura del giorno dato, con la sua registrazione di competenza. Restituisce gli id. */
function spdpAscensore(Beta51Scenario $s, string $nome = 'Ascensore 2027', string $giorno = '2027-01-20', int $importo = 45000): array
{
    if (! isset($s->voci['Cabina'])) {
        $s->voce('Ascensore', 'Cabina', 2400000, ['Proprietà' => 100]);
    }
    $s->pianoStraordinario($nome, 'Ascensore', ['Cabina' => $importo], $giorno, 3, '2027-02-28');
    $piano = (int) $s->piano($nome)->id;
    $fattura = (int) DB::table('piano_rate_fatture')->where('piano_rate_id', $piano)->value('fattura_passiva_id');
    DB::table('fatture_passive')->where('id', $fattura)->update(['gestione_id' => $s->gestioni['Ascensore']['g']->id]);
    $scrittura = spocScrittura($s, (int) $s->e->id, $giorno, $importo, 'fattura_acquisto', 'Ascensore', causale: 'Fattura dell\'ascensore');
    DB::table('fattura_scrittura')->insert(['fattura_passiva_id' => $fattura, 'scrittura_contabile_id' => $scrittura, 'importo_allocato' => $importo, 'tipo' => 'competenza',
        'created_at' => now(), 'updated_at' => now()]);
    $s->genera($nome);

    return ['piano' => $piano, 'fattura' => $fattura, 'scrittura' => $scrittura];
}

/** Il piano nel database: il suo esercizio. */
function spdpDove(int $piano): int
{
    return (int) DB::table('piani_rate')->where('id', $piano)->value('esercizio_id');
}

/** Il candidato di un piano nelle props della pagina, per nome. */
function spdpCandidato(array $props, string $nome): ?array
{
    return collect($props['spostamento']['piani'] ?? [])->firstWhere('nome', $nome);
}

/** Le righe di un controllo, in una riga di testo. */
function spdpRighe(array $props, string $chiave): string
{
    return collect(spocControllo($props, $chiave)['righe'] ?? [])->pluck('frase')->implode(' | ');
}

/** I controlli del passo 1 con le sole gestioni date (la pagina parte con quelle che continuano; qui si prova quando una non è spuntata). */
function spdpControlliCon(Beta51Scenario $s, array $gestioni): array
{
    $nuovo = AperturaDellEsercizio::transitorio($s->c, ['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31']);

    return ['controlli' => AperturaDellEsercizio::controlli($s->c, $s->e->fresh(), null, $nuovo, null, $gestioni)];
}

/** Il riepilogo dell'apertura: i dati che la vista riceve al clic. */
function spdpCattura(): ArrayObject
{
    $presi = new ArrayObject();
    View::composer('pdf.gestionale.riepilogo_apertura', function ($vista) use ($presi) {
        $presi['dati'] ??= $vista->getData();
    });

    return $presi;
}

// --- Il caso: il piano passa -----------------------------------------------------------------------------------------------------------------

it('il clic: il piano con tutte le rate nel 2027 passa con la sua emissione del 10/01/2027, e per il motore è del 2027', function () {
    $s = spdpPiano(spocScenario($this));
    $emissione = spdpEmissione($s, 'Rate 2027', 1, '2027-01-10');
    $piano = (int) $s->piano('Rate 2027')->id;
    $origine = DB::table('rate_quote')->orderBy('id')->pluck('esercizio_origine_id', 'id')->all();
    $saldi = DB::table('saldi')->count();

    spocClic($this, $s)->assertSessionHasNoErrors();

    $nuovo = spocNuovo($s);
    expect(spdpDove($piano))->toBe((int) $nuovo->id)
        ->and(spocDove([$emissione]))->toBe([$emissione => (int) $nuovo->id])
        // Le quote seguono il piano: per il motore e per il rendiconto per competenza il piano è del 2027.
        ->and((int) app(CompetenzaDelPiano::class)->esercizioDelPiano($s->piano('Rate 2027')->fresh())->id)->toBe((int) $nuovo->id)
        // L'origine delle quote e i saldi non cambiano: non sono registrazioni datate.
        ->and(DB::table('rate_quote')->orderBy('id')->pluck('esercizio_origine_id', 'id')->all())->toBe($origine)
        ->and(DB::table('saldi')->count())->toBe($saldi);
});

it('un piano senza emissioni passa lo stesso: cambia solo il suo esercizio', function () {
    $s = spdpPiano(spocScenario($this));
    $piano = (int) $s->piano('Rate 2027')->id;

    spocClic($this, $s)->assertSessionHasNoErrors();

    expect(spdpDove($piano))->toBe((int) spocNuovo($s)->id)
        ->and(DB::table('rate')->where('piano_rate_id', $piano)->count())->toBe(3);
});

it('un piano con una rata nel 2026 non è candidato: non si mostra e non passa', function () {
    $s = spocScenario($this);
    spdpPiano($s, 'Rate a cavallo', 3, '2026-12-15');

    $props = spocPagina($this, $s);
    expect(spdpCandidato($props, 'Rate a cavallo'))->toBeNull()
        ->and(spocControllo($props, 'piani_del_nuovo_passano'))->toBeNull();

    spocClic($this, $s)->assertSessionHasNoErrors();
    expect(spdpDove((int) $s->piano('Rate a cavallo')->id))->toBe((int) $s->e->id);
});

it('la pagina manda i piani che il clic può portare, con le cifre, la catena e il ricalcolo', function () {
    $s = spdpPiano(spocScenario($this));
    spdpEmissione($s, 'Rate 2027', 1, '2027-01-10');

    $props = spocPagina($this, $s);
    $p = spdpCandidato($props, 'Rate 2027');

    expect($p)->not->toBeNull()
        ->and($p['id'])->toBe((int) $s->piano('Rate 2027')->id)
        ->and($p['gestione_id'])->toBe((int) $s->gestioni['Ordinaria']['g']->id)
        ->and($p['stato'])->toBe('approvato')->and($p['stato_etichetta'])->toBe('Approvato')
        ->and($p['href'])->toContain('/piani-rate/' . $p['id'])
        ->and($p['rate'])->toBe(['numero' => 3, 'dal' => '2027-01-31', 'al' => '2027-03-31', 'emesse' => 1, 'totale_cents' => 123000])
        // Una quota emessa con il suo residuo: la rata del 31/01 (Rossi € 246,00 e Verdi € 164,00).
        ->and($p['non_pagate'])->toBe(['numero' => 2, 'totale_cents' => 41000])
        ->and($p['prima'])->toBeNull()
        ->and($p['catena'])->toBe(['dal' => '2027-01-10', 'al' => '2027-01-10', 'storno' => false, 'maturato' => null, 'gestioni' => [(int) $s->gestioni['Ordinaria']['g']->id]])
        ->and($p['insieme'])->toBe([])
        ->and($p['ricalcolo'])->toBe(['dal' => '2027-01-01', 'al' => '2027-12-31', 'uguali' => true, 'frase' => null]);
    $sp = $props['spostamento'];
    expect($sp['motivi_dei_piani'])->toHaveKeys(['rendiconto', 'altro_esercizio', 'apertura', 'passaggio', 'saldi_senza_piano', 'crediti_residui', 'storno_incasso', 'costo_maturato', 'non_scelto'])
        ->and($sp['motivi_dei_piani']['rendiconto'])->toBe('il rendiconto del 2026 è presentato o approvato: le sue cifre non cambiano')
        ->and($sp['motivi_dei_piani']['non_scelto'])->toBe('l\'hai lasciato nel 2026 al passo 5');
    // I gruppi dicono i piani e l'emissione, non più un «piano» solo.
    $gruppo = collect($sp['gruppi'])->first(fn ($g) => $g['emissione']);
    expect($gruppo)->not->toBeNull()->and($gruppo['piani'])->toBe([(int) $s->piano('Rate 2027')->id])->and($gruppo)->not->toHaveKey('piano');
});

it('l\'emissione senza un piano che la porti: il suo gruppo dice «0», e non passa mai', function () {
    $s = spocScenario($this);
    $emissione = spocScrittura($s, (int) $s->e->id, '2027-01-31', 100000, 'emissione_rata');

    $gruppo = collect(spocPagina($this, $s)['spostamento']['gruppi'])->first(fn ($g) => $g['emissione']);
    expect($gruppo['piani'])->toBe([0])->and($gruppo['prima'])->toBeNull();

    spocClic($this, $s)->assertSessionHasNoErrors();
    expect(spocDove([$emissione]))->toBe([$emissione => (int) $s->e->id]);
});

it('i controlli del passo 1 dicono che cosa passa: «Al clic passa nel 2027 il piano rate «Rate 2027»»', function () {
    $s = spdpPiano(spocScenario($this));

    $c = spocControllo(spocPagina($this, $s), 'piani_del_nuovo_passano');

    expect($c['livello'])->toBe('per_sapere')
        ->and($c['frase'])->toBe('Al clic passa nel 2027 il piano rate «Rate 2027» (3 rate dal 31/01/2027 al 31/03/2027): al passo 5 puoi lasciarlo nel 2026')
        ->and($c['collegamento']['href'])->toContain('/piani-rate/' . $s->piano('Rate 2027')->id);
    expect(spocControllo(spocPagina($this, $s), 'piani_del_nuovo'))->toBeNull();
});

it('con due piani il controllo dice «passano nel 2027 2 piani rate», una riga per piano', function () {
    $s = spdpDuePiani(spocScenario($this));

    $props = spocPagina($this, $s);
    expect(spocControllo($props, 'piani_del_nuovo_passano')['frase'])->toBe('Al clic passano nel 2027 2 piani rate: al passo 5 puoi lasciarli nel 2026')
        ->and(spdpRighe($props, 'piani_del_nuovo_passano'))->toContain('«Rate 2027»')->toContain('«Altre rate 2027»');
});

it('i piani che passano non contano fra i piani in bozza né fra le rate da emettere', function () {
    $s = spdpPiano(spocScenario($this));
    $s->piano('Rate 2027')->update(['stato' => 'approvato', 'approvato_il' => now()]);
    // Un altro piano, con una rata nel 2026: resta, e conta.
    spdpPiano($s, 'Rate 2026', 2, '2026-11-30');
    $s->piano('Rate 2026')->update(['stato' => 'approvato', 'approvato_il' => now()]);

    $props = spocPagina($this, $s);
    expect(spocControllo($props, 'da_emettere')['frase'])->toBe('2 rate del piano «Rate 2026» da emettere');

    DB::table('piani_rate')->where('nome', 'Rate 2026')->update(['stato' => 'bozza']);
    DB::table('piani_rate')->where('nome', 'Rate 2027')->update(['stato' => 'bozza']);
    $props = spocPagina($this, $s);
    expect(spocControllo($props, 'piani_in_bozza')['frase'])->toStartWith('1 piano del 2026 in bozza, «Rate 2026»');
});

// --- I motivi che tengono un piano nel vecchio -----------------------------------------------------------------------------------------------

it('il cambio di titolarità: con il 2026 le quote di Verdi e Bianchi si dividono per giorni, con il 2027 vanno tutte a Bianchi: il piano resta, e la pagina lo dice con le cifre', function () {
    $s = spocScenario($this);
    $s->passaggio('vendita', '5', 'verdi', 'bianchi', '2026-07-01');
    spdpPiano($s);
    $piano = (int) $s->piano('Rate 2027')->id;

    $props = spocPagina($this, $s);
    $p = spdpCandidato($props, 'Rate 2027');
    expect($p['ricalcolo']['uguali'])->toBeFalse()
        ->and($p['ricalcolo']['frase'])->toStartWith('ricalcolato con il 2027 le quote cambiano: ')->toContain('Verdi da € ')->toContain('a € 0,00')
        ->toContain('Bianchi da € ')->toContain('a € 492,00')->not->toContain('Rossi');
    expect(spdpRighe($props, 'piani_del_nuovo'))->toContain('«Rate 2027»: ricalcolato con il 2027 le quote cambiano: ');
    expect(spocControllo($props, 'piani_del_nuovo')['frase'])->toBe('1 piano rate con tutte le rate nel 2027 resta nel 2026')
        ->and(spocControllo($props, 'piani_del_nuovo')['dettaglio'])->toBe('Restano nel 2026 con le loro rate: si incassano lì, e il rendiconto del 2026 conta le loro quote')
        ->and(spocControllo($props, 'piani_del_nuovo_passano'))->toBeNull();

    spocClic($this, $s)->assertSessionHasNoErrors();
    expect(spdpDove($piano))->toBe((int) $s->e->id);
});

it('il ricalcolo in prova non salva niente: il piano, le sue quote e il registro restano come erano', function () {
    $s = spocScenario($this);
    $s->passaggio('vendita', '5', 'verdi', 'bianchi', '2026-07-01');
    spdpPiano($s);
    $piano = $s->piano('Rate 2027');
    $nuovo = new Esercizio(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => Esercizio::IN_CORSO]);
    $quote = DB::table('rate_quote')->orderBy('id')->get()->toJson();
    $registro = DB::table('registro_modifiche')->count();

    $esito = app(PianiDelNuovoPeriodo::class)->ricalcolo($piano, $s->e->fresh(), $nuovo);

    expect($esito['uguali'])->toBeFalse()
        ->and(DB::table('rate_quote')->orderBy('id')->get()->toJson())->toBe($quote)
        ->and(DB::table('registro_modifiche')->count())->toBe($registro)
        ->and((int) $piano->fresh()->esercizio_id)->toBe((int) $s->e->id)
        // Fuori dal ricalcolo il piano è di nuovo del suo esercizio.
        ->and((int) app(CompetenzaDelPiano::class)->esercizioDelPiano($piano->fresh())->id)->toBe((int) $s->e->id);
});

it('il già versato del 2026 non segue il piano nel 2027: le quote cambiano e il piano resta', function () {
    $s = spocScenario($this);
    // Il già versato di Rossi sulle pulizie, scritto per il 2026: nel 2027 non vale.
    DB::table('contributi_versati')->insert(['condominio_id' => $s->c->id, 'target_type' => \App\Models\Gestionale\Conto::class, 'target_id' => $s->voci['Pulizie']['conto']->id,
        'immobile_id' => $s->unita['4']->id, 'anagrafica_id' => $s->persona('rossi')->id, 'esercizio_id' => $s->e->id, 'importo_cents' => 20000, 'natura' => 'avanzo',
        'origine' => 'migrazione', 'created_at' => now(), 'updated_at' => now()]);
    spdpPiano($s);
    expect($s->somme('Rate 2027', ['rossi'])['rossi'])->toBeLessThan(73800);

    $p = spdpCandidato(spocPagina($this, $s), 'Rate 2027');
    expect($p['ricalcolo']['uguali'])->toBeFalse()->and($p['ricalcolo']['frase'])->toContain('Rossi da € ');

    spocClic($this, $s)->assertSessionHasNoErrors();
    expect(spdpDove((int) $s->piano('Rate 2027')->id))->toBe((int) $s->e->id);
});

it('le rate emesse il 15/12/2026: il piano resta con le registrazioni datate fuori dal periodo, «la prima il 15/12/2026»', function () {
    $s = spdpPiano(spocScenario($this));
    $emissione = spdpEmissione($s, 'Rate 2027', 1, '2026-12-15');

    $props = spocPagina($this, $s);
    expect(spdpRighe($props, 'piani_del_nuovo'))->toContain('«Rate 2027»: ha registrazioni datate fuori dal periodo del 2027: la prima il 15/12/2026')
        ->and(spdpCandidato($props, 'Rate 2027')['catena']['dal'])->toBe('2026-12-15');

    spocClic($this, $s)->assertSessionHasNoErrors();
    expect(spdpDove((int) $s->piano('Rate 2027')->id))->toBe((int) $s->e->id)
        ->and(spocDove([$emissione]))->toBe([$emissione => (int) $s->e->id]);
});

it('una figlia dell\'emissione, lo storno scritto sulle rate: il piano resta con lo storno', function () {
    $s = spdpPiano(spocScenario($this));
    $emissione = spdpEmissione($s, 'Rate 2027', 1, '2027-01-10');
    $figlia = spocScrittura($s, (int) $s->e->id, '2027-01-12', 1000, 'emissione_rata', padre: $emissione);

    $props = spocPagina($this, $s);
    expect(spdpRighe($props, 'piani_del_nuovo'))->toContain('«Rate 2027»: uno storno ha scritto sulle sue rate: resta con lo storno')
        ->and(spdpCandidato($props, 'Rate 2027')['catena']['storno'])->toBeTrue();

    spocClic($this, $s)->assertSessionHasNoErrors();
    expect(spdpDove((int) $s->piano('Rate 2027')->id))->toBe((int) $s->e->id)
        ->and(spocDove([$emissione, $figlia]))->toBe([$emissione => (int) $s->e->id, $figlia => (int) $s->e->id]);
});

it('lo storno di un incasso scrive sulle rate la figlia dell\'emissione, e la rettifica sta con l\'incasso: il piano resta con lo storno', function () {
    $s = spdpPiano(spocScenario($this));
    $emissione = spdpEmissione($s, 'Rate 2027', 1, '2027-01-10');
    // Come lo scrive lo storno: la rettifica è figlia dell'incasso (nessun legame con l'emissione), la figlia dell'emissione riporta il credito.
    $incasso = spocScrittura($s, (int) $s->e->id, '2027-01-15', 24600, 'incasso_rata');
    spocScrittura($s, (int) $s->e->id, '2027-01-16', 24600, 'rettifica', padre: $incasso);
    $figlia = spocScrittura($s, (int) $s->e->id, '2027-01-16', 24600, 'emissione_rata', padre: $emissione);

    $props = spocPagina($this, $s);
    $p = spdpCandidato($props, 'Rate 2027');
    expect($p['prima'])->toBeNull()->and($p['catena']['storno'])->toBeTrue()
        ->and(spdpRighe($props, 'piani_del_nuovo'))->toContain('«Rate 2027»: uno storno ha scritto sulle sue rate: resta con lo storno');

    spocClic($this, $s)->assertSessionHasNoErrors();

    expect(spdpDove((int) $s->piano('Rate 2027')->id))->toBe((int) $s->e->id)
        ->and(spocDove([$emissione, $figlia]))->toBe([$emissione => (int) $s->e->id, $figlia => (int) $s->e->id]);
});

it('il piano che ha preso un saldo del 2026 senza il suo nome resta: spostato, non lo riconoscerebbe più', function () {
    $s = spocScenario($this);
    $saldo = $s->saldo('rossi', '4', 'Ordinaria', 5000);
    spdpPiano($s);
    // Come un saldo della 1.7: assorbito dalle quote, ma senza `piano_rate_id`.
    DB::table('saldi')->where('id', $saldo->id)->update(['piano_rate_id' => null, 'is_applicato' => false]);

    $props = spocPagina($this, $s);
    expect(spdpCandidato($props, 'Rate 2027')['prima'])->toBe('saldi_senza_piano')
        ->and(spdpRighe($props, 'piani_del_nuovo'))->toContain('ha preso saldi del 2026 che non portano il suo nome: spostato, non li riconoscerebbe più');

    spocClic($this, $s)->assertSessionHasNoErrors();
    expect(spdpDove((int) $s->piano('Rate 2027')->id))->toBe((int) $s->e->id);
});

it('il piano con il suo nome sul saldo non è trattenuto dai saldi', function () {
    $s = spocScenario($this);
    $s->saldo('rossi', '4', 'Ordinaria', 5000);
    spdpPiano($s);

    expect(spdpCandidato(spocPagina($this, $s), 'Rate 2027')['prima'])->toBeNull();
    expect((int) DB::table('saldi')->value('piano_rate_id'))->toBe((int) $s->piano('Rate 2027')->id);
});

it('con una versione del rendiconto presentata il piano resta: le cifre del 2026 non cambiano', function () {
    $s = spdpPiano(spocScenario($this));
    DB::table('rendiconto_versioni')->insert(['condominio_id' => $s->c->id, 'esercizio_id' => $s->e->id, 'numero' => 1, 'stato' => RendicontoVersione::PRESENTATA, 'forma' => 3,
        'cifre' => '{}', 'calcolato_il' => now(), 'created_at' => now(), 'updated_at' => now()]);

    $props = spocPagina($this, $s);
    expect(spdpCandidato($props, 'Rate 2027')['prima'])->toBe('rendiconto')
        ->and(spdpRighe($props, 'piani_del_nuovo'))->toContain('il rendiconto del 2026 è presentato o approvato: le sue cifre non cambiano');

    spocClic($this, $s)->assertSessionHasNoErrors();
    expect(spdpDove((int) $s->piano('Rate 2027')->id))->toBe((int) $s->e->id);
});

it('i crediti residui legati al piano lo tengono nel 2026', function () {
    $s = spdpPiano(spocScenario($this));
    DB::table('crediti_residui')->insert(['anagrafica_id' => $s->persona('rossi')->id, 'condominio_id' => $s->c->id, 'esercizio_id' => $s->e->id,
        'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'piano_rate_id' => $s->piano('Rate 2027')->id, 'importo' => 1500, 'data_generazione' => '2026-12-31',
        'created_at' => now(), 'updated_at' => now()]);

    $props = spocPagina($this, $s);
    expect(spdpCandidato($props, 'Rate 2027')['prima'])->toBe('crediti_residui')
        ->and(spdpRighe($props, 'piani_del_nuovo'))->toContain('ha crediti residui legati al 2026');

    spocClic($this, $s)->assertSessionHasNoErrors();
    expect(spdpDove((int) $s->piano('Rate 2027')->id))->toBe((int) $s->e->id);
});

it('un passaggio che ha preso il piano nel suo conguaglio lo tiene nel 2026', function () {
    $s = spdpPiano(spocScenario($this));
    $s->passaggio('vendita', '5', 'verdi', 'bianchi', '2026-11-01');
    $piano = $s->piano('Rate 2027');
    // Il registro del passaggio dice i piani che ha preso nel conguaglio.
    $passaggio = \App\Models\Gestionale\Subentro::whereNull('subentro_padre_id')->firstOrFail();
    $passaggio->registro = array_merge((array) $passaggio->registro, ['piani_presi' => [(int) $piano->id]]);
    $passaggio->save();
    expect($piano->presoNelConguaglioDa(\App\Models\Gestionale\Subentro::whereNull('subentro_padre_id')->firstOrFail()))->toBeTrue();

    $props = spocPagina($this, $s);
    expect(spdpCandidato($props, 'Rate 2027')['prima'])->toBe('passaggio')
        ->and(spdpRighe($props, 'piani_del_nuovo'))->toContain('un passaggio l\'ha preso nel suo conguaglio');

    spocClic($this, $s)->assertSessionHasNoErrors();
    expect(spdpDove((int) $piano->id))->toBe((int) $s->e->id);
});

it('una catena legata a un altro esercizio o all\'apertura di una cassa tiene il piano nel vecchio', function (string $motivo) {
    $s = spocScenario($this);
    $a = spdpAscensore($s);
    $altro = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => Esercizio::TERMINATO]);
    $padre = spocScrittura($s, $motivo === 'altro_esercizio' ? (int) $altro->id : (int) $s->e->id, '2027-01-18', 1000, $motivo === 'apertura' ? 'apertura' : 'altro');
    DB::table('scritture_contabili')->where('id', $a['scrittura'])->update(['scrittura_padre_id' => $padre]);

    $props = spocPagina($this, $s);
    expect(spdpCandidato($props, 'Ascensore 2027')['prima'])->toBe($motivo);

    spocClic($this, $s, [(int) $s->gestioni['Ascensore']['g']->id])->assertSessionHasNoErrors();
    expect(spdpDove($a['piano']))->toBe((int) $s->e->id);
})->with(['altro_esercizio', 'apertura']);

it('l\'ascensore: con la gestione spuntata passano il piano, la sua fattura e la registrazione di competenza; senza, restano tutti e la pagina dice «spunta «Ascensore» al passo 3»', function () {
    $s = spocScenario($this);
    $a = spdpAscensore($s);

    // Senza l'«Ascensore» fra le gestioni del 2027 il piano resta, e la riga dice quale spuntare.
    $props = spdpControlliCon($s, [(int) $s->gestioni['Ordinaria']['g']->id]);
    expect(spdpRighe($props, 'piani_del_nuovo'))->toContain('«Ascensore 2027»: è di una gestione che il 2027 non ha');
    // Con l'«Ascensore» non spuntata il piano resta (e la pagina dice quale spuntare); spuntata, passa.
    spocClic($this, $s)->assertSessionHasNoErrors();
    expect(spdpDove($a['piano']))->toBe((int) $s->e->id)
        ->and(spocDove([$a['scrittura']]))->toBe([$a['scrittura'] => (int) $s->e->id])
        ->and((int) DB::table('fatture_passive')->where('id', $a['fattura'])->value('esercizio_id'))->toBe((int) $s->e->id);
});

it('l\'ascensore spuntata al passo 3: il piano, la fattura e la sua competenza passano insieme', function () {
    $s = spocScenario($this);
    $a = spdpAscensore($s);

    spocClic($this, $s, [(int) $s->gestioni['Ascensore']['g']->id])->assertSessionHasNoErrors();

    $nuovo = (int) spocNuovo($s)->id;
    expect(spdpDove($a['piano']))->toBe($nuovo)
        ->and(spocDove([$a['scrittura']]))->toBe([$a['scrittura'] => $nuovo])
        ->and((int) DB::table('fatture_passive')->where('id', $a['fattura'])->value('esercizio_id'))->toBe($nuovo);
});

it('«spunta «Ascensore» al passo 3»: la frase di chi resta per una gestione che si può portare', function () {
    $s = spocScenario($this);
    spdpAscensore($s);

    expect(spdpRighe(spdpControlliCon($s, [(int) $s->gestioni['Ordinaria']['g']->id]), 'piani_del_nuovo'))->toContain('«Ascensore 2027»: è di una gestione che il 2027 non ha: spunta «Ascensore» al passo 3 per portarlo');
});

it('il costo maturato nel 2026: il piano con una fattura di gennaio dal costo di dicembre resta', function () {
    $s = spocScenario($this);
    $a = spdpAscensore($s);
    DB::table('fatture_passive')->where('id', $a['fattura'])->update(['competenza_dal' => '2026-12-01', 'competenza_al' => '2026-12-31']);

    $props = spocPagina($this, $s);
    expect(spdpCandidato($props, 'Ascensore 2027')['catena']['maturato'])->toBe('2026-12-31')
        ->and(spdpRighe($props, 'piani_del_nuovo'))->toContain('una sua fattura ha il costo maturato nel 2026');

    spocClic($this, $s, [(int) $s->gestioni['Ascensore']['g']->id])->assertSessionHasNoErrors();
    expect(spdpDove($a['piano']))->toBe((int) $s->e->id);
});

// --- La fattura dentro un piano che è già nel nuovo (Coda 998) -------------------------------------------------------------------------------

it('la fattura di gennaio dentro un piano già nel nuovo esercizio passa: quel piano non la tiene più nel vecchio', function () {
    $s = spocScenario($this);
    $a = spdpAscensore($s);
    $ascensore = (int) $s->gestioni['Ascensore']['g']->id;
    $nuovo = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2027', 'descrizione' => 'Anno 2027',
        'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => Esercizio::BLOCCATO]);
    $nuovo->gestioni()->attach($ascensore, ['attiva' => true]);
    DB::table('piani_rate')->where('id', $a['piano'])->update(['esercizio_id' => $nuovo->id]);

    spocClic($this, $s)->assertSessionHasNoErrors();

    expect(spocDove([$a['scrittura']]))->toBe([$a['scrittura'] => (int) $nuovo->id])
        ->and((int) DB::table('fatture_passive')->where('id', $a['fattura'])->value('esercizio_id'))->toBe((int) $nuovo->id)
        ->and(spdpDove($a['piano']))->toBe((int) $nuovo->id);
});

it('la fattura dentro un piano che resta nel 2026 resta con lui', function () {
    $s = spocScenario($this);
    $a = spdpAscensore($s);

    spocClic($this, $s, [(int) $s->gestioni['Ascensore']['g']->id], [])->assertSessionHasNoErrors();

    expect(spocDove([$a['scrittura']]))->toBe([$a['scrittura'] => (int) $s->e->id])
        ->and((int) DB::table('fatture_passive')->where('id', $a['fattura'])->value('esercizio_id'))->toBe((int) $s->e->id)
        ->and(spdpDove($a['piano']))->toBe((int) $s->e->id);
});

// --- Piani insieme ---------------------------------------------------------------------------------------------------------------------------

/** Due piani dell'ascensore che si dividono la stessa fattura. Restituisce gli id. */
function spdpDuePianiInsieme(Beta51Scenario $s): array
{
    $a = spdpAscensore($s, 'Ascensore A', '2027-01-20', 45000);
    $b = spdpAscensore($s, 'Ascensore B', '2027-01-25', 45000);
    // Il piano B tiene la fattura di A (la metà) e lascia la sua; il piano A tiene la metà.
    DB::table('piano_rate_fatture')->where('piano_rate_id', $b['piano'])->delete();
    DB::table('piano_rate_fatture')->where('piano_rate_id', $a['piano'])->update(['importo_collegato' => 22500]);
    DB::table('piano_rate_fatture')->insert(['piano_rate_id' => $b['piano'], 'fattura_passiva_id' => $a['fattura'], 'importo_collegato' => 22500, 'created_at' => now(), 'updated_at' => now()]);

    return [$a, $b];
}

it('una fattura in due piani: i due piani passano insieme, o restano insieme', function () {
    $s = spocScenario($this);
    [$a, $b] = spdpDuePianiInsieme($s);
    $ascensore = (int) $s->gestioni['Ascensore']['g']->id;

    $props = spocPagina($this, $s);
    expect(spdpCandidato($props, 'Ascensore A')['insieme'])->toBe([$b['piano']])->and(spdpCandidato($props, 'Ascensore B')['insieme'])->toBe([$a['piano']]);

    // Uno tolto al passo 5: restano tutti e due, e la fattura con loro.
    spocClic($this, $s, [$ascensore], [$a['piano']])->assertSessionHasNoErrors();
    expect(spdpDove($a['piano']))->toBe((int) $s->e->id)->and(spdpDove($b['piano']))->toBe((int) $s->e->id)
        ->and((int) DB::table('fatture_passive')->where('id', $a['fattura'])->value('esercizio_id'))->toBe((int) $s->e->id);
});

it('una fattura in due piani, tutti e due scelti: passano insieme alla fattura', function () {
    $s = spocScenario($this);
    [$a, $b] = spdpDuePianiInsieme($s);

    spocClic($this, $s, [(int) $s->gestioni['Ascensore']['g']->id])->assertSessionHasNoErrors();

    $nuovo = (int) spocNuovo($s)->id;
    expect(spdpDove($a['piano']))->toBe($nuovo)->and(spdpDove($b['piano']))->toBe($nuovo)
        ->and((int) DB::table('fatture_passive')->where('id', $a['fattura'])->value('esercizio_id'))->toBe($nuovo)
        ->and(spocDove([$a['scrittura']]))->toBe([$a['scrittura'] => $nuovo]);
});

it('un piano legato a un piano che non può passare resta: lo dice la sua frase', function () {
    $s = spocScenario($this);
    [$a, $b] = spdpDuePianiInsieme($s);
    // Il piano B ha una rata nel 2026: non è candidato.
    DB::table('rate')->where('piano_rate_id', $b['piano'])->orderBy('numero_rata')->limit(1)->update(['data_scadenza' => '2026-11-30']);

    $props = spocPagina($this, $s);
    expect(spdpCandidato($props, 'Ascensore A')['prima'])->toBe('piano_che_resta')
        ->and($props['spostamento']['motivi_dei_piani']['piano_che_resta'])->toBe('è legato a un piano rate che resta nel 2026');

    spocClic($this, $s, [(int) $s->gestioni['Ascensore']['g']->id])->assertSessionHasNoErrors();
    expect(spdpDove($a['piano']))->toBe((int) $s->e->id);
});

// --- Tolto al passo 5, il registro, il riepilogo ---------------------------------------------------------------------------------------------

it('tolto al passo 5: il piano e la sua emissione restano; il riepilogo dice «l\'hai lasciato nel 2026 al passo 5»', function () {
    $s = spdpPiano(spocScenario($this));
    $emissione = spdpEmissione($s, 'Rate 2027', 1, '2027-01-10');
    $presi = spdpCattura();

    spocClic($this, $s, [], [])->assertSessionHasNoErrors();

    expect(spdpDove((int) $s->piano('Rate 2027')->id))->toBe((int) $s->e->id)
        ->and(spocDove([$emissione]))->toBe([$emissione => (int) $s->e->id]);
    $piani = $presi['dati']['riepilogo']['piani'];
    expect($piani['passati'])->toBe([])
        ->and($piani['rimasti'])->toHaveCount(1)
        ->and($piani['rimasti'][0]['nome'])->toBe('Rate 2027')->and($piani['rimasti'][0]['motivo'])->toBe('l\'hai lasciato nel 2026 al passo 5');
    // Il registro non dice nessun piano passato.
    $riga = DB::table('registro_modifiche')->where('riepilogo', 'like', '%aperto%')->sole();
    expect($riga->riepilogo)->toBe('Esercizio 2027 aperto; Esercizio 2026 terminato');
});

it('senza il campo dei piani non passa nessuno: nel dubbio il piano resta dov\'è', function () {
    $s = spdpPiano(spocScenario($this));

    spocClic($this, $s, [], false)->assertSessionHasNoErrors();

    expect(spdpDove((int) $s->piano('Rate 2027')->id))->toBe((int) $s->e->id);
});

it('il riepilogo dell\'apertura dice i piani passati, con le rate e il totale, e le rate da incassare non li contano', function () {
    $s = spdpPiano(spocScenario($this));
    spdpEmissione($s, 'Rate 2027', 1, '2027-01-10');
    $presi = spdpCattura();

    spocClic($this, $s)->assertSessionHasNoErrors();

    $r = $presi['dati']['riepilogo'];
    expect($r['piani']['passati'])->toBe([['nome' => 'Rate 2027', 'rate' => 3, 'dal' => '31/01/2027', 'al' => '31/03/2027', 'totale_cents' => 123000]])
        ->and($r['piani']['rimasti'])->toBe([])
        ->and($r['rate']['numero'])->toBe(0)->and($r['rate']['totale_cents'])->toBe(0);
});

it('il registro: una riga sola, «…; 1 registrazione passata nel 2027; 1 piano rate passato nel 2027», con gli id dei piani nel lotto', function () {
    $s = spdpPiano(spocScenario($this));
    $emissione = spdpEmissione($s, 'Rate 2027', 1, '2027-01-10');
    $piano = (int) $s->piano('Rate 2027')->id;

    spocClic($this, $s)->assertSessionHasNoErrors();

    $riga = DB::table('registro_modifiche')->where('riepilogo', 'like', '%aperto%')->sole();
    $lotto = json_decode((string) $riga->lotto, true);
    expect($riga->riepilogo)->toBe('Esercizio 2027 aperto; Esercizio 2026 terminato; 1 registrazione passata nel 2027; 1 piano rate passato nel 2027')
        ->and($lotto['spostamento']['id']['piani_rate'])->toBe([$piano])
        ->and($lotto['spostamento']['id']['scritture_contabili'])->toBe([$emissione])
        ->and($lotto['spostamento']['totali']['piani_rate'])->toBe(1)
        ->and($lotto['spostamento']['conteggi'])->toBe(['emissione' => 1]);
});

it('con due piani il registro dice «2 piani rate passati nel 2027»', function () {
    $s = spdpDuePiani(spocScenario($this));

    spocClic($this, $s)->assertSessionHasNoErrors();

    $riga = DB::table('registro_modifiche')->where('riepilogo', 'like', '%aperto%')->sole();
    expect($riga->riepilogo)->toBe('Esercizio 2027 aperto; Esercizio 2026 terminato; 2 piani rate passati nel 2027')
        ->and(json_decode((string) $riga->lotto, true)['spostamento']['totali']['piani_rate'])->toBe(2);
});

// --- Il clic ripetuto, l'interruzione, l'eliminazione ----------------------------------------------------------------------------------------

it('il doppio clic e il servizio chiamato due volte non trovano niente da spostare', function () {
    $s = spdpPiano(spocScenario($this));
    $piano = (int) $s->piano('Rate 2027')->id;

    spocClic($this, $s)->assertSessionHasNoErrors();
    $righe = DB::table('registro_modifiche')->count();
    spocClic($this, $s)->assertRedirect(route('admin.gestionale.esercizi.index', $s->c));
    expect(DB::table('registro_modifiche')->count())->toBe($righe);

    $servizio = app(PianiDelNuovoPeriodo::class);
    $uscente = $s->e->fresh();
    $nuovo = spocNuovo($s);
    $decisione = $servizio->decidi($s->c, $uscente, $nuovo, null);
    $esito = $servizio->sposta($s->c, $uscente, $nuovo, $decisione);

    expect($decisione['passano'])->toBe([])
        ->and($esito['id']['piani_rate'] ?? [])->toBe([])
        ->and(spdpDove($piano))->toBe((int) $nuovo->id);
});

it('l\'interruzione: se il riepilogo non si scrive, il piano e la sua emissione tornano nel 2026', function () {
    $s = spdpPiano(spocScenario($this));
    $emissione = spdpEmissione($s, 'Rate 2027', 1, '2027-01-10');
    \App\Models\Documento::created(fn () => throw new \RuntimeException('La riga del documento non si scrive'));

    spocClic($this, $s)->assertSessionHasErrors(['apertura']);

    expect(spdpDove((int) $s->piano('Rate 2027')->id))->toBe((int) $s->e->id)
        ->and(spocDove([$emissione]))->toBe([$emissione => (int) $s->e->id])
        ->and(Esercizio::where('condominio_id', $s->c->id)->count())->toBe(1);
});

it('il nuovo esercizio non si elimina finché ha il piano', function () {
    $s = spdpPiano(spocScenario($this));
    spocClic($this, $s)->assertSessionHasNoErrors();
    $nuovo = spocNuovo($s);

    DB::table('esercizi')->where('id', $nuovo->id)->update(['stato' => Esercizio::TERMINATO]);
    $this->actingAs($s->admin)->delete(route('admin.gestionale.esercizi.destroy', [$s->c, $nuovo]));

    expect(Esercizio::whereKey($nuovo->id)->exists())->toBeTrue()
        ->and(spdpDove((int) $s->piano('Rate 2027')->id))->toBe((int) $nuovo->id);
});

it('un piano scelto che non è dell\'esercizio dà l\'errore «piani» e non cambia niente; uno che non passa più resta, senza errore', function () {
    $s = spdpPiano(spocScenario($this));
    $altro = Beta51Scenario::nuovo($this)->gestione('Ordinaria')->tabella('Proprietà', ['1' => 1000])->titolare('1', 'bianchi');
    $altro->pianoOrdinario('Piano di un altro condominio', 'Ordinaria', 2, '2027-01-31');
    $estraneo = (int) $altro->piano('Piano di un altro condominio')->id;
    // La pagina del primo condominio: il suo uscente, mai il piano di un altro.
    $this->travelTo('2027-02-20 10:00:00');
    $righe = DB::table('registro_modifiche')->count();

    spocClic($this, $s, [], [$estraneo])->assertSessionHasErrors(['piani' => 'Un piano scelto non è fra quelli dell\'esercizio: ricarica la pagina e scegli di nuovo.']);

    expect(Esercizio::where('condominio_id', $s->c->id)->count())->toBe(1)
        ->and(DB::table('registro_modifiche')->count())->toBe($righe)
        ->and(spdpDove((int) $s->piano('Rate 2027')->id))->toBe((int) $s->e->id);
    // Un piano dell'uscente che non è un candidato (una rata nel 2026) è un piano dell'esercizio: resta, senza errore.
    spdpPiano($s, 'Rate a cavallo', 2, '2026-12-20');
    spocClic($this, $s, [], [(int) $s->piano('Rate a cavallo')->id, (int) $s->piano('Rate 2027')->id])->assertSessionHasNoErrors();
    expect(spdpDove((int) $s->piano('Rate a cavallo')->id))->toBe((int) $s->e->id)
        ->and(spdpDove((int) $s->piano('Rate 2027')->id))->toBe((int) spocNuovo($s)->id);
});

it('la richiesta accetta una lista di numeri interi e rifiuta il resto', function () {
    $s = spdpPiano(spocScenario($this));

    spocClic($this, $s, [], ['uno'])->assertSessionHasErrors(['piani.0']);
    expect(Esercizio::where('condominio_id', $s->c->id)->count())->toBe(1);
});

// --- La prova generale e il motore -----------------------------------------------------------------------------------------------------------

it('nessun membro della catena di un piano spostato resta nel vecchio', function () {
    $s = spocScenario($this);
    spdpPiano($s);
    spdpEmissione($s, 'Rate 2027', 1, '2027-01-10');
    spdpEmissione($s, 'Rate 2027', 2, '2027-02-10');
    $a = spdpAscensore($s);
    spocViaBianchi($s);

    spocClic($this, $s, [(int) $s->gestioni['Ascensore']['g']->id])->assertSessionHasNoErrors();

    $vecchio = (int) $s->e->id;
    $nuovo = (int) spocNuovo($s)->id;
    foreach (['Rate 2027', 'Ascensore 2027'] as $nome) {
        expect(spdpDove((int) $s->piano($nome)->id))->toBe($nuovo);
    }
    $delleEmissioni = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $s->piano('Rate 2027')->id)
        ->whereNotNull('rate_quote.scrittura_contabile_id')->distinct()->pluck('rate_quote.scrittura_contabile_id')->all();
    expect($delleEmissioni)->toHaveCount(2)
        ->and(DB::table('scritture_contabili')->whereIn('id', [...$delleEmissioni, $a['scrittura']])->where('esercizio_id', '!=', $nuovo)->count())->toBe(0)
        ->and((int) DB::table('fatture_passive')->where('id', $a['fattura'])->value('esercizio_id'))->toBe($nuovo);
    // Mai una fattura e la sua competenza in due esercizi, né una scrittura con il suo padre altrove.
    $storte = DB::table('fattura_scrittura as fs')->join('fatture_passive as f', 'f.id', '=', 'fs.fattura_passiva_id')->join('scritture_contabili as sc', 'sc.id', '=', 'fs.scrittura_contabile_id')
        ->where('fs.tipo', 'competenza')->whereColumn('f.esercizio_id', '<>', 'sc.esercizio_id')->count();
    expect($storte)->toBe(0)->and($vecchio)->not->toBe($nuovo);
});

it('«come se fosse in»: dentro la funzione il piano è dell\'esercizio dato, fuori torna il suo, anche se la funzione lancia', function () {
    $s = spdpPiano(spocScenario($this));
    $piano = $s->piano('Rate 2027');
    $competenza = app(CompetenzaDelPiano::class);
    $nuovo = new Esercizio(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => Esercizio::IN_CORSO]);

    $dentro = CompetenzaDelPiano::comeSeFosseIn($piano, $nuovo, fn () => $competenza->esercizioDelPiano($piano)?->nome);
    expect($dentro)->toBe('Esercizio 2027')->and($competenza->esercizioDelPiano($piano)->id)->toBe((int) $s->e->id);

    expect(fn () => CompetenzaDelPiano::comeSeFosseIn($piano, $nuovo, fn () => throw new \RuntimeException('no')))->toThrow(\RuntimeException::class);
    expect($competenza->esercizioDelPiano($piano)->id)->toBe((int) $s->e->id);

    // Un altro piano non cambia, e un esercizio non salvato dà un'identità nulla.
    $altro = spdpPiano($s, 'Altre rate 2027', 2, '2027-05-31')->piano('Altre rate 2027');
    $id = CompetenzaDelPiano::comeSeFosseIn($piano, $nuovo, fn () => [$competenza->esercizioDelPiano($piano)->id, $competenza->esercizioDelPiano($altro)->id]);
    expect($id)->toBe([null, (int) $s->e->id]);
});

it('il ricalcolo in prova di un piano che non cambia: quote uguali, nessuna frase', function () {
    $s = spdpPiano(spocScenario($this));
    $nuovo = new Esercizio(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => Esercizio::IN_CORSO]);

    expect(app(PianiDelNuovoPeriodo::class)->ricalcolo($s->piano('Rate 2027'), $s->e->fresh(), $nuovo))->toBe(['uguali' => true, 'frase' => null]);
});

it('un ricalcolo che non riesce tiene il piano nel vecchio: «il ricalcolo in prova non riesce»', function () {
    $s = spocScenario($this);
    $a = spdpAscensore($s);
    // Senza fatture il motore dello straordinario si ferma.
    DB::table('piano_rate_fatture')->where('piano_rate_id', $a['piano'])->delete();
    $nuovo = new Esercizio(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => Esercizio::IN_CORSO]);

    $esito = app(PianiDelNuovoPeriodo::class)->ricalcolo($s->piano('Ascensore 2027'), $s->e->fresh(), $nuovo);

    expect($esito)->toBe(['uguali' => false, 'frase' => 'il ricalcolo in prova non riesce']);
});

it('la frase delle quote nomina le tre persone con la differenza più grande e dice «e altre»', function () {
    $s = spocScenario($this);
    $s->unitaSeManca('6');
    foreach (['6' => 'neri', '7' => 'gialli', '8' => 'bruni'] as $u => $chi) {
        $s->tabella('Proprietà ' . $u, [$u => 100])->titolare($u, $chi);
    }
    $frase = app(PianiDelNuovoPeriodo::class)->frase([
        'rossi' => [100, 0], 'verdi' => [300, 0], 'neri' => [200, 0], 'gialli' => [50, 0], 'bruni' => [10, 0],
    ]);

    expect($frase)->toBe('Verdi da € 3,00 a € 0,00, Neri da € 2,00 a € 0,00, Rossi da € 1,00 a € 0,00 e altre 2');
});


// --- Tetto, voci senza righe, «Parti vuoto», voci tecniche -----------------------------------------------------------------------------------

/** Il 2027 già creato, con la gestione ordinaria agganciata. */
function spdpNuovoCreato(Beta51Scenario $s): Esercizio
{
    $nuovo = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2027', 'descrizione' => 'Anno 2027',
        'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => Esercizio::BLOCCATO]);
    $nuovo->gestioni()->attach((int) $s->gestioni['Ordinaria']['g']->id, ['attiva' => true]);

    return $nuovo;
}

it('il tetto: il 2027 ha già «Preventivo 2027» sulle Pulizie (€ 1.230,00): «Rate 2027» spostato chiederebbe € 2.460,00 su una voce da € 1.230,00, e resta', function () {
    $s = spocScenario($this);
    $nuovo = spdpNuovoCreato($s);
    spdpPiano($s, 'Preventivo 2027', 12, '2027-01-31');
    DB::table('piani_rate')->where('nome', 'Preventivo 2027')->update(['esercizio_id' => $nuovo->id]);
    spdpPiano($s);

    $props = spocPagina($this, $s);
    $p = spdpCandidato($props, 'Rate 2027');
    expect($p['prima'])->toBe('tetto')
        ->and($p['frase_prima'])->toBe('la voce «Pulizie» è già chiesta nel 2027 dal piano «Preventivo 2027»')
        ->and(spdpRighe($props, 'piani_del_nuovo'))->toContain('«Rate 2027»: la voce «Pulizie» è già chiesta nel 2027 dal piano «Preventivo 2027»')
        ->and($props['spostamento']['motivi_dei_piani'])->toHaveKeys(['tetto', 'voci_tecniche', 'senza_voci', 'preventivo_vuoto']);

    spocClic($this, $s)->assertSessionHasNoErrors();
    expect(spdpDove((int) $s->piano('Rate 2027')->id))->toBe((int) $s->e->id);
});

it('senza il piano già nel 2027 le Pulizie non sforano: «Rate 2027» passa', function () {
    $s = spdpPiano(spocScenario($this));

    expect(spdpCandidato(spocPagina($this, $s), 'Rate 2027')['prima'])->toBeNull();
    spocClic($this, $s)->assertSessionHasNoErrors();
    expect(spdpDove((int) $s->piano('Rate 2027')->id))->toBe((int) spocNuovo($s)->id);
});

it('un piano senza le voci scritte nella stessa gestione: «Rate 2027» resta, perché le quote di «Rate 2026» cambierebbero (€ 500,00 prima, € 1.730,00 dopo)', function () {
    $s = spocScenario($this);
    $s->voce('Ordinaria', 'Giardino', 50000, ['Proprietà' => 100]);
    spdpPiano($s);
    DB::table('piano_rate_capitoli')->where('piano_rate_id', $s->piano('Rate 2027')->id)->where('conto_id', $s->voci['Giardino']['conto']->id)->delete();
    $s->pianoOrdinario('Rate 2026', 'Ordinaria', 2, '2026-11-30')->genera('Rate 2026');

    $props = spocPagina($this, $s);
    $p = spdpCandidato($props, 'Rate 2027');
    expect($p['prima'])->toBe('senza_voci')
        ->and($p['frase_prima'])->toBe('nella sua gestione il piano «Rate 2026» non ha le voci scritte: spostando questo, le quote di «Rate 2026» cambierebbero. Ricalcola «Rate 2026» prima di aprire');

    spocClic($this, $s)->assertSessionHasNoErrors();
    expect(spdpDove((int) $s->piano('Rate 2027')->id))->toBe((int) $s->e->id);
});

it('«Parti vuoto»: «Rate 2027» con la riga delle Pulizie senza cifra resta; con «Parti dagli importi» passa e legge ancora € 1.230,00', function (string $scelta) {
    $s = spdpPiano(spocScenario($this));
    $piano = $s->piano('Rate 2027');
    DB::table('piano_rate_capitoli')->where('piano_rate_id', $piano->id)->update(['importo' => null]);

    $props = spocPagina($this, $s);
    expect(spdpCandidato($props, 'Rate 2027')['vuoto_lo_azzera'])->toBeTrue()
        ->and($props['spostamento']['motivi_dei_piani']['preventivo_vuoto'])->toBe('con «Parti vuoto» le sue voci ripartirebbero da € 0,00: scegli «Parti dagli importi» al passo 4 per portarlo');

    spocClic($this, $s, [], null, $scelta)->assertSessionHasNoErrors();

    if ($scelta === 'vuoto') {
        expect(spdpDove((int) $piano->id))->toBe((int) $s->e->id);
    } else {
        expect(spdpDove((int) $piano->id))->toBe((int) spocNuovo($s)->id);
        $dopo = \App\Models\Gestionale\PianoRate::find($piano->id);
        \App\Services\Gestionale\ImportoDellaVoce::sulPiano($dopo);
        expect((int) $dopo->capitoli->firstWhere('id', $s->voci['Pulizie']['conto']->id)->importo)->toBe(123000);
    }
})->with(['vuoto', 'importi']);

it('le voci tecniche: un piano su una voce tecnica con rate gennaio e febbraio 2027 resta nel 2026', function () {
    $s = spocScenario($this);
    $s->voce('Ordinaria', 'Ripianamento del deficit', 20000, ['Proprietà' => 100]);
    DB::table('conti')->where('id', $s->voci['Ripianamento del deficit']['conto']->id)->update(['is_tecnico' => true]);
    spdpPiano($s, 'Rate 2027', 2, '2027-01-31');

    $props = spocPagina($this, $s);
    expect(spdpCandidato($props, 'Rate 2027')['prima'])->toBe('voci_tecniche')
        ->and(spdpRighe($props, 'piani_del_nuovo'))->toContain('«Rate 2027»: chiede voci tecniche del 2026 (spese fuori preventivo, ripianamento del deficit): restano nel loro anno');

    spocClic($this, $s)->assertSessionHasNoErrors();
    expect(spdpDove((int) $s->piano('Rate 2027')->id))->toBe((int) $s->e->id);
});

it('una fattura senza la sua registrazione di competenza, del 10/11/2026, in un piano con le rate nel 2027: il piano resta (date miste)', function () {
    $s = spocScenario($this);
    $a = spdpAscensore($s);
    DB::table('fattura_scrittura')->where('fattura_passiva_id', $a['fattura'])->delete();
    DB::table('fatture_passive')->where('id', $a['fattura'])->update(['data_documento' => '2026-11-10']);

    $props = spocPagina($this, $s);
    expect(spdpCandidato($props, 'Ascensore 2027')['catena']['dal'])->toBe('2026-11-10');

    spocClic($this, $s, [(int) $s->gestioni['Ascensore']['g']->id])->assertSessionHasNoErrors();
    expect(spdpDove($a['piano']))->toBe((int) $s->e->id)
        ->and((int) DB::table('fatture_passive')->where('id', $a['fattura'])->value('esercizio_id'))->toBe((int) $s->e->id);
});

it('una fattura senza competenza scritta in un altro esercizio tiene il piano nel vecchio', function () {
    $s = spocScenario($this);
    $a = spdpAscensore($s);
    DB::table('fattura_scrittura')->where('fattura_passiva_id', $a['fattura'])->delete();
    $altro = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => Esercizio::TERMINATO]);
    DB::table('fatture_passive')->where('id', $a['fattura'])->update(['esercizio_id' => $altro->id]);

    expect(spdpCandidato(spocPagina($this, $s), 'Ascensore 2027')['prima'])->toBe('altro_esercizio');
});

it('il ricalcolo in prova si fa una volta per piano nella richiesta: la seconda lettura non interroga il database', function () {
    $s = spdpPiano(spocScenario($this));
    $piano = $s->piano('Rate 2027');
    $nuovo = new Esercizio(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => Esercizio::IN_CORSO]);
    $servizio = app(PianiDelNuovoPeriodo::class);

    expect($servizio)->toBe(app(PianiDelNuovoPeriodo::class));
    $servizio->ricalcolo($piano, $s->e->fresh(), $nuovo);
    DB::enableQueryLog();
    $servizio->ricalcolo($piano, $s->e->fresh(), $nuovo);
    $dopo = count(DB::getQueryLog());
    DB::disableQueryLog();

    // La sola lettura dell'esercizio fresco, non le quote.
    expect($dopo)->toBeLessThanOrEqual(1);
});

it('una persona senza nome si dice «un condòmino senza nome», mai con il suo numero', function () {
    $s = spocScenario($this);
    $s->passaggio('vendita', '5', 'verdi', 'bianchi', '2026-07-01');
    spdpPiano($s);
    DB::table('anagrafiche')->whereIn('id', [$s->persona('verdi')->id, $s->persona('bianchi')->id])->update(['nome' => '']);

    $frase = spdpCandidato(spocPagina($this, $s), 'Rate 2027')['ricalcolo']['frase'];
    expect($frase)->toContain('Un condòmino senza nome')->not->toContain('Persona ');
});

it('il riepilogo scrive la prima lettera del perché in maiuscolo anche se è accentata: «È legato all\'apertura di una cassa»', function () {
    $s = spdpPiano(spocScenario($this));
    $altro = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => Esercizio::TERMINATO]);
    $emissione = spdpEmissione($s, 'Rate 2027', 1, '2027-01-10');
    $padre = spocScrittura($s, (int) $s->e->id, '2027-01-08', 1000, 'apertura');
    DB::table('scritture_contabili')->where('id', $emissione)->update(['scrittura_padre_id' => $padre]);
    $presi = spdpCattura();

    spocClic($this, $s)->assertSessionHasNoErrors();

    expect($presi['dati']['riepilogo']['piani']['rimasti'][0]['motivo'])->toBe('è legato all\'apertura di una cassa')
        ->and(\Illuminate\Support\Facades\View::make('pdf.gestionale.riepilogo_apertura', $presi['dati'])->render())->toContain('È legato all&#039;apertura di una cassa');
});


// --- La pagina e il clic dicono lo stesso ---------------------------------------------------------------------------------------------------

/** La cifra che un piano chiede sulle Pulizie, scritta nella sua riga. */
function spdpRiga(Beta51Scenario $s, string $piano, int $importo): void
{
    DB::table('piano_rate_capitoli')->where('piano_rate_id', $s->piano($piano)->id)->update(['importo' => $importo]);
}

it('il tetto nella pagina conta solo i piani che passano: X e Y chiedono € 400,00, Preventivo 2027 € 600,00 su € 1.230,00; Y ha l\'emissione del 15/12/2026, resta, e X passa', function (string $primaRataDiY) {
    $s = spocScenario($this);
    $nuovo = spdpNuovoCreato($s);
    spdpPiano($s, 'Preventivo 2027', 12, '2027-01-31');
    DB::table('piani_rate')->where('nome', 'Preventivo 2027')->update(['esercizio_id' => $nuovo->id]);
    spdpRiga($s, 'Preventivo 2027', 60000);
    spdpPiano($s, 'X', 3, '2027-03-31');
    spdpPiano($s, 'Y', 3, $primaRataDiY);
    spdpRiga($s, 'X', 40000);
    spdpRiga($s, 'Y', 40000);
    if ($primaRataDiY === '2027-01-31') {
        spdpEmissione($s, 'Y', 1, '2026-12-15');
    }

    $props = spocPagina($this, $s);
    expect(spdpCandidato($props, 'X')['prima'])->toBeNull();

    spocClic($this, $s)->assertSessionHasNoErrors();
    expect(spdpDove((int) $s->piano('X')->id))->toBe((int) $nuovo->id)
        ->and(spdpDove((int) $s->piano('Y')->id))->toBe((int) $s->e->id);
})->with(['2027-01-31', '2027-12-31']);

it('«Manutenzione» € 1.000,00 divisa fra due sottovoci: con «Parti vuoto» la divisione cambierebbe, il piano resta; con «Parti dagli importi» passa', function (string $scelta) {
    $s = spocScenario($this);
    $s->voce('Ordinaria', 'Manutenzione', 100000, ['Proprietà' => 100]);
    $s->voce('Ordinaria', 'Ascensorino', 60000, ['Proprietà' => 100]);
    $s->voce('Ordinaria', 'Cancello', 40000, ['Proprietà' => 100]);
    DB::table('conti')->whereIn('id', [$s->voci['Ascensorino']['conto']->id, $s->voci['Cancello']['conto']->id])->update(['parent_id' => $s->voci['Manutenzione']['conto']->id]);
    spdpPiano($s);
    DB::table('piano_rate_capitoli')->where('piano_rate_id', $s->piano('Rate 2027')->id)->where('conto_id', '!=', $s->voci['Manutenzione']['conto']->id)->delete();

    expect(spdpCandidato(spocPagina($this, $s), 'Rate 2027')['vuoto_lo_azzera'])->toBeTrue();

    spocClic($this, $s, [], null, $scelta)->assertSessionHasNoErrors();
    expect(spdpDove((int) $s->piano('Rate 2027')->id))->toBe($scelta === 'vuoto' ? (int) $s->e->id : (int) spocNuovo($s)->id);
})->with(['vuoto', 'importi']);

it('un piano con l\'esercizio nullo, senza le voci scritte, è visto: «Rate 2027» resta', function () {
    $s = spocScenario($this);
    $s->voce('Ordinaria', 'Giardino', 50000, ['Proprietà' => 100]);
    spdpPiano($s);
    DB::table('piano_rate_capitoli')->where('piano_rate_id', $s->piano('Rate 2027')->id)->where('conto_id', $s->voci['Giardino']['conto']->id)->delete();
    $s->pianoOrdinario('Rate 2026', 'Ordinaria', 2, '2026-11-30')->genera('Rate 2026');
    DB::table('piani_rate')->where('nome', 'Rate 2026')->update(['esercizio_id' => null, 'created_at' => '2026-03-01 10:00:00']);

    expect(spdpCandidato(spocPagina($this, $s), 'Rate 2027')['prima'])->toBe('senza_voci');

    spocClic($this, $s)->assertSessionHasNoErrors();
    expect(spdpDove((int) $s->piano('Rate 2027')->id))->toBe((int) $s->e->id);
});

it('il clic ricalcola da capo: ciò che la pagina ha letto prima non vale se i dati cambiano', function () {
    $s = spdpPiano(spocScenario($this));

    expect(spdpCandidato(spocPagina($this, $s), 'Rate 2027')['ricalcolo']['uguali'])->toBeTrue();
    // Dopo la pagina arriva un già versato del 2026 che nel 2027 non vale: le quote cambiano.
    DB::table('contributi_versati')->insert(['condominio_id' => $s->c->id, 'target_type' => \App\Models\Gestionale\Conto::class, 'target_id' => $s->voci['Pulizie']['conto']->id,
        'immobile_id' => $s->unita['4']->id, 'anagrafica_id' => $s->persona('rossi')->id, 'esercizio_id' => $s->e->id, 'importo_cents' => 20000, 'natura' => 'avanzo',
        'origine' => 'migrazione', 'created_at' => now(), 'updated_at' => now()]);

    spocClic($this, $s)->assertSessionHasNoErrors();
    expect(spdpDove((int) $s->piano('Rate 2027')->id))->toBe((int) $s->e->id);
});

it('la frase del tetto nomina i piani con la grammatica giusta: «dal piano «A»», «dai piani «A» e «B»»', function () {
    $s = spocScenario($this);
    $nuovo = spdpNuovoCreato($s);
    spdpPiano($s, 'Preventivo A', 12, '2027-01-31');
    DB::table('piani_rate')->where('nome', 'Preventivo A')->update(['esercizio_id' => $nuovo->id]);
    spdpRiga($s, 'Preventivo A', 100000);
    spdpPiano($s);

    expect(spdpCandidato(spocPagina($this, $s), 'Rate 2027')['frase_prima'])->toBe('la voce «Pulizie» è già chiesta nel 2027 dal piano «Preventivo A»');

    spdpRiga($s, 'Preventivo A', 60000);
    spdpPiano($s, 'Preventivo B', 12, '2027-01-31');
    DB::table('piani_rate')->where('nome', 'Preventivo B')->update(['esercizio_id' => $nuovo->id]);
    spdpRiga($s, 'Preventivo B', 60000);

    expect(spdpCandidato(spocPagina($this, $s), 'Rate 2027')['frase_prima'])->toBe('la voce «Pulizie» è già chiesta nel 2027 dai piani «Preventivo A» e «Preventivo B»');
});

it('un piano che resta per «insieme» non conta nel tetto degli altri: C passa, A resta per le date, B per il legame', function () {
    $s = spocScenario($this);
    $nuovo = spdpNuovoCreato($s);
    spdpPiano($s, 'Preventivo 2027', 12, '2027-01-31');
    DB::table('piani_rate')->where('nome', 'Preventivo 2027')->update(['esercizio_id' => $nuovo->id]);
    spdpRiga($s, 'Preventivo 2027', 60000);
    // C viene prima di A e di B.
    foreach (['Rate C', 'Rate A', 'Rate B'] as $nome) {
        spdpPiano($s, $nome, 3, '2027-03-31');
        spdpRiga($s, $nome, 40000);
    }
    spdpEmissione($s, 'Rate A', 1, '2026-12-15');
    $a = spdpAscensore($s);
    foreach (['Rate A', 'Rate B'] as $nome) {
        DB::table('piano_rate_fatture')->insert(['piano_rate_id' => $s->piano($nome)->id, 'fattura_passiva_id' => $a['fattura'], 'importo_collegato' => 100, 'created_at' => now(), 'updated_at' => now()]);
    }
    $ascensore = (int) $s->gestioni['Ascensore']['g']->id;

    $props = spocPagina($this, $s);
    expect(spdpCandidato($props, 'Rate B')['insieme'])->toContain((int) $s->piano('Rate A')->id);

    spocClic($this, $s, [$ascensore])->assertSessionHasNoErrors();
    expect(spdpDove((int) $s->piano('Rate C')->id))->toBe((int) $nuovo->id)
        ->and(spdpDove((int) $s->piano('Rate A')->id))->toBe((int) $s->e->id)
        ->and(spdpDove((int) $s->piano('Rate B')->id))->toBe((int) $s->e->id);
});

// --- Il consiglio dell'annullamento ----------------------------------------------------------------------------------------------------------

/**
 * Un piano con le tre rate emesse il 15/12/2026, senza incassi. La data che le rate portano dalla generazione è del 2027: conta quella della registrazione
 * dell'emissione, non quella della generazione.
 */
function spdpTreEmesse(Beta51Scenario $s): Beta51Scenario
{
    spdpPiano($s);
    foreach ([1, 2, 3] as $n) {
        spdpEmissione($s, 'Rate 2027', $n, '2026-12-15');
    }
    DB::table('rate')->where('piano_rate_id', $s->piano('Rate 2027')->id)->update(['data_emissione' => '2027-01-20']);

    return $s;
}

const SPDP_CONSIGLIO = 'la prima il 15/12/2026. Se le rate non sono incassate, annullane l\'emissione prima di aprire: allora passa nel 2027, e le riemetti lì';

it('le tre rate emesse il 15/12/2026 e nessun incasso: il piano resta, ma si può annullare l\'emissione, e la frase lo dice nel controllo e nel motivo', function () {
    $s = spdpTreEmesse(spocScenario($this));

    $props = spocPagina($this, $s);
    expect(spdpCandidato($props, 'Rate 2027')['annullabile'])->toBeTrue()
        ->and(spdpRighe($props, 'piani_del_nuovo'))->toContain(SPDP_CONSIGLIO);

    spocClic($this, $s)->assertSessionHasNoErrors();
    expect(spdpDove((int) $s->piano('Rate 2027')->id))->toBe((int) $s->e->id);
});

it('con un incasso sulle rate il piano non è annullabile e la frase non c\'è', function () {
    $s = spdpTreEmesse(spocScenario($this));
    DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $s->piano('Rate 2027')->id)->limit(1)
        ->update(['rate_quote.importo_pagato' => 1000]);
    expect(DB::table('rate_quote')->where('importo_pagato', 1000)->count())->toBeGreaterThan(0);

    $props = spocPagina($this, $s);
    expect(spdpCandidato($props, 'Rate 2027')['annullabile'])->toBeFalse()
        ->and(spdpRighe($props, 'piani_del_nuovo'))->toContain('la prima il 15/12/2026')->not->toContain('annullane');
});

it('con una fattura del piano datata prima del 2027 il piano non è annullabile', function () {
    $s = spdpTreEmesse(spocScenario($this));
    $a = spdpAscensore($s);
    DB::table('fatture_passive')->where('id', $a['fattura'])->update(['data_documento' => '2026-11-10']);
    DB::table('piano_rate_fatture')->insert(['piano_rate_id' => $s->piano('Rate 2027')->id, 'fattura_passiva_id' => $a['fattura'], 'importo_collegato' => 100, 'created_at' => now(), 'updated_at' => now()]);

    expect(spdpCandidato(spocPagina($this, $s), 'Rate 2027')['annullabile'])->toBeFalse();
});
