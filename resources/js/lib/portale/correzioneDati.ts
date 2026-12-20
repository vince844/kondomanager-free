// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import type { VisitOptions } from '@inertiajs/core';
import { router } from '@inertiajs/core';
import type { CampoDaCorreggere, CorrezioneDatiDaMandare } from '@/types/portale';

export const CAMPI_CORREZIONE_DATI: ReadonlyArray<CampoDaCorreggere> = [
    'convocazioni',
    'rate',
    'indirizzo',
    'telefono',
    'anagrafica',
    'altro',
];

function testoONull(valore: string | null | undefined): string | null {
    if (valore === null || valore === undefined) {
        return null;
    }

    const pulito = valore.trim();

    return pulito === '' ? null : pulito;
}

export function correzioneCompilata(dati: CorrezioneDatiDaMandare): boolean {
    if (dati.campi.length === 0) {
        return false;
    }

    const haValore =
        testoONull(dati.nuova_pec) !== null ||
        testoONull(dati.nuova_email_rate) !== null ||
        testoONull(dati.nuovo_telefono) !== null;

    if (haValore) {
        return true;
    }

    return (dati.nota ?? '').trim().length >= 5;
}

export function mandaLaCorrezione(url: string, dati: CorrezioneDatiDaMandare, opzioni: VisitOptions = {}): void {
    const corpo: CorrezioneDatiDaMandare = {
        campi: [...dati.campi],
        condominio_id: dati.condominio_id ?? null,
        nuova_pec: testoONull(dati.nuova_pec),
        nuova_email_rate: testoONull(dati.nuova_email_rate),
        nuovo_telefono: testoONull(dati.nuovo_telefono),
        nota: testoONull(dati.nota),
    };

    router.post(url, corpo as never, {
        preserveScroll: true,
        only: ['correzione', 'flash'],
        ...opzioni,
    });
}

export function annullaLaCorrezione(url: string, opzioni: VisitOptions = {}): void {
    router.delete(url, {
        preserveScroll: true,
        only: ['correzione', 'flash'],
        ...opzioni,
    });
}
