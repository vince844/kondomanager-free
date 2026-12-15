// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La carta «Persone con un credito e un debito» (Coda 1057, decisioni 1383 e 1385), come la bozza: «Facoltativa», «Per unità» di serie, «Compensa», la casella fra
 * gestioni, «Compensa tutti» che non accende la casella, le cifre della divisione con il totale, la frase sull'art. 1135 e chi non compare.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { reactive } from 'vue';

vi.mock('@inertiajs/vue3', async (originale) => {
    const vero = await originale<typeof import('@inertiajs/vue3')>();

    return { ...vero, Link: { props: ['href', 'prefetch'], template: '<a :href="href"><slot /></a>' }, router: { post: vi.fn(), get: vi.fn() }, usePage: () => ({ props: { flash: {}, errors: {} } }) };
});

const CarteDaDecidere = (await import('./CarteDaDecidere.vue')).default;
import { cifreDelCompenso, divisioneCheNonTorna, haLaScelta, scelteDaMandare, scelteIniziali, scrittoAMano, type Carta, type PersonaDaCompensare, type Scelte } from '@/lib/gestionale/esercizi/approvazione';

/** Rossi: Box 3 a credito di € 50,00, Appartamento 2 a debito di € 200,00, nell'Ordinaria. */
const ROSSI: PersonaDaCompensare = {
    anagrafica_id: 21, nome: 'Mario Rossi', ruolo: 'proprietario', riassunto: 'Ordinaria · Box 3 − € 50,00 · Appartamento 2 € 200,00',
    righe: [
        { chiave: '1|3|1', immobile_id: 3, unita: 'Box 3', gestione_id: 1, gestione: 'Ordinaria', importo: -5000, finita: false },
        { chiave: '1|2|1', immobile_id: 2, unita: 'Appartamento 2', gestione_id: 1, gestione: 'Ordinaria', importo: 20000, finita: false },
    ],
    una_gestione: true, ha_stessa: true, ha_fra: false, casella: null, frase_1135: null,
    proposte: {
        unita: { testo: 'Nel 2027: Box 3 − € 50,00, Appartamento 2 € 200,00. Come oggi.' },
        compensa: { importi: { '1|2|1': 5000 }, dopo: { '1|3|1': 0, '1|2|1': 15000 }, campi: false, gruppi: [{ chiavi: ['1|2|1'], totale: 5000, campi: false, frase: 'Le cifre devono fare € 50,00, il credito del Box 3.' }],
            testo: 'Il credito del Box 3, € 50,00, paga l\'Appartamento 2. Nel 2027 il Box 3 parte da € 0,00 e l\'Appartamento 2 da € 150,00. Resta scritto nel saldo e nella stampa del riporto.' },
        anche_fra_gestioni: null,
    },
    scelta: 'unita', importi: null, come_scritto: false, testo: 'Nel 2027: Box 3 − € 50,00, Appartamento 2 € 200,00. Come oggi.', errore: null, conferma: null,
};
const NERI: PersonaDaCompensare = {
    ...ROSSI, anagrafica_id: 22, nome: 'Anna Neri', riassunto: 'Ordinaria · Cantina 2 − € 30,00 · Negozio 1 € 400,00',
    righe: [
        { chiave: '1|12|1', immobile_id: 12, unita: 'Cantina 2', gestione_id: 1, gestione: 'Ordinaria', importo: -3000, finita: false },
        { chiave: '1|11|1', immobile_id: 11, unita: 'Negozio 1', gestione_id: 1, gestione: 'Ordinaria', importo: 40000, finita: false },
    ],
    proposte: { ...ROSSI.proposte, compensa: { ...ROSSI.proposte.compensa!, importi: { '1|11|1': 3000 }, gruppi: [{ chiavi: ['1|11|1'], totale: 3000, campi: false, frase: 'x' }] } },
};
/** Gialli: Box 1 a credito nell'Ordinaria, Interno 6 a debito sul Tetto, finito: solo la casella. */
const GIALLI: PersonaDaCompensare = {
    anagrafica_id: 23, nome: 'Paolo Gialli', ruolo: 'proprietario', riassunto: 'Box 1 − € 60,00 nell\'Ordinaria · Interno 6 € 300,00 sul Tetto, finito',
    righe: [
        { chiave: '1|31|1', immobile_id: 31, unita: 'Box 1', gestione_id: 1, gestione: 'Ordinaria', importo: -6000, finita: false },
        { chiave: '9|36|9', immobile_id: 36, unita: 'Interno 6', gestione_id: 9, gestione: 'Tetto', importo: 30000, finita: true },
    ],
    una_gestione: false, ha_stessa: false, ha_fra: true, casella: 'Usa il credito dell\'Ordinaria per il Tetto', frase_1135: null,
    proposte: {
        unita: { testo: 'Nel 2027: Ordinaria, Box 1 − € 60,00; Tetto, Interno 6 € 300,00. Come oggi.' },
        compensa: null,
        anche_fra_gestioni: { importi: { '9|36|9': 6000 }, dopo: { '1|31|1': 0, '9|36|9': 24000 }, campi: false, gruppi: [{ chiavi: ['9|36|9'], totale: 6000, campi: false, frase: 'x' }],
            testo: 'Il credito del Box 1 nell\'Ordinaria, € 60,00, paga l\'Interno 6 sul Tetto. Nel 2027: Ordinaria € 0,00, Tetto € 240,00. Il giornale dirà che l\'hai scelto tu.' },
    },
    scelta: 'unita', importi: null, come_scritto: false, testo: 'x', errore: null, conferma: null,
};
/** Rossi con tre unità: Box 3 − € 60,00, Appartamento 2 € 200,00 e Cantina 5 € 100,00: la divisione si può cambiare. */
const ROSSI_TRE: PersonaDaCompensare = {
    ...ROSSI, riassunto: 'Ordinaria · Box 3 − € 60,00 · Appartamento 2 € 200,00 · Cantina 5 € 100,00',
    righe: [
        { chiave: '1|3|1', immobile_id: 3, unita: 'Box 3', gestione_id: 1, gestione: 'Ordinaria', importo: -6000, finita: false },
        { chiave: '1|2|1', immobile_id: 2, unita: 'Appartamento 2', gestione_id: 1, gestione: 'Ordinaria', importo: 20000, finita: false },
        { chiave: '1|5|1', immobile_id: 5, unita: 'Cantina 5', gestione_id: 1, gestione: 'Ordinaria', importo: 10000, finita: false },
    ],
    proposte: {
        unita: { testo: 'Nel 2027: Box 3 − € 60,00, Appartamento 2 € 200,00, Cantina 5 € 100,00. Come oggi.' },
        compensa: { importi: { '1|2|1': 4000, '1|5|1': 2000 }, dopo: { '1|3|1': 0, '1|2|1': 16000, '1|5|1': 8000 }, campi: true,
            gruppi: [{ chiavi: ['1|2|1', '1|5|1'], totale: 6000, campi: true, frase: 'Le cifre devono fare € 60,00, il credito del Box 3.' }],
            testo: 'Il credito del Box 3, € 60,00, paga € 40,00 l\'Appartamento 2 e € 20,00 la Cantina 5, in proporzione ai debiti. Nel 2027: Box 3 € 0,00, Appartamento 2 € 160,00, Cantina 5 € 80,00.' },
        anche_fra_gestioni: null,
    },
};

