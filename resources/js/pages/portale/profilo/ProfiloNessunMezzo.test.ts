// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * «Il mio profilo» con i dati che il server manda oggi e che i casi di prova non hanno.
 *
 * - **Nessun mezzo (decisione 1476).** Senza PEC, senza indirizzo e senza un mezzo scelto dallo studio, `raggiunge.convocazioni.mezzo`
 *   è `null`: la riga «Le convocazioni delle assemblee» mostra il badge giallo «Nessun mezzo» al posto dell'indirizzo, la frase che chiede
 *   la PEC o l'indirizzo, e nel piede della card c'è «Chiedi una correzione».
 * - **«La mia posizione» che non c'è ancora.** `casa[].posizione_href` è `null` finché la pagina non c'è: il collegamento non si disegna,
 *   e il piede del palazzo, senza le cifre, non c'è.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { profiloDelCaso } from '@/lib/portale/casiDiProva';
import type { PaginaProfilo } from '@/types/portale';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { name: 'Head', props: ['title'], template: '<div data-head />' },
    Link: { name: 'Link', props: ['href', 'prefetch'], template: '<a data-link :href="href"><slot /></a>' },
    usePage: () => ({ props: { auth: { user: { id: 1, name: 'Lucia Verdi', email: 'lucia.verdi@email.it' } }, errors: {} }, url: '/user/profilo' }),
}));
vi.mock('@/layouts/PortaleLayout.vue', () => ({
    default: { name: 'PortaleLayout', props: ['conteggi', 'nomePalazzo'], template: '<div data-layout><slot /></div>' },
}));

const Profilo = (await import('./Profilo.vue')).default;
const { badgeDelMezzo } = await import('@/lib/portale/profilo');
const { classiDelBadge } = await import('@/lib/portale/casa');

const conLeClassi = (e: { classes: () => string[] }, classi: string) => classi.split(/\s+/).every((c) => e.classes().includes(c));

/** Il profilo di un caso, con la richiesta di correzione chiusa (come la manda il server) e i cambi dati. */
function profilo(nome: string, cambia: (p: PaginaProfilo) => void): PaginaProfilo {
    const p = profiloDelCaso(nome);
    p.correzione = { manda_url: '/user/profilo/correzione', aperta: null, simulazione: false } as PaginaProfilo['correzione'];
    cambia(p);

    return p;
}

