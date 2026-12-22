<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 1215: le righe che un passaggio scrive nel nuovo anno per i giorni di un anno già approvato («Pareggia i giorni» della vendita, «Passano agli eredi»
 * della successione registrata tardi) non sono rate dell'anno in cui sono scritte. Il conguaglio di quell'anno non le conta fra le quote: prima le contava, e
 * con «Approva il 2027» le rendeva a chi le aveva pagate.
 *
 * Il caso: il 2026 approvato con la spesa di € 1.400,00, di Sarti € 787,85 contro € 675,30 di rate, conguaglio € 112,55. L'unità passa a Dolci il 10/10/2026,
 * registrato nel 2027: 83 giorni su 365. Nel 2027 la spesa dell'interno 1 è € 844,35, tutta di Dolci.
 */

use App\Models\Gestionale\Subentro;

require_once __DIR__ . '/Beta6_113PassaggiScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    $this->withoutVite();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** Il 2027 con le rate emesse e non pagate, e la fattura di € 1.500,40. */
function gpcNel2027($test): PassaggiNelConguaglio
{
    $x = PassaggiNelConguaglio::conIl2026Approvato($test, 140000);
    $x->emette($x->piano(2027, 'Rate 2027', '2027-03-10'));
    $x->il('2027-05-05')->fattura(2027, 150040, '2027-05-05');

    return $x;
}

it('«Pareggia i giorni» della vendita resta dopo «Approva il 2027»: € 179,15 da Dolci a Sarti', function () {
    $x = gpcNel2027($this);
    $x->vendita('2026-10-10', ['giorni_dell_anno_chiuso' => 'pareggia']);
    // 787,85 × 83/365 = 179,15: Sarti 112,55 − 179,15 = −66,60.
    expect($x->deve('sarti'))->toBe(-6660);

    // Nel conguaglio del 2027 le rate sono € 675,30, passate a Dolci con la coppia del passaggio, e i € 179,15 non sono fra le quote.
    expect($x->conguaglio(2027, 'sarti')['b'])->toMatchArray(['quote' => 67530, 'coppie' => -67530, 'totale' => 0])
        ->and($x->conguaglio(2027, 'dolci')['b'])->toMatchArray(['quote' => 0, 'coppie' => 67530, 'totale' => 67530])
        ->and([$x->daConguagliare(2027, 'sarti'), $x->daConguagliare(2027, 'dolci')])->toBe([0, 16905])
        // Il saldo della riga continua a dire tutto ciò che la persona deve, i giorni del 2026 compresi.
        ->and([$x->conguaglio(2027, 'sarti')['saldo'], $x->conguaglio(2027, 'dolci')['saldo']])->toBe([-6660, 102350]);

    $x->chiudeIl(2027);
    expect($x->devono(['sarti', 'dolci']))->toBe(['sarti' => -6660, 'dolci' => 102350]);
});

it('i giorni «restano com\'è»: niente cambia, il 2027 è tutto di Dolci', function () {
    $x = gpcNel2027($this);
    $x->vendita('2026-10-10', ['giorni_dell_anno_chiuso' => 'restano']);
    $x->chiudeIl(2027);
    expect($x->devono(['sarti', 'dolci']))->toBe(['sarti' => 11255, 'dolci' => 84435]);
});

it('«Pareggia i giorni» già preso dal piano 2027 e pagato da Dolci: il conguaglio del 2027 non lo rende', function () {
    $x = PassaggiNelConguaglio::conIl2026Approvato($this, 140000);
    $x->il('2027-03-01')->vendita('2026-10-10', ['giorni_dell_anno_chiuso' => 'pareggia']);
    $q = $x->piano(2027, 'Rate 2027', '2027-03-20', 4, ['accetta_destinatari' => true, 'nota_destinatari' => 'Letto: piano della prova']);
    expect([$x->quota($q, 'dolci'), $x->quota($q, 'sarti')])->toBe([85445, -6660]);
    $x->emette($q);
    $x->il('2027-05-05')->incassa('dolci', $q);
    $x->fattura(2027, 150040, '2027-05-05');

    expect([$x->daConguagliare(2027, 'sarti'), $x->daConguagliare(2027, 'dolci')])->toBe([0, 16905]);
    $x->chiudeIl(2027);
    // Dolci ha pagato € 675,30 di rate e € 179,15 dei giorni: della spesa del 2027 restano 844,35 − 675,30 = € 169,05.
    expect($x->devono(['sarti', 'dolci']))->toBe(['sarti' => -6660, 'dolci' => 16905]);
});

it('la successione registrata tardi, «Passano agli eredi»: € 153,56 restano a carico degli eredi dopo «Approva il 2027»', function () {
    $x = gpcNel2027($this);
    $x->successione('2026-10-10', Subentro::ARRETRATO_AL_DEFUNTO, ['spese_dopo_il_decesso' => 'agli_eredi']);
    // Le rate del 2026, 675,30 × 83/365 = 153,56: Sarti 112,55 − 153,56 = −41,01.
    expect($x->deve('sarti'))->toBe(-4101)
        ->and([$x->daConguagliare(2027, 'sarti'), $x->daConguagliare(2027, 'dolci')])->toBe([0, 16905]);
    $x->chiudeIl(2027);
    expect($x->devono(['sarti', 'dolci']))->toBe(['sarti' => -4101, 'dolci' => 99791]);
});

it('la successione registrata tardi, «Restano al defunto»: € 112,55 a Sarti, il 2027 a Dolci', function () {
    $x = gpcNel2027($this);
    $x->successione('2026-10-10', Subentro::ARRETRATO_AL_DEFUNTO, ['spese_dopo_il_decesso' => 'restano']);
    $x->chiudeIl(2027);
    expect($x->devono(['sarti', 'dolci']))->toBe(['sarti' => 11255, 'dolci' => 84435]);
});
