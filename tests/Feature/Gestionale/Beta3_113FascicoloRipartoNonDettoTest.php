<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\RendicontoVersione;
use App\Services\Gestionale\Debiti\FascicoloLegale;
use Illuminate\Support\Facades\DB;

/**
 * Decisione 1313 (4): il fascicolo per il legale avvisa l'amministratore, nella finestra e non nell'indice del legale, quando una rata scelta nasce da un
 * conguaglio riportato con il verbale che non parla del riparto. Il legame è quello della chiusura: la quota della rata con `chiusura_id`.
 */

require_once __DIR__ . '/FascicoloLegaleScenario.php';
require_once __DIR__ . '/../../Support/Gestionale/ChiusuraDiProva.php';

beforeEach(function () {
    $this->user = smaUtente();
    $this->withoutVite();
});

/** La chiusura del 2025 portata nella rata 3 di Rossi, con il verbale che dice del riparto `$riparto` (null: non lo dice). */
function frnScenario($test, ?bool $riparto, bool $riportata = true): array
{
    $s = fslScenario($test);
    $v = fslRendiconto($s, $s['e2025'], RendicontoVersione::APPROVATA);
    $v->forceFill(['riparto_approvato' => $riparto])->save();
    $chiusura = cdpChiusura($s['e2025'], $s['e'], ['versione_id' => $v->id, 'stato' => $riportata ? ChiusuraEsercizio::APPROVATA : ChiusuraEsercizio::RIPORTO_RINVIATO]);
    [$rata, $unita] = explode('|', fslChiavi($s, 'rossi', [3])[0]);
    DB::table('rate_quote')->where('rata_id', (int) $rata)->where('anagrafica_id', $s['persone']['rossi']->id)->update(['chiusura_id' => $chiusura->id]);
    $s['chiusura'] = $chiusura;

    return $s;
}

it('la rata portata dalla chiusura con il verbale che non parla del riparto ha l\'avviso, con la sua rata e la frase della decisione', function () {
    $s = frnScenario($this, null);
    $a = fslAnteprima($this, $s, 'rossi');

    expect($a['avvisi'])->toHaveCount(1)->and($a['avvisi'][0]['frase'])->toBe(FascicoloLegale::FRASE_RIPARTO_NON_DETTO)
        ->and($a['avvisi'][0]['parte'])->toBeNull()->and($a['avvisi'][0]['rate'])->toBe(fslChiavi($s, 'rossi', [3]))
        ->and($a['avvisi'][0]['frase'])->toContain('art. 63 disp. att. c.c.');
});

it('con il riparto approvato, o non approvato, o con un\'altra persona, non c\'è l\'avviso', function () {
    foreach ([true, false] as $riparto) {
        $s = frnScenario($this, $riparto);
        expect(fslAnteprima($this, $s, 'rossi')['avvisi'])->toBe([]);
    }
    $s = frnScenario($this, null);
    expect(fslAnteprima($this, $s, 'bianchi')['avvisi'])->toBe([]);
});

it('una chiusura non riportata non porta l\'avviso, e l\'indice del legale non lo dice', function () {
    $s = frnScenario($this, null, false);
    expect(fslAnteprima($this, $s, 'rossi')['avvisi'])->toBe([]);

    $s = frnScenario($this, null);
    fslSenzaPdftotext($this);
    [, $file] = fslScarica($this, $s, 'rossi');
    expect(fslTesto($file['00 Indice.pdf']))->not->toContain('art. 63');
});
