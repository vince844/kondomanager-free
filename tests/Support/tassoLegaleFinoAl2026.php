<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il programma com'è prima che un aggiornamento porti il tasso legale del 2027: la tabella di `config/fiscale.php` ferma al 2026. Le prove sul tasso di un
 * anno che manca (la proposta che si ferma, il tasso scritto a mano) usano il 2027 come anno mancante, e il tasso vero è entrato con la 1.13.0-beta.7
 * (Coda 1090): la cifra vera la prova `TassoLegaleDel2027Test`.
 */
function tassoLegaleFinoAl2026(): void
{
    config()->set('fiscale.interessi_legali', array_values(array_filter(
        config('fiscale.interessi_legali'),
        fn (array $riga) => $riga['dal'] < '2027-01-01',
    )));
}
