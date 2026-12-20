// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * I tre gesti dello studio sul portale (tappa 15, decisione 684): accendere è un clic e va al server con `acceso`; spegnere apre la finestra del motivo, e
 * senza motivo non parte niente; chi non può (manca «Gestisce le assemblee», o il verbale non è registrato) vede il perché e l'interruttore spento.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import type { StatoDelPortale } from '@/types/assemblee';

const inertia = vi.hoisted(() => ({ patch: vi.fn() }));
vi.mock('@inertiajs/vue3', () => ({ router: inertia }));
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Interruttore = (await import('./InterruttoreDelPortale.vue')).default;
const Scheda = (await import('./PortaleDelleAssemblee.vue')).default;

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; inertia.patch.mockReset(); });

const stato = (piu: Partial<StatoDelPortale> = {}): StatoDelPortale => ({ acceso: false, adesso: 'nel portale i convocati non la vedono.', si_puo: true, perche: null,
    rotta: '/a/1/convocazione/nel-portale', ...piu });
const monta = (s: StatoDelPortale) => mount(Interruttore, { attachTo: document.body, props: { titolo: 'Mostra l\'assemblea ai convocati', stato: s, togliere: 'Togli l\'assemblea dal portale',
    conseguenza: 'Non la vedono più.', ricarica: ['convocazione'], prova: 'portale-mostra' } });
const nelDialogo = <T extends Element = HTMLElement>(selettore: string) => document.body.querySelector<T>(selettore);

describe('l\'interruttore del portale', () => {
    test('acceso con un clic: va al server con acceso vero, senza motivo', async () => {
        w = monta(stato());
        expect(w.text()).toContain('Adesso: nel portale i convocati non la vedono.');
        await w.find('[data-testid="portale-mostra-interruttore"]').trigger('click');
        expect(inertia.patch).toHaveBeenCalledTimes(1);
        expect(inertia.patch.mock.calls[0][0]).toBe('/a/1/convocazione/nel-portale');
        expect(inertia.patch.mock.calls[0][1]).toEqual({ acceso: true });
        expect(inertia.patch.mock.calls[0][2].only).toEqual(['convocazione']);
    });

    test('spegnere apre la finestra: senza motivo non parte niente, con il motivo va al server', async () => {
        w = monta(stato({ acceso: true, adesso: 'i convocati la vedono nel portale dal 19/12/2026.' }));
        await w.find('[data-testid="portale-mostra-interruttore"]').trigger('click');
        await flushPromises();
        expect(inertia.patch).not.toHaveBeenCalled();
        expect(nelDialogo('[data-testid="portale-mostra-finestra"]')).not.toBeNull();

        nelDialogo<HTMLButtonElement>('[data-testid="portale-mostra-conferma"]')!.click();
        await flushPromises();
        expect(inertia.patch).not.toHaveBeenCalled();
        expect(nelDialogo('[data-testid="portale-mostra-errore-finestra"]')?.textContent).toContain('Scrivi perché lo togli');

        const campo = nelDialogo<HTMLTextAreaElement>('[data-testid="portale-mostra-motivo"]')!;
        campo.value = 'Va riconvocata con altre date.';
        campo.dispatchEvent(new Event('input'));
        await flushPromises();
        nelDialogo<HTMLButtonElement>('[data-testid="portale-mostra-conferma"]')!.click();
        await flushPromises();
        expect(inertia.patch).toHaveBeenCalledTimes(1);
        expect(inertia.patch.mock.calls[0][1]).toEqual({ acceso: false, motivo: 'Va riconvocata con altre date.' });
    });

    test('chi non può cambiare vede il perché e non manda niente', async () => {
        w = monta(stato({ si_puo: false, perche: 'Serve «Gestisce le assemblee».' }));
        expect(w.text()).toContain('Serve «Gestisce le assemblee».');
        await w.find('[data-testid="portale-mostra-interruttore"]').trigger('click');
        expect(inertia.patch).not.toHaveBeenCalled();
    });
});

describe('la card del passo «Convocazione»', () => {
    test('le due righe: l\'assemblea nel portale e le deleghe, ognuna con la sua rotta', async () => {
        w = mount(Scheda, { attachTo: document.body, props: { portale: {
            mostra: stato(),
            deleghe: stato({ acceso: true, adesso: 'i convocati danno la delega dal portale.', rotta: '/a/1/convocazione/deleghe-dal-portale' }),
        } } });
        expect(w.text()).toContain('Mostra l\'assemblea ai convocati');
        expect(w.text()).toContain('Deleghe dal portale');
        await w.find('[data-testid="portale-mostra-interruttore"]').trigger('click');
        expect(inertia.patch.mock.calls[0][0]).toBe('/a/1/convocazione/nel-portale');
        await w.find('[data-testid="portale-deleghe-interruttore"]').trigger('click');
        await flushPromises();
        expect(nelDialogo('[data-testid="portale-deleghe-finestra"]')).not.toBeNull();
    });
});

describe('«Come si firmano» le deleghe dal portale (decisione 1541)', () => {
    const conFirma = (piu: Partial<StatoDelPortale> = {}) => mount(Scheda, { attachTo: document.body, props: { portale: {
        mostra: stato(),
        deleghe: stato({ acceso: true, adesso: 'i convocati danno la delega dal portale.', rotta: '/a/1/convocazione/deleghe-dal-portale', solo_a_mano: false,
            firma_adesso: 'il condòmino sceglie.', firma_rotta: '/a/1/convocazione/firma-delle-deleghe', ...piu }),
    } } });

    test('di serie «Con l\'accesso o a mano»; «Solo a mano» manda il PATCH, lo stesso valore no', async () => {
        w = conFirma();
        expect(w.find('[data-testid="portale-firma-tutte"]').attributes('aria-pressed')).toBe('true');
        expect(w.find('[data-testid="portale-firma-adesso"]').text()).toBe('Adesso: il condòmino sceglie.');
        await w.find('[data-testid="portale-firma-tutte"]').trigger('click');
        expect(inertia.patch).not.toHaveBeenCalled();
        await w.find('[data-testid="portale-firma-mano"]').trigger('click');
        expect(inertia.patch.mock.calls[0][0]).toBe('/a/1/convocazione/firma-delle-deleghe');
        expect(inertia.patch.mock.calls[0][1]).toEqual({ solo_a_mano: true });
    });

    test('con le deleghe spente la scelta non c\'è; chi non può cambiare la vede spenta', async () => {
        w = conFirma({ acceso: false });
        expect(w.find('[data-testid="portale-firma"]').exists()).toBe(false);
        w.unmount();
        w = conFirma({ si_puo: false, perche: 'Serve «Gestisce le assemblee».' });
        expect(w.find('[data-testid="portale-firma-mano"]').attributes('disabled')).toBeDefined();
        await w.find('[data-testid="portale-firma-mano"]').trigger('click');
        expect(inertia.patch).not.toHaveBeenCalled();
    });
});
