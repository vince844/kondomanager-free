<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Commenti;

/**
 * L'ancora dei commenti nell'indirizzo delle email (Code 588 e 657): `#commenti` dove la scheda ce l'ha.
 *
 * - **Lo studio** (`admin`): le schede del pannello hanno `id="commenti"` sul riquadro dei commenti, e l'email ci porta.
 * - **Il portale** (`user`): dalla 1.13.0-beta.5 le schede sono quelle di F (`pages/portale/bacheca/Comunicazione.vue`,
 *   `pages/portale/segnalazioni/Segnalazione.vue`), che non hanno un'ancora. L'email porta alla scheda, che si apre in cima (D3 dello
 *   scettico della tappa 12). Se le schede del portale avranno l'ancora, si toglie questa eccezione: lo dice la prova
 *   `pages/segnalazioni/SegnalazioniViewAncora.test.ts`, che allora diventa rossa.
 */
final class AncoraDeiCommenti
{
    /** `#commenti` per le schede dello studio, niente per quelle del portale. Il prefisso è quello di `RouteHelper::getRoutePrefixForUser()`. */
    public static function per(string $prefisso): string
    {
        return $prefisso === 'admin' ? '#commenti' : '';
    }
}
