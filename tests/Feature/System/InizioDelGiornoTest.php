<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * `DateHelper::inizioDelGiorno()`: la mezzanotte di Roma di un giorno, in UTC. È il confine dei filtri «Dal» e «Al» dei registri (email ed errori), e poi
 * di utenti, commenti e allegati; che le pagine lo usino lo dicono le loro prove (`LogsFiltriTest`, `SchedaErroriTest`; con le tappe di quelle pagine
 * della 1.13.0-beta.5, `RegistrazioneNellElencoUtentiTest`, `CommentiPaginaTest`, `AllegatiPaginaTest`).
 */

use App\Helpers\DateHelper;

it('la mezzanotte di Roma scritta in UTC', function (string $giorno, int $piu, string $utc) {
    config(['app.timezone' => 'UTC', 'app.user_timezone' => 'Europe/Rome']);

    expect(DateHelper::inizioDelGiorno($giorno, $piu)->format('Y-m-d H:i:s e'))->toBe($utc . ' UTC');
})->with([
    'd\'inverno, un\'ora prima' => ['2026-12-10', 0, '2026-12-09 23:00:00'],
    'd\'estate, due ore prima' => ['2026-07-01', 0, '2026-06-30 22:00:00'],
    'il giorno dopo, per «Al»' => ['2026-07-31', 1, '2026-07-31 22:00:00'],
    'il giorno che torna l\'ora solare ne dura venticinque' => ['2026-10-25', 1, '2026-10-25 23:00:00'],
    'il giorno dell\'ora legale ne dura ventitré' => ['2026-03-29', 1, '2026-03-29 22:00:00'],
    'un istante con il fuso vale per il giorno di Roma' => ['2026-06-30T22:30:00Z', 0, '2026-06-30 22:00:00'],
]);
