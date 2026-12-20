// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le regole del cassetto «Unità della persona» dell'elenco delle anagrafiche (decisione 1544) e della card «Unità immobiliari» della scheda:
 * le unità divise per condominio, la quota e il ruolo scritti come nella scheda, la riga che riassume.
 */

import { etichettaRuolo } from '@/lib/gestionale/ruoli-immobile';
import { giornoItaliano } from '@/lib/giorno';
import type { UnitaDellaPersona } from '@/types/anagrafiche';

export interface GruppoDiUnita {
    condominio_id: number | null;
    condominio: string | null;
    unita: UnitaDellaPersona[];
}

const ORDINE_DEI_NOMI = new Intl.Collator('it', { numeric: true, sensitivity: 'base' });

/**
 * Le unità per condominio, i condomìni in ordine di nome e quello senza nome in fondo; in ogni condominio prima le unità in corso, poi le altre,
 * ciascuna parte in ordine di etichetta («Int. 2» prima di «Int. 10»).
 */
export function gruppiPerCondominio(unita: UnitaDellaPersona[]): GruppoDiUnita[] {
    const gruppi = new Map<string, GruppoDiUnita>();
    for (const u of unita) {
        const chiave = u.condominio_id === null ? 'nessuno' : String(u.condominio_id);
        const gruppo = gruppi.get(chiave) ?? { condominio_id: u.condominio_id, condominio: u.condominio, unita: [] };
        gruppo.unita.push(u);
        gruppi.set(chiave, gruppo);
    }

    return [...gruppi.values()]
        .map((g) => ({
            ...g,
            unita: [...g.unita].sort((a, b) => Number(b.in_corso) - Number(a.in_corso) || ORDINE_DEI_NOMI.compare(a.etichetta, b.etichetta)),
        }))
        .sort((a, b) => {
            if (a.condominio === null || b.condominio === null) return a.condominio === null ? (b.condominio === null ? 0 : 1) : -1;
            return ORDINE_DEI_NOMI.compare(a.condominio, b.condominio);
        });
}

/** «1 unità», «3 unità»: in italiano la parola non cambia, il numero sì. */
export function quanteUnita(numero: number): string {
    return `${numero} unità`;
}

/** La riga sotto il nome: «3 unità in 2 condomini», «2 unità in un condominio»; senza condominio, solo il numero. */
export function riassuntoDelleUnita(unita: UnitaDellaPersona[]): string {
    const condomini = new Set(unita.filter((u) => u.condominio_id !== null).map((u) => u.condominio_id)).size;
    if (condomini === 0) return quanteUnita(unita.length);

    return `${quanteUnita(unita.length)} in ${condomini === 1 ? 'un condominio' : `${condomini} condomini`}`;
}

/** Il ruolo sull'unità con la prima lettera maiuscola: «Proprietario», «Nudo proprietario». */
export function ruoloDellUnita(tipologia: string | null): string {
    if (!tipologia) return '—';
    const parola = etichettaRuolo(tipologia).replace(/_/g, ' ');

    return parola.charAt(0).toUpperCase() + parola.slice(1);
}

/** Quota all'italiana: virgola decimale e niente zeri finali («100.00» → «100», «33.3333» → «33,3333»). */
export function formattaQuota(quota: number | string | null): string | null {
    if (quota === null || quota === '') return null;
    const grezzo = String(quota).trim().replace(',', '.');
    if (!/^-?\d+(?:\.\d+)?$/.test(grezzo)) return String(quota);
    const pulito = grezzo.includes('.') ? grezzo.replace(/\.?0+$/, '') : grezzo;

    return pulito.replace('.', ',');
}

/** Il periodo come nella scheda: «Periodo 01/01/2024 – 31/12/2025» con la fine, «Dal 01/01/2026» senza; niente senza l'inizio. */
export function periodoDellUnita(u: Pick<UnitaDellaPersona, 'data_inizio' | 'data_fine'>): { etichetta: string; valore: string } | null {
    if (!u.data_inizio) return null;
    if (u.data_fine) return { etichetta: 'Periodo', valore: `${giornoItaliano(u.data_inizio)} – ${giornoItaliano(u.data_fine)}` };

    return { etichetta: 'Dal', valore: giornoItaliano(u.data_inizio) };
}
