// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Una finestra non apre da sola il suggerimento della «i» (16/12/2026, «Impostazioni allegati»).
 *
 * Quando una finestra (`DialogContent`) si apre, mette il fuoco sul primo elemento che lo prende. Se è una «i», il suggerimento si apre da solo e
 * copre la finestra prima che si tocchi niente. La cura è quella che il programma usa già in tante finestre: `@open-auto-focus.prevent` sul
 * `DialogContent`. Vale anche un ascoltatore di `open-auto-focus` che chiama `preventDefault()`.
 *
 * - **Che cos'è una «i»:** `SuggerimentoDellaI`; un `TooltipTrigger` con l'icona `Info` (o `HelpCircle`, `CircleHelp`); un componente che nel suo
 *   file ha una delle due, come `SpiegazioneDelFiltro`, `DataDellaGestione`, `EtichettaConEsempio` o `ScegliLaDelibera`. La guardia li trova da sola.
 * - **Le eccezioni** (`ECCEZIONI`) sono le finestre dove prima della «i» c'è un campo che deve prendere il fuoco, una casella da riempire subito:
 *   lì il fuoco va al campo, non alla «i». Ognuna dice perché.
 * - Restano fuori `components/ui/` e le cartelle ancora nella grafica di prima (`lib/cartelleAncoraVecchie.ts`).
 */

import { readdirSync, readFileSync, statSync } from 'node:fs';
import { basename, join, relative } from 'node:path';
import { describe, expect, test } from 'vitest';
import { ancoraVecchio } from '@/lib/cartelleAncoraVecchie';

const RADICE = join(__dirname);

function componenti(cartella: string): string[] {
    return readdirSync(cartella).flatMap((nome) => {
        const percorso = join(cartella, nome);
        if (statSync(percorso).isDirectory()) return componenti(percorso);
        return nome.endsWith('.vue') ? [percorso] : [];
    });
}

const tutti = componenti(RADICE)
    .map((percorso) => ({ file: relative(RADICE, percorso).replace(/\\/g, '/'), sorgente: readFileSync(percorso, 'utf8') }))
    .filter(({ file }) => !file.startsWith('components/ui/'));

/** Le finestre dove prima della «i» c'è un campo che prende il fuoco: lì la riga non va. Il percorso parte da `resources/js/`. */
const ECCEZIONI: Record<string, string> = {
    'components/gestionale/pianiDeiConti/conti/ModalNuovoConto.vue':
        'Nuova voce di spesa: il primo campo, «Codice», prende il fuoco e si scrive subito. La «i» di «Voce di spesa da esercizio precedente» viene molto ' +
        'dopo, ed è l\'icona da sola, senza un pulsante: il fuoco non ci arriva.',
};

const ICONA_DELLA_I = /<(?:Info|HelpCircle|CircleHelp)\b/;
const SENZA_FUOCO = /@(?:open-auto-focus|openAutoFocus)\.prevent\b|@(?:open-auto-focus|openAutoFocus)="[^"]*\.preventDefault\(\)/;

const template = (sorgente: string) => sorgente.slice(Math.max(0, sorgente.indexOf('<template')));

/** La «i» scritta in un pezzo di template: il nome del componente, «TooltipTrigger con l'icona», o `null` se non c'è. */
function laI(pezzo: string, componentiConLaI: ReadonlySet<string>): string | null {
    const componente = [...pezzo.matchAll(/<([A-Z]\w*)\b/g)].map((m) => m[1]).find((nome) => nome === 'SuggerimentoDellaI' || componentiConLaI.has(nome));
    if (componente) return componente;
    for (const blocco of pezzo.matchAll(/<TooltipTrigger\b[^>]*>([\s\S]*?)<\/TooltipTrigger>/g)) {
        if (ICONA_DELLA_I.test(blocco[1])) return 'TooltipTrigger con l\'icona';
    }
    return null;
}

/** I componenti che nel loro file hanno una «i», e quindi lo sono anche dentro una finestra. */
const COMPONENTI_CON_LA_I: ReadonlySet<string> = new Set(
    tutti.filter(({ sorgente }) => laI(template(sorgente), new Set()) !== null).map(({ file }) => basename(file, '.vue')),
);

type Finestra = { riga: number; i: string; senzaFuoco: boolean };

