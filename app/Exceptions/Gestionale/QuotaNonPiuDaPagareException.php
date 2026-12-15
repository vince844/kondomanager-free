<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Exceptions\Gestionale;

use App\Helpers\MoneyHelper;
use App\Services\Subentro\FrasiObbligati;

/**
 * La riga dell'incasso è una quota del pagante che adesso non chiede più niente (Coda 1088): il piano è cambiato dopo che la pagina si è aperta (ridiviso,
 * per esempio), e la quota vale € 0,00. Prima di questa eccezione il rifiuto era quello del debito di un altro (`DebitoNonDelPaganteException`), che
 * mandava a cambiare il pagante: sbagliato, perché la quota è proprio sua. Non resta scritto niente.
 */
class QuotaNonPiuDaPagareException extends IncassoNonRegistrabileException
{
    public function __construct(string $numeroRata, string $pagante)
    {
        parent::__construct(sprintf('La rata n.%s non chiede più niente %s: la sua quota adesso è %s, cambiata dopo che hai aperto la pagina. Ricaricala: le rate '
            . 'da pagare saranno quelle di adesso.', $numeroRata, FrasiObbligati::a($pagante), MoneyHelper::format(0)));
    }

    public function campo(): string
    {
        return 'dettaglio_pagamenti';
    }
}