const carta = (persone: PersonaDaCompensare[], altro: Partial<Extract<Carta, { chiave: 'compensa' }>> = {}): Carta => ({
    chiave: 'compensa', da_scegliere: false, facoltativa: true, titolo: 'Persone con un credito e un debito', frase: 'x',
    caso: 'Tre persone hanno un credito e un debito, nella stessa gestione o in due gestioni diverse. Di serie ogni unità tiene il suo saldo, in ogni gestione; puoi usare il credito per pagare il debito.',
    tutti: 'Compensa solo nella stessa gestione. Fra gestioni scegli persona per persona.', con_tutti: persone.filter((p) => p.ha_stessa).length >= 2, persone,
    non_compaiono: null, ...altro,
});

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; });

function monta(carte: Carta[], scelte = reactive(scelteIniziali({}, carte))) {
    w = mount(CarteDaDecidere, {
        props: { carte, scelte, emissione: '/piani', riallineaFondi: '/riallinea', nuovo: '2027', vecchio: '2026', condominioId: 12 },
        attachTo: document.body,
        global: { stubs: { MoneyInput: { props: ['modelValue', 'moneyOptions'], template: '<input data-testid="cifra-del-compenso" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />' } } },
    });

    return { w, scelte };
}
const persona = (aid: number) => w!.get(`[data-persona="${aid}"]`);
const badge = (aid: number) => persona(aid).findAll('[data-testid="badge-del-compenso"]').map((b) => b.text());
const dopo = (aid: number) => persona(aid).get('[data-testid="dopo-del-compenso"]');

