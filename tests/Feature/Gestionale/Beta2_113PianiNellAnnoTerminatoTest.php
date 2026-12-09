<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 2, punto B2 (decisioni 1117, 1122, 1124; righe P01–P04, X09): il piano di un anno terminato si incassa e si emette, ma non si
 * cambia; in approvato e bloccato non si cambia più. I piani nuovi nascono nell'in corso, e un piano si sposta solo verso l'in corso.
 *
 * Il caso: «Preventivo 2026» sulla gestione ordinaria (Pulizie € 1.200,00, Rossi sull'Interno 4), generato nel 2026; il 10/02/2027 il 2026 è terminato
 * (o bloccato) e il 2027 è in corso. Ogni gesto passa dalla sua rotta; con il 2026 in corso (la controprova) gli stessi gesti passano.
 */

use App\Models\Gestionale\PianoRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

/** Il piano 2026 generato, e il 2026 nello stato dato con il 2027 in corso (con `aperto` il 2027 non c'è). */
function b2ptScenario($test, string $stato2026): array
{
    $test->travelTo('2027-02-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 1000])->titolare('4', 'rossi')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Pulizie', 120000, ['Proprietà' => 100])->pianoOrdinario('Preventivo 2026', 'Ordinaria', 4, '2026-01-05', capitoli: true, bozza: true)
        ->genera('Preventivo 2026');
    $e2027 = $stato2026 === 'aperto' ? null : apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, $stato2026);

    return [$s, $e2027, $s->piano('Preventivo 2026')];
}

/** La frase del piano 2026 nello stato dato. */
function b2ptFrase(string $stato): string
{
    return 'Il piano è dell\'esercizio «Esercizio 2026», ' . $stato . ': ' . ($stato === 'terminato' ? 'si incassa e si emette, ma non si cambia' : 'non si cambia più') . '.';
}

function b2ptMessaggio(): ?string
{
    return (session('message')['type'] ?? null) === 'error' ? (session('message')['message'] ?? null) : null;
}

it('1117 — sul piano 2026 terminato o bloccato la rigenerazione, lo stato, l\'eliminazione e le voci si rifiutano con la frase; le rate restano', function (string $stato) {
    [$s, , $piano] = b2ptScenario($this, $stato);
    $rate = DB::table('rate')->where('piano_rate_id', $piano->id)->count();
    $voce = (int) $s->voci['Pulizie']['conto']->id;
    expect($rate)->toBe(4)->and($piano->fraseDellEsercizio())->toBe(b2ptFrase($stato));

    $this->actingAs($s->admin)->from('/piano')->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$s->c, $s->e, $piano]),
        ['accetta_destinatari' => true, 'nota_destinatari' => 'Letto: ricalcolo nella prova']);
    expect(b2ptMessaggio())->toBe(b2ptFrase($stato));

    $this->actingAs($s->admin)->from('/piano')->put(route('admin.gestionale.piani-rate.update-stato', [$s->c, $s->e, $piano]),
        ['approvato' => true, 'data_delibera_assemblea' => '2026-01-02']);
    expect(b2ptMessaggio())->toBe(b2ptFrase($stato))->and($piano->fresh()->stato->value)->toBe('bozza');

    $this->actingAs($s->admin)->from('/piano')->delete(route('admin.gestionale.esercizi.piani-rate.destroy', [$s->c, $s->e, $piano]));
    expect(b2ptMessaggio())->toBe(b2ptFrase($stato))->and(PianoRate::whereKey($piano->id)->exists())->toBeTrue();

    $this->actingAs($s->admin)->from('/piano')->delete(route('admin.gestionale.piani-rate.capitoli.detach', [$s->c, $s->e, $piano, $voce]),
        ['accetta_destinatari' => true, 'nota_destinatari' => 'Letto: nella prova']);
    expect(b2ptMessaggio())->toBe(b2ptFrase($stato))->and(DB::table('piano_rate_capitoli')->where('piano_rate_id', $piano->id)->where('conto_id', $voce)->exists())->toBeTrue();

    $this->actingAs($s->admin)->from('/piano')->post(route('admin.gestionale.piani-rate.move-budget', [$s->c, $piano]), ['da_conto_id' => $voce, 'importo' => '100,00']);
    expect(session('errors')?->first('piano'))->toBe(b2ptFrase($stato))
        ->and(DB::table('rate')->where('piano_rate_id', $piano->id)->count())->toBe($rate);
})->with(['terminato', 'bloccato', 'approvato']);

it('1122 — sul piano 2026 terminato «Ricalcola» è spento e dice perché; nell\'in corso no', function (string $stato) {
    [, , $piano] = b2ptScenario($this, $stato);

    $fermo = $piano->fermoPerLaPagina();
    if ($stato === 'aperto') {
        expect($fermo)->toBeNull()->and($piano->fraseDellEsercizio())->toBeNull();
    } else {
        expect($fermo)->toBe(['ragioni' => [substr(b2ptFrase($stato), strlen('Il piano '), -1)], 'passaggi' => [], 'rimedi' => []]);
    }
})->with(['aperto', 'terminato', 'bloccato']);

