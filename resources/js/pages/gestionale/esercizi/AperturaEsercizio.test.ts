// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La pagina «Apri il 2027» (decisioni 1087, 1090, 1091, 1094, 1145, 1147), montata con le props del contratto fra server e pagina
 * (`docs/riferimenti/beta2_1_13_lavori/tappa3_compito.md`, «Le props della pagina») e il caso della bozza: Via Roma 12 apre il 2027.
 *
 * - la grafica nuova: il titolo solo per chi legge lo schermo, niente briciole, «‹ Torna agli esercizi» (o «‹ Torna» al ritorno) e «Guida» nera;
 * - la strada dei cinque passi: un passo raggiunto si riapre, uno dopo no; «Avanti» spento con le date che fermano;
 * - i controlli con i badge, il collegamento e «Vedi le 3»; le date con l'avviso che non ferma e le date ferme di un esercizio che c'è già;
 *   le gestioni con la casella e il badge; il preventivo a due scelte; «Che cosa succede» con le cifre;
 * - la pagina non chiama il server fino a «Apri il 2027», che manda il corpo del contratto; un errore riapre il passo del suo campo.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { defineComponent, h, nextTick } from 'vue';

/**
 * Il modulo e il passo restano con «indietro» del browser (`useForm` con la chiave, `useRemember`): qui le due chiamate si registrano, e ogni prova parte
 * da zero (il ricordo di Inertia resterebbe da una prova all'altra).
 */
const ricordi = vi.hoisted(() => ({ chiavi: [] as string[] }));
vi.mock('@inertiajs/vue3', async (originale) => {
    const vero = await originale<typeof import('@inertiajs/vue3')>();
    const { ref } = await import('vue');

    return {
        ...vero,
        useRemember: (valore: unknown, chiave: string) => { ricordi.chiavi.push(`useRemember:${chiave}`); return ref(valore); },
        useForm: (chiave: unknown, dati?: unknown) => {
            if (typeof chiave === 'string') ricordi.chiavi.push(`useForm:${chiave}`);
            return (vero.useForm as any)(typeof chiave === 'string' ? dati : chiave);
        },
        Head: { template: '<span />' },
        Link: { props: ['href', 'prefetch'], template: '<a :href="href" :data-prefetch="prefetch === \'\' || prefetch ? \'si\' : \'no\'"><slot /></a>' },
        usePage: () => ({ url: '/admin/gestionale/12/esercizi/apertura', props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
    };
});
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string, v: Record<string, unknown> = {}) => `/admin/${p}`.replace(':condominio', String(v.condominio)) }),
}));

const Pagina = (await import('./AperturaEsercizio.vue')).default;

/** Il campo del giorno, ridotto a un campo di testo con il valore `aaaa-mm-gg`. */
const CampoGiorno = defineComponent({
    name: 'CampoGiorno',
    props: { modelValue: String, disabled: Boolean, id: String, dataTestid: String },
    emits: ['update:modelValue'],
    setup: (p, { emit }) => () => h('input', { 'data-testid': p.dataTestid, value: p.modelValue, disabled: p.disabled,
        onInput: (e: Event) => emit('update:modelValue', (e.target as HTMLInputElement).value) }),
});

const PROPS = {
    condominio: { id: 12, nome: 'Via Roma 12' },
    ritorno: null,
    uscente: { id: 5, nome: 'Esercizio 2026', data_inizio: '2026-01-01', data_fine: '2026-12-31' },
    esistente: null,
    controlli: [
        { chiave: 'in_corso', livello: 'a_posto', frase: 'Il 2026 è l\'esercizio in corso ed è finito il 31/12/2026', dettaglio: null, collegamento: null, righe: [], altre: 0 },
        { chiave: 'piani_in_bozza', livello: 'da_guardare', frase: '1 piano del 2026 in bozza, «Rate 2026 bis»: dopo l\'apertura non si approva e non si elimina', dettaglio: null,
            collegamento: { etichetta: 'Apri il piano', href: '/admin/gestionale/12/esercizi/5/piani-rate/9' }, righe: [], altre: 0 },
        { chiave: 'oltre_il_confine', livello: 'da_guardare', frase: '3 registrazioni datate nel 2027 e scritte nel 2026 (€ 640,00)',
            dettaglio: 'Si stornano e si rifanno: la data le porta nel 2027',
            collegamento: { etichetta: 'Elenco completo', href: '/admin/gestionale/12/esercizi/5/rendiconto/controlli' }, righe: [], altre: 0, motivo: null,
            gruppi: [
                { tipo: 'fattura', etichetta: 'Fattura', numero: 1, dal: '2027-01-05', al: '2027-01-05', importo: 20000, altre: 0,
                    righe: [{ descrizione: 'Fattura Fabbro Srl', data: '2027-01-05', importo: 20000, nota: null, href: '/c' }] },
                { tipo: 'incasso', etichetta: 'Incassi delle rate', numero: 7, dal: '2027-01-03', al: '2027-01-20', importo: 44000, altre: 5,
                    righe: [{ descrizione: 'Incasso Rossi', data: '2027-01-03', importo: 20000, nota: null, href: '/a' },
                        { descrizione: 'Incasso Verdi', data: '2027-01-04', importo: 24000, nota: 'di un altro esercizio', href: '/b' }] },
            ] },
        { chiave: 'passaggi_da_registrare', livello: 'per_sapere', frase: 'Se ci sono vendite o successioni del 2026 non ancora registrate, registrale prima che il rendiconto 2026 sia approvato',
            dettaglio: null, collegamento: { etichetta: 'Registra un passaggio', href: '/admin/gestionale/12/immobili' }, righe: [], altre: 0 },
        { chiave: 'buchi_titolarita', livello: 'da_guardare', frase: 'Interno 7: nessun proprietario dal 01/12/2026 al 15/01/2027', dettaglio: null,
            collegamento: { etichetta: 'Apri l\'unità', href: '/u' }, righe: [], altre: 0 },
    ],
    proposta: {
        nome: 'Esercizio 2027', data_inizio: '2027-01-01', data_fine: '2027-12-31',
        gestioni: [
            { id: 1, nome: 'Gestione ordinaria', tipo: 'ordinaria', sempre: true, spuntata: true, badge: 'Sempre', motivo: 'Sempre, dal 01/01/2027 al 31/12/2027' },
            { id: 2, nome: 'Rifacimento facciata', tipo: 'straordinaria', sempre: false, spuntata: true, badge: 'Continua', motivo: '3 rate su 6 scadono dopo il 31/12/2026' },
            { id: 3, nome: 'Sostituzione ascensore', tipo: 'straordinaria', sempre: false, spuntata: false, badge: 'Finita', motivo: 'L\'ultima rata è scaduta il 30/09/2026' },
        ],
        preventivo: { totale_cents: 1845000, voci: 24, prime: [
            { nome: 'Pulizie scale', importo_cents: 123000 }, { nome: 'Assicurazione del fabbricato', importo_cents: 210000 },
            { nome: 'Energia elettrica parti comuni', importo_cents: 164000 },
        ] },
    },
    conseguenze: { rate_non_pagate: { numero: 9, totale_cents: 234000 }, casse: [{ nome: 'Banca', saldo_cents: 1243055 }, { nome: 'Contanti', saldo_cents: 12000 }] },
};

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; ricordi.chiavi = []; });

function monta(altre: Record<string, unknown> = {}) {
    w = mount(Pagina, {
        props: { ...PROPS, ...altre } as never,
        global: {
            stubs: {
                GestionaleLayout: { template: '<div><slot /></div>' }, Alert: true, CampoGiorno,
                SuggerimentoDellaI: { props: ['testo', 'testid'], template: '<button type="button" :data-testid="testid" :aria-label="testo" />' },
                AperturaEsercizioGuide: { name: 'AperturaEsercizioGuide', props: ['open'], template: '<div data-testid="guida" :data-aperta="open ? \'si\' : \'no\'" />' },
            },
        },
    });

    return w;
}

const vm = () => w!.vm as any;
const avanti = () => w!.get('[data-azione="avanti"]');
const prima = () => w!.get('[data-azione="passo-prima"]');
const frase = () => w!.get('[data-testid="frase-del-passo"]').text();
const cerchi = () => w!.findAll('[data-testid="strada"] li');
async function vaiAlPasso(n: number) {
    for (let i = 0; i < n; i++) await avanti().trigger('click');
}

describe('la pagina «Apri il 2027»: in alto', () => {
    test('il titolo è solo per chi legge lo schermo, niente briciole; «‹ Torna agli esercizi», il condominio, «Guida» nera ultima', async () => {
        const p = monta();
        expect(p.get('h1').classes()).toContain('sr-only');
        expect(p.get('h1').text()).toBe('Apri il 2027');
        const torna = p.get('[data-azione="torna"]');
        expect(torna.text()).toBe('Torna agli esercizi');
        expect(torna.attributes('href')).toBe('/admin/gestionale/12/esercizi');
        expect(torna.attributes('data-prefetch')).toBe('si');
        expect(p.get('[data-testid="nome-condominio"]').text()).toBe('Via Roma 12');
        const guida = p.get('[data-azione="guida"]');
        expect(guida.classes()).toContain('bg-neutral-950');
        expect(guida.classes()).toContain('h-[30px]');
        await guida.trigger('click');
        expect(p.get('[data-testid="guida"]').attributes('data-aperta')).toBe('si');
    });

    test('il modulo e il passo si ricordano, per condominio', () => {
        monta();
        expect(ricordi.chiavi).toEqual(['useForm:apertura-esercizio-12', 'useRemember:apertura-esercizio-12-passo']);
    });

    test('con il ritorno, «‹ Torna» porta alla pagina di partenza', () => {
        const torna = monta({ ritorno: '/admin/gestionale/12/movimenti/incassi/create' }).get('[data-azione="torna"]');
        expect(torna.text()).toBe('Torna');
        expect(torna.attributes('href')).toBe('/admin/gestionale/12/movimenti/incassi/create');
    });
});

describe('la strada dei cinque passi', () => {
    test('cinque passi; all\'inizio si è sul primo, i passi dopo non si aprono, «Il passo prima» non si vede', async () => {
        const p = monta();
        expect(cerchi().map((c) => c.text().replace(/\s*\(.*\)\s*/, '').replace(/^\d/, ''))).toEqual(['Controlli', 'Le date', 'Le gestioni', 'Il preventivo', 'Conferma']);
        expect(cerchi()[0].attributes('data-stato')).toBe('adesso');
        expect(cerchi()[3].find('button').exists()).toBe(false);
        await cerchi()[3].find('div').trigger('click');
        expect(vm().strada.passo).toBe(0);
        expect(prima().attributes('style')).toContain('visibility: hidden');
        expect(p.get('[data-testid="strada-telefono"]').text()).toContain('Passo 1 di 5');
    });

    test('«Avanti» porta avanti; un passo fatto ha la spunta e si riapre dalla strada, con la linea verde fino all\'ultimo raggiunto', async () => {
        monta();
        await vaiAlPasso(3);
        expect(vm().strada.passo).toBe(3);
        expect(cerchi()[0].find('[data-testid="spunta"]').exists()).toBe(true);
        expect(cerchi()[3].attributes('data-stato')).toBe('adesso');
        expect(cerchi().map((c) => c.find('[data-testid="linea"]').exists() ? c.get('[data-testid="linea"]').attributes('data-verde') : '-')).toEqual(['-', 'si', 'si', 'si', 'no']);
        await cerchi()[1].get('button').trigger('click');
        expect(vm().strada.passo).toBe(1);
        // Riaperto un passo prima, quelli già raggiunti restano apribili.
        await cerchi()[3].get('button').trigger('click');
        expect(vm().strada.passo).toBe(3);
        await prima().trigger('click');
        expect(vm().strada.passo).toBe(2);
    });
});

/** I testi di un elemento, cella per cella, separati da uno spazio: `text()` li attacca. */
const parole = (el: Element): string => {
    const testi: string[] = [];
    const cammina = (n: Node) => { if (n.nodeType === 3) { const t = (n.textContent ?? '').trim(); if (t) testi.push(t); } n.childNodes.forEach(cammina); };
    cammina(el);
    return testi.join(' ');
};