describe('la carta delle unità della stessa persona', () => {
    test('il titolo con il badge grigio «Facoltativa», il caso, le scelte spiegate e «Come funziona» sulla sua sezione', async () => {
        monta([carta([ROSSI, NERI, GIALLI])]);

        expect(w!.get('[data-testid="frase-della-carta"]').text()).toBe('Persone con un credito e un debito');
        const b = w!.get('[data-testid="badge-della-carta"]');
        expect(b.text()).toBe('Facoltativa');
        expect(b.classes()).toContain('bg-muted');
        expect(w!.get('[data-testid="caso-della-carta"]').text()).toContain('Tre persone hanno un credito e un debito');
        const spiega = w!.get('[data-testid="compensa-le-scelte"]').text();
        expect(spiega).toContain('Per unità: ogni unità tiene il suo saldo.');
        expect(spiega).toContain('Compensa: il credito paga l\'altra unità della stessa persona, nella stessa gestione.');
        expect(spiega).toContain('Fra gestioni: una casella in più, spenta, persona per persona');
        await w!.get('[data-azione="come-funziona"]').trigger('click');
        expect(w!.emitted('guida')).toEqual([['compensa']]);
    });

    test('di serie «Per unità»: badge grigio, riga riassunta e «Come oggi»; la carta non ferma «Avanti»', () => {
        const { scelte } = monta([carta([ROSSI])]);

        expect(badge(21)).toEqual(['Per unità']);
        expect(persona(21).get('[data-testid="riassunto-del-compenso"]').text()).toBe('Ordinaria · Box 3 − € 50,00 · Appartamento 2 € 200,00');
        expect((persona(21).get('[data-scelta="unita"] input').element as HTMLInputElement).checked).toBe(true);
        expect(dopo(21).text()).toBe('Nel 2027: Box 3 − € 50,00, Appartamento 2 € 200,00. Come oggi.');
        expect(haLaScelta(carta([ROSSI]), scelte)).toBe(true);
        expect(scelteDaMandare([carta([ROSSI])], scelte)).not.toHaveProperty('compensa');
    });

    test('«Compensa» dice subito che cosa succede, e si manda', async () => {
        const c = carta([ROSSI]);
        const { scelte } = monta([c]);
        await persona(21).get('[data-scelta="compensa"] input').trigger('change');

        expect(scelte.compensa).toEqual({ 21: { scelta: 'compensa', importi: null } });
        expect(badge(21)).toEqual(['Compensa']);
        expect(dopo(21).text()).toBe('Il credito del Box 3, € 50,00, paga l\'Appartamento 2. Nel 2027 il Box 3 parte da € 0,00 e l\'Appartamento 2 da € 150,00. Resta scritto nel saldo e nella stampa del riporto.');
        expect(scelteDaMandare([c], scelte).compensa).toEqual([{ anagrafica_id: 21, scelta: 'compensa' }]);

        await persona(21).get('[data-scelta="unita"] input').trigger('change');
        expect(scelte.compensa).toEqual({});
    });

    test('«Compensa tutti» accende «Compensa» per chi lo ha, e la casella di Gialli resta spenta; «Tutti per unità» spegne tutto', async () => {
        const { scelte } = monta([carta([ROSSI, NERI, GIALLI])]);
        expect(w!.get('[data-testid="compensa-per-tutti"]').text()).toContain('Compensa solo nella stessa gestione. Fra gestioni scegli persona per persona.');
        expect(persona(23).find('[data-scelta="compensa"]').exists()).toBe(false);
        expect(persona(23).get('[data-testid="casella-fra-gestioni"]').text()).toBe('Usa il credito dell\'Ordinaria per il TettoFra gestioni. Spenta di serie.');

        await w!.get('[data-azione="compensa-tutti"]').trigger('click');
        expect(scelte.compensa).toEqual({ 21: { scelta: 'compensa', importi: null }, 22: { scelta: 'compensa', importi: null } });
        expect(badge(23)).toEqual(['Per unità']);
        expect(persona(23).get('[data-testid="casella-fra-gestioni"]').text()).toContain('«Compensa tutti» non la accende.');

        await w!.get('[data-azione="tutti-per-unita"]').trigger('click');
        expect(scelte.compensa).toEqual({});
    });

    test('la casella di Gialli: «Fra gestioni», e le parole del giornale', async () => {
        const c = carta([GIALLI]);
        const { scelte } = monta([c]);
        expect(w!.find('[data-testid="compensa-per-tutti"]').exists()).toBe(false);
        expect(dopo(23).text()).toBe('Nel 2027: Ordinaria, Box 1 − € 60,00; Tetto, Interno 6 € 300,00. Come oggi.');

        const box = persona(23).get('[data-testid="casella-fra-gestioni"] input');
        (box.element as HTMLInputElement).checked = true;
        await box.trigger('change');
        expect(scelte.compensa).toEqual({ 23: { scelta: 'anche_fra_gestioni', importi: null } });
        expect(badge(23)).toEqual(['Fra gestioni']);
        expect(dopo(23).text()).toContain('Il giornale dirà che l\'hai scelto tu.');
        expect(scelteDaMandare([c], scelte).compensa).toEqual([{ anagrafica_id: 23, scelta: 'anche_fra_gestioni' }]);

        (box.element as HTMLInputElement).checked = false;
        await box.trigger('change');
        expect(scelte.compensa).toEqual({});
    });

    test('con «Compensa» e la casella: due badge; «Per unità» spegne anche la casella', async () => {
        const entrambe: PersonaDaCompensare = { ...ROSSI, ha_fra: true, una_gestione: false, casella: 'Usa il credito dell\'Ordinaria per il Riscaldamento',
            proposte: { ...ROSSI.proposte, anche_fra_gestioni: { importi: { '1|2|1': 5000 }, dopo: { '1|3|1': 0, '1|2|1': 15000 }, campi: false,
                gruppi: [{ chiavi: ['1|2|1'], totale: 5000, campi: false, frase: 'x' }], testo: 'Prima € 60,00 all\'Appartamento 2 nell\'Ordinaria, poi € 30,00 al Riscaldamento.' } } };
        const { scelte } = monta([carta([entrambe])]);
        const box = persona(21).get('[data-testid="casella-fra-gestioni"] input');
        (box.element as HTMLInputElement).checked = true;
        await box.trigger('change');

        expect(badge(21)).toEqual(['Compensa', 'Fra gestioni']);
        expect((persona(21).get('[data-scelta="compensa"] input').element as HTMLInputElement).checked).toBe(true);
        expect(dopo(21).text()).toContain('Prima € 60,00 all\'Appartamento 2 nell\'Ordinaria, poi € 30,00 al Riscaldamento.');

        await persona(21).get('[data-scelta="unita"] input').trigger('change');
        expect(scelte.compensa).toEqual({});
        expect((persona(21).get('[data-testid="casella-fra-gestioni"] input').element as HTMLInputElement).checked).toBe(false);
    });

    test('il credito di una straordinaria finita: la frase sull\'art. 1135 accanto alla casella; e chi non compare, in fondo', () => {
        const conti: PersonaDaCompensare = { ...GIALLI, anagrafica_id: 24, nome: 'Elena Conti',
            frase_1135: 'Il credito viene dalla Facciata, finita. Usalo per un\'altra gestione solo se l\'assemblea non ne ha deciso un altro uso (art. 1135 n. 3 c.c.).' };
        monta([carta([conti], { non_compaiono: 'Non compaiono: Lucia Bianchi (Box 7 di proprietà, Interno 4 in affitto). Perché, in «Come funziona».' })]);

        expect(persona(24).get('[data-testid="frase-1135"]').text()).toContain('(art. 1135 n. 3 c.c.)');
        expect(w!.get('[data-testid="non-compaiono"]').text()).toBe('Non compaiono: Lucia Bianchi (Box 7 di proprietà, Interno 4 in affitto). Perché, in «Come funziona».');
    });
});

