<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Che cosa manda il cruscotto di una voce del preventivo che i piani rate non chiedono, o chiedono in parte.
 *
 * A gennaio «Spese generali», € 1.200,00, senza un piano rate e senza una spesa: `is_sforo` è falso e `in_parte` anche, e la pagina scrive «Senza piano rate»
 * (`DashboardSpesaNegativaCasiInPiu.test.ts`), non «Sforo aperto». Con un piano rate da € 800,00 mancano € 400,00, e la pagina dice che ne manca una parte.
 */

use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/Beta53SpesaNegativaScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = b52tAdmin();
    b52tSqliteJson();
});

/** La voce «Spese generali» fra quelle non coperte del cruscotto. */
function b7vspVoce($test, array $s): ?array
{
    $voce = collect(b53snCruscotto($test, $s)['orfani'])->firstWhere('id', $s['generali']->id);

    return $voce === null ? null : ['importo' => $voce['importo'], 'is_sforo' => $voce['is_sforo'], 'in_parte' => $voce['in_parte'], 'strategia' => $voce['strategia']];
}

it('senza un piano rate la voce non è uno sforo; con un piano che ne chiede una parte resta la cifra che manca; coperta, non c\'è più', function () {
    $s = b53snBase($this);
    expect(b7vspVoce($this, $s))->toBe(['importo' => 120000, 'is_sforo' => false, 'in_parte' => false, 'strategia' => 'nessuna']);

    $id = $s['generali']->id;
    b52tPiano($this, $s, ['capitoli_ids' => [$id], 'capitoli_config' => [['id' => $id, 'importo' => '800,00', 'note' => '']]], 'Primo semestre');
    expect(b7vspVoce($this, $s))->toBe(['importo' => 40000, 'is_sforo' => false, 'in_parte' => true, 'strategia' => 'nessuna']);

    b52tPiano($this, $s, ['capitoli_ids' => [$id], 'capitoli_config' => [['id' => $id, 'importo' => '400,00', 'note' => '']]], 'Secondo semestre');
    expect(b7vspVoce($this, $s))->toBeNull();
});