describe('1 · Controlli', () => {
    test('le righe con il badge rounded-md del livello, la frase e il collegamento a destra', () => {
        const p = monta();
        const riga = (chiave: string) => p.get(`[data-controllo="${chiave}"]`);
        expect(riga('in_corso').get('[data-testid="badge-del-controllo"]').text()).toBe('A posto');
        expect(riga('in_corso').get('[data-testid="badge-del-controllo"]').classes()).toEqual(expect.arrayContaining(['rounded-md', 'bg-emerald-50']));
        expect(riga('piani_in_bozza').get('[data-testid="badge-del-controllo"]').classes()).toContain('bg-amber-50');
        expect(riga('passaggi_da_registrare').get('[data-testid="badge-del-controllo"]').text()).toBe('Per sapere');
        expect(riga('passaggi_da_registrare').get('[data-testid="badge-del-controllo"]').classes()).toContain('bg-muted');
        const collegamento = riga('piani_in_bozza').get('[data-testid="collegamento-del-controllo"]');
        expect(collegamento.text()).toBe('Apri il piano');
        expect(collegamento.attributes('href')).toBe('/admin/gestionale/12/esercizi/5/piani-rate/9?dall_apertura=1');
        expect(p.html()).not.toContain('rounded-full px');
        expect(frase()).toBe('3 da guardare, nessuno ferma l\'apertura');
    });

    test('1228 — il riquadro «Per tipo»: una riga per tipo con quante, il periodo e il totale; la freccia apre le prime righe e «e altre 5»; il totale in fondo', async () => {
        const p = monta();
        const riga = p.get('[data-controllo="oltre_il_confine"]');
        expect(riga.text()).toContain('Si stornano e si rifanno: la data le porta nel 2027');
        const tipi = riga.findAll('[data-testid="apri-il-tipo"]');
        expect(tipi.map((t) => parole(t.element))).toEqual(['1 Fattura 05/01/2027 € 200,00', '7 Incassi delle rate dal 03/01 al 20/01/2027 € 440,00']);
        expect(parole(riga.get('[data-testid="totale-per-tipo"]').element)).toBe('8 Totale € 640,00');
        expect(riga.find('[data-testid="righe-del-tipo"]').exists()).toBe(false);
        await tipi[1].trigger('click');
        expect(tipi[1].attributes('aria-expanded')).toBe('true');
        const aperto = riga.get('[data-gruppo="incasso"] [data-testid="righe-del-tipo"]');
        expect(aperto.findAll('a').map((a) => a.attributes('href'))).toEqual(['/a?dall_apertura=1', '/b?dall_apertura=1',
            '/admin/gestionale/12/esercizi/5/rendiconto/controlli?dall_apertura=1']);
        expect(aperto.text()).toContain('di un altro esercizio');
        expect(aperto.get('[data-testid="altre-del-tipo"]').text()).toBe('e altre 5 · vedile nell\'elenco');
        // Un collegamento solo a destra, «Elenco completo»: niente più «Vedi le N».
        expect(riga.findAll('[data-testid="collegamento-del-controllo"]').map((a) => a.text())).toEqual(['Elenco completo']);
        expect(riga.text()).not.toContain('Vedi le');
    });

    test('1228 — un tipo solo con tutte le righe: le righe subito, senza la riga del tipo; il perché detto una volta', () => {
        const gruppo = { tipo: 'incasso', etichetta: 'Incassi delle rate', numero: 2, dal: '2027-01-03', al: '2027-01-04', importo: 44000, altre: 0,
            righe: [{ descrizione: 'Incasso Rossi', data: '2027-01-03', importo: 20000, nota: null, href: '/a' }, { descrizione: 'Incasso Verdi', data: '2027-01-04', importo: 24000, nota: null, href: '/b' }] };
        const p = monta({ controlli: [{ ...PROPS.controlli[2], gruppi: [gruppo], motivo: 'il costo è maturato nel 2026' }] });
        const riga = p.get('[data-controllo="oltre_il_confine"]');
        expect(riga.findAll('[data-testid="apri-il-tipo"]')).toHaveLength(0);
        expect(riga.findAll('[data-testid="riga-per-tipo"]').map((r) => parole(r.element))).toEqual(['Incasso Rossi 03/01/2027 € 200,00', 'Incasso Verdi 04/01/2027 € 240,00']);
        expect(riga.get('[data-testid="motivo-del-controllo"]').text()).toBe('Il costo è maturato nel 2026');
    });

    test('le righe senza registrazioni, in colonna e subito: più unità senza proprietario, «e altre 3», niente collegamento dal server', () => {
        const righe = Array.from({ length: 8 }, (_, i) => ({ descrizione: `Interno ${i + 1}: nessun proprietario dal 01/12/2026 a oggi`, href: `/u${i}` }));
        const p = monta({ controlli: [{ chiave: 'buchi_titolarita', livello: 'da_guardare', frase: '11 unità hanno giorni senza proprietario fra il 01/12/2026 e oggi',
            dettaglio: null, collegamento: null, righe, altre: 3 }] });
        const controllo = p.get('[data-controllo="buchi_titolarita"]');
        expect(controllo.find('[data-testid="collegamento-del-controllo"]').exists()).toBe(false);
        expect(controllo.findAll('[data-testid="righe-del-controllo"] a')).toHaveLength(8);
        expect(controllo.get('[data-testid="righe-del-controllo"] a').attributes('href')).toBe('/u0?dall_apertura=1');
        expect(controllo.get('[data-testid="altre-righe"]').text()).toBe('e altre 3');
    });

    test('1229 (2) — le rate da emettere in colonna: rata con il piano, scadenza, importo', () => {
        const p = monta({ controlli: [{ chiave: 'da_emettere', livello: 'per_sapere', frase: '2 rate di 2 piani del 2026 da emettere', dettaglio: null,
            collegamento: { etichetta: 'Rate da emettere', href: '/admin/gestionale/12/esercizi/5/piani-rate' }, altre: 0,
            righe: [{ descrizione: 'Rata 1', nota: '«Piano rate 2026»', data: '2026-01-05', importo: 624001, href: '/p1' },
                { descrizione: 'Rata 2', nota: '«Riscaldamento»', data: '2026-02-05', importo: 623999, href: '/p2' }] }] });
        const righe = p.findAll('[data-controllo="da_emettere"] [data-testid="righe-del-controllo"] > div');
        expect(righe.map((r) => parole(r.element))).toEqual(['Rata 1 «Piano rate 2026» 05/01/2026 € 6.240,01', 'Rata 2 «Riscaldamento» 05/02/2026 € 6.239,99']);
        expect(p.get('[data-controllo="da_emettere"] [data-testid="collegamento-del-controllo"]').attributes('href')).toBe('/admin/gestionale/12/esercizi/5/piani-rate?dall_apertura=1');
    });

    test('un controllo senza collegamento e senza righe: solo la frase, nessun pulsante', () => {
        const p = monta({ controlli: [{ ...PROPS.controlli[0] }] });
        const controllo = p.get('[data-controllo="in_corso"]');
        expect(controllo.find('[data-testid="collegamento-del-controllo"]').exists()).toBe(false);
        expect(controllo.find('[data-testid="vedi-le-righe"]').exists()).toBe(false);
    });

    test('niente da guardare: la frase lo dice', () => {
        monta({ controlli: [PROPS.controlli[0]] });
        expect(frase()).toBe('Niente da guardare: nessun controllo ferma l\'apertura');
    });
});

describe('2 · Le date', () => {
    test('proposte e modificabili; dieci mesi accendono l\'avviso che non ferma, con la «i» dell\'esempio', async () => {
        const p = monta();
        await vaiAlPasso(1);
        expect(p.get('[data-testid="campo-nome"]').element).toHaveProperty('value', 'Esercizio 2027');
        expect(p.get('[data-testid="campo-dal"]').element).toHaveProperty('value', '2027-01-01');
        expect(p.text()).toContain('Proposte dal giorno dopo la fine del 2026, per dodici mesi. Le puoi cambiare.');
        expect(p.find('[data-testid="avviso-delle-date"]').exists()).toBe(false);
        expect(frase()).toBe('Esercizio 2027, dal 01/01/2027 al 31/12/2027');
        expect(p.get('[data-testid="i-delle-date"]').attributes('aria-label')).toContain('scrive 31/10/2027 in «Al»');

        await p.get('[data-testid="campo-al"]').setValue('2027-10-31');
        expect(p.get('[data-testid="avviso-delle-date"]').text()).toBe('Il 2027 dura 10 mesi invece di dodici: va bene se il condominio cambia periodo. Non ti ferma.');
        expect(avanti().attributes('disabled')).toBeUndefined();
    });

    test('la «i» delle date parte dalle date del modulo: in un anno a cavallo dice un periodo vero', async () => {
        const p = monta({
            uscente: { id: 5, nome: 'Esercizio 2025/2026', data_inizio: '2025-07-01', data_fine: '2026-06-30' },
            proposta: { ...PROPS.proposta, nome: 'Esercizio 2026/2027', data_inizio: '2026-07-01', data_fine: '2027-06-30' },
        });
        await vaiAlPasso(1);
        const esempio = () => p.get('[data-testid="i-delle-date"]').attributes('aria-label');
        expect(esempio()).toBe('Per esempio, un condominio che passa all\'anno dal 01/05 al 30/04 scrive 30/04/2027 in «Al»: il 2026/2027 dura dieci mesi '
            + 'e il prossimo comincia il 01/05/2027.');
        expect(esempio()).not.toContain('31/10/2027');

        // Cambiato il primo giorno, l'esempio lo segue.
        await p.get('[data-testid="campo-dal"]').setValue('2026-09-01');
        expect(esempio()).toContain('dal 01/07 al 30/06 scrive 30/06/2027 in «Al»');
    });

    test('controprova — nell\'anno solare l\'esempio resta quello di prima', async () => {
        const p = monta();
        await vaiAlPasso(1);
        expect(p.get('[data-testid="i-delle-date"]').attributes('aria-label')).toBe('Per esempio, un condominio che passa all\'anno dal 01/11 al 31/10 scrive '
            + '31/10/2027 in «Al»: il 2027 dura dieci mesi e il prossimo comincia il 01/11/2027.');
    });

    test('un inizio prima della fine del 2026 ferma «Avanti», e la barra dice perché', async () => {
        const p = monta();
        await vaiAlPasso(1);
        await p.get('[data-testid="campo-dal"]').setValue('2026-12-15');
        expect(avanti().attributes('disabled')).toBeDefined();
        expect(frase()).toContain('prima che finisca il 2026 (31/12/2026)');
        await avanti().trigger('click');
        expect(vm().strada.passo).toBe(1);
    });

    test('senza il nome «Avanti» è spento', async () => {
        const p = monta();
        await vaiAlPasso(1);
        await p.get('[data-testid="campo-nome"]').setValue('');
        expect(avanti().attributes('disabled')).toBeDefined();
        expect(frase()).toBe('Scrivi il nome del nuovo esercizio.');
    });

    test('con un esercizio che c\'è già, le date sono le sue e restano ferme, con il perché; il nome si cambia (il clic lo riscrive)', async () => {
        const esistente = { id: 8, nome: 'Esercizio 2027', data_inizio: '2027-01-01', data_fine: '2027-12-31' };
        const p = monta({ esistente, proposta: { ...PROPS.proposta, nome: 'Esercizio 2027' } });
        await vaiAlPasso(1);
        expect(p.get('[data-testid="campo-dal"]').attributes('disabled')).toBeDefined();
        expect(p.get('[data-testid="campo-al"]').attributes('disabled')).toBeDefined();
        expect(p.get('[data-testid="campo-nome"]').attributes('disabled')).toBeUndefined();
        expect((p.get('[data-testid="campo-nome"]').element as HTMLInputElement).value).toBe('Esercizio 2027');
        expect(p.get('[data-testid="date-ferme"]').text().replace(/\s+/g, ' ')).toBe('L\'«Esercizio 2027» c\'è già, dal 01/01/2027 al 31/12/2027: si apre '
            + 'quello, con le sue date. Dopo l\'apertura, se serve, le date si correggono dalla modifica dell\'esercizio.');
        expect(p.find('[data-testid="i-delle-date"]').exists()).toBe(false);
    });
});

describe('2 · Le date: il buco che dice il server (decisione 1150)', () => {
    test('con l\'esercizio che c\'è già dal 01/03/2027: l\'avviso ambra che non ferma, una volta sola', async () => {
        const esistente = { id: 8, nome: 'Esercizio 2027', data_inizio: '2027-03-01', data_fine: '2027-12-31' };
        const p = monta({ esistente, proposta: { ...PROPS.proposta, data_inizio: '2027-03-01', buco: { dal: '2027-01-01', al: '2027-02-28' } } });
        await vaiAlPasso(1);
        const buco = p.get('[data-testid="avviso-del-buco"]');
        expect(buco.text()).toBe('Dal 01/01/2027 al 28/02/2027 nessun esercizio: le registrazioni di quei giorni vanno nel 2027 al 01/03/2027. Le date si correggono dopo '
            + 'l\'apertura.');
        expect(buco.classes()).toContain('bg-amber-50');
        expect(p.text()).not.toContain('non c\'è un esercizio');
        expect(avanti().attributes('disabled')).toBeUndefined();
    });

    test('senza buco l\'avviso non c\'è', async () => {
        const p = monta({ proposta: { ...PROPS.proposta, buco: null } });
        await vaiAlPasso(1);
        expect(p.find('[data-testid="avviso-del-buco"]').exists()).toBe(false);
    });

    test('le prop di ogni pagina del gestionale (`esercizio`, `condomini`) si ricevono e non finiscono sugli elementi', () => {
        const p = monta({ esercizio: { id: 5, nome: 'Esercizio 2026' }, condomini: [{ id: 12, nome: 'Via Roma 12' }] });
        expect(Object.keys(p.vm.$attrs)).toEqual([]);
    });
});

