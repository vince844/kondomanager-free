// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 1247 — il cassetto «Chi ha avuto questa unità»: l'esito di ciò che si fa lì si legge lì (l'avviso della pagina gli sta dietro), i giorni senza titolare,
 * la copia autentica detta una volta sola, il dettaglio tecnico in parole, la strada verso «Anagrafiche» quando è in sola lettura.
 *
 * Che cosa NON copre: il server (`Beta6_113StoricoDeiPassaggiTest`) e lo scorrimento vero del cassetto, che qui è uno stub.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { router } from '@inertiajs/core';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));

import TitolaritaSheet from './TitolaritaSheet.vue';

(globalThis as any).route = (n: string) => `/${n}`;

const COPIA = 'Copia autentica del titolo ricevuta il 20 dicembre 2026: da quel giorno la liberazione verso il condominio per i contributi successivi vale per Venditore Ugo.';

function passaggio(extra: Record<string, unknown> = {}): any {
    return {
        id: 7, tipo_passaggio: 'vendita', sottotipo: null, decorrenza: '2026-05-01', decorrenza_a_parole: 'dal 1 maggio 2026', registrato_il: '28 settembre 2026',
        uscente: 'Venditore Ugo', entrante: 'Acquirente Elsa', estremi_titolo: null, copia_autentica_il: null, copia_autentica_a_parole: null,
        copia_autentica_attesa: false, documento_url: null, pertinenze: [],
        conguaglio: { stato: 'proposto', importo: 548, importo_formattato: '€ 5,48', applicato: false, nota: null, nota_annullamento: null, annullato_il: null },
        obbligati: ['Venditore Ugo resta obbligato per le rate già emesse.'], ordinaria: null, nota: null,
        annullato: false, annullato_il: null, annullato_da: null, nota_annullamento: null,
        annullabile: { si: true, motivo: null, avvisi: [], effetti: ['Le righe di titolarità scritte dal passaggio tornano come prima.'] },
        ...extra,
    };
}

const riga = (extra: Record<string, unknown> = {}): any => ({
    id: 1, anagrafica: { id: 1, nome: 'Bice Viola', codice_fiscale: null }, tipologia: 'nuda_proprietario', diritto: 'Proprietà', quota: '33.33', attivo: true,
    data_inizio: '2026-03-01', data_fine: '2026-12-14', in_corso: false, futuro: false, periodo: 'dal 1 marzo 2026 al 14 dicembre 2026', durata: '9 mesi', note: null, subentro: null, ...extra,
});

function monta(p: any[], storico: Record<string, unknown> = {}, props: Record<string, unknown> = { condominioId: 18, immobileId: 24 }) {
    return mount(TitolaritaSheet, {
        props: { open: true, unita: 'Interno 1', storico: { passaggi: 1, annullati: 0, periodi_chiusi: 0, righe: [], gruppi: [{ diritto: 'Proprietà', righe: [] }], subentri: p, ...storico }, ...props } as any,
        global: {
            stubs: {
                Sheet: { template: '<div><slot /></div>' }, SheetContent: { template: '<div><slot /></div>' }, SheetHeader: { template: '<div><slot /></div>' },
                SheetTitle: { template: '<div><slot /></div>' }, SheetDescription: { template: '<div><slot /></div>' },
                Accordion: { template: '<div><slot /></div>' }, AccordionItem: { template: '<div><slot /></div>' },
                AccordionTrigger: { template: '<div><slot /></div>' }, AccordionContent: { template: '<div><slot /></div>' },
                Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
                Input: { props: ['modelValue'], emits: ['update:modelValue'], template: '<input :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />' },
            },
            mocks: { route: (n: string) => `/${n}` },
        },
    });
}

const esito = (w: ReturnType<typeof monta>) => w.find('[data-testid="esito-storico"]');