it('1117 — controprova: con il 2026 in corso la rigenerazione e l\'approvazione del piano passano', function () {
    [$s, , $piano] = b2ptScenario($this, 'aperto');

    $this->actingAs($s->admin)->from('/piano')->post(route('admin.gestionale.esercizi.piani-rate.regenerate', [$s->c, $s->e, $piano]),
        ['accetta_destinatari' => true, 'nota_destinatari' => 'Letto: ricalcolo nella prova']);
    expect(b2ptMessaggio())->toBeNull();

    $this->actingAs($s->admin)->from('/piano')->put(route('admin.gestionale.piani-rate.update-stato', [$s->c, $s->e, $piano]),
        ['approvato' => true, 'data_delibera_assemblea' => '2026-01-02']);
    expect(b2ptMessaggio())->toBeNull()->and($piano->fresh()->stato->value)->toBe('approvato');
});

it('P01 — un piano nuovo dalla pagina del 2026 terminato o bloccato si rifiuta; dalla pagina del 2027 nasce', function (string $stato) {
    [$s, $e2027] = b2ptScenario($this, $stato);
    $corpo = ['tipo' => 'ordinario', 'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'nome' => 'Piano nuovo', 'metodo_distribuzione' => 'prima_rata',
        'numero_rate' => 4, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2027-03-05', 'genera_subito' => false];

    $this->actingAs($s->admin)->from('/crea')->post(route('admin.gestionale.esercizi.piani-rate.store', [$s->c, $s->e]), $corpo);
    expect(b2ptMessaggio())->toBe('I piani rate si creano nell\'anno in corso: l\'esercizio «Esercizio 2026», ' . $stato . ', non ne riceve di nuovi.')
        ->and(PianoRate::where('nome', 'Piano nuovo')->exists())->toBeFalse();

    $this->actingAs($s->admin)->from('/crea')->post(route('admin.gestionale.esercizi.piani-rate.store', [$s->c, $e2027]), $corpo)->assertSessionHasNoErrors();
    expect(PianoRate::where('nome', 'Piano nuovo')->value('esercizio_id'))->toBe((int) $e2027->id);
})->with(['terminato', 'bloccato']);

it('P04 — un piano si sposta dal 2026 terminato al 2027 in corso, ma non dal 2027 al 2026 terminato', function () {
    [$s, $e2027, $piano] = b2ptScenario($this, 'terminato');

    $this->actingAs($s->admin)->from('/piano')->put(route('admin.gestionale.esercizi.piani-rate.update-esercizio', [$s->c, $s->e, $piano]), ['esercizio_id' => $e2027->id]);
    expect(b2ptMessaggio())->toBeNull()->and((int) $piano->fresh()->esercizio_id)->toBe((int) $e2027->id);

    $this->actingAs($s->admin)->from('/piano')->put(route('admin.gestionale.esercizi.piani-rate.update-esercizio', [$s->c, $e2027, $piano]), ['esercizio_id' => $s->e->id]);
    expect(session('errors')?->first('esercizio_id'))->toBe('Il piano non si sposta nell\'esercizio «Esercizio 2026», terminato: i piani stanno nell\'anno in corso.')
        ->and((int) $piano->fresh()->esercizio_id)->toBe((int) $e2027->id);
});

it('la (l), (m) e (n) della prova insieme: la pagina del piano 2026 terminato con le rate emesse riceve la frase dell\'anno, e il riquadro dell\'esercizio non manda a eliminarlo', function () {
    $this->travelTo('2026-04-10 10:00:00');
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['4' => 1000])->titolare('4', 'rossi')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Pulizie', 120000, ['Proprietà' => 100])->pianoOrdinario('Preventivo 2026', 'Ordinaria', 4, '2026-01-05', capitoli: true, bozza: true)
        ->genera('Preventivo 2026');
    $s->emetti('Preventivo 2026', '2026-03-31')->assertSessionHasNoErrors();
    $this->travelTo('2027-02-10 10:00:00');
    apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, 'terminato');
    $piano = $s->piano('Preventivo 2026');

    $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.piani-rate.show', [$s->c, $s->e, $piano]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('piano_dell_anno_fermo', b2ptFrase('terminato'))
            ->where('cambio_esercizio.fermo', 'Il piano ha rate emesse, incassi o il conguaglio di un passaggio, e il suo esercizio «Esercizio 2026», terminato, non lo lascia eliminare: resta lì, si incassa e si emette, ma non si cambia.'));
});

it('controprova: nell\'anno in corso la pagina non riceve la frase dell\'anno, e il riquadro dice la strada di sempre', function () {
    $this->travelTo('2026-04-10 10:00:00');
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['4' => 1000])->titolare('4', 'rossi')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Pulizie', 120000, ['Proprietà' => 100])->pianoOrdinario('Preventivo 2026', 'Ordinaria', 4, '2026-01-05', capitoli: true, bozza: true)
        ->genera('Preventivo 2026');
    $s->emetti('Preventivo 2026', '2026-03-31')->assertSessionHasNoErrors();

    $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.piani-rate.show', [$s->c, $s->e, $s->piano('Preventivo 2026')]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('piano_dell_anno_fermo', null)
            ->where('cambio_esercizio.fermo', fn ($f) => $f === null || str_contains($f, 'poi eliminalo e crealo di nuovo')));
});
