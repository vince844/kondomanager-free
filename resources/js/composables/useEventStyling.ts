// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { 
    ClockAlert, ClockArrowUp, CheckCircle2, AlertCircle, 
    ArrowUpFromLine, ArrowDownToLine, AlertTriangle, XCircle, 
    CalendarDays, Info, Coins, PieChart, LucideIcon, History, Clock
} from 'lucide-vue-next';
import { compensazioneDopoLEmissione, inAttesaDellaCompensazione } from '@/lib/eventi/compensazione';

// Interfaccia per il valore di ritorno (utile per intellisense)
export interface EventStyle {
    color: string;
    bgColor: string;
    borderColor: string;
    icon: LucideIcon;
    label: string;
}

// Nel portale dei condòmini niente indigo, viola né porpora (decisione 1515): «Parz. Coperta» prende l'ambra di ciò che resta da pagare, il viola
// di «Verifica incassi» l'ardesia. Lo studio resta com'è. Le classi sono scritte intere, perché Tailwind le trovi.
const SENZA_VIOLA: Record<string, string> = {
    'text-indigo-700 dark:text-indigo-400 font-medium': 'text-amber-700 dark:text-amber-400 font-medium',
    'bg-indigo-50 dark:bg-indigo-900/20': 'bg-amber-50 dark:bg-amber-900/20',
    'border-indigo-200 dark:border-indigo-800': 'border-amber-200 dark:border-amber-800',
    'text-purple-600 dark:text-purple-400': 'text-slate-600 dark:text-slate-400',
    'bg-purple-50 dark:bg-purple-900/20': 'bg-slate-50 dark:bg-slate-900/20',
    'border-purple-200 dark:border-purple-800': 'border-slate-200 dark:border-slate-800',
};

export function stileSenzaViola(stile: EventStyle): EventStyle {
    return {
        ...stile,
        color: SENZA_VIOLA[stile.color] ?? stile.color,
        bgColor: SENZA_VIOLA[stile.bgColor] ?? stile.bgColor,
        borderColor: SENZA_VIOLA[stile.borderColor] ?? stile.borderColor,
    };
}

