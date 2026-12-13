// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Ridividi con il preventivo del nuovo anno» (Coda 1009, decisione 1352 (4)): le frasi del riquadro sulla pagina del piano e della finestra. I dati vengono dal server
 * (`RidivisioneDelPiano::lettura`); qui si compongono solo le parole, in centesimi interi.
 */
export interface SottovoceRidivisa { id: number; nome: string; tabelle: string; oggi: number; dopo: number }
export interface CapitoloRidiviso { id: number; nome: string; importo: number; sottovoci: SottovoceRidivisa[] }
export interface PersonaRidivisa { id: number; nome: string; oggi: number; dopo: number; per_rata: number | null }
export interface Ridivisione {
    piano_id: number;
    piano: string;
    attuale: { id: number; nome: string; anno: string; terminato: boolean };
    nuovo: { id: number; nome: string; anno: string };
    rate: number;
    capitoli: CapitoloRidiviso[];
    persone: PersonaRidivisa[];
    totale_oggi: number;
    totale_dopo: number;
    totale_uguale: boolean;
    /** L'impronta di queste cifre, fatta dal server: il clic la rimanda e il server la confronta con quelle di adesso (decisione 1365 (1)). */
    impronta: string;
}

type Euro = (centesimi: number) => string;

/** «Le rate sono tutte nel 2026, ma «Manutenzione» è divisa con il preventivo 2025»: il titolo del riquadro; con più capitoli, «due capitoli sono divisi…». */
export function titoloDelRiquadro(r: Ridivisione): string {
    const capitoli = r.capitoli.length === 1 ? `«${r.capitoli[0].nome}» è divisa` : `${r.capitoli.length} capitoli sono divisi`;

    return `Le rate sono tutte nel ${r.nuovo.anno}, ma ${capitoli} con il preventivo ${r.attuale.anno}`;
}

/** «All'apertura del 2026 il piano è rimasto nel 2025: divide € 1.000,00 fra Ascensorino € 600,00 e Cancello € 400,00. Nel preventivo 2026 sono € 500,00 e € 500,00.» */
export function fraseDelleCifre(r: Ridivisione, euro: Euro): string {
    const elenco = (valori: string[]) => (valori.length > 1 ? `${valori.slice(0, -1).join(', ')} e ${valori[valori.length - 1]}` : (valori[0] ?? ''));
    const frasi = r.capitoli.map((c) => {
        const oggi = c.sottovoci.map((s) => `${s.nome} ${euro(s.oggi)}`);
        const dopo = c.sottovoci.map((s) => euro(s.dopo));

        return `divide ${euro(c.importo)} fra ${elenco(oggi)}. Nel preventivo ${r.nuovo.anno} sono ${elenco(dopo)}.`;
    });

    return `All'apertura del ${r.nuovo.anno} il piano è rimasto nel ${r.attuale.anno}: ${frasi.join(' ')}`;
}

/** Il sottotitolo della finestra. */
export function sottotitolo(r: Ridivisione): string {
    return `Il piano passa nell'«${r.nuovo.nome}» e le sue ${r.rate} ${r.rate === 1 ? 'rata si ricalcola' : 'rate si ricalcolano'} con gli importi del preventivo ${r.nuovo.anno}.`;
}

/** La differenza di una persona, con il segno: «−€ 40,00», «+€ 40,00». */
export function differenza(centesimi: number, euro: Euro): string {
    return centesimi === 0 ? euro(0) : `${centesimi < 0 ? '−' : '+'}${euro(Math.abs(centesimi))}`;
}

/** «Il totale del piano non cambia: € 1.000,00. Si può fare finché nessuna rata è emessa e non ci sono incassi.» */
export function fraseDelTotale(r: Ridivisione, euro: Euro): string {
    const totale = r.totale_uguale ? `Il totale del piano non cambia: ${euro(r.totale_oggi)}.` : `Il totale del piano passa da ${euro(r.totale_oggi)} a ${euro(r.totale_dopo)}.`;

    return `${totale} Si può fare finché nessuna rata è emessa e non ci sono incassi.`;
}

export function condominiCambiano(r: Ridivisione): string {
    return r.persone.length === 1 ? '1 condòmino cambia' : `${r.persone.length} condòmini cambiano`;
}

/** Il pulsante che dà il gesto: «Ridividi e porta nel 2026». */
export function pulsante(r: Ridivisione): string {
    return `Ridividi e porta nel ${r.nuovo.anno}`;
}
