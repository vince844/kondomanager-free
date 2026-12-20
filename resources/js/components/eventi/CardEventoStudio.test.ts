// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La card di un evento dell'agenda dello studio (decisione 935).
 *
 * - L'ora: inizio e fine, oppure «Tutto il giorno» (decisione 962 (1)).
 * - Chi lo vede: «Nel portale», «Solo alle persone scelte», «Ognuno vede la sua» per una rata raggruppata, «Solo lo studio».
 * - Il menu mostra solo ciò che chi guarda può fare (`puo` dal server); una rata raggruppata porta al piano rate, una seduta all'assemblea.
 * - Una rata raggruppata: il totale nella striscia e il numero delle persone, che chiede alla pagina il cassetto con le persone
 *   e gli importi (le persone le prova `CassettoPersoneRata.test.ts`); accanto al titolo niente badge «N condòmini» (decisione 1447).
 * - La descrizione: una riga al computer, due al telefono; tagliata, apre il cassetto con il testo intero (decisione 1449; la riga
 *   e il cassetto li prova `DescrizioneTagliata.test.ts`).
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import CassettoTestoIntero from '@/components/CassettoTestoIntero.vue';
import DescrizioneTagliata from '@/components/DescrizioneTagliata.vue';
import { simulaLeMisure } from '@/components/testoTagliatoDiProva';

const chiGuarda = vi.hoisted(() => ({ permessi: [] as string[] }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({ props: { auth: { user: { id: 1, roles: ['collaboratore'], get permissions() { return chiGuarda.permessi; } } } } }),
}));

