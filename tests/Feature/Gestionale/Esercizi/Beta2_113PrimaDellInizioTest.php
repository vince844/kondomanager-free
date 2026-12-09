<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, Coda 1002: le registrazioni che la modifica delle date lascia prima del nuovo inizio. Il dialogo di «Modifica esercizio» dice «le trovi
 * nei controlli dell'apertura», e il passo 1 le nomina: «2 registrazioni datate prima del 01/03/2026 e scritte nell'«Esercizio 2026» (€ 500,00)».
 * Quelle dopo la nuova fine le nomina già «oltre il confine»; quando le registrazioni fuori sono più di quelle dentro le dice «Date da correggere».
 *
 * Il caso in cifre: il 2026 con due spese di gennaio e febbraio (€ 300,00 e € 200,00) e tre dentro l'anno (€ 100,00 ciascuna), portato dal 01/03/2026 al
 * 28/02/2027. Le due restano nell'esercizio con una data che non sta in nessun esercizio del condominio, e il riepilogo del 2026 le conta.
 *
 * Non copre: le fatture pregresse, che stanno nell'esercizio con la data di un anno prima per scelta e non sono fra queste.
 */

use App\Models\Esercizio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta2_113ControlliInFrasi.php';

require_once __DIR__ . '/../Beta51PianoRateScenario.php';
require_once __DIR__ . '/../GestionaleTestHelpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    \Illuminate\Support\Facades\Storage::fake('local');
});

/** Il 2026 in corso con l'ordinaria, Pulizie € 1.230,00, l'interno 4 di Rossi al 600 ‰ e il 5 di Verdi al 400 ‰. */
function pdiCaso($test): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100]);

    return $s;
}

/** Una scrittura nell'esercizio con la data, l'importo e la causale: dare sui costi, avere sui debiti. */
function pdiScrittura(Beta51Scenario $s, Esercizio $esercizio, string $giorno, int $importo, string $causale): int
{
    $adesso = now()->format('Y-m-d H:i:s');
    $conti = DB::table('conti_contabili')->where('condominio_id', $s->c->id)->whereIn('codice', ['PDI-C', 'PDI-D'])->pluck('id', 'codice')->all();
    $costi = $conti['PDI-C'] ?? DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'codice' => 'PDI-C', 'nome' => 'Costi',
        'tipo' => 'costo', 'categoria' => 'costi', 'created_at' => $adesso, 'updated_at' => $adesso]);
    $debiti = $conti['PDI-D'] ?? DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'codice' => 'PDI-D', 'nome' => 'Debiti',
        'tipo' => 'passivo', 'categoria' => 'debiti', 'created_at' => $adesso, 'updated_at' => $adesso]);
    $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s->c->id, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'esercizio_id' => $esercizio->id,
        'data_registrazione' => $giorno, 'data_competenza' => $giorno, 'numero_protocollo' => 'PDI-' . $giorno . '-' . $importo, 'causale' => $causale,
        'tipo_movimento' => 'altro', 'stato' => 'registrata', 'created_at' => $adesso, 'updated_at' => $adesso]);
    DB::table('righe_scritture')->insert([
        ['scrittura_id' => $sc, 'conto_contabile_id' => $costi, 'tipo_riga' => 'dare', 'importo' => $importo, 'created_at' => $adesso, 'updated_at' => $adesso],
        ['scrittura_id' => $sc, 'conto_contabile_id' => $debiti, 'tipo_riga' => 'avere', 'importo' => $importo, 'created_at' => $adesso, 'updated_at' => $adesso],
    ]);

    return $sc;
}

/** «Modifica esercizio» dalla sua pagina, con o senza la conferma del dialogo. */
function pdiModifica($test, Beta51Scenario $s, string $dal, string $al, bool $conferma)
{
    return $test->actingAs($s->admin)->from('/modifica')->put(route('admin.gestionale.esercizi.update', [$s->c, $s->e]), [
        'nome' => $s->e->nome, 'descrizione' => $s->e->nome, 'data_inizio' => $dal, 'data_fine' => $al,
    ] + ($conferma ? ['conferma_registrazioni_fuori' => true] : []));
}

/** Il controllo del passo 1 con la chiave, o null. */
function pdiControllo($test, Beta51Scenario $s, string $chiave): ?array
{
    $props = $test->actingAs($s->admin)->get(route('admin.gestionale.esercizi.apertura', [$s->c]))->assertOk()->viewData('page')['props'];

    return controlloInFrasi(collect($props['controlli'])->firstWhere('chiave', $chiave));
}