describe('3 · Le gestioni', () => {
    test('1180: un\'altra ordinaria che continua è spuntata come una straordinaria, si toglie, e la barra non la dice «straordinaria»', async () => {
        const riscaldamento = { id: 9, nome: 'Riscaldamento', tipo: 'ordinaria', sempre: false, spuntata: true, badge: 'Continua', motivo: 'La gestione va fino al 30/09/2027' };
        const p = monta({ proposta: { ...PROPS.proposta, gestioni: [PROPS.proposta.gestioni[0], riscaldamento] } });
        await vaiAlPasso(2);

        const caselle = p.findAll('[data-testid="casella-della-gestione"]');
        expect(caselle.map((c) => (c.element as HTMLInputElement).checked)).toEqual([true, true]);
        expect(caselle[1].attributes('disabled')).toBeUndefined();
        expect(p.text()).toContain('La gestione va fino al 30/09/2027');
        expect(frase()).toBe('L\'ordinaria e 1 altra gestione');
        await caselle[1].setValue(false);
        expect(frase()).toBe('Solo l\'ordinaria');
    });

    test('l\'ordinaria sempre spuntata e ferma, la facciata spuntata, l\'ascensore no; il badge di ognuna', async () => {
        const p = monta();
        await vaiAlPasso(2);
        const caselle = p.findAll('[data-testid="casella-della-gestione"]');
        expect(caselle.map((c) => (c.element as HTMLInputElement).checked)).toEqual([true, true, false]);
        expect(caselle[0].attributes('disabled')).toBeDefined();
        expect(p.findAll('[data-testid="badge-della-gestione"]').map((b) => b.text())).toEqual(['Sempre', 'Continua', 'Finita']);
        expect(p.findAll('[data-testid="badge-della-gestione"]')[1].classes()).toContain('bg-emerald-50');
        expect(p.text()).toContain('3 rate su 6 scadono dopo il 31/12/2026');
        expect(frase()).toBe('L\'ordinaria e 1 straordinaria');

        await caselle[2].setValue(true);
        expect(vm().form.gestioni).toEqual([2, 3]);
        expect(frase()).toBe('L\'ordinaria e 2 straordinarie');
        await caselle[1].setValue(false);
        await caselle[2].setValue(false);
        expect(frase()).toBe('Solo l\'ordinaria');
    });

    test('la nota dice dove si aggancia dopo una gestione non spuntata (decisione 1161): le «Gestioni» del 2026, «Aggancia al 2027»', async () => {
        const p = monta();
        await vaiAlPasso(2);
        expect(p.get('[data-testid="nota-delle-gestioni"]').text()).toBe('Le gestioni non spuntate restano nel 2026 e restano attive. Per portarne una nel 2027 '
            + 'dopo il clic: «Gestioni» del 2026, e nel menu della sua riga «Aggancia al 2027».');
    });
});

describe('4 · Il preventivo', () => {
    test('le due scelte a scheda; con gli importi le prime voci a destra con le cifre, con «Parti vuoto» la nota delle straordinarie', async () => {
        const p = monta();
        await vaiAlPasso(3);
        expect(p.get('[data-scelta="importi"]').text()).toContain('€ 18.450,00 in 24 voci');
        // La facciata, in una risposta senza il suo preventivo, non entra nella tabella: resta l'ordinaria, con il totale e le prime tre voci.
        const tabella = () => p.get('[data-testid="preventivo-per-gestione"]');
        expect(tabella().text()).toContain('Pulizie scale€ 1.230,00');
        expect(tabella().text()).toContain('e altre 21 voci');
        expect(tabella().findAll('.tabular-nums').length).toBe(4);
        expect(frase()).toBe('Dagli importi del 2026, € 18.450,00');
        expect(p.get('[data-testid="i-del-preventivo"]').attributes('aria-label')).toContain('«Pulizie scale» dell\'ordinaria costa € 1.230,00 nel 2026');

        // Sotto le due scelte la nota grigia, con l'una e con l'altra (decisione 1148): il preventivo della pagina è quello della sola ordinaria (1147).
        const nota = 'Le ordinarie di tutto l\'anno ripartono da € 0,00; un riscaldamento che continua e le straordinarie tengono il loro preventivo. Le voci tecniche (sopravvenienze, ripianamento del deficit) ripartono da € 0,00.';
        expect(p.get('[data-testid="nota-del-preventivo"]').text().replace(/\s+/g, ' ')).toBe(nota);
        expect(p.get('[data-testid="nota-del-preventivo"]').classes()).toContain('text-muted-foreground');

        await p.get('[data-scelta="vuoto"] input').setValue(true);
        expect(vm().form.preventivo).toBe('vuoto');
        // Coda 985 (R3): con «Parti vuoto» la tabella resta, con le voci a € 0,00.
        expect(tabella().text()).toContain('Pulizie scale€ 0,00');
        expect(tabella().text()).not.toContain('€ 1.230,00');
        expect(p.get('[data-scelta="vuoto"]').text()).toContain('Le voci delle ordinarie di tutto l\'anno a € 0,00');
        expect(p.get('[data-testid="nota-del-preventivo"]').text().replace(/\s+/g, ' ')).toBe(nota);
        expect(p.text().split('un riscaldamento che continua e le straordinarie tengono il loro preventivo').length - 1).toBe(1);
        expect(frase()).toBe('Le voci delle ordinarie di tutto l\'anno a € 0,00');
    });
});

describe('4 · Il preventivo: nessuna voce, una voce', () => {
    test('senza voci con un importo la scheda dice «Nessuna voce con un importo», e la barra lo stesso', async () => {
        const p = monta({ proposta: { ...PROPS.proposta, preventivo: { totale_cents: 0, voci: 0, prime: [] } } });
        await vaiAlPasso(3);
        const importi = p.get('[data-scelta="importi"]').text();
        expect(importi).toContain('Nessuna voce con un importo');
        expect(importi).not.toContain('in 0 voci');
        expect(importi).not.toContain('€ 0,00');
        expect(p.find('[data-testid="preventivo-per-gestione"]').exists()).toBe(false);
        expect(frase()).toBe('Dagli importi del 2026: nessuna voce con un importo');
        expect(p.get('[data-testid="barra-telefono"]').text()).toContain('Dagli importi del 2026: nessuna voce con un importo');
    });

    test('con una voce sola il singolare: «in 1 voce»', async () => {
        const p = monta({ proposta: { ...PROPS.proposta, preventivo: { totale_cents: 123000, voci: 1, prime: [{ nome: 'Pulizie scale', importo_cents: 123000 }] } } });
        await vaiAlPasso(3);
        expect(p.get('[data-scelta="importi"]').text()).toContain('€ 1.230,00 in 1 voce');
        expect(p.get('[data-scelta="importi"]').text()).not.toContain('1 voci');
        expect(p.get('[data-testid="preventivo-per-gestione"]').text()).not.toContain('altr');
        expect(frase()).toBe('Dagli importi del 2026, € 1.230,00');
    });
});

/**
 * Le voci che nessun piano del 2026 chiede (decisioni 1159 (b) e 1160; righe K127 e K128 del laboratorio): la frase in cima al passo con il
 * totale, una riga per voce con le tre cifre (preventivo, chiesti, speso) e i ceduti con «Sposta spesa»; ambra con qualcosa da recuperare, grigia senza.
 * Nessun pulsante porta la cifra nel preventivo del 2027; il conguaglio si dice al futuro (1157).
 */
const NON_A_RATE = {
    voci: [
        { id: 7, nome: 'Pulizie', gestione: 'Gestione ordinaria', preventivo_cents: 123000, chiesto_cents: 103000, speso_cents: 123000, non_a_rate_cents: 20000,
            da_recuperare_cents: 20000, ceduti: [{ a: 'Riparazione tetto', importo_cents: 20000 }] },
        { id: 8, nome: 'Ascensore', gestione: 'Gestione ordinaria', preventivo_cents: 90000, chiesto_cents: 0, speso_cents: 0, non_a_rate_cents: 90000,
            da_recuperare_cents: 0, ceduti: [] },
    ],
    non_a_rate_cents: 110000, da_recuperare_cents: 20000, piani: { etichetta: 'Apri i piani', href: '/admin/gestionale/12/esercizi/5/piani-rate' },
};
const conNonARate = (nonARate: unknown) => ({ proposta: { ...PROPS.proposta, preventivo: { ...PROPS.proposta.preventivo, non_a_rate: nonARate } } });

describe('4 · Il preventivo: le voci che nessun piano chiede (1159, 1160)', () => {
    test('la frase in cima con il totale, il conguaglio al futuro, il suggerimento del piano sul 2026 e il collegamento ai piani', async () => {
        const p = monta(conNonARate(NON_A_RATE));
        await vaiAlPasso(3);
        const blocco = p.get('[data-testid="non-a-rate"]');
        const testo = p.get('[data-testid="frase-non-a-rate"]').text().replace(/\s+/g, ' ');

        expect(testo).toContain('€ 1.100,00 del preventivo del 2026 non sono a rate: nessun piano del 2026 li chiede.');
        expect(testo).toContain('Dopo l\'apertura non si mettono più a rate: li recupererà il conguaglio, quando si approverà il rendiconto del 2026.');
        expect(testo).toContain('Per chiederli subito a chi è condòmino nel 2026, mettili a rate prima di aprire.');
        expect(p.get('[data-testid="collegamento-non-a-rate"]').attributes('href')).toBe('/admin/gestionale/12/esercizi/5/piani-rate?dall_apertura=1');
        expect(p.get('[data-testid="collegamento-non-a-rate"]').text()).toBe('Apri i piani');
        // La frase sta in cima al passo, prima delle due scelte.
        expect(p.get('[data-testid="passo-preventivo"]').html().indexOf('data-testid="non-a-rate"')).toBeLessThan(p.get('[data-testid="passo-preventivo"]').html().indexOf('data-scelta="importi"'));
        // Decisione 1200 (4): la cifra e gli anni, al posto di «Non entrano nel preventivo del 2027», che si leggeva contro la riga della voce nella tabella.
        expect(p.get('[data-testid="non-si-aggiungono"]').text()).toBe('I € 1.100,00 del 2026 non si aggiungono al 2027: li recupera il conguaglio del 2026.');
        expect(blocco.text()).not.toContain('Non entrano nel preventivo');
        // Nessun pulsante porta la cifra nel preventivo del 2027.
        expect(blocco.findAll('button').length).toBe(0);
        expect(blocco.findAll('input').length).toBe(0);
    });

    test('la (v) — partendo da un 2026 bloccato il riquadro non c\'è: non si mette più niente a rate e il conguaglio non si fa più', async () => {
        const p = monta({ ...conNonARate(NON_A_RATE), uscente: { ...PROPS.uscente, stato: 'bloccato' } });
        await vaiAlPasso(3);
        expect(p.find('[data-testid="non-a-rate"]').exists()).toBe(false);
        expect(p.find('[data-scelta="importi"]').exists()).toBe(true);
    });

    test('Pulizie ambra con le tre cifre, i ceduti e € 200,00 da recuperare; Ascensore grigia, per ora niente da recuperare', async () => {
        const p = monta(conNonARate(NON_A_RATE));
        await vaiAlPasso(3);
        const [pulizie, ascensore] = p.findAll('[data-testid="voce-non-a-rate"]');
        const testo = (r: typeof pulizie) => r.text().replace(/\s+/g, ' ');

        expect(pulizie.attributes('data-colore')).toBe('ambra');
        expect(pulizie.classes()).toContain('bg-amber-50');
        expect(pulizie.classes()).toContain('dark:bg-amber-950/40');
        expect(testo(pulizie)).toContain('Pulizie: € 200,00 non a rate');
        expect(testo(pulizie)).toContain('Preventivo € 1.230,00 · chiesti dai piani € 1.030,00 · speso € 1.230,00');
        expect(testo(pulizie)).toContain('€ 200,00 ceduti a «Riparazione tetto» con «Sposta spesa»');
        expect(testo(pulizie)).toContain('€ 200,00 da recuperare: lo chiederà il conguaglio a chi era condòmino nel 2026');

        expect(ascensore.attributes('data-colore')).toBe('grigia');
        expect(ascensore.classes()).toContain('bg-muted/50');
        expect(testo(ascensore)).toContain('Ascensore: € 900,00 non a rate');
        expect(testo(ascensore)).toContain('Preventivo € 900,00 · chiesti dai piani € 0,00 · speso € 0,00');
        expect(testo(ascensore)).not.toContain('ceduti');
        expect(testo(ascensore)).toContain('Per ora niente da recuperare: una fattura del 2026 che arriva dopo la conterà il conguaglio.');
    });

    test('una voce sola, in un piano solo: «Apri il piano»; con «Parti vuoto» la voce resta', async () => {
        const p = monta(conNonARate({ ...NON_A_RATE, voci: [NON_A_RATE.voci[1]], non_a_rate_cents: 90000, da_recuperare_cents: 0,
            piani: { etichetta: 'Apri il piano', href: '/admin/gestionale/12/esercizi/5/piani-rate/9' } }));
        await vaiAlPasso(3);

        expect(p.get('[data-testid="frase-non-a-rate"]').text().replace(/\s+/g, ' ')).toContain('€ 900,00 del preventivo del 2026 non sono a rate: nessun piano del 2026 li chiede.');
        expect(p.get('[data-testid="collegamento-non-a-rate"]').text()).toBe('Apri il piano');
        await p.get('[data-scelta="vuoto"] input').setValue(true);
        expect(p.findAll('[data-testid="voce-non-a-rate"]').length).toBe(1);
    });

    test('senza voci, o senza il campo (una risposta di prima), niente blocco', async () => {
        const p = monta(conNonARate({ voci: [], non_a_rate_cents: 0, da_recuperare_cents: 0, piani: null }));
        await vaiAlPasso(3);
        expect(p.find('[data-testid="non-a-rate"]').exists()).toBe(false);
        w!.unmount();
        const q = monta();
        await vaiAlPasso(3);
        expect(q.find('[data-testid="non-a-rate"]').exists()).toBe(false);
    });
});

