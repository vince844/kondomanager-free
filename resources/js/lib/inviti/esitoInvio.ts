// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'esito di un invio di inviti, indirizzo per indirizzo (Coda 945, decisione 991).
 *
 * `InvitoController::store()` manda ogni indirizzo che può ricevere l'invito e lascia fuori chi ha già un account e chi ha
 * un invito che aspetta; poi torna sempre all'elenco con `flash.inviti_esito`. Se qualcuno è rimasto fuori l'esito sta in un
 * cassetto che si apre da solo (`CassettoEsitoInvio`), e chiuso resta una riga che lo riapre; se sono partiti tutti basta la
 * riga sopra i numeri (`RigaEsitoInvio`, decisioni 992 e 994). Qui le parole di tutti e due: il titolo, la riga sotto il
 * titolo e, per ogni indirizzo, il badge, il perché e l'azione che serve.
 */

export type MotivoFuori = 'account' | 'account_senza_dati' | 'invitato';

export interface IndirizzoPartito {
    email: string;
    /** C'era un invito scaduto (o accettato da un account che non c'è più): quello nuovo ha preso il suo posto. */
    rinnovato: boolean;
    /** Quando scade l'invito appena partito, `AAAA-MM-GG`. */
    scade_il: string;
}

export interface IndirizzoFuori {
    email: string;
    motivo: MotivoFuori;
    /** La scheda della persona in Rubrica, quando ha già un account e i suoi dati. */
    scheda_href: string | null;
    /** Quando scade l'invito che aspetta, `AAAA-MM-GG`. */
    scade_il: string | null;
}

export interface EsitoInvio {
    partiti: IndirizzoPartito[];
    fuori: IndirizzoFuori[];
}

export interface VoceFuori {
    badge: string;
    /** `ambra` quando lo studio ha qualcosa da fare, `neutro` quando basta aspettare. */
    tono: 'ambra' | 'neutro';
    testo: string;
    azione: { etichetta: string; href: string } | null;
}

/** «2 inviti partiti, un indirizzo rimasto fuori», «Un invito partito», «Nessun invito partito, 2 indirizzi rimasti fuori». */
export function titoloDellEsito(esito: EsitoInvio): string {
    const partiti = esito.partiti.length;
    const fuori = esito.fuori.length;
    const inviti = partiti === 0 ? 'Nessun invito partito' : partiti === 1 ? 'Un invito partito' : `${partiti} inviti partiti`;

    if (fuori === 0) return inviti;

    return `${inviti}, ${fuori === 1 ? 'un indirizzo rimasto fuori' : `${fuori} indirizzi rimasti fuori`}`;
}

/** La riga sotto il titolo del cassetto: dove sono gli inviti partiti e che cosa c'è sotto. */
export function descrizioneDellEsito(esito: EsitoInvio): string {
    const partiti = esito.partiti.length;
    const fuori = esito.fuori.length;

    if (fuori === 0) return partiti === 1 ? "Lo trovi in cima all'elenco." : "Li trovi in cima all'elenco.";
    if (partiti === 0) return fuori === 1 ? "Qui sotto l'indirizzo rimasto fuori, e che cosa fare." : 'Qui sotto gli indirizzi rimasti fuori, e che cosa fare.';

    const dove = partiti === 1 ? "L'invito partito è in cima all'elenco." : "Gli inviti partiti sono in cima all'elenco.";

    return `${dove} Qui sotto chi è rimasto fuori, e che cosa fare.`;
}

/** La riga quando sono partiti tutti: dove sono e, se ce ne sono, quanti si sono rinnovati. */
export function descrizioneDeiPartiti(esito: EsitoInvio): string {
    const partiti = esito.partiti.length;
    const rinnovati = esito.partiti.filter((p) => p.rinnovato).length;
    const dove = partiti === 1 ? "Lo trovi in cima all'elenco." : "Li trovi in cima all'elenco.";

    if (rinnovati === 0) return dove;
    if (partiti === 1) return `${dove} Era scaduto e si è rinnovato.`;

    return `${dove} ${rinnovati === 1 ? 'Uno era scaduto e si è rinnovato.' : `${rinnovati} erano scaduti e si sono rinnovati.`}`;
}

/**
 * La riga sopra i numeri (decisione 994): se sono partiti tutti dice dove sono; se qualcuno è rimasto fuori resta dopo che il
 * cassetto si è chiuso, e «Vedi com'è andata» lo riapre.
 */
export function descrizioneDellaRiga(esito: EsitoInvio): string {
    return esito.fuori.length > 0 ? 'Il dettaglio è nel cassetto.' : descrizioneDeiPartiti(esito);
}

/** `2026-12-07` → `07/12`. */
function giornoEMese(data: string): string {
    const [, mese, giorno] = data.split('-');

    return `${giorno}/${mese}`;
}

/** Il badge e la riga di un indirizzo partito: quando scade, e se si è rinnovato. */
export function vocePartito(voce: IndirizzoPartito): { badge: string; testo: string } {
    const scade = `Vale tre giorni: scade il ${giornoEMese(voce.scade_il)}.`;

    return voce.rinnovato
        ? { badge: 'Rinnovato', testo: `Il suo invito era scaduto. ${scade}` }
        : { badge: 'Partito', testo: scade };
}

/** Il badge, il perché e l'azione di un indirizzo rimasto fuori. */
export function voceFuori(voce: IndirizzoFuori): VoceFuori {
    switch (voce.motivo) {
        case 'account':
            return {
                badge: 'Ha già un account',
                tono: 'ambra',
                testo: 'Non serve un invito: collegalo ai condomini dalla sua scheda, in Rubrica.',
                azione: voce.scheda_href ? { etichetta: 'Apri la scheda', href: voce.scheda_href } : null,
            };
        case 'account_senza_dati':
            return {
                badge: 'Ha già un account',
                tono: 'ambra',
                testo: 'Non ha ancora salvato i suoi dati: quando li salva lo trovi in Rubrica e lo colleghi dalla sua scheda.',
                azione: null,
            };
        case 'invitato':
            return {
                badge: 'Già invitato',
                tono: 'neutro',
                testo: voce.scade_il ? `Ha già un invito che aspetta: scade il ${giornoEMese(voce.scade_il)}.` : 'Ha già un invito che aspetta.',
                azione: null,
            };
    }
}