export function useEventStyling(opzioni: { portale?: boolean } = {}) {

    const getDaysRemaining = (dateInput: string | Date | null | undefined): number => {
        if (!dateInput) return 0;
        
        const now = new Date();
        const target = new Date(dateInput);
        
        // Normalizziamo a mezzanotte
        now.setHours(0, 0, 0, 0);
        target.setHours(0, 0, 0, 0);
        
        if (isNaN(target.getTime())) return 0;
        
        const msPerDay = 1000 * 60 * 60 * 24;
        return Math.floor((target.getTime() - now.getTime()) / msPerDay);
    };

    const stileDellEvento = (evento: any): EventStyle => {
        const meta = evento.meta || {};
        const type = meta.type || 'default';
        const status = meta.status || 'pending';
        const requiresAction = meta.requires_action || false;
        
        // Parsing valori numerici
        const importoTotale = Math.abs(Number(meta.totale_rata || meta.importo_originale || 0));
        const residuo = Number(meta.importo_restante || 0);
        const pagatoCash = Number(meta.importo_pagato || 0);

        // Calcolo logiche booleane
        const isCreditSource = residuo < -0.01; 
        const isFullyCovered = !!meta.is_covered_by_credit; 
        const isPartiallyCoveredByCredit = !isCreditSource && 
                                           !isFullyCovered && 
                                           residuo > 0.01 && 
                                           residuo < (importoTotale - 0.01) && 
                                           pagatoCash === 0;

        const dataRiferimento = evento.start_time || evento.occurs || evento.occurs_at;
        const days = getDaysRemaining(dataRiferimento);

        // ---------------------------------------------------------
        // 1. LOGICHE AMMINISTRATIVE (Admin)
        // ---------------------------------------------------------
        if (type === 'emissione_rata') {
            if (days <= 0) {
                return { 
                    color: 'text-red-700 dark:text-red-500 font-bold', 
                    bgColor: 'bg-red-50 dark:bg-red-900/20', 
                    borderColor: 'border-red-200 dark:border-red-800', 
                    icon: AlertTriangle, 
                    label: 'Scaduto e da emettere' 
                };
            }
            return { 
                color: 'text-blue-600 dark:text-blue-400', 
                bgColor: 'bg-blue-50 dark:bg-blue-900/20', 
                borderColor: 'border-blue-200 dark:border-blue-800', 
                icon: ArrowUpFromLine, 
                label: 'Da emettere' 
            };
        }

        if (type === 'controllo_incassi') {
            if (days <= 0) {
                return { 
                    color: 'text-red-700 dark:text-red-500 font-bold', 
                    bgColor: 'bg-red-50 dark:bg-red-900/20', 
                    borderColor: 'border-red-200 dark:border-red-800', 
                    icon: AlertCircle, 
                    label: 'Verifica urgente' 
                };
            }
            return { 
                color: 'text-purple-600 dark:text-purple-400', 
                bgColor: 'bg-purple-50 dark:bg-purple-900/20', 
                borderColor: 'border-purple-200 dark:border-purple-800', 
                icon: ArrowDownToLine, 
                label: 'Verifica incassi' 
            };
        }

        // ---------------------------------------------------------
        // 2. STATI STANDARD (Pagato/Rifiutato)
        // ---------------------------------------------------------
        if (status === 'rejected') {
            return { 
                color: 'text-red-600 dark:text-red-400 font-bold', 
                bgColor: 'bg-red-50 dark:bg-red-900/20', 
                borderColor: 'border-red-200 dark:border-red-800', 
                icon: XCircle, 
                label: 'Rifiutato' 
            };
        }
        
        // La rata che la chiusura dell'esercizio ha portato nel nuovo (1.13.0-beta.3) non è «Pagato»: nessuno ha versato quella parte.
        if (status === 'paid' && type === 'scadenza_rata_condomino' && Number(meta.importo_riportato || 0) !== 0) {
            return {
                color: 'text-blue-600 dark:text-blue-400',
                bgColor: 'bg-blue-50 dark:bg-blue-900/20',
                borderColor: 'border-blue-200 dark:border-blue-800',
                icon: CheckCircle2,
                label: meta.riportata_nel ? `Riportata nel ${meta.riportata_nel}` : 'Riportata'
            };
        }

        // Un credito puro già saldato, con il credito ancora a favore della persona, non è «Pagato»: non c'è un pagamento. Passa a «A credito» più sotto.
        if (status === 'paid' && !(type === 'scadenza_rata_condomino' && isCreditSource)) {
            return { 
                color: 'text-emerald-600 dark:text-emerald-400', 
                bgColor: 'bg-emerald-50 dark:bg-emerald-900/20', 
                borderColor: 'border-emerald-200 dark:border-emerald-800', 
                icon: CheckCircle2, 
                label: 'Pagato' 
            };
        }

        // In attesa della compensazione: la persona non ha altro da versare e una sua quota aspetta il credito di un'altra. Viene
        // prima di «A credito» e di «Pagato parz.», che qui direbbero il falso.
        if (type === 'scadenza_rata_condomino' && inAttesaDellaCompensazione(meta)) {
            return {
                color: 'text-blue-600 dark:text-blue-400 font-medium',
                bgColor: 'bg-blue-50 dark:bg-blue-900/20',
                borderColor: 'border-blue-200 dark:border-blue-800',
                icon: Clock,
                label: 'In attesa della compensazione'
            };
        }

        // Netto zero su una rata non ancora emessa: nessun versamento e nessuna compensazione ancora, quindi non «Pagato parz.».
        if (type === 'scadenza_rata_condomino' && compensazioneDopoLEmissione(meta)) {
            return {
                color: 'text-blue-600 dark:text-blue-400 font-medium',
                bgColor: 'bg-blue-50 dark:bg-blue-900/20',
                borderColor: 'border-blue-200 dark:border-blue-800',
                icon: Clock,
                label: 'Da compensare'
            };
        }

        // ---------------------------------------------------------
        // 3. LOGICHE CREDITO E COPERTURA (Condomino)
        // ---------------------------------------------------------
        if (isFullyCovered) {
            return { 
                color: 'text-emerald-700 dark:text-emerald-400 font-medium', 
                bgColor: 'bg-emerald-50 dark:bg-emerald-900/20', 
                borderColor: 'border-emerald-200 dark:border-emerald-800', 
                icon: Coins, 
                label: 'Coperta' 
            };
        }

        if (isPartiallyCoveredByCredit) {
            return { 
                color: 'text-indigo-700 dark:text-indigo-400 font-medium', 
                bgColor: 'bg-indigo-50 dark:bg-indigo-900/20', 
                borderColor: 'border-indigo-200 dark:border-indigo-800', 
                icon: PieChart, 
                label: 'Parz. Coperta' 
            };
        }

        if (isCreditSource) {
            return { 
                color: 'text-blue-600 dark:text-blue-400 font-bold', 
                bgColor: 'bg-blue-50 dark:bg-blue-900/20', 
                borderColor: 'border-blue-200 dark:border-blue-800', 
                icon: Info, 
                label: 'A credito' 
            };
        }

        // ---------------------------------------------------------
        // 4. STATI INTERMEDI E ACTION REQUIRED
        // ---------------------------------------------------------
        if (status === 'partial') {
            return { 
                color: 'text-orange-600 dark:text-orange-400', 
                bgColor: 'bg-orange-50 dark:bg-orange-900/20', 
                borderColor: 'border-orange-200 dark:border-orange-800', 
                icon: ClockArrowUp, 
                label: 'Pagato parz.' 
            };
        }

        if (status === 'reported' || requiresAction) {
            return { 
                color: 'text-amber-600 dark:text-amber-400', 
                bgColor: 'bg-amber-50 dark:bg-amber-900/20', 
                borderColor: 'border-amber-200 dark:border-amber-800', 
                icon: AlertCircle, 
                label: 'In verifica' 
            };
        }

        // INIZIO MODIFICHE UX CONDÒMINO -------------------------

        // 4.1 LA DOPAMINA (Rata Pagata)
        // Ora che il backend ci manda le rate pagate negli ultimi 30gg,
        // dobbiamo assicurarci di intercettarle PRIMA che scatti l'allarme "Scaduto" in basso.
        if (type === 'scadenza_rata_condomino' && status === 'paid') {
            return { 
                color: 'text-emerald-600 dark:text-emerald-400 font-bold', 
                bgColor: 'bg-emerald-50 dark:bg-emerald-900/20', 
                borderColor: 'border-emerald-200 dark:border-emerald-800', 
                icon: CheckCircle2, 
                label: 'Pagamento Ricevuto' 
            };
        }

        // 4.2 L'ANTI-TRAUMA (Rata 0 Scaduta)
        // Se è la Rata 0, è tecnicamente scaduta nel passato (es. 1 Gennaio),
        // ma non vogliamo mostrare l'allarme rosso "Scaduto". Solo se è emessa: la rata 0 non ancora emessa non è un debito chiesto, e dice
        // «In attesa di emissione» come le altre rate non emesse (sotto). Un promemoria di prima, senza `is_emitted`, resta com'era.
        if (type === 'scadenza_rata_condomino' && meta.numero_rata === 0 && status !== 'paid' && meta.is_emitted !== false) {
            return { 
                color: 'text-amber-600 dark:text-amber-500 font-bold', 
                bgColor: 'bg-amber-50 dark:bg-amber-900/20', 
                borderColor: 'border-amber-200 dark:border-amber-800', 
                icon: History, 
                label: 'Debito Pregresso' 
            };
        }
        
        // 🟢 FINE MODIFICHE UX CONDÒMINO ---------------------------

        // ---------------------------------------------------------
        // 5. SCADENZE TEMPORALI DEFAULT
        // ---------------------------------------------------------
        // ---------------------------------------------------------
        // 5. SCADENZE TEMPORALI DEFAULT
        // ---------------------------------------------------------
        // Una rata non ancora emessa non è mai «Scaduta», né rossa o gialla nei giorni prima: il promemoria nasce all'approvazione del
        // piano, prima dell'emissione. Dice il fatto che il programma sa, con le parole della finestra del portale: è in attesa di
        // emissione (che non sia stata chiesta, per esempio con un avviso per posta, il programma non lo sa). Oltre i 14 giorni resta la
        // frase di sempre. Un promemoria scritto prima del campo `is_emitted` non ce l'ha, e resta com'era.
        if (days <= 14 && type === 'scadenza_rata_condomino' && meta.is_emitted === false) {
            return {
                color: 'text-slate-600 dark:text-slate-400',
                bgColor: 'bg-slate-50 dark:bg-slate-900/20',
                borderColor: 'border-slate-200 dark:border-slate-800',
                icon: CalendarDays,
                label: 'In attesa di emissione'
            };
        }

        if (days < 0) {
            return {
                color: 'text-red-700 dark:text-red-500 font-bold', 
                bgColor: 'bg-red-100 dark:bg-red-900/30', 
                borderColor: 'border-red-300 dark:border-red-700', 
                icon: ClockAlert, 
                label: 'Scaduta' // Cambiato da "Scaduto" a "Scaduta" (la rata)
            };
        } else if (days <= 7) {
            return { 
                color: 'text-red-500 dark:text-red-400', 
                bgColor: 'bg-red-50 dark:bg-red-900/20', 
                borderColor: 'border-red-200 dark:border-red-800', 
                icon: ClockAlert, 
                label: `Scade tra ${days} gg` 
            };
        } else if (days <= 14) {
            return { 
                color: 'text-yellow-500 dark:text-yellow-400', 
                bgColor: 'bg-yellow-50 dark:bg-yellow-900/20', 
                borderColor: 'border-yellow-200 dark:border-yellow-800', 
                icon: ClockArrowUp, 
                label: `Scade tra ${days} gg` 
            };
        } else {
            // MODIFICA UX CONDÒMINO: Solo se la rata è EFFETTIVAMENTE emessa
            if (type === 'scadenza_rata_condomino' && meta.is_emitted === true) {
                return { 
                    color: 'text-emerald-600 dark:text-emerald-500 font-medium', 
                    bgColor: 'bg-emerald-50 dark:bg-emerald-900/20', 
                    borderColor: 'border-emerald-200 dark:border-emerald-800', 
                    icon: CheckCircle2, // Un bel check verde per confermare l'emissione
                    label: 'Emessa' 
                };
            }

            // Fallback per le rate non ancora emesse e per tutti gli altri eventi (Assemblee, ecc.)
            return { 
                color: 'text-slate-600 dark:text-slate-400', 
                bgColor: 'bg-slate-50 dark:bg-slate-900/20', 
                borderColor: 'border-slate-200 dark:border-slate-800', 
                icon: CalendarDays, 
                label: `Tra ${days} giorni` 
            };
        }
    };

    const getEventStyle = (evento: any): EventStyle => {
        const stile = stileDellEvento(evento);
        return opzioni.portale ? stileSenzaViola(stile) : stile;
    };

    return { getEventStyle };
}