// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * I due componenti della conservazione (1.12.0-beta.13, §11 e decisione 550), montati nelle pagine del registro:
 *  - `ConservazioneDelRegistro`: carica da sé lo stato e dice la durata, la frase e la sospensione; con `cambia` (il registro dello studio) e solo
 *    all'amministratore, «Cambia» apre la finestra con il menu 10 / 15 / 20 anni, «Adesso: …», i condomini eliminati con la cancellazione sospesa e
 *    «Salva la durata» solo se la scelta cambia; nel registro del condominio la card com'era, senza «Cambia».
 *  - `SospensioneDellaCancellazione`: «Sospendi la cancellazione» con il motivo obbligatorio; da sospesa, «Cancellazione sospesa» con lo stato a parole e
 *    «Togli la sospensione», anche lei con il motivo; a chi non è amministratore, solo lo stato.
 * Le regole delle pagine: nessuna scritta sotto i 12 pixel, nessuna pillola, nessun bordo spesso a sinistra, nessun `<select>`, nessun `v-html`.
 *
 * Che cosa non copre: le rotte (le prova `ConservazioneESospensioneTest.php`); il menu aperto a video e il tema scuro; il montaggio nelle pagine del
 * registro (lo prova `RegistroDelleModifiche.test.ts`).
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import MenuFiltroSelect from '@/components/MenuFiltroSelect.vue';

(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const rete = vi.hoisted(() => ({
    get: vi.fn(),
    put: vi.fn(),
    post: vi.fn(),
    delete: vi.fn(),
}));
vi.mock('axios', () => ({ default: rete }));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (nome: string) => `admin.${nome}`, hasPermission: () => true }) }));
(globalThis as unknown as { route: unknown }).route = (nome: string, p?: Record<string, unknown>) => `/${nome}${p && Object.keys(p).length ? '?' + new URLSearchParams(p as Record<string, string>).toString() : ''}`;

const Conservazione = (await import('./ConservazioneDelRegistro.vue')).default;
const Sospensione = (await import('./SospensioneDellaCancellazione.vue')).default;

const STATO = { anni: 10, scelte: [10, 15, 20], adesso: '10 anni', frase: 'le righe del 2026 si tolgono da sole nel 2036', puo_cambiare: true };

let w: VueWrapper | null = null;
beforeEach(() => { Object.values(rete).forEach((f) => f.mockReset()); });
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; });

const testo = () => document.body.textContent?.replace(/\s+/g, ' ') ?? '';

