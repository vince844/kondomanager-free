// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Che cosa dice il carrello del piano da fatture sotto ogni fattura: la competenza dichiarata, o che cosa ne farà il
 * riparto senza. Stava tutto in una catena di `v-if` dentro `PianiRateNew.vue`, e la decisione 26 (1.11.0-beta.35) ci aveva
 * messo la riga della pregressa senza periodo **prima** di quella dell'«Urgenza» — R3 della Fase 1-bis:
 *
 * - sulla gestione straordinaria la riga diceva «si ripartirà sui giorni di quest'anno», e invece decide la delibera
 *   (tutto a chi è titolare quel giorno, decisione 12), come dice già il cancello (`DestinatariWarning.vue`);
 * - con «Urgenza» nascondeva l'avviso che il riparto si ferma su quella fattura, che prima della beta c'era.
 *
 * Qui le varianti stanno in una funzione sola, provata una per una (`avvisoCarrello.test.ts`).
 *
 * R2 della Fase 1-bis: una pregressa registrata prima della beta.35 può avere come periodo la data dell'assemblea di
 * quest'anno, che la finestra della motivazione precompilava. Il server la segnala (`periodo_nell_esercizio`), e il
 * carrello lo dice accanto alla competenza.
 *
 * Coda 688: con «Urgenza» e il giorno dei lavori del piano (`giornoDeiLavori`) la fattura senza periodo non ferma più il
 * riparto: prende quel giorno, e il carrello lo dice.
 */
import { euro } from '@/lib/gestionale/fatture/fatturaRettificata';
import { giornoItaliano } from '@/lib/giorno';

export interface VoceCarrello {
    ha_competenza: boolean;
    competenza?: string | null;
    senza_periodo?: boolean;
    /** Una fattura non pregressa senza competenza, con la data prima dell'inizio dell'esercizio: una spesa vecchia senza periodo. */
    spesa_vecchia?: boolean;
    periodo_nell_esercizio?: boolean;
    selezionata?: boolean;
    /** Le righe di un'unità con la data fuori dal periodo del piano che hanno il menu «A chi va» (`AChiVaLaSpesaVecchia`). */
    a_chi_va?: unknown[];
}

export interface ContestoCarrello {
    gestioneStraordinaria: boolean;
    urgenza: boolean;
    /** Coda 688: «Lavori ordinati il …» del piano, `aaaa-mm-gg`, con «Urgenza» su una gestione straordinaria. */
    giornoDeiLavori?: string | null;
}

export interface AvvisoCarrello {
    /** `nota` è grigia, `avviso` ambra con il triangolo. */
    tono: 'nota' | 'avviso';
    testo: string;
}

const STORNA = 'Una pregressa non si modifica: si storna e si registra di nuovo con il periodo.';
const PAGA_CHI_ERA_TITOLARE = 'Per farla pagare a chi era titolare allora, scrivi il periodo sulla fattura';

