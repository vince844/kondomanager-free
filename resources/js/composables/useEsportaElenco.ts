// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { computed, ref } from 'vue';
import type { RigaDellaPagina } from '@/lib/esporta/colonneDegliElenchi';
import {
    conteggioDelleScelte,
    conteggioDellElenco,
    conteggioDopoIDuePunti,
    descrizioneDellaStampa,
    parametriDelleScelte,
    parametriDellElenco,
    titoloDelFoglio,
    titoloDellaFinestra,
    type ElencoEsportabile,
    type Foglio,
    type FormatoEsportazione,
} from '@/lib/esporta/stampaElenco';

/**
 * «Esporta» e «Stampa» di un elenco dello studio (decisione 1466): gli indirizzi di tutto l'elenco (con i filtri e l'ordine che il server ha
 * applicato) e delle righe scelte, e ciò che la finestra della stampa deve mostrare, per tutto l'elenco o per le righe scelte. Le tre pagine
 * (condomini, anagrafiche, fornitori) lo usano allo stesso modo; i nomi delle rotte li passano loro, già con il prefisso del pannello.
 */
export function useEsportaElenco(o: {
    elenco: ElencoEsportabile;
    rottaElenco: string;
    rottaScelte: string;
    filtri: () => Record<string, unknown> | null | undefined;
    ordine: () => { sort?: string | null; direction?: string | null };
    totale: () => number;
    scelti: () => number[];
    righe: () => RigaDellaPagina[];
}) {
    const urlElenco = (formato: FormatoEsportazione, stampa?: { colonne: string[]; foglio: Foglio }) =>
        route(o.rottaElenco, parametriDellElenco(o.filtri(), o.ordine(), formato, stampa) as never);
    const urlScelte = (formato: FormatoEsportazione, stampa?: { colonne: string[]; foglio: Foglio }) =>
        route(o.rottaScelte, parametriDelleScelte(o.scelti(), formato, stampa) as never);

    // Le righe scelte vanno in ordine di nome, come il file (il nome è la prima colonna di ogni elenco): il foglio in piccolo e la stampa dicono lo stesso ordine.
    const chiaveDelNome = o.elenco === 'fornitori' ? 'ragione_sociale' : 'nome';
    const righeScelteInOrdineDiNome = (righe: RigaDellaPagina[]) =>
        [...righe].sort((a, b) => String(a[chiaveDelNome] ?? '').localeCompare(String(b[chiaveDelNome] ?? ''), 'it', { sensitivity: 'base' }));

    // Per chi è la stampa resta fino alla prossima apertura: chiudendo, la finestra non cambia le parole mentre sparisce.
    const stampaPer = ref<'elenco' | 'scelte'>('elenco');
    const finestraAperta = ref(false);

    function apriStampa(per: 'elenco' | 'scelte') {
        stampaPer.value = per;
        finestraAperta.value = true;
    }

    const finestra = computed(() => {
        const scelte = stampaPer.value === 'scelte';
        const ids = new Set(o.scelti().map(Number));
        const quante = scelte ? ids.size : o.totale();

        return {
            elenco: o.elenco,
            titolo: titoloDellaFinestra(o.elenco),
            descrizione: descrizioneDellaStampa(o.elenco, quante, scelte),
            titoloDelFoglio: titoloDelFoglio(o.elenco),
            rigaDelFoglio: scelte ? conteggioDelleScelte(o.elenco, quante) : conteggioDellElenco(o.elenco, quante),
            righe: scelte ? righeScelteInOrdineDiNome(o.righe().filter((r) => ids.has(Number(r.id)))) : o.righe(),
            indirizzo: (stampa: { colonne: string[]; foglio: Foglio }) => (scelte ? urlScelte('pdf', stampa) : urlElenco('pdf', stampa)),
        };
    });

    return {
        conteggio: computed(() => conteggioDopoIDuePunti(o.elenco, o.totale())),
        urlExcel: computed(() => urlElenco('xlsx')),
        urlCsv: computed(() => urlElenco('csv')),
        urlSceltiExcel: computed(() => urlScelte('xlsx')),
        urlSceltiCsv: computed(() => urlScelte('csv')),
        finestraAperta,
        apriStampa,
        finestra,
    };
}