describe('senza gestione ordinaria (decisione 1149): le frasi non dicono che c\'è', () => {
    const FACCIATA = PROPS.proposta.gestioni[1];
    const ASCENSORE = PROPS.proposta.gestioni[2];
    const senzaOrdinaria = () => monta({
        controlli: [PROPS.controlli[0], { chiave: 'senza_ordinaria', livello: 'da_guardare', frase: 'Il condominio non ha una gestione ordinaria: il 2027 si apre senza preventivo', dettaglio: null, collegamento: null, righe: [] }],
        proposta: { ...PROPS.proposta, gestioni: [FACCIATA, ASCENSORE], preventivo: { totale_cents: 0, voci: 0, prime: [] } },
    });

    test('solo una straordinaria: il passo 3 la nomina, il passo 4 dice che non c\'è un preventivo, la conferma non dice «l\'ordinaria»', async () => {
        const p = senzaOrdinaria();
        await vaiAlPasso(2);
        expect(frase()).toBe('Solo «Rifacimento facciata»');
        await vaiAlPasso(1);
        expect(p.find('[data-scelta="importi"]').exists()).toBe(false);
        expect(p.find('[data-scelta="vuoto"]').exists()).toBe(false);
        expect(p.get('[data-testid="senza-preventivo"]').text()).toBe('Il condominio non ha una gestione ordinaria: il 2027 si apre senza preventivo. Le straordinarie tengono il loro.');
        expect(p.find('[data-testid="nota-del-preventivo"]').exists()).toBe(false);
        expect(frase()).toBe('Nessun preventivo da cui partire');
        await vaiAlPasso(1);
        const t = p.get('[data-testid="che-cosa-succede"]').text().replace(/\s+/g, ' ');
        expect(t).toContain('Il 2027 è In corso dal 01/01/2027 al 31/12/2027, con «Rifacimento facciata»');
        expect(t).not.toContain('ordinaria');
    });

    test('due straordinarie, poi nessuna gestione', async () => {
        const p = senzaOrdinaria();
        await vaiAlPasso(2);
        const caselle = p.findAll('[data-testid="casella-della-gestione"]');
        expect(caselle).toHaveLength(2);
        await caselle[1].setValue(true);
        expect(frase()).toBe('Solo «Rifacimento facciata» e «Sostituzione ascensore»');
        await caselle[0].setValue(false);
        await caselle[1].setValue(false);
        expect(frase()).toBe('Nessuna gestione');
        await vaiAlPasso(2);
        expect(p.get('[data-testid="che-cosa-succede"]').text().replace(/\s+/g, ' ')).toContain('Il 2027 è In corso dal 01/01/2027 al 31/12/2027, senza gestioni');
    });

    test('controprova — con l\'ordinaria le frasi restano quelle di prima', async () => {
        const p = monta();
        await vaiAlPasso(2);
        expect(frase()).toBe('L\'ordinaria e 1 straordinaria');
        await vaiAlPasso(1);
        expect(p.find('[data-testid="senza-preventivo"]').exists()).toBe(false);
        expect(p.find('[data-scelta="importi"]').exists()).toBe(true);
    });
});

describe('5 · Conferma, e il clic', () => {
    test('«Che cosa succede» con le cifre della pagina, e «Apri il 2027» con la spunta', async () => {
        const p = monta();
        await vaiAlPasso(4);
        const t = p.get('[data-testid="che-cosa-succede"]').text().replace(/\s+/g, ' ');
        expect(t).toContain('Il 2026 diventa Terminato: riceve ancora ciò che è datato fino al 31/12/2026, fino alla chiusura dell\'esercizio');
        expect(t).toContain('Il 2027 è In corso dal 01/01/2027 al 31/12/2027, con l\'ordinaria e «Rifacimento facciata»');
        // Più rate, al plurale come la riga degli anni prima (prova a video, 08/12).
        expect(t).toContain('Le 9 rate del 2026 non pagate (€ 2.340,00) restano incassabili sui loro piani');
        expect(t).not.toContain('sul loro piano');
        expect(t).toContain('Le casse ripartono dal saldo al 31/12/2026: Banca € 12.430,55, Contanti € 120,00');
        // Ciò che farà l'approvazione si dice al futuro (decisione 1157).
        expect(t).toContain('Nessuna scrittura nel giornale: quelle di chiusura arriveranno con l\'approvazione del 2026');
        expect(avanti().text()).toBe('Apri il 2027');
        expect(avanti().find('svg').exists()).toBe(true);
        expect(frase()).toBe('Pronto per aprire il 2027');
    });

    test('nessuna rata da incassare: la riga è grigia', async () => {
        const p = monta({ conseguenze: { rate_non_pagate: { numero: 0, totale_cents: 0 }, casse: [] } });
        await vaiAlPasso(4);
        expect(p.get('[data-testid="rate-non-pagate"]').text()).toBe('Nessuna rata del 2026 da incassare');
        expect(p.get('[data-testid="rate-non-pagate"]').classes()).toContain('text-muted-foreground');
        expect(p.find('[data-testid="casse"]').exists()).toBe(false);
    });

    test('la pagina non chiama il server fino a «Apri il 2027», che manda il corpo del contratto alla rotta dell\'apertura', async () => {
        monta({ ritorno: '/admin/gestionale/12/movimenti/incassi/create' });
        const post = vi.fn();
        vm().form.post = post;
        await vaiAlPasso(3);
        await w!.get('[data-scelta="vuoto"] input').setValue(true);
        expect(post).not.toHaveBeenCalled();
        await avanti().trigger('click');
        expect(post).not.toHaveBeenCalled();
        await avanti().trigger('click');
        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/admin/gestionale/12/esercizi/apertura');
        expect(vm().form.data()).toEqual({
            nome: 'Esercizio 2027', data_inizio: '2027-01-01', data_fine: '2027-12-31', gestioni: [2], piani: [], preventivo: 'vuoto',
            ritorno: '/admin/gestionale/12/movimenti/incassi/create',
        });
    });

    test('un errore riapre il passo del suo campo; quello senza campo resta nella conferma', async () => {
        monta();
        let opzioni: any = null;
        vm().form.post = (_u: string, o: unknown) => { opzioni = o; };
        await vaiAlPasso(4);
        await avanti().trigger('click');
        opzioni.onError({ data_fine: 'Si sovrappone all\'«Esercizio 2028».' });
        await nextTick();
        expect(vm().strada.passo).toBe(1);

        await vaiAlPasso(3);
        await avanti().trigger('click');
        vm().form.setError({ apertura: 'Il 2027 è già aperto.' });
        opzioni.onError({ apertura: 'Il 2027 è già aperto.' });
        await flushPromises();
        expect(vm().strada.passo).toBe(4);
        expect(w!.get('[data-testid="errore-apertura"]').text()).toBe('Il 2027 è già aperto.');
    });
});

/**
 * Coda 985 (1.13.0-beta.2): il wizard dice il periodo di ogni gestione nel nuovo (R1), il preventivo di tutte le gestioni portate, con l'una e con
 * l'altra scelta (R3), la scelta e i periodi nella conferma (R4) e le rate degli anni prima non pagate (R7). Il caso: Via Roma 12 apre il 2027 con
 * l'ordinaria (€ 18.450,00), il riscaldamento dal 01/10/2026 al 30/09/2027 (€ 7.000,00), la «Palazzina A», ordinaria senza date (€ 3.200,00), e la
 * facciata dal 01/03/2026 al 28/02/2028 (€ 48.000,00); l'ascensore è finito il 30/09/2026.
 */
const G985 = {
    ordinaria: { ...PROPS.proposta.gestioni[0], dal: '2026-01-01', al: '2026-12-31', preventivo: PROPS.proposta.preventivo },
    riscaldamento: { id: 9, nome: 'Riscaldamento', tipo: 'ordinaria', sempre: false, spuntata: true, badge: 'Continua', motivo: 'La gestione va fino al 30/09/2027',
        dal: '2026-10-01', al: '2027-09-30', preventivo: { totale_cents: 700000, voci: 1, prime: [{ nome: 'Gasolio', importo_cents: 700000 }] } },
    palazzina: { id: 10, nome: 'Palazzina A', tipo: 'ordinaria', sempre: false, spuntata: true, badge: 'Continua', motivo: 'La gestione non ha una data di fine',
        dal: null, al: null, preventivo: { totale_cents: 320000, voci: 2, prime: [{ nome: 'Luce scale A', importo_cents: 200000 }, { nome: 'Pulizie A', importo_cents: 120000 }] } },
    facciata: { ...PROPS.proposta.gestioni[1], dal: '2026-03-01', al: '2028-02-28',
        preventivo: { totale_cents: 4800000, voci: 1, prime: [{ nome: 'Lavori', importo_cents: 4800000 }] } },
    ascensore: { ...PROPS.proposta.gestioni[2], dal: '2025-10-01', al: '2026-09-30', preventivo: { totale_cents: 0, voci: 0, prime: [] } },
};
const monta985 = (altre: Record<string, unknown> = {}) => monta({
    proposta: { ...PROPS.proposta, gestioni: [G985.ordinaria, G985.riscaldamento, G985.palazzina, G985.facciata, G985.ascensore] },
    ...altre,
});
const testi = (sel: string) => w!.findAll(`[data-testid="${sel}"]`).map((e) => e.text().replace(/\s+/g, ' '));

