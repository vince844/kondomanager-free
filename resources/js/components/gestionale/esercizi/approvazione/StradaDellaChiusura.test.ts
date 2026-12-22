// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La strada della chiusura (1.13.0-beta.3, tappa 5): i sei passi con la data o la riga grigia, un solo pulsante nero, i due gesti chiari dopo l'approvazione,
 * e le finestre dei gesti (riparto, annulla, blocca) con i loro errori e la conferma esplicita delle righe fuori.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { defineComponent, h } from 'vue';

const chiamate = vi.hoisted(() => ({ post: [] as Array<{ url: string; dati: any; opzioni: any }> }));
vi.mock('@inertiajs/vue3', async (originale) => {
    const vero = await originale<typeof import('@inertiajs/vue3')>();

    return {
        ...vero,
        Link: { props: ['href', 'prefetch'], template: '<a :href="href"><slot /></a>' },
        router: { post: (url: string, dati: any, opzioni: any) => { chiamate.post.push({ url, dati, opzioni }); } },
    };
});

const axiosGet = vi.hoisted(() => vi.fn());
vi.mock('axios', () => ({ default: { get: (...a: unknown[]) => axiosGet(...a), post: vi.fn() } }));

const Strada = (await import('./StradaDellaChiusura.vue')).default;

const CampoGiorno = defineComponent({
    name: 'CampoGiorno',
    props: { modelValue: String },
    emits: ['update:modelValue'],
    setup: (p, { emit }) => () => h('input', { 'data-testid': 'campo-giorno', value: p.modelValue, onInput: (e: Event) => emit('update:modelValue', (e.target as HTMLInputElement).value) }),
});

const passi = (stati: string[]) => ['apri', 'presentato', 'assemblea', 'approva', 'conguaglio', 'blocca'].map((chiave, i) => ({
    chiave, nome: ['Apri', 'Rendiconto presentato', 'Assemblea', 'Approva', 'Chiedi il conguaglio', 'Blocca'][i], stato: stati[i],
    data: stati[i] === 'fatto' ? '2027-01-10' : null, riga: `riga ${chiave}`,
}));

const STRADA = {
    esercizio: { id: 5, nome: 'Esercizio 2026', il: 'il 2026', anno: '2026', stato: 'terminato' },
    passi: passi(['fatto', 'fatto', 'fatto', 'adesso', 'dopo', 'dopo']),
    azione: { tipo: 'link', etichetta: 'Approva il 2026', href: '/admin/gestionale/12/esercizi/5/approva' },
    secondarie: [], altro_anno: null, blocco: { dal: null, perche: 'non_approvato', frase: null }, con_le_righe_fuori: false, fuori: [], con_un_riporto: [],
    indirizzi: { riparto: '/r', annulla: '/a', rifai: '/f', blocca: '/b' }, verbale: null,
};

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; chiamate.post = []; document.body.innerHTML = ''; });

function monta(altre: Record<string, unknown> = {}) {
    w = mount(Strada, {
        props: { strada: { ...STRADA, ...altre } } as never,
        attachTo: document.body,
        global: { stubs: { CampoGiorno, InputError: { props: ['message'], template: '<p data-testid="errore">{{ message }}</p>' } } },
    });

    return w;
}
const passo = (chiave: string) => w!.get(`[data-passo="${chiave}"]`);

