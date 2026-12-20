// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * La pagina per chi è entrato e non è ancora collegato (compito 7, fase 6; bozza, scena 4): `resources/js/pages/portale/Benvenuto.vue`.
 * Props di `PaginaBenvenuto`. Layout `PortaleLayout` con `conteggi` e senza palazzo; al centro, larga 760 px al massimo:
 * `IntestazionePortale` («Benvenuto, Mario», con «Guida», che apre `GuidaDelBenvenuto`); «Che cosa succede adesso», i tre passi
 * e «Scrivi allo studio» (un `<a>` all'indirizzo `mailto:`); «Intanto, i tuoi dati», in tre gruppi, il documento facoltativo
 * dietro «Aggiungi il documento d'identità», e «Salva i miei dati», che manda i campi dell'anagrafica di oggi. Con i dati veri (la 987 del
 * registro delle decisioni): l'indirizzo di residenza, obbligatorio, in «Chi sei»; chi arriva da un invito legge il nome dei palazzi, senza i tre passi.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { benvenutoDiProva } from '@/lib/portale/casiDiProva';
import type { PaginaBenvenuto } from '@/types/portale';

const richieste = vi.hoisted(() => ({ salva: vi.fn() }));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { name: 'Head', props: ['title'], template: '<div data-head :data-titolo="title" />' },
    Link: { name: 'Link', props: ['href', 'prefetch'], template: '<a data-link :href="href"><slot /></a>' },
}));
vi.mock('@/layouts/PortaleLayout.vue', () => ({
    default: { name: 'PortaleLayout', props: ['conteggi', 'nomePalazzo'], template: '<div data-layout :data-palazzo="String(nomePalazzo)"><slot /></div>' },
}));
vi.mock('@/components/portale/profilo/GuidaDelBenvenuto.vue', () => ({
    default: { name: 'GuidaDelBenvenuto', props: ['open'], emits: ['update:open'], template: '<div data-guida-finta :data-aperta="String(open)" />' },
}));
vi.mock('@/lib/portale/profilo', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/portale/profilo')>()),
    salvaIMieiDati: richieste.salva,
}));

const Benvenuto = (await import('./Benvenuto.vue')).default;
const { giornoInItaliano } = await import('@/lib/portale/posizione');

const monta = (props: PaginaBenvenuto) => mount(Benvenuto, { props: props as never });
const conLeClassi = (e: { classes: () => string[] }, classi: string) => classi.split(/\s+/).every((c) => e.classes().includes(c));
const nero = (e: { classes: () => string[] }) => e.classes().some((c) => /^bg-(primary|slate-900|foreground)$/.test(c));

beforeEach(() => {
    richieste.salva.mockReset();
});

describe('la pagina', () => {
    test('il telaio senza palazzo, il titolo con il nome, al centro larga 760 px; «Guida» apre la sua guida', async () => {
        const w = monta(benvenutoDiProva());

        expect(w.find('[data-layout]').attributes('data-palazzo')).toBe('null');
        expect(w.find('[data-head]').attributes('data-titolo')).toBe('portale.benvenuto.titolo {"nome":"Mario"}');
        expect(conLeClassi(w.find('[data-benvenuto]'), 'mx-auto max-w-[760px]')).toBe(true);
        expect(w.find('[data-intestazione] [data-campo="titolo"]').text()).toBe('portale.benvenuto.titolo {"nome":"Mario"}');
        expect(w.find('[data-intestazione]').text()).toContain('portale.benvenuto.sottotitolo');
        await w.find('[data-azione="guida"]').trigger('click');
        expect(w.find('[data-guida-finta]').attributes('data-aperta')).toBe('true');
        expect(w.findAll('[data-riquadro]').map((r) => r.attributes('data-riquadro'))).toEqual(['adesso', 'dati']);
    });

    test('«Che cosa succede adesso»: i tre passi numerati, i primi due dello studio; la nota con l\'email; «Scrivi allo studio» è un <a> all\'indirizzo email', () => {
        const card = monta(benvenutoDiProva()).find('[data-riquadro="adesso"]');

        expect(conLeClassi(card, 'rounded-xl border bg-card')).toBe(true);
        expect(card.find('h3').text()).toBe('portale.benvenuto.adesso.titolo');
        const passi = card.findAll('[data-passo]');
        expect(passi.map((p) => p.attributes('data-passo'))).toEqual(['studio', 'collega', 'pieno']);
        passi.forEach((p, i) => expect(p.find('.rounded-full').text()).toBe(String(i + 1)));
        expect(passi[0].text()).toContain('portale.benvenuto.adesso.passi.studio.testo');
        expect(passi[1].text()).toContain('portale.benvenuto.adesso.passi.collega.testo');
        expect(card.text()).toContain('portale.benvenuto.adesso.nota {"email":"mario.rossi@email.it"}');
        const scrivi = card.find('a[data-azione="scrivi"]');
        expect(scrivi.attributes('href')).toBe('mailto:segreteria@studio-esempio.it');
        expect(scrivi.attributes('data-link')).toBeUndefined();
        expect(scrivi.text()).toBe('portale.benvenuto.adesso.scrivi');

        expect(monta({ ...benvenutoDiProva(), scrivi_url: null }).find('[data-azione="scrivi"]').exists()).toBe(false);
    });
});

