<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 1 — le guardie del gruppo C della tabella stato × azione: ogni `=== 'chiuso'` sullo stato di un esercizio diventa
 * `chiusoAllaScrittura()` (approvato o bloccato), perché dopo la migrazione `chiuso` non c'è più e un confronto con lui non scatterebbe mai.
 *
 * La prova legge il codice: in `app/` la parola `'chiuso'` resta solo dove non è lo stato di un esercizio, file per file con quante volte: i piani
 * (approvato, emesso, chiuso), le assemblee e il seguito delle delibere, una chiave di un array o un alias di una query, lo stato del periodo calcolato
 * dalle date (gruppo G), l'etichetta delle righe vecchie del registro delle modifiche. E una guardia per comportamento: lo storno di un incasso vale dalla
 * sua data in un terminato, da oggi in un approvato o bloccato.
 *
 * Che cosa non copre: le regole dei singoli punti (che cosa si fa in un terminato, nella tappa 2) e le frasi delle guardie, che dicono ancora «chiuso».
 */

use App\Actions\Gestionale\Movimenti\StornoIncassoRateAction;
use App\Enums\NaturaStorno;
use App\Models\Condominio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/** Dove `'chiuso'` resta, e perché. */
const GCS_CHIUSO_CHE_RESTA = [
    'app/Services/Assemblee/PassiDellAssemblea.php' => [26, 'lo stato dei passi dell\'assemblea'],
    'app/Services/Assemblee/Seguito/SeguitoDelleDelibere.php' => [2, 'lo stato dei passi del seguito delle delibere'],
    'app/Services/Gestionale/Inbox/StatisticheDellInbox.php' => [2, 'lo stato di un compito di «Da fare» nelle statistiche'],
    'app/Models/Gestionale/Conto.php' => [3, 'gli stati di un piano rate che fermano l\'importo della voce'],
    'app/Http/Resources/Gestionale/PianiDeiConti/Conti/ContoResource.php' => [1, 'gli stati di un piano rate'],
    'app/Services/Subentro/VociDaSpostare.php' => [2, 'gli stati di un piano rate'],
    'app/Http/Controllers/Gestionale/Movimenti/IncassoRateController.php' => [3, 'la chiave dell\'impronta della pagina degli incassi, e se chi guarda ha chiuso il riquadro dei versamenti fuori dall\'ordine delle date (Coda 1092)'],
    'app/Http/Controllers/Gestionale/Movimenti/FatturaPassivaController.php' => [1, 'l\'alias di una somma nella query delle allocazioni'],
    'app/Services/Gestionale/ConguaglioDelRendiconto.php' => [1, 'la chiave «chiuso» del foglio del conguaglio, che ora dice «chiuso alla scrittura»'],
    'app/Services/Gestionale/Esercizi/RegistrazioniDelNuovoPeriodo.php' => [1, 'il motivo dello spostamento quando l\'esercizio che finisce è chiuso alla scrittura, approvato o bloccato (1219)'],
    'app/Services/Gestionale/RiepilogoFinanziarioService.php' => [2, 'lo stato del periodo calcolato dalle date (gruppo G)'],
    'app/Services/Gestionale/LiquiditaVincolataService.php' => [2, 'lo stato del periodo calcolato dalle date (gruppo G)'],
    'app/Services/Gestionale/StatoPatrimonialePaginaService.php' => [3, 'lo stato del periodo calcolato dalle date (gruppo G)'],
    'app/Services/Gestionale/RegistroContabilitaService.php' => [3, 'lo stato del periodo calcolato dalle date (gruppo G)'],
    'app/Services/RegistroModifiche/Schede/EsercizioNelRegistro.php' => [1, 'l\'etichetta delle righe del registro scritte prima dei quattro momenti'],
];

it('in app/ «chiuso» non è più lo stato di un esercizio: resta solo dove vuol dire altro', function () {
    $trovati = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->getExtension() !== 'php') {
            continue;
        }
        $n = preg_match_all('/[\'"]chiuso[\'"]/', (string) file_get_contents($f->getPathname()));
        if ($n > 0) {
            $trovati[str_replace(base_path() . '/', '', $f->getPathname())] = $n;
        }
    }
    ksort($trovati);
    $attesi = array_map(fn (array $voce) => $voce[0], GCS_CHIUSO_CHE_RESTA);
    ksort($attesi);

    expect($trovati)->toBe($attesi);
});

it('lo storno di un errore di registrazione vale dalla sua data in un esercizio terminato, dal primo giorno dell\'in corso in uno approvato o bloccato', function (string $stato, array $atteso) {
    $c = Condominio::factory()->create();
    foreach ([2025 => $stato, 2026 => 'aperto'] as $anno => $s) {
        DB::table('esercizi')->insert(['condominio_id' => $c->id, 'nome' => "Esercizio {$anno}", 'data_inizio' => "{$anno}-01-01", 'data_fine' => "{$anno}-12-31",
            'stato' => $s, 'created_at' => now(), 'updated_at' => now()]);
    }

    expect(StornoIncassoRateAction::valeDal($c->id, NaturaStorno::ERRORE_REGISTRAZIONE, '2025-06-30', '2026-03-01'))->toBe($atteso);
})->with([
    'terminato' => ['terminato', ['vale_dal' => '2025-06-30', 'esercizio_chiuso' => false]],
    // Decisione 1096 (tappa 2): l'in corso al suo primo giorno, non più oggi.
    'approvato' => ['approvato', ['vale_dal' => '2026-01-01', 'esercizio_chiuso' => true]],
    'bloccato' => ['bloccato', ['vale_dal' => '2026-01-01', 'esercizio_chiuso' => true]],
]);