describe('i sei passi', () => {
    test('ognuno è fatto, di adesso o dopo; il fatto ha la data, gli altri la riga grigia; un solo pulsante nero', () => {
        monta();

        expect(w!.findAll('[data-passo]').map((p) => `${p.attributes('data-passo')}:${p.attributes('data-stato')}`))
            .toEqual(['apri:fatto', 'presentato:fatto', 'assemblea:fatto', 'approva:adesso', 'conguaglio:dopo', 'blocca:dopo']);
        expect(passo('apri').get('[data-testid="riga-del-passo"]').text()).toBe('10/01/2027');
        expect(passo('conguaglio').get('[data-testid="riga-del-passo"]').text()).toBe('riga conguaglio');
        expect(w!.findAll('[data-azione="passo-di-adesso"]')).toHaveLength(1);
        expect(w!.get('[data-azione="passo-di-adesso"]').text()).toBe('Approva il 2026');
        expect(w!.get('[data-azione="passo-di-adesso"]').attributes('href')).toBe('/admin/gestionale/12/esercizi/5/approva');
    });

    test('i pulsanti stanno nella testa, staccati dai passi da una riga', () => {
        monta();

        expect(w!.get('[data-testid="testa-della-strada"]').classes()).toEqual(expect.arrayContaining(['border-b', 'pb-3']));
        expect(w!.get('[data-testid="testa-della-strada"]').find('[data-testid="pulsanti-della-strada"]').exists()).toBe(true);
        expect(w!.get('ol').classes()).toContain('mt-5');
    });

    test('dopo l\'approvazione ci sono «Rifai le scelte» e «Annulla l\'approvazione», chiari, e la riga grigia dell\'altro anno', () => {
        monta({ passi: passi(['fatto', 'fatto', 'fatto', 'fatto', 'adesso', 'dopo']), secondarie: [{ chiave: 'rifai', etichetta: 'Rifai le scelte' }, { chiave: 'annulla', etichetta: 'Annulla l\'approvazione' }],
            altro_anno: 'Dopo il 2026 c\'è da chiudere anche il 2027.' });

        expect(w!.get('[data-azione="rifai"]').text()).toBe('Rifai le scelte');
        expect(w!.get('[data-azione="annulla"]').text()).toBe('Annulla l\'approvazione');
        expect(w!.get('[data-testid="altro-anno"]').text()).toBe('Dopo il 2026 c\'è da chiudere anche il 2027.');
    });

    test('«Rifai le scelte» apre una finestra che dice che cosa succede, e il gesto parte solo dalla conferma', async () => {
        monta({ secondarie: [{ chiave: 'rifai', etichetta: 'Rifai le scelte' }] });
        await w!.get('[data-azione="rifai"]').trigger('click');

        expect(chiamate.post).toHaveLength(0);
        const finestra = document.body.querySelector('[data-testid="finestra-rifai"]') as HTMLElement;
        expect(finestra.textContent).toContain('Il 2026 torna terminato; i saldi del nuovo esercizio scritti dal riporto si tolgono e li riscrive il nuovo clic.');
        (document.body.querySelector('[data-azione="conferma-rifai"]') as HTMLButtonElement).click();

        expect(chiamate.post.at(-1)).toMatchObject({ url: '/f', opzioni: { preserveScroll: true } });
    });

    test.each([
        ['rifai', 'finestra-rifai', 'Chiudi', 'Rifai le scelte'],
        ['annulla', 'finestra-annulla', 'Chiudi', 'Annulla l\'approvazione'],
        ['riparto', 'finestra-riparto', 'Annulla', 'Registra'],
        ['blocca', 'finestra-blocca', 'Annulla', 'Blocca'],
    ])('nella finestra di «%s» i due pulsanti del piede hanno la stessa misura: 30 px, come quelli della strada', async (gesto, finestra, chiaro, nero) => {
        monta(gesto === 'blocca' ? { azione: { tipo: 'finestra', chiave: 'blocca', etichetta: 'Blocca' } } : { secondarie: [{ chiave: gesto, etichetta: gesto }] });
        await w!.get(gesto === 'blocca' ? '[data-azione="passo-di-adesso"]' : `[data-azione="${gesto}"]`).trigger('click');

        const pulsanti = Array.from(document.body.querySelectorAll(`[data-testid="${finestra}"] button`));
        const piede = [pulsanti.find((b) => b.textContent?.trim() === chiaro)!, pulsanti.find((b) => b.textContent?.trim() === nero && b.hasAttribute('data-azione'))!];
        for (const b of piede) {
            expect(b, `${finestra}: manca un pulsante`).toBeTruthy();
            expect(b.className).toContain('h-[30px]');
            expect(b.className).toContain('text-xs');
        }
    });

    test('«Registra l\'approvazione del riparto» fra i gesti chiari apre la sua finestra', async () => {
        monta({ secondarie: [{ chiave: 'riparto', etichetta: 'Registra l\'approvazione del riparto' }, { chiave: 'rifai', etichetta: 'Rifai le scelte' }] });
        await w!.get('[data-azione="riparto"]').trigger('click');

        expect(document.body.querySelector('[data-testid="finestra-riparto"]')).not.toBeNull();
    });
});

describe('un esercizio che sta in due anni (Coda 1243)', () => {
    test('il titolo e la finestra del riparto dicono «dell\'«Esercizio 2025/2026»»', async () => {
        monta({ esercizio: { id: 5, nome: 'Esercizio 2025/2026', il: 'l\'«Esercizio 2025/2026»', anno: 'dell\'«Esercizio 2025/2026»', stato: 'approvato' },
            secondarie: [{ chiave: 'riparto', etichetta: 'Registra l\'approvazione del riparto' }] });
        expect(w!.get('[data-testid="titolo-della-strada"]').text()).toBe('La chiusura dell\'«Esercizio 2025/2026»');
        await w!.findAll('button').find((b) => b.text() === 'Registra l\'approvazione del riparto')!.trigger('click');
        await w!.vm.$nextTick();
        expect(document.body.textContent).toContain('ha approvato lo stato di riparto dell\'«Esercizio 2025/2026». Non cambia una cifra.');
    });
});

