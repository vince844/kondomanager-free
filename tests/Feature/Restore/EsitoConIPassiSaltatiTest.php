<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'esito del ripristino dice i passi che la finalizzazione ha saltato (ruoli e permessi, comuni, ATECO) anche a chi non ha ancora fatto
 * l'accesso: dopo il ripristino tutti devono rientrare, e il passo saltato è una cosa da sistemare come la 2FA azzerata. Escono solo i nomi
 * e le conseguenze fisse del programma, riletti dalle chiavi note: una chiave sconosciuta nello stato non passa.
 */

use App\Services\Restore\RestoreMode;
use App\Services\Restore\RestoreState;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

afterEach(function () {
    app(RestoreState::class)->clear();
    app(RestoreMode::class)->exit();
});

test('a un ospite l\'esito porta i passi saltati, con il nome e la conseguenza', function () {
    app(RestoreState::class)->put([
        'uuid' => 'uuid-segreto',
        'phase' => 'completed',
        'outcome' => [
            'passi_saltati' => [
                ['chiave' => 'ruoli_e_permessi', 'nome' => 'altro testo', 'conseguenza' => 'un testo venuto da fuori'],
                ['chiave' => 'chiave_sconosciuta', 'nome' => 'x', 'conseguenza' => 'y'],
            ],
        ],
        'completed_at' => time(),
    ]);

    $this->get('/ripristino/esito')->assertOk()->assertInertia(fn ($page) => $page
        ->component('impostazioni/RestoreResult')
        ->has('restore.outcome.passi_saltati', 1)
        ->where('restore.outcome.passi_saltati.0.chiave', 'ruoli_e_permessi')
        ->where('restore.outcome.passi_saltati.0.nome', 'Ruoli e permessi')
        ->where('restore.outcome.passi_saltati.0.conseguenza', \App\Services\System\SystemFinalizer::PASSI_CHE_SI_SALTANO['ruoli_e_permessi']['conseguenza'])
        ->where('dettaglio', false)
    );
});

test('senza passi saltati l\'esito pubblico resta quello di prima', function () {
    app(RestoreState::class)->put(['uuid' => 'u', 'phase' => 'completed', 'outcome' => [], 'completed_at' => time()]);

    $this->get('/ripristino/esito')->assertOk()->assertInertia(fn ($page) => $page
        ->where('restore.outcome', [])
    );
});

test('dopo «Sblocca» l\'esito dice se il database è stato toccato e se la copia di prima c\'è', function (array $checkpoint, bool $toccato, bool $copia) {
    app(RestoreState::class)->put([
        'uuid' => 'u', 'phase' => 'failed', 'aborted' => true, 'aborted_at' => time(), 'checkpoint' => $checkpoint,
    ]);

    $this->get('/ripristino/esito')->assertOk()->assertInertia(fn ($page) => $page
        ->where('restore.database_toccato', $toccato)
        ->where('restore.con_backup_di_sicurezza', $copia)
    );
})->with([
    'fermo prima del database' => [['safety_uuid' => 'abc'], false, true],
    'database a metà, con la copia' => [['safety_uuid' => 'abc', 'wiped' => true], true, true],
    'database a metà, senza copia' => [['wiped' => true], true, false],
]);