describe('Coda 985: i periodi, il preventivo di tutte le gestioni, la conferma e le rate di prima', () => {
    test('R1 — il passo 3 dice il periodo nel 2027 di ogni gestione spuntata; l\'ordinaria segue le date del passo 2', async () => {
        const p = monta985();
        await vaiAlPasso(2);
        expect(testi('periodo-nel-nuovo')).toEqual([
            'Nel 2027: dal 01/01/2027 al 30/09/2027', 'Nel 2027: dal 01/01/2027 al 31/12/2027', 'Nel 2027: dal 01/01/2027 al 31/12/2027',
        ]);
        // L'ascensore, finito prima, se lo spunti non ha giorni nel 2027.
        await p.findAll('[data-testid="casella-della-gestione"]')[4].setValue(true);
        expect(testi('periodo-nel-nuovo')[3]).toBe('Nel 2027: nessun giorno in comune, resta senza un periodo');

        // Un esercizio di dieci mesi: l'ordinaria dice le date nuove, il riscaldamento resta al 30/09, la facciata si ferma al 31/10.
        await prima().trigger('click');
        await p.get('[data-testid="campo-al"]').setValue('2027-10-31');
        await avanti().trigger('click');
        expect(testi('motivo-della-gestione')[0]).toBe('Sempre, dal 01/01/2027 al 31/10/2027');
        expect(testi('periodo-nel-nuovo').slice(0, 3)).toEqual([
            'Nel 2027: dal 01/01/2027 al 30/09/2027', 'Nel 2027: dal 01/01/2027 al 31/10/2027', 'Nel 2027: dal 01/01/2027 al 31/10/2027',
        ]);
    });

    test('R1 — un\'ordinaria già finita, se la spunti, il clic la tratta come tutto l\'anno: il passo 3, il totale e la conferma lo dicono', async () => {
        const acqua = { id: 11, nome: 'Acqua', tipo: 'ordinaria', sempre: false, spuntata: false, badge: 'Finita', motivo: 'È finita il 30/09/2026',
            dal: '2026-01-01', al: '2026-09-30', preventivo: { totale_cents: 80000, voci: 1, prime: [{ nome: 'Acqua', importo_cents: 80000 }] } };
        const q = monta({ proposta: { ...PROPS.proposta, gestioni: [G985.ordinaria, acqua] } });
        await vaiAlPasso(2);
        await q.findAll('[data-testid="casella-della-gestione"]')[1].setValue(true);
        expect(testi('periodo-nel-nuovo')).toEqual(['Nel 2027: nessun giorno in comune; senza un periodo vale tutto l\'anno, dal 01/01/2027 al 31/12/2027']);
        await vaiAlPasso(1);
        expect(q.get('[data-scelta="importi"]').text()).toContain('€ 19.250,00 in 25 voci');
        await vaiAlPasso(1);
        expect(testi('periodi-della-conferma')[0]).toContain('«Acqua» senza un periodo, cioè tutto l\'anno');
    });

    test('R3 — il passo 4 mostra il preventivo di ogni gestione portata; «Parti dagli importi» conta tutte le ordinarie di tutto l\'anno', async () => {
        const p = monta985();
        await vaiAlPasso(3);
        expect(p.get('[data-scelta="importi"]').text()).toContain('€ 21.650,00 in 26 voci');
        expect(frase()).toBe('Dagli importi del 2026, € 21.650,00');
        expect(p.findAll('[data-gestione-preventivo]').map((e) => e.attributes('data-gestione-preventivo'))).toEqual(['1', '10', '9', '2']);
        expect(testi('totale-della-gestione')).toEqual(['€ 18.450,00', '€ 3.200,00', '€ 7.000,00', '€ 48.000,00']);
        expect(testi('sotto-della-gestione')).toEqual([
            'Tutto l\'anno: parte dagli importi del 2026', 'Tutto l\'anno: parte dagli importi del 2026',
            'Tiene il suo preventivo, di tutta la gestione; nel 2027 dal 01/01/2027 al 30/09/2027', 'Tiene il suo preventivo, di tutta la gestione; nel 2027 dal 01/01/2027 al 31/12/2027',
        ]);
        expect(p.get('[data-testid="preventivo-per-gestione"]').text()).toContain('Gasolio€ 7.000,00');

        // «Parti vuoto»: la tabella resta; le ordinarie di tutto l'anno a € 0,00, il riscaldamento e la facciata con il loro.
        await p.get('[data-scelta="vuoto"] input').setValue(true);
        expect(testi('totale-della-gestione')).toEqual(['€ 0,00', '€ 0,00', '€ 7.000,00', '€ 48.000,00']);
        expect(testi('sotto-della-gestione').slice(0, 2)).toEqual(['Tutto l\'anno: parte da € 0,00', 'Tutto l\'anno: parte da € 0,00']);
        expect(p.get('[data-testid="preventivo-per-gestione"]').text()).toContain('Luce scale A€ 0,00');
        expect(p.get('[data-testid="preventivo-per-gestione"]').text()).toContain('Lavori€ 48.000,00');

        // Tolta la Palazzina, il totale torna quello della sola ordinaria.
        await prima().trigger('click');
        await p.findAll('[data-testid="casella-della-gestione"]')[2].setValue(false);
        await avanti().trigger('click');
        expect(p.get('[data-scelta="importi"]').text()).toContain('€ 18.450,00 in 24 voci');
    });

    test('R4 — la conferma dice i periodi delle gestioni e la scelta del preventivo', async () => {
        const p = monta985();
        await vaiAlPasso(4);
        expect(testi('periodi-della-conferma')).toEqual(['Le gestioni nel 2027: l\'ordinaria dal 01/01/2027 al 31/12/2027, «Riscaldamento» dal 01/01/2027 al '
            + '30/09/2027, «Palazzina A» dal 01/01/2027 al 31/12/2027 e «Rifacimento facciata» dal 01/01/2027 al 31/12/2027']);
        expect(testi('preventivo-della-conferma')).toEqual(['Il preventivo del 2027 parte dagli importi del 2026: € 21.650,00 per le ordinarie di tutto '
            + 'l\'anno; «Riscaldamento» e «Rifacimento facciata» tengono il loro']);

        await prima().trigger('click');
        await p.get('[data-scelta="vuoto"] input').setValue(true);
        await avanti().trigger('click');
        expect(testi('preventivo-della-conferma')).toEqual(['Il preventivo del 2027 parte vuoto: le voci delle ordinarie di tutto l\'anno a € 0,00; '
            + '«Riscaldamento» e «Rifacimento facciata» tengono il loro']);
    });

    test('R4 — controprova: con la sola ordinaria niente riga dei periodi, e la scelta senza «tengono»', async () => {
        monta();
        vm().form.gestioni = [];
        await vaiAlPasso(4);
        expect(w!.find('[data-testid="periodi-della-conferma"]').exists()).toBe(false);
        expect(testi('preventivo-della-conferma')).toEqual(['Il preventivo del 2027 parte dagli importi del 2026: € 18.450,00 per le ordinarie di tutto l\'anno']);
    });

    test('R4 — senza voci con un importo la conferma non dice «€ 0,00»', async () => {
        monta({ proposta: { ...PROPS.proposta, preventivo: { totale_cents: 0, voci: 0, prime: [] } } });
        vm().form.gestioni = [];
        await vaiAlPasso(4);
        expect(testi('preventivo-della-conferma')).toEqual(['Il preventivo del 2027 parte dagli importi del 2026: nessuna voce con un importo']);
    });

    test('R7 — le rate degli anni prima non pagate si dicono, anche quando il 2026 non ne ha', async () => {
        monta985({ conseguenze: { rate_non_pagate: { numero: 0, totale_cents: 0 }, casse: [],
            rate_prima: [{ esercizio: 'del 2024', numero: 1, totale_cents: 15000 }, { esercizio: 'del 2025', numero: 31, totale_cents: 1037000 }] } });
        await vaiAlPasso(4);
        expect(w!.get('[data-testid="rate-non-pagate"]').text()).toBe('Nessuna rata del 2026 da incassare');
        expect(testi('rate-prima')).toEqual([
            'La rata del 2024 non pagata (€ 150,00) resta incassabile sul suo piano',
            'Le 31 rate del 2025 non pagate (€ 10.370,00) restano incassabili sui loro piani',
        ]);
    });
});

describe('al telefono', () => {
    test('la barra fissa in basso con i pulsanti di 34 px, e niente «Il passo prima» sul primo passo', async () => {
        const p = monta();
        const barra = p.get('[data-testid="barra-telefono"]');
        expect(barra.classes()).toContain('sm:hidden');
        expect(p.find('[data-azione="passo-prima-telefono"]').exists()).toBe(false);
        expect(p.get('[data-azione="avanti-telefono"]').classes()).toContain('h-[34px]');
        await p.get('[data-azione="avanti-telefono"]').trigger('click');
        expect(p.get('[data-azione="passo-prima-telefono"]').classes()).toContain('h-[34px]');
    });

    test('la barra sotto «Passo N di 5» si riempie per il passo in cui sei: un quinto al passo 1, piena al 5', async () => {
        const p = monta();
        const barra = () => p.get('[data-testid="strada-telefono"] [role="progressbar"]');
        const pieno = () => (barra().get('[data-testid="riempimento"]').element as HTMLElement).style.width;
        expect(pieno()).toBe('20%');
        expect(barra().attributes('aria-valuenow')).toBe('1');
        expect(barra().attributes('aria-valuemax')).toBe('5');
        expect(barra().attributes('aria-label')).toBe('Passo 1 di 5');
        await vaiAlPasso(2);
        expect(pieno()).toBe('60%');
        expect(barra().attributes('aria-label')).toBe('Passo 3 di 5');
        await vaiAlPasso(2);
        expect(pieno()).toBe('100%');
        expect(barra().attributes('aria-valuenow')).toBe('5');
        // Tornando indietro la barra segue il passo, come la scritta sopra.
        await prima().trigger('click');
        expect(pieno()).toBe('80%');
        expect(p.get('[data-testid="strada-telefono"]').text()).toContain('Passo 4 di 5');
    });
});

describe('la larghezza: come le altre pagine', () => {
    test('il contenitore non si stringe al centro; la riga in alto, la strada e la barra in fondo prendono tutta la scheda', () => {
        const p = monta();
        const contenitore = p.get('[data-testid="pagina-apertura"]');
        expect(contenitore.classes()).not.toContain('max-w-3xl');
        expect(contenitore.classes()).not.toContain('mx-auto');
        expect(contenitore.classes()).toEqual(expect.arrayContaining(['px-4', 'sm:px-6', 'sm:pt-8', 'sm:space-y-4']));
        for (const sel of ['[data-testid="riga-in-alto"]', '[data-testid="strada"]', '[data-testid="barra"]', '[data-testid="passo-controlli"]']) {
            expect(p.get(sel).classes().some((c) => c.startsWith('max-w'))).toBe(false);
        }
    });

    test('i campi delle date, le due schede del preventivo e le note grigie restano a una misura leggibile, allineati a sinistra', async () => {
        const p = monta();
        expect(p.get('[data-testid="sotto-del-passo"]').classes()).toContain('max-w-3xl');
        await vaiAlPasso(1);
        expect(p.get('[data-testid="passo-date"]').classes()).toContain('max-w-3xl');
        expect(p.get('[data-testid="passo-date"]').classes()).not.toContain('mx-auto');
        await vaiAlPasso(1);
        expect(p.get('[data-testid="nota-delle-gestioni"]').classes()).toContain('max-w-3xl');
        await vaiAlPasso(1);
        expect(p.get('[data-testid="passo-preventivo"]').classes()).toContain('max-w-3xl');
        expect(p.get('[data-testid="passo-preventivo"]').classes()).not.toContain('mx-auto');
    });
});

describe('Coda 990: il wizard aperto dalla fila di «Apri gli esercizi»', () => {
    const FILA = '/admin/apri-gli-esercizi';

    test('in alto «‹ Torna alla fila», alla fila, e accanto al condominio gli aperti oggi come nella fila: «aperti oggi: 1 di 6» (decisione 1200)', () => {
        const p = monta({ ritorno: FILA, fila: { aperti: 1, totale: 6, prossimo: 'Via Bianchi 4' } });
        const torna = p.get('[data-azione="torna"]');
        expect(torna.text()).toBe('Torna alla fila');
        expect(torna.attributes('href')).toBe(FILA);
        expect(p.get('[data-testid="nome-condominio"]').text()).toBe('Via Roma 12 · aperti oggi: 1 di 6');
        // Verso la fila niente precaricamento: la fila rilegge i controlli di ogni condominio da aprire.
        expect(torna.attributes('data-prefetch')).toBe('no');
    });

    test('nella conferma, dove si torna dopo il clic: il prossimo, o che non resta nessuno', async () => {
        const p = monta({ ritorno: FILA, fila: { aperti: 1, totale: 6, prossimo: 'Via Bianchi 4' } });
        await vaiAlPasso(4);
        expect(p.get('[data-testid="dopo-nella-fila"]').text()).toBe('Dopo il clic torni alla fila: il prossimo è Via Bianchi 4.');
        w!.unmount();
        const ultimo = monta({ ritorno: FILA, fila: { aperti: 5, totale: 6, prossimo: null } });
        await vaiAlPasso(4);
        expect(ultimo.get('[data-testid="dopo-nella-fila"]').text()).toBe('Dopo il clic torni alla fila, dove non resta nessuno da aprire.');
        expect(ultimo.get('[data-testid="nome-condominio"]').text()).toBe('Via Roma 12 · aperti oggi: 5 di 6');
    });

    test('un anno di prima aperto in ritardo, già finito oggi: la conferma dice che il condominio resta da aprire', async () => {
        const p = monta({ ritorno: FILA, fila: { aperti: 0, totale: 2, prossimo: 'Via Bianchi 4', oggi: '2028-01-10' } });
        await vaiAlPasso(4);
        expect(p.get('[data-testid="dopo-nella-fila"]').text()).toBe('Dopo il clic torni alla fila: il 2027 è già finito, e Via Roma 12 resta da aprire.');
        w!.unmount();
        // Il giorno dopo la fine no: il 2027 finisce il 31/12/2027.
        const inTempo = monta({ ritorno: FILA, fila: { aperti: 0, totale: 2, prossimo: 'Via Bianchi 4', oggi: '2027-12-31' } });
        await vaiAlPasso(4);
        expect(inTempo.get('[data-testid="dopo-nella-fila"]').text()).toBe('Dopo il clic torni alla fila: il prossimo è Via Bianchi 4.');
    });

    test('con il ritorno alla fila ma senza la fila (il condominio non è più da aprire): «‹ Torna» alla fila, niente «aperti oggi»', () => {
        const p = monta({ ritorno: FILA, fila: null });
        expect(p.get('[data-azione="torna"]').text()).toBe('Torna');
        expect(p.get('[data-azione="torna"]').attributes('href')).toBe(FILA);
        expect(p.find('[data-testid="posto-nella-fila"]').exists()).toBe(false);
    });

    test('senza la fila tutto com\'era: niente «aperti oggi», niente riga nella conferma', async () => {
        const p = monta();
        expect(p.get('[data-testid="nome-condominio"]').text()).toBe('Via Roma 12');
        expect(p.find('[data-testid="posto-nella-fila"]').exists()).toBe(false);
        await vaiAlPasso(4);
        expect(p.find('[data-testid="dopo-nella-fila"]').exists()).toBe(false);
        expect(monta({ ritorno: '/admin/gestionale/12/esercizi', fila: null }).get('[data-azione="torna"]').text()).toBe('Torna');
    });
});

/**
 * Le registrazioni datate nel nuovo periodo che al clic passano nel nuovo (decisione 1126): la conferma le conta per tipo, con le gestioni spuntate al passo 3.
 * Il caso di Via Bianchi in piccolo: una fattura di € 500,00 e un incasso di € 300,00 dell'ordinaria; un incasso di € 200,00 sull'ascensore, che non continua;
 * lo storno di gennaio di un incasso di dicembre, che resta con la sua catena.
 */
/** Una riga di un gruppo: un tipo, con la data e le cifre in centesimi. */
const riga = (data: string, tipo: string, importo: number, cifre: Partial<Record<'costi' | 'quote' | 'entrate' | 'cassa', number>> = {}) =>
    ({ data, tipo, numero: 1, importo, costi: 0, quote: 0, entrate: 0, cassa: 0, ...cifre });
/** Una catena (o più con lo stesso aspetto): le gestioni, il motivo fisso, le date più vecchia e più nuova delle sue registrazioni e le righe. */
const gruppo = (gestioni: number[], dal: string, al: string, righe: ReturnType<typeof riga>[], altro: Record<string, unknown> = {}) =>
    ({ gestioni, prima: null, storno: false, piano: false, maturato: null, dal, al, righe, ...altro });
