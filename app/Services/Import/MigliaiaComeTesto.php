<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Import;

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/**
 * Nel CSV, «1.000» resta testo.
 *
 * Il lettore del CSV prende «1.000» per il numero 1 prima che un lettore lo veda, e a quel punto mille euro e un euro sono lo stesso
 * numero. La forma «cifre a gruppi di tre separati dal punto» arriva ai lettori com'è scritta, qualunque sia il separatore del file, e
 * decide chi sa che cosa sta leggendo (`NumeriConIlPunto`): un importo è sempre migliaia, un millesimo dipende dal file.
 */
final class MigliaiaComeTesto extends DefaultValueBinder
{
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value) && NumeriConIlPunto::soloMigliaia($value)) {
            $cell->setValueExplicit(trim($value), DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
