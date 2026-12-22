// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I dati delle cinque pagine dell'importazione, come li manda `ImportController`, per i test delle pagine. Nomi e cifre inventati.
 */
import { defineComponent, h } from 'vue';

/** Il menu finto al posto di `MenuFiltroSelect`: mostra il valore e il segnaposto; al clic sceglie la seconda voce. */
export const MenuFinto = defineComponent({
    name: 'MenuFiltroSelect',
    inheritAttrs: false,
    props: ['modelValue', 'options', 'placeholder', 'clearable', 'disabled', 'ariaLabel', 'searchable', 'id', 'compatto', 'altezzaMedia', 'errore', 'testoVuoto', 'placeholderRicerca', 'loading'],
    emits: ['update:modelValue', 'open'],
    setup: (p: Record<string, any>, { emit }) => () => h('button', {
        type: 'button',
        class: 'menu-finto',
        'data-valore': p.modelValue ?? '',
        'aria-label': p.ariaLabel,
        disabled: p.disabled || undefined,
        onClick: () => emit('update:modelValue', p.options[1].value),
    }, `${p.modelValue ?? p.placeholder} | ${p.options.map((o: { label: string }) => o.label).join(' | ')}`),
});

/** L'indirizzo finto: il nome della rotta e i suoi parametri, così si legge quale riga è stata toccata. */
export function rotta(nome: string, parametri?: unknown): string {
    if (parametri === undefined) return `/${nome}`;
    const valori = Array.isArray(parametri) ? parametri : typeof parametri === 'object' && parametri !== null ? Object.values(parametri) : [parametri];

    return `/${nome}/${valori.join('/')}`;
}

export const STUBS = {
    AppLayout: { props: ['sfondo', 'breadcrumbs'], template: '<div class="telaio" :data-sfondo="sfondo"><slot /></div>' },
    PageHeaderGuide: { template: '<div class="testata-vecchia" />' },
    ImportGuide: { props: ['open'], template: '<div class="guida-finta" :data-aperta="open ? \'si\' : \'no\'" />' },
};

export const aMeta = (altro: Record<string, unknown> = {}) => ({
    uuid: 'u-a', condominio: 'Condominio Esempio', file_nomi: ['a.xls'], livello_corrente: 'unita', iniziata_il: '08/12/2026 alle 18:20', file: 4, posizione: 4, livelli_totali: 8, ha_scritto: true,
    file_dei_saldi: null, con_scelte: false, riprendi: '/import/u-a/riconoscimento', ...altro,
});
export const hub = (altro: Record<string, unknown> = {}) => ({ interrotte: [], formati: ['xls', 'xlsx', 'csv'], dimensione_massima: '25 MB', ...altro });

export const TIPI = [
    { valore: 'elenco_unita', etichetta: 'Elenco unità', produce: 'Persone · Unità', importabile: true },
    { valore: 'riparto_consuntivo', etichetta: 'Riparto consuntivo', produce: 'Saldi di apertura', importabile: true },
    { valore: 'elenco_attivita', etichetta: 'Elenco attività', produce: 'Niente: Kondomanager non importa le pratiche', importabile: false },
];
export const unFile = (altro: Record<string, unknown> = {}) => ({
    id: 7, nome: 'Elenco unità.xls', dimensione_kb: 42, tipo: 'elenco_unita', tipo_etichetta: 'Elenco unità', produce: 'Persone · Unità', importabile: true, confidenza: 98, fiducia: 'alta',
    forzato: false, foglio: 'Foglio1', colonne_riconosciute: ['Edificio', 'Scala'], colonne_ignorate: ['Colore etichetta'], errore: null, ...altro,
});
export const riconoscimento = (file: unknown[] = [unFile()], altro: Record<string, unknown> = {}) => ({ lotto: { uuid: 'u-1', stato: 'in_corso' }, file, tipi: TIPI, mancanti: [], ...altro });

export const rilievo = (messaggio: string, altro: Record<string, unknown> = {}) => ({ severita: 'avviso', codice: 'x.y', messaggio, rimedio: null, riga: null, colonna: null, foglio: null, ...altro });
export const livelloVerifica = (chiave: string, etichetta: string, altro: Record<string, unknown> = {}) => ({
    chiave, etichetta, contatori: { totali: 10, valide: 10, da_decidere: 0, errori: 0 }, confermabile: true, errori: [], da_decidere: [], avvisi: [], ...altro,
});
export const PASSI = [
    { chiave: 'condominio', etichetta: 'Condominio', stato: 'pronto' }, { chiave: 'capitoli', etichetta: 'Capitoli di spesa', stato: 'assente' }, { chiave: 'unita', etichetta: 'Unità immobiliari', stato: 'errori' },
];
export const DESTINAZIONE = {
    condomini: [{ id: 3, nome: 'Condominio Via dei Tigli 8', codice_fiscale: null }, { id: 9, nome: 'Residenza Le Querce', codice_fiscale: null }],
    esercizio_aperto: { 3: { nome: '2026', periodo: '01/01/2026 – 31/12/2026' }, 9: { nome: '2025/2026', periodo: '01/10/2025 – 30/09/2026' } },
    scelto_condominio: null, senza_permesso: false,
};
export const verifica = (altro: Record<string, unknown> = {}) => ({
    lotto: { uuid: 'u-1', stato: 'in_corso' }, livelli: [livelloVerifica('condominio', 'Condominio ed esercizio')], letture: [{ file: 'Elenco unità.xls', tipo: 'Elenco unità', righe: 33 }],
    confermabile: true, senza_errori: true, passi: PASSI, destinazione: null, ...altro,
});