describe('la divisione del credito fra più debiti (decisione 1383 (2))', () => {
    test('con «Per unità» nessun campo; con «Compensa» le cifre in proporzione, con il totale', async () => {
        monta([carta([ROSSI_TRE])]);
        expect(w!.find('[data-testid="divisione-del-credito"]').exists()).toBe(false);

        await persona(21).get('[data-scelta="compensa"] input').trigger('change');
        const campi = persona(21).findAll('[data-testid="cifra-del-compenso"]');
        expect(campi.map((c) => (c.element as HTMLInputElement).value)).toEqual(['40,00', '20,00']);
        expect(persona(21).get('[data-riga="1|2|1"]').text()).toContain('Appartamento 2 · debito € 200,00 · nel 2027 € 160,00');
        const totale = persona(21).get('[data-testid="totale-della-divisione"]');
        expect(totale.text()).toBe('Totale € 60,00 su € 60,00in proporzione ai debiti');
    });

    test('le cifre cambiate: «come hai scritto tu», e si mandano in euro come si scrivono', async () => {
        const c = carta([ROSSI_TRE]);
        const { scelte } = monta([c]);
        await persona(21).get('[data-scelta="compensa"] input').trigger('change');
        const [appartamento, cantina] = persona(21).findAll('[data-testid="cifra-del-compenso"]');
        await appartamento.setValue('0,00');
        await cantina.setValue('60,00');

        expect(scelte.compensa[21]).toEqual({ scelta: 'compensa', importi: { '1|2|1': '0,00', '1|5|1': '60,00' } });
        expect(persona(21).get('[data-testid="totale-della-divisione"]').text()).toBe('Totale € 60,00 su € 60,00come hai scritto tu');
        expect(persona(21).get('[data-riga="1|5|1"]').text()).toContain('nel 2027 € 40,00');
        expect(haLaScelta(c, scelte)).toBe(true);
        expect(scelteDaMandare([c], scelte).compensa).toEqual([{ anagrafica_id: 21, scelta: 'compensa', importi: { '1|2|1': '0,00', '1|5|1': '60,00' } }]);
        // Le parole del server arrivano con la rilettura: intanto quelle di prima, più chiare.
        expect(dopo(21).attributes('aria-busy')).toBe('true');
    });

    test('le cifre che non tornano: il totale in rosso, la frase, e la carta ferma «Avanti»', async () => {
        const c = carta([ROSSI_TRE]);
        const { scelte } = monta([c]);
        await persona(21).get('[data-scelta="compensa"] input').trigger('change');
        const [appartamento] = persona(21).findAll('[data-testid="cifra-del-compenso"]');
        await appartamento.setValue('50,00');

        const totale = persona(21).get('[data-testid="totale-della-divisione"]');
        expect(totale.text()).toBe('Totale € 70,00 su € 60,00€ 10,00 di troppo');
        expect(totale.find('.text-rose-700').exists()).toBe(true);
        expect(persona(21).get('[data-riga="1|2|1"]').text()).not.toContain('nel 2027');
        expect(dopo(21).text()).toBe('Le cifre devono fare € 60,00, il credito del Box 3. Nessuna unità può prendere più del suo debito.');
        expect(haLaScelta(c, scelte)).toBe(false);
        expect(divisioneCheNonTorna([c], scelte)).toBe('La divisione del credito di Mario Rossi non torna');

        await appartamento.setValue('30,00');
        expect(persona(21).get('[data-testid="totale-della-divisione"]').text()).toBe('Totale € 50,00 su € 60,00mancano € 10,00');
    });

    test('una cifra più grande del suo debito non passa, anche se la somma torna', async () => {
        const c = carta([{ ...ROSSI_TRE, righe: ROSSI_TRE.righe.map((r) => (r.chiave === '1|5|1' ? { ...r, importo: 3000 } : r)) }]);
        const { scelte } = monta([c]);
        await persona(21).get('[data-scelta="compensa"] input').trigger('change');
        const [appartamento, cantina] = persona(21).findAll('[data-testid="cifra-del-compenso"]');
        await appartamento.setValue('20,00');
        await cantina.setValue('40,00');

        expect(persona(21).get('[data-testid="totale-della-divisione"]').text()).toBe('Totale € 60,00 su € 60,00più del debito');
        expect(haLaScelta(c, scelte)).toBe(false);
    });

    test('le cifre lette dal server (rifatte con «Rifai le scelte») tornano nei campi in euro', () => {
        const rifatta: PersonaDaCompensare = { ...ROSSI_TRE, scelta: 'compensa', importi: { '1|2|1': 0, '1|5|1': 6000 }, come_scritto: true,
            testo: 'Il credito del Box 3, € 60,00, paga € 60,00 la Cantina 5, come hai scritto tu. Nel 2027: Box 3 € 0,00, Appartamento 2 € 200,00, Cantina 5 € 40,00.' };
        const c = carta([rifatta]);
        const scelte = reactive(scelteIniziali({}, [c]));
        expect(scelte.compensa).toEqual({ 21: { scelta: 'compensa', importi: { '1|2|1': '0,00', '1|5|1': '60,00' } } });

        monta([c], scelte);
        expect(dopo(21).text()).toBe(rifatta.testo);
        expect(dopo(21).attributes('aria-busy')).toBe('false');
    });
});