describe('le finestre', () => {
    test('«Registra l\'approvazione del riparto» vuole il giorno e manda giorno e numero del verbale', async () => {
        monta({ azione: { tipo: 'finestra', chiave: 'riparto', etichetta: 'Registra l\'approvazione del riparto' } });
        await w!.get('[data-azione="passo-di-adesso"]').trigger('click');

        const conferma = () => document.body.querySelector('[data-azione="conferma-riparto"]') as HTMLButtonElement;
        expect(document.body.querySelector('[data-testid="finestra-riparto"]')).not.toBeNull();
        expect(conferma().disabled).toBe(true);
        await w!.findComponent(CampoGiorno).vm.$emit('update:modelValue', '2027-03-01');
        await w!.vm.$nextTick();
        (document.body.querySelector('[data-testid="campo-verbale-del-riparto"]') as HTMLInputElement).value = '4';
        (document.body.querySelector('[data-testid="campo-verbale-del-riparto"]') as HTMLInputElement).dispatchEvent(new Event('input'));
        await w!.vm.$nextTick();
        conferma().click();

        expect(chiamate.post.at(-1)).toMatchObject({ url: '/r', dati: { data_delibera: '2027-03-01', numero_verbale: '4' } });
    });

    test('«Annulla l\'approvazione» vuole il motivo e dice chi aveva un riporto', async () => {
        monta({ secondarie: [{ chiave: 'annulla', etichetta: 'Annulla l\'approvazione' }], con_un_riporto: [{ nome: 'Bianchi', unita: 'Interno 1' }, { nome: 'Rossi', unita: null }] });
        await w!.get('[data-azione="annulla"]').trigger('click');
        const conferma = () => document.body.querySelector('[data-azione="conferma-annulla"]') as HTMLButtonElement;

        expect(document.body.querySelector('[data-testid="chi-aveva-un-riporto"]')!.textContent).toContain('Bianchi, Interno 1');
        expect(conferma().disabled).toBe(true);
        (document.body.querySelector('[data-motivo="errore_materiale"]') as HTMLButtonElement).click();
        await w!.vm.$nextTick();
        expect(conferma().disabled).toBe(false);
        conferma().click();

        expect(chiamate.post.at(-1)).toMatchObject({ url: '/a', dati: { motivo: 'errore_materiale', nota: null } });
    });

    test('«Blocca» con righe fuori chiede la conferma esplicita; senza, parte subito', async () => {
        monta({ azione: { tipo: 'finestra', chiave: 'blocca', etichetta: 'Blocca' }, con_le_righe_fuori: true, fuori: [{ nome: 'Rossi', unita: 'Interno 2', frase: 'senza una cifra' }] });
        await w!.get('[data-azione="passo-di-adesso"]').trigger('click');
        const conferma = () => document.body.querySelector('[data-azione="conferma-blocca"]') as HTMLButtonElement;

        expect(document.body.querySelector('[data-testid="righe-fuori-del-blocco"]')!.textContent).toContain('Rossi, Interno 2');
        expect(conferma().disabled).toBe(true);
        (document.body.querySelector('[data-testid="conferma-righe-fuori"]') as HTMLInputElement).click();
        await w!.vm.$nextTick();
        conferma().click();
        expect(chiamate.post.at(-1)).toMatchObject({ url: '/b', dati: { con_le_righe_fuori: true } });
    });

    test('un rifiuto del server si legge nella finestra', async () => {
        monta({ azione: { tipo: 'finestra', chiave: 'blocca', etichetta: 'Blocca' } });
        await w!.get('[data-azione="passo-di-adesso"]').trigger('click');
        (document.body.querySelector('[data-azione="conferma-blocca"]') as HTMLButtonElement).click();
        chiamate.post.at(-1)!.opzioni.onError({ rifiuto: 'Il conguaglio non è ancora riportato.' });
        await w!.vm.$nextTick();

        expect(document.body.querySelector('[data-testid="errore"]')!.textContent).toBe('Il conguaglio non è ancora riportato.');
    });
});

