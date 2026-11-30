<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il piano che non calcola nessuna quota, con le quote non assegnate accettate: il rifiuto dice quale voce, tabella o unità manca, e dove si corregge,
 * invece delle tre cause possibili. Il motore le conosce già (le quote non assegnate, con il motivo).
 *
 * Lo scenario: Ugo (A, 600) e Bice (B, 400) sulla tabella «Proprietà»; la tabella «Scale» con i millesimi a zero.
 */

use App\Services\CondominioService;

require_once __DIR__ . '/../Beta51PianoRateScenario.php';
require_once __DIR__ . '/../Beta52TotaliScenari.php';

beforeEach(fn () => $this->withoutVite());

/** Il piano «P» dalla rotta di creazione, con le voci date e le quote non assegnate accettate; restituisce il messaggio d'errore, o null. */
function t4mNessunaQuota($t, callable $prepara, array $voci, string $tipo = 'ordinario'): ?string
{
    $t->travelTo(\Illuminate\Support\Carbon::parse('2026-03-05 10:00:00'));
    $s = Beta51Scenario::nuovo($t)->tabella('Proprietà', ['A' => 600, 'B' => 400])->tabella('Scale', ['A' => 0, 'B' => 0])->gestione('Ordinaria 2026');
    $prepara($s);
    app(CondominioService::class)->ensureDefaultConti($s->c);
    $s->cassa();
    \App\Models\CategoriaEvento::firstOrCreate(['name' => 'Scadenze amministrative'], ['description' => 'Auto']);
    session()->forget(['message', 'errors']);
    $t->actingAs($s->admin)->from('/piani-rate/nuovo')->post(route('admin.gestionale.esercizi.piani-rate.store', [$s->c, $s->e]), [
        'tipo' => $tipo, 'gestione_id' => $s->gestioni['Ordinaria 2026']['g']->id, 'nome' => 'P', 'metodo_distribuzione' => 'tutte_rate', 'numero_rate' => 2,
        'giorno_scadenza' => 30, 'data_prima_scadenza' => '2026-11-30', 'genera_subito' => 1, 'capitoli_ids' => [],
        'capitoli_config' => array_map(fn ($n) => ['id' => $s->voci[$n]['conto']->id, 'importo' => ''], $voci),
        'accetta_scoperti' => true, 'nota_scoperti' => 'Letto e accettato', 'accetta_destinatari' => true, 'nota_destinatari' => 'Letto e accettato',
    ])->assertRedirect();
    $m = session('message');

    return ($m['type'] ?? null) === 'error' ? (string) $m['message'] : null;
}

it('la voce senza tabella: il rifiuto la nomina, con la cifra, e dice di collegarla dal piano dei conti', function () {
    $errore = t4mNessunaQuota($this, fn ($s) => $s->titolare('A', 'ugo')->titolare('B', 'bice')->voce('Ordinaria 2026', 'Fabbisogno scoperto', 183000, []), ['Fabbisogno scoperto']);

    expect($errore)->toContain('Impossibile generare il piano rate: nessuna quota calcolata.')
        ->and($errore)->toContain('La voce «Fabbisogno scoperto» (€ 1.830,00) non è collegata a nessuna tabella millesimale: collegala dal piano dei conti.')
        ->and($errore)->not->toContain('(2) ogni immobile');
});

it('la tabella senza millesimi: il rifiuto nomina la tabella e la voce, e dice di inserirli dalla pagina della tabella', function () {
    $errore = t4mNessunaQuota($this, fn ($s) => $s->titolare('A', 'ugo')->titolare('B', 'bice')->voce('Ordinaria 2026', 'Pulizie scale', 50000, ['Scale' => 100]), ['Pulizie scale']);

    expect($errore)->toContain('La tabella «Scale» non ha millesimi per la voce «Pulizie scale» (€ 500,00): inseriscili dalla pagina delle tabelle millesimali.')
        ->and($errore)->not->toContain('(1) le tabelle');
});

it('le unità senza condòmini: il rifiuto le nomina, e dice di associarli dalla pagina dell\'unità', function () {
    $errore = t4mNessunaQuota($this, fn ($s) => $s->voce('Ordinaria 2026', 'Pulizie', 50000, ['Proprietà' => 100]), ['Pulizie']);

    expect($errore)->toContain('Le unità «Interno A» e «Interno B» non hanno un condòmino attivo per la voce «Pulizie»: associalo dalla pagina dell\'unità.')
        ->and($errore)->not->toContain('(3) ogni voce');
});

it('controprova: con una voce buona accanto il piano si genera', function () {
    expect(t4mNessunaQuota($this, fn ($s) => $s->titolare('A', 'ugo')->titolare('B', 'bice')->voce('Ordinaria 2026', 'Pulizie', 50000, ['Proprietà' => 100])
        ->voce('Ordinaria 2026', 'Fabbisogno scoperto', 183000, []), ['Pulizie', 'Fabbisogno scoperto']))->toBeNull();
});
