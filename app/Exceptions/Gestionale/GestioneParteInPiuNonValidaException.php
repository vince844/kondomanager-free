<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Exceptions\Gestionale;

use App\Services\Gestionale\Accessori\RegoleDegliEredi;

/**
 * La gestione scelta per la parte in più non è fra quelle delle rate del pagante che l'incasso paga.
 *
 * Senza «Versato da» la parte in più resta credito del pagante, sull'ultima sua quota toccata dall'incasso; con più gestioni l'amministratore dice in
 * quale. Il credito nasce su una quota del pagante che l'incasso ha pagato: una gestione che non paga, o che è solo quella del debito ereditato, non ha una
 * quota dove farlo nascere, e ripiegare su un'altra sostituirebbe in silenzio la sua scelta. Non resta scritto niente.
 */
class GestioneParteInPiuNonValidaException extends IncassoNonRegistrabileException
{
    /**
     * La frase dice la gestione scelta e la causa vera (Coda 1088): la pagina manda sempre una gestione delle righe a schermo, quindi se il server non la
     * trova fra quelle pagate le rate sono cambiate dopo che la pagina si è aperta (un'emissione stornata, una quota tolta).
     *
     * @param  list<string>  $gestioniDelleRate  le gestioni delle rate del pagante che l'incasso paga, col denaro o col credito
     * @param  string  $scelta  il nome della gestione scelta per la parte in più
     * @param  bool  $fraLePagate  la gestione è fra quelle pagate, ma l'incasso non ha toccato una sua quota (il controllo dentro la scrittura)
     */
    public function __construct(
        protected array $gestioniDelleRate,
        protected string $scelta = 'la gestione scelta',
        bool $fraLePagate = false,
    ) {
        $g = array_values($this->gestioniDelleRate);
        $elenco = RegoleDegliEredi::elenco($g);
        parent::__construct(match (true) {
            // La gestione è fra quelle pagate, ma l'incasso non ha toccato una sua quota dove far restare il credito.
            $fraLePagate => sprintf('La parte in più non può restare a credito su %s: l\'incasso non tocca una sua rata di %s, forse cambiata dopo che hai '
                . 'aperto la pagina. Ricaricala e riprova.', $scelta, $scelta),
            count($g) === 0 => sprintf('La parte in più non può andare su %s: questo incasso non paga rate di %s, forse cambiate dopo che hai aperto la pagina. '
                . 'Ricaricala.', $scelta, $scelta),
            count($g) === 1 => sprintf('La parte in più non può andare su %s: questo incasso non paga rate di %s, forse cambiate dopo che hai aperto la pagina. '
                . 'Ricaricala: la parte in più resterà a credito su %s.', $scelta, $scelta, $g[0]),
            default => sprintf('La parte in più non può andare su %s: questo incasso paga rate di %s, non di %s. Ricarica la pagina e scegli fra %s.',
                $scelta, $elenco, $scelta, $elenco),
        });
    }

    public function campo(): string
    {
        return 'gestione_parte_in_piu_id';
    }
}