describe('TitolaritaSheet — Coda 1247', () => {
    afterEach(() => vi.restoreAllMocks());

    test('annullato il passaggio, l\'esito si legge nel cassetto finché non lo si chiude', async () => {
        let opzioni: Record<string, any> = {};
        vi.spyOn(router, 'delete').mockImplementation(((_u: string, o: Record<string, any>) => { opzioni = o; }) as any);
        const w = monta([passaggio()]);
        expect(esito(w).exists()).toBe(false);
        await w.findAll('button').find((b) => b.text() === 'Annulla il passaggio…')!.trigger('click');
        await w.findAll('input').find((i) => (i.attributes('placeholder') ?? '').startsWith('Perché lo annulli'))!.setValue('Data del rogito sbagliata');
        await w.find('form').trigger('submit');
        opzioni.onSuccess({ props: { flash: { message: { type: 'warning', message: 'Passaggio annullato. Il piano «Rate 2026» va ricalcolato.' } } } });
        await w.vm.$nextTick();
        expect(esito(w).text()).toContain('Passaggio annullato. Il piano «Rate 2026» va ricalcolato.');
        expect(esito(w).attributes('role')).toBe('status');

        await esito(w).find('button').trigger('click');
        expect(esito(w).exists()).toBe(false);
    });

    test('anche la copia autentica registrata dal cassetto; riaperto il cassetto, l\'esito di prima non c\'è più', async () => {
        let opzioni: Record<string, any> = {};
        vi.spyOn(router, 'patch').mockImplementation(((_u: string, _d: unknown, o: Record<string, any>) => { opzioni = o; }) as any);
        const w = monta([passaggio({ copia_autentica_attesa: true })]);
        await w.findAll('button').find((b) => b.text().startsWith('Ho ricevuto la copia autentica'))!.trigger('click');
        await w.find('input').setValue('2026-12-20');
        await w.find('form').trigger('submit');
        opzioni.onSuccess({ props: { flash: { message: { type: 'success', message: 'Copia autentica registrata.' } } } });
        await w.vm.$nextTick();
        expect(esito(w).text()).toContain('Copia autentica registrata.');

        await w.setProps({ open: false });
        await w.setProps({ open: true });
        expect(esito(w).exists()).toBe(false);
    });

    test('il sottotitolo è una frase intera anche senza passaggi registrati', () => {
        expect(monta([], { passaggi: 0, periodi_chiusi: 1 }).text()).toContain('C\'è un periodo chiuso e nessun passaggio registrato con «Registra passaggio».');
        expect(monta([], { passaggi: 0, periodi_chiusi: 2 }).text()).toContain('Ci sono 2 periodi chiusi e nessun passaggio registrato con «Registra passaggio».');
        expect(monta([passaggio({ annullato: true, annullato_il: '22 dicembre 2026' })], { passaggi: 0, periodi_chiusi: 1 }).text())
            .toContain('C\'è un periodo chiuso e nessun passaggio in vigore. Uno annullato, qui sotto.');
    });

    test('una copia autentica con una data prima dell\'atto si segnala mentre la si scrive, senza fermare', async () => {
        const w = monta([passaggio({ copia_autentica_attesa: true, decorrenza: '2026-01-01', data_atto: '2025-10-01' })]);
        await w.findAll('button').find((b) => b.text().startsWith('Ho ricevuto la copia autentica'))!.trigger('click');
        await w.find('input').setValue('2025-09-01');
        expect(w.find('[data-testid="copia-prima-dell-atto"]').text()).toBe('È un giorno prima dell\'atto (01/10/2025): controlla la data.');
        expect(w.findAll('button').find((b) => b.text() === 'Registra')!.attributes('disabled')).toBeUndefined();

        // Dopo l'atto, anche se prima del giorno in cui vale nei conti, va bene.
        await w.find('input').setValue('2025-10-20');
        expect(w.find('[data-testid="copia-prima-dell-atto"]').exists()).toBe(false);
    });

    test('i giorni senza titolare si leggono sopra i periodi', () => {
        const frase = 'Il 15 dicembre 2026 l\'unità non ha nessun titolare: la spesa di quel giorno non si chiede a nessuno.';
        const w = monta([], { giorni_senza_titolare: [{ dal: '2026-12-15', al: '2026-12-15', giorni: 1, frase }] });
        expect(w.findAll('[data-testid="giorni-senza-titolare"]').map((e) => e.text())).toEqual([frase]);
        expect(monta([]).find('[data-testid="giorni-senza-titolare"]').exists()).toBe(false);
    });

    test('la copia autentica ricevuta si dice una volta sola, anche su un passaggio annullato', () => {
        const volte = (w: ReturnType<typeof monta>) => w.text().split('Copia autentica del titolo ricevuta il 20 dicembre 2026').length - 1;
        const con = { copia_autentica_il: '2026-12-20', copia_autentica_a_parole: 'il 20 dicembre 2026', obbligati: [COPIA] };
        expect(volte(monta([passaggio(con)]))).toBe(1);
        expect(volte(monta([passaggio({ ...con, annullato: true, annullato_il: '22 dicembre 2026' })]))).toBe(1);
        expect(volte(monta([passaggio({ ...con, obbligati: [] })]))).toBe(1);
    });

    test('il dettaglio tecnico ha i ruoli in parole, le date italiane e la quota con la virgola', () => {
        const w = monta([], { righe: [riga(), riga({ id: 2, data_fine: null })] });
        const righe = w.findAll('tbody tr').map((r) => r.findAll('td').map((c) => c.text().replace(/\u00a0/g, ' ')));
        expect(righe).toEqual([['1', 'nudo proprietario', '33,33 %', '01/03/2026', '14/12/2026', 'sì'], ['2', 'nudo proprietario', '33,33 %', '01/03/2026', '—', 'sì']]);
    });

    test('prima del badge «2 passaggi insieme» c\'è uno spazio, anche per chi copia il testo o lo ascolta', () => {
        const parte = (id: number, uscente: string) => ({ id, uscente, quota: 50, conguaglio: passaggio().conguaglio, fermate: [] });
        const w = monta([passaggio({ insieme: { passaggi: [parte(7, 'Ada'), parte(8, 'Bice')], quota_entrante: 100 } })]);
        expect(w.find('[data-testid="badge-insieme"]').element.parentElement!.textContent).toMatch(/dal 1 maggio 2026\s+2 passaggi insieme/);
    });

    test('in sola lettura il cassetto dice dove si annulla; dalla scheda «Anagrafiche» no', () => {
        const w = monta([passaggio()], {}, { urlAnagrafiche: '/unita/24/anagrafiche' });
        const strada = w.find('[data-testid="strada-anagrafiche"]');
        expect(strada.text()).toBe('Per annullare un passaggio o registrare la copia autentica apri la scheda «Anagrafiche».');
        expect(strada.find('a').attributes('href')).toBe('/unita/24/anagrafiche');
        expect(monta([passaggio()]).find('[data-testid="strada-anagrafiche"]').exists()).toBe(false);
    });
});
