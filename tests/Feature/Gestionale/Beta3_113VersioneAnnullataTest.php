<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Gestionale\RendicontoVersione;
use App\Services\Gestionale\ConsuntivoPerPersona;
use App\Services\Gestionale\VersioniDelRendiconto;
use Illuminate\Validation\ValidationException;

/**
 * La versione con l'approvazione annullata e il riporto già scritto (1.13.0-beta.3, tappa 4a): un'altra versione non si approva finché il riporto c'è;
 * `dividiInquilinoSenzaRate` è pubblico e puro; le cifre senza chiusure restano le stesse.
 */

require_once __DIR__.'/Beta3_113StagioneScenario.php';
require_once __DIR__.'/../../Support/Gestionale/ChiusuraDiProva.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

it('con il riporto scritto non si approva un\'altra versione, e la frase dice l\'anno', function () {
    $s = bstCaso($this);
    $v = cdpVersione($s['e26']);
    $this->travelTo('2027-01-10 10:00:00');
    cdpChiusura($s['e26'], $s['e27'], ['versione_id' => $v->id]);

    $frase = VersioniDelRendiconto::fraseDelRiportoGiaScritto((int) $s['e26']->id);
    expect($frase)->toContain('2026')->and($frase)->toContain('Annulla l\'approvazione');

    $altra = cdpVersione($s['e26'], ['stato' => RendicontoVersione::PRESENTATA, 'data_delibera' => null, 'riparto_approvato' => null]);
    expect(fn () => app(VersioniDelRendiconto::class)->approva($altra, ['data_delibera' => '2027-01-10', 'riparto_approvato' => true], null, null))
        ->toThrow(ValidationException::class);
});

it('una versione annullata si legge con il suo stato e non si approva', function () {
    $s = bstCaso($this);
    $v = cdpVersione($s['e26']);
    $v->forceFill(['stato' => RendicontoVersione::ANNULLATA, 'annullata_il' => now(), 'motivo_annullamento' => 'errore'])->save();
    expect($v->fresh()->stato)->toBe('annullata')->and(VersioniDelRendiconto::fraseDelRiportoGiaScritto((int) $s['e26']->id))->toBeNull();
});

it('dividiInquilinoSenzaRate è pura: stessi centesimi, la somma torna e «Al condominio» lascia tutto all\'inquilino', function () {
    $voci = [10 => 10001, 11 => 5000];
    $r = ConsuntivoPerPersona::dividiInquilinoSenzaRate($voci, [7 => 60.0, 8 => 40.0], 'a_chi_ha_le_rate', null);
    expect($r)->toBe(ConsuntivoPerPersona::dividiInquilinoSenzaRate($voci, [7 => 60.0, 8 => 40.0], 'a_chi_ha_le_rate', null))
        ->and(array_sum($r['inquilino']) + array_sum(array_map('array_sum', $r['a_chi'])))->toBe(15001);
    $tutto = ConsuntivoPerPersona::dividiInquilinoSenzaRate($voci, [7 => 100.0], \App\Models\Gestionale\SceltaInquilinoSenzaRate::AL_CONDOMINIO, null);
    expect($tutto['inquilino'])->toBe($voci)->and($tutto['a_chi'])->toBe([]);
});