export function avvisoFatturaNelCarrello(f: VoceCarrello, c: ContestoCarrello): AvvisoCarrello | null {
    if (f.ha_competenza) {
        if (f.periodo_nell_esercizio) {
            return {
                tono: 'avviso',
                testo: `Competenza dichiarata: ${f.competenza}. Il periodo non si chiude prima di quest'esercizio: la paga chi è titolare in quel periodo, non chi lo era quando il costo è maturato. ${STORNA}`,
            };
        }

        return { tono: 'nota', testo: `Competenza dichiarata: ${f.competenza}` };
    }

    const giorno = c.gestioneStraordinaria && c.urgenza && c.giornoDeiLavori ? giornoItaliano(c.giornoDeiLavori) : '';

    if (f.senza_periodo) {
        if (giorno) {
            return { tono: 'avviso', testo: `Pregressa senza periodo dichiarato: la paga per intero chi era titolare il ${giorno}, il giorno dei lavori del piano, non chi lo era quando il costo è maturato.` };
        }
        if (c.gestioneStraordinaria && c.urgenza) {
            return { tono: 'avviso', testo: `Pregressa senza periodo dichiarato: con «Urgenza» il riparto si fermerà su questa fattura. ${STORNA}` };
        }
        if (c.gestioneStraordinaria) {
            return { tono: 'avviso', testo: 'Pregressa senza periodo dichiarato: la paga per intero chi è titolare alla data della delibera, non chi lo era quando il costo è maturato.' };
        }

        return { tono: 'avviso', testo: `Pregressa senza periodo dichiarato: si ripartirà sui giorni di quest'anno, non su quelli in cui il costo è maturato, anche la parte di una sola unità. ${PAGA_CHI_ERA_TITOLARE}: una pregressa si storna e si registra di nuovo con il periodo.` };
    }

    // La spesa vecchia senza periodo, non pregressa: sull'ordinaria il riparto non indovina chi era titolare quando il costo è maturato, e divide sui giorni
    // di quest'anno anche la parte di una sola unità (`CalcoloQuoteService::giornoDellaSpesaPersonale`). Sulla straordinaria decide la delibera.
    // Con il menu «A chi va» sotto la fattura la scelta si fa lì: la frase che manda a scrivere il periodo non serve.
    if (f.spesa_vecchia && !c.gestioneStraordinaria && !(f.a_chi_va && f.a_chi_va.length > 0)) {
        return { tono: 'avviso', testo: `Fattura di prima dell'esercizio, senza competenza dichiarata: si ripartirà sui giorni di quest'anno, anche la parte di una sola unità. ${PAGA_CHI_ERA_TITOLARE}.` };
    }

    if (giorno && f.selezionata) {
        return { tono: 'nota', testo: `Senza competenza dichiarata: prende il giorno dei lavori del piano, il ${giorno}.` };
    }
    if (c.gestioneStraordinaria && c.urgenza && f.selezionata) {
        return { tono: 'avviso', testo: 'Senza competenza dichiarata: il riparto si fermerà su questa fattura.' };
    }

    return null;
}

/**
 * Le fatture scelte senza competenza, che con «Urgenza» fermano il riparto: le correnti si dichiarano sulla fattura, le
 * pregresse no — si stornano e si registrano di nuovo. Il riquadro della delibera le contava insieme e chiedeva a tutte
 * di «dichiararla» (R20 della Fase 1-bis).
 */
export function senzaCompetenzaScelte(fatture: VoceCarrello[]): { correnti: number; pregresse: number } {
    const scelte = fatture.filter(f => f.selezionata && !f.ha_competenza);

    return {
        correnti: scelte.filter(f => !f.senza_periodo).length,
        pregresse: scelte.filter(f => f.senza_periodo).length,
    };
}

/**
 * Coda 165 (1.11.0-beta.36): la riga che spiega un «da finanziare» più basso della fattura. Il carrello offre la fattura
 * rettificata da una nota del fornitore **al netto** (`NettoNoteCollegate`), e senza questa riga il numero più basso resta
 * senza spiegazione. `null` se la fattura non ha note collegate. Gli importi arrivano in euro, come il resto del carrello.
 */
export interface VoceCarrelloConNote {
    totale_straordinario: number;
    totale_netto?: number;
    note_collegate?: Array<{ numero: string; data?: string | null; importo: number }>;
}

export function notaCollegataNelCarrello(f: VoceCarrelloConNote): string | null {
    const note = f.note_collegate ?? [];
    if (note.length === 0) return null;

    const nomi = note.map(n => `n. ${n.numero}`);
    const quali = note.length === 1
        ? `della nota di credito ${nomi[0]}`
        : `delle note di credito ${nomi.slice(0, -1).join(', ')} e ${nomi[nomi.length - 1]}`;
    const totale = Math.round(f.totale_straordinario * 100);
    const netto = Math.round((f.totale_netto ?? f.totale_straordinario) * 100);

    if (netto < totale) {
        return `Al netto ${quali}: la fattura vale ${euro(netto)} per il piano, invece di ${euro(totale)}.`;
    }

    // Non si dice dove sta la nota: può essere sulla parte a preventivo, o su una voce o un'unità che la fattura non ha
    // (testuale della Fase 1-bis — «parte a preventivo» era falso nel secondo caso, e per una pregressa).
    return note.length === 1
        ? `La nota di credito ${nomi[0]} non riduce la parte che il piano finanzia, che resta ${euro(totale)}.`
        : `Le note di credito ${nomi.join(', ')} non riducono la parte che il piano finanzia, che resta ${euro(totale)}.`;
}
