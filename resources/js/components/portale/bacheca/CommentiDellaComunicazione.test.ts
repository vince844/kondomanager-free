// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * I commenti di una comunicazione (compito 4, fase 6; bozza, scene 2, 4 e 5):
 * `resources/js/components/portale/bacheca/CommentiDellaComunicazione.vue`.
 *
 * Props: `discussione: DiscussioneDellaComunicazione | null`, `oggi: string`.
 * - Con `discussione === null` non rende niente.
 * - `[data-riquadro="commenti"]`: titolo e sottotitolo secondo `tipo` (`tutti` vs `con_lo_studio`), `aperta`, `moderata`.
 * - Ogni commento `[data-commento="<id>"]`: sigla `[data-sigla]`, autore `[data-campo="autore"]` (solo il nome, «Tu» per i tuoi,
 *   «Lo studio» per lo studio), quando `[data-campo="quando"]` (`oggi_alle` se `giorno === oggi && ora`, altrimenti `giornoCorto`),
 *   testo `[data-campo="testo"]`.
 * - Il tuo commento in attesa ha `[data-tuo]`, sfondo `bg-muted`, badge `[data-commento-in-attesa]` (`classiDelBadge('attenzione')`),
 *   nota `[data-campo="solo-tu"]`, `button[data-azione="modifica-commento"]` (apre `textarea[data-campo="testo-modificato"]`,
 *   `button[data-azione="salva-commento"]` -> `modificaCommento`, `button[data-azione="annulla-modifica"]`),
 *   `button[data-azione="elimina"]` (apre `FinestraConfermaEliminazione` `[data-finestra="conferma-elimina-commento"]` -> `eliminaCommento`).
 * - Modulo `[data-modulo="commento"]`: con `!aperta` solo `[data-campo="chiusi"]` senza textarea; con `manda_url`
 *   `textarea[data-campo="commento"]`, nota `[data-campo="chi-lo-vede"]`, `button[data-azione="manda"]` -> `mandaCommento`.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { OGGI_DELLA_BACHECA, comunicazioneDelCaso } from '@/lib/portale/casiDiProva';
import { classiDelBadge } from '@/lib/portale/casa';

