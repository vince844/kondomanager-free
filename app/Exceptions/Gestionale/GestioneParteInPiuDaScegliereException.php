<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Exceptions\Gestionale;

use App\Helpers\MoneyHelper;

/**
 * Del denaro avanza, senza «Versato da», e le rate che l'incasso paga sono di più gestioni: a quale gestione va la parte in più lo sceglie
 * l'amministratore (decisione 1317 (2): «si chiede solo ciò che il programma non può sapere»). La pagina fa la domanda, con l'ordinaria già
 * proposta, e manda la scelta; una richiesta che non la porta si ferma qui, e la transazione non lascia niente.
 */
class GestioneParteInPiuDaScegliereException extends IncassoNonRegistrabileException
{
    /**
     * @param  int  $parteInPiuCents  quanto avanza, in centesimi
     * @param  list<string>  $gestioniDelleRate  le gestioni delle rate che l'incasso paga
     */
    public function __construct(
        protected int $parteInPiuCents,
        protected array $gestioniDelleRate,
    ) {
        parent::__construct(sprintf(
            'Avanzano %s e le rate sono di più gestioni (%s): scegli a quale va la parte in più.',
            MoneyHelper::format($this->parteInPiuCents),
            implode(', ', $this->gestioniDelleRate),
        ));
    }

    public function campo(): string
    {
        return 'gestione_parte_in_piu_id';
    }
}
