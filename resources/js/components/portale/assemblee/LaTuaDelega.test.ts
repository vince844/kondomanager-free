// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * «La tua delega» e «Il verbale» nella colonna di destra (tappa 15): `components/portale/assemblee/LaTuaDelega.vue` e `IlVerbale.vue`.
 *
 * - La frase della delega che non si cambia più dice perché, con la parola del server; per l'assemblea annullata il badge non resta verde.
 * - «Revoca» che non passa (la sala si è aperta nel frattempo): la conferma si riapre con l'errore `delega` del server.
 * - Il verbale per chi è convocato solo per alcuni punti: la frase che lo manda allo studio, senza «Apri» né «Scarica».
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { assembleaDiProva } from '@/lib/portale/casiDiProva';
import type { DelegaDellaPersona, VerbaleNelPortale } from '@/types/portale';

const richieste = vi.hoisted(() => ({ revoca: vi.fn() }));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@/components/ConfirmDialog.vue', () => ({
    default: {
        name: 'ConfirmDialog',
        props: ['modelValue', 'title', 'description', 'confirmText', 'cancelText', 'loading', 'loadingText', 'disabled', 'size'],
        emits: ['update:modelValue', 'confirm'],
        // Come quella vera: il pulsante di conferma chiude la finestra, poi manda «confirm».
        template:
            '<div data-conferma-finta :data-aperta="modelValue"><slot /><button data-conferma-ok :disabled="disabled" @click="$emit(\'update:modelValue\', false); $emit(\'confirm\')" /></div>',
    },
}));
vi.mock('@/lib/portale/delega', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/portale/delega')>()),
    revocaLaDelega: richieste.revoca,
}));

const LaTuaDelega = (await import('./LaTuaDelega.vue')).default;
const IlVerbale = (await import('./IlVerbale.vue')).default;

const ricevuta = (altro: Partial<DelegaDellaPersona> = {}): DelegaDellaPersona => ({
    ...assembleaDiProva(990801).delega!,
    stato: 'ricevuta',
    delegato: 'Lucia Bianchi',
    firma: 'accesso',
    mandata_il: '2026-11-21 18:32',
    revoca_url: '/user/assemblee/990801/delega',
    ...altro,
});
/** Le opzioni della visita che il componente passa alla revoca. */
type Opzioni = { onSuccess?: () => void; onError?: (e: Record<string, string>) => void; onFinish?: () => void };
const monta = (delega: DelegaDellaPersona) => mount(LaTuaDelega, { props: { delega, punti: 3 } });

beforeEach(() => richieste.revoca.mockReset());

describe('la delega che non si cambia più', () => {
    test.each(['cominciata', 'passata', 'spenta', 'annullata', 'deserta', 'tenuta'] as const)('«%s»: la sua frase, nessun pulsante', (perche) => {
        const w = monta(ricevuta({ modificabile: false, chiusa: perche, revoca_url: null }));
        const frase = w.find('[data-campo="chiusa"]');
        expect(frase.text()).toBe(`portale.delega.chiusa.${perche}`);
        expect(frase.attributes('data-chiusa')).toBe(perche);
        expect(w.find('[data-azione="delega"]').exists()).toBe(false);
        expect(w.find('[data-azione="revoca"]').exists()).toBe(false);
    });

    test('modificabile: nessuna frase', () => {
        expect(monta(ricevuta()).find('[data-campo="chiusa"]').exists()).toBe(false);
    });

    test('assemblea annullata: il badge dice «Non serve più» e non è verde; il motivo del rifiuto non si mostra più', () => {
        const w = monta(ricevuta({ modificabile: false, chiusa: 'annullata', revoca_url: null }));
        const badge = w.find('[data-stato-delega]');
        expect(badge.text()).toBe('portale.delega.stati.annullata');
        expect(badge.classes().join(' ')).not.toMatch(/emerald/);
        const rifiutata = monta(ricevuta({ stato: 'non_accettata', motivo: 'quinto', modificabile: false, chiusa: 'annullata', revoca_url: null }));
        expect(rifiutata.find('[data-campo="motivo"]').exists()).toBe(false);
    });

    test('assemblea tenuta: la delega che valeva resta «Ricevuta dallo studio», in verde', () => {
        const badge = monta(ricevuta({ modificabile: false, chiusa: 'tenuta', revoca_url: null })).find('[data-stato-delega]');
        expect(badge.text()).toBe('portale.delega.stati.ricevuta');
        expect(badge.classes().join(' ')).toMatch(/emerald/);
    });
});

