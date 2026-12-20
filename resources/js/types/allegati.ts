// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

export type AllegatoAccesso = 'aperti' | 'consultazione' | 'riservati';
export type AllegatoStato = 'pubblicato' | 'in_attesa';
export type AllegatoTipoElemento = 'segnalazioni' | 'comunicazioni';

export interface AllegatoItem {
    id: number;
    nome: string;
    mime_type: string;
    dimensione: number;
    stato: AllegatoStato;
    autore: string;
    caricato_il: string | null;
    url_apri: string;
    url_scarica: string;
    puo_modificare: boolean;
    puo_eliminare: boolean;
    puo_approvare: boolean;
}

export interface AllegatiConfig {
    accesso: AllegatoAccesso;
    moderati: boolean;
    puo_caricare: boolean;
    puo_impostare: boolean;
    massimo: number;
    // Coda 683 (4): quanti file ha l'elemento in tutto, anche quelli che chi guarda non vede.
    totale?: number;
    rimasti: number;
    limite_file: string;
    formati: string[];
}

export interface AllegatoRigaPagina {
    id: number;
    nome: string;
    tipo: AllegatoTipoElemento;
    elemento: string;
    url_elemento: string;
    condomini: string[];
    autore: string;
    caricato_il: string | null;
    stato: AllegatoStato;
    dimensione: number;
    url_apri: string;
    url_scarica: string;
    puo_approvare: boolean;
    puo_eliminare: boolean;
}

export interface AllegatiFiltri {
    // La pagina nuova (decisioni 940 e 971): la ricerca, la linguetta dello stato, la card «Questo mese», le voci del menu
    // «Filtri». I collegamenti di prima (`tipo`, `autore`) arrivano già tradotti dal server; `stato` resta com'era.
    cerca: string;
    stato?: '' | 'pubblicato' | 'in_attesa';
    card: '' | 'questo_mese';
    filtri: string[];
    // Il tipo c'è solo con un elemento: il numero da solo non dice se è una segnalazione o una comunicazione.
    tipo: string;
    condominio_id: number | null;
    // Un elemento solo (la segnalazione o la comunicazione) e il suo nome, da «Modera» dell'Action inbox.
    elemento?: number | null;
    elemento_nome?: string | null;
    dal: string;
    al: string;
}