describe('lo spazio sotto la scheda', () => {
    test('la scheda è un solo elemento: la classe di chi la mette (mb-3) arriva alla scheda, non si perde con le finestre', () => {
        w = mount(Strada, {
            props: { strada: STRADA } as never, attachTo: document.body, attrs: { class: 'mb-3', 'data-testid': 'strada-sopra-la-tabella' },
            global: { stubs: { CampoGiorno, InputError: true } },
        });

        expect(w.element.tagName).toBe('SECTION');
        expect(w.classes()).toContain('mb-3');
        expect(w.attributes('data-testid')).toBe('strada-sopra-la-tabella');
    });
});

describe('«Manda la stampa del riporto»', () => {
    const INDIRIZZI_DELLA_STAMPA = { opzioni: '/sr/opzioni', anteprima: '/sr/anteprima', invia: '/sr/invia', pdf: '/sr/pdf' };
    const conLaStampa = (altre: Record<string, unknown> = {}) => ({
        secondarie: [{ chiave: 'stampa_riporto', etichetta: 'Manda la stampa del riporto' }, { chiave: 'rifai', etichetta: 'Rifai le scelte' }, { chiave: 'annulla', etichetta: 'Annulla l\'approvazione' }],
        indirizzi: { ...STRADA.indirizzi, stampa_riporto: INDIRIZZI_DELLA_STAMPA }, ...altre,
    });

    test('è un pulsante chiaro fra gli altri, prima di «Rifai le scelte», e apre la sua finestra senza mandare niente', async () => {
        axiosGet.mockReset();
        axiosGet.mockResolvedValueOnce({ data: { oggetto: 'Oggetto', oggetto_di_serie: 'Oggetto', testo_di_serie: 'Testo', indirizzi: ['email'], campi: {}, conteggi: { con_riporto: 2, tutte: 2, a_debito: 2, a_credito: 0, con_email: 2 },
            saldi_senza_piano: 0, quando_senza_piano: 'con le rate del 2027', senza_server_posta: false, tetto_messaggi: null, tetto_fogli: 200 } });
        monta(conLaStampa());

        expect(Array.from(w!.element.querySelectorAll('[data-testid="pulsanti-della-strada"] button')).map((b) => b.getAttribute('data-azione'))).toEqual(['stampa_riporto', 'rifai', 'annulla', null]
            .filter((x) => x !== null));
        expect(w!.get('[data-azione="stampa_riporto"]').text()).toBe('Manda la stampa del riporto');
        expect(w!.get('[data-azione="stampa_riporto"]').classes()).toContain('h-[30px]');
        expect(document.body.querySelector('[data-testid="finestra-stampa-del-riporto"]')).toBeNull();
        await w!.get('[data-azione="stampa_riporto"]').trigger('click');
        await new Promise((r) => setTimeout(r, 0));

        expect(axiosGet).toHaveBeenCalledWith('/sr/opzioni');
        expect(document.body.querySelector('[data-testid="finestra-stampa-del-riporto"]')).not.toBeNull();
        expect(document.body.querySelector('[data-testid="finestra-rifai"]')).toBeNull();
        expect(chiamate.post).toHaveLength(0);
    });

    test('con il riporto rinviato la strada non manda le rotte e la finestra non c\'è', () => {
        monta({ indirizzi: { ...STRADA.indirizzi, stampa_riporto: null } });

        expect(w!.find('[data-azione="stampa_riporto"]').exists()).toBe(false);
        expect(document.body.querySelector('[data-testid="finestra-stampa-del-riporto"]')).toBeNull();
    });

    test('«Annulla l\'approvazione» elenca chi ha già ricevuto la stampa del riporto, e chi l\'ha in coda', async () => {
        monta(conLaStampa({ stampa_riporto_partita: { partita: ['Bianchi', 'Rossi', 'Verdi'], in_coda: ['Neri'] } }));
        await w!.get('[data-azione="annulla"]').trigger('click');

        const riquadro = document.body.querySelector('[data-testid="stampa-del-riporto-gia-partita"]')!;
        expect(riquadro.textContent).toContain('La stampa del riporto è già partita a: Bianchi, Rossi e Verdi.');
        expect(riquadro.textContent).toContain('È in coda per: Neri.');
        expect(riquadro.textContent).toContain('L\'annullamento non la ritira');
    });

    test('«Annulla l\'approvazione» non dice niente della stampa se non è partita a nessuno', async () => {
        monta(conLaStampa({ stampa_riporto_partita: { partita: [], in_coda: [] } }));
        await w!.get('[data-azione="annulla"]').trigger('click');

        expect(document.body.querySelector('[data-testid="stampa-del-riporto-gia-partita"]')).toBeNull();
    });
});