describe('«Revoca» che non passa', () => {
    test('la conferma si riapre con l\'errore del server; a una nuova apertura l\'errore non c\'è più', async () => {
        richieste.revoca.mockImplementation((_url: string, opzioni: Opzioni = {}) => {
            opzioni.onError?.({ delega: 'La delega non si può più dare né cambiare.' });
            opzioni.onFinish?.();
        });
        const w = monta(ricevuta());
        await w.find('[data-azione="revoca"]').trigger('click');
        expect(w.find('[data-conferma-finta]').attributes('data-aperta')).toBe('true');
        expect(w.find('[data-errore="delega"]').exists()).toBe(false);

        await w.find('[data-conferma-ok]').trigger('click');
        await flushPromises();
        expect(richieste.revoca).toHaveBeenCalledWith('/user/assemblee/990801/delega', expect.any(Object));
        expect(w.find('[data-conferma-finta]').attributes('data-aperta')).toBe('true');
        expect(w.find('[data-errore="delega"]').text()).toBe('La delega non si può più dare né cambiare.');

        w.findComponent({ name: 'ConfirmDialog' }).vm.$emit('update:modelValue', false);
        await flushPromises();
        await w.find('[data-azione="revoca"]').trigger('click');
        expect(w.find('[data-errore="delega"]').exists()).toBe(false);
    });

    test('senza la parola `delega` nell\'errore: la frase generale', async () => {
        richieste.revoca.mockImplementation((_url: string, opzioni: Opzioni = {}) => opzioni.onError?.({}));
        const w = monta(ricevuta());
        await w.find('[data-azione="revoca"]').trigger('click');
        await w.find('[data-conferma-ok]').trigger('click');
        await flushPromises();
        expect(w.find('[data-errore="delega"]').text()).toBe('portale.delega.errori.generico');
    });

    test('se passa la conferma resta chiusa, senza errore', async () => {
        richieste.revoca.mockImplementation((_url: string, opzioni: Opzioni = {}) => opzioni.onSuccess?.());
        const w = monta(ricevuta());
        await w.find('[data-azione="revoca"]').trigger('click');
        await w.find('[data-conferma-ok]').trigger('click');
        await flushPromises();
        expect(w.find('[data-conferma-finta]').attributes('data-aperta')).toBe('false');
        expect(w.find('[data-errore="delega"]').exists()).toBe(false);
    });
});

describe('il verbale', () => {
    const verbale = (altro: Partial<VerbaleNelPortale> = {}): VerbaleNelPortale => ({
        registrato_il: '2026-10-27',
        numero: '8',
        impronta: '7c1d…90ab',
        per_alcuni_punti: false,
        apri_url: '/user/assemblee/990803/verbale/pdf',
        scarica_url: '/user/assemblee/990803/verbale/scarica',
        ...altro,
    });

    test('convocato per tutti i punti: la copia con l\'impronta, «Apri» e «Scarica»', () => {
        const w = mount(IlVerbale, { props: { verbale: verbale() } });
        expect(w.find('[data-campo="copia"]').text()).toContain('portale.assemblee.verbale.copia');
        expect(w.find('[data-azione="apri-verbale"]').attributes('href')).toBe('/user/assemblee/990803/verbale/pdf');
        expect(w.find('[data-azione="scarica-verbale"]').exists()).toBe(true);
        expect(w.find('[data-campo="per-alcuni-punti"]').exists()).toBe(false);
    });

    test('convocato solo per alcuni punti: giorno e numero, la frase che manda allo studio, nessun pulsante', () => {
        const w = mount(IlVerbale, { props: { verbale: verbale({ per_alcuni_punti: true, apri_url: null, scarica_url: null }) } });
        expect(w.find('[data-campo="copia"]').text()).toContain('portale.assemblee.verbale.breve');
        expect(w.find('[data-campo="per-alcuni-punti"]').text()).toBe('portale.assemblee.verbale.per_alcuni_punti');
        expect(w.find('[data-azione="apri-verbale"]').exists()).toBe(false);
        expect(w.find('[data-azione="scarica-verbale"]').exists()).toBe(false);
    });
});

