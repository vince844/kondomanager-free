<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Exceptions\Gestionale\ChiusuraRifiutataException;
use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Saldo;
use App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio;

require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';

/**
 * Il riparto di cui il verbale non parla (decisione 1313, 1.13.0-beta.3, tappa 5): con `riparto` = «non detto» la scelta «Riporta il conguaglio» o
 * «Aspetta il riparto» è obbligatoria; «riporta» vale come il riparto approvato, «aspetta» come il riparto «no», e la scelta resta scritta sulla chiusura.
 * «Riporta il conguaglio» dopo un «aspetta» è ammesso con la versione «non detto», e con il riparto «no» no.
 *
 * Il caso di base: Bianchi deve € 300,00 (€ 100,00 di conguaglio e € 200,00 di rate non pagate), Rossi € 100,00.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = be52Utente();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** Il caso con una versione approvata il cui verbale non parla del riparto. */
function ardNonDetto($test): array
{
    $s = chiCaso($test, ['versione' => false]);
    $s['versione'] = cdpVersione($s['e26']->fresh(), ['riparto_approvato' => null]);

    return $s;
}

it('con «il verbale non lo dice» e senza la scelta il riepilogo la chiede e «Approva» si ferma senza scrivere', function () {
    $s = ardNonDetto($this);
    $riporto = ChiusuraDellEsercizio::anteprima($s['c'], $s['e26']->fresh(), chiScelte());
    expect($riporto)->not->toBeNull()->and(array_column($riporto->mancano, 'chiave'))->toBe(['riparto'])
        ->and($riporto->mancano[0]['frase'])->toBe('Il verbale approva il rendiconto e non parla del riparto: scegli se riportare il conguaglio adesso o aspettare il riparto.');

    $prima = chiFoto($s);
    foreach ([chiScelte(), chiScelte(['riparto' => 'forse'])] as $scelte) {
        try {
            ChiusuraDellEsercizio::approva($s['c'], $s['e26']->fresh(), $scelte, $this->user);
            $this->fail('il clic non si è fermato');
        } catch (ChiusuraRifiutataException $e) {
            expect($e->motivo)->toBe('scelte')->and($e->getMessage())->toBe(ChiusuraDellEsercizio::FRASE_DEL_RIPARTO_NON_DETTO)
                ->and(array_column($e->dettagli, 'chiave'))->toBe(['riparto']);
        }
    }
    expect(chiFoto($s))->toEqual($prima)->and(ChiusuraEsercizio::count())->toBe(0)->and($s['e26']->fresh()->stato)->toBe(Esercizio::TERMINATO);
});

it('«Riporta il conguaglio» come scelta vale come il riparto approvato, e la scelta resta sulla chiusura', function () {
    $s = ardNonDetto($this);
    $riporto = ChiusuraDellEsercizio::anteprima($s['c'], $s['e26']->fresh(), chiScelte(['riparto' => 'riporta']));
    expect($riporto->mancano)->toBe([])->and($riporto->totali['riporto'])->toBe(40000);

    $chiusura = chiApprova($this, $s, ['riparto' => 'riporta']);
    expect($chiusura->stato)->toBe(ChiusuraEsercizio::APPROVATA)->and($chiusura->scelte['riparto'])->toBe('riporta')->and($s['e26']->fresh()->stato)->toBe(Esercizio::APPROVATO)
        ->and(chiSaldi($s, 'bianchi'))->toBe([30000])->and(chiSaldi($s, 'rossi'))->toBe([10000]);
});

it('«Aspetta il riparto» vale come il riparto «no»: l\'esercizio è approvato, il conguaglio no, e il riepilogo non ha un riporto', function () {
    $s = ardNonDetto($this);
    expect(ChiusuraDellEsercizio::anteprima($s['c'], $s['e26']->fresh(), chiScelte(['riparto' => 'aspetta'])))->toBeNull();

    $chiusura = chiApprova($this, $s, ['riparto' => 'aspetta']);
    expect($chiusura->stato)->toBe(ChiusuraEsercizio::RIPORTO_RINVIATO)->and($chiusura->scelte['riparto'])->toBe('aspetta')->and($s['e26']->fresh()->stato)->toBe(Esercizio::APPROVATO)
        ->and(Saldo::whereNotNull('chiusura_id')->count())->toBe(0)->and($chiusura->nuovo_esercizio_id)->toBeNull();
});

it('dopo un «aspetta» «Riporta il conguaglio» è ammesso con la versione «non detto», e la chiusura passa ad approvata', function () {
    $s = ardNonDetto($this);
    chiApprova($this, $s, ['riparto' => 'aspetta']);

    $riporto = ChiusuraDellEsercizio::anteprimaDelRiporto($s['c'], $s['e26']->fresh(), chiScelte());
    expect($riporto->mancano)->toBe([])->and($riporto->totali['riporto'])->toBe(40000);

    $chiusura = ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), chiScelte(), $this->user);
    expect($chiusura->stato)->toBe(ChiusuraEsercizio::APPROVATA)->and($chiusura->scelte['riparto'])->toBe('riporta')->and(chiSaldi($s, 'bianchi'))->toBe([30000])
        ->and($chiusura->nuovo_esercizio_id)->toBe((int) $s['e27']->id);
    // E l'esercizio si blocca, come dopo ogni riporto.
    expect(ChiusuraDellEsercizio::blocca($s['c'], $s['e26']->fresh(), $this->user)->stato)->toBe(Esercizio::BLOCCATO);
});

it('con il riparto «no» la scelta non si chiede, non conta, e «Riporta il conguaglio» aspetta la delibera', function () {
    $s = chiCaso($this, ['versione' => false]);
    cdpVersione($s['e26']->fresh(), ['riparto_approvato' => false]);
    expect(ChiusuraDellEsercizio::anteprima($s['c'], $s['e26']->fresh(), chiScelte()))->toBeNull();

    // Una scelta «riporta» mandata per errore con il riparto «no» non riporta niente.
    $chiusura = chiApprova($this, $s, ['riparto' => 'riporta']);
    expect($chiusura->stato)->toBe(ChiusuraEsercizio::RIPORTO_RINVIATO)->and(Saldo::whereNotNull('chiusura_id')->count())->toBe(0);
    try {
        ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), chiScelte(), $this->user);
        $this->fail('il riporto non si è fermato');
    } catch (ChiusuraRifiutataException $e) {
        expect($e->motivo)->toBe('riparto');
    }
});

it('«Annulla» e «Rifai le scelte» rimettono tutto com\'era anche con la scelta del riparto', function () {
    $s = ardNonDetto($this);
    $prima = chiFoto($s);
    chiApprova($this, $s, ['riparto' => 'riporta']);
    ChiusuraDellEsercizio::rifai($s['c'], $s['e26']->fresh(), $this->user);
    expect(chiFoto($s))->toEqual($prima);
    // «Rifai le scelte» ripresenta la scelta di prima: il passo riparte da lì.
    expect(ChiusuraEsercizio::orderByDesc('id')->first()->scelte['riparto'])->toBe('riporta');
});