export const legami = (n: number) => Array.from({ length: n }, (_, i) => ({ unita: `int. ${i + 1}`, persona: `PERSONA ${i + 1}`, ruolo: 'proprietario', nota: i === 0 ? '50 %' : null }));
export function conferma(anteprima: Record<string, unknown> = {}, altro: Record<string, unknown> = {}) {
    return {
        lotto: { uuid: 'u-1', stato: 'in_corso' },
        anteprima: {
            condominio: { nome: 'Condominio Esempio', codice_fiscale: null, indirizzo: 'Via Roma 12', esercizio: { etichetta: '2025/2026', dal: '01/10/2025', al: '30/09/2026', solare: false } },
            collisioni: { totale: 0, voci: [] },
            titolarita: { totale: 2, unita_coinvolte: 2, unita_senza_titolare: [], elenco: legami(2) },
            persone: { totale: 33, senza_codice_fiscale: 3, da_dividere: [] },
            unita: { totale: 2, elenco: [{ chiave: 'a', nome: 'int. 1' }, { chiave: 'b', nome: 'int. 2' }] },
            tabelle: [{ nome: 'Tabella A', partecipanti: 24, somma: 1000, parziale: false, parti_uguali: false }],
            saldi: {
                righe: 28, totale_riferimento: '€ 3.024,30', somma_righe: '€ 3.024,30', arrotondamenti: '€ 0,00', scarto: '€ 0,00', quadra: true, fonte: 'riparto consuntivo', verificabile: true,
                da_titolari_cessati: 0, importo_cessati: '€ 0,00',
            },
            totale_record: 142,
            ...anteprima,
        },
        decisioni: {}, confermabile: true, senza_saldi: { possibile: false, motivi: [], non_entra: [] }, esercizi_aperti: null, saldi_da_assegnare: [], ...altro,
    };
}
export const collisione = (altro: Record<string, unknown> = {}) => ({
    chiave_decisione: 'soggetti:rossi mario', cosa: 'persona', nome: 'ROSSI MARIO', esistente: 'Rossi Mario', motivo: 'nome', scelte: ['unisci', 'salta'], ...altro,
});
export const SALDO = {
    chiave: 'saldi:unita:aaaa', persona: 'VERDI ANNA', unita_del_riparto: '01', importo: '€ 120,00', verso: 'debito', consigliata: '1-B-1', compare_in: 1, scelta: null,
    candidate: [{ chiave: '1-A-1', descrizione: 'Gruppo A · n. 1', persone: ['ROSSI ELSA'] }, { chiave: '1-B-1', descrizione: 'Gruppo B · n. 1', persone: ['VERDI ANNA'] }],
};

export const rigaEsito = (livello: string, etichetta: string, altro: Record<string, unknown> = {}) => ({
    livello, etichetta, creati: 2, uniti: 0, saltati: 0, riuscito: true, gia_a_posto: false, saltato: false, prerequisiti_mancanti: [], rilievi: [], avvisi: [], ...altro,
});
export const SI_ANNULLA = { possibile: true, motivo: null, aiuto: null, impedimenti: {}, conteggi: { condominio: 1, esercizi: 1, soggetti: 31 }, condominio: 'Condominio Esempio' };
export const esito = (livelli: unknown[] = [rigaEsito('condominio', 'Condominio')], altro: Record<string, unknown> = {}, lotto: Record<string, unknown> = {}) => ({
    lotto: {
        uuid: 'u-1', riprendi: '/import/u-1/riconoscimento', stato: 'completato', condominio: 'Condominio Esempio', condominio_id: 1, url_condominio: '/c/1', url_controlli: '/c/1/controlli', url_rapporto: '/import/u-1/rapporto', url_piano_conti: '/c/1/conti', url_saldi: '/c/1/saldi',
        riferimento: 'B4DDCE13', completato_at: '09/12/2026 alle 15:42', ...lotto,
    },
    rapporto: { livelli, saldi: { scarto: '€ 0,00', quadra: true } },
    saltati: {}, controlli: [], annullamento: SI_ANNULLA, ...altro,
});
/** Una voce di «Da controllare», come la manda `ImportController::esito()`. */
export const controllo = (codice: string, messaggi: string[], altro: Record<string, unknown> = {}) => ({
    chiave: `${codice.split('.')[0]}:${codice}`, livello: codice.split('.')[0], codice, titolo: messaggi[0], messaggi, rimedio: null, quante: messaggi.length, rimaste: null, stato: 'aperto', destinazione: null, ...altro,
});