const SPOSTAMENTO = {
    sigillato: false,
    agganciate: [] as number[],
    gestioni: { '1': 'Gestione ordinaria', '3': 'Sostituzione ascensore' },
    motivi: {
        date_miste: 'sono legate a registrazioni con una data fuori dal periodo del 2027: una catena passa intera o resta intera',
        rendiconto: 'il rendiconto del 2026 è presentato o approvato: le sue cifre non cambiano',
        costo_maturato: 'il costo è maturato nel 2026', piano: 'segue il suo piano rate', storno_incasso: 'lo storno di un incasso resta con la sua emissione',
    },
    gruppi: [
        gruppo([1], '2027-01-20', '2027-01-20', [riga('2027-01-20', 'fattura', 50000, { costi: 50000 })]),
        gruppo([1], '2027-01-15', '2027-01-15', [riga('2027-01-15', 'incasso', 30000, { cassa: 30000 })]),
        gruppo([3], '2027-01-25', '2027-01-25', [riga('2027-01-25', 'incasso', 20000, { cassa: 20000 })]),
        gruppo([1], '2026-12-20', '2027-01-12', [riga('2027-01-12', 'storno', 10000)]),
    ],
};

describe('5 · Conferma: le registrazioni che passano nel nuovo (1126)', () => {
    test('«Al clic passano nel 2027: 2 registrazioni (€ 800,00)», una riga per tipo con il numero, l\'importo e l\'effetto sul 2026', async () => {
        const p = monta({ spostamento: SPOSTAMENTO });
        await vaiAlPasso(4);

        expect(p.get('[data-testid="spostamento-titolo"]').text()).toBe('Al clic passano nel 2027: 2 registrazioni (€ 800,00)');
        const dice = (tipo: string) => p.get(`[data-tipo="${tipo}"]`).findAll('span').map((c) => c.text()).join(' ');
        expect(dice('fattura')).toBe('Fatture 1, € 500,00 le spese del 2026 scendono di € 500,00');
        expect(dice('incasso')).toBe('Incassi delle rate 1, € 300,00 gli incassi del 2026 scendono di € 300,00');
        expect(p.findAll('[data-testid="spostamento-per-tipo"] li').map((l) => l.attributes('data-tipo'))).toEqual(['fattura', 'incasso']);
    });

    test('«Restano nel 2026»: la gestione non spuntata con il suo nome e il passo 3, la catena con le date miste con il suo perché', async () => {
        const p = monta({ spostamento: SPOSTAMENTO });
        await vaiAlPasso(4);
        const restano = p.get('[data-testid="restano-nel-vecchio"]');

        expect(restano.text().replace(/\s+/g, ' ')).toContain('Restano nel 2026:');
        expect(restano.get('[data-motivo="gestione"]').text()).toBe('1 registrazione (€ 200,00): sono di una gestione che il 2027 non ha: spunta «Sostituzione ascensore» al passo 3 per portarle');
        expect(restano.get('[data-motivo="date_miste"]').text()).toContain('1 registrazione (€ 100,00): sono legate a registrazioni con una data fuori dal periodo del 2027');
        expect(restano.get('[data-motivo="date_miste"]').text()).toContain('una catena passa intera o resta intera');
    });

    test('spuntando la gestione al passo 3 il conto cambia: passano 3 registrazioni (€ 1.000,00), e l\'ascensore non è più fra quelle che restano', async () => {
        const p = monta({ spostamento: SPOSTAMENTO });
        await vaiAlPasso(2);
        await p.findAll('[data-testid="casella-della-gestione"]')[2].setValue(true);
        await vaiAlPasso(2);

        expect(p.get('[data-testid="spostamento-titolo"]').text()).toBe('Al clic passano nel 2027: 3 registrazioni (€ 1.000,00)');
        expect(p.get('[data-tipo="incasso"]').findAll('span').map((c) => c.text()).join(' ')).toBe('Incassi delle rate 2, € 500,00 gli incassi del 2026 scendono di € 500,00');
        expect(p.find('[data-motivo="gestione"]').exists()).toBe(false);
    });

    test('con il rendiconto presentato non passa niente: la conferma lo dice e non mostra la tabella', async () => {
        const p = monta({ spostamento: { ...SPOSTAMENTO, sigillato: true, gruppi: SPOSTAMENTO.gruppi.map((g) => ({ ...g, prima: 'rendiconto' })) } });
        await vaiAlPasso(4);

        expect(p.find('[data-testid="spostamento-titolo"]').exists()).toBe(false);
        expect(p.find('[data-testid="spostamento-per-tipo"]').exists()).toBe(false);
        expect(p.get('[data-motivo="rendiconto"]').text()).toBe('4 registrazioni (€ 1.100,00): il rendiconto del 2026 è presentato o approvato: le sue cifre non cambiano');
    });

    test('senza registrazioni oltre il confine, o in una risposta di prima, la conferma è com\'era', async () => {
        const vuota = monta({ spostamento: { sigillato: false, gruppi: [], gestioni: {}, agganciate: [], motivi: {} } });
        await vaiAlPasso(4);
        expect(vuota.find('[data-testid="spostamento"]').exists()).toBe(false);
        vuota.unmount();

        const prima = monta();
        await vaiAlPasso(4);
        expect(prima.find('[data-testid="spostamento"]').exists()).toBe(false);
    });

    test('un tipo senza spese né entrate né quote né cassa dice «nessun effetto»; un costo che sale e un\'uscita di cassa', async () => {
        const p = monta({ spostamento: { sigillato: false, gestioni: {}, agganciate: [], motivi: {}, gruppi: [gruppo([1], '2027-01-10', '2027-01-10', [
            riga('2027-01-10', 'nota_credito', 5000, { costi: -5000 }), riga('2027-01-10', 'giroconto', 9000), riga('2027-01-10', 'f24', 4000, { cassa: -4000 }),
        ])] } });
        await vaiAlPasso(4);
        const dice = (tipo: string) => p.get(`[data-tipo="${tipo}"]`).findAll('span').map((c) => c.text()).join(' ');

        expect(dice('nota_credito')).toBe('Note di credito 1, € 50,00 le spese del 2026 salgono di € 50,00');
        expect(dice('giroconto')).toBe('Giroconti e accantonamenti 1, € 90,00 nessun effetto sulle cifre del 2026');
        expect(dice('f24')).toBe('Versamenti F24 1, € 40,00 le uscite del 2026 scendono di € 40,00');
    });

    test('al telefono la tabella sta in una colonna: la riga dice il tipo e le cifre, l\'effetto va sotto, niente testo sotto i 12 px', async () => {
        const p = monta({ spostamento: SPOSTAMENTO });
        await vaiAlPasso(4);
        const voce = p.get('[data-tipo="fattura"]');

        expect(voce.classes()).toContain('grid-cols-[minmax(0,1fr)_auto]');
        expect(voce.classes()).toContain('text-xs');
        expect(p.get('[data-tipo="fattura"] [data-campo="effetto"]').classes()).toContain('col-span-2');
        expect(p.get('[data-testid="spostamento"]').html()).not.toMatch(/text-\[(?:[0-9]|1[01])px\]/);
    });

    test('con le date cambiate al passo 2 il conto segue ciò che scrive il clic: l\'incasso del 15/01 fuori dal periodo non si conta', async () => {
        const p = monta({ spostamento: SPOSTAMENTO });
        await vaiAlPasso(1);
        await p.get('[data-testid="campo-dal"]').setValue('2027-01-18');
        await vaiAlPasso(3);

        // L'incasso (15/01) e lo storno (12/01) non sono più nel periodo; la fattura sì.
        expect(p.get('[data-testid="spostamento-titolo"]').text()).toBe('Al clic passa nel 2027: 1 registrazione (€ 500,00)');
        expect(p.find('[data-tipo="incasso"]').exists()).toBe(false);
        expect(p.find('[data-motivo="date_miste"]').exists()).toBe(false);
    });

    test('se il periodo scritto taglia una catena, la catena resta intera nel vecchio con le date miste', async () => {
        const catena = gruppo([1], '2027-01-20', '2027-02-05', [riga('2027-01-20', 'fattura', 50000, { costi: 50000 }), riga('2027-02-05', 'pagamento', 50000, { cassa: -50000 })]);
        const p = monta({ spostamento: { ...SPOSTAMENTO, gruppi: [catena] } });
        await vaiAlPasso(1);
        await p.get('[data-testid="campo-al"]').setValue('2027-01-31');
        await vaiAlPasso(3);

        expect(p.find('[data-testid="spostamento-titolo"]').exists()).toBe(false);
        expect(p.get('[data-motivo="date_miste"]').text()).toContain('1 registrazione (€ 500,00)');
    });

    test('un nuovo già creato ha già le sue gestioni: le registrazioni dell\'ascensore agganciato passano senza spuntare niente', async () => {
        const p = monta({ spostamento: { ...SPOSTAMENTO, agganciate: [3] } });
        await vaiAlPasso(4);

        expect(p.get('[data-testid="spostamento-titolo"]').text()).toBe('Al clic passano nel 2027: 3 registrazioni (€ 1.000,00)');
        expect(p.find('[data-motivo="gestione"]').exists()).toBe(false);
    });

    test('i motivi nuovi dicono il loro perché: il costo maturato, il piano rate, lo storno di un incasso', async () => {
        const p = monta({ spostamento: { ...SPOSTAMENTO, gruppi: [
            gruppo([1], '2027-01-20', '2027-01-20', [riga('2027-01-20', 'fattura', 30000, { costi: 30000 })], { maturato: '2026-12-31' }),
            gruppo([1], '2027-01-21', '2027-01-21', [riga('2027-01-21', 'fattura', 45000, { costi: 45000 })], { piano: true }),
            gruppo([1], '2027-01-10', '2027-01-12', [riga('2027-01-10', 'incasso', 10000, { cassa: 10000 }), riga('2027-01-12', 'storno', 10000)], { storno: true }),
        ] } });
        await vaiAlPasso(4);

        expect(p.get('[data-motivo="costo_maturato"]').text()).toBe('1 registrazione (€ 300,00): il costo è maturato nel 2026');
        expect(p.get('[data-motivo="piano"]').text()).toBe('1 registrazione (€ 450,00): segue il suo piano rate');
        expect(p.get('[data-motivo="storno_incasso"]').text()).toBe('2 registrazioni (€ 200,00): lo storno di un incasso resta con la sua emissione');
    });

    test('«Le casse ripartono dal saldo …» toglie ciò che passa, cassa per cassa: con l\'ascensore spuntato toglie anche il suo incasso', async () => {
        const conCasse = {
            ...SPOSTAMENTO,
            gruppi: [
                gruppo([1], '2027-01-15', '2027-01-15', [{ ...riga('2027-01-15', 'incasso', 30000, { cassa: 30000 }), casse: { '7': 30000 } }]),
                gruppo([1], '2027-02-05', '2027-02-05', [{ ...riga('2027-02-05', 'pagamento', 4000, { cassa: -4000 }), casse: { '8': -4000 } }]),
                gruppo([3], '2027-01-25', '2027-01-25', [{ ...riga('2027-01-25', 'incasso', 20000, { cassa: 20000 }), casse: { '7': 20000 } }]),
            ],
        };
        const p = monta({ spostamento: conCasse, conseguenze: { rate_non_pagate: { numero: 0, totale_cents: 0 },
            casse: [{ cassa_id: 7, nome: 'Banca', saldo_cents: 1243055, da_apertura: false }, { cassa_id: 8, nome: 'Contanti', saldo_cents: 0, da_apertura: false }] } });
        await vaiAlPasso(4);
        // Il saldo di oggi conta l'incasso del 15/01 e il pagamento del 05/02: dopo il clic sono nel 2027.
        expect(p.get('[data-testid="casse"]').text().replace(/\s+/g, ' ')).toBe('Le casse ripartono dal saldo al 31/12/2026: Banca € 12.130,55, Contanti € 40,00');

        await prima().trigger('click');
        await prima().trigger('click');
        await p.findAll('[data-testid="casella-della-gestione"]')[2].setValue(true);
        await vaiAlPasso(2);
        expect(p.get('[data-testid="casse"]').text().replace(/\s+/g, ' ')).toBe('Le casse ripartono dal saldo al 31/12/2026: Banca € 11.930,55, Contanti € 40,00');
    });

    test('la cassa con l\'apertura già scritta nel nuovo non cambia; una cassa che arriva a zero non si dice', async () => {
        const p = monta({ spostamento: { ...SPOSTAMENTO, gruppi: [
            gruppo([1], '2027-01-15', '2027-01-15', [{ ...riga('2027-01-15', 'incasso', 30000, { cassa: 42000 }), casse: { '7': 30000, '8': 12000 } }]),
        ] }, conseguenze: { rate_non_pagate: { numero: 0, totale_cents: 0 },
            casse: [{ cassa_id: 7, nome: 'Banca', saldo_cents: 1243055, da_apertura: true }, { cassa_id: 8, nome: 'Contanti', saldo_cents: 12000, da_apertura: false }] } });
        await vaiAlPasso(4);

        expect(p.get('[data-testid="casse"]').text().replace(/\s+/g, ' ')).toBe('Le casse ripartono dal saldo al 31/12/2026: Banca € 12.430,55');
    });

    test('una gestione che al passo 3 non c\'è non si può spuntare: la frase non lo suggerisce', async () => {
        const p = monta({ spostamento: { ...SPOSTAMENTO, gestioni: { '1': 'Gestione ordinaria', '9': 'Vecchia gestione' }, gruppi: [
            gruppo([9], '2027-01-25', '2027-01-25', [riga('2027-01-25', 'incasso', 20000, { cassa: 20000 })]),
        ] } });
        await vaiAlPasso(4);

        expect(p.get('[data-motivo="gestione"]').text()).toBe('1 registrazione (€ 200,00): sono di una gestione che il 2027 non ha');
    });
});

