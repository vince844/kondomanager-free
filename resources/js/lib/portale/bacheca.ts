// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import type { VisitOptions } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { badge, giornoDelPiede, type BadgeDellaScheda, type PassoDelPiede } from '@/lib/portale/elenco';
import { etichettaNonUscita } from '@/lib/portale/nonAncoraUscito';
import type { ComunicazioneNellaBacheca, FiltroDellaBacheca, OrdineDellaBacheca, PrioritaDellaBacheca } from '@/types/portale';

export interface ParametriDellaBacheca {
    condominio?: number;
    filtro: FiltroDellaBacheca;
    cerca?: string;
    priorita?: PrioritaDellaBacheca;
    ordine?: OrdineDellaBacheca;
}

export function nomeDelMese(mese: string): string {
    const parti = mese.trim().split('-');
    if (parti.length !== 2) {
        return mese;
    }

    const [anno, numero] = parti;

    return trans('portale.bacheca.mese', {
        mese: trans(`portale.bacheca.mesi.${numero}`),
        anno,
    });
}

export function giornoEMese(giorno: string): { giorno: string; mese: string } {
    const parti = giorno.trim().split(' ')[0].split('-');
    if (parti.length !== 3) {
        return { giorno, mese: '' };
    }

    const [, numeroMese, numeroGiorno] = parti;

    return {
        giorno: numeroGiorno,
        mese: trans(`portale.bacheca.mesi_brevi.${numeroMese}`),
    };
}

/** `perEccesso`: accanto a un limite superato di poco, «10,1 MB» e non «pesa 10 MB, e il limite è 10 MB» (Coda 1238). */
export function pesoDelFile(byte: number, perEccesso = false): string {
    if (byte < 1024) {
        return `${Math.max(0, Math.round(byte))} B`;
    }

    if (byte < 1024 * 1024) {
        return `${perEccesso ? Math.ceil(byte / 1024) : Math.round(byte / 1024)} KB`;
    }

    const esatto = byte / (1024 * 1024);
    const mega = (perEccesso ? Math.ceil(esatto * 10) / 10 : esatto).toFixed(1).replace('.', ',').replace(/,0$/, '');

    return `${mega} MB`;
}

/**
 * I badge della scheda nell'elenco (tappa 14): per primo lo stato della lettura con il pallino («Da confermare» ambra, «Da leggere» azzurro,
 * «Letta» grigio; niente senza le aperture registrate; una tua non ancora uscita dice «Da approvare» in ambra, mai «Letta»), poi la priorità («Urgente» rosso, «Importante» ambra), poi «Solo per te».
 */
export function badgeDellaScheda(
    voce: Pick<ComunicazioneNellaBacheca, 'da_confermare' | 'priorita' | 'nuova' | 'solo_per_te' | 'non_uscita'>,
): BadgeDellaScheda[] {
    const elenco: BadgeDellaScheda[] = [];
    const nonUscita = etichettaNonUscita(voce.non_uscita);
    if (nonUscita) {
        elenco.push(badge('stato', nonUscita, 'ambra', true));
    } else if (voce.da_confermare) {
        elenco.push(badge('stato', trans('portale.bacheca.stato.da_confermare'), 'ambra', true));
    } else if (voce.nuova === true) {
        elenco.push(badge('stato', trans('portale.bacheca.stato.da_leggere'), 'azzurro', true));
    } else if (voce.nuova === false) {
        elenco.push(badge('stato', trans('portale.bacheca.stato.letta'), 'grigio', true));
    }
    if (voce.priorita === 'urgente') {
        elenco.push(badge('urgente', trans('portale.bacheca.badge.urgente'), 'rosso'));
    } else if (voce.priorita === 'importante') {
        elenco.push(badge('importante', trans('portale.bacheca.badge.importante'), 'ambra'));
    }
    if (voce.solo_per_te) {
        elenco.push(badge('solo_per_te', trans('portale.bacheca.badge.solo_per_te'), 'etichetta'));
    }

    return elenco;
}

