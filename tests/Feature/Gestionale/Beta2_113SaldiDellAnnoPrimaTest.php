<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 2, punto B1 (decisione 1106, la «X» della Coda 332): il piano del nuovo anno prende i saldi liberi dell'anno prima solo se
 * l'amministratore li spunta, e ognuno tiene il suo esercizio.
 *
 * Il caso della decisione: la vendita Ugo → Elsa del 01/07/2026 ha lasciato nel 2026 la coppia −€ 100,00 (Ugo) / +€ 100,00 (Elsa) che nessun piano ha
 * preso; il 12/01/2027, con il 2026 terminato, si crea il piano 2027 della stessa gestione ordinaria con «applica saldi». Le due righe sono scritte
 * come le lascia la vendita (persona, unità, esercizio 2026), senza rifare la vendita: la prova è su che cosa il piano prende.
 */

use App\Models\Gestionale\PianoRate;
use App\Models\Saldo;
use App\Services\Gestionale\SaldiDelPiano;
use App\Services\Subentro\DefuntoNelPiano;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

/** Il condominio del caso al 12/01/2027: Elsa sull'Interno 4 dal 01/07/2026 (prima Ugo), Rossi sull'Interno 5, la coppia nel 2026 terminato. */
function b2saScenario($test): array
{
    $test->travelTo('2027-01-12 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 500, '5' => 500])
        ->titolare('4', 'ugo', dal: '2019-01-01')->titolare('4', 'elsa', dal: '2026-07-01')->titolare('5', 'rossi')->gestione('Ordinaria');
    DB::table('anagrafica_immobile')->where('anagrafica_id', $s->persona('ugo')->id)->update(['data_fine' => '2026-06-30', 'attivo' => false]);
    $s->voce('Ordinaria', 'Pulizie', 120000, ['Proprietà' => 100]);
    $ugo = $s->saldo('ugo', '4', 'Ordinaria', -10000);
    $elsa = $s->saldo('elsa', '4', 'Ordinaria', 10000);
    $e2027 = apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, 'terminato');

    return [$s, $e2027, $ugo, $elsa];
}

/** La creazione del piano 2027 dalla rotta della pagina, con o senza la scelta dei saldi di altri esercizi (`null` = il campo non c'è). */
function b2saCrea($test, Beta51Scenario $s, $e2027, ?array $esercizi, bool $generaSubito = true): PianoRate
{
    $test->actingAs($s->admin)->from('/crea')->post(route('admin.gestionale.esercizi.piani-rate.store', [$s->c, $e2027]), [
        'tipo' => 'ordinario', 'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'nome' => 'Preventivo 2027', 'metodo_distribuzione' => 'prima_rata',
        'numero_rate' => 4, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2027-02-05', 'genera_subito' => $generaSubito,
        'accetta_destinatari' => true, 'nota_destinatari' => 'Letto: la vendita Ugo → Elsa nella prova',
    ] + ($esercizi === null ? [] : ['esercizi_dei_saldi' => $esercizi]))->assertSessionHasNoErrors();
    $piano = PianoRate::where('gestione_id', $s->gestioni['Ordinaria']['g']->id)->where('nome', 'Preventivo 2027')->latest('id')->firstOrFail();
    $s->piani['Preventivo 2027'] = ['p' => $piano, 'gestione' => 'Ordinaria', 'tipo' => 'ordinario'];

    return $piano;
}

/** Il saldo com'è adesso: [esercizio, preso, piano]. */
function b2saStato(Saldo $saldo): array
{
    $r = $saldo->fresh();

    return [(int) $r->esercizio_id, (bool) $r->is_applicato, $r->piano_rate_id === null ? null : (int) $r->piano_rate_id];
}