describe('i tuoi dati', () => {
    test('tre gruppi con il titolo piccolo; i campi a due colonne dal telefono grande; l\'aiuto della PEC', () => {
        const card = monta(benvenutoDiProva()).find('[data-riquadro="dati"]');

        expect(card.find('h3').text()).toBe('portale.benvenuto.dati.titolo');
        expect(card.findAll('[data-gruppo]').map((g) => g.attributes('data-gruppo'))).toEqual(['chi', 'come', 'documento']);
        for (const gruppo of ['chi', 'come']) {
            expect(conLeClassi(card.find(`[data-gruppo="${gruppo}"] [data-campi]`), 'grid grid-cols-1 gap-3 sm:grid-cols-2')).toBe(true);
            expect(card.find(`[data-gruppo="${gruppo}"]`).text()).toContain(`portale.benvenuto.dati.gruppi.${gruppo}`);
        }
        const campi = card.findAll('input').map((c) => [c.attributes('data-campo'), c.attributes('type')]);
        expect(campi).toEqual([['nome', 'text'], ['codice_fiscale', 'text'], ['indirizzo', 'text'], ['cellulare', 'tel'], ['pec', 'email']]);
        expect(card.find('[data-campo="indirizzo"]').attributes('placeholder')).toBe('portale.benvenuto.dati.segnaposto.indirizzo');
        expect(card.find('[data-gruppo="chi"]').text()).toContain('portale.benvenuto.dati.indirizzo');
        expect(card.find('[data-campo="indirizzo"]').element.parentElement?.classList.contains('sm:col-span-2')).toBe(true);
        expect((card.find('[data-campo="nome"]').element as HTMLInputElement).value).toBe('Mario Rossi');
        expect(card.find('[data-campo="codice_fiscale"]').attributes('placeholder')).toBe('portale.benvenuto.dati.segnaposto.codice_fiscale');
        expect(card.find('[data-gruppo="come"]').text()).toContain('portale.benvenuto.dati.aiuto_pec');
        const documento = card.find('[data-gruppo="documento"]');
        expect(documento.text()).toContain('portale.benvenuto.dati.gruppi.documento');
        expect(documento.text()).toContain('portale.benvenuto.dati.facoltativo');
    });

    test('il documento è dietro «Aggiungi il documento d\'identità»: il tipo con due scelte, il numero e la scadenza', async () => {
        const w = monta(benvenutoDiProva());
        const aggiungi = w.find('button[data-azione="documento"]');
        expect(aggiungi.attributes('type')).toBe('button');
        expect(aggiungi.text()).toBe('portale.benvenuto.dati.aggiungi_documento');
        expect(w.find('[data-tipo-documento]').exists()).toBe(false);

        await aggiungi.trigger('click');
        expect(w.find('button[data-azione="documento"]').exists()).toBe(false);
        const tipi = w.findAll('button[data-tipo-documento]');
        expect(tipi.map((t) => t.attributes('data-tipo-documento'))).toEqual(['id_card', 'passport']);
        expect(tipi.map((t) => t.attributes('aria-pressed'))).toEqual(['false', 'false']);
        expect(tipi[0].text()).toBe('portale.benvenuto.dati.tipi.id_card');
        expect(w.find('input[data-campo="numero_documento"]').exists()).toBe(true);
        // La scadenza è il campo del giorno del programma (`CampoGiorno`), non quello del browser che scrive «dd/mm/yyyy» (decisione 1547).
        const scadenza = w.find('button#benvenuto-scadenza-documento');
        expect(scadenza.attributes('data-testid')).toBe('scadenza_documento');
        expect(scadenza.text()).toContain('gg/mm/aaaa');
        expect(w.find('input[type="date"]').exists()).toBe(false);
        expect(w.find('label[for="benvenuto-scadenza-documento"]').exists()).toBe(true);
        await tipi[1].trigger('click');
        expect(w.find('[data-tipo-documento="passport"]').attributes('aria-pressed')).toBe('true');
    });

    test('la scadenza scelta nel calendario parte come `aaaa-mm-gg`, il formato che la regola `date|after:today` legge', async () => {
        const props = benvenutoDiProva();
        const w = monta({ ...props, dati: { ...props.dati, indirizzo: 'Via Roma 1, Milano', tipologia_documento: 'id_card', numero_documento: 'CA12345AB' } });
        const campo = w.findComponent({ name: 'CampoGiorno' });
        expect(campo.props('min')).toMatch(/^\d{4}-\d{2}-\d{2}$/);
        campo.vm.$emit('update:modelValue', '2031-05-31');
        await flushPromises();
        expect(w.find('button#benvenuto-scadenza-documento').text()).toContain('31/05/2031');

        await w.find('form[data-modulo="dati"]').trigger('submit');
        await flushPromises();
        expect(richieste.salva.mock.calls.at(-1)![1]).toMatchObject({ tipologia_documento: 'id_card', numero_documento: 'CA12345AB', scadenza_documento: '2031-05-31' });
    });

    test('con un documento già salvato il gruppo è aperto; con i dati salvati, il giorno accanto al pulsante', () => {
        const props = benvenutoDiProva();
        const w = monta({ ...props, dati: { ...props.dati, tipologia_documento: 'passport', numero_documento: 'YA1234567' }, salvati_il: '2026-11-22' });

        expect(w.find('[data-tipo-documento="passport"]').attributes('aria-pressed')).toBe('true');
        expect((w.find('[data-campo="numero_documento"]').element as HTMLInputElement).value).toBe('YA1234567');
        expect(w.find('[data-campo="salvati"]').text()).toBe(`portale.benvenuto.dati.salvati {"giorno":"${giornoInItaliano('2026-11-22')}"}`);
        expect(monta(props).find('[data-campo="salvati"]').exists()).toBe(false);
    });

    test('«Salva i miei dati» nero, spento senza il nome o senza l\'indirizzo; manda i campi di oggi; gli errori sotto i campi', async () => {
        const props = benvenutoDiProva();
        const w = monta(props);
        const salva = () => w.find('button[data-azione="salva"]');
        expect(salva().attributes('type')).toBe('submit');
        expect(salva().text()).toBe('portale.benvenuto.dati.salva');
        expect(nero(salva())).toBe(true);
        await w.find('[data-campo="nome"]').setValue('  ');
        expect(salva().attributes('disabled')).toBeDefined();
        await w.find('[data-campo="nome"]').setValue('Mario Rossi');
        await w.find('[data-campo="pec"]').setValue('mario.rossi@pec.it');
        expect(salva().attributes('disabled')).toBeDefined();
        await w.find('[data-campo="indirizzo"]').setValue('Via Roma 1, Milano');
        expect(salva().attributes('disabled')).toBeUndefined();

        richieste.salva.mockImplementationOnce((_u: string, _d: unknown, o: { onError: (e: Record<string, string>) => void; onFinish?: () => void }) => {
            o.onError({ pec: 'Non è un indirizzo email.' });
            o.onFinish?.();
        });
        await w.find('form[data-modulo="dati"]').trigger('submit');
        await flushPromises();
        expect(richieste.salva.mock.calls[0].slice(0, 2)).toEqual([props.salva_url, {
            nome: 'Mario Rossi', indirizzo: 'Via Roma 1, Milano', codice_fiscale: '', cellulare: '', pec: 'mario.rossi@pec.it', tipologia_documento: null, numero_documento: '', scadenza_documento: '',
        }]);
        expect(w.find('[data-errore="pec"]').text()).toBe('Non è un indirizzo email.');
        expect(w.find('[data-errore="pec"]').classes()).toContain('text-destructive');
    });
});