/**
 * I passi del piede (decisione 1490): «Inviata da <nome dello studio> il 23/11», poi lo stato della lettura. Mai «Letta il …»: il giorno
 * della lettura non si scrive. Con le aperture spente il secondo passo c'è solo per «Da confermare».
 */
export function passiDellaComunicazione(
    voce: Pick<ComunicazioneNellaBacheca, 'mittente' | 'giorno' | 'da_confermare' | 'nuova' | 'non_uscita'>,
    oggi: string,
): PassoDelPiede[] {
    const giorno = giornoDelPiede(voce.giorno, oggi);
    const nome = voce.mittente?.trim() || null;
    const passi: PassoDelPiede[] = [
        {
            chiave: 'inviata',
            testo: nome ? trans('portale.casa.invio.da_il', { nome, giorno }) : trans('portale.casa.invio.studio_il', { giorno }),
            nome,
            fatto: true,
        },
    ];
    const nonUscita = etichettaNonUscita(voce.non_uscita);
    if (nonUscita) {
        passi.push({ chiave: 'lettura', testo: nonUscita, fatto: false, tono: 'ambra' });
    } else if (voce.da_confermare) {
        passi.push({ chiave: 'lettura', testo: trans('portale.bacheca.stato.da_confermare'), fatto: false, tono: 'ambra' });
    } else if (voce.nuova === true) {
        passi.push({ chiave: 'lettura', testo: trans('portale.bacheca.stato.da_leggere'), fatto: false, tono: 'azzurro' });
    } else if (voce.nuova === false) {
        passi.push({ chiave: 'lettura', testo: trans('portale.bacheca.stato.letta'), fatto: true });
    }

    return passi;
}

/** A destra nel piede: «4 commenti · 1 allegato», o «Nessun commento o allegato». */
export function numeriDellaComunicazione(voce: Pick<ComunicazioneNellaBacheca, 'commenti' | 'allegati'>): string[] {
    const numeri = [
        voce.commenti > 0 ? transChoice('portale.bacheca.commenti', voce.commenti) : null,
        voce.allegati > 0 ? transChoice('portale.bacheca.allegati', voce.allegati) : null,
    ].filter((testo): testo is string => testo !== null);

    return numeri.length > 0 ? numeri : [trans('portale.elenco.nessun_commento')];
}

export function parametriDellaBacheca(
    scelto: number | null,
    filtro: FiltroDellaBacheca,
    cerca: string,
    priorita: PrioritaDellaBacheca | null = null,
    ordine: OrdineDellaBacheca = 'recenti',
): ParametriDellaBacheca {
    const parametri: ParametriDellaBacheca = {
        ...(scelto !== null ? { condominio: scelto } : {}),
        filtro,
        ...(priorita !== null ? { priorita } : {}),
        ...(ordine !== 'recenti' ? { ordine } : {}),
    };

    const pulita = cerca.trim();
    if (pulita !== '') {
        parametri.cerca = pulita;
    }

    return parametri;
}

export function confermaLettura(url: string, opzioni: VisitOptions = {}): void {
    router.post(
        url,
        {},
        {
            preserveScroll: true,
            only: ['lettura', 'presa_visione_url', 'flash'],
            ...opzioni,
        },
    );
}

export function mandaCommento(url: string, corpo: string, opzioni: VisitOptions = {}): void {
    router.post(
        url,
        { corpo: corpo.trim() },
        {
            preserveScroll: true,
            only: ['discussione', 'flash'],
            ...opzioni,
        },
    );
}

export function modificaCommento(url: string, corpo: string, opzioni: VisitOptions = {}): void {
    router.patch(
        url,
        { corpo: corpo.trim() },
        {
            preserveScroll: true,
            only: ['discussione', 'flash'],
            ...opzioni,
        },
    );
}

export function eliminaCommento(url: string, opzioni: VisitOptions = {}): void {
    router.delete(url, {
        preserveScroll: true,
        only: ['discussione', 'flash'],
        ...opzioni,
    });
}