describe('nessun mezzo per le convocazioni (decisione 1476)', () => {
    test('il badge del mezzo nullo: «Nessun mezzo», giallo', () => {
        expect(badgeDelMezzo(null)).toEqual({ testo: 'portale.persona.raggiunge.nessun_mezzo', tono: 'attenzione' });
    });

    test('la riga delle convocazioni: niente indirizzo, «Nessun mezzo», la frase; nel piede «Chiedi una correzione»', () => {
        const p = profilo('con_assemblea', (x) => {
            x.raggiunge.convocazioni = { mezzo: null, indirizzo: null };
        });
        const card = mount(Profilo, { props: p as never }).find('[data-riquadro="raggiunge"]');
        const riga = card.find('[data-canale="convocazioni"]');

        expect(riga.find('[data-campo="indirizzo"]').exists()).toBe(false);
        expect(riga.find('[data-campo="mezzo"]').text()).toBe('portale.persona.raggiunge.nessun_mezzo');
        expect(conLeClassi(riga.find('[data-campo="mezzo"]'), classiDelBadge('attenzione'))).toBe(true);
        expect(riga.find('[data-campo="senza-mezzo"]').text()).toBe('portale.persona.raggiunge.senza_mezzo');
        expect(card.find('[data-piede] [data-azione="correzione"]').text()).toBe('portale.persona.raggiunge.correzione');
    });

    test('la frase nomina «Chiedi una correzione» solo se il pulsante c\'è: chi ha il pannello (cant. 10) e chi ha già chiesto non lo vedono (tappa 16)', () => {
        const senzaMezzo = (x: PaginaProfilo) => {
            x.raggiunge.convocazioni = { mezzo: null, indirizzo: null };
        };
        const frase = (p: PaginaProfilo) => {
            const card = mount(Profilo, { props: p as never }).find('[data-riquadro="raggiunge"]');

            return { testo: card.find('[data-campo="senza-mezzo"]').text(), pulsante: card.find('[data-piede] [data-azione="correzione"]').exists() };
        };

        // Chi ha il pannello: niente richiesta e niente collegamento, quindi nessun pulsante.
        const delloStudio = profilo('con_assemblea', (x) => {
            senzaMezzo(x);
            x.correzione = null;
            x.raggiunge.correzione_href = null;
        });
        expect(frase(delloStudio)).toEqual({ testo: 'portale.persona.raggiunge.senza_mezzo_senza_pulsante', pulsante: false });

        // Una richiesta già aperta: nel piede c'è «Annulla la richiesta», non «Chiedi una correzione».
        const giaChiesta = profilo('con_assemblea', (x) => {
            senzaMezzo(x);
            x.correzione = {
                manda_url: '/user/profilo/correzione',
                aperta: { chiesta_il: '2026-12-15', campi: [], palazzo: null, riepilogo: null, annulla_url: '/user/profilo/correzione/annulla' },
                simulazione: false,
            } as PaginaProfilo['correzione'];
        });
        expect(frase(giaChiesta)).toEqual({ testo: 'portale.persona.raggiunge.senza_mezzo_senza_pulsante', pulsante: false });

        // Il condòmino senza richieste aperte, e chi ha solo il collegamento: il pulsante c'è e la frase lo nomina.
        expect(frase(profilo('con_assemblea', senzaMezzo))).toEqual({ testo: 'portale.persona.raggiunge.senza_mezzo', pulsante: true });
        const conIlCollegamento = profilo('con_assemblea', (x) => {
            senzaMezzo(x);
            x.correzione = null;
            x.raggiunge.correzione_href = '/user/segnalazioni?nuova=1';
        });
        expect(frase(conIlCollegamento)).toEqual({ testo: 'portale.persona.raggiunge.senza_mezzo', pulsante: true });
    });

    test('con un mezzo la frase non c\'è', () => {
        const p = profilo('con_assemblea', () => undefined);
        const riga = mount(Profilo, { props: p as never }).find('[data-canale="convocazioni"]');

        expect(riga.find('[data-campo="mezzo"]').text()).toBe(badgeDelMezzo('pec').testo);
        expect(riga.find('[data-campo="senza-mezzo"]').exists()).toBe(false);
    });
});

describe('«La mia posizione» che non c\'è ancora', () => {
    test('senza l\'indirizzo della pagina e senza cifre: niente collegamento e niente piede del palazzo', () => {
        const p = profilo('con_assemblea', (x) => {
            x.casa = x.casa.map((c) => ({ ...c, palazzo: { ...c.palazzo, disponibile: false, motivo: 'spenta', riepilogo: null }, posizione_href: null }));
        });
        const card = mount(Profilo, { props: p as never }).find('[data-riquadro="casa"]');

        expect(card.find('[data-unita]').exists()).toBe(true);
        expect(card.find('[data-azione="posizione"]').exists()).toBe(false);
        expect(card.find('[data-piede]').exists()).toBe(false);
    });

    test('senza l\'indirizzo della pagina ma con le cifre: il piede con le cifre, senza il collegamento', () => {
        const p = profilo('con_assemblea', (x) => {
            x.casa = x.casa.map((c) => ({ ...c, posizione_href: null }));
        });
        const piede = mount(Profilo, { props: p as never }).find(`[data-riquadro="casa"] [data-piede="${p.casa[0].palazzo.id}"]`);

        expect(piede.find('[data-campo="situazione"]').exists()).toBe(true);
        expect(piede.find('[data-azione="posizione"]').exists()).toBe(false);
    });
});
