<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 1246 — nell'estratto conto la riga «Dagli anni prima» diceva il saldo dell'unità senza persona a chiunque avesse una riga su quell'unità: chi compra
 * a febbraio leggeva «Saldo riportato sull'unità Int. 1: € 300,00», che la regola del piano (decisione 674) lascia a chi vende. Ora la legge solo chi quel
 * saldo ce l'ha: nelle quote del piano che l'ha preso, o con la regola del piano se nessun piano l'ha preso.
 *
 * Lo scenario: l'Interno 1 di Ugo, venduto a Elsa dal 01/02/2026; il saldo dell'unità del 2026 è di € 300,00. Oggi è il 15/03/2026.
 */

use App\Actions\PianoRate\GeneratePianoRateAction;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestione;
use App\Models\Immobile;
use App\Models\Saldo;
use App\Models\Tabella;
use App\Services\Gestionale\RigaRapidaDellEstrattoConto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/GestionaleTestHelpers.php';
require_once __DIR__ . '/Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

beforeEach(fn () => $this->travelTo('2026-03-15 10:00:00'));

function b6suv_persona(Condominio $c, string $nome): Anagrafica
{
    static $n = 0;
    $n++;
    $a = Anagrafica::forceCreate(['nome' => $nome, 'email' => "b6suv{$n}@test.it", 'indirizzo' => 'Via Roma 1', 'codice_fiscale' => 'BSUV' . str_pad((string) $n, 12, '0', STR_PAD_LEFT)]);
    $a->condomini()->syncWithoutDetaching([$c->id]);

    return $a;
}

function b6suv_riga(Immobile $u, Anagrafica $a, string $tipologia, ?string $dal, ?string $al = null, float $quota = 100): void
{
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $a->id, 'immobile_id' => $u->id, 'tipologia' => $tipologia, 'quota' => $quota, 'attivo' => true,
        'data_inizio' => $dal, 'data_fine' => $al, 'created_at' => now(), 'updated_at' => now()]);
}

