<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.4, Coda 1097: dalla 1.13.0-beta.2 la pagina dei saldi mostra anche un esercizio terminato, scelto con il suo pulsante (decisione 1105).
 * Le frasi dei passaggi e del defunto nel piano lo dicono, e `FermataDopoScrivi::fuoriDalWallet` vuol dire una cosa sola: le righe che la pagina non
 * mostra. Dove scrive la porta del saldo legato, e il doppione che conta, resta l'esercizio in corso: `fuoriDallEsercizioInCorso`.
 * Cifre in centesimi; segno positivo = debito.
 *
 * Non copre: le frasi intere dei passaggi, che le prove della 1.12 (Beta53, Beta60, Beta1_112) controllano con il testo nuovo.
 */

use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestione;
use App\Models\Immobile;
use App\Models\Saldo;
use App\Services\Subentro\DefuntoNelPiano;
use App\Services\Subentro\FermataDopoScrivi;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta52VoceEntrataScenari.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Un condominio con il 2025 approvato, il 2026 terminato e il 2027 in corso, e una riga di € 50,00 per Ada in ognuno, più una del 2026 già presa da
 * un piano. Le righe si scrivono con gli esercizi aperti; gli stati si mettono dopo, come li lascia la strada della chiusura.
 */
function stnCaso(): array
{
    $c = Condominio::factory()->create();
    $g = Gestione::factory()->create(['condominio_id' => $c->id, 'nome' => 'Gestione ordinaria', 'tipo' => 'ordinaria']);
    $ada = Anagrafica::forceCreate(['nome' => 'Ada', 'email' => 'stn-ada@test.it', 'indirizzo' => 'Via Roma 1']);
    $u = Immobile::create(['condominio_id' => $c->id, 'tipo' => 'appartamento', 'codice_immobile' => 'STN-1', 'nome' => 'Interno 1', 'interno' => '1']);
    $es = [];
    $r = [];
    foreach ([2025, 2026, 2027] as $anno) {
        $es[$anno] = Esercizio::factory()->create(['condominio_id' => $c->id, 'nome' => "Esercizio {$anno}", 'data_inizio' => "{$anno}-01-01", 'data_fine' => "{$anno}-12-31", 'stato' => 'aperto']);
        $r[$anno] = Saldo::create(['esercizio_id' => $es[$anno]->id, 'condominio_id' => $c->id, 'anagrafica_id' => $ada->id, 'immobile_id' => $u->id, 'gestione_id' => $g->id,
            'saldo_iniziale' => 5000, 'origine' => 'importato', 'is_applicato' => false]);
    }
    $r['2026_preso'] = Saldo::create(['esercizio_id' => $es[2026]->id, 'condominio_id' => $c->id, 'anagrafica_id' => $ada->id, 'immobile_id' => $u->id, 'gestione_id' => $g->id,
        'saldo_iniziale' => 5000, 'origine' => 'importato', 'is_applicato' => true]);
    DB::table('esercizi')->where('id', $es[2025]->id)->update(['stato' => Esercizio::APPROVATO]);
    DB::table('esercizi')->where('id', $es[2026]->id)->update(['stato' => Esercizio::TERMINATO]);

    return ['c' => $c, 'es' => $es, 'r' => $r];
}

/** Gli id, in ordine, per confrontare due elenchi di righe. */
function stnId($righe): array
{
    return $righe->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
}

/** Un metodo privato di `DefuntoNelPiano`, per le due regole che la voce del defunto usa e che una generazione del 2026 terminato non raggiunge. */
function stnDefunto(string $metodo, ...$argomenti): mixed
{
    return (new ReflectionMethod(DefuntoNelPiano::class, $metodo))->invoke(null, ...$argomenti);
}

it('la pagina dei saldi mostra l\'in corso e il terminato: fuori resta solo l\'approvato; la porta scrive nell\'in corso, e fuori da quello restano l\'approvato e il terminato', function () {
    $s = stnCaso();
    $tutte = Saldo::whereIn('id', collect($s['r'])->pluck('id'))->get();

    expect(stnId(FermataDopoScrivi::fuoriDalWallet($tutte)))->toBe([$s['r'][2025]->id])
        ->and(stnId(FermataDopoScrivi::fuoriDallEsercizioInCorso($tutte)))->toBe(stnId(collect([$s['r'][2025], $s['r'][2026], $s['r']['2026_preso']])));
});

