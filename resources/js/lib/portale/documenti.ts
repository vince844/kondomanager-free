// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { trans } from 'laravel-vue-i18n';
import type { TonoDelDaFare } from '@/lib/portale/casa';
import type { DocumentoDelPortale, StatoDelDocumentoPortale, TipoDocumentoPortale } from '@/types/portale';

export function etichettaTipoDocumento(tipo: TipoDocumentoPortale): string {
    return trans(`portale.documenti.tipi.${tipo}`);
}

/**
 * Il segno di un tuo documento non ancora uscito (19/12/2026): «In attesa dello studio», le parole del portale per ciò che è tuo e aspetta lo
 * studio (i commenti, gli allegati), sia da approvare sia approvato e non ancora pubblicato; `null` per un documento uscito, che non ha segno.
 */
export function etichettaStatoDocumento(stato: StatoDelDocumentoPortale | null | undefined): string | null {
    return stato === 'da_approvare' || stato === 'bozza' ? trans('portale.documenti.in_attesa') : null;
}

export function tonoTipoDocumento(tipo: TipoDocumentoPortale): TonoDelDaFare {
    switch (tipo) {
        case 'pdf':
            return 'critico';
        case 'foglio':
            return 'positivo';
        case 'immagine':
            return 'assemblea';
        case 'testo':
            return 'informazione';
        case 'altro':
        default:
            return 'neutro';
    }
}

export function parametriDeiDocumenti(parametri: {
    condominio: number | null;
    cerca: string;
}): Record<string, string | number> {
    const query: Record<string, string | number> = {};

    if (parametri.condominio !== null) {
        query.condominio = parametri.condominio;
    }

    const cercata = parametri.cerca.trim();
    if (cercata !== '') {
        query.cerca = cercata;
    }

    return query;
}

export type OrdineDeiDocumenti = 'recenti' | 'vecchi' | 'nome';

/**
 * I documenti di una cartella nell'ordine scelto (decisione 1533): dal più recente (di serie), dal più vecchio o per nome. A parità di giorno
 * vale il nome; a parità di nome il numero, così l'ordine non cambia da una volta all'altra. Non tocca l'elenco che riceve.
 */
export function documentiInOrdine<T extends Pick<DocumentoDelPortale, 'id' | 'nome' | 'caricato_il'>>(documenti: ReadonlyArray<T>, ordine: OrdineDeiDocumenti): T[] {
    const perNome = (a: T, b: T) => a.nome.localeCompare(b.nome, 'it', { sensitivity: 'base' }) || a.id - b.id;

    return [...documenti].sort((a, b) => {
        if (ordine === 'nome') {
            return perNome(a, b);
        }
        const giorni = a.caricato_il.localeCompare(b.caricato_il);

        return (ordine === 'recenti' ? -giorni : giorni) || perNome(a, b);
    });
}