const richieste = vi.hoisted(() => ({ manda: vi.fn(), modifica: vi.fn(), elimina: vi.fn() }));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) =>
        `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@/lib/portale/bacheca', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/portale/bacheca')>()),
    mandaCommento: richieste.manda,
    modificaCommento: richieste.modifica,
    eliminaCommento: richieste.elimina,
}));
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const CommentiDellaComunicazione = (await import('./CommentiDellaComunicazione.vue')).default;
const conLeClassi = (e: { classes: () => string[] }, classi: string) => classi.split(/\s+/).every((c) => e.classes().includes(c));
const aspetta = async () => {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();
};

beforeEach(() => {
    richieste.manda.mockReset();
    richieste.modifica.mockReset();
    richieste.elimina.mockReset();
});
afterEach(() => {
    document.body.innerHTML = '';
});

describe('CommentiDellaComunicazione', () => {
    test('con discussione null non rende niente', () => {
        const w = mount(CommentiDellaComunicazione, { props: { discussione: null, oggi: OGGI_DELLA_BACHECA } });

        expect(w.find('[data-riquadro="commenti"]').exists()).toBe(false);
        expect(w.html().replace(/<!--[\s\S]*?-->/g, '').trim()).toBe('');
    });

    test('aperta e moderata: solo il nome degli altri, tuo commento in attesa nella nuvoletta ambra, modifica ed elimina con finestra del compito 5', async () => {
        const scheda = comunicazioneDelCaso('con_assemblea', 991001);
        const w = mount(CommentiDellaComunicazione, {
            props: { discussione: scheda.discussione, oggi: OGGI_DELLA_BACHECA },
            attachTo: document.body,
        });

        const card = w.find('[data-riquadro="commenti"]');
        expect(card.text()).toContain('portale.bacheca.commenti_card.titolo');
        // 3 pubblicati (il tuo in attesa non si conta nei pubblicati).
        expect(card.text()).toContain('portale.bacheca.commenti_card.quanti_moderati#3');

        const lucia = card.find('[data-commento="991201"]');
        expect(lucia.find('[data-campo="autore"]').text()).toBe('Lucia Bianchi');
        expect(lucia.text()).not.toContain('scala');
        expect(lucia.text()).not.toContain('Via Roma');

        const studio = card.find('[data-commento="991202"]');
        expect(studio.find('[data-campo="autore"]').text()).toBe('portale.bacheca.commenti_card.lo_studio');

        const tuo = card.find('[data-commento="991204"]');
        expect(tuo.attributes('data-tuo')).toBeDefined();
        expect(tuo.attributes('data-stato-commento')).toBe('in_attesa');
        // La nuvoletta dello studio: ambra tratteggiata per il tuo in attesa, azzurra per uno pubblicato (Vincenzo, 19/12).
        expect(tuo.find('[data-corpo-commento]').classes()).toEqual(expect.arrayContaining(['border-dashed', 'bg-amber-50']));
        expect(studio.find('[data-corpo-commento]').classes()).toEqual(expect.arrayContaining(['bg-sky-50']));
        expect(tuo.find('[data-codina]').exists()).toBe(true);
        expect(tuo.find('[data-campo="autore"]').text()).toBe('portale.bacheca.commenti_card.tu');
        expect(tuo.find('[data-campo="quando"]').text()).toContain('portale.bacheca.commenti_card.oggi_alle {"ora":"18:02"}');
        const badgeAttesa = tuo.find('[data-commento-in-attesa]');
        expect(badgeAttesa.text()).toBe('portale.bacheca.commenti_card.in_attesa');
        expect(conLeClassi(badgeAttesa, classiDelBadge('attenzione'))).toBe(true);
        expect(tuo.find('[data-campo="solo-tu"]').text()).toBe('portale.bacheca.commenti_card.solo_tu');

        // Modifica del tuo commento.
        await tuo.find('button[data-azione="modifica-commento"]').trigger('click');
        const area = tuo.find('textarea[data-campo="testo-modificato"]');
        expect((area.element as HTMLTextAreaElement).value).toBe('Il ponteggio coprirà anche il balcone del secondo piano?');
        await area.setValue('Il ponteggio copre anche il secondo piano?');
        await tuo.find('button[data-azione="salva-commento"]').trigger('click');
        expect(richieste.modifica).toHaveBeenCalledWith(
            '/user/commenti/991204',
            'Il ponteggio copre anche il secondo piano?',
            expect.any(Object),
        );
        // Finito il salvataggio, «Annulla» si può premere di nuovo.
        richieste.modifica.mock.calls[0][2].onFinish?.();
        await w.vm.$nextTick();
        await tuo.find('button[data-azione="annulla-modifica"]').trigger('click');

        // Elimina con conferma nella finestra del compito 5.
        await tuo.find('button[data-azione="elimina"]').trigger('click');
        await aspetta();
        const finestra = document.body.querySelector('[data-finestra="conferma-elimina-commento"]') as HTMLElement;
        expect(finestra).not.toBeNull();
        expect(richieste.elimina).not.toHaveBeenCalled();
        (finestra.querySelector('[data-azione="conferma-elimina"]') as HTMLElement).click();
        await aspetta();
        expect(richieste.elimina).toHaveBeenCalledWith('/user/commenti/991204', expect.any(Object));

        // Invio di un commento nuovo.
        const modulo = card.find('[data-modulo="commento"]');
        // Chiuso, il campo è la riga tratteggiata «Scrivi un commento…»; un clic lo apre.
        expect(modulo.find('textarea').exists()).toBe(false);
        expect(modulo.find('[data-azione="scrivi-commento"]').text()).toBe('portale.bacheca.commenti_card.scrivi');
        await modulo.find('[data-azione="scrivi-commento"]').trigger('click');
        expect(modulo.find('[data-campo="chi-lo-vede"]').text()).toBe('portale.bacheca.commenti_card.chi_lo_vede_moderati');
        await modulo.find('textarea[data-campo="commento"]').setValue('Quando cominciano i lavori?');
        await modulo.trigger('submit');
        expect(richieste.manda).toHaveBeenCalledWith(
            '/user/comunicazioni/991001/commenti',
            'Quando cominciano i lavori?',
            expect.any(Object),
        );
    });

    test('chiusa con commenti: mostra i commenti e la riga chiusi, senza il campo per scrivere', () => {
        const scheda = comunicazioneDelCaso('con_assemblea', 991004);
        const w = mount(CommentiDellaComunicazione, { props: { discussione: scheda.discussione, oggi: OGGI_DELLA_BACHECA } });

        const card = w.find('[data-riquadro="commenti"]');
        expect(card.text()).toContain('portale.bacheca.commenti_card.quanti_chiusi#2');
        expect(card.findAll('[data-commento]')).toHaveLength(2);
        expect(card.find('[data-campo="chiusi"]').text()).toBe('portale.bacheca.commenti_card.chiusi');
        expect(card.find('textarea[data-campo="commento"]').exists()).toBe(false);
    });

    test('«Con lo studio»: titolo, descrizione, segnaposto e nota dedicati', async () => {
        const scheda = comunicazioneDelCaso('con_assemblea', 991006);
        const w = mount(CommentiDellaComunicazione, { props: { discussione: scheda.discussione, oggi: OGGI_DELLA_BACHECA } });

        const card = w.find('[data-riquadro="commenti"]');
        expect(card.text()).toContain('portale.bacheca.con_lo_studio.titolo');
        expect(card.text()).toContain('portale.bacheca.con_lo_studio.descrizione');
        expect(card.find('[data-azione="scrivi-commento"]').text()).toBe('portale.bacheca.con_lo_studio.scrivi');
        await card.find('[data-azione="scrivi-commento"]').trigger('click');
        expect(card.find('textarea[data-campo="commento"]').attributes('placeholder')).toBe('portale.bacheca.con_lo_studio.scrivi');
        expect(card.find('[data-campo="chi-lo-vede"]').text()).toBe('portale.bacheca.con_lo_studio.chi_lo_legge');
    });
});