/** Il 2026 con la sua ordinaria (€ 1.200,00 all'unità), Ugo fino al 31/01 ed Elsa dal 01/02, e il saldo dell'unità di € 300,00. */
function b6suv_scenario(): array
{
    $c = Condominio::factory()->create();
    $u = Immobile::create(['condominio_id' => $c->id, 'tipo' => 'appartamento', 'codice_immobile' => 'BSUV-1', 'nome' => 'Interno 1', 'interno' => '1']);
    $ugo = b6suv_persona($c, 'Ugo Uno');
    $elsa = b6suv_persona($c, 'Elsa Due');
    b6suv_riga($u, $ugo, 'proprietario', '2019-01-01', '2026-01-31');
    b6suv_riga($u, $elsa, 'proprietario', '2026-02-01');
    $e = Esercizio::factory()->create(['condominio_id' => $c->id, 'nome' => 'Esercizio 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'stato' => 'aperto']);
    $g = Gestione::factory()->create(['condominio_id' => $c->id, 'nome' => 'Ordinaria 2026', 'tipo' => 'ordinaria', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    legaAEsercizio($e, $g->id);
    $pc = PianoConto::create(['condominio_id' => $c->id, 'gestione_id' => $g->id, 'nome' => 'PC 2026']);
    $conto = Conto::create(['piano_conto_id' => $pc->id, 'nome' => 'Spese generali', 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => 120000]);
    $t = Tabella::create(['condominio_id' => $c->id, 'nome' => 'Proprietà', 'tipo' => 'standard', 'quota' => 'millesimi', 'attiva' => true]);
    $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $conto->id, 'tabella_id' => $t->id, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => 'proprietario', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('quote_tabella')->insert(['tabella_id' => $t->id, 'immobile_id' => $u->id, 'valore' => 1000.0, 'created_at' => now(), 'updated_at' => now()]);
    $saldo = Saldo::create(['esercizio_id' => $e->id, 'condominio_id' => $c->id, 'anagrafica_id' => null, 'immobile_id' => $u->id, 'gestione_id' => $g->id,
        'saldo_iniziale' => 30000, 'origine' => 'manuale', 'is_applicato' => false]);

    return compact('c', 'u', 'ugo', 'elsa', 'e', 'g', 'saldo');
}

/** Il piano del 2026 in 12 rate, con i saldi; `$config` è la scelta dell'amministratore sul riparto del pregresso. */
function b6suv_piano(array $s, array $config = []): PianoRate
{
    $piano = PianoRate::create([
        'gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id, 'nome' => 'Piano 2026', 'stato' => 'bozza', 'tipo' => 'ordinario',
        'numero_rate' => 12, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2026-01-05', 'metodo_distribuzione' => 'prima_rata', 'applica_saldi' => true, 'saldi_config' => $config,
    ]);
    app(GeneratePianoRateAction::class)->execute($piano, true, $config, accettaDestinatari: true, notaDestinatari: 'Vendita registrata', esercizio: $s['e']);

    return $piano;
}

function b6suv_saldi(array $s, Anagrafica $persona): array
{
    return collect(app(RigaRapidaDellEstrattoConto::class)->per($s['e'], $s['e'], $persona)['saldi'] ?? [])->map(fn (array $r) => [$r['unita'], $r['importo_cents']])->all();
}

it('senza piano: il pregresso dell\'unità venduta a febbraio lo legge Ugo, non Elsa', function () {
    $s = b6suv_scenario();

    expect(b6suv_saldi($s, $s['ugo']))->toBe([['Int. 1', 30000]])
        ->and(b6suv_saldi($s, $s['elsa']))->toBe([]);
});

it('con il piano che l\'ha chiesto a Ugo la risposta è la stessa', function () {
    $s = b6suv_scenario();
    $piano = b6suv_piano($s);

    expect((int) $s['saldo']->fresh()->piano_rate_id)->toBe((int) $piano->id)
        ->and(b6suv_saldi($s, $s['ugo']))->toBe([['Int. 1', 30000]])
        ->and(b6suv_saldi($s, $s['elsa']))->toBe([]);
});

it('se l\'amministratore nel piano l\'ha dato a Elsa, lo legge Elsa', function () {
    $s = b6suv_scenario();
    b6suv_piano($s, [['saldo_id' => $s['saldo']->id, 'ripartizioni' => [['anagrafica_id' => $s['elsa']->id, 'importo' => 30000]]]]);

    expect(b6suv_saldi($s, $s['elsa']))->toBe([['Int. 1', 30000]])
        ->and(b6suv_saldi($s, $s['ugo']))->toBe([]);
});

it('l\'inquilino non risponde dei saldi dell\'unità: nel suo estratto conto non ci sono', function () {
    $s = b6suv_scenario();
    $tina = b6suv_persona($s['c'], 'Tina Tre');
    b6suv_riga($s['u'], $tina, 'inquilino', '2025-01-01');

    expect(b6suv_saldi($s, $tina))->toBe([])
        ->and(b6suv_saldi($s, $s['ugo']))->toBe([['Int. 1', 30000]]);
});

it('due proprietari il primo giorno dell\'anno: il saldo dell\'unità lo leggono tutti e due', function () {
    $s = b6suv_scenario();
    $vera = b6suv_persona($s['c'], 'Vera Uno');
    DB::table('anagrafica_immobile')->where('anagrafica_id', $s['ugo']->id)->update(['quota' => 50]);
    b6suv_riga($s['u'], $vera, 'proprietario', '2019-01-01', '2026-01-31', 50);

    expect(b6suv_saldi($s, $s['ugo']))->toBe([['Int. 1', 30000]])
        ->and(b6suv_saldi($s, $vera))->toBe([['Int. 1', 30000]])
        ->and(b6suv_saldi($s, $s['elsa']))->toBe([]);
});

it('se la regola non trova nessuno il saldo resta visibile a chi ha l\'unità: non sparisce da tutte le pagine', function () {
    $s = b6suv_scenario();
    DB::table('anagrafica_immobile')->where('anagrafica_id', $s['ugo']->id)->delete();

    expect(b6suv_saldi($s, $s['elsa']))->toBe([['Int. 1', 30000]]);
});

/** Le righe che la persona legge, senza l'unità e in ordine: con più saldi insieme conta chi li legge, non l'ordine. */
function b6suv_importi(array $s, Anagrafica $persona): array
{
    return collect(b6suv_saldi($s, $persona))->pluck(1)->sort()->values()->all();
}

it('una rata che porta il saldo dell\'unità e quello suo insieme: la vendita registrata dopo non passa la riga a chi ha comprato', function () {
    $s = b6suv_scenario();
    $righe = fn (Anagrafica $a) => DB::table('anagrafica_immobile')->where('immobile_id', $s['u']->id)->where('anagrafica_id', $a->id);
    $righe($s['ugo'])->update(['data_fine' => null]);
    $righe($s['elsa'])->delete();
    Saldo::create(['esercizio_id' => $s['e']->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => $s['ugo']->id, 'immobile_id' => $s['u']->id, 'gestione_id' => $s['g']->id,
        'saldo_iniziale' => 5000, 'origine' => 'manuale', 'is_applicato' => false]);
    b6suv_piano($s);
    // La vendita decorre dal 01/12/2025: per la regola il saldo sarebbe di Elsa, ma il piano l'ha già chiesto a Ugo.
    $righe($s['ugo'])->update(['data_fine' => '2025-11-30']);
    b6suv_riga($s['u'], $s['elsa'], 'proprietario', '2025-12-01');

    expect(b6suv_importi($s, $s['ugo']))->toBe([5000, 30000])->and(b6suv_importi($s, $s['elsa']))->toBe([]);
});

it('dato a mano a Elsa, che ha anche un saldo suo o un secondo saldo dell\'unità: lo legge Elsa, non Ugo', function (?string $di, int $altro) {
    $s = b6suv_scenario();
    $due = Saldo::create(['esercizio_id' => $s['e']->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => $di === null ? null : $s[$di]->id, 'immobile_id' => $s['u']->id,
        'gestione_id' => $s['g']->id, 'saldo_iniziale' => $altro, 'origine' => 'manuale', 'is_applicato' => false]);
    $aElsa = fn (Saldo $x) => ['saldo_id' => $x->id, 'ripartizioni' => [['anagrafica_id' => $s['elsa']->id, 'importo' => (int) $x->saldo_iniziale]]];
    b6suv_piano($s, $di === null ? [$aElsa($s['saldo']), $aElsa($due)] : [$aElsa($s['saldo'])]);

    // La pagina scrive una riga sola per i saldi dell'unità e una per i suoi: conta il totale.
    expect(array_sum(b6suv_importi($s, $s['elsa'])))->toBe(30000 + $altro)->and(b6suv_importi($s, $s['ugo']))->toBe([]);
})->with(['un saldo suo' => ['elsa', 5000], 'un altro saldo dell\'unità' => [null, 7000]]);

it('annullata la vendita con il piano già fatto, il saldo lo legge chi torna ad avere l\'unità: non sparisce fino al ricalcolo', function () {
    $s = b6suv_scenario();
    b6suv_piano($s, [['saldo_id' => $s['saldo']->id, 'ripartizioni' => [['anagrafica_id' => $s['elsa']->id, 'importo' => 30000]]]]);
    // Ciò che fa l'annullamento: la riga di chi ha comprato se ne va, quella di chi aveva venduto si riapre; le quote del piano restano com'erano.
    DB::table('anagrafica_immobile')->where('immobile_id', $s['u']->id)->where('anagrafica_id', $s['elsa']->id)->delete();
    DB::table('anagrafica_immobile')->where('immobile_id', $s['u']->id)->where('anagrafica_id', $s['ugo']->id)->update(['data_fine' => null]);

    expect(b6suv_saldi($s, $s['ugo']))->toBe([['Int. 1', 30000]]);
});

/** Il condominio di {@see Beta51Scenario} con l'Interno 1 ancora senza titolari: lì il passaggio e il suo annullamento sono quelli veri, dalla loro rotta. */
function b6suv_conLeRotte(object $test): Beta51Scenario
{
    $s = Beta51Scenario::nuovo($test);
    $s->tabella('Proprietà', ['1' => 700, '2' => 300]);
    $s->titolare('2', 'altro')->gestione('Ordinaria 2026')->voce('Ordinaria 2026', 'Pulizie', 120000, ['Proprietà' => 100]);

    return $s;
}

/** Chi, fra i nomi dati, legge i € 300,00 dell'unità nel suo estratto conto. @return list<string> */
function b6suv_chiLegge(Beta51Scenario $s, array $nomi): array
{
    return array_values(array_filter($nomi, fn (string $chi) => collect(app(RigaRapidaDellEstrattoConto::class)->per($s->e->fresh(), $s->e->fresh(), $s->persona($chi)->fresh())['saldi'] ?? [])
        ->contains(fn (array $r) => ($r['unita'] ?? null) !== null && (int) $r['importo_cents'] === 30000)));
}

it('due proprietari: annullata la vendita della parte di Marco, il saldo lo leggono Marco e Sofia, come dopo il ricalcolo', function () {
    $s = b6suv_conLeRotte($this)->titolare('1', 'marco', 'proprietario', 60)->titolare('1', 'sofia', 'proprietario', 40);
    $s->saldo(null, '1', 'Ordinaria 2026', 30000);
    $s->pianoOrdinario('P', 'Ordinaria 2026', 12);
    $s->passaggio('vendita', '1', 'marco', 'elsa', '2025-12-01');
    $s->genera('P');
    expect(b6suv_chiLegge($s, ['marco', 'sofia', 'elsa']))->toBe(['sofia', 'elsa']);

    // Sofia ha ancora l'unità ed è nelle quote del piano: basta lei a far credere che il piano valga ancora, e Marco resta senza la riga.
    $s->annulla('1')->assertSessionHasNoErrors();
    expect(b6suv_chiLegge($s, ['marco', 'sofia', 'elsa']))->toBe(['marco', 'sofia']);

    $s->ricalcola('P');
    expect(b6suv_chiLegge($s, ['marco', 'sofia', 'elsa']))->toBe(['marco', 'sofia']);
});

it('annullata l\'estinzione dell\'usufrutto, il saldo lo legge di nuovo l\'usufruttuario e non chi è tornato nudo proprietario', function () {
    $s = b6suv_conLeRotte($this)->titolare('1', 'ugo', 'usufruttuario')->titolare('1', 'nora', 'nuda_proprietario');
    $s->saldo(null, '1', 'Ordinaria 2026', 30000);
    $s->pianoOrdinario('P', 'Ordinaria 2026', 12);
    $s->passaggio('estinzione', '1', 'ugo', null, '2025-12-01');
    $s->genera('P');
    expect(b6suv_chiLegge($s, ['ugo', 'nora']))->toBe(['nora']);

    $s->annulla('1')->assertSessionHasNoErrors();
    expect(b6suv_chiLegge($s, ['ugo', 'nora']))->toBe(['ugo']);
});

it('con le due regole del pregresso, il debito dell\'unità e il credito di Marco si compensano e la bozza passa intera a chi entra: la riga resta a Marco', function (array $debiti, array $crediti, int $credito) {
    $this->travelTo('2026-02-20 10:00:00');
    $s = b6suv_conLeRotte($this)->titolare('1', 'marco');
    $s->saldo(null, '1', 'Ordinaria 2026', 30000);
    $s->saldo('marco', '1', 'Ordinaria 2026', -$credito);
    $s->pianoOrdinario('P', 'Ordinaria 2026', 3, '2026-02-15');
    $s->piani['P']['p']->forceFill(['regole_rate' => ['v' => 1, 'pregresso' => ['debiti' => $debiti, 'crediti' => $crediti]]])->save();
    $s->piani['P']['p'] = $s->piani['P']['p']->fresh();
    $s->genera('P');
    $s->emetti('P', '2026-02-20')->assertSessionHasNoErrors();
    $s->passaggio('vendita', '1', 'marco', 'elsa', '2026-03-01');
    expect(b6suv_chiLegge($s, ['marco', 'elsa']))->toBe(['marco']);

    // Rivenduta: la bozza passa ancora intera, e lo storico del saldo che porta è sempre quello di Marco.
    $s->passaggio('vendita', '1', 'elsa', 'bruno', '2026-03-10');
    expect(b6suv_chiLegge($s, ['marco', 'elsa', 'bruno']))->toBe(['marco']);
})->with([
    'tutti e due nella rata 3' => [['modo' => 'rata', 'rata' => 3], ['modo' => 'rata', 'rata' => 3], 30000],
    'tutti e due su tutte le rate' => [['modo' => 'tutte_rate'], ['modo' => 'tutte_rate'], 30000],
    'il debito su tutte, € 100,00 di credito nella 3' => [['modo' => 'tutte_rate'], ['modo' => 'rata', 'rata' => 3], 10000],
]);

it('diviso a mano, tutto a Ugo e zero a Elsa che ha € 50,00 suoi: Elsa non legge il saldo dell\'unità', function () {
    $s = b6suv_scenario();
    Saldo::create(['esercizio_id' => $s['e']->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => $s['elsa']->id, 'immobile_id' => $s['u']->id, 'gestione_id' => $s['g']->id,
        'saldo_iniziale' => 5000, 'origine' => 'manuale', 'is_applicato' => false]);
    b6suv_piano($s, [['saldo_id' => $s['saldo']->id, 'ripartizioni' => [['anagrafica_id' => $s['ugo']->id, 'importo' => 30000], ['anagrafica_id' => $s['elsa']->id, 'importo' => 0]]]]);

    expect(b6suv_importi($s, $s['ugo']))->toBe([30000])->and(b6suv_importi($s, $s['elsa']))->toBe([5000]);
});