const route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}/${parametri?.anagrafica ?? ''}`;
(globalThis as Record<string, unknown>).route = route;

const CardEventoStudio = (await import('./CardEventoStudio.vue')).default;

beforeEach(() => {
    chiGuarda.permessi = ['Accesso pannello amministratore', 'Visualizza anagrafiche'];
});

const TUTTO = { modificare: true, eliminare: true, approvare: true };

function monta(extra: Record<string, unknown> = {}) {
    return mount(CardEventoStudio, {
        props: {
            evento: {
                id: 2626,
                title: 'Assemblea ordinaria',
                description: 'Approvazione del rendiconto 2026.',
                giorno: '2026-12-09',
                ora: '18:30',
                ora_fine: '20:30',
                occurs: '2026-12-09T18:30:00.000000Z',
                recurrence_id: null,
                visibility: 'public',
                is_approved: true,
                categoria: { id: 2, name: 'Assemblea' },
                condomini: [{ id: 16, nome: 'Via roma' }],
                anagrafiche: [],
                meta: null,
                gruppo: null,
                puo: TUTTO,
                ...extra,
            } as never,
        },
        global: {
            mocks: { route },
            stubs: {
                DropdownMenu: { template: '<div class="menu"><slot /></div>' },
                DropdownMenuContent: { template: '<div><slot /></div>' },
                DropdownMenuTrigger: { template: '<div><slot /></div>' },
                DropdownMenuSeparator: true,
                DropdownMenuItem: { template: '<div class="voce" @click="$emit(\'click\')"><slot /></div>' },
                Link: { props: ['href'], template: '<a :href="href" data-link><slot /></a>' },
            },
        },
    });
}

const desktop = (pagina: ReturnType<typeof monta>) => pagina.find('.hidden.md\\:block');
const vociDelMenu = (pagina: ReturnType<typeof monta>) =>
    desktop(pagina).find('.menu').exists() ? desktop(pagina).find('.menu').findAll('.voce').map((v) => v.text().trim()) : [];

describe('Card dell’evento — l’ora e chi lo vede', () => {
    test('senza casella resta il suo spazio, così il riquadro dell’ora sta in colonna (decisione 962 (1))', async () => {
        const pagina = monta({ gruppo: null });
        expect(desktop(pagina).find('[data-scegli]').exists()).toBe(false);
        expect(desktop(pagina).find('[data-senza-casella]').classes()).toEqual(expect.arrayContaining(['size-4', 'shrink-0']));

        await pagina.setProps({ sceglibile: true });
        expect(desktop(pagina).find('[data-scegli]').exists()).toBe(true);
        expect(desktop(pagina).find('[data-senza-casella]').exists()).toBe(false);
    });

    test('inizio e fine; il titolo apre «Modifica» a chi può modificare', async () => {
        const pagina = monta();
        expect(desktop(pagina).find('[data-orario]').text()).toBe('18:3020:30');
        await pagina.find('[data-titolo-evento]').trigger('click');
        expect(pagina.emitted('modifica')?.[0]?.[0]).toMatchObject({ id: 2626 });
    });

    test('una scadenza a mezzanotte è «Tutto il giorno»', () => {
        expect(desktop(monta({ ora: '00:00', ora_fine: '23:59' })).find('[data-orario]').text()).toBe('Tutto il giorno');
    });

    test('pubblico: «Nel portale»; con persone: «Solo alle persone scelte» e il loro numero nel piede; nascosto: «Solo lo studio»', () => {
        expect(monta().find('[data-chi-lo-vede]').text()).toBe('Nel portale');
        const conPersone = monta({ anagrafiche: [{ id: 9, nome: 'Marta Acciaioli' }] });
        expect(conPersone.find('[data-chi-lo-vede]').text()).toBe('Solo alle persone scelte');
        expect(conPersone.find('[data-apri-persone]').text()).toBe('1 persona');
        expect(monta({ visibility: 'hidden' }).find('[data-chi-lo-vede]').text()).toBe('Solo lo studio');
    });

    test('«Da approvare» accanto a chi lo vede, se aspetta', () => {
        expect(monta().find('[data-da-approvare]').exists()).toBe(false);
        expect(monta({ is_approved: false }).find('[data-da-approvare]').text()).toBe('Da approvare');
    });

    test('una serie dice come si ripete', () => {
        const pagina = monta({ recurrence_id: 4, ricorrenza: { frequency: 'weekly', interval: 2, by_day: ['MO'], until: null } });
        expect(pagina.find('[data-badge-serie]').text()).toBe('Ogni 2 settimane, il lunedì');
        // Sul telefono (12/12): la ripetizione e la categoria stanno solo nel cassetto «Dettagli».
        expect(pagina.find('[data-badge-si-ripete]').exists()).toBe(false);
    });

    test('sul telefono (12/12): sulla card solo «Da approvare», a tutta larghezza; chi lo vede, categoria e ripetizione nel cassetto', async () => {
        const pagina = monta({
            is_approved: false,
            anagrafiche: [{ id: 9, nome: 'Marta Acciaioli' }],
            recurrence_id: 4,
            ricorrenza: { frequency: 'weekly', interval: 1, by_day: ['TU', 'FR'], until: null },
        });
        const telefono = pagina.get('.md\\:hidden');
        const badge = telefono.get('[data-badge-telefono]');
        expect(badge.findAll(':scope > *').map((b) => b.text())).toEqual(['Da approvare']);
        expect(telefono.text()).not.toContain('Solo alle persone scelte');
        // Fuori dalla colonna del titolo: sotto l'ora e il titolo, su tutta la card.
        expect(badge.element.closest('.flex-1')).toBeNull();
        expect(telefono.find('[data-badge-a-capo]').exists()).toBe(false);

        await telefono.get('[data-cassetto-mobile-toggle]').trigger('click');
        const cassetto = pagina.get('[data-cassetto-mobile-contenuto]');
        expect(cassetto.findAll('[data-cassetto-voce]').map((v) => v.attributes('data-cassetto-voce'))).toEqual(['categoria', 'serie', 'chi-lo-vede', 'persone']);
        expect(cassetto.get('[data-cassetto-voce="chi-lo-vede"]').text()).toBe('Chi lo vedeSolo alle persone scelte');
        expect(cassetto.get('[data-cassetto-voce="categoria"]').text()).toBe('CategoriaAssemblea');
        expect(cassetto.get('[data-cassetto-voce="serie"]').text()).toBe('Si ripeteOgni settimana, il martedì e il venerdì');
    });

    test('sul telefono (11/12): in fondo il condominio solo come badge, senza la scritta, e «Dettagli» apre il cassetto', async () => {
        const pagina = monta({
            condomini: [{ id: 1, nome: 'Via roma' }],
            recurrence_id: 4,
            ricorrenza: { frequency: 'weekly', interval: 2, by_day: ['MO', 'TH'], until: null },
            anagrafiche: [{ id: 9, nome: 'Marta Acciaioli' }],
        });
        const riga = pagina.get('[data-riga-telefono]');
        expect(riga.text()).toContain('Via roma');
        expect(riga.text()).not.toContain('Condominio');
        expect(pagina.find('[data-cassetto-mobile-contenuto]').exists()).toBe(false);

        const apri = riga.get('[data-cassetto-mobile-toggle]');
        expect(apri.text()).toBe('Dettagli');
        expect(apri.attributes('aria-expanded')).toBe('false');
        await apri.trigger('click');

        const cassetto = pagina.get('[data-cassetto-mobile-contenuto]');
        expect(cassetto.get('[data-cassetto-voce="serie"]').text()).toBe('Si ripeteOgni 2 settimane, il lunedì e il giovedì');
        expect(cassetto.get('[data-cassetto-voce="persone"]').text()).toBe('Persone1 persona');
        // Il condominio resta in fondo alla card, non entra nel cassetto.
        expect(cassetto.find('[data-cassetto-voce="condomini"]').exists()).toBe(false);
        expect(riga.get('[data-cassetto-mobile-toggle]').text()).toBe('Nascondi');
        expect(riga.get('[data-cassetto-mobile-toggle]').attributes('aria-expanded')).toBe('true');
    });

    test('sul telefono, un evento approvato non ha badge sulla card: «Solo lo studio» sta nel cassetto', async () => {
        const pagina = monta({ condomini: [{ id: 1, nome: 'Via roma' }], categoria: null, visibility: 'hidden' });
        const telefono = pagina.get('.md\\:hidden');
        expect(telefono.find('[data-badge-telefono]').exists()).toBe(false);
        expect(pagina.get('[data-riga-telefono]').text()).toContain('Via roma');
        await telefono.get('[data-cassetto-mobile-toggle]').trigger('click');
        expect(pagina.get('[data-cassetto-voce="chi-lo-vede"]').text()).toBe('Chi lo vedeSolo lo studio');
    });
});

describe('Card dell’evento — il menu', () => {
    test('con tutti i permessi: Modifica, Togli l’approvazione, Elimina; il clic lo chiede alla pagina', async () => {
        const pagina = monta();
        expect(vociDelMenu(pagina)).toEqual(['Modifica', 'Togli l’approvazione', 'Elimina']);
        await desktop(pagina).find('[data-azione-menu="elimina"]').trigger('click');
        expect(pagina.emitted('elimina')?.[0]?.[0]).toMatchObject({ id: 2626 });
    });

    test('da approvare: «Approva»', () => {
        expect(vociDelMenu(monta({ is_approved: false }))).toContain('Approva');
    });

    test('il promemoria di una rata approvato non offre «Togli l’approvazione», e mostra la rata', () => {
        const pagina = monta({ meta: { type: 'scadenza_rata_condomino', importo_originale: 12454 }, visibility: 'private', anagrafiche: [{ id: 9, nome: 'Marta Acciaioli' }] });
        expect(vociDelMenu(pagina)).toEqual(['Modifica', 'Elimina']);
        expect(pagina.find('[data-striscia-voce="rata"]').text()).toBe('Rata€ 124,54');
    });

    test('la seduta di un’assemblea: «Solo lo studio», il menu porta solo all’assemblea', () => {
        const apri = { etichetta: 'Apri l’assemblea', url: '/admin/gestionale/16/assemblee/7' };
        const pagina = monta({ visibility: 'hidden', meta: { seduta_id: 1 }, puo: { modificare: false, eliminare: false, approvare: false }, apri });
        expect(pagina.find('[data-chi-lo-vede]').text()).toBe('Solo lo studio');
        expect(vociDelMenu(pagina)).toEqual(['Apri l’assemblea']);
        expect(desktop(pagina).find('[data-azione-menu="apri"]').attributes('href')).toBe(apri.url);
        expect(pagina.find('[data-titolo-evento]').element.tagName).toBe('SPAN');
    });

    test('senza permessi: niente menu, e il titolo non è un pulsante', () => {
        const pagina = monta({ puo: { modificare: false, eliminare: false, approvare: false } });
        expect(pagina.find('[data-azione="menu-evento"]').exists()).toBe(false);
        expect(pagina.find('[data-titolo-evento]').element.tagName).toBe('SPAN');
    });
});

describe('Card dell’evento — la rata raggruppata', () => {
    const gruppo = {
        persone: [
            { evento_id: 1, anagrafica_id: 11, nome: 'Cecilia Angeli', importo: 15335 },
            { evento_id: 2, anagrafica_id: 9, nome: 'Marta Acciaioli', importo: 12454 },
        ],
        totale: 27789,
        numero_rata: 12,
        piano_url: '/admin/gestionale/16/esercizi/29/piani-rate/141',
    };

    test('«Ognuno vede la sua», il totale; il menu porta solo al piano rate', () => {
        const pagina = monta({ title: 'Scadenza rata 12 - Piano', visibility: 'private', gruppo, meta: { type: 'scadenza_rata_condomino' } });
        expect(pagina.find('[data-chi-lo-vede]').text()).toBe('Ognuno vede la sua');
        expect(pagina.find('[data-striscia-voce="totale"]').text()).toBe('In tutto€ 277,89');
        expect(vociDelMenu(pagina)).toEqual(['Apri il piano rate']);
        expect(desktop(pagina).find('[data-azione-menu="piano-rate"]').attributes('href')).toBe(gruppo.piano_url);
        expect(pagina.find('[data-titolo-evento]').element.tagName).toBe('SPAN');
    });

    test('accanto al titolo niente badge «2 condòmini»: il numero resta nel piede, «2 persone» (decisione 1447)', () => {
        const pagina = monta({ title: 'Scadenza rata 12 - Piano', visibility: 'private', gruppo, meta: { type: 'scadenza_rata_condomino' } });
        const alto = pagina.get('[data-titolo-evento]').element.closest('.min-w-0.flex-1') as HTMLElement;
        expect(pagina.find('[data-badge-persone]').exists()).toBe(false);
        expect(alto.textContent).not.toContain('condòmini');
        expect(pagina.text()).not.toContain('2 condòmini');
        expect(pagina.get('[data-striscia-desktop]').get('[data-apri-persone]').text()).toBe('2 persone');
    });

    test('il numero delle persone, in fondo alla striscia, chiede il cassetto; sotto la card non si apre più niente', async () => {
        const pagina = monta({ visibility: 'private', gruppo, meta: { type: 'scadenza_rata_condomino' } });
        expect(pagina.find('[data-apri-persone]').text()).toBe('2 persone');
        // Sul telefono il numero sta nel cassetto, che si apre con «Dettagli» (11/12).
        await pagina.get('[data-cassetto-mobile-toggle]').trigger('click');
        expect(pagina.find('[data-apri-persone-mobile]').text()).toBe('2 persone');
        expect(pagina.get('[data-cassetto-voce="totale"]').text()).toBe('In tutto€ 277,89');
        expect(pagina.find('[data-mostra-persone]').exists()).toBe(false);
        expect(pagina.findAll('[data-persona-della-rata]')).toHaveLength(0);

        await pagina.find('[data-apri-persone]').trigger('click');
        await pagina.find('[data-apri-persone-mobile]').trigger('click');
        const chieste = pagina.emitted('persone') as unknown[][];
        expect(chieste).toHaveLength(2);
        expect((chieste[0][0] as { id: number }).id).toBe(2626);
    });

    test('un evento senza persone scelte non ha il numero delle persone', () => {
        const pagina = monta();
        expect(pagina.find('[data-apri-persone]').exists()).toBe(false);
        expect(pagina.find('[data-apri-persone-mobile]').exists()).toBe(false);
    });

    test('senza piano, niente menu', () => {
        chiGuarda.permessi = ['Accesso pannello amministratore'];
        const pagina = monta({ visibility: 'private', gruppo: { ...gruppo, piano_url: null }, meta: { type: 'scadenza_rata_condomino' } });
        expect(pagina.find('[data-azione="menu-evento"]').exists()).toBe(false);
    });
});

describe('Card dell’evento — il piede sul computer (12/12)', () => {
    const piede = (pagina: ReturnType<typeof monta>) => pagina.get('[data-striscia-desktop]');

    test('a sinistra i condomìni e il numero delle persone, che apre il cassetto; a destra la categoria e come si ripete', async () => {
        const pagina = monta({
            condomini: [{ id: 16, nome: 'Via roma' }, { id: 17, nome: 'Via dei Gelsi' }, { id: 18, nome: 'Corso Italia' }],
            anagrafiche: [{ id: 9, nome: 'Marta Acciaioli' }, { id: 11, nome: 'Cecilia Angeli' }],
            recurrence_id: 4,
            ricorrenza: { frequency: 'weekly', interval: 2, by_day: ['MO', 'TH'], until: null },
        });
        // Come nelle comunicazioni: il primo condominio e «+2», che apre il cassetto dei condomìni.
        expect(piede(pagina).get('[data-apri-condomini]').text().replace(/\s+/g, '')).toBe('Viaroma+2');
        const persone = piede(pagina).get('[data-apri-persone]');
        expect(persone.text()).toBe('2 persone');
        await persone.trigger('click');
        expect((pagina.emitted('persone')?.[0]?.[0] as { id: number }).id).toBe(2626);
        // I nomi non stanno più sulla card.
        expect(piede(pagina).text()).not.toContain('Marta Acciaioli');

        const destra = piede(pagina).get('[data-piede-destra]');
        expect(destra.get('[data-badge-categoria]').text()).toBe('Assemblea');
        expect(destra.get('[data-badge-serie]').text()).toBe('Ogni 2 settimane, il lunedì e il giovedì');
    });

    test('nella riga in alto solo il titolo e la descrizione: categoria e serie non ci sono più', () => {
        const pagina = monta({ recurrence_id: 4, ricorrenza: { frequency: 'weekly', interval: 1, by_day: ['MO'], until: null } });
        const alto = pagina.get('[data-titolo-evento]').element.closest('.min-w-0.flex-1') as HTMLElement;
        expect(alto.querySelector('[data-badge-categoria]')).toBeNull();
        expect(alto.querySelector('[data-badge-serie]')).toBeNull();
        expect(alto.textContent).toContain('Approvazione del rendiconto 2026.');
    });

    test('senza descrizione il piede c\'è lo stesso, con la categoria a destra', () => {
        const pagina = monta({ description: null });
        expect(pagina.find('[data-descrizione-evento]').exists()).toBe(false);
        expect(piede(pagina).get('[data-badge-categoria]').text()).toBe('Assemblea');
    });
});

describe('Card dell’evento — la seduta di un’assemblea sul telefono (12/12)', () => {
    test('il luogo non sta sotto il titolo ma nel cassetto, come «Luogo»; sul computer resta sotto il titolo', async () => {
        const pagina = monta({
            title: 'Ordinaria del 15/12/2026 — seconda convocazione',
            description: 'Sala condominiale, via Roma 12',
            visibility: 'hidden',
            meta: { seduta_id: 1, assemblea_id: 7 },
            puo: { modificare: false, eliminare: false, approvare: false },
            apri: { etichetta: 'Apri l’assemblea', url: '/admin/gestionale/16/assemblee/7' },
        });
        const telefono = pagina.get('.md\\:hidden');
        expect(telefono.text()).not.toContain('Sala condominiale');
        await telefono.get('[data-cassetto-mobile-toggle]').trigger('click');
        expect(pagina.get('[data-cassetto-voce="luogo"]').text()).toBe('LuogoSala condominiale, via Roma 12');
        expect(pagina.get('[data-descrizione-evento]').text()).toBe('Sala condominiale, via Roma 12');
    });

    test('un evento qualunque tiene la descrizione sulla card anche sul telefono', () => {
        const pagina = monta();
        expect(pagina.get('.md\\:hidden').text()).toContain('Approvazione del rendiconto 2026.');
        expect(pagina.find('[data-cassetto-voce="luogo"]').exists()).toBe(false);
    });
});

describe('Card dell’evento — la descrizione tagliata (decisione 1449)', () => {
    let rimetti: (() => void) | null = null;
    afterEach(() => {
        rimetti?.();
        rimetti = null;
    });

    test('una riga al computer e due al telefono, con il titolo dell’evento nella testa del cassetto', () => {
        const pagina = monta();
        const computer = desktop(pagina).findComponent(DescrizioneTagliata);
        const telefono = pagina.get('.md\\:hidden').findComponent(DescrizioneTagliata);
        expect(computer.props()).toMatchObject({ testo: 'Approvazione del rendiconto 2026.', sottotitolo: 'Assemblea ordinaria', righe: 1 });
        expect(computer.attributes()).toHaveProperty('data-descrizione-evento');
        expect(telefono.props()).toMatchObject({ testo: 'Approvazione del rendiconto 2026.', sottotitolo: 'Assemblea ordinaria', righe: 2 });
    });

    test('una descrizione lunga è sottolineata a puntini e apre il cassetto «Descrizione»; una corta no', async () => {
        rimetti = simulaLeMisure();
        const lunga = monta({ description: 'Duis euismod, lorem in tristique pulvinar, ipsum nibh feugiat sem, a viverra lacus metus nec risus. Seconda riga del riparto.' });
        await flushPromises();
        expect(lunga.findAll('[data-apri-descrizione]')).toHaveLength(2);
        await desktop(lunga).get('[data-apri-descrizione]').trigger('click');
        expect(lunga.getComponent(CassettoTestoIntero).props()).toMatchObject({ open: true, titolo: 'Descrizione', sottotitolo: 'Assemblea ordinaria' });

        const corta = monta();
        await flushPromises();
        expect(corta.find('[data-apri-descrizione]').exists()).toBe(false);
    });
});