describe('la durata delle righe', () => {
    /** Lo stato e, per l'amministratore con «Cambia», l'elenco dei condomini eliminati con la cancellazione sospesa. */
    const conStato = (stato: Record<string, unknown>, eliminati: unknown[] = []) =>
        rete.get.mockImplementation((url: string) => Promise.resolve({ data: url.includes('eliminati') ? { sospensioni: eliminati } : stato }));
    const nellaPagina = (testid: string) => document.querySelector<HTMLElement>(`[data-testid="${testid}"]`);
    const apri = async () => {
        await w!.find('[data-testid="cambia-durata"]').trigger('click');
        await flushPromises();
    };
    const scegli = async (anni: string) => {
        w!.findComponent(MenuFiltroSelect).vm.$emit('update:modelValue', anni);
        await flushPromises();
    };

    test('con «Cambia» (il registro dello studio): la card dice la durata; la finestra ha il menu su 10 anni, «Adesso: 10 anni», «Salva la durata» spento finché la scelta non cambia', async () => {
        conStato(STATO);
        rete.put.mockResolvedValue({ data: { ...STATO, anni: 15, adesso: '15 anni', frase: 'le righe del 2026 si tolgono da sole nel 2041' } });
        w = mount(Conservazione, { props: { cambia: true }, attachTo: document.body });
        await flushPromises();

        expect(rete.get).toHaveBeenCalledWith('/admin.registro-modifiche.conservazione.mostra');
        expect(w.find('[data-testid="durata-adesso"]').text()).toBe('10 anni');
        expect(w.text()).toContain('le righe del 2026 si tolgono da sole nel 2036');
        expect(w.find('[data-testid="cambia-durata"]').classes()).toContain('h-[30px]');
        expect(nellaPagina('finestra-durata')).toBeNull();

        await apri();
        const finestra = nellaPagina('finestra-durata')!;
        expect(finestra.textContent).toContain('Per quanto tempo si tengono le righe');
        expect(finestra.textContent).toContain('Le righe più vecchie della durata scelta si tolgono da sole. Il registro non si spegne');
        expect(nellaPagina('adesso')!.textContent).toContain('Adesso: 10 anni.');
        expect((nellaPagina('salva-durata') as HTMLButtonElement).disabled).toBe(true);
        // Il menu dell'elenco delle segnalazioni: le tre durate, con gli anni scritti come valore; i pulsanti del piede alti 30 pixel (decisione 1050 (6)).
        expect((w.findComponent(MenuFiltroSelect).props('options') as Array<{ value: string }>).map((o) => o.value)).toEqual(['10', '15', '20']);
        for (const id of ['annulla-durata', 'salva-durata']) expect(nellaPagina(id)!.className.split(' ')).toContain('h-[30px]');

        await scegli('15');
        expect((nellaPagina('salva-durata') as HTMLButtonElement).disabled).toBe(false);
        nellaPagina('salva-durata')!.click();
        await flushPromises();

        expect(rete.put).toHaveBeenCalledWith('/admin.registro-modifiche.conservazione.cambia', { anni: 15 });
        expect(nellaPagina('finestra-durata')).toBeNull();
        expect(w.find('[data-testid="durata-adesso"]').text()).toBe('15 anni');
        expect(w.find('[data-testid="salvato"]').text()).toBe('Salvato: le righe si tengono 15 anni.');
        expect(w.emitted('cambiata')).toHaveLength(1);
    });

    test('«Annulla» chiude la finestra senza salvare; riaperta, riparte dalla durata salvata', async () => {
        conStato(STATO);
        w = mount(Conservazione, { props: { cambia: true }, attachTo: document.body });
        await flushPromises();
        await apri();
        await scegli('20');
        nellaPagina('annulla-durata')!.click();
        await flushPromises();

        expect(nellaPagina('finestra-durata')).toBeNull();
        expect(rete.put).not.toHaveBeenCalled();
        await apri();
        expect(w.findComponent(MenuFiltroSelect).props('modelValue')).toBe('10');
        expect((nellaPagina('salva-durata') as HTMLButtonElement).disabled).toBe(true);
    });

    test('se il server non salva, il suo messaggio resta nella finestra aperta', async () => {
        conStato(STATO);
        rete.put.mockRejectedValue({ response: { status: 422, data: { errors: { anni: ['La durata non è fra quelle ammesse.'] } } } });
        w = mount(Conservazione, { props: { cambia: true }, attachTo: document.body });
        await flushPromises();
        await apri();
        await scegli('15');
        nellaPagina('salva-durata')!.click();
        await flushPromises();

        expect(nellaPagina('finestra-durata')).not.toBeNull();
        expect(nellaPagina('errore-salvataggio')!.textContent).toContain('La durata non è fra quelle ammesse.');
        expect(w.find('[data-testid="durata-adesso"]').text()).toBe('10 anni');
    });

    test('a chi non è amministratore la card dice la durata, senza «Cambia», e l\'elenco dei condomini eliminati non si chiede', async () => {
        conStato({ ...STATO, puo_cambiare: false });
        w = mount(Conservazione, { props: { cambia: true }, attachTo: document.body });
        await flushPromises();

        expect(w.find('[data-testid="durata-adesso"]').text()).toBe('10 anni');
        expect(w.find('[data-testid="cambia-durata"]').exists()).toBe(false);
        expect(rete.get).toHaveBeenCalledTimes(1);
    });

    test('senza `cambia` (il registro del condominio, com\'era) neanche all\'amministratore c\'è «Cambia»', async () => {
        conStato(STATO);
        w = mount(Conservazione, { props: { forma: 'riquadro', condominioId: 4 }, attachTo: document.body });
        await flushPromises();

        expect(w.find('[data-testid="cambia-durata"]').exists()).toBe(false);
        expect(rete.get).toHaveBeenCalledTimes(1);
    });

    test('con il condominio: la durata, la frase e la cancellazione ferma per tutto lo studio (decisione 558)', async () => {
        rete.get.mockResolvedValue({ data: { ...STATO, sospensione: { dal: '12/03/2035', motivo: 'causa Rossi' },
            sospensioni: [{ condominio_id: 4, nome: 'Via Roma 12', dal: '12/03/2035', motivo: 'causa Rossi', da: 'Andrea Costa', eliminato: false }] } });
        w = mount(Conservazione, { props: { forma: 'riquadro', condominioId: 4 }, attachTo: document.body });
        await flushPromises();

        expect(rete.get).toHaveBeenCalledWith('/admin.registro-modifiche.conservazione.mostra?condominio=4');
        expect(w.find('.text-xl').text()).toBe('10 anni');
        expect(w.text()).toContain('le righe del 2026 si tolgono da sole nel 2036');
        expect(w.find('[data-testid="conservazione-sospesa"]').text())
            .toBe('La cancellazione è ferma per tutto lo studio finché è sospesa Via Roma 12 (dal 12/03/2035: causa Rossi).');
    });

    test('nella finestra la riga «Adesso» dice che la cancellazione è ferma per tutto lo studio (decisione 558)', async () => {
        conStato({ ...STATO, sospensioni: [{ condominio_id: 4, nome: 'Via Roma 12', dal: '03/03/2035', motivo: 'causa Rossi', da: 'Andrea Costa', eliminato: false }] });
        w = mount(Conservazione, { props: { cambia: true }, attachTo: document.body });
        await flushPromises();
        await apri();

        expect(nellaPagina('adesso')!.textContent)
            .toContain('Adesso: 10 anni. La cancellazione è ferma per tutto lo studio finché è sospesa Via Roma 12 (dal 03/03/2035: causa Rossi).');
    });

    test('nella finestra, all\'amministratore, i condomini eliminati con la cancellazione sospesa e «Togli la sospensione» con il motivo', async () => {
        const eliminato = { condominio_id: 9, nome: 'Via Garibaldi 5', dal: '01/02/2035', motivo: 'causa Neri', da: 'Andrea Costa', eliminato: true };
        conStato({ ...STATO, sospensioni: [eliminato] }, [eliminato]);
        rete.delete.mockResolvedValue({ data: { sospensioni: [] } });
        w = mount(Conservazione, { props: { cambia: true }, attachTo: document.body });
        await flushPromises();
        expect(rete.get).toHaveBeenCalledWith('/admin.registro-modifiche.sospensioni.eliminati');

        await apri();
        const riga = nellaPagina('eliminato-9')!;
        expect(riga.textContent).toContain('Via Garibaldi 5');
        expect(riga.textContent?.replace(/\s+/g, ' ')).toContain('sospesa dal 01/02/2035 da Andrea Costa: causa Neri');

        riga.querySelector('button')!.click();
        await flushPromises();
        const modulo = () => [...document.querySelectorAll<HTMLFormElement>('form')].at(-1)!;
        modulo().dispatchEvent(new Event('submit'));
        await flushPromises();
        expect(testo()).toContain('Scrivi perché togli la sospensione.');
        expect(rete.delete).not.toHaveBeenCalled();
        // Il piede della finestra: «Annulla» e la conferma piccoli, alti 30 pixel (decisione 1050 (6)).
        const piede = [...modulo().querySelectorAll('button')];
        expect(piede.map((b) => (b.textContent ?? '').replace(/\s+/g, ' ').trim())).toEqual(expect.arrayContaining(['Annulla']));
        for (const pulsante of piede) expect(pulsante.className.split(' ')).toContain('h-[30px]');

        const campo = document.querySelector<HTMLTextAreaElement>('[data-testid="motivo-eliminato"]')!;
        campo.value = 'causa chiusa';
        campo.dispatchEvent(new Event('input'));
        await flushPromises();
        modulo().dispatchEvent(new Event('submit'));
        await flushPromises();

        expect(rete.delete).toHaveBeenCalledWith('/admin.registro-modifiche.sospensioni.togli?condominio_id=9', { data: { motivo: 'causa chiusa' } });
        expect(nellaPagina('eliminato-9')).toBeNull();
    });

    test('se lo stato non arriva, la card lo dice; nel registro dello studio c\'è «Riprova», in quello del condominio solo la frase, com\'era', async () => {
        rete.get.mockRejectedValueOnce({ response: { status: 500 } }).mockResolvedValue({ data: STATO });
        w = mount(Conservazione, { props: { cambia: true }, attachTo: document.body });
        await flushPromises();

        expect(w.find('[data-testid="conservazione-errore"]').text()).toContain('Non è andata: riprova fra poco.');
        await w.find('[data-testid="conservazione-errore"] button').trigger('click');
        await flushPromises();
        expect(w.find('[data-testid="durata-adesso"]').text()).toBe('10 anni');
        w.unmount();

        rete.get.mockReset();
        rete.get.mockRejectedValue({ response: { status: 500 } });
        w = mount(Conservazione, { props: { forma: 'riquadro', condominioId: 4 }, attachTo: document.body });
        await flushPromises();
        expect(w.find('[data-testid="conservazione-errore"]').text()).toContain('Non è andata: riprova fra poco.');
        expect(w.find('[data-testid="conservazione-errore"] button').exists()).toBe(false);
    });
});