describe('i pulsanti e i file della delega (decisione 1541)', () => {
    test('piccoli e su una riga: «Cambia», «Revoca», «Scarica»; sotto i 24rem le parole brevi, sopra quelle intere', () => {
        const w = monta(ricevuta({ delega_url: '/user/assemblee/990801/delega/file?delega=1' }));
        const fila = w.find('[data-azioni]');
        expect(fila.classes()).toContain('flex');
        expect(fila.element.parentElement!.className).toContain('@container');
        expect(fila.findAll('[data-azione]').map((b) => b.attributes('data-azione'))).toEqual(['delega', 'revoca', 'scarica-delega']);
        expect(fila.find('[data-azione="delega"]').classes()).toContain('h-7');
        const scarica = fila.find('[data-azione="scarica-delega"]');
        expect(scarica.attributes('aria-label')).toBe('portale.delega.scarica');
        expect(scarica.find('.\\@sm\\:hidden').text()).toBe('portale.delega.scarica_breve');
        // Data, non si scarica da firmare: non serve più.
        expect(w.find('[data-azione="scarica-da-firmare"]').exists()).toBe(false);
    });

    test('prima di darla, se lo studio accetta la firma a mano: «Scarica da firmare»; con «Solo con l\'accesso» no', () => {
        const nonData = (firme: ('accesso' | 'mano')[]) =>
            monta(ricevuta({ stato: 'non_data', delegato: null, firma: null, mandata_il: null, revoca_url: null, firme, modulo_url: '/user/assemblee/990801/delega/modulo' }));
        expect(nonData(['accesso', 'mano']).find('[data-azione="scarica-da-firmare"]').attributes('href')).toBe('/user/assemblee/990801/delega/modulo');
        expect(nonData(['mano']).find('[data-azione="scarica-da-firmare"]').exists()).toBe(true);
        expect(nonData(['accesso']).find('[data-azione="scarica-da-firmare"]').exists()).toBe(false);
    });

    test('l\'email al delegato: la riga lo dice, solo quando è partita', () => {
        expect(monta(ricevuta({ email_al_delegato: true })).find('[data-campo="email-mandata"]').text()).toContain('portale.delega.email_mandata {"delegato":"Lucia Bianchi"}');
        expect(monta(ricevuta({ email_al_delegato: false })).find('[data-campo="email-mandata"]').exists()).toBe(false);
    });

    test('il delegato ha spento «Aggiornamento delega» (decisione 1554): non «Mandata per email», ma che la trova nel portale; senza portale, niente', () => {
        const nelPortale = monta(ricevuta({ email_al_delegato: false, nel_portale_del_delegato: true }));
        expect(nelPortale.find('[data-campo="email-mandata"]').exists()).toBe(false);
        expect(nelPortale.find('[data-campo="nel-portale"]').text()).toBe('portale.delega.nel_portale {"delegato":"Lucia Bianchi"}');
        // Con l'email partita vale la riga dell'email; una delega non accettata non dice né l'una né l'altra.
        expect(monta(ricevuta({ email_al_delegato: true, nel_portale_del_delegato: true })).find('[data-campo="nel-portale"]').exists()).toBe(false);
        expect(monta(ricevuta({ stato: 'non_accettata', nel_portale_del_delegato: true })).find('[data-campo="nel-portale"]').exists()).toBe(false);
        expect(monta(ricevuta({ email_al_delegato: false, nel_portale_del_delegato: false })).find('[data-campo="nel-portale"]').exists()).toBe(false);
    });
});
