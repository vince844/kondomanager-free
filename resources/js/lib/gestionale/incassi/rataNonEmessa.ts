// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'avviso del modulo dell'incasso quando il versamento va su una rata non ancora emessa, o il credito usato viene da una. L'incasso resta permesso
 * (la rata approvata e scaduta è dovuta anche in bozza): l'avviso dice che cosa ne segue.
 */

/** Una rata non emessa che riceve il versamento o dà il credito, come la manda la situazione debitoria. */
export interface RataNonEmessa {
    descrizione: string;
    pregresso?: boolean;
}

export interface AvvisoRataNonEmessa {
    titolo: string;
    punti: string[];
}

// Le descrizioni che la generazione del piano scrive: «Rata n.1 - Ordinaria 2026», «Saldo Pregresso - Ordinaria 2026».
const DESCRIZIONE = /^(?:Rata n\.\s*(\d+)|Saldo Pregresso)(?:\s+-\s+(.+))?$/i;

const leggi = (r: RataNonEmessa) => {
    const trovata = DESCRIZIONE.exec(r.descrizione.trim());

    return { numero: trovata?.[1] ?? null, piano: trovata?.[2] ?? null, pregresso: r.pregresso === true };
};

const elenco = (voci: string[]) => voci.length === 1 ? voci[0] : `${voci.slice(0, -1).join(', ')} e ${voci[voci.length - 1]}`;

function titoloPer(rate: RataNonEmessa[]): string {
    const lette = rate.map(leggi);
    if (rate.length === 1) {
        const [una] = lette;
        const quale = una.pregresso ? 'del saldo pregresso' : (una.numero ?? `«${rate[0].descrizione}»`);

        return `La rata ${quale} non è ancora emessa`;
    }
    // I numeri solo quando ognuno dice una rata sola: la rata 1 di due piani non si scrive «1 e 1».
    const numeri = lette.map((l) => l.pregresso ? null : l.numero);
    const tutti = numeri.filter((n): n is string => n !== null);
    if (tutti.length === rate.length && new Set(tutti).size === tutti.length) {
        return `Le rate ${elenco(tutti)} non sono ancora emesse`;
    }

    return `${rate.length} delle rate scelte non sono ancora emesse`;
}

/** Da dove si preleva il credito: «dalla rata 3», «dalle rate 3 e 4», con il saldo pregresso chiamato con il suo nome. */
function provenienza(rate: RataNonEmessa[]): { dove: string; emesse: string } {
    const lette = rate.map(leggi);
    if (rate.length === 1) {
        const [una] = lette;
        const quale = una.pregresso ? 'del saldo pregresso' : (una.numero ?? `«${rate[0].descrizione}»`);

        return { dove: `dalla rata ${quale}`, emesse: 'non ancora emessa' };
    }
    const numeri = lette.map((l) => l.pregresso ? null : l.numero);
    const tutti = numeri.filter((n): n is string => n !== null);
    if (tutti.length === rate.length && new Set(tutti).size === tutti.length) {
        return { dove: `dalle rate ${elenco(tutti)}`, emesse: 'non ancora emesse' };
    }

    return { dove: `da ${rate.length} delle rate scelte`, emesse: 'non ancora emesse' };
}

/**
 * `null` quando nessuna rata non emessa riceve il versamento o dà il credito. Due elenchi: le rate non emesse che ricevono il versamento e quelle da
 * cui si preleva il credito (Coda 861). Il credito preso da una rata non emessa ferma il ricalcolo del piano come un incasso, ma l'estratto conto lì
 * non mostra nessun versamento.
 */
export function avvisoRataNonEmessa(riceventi: RataNonEmessa[], prelievi: RataNonEmessa[] = []): AvvisoRataNonEmessa | null {
    if (riceventi.length === 0 && prelievi.length === 0) return null;

    const tutte = [...riceventi, ...prelievi];
    const piuPiani = new Set(tutte.map((r) => leggi(r).piano).filter(Boolean)).size > 1;
    const una = riceventi.length === 1;

    let titolo = riceventi.length > 0 ? titoloPer(riceventi) : '';
    if (prelievi.length > 0) {
        const { dove, emesse } = provenienza(prelievi);
        titolo = `${titolo ? `${titolo}, e il` : 'Il'} credito viene ${dove}, ${emesse}`;
    }

    return {
        titolo,
        punti: [
            piuPiani
                ? 'Dopo questo incasso i piani non si ricalcolano più: si emettono come sono.'
                : 'Dopo questo incasso il piano non si ricalcola più: si emette com\'è.',
            ...(riceventi.length > 0 ? [
                `Se poi registri una vendita o una successione, ${una ? 'la rata resta di chi l\'ha pagata' : 'le rate restano di chi le ha pagate'} e i giorni si pareggiano nel conguaglio.`,
                `Finché non ${una ? 'la' : 'le'} emetti, l'estratto conto mostra il versamento e dice «versato su una rata non ancora emessa».`,
            ] : []),
            // Quando la rata va a giornale, il credito già usato non ci va di nuovo: si porta solo quello che resta (decisione 76.3).
            ...(prelievi.length > 0 ? [`Quando emetti ${prelievi.length === 1 ? 'la rata' : 'le rate'}, il credito preso qui resta usato: non torna disponibile.`] : []),
        ],
    };
}
