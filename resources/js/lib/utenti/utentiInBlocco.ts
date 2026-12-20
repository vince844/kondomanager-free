// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Su quali utenti scelti un'azione in blocco andrebbe a segno (decisione 952), con le regole della card (`CardUtente.vue`)
 * e del server (`UtentiInBloccoController`, `UserPolicy`); il permesso lo guarda chi chiama.
 *
 * - «Sospendi»: chi è nella portata, attivo, non il proprio account né l'ultimo amministratore attivo;
 * - «Riattiva»: chi è nella portata ed è sospeso;
 * - «Invia l'accesso»: chi è nella portata, non è mai entrato e non è il proprio account né l'ultimo amministratore attivo.
 *
 * Il server rifà il conto riga per riga e dice quanti sì e quanti no: questo serve a mostrare un pulsante solo quando
 * qualcuno lo riceverebbe e a dire nella conferma quanti sono.
 *
 * Col portale dei condòmini spento «Invia l'accesso» parte solo a chi ha il pannello (`accessoColPortaleSpento`): la
 * conferma lo dice prima, con le parole della risposta del server (D4 della tappa 16 della 1.13.0-beta.5).
 */

import { Permission } from '@/enums/Permission';

export type AzioneUtentiInBlocco = 'sospendi' | 'riattiva' | 'accesso';

export interface UtenteDaScegliere {
    suspended_at: string | null;
    last_login_at?: string | null;
    is_self?: boolean;
    is_ultimo_amministratore?: boolean;
    gestibile?: boolean;
    /** Tutti i permessi dell'account, quelli del ruolo e quelli dati in più (`IndexUserResource`, `getAllPermissions()`). */
    permissions?: Array<{ name: string }>;
}

export function utentiPerAzione<T extends UtenteDaScegliere>(utenti: T[], azione: AzioneUtentiInBlocco): T[] {
    return utenti.filter((u) => {
        if (u.gestibile !== true) return false;
        const intoccabile = u.is_self === true || u.is_ultimo_amministratore === true;

        if (azione === 'riattiva') return Boolean(u.suspended_at);
        if (azione === 'sospendi') return !u.suspended_at && !intoccabile;

        return !u.last_login_at && !intoccabile;
    });
}

/** Ha il pannello dello studio, come `RegoleAllegati::haPannello`: il permesso «Accesso pannello amministratore», dal ruolo o dato in più. */
export function haPannello(utente: UtenteDaScegliere): boolean {
    return (utente.permissions ?? []).some((p) => p.name === Permission.ACCESS_ADMIN_PANEL);
}

/**
 * «Invia l'accesso» col portale dei condòmini spento, nell'ordine del server (`UtentiInBloccoController::accesso`): prima le
 * guardie della card (la portata, mai il proprio account né l'ultimo amministratore attivo), poi chi non ha il pannello resta
 * fuori per il portale, anche se è già entrato; poi, fra gli altri, chi è già entrato.
 *
 * - `partono`: chi riceve l'email, cioè chi ha il pannello e non è mai entrato;
 * - `perIlPortale`: chi resta fuori perché il portale è spento, contato a parte come fa la risposta del server.
 */
export function accessoColPortaleSpento<T extends UtenteDaScegliere>(utenti: T[]): { partono: T[]; perIlPortale: T[] } {
    const passanoLeGuardie = utenti.filter((u) => u.gestibile === true && u.is_self !== true && u.is_ultimo_amministratore !== true);

    return {
        partono: utentiPerAzione(utenti, 'accesso').filter(haPannello),
        perIlPortale: passanoLeGuardie.filter((u) => !haPannello(u)),
    };
}