it('1002 — il dialogo dice «le trovi nei controlli dell\'apertura», e il passo 1 le nomina: 2 registrazioni prima del 01/03/2026, € 500,00', function () {
    $s = pdiCaso($this);
    $gennaio = pdiScrittura($s, $s->e, '2026-01-15', 30000, 'Spesa di gennaio');
    pdiScrittura($s, $s->e, '2026-02-10', 20000, 'Spesa di febbraio');
    foreach (['2026-04-01', '2026-06-01', '2026-09-01'] as $giorno) {
        pdiScrittura($s, $s->e, $giorno, 10000, 'Spesa dell\'anno');
    }

    pdiModifica($this, $s, '2026-03-01', '2027-02-28', false)->assertSessionHasErrors(['conferma_registrazioni_fuori' => 'Con queste date 2 registrazioni '
        . 'dell\'«Esercizio 2026» restano fuori dal suo periodo: le trovi nei controlli dell\'apertura. Salva lo stesso?']);
    pdiModifica($this, $s, '2026-03-01', '2027-02-28', true)->assertSessionHasNoErrors();
    $this->travelTo('2027-03-02 10:00:00');

    $controllo = pdiControllo($this, $s, 'prima_dell_inizio');
    expect($controllo)->toMatchArray([
        'livello' => 'per_sapere',
        'frase' => '2 registrazioni datate prima del 01/03/2026 e scritte nell\'«Esercizio 2026» (€ 500,00)',
        'dettaglio' => 'La loro data non sta in nessun esercizio: restano nell\'«Esercizio 2026», e il suo riepilogo le conta',
        'collegamento' => ['etichetta' => 'Elenco completo', 'href' => '/admin/gestionale/' . $s->c->id . '/esercizi/' . $s->e->id . '/rendiconto/controlli'],
        'altre' => 0,
    ])->and($controllo['righe'][0])->toBe(['frase' => '15/01/2026, Spesa di gennaio: € 300,00', 'href' => '/admin/gestionale/' . $s->c->id . '/scritture/' . $gennaio])
        ->and(pdiControllo($this, $s, 'date_da_correggere'))->toBeNull();
});

it('1002 — una registrazione sola: «1 registrazione datata prima del 01/03/2026 …», con «Vedi la registrazione»', function () {
    $s = pdiCaso($this);
    pdiScrittura($s, $s->e, '2026-02-10', 20000, 'Spesa di febbraio');
    pdiScrittura($s, $s->e, '2026-06-01', 10000, 'Spesa dell\'anno');
    pdiModifica($this, $s, '2026-03-01', '2027-02-28', true)->assertSessionHasNoErrors();
    $this->travelTo('2027-03-02 10:00:00');

    expect(pdiControllo($this, $s, 'prima_dell_inizio'))->toMatchArray([
        'frase' => '1 registrazione datata prima del 01/03/2026 e scritta nell\'«Esercizio 2026» (€ 200,00)',
        'collegamento' => ['etichetta' => 'Vedi la registrazione', 'href' => '/admin/gestionale/' . $s->c->id . '/esercizi/' . $s->e->id . '/rendiconto/controlli'],
    ]);
});

it('1002 — con le registrazioni fuori più di quelle dentro le dice solo «Date da correggere», non due volte', function () {
    $s = pdiCaso($this);
    pdiScrittura($s, $s->e, '2026-01-15', 30000, 'Spesa di gennaio');
    pdiScrittura($s, $s->e, '2026-02-10', 20000, 'Spesa di febbraio');
    pdiScrittura($s, $s->e, '2026-06-01', 10000, 'Spesa dell\'anno');
    pdiModifica($this, $s, '2026-03-01', '2027-02-28', true)->assertSessionHasNoErrors();
    $this->travelTo('2027-03-02 10:00:00');

    expect(pdiControllo($this, $s, 'date_da_correggere'))->not->toBeNull()
        ->and(pdiControllo($this, $s, 'prima_dell_inizio'))->toBeNull();
});

it('1002 — una registrazione del 2026 con la data nel 2025 terminato non è fra queste: la sua data sta in un esercizio', function () {
    $s = pdiCaso($this);
    Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => Esercizio::TERMINATO]);
    pdiScrittura($s, $s->e, '2025-11-10', 8000, 'Spesa del 2025 nel 2026');
    pdiScrittura($s, $s->e, '2026-06-01', 10000, 'Spesa dell\'anno');
    pdiScrittura($s, $s->e, '2026-07-01', 10000, 'Spesa dell\'anno');
    $this->travelTo('2027-01-04 10:00:00');

    expect(pdiControllo($this, $s, 'prima_dell_inizio'))->toBeNull();
});