/**
 * I piani rate con tutte le rate nel nuovo periodo passano al clic con le loro emissioni (decisione 1126): il passo «Conferma» ha una riga per piano con la
 * casella, dice perché resta chi resta, e il conto per tipo segue i piani che passano.
 * Il caso piccolo: «Rate 2027» sull'ordinaria, 3 rate dal 31/01 al 31/05/2027, € 1.230,00, la prima emessa il 10/01/2027 (€ 410,00).
 */
const piano = (id: number, nome: string, altro: Record<string, unknown> = {}) => ({
    id, nome, gestione_id: 1, stato: 'approvato', href: `/admin/gestionale/12/esercizi/5/piani-rate/${id}`,
    rate: { numero: 3, dal: '2027-01-31', al: '2027-05-31', emesse: 1, totale_cents: 123000 },
    non_pagate: { numero: 1, totale_cents: 41000 }, prima: null,
    catena: { dal: '2027-01-10', al: '2027-01-10', storno: false, maturato: null, gestioni: [1] },
    insieme: [] as number[],
    ricalcolo: { dal: '2027-01-01', al: '2027-12-31', uguali: true, frase: null },
    ...altro,
});
const EMISSIONE = (piani: number[]) => gruppo([1], '2027-01-10', '2027-01-10', [riga('2027-01-10', 'emissione', 41000, { quote: 41000 })], { piani, emissione: true });
const conPiani = (piani: unknown[], gruppi: unknown[] = [EMISSIONE([31])], altro: Record<string, unknown> = {}) => ({
    spostamento: {
        ...SPOSTAMENTO, gruppi, piani,
        motivi: { ...SPOSTAMENTO.motivi, emissione: 'sono le rate emesse di un piano che resta nel 2026', piano: 'sono dentro un piano che resta nel 2026' },
        motivi_dei_piani: {
            rendiconto: 'il rendiconto del 2026 è presentato o approvato: le sue cifre non cambiano',
            apertura: 'è legato all\'apertura di una cassa',
        },
        ...altro,
    },
});
const sezione = () => w!.get('[data-testid="piani-del-nuovo"]');
const riga31 = () => w!.get('[data-piano="31"]');
const casella = (id = 31) => w!.get(`[data-piano="${id}"] [data-testid="casella-del-piano"]`);
const resta = (id = 31) => w!.get(`[data-piano="${id}"] [data-testid="resta-del-piano"]`).text().replace(/\s+/g, ' ');
const titolo = () => w!.get('[data-testid="spostamento-titolo"]').text();

