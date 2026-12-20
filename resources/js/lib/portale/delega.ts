// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La delega dal portale (tappa 15): la ricerca dei condòmini a cui darla, l'invio, la revoca. Il corpo dell'invio è quello del contratto:
 * `a_chi`, poi `condomino_id` oppure `nome` e `cognome`, `tutti_i_punti`, i `punti` solo quando non sono tutti, `firma`, e il `file`
 * solo con la firma a mano (allora l'invio è un multipart).
 */

import type { VisitOptions } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import type { CondominoDelegabile, DelegaDaMandare } from '@/types/portale';

/** Le lettere che servono per cercare: tre, senza gli spazi. */
export const LETTERE_PER_CERCARE = 3;

/** Il file della delega firmata a mano: fino a 10 MB. */
export const MASSIMO_FILE_DELEGA = 10 * 1024 * 1024;
export const ESTENSIONI_FILE_DELEGA = ['pdf', 'jpg', 'jpeg', 'png'];

export function abbastanzaLettere(testo: string): boolean {
    return testo.trim().replace(/\s+/g, '').length >= LETTERE_PER_CERCARE;
}

export async function cercaDelegabili(url: string, testo: string): Promise<CondominoDelegabile[]> {
    if (!abbastanzaLettere(testo)) {
        return [];
    }

    const risposta = await axios.get<CondominoDelegabile[]>(url, { params: { cerca: testo.trim() } });

    return risposta.data;
}

/** Il file è un pdf, una foto jpg o png, fino a 10 MB? */
export function fileDellaDelegaValido(file: { name: string; size: number }): boolean {
    const estensione = file.name.split('.').pop()?.toLowerCase() ?? '';

    return ESTENSIONI_FILE_DELEGA.includes(estensione) && file.size <= MASSIMO_FILE_DELEGA;
}

/** Il corpo della richiesta, solo con i campi che servono. */
export function corpoDellaDelega(delega: DelegaDaMandare): Record<string, unknown> {
    const corpo: Record<string, unknown> = { a_chi: delega.a_chi };
    if (delega.a_chi === 'condomino') {
        corpo.condomino_id = delega.condomino_id;
    } else {
        corpo.nome = delega.nome;
        corpo.cognome = delega.cognome;
        if (delega.email && delega.email.trim() !== '') {
            corpo.email = delega.email.trim();
        }
    }
    corpo.tutti_i_punti = delega.tutti_i_punti;
    if (!delega.tutti_i_punti) {
        corpo.punti = delega.punti;
    }
    corpo.firma = delega.firma;
    if (delega.firma === 'mano' && delega.file) {
        corpo.file = delega.file;
    }

    return corpo;
}

export function mandaLaDelega(url: string, delega: DelegaDaMandare, opzioni: VisitOptions = {}): void {
    const corpo = corpoDellaDelega(delega);

    router.post(url, corpo as never, {
        preserveScroll: true,
        forceFormData: 'file' in corpo,
        ...opzioni,
    });
}

export function revocaLaDelega(url: string, opzioni: VisitOptions = {}): void {
    router.delete(url, {
        preserveScroll: true,
        ...opzioni,
    });
}