it('senza un esercizio aperto la pagina dei saldi non si apre: per tutte e due le regole nessuna riga è dentro', function () {
    $s = stnCaso();
    DB::table('esercizi')->where('id', $s['es'][2027]->id)->update(['stato' => Esercizio::TERMINATO]);
    $tutte = Saldo::whereIn('id', collect($s['r'])->pluck('id'))->get();

    expect(stnId(FermataDopoScrivi::fuoriDalWallet($tutte)))->toBe(stnId($tutte))
        ->and(stnId(FermataDopoScrivi::fuoriDallEsercizioInCorso($tutte)))->toBe(stnId($tutte));
});

it('una serie si toglie dal Wallet se le sue righe stanno nell\'in corso, o nel terminato senza un piano che le abbia prese; non con una riga dell\'approvato', function () {
    $s = stnCaso();
    $serie = fn (...$chiavi) => Saldo::whereIn('id', array_map(fn ($k) => $s['r'][$k]->id, $chiavi))->get();

    expect(stnDefunto('siTolgonoDalWallet', $serie(2027)))->toBeTrue()
        ->and(stnDefunto('siTolgonoDalWallet', $serie(2026)))->toBeTrue()
        ->and(stnDefunto('siTolgonoDalWallet', $serie(2027, 2026)))->toBeTrue()
        // Preso da un piano, nel terminato si corregge dal piano (`Saldo::fraseDellEsercizio`): dal Wallet no.
        ->and(stnDefunto('siTolgonoDalWallet', $serie('2026_preso')))->toBeFalse()
        ->and(stnDefunto('siTolgonoDalWallet', $serie(2026, '2026_preso')))->toBeFalse()
        ->and(stnDefunto('siTolgonoDalWallet', $serie(2025)))->toBeFalse()
        ->and(stnDefunto('siTolgonoDalWallet', $serie(2027, 2025)))->toBeFalse();

    // Le stesse regole della porta: dal Wallet la riga libera del terminato si toglie, quella presa e quella dell'approvato no.
    $utente = be52Utente();
    // La riga applicata si ferma al lucchetto, quella dell'approvato alla frase dell'esercizio.
    $this->actingAs($utente)->from('/saldi')->delete(route('admin.gestionale.saldi.destroy', [$s['c'], $s['r']['2026_preso']]))->assertForbidden();
    $this->actingAs($utente)->from('/saldi')->delete(route('admin.gestionale.saldi.destroy', [$s['c'], $s['r'][2025]]))->assertSessionHasErrors('saldo');
    expect(Saldo::find($s['r']['2026_preso']->id))->not->toBeNull()->and(Saldo::find($s['r'][2025]->id))->not->toBeNull();
    $this->actingAs($utente)->from('/saldi')->delete(route('admin.gestionale.saldi.destroy', [$s['c'], $s['r'][2026]]))->assertSessionHasNoErrors();
    expect(Saldo::find($s['r'][2026]->id))->toBeNull();
});

it('la frase del defunto nel piano: i saldi del terminato si vedono scegliendolo, quelli dell\'approvato non compaiono', function () {
    expect(stnDefunto('nonNelWallet', ['righe' => 1, 'esercizi' => ['Esercizio 2025'], 'righe_terminati' => 2, 'terminati' => ['Esercizio 2026']]))
        ->toBe('I saldi dell\'esercizio «Esercizio 2026» si vedono in «Saldi iniziali» scegliendo «Esercizio 2026, terminato»: il piano li assorbe, perché prende i saldi della gestione di ogni esercizio.'
            .' Il saldo dell\'esercizio «Esercizio 2025» non compare in «Saldi iniziali», che mostra l\'esercizio in corso e, a scelta, i terminati: il piano lo assorbe lo stesso, perché prende i saldi della gestione di ogni esercizio.')
        ->and(stnDefunto('nonNelWallet', ['righe' => 0, 'esercizi' => [], 'righe_terminati' => 1, 'terminati' => ['Esercizio 2026']]))
        ->toBe('Il saldo dell\'esercizio «Esercizio 2026» si vede in «Saldi iniziali» scegliendo «Esercizio 2026, terminato»: il piano lo assorbe, perché prende i saldi della gestione di ogni esercizio.')
        ->and(stnDefunto('nonNelWallet', ['righe' => 0, 'esercizi' => [], 'righe_terminati' => 0, 'terminati' => []]))->toBe('');
});
