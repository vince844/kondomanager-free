// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La pagina iniziale (decisioni 963, 964 e 966): lo studio e i passi dell'accesso.
 *
 * - Lo studio arriva da Impostazioni › Stampe; ogni dato vuoto è `null`. Senza il nome, la pagina mostra il nome dell'installazione e il
 *   segno «Km» delle pagine d'ingresso.
 * - Indirizzo, telefono ed email arrivano solo con «Mostra i recapiti nella pagina iniziale» acceso (decisione 966). L'email arriva nascosta,
 *   rovesciata e in base64, perché i dati della pagina stanno nell'HTML: la ricompone `emailInChiaro()`.
 * - I passi dell'accesso seguono «Abilita registrazione utenti»: chiuse, l'invito; aperte, la registrazione, poi i propri dati che lo studio
 *   collega al condominio (dopo la conferma dell'email chi non ha la sua anagrafica la scrive, `RedirectHelper::userHomeRoute()`).
 */

export interface StudioDellaPagina {
    nome: string | null;
    comune: string | null;
    indirizzo: string | null;
    telefono: string | null;
    /** L'email rovesciata e in base64 (`WelcomeController::emailNascosta()`), mai in chiaro. */
    email_nascosta: string | null;
    partita_iva: string | null;
    logo_url: string | null;
}

export interface Passo {
    titolo: string;
    testo: string;
}

/** Le iniziali delle prime due parole del nome («Studio Rossi Amministrazioni» → «SR»); senza nome, il segno «Km». */
export function iniziali(nome: string | null): string {
    const parole = (nome ?? '').trim().split(/\s+/).filter((p) => /[\p{L}\p{N}]/u.test(p));
    if (parole.length === 0) return 'Km';

    return parole
        .slice(0, 2)
        .map((p) => (p.match(/[\p{L}\p{N}]/u)?.[0] ?? '').toUpperCase())
        .join('');
}

/** La riga sotto il nome: il mestiere, e il comune se lo studio l'ha scritto. Senza il nome dello studio, niente. */
export function sottotitolo(studio: StudioDellaPagina): string | null {
    if (!studio.nome) return null;

    return studio.comune ? `Amministrazione di condomìni · ${studio.comune}` : 'Amministrazione di condomìni';
}

/** Lo studio ha almeno un recapito da mostrare nella sua card. */
export function haRecapiti(studio: StudioDellaPagina): boolean {
    return Boolean(studio.indirizzo || studio.telefono || emailInChiaro(studio.email_nascosta));
}

/**
 * L'email dello studio in chiaro, dall'email nascosta che manda il server: base64, poi i byte letti come UTF-8, poi i caratteri al contrario.
 * Qualunque cosa non torni un'email dà `null`, e la pagina fa come se l'email non ci fosse.
 */
export function emailInChiaro(nascosta: string | null): string | null {
    if (!nascosta) return null;
    try {
        const byte = Uint8Array.from(atob(nascosta), (c) => c.charCodeAt(0));
        const email = Array.from(new TextDecoder('utf-8', { fatal: true }).decode(byte)).reverse().join('');

        return /^[^\s@]+@[^\s@]+$/.test(email) ? email : null;
    } catch {
        return null;
    }
}

/** L'indirizzo con il comune, se c'è e non è già scritto nell'indirizzo. */
export function indirizzoCompleto(studio: StudioDellaPagina): string | null {
    if (!studio.indirizzo) return null;
    if (!studio.comune || studio.indirizzo.toLowerCase().includes(studio.comune.toLowerCase())) return studio.indirizzo;

    return `${studio.indirizzo}, ${studio.comune}`;
}

export function passiDellAccesso(registrazioniAperte: boolean): Passo[] {
    if (registrazioniAperte) {
        return [
            { titolo: 'Ti registri', testo: 'Con il nome, l’email e una password.' },
            { titolo: 'Confermi l’email', testo: 'Ti arriva un link da aprire.' },
            { titolo: 'Scrivi i tuoi dati', testo: 'Lo studio li collega al tuo condominio.' },
        ];
    }

    return [
        { titolo: 'L’invito', testo: 'Lo studio te lo manda per email.' },
        { titolo: 'La password', testo: 'Apri il link e scegli la tua.' },
        { titolo: 'Dentro', testo: 'Da quel momento entri da qui.' },
    ];
}
