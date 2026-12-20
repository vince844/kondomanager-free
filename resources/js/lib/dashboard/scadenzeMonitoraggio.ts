// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { meseBreve } from '@/lib/mesiBrevi';

export type OrizzonteScadenza = 'tutte' | 'scadute' | '7gg' | '30gg';
export type TipoScadenza = 'fornitori' | 'f24' | 'rate' | 'assemblee' | 'agenda';
export type FiltroTipoScadenza = 'tutte' | TipoScadenza;

export interface VoceScadenzaStudio {
    id: string;
    data: string;
    orizzonte: 'scadute' | '7gg' | '30gg';
    giorni_delta: number;
    tipo: TipoScadenza;
    titolo: string;
    dettaglio: string;
    condominio_id: number | null;
    condominio: string;
    importo_cents: number | null;
    uscita: boolean;
    azione_label: string;
    url: string;
}

export interface DatiScadenzeStudio {
    oggi: string;
    riepilogo: {
        scadute_count: number;
        scadute_cents: number;
        prossimi_7gg_count: number;
        prossimi_30gg_count: number;
        uscite_previste_cents: number;
        uscite_previste_count: number;
    };
    voci: VoceScadenzaStudio[];
}

export type AreaControlloKey = 'liquidita' | 'morosita' | 'f24' | 'fornitori' | 'adempimenti';
export type StatoMonitoraggio = 'critico' | 'attenzione' | 'regolare';
export type FiltroStatoMonitoraggio = 'attenzionati' | 'critico' | 'attenzione' | 'regolare' | 'tutti';

export interface AnomaliaCondominio {
    area: AreaControlloKey;
    label: string;
    testo: string;
    gravita: 'critico' | 'attenzione';
    url: string;
}

export interface CondominioMonitoraggio {
    id: number;
    nome: string;
    unita: number;
    riscossione: number;
    emesso_cents: number;
    insoluto_cents: number;
    liquidita_cents: number;
    stato: StatoMonitoraggio;
    anomalie: AnomaliaCondominio[];
    azione_principale: {
        label: string;
        url: string;
    };
    gestionale_url: string;
}

export interface AreaMonitoraggio {
    key: AreaControlloKey;
    condomini_count: number;
    critici_count: number;
    // La regola con le soglie, dal server (`StudioMonitoraggioService::CRITERI`): la scheda mostra questa.
    criterio?: string;
}

export interface DatiMonitoraggioStudio {
    riepilogo: {
        totale_condomini: number;
        regolari: number;
        attenzione: number;
        critici: number;
        verifiche_aperte: number;
    };
    aree: AreaMonitoraggio[];
    condomini: CondominioMonitoraggio[];
}

export interface DefinizioneAreaControllo {
    key: AreaControlloKey;
    titolo: string;
    nomeBreve: string;
    criterio: string;
}

export const AREE_CONTROLLO_STUDIO: ReadonlyArray<DefinizioneAreaControllo> = [
    {
        key: 'liquidita',
        titolo: 'Liquidità e cassa',
        nomeBreve: 'Liquidità',
        criterio: 'Saldo negativo o disponibilità sotto € 1.500,00',
    },
    {
        key: 'morosita',
        titolo: 'Morosità e incassi',
        nomeBreve: 'Morosità',
        criterio: 'Riscossione sotto il 75% o persone oltre i sei mesi',
    },
    {
        key: 'f24',
        titolo: 'Fisco e deleghe F24',
        nomeBreve: 'Fisco e F24',
        criterio: 'Deleghe F24 o ritenute da versare',
    },
    {
        key: 'fornitori',
        titolo: 'Fatture fornitori',
        nomeBreve: 'Fornitori',
        criterio: 'Fatture scadute o in scadenza entro 15 giorni',
    },
    {
        key: 'adempimenti',
        titolo: 'Rendiconti e assemblee',
        nomeBreve: 'Adempimenti',
        criterio: 'Rendiconto non approvato entro i 180 giorni o nessuna assemblea nell\'anno',
    },
];

export function formatGiornoMese(isoDate: string): { giorno: string; mese: string } {
    const parti = isoDate.split('-');
    if (parti.length !== 3) {
        return { giorno: '—', mese: '' };
    }
    return {
        giorno: parti[2].padStart(2, '0'),
        mese: meseBreve(Number(parti[1])),
    };
}

export function etichettaDeltaScadenza(delta: number): string {
    if (delta < -1) {
        return `Scaduta ${Math.abs(delta)} gg fa`;
    }
    if (delta === -1) {
        return 'Scaduta ieri';
    }
    if (delta === 0) {
        return 'Scade oggi';
    }
    if (delta === 1) {
        return 'Domani';
    }

    return `tra ${delta} gg`;
}

