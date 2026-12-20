// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I pulsanti chiari e i campi della grafica nuova (decisione 962 (2)).
 *
 * - Un pulsante chiaro di 30 px (`h-[30px]` e `bg-card`) ha il bordo `border-neutral-300` nel tema chiaro: con il bordo del tema
 *   (`border-border`, quasi bianco) sul fondo grigio della testa sembrava più piccolo di quello nero accanto.
 * - Nel tema scuro lo stesso pulsante ha il fondo grigio (`dark:bg-neutral-800`, bordo `dark:border-neutral-700`): con il nero della pagina si vedeva
 *   solo il bordo e si confondeva con il testo (11/12/2026, dal telefono di Vincenzo).
 * - Nei moduli con i menu alti 36 px (`altezza-media`) i campi (`<Input>`, `<Textarea>`) hanno gli angoli del menu (`rounded-lg`),
 *   niente ombra (`shadow-none`) e il bordo del menu (`border-border`): con l'ombra il campo «Ogni» sembrava più alto del menu accanto.
 *
 * Si legge riga per riga, come in `PulsantiVisibiliSenzaMouse.test.ts`: la stringa delle classi di un pulsante sta su una riga.
 * Restano fuori, perché non sono pulsanti chiari della testa: i campi di testo alti 30 px (`placeholder:`), i pulsanti rossi
 * (`border-destructive/30`), i selettori a segmenti dei moduli e i pulsanti delle finestre.
 *
 * Dal 19/12/2026 guarda anche il portale dei condòmini (`components/portale/`, `pages/portale/`): i suoi pulsanti chiari hanno il bordo dello studio
 * (decisione 1547, gruppo E della Coda 1070).
 */

import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { describe, expect, test } from 'vitest';
import { ancoraVecchio, elencoVuoto } from '@/lib/cartelleAncoraVecchie';

const RADICE = join(__dirname);

function sorgenti(cartella: string): string[] {
    return readdirSync(cartella).flatMap((nome) => {
        const percorso = join(cartella, nome);
        if (statSync(percorso).isDirectory()) return nome === 'node_modules' ? [] : sorgenti(percorso);
        return nome.endsWith('.vue') || (nome.endsWith('.ts') && !nome.endsWith('.test.ts') && !nome.endsWith('.d.ts')) ? [percorso] : [];
    });
}

