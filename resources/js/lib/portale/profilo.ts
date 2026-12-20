// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import type { VisitOptions } from '@inertiajs/core';
import { router } from '@inertiajs/core';
import { trans } from 'laravel-vue-i18n';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import type { TonoDellaCasa } from '@/lib/portale/casa';
import { giornoCorto } from '@/lib/portale/segnalazioni';
import type {
    CambioDegliAvvisi,
    DatiDellaPersona,
    DatiPerEntrare,
    GruppoDiAvvisi,
    MezzoDellaConvocazione,
    PalazzoDelPortale,
    PasswordDaCambiare,
    PersonaDelProfilo,
} from '@/types/portale';

const { euro } = useCurrencyFormatter();

export interface BadgeDelMezzo {
    testo: string;
    tono: TonoDellaCasa;
}

export interface PiedeDellaCasa {
    badge: string | null;
    tono: TonoDellaCasa | 'critico';
    riga: string;
}

function primaMaiuscola(testo: string): string {
    if (!testo) {
        return testo;
    }

    return testo.charAt(0).toUpperCase() + testo.slice(1);
}

function nomeDelMese(mese: number): string {
    switch (mese) {
        case 1:
            return trans('portale.persona.mesi.gennaio');
        case 2:
            return trans('portale.persona.mesi.febbraio');
        case 3:
            return trans('portale.persona.mesi.marzo');
        case 4:
            return trans('portale.persona.mesi.aprile');
        case 5:
            return trans('portale.persona.mesi.maggio');
        case 6:
            return trans('portale.persona.mesi.giugno');
        case 7:
            return trans('portale.persona.mesi.luglio');
        case 8:
            return trans('portale.persona.mesi.agosto');
        case 9:
            return trans('portale.persona.mesi.settembre');
        case 10:
            return trans('portale.persona.mesi.ottobre');
        case 11:
            return trans('portale.persona.mesi.novembre');
        case 12:
            return trans('portale.persona.mesi.dicembre');
        default:
            return '';
    }
}

export function meseEAnno(giorno: string): string {
    const soloGiorno = giorno.trim().split(' ')[0];
    const parti = soloGiorno.split('-');
    if (parti.length !== 3) {
        return soloGiorno;
    }

    const anno = parti[0];
    const nome = nomeDelMese(Number(parti[1]));

    return nome ? `${nome} ${anno}` : soloGiorno;
}

export function sottotitoloDellaPersona(persona: PersonaDelProfilo): string {
    const dal = trans('portale.persona.dal', { mese: meseEAnno(persona.nel_portale_dal) });
    if (persona.palazzi.length === 0) {
        return primaMaiuscola(dal);
    }

    const parti = persona.palazzi.map((voce) =>
        voce.qualifica
            ? trans('portale.persona.nel_palazzo', { qualifica: voce.qualifica, palazzo: voce.palazzo })
            : voce.palazzo,
    );

    return [...parti, dal].join(' · ');
}

export function oraSenzaZero(ora: string): string {
    const pulita = ora.trim();
    const parti = pulita.split(':');
    if (parti.length < 2) {
        return pulita;
    }

    const ore = Number(parti[0]);
    if (Number.isNaN(ore)) {
        return pulita;
    }

    return `${ore}:${parti[1]}`;
}

export function testoDellUltimoAccesso(quando: string | null, oggi: string): string {
    if (!quando) {
        return '';
    }

    const [giorno = '', oraGrezza = ''] = quando.trim().split(/\s+/);
    const ora = oraSenzaZero(oraGrezza);
    const soloOggi = oggi.trim().split(/\s+/)[0];

    if (giorno === soloOggi) {
        return trans('portale.persona.sicurezza.oggi_alle', { ora });
    }

    return trans('portale.persona.sicurezza.il_alle', {
        giorno: giornoCorto(giorno, oggi),
        ora,
    });
}

export function badgeDelMezzo(mezzo: MezzoDellaConvocazione | null): BadgeDelMezzo {
    // Senza un mezzo le convocazioni non arrivano per legge: il badge lo dice in giallo (decisione 1476).
    if (mezzo === null) {
        return { testo: trans('portale.persona.raggiunge.nessun_mezzo'), tono: 'attenzione' };
    }

    switch (mezzo) {
        case 'pec':
            return { testo: trans('portale.persona.raggiunge.mezzi.pec'), tono: 'assemblea' };
        case 'raccomandata':
            return { testo: trans('portale.persona.raggiunge.mezzi.raccomandata'), tono: 'neutro' };
        case 'a_mano':
            return { testo: trans('portale.persona.raggiunge.mezzi.a_mano'), tono: 'neutro' };
        case 'fax':
            return { testo: trans('portale.persona.raggiunge.mezzi.fax'), tono: 'neutro' };
    }
}