/** Gli esercizi d'origine scritti nelle quote del piano per i saldi della persona. @return list<int> */
function b2saOrigineNelleQuote(Beta51Scenario $s, PianoRate $piano, string $chi): array
{
    $out = [];
    $righe = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $piano->id)
        ->where('rate_quote.anagrafica_id', $s->persona($chi)->id)->pluck('rate_quote.regole_calcolo');
    foreach ($righe as $json) {
        $d = json_decode((string) $json, true)['dettagli_saldo'] ?? null;
        foreach (is_array($d) && isset($d['saldo_origine_id']) ? [$d] : (array) $d as $meta) {
            if (is_array($meta) && isset($meta['esercizio_origine_id'])) {
                $out[] = (int) $meta['esercizio_origine_id'];
            }
        }
    }

    return array_values(array_unique($out));
}

it('1106 — la creazione del piano 2027 mostra a parte i saldi liberi del 2026: € 100,00 a debito e € 100,00 a credito, due righe', function () {
    [$s, $e2027] = b2saScenario($this);

    $altri = SaldiDelPiano::liberiDiAltriEsercizi((int) $s->gestioni['Ordinaria']['g']->id, (int) $e2027->id);
    expect($altri)->toHaveCount(1)
        ->and($altri[0])->toMatchArray(['esercizio_id' => (int) $s->e->id, 'nome' => 'Esercizio 2026', 'stato' => 'terminato', 'debito' => 10000, 'credito' => 10000, 'righe' => 2])
        ->and($altri[0]['frase'])->toBe('€ 100,00 a debito e € 100,00 a credito di saldi dell\'«Esercizio 2026», terminato: includili nel piano');

    $pagina = $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.piani-rate.create', [$s->c, $e2027]) . '?gestione_id=' . $s->gestioni['Ordinaria']['g']->id);
    $pagina->assertOk()->assertInertia(fn ($p) => $p->where('saldoInfo.altri_esercizi.0.esercizio_id', (int) $s->e->id)->where('saldoInfo.altri_esercizi.0.righe', 2));
});

it('1106 — spuntati, i saldi del 2026 entrano nel piano 2027 con il loro esercizio: le righe restano nel 2026, prese dal piano, e la quota lo dice', function () {
    [$s, $e2027, $ugo, $elsa] = b2saScenario($this);

    $piano = b2saCrea($this, $s, $e2027, [(int) $s->e->id]);

    expect(b2saStato($ugo))->toBe([(int) $s->e->id, true, (int) $piano->id])
        ->and(b2saStato($elsa))->toBe([(int) $s->e->id, true, (int) $piano->id])
        ->and(SaldiDelPiano::eserciziScelti($piano->fresh()))->toBe([(int) $s->e->id])
        ->and(b2saOrigineNelleQuote($s, $piano, 'elsa'))->toBe([(int) $s->e->id])
        ->and(b2saOrigineNelleQuote($s, $piano, 'ugo'))->toBe([(int) $s->e->id]);
    // Pulizie € 1.200,00 a metà fra le due unità: Elsa € 600,00 più i suoi € 100,00, Ugo il suo credito.
    expect($s->somme('Preventivo 2027', ['elsa', 'ugo', 'rossi']))->toBe(['elsa' => 70000, 'ugo' => -10000, 'rossi' => 60000]);
});

it('1106 — non spuntati, i saldi del 2026 restano liberi: il piano 2027 non li prende, nemmeno ricalcolato', function () {
    [$s, $e2027, $ugo, $elsa] = b2saScenario($this);

    $piano = b2saCrea($this, $s, $e2027, []);

    expect(b2saStato($ugo))->toBe([(int) $s->e->id, false, null])
        ->and(b2saStato($elsa))->toBe([(int) $s->e->id, false, null])
        ->and(SaldiDelPiano::eserciziScelti($piano->fresh()))->toBe([])
        ->and($s->somme('Preventivo 2027', ['elsa', 'ugo', 'rossi']))->toBe(['elsa' => 60000, 'ugo' => 0, 'rossi' => 60000]);

    // Il ricalcolo dalla rotta vera rifà la stessa scelta, letta dal piano.
    $this->actingAs($s->admin)->from('/piano')->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$s->c, $e2027, $piano]),
        ['accetta_destinatari' => true, 'nota_destinatari' => 'Letto: ricalcolo del piano nella prova'])->assertSessionHasNoErrors();
    expect(session('message')['type'] ?? null)->not->toBe('error')
        ->and(b2saStato($elsa))->toBe([(int) $s->e->id, false, null])->and($s->somme('Preventivo 2027', ['elsa']))->toBe(['elsa' => 60000]);
});

