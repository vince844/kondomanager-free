<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Policies;

use App\Contracts\Commentable;
use App\Enums\Permission;
use App\Models\Commento;
use App\Models\Comunicazione;
use App\Models\Segnalazione;
use App\Models\User;
use App\Support\Commenti\RegoleCommenti;
use App\Support\Segnalazioni\SegnalazioneBloccata;
use Illuminate\Auth\Access\Response;

class CommentoPolicy
{
    /**
     * Determina se l'utente può creare un commento su un'entità commentabile. Sulla segnalazione bloccata il rifiuto ha la
     * sua frase (Coda 1122), che la pagina d'errore mostra.
     */
    public function create(User $user, Commentable $commentable, ?string $porta = null): bool|Response
    {
        if ($commentable instanceof Segnalazione) {
            $motivo = SegnalazioneBloccata::motivo($user, $commentable, 'commenti', fn ($s) => RegoleCommenti::puoScrivereSegnalazione($user, $s, $porta));
            if ($motivo !== null) {
                return Response::deny($motivo);
            }

            return RegoleCommenti::puoScrivereSegnalazione($user, $commentable, $porta);
        }

        if ($commentable instanceof Comunicazione) {
            return RegoleCommenti::puoScrivereInAlmenoUnaDiscussione($user, $commentable);
        }

        return false;
    }

    /**
     * Determina se l'utente può modificare il commento. Sulla segnalazione bloccata il rifiuto ha la sua frase (Coda 1122).
     */
    public function update(User $user, Commento $commento): bool|Response
    {
        $motivo = SegnalazioneBloccata::motivo(
            $user,
            $commento->commentable,
            'modifica_commenti',
            fn ($sbloccata) => RegoleCommenti::puoModificare($user, (clone $commento)->setRelation('commentable', $sbloccata)),
        );
        if ($motivo !== null) {
            return Response::deny($motivo);
        }

        return RegoleCommenti::puoModificare($user, $commento);
    }

    /**
     * Determina se l'utente può eliminare il commento (soft delete). Sulla segnalazione bloccata il rifiuto ha la sua frase (Coda 1122,
     * decisione 1489: «Blocca» ferma anche l'eliminazione dei propri commenti dal portale).
     */
    public function delete(User $user, Commento $commento): bool|Response
    {
        $motivo = SegnalazioneBloccata::motivo(
            $user,
            $commento->commentable,
            'elimina_commenti',
            fn ($sbloccata) => RegoleCommenti::puoEliminare($user, (clone $commento)->setRelation('commentable', $sbloccata)),
        );
        if ($motivo !== null) {
            return Response::deny($motivo);
        }

        return RegoleCommenti::puoEliminare($user, $commento);
    }

    /**
     * Determina se l'utente può moderare (nascondere/approvare) un commento.
     */
    public function moderate(User $user, ?Commento $commento = null): bool
    {
        if ($commento !== null) {
            $elemento = $commento->commentable;
            if ($elemento instanceof Segnalazione || $elemento instanceof Comunicazione) {
                return RegoleCommenti::puoModerare($user, $elemento);
            }
        }

        return RegoleCommenti::haPannello($user)
            && (RegoleCommenti::haPermesso($user, Permission::APPROVE_COMMENTS_SEGNALAZIONI->value)
                || RegoleCommenti::haPermesso($user, Permission::APPROVE_COMMENTS_COMUNICAZIONI->value));
    }
}
