<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Exceptions\Gestionale;

use App\Services\Gestionale\Accessori\RegoleDegliEredi;

/**
 * Un incasso che non pagherebbe niente (Coda 1088): il versamento è di € 0,00 e nessun credito copre le rate scelte. Il caso: Rossi ha € 50,00 di credito
 * sull'ordinaria e una rata della straordinaria da € 50,00, versa € 0,00 con «Solo sulla sua gestione»; la quadratura passava (+ € 50,00 − € 50,00) e
 * restavano due scritture vuote. Dal modulo non si raggiunge, perché la pagina spegne «Conferma incasso» senza righe: è una difesa in profondità, come la
 * quadratura. Non resta scritto niente.
 */
class IncassoAVuotoException extends IncassoNonRegistrabileException
{
    /**
     * @param  list<string>  $gestioniDelCredito  con «Solo sulla sua gestione», le gestioni del credito che resta fermo
     * @param  list<string>  $altreGestioni  le gestioni delle rate che quel credito non paga
     */
    public function __construct(protected array $gestioniDelCredito = [], protected array $altreGestioni = [])
    {
        $di = fn (array $n): string => count($n) === 1 ? 'della gestione ' . $n[0] : 'delle gestioni ' . RegoleDegliEredi::elenco($n);
        parent::__construct($gestioniDelCredito !== [] && $altreGestioni !== []
            ? sprintf('Con «Solo sulla sua gestione» il credito %s non paga le rate %s, e il versamento è di € 0,00: l\'incasso non pagherebbe niente. Scrivi la '
                . 'cifra versata, oppure scegli «Anche sulle altre gestioni».', $di(array_values($gestioniDelCredito)), $di(array_values($altreGestioni)))
            : 'Il versamento è di € 0,00 e nessun credito paga le rate scelte: non c\'è niente da registrare.');
    }

    public function campo(): string
    {
        return $this->gestioniDelCredito !== [] && $this->altreGestioni !== [] ? 'credito_fra_gestioni' : 'importo_totale';
    }
}