it('1106 — la scelta resta nel piano: creato senza «genera subito» e generato dopo, prende solo ciò che era spuntato', function (bool $spuntato) {
    [$s, $e2027, , $elsa] = b2saScenario($this);

    $piano = b2saCrea($this, $s, $e2027, $spuntato ? [(int) $s->e->id] : [], generaSubito: false);
    expect(b2saStato($elsa))->toBe([(int) $s->e->id, false, null]);

    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano->fresh(), accettaDestinatari: true,
        notaDestinatari: 'Letto: generazione nella prova', esercizio: $e2027);
    expect(b2saStato($elsa))->toBe([(int) $s->e->id, $spuntato, $spuntato ? (int) $piano->id : null])
        ->and($s->somme('Preventivo 2027', ['elsa']))->toBe(['elsa' => $spuntato ? 70000 : 60000]);
})->with(['spuntati' => true, 'non spuntati' => false]);

it('1106 — senza il campo (una creazione che non lo manda, i piani di prima) il piano prende i saldi liberi di ogni esercizio, come la pagina propone', function () {
    [$s, $e2027, $ugo, $elsa] = b2saScenario($this);

    $piano = b2saCrea($this, $s, $e2027, null);

    expect(SaldiDelPiano::eserciziScelti($piano->fresh()))->toBeNull()
        ->and(b2saStato($ugo))->toBe([(int) $s->e->id, true, (int) $piano->id])
        ->and(b2saStato($elsa))->toBe([(int) $s->e->id, true, (int) $piano->id]);
});

it('1106 — il cancello del defunto e la sua fermata leggono la stessa scelta della generazione (`righeCheEntrano`, `righeLegate`)', function () {
    [$s, $e2027] = b2saScenario($this);
    $unita = (int) $s->unita['4']->id;
    $persone = [(int) $s->persona('ugo')->id, (int) $s->persona('elsa')->id];
    $righe = fn (PianoRate $p) => \Closure::bind(static fn () => self::righeCheEntrano($persone, $p, $unita), null, DefuntoNelPiano::class)()->pluck('saldo_iniziale')->sort()->values()->all();

    $nonSpuntato = b2saCrea($this, $s, $e2027, [], generaSubito: false);
    expect($righe($nonSpuntato->fresh()))->toBe([]);

    $nonSpuntato->update(['saldi_config' => [SaldiDelPiano::voce([(int) $s->e->id], (int) $e2027->id)]]);
    expect($righe($nonSpuntato->fresh()))->toBe([-10000, 10000]);

    $nonSpuntato->update(['saldi_config' => null]);
    expect($righe($nonSpuntato->fresh()))->toBe([-10000, 10000]);
});

it('1106 — una scelta di esercizi di un altro condominio si rifiuta', function () {
    [$s, $e2027] = b2saScenario($this);
    $altro = Beta51Scenario::nuovo($this);

    $this->actingAs($s->admin)->from('/crea')->post(route('admin.gestionale.esercizi.piani-rate.store', [$s->c, $e2027]), [
        'tipo' => 'ordinario', 'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'nome' => 'Preventivo 2027', 'metodo_distribuzione' => 'prima_rata',
        'numero_rate' => 4, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2027-02-05', 'genera_subito' => true, 'esercizi_dei_saldi' => [(int) $altro->e->id],
    ])->assertSessionHasErrors('esercizi_dei_saldi.0');
    expect(PianoRate::where('nome', 'Preventivo 2027')->exists())->toBeFalse();
});
