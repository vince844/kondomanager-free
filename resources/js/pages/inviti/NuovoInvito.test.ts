// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il modulo «Nuovo invito» (decisioni 949 e 950).
 *
 * - Gli indirizzi sono etichette: Invio o l'uscita dal campo ne aggiungono uno, lo stesso indirizzo non entra due volte, e
 *   Invio non manda il modulo.
 * - Il pulsante in basso dice «Invia invito» o «Invia N inviti»; il riquadro «L'invito» conta indirizzi e condomini.
 * - I condomini scelti partono come `codice_identificativo`, a `inviti.store`.
 * - L'errore di un singolo indirizzo (`emails.1`) si vede sotto il campo.
 *
 * Il server è provato in `tests/Feature/Users/InvitiTest.php`.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

const moduli = vi.hoisted(() => ({ ultimo: null as null | Record<string, any> }));

vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const { reactive: reattivo } = await import('vue');

    return {
        ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
        Head: { render: () => null },
        usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: ['Crea utenti'] } } } }),
        useForm: (dati: Record<string, unknown>) => {
            const iniziali = JSON.parse(JSON.stringify(dati));
            const modulo: Record<string, any> = reattivo({
                ...dati,
                errors: {} as Record<string, string | undefined>,
                processing: false,
                post: vi.fn(),
                reset: vi.fn(() => Object.assign(modulo, JSON.parse(JSON.stringify(iniziali)))),
                clearErrors: vi.fn((...chiavi: string[]) => {
                    for (const chiave of chiavi) delete modulo.errors[chiave];
                }),
            });
            moduli.ultimo = modulo;

            return modulo;
        },
    };
});

const route = (nome: string) => `/${nome}`;
(globalThis as Record<string, unknown>).route = route;

const NuovoInvito = (await import('./NuovoInvito.vue')).default;

const passa = { template: '<div><slot /></div>' };

function monta() {
    return mount(NuovoInvito as never, {
        props: {
            buildings: [
                { id: 7, nome: 'Le Betulle', codice_identificativo: 'BET' },
                { id: 16, nome: 'Condominio Aurora', codice_identificativo: 'AUR' },
            ],
        } as never,
        attachTo: document.body,
        global: {
            mocks: { route },
            stubs: {
                AppLayout: passa,
                UtentiGuide: true,
                Link: { props: ['href'], template: '<a :href="href" v-bind="$attrs"><slot /></a>' },
                MenuFiltroMultiSelect: {
                    props: ['modelValue', 'options'],
                    emits: ['update:modelValue'],
                    template:
                        '<div data-menu-condomini><button v-for="o in options" :key="o.value" type="button" :data-condominio="o.value" @click="$emit(\'update:modelValue\', [...modelValue, o.value])">{{ o.label }}</button></div>',
                },
            },
        },
    });
}

const modulo = () => moduli.ultimo as Record<string, any>;
const indirizzi = (pagina: ReturnType<typeof monta>) => pagina.findAll('[data-indirizzo]').map((e) => e.text().trim());

async function scrivi(pagina: ReturnType<typeof monta>, indirizzo: string, come: 'invio' | 'uscita' = 'invio') {
    const campo = pagina.find('[data-campo="nuovo-indirizzo"]');
    (campo.element as HTMLInputElement).value = indirizzo;
    await campo.trigger('input');
    await campo.trigger(come === 'invio' ? 'keydown.enter' : 'blur');
    await flushPromises();
}

beforeEach(() => {
    moduli.ultimo = null;
    document.body.innerHTML = '';
});

describe('Nuovo invito — gli indirizzi come etichette', () => {
    test('Invio aggiunge l\'indirizzo come etichetta e svuota il campo', async () => {
        const pagina = monta();
        await scrivi(pagina, 'mario.rossi@esempio.it');
        expect(modulo().emails).toEqual(['mario.rossi@esempio.it']);
        expect(indirizzi(pagina)).toEqual(['mario.rossi@esempio.it']);
        expect((pagina.find('[data-campo="nuovo-indirizzo"]').element as HTMLInputElement).value).toBe('');
    });

    test('l\'uscita dal campo aggiunge l\'indirizzo scritto', async () => {
        const pagina = monta();
        await scrivi(pagina, 'giulia.bianchi@esempio.it', 'uscita');
        expect(modulo().emails).toEqual(['giulia.bianchi@esempio.it']);
    });

    test('lo stesso indirizzo non entra due volte', async () => {
        const pagina = monta();
        await scrivi(pagina, 'mario.rossi@esempio.it');
        await scrivi(pagina, 'mario.rossi@esempio.it');
        expect(modulo().emails).toEqual(['mario.rossi@esempio.it']);
    });

    test('Invio nel campo non manda il modulo: il tasto si ferma lì', async () => {
        const pagina = monta();
        const campo = pagina.find('[data-campo="nuovo-indirizzo"]').element as HTMLInputElement;
        campo.value = 'mario.rossi@esempio.it';
        // Il browser manda il modulo con Invio solo se nessuno ha fermato il tasto.
        const tasto = new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true });
        campo.dispatchEvent(tasto);
        await flushPromises();
        expect(tasto.defaultPrevented).toBe(true);
        expect(modulo().post).not.toHaveBeenCalled();
    });
});

