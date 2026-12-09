// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida a cassetto dell'apertura del nuovo esercizio: cinque schede (`Tabs`), i titoli con l'icona, a schema. Dice i quattro momenti e la chiusura in
 * due tempi (decisione 1081), i cinque passi della pagina ognuno con tre righe fisse (a che cosa serve, che cosa fai, che cosa succede o attenzione), i
 * controlli del server uno per uno, che cosa l'apertura non fa e che cosa si fa dopo (1082), il rifiuto «apri il 2027» (1095, 1123, 1125) e da dove
 * nasce un esercizio («Nuovo esercizio» non c'è più, decisione 1216).
 *
 * I controlli della guida sono quelli che il servizio può dare: la prova legge `AperturaDellEsercizio.php` come testo, così un controllo nuovo senza la
 * sua riga nella guida (o un livello cambiato) la fa diventare rossa.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';

import AperturaEsercizioGuide from './AperturaEsercizioGuide.vue';

const leggi = (file: string) => readFileSync(resolve(process.cwd(), file), 'utf8');
const SERVIZIO = 'app/Services/Gestionale/Esercizi/AperturaDellEsercizio.php';
const GUIDA = 'resources/js/components/guides/AperturaEsercizioGuide.vue';

const passa = { template: '<div><slot /></div>' };
const monta = () => mount(AperturaEsercizioGuide as never, {
    props: { open: true } as never,
    global: {
        stubs: {
            Sheet: passa, SheetContent: passa, SheetHeader: passa, SheetTitle: passa, SheetDescription: passa,
            Tabs: passa, TabsList: passa, TabsTrigger: passa,
            TabsContent: { props: ['value'], template: '<div :data-valore="value"><slot /></div>' },
        },
    },
});
const piatto = (t: string) => t.replace(/\s+/g, ' ').trim();

const LIVELLI: Record<string, string> = { a_posto: 'A posto', da_guardare: 'Da guardare', per_sapere: 'Per sapere' };

/** I controlli che il servizio può dare, nel suo ordine, con il livello: `self::controllo('chiave', 'livello', …)`. */
function controlliDelServizio(): Array<[string, string]> {
    const visti = new Map<string, string>();
    for (const [, chiave, livello] of leggi(SERVIZIO).matchAll(/self::controllo\('([a-z_]+)', '([a-z_]+)'/g)) {
        if (!visti.has(chiave)) visti.set(chiave, livello);
    }

    return [...visti.entries()];
}

describe('la guida dell\'apertura del nuovo esercizio', () => {
    test('cinque schede, ognuna con i titoli con l\'icona', () => {
        const w = monta();
        expect(w.findAll('[data-valore]').map((s) => s.attributes('data-valore'))).toEqual(['momenti', 'passi', 'controlli', 'dopo', 'rifiuto']);
        const titoli = w.findAll('h3');
        expect(titoli.length).toBeGreaterThanOrEqual(8);
        for (const h of titoli) expect(h.find('svg').exists(), h.text()).toBe(true);
        for (const scheda of w.findAll('[data-valore]')) expect(scheda.find('h3').exists(), scheda.attributes('data-valore')).toBe(true);
        w.unmount();
    });

    test('i quattro momenti, con i badge rounded-md, e dove va una registrazione', () => {
        const w = monta();
        const momenti = w.get('[data-testid="schema-momenti"]');
        expect(momenti.findAll('span.rounded-md').map((b) => b.text())).toEqual(['In corso', 'Terminato', 'Approvato', 'Bloccato']);
        expect(w.html()).not.toContain('rounded-full px');
        const t = piatto(w.get('[data-valore="momenti"]').text());
        expect(t).toContain('Riceve ancora ciò che è datato nel suo periodo, fino alla chiusura dell\'esercizio.');
        expect(t).toContain('non c\'è un campo «Stato» da cambiare a mano');
        expect(t).toContain('Con il 2026 approvato o bloccato va nel 2027, dal suo primo giorno; il documento tiene la sua data.');
        w.unmount();
    });

    test('che cosa vuol dire «chiusura»: due tempi, l\'apertura e l\'approvazione del rendiconto, senza numeri di versione', () => {
        const w = monta();
        const chiusura = w.get('[data-testid="chiusura-in-due-tempi"]');
        expect(chiusura.findAll('span.rounded-md').map((b) => b.text())).toEqual(['Terminato', 'Approvato']);
        const t = piatto(chiusura.text());
        expect(t).toContain('Il 2026 si chiude in due tempi');
        expect(t).toContain('«Apri il 2027»');
        expect(t).toContain('L\'approvazione del rendiconto del 2026');
        expect(t).toContain('le scritture di chiusura del 2026 e di apertura del 2027 andranno nel giornale');
        expect(t).not.toMatch(/versione|\b1\.\d+/);
        w.unmount();
    });

    test('i cinque passi, una scheda ciascuno con tre righe fisse: a che cosa serve, che cosa fai, che cosa succede o attenzione', () => {
        const w = monta();
        const passi = w.get('[data-testid="schema-passi"]').findAll('[data-passo]');
        expect(passi.map((p) => p.get('h4').text().replace(/^\d\s*/, ''))).toEqual(['Controlli', 'Le date', 'Le gestioni', 'Il preventivo', 'Conferma']);
        for (const p of passi) {
            const righe = p.findAll('[data-riga]').map((r) => r.get('dt').text());
            expect(righe, p.get('h4').text()).toHaveLength(3);
            expect(righe.slice(0, 2)).toEqual(['A che cosa serve', 'Che cosa fai']);
            expect(['Che cosa succede al clic', 'Attenzione']).toContain(righe[2]);
            for (const r of p.findAll('[data-riga] dd')) expect(piatto(r.text()).length).toBeGreaterThan(10);
        }
        expect(passi[4].findAll('dt').map((d) => d.text())[2]).toBe('Che cosa succede al clic');
        w.unmount();
    });

    test('la conferma dice tre cose sui piani rate: che cosa passa, quando resta, dove si sceglie (decisione 1126)', () => {
        const w = monta();
        const riga = w.get('[data-passo="conferma"] [data-riga="Che cosa succede al clic"]');
        const frasi = riga.findAll('p').map((p) => piatto(p.text()));

        expect(frasi).toContain('Un piano rate con tutte le rate nel 2027 passa nel 2027, con le sue emissioni.');
        expect(frasi).toContain('Resta nel 2026 se lo togli, se la sua gestione non è spuntata o se con il 2027 le quote cambiano.');
        expect(frasi).toContain('Lo scegli al passo 5: ogni piano ha la sua casella, e sotto c\'è il perché di chi resta.');
        expect(frasi).toContain('Resta anche con voci tecniche, o se «Parti vuoto» azzererebbe le sue voci: lo dice la sua riga.');
        expect(frasi).toContain('Un piano con le rate emesse prima del 2027 resta; se non sono incassate, annullane l\'emissione e passa.');
        // Le emissioni non restano più «sempre»: seguono il piano.
        expect(frasi.join(' ')).not.toContain('Restano nel 2026 la gestione non spuntata e le emissioni delle rate.');
        expect(frasi.join(' ')).not.toContain('la fattura di un piano rate.');
        w.unmount();
    });

    test('i passi con le cifre di Via Roma 12', () => {
        const w = monta();
        const passo = (n: string) => piatto(w.get(`[data-passo="${n}"]`).text());

        // Controlli: nessuno ferma, i tre livelli con i badge, la pagina ricorda dove eri.
        expect(passo('controlli')).toContain('Nessun controllo ferma l\'apertura');
        expect(w.get('[data-passo="controlli"]').findAll('span.rounded-md').map((b) => b.text())).toEqual(['A posto', 'Da guardare', 'Per sapere']);
        expect(passo('controlli')).toContain('la pagina ricorda il passo e le scelte');

        expect(passo('date')).toContain('dal 01/01/2027 al 31/12/2027');
        expect(passo('date')).toContain('per esempio dal 01/11 al 31/10');
        expect(passo('date')).toContain('Se il 2027 c\'è già, le sue date sono ferme: si correggono dopo, dalla modifica dell\'esercizio.');
        expect(passo('date')).toContain('giorni scoperti');

        expect(passo('gestioni')).toContain('L\'ordinaria c\'è sempre.');
        expect(passo('gestioni')).toContain('«Rifacimento facciata» è già spuntata: 3 rate su 6 scadono dopo il 31/12/2026.');
        expect(passo('gestioni')).toContain('«Sostituzione ascensore» è finita');
        // Un'altra ordinaria (1180): proposta come una straordinaria, con le date del suo periodo dentro il 2027.
        expect(passo('gestioni')).toContain('Un\'altra ordinaria che continua, come un riscaldamento fino al 30/09/2027, è spuntata come una straordinaria.');
        expect(passo('gestioni')).toContain('Nel 2027 vale dal 01/01/2027 al 30/09/2027, e la spunta si toglie.');
        expect(passo('gestioni')).toContain('Un\'altra ordinaria che finisce il 31/12/2026 la scegli tu: non è spuntata, e un controllo lo dice.');
        expect(passo('gestioni')).toContain('Un\'altra ordinaria già finita non è spuntata e resta nel 2026.');
        // Dove si aggancia dopo (decisione 1161): la strada che c'è, non una promessa.
        expect(passo('gestioni')).toContain('Una gestione non spuntata resta nel 2026 e resta attiva.');
        expect(passo('gestioni')).toContain('Per portarla nel 2027 dopo il clic: «Gestioni» del 2026, e nel menu della sua riga «Aggancia al 2027».');
        expect(passo('gestioni')).not.toContain('si aggancia dopo');
        // Le voci tecniche di un'ordinaria agganciata dopo (1148 con la 1161), come al clic.
        expect(passo('gestioni')).toContain('Un\'ordinaria agganciata così riparte da € 0,00 nelle voci tecniche, come al clic.');

        expect(passo('preventivo')).toContain('dagli importi del 2026, o vuoto');
        expect(passo('preventivo')).toContain('«fotografia»');
        expect(passo('preventivo')).toContain('Le voci tecniche (sopravvenienze, ripianamento del deficit) ripartono da € 0,00.');
        expect(passo('preventivo')).toContain('dal piano dei conti del 2027');
        expect(passo('preventivo')).toContain('Le ordinarie di tutto l\'anno ripartono da € 0,00; un riscaldamento che continua e le straordinarie tengono il loro preventivo.');
        // Le voci che nessun piano del 2026 chiede (1160): in cima al passo, nessun pulsante le porta nel 2027.
        expect(passo('preventivo')).toContain('In cima, le voci del 2026 che nessun piano chiede tutte, con preventivo, chiesto e speso: nessun pulsante le porta nel 2027.');

        expect(passo('conferma')).toContain('«Che cosa succede»');
        expect(passo('conferma')).toContain('Tutto insieme, o niente');
        expect(w.get('[data-passo="conferma"]').findAll('span.rounded-md').map((b) => b.text())).toEqual(['Terminato', 'In corso']);
        expect(passo('conferma')).toContain('Nessuna scrittura nel giornale.');
        // Il riepilogo dell'apertura in PDF (1154).
        expect(passo('conferma')).toContain('Nasce il riepilogo dell\'apertura in PDF, com\'erano le cose al clic: «Scarica il riepilogo».');

        const t = piatto(w.get('[data-valore="passi"]').text());
        expect(t).toContain('Si apre dal giorno dopo la fine del 2026, il 01/01/2027. Prima il pulsante dice da quando.');
        expect(t).toContain('Niente si salva fino a «Apri il 2027».');
        w.unmount();
    });

    test('i controlli: una riga per ognuno di quelli che il servizio può dare, con il suo livello e che cosa fai', () => {
        const delServizio = controlliDelServizio();
        expect(delServizio.length).toBeGreaterThanOrEqual(14);
        const w = monta();
        const righe = w.get('[data-testid="schema-controlli"]').findAll('[data-controllo]');
        expect(righe.map((r) => r.attributes('data-controllo'))).toEqual(delServizio.map(([chiave]) => chiave));
        righe.forEach((r, i) => {
            expect(r.get('span.rounded-md').text(), delServizio[i][0]).toBe(LIVELLI[delServizio[i][1]]);
            expect(piatto(r.get('[data-testid="che-cosa-fai"] [data-testid="fai"]').text()).length, delServizio[i][0]).toBeGreaterThan(10);
        });
        const riga = (chiave: string) => piatto(w.get(`[data-controllo="${chiave}"]`).text());
        expect(riga('piani_in_bozza')).toContain('Approvali o eliminali prima: dopo l\'apertura non si può più.');
        expect(riga('oltre_il_confine')).toContain('stornale e rifalle, la data le porta nel 2027.')
            .toContain('Le emissioni delle rate si spostano con il loro piano rate.')
            .toContain('Le altre restano nel 2026 con la registrazione a cui sono legate.');
        expect(riga('oltre_il_confine_passano')).toContain('al clic passano nel 2027, intere.');
        // Le frasi del server: il numero delle vendite e successioni già registrate, i saldi dei passaggi a parte.
        expect(riga('passaggi_da_registrare')).toContain('2 vendite o successioni registrate nel 2026. Se ce ne sono altre, registrale prima che il rendiconto 2026 sia approvato');
        expect(riga('passaggi_da_registrare')).toContain('Registra quelle che mancano prima che il rendiconto del 2026 sia approvato.');
        expect(riga('saldi_liberi')).toContain('€ 85,00 a debito e € 40,00 a credito di saldi liberi del 2026: il piano del 2027 li prende se li spunti');
        expect(riga('termini')).toContain('29/06/2027');
        // 1159 (b): la parte del preventivo che nessun piano chiede, con il conguaglio al futuro.
        expect(riga('ordinarie_che_finiscono')).toContain('Spunta nel passo «Le gestioni» quelle che continuano.');
        expect(riga('preventivo_non_a_rate')).toContain('Pulizie: € 200,00 del preventivo 2026 non sono a rate');
        expect(riga('preventivo_non_a_rate')).toContain('altrimenti la recupererà il conguaglio, quando si approverà il rendiconto.');
        w.unmount();
    });

    test('i controlli: due colonne su scrivania, a righe al telefono', () => {
        const w = monta();
        const schema = w.get('[data-testid="schema-controlli"]');
        expect(schema.get('[data-testid="testata-controlli"]').classes()).toEqual(expect.arrayContaining(['hidden', 'sm:grid']));
        for (const r of schema.findAll('[data-controllo]')) {
            expect(r.classes()).toContain('sm:grid-cols-2');
            expect(r.get('[data-testid="etichetta-al-telefono"]').classes()).toContain('sm:hidden');
        }
        w.unmount();
    });

    test('dopo: prima che cosa l\'apertura non fa, poi che cosa fai dopo, in ordine', () => {
        const w = monta();
        const scheda = w.get('[data-valore="dopo"]');
        expect(scheda.findAll('h3').map((h) => piatto(h.text()))).toEqual(['Che cosa l\'apertura non fa', 'Che cosa fai dopo']);
        const t = piatto(scheda.text());
        expect(t).toContain('Nessuna scrittura nel giornale. Le scritture di chiusura arriveranno con l\'approvazione del rendiconto 2026.');
        expect(t).toContain('Non le sposta.');
        expect(t).toContain('Il piano del 2027 lo crei dopo, dal preventivo.');
        const dopo = w.get('[data-testid="schema-dopo"]').findAll('li').map((l) => piatto(l.text()));
        expect(dopo).toHaveLength(5);
        // Il riepilogo dell'apertura (1154): il primo foglio del cambio d'anno.
        expect(dopo[0]).toBe('Scarica il riepilogo dell\'apertura dall\'elenco degli esercizi: dice com\'erano le cose al clic, e resta con il 2027.');
        expect(dopo[1]).toContain('Crea il piano rate del 2027 dal preventivo');
        expect(dopo[1]).toContain('saldi liberi del 2026');
        expect(dopo[2]).toContain('vanno nel 2026 finché è terminato');
        expect(dopo[3]).toContain('entro sei mesi, il 29/06/2027');
        expect(dopo[4]).toContain('L\'approvazione del rendiconto chiuderà il 2026');
        w.unmount();
    });

    test('il rifiuto «apri il 2027»: il riquadro ambra con il pulsante nero, i passi, e da dove nasce un esercizio, senza «Nuovo esercizio»', () => {
        const w = monta();
        const schema = w.get('[data-testid="schema-rifiuto"]');
        expect(schema.classes()).toContain('bg-amber-50');
        expect(schema.text()).toContain('Apri il 2027');
        // La frase del server (decisione 1151): dice perché e che cosa fare dopo; il «come» è il pulsante.
        expect(piatto(schema.text())).toContain('Il 04/01/2027 non cade in nessun esercizio: il 2026 è finito il 31/12/2026. Apri il 2027 e registra di nuovo.');
        expect(w.text()).not.toContain('da Esercizi');
        const t = piatto(w.get('[data-valore="rifiuto"]').text());
        expect(t).toContain('La pagina lo rifiuta: il 04/01/2027 è dopo la fine del 2026. Non scrive niente.');
        expect(t).toContain('Il primo nasce da solo, con il condominio.');
        expect(t).toContain('L\'anno dopo quello in corso nasce solo dall\'apertura, con «Apri il 2027» dall\'elenco degli esercizi.');
        expect(t).toContain('Gli anni passati entrano solo con l\'importazione.');
        expect(w.text()).not.toContain('Nuovo esercizio');
        w.unmount();
    });

    test('ciò che farà l\'approvazione del rendiconto si dice al futuro (decisione 1157)', () => {
        const w = monta();
        const t = piatto(w.text());
        for (const presente of ['arrivano con l\'approvazione', 'vanno nel giornale', 'L\'approvazione del rendiconto chiude il', 'porta le scritture']) {
            expect(t, presente).not.toContain(presente);
        }
        expect(leggi(GUIDA)).toContain('si dice al futuro');
        w.unmount();
    });

    test('a schema: nessuna voce oltre le 140 lettere, niente sotto i 12 pixel', () => {
        const sorgente = leggi(GUIDA);
        expect(sorgente).not.toMatch(/text-\[(?:[0-9]|1[01])px\]/);
        const w = monta();
        // Una voce è un elemento di testo che non ne contiene altri: un `dd` con più frasi si misura frase per frase.
        const voci = w.findAll('p, li, dd, dt').filter((e) => !e.element.querySelector('p, li, dd, dt'));
        expect(voci.length).toBeGreaterThan(60);
        const lunghe = voci.map((e) => piatto(e.text())).filter((t) => t.length > 140);
        expect(lunghe).toEqual([]);
        w.unmount();
    });
});
