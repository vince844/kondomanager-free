// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/** La strada della chiusura (1.13.0-beta.3, tappa 5): la forma della proprietà `strada_chiusura` e i motivi dell'annullamento, con le parole della finestra. */
export interface PassoDellaStrada {
    chiave: 'apri' | 'presentato' | 'assemblea' | 'approva' | 'conguaglio' | 'blocca';
    nome: string;
    stato: 'fatto' | 'adesso' | 'dopo';
    data: string | null;
    riga: string;
}

export interface AzioneDellaStrada {
    tipo: 'link' | 'finestra';
    etichetta: string;
    href?: string;
    chiave?: 'riparto' | 'blocca';
}

export interface StradaDellaChiusura {
    esercizio: { id: number; nome: string; il: string; anno: string; stato: string };
    passi: PassoDellaStrada[];
    azione: AzioneDellaStrada;
    secondarie: Array<{ chiave: 'riparto' | 'stampa_riporto' | 'rifai' | 'annulla'; etichetta: string }>;
    altro_anno: string | null;
    blocco: { dal: string | null; perche: string | null; frase: string | null };
    con_le_righe_fuori: boolean;
    fuori: Array<{ nome: string; unita: string; frase: string }>;
    con_un_riporto: Array<{ nome: string; unita: string | null }>;
    indirizzi: {
        riparto: string; annulla: string; rifai: string; blocca: string;
        /** Le rotte della finestra «Manda la stampa del riporto»: null finché il conguaglio non è riportato. */
        stampa_riporto?: { opzioni: string; anteprima: string; invia: string; pdf: string } | null;
    };
    /** Chi ha già ricevuto la stampa del riporto per email: l'annullamento non la ritira. */
    stampa_riporto_partita?: { partita: string[]; in_coda: string[] };
    verbale: { data: string | null; numero: string | null } | null;
}

export const MOTIVI_DELL_ANNULLAMENTO: Array<{ valore: string; etichetta: string; sotto: string }> = [
    { valore: 'errore_materiale', etichetta: 'Errore materiale', sotto: 'Una cifra o un dato sbagliato, corretto il quale si approva di nuovo.' },
    { valore: 'delibera_impugnata', etichetta: 'Delibera impugnata o annullata', sotto: 'L\'assemblea deve deliberare di nuovo.' },
    { valore: 'fatto_sopravvenuto', etichetta: 'Fatto sopravvenuto', sotto: 'È successo qualcosa dopo l\'approvazione che cambia i conti.' },
];
