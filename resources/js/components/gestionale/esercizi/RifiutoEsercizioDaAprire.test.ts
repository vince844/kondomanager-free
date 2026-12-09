// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il rifiuto «apri il 2027» (decisioni 1095 e 1125), uguale in ogni pagina che registra: la frase del server sotto `errors.esercizio_da_aprire`, in
 * ambra, con il pulsante nero «Apri il 2027» che porta all'apertura e, finita, riporta alla pagina (`?ritorno=`). I dati del pulsante arrivano nel flash
 * `esercizio_da_aprire` (`{ da_aprire, dal, al }`). Prima del giorno dopo la fine dell'in corso l'apertura non si fa (1094): il pulsante è spento e
 * dice da quando. Il riepilogo degli errori del modulo non ripete la frase.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';

const pagina = vi.hoisted(() => ({ url: '/admin/gestionale/12/movimenti/incassi/create', props: { flash: {} as Record<string, unknown> } }));
vi.mock('@inertiajs/vue3', () => ({
    Link: { props: ['href'], template: '<a :href="href" v-bind="$attrs"><slot /></a>' },
    usePage: () => pagina,
}));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generatePath: (p: string, v: Record<string, unknown>) => `/admin/${p}`.replace(':condominio', String(v.condominio)) }) }));
const oggi = vi.hoisted(() => ({ giorno: '2027-01-05' }));
vi.mock('@/lib/giorno', async (originale) => ({ ...(await originale<typeof import('@/lib/giorno')>()), oggiLocale: () => oggi.giorno }));

const Rifiuto = (await import('./RifiutoEsercizioDaAprire.vue')).default;
const FormErrorSummary = (await import('@/components/FormErrorSummary.vue')).default;

const FRASE = 'Il 04/01/2027 non cade in nessun esercizio: il 2026 è finito il 31/12/2026. Apri il 2027 e registra di nuovo.';
const PULSANTE = { da_aprire: '2027', dal: '2027-01-01', al: '2027-12-31' };

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; pagina.props.flash = {}; oggi.giorno = '2027-01-05'; });

const monta = (props: Record<string, unknown>) => (w = mount(Rifiuto, { props: { condominioId: 12, ...props } as never }));

describe('il rifiuto «apri il 2027»', () => {
    test('senza la frase non c\'è niente', () => {
        expect(monta({ errore: null }).find('[data-testid="rifiuto-esercizio-da-aprire"]').exists()).toBe(false);
        expect(monta({ errore: '' }).html()).toBe('<!--v-if-->');
    });

    test('la frase in ambra e il pulsante nero «Apri il 2027» dal flash, che porta all\'apertura e poi torna alla pagina', () => {
        pagina.props.flash = { esercizio_da_aprire: PULSANTE };
        const r = monta({ errore: FRASE });
        const riquadro = r.get('[data-testid="rifiuto-esercizio-da-aprire"]');
        expect(riquadro.text()).toContain(FRASE);
        expect(riquadro.classes().join(' ')).toContain('bg-amber-50');
        const pulsante = r.get('[data-testid="apri-esercizio"]');
        expect(pulsante.text()).toBe('Apri il 2027');
        expect(pulsante.attributes('href')).toBe(
            `/admin/gestionale/12/esercizi/apertura?ritorno=${encodeURIComponent('/admin/gestionale/12/movimenti/incassi/create')}`);
        expect(pulsante.classes().join(' ')).toContain('h-[30px]');
    });

    test('per un anno che sta in due anni il pulsante dice i due anni', () => {
        const r = monta({ errore: FRASE, pulsante: { da_aprire: '2027/2028', dal: '2026-11-01', al: '2027-10-31' } });
        expect(r.get('[data-testid="apri-esercizio"]').text()).toBe('Apri il 2027/2028');
    });

    test('i dati passati dalla pagina valgono più del flash, e il ritorno si può dire', () => {
        pagina.props.flash = { esercizio_da_aprire: { da_aprire: '2030', dal: '2030-01-01', al: '2030-12-31' } };
        const r = monta({ errore: FRASE, pulsante: PULSANTE, ritorno: '/admin/gestionale/12/movimenti/pagamenti' });
        expect(r.get('[data-testid="apri-esercizio"]').text()).toBe('Apri il 2027');
        expect(r.get('[data-testid="apri-esercizio"]').attributes('href')).toContain(`ritorno=${encodeURIComponent('/admin/gestionale/12/movimenti/pagamenti')}`);
    });

    test('prima del primo giorno del nuovo esercizio il pulsante è spento e dice da quando (decisione 1094)', () => {
        oggi.giorno = '2026-12-07';
        const r = monta({ errore: FRASE, pulsante: PULSANTE });
        const spento = r.get('[data-testid="apri-esercizio"]');
        expect(spento.element.tagName).toBe('BUTTON');
        expect(spento.attributes('disabled')).toBeDefined();
        expect(spento.text()).toBe('Apri il 2027 dal 01/01/2027');
        expect(r.text()).toContain('L\'apertura del 2027 si fa dal 01/01/2027, il giorno dopo la fine dell\'esercizio in corso.');
    });

    test('senza i dati del pulsante resta l\'azione, con il nome generico', () => {
        const r = monta({ errore: FRASE });
        expect(r.get('[data-testid="apri-esercizio"]').text()).toBe('Apri il nuovo esercizio');
        expect(r.get('[data-testid="apri-esercizio"]').element.tagName).toBe('A');
    });
});