describe('chi arriva da un invito', () => {
    test('legge il nome dei palazzi, senza i tre passi; il testo e il pulsante dicono che dopo il salvataggio entra nel portale', () => {
        const w = monta({ ...benvenutoDiProva(), invito_per: ['Condominio Aurora', 'Condominio Zefiro'] });

        expect(w.find('[data-intestazione]').text()).toContain('portale.benvenuto.sottotitolo_invito {"palazzi":"Condominio Aurora, Condominio Zefiro"}');
        expect(w.findAll('[data-riquadro]').map((r) => r.attributes('data-riquadro'))).toEqual(['dati']);
        expect(w.find('[data-riquadro="dati"]').text()).toContain('portale.benvenuto.dati.testo_invito');
        expect(w.find('[data-riquadro="dati"] h3').text()).toBe('portale.benvenuto.dati.titolo_breve');
        expect(w.find('button[data-azione="salva"]').text()).toBe('portale.benvenuto.dati.salva_invito');
    });
});

describe('chi è stato scollegato da un palazzo', () => {
    test('legge i palazzi di prima e che cosa resta: l\'agenda con le sue rate, le pagine del palazzo al nuovo collegamento; niente tre passi', () => {
        const w = monta({ ...benvenutoDiProva(), scollegato_da: ['Condominio Aurora'] });

        expect(w.find('[data-intestazione]').text()).toContain('portale.benvenuto.sottotitolo_scollegato {"palazzi":"Condominio Aurora"}');
        expect(w.findAll('[data-riquadro]').map((r) => r.attributes('data-riquadro'))).toEqual(['resta', 'dati']);
        const resta = w.find('[data-riquadro="resta"]');
        expect(resta.find('h3').text()).toBe('portale.benvenuto.resta.titolo');
        expect(resta.findAll('[data-voce]').map((v) => v.attributes('data-voce'))).toEqual(['agenda', 'palazzo']);
        const agenda = resta.find('[data-azione="agenda"]');
        expect(agenda.attributes('data-link')).toBeDefined();
        expect(agenda.attributes('href')).toBe('/user/eventi');
        expect(agenda.text()).toBe('portale.benvenuto.resta.apri_agenda');
        expect(resta.text()).toContain('portale.benvenuto.resta.nota');
        expect(resta.find('a[data-azione="scrivi"]').attributes('href')).toBe('mailto:segreteria@studio-esempio.it');
        const dati = w.find('[data-riquadro="dati"]');
        expect(dati.find('h3').text()).toBe('portale.benvenuto.dati.titolo_breve');
        expect(dati.text()).toContain('portale.benvenuto.dati.testo_scollegato');
        expect(w.find('button[data-azione="salva"]').text()).toBe('portale.benvenuto.dati.salva');
    });

    test('con un invito accettato vince l\'invito', () => {
        const w = monta({ ...benvenutoDiProva(), invito_per: ['Condominio Borea'], scollegato_da: ['Condominio Aurora'] });

        expect(w.findAll('[data-riquadro]').map((r) => r.attributes('data-riquadro'))).toEqual(['dati']);
        expect(w.find('[data-intestazione]').text()).toContain('portale.benvenuto.sottotitolo_invito');
    });
});
