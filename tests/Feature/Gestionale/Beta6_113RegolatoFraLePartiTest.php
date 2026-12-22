<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 1217: un passaggio che sposta le rate di due anni, con il conguaglio regolato fra le parti. Ogni anno conta la sua parte, come con la coppia nei
 * saldi; prima tutta la cifra andava nell'anno dell'atto e l'anno dopo restava senza.
 *
 * Il caso: atto del 20/09/2027 registrato il 10/03/2028, con le rate dei due anni emesse e pagate da Sarti. La coppia del 2027 è 675,30 × 103/365 = 190,56,
 * quella del 2028 tutto l'anno, 675,30. Spese dell'interno 1: € 844,35 nel 2027 (Sarti 262 giorni, 606,08; Dolci 238,27) e € 720,32 nel 2028.
 */

use App\Models\Gestionale\Subentro;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta6_113PassaggiScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    $this->withoutVite();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** Le rate del 2027 e del 2028 emesse e pagate da Sarti, e la vendita del 20/09/2027 registrata il 10/03/2028. */
function rflVenditaSuDueAnni($test, bool $rinuncia): array
{
    $x = PassaggiNelConguaglio::conIl2026Approvato($test, 120000);
    $x->emette($q = $x->piano(2027, 'Rate 2027', '2027-03-10'));
    $x->il('2027-06-05')->incassa('sarti', $q);
    $x->incassa('fusi', $q);
    $x->fattura(2027, 150040, '2027-06-05');
    $x->il('2028-01-12')->apri(2028);
    $x->emette($z = $x->piano(2028, 'Rate 2028', '2028-02-10'));
    $x->il('2028-03-05')->incassa('sarti', $z);
    $x->incassa('fusi', $z);
    $v = $x->il('2028-03-10')->vendita('2027-09-20', $rinuncia ? ['rinuncia_conguaglio' => true, 'nota_conguaglio' => 'Regolato davanti al notaio'] : []);

    return [$x, $v];
}

dataset('i quattro modi', ['coppia nei saldi', 'annullato prima di Approva', 'rinuncia nel modulo', 'annullato dopo Approva']);

it('ogni anno conta la sua parte del conguaglio, scritta o regolata fra le parti', function (string $modo) {
    [$x, $v] = rflVenditaSuDueAnni($this, $modo === 'rinuncia nel modulo');
    if ($modo === 'annullato prima di Approva') {
        $x->annullaConguaglio($v);
    }
    // 606,08 − 675,30 + 190,56 = 121,34 e 238,27 − 190,56 = 47,71: insieme € 169,05, la spesa del 2027 oltre le rate.
    expect([$x->daConguagliare(2027, 'sarti'), $x->daConguagliare(2027, 'dolci')])->toBe([12134, 4771]);
    $x->il('2028-03-20')->approva(2027);
    if ($modo === 'annullato dopo Approva') {
        $x->annullaConguaglio($v);
    }
    // Il 2028 è tutto di Dolci: 720,32 − 675,30 = 45,02. Le rate le ha pagate Sarti, e gliele rende Dolci.
    $x->il('2028-06-10')->fattura(2028, 128000, '2028-06-10');
    expect([$x->daConguagliare(2028, 'sarti'), $x->daConguagliare(2028, 'dolci')])->toBe([0, 4502])
        ->and([$x->riportati(2027, 'sarti'), $x->riportati(2027, 'dolci')])->toBe([12134, 4771]);
    $x->il('2029-01-12')->apri(2029);
    $x->il('2029-02-20')->approva(2028);
    // Con la coppia nei saldi restano le sue righe, 190,56 + 675,30 = € 865,86 da Dolci a Sarti; regolata fra le parti, al condominio non risulta.
    $coppia = $modo === 'coppia nei saldi' ? 86586 : 0;
    expect($x->devono(['sarti', 'dolci']))->toBe(['sarti' => 12134 - $coppia, 'dolci' => 9273 + $coppia]);
})->with('i quattro modi');

