// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { router } from '@inertiajs/core';
import axios from 'axios';
import { trans } from 'laravel-vue-i18n';
import type { PreparazioneDeiDuePassaggi } from '@/types/portale';

export type MotivoErroreDuePassaggi = 'password' | 'non_valido' | 'errore';

export type EsitoDellaRichiesta<T> =
    | { ok: true; dati: T }
    | { ok: false; motivo: MotivoErroreDuePassaggi; messaggio: string | null };

interface RispostaConCodici {
    recovery_codes?: string[];
}

interface RispostaDiErrore {
    status?: unknown;
    data?: {
        message?: unknown;
        errors?: Record<string, unknown>;
    };
}

export const NOME_DEL_FILE_DEI_CODICI = 'kondomanager-codici-di-recupero.txt';

function rispostaDellErrore(errore: unknown): RispostaDiErrore | null {
    if (typeof errore !== 'object' || errore === null || !('response' in errore)) {
        return null;
    }

    const risposta = (errore as { response?: unknown }).response;
    if (typeof risposta !== 'object' || risposta === null) {
        return null;
    }

    return risposta as RispostaDiErrore;
}

function primoMessaggioDelCampo(valore: unknown): string | null {
    if (Array.isArray(valore)) {
        const prima = valore.find((voce): voce is string => typeof voce === 'string' && voce.trim() !== '');
        return prima ?? null;
    }

    if (typeof valore === 'string' && valore.trim() !== '') {
        return valore;
    }

    return null;
}

function esitoDaErrore(errore: unknown, campo?: string): EsitoDellaRichiesta<never> {
    const risposta = rispostaDellErrore(errore);
    if (!risposta) {
        return { ok: false, motivo: 'errore', messaggio: null };
    }

    if (risposta.status === 423) {
        return { ok: false, motivo: 'password', messaggio: null };
    }

    if (risposta.status === 422) {
        const dati = risposta.data;
        const delCampo = campo && dati?.errors ? primoMessaggioDelCampo(dati.errors[campo]) : null;
        const generale = typeof dati?.message === 'string' && dati.message.trim() !== '' ? dati.message : null;

        return { ok: false, motivo: 'non_valido', messaggio: delCampo ?? generale };
    }

    return { ok: false, motivo: 'errore', messaggio: null };
}

export async function confermaLaPassword(url: string, password: string): Promise<EsitoDellaRichiesta<null>> {
    try {
        await axios.post(url, { password });

        return { ok: true, dati: null };
    } catch (errore) {
        return esitoDaErrore(errore, 'password');
    }
}

export async function preparaIDuePassaggi(url: string): Promise<EsitoDellaRichiesta<PreparazioneDeiDuePassaggi>> {
    try {
        const risposta = await axios.post<PreparazioneDeiDuePassaggi>(url);

        return { ok: true, dati: risposta.data };
    } catch (errore) {
        return esitoDaErrore(errore);
    }
}

export async function confermaIlCodice(url: string, codice: string): Promise<EsitoDellaRichiesta<string[]>> {
    try {
        const risposta = await axios.post<RispostaConCodici>(url, { code: codice });
        const codici = Array.isArray(risposta.data?.recovery_codes) ? risposta.data.recovery_codes : [];

        return { ok: true, dati: codici };
    } catch (errore) {
        return esitoDaErrore(errore, 'code');
    }
}

export async function nuoviCodiciDiRecupero(url: string): Promise<EsitoDellaRichiesta<string[]>> {
    try {
        const risposta = await axios.post<RispostaConCodici>(url);
        const codici = Array.isArray(risposta.data?.recovery_codes) ? risposta.data.recovery_codes : [];

        return { ok: true, dati: codici };
    } catch (errore) {
        return esitoDaErrore(errore);
    }
}

export async function disattivaIDuePassaggi(url: string): Promise<EsitoDellaRichiesta<null>> {
    try {
        await axios.delete(url);

        return { ok: true, dati: null };
    } catch (errore) {
        return esitoDaErrore(errore);
    }
}

export function aggiornaIDuePassaggi(): void {
    router.reload({ only: ['due_passaggi'] });
}

/** La chiave da scrivere a mano, intera, maiuscola e senza spazi: in un riquadro solo, non a pezzi (Vincenzo, 19/12: «potrebbe causare confusione»). */
export function chiaveIntera(chiave: string): string {
    return chiave.replace(/\s+/g, '').toUpperCase();
}

export function soloCifre(testo: string): string {
    return testo.replace(/\D+/g, '').slice(0, 6);
}

export function testoDeiCodici(codici: ReadonlyArray<string>): string {
    const intestazione = trans('portale.due_passaggi.file_intestazione');

    return `${intestazione}\n\n${codici.join('\n')}\n`;
}

export function scaricaICodici(codici: ReadonlyArray<string>): void {
    const file = new Blob([testoDeiCodici(codici)], { type: 'text/plain;charset=utf-8' });
    const url = URL.createObjectURL(file);

    try {
        const collegamento = document.createElement('a');
        collegamento.href = url;
        collegamento.download = NOME_DEL_FILE_DEI_CODICI;
        collegamento.click();
    } finally {
        URL.revokeObjectURL(url);
    }
}