describe('5 · Conferma: i piani rate che passano nel nuovo (1126)', () => {
    test('la sezione ha una riga per piano con la casella spuntata, il nome, le rate con le date e il totale, quante emesse; chi passa non dice «Resta»', async () => {
        const p = monta(conPiani([piano(31, 'Rate 2027')]));
        await vaiAlPasso(4);

        expect(sezione().get('h3').text()).toBe('I piani rate con tutte le rate nel 2027');
        expect((casella().element as HTMLInputElement).checked).toBe(true);
        expect((casella().element as HTMLInputElement).disabled).toBe(false);
        expect(riga31().text()).toContain('Rate 2027');
        expect(riga31().get('[data-testid="cifre-del-piano"]').text()).toBe('3 rate dal 31/01/2027 al 31/05/2027, € 1.230,00, 1 emessa');
        expect(riga31().get('a').attributes('href')).toBe('/admin/gestionale/12/esercizi/5/piani-rate/31');
        expect(riga31().find('[data-testid="resta-del-piano"]').exists()).toBe(false);
        expect(p.get('[data-testid="spostamento-titolo"]').text()).toBe('Al clic passa nel 2027: 1 registrazione (€ 410,00)');
        expect(p.findAll('[data-testid="spostamento-per-tipo"] li').map((l) => l.attributes('data-tipo'))).toEqual(['emissione']);
    });

    test('il badge dello stato dice l\'etichetta del server, e senza torna allo stato com\'è', async () => {
        monta(conPiani([piano(31, 'Rate 2027', { stato: 'bozza', stato_etichetta: 'In bozza' }), piano(32, 'Rate bis', { stato: 'approvato' })], [EMISSIONE([31, 32])]));
        await vaiAlPasso(4);

        expect(riga31().get('[data-testid="stato-del-piano"]').text()).toBe('In bozza');
        expect(w!.get('[data-piano="32"] [data-testid="stato-del-piano"]').text()).toBe('approvato');
    });

    test('`frase_prima` del piano vale al posto della frase fissa del motivo; senza, torna quella fissa', async () => {
        monta(conPiani([
            piano(31, 'Rate 2027', { prima: 'tetto', frase_prima: 'la voce «Pulizie» è già chiesta nel 2027 dal piano «Preventivo 2027»' }),
            piano(32, 'Rate bis', { prima: 'apertura' }),
        ], [EMISSIONE([31, 32])]));
        await vaiAlPasso(4);

        expect(resta(31)).toBe('Resta nel 2026: la voce «Pulizie» è già chiesta nel 2027 dal piano «Preventivo 2027»');
        expect(resta(32)).toBe('Resta nel 2026: è legato all\'apertura di una cassa');
    });

    test('con «Parti vuoto» un piano che le azzera resta; scegliendo «Parti dagli importi» al passo 4 passa, e il conto cambia', async () => {
        const frase = 'con «Parti vuoto» le sue voci ripartirebbero da € 0,00: scegli «Parti dagli importi» al passo 4 per portarlo';
        const p = monta(conPiani([piano(31, 'Rate 2027', { vuoto_lo_azzera: true })], undefined, {
            motivi_dei_piani: { preventivo_vuoto: frase },
        }));
        await vaiAlPasso(3);
        await p.get('[data-scelta="vuoto"] input').setValue(true);
        await vaiAlPasso(1);

        expect(resta()).toBe(`Resta nel 2026: ${frase}`);
        expect((casella().element as HTMLInputElement).checked).toBe(false);
        expect((casella().element as HTMLInputElement).disabled).toBe(true);
        expect(p.find('[data-testid="spostamento-titolo"]').exists()).toBe(false);

        await prima().trigger('click');
        await p.get('[data-scelta="importi"] input').setValue(true);
        await vaiAlPasso(1);
        expect(p.find('[data-piano="31"] [data-testid="resta-del-piano"]').exists()).toBe(false);
        expect(titolo()).toBe('Al clic passa nel 2027: 1 registrazione (€ 410,00)');
    });

    test('«Parti vuoto» viene dopo la gestione e prima delle quote; senza `vuoto_lo_azzera` non conta, e senza la frase del server c\'è un ripiego', async () => {
        const quote = { dal: '2027-01-01', al: '2027-12-31', uguali: false, frase: 'ricalcolato con il 2027 le quote cambiano: x' };
        const p = monta(conPiani([
            piano(31, 'Rate 2027', { vuoto_lo_azzera: true, ricalcolo: quote }),
            piano(32, 'Rate bis', { ricalcolo: quote }),
            piano(33, 'Rate ter', { gestione_id: 3, vuoto_lo_azzera: true, catena: { dal: '2027-01-10', al: '2027-01-10', storno: false, maturato: null, gestioni: [3] } }),
        ], [EMISSIONE([31, 32, 33])]));
        await vaiAlPasso(3);
        await p.get('[data-scelta="vuoto"] input').setValue(true);
        await vaiAlPasso(1);

        expect(resta(31)).toBe('Resta nel 2026: con «Parti vuoto» le sue voci ripartirebbero da € 0,00: scegli «Parti dagli importi» al passo 4 per portarlo');
        expect(resta(32)).toBe('Resta nel 2026: ricalcolato con il 2027 le quote cambiano: x');
        expect(resta(33)).toContain('è di una gestione che il 2027 non ha');
    });

    test('il clic manda solo i piani che la pagina mostra come passanti: mai uno con la casella spenta, e la spunta rimessa lo fa arrivare', async () => {
        const p = monta(conPiani([
            piano(31, 'Rate 2027'),
            piano(32, 'Rate bis', { prima: 'tetto', frase_prima: 'la voce «Pulizie» è già chiesta nel 2027 dal piano «Preventivo 2027»' }),
            piano(33, 'Rate ter'),
        ], [EMISSIONE([31, 32, 33])]));
        expect(vm().form.data().piani).toEqual([31, 33]);
        await vaiAlPasso(4);

        await casella(33).setValue(false);
        expect(vm().form.data().piani).toEqual([31]);
        await casella(33).setValue(true);
        expect(vm().form.data().piani).toEqual([31, 33]);
        // Le gestioni del passo 3 e le date del passo 2 cambiano chi passa, e il corpo li segue.
        await prima().trigger('click');
        await prima().trigger('click');
        await prima().trigger('click');
        await p.get('[data-testid="campo-dal"]').setValue('2027-02-01');
        expect(vm().form.data().piani).toEqual([]);
    });

    test('con le rate emesse prima del nuovo e `annullabile` la frase dice come portarlo; senza, o con `annullabile` falso, no', async () => {
        const miste = { dal: '2026-12-15', al: '2027-01-10', storno: false, maturato: null, gestioni: [1] };
        monta(conPiani([
            piano(31, 'Rate 2027', { catena: miste, annullabile: true }),
            piano(32, 'Rate bis', { catena: miste, annullabile: false }),
            piano(33, 'Rate ter', { catena: miste }),
        ], [EMISSIONE([31, 32, 33])]));
        await vaiAlPasso(4);

        expect(resta(31)).toBe('Resta nel 2026: ha registrazioni datate fuori dal periodo del 2027: la prima il 15/12/2026. '
            + 'Se le rate non sono incassate, annullane l\'emissione prima di aprire: allora passa nel 2027, e le riemetti lì');
        expect(resta(32)).toBe('Resta nel 2026: ha registrazioni datate fuori dal periodo del 2027: la prima il 15/12/2026');
        expect(resta(33)).toBe(resta(32));
    });

    test('l\'annullamento si consiglia solo con le date miste: un piano fermo per un altro motivo non lo dice', async () => {
        monta(conPiani([piano(31, 'Rate 2027', { annullabile: true, catena: { dal: '2027-01-10', al: '2027-01-12', storno: true, maturato: null, gestioni: [1] } })]));
        await vaiAlPasso(4);

        expect(resta()).toBe('Resta nel 2026: uno storno ha scritto sulle sue rate: resta con lo storno');
    });

    test('il modulo parte con tutti i piani; togliere la casella toglie l\'emissione dal conto e la dice fra quelle che restano', async () => {
        const p = monta(conPiani([piano(31, 'Rate 2027')]));
        expect(vm().form.piani).toEqual([31]);
        await vaiAlPasso(4);
        await casella().setValue(false);

        expect(vm().form.piani).toEqual([]);
        expect(p.find('[data-testid="spostamento-titolo"]').exists()).toBe(false);
        expect(p.get('[data-motivo="emissione"]').text()).toBe('1 registrazione (€ 410,00): sono le rate emesse di un piano che resta nel 2026');
        expect(resta()).toBe('Resta nel 2026: l\'hai lasciato nel 2026 al passo 5');
        await casella().setValue(true);
        expect(vm().form.piani).toEqual([31]);
        expect(titolo()).toBe('Al clic passa nel 2027: 1 registrazione (€ 410,00)');
    });

    test('il ricalcolo con il 2027 dà quote diverse: la casella è spenta e senza spunta, la riga dice le cifre e l\'emissione resta', async () => {
        const frase = 'ricalcolato con il 2027 le quote cambiano: Mario Verdi da € 492,00 a € 0,00, Anna Bianchi da € 0,00 a € 492,00';
        const p = monta(conPiani([piano(31, 'Rate 2027', { ricalcolo: { dal: '2027-01-01', al: '2027-12-31', uguali: false, frase } })]));
        await vaiAlPasso(4);

        expect((casella().element as HTMLInputElement).checked).toBe(false);
        expect((casella().element as HTMLInputElement).disabled).toBe(true);
        expect(resta()).toBe(`Resta nel 2026: ${frase}`);
        expect(p.find('[data-testid="spostamento-titolo"]').exists()).toBe(false);
        expect(p.get('[data-motivo="emissione"]').exists()).toBe(true);
        expect(vm().form.piani).toEqual([]); // il clic manda solo ciò che la pagina mostra come passante
    });

    test('un ricalcolo che non riesce, senza frase: resta e lo dice', async () => {
        monta(conPiani([piano(31, 'Rate 2027', { ricalcolo: { dal: '2027-01-01', al: '2027-12-31', uguali: false, frase: null } })]));
        await vaiAlPasso(4);

        expect(resta()).toBe('Resta nel 2026: il ricalcolo in prova non riesce');
    });

    test('le frasi fisse del motivo vengono dal server; il motivo fisso batte quello delle quote', async () => {
        monta(conPiani([piano(31, 'Rate 2027', { prima: 'apertura', ricalcolo: { dal: '2027-01-01', al: '2027-12-31', uguali: false, frase: 'x' } })]));
        await vaiAlPasso(4);

        expect(resta()).toBe('Resta nel 2026: è legato all\'apertura di una cassa');
        expect((casella().element as HTMLInputElement).disabled).toBe(true);
    });

    test('un piano di una gestione che il nuovo non ha resta con «spunta «Ascensore» al passo 3»; spuntandola passa', async () => {
        const p = monta(conPiani([piano(31, 'Rate ascensore', { gestione_id: 3, catena: { dal: '2027-01-10', al: '2027-01-10', storno: false, maturato: null, gestioni: [3] } })],
            [gruppo([3], '2027-01-10', '2027-01-10', [riga('2027-01-10', 'emissione', 41000, { quote: 41000 })], { piani: [31], emissione: true })]));
        await vaiAlPasso(4);
        expect(resta()).toBe('Resta nel 2026: è di una gestione che il 2027 non ha: spunta «Sostituzione ascensore» al passo 3 per portarlo');
        expect(p.find('[data-testid="spostamento-titolo"]').exists()).toBe(false);

        await prima().trigger('click');
        await prima().trigger('click');
        await p.findAll('[data-testid="casella-della-gestione"]')[2].setValue(true);
        await vaiAlPasso(2);

        expect(p.find('[data-piano="31"] [data-testid="resta-del-piano"]').exists()).toBe(false);
        expect((casella().element as HTMLInputElement).checked).toBe(true);
        expect(titolo()).toBe('Al clic passa nel 2027: 1 registrazione (€ 410,00)');
    });

    test('le rate emesse il 15/12/2026: il piano resta con le date miste e «la prima il 15/12/2026»', async () => {
        const p = monta(conPiani([piano(31, 'Rate 2027', { catena: { dal: '2026-12-15', al: '2027-01-10', storno: false, maturato: null, gestioni: [1] } })]));
        await vaiAlPasso(4);

        expect(resta()).toBe('Resta nel 2026: ha registrazioni datate fuori dal periodo del 2027: la prima il 15/12/2026');
        expect(p.find('[data-testid="spostamento-titolo"]').exists()).toBe(false);
    });

    test('uno storno sulle rate e un costo maturato nel 2026 tengono il piano nel vecchio', async () => {
        monta(conPiani([
            piano(31, 'Rate 2027', { catena: { dal: '2027-01-10', al: '2027-01-12', storno: true, maturato: null, gestioni: [1] } }),
            piano(32, 'Rate bis', { catena: { dal: '2027-01-10', al: '2027-01-10', storno: false, maturato: '2026-12-31', gestioni: [1] } }),
        ], [EMISSIONE([31, 32])]));
        await vaiAlPasso(4);

        expect(resta(31)).toBe('Resta nel 2026: uno storno ha scritto sulle sue rate: resta con lo storno');
        expect(resta(32)).toBe('Resta nel 2026: una sua fattura ha il costo maturato nel 2026');
    });

    test('piani insieme: se uno resta, l\'altro resta con lui e lo dice; se tornano tutti e due, passano tutti e due', async () => {
        const p = monta(conPiani([piano(31, 'Rate 2027', { insieme: [32] }), piano(32, 'Rate bis', { insieme: [31] })], [EMISSIONE([31, 32])]));
        await vaiAlPasso(4);
        expect((casella(31).element as HTMLInputElement).checked).toBe(true);
        expect((casella(32).element as HTMLInputElement).checked).toBe(true);

        await casella(32).setValue(false);
        expect(resta(31)).toBe('Resta nel 2026: è legato al piano «Rate bis», che resta');
        expect((casella(31).element as HTMLInputElement).checked).toBe(false);
        expect((casella(31).element as HTMLInputElement).disabled).toBe(true);
        expect(p.find('[data-testid="spostamento-titolo"]').exists()).toBe(false);

        await casella(32).setValue(true);
        expect((casella(31).element as HTMLInputElement).checked).toBe(true);
        expect(titolo()).toBe('Al clic passa nel 2027: 1 registrazione (€ 410,00)');
    });

    test('una fattura in due piani: se uno dei due non passa, la sua catena resta intera', async () => {
        const p = monta(conPiani([piano(31, 'Rate 2027'), piano(32, 'Rate bis', { gestione_id: 3, catena: { dal: '2027-01-10', al: '2027-01-10', storno: false, maturato: null, gestioni: [3] } })],
            [gruppo([1], '2027-01-20', '2027-01-20', [riga('2027-01-20', 'fattura', 50000, { costi: 50000 })], { piani: [31, 32], emissione: false })]));
        await vaiAlPasso(4);

        expect(p.find('[data-testid="spostamento-titolo"]').exists()).toBe(false);
        expect(p.get('[data-motivo="piano"]').text()).toBe('1 registrazione (€ 500,00): sono dentro un piano che resta nel 2026');
    });

    test('le date del passo 2: un piano con una rata fuori dal periodo scritto non si mostra; con date diverse dal ricalcolo la riga dice che lo rifà il clic', async () => {
        const p = monta(conPiani([piano(31, 'Rate 2027')]));
        await vaiAlPasso(1);
        await p.get('[data-testid="campo-al"]').setValue('2027-12-30');
        await vaiAlPasso(3);
        expect(riga31().get('[data-testid="nota-del-piano"]').text()).toBe('Con le date del passo 2 il confronto delle quote lo rifà il clic');
        expect((casella().element as HTMLInputElement).checked).toBe(true);

        await prima().trigger('click');
        await prima().trigger('click');
        await prima().trigger('click');
        await p.get('[data-testid="campo-dal"]').setValue('2027-02-01');
        await vaiAlPasso(3);
        expect(p.find('[data-testid="piani-del-nuovo"]').exists()).toBe(false);
        expect(p.find('[data-testid="spostamento-titolo"]').exists()).toBe(false);
    });

    test('con le date del ricalcolo la nota non c\'è', async () => {
        monta(conPiani([piano(31, 'Rate 2027')]));
        await vaiAlPasso(4);

        expect(riga31().find('[data-testid="nota-del-piano"]').exists()).toBe(false);
    });

    test('le rate non pagate tolgono quelle dei piani che passano; la frase del piano del nuovo dice che passa', async () => {
        const p = monta({ ...conPiani([piano(31, 'Rate 2027')]), conseguenze: { rate_non_pagate: { numero: 3, totale_cents: 123000 }, casse: [] } });
        await vaiAlPasso(4);

        expect(p.get('[data-testid="rate-non-pagate"]').text()).toBe('Le 2 rate del 2026 non pagate (€ 820,00) restano incassabili sui loro piani');
        expect(p.get('[data-testid="piano-del-nuovo"]').text()).toBe('Il piano rate «Rate 2027» passa nel 2027 con le sue rate');
        expect(p.text()).not.toContain('Il piano rate del 2027 lo crei dopo, dal preventivo');

        await casella().setValue(false);
        expect(p.get('[data-testid="rate-non-pagate"]').text()).toBe('Le 3 rate del 2026 non pagate (€ 1.230,00) restano incassabili sui loro piani');
        expect(p.get('[data-testid="piano-del-nuovo"]').text()).toBe('Il piano rate del 2027 lo crei dopo, dal preventivo');
    });

    test('se passa l\'ultima rata non pagata, la frase è quella di «nessuna rata»', async () => {
        const p = monta({ ...conPiani([piano(31, 'Rate 2027')]), conseguenze: { rate_non_pagate: { numero: 1, totale_cents: 41000 }, casse: [] } });
        await vaiAlPasso(4);

        expect(p.get('[data-testid="rate-non-pagate"]').text()).toBe('Nessuna rata del 2026 da incassare');
    });

    test('un piano di una gestione straordinaria che passa non cambia la frase del piano del nuovo', async () => {
        const p = monta(conPiani([piano(31, 'Rate ascensore', { gestione_id: 3, catena: { dal: '2027-01-10', al: '2027-01-10', storno: false, maturato: null, gestioni: [3] } })],
            [gruppo([3], '2027-01-10', '2027-01-10', [riga('2027-01-10', 'emissione', 41000, { quote: 41000 })], { piani: [31], emissione: true })], { agganciate: [3] }));
        await vaiAlPasso(4);

        expect(p.get('[data-testid="piano-del-nuovo"]').text()).toBe('Il piano rate del 2027 lo crei dopo, dal preventivo');
    });

    test('una risposta di prima (senza `piani`): niente sezione, la frase di sempre, e il motivo `piano` dei gruppi com\'era', async () => {
        const p = monta({ spostamento: { ...SPOSTAMENTO, gruppi: [gruppo([1], '2027-01-21', '2027-01-21', [riga('2027-01-21', 'fattura', 45000, { costi: 45000 })], { piano: true })] } });
        await vaiAlPasso(4);

        expect(p.find('[data-testid="piani-del-nuovo"]').exists()).toBe(false);
        expect(p.get('[data-motivo="piano"]').text()).toBe('1 registrazione (€ 450,00): segue il suo piano rate');
        expect(p.get('[data-testid="piano-del-nuovo"]').text()).toBe('Il piano rate del 2027 lo crei dopo, dal preventivo');
        expect(vm().form.piani).toEqual([]);
    });

    test('al telefono: una colonna con la casella, niente testo sotto i 12 px, badge rounded-md, tema scuro', async () => {
        const p = monta(conPiani([piano(31, 'Rate 2027', { ricalcolo: { dal: '2027-01-01', al: '2027-12-31', uguali: false, frase: 'x' } })]));
        await vaiAlPasso(4);
        const html = sezione().html();

        expect(html).not.toMatch(/text-\[(?:[0-9]|1[01])px\]/);
        expect(html).not.toContain('rounded-full');
        expect(riga31().classes()).toContain('grid-cols-[24px_minmax(0,1fr)]');
        expect(riga31().get('[data-testid="stato-del-piano"]').classes()).toEqual(expect.arrayContaining(['rounded-md', 'text-xs']));
        expect(html).toContain('dark:');
        expect(sezione().findAll('.whitespace-nowrap').filter((e) => e.text().length > 24)).toHaveLength(0);
        expect(p.get('[data-testid="passo-conferma"]').html()).not.toMatch(/text-\[(?:[0-9]|1[01])px\]/);
    });

    test('il clic manda anche i piani scelti, accanto alle gestioni', async () => {
        monta(conPiani([piano(31, 'Rate 2027'), piano(32, 'Rate bis')], [EMISSIONE([31, 32])]));
        await vaiAlPasso(4);
        await casella(32).setValue(false);

        expect(vm().form.data()).toMatchObject({ gestioni: [2], piani: [31] });
    });
});

describe('5 · Conferma senza un esercizio in corso (decisione 1219)', () => {
    test('il 2026 bloccato resta Bloccato, e nessuna scrittura di chiusura da un\'approvazione', async () => {
        const p = monta({ uscente: { id: 5, nome: 'Esercizio 2026', data_inizio: '2026-01-01', data_fine: '2026-12-31', stato: 'bloccato' } });
        await vaiAlPasso(4);
        const t = p.get('[data-testid="che-cosa-succede"]').text().replace(/\s+/g, ' ');
        expect(p.get('[data-testid="vecchio-resta"]').text().replace(/\s+/g, ' ')).toBe('Il 2026 resta Bloccato: l\'apertura non lo cambia, e ciò che c\'è scritto resta lì');
        expect(t).not.toContain('diventa Terminato');
        expect(t).toContain('Nessuna scrittura nel giornale');
        expect(t).not.toContain('quelle di chiusura arriveranno');
    });

    test('con l\'in corso tutto come prima: «diventa Terminato», e le scritture di chiusura al futuro', async () => {
        const p = monta({ uscente: { id: 5, nome: 'Esercizio 2026', data_inizio: '2026-01-01', data_fine: '2026-12-31', stato: 'aperto' } });
        await vaiAlPasso(4);
        const t = p.get('[data-testid="che-cosa-succede"]').text().replace(/\s+/g, ' ');
        expect(p.find('[data-testid="vecchio-resta"]').exists()).toBe(false);
        expect(t).toContain('Il 2026 diventa Terminato');
        expect(t).toContain('quelle di chiusura arriveranno con l\'approvazione del 2026');
    });
});

describe('5 · Conferma: l\'emissione che usa il credito dei condòmini (la (q) della prova insieme della 1.13.0-beta.2)', () => {
    test('le rate da € 6.600,00 con € 3.600,00 di credito: la riga dice le rate e il credito, non solo le quote che scendono di € 3.000,00', async () => {
        const p = monta(conPiani([piano(31, 'Rate facciata 2027')],
            [gruppo([1], '2027-01-10', '2027-01-10', [riga('2027-01-10', 'emissione', 660000, { quote: 300000 })], { piani: [31], emissione: true })]));
        await vaiAlPasso(4);

        expect(p.get('[data-tipo="emissione"] [data-campo="effetto"]').text())
            .toBe('le quote del 2026 scendono di € 3.000,00: le rate valgono € 6.600,00, e € 3.600,00 li copre il credito dei condòmini');
    });

    test('senza credito la riga resta quella di prima', async () => {
        const p = monta(conPiani([piano(31, 'Rate facciata 2027')]));
        await vaiAlPasso(4);

        expect(p.get('[data-tipo="emissione"] [data-campo="effetto"]').text()).toBe('le quote del 2026 scendono di € 410,00');
    });
});
