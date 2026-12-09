// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { Component } from 'vue';

/** I quattro momenti (decisione 1081): `aperto` è l'esercizio in corso; `chiuso` resta solo da una versione di prima. */
export type MomentoDellEsercizio = 'aperto' | 'terminato' | 'approvato' | 'bloccato' | 'chiuso';

export interface Esercizio {
    id: number
    nome: string
    descrizione: string
    note: string,
    data_inizio: string,
    data_fine: string | null,
    stato: MomentoDellEsercizio;
}

export interface StatusType {
  value: string;
  label: string;
  icon: Component;
  colorClass: string;
}
/** Il flash del rifiuto «apri il 2027» (decisione 1125, `HandleInertiaRequests`): i dati del pulsante, l'etichetta e il periodo da aprire. */
export interface PulsanteEsercizioDaAprire { da_aprire: string; dal: string; al: string }

/**
 * Il flash del ritorno dopo «Apri il 2027» (`HandleInertiaRequests`): i nomi dell'esercizio aperto e di quello diventato terminato, e l'indirizzo del
 * riepilogo dell'apertura in PDF (decisione 1154). `terminato` è null quando si è partiti dall'ultimo esercizio, bloccato o approvato, che resta com'è (1219).
 */
export interface EsercizioAperto {
    aperto: string;
    terminato: string | null;
    /** Il nome del condominio, per la pagina «Apri gli esercizi», dove tornano i condomini aperti dal wizard. */
    condominio?: string | null;
    riepilogo?: string | null;
    /** L'indirizzo di «Nuovo piano rate» già compilato (decisione 1170): l'esercizio nuovo e, se è una sola, la sua ordinaria. */
    piano_rate?: string | null;
    /** «2027», o «2026/2027»: l'anno del nuovo esercizio, per «Crea il piano rate del 2027». */
    anni?: string | null;
}

/** I due flash dell'apertura, come li condivide `HandleInertiaRequests` sotto `flash`; null quando la sessione non li ha. */
export interface FlashDellApertura {
    esercizio_da_aprire?: PulsanteEsercizioDaAprire | null;
    esercizio_aperto?: EsercizioAperto | null;
}