export function piedeDellaCasa(palazzo: PalazzoDelPortale, oggi: string): PiedeDellaCasa {
    if (!palazzo.disponibile || !palazzo.riepilogo) {
        return { badge: null, tono: 'neutro', riga: '' };
    }

    const riepilogo = palazzo.riepilogo;
    if (riepilogo.da_pagare <= 0) {
        return { badge: trans('portale.riepilogo.in_regola'), tono: 'positivo', riga: '' };
    }

    const badge = trans('portale.persona.casa.da_pagare', { importo: euro(riepilogo.da_pagare) });

    if (riepilogo.scaduto > 0) {
        return {
            badge,
            tono: 'critico',
            riga: trans('portale.persona.casa.scaduto', { importo: euro(riepilogo.scaduto) }),
        };
    }

    const prossima = riepilogo.prossima_rata;
    let riga = '';
    if (prossima) {
        riga = prossima.scadenza
            ? trans('portale.persona.casa.prossima', {
                  numero: prossima.numero,
                  giorno: giornoCorto(prossima.scadenza, oggi),
              })
            : trans('portale.persona.casa.prossima_senza_giorno', { numero: prossima.numero });
    }

    return { badge, tono: 'attenzione', riga };
}

export function larghezzaDellaBarra(quota: number | null): string {
    if (quota === null || quota <= 0) {
        return '0%';
    }

    const limitata = Math.min(100, Math.max(1, quota));

    return `${Number(limitata.toFixed(2))}%`;
}

export function classiDellaBarra(): string {
    return 'bg-emerald-500';
}

export function quantiAccesi(gruppi: ReadonlyArray<GruppoDiAvvisi>): { accese: number; totale: number } {
    let accese = 0;
    let totale = 0;

    for (const gruppo of gruppi) {
        for (const voce of gruppo.voci) {
            totale += 1;
            if (voce.acceso) {
                accese += 1;
            }
        }
    }

    return { accese, totale };
}

export function classiDellInterruttore(acceso: boolean): string {
    return acceso ? 'bg-slate-900 dark:bg-neutral-100' : 'bg-slate-200 dark:bg-neutral-700';
}

/**
 * «Elimina l'account» in «I tuoi dati»: un pulsante scritto in rosso, con il rosso dei testi dello studio (`text-red-600 dark:text-red-400`). Il rosso del
 * tema (`text-destructive`, `#ef4444`) sul bianco dava 3,76:1, sotto il 4,5:1 che serve a un testo di 13 px; `#dc2626` dà 4,83:1 (decisione 1547,
 * punto 28 del giro del portale). Sta qui e non nel componente perché i colori non si scrivono a mano nei componenti del portale (`PortaleCorrezioni1Test`).
 */
export const CLASSE_ELIMINA_ACCOUNT =
    'inline-flex min-h-8 cursor-pointer items-center rounded-lg border border-red-300 px-3 text-[13px] font-medium whitespace-nowrap text-red-600 transition-colors hover:bg-red-50/60 dark:border-red-900/70 dark:text-red-400 dark:hover:bg-red-950/40';

function testoONull(valore: string | null): string | null {
    if (valore === null) {
        return null;
    }

    const pulito = valore.trim();

    return pulito === '' ? null : pulito;
}

export function salvaPerEntrare(url: string, dati: DatiPerEntrare, opzioni: VisitOptions = {}): void {
    const corpo: DatiPerEntrare = {
        name: dati.name.trim(),
        email: dati.email.trim(),
        ...(dati.current_password ? { current_password: dati.current_password } : {}),
    };

    router.patch(url, corpo as never, {
        preserveScroll: true,
        only: ['persona', 'raggiunge', 'per_entrare', 'flash'],
        ...opzioni,
    });
}

export function cambiaLaPassword(url: string, dati: PasswordDaCambiare, opzioni: VisitOptions = {}): void {
    router.put(url, dati as never, {
        preserveScroll: true,
        ...opzioni,
    });
}

export function cambiaGliAvvisi(url: string, cambio: CambioDegliAvvisi, opzioni: VisitOptions = {}): void {
    router.patch(url, cambio as never, {
        preserveScroll: true,
        preserveState: true,
        only: ['avvisi', 'flash'],
        ...opzioni,
    });
}

export function chiediDiEliminare(url: string, password: string, opzioni: VisitOptions = {}): void {
    router.post(
        url,
        { password },
        {
            preserveScroll: true,
            only: ['eliminazione', 'flash'],
            ...opzioni,
        },
    );
}

export function annullaLaRichiesta(url: string, opzioni: VisitOptions = {}): void {
    router.delete(url, {
        preserveScroll: true,
        only: ['eliminazione', 'flash'],
        ...opzioni,
    });
}

export function salvaIMieiDati(url: string, dati: DatiDellaPersona, opzioni: VisitOptions = {}): void {
    const corpo: DatiDellaPersona = {
        nome: dati.nome.trim(),
        indirizzo: testoONull(dati.indirizzo),
        codice_fiscale: testoONull(dati.codice_fiscale),
        cellulare: testoONull(dati.cellulare),
        pec: testoONull(dati.pec),
        tipologia_documento: dati.tipologia_documento,
        numero_documento: testoONull(dati.numero_documento),
        scadenza_documento: testoONull(dati.scadenza_documento),
    };

    router.post(url, corpo as never, {
        preserveScroll: true,
        only: ['dati', 'salvati_il', 'flash'],
        ...opzioni,
    });
}
