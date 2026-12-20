// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

export interface PreferenzaNotifica {
    type: string;
    label: string;
    description?: string;
    enabled: boolean;
}

export interface GruppoNotifiche {
    chiave: string;
    titolo: string;
    descrizione: string;
    voci: PreferenzaNotifica[];
}

interface DefinizioneGruppo {
    chiave: string;
    titolo: string;
    descrizione: string;
    tipi: readonly string[];
}

const GRUPPI_NOTIFICHE: readonly DefinizioneGruppo[] = [
    {
        chiave: 'bacheca',
        titolo: 'Bacheca e comunicazioni',
        descrizione: 'Pubblicazioni, approvazioni e aggiornamenti delle comunicazioni.',
        tipi: [
            'new_communication',
            'approved_communication',
            'updated_communication',
            'scheduled_communication_published',
        ],
    },
    {
        chiave: 'segnalazioni',
        titolo: 'Segnalazioni guasti',
        descrizione: 'Nuove aperture, assegnazioni e cambi di stato.',
        tipi: [
            'new_ticket',
            'approved_ticket',
            'updated_ticket',
            'ticket_assigned',
        ],
    },
    {
        chiave: 'documenti',
        titolo: 'Archivio documenti e allegati',
        descrizione: 'Documenti pubblicati e allegati aggiunti alle pratiche.',
        tipi: [
            'new_archive_document',
            'approved_archive_document',
            'updated_archive_document',
            'new_attachment',
            'attachment_approved',
            'attachment_deleted',
        ],
    },
    {
        chiave: 'commenti',
        titolo: 'Commenti',
        descrizione: 'Discussioni su segnalazioni e comunicazioni a cui partecipi.',
        tipi: [
            'new_comment',
            'comment_approved',
            'comment_hidden',
            'comment_deleted',
            'comment_removed',
            'new_communication_comment',
            'communication_comment_approved',
            'communication_comment_hidden',
            'communication_comment_deleted',
            'communication_comment_removed',
        ],
    },
    {
        chiave: 'moderazione',
        titolo: 'Moderazione e controllo studio',
        descrizione: 'Contenuti in attesa di approvazione, nuovi account ed errori segnalati.',
        tipi: [
            'comment_under_moderation',
            'comment_edited_under_moderation',
            'communication_comment_under_moderation',
            'communication_comment_edited_under_moderation',
            'attachment_under_moderation',
            'new_user',
            'error_reported',
        ],
    },
];

const TIPO_A_GRUPPO = new Map<string, string>(
    GRUPPI_NOTIFICHE.flatMap((gruppo) => gruppo.tipi.map((tipo) => [tipo, gruppo.chiave] as const)),
);

/**
 * Raggruppa le preferenze già filtrate dal server per area operativa.
 * I gruppi senza voci visibili vengono omessi; eventuali tipi non mappati
 * finiscono nel gruppo di ripiego «Altre notifiche» senza mai sparire.
 */
export function raggruppaNotifiche(preferenze: readonly PreferenzaNotifica[]): GruppoNotifiche[] {
    if (preferenze.length === 0) {
        return [];
    }

    const raccolti = new Map<string, PreferenzaNotifica[]>();
    const altre: PreferenzaNotifica[] = [];

    for (const pref of preferenze) {
        const chiave = TIPO_A_GRUPPO.get(pref.type);
        if (!chiave) {
            altre.push(pref);
            continue;
        }
        const elenco = raccolti.get(chiave) ?? [];
        elenco.push(pref);
        raccolti.set(chiave, elenco);
    }

    const risultato: GruppoNotifiche[] = [];

    for (const gruppo of GRUPPI_NOTIFICHE) {
        const voci = raccolti.get(gruppo.chiave);
        if (voci && voci.length > 0) {
            risultato.push({
                chiave: gruppo.chiave,
                titolo: gruppo.titolo,
                descrizione: gruppo.descrizione,
                voci,
            });
        }
    }

    if (altre.length > 0) {
        risultato.push({
            chiave: 'altre',
            titolo: 'Altre notifiche',
            descrizione: 'Notifiche aggiuntive disponibili per il tuo account.',
            voci: altre,
        });
    }

    return risultato;
}

/**
 * Divide la chiave segreta 2FA in blocchi da 4 caratteri maiuscoli per la trascrizione manuale.
 */
export function formattaChiaveSegreta(segreto: string): string[] {
    const pulita = segreto.replace(/\s+/g, '').toUpperCase();
    if (!pulita) {
        return [];
    }

    return pulita.match(/.{1,4}/g) ?? [];
}

/**
 * Etichetta leggibile per il ruolo dell'account nel riepilogo del profilo.
 */
export function etichettaRuolo(ruolo: string): string {
    const chiave = ruolo.trim().toLowerCase();
    if (chiave === 'amministratore') return 'Amministratore';
    if (chiave === 'collaboratore') return 'Collaboratore';
    if (chiave === 'fornitore') return 'Fornitore';
    if (chiave === 'utente') return 'Condòmino';
    if (!chiave) return 'Utente';

    return chiave.charAt(0).toUpperCase() + chiave.slice(1);
}

/**
 * Scarica i codici di recupero 2FA come file di testo semplice.
 */
export function scaricaCodiciRecupero(codici: readonly string[]): void {
    if (codici.length === 0 || typeof document === 'undefined' || typeof URL === 'undefined') {
        return;
    }

    const contenuto = `Codici di recupero KondoManager\n\n${codici.join('\n')}\n`;
    const blob = new Blob([contenuto], { type: 'text/plain;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = 'codici-recupero-kondomanager.txt';
    link.click();
    URL.revokeObjectURL(url);
}