describe('le cifre scritte e i gruppi senza campi', () => {
    test('la cifra copiata in un gruppo senza campi segue la proposta, anche quando la proposta cambia: come sul server', () => {
        // L'Ordinaria ha i campi (due debiti); il Riscaldamento no (uno solo). La pagina ha copiato € 20,00, poi il credito del Riscaldamento è sceso a € 5,00.
        const p: PersonaDaCompensare = { ...ROSSI, anagrafica_id: 24,
            proposte: { ...ROSSI.proposte, compensa: { ...ROSSI.proposte.compensa!, importi: { '1|2|1': 4000, '1|4|1': 2000, '2|6|2': 500 }, campi: true,
                gruppi: [{ chiavi: ['1|2|1', '1|4|1'], totale: 6000, campi: true, frase: 'x' }, { chiavi: ['2|6|2'], totale: 500, campi: false, frase: 'y' }] } } };
        const s = { compensa: { 24: { scelta: 'compensa', importi: { '1|2|1': '60,00', '1|4|1': '0,00', '2|6|2': '20,00' } } } } as unknown as Scelte;

        expect(cifreDelCompenso(p, s)).toEqual({ '1|2|1': 6000, '1|4|1': 0, '2|6|2': 500 });
        expect(scrittoAMano(p, s)).toBe(true);
    });
});