describe('il ritorno dopo l\'apertura: la riga verde', () => {
    const APERTO = { aperto: 'Esercizio 2026/2027', terminato: 'Esercizio 2025/2026' };
    const VERDE = 'L\'«Esercizio 2026/2027» è aperto e l\'«Esercizio 2025/2026» è terminato: registra di nuovo.';

    test('con il flash `esercizio_aperto` e senza errore il componente dice che il nuovo è aperto, in verde, senza pulsante', () => {
        pagina.props.flash = { esercizio_aperto: APERTO };
        const r = monta({ errore: null });
        const riga = r.get('[data-testid="esercizio-aperto"]');
        expect(riga.text()).toBe(VERDE);
        expect(riga.classes().join(' ')).toContain('bg-emerald-50');
        expect(riga.attributes('role')).toBe('status');
        expect(r.find('[data-testid="rifiuto-esercizio-da-aprire"]').exists()).toBe(false);
        expect(r.find('[data-testid="apri-esercizio"]').exists()).toBe(false);
    });

    test('con un rifiuto nuovo vale il rifiuto: il riquadro ambra al posto della riga verde', () => {
        pagina.props.flash = { esercizio_aperto: APERTO };
        const r = monta({ errore: FRASE });
        expect(r.find('[data-testid="esercizio-aperto"]').exists()).toBe(false);
        expect(r.get('[data-testid="rifiuto-esercizio-da-aprire"]').text()).toContain(FRASE);
    });

    test('dentro una finestra (`solo-rifiuto`) la riga verde non si ripete: la dice la pagina', () => {
        pagina.props.flash = { esercizio_aperto: APERTO };
        expect(monta({ errore: null, soloRifiuto: true }).html()).toBe('<!--v-if-->');
    });

    test('partito dall\'ultimo esercizio, che resta com\'è (decisione 1219): nessun terminato, solo «è aperto»', () => {
        pagina.props.flash = { esercizio_aperto: { ...APERTO, terminato: null } };
        expect(monta({ errore: null }).get('[data-testid="esercizio-aperto"]').text()).toBe('L\'«Esercizio 2026/2027» è aperto: registra di nuovo.');
    });

    test('i nomi come li scrive il server: un nome senza «Esercizio» lo dice', () => {
        pagina.props.flash = { esercizio_aperto: { aperto: '2027', terminato: '2026' } };
        expect(monta({ errore: null }).get('[data-testid="esercizio-aperto"]').text())
            .toBe('L\'esercizio «2027» è aperto e l\'esercizio «2026» è terminato: registra di nuovo.');
    });

    test('con l\'indirizzo del riepilogo (decisione 1154) la riga verde ha «Scarica il riepilogo», che apre il PDF in un\'altra scheda', () => {
        pagina.props.flash = { esercizio_aperto: { ...APERTO, riepilogo: '/admin/gestionale/12/esercizi/31/riepilogo-apertura' } };
        const riga = monta({ errore: null }).get('[data-testid="esercizio-aperto"]');
        const link = riga.get('[data-testid="scarica-riepilogo"]');
        expect(link.element.tagName).toBe('A');
        expect(link.text()).toBe('Scarica il riepilogo');
        expect(link.attributes('href')).toBe('/admin/gestionale/12/esercizi/31/riepilogo-apertura');
        expect(link.attributes('target')).toBe('_blank');
        // La frase resta la stessa; il collegamento le sta accanto (lo spazio è quello della riga, non del testo).
        expect(riga.find('span').text()).toBe(VERDE);
    });

    test('con l\'indirizzo del nuovo piano rate (decisione 1170) la riga verde ha «Crea il piano rate del 2027», un collegamento da 30 px', () => {
        pagina.props.flash = { esercizio_aperto: { ...APERTO, riepilogo: '/r', piano_rate: '/admin/gestionale/12/esercizi/31/piani-rate/create?gestione_id=5', anni: '2027' } };
        const pulsante = monta({ errore: null }).get('[data-testid="esercizio-aperto"]').get('[data-testid="crea-piano-rate"]');
        expect(pulsante.element.tagName).toBe('A');
        expect(pulsante.text()).toBe('Crea il piano rate del 2027');
        expect(pulsante.attributes('href')).toBe('/admin/gestionale/12/esercizi/31/piani-rate/create?gestione_id=5');
        expect(pulsante.classes()).toEqual(expect.arrayContaining(['h-[30px]', 'bg-neutral-950']));
    });

    test('senza l\'indirizzo del piano rate nel flash il pulsante non c\'è', () => {
        pagina.props.flash = { esercizio_aperto: { ...APERTO, riepilogo: '/r' } };
        expect(monta({ errore: null }).find('[data-testid="crea-piano-rate"]').exists()).toBe(false);
    });

    test('senza l\'indirizzo del riepilogo la riga verde non ha il collegamento', () => {
        pagina.props.flash = { esercizio_aperto: { ...APERTO, riepilogo: null } };
        expect(monta({ errore: null }).find('[data-testid="scarica-riepilogo"]').exists()).toBe(false);
    });

    test('senza il flash, e con un flash vuoto, niente', () => {
        expect(monta({ errore: null }).html()).toBe('<!--v-if-->');
        pagina.props.flash = { esercizio_aperto: null };
        expect(monta({ errore: null }).html()).toBe('<!--v-if-->');
    });
});

describe('il riepilogo degli errori del modulo', () => {
    test('non ripete la frase del rifiuto, che ha il suo riquadro con il pulsante', () => {
        const r = mount(FormErrorSummary, { props: { errors: { esercizio_da_aprire: FRASE, importo: 'L\'importo è obbligatorio.' } } });
        expect(r.text()).not.toContain(FRASE);
        expect(r.text()).toContain('L\'importo è obbligatorio.');
        expect(r.text()).toContain('1 campo da correggere');
        r.unmount();
    });

    test('con il solo rifiuto il riepilogo non compare', () => {
        const r = mount(FormErrorSummary, { props: { errors: { esercizio_da_aprire: FRASE } } });
        expect(r.find('[role="alert"]').exists()).toBe(false);
        r.unmount();
    });
});