/** Le classi di una riga, una per una: si divide sugli spazi e sulle virgolette. */
function classi(riga: string): string[] {
    return riga.split(/[\s"'`]+/).filter(Boolean);
}

/** Le righe dei pulsanti chiari di 30 px: quelle con `h-[30px]` e `bg-card`, che non sono campi di testo. */
function righePulsantiChiari(sorgente: string): string[] {
    return sorgente.split('\n').filter((riga) => riga.includes('h-[30px]') && riga.includes('bg-card') && !riga.includes('placeholder:'));
}

/**
 * Il bordo del tema nel tema chiaro: `border-border`, anche dentro un selettore (`[&_button]:border-border`), ma non `dark:border-border`.
 * Sulla riga intera, non classe per classe: nei selettori ci sono gli apostrofi (`[data-testid='pulsante-storia']`).
 */
function bordoChiaroDelTema(riga: string): boolean {
    return /(^|[\s"'`])border-border(?=[\s"'`,]|$)/.test(riga) || /\]:border-border(?=[\s"'`,]|$)/.test(riga);
}

/** I campi (`<Input …>` e `<Textarea …>`) di un componente, ognuno intero anche se va a capo. */
function campi(sorgente: string): string[] {
    return [...sorgente.matchAll(/<(?:Input|Textarea)\b[\s\S]*?\/?>/g)].map((m) => m[0]);
}

const CLASSI_DEL_CAMPO = ['rounded-lg', 'shadow-none', 'border-border'];

/** Le costanti `CAMPO` e `CAMPO_BARRA` delle impostazioni (`components/impostazioni/caselle/classi.ts`), che i campi della posta e della PEC usano. */
const CLASSI_IMPOSTAZIONI = readFileSync(join(RADICE, 'components/impostazioni/caselle/classi.ts'), 'utf8');
/** `CAMPO` e `CAMPO_LUNGO` dei moduli e delle finestre dello studio (`lib/moduli/campi.ts`, Coda 1070). */
const CLASSI_MODULI = readFileSync(join(RADICE, 'lib/moduli/campi.ts'), 'utf8');
const costanteDelleImpostazioni = (nome: string) => CLASSI_IMPOSTAZIONI.match(new RegExp(`export const ${nome} = '([^']*)'`))?.[1] ?? null;

/**
 * Un campo va bene se le classi stanno nel suo tag, o nella costante `classeCampo` del componente che il tag usa, o in `CAMPO` o `CAMPO_BARRA` delle
 * impostazioni, quando il componente le prende da lì (decisione 1050 (5)), o in `CAMPO` e `CAMPO_LUNGO` dei moduli (`lib/moduli/campi.ts`).
 */
function campoComeIlMenu(tag: string, sorgente: string): boolean {
    const tutte = (testo: string) => CLASSI_DEL_CAMPO.every((c) => classi(testo).includes(c));
    if (tutte(tag)) return true;
    const costante = sorgente.match(/const classeCampo = '([^']*)'/);
    if (tag.includes('classeCampo') && costante !== null && tutte(costante[1])) return true;
    const deiModuli = tag.match(/:class="\[?(CAMPO(?:_LUNGO)?)\b/)?.[1];
    if (deiModuli && /from '@\/lib\/moduli\/campi'/.test(sorgente)) {
        const classiDelModulo = CLASSI_MODULI.match(new RegExp(`export const ${deiModuli} = '([^']*)'`))?.[1];
        return classiDelModulo !== undefined && tutte(classiDelModulo);
    }
    const daImpostazioni = /from '(?:\.\/classi|@\/components\/impostazioni\/caselle\/classi)'/.test(sorgente);
    const nome = tag.match(/:class="\[?(CAMPO(?:_BARRA)?)\b/)?.[1];
    const valore = nome ? costanteDelleImpostazioni(nome) : null;
    return daImpostazioni && valore !== null && tutte(valore);
}

const tutti = sorgenti(RADICE)
    .map((percorso) => ({ file: relative(RADICE, percorso), sorgente: readFileSync(percorso, 'utf8') }))
    // Le cartelle ancora nella grafica di prima restano fuori fino alla loro tappa della beta.5 (`lib/cartelleAncoraVecchie.ts`).
    .filter(({ file }) => !ancoraVecchio(file));

describe('I pulsanti chiari della testa hanno un bordo che si vede (decisione 962 (2))', () => {
    // I pulsanti da contare sono ancora quasi tutti nelle cartelle di prima: la soglia vale con l'elenco vuoto.
    test.skipIf(!elencoVuoto)('ci sono pulsanti da controllare, anche quello della scheda dei documenti e la «Storia» delle schede', () => {
        expect(tutti.flatMap(({ sorgente }) => righePulsantiChiari(sorgente)).length).toBeGreaterThan(80);
        const documenti = tutti.find(({ file }) => file === 'pages/documenti/DocumentiList.vue');
        expect(documenti && righePulsantiChiari(documenti.sorgente).length).toBeGreaterThan(0);
        const condominio = tutti.find(({ file }) => file === 'pages/buildings/BuildingsEdit.vue');
        expect(condominio && righePulsantiChiari(condominio.sorgente).some((r) => r.includes("pulsante-storia']]:border-neutral-300"))).toBe(true);
    });

    test('la regola vede il bordo del tema, anche dentro un selettore, e lascia stare quello del tema scuro', () => {
        expect(bordoChiaroDelTema('class="h-[30px] rounded-lg border border-border bg-card"')).toBe(true);
        expect(bordoChiaroDelTema("class=\"[&_button[data-testid='pulsante-storia']]:border-border\"")).toBe(true);
        expect(bordoChiaroDelTema('class="h-[30px] border border-neutral-300 bg-card dark:border-border"')).toBe(false);
        expect(bordoChiaroDelTema("class=\"[&_button]:border-neutral-300 [&_button]:dark:border-border\"")).toBe(false);
    });

    test('nel tema scuro ogni pulsante chiaro di 30 px col bordo ha il fondo grigio, non il nero della pagina', () => {
        const neri = tutti.flatMap(({ file, sorgente }) =>
            righePulsantiChiari(sorgente)
                .filter((riga) => riga.includes('border-neutral-300') && !riga.includes('border-dashed'))
                .filter((riga) => !classi(riga).includes('dark:bg-neutral-800') && !/\]:dark:bg-neutral-800(?=[\s"'`,]|$)/.test(riga))
                .map((riga) => `${file}: ${riga.trim().slice(0, 90)}`),
        );

        expect(neri).toEqual([]);
    });

    test('nessun pulsante chiaro di 30 px ha il bordo del tema nel tema chiaro', () => {
        const senza = tutti.flatMap(({ file, sorgente }) =>
            righePulsantiChiari(sorgente)
                .filter(bordoChiaroDelTema)
                .map((riga) => `${file}: ${riga.trim().slice(0, 90)}`),
        );

        expect(senza).toEqual([]);
    });
});

describe('Nei moduli con i menu alti 36 px i campi sono come i menu (decisione 962 (2))', () => {
    const moduli = tutti.filter(({ file, sorgente }) => file.endsWith('.vue') && sorgente.includes('altezza-media'));

    test.skipIf(!elencoVuoto)('ci sono moduli da controllare, e il campo «Ogni» dell’evento è fra quelli', () => {
        expect(moduli.length).toBeGreaterThan(8);
        const evento = moduli.find(({ file }) => file === 'components/eventi/ModuloEventoStudio.vue');
        // Dalla tappa 9 della beta.5 «Ogni» è il campo numerico con «−» e «+» (decisione 1462 (1)): le classi del campo stanno nella sua cornice comune.
        const ogni = evento?.sorgente.match(/<NumberField\b[^>]*id="recurrence_interval"/);
        const cornice = readFileSync(join(RADICE, 'components/ui/number-field/NumberFieldContent.vue'), 'utf8');
        expect(ogni).toBeTruthy();
        expect(CLASSI_DEL_CAMPO.every((c) => classi(cornice).includes(c))).toBe(true);
    });

    test('ogni campo ha gli angoli del menu, niente ombra e il bordo del menu', () => {
        const senza = moduli.flatMap(({ file, sorgente }) =>
            campi(sorgente)
                .filter((tag) => !campoComeIlMenu(tag, sorgente))
                .map((tag) => `${file}: ${tag.replace(/\s+/g, ' ').slice(0, 90)}`),
        );

        expect(senza).toEqual([]);
    });
});

describe('I moduli e le finestre dello studio hanno un solo tipo di campo (Coda 1070)', () => {
    const PAGINE = [
        'pages/anagrafiche/AnagraficheNew.vue', 'pages/anagrafiche/AnagraficheEdit.vue', 'pages/buildings/BuildingsNew.vue', 'pages/buildings/BuildingsEdit.vue',
        'pages/fornitori/FornitoriNew.vue', 'pages/fornitori/FornitoriEdit.vue', 'pages/fornitori/documenti/DocumentiNew.vue', 'pages/fornitori/documenti/DocumentiEdit.vue',
        'pages/ruoli/NuovoRuolo.vue', 'pages/ruoli/ModificaRuolo.vue', 'components/utenti/ModuloUtente.vue', 'pages/settings/Profile.vue', 'pages/settings/Password.vue',
        'pages/impostazioni/impostazioniStampe.vue', 'components/stampe/CarteDelloStudio.vue', 'components/DeleteUser.vue', 'components/FinestraConfermaPassword.vue',
        'components/fornitori/NuovaCategoriaFornitore.vue', 'components/fornitori/FinestraCategoriaFornitore.vue', 'components/fornitori/FinestraDebitoPregresso.vue',
        'components/documenti/FinestraCategoriaDocumento.vue', 'components/eventi/FinestraCategoriaEvento.vue', 'components/inbox/RisposteDelCompito.vue',
        'components/ateco/CercaAteco.vue', 'components/comuni/CercaComune.vue', 'components/registroModifiche/SospensioneDellaCancellazione.vue',
        'components/registroModifiche/ConservazioneDelRegistro.vue', 'components/registroModifiche/FinestraOscuramento.vue',
    ];

    test.each(PAGINE.filter((file) => !ancoraVecchio(file)))('%s', (file) => {
        const pagina = tutti.find((f) => f.file === file);
        const trovati = pagina ? campi(pagina.sorgente) : [];
        expect(trovati.length).toBeGreaterThan(0);
        expect(trovati.filter((tag) => !campoComeIlMenu(tag, pagina!.sorgente)).map((tag) => tag.replace(/\s+/g, ' ').slice(0, 90))).toEqual([]);
    });
});
