<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, decisione 1219 (Coda 1003): un condominio senza esercizio in corso apre l'anno dopo dal wizard, partendo dall'ultimo esercizio, che resta
 * nel suo stato. Prima il wizard tornava all'elenco con «Il condominio non ha un esercizio in corso», e dopo la 1216 non c'era più nessuna strada.
 *
 * Il caso in cifre: il 2025 e il 2026 bloccati (chiusi a mano prima della 1.13), nessun esercizio in corso, l'ordinaria con Pulizie € 1.230,00. Il
 * 04/01/2027 l'elenco mostra «Apri il 2027»; il wizard parte dal 2026, che resta bloccato, e apre il 2027 in corso dal 01/01/2027 con l'ordinaria. Una spesa
 * del 15/01/2027 (€ 300,00) scritta nel 2026 resta nel 2026: un esercizio bloccato non si tocca, e la pagina lo dice. Con l'ultimo approvato vale lo stesso.
 *
 * Senza nessun esercizio il servizio rifiuta con la sua frase; dalle pagine il caso non arriva, perché `EnsureCondominioHasEsercizio` crea l'esercizio
 * dell'anno alla prima visita.
 *
 * Non copre: i controlli del passo 1 che non cambiano con l'esercizio di partenza, e le straordinarie (le prove dell'apertura).
 */

use App\Exceptions\Gestionale\AperturaRifiutataException;
use App\Models\Esercizio;
use App\Services\Gestionale\Esercizi\AperturaDellEsercizio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    \Illuminate\Support\Facades\Storage::fake('local');
});

/** Il 2025 e il 2026 bloccati, nessuno in corso, l'ordinaria con Pulizie € 1.230,00; il 04/01/2027. */
function asicCaso($test, string $stato = Esercizio::BLOCCATO): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100]);
    Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31',
        'stato' => Esercizio::BLOCCATO]);
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => $stato]);
    $test->travelTo('2027-01-04 10:00:00');

    return $s;
}

/** Una spesa scritta nel 2026 con la data del 2027: dare sui costi, avere sui debiti. */
function asicSpesa(Beta51Scenario $s, string $giorno, int $importo): int
{
    $adesso = now()->format('Y-m-d H:i:s');
    $costi = DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'codice' => 'ASIC-C', 'nome' => 'Costi', 'tipo' => 'costo', 'categoria' => 'costi',
        'created_at' => $adesso, 'updated_at' => $adesso]);
    $debiti = DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'codice' => 'ASIC-D', 'nome' => 'Debiti', 'tipo' => 'passivo', 'categoria' => 'debiti',
        'created_at' => $adesso, 'updated_at' => $adesso]);
    $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s->c->id, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'esercizio_id' => $s->e->id,
        'data_registrazione' => $giorno, 'data_competenza' => $giorno, 'numero_protocollo' => 'ASIC-' . $giorno, 'causale' => 'Spesa di gennaio',
        'tipo_movimento' => 'altro', 'stato' => 'registrata', 'created_at' => $adesso, 'updated_at' => $adesso]);
    DB::table('righe_scritture')->insert([
        ['scrittura_id' => $sc, 'conto_contabile_id' => $costi, 'tipo_riga' => 'dare', 'importo' => $importo, 'created_at' => $adesso, 'updated_at' => $adesso],
        ['scrittura_id' => $sc, 'conto_contabile_id' => $debiti, 'tipo_riga' => 'avere', 'importo' => $importo, 'created_at' => $adesso, 'updated_at' => $adesso],
    ]);

    return $sc;
}

/** Il clic, come lo manda la pagina: «Parti dagli importi», nessuna straordinaria, nessun piano. */
function asicClic($test, Beta51Scenario $s)
{
    return $test->actingAs($s->admin)->from('/admin/gestionale/' . $s->c->id . '/esercizi/apertura')
        ->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), ['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31',
            'gestioni' => [], 'piani' => [], 'preventivo' => 'importi', 'ritorno' => null]);
}

it('1219 — l\'elenco mostra «Apri il 2027» anche senza un esercizio in corso, dal giorno dopo la fine del 2026 bloccato', function () {
    $s = asicCaso($this);

    expect(AperturaDellEsercizio::pulsante($s->c))->toMatchArray(['etichetta' => '2027', 'si_apre_dal' => '2027-01-01', 'attiva' => true,
        'href' => '/admin/gestionale/' . $s->c->id . '/esercizi/apertura']);
});