/** Le finestre di un file che hanno una «i», con la riga del `DialogContent` e se tolgono il fuoco. */
function finestreConLaI(sorgente: string, componentiConLaI: ReadonlySet<string> = COMPONENTI_CON_LA_I): Finestra[] {
    return [...sorgente.matchAll(/<(Dialog(?:Scroll)?Content)\b((?:"[^"]*"|[^>"])*)>([\s\S]*?)<\/\1>/g)].flatMap((m) => {
        const i = laI(m[3], componentiConLaI);
        return i === null ? [] : [{ riga: sorgente.slice(0, m.index).split('\n').length, i, senzaFuoco: SENZA_FUOCO.test(m[2]) }];
    });
}

// Le cartelle ancora nella grafica di prima restano fuori fino alla loro tappa della beta.5 (`lib/cartelleAncoraVecchie.ts`).
const daGuardare = tutti.filter(({ file }) => !ancoraVecchio(file));

describe('La «i» nelle finestre non si apre da sola', () => {
    test('la guardia riconosce le «i» del programma, e trova finestre da controllare', () => {
        for (const nome of ['SuggerimentoDellaI', 'SpiegazioneDelFiltro', 'DataDellaGestione', 'EtichettaConEsempio', 'ScegliLaDelibera']) {
            expect(COMPONENTI_CON_LA_I.has(nome), nome).toBe(true);
        }
        const conLaI = daGuardare.flatMap(({ file, sorgente }) => finestreConLaI(sorgente).map(() => file));
        expect(conLaI).toContain('components/allegati/AllegatiRiquadro.vue');
        expect(conLaI.length).toBeGreaterThan(10);
    });

    test('ogni finestra con una «i» ha `@open-auto-focus.prevent` sul `DialogContent`', () => {
        const fuori = daGuardare
            .filter(({ file }) => !(file in ECCEZIONI))
            .flatMap(({ file, sorgente }) => finestreConLaI(sorgente).filter((f) => !f.senzaFuoco).map((f) => `${file}:${f.riga} (${f.i})`));
        expect(fuori).toEqual([]);
    });

    test('le eccezioni servono ancora: il file c\'è, è guardato e ha una finestra con la «i» senza la riga', () => {
        for (const [file, perche] of Object.entries(ECCEZIONI)) {
            expect(perche.length, file).toBeGreaterThan(40);
            const trovato = daGuardare.find((f) => f.file === file);
            expect(trovato, file).toBeDefined();
            expect(finestreConLaI(trovato!.sorgente).some((f) => !f.senzaFuoco), file).toBe(true);
        }
    });

    test('la regola, su esempi', () => {
        const nessuno = new Set<string>();
        const conLaI = new Set(['EtichettaConEsempio']);
        const finestra = (apertura: string, dentro: string) => `<Dialog><DialogContent${apertura}><DialogTitle>Titolo</DialogTitle>${dentro}</DialogContent></Dialog>`;
        const iDellaPagina = '<SuggerimentoDellaI testo="Che cosa fa" />';
        const iScritta = '<TooltipTrigger as-child><button type="button"><Info class="h-3.5 w-3.5" /></button></TooltipTrigger>';

        expect(finestreConLaI(finestra(' class="sm:max-w-md"', iDellaPagina), nessuno)).toEqual([{ riga: 1, i: 'SuggerimentoDellaI', senzaFuoco: false }]);
        expect(finestreConLaI(finestra(' class="sm:max-w-md" @open-auto-focus.prevent', iDellaPagina), nessuno)[0].senzaFuoco).toBe(true);
        expect(finestreConLaI(finestra(' @openAutoFocus="(e: Event) => e.preventDefault()"', iDellaPagina), nessuno)[0].senzaFuoco).toBe(true);
        // Un ascoltatore che non toglie il fuoco non basta.
        expect(finestreConLaI(finestra(' @open-auto-focus="metteFuocoSulNome"', iDellaPagina), nessuno)[0].senzaFuoco).toBe(false);
        expect(finestreConLaI(finestra('', iScritta), nessuno)[0].i).toBe('TooltipTrigger con l\'icona');
        expect(finestreConLaI(finestra('', '<EtichettaConEsempio testo="Server" esempio="smtp.esempio.it" />'), conLaI)[0].i).toBe('EtichettaConEsempio');
        // Senza «i» la finestra non conta; nemmeno con un suggerimento senza l'icona.
        expect(finestreConLaI(finestra('', '<p>Niente da spiegare.</p>'), nessuno)).toEqual([]);
        expect(finestreConLaI(finestra('', '<TooltipTrigger as-child><span>3 righe</span></TooltipTrigger>'), nessuno)).toEqual([]);
    });
});