describe('la sospensione della cancellazione', () => {
    const SOSPESA = { sospesa: true, dal: '12/03/2035', motivo: 'causa Rossi, tribunale di Napoli', da: 'Andrea Costa', puo_cambiare: true };
    const NON_SOSPESA = { sospesa: false, dal: null, motivo: null, da: null, puo_cambiare: true };

    test('«Sospendi la cancellazione» chiede il motivo, poi sospende e il pulsante dice «Cancellazione sospesa»', async () => {
        rete.get.mockResolvedValue({ data: NON_SOSPESA });
        rete.post.mockResolvedValue({ data: SOSPESA });
        w = mount(Sospensione, { props: { condominioId: 4, condominioNome: 'Via Roma 12' }, attachTo: document.body });
        await flushPromises();

        expect(rete.get).toHaveBeenCalledWith('/admin.gestionale.registro-modifiche.sospensione.mostra?condominio=4');
        await w.find('[data-testid="sospendi"]').trigger('click');
        await flushPromises();
        expect(testo()).toContain('Le righe del registro di Via Roma 12 restano oltre la durata finché non togli la sospensione');

        document.querySelector<HTMLFormElement>('form')!.dispatchEvent(new Event('submit'));
        await flushPromises();
        expect(testo()).toContain('Scrivi perché sospendi la cancellazione.');
        expect(rete.post).not.toHaveBeenCalled();

        const campo = document.querySelector<HTMLTextAreaElement>('[data-testid="motivo"]')!;
        campo.value = 'causa Rossi, tribunale di Napoli';
        campo.dispatchEvent(new Event('input'));
        await flushPromises();
        document.querySelector<HTMLFormElement>('form')!.dispatchEvent(new Event('submit'));
        await flushPromises();

        expect(rete.post).toHaveBeenCalledWith('/admin.gestionale.registro-modifiche.sospensione.sospendi?condominio=4', { motivo: 'causa Rossi, tribunale di Napoli' });
        expect(w.find('[data-testid="sospesa"]').text()).toBe('Cancellazione sospesa');
        expect(w.emitted('cambiata')).toHaveLength(1);
    });

    test('da sospesa: lo stato a parole, chi l\'ha sospesa, e «Togli la sospensione» con il motivo', async () => {
        rete.get.mockResolvedValue({ data: SOSPESA });
        rete.delete.mockResolvedValue({ data: NON_SOSPESA });
        w = mount(Sospensione, { props: { condominioId: 4 }, attachTo: document.body });
        await flushPromises();

        await w.find('[data-testid="sospesa"]').trigger('click');
        await flushPromises();
        expect(document.querySelector('[data-testid="stato"]')!.textContent!.replace(/\s+/g, ' ').trim())
            .toBe('Cancellazione sospesa dal 12/03/2035: causa Rossi, tribunale di Napoli. Sospesa da Andrea Costa.');
        expect(document.querySelector('[data-testid="conferma"]')!.textContent).toContain('Togli la sospensione');

        const campo = document.querySelector<HTMLTextAreaElement>('[data-testid="motivo"]')!;
        campo.value = 'causa chiusa';
        campo.dispatchEvent(new Event('input'));
        await flushPromises();
        document.querySelector<HTMLFormElement>('form')!.dispatchEvent(new Event('submit'));
        await flushPromises();

        expect(rete.delete).toHaveBeenCalledWith('/admin.gestionale.registro-modifiche.sospensione.togli?condominio=4', { data: { motivo: 'causa chiusa' } });
        expect(w.find('[data-testid="sospendi"]').exists()).toBe(true);
    });

    test('il messaggio del server, se rifiuta', async () => {
        rete.get.mockResolvedValue({ data: NON_SOSPESA });
        rete.post.mockRejectedValue({ response: { status: 422, data: { errors: { motivo: ['La cancellazione è già sospesa dal 12/03/2035.'] } } } });
        w = mount(Sospensione, { props: { condominioId: 4 }, attachTo: document.body });
        await flushPromises();
        await w.find('[data-testid="sospendi"]').trigger('click');
        await flushPromises();
        const campo = document.querySelector<HTMLTextAreaElement>('[data-testid="motivo"]')!;
        campo.value = 'di nuovo';
        campo.dispatchEvent(new Event('input'));
        await flushPromises();
        document.querySelector<HTMLFormElement>('form')!.dispatchEvent(new Event('submit'));
        await flushPromises();

        expect(testo()).toContain('La cancellazione è già sospesa dal 12/03/2035.');
    });

    test('a chi non è amministratore: nessun pulsante se non è sospesa; da sospesa lo stato con «Chiudi», senza «Togli»', async () => {
        rete.get.mockResolvedValue({ data: { ...NON_SOSPESA, puo_cambiare: false } });
        w = mount(Sospensione, { props: { condominioId: 4 }, attachTo: document.body });
        await flushPromises();
        expect(w.find('button').exists()).toBe(false);
        w.unmount();

        rete.get.mockResolvedValue({ data: { ...SOSPESA, puo_cambiare: false } });
        w = mount(Sospensione, { props: { condominioId: 4 }, attachTo: document.body });
        await flushPromises();
        await w.find('[data-testid="sospesa"]').trigger('click');
        await flushPromises();
        expect(document.querySelector('[data-testid="conferma"]')).toBeNull();
        expect(document.querySelector('[data-testid="motivo"]')).toBeNull();
        expect(testo()).toContain('Chiudi');
    });
});

describe('le regole delle pagine', () => {
    test.each(['ConservazioneDelRegistro.vue', 'SospensioneDellaCancellazione.vue'])('%s: niente scritte sotto i 12 pixel, pillole, bordi spessi a sinistra, <select>, v-html', (file) => {
        const sorgente = readFileSync(resolve(__dirname, file), 'utf8');
        expect(sorgente).not.toMatch(/text-\[(\d|10|11)px\]/);
        expect(sorgente).not.toContain('rounded-full');
        expect(sorgente).not.toMatch(/border-l-[2-8]/);
        expect(sorgente).not.toContain('<select');
        expect(sorgente).not.toContain('v-html');
    });
});
