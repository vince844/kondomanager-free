<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Segnalazioni;

use App\Enums\Permission;
use App\Models\Segnalazione;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

/**
 * Che cosa ferma «Blocca segnalazione» (Coda 1122, 1.13.0-beta.5).
 *
 * Lo studio blocca una segnalazione dalla scheda (`SegnalazioneController::toggleResolve`). Bloccata, chi non ha
 * l'accesso al pannello — il condòmino dal portale — non scrive commenti nuovi e non modifica né elimina quelli già scritti,
 * non carica, non modifica e non elimina allegati e, se ne è l'autore, non modifica e non elimina la segnalazione. Lo studio
 * (chi ha il pannello) può tutto, come prima.
 *
 * Le regole che lo leggono: `RegoleCommenti::puoScrivereSegnalazione`, `::puoScrivereInDiscussione`, `::puoModificare` e
 * `::puoEliminare`, `RegoleAllegati::puoCaricare`, `::puoModificare` e `::puoEliminare`, `SegnalazionePolicy::update` e
 * `::delete` (le strade «Modifica le proprie segnalazioni» ed «Elimina le proprie segnalazioni»). Il rifiuto ha una frase
 * sua (`messaggio`), che la pagina d'errore mostra.
 *
 * Eliminare i propri commenti era rimasto aperto con la tappa 4; dalla tappa 12 (decisione 1489, «Blocca» ferma tutto dal
 * portale) è fermo anche quello. Restano come prima le strade «Modifica segnalazioni» ed «Elimina segnalazioni» di un
 * ruolo su misura senza il pannello (limitate ai suoi condomini).
 */
final class SegnalazioneBloccata
{
    /** È una segnalazione bloccata, e chi la tocca non è dello studio? */
    public static function ferma(User $user, ?Model $elemento): bool
    {
        return $elemento instanceof Segnalazione
            && (bool) $elemento->is_locked
            && ! self::haPannello($user);
    }

    /**
     * La frase del rifiuto, se è il blocco a rifiutare: la stessa regola, provata sulla segnalazione sbloccata, direbbe
     * sì. Altrimenti `null`, il rifiuto di sempre: a chi non la vede non si dice niente della segnalazione.
     *
     * @param  callable(Model): bool  $regola
     */
    public static function motivo(User $user, ?Model $elemento, string $cosa, callable $regola): ?string
    {
        if (! self::ferma($user, $elemento)) {
            return null;
        }

        $sbloccata = (clone $elemento)->forceFill(['is_locked' => false]);

        return $regola($sbloccata) ? self::messaggio($cosa) : null;
    }

    /**
     * La frase del rifiuto, per ciò che si voleva fare: `commenti`, `modifica_commenti`, `elimina_commenti`, `allegati`, `elimina` o
     * `modifica`.
     */
    public static function messaggio(string $cosa): string
    {
        return (string) __('policies.ticket_locked_' . match ($cosa) {
            'commenti' => 'comments',
            'modifica_commenti' => 'comment_edit',
            'elimina_commenti' => 'comment_delete',
            'allegati' => 'attachments',
            'elimina' => 'delete',
            default => 'edit',
        });
    }

    private static function haPannello(User $user): bool
    {
        try {
            return $user->hasPermissionTo(Permission::ACCESS_ADMIN_PANEL->value);
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }
}
