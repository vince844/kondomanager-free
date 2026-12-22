// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Indietro» non riapre la pagina di un'altra persona (1.13.0-beta.6, Coda 1206).
 *
 * Inertia scrive i dati di ogni pagina nella cronologia del browser. Con https li scrive cifrati, e all'uscita la chiave si butta (`HandleInertiaRequests`):
 * «indietro» li chiede al server, che manda all'accesso. Senza https il browser non sa cifrare, e i dati restano leggibili: qui li ferma il nome di chi ha
 * aperto la pagina. Il caso, su http://192.168.1.10: Anna Verdi esce, e chi viene dopo preme «indietro». La voce della cronologia è di Anna, adesso non c'è
 * nessuno: la pagina non si disegna, e l'indirizzo si chiede al server. Lo stesso se intanto è entrato un altro.
 *
 * Va registrata prima di `createInertiaApp`, e in cattura: deve arrivare prima dell'ascolto di Inertia.
 */
type PaginaNellaCronologia = { props?: { auth?: { user?: { id?: number | string } | null } } };

export function chiHaApertoLaPagina(pagina: unknown): number | string | null {
    return (pagina as PaginaNellaCronologia | null | undefined)?.props?.auth?.user?.id ?? null;
}

/**
 * La voce della cronologia che il browser ridà a una pagina appena caricata: «indietro» da un altro documento, e il server che risponde con la pagina di
 * accesso all'indirizzo della Casa di Anna. Se la voce è di una persona e la pagina arrivata non è la sua, si butta: Inertia, che al ritorno preferisce la
 * voce alla pagina arrivata, disegna quella arrivata.
 */
export function buttaLaVoceDiUnAltro(chiNelDocumento: () => number | string | null): void {
    const diChi = chiHaApertoLaPagina((window.history.state as { page?: unknown } | null)?.page);
    if (diChi !== null && diChi !== chiNelDocumento()) {
        window.history.replaceState(null, '');
    }
}

export function sorvegliaLaCronologia(chiCeAdesso: () => number | string | null, chiediAlServer: () => void = () => window.location.reload()): void {
    window.addEventListener(
        'popstate',
        (evento: PopStateEvent) => {
            // Una voce cifrata (un `ArrayBuffer`) non dice di chi è: la legge Inertia, se ha ancora la chiave.
            const diChi = chiHaApertoLaPagina((evento.state as { page?: unknown } | null)?.page);
            if (diChi === null || diChi === chiCeAdesso()) {
                return;
            }
            evento.stopImmediatePropagation();
            chiediAlServer();
        },
        { capture: true },
    );

    // La pagina intera tenuta in memoria dal browser, quando si torna da un altro sito: `no-store` di solito la evita, ma non in ogni browser senza https.
    window.addEventListener('pageshow', (evento: PageTransitionEvent) => {
        if (evento.persisted && chiCeAdesso() !== null) {
            chiediAlServer();
        }
    });
}