export function etichettaTipoScadenza(tipo: TipoScadenza): string {
    switch (tipo) {
        case 'fornitori':
            return 'Fornitori';
        case 'f24':
            return 'F24';
        case 'rate':
            return 'Rate';
        case 'assemblee':
            return 'Assemblee';
        case 'agenda':
            return 'Agenda';
    }
}

export function matchOrizzonteScadenza(voce: VoceScadenzaStudio, orizzonte: OrizzonteScadenza): boolean {
    if (orizzonte === 'tutte') {
        return true;
    }
    if (orizzonte === 'scadute') {
        return voce.orizzonte === 'scadute';
    }
    if (orizzonte === '7gg') {
        return voce.orizzonte === '7gg';
    }

    return voce.orizzonte === '7gg' || voce.orizzonte === '30gg';
}

export function filtraVociScadenze(
    voci: ReadonlyArray<VoceScadenzaStudio>,
    orizzonte: OrizzonteScadenza,
    tipo: FiltroTipoScadenza,
): VoceScadenzaStudio[] {
    return voci.filter((v) => {
        if (!matchOrizzonteScadenza(v, orizzonte)) {
            return false;
        }

        return tipo === 'tutte' || v.tipo === tipo;
    });
}

export interface GeometriaAnelloSalute {
    circonferenza: number;
    lReg: number;
    lAtt: number;
    lCrit: number;
    offReg: number;
    offAtt: number;
    offCrit: number;
    percRegolari: number;
    percAttenzione: number;
    percCritici: number;
}

/**
 * Stessa identica geometria di anello continuo sia per lo studio (N condomini) sia per il
 * check-up a 5 aree del singolo condominio filtrato: archi continui Regolari → Attenzione → Critici.
 */
export function calcolaAnelloSalute(
    regolari: number,
    attenzione: number,
    critici: number,
    raggio = 64,
): GeometriaAnelloSalute {
    const circonferenza = 2 * Math.PI * raggio;
    const totale = Math.max(1, regolari + attenzione + critici);
    const pReg = regolari / totale;
    const pAtt = attenzione / totale;
    const pCrit = critici / totale;
    const segmentiAttivi = (regolari > 0 ? 1 : 0) + (attenzione > 0 ? 1 : 0) + (critici > 0 ? 1 : 0);
    const gap = segmentiAttivi > 1 ? 5 : 0;

    return {
        circonferenza,
        lReg: regolari > 0 ? Math.max(2, pReg * circonferenza - gap) : 0,
        lAtt: attenzione > 0 ? Math.max(2, pAtt * circonferenza - gap) : 0,
        lCrit: critici > 0 ? Math.max(2, pCrit * circonferenza - gap) : 0,
        offReg: 0,
        offAtt: -(pReg * circonferenza),
        offCrit: -((pReg + pAtt) * circonferenza),
        percRegolari: Math.round(pReg * 100),
        percAttenzione: Math.round(pAtt * 100),
        percCritici: Math.round(pCrit * 100),
    };
}

export interface EsitoAreaSingoloCondominio {
    key: AreaControlloKey;
    titolo: string;
    nomeBreve: string;
    statoArea: 'ok' | 'attenzione' | 'critico';
    anomalia: AnomaliaCondominio | null;
}

export function checkupAreeSingoloCondominio(condominio: CondominioMonitoraggio): EsitoAreaSingoloCondominio[] {
    return AREE_CONTROLLO_STUDIO.map((def) => {
        const anomalia = condominio.anomalie.find((a) => a.area === def.key) ?? null;
        const statoArea = !anomalia ? 'ok' : anomalia.gravita === 'critico' ? 'critico' : 'attenzione';

        return {
            key: def.key,
            titolo: def.titolo,
            nomeBreve: def.nomeBreve,
            statoArea,
            anomalia,
        };
    });
}

export function filtraCondominiMonitoraggio(
    condomini: ReadonlyArray<CondominioMonitoraggio>,
    filtro: FiltroStatoMonitoraggio,
    area: AreaControlloKey | null,
    singoloCondominio: boolean,
): CondominioMonitoraggio[] {
    return condomini.filter((c) => {
        if (!singoloCondominio) {
            if (filtro === 'attenzionati' && c.stato === 'regolare') {
                return false;
            }
            if (filtro === 'critico' && c.stato !== 'critico') {
                return false;
            }
            if (filtro === 'attenzione' && c.stato !== 'attenzione') {
                return false;
            }
            if (filtro === 'regolare' && c.stato !== 'regolare') {
                return false;
            }
        }
        if (area && !c.anomalie.some((an) => an.area === area)) {
            return false;
        }

        return true;
    });
}