describe('Nuovo invito — il pulsante e il riquadro «L\'invito»', () => {
    test('con un indirizzo il pulsante dice «Invia invito», con due «Invia 2 inviti»', async () => {
        const pagina = monta();
        expect(pagina.find('[data-azione="invia-basso"]').text()).toBe('Invia invito');
        await scrivi(pagina, 'mario.rossi@esempio.it');
        expect(pagina.find('[data-azione="invia-basso"]').text()).toBe('Invia invito');
        await scrivi(pagina, 'giulia.bianchi@esempio.it');
        expect(pagina.find('[data-azione="invia-basso"]').text()).toBe('Invia 2 inviti');
        expect(pagina.find('[data-azione="invia-mobile"]').text()).toBe('Invia 2 inviti');
    });

    test('il riquadro conta gli indirizzi e i condomini scelti', async () => {
        const pagina = monta();
        expect(pagina.find('[data-riepilogo="indirizzi"]').text()).toBe('0 indirizzi');
        await scrivi(pagina, 'mario.rossi@esempio.it');
        expect(pagina.find('[data-riepilogo="indirizzi"]').text()).toBe('1 indirizzo');
        await pagina.find('[data-condominio="AUR"]').trigger('click');
        expect(pagina.find('[data-riepilogo="condomini"]').text()).toBe('1');
        expect(pagina.find('[data-riepilogo-invito]').text()).toContain('tre giorni');
    });

    test('«Indietro all\'elenco» e «Annulla» portano all\'elenco degli inviti; «Guida» c\'è', () => {
        const pagina = monta();
        expect(pagina.find('[data-azione="torna-elenco"]').attributes('href')).toBe('/inviti.index');
        expect(pagina.find('[data-azione="annulla-basso"]').attributes('href')).toBe('/inviti.index');
        expect(pagina.find('[data-azione="guida"]').exists()).toBe(true);
    });
});

describe('Nuovo invito — che cosa si manda', () => {
    test('gli indirizzi e i codici dei condomini scelti vanno a `inviti.store`', async () => {
        const pagina = monta();
        await scrivi(pagina, 'mario.rossi@esempio.it');
        await pagina.find('[data-condominio="BET"]').trigger('click');
        await pagina.find('form').trigger('submit');

        expect(modulo().post).toHaveBeenCalledTimes(1);
        expect(modulo().post.mock.calls[0][0]).toBe('/inviti.store');
        expect(modulo().emails).toEqual(['mario.rossi@esempio.it']);
        expect(modulo().buildings).toEqual(['BET']);
    });

    test('i condomini del menu sono in ordine di nome, con il codice come valore', () => {
        const voci = monta().findAll('[data-condominio]').map((b) => [b.attributes('data-condominio'), b.text()]);
        expect(voci).toEqual([
            ['AUR', 'Condominio Aurora'],
            ['BET', 'Le Betulle'],
        ]);
    });

    test('l\'errore di un singolo indirizzo si vede sotto il campo, e se ne va quando gli indirizzi cambiano', async () => {
        const pagina = monta();
        await scrivi(pagina, 'mario.rossi@esempio.it');
        await scrivi(pagina, 'gia.invitato@esempio.it');
        modulo().errors['emails.1'] = 'C\'è già un invito per gia.invitato@esempio.it.';
        await flushPromises();
        expect(pagina.findAll('[data-errore="indirizzo"]').map((e) => e.text())).toEqual(['C\'è già un invito per gia.invitato@esempio.it.']);

        await scrivi(pagina, 'anna.verdi@esempio.it');
        expect(modulo().errors['emails.1']).toBeUndefined();
    });
});