it('1219 — il wizard si apre: parte dal 2026, che resta bloccato, e la spesa del 2027 scritta lì resta lì, con il perché', function () {
    $s = asicCaso($this);
    asicSpesa($s, '2027-01-15', 30000);

    $props = $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.apertura', [$s->c]))->assertOk()
        ->assertInertia(fn ($p) => $p->component('gestionale/esercizi/AperturaEsercizio'))->viewData('page')['props'];

    expect($props['uscente'])->toMatchArray(['id' => $s->e->id, 'nome' => 'Esercizio 2026', 'stato' => Esercizio::BLOCCATO])
        ->and($props['proposta']['nome'])->toBe('Esercizio 2027')
        ->and(collect($props['controlli'])->firstWhere('chiave', 'in_corso'))->toMatchArray(['livello' => 'per_sapere',
            'frase' => 'Il condominio non ha un esercizio in corso: si parte dal 2026, che è bloccato ed è finito il 31/12/2026',
            'dettaglio' => 'Il 2026 resta bloccato: l\'apertura non lo cambia e non sposta niente di ciò che c\'è scritto'])
        ->and($props['spostamento']['gruppi'][0]['prima'])->toBe('chiuso')
        ->and($props['spostamento']['motivi']['chiuso'])->toBe('il 2026 è bloccato e ciò che c\'è scritto non si sposta');
});

it('1219 — il clic apre il 2027 in corso con l\'ordinaria; il 2026 resta bloccato e la sua spesa del 2027 resta nel 2026', function () {
    $s = asicCaso($this);
    $spesa = asicSpesa($s, '2027-01-15', 30000);

    asicClic($this, $s)->assertSessionHasNoErrors()->assertRedirect(route('admin.gestionale.esercizi.index', [$s->c]));

    $nuovo = Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->firstOrFail();
    expect($nuovo->stato)->toBe(Esercizio::IN_CORSO)
        ->and($nuovo->data_inizio->toDateString())->toBe('2027-01-01')
        ->and($s->e->fresh()->stato)->toBe(Esercizio::BLOCCATO)
        ->and(DB::table('esercizio_gestione')->where('esercizio_id', $nuovo->id)->where('gestione_id', $s->gestioni['Ordinaria']['g']->id)->exists())->toBeTrue()
        ->and((int) DB::table('scritture_contabili')->where('id', $spesa)->value('esercizio_id'))->toBe($s->e->id)
        ->and(session('message'))->toBe(['type' => 'success', 'message' => 'L\'«Esercizio 2027» è aperto; l\'«Esercizio 2026» resta bloccato.'])
        ->and(session('esercizio_aperto'))->toMatchArray(['aperto' => 'Esercizio 2027', 'terminato' => null]);
});

it('1219 — con l\'ultimo approvato vale lo stesso: resta approvato, e il 2027 è in corso', function () {
    $s = asicCaso($this, Esercizio::APPROVATO);

    asicClic($this, $s)->assertSessionHasNoErrors();

    expect($s->e->fresh()->stato)->toBe(Esercizio::APPROVATO)
        ->and(Esercizio::where('condominio_id', $s->c->id)->where('stato', Esercizio::IN_CORSO)->pluck('nome')->all())->toBe(['Esercizio 2027']);
});

it('1219 — senza nessun esercizio non c\'è da dove partire: il rifiuto ha la sua frase, e l\'elenco nessun pulsante', function () {
    $s = asicCaso($this);
    DB::table('esercizio_gestione')->whereIn('esercizio_id', Esercizio::where('condominio_id', $s->c->id)->pluck('id'))->delete();
    DB::table('esercizi')->where('condominio_id', $s->c->id)->delete();

    expect(fn () => AperturaDellEsercizio::uscente($s->c))->toThrow(AperturaRifiutataException::class,
        'Il condominio non ha nessun esercizio: il primo nasce con il condominio o con l\'importazione.')
        ->and(AperturaDellEsercizio::pulsante($s->c))->toBeNull();
});