it('il registro conserva la cifra di sempre e, accanto, le righe per esercizio, uguali con la rinuncia e con l\'annullamento', function () {
    $righe = function (bool $rinuncia) {
        [$x, $v] = rflVenditaSuDueAnni($this, $rinuncia);
        if (! $rinuncia) {
            $x->annullaConguaglio($v);
        }
        $registro = $v->fresh()->registro;
        expect($registro['regolato_fuori'])->toBe([['gestione_id' => $x->g(), 'gestione' => 'Ordinaria', 'importo' => 86586, 'persone' => [['anagrafica_id' => $x->id('dolci'), 'nome' => 'Dolci', 'importo' => 86586]]]]);
        $chi = [$x->id('sarti') => 'sarti', $x->id('dolci') => 'dolci'];
        $anni = [$x->e[2027]->id => 2027, $x->e[2028]->id => 2028];

        return array_map(fn (array $r) => [$chi[$r['anagrafica_id']], $r['importo'], $anni[$r['esercizio_id']], $anni[$r['esercizio_origine_id']] ?? null], $registro['regolato_per_esercizio']);
    };
    $attese = [['sarti', -19056, 2028, 2027], ['dolci', 19056, 2028, 2027], ['sarti', -67530, 2028, null], ['dolci', 67530, 2028, null]];
    expect($righe(true))->toBe($attese)->and($righe(false))->toBe($attese);
});

it('un registro di prima senza le righe per esercizio: su due anni la cifra non si divide e il conguaglio si fa a mano, su un anno solo vale come prima', function () {
    [$x, $v] = rflVenditaSuDueAnni($this, true);
    $registro = $v->registro;
    unset($registro['regolato_per_esercizio']);
    DB::table('subentri')->where('id', $v->id)->update(['registro' => json_encode($registro)]);
    $x->il('2028-06-10')->fattura(2028, 128000, '2028-06-10');
    foreach ([2027, 2028] as $anno) {
        foreach (['sarti', 'dolci'] as $chi) {
            expect($x->conguaglio($anno, $chi))->toMatchArray(['conguaglio' => null, 'saldo' => null])
                ->and($x->conguaglio($anno, $chi)['non_disponibile'])->toBe('Il conguaglio del passaggio è regolato fra le parti e riguarda le rate di più esercizi, ma il registro di questo passaggio, '
                    . 'scritto da una versione più vecchia del programma, ha una cifra sola: il conguaglio di queste persone su questa unità si fa a mano.');
        }
    }
});

it('un registro di prima con le rate di un anno solo: la cifra vale in quell\'anno', function () {
    $x = PassaggiNelConguaglio::conIl2026Approvato($this, 120000);
    $x->emette($q = $x->piano(2027, 'Rate 2027', '2027-03-10'));
    $x->il('2027-10-05')->fattura(2027, 150040, '2027-06-05');
    $v = $x->vendita('2027-09-20', ['rinuncia_conguaglio' => true, 'nota_conguaglio' => 'Regolato davanti al notaio']);
    $registro = $v->registro;
    expect([$x->daConguagliare(2027, 'sarti'), $x->daConguagliare(2027, 'dolci')])->toBe([12134, 4771]);
    unset($registro['regolato_per_esercizio']);
    DB::table('subentri')->where('id', $v->id)->update(['registro' => json_encode($registro)]);
    expect([$x->daConguagliare(2027, 'sarti'), $x->daConguagliare(2027, 'dolci')])->toBe([12134, 4771]);
    // Il piano del 2028 nato dopo il passaggio è già di Dolci: il passaggio non lo riguarda.
    $x->il('2028-01-12')->apri(2028);
    $x->emette($x->piano(2028, 'Rate 2028', '2028-02-10', 4, ['accetta_destinatari' => true, 'nota_destinatari' => 'Letto: piano della prova']));
    expect([$x->daConguagliare(2027, 'sarti'), $x->daConguagliare(2027, 'dolci'), $x->daConguagliare(2028, 'sarti'), $x->daConguagliare(2028, 'dolci')])->toBe([12134, 4771, 0, -67530]);
});
