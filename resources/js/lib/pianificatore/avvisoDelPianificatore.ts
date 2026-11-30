// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I testi dell'avviso del pianificatore in cima alla dashboard e dello stato in «Automazione cloud». I dati arrivano dal server già decisi
 * (`AvvisoDelPianificatore`, `StatoDelPianificatore::perLaPagina()`): qui si scrivono soltanto le frasi, con le date nel fuso di chi guarda.
 */

export type Rimedio = 'accendi_interno' | 'automazione_cloud' | 'seconda_riga' | 'alle_richieste' | 'chi_gestisce' | 'contenitore';

export interface AvvisoPianificatore {
    tipo: 'fermo' | 'arretrato';
    dal: string | null;
    lavori_in_attesa: number;
    rimedio: Rimedio;
    puo_cambiare: boolean;
    link: string | null;
    comando: string | null;
}

export interface TestiDellAvviso {
    titolo: string;
    testo: string;
    pulsante: string | null;
}

const due = (n: number) => String(n).padStart(2, '0');
const ora = (d: Date) => `${due(d.getHours())}:${due(d.getMinutes())}`;
const stessoGiorno = (a: Date, b: Date) => a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();

/** «3 giorni», «1 ora», «25 minuti»: quanto tempo è passato, arrotondato per difetto, mai meno di un minuto. */
export function daQuanto(dal: Date, adesso: Date = new Date()): string {
    const minuti = Math.max(1, Math.floor((adesso.getTime() - dal.getTime()) / 60000));
    if (minuti < 60) return minuti === 1 ? '1 minuto' : `${minuti} minuti`;
    const ore = Math.floor(minuti / 60);
    if (ore < 24) return ore === 1 ? '1 ora' : `${ore} ore`;
    const giorni = Math.floor(ore / 24);
    return giorni === 1 ? '1 giorno' : `${giorni} giorni`;
}

/** «da oggi, 09:10», «da ieri, 18:40», «dal 30/11, 18:40». */
export function daQuando(dal: Date, adesso: Date = new Date()): string {
    const ieri = new Date(adesso);
    ieri.setDate(ieri.getDate() - 1);
    if (stessoGiorno(dal, adesso)) return `da oggi, ${ora(dal)}`;
    if (stessoGiorno(dal, ieri)) return `da ieri, ${ora(dal)}`;
    return `dal ${due(dal.getDate())}/${due(dal.getMonth() + 1)}, ${ora(dal)}`;
}

const PULSANTI: Record<Rimedio, string | null> = {
    accendi_interno: 'Accendi il pianificatore interno',
    automazione_cloud: 'Apri Automazione cloud',
    seconda_riga: 'Aggiungi la seconda riga',
    alle_richieste: null,
    chi_gestisce: null,
    contenitore: null,
};

/** Le frasi dell'avviso: titolo, testo e il pulsante del rimedio (`null` quando il rimedio è una frase). */
export function testiDellAvviso(avviso: AvvisoPianificatore, adesso: Date = new Date()): TestiDellAvviso {
    const dal = avviso.dal ? new Date(avviso.dal) : null;
    const fermo = avviso.tipo === 'fermo';

    const titolo = fermo
        ? (dal ? `Il pianificatore non gira da ${daQuanto(dal, adesso)}` : 'Il pianificatore non gira')
        : `${avviso.lavori_in_attesa === 1 ? '1 lavoro' : `${avviso.lavori_in_attesa} lavori`} in attesa${dal ? ' ' + daQuando(dal, adesso) : ''}`;

    if (!avviso.puo_cambiare) {
        return {
            titolo,
            testo: fermo
                ? "Le scadenze non arrivano nell'Action inbox. Avvisa l'amministratore dello studio."
                : "Lo scadenziario e l'F24 non si aggiornano. Avvisa l'amministratore dello studio.",
            pulsante: null,
        };
    }

    let testo = fermo
        ? "Le scadenze delle fatture e i promemoria F24 non arrivano nell'Action inbox, e i lavori in programma non partono."
        : avviso.rimedio === 'seconda_riga'
          ? "Lo scadenziario e l'F24 non si aggiornano: sul server manca la riga che li fa partire."
          : "Lo scadenziario e l'F24 non si aggiornano: i lavori in attesa non partono.";

    if (avviso.rimedio === 'alle_richieste') testo = "Lo scadenziario e l'F24 si aggiornano con un po' di ritardo: i lavori in attesa partono alle prossime pagine che apri.";
    if (avviso.rimedio === 'chi_gestisce') testo += " Avvisa chi gestisce l'installazione.";
    if (avviso.rimedio === 'contenitore') testo += ' Qui lo fanno girare i processi del contenitore: riavvia il contenitore.';

    return { titolo, testo, pulsante: PULSANTI[avviso.rimedio] };
}

/** La sorgente del battito come la dice la card di «Automazione cloud»: con che cosa è partito l'ultimo giro; `null` se non si sa. */
export function conCheCosaGira(sorgente: string | null): string | null {
    switch (sorgente) {
        case 'system':
            return 'con il cron del server';
        case 'webhook':
            return 'con cron-job.org';
        case 'richiesta':
            return 'con il pianificatore interno';
        default:
            return null;
    }
}

/** «40 secondi fa», «3 minuti fa», «2 giorni fa». */
export function quantoFa(quando: Date, adesso: Date = new Date()): string {
    const secondi = Math.max(0, Math.floor((adesso.getTime() - quando.getTime()) / 1000));
    if (secondi < 60) return secondi === 1 ? '1 secondo fa' : `${secondi} secondi fa`;
    return `${daQuanto(quando, adesso)} fa`;
}
