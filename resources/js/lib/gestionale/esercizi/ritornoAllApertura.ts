// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Torna all'apertura del 2027» (1.13.0-beta.2, decisione 1229 (1)): i collegamenti del passo 1 del wizard portano il segno `dall_apertura=1`, prima del
 * frammento (`/admin/gestionale/12#rendiconto-5` → `/admin/gestionale/12?dall_apertura=1#rendiconto-5`), e la pagina dove arrivano mostra nell'intestazione
 * il pulsante per tornare (`TornaAllApertura` sul server, `PageHeaderGuide`). Verso l'apertura stessa il segno non serve.
 */
export const SEGNO_DEL_RITORNO = 'dall_apertura';

export function conIlRitorno(href: string): string {
    if (!href) return href;
    const [indirizzo, ...frammento] = href.split('#');
    const percorso = indirizzo.split('?')[0];
    if (/\/esercizi\/apertura$/.test(percorso) || new RegExp(`[?&]${SEGNO_DEL_RITORNO}=`).test(indirizzo)) return href;

    return `${indirizzo}${indirizzo.includes('?') ? '&' : '?'}${SEGNO_DEL_RITORNO}=1${frammento.length ? `#${frammento.join('#')}` : ''}`;
}
