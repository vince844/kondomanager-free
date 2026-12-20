// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * «Il mio profilo» (compito 7, fase 4; bozza, scene 1 e 5): `resources/js/pages/portale/profilo/Profilo.vue` e le sue card in
 * `components/portale/profilo/`. Props di `PaginaProfilo`. Layout `PortaleLayout` con `conteggi` e il primo palazzo; `Head`
 * con `portale.persona.titolo`; in testa `TestaDelProfilo` (scheda `profilo`), che apre `GuidaDelProfilo`.
 * `[data-riga="corpo"]`: due colonne da `lg` (2 a 1); a sinistra «Come ti raggiunge lo studio» e «La tua casa nel
 * condominio», a destra «Per entrare», «La sicurezza», «I tuoi dati». Al telefono una colonna, nello stesso ordine.
 * Giro di correzioni 1 (decisione 709): «Elimina l'account» non elimina, manda una richiesta allo studio; con una richiesta in
 * attesa «I tuoi dati» la dice in un riquadro ambra e ha «Annulla la richiesta» al posto di «Elimina l'account».
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { profiloDelCaso } from '@/lib/portale/casiDiProva';
import type { PaginaProfilo } from '@/types/portale';

const richieste = vi.hoisted(() => ({ salva: vi.fn(), annulla: vi.fn() }));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { name: 'Head', props: ['title'], template: '<div data-head :data-titolo="title" />' },
    Link: { name: 'Link', props: ['href', 'prefetch'], template: '<a data-link :href="href"><slot /></a>' },
    usePage: () => ({ props: { auth: { user: { id: 1, name: 'Mario Rossi', email: 'mario.rossi@email.it' } }, errors: {} }, url: '/user/profilo' }),
}));
vi.mock('@/layouts/PortaleLayout.vue', () => ({
    default: { name: 'PortaleLayout', props: ['conteggi', 'nomePalazzo'], template: '<div data-layout :data-palazzo="nomePalazzo"><slot /></div>' },
}));
vi.mock('@/components/portale/profilo/TestaDelProfilo.vue', () => ({
    default: { name: 'TestaDelProfilo', props: ['persona', 'schede', 'scheda'], emits: ['guida'], template: '<div data-testa-finta :data-scheda-di-adesso="scheda" @click="$emit(\'guida\')" />' },
}));
vi.mock('@/components/portale/profilo/GuidaDelProfilo.vue', () => ({
    default: { name: 'GuidaDelProfilo', props: ['open'], emits: ['update:open'], template: '<div data-guida-finta :data-aperta="String(open)" />' },
}));
vi.mock('@/components/portale/profilo/FinestraEliminaAccount.vue', () => ({
    default: { name: 'FinestraEliminaAccount', props: ['open', 'mandaUrl'], emits: ['update:open'], template: '<div data-finestra-finta :data-aperta="String(open)" :data-url="mandaUrl" />' },
}));
vi.mock('@/lib/portale/profilo', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/portale/profilo')>()),
    salvaPerEntrare: richieste.salva,
    annullaLaRichiesta: richieste.annulla,
}));

const Profilo = (await import('./Profilo.vue')).default;
const { badgeDelMezzo, classiDellaBarra, larghezzaDellaBarra, piedeDellaCasa, testoDellUltimoAccesso } = await import('@/lib/portale/profilo');
const { classiDelBadge, classiDelTonoDelDaFare } = await import('@/lib/portale/casa');
const { millesimiInItaliano } = await import('@/lib/portale/assemblee');

const monta = (props: PaginaProfilo) => mount(Profilo, { props: props as never });
const conLeClassi = (e: { classes: () => string[] }, classi: string) => classi.split(/\s+/).every((c) => e.classes().includes(c));
const nero = (e: { classes: () => string[] }) => e.classes().some((c) => /^bg-(primary|slate-900|foreground)$/.test(c));
const scrivi = async (campo: { setValue: (v: string) => Promise<void> }, testo: string) => {
    await campo.setValue(testo);
    await flushPromises();
};

beforeEach(() => {
    richieste.salva.mockReset();
    richieste.annulla.mockReset();
});

describe('la pagina', () => {
    test('il telaio con il primo palazzo, il titolo, la testa con la scheda «profilo» che apre la guida', async () => {
        const w = monta(profiloDelCaso('due_palazzi'));

        expect(w.find('[data-layout]').attributes('data-palazzo')).toBe('Condominio dei Tigli');
        expect(w.find('[data-head]').attributes('data-titolo')).toBe('portale.persona.titolo');
        expect(w.find('[data-testa-finta]').attributes('data-scheda-di-adesso')).toBe('profilo');
        await w.find('[data-testa-finta]').trigger('click');
        expect(w.find('[data-guida-finta]').attributes('data-aperta')).toBe('true');
    });

    test('due colonne da lg, 2 a 1; a sinistra come ti raggiunge e la casa, a destra l\'accesso, la sicurezza, i dati', () => {
        const w = monta(profiloDelCaso('con_assemblea'));
        const corpo = w.find('[data-riga="corpo"]');

        expect(conLeClassi(corpo, 'grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] lg:items-start')).toBe(true);
        expect(corpo.findAll('[data-colonna="sinistra"] [data-riquadro]').map((r) => r.attributes('data-riquadro'))).toEqual(['raggiunge', 'casa']);
        expect(corpo.findAll('[data-colonna="destra"] [data-riquadro]').map((r) => r.attributes('data-riquadro'))).toEqual(['entrare', 'sicurezza', 'dati']);
        for (const card of corpo.findAll('[data-riquadro]')) {
            expect(conLeClassi(card, 'rounded-xl border bg-card')).toBe(true);
            expect(card.find('h3').exists()).toBe(true);
        }
        expect(w.text()).not.toContain('scarica');
    });
});

describe('come ti raggiunge lo studio (decisione 700 (4))', () => {
    test('le convocazioni con la PEC e il badge viola, le rate e il portale con l\'email; le icone con il loro tono', () => {
        const w = monta(profiloDelCaso('con_assemblea'));
        const card = w.find('[data-riquadro="raggiunge"]');

        expect(card.find('h3').text()).toBe('portale.persona.raggiunge.titolo');
        expect(card.text()).toContain('portale.persona.raggiunge.testo');
        expect(card.findAll('[data-canale]').map((c) => c.attributes('data-canale'))).toEqual(['convocazioni', 'rate', 'portale']);
        const toni = { convocazioni: 'assemblea', rate: 'attenzione', portale: 'informazione' } as const;
        for (const [canale, tono] of Object.entries(toni)) {
            const riga = card.find(`[data-canale="${canale}"]`);
            expect(conLeClassi(riga, 'grid grid-cols-[34px_minmax(0,1fr)] sm:grid-cols-[34px_minmax(0,260px)_minmax(0,1fr)]')).toBe(true);
            expect(conLeClassi(riga.find('[data-icona]'), classiDelTonoDelDaFare(tono))).toBe(true);
            expect(riga.find('h4').text()).toBe(`portale.persona.raggiunge.${canale}.titolo`);
            expect(riga.text()).toContain(`portale.persona.raggiunge.${canale}.testo`);
            const destra = riga.find('[data-destra]');
            expect(conLeClassi(destra, 'col-start-2 items-start sm:col-start-auto')).toBe(true);
            expect(destra.classes()).not.toContain('sm:text-right');
            expect(destra.classes()).not.toContain('sm:items-end');
        }
        const convocazioni = card.find('[data-canale="convocazioni"]');
        expect(convocazioni.find('[data-campo="indirizzo"]').text()).toBe('mario.rossi@pec.it');
        expect(convocazioni.find('[data-campo="mezzo"]').text()).toBe(badgeDelMezzo('pec').testo);
        expect(conLeClassi(convocazioni.find('[data-campo="mezzo"]'), classiDelBadge('assemblea'))).toBe(true);
        expect(card.find('[data-canale="rate"] [data-campo="indirizzo"]').text()).toBe('mario.rossi@email.it');
        expect(card.find('[data-canale="rate"] [data-campo="mezzo"]').text()).toBe('portale.persona.raggiunge.email');
        expect(card.find('[data-canale="portale"] [data-campo="indirizzo"]').text()).toBe('mario.rossi@email.it');
        expect(card.find('[data-canale="portale"] [data-campo="mezzo"]').text()).toBe('portale.persona.raggiunge.email_accesso');
    });

    test('a mano senza indirizzo, le rate senza email; la raccomandata con l\'indirizzo di casa', () => {
        const mano = monta(profiloDelCaso('scaduto')).find('[data-riquadro="raggiunge"]');
        expect(mano.find('[data-canale="convocazioni"] [data-campo="indirizzo"]').exists()).toBe(false);
        expect(mano.find('[data-canale="convocazioni"] [data-campo="mezzo"]').text()).toBe('portale.persona.raggiunge.mezzi.a_mano');
        expect(mano.find('[data-canale="rate"] [data-campo="indirizzo"]').text()).toBe('portale.persona.raggiunge.nessuna_email');
        expect(mano.find('[data-canale="rate"] [data-campo="mezzo"]').exists()).toBe(false);

        const raccomandata = monta(profiloDelCaso('in_regola')).find('[data-canale="convocazioni"]');
        expect(raccomandata.find('[data-campo="indirizzo"]').text()).toBe('Via dei Tigli 3, 20121 Milano');
        expect(raccomandata.find('[data-campo="mezzo"]').text()).toBe('portale.persona.raggiunge.mezzi.raccomandata');
    });

    test('il piede: la nota e «Chiedi una correzione», una pagina, largo al telefono; senza indirizzo, niente pulsante', () => {
        const piede = monta(profiloDelCaso('con_assemblea')).find('[data-riquadro="raggiunge"] [data-piede]');
        expect(conLeClassi(piede, 'flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between')).toBe(true);
        expect(piede.text()).toContain('portale.persona.raggiunge.nota');
        const correzione = piede.find('[data-azione="correzione"]');
        expect(correzione.attributes('data-link')).toBeDefined();
        expect(correzione.attributes('href')).toBe('/user/segnalazioni/create?condominio=6&correzione=1');
        expect(correzione.text()).toBe('portale.persona.raggiunge.correzione');
        expect(conLeClassi(correzione, 'w-full sm:w-auto')).toBe(true);

        expect(monta(profiloDelCaso('spenta')).find('[data-azione="correzione"]').exists()).toBe(false);
    });
});

describe('la tua casa nel condominio', () => {
    test('le unità della bozza: nome, tipo e piano, la qualifica, i millesimi con la barra della quota vera', () => {
        const card = monta(profiloDelCaso('con_assemblea')).find('[data-riquadro="casa"]');

        expect(card.find('h3').text()).toBe('portale.persona.casa.titolo');
        expect(card.findAll('[data-palazzo]')).toHaveLength(0);
        expect(card.findAll('[data-unita]').map((u) => u.attributes('data-unita'))).toEqual(['990707', '990708']);
        const interno = card.find('[data-unita="990707"]');
        expect(conLeClassi(interno, 'grid grid-cols-1 sm:grid-cols-[minmax(0,1fr)_120px_110px]')).toBe(true);
        expect(interno.find('[data-campo="nome"]').text()).toBe('Scala B, interno 4');
        expect(interno.find('[data-campo="descrizione"]').text()).toBe('abitazione · secondo piano');
        expect(interno.find('[data-campo="qualifica"]').text()).toBe('Proprietario');
        expect(conLeClassi(interno.find('[data-campo="qualifica"]'), classiDelBadge('neutro'))).toBe(true);
        const millesimi = interno.find('[data-campo="millesimi"]');
        expect(millesimi.text()).toContain(millesimiInItaliano(38.5));
        expect(millesimi.text()).toContain('portale.persona.casa.millesimi');
        expect(millesimi.classes()).toContain('tabular-nums');
        expect((interno.find('[data-barra] > *').element as HTMLElement).style.width).toBe(larghezzaDellaBarra(3.85));
        expect(conLeClassi(interno.find('[data-barra] > *'), classiDellaBarra())).toBe(true);
        expect((card.find('[data-unita="990708"] [data-barra] > *').element as HTMLElement).style.width).toBe('1%');
    });

    test('il piede: quanto resta, la prossima rata, «La mia posizione» del palazzo', () => {
        const props = profiloDelCaso('con_assemblea');
        const piede = monta(props).find('[data-riquadro="casa"] [data-piede="6"]');
        const atteso = piedeDellaCasa(props.casa[0].palazzo, props.oggi);

        expect(piede.find('[data-campo="situazione"]').text()).toBe(atteso.badge);
        expect(conLeClassi(piede.find('[data-campo="situazione"]'), classiDelBadge(atteso.tono))).toBe(true);
        expect(piede.find('[data-campo="riga"]').text()).toBe(atteso.riga);
        const posizione = piede.find('[data-azione="posizione"]');
        expect(posizione.attributes('href')).toBe('/user/posizione?condominio=6');
        expect(posizione.text()).toBe('portale.menu.posizione');
    });

    test('più palazzi: il nome del palazzo sopra le sue unità, un piede per palazzo; senza cifre, solo «La mia posizione»', () => {
        const card = monta(profiloDelCaso('tutti')).find('[data-riquadro="casa"]');
        expect(card.findAll('[data-palazzo]').map((p) => p.text())).toEqual(profiloDelCaso('tutti').casa.map((c) => c.palazzo.nome));
        expect(card.findAll('[data-piede]')).toHaveLength(5);
        const oleandri = card.find('[data-piede="3"]');
        expect(oleandri.find('[data-campo="situazione"]').exists()).toBe(false);
        expect(oleandri.find('[data-campo="riga"]').exists()).toBe(false);
        expect(oleandri.find('[data-azione="posizione"]').exists()).toBe(true);
    });

    test('un\'unità fuori dalla tabella, una senza descrizione né qualifica; senza unità la card non c\'è', () => {
        const magnolie = monta(profiloDelCaso('scaduto')).find('[data-unita="990702"]');
        expect(magnolie.find('[data-campo="millesimi"]').text()).toBe('portale.persona.casa.fuori_tabella');
        expect(magnolie.find('[data-barra]').exists()).toBe(false);
        const pini = monta(profiloDelCaso('senza_piano')).find('[data-unita="990704"]');
        expect(pini.find('[data-campo="descrizione"]').exists()).toBe(false);
        expect(pini.find('[data-campo="qualifica"]').exists()).toBe(false);

        expect(monta({ ...profiloDelCaso('con_assemblea'), casa: [] }).find('[data-riquadro="casa"]').exists()).toBe(false);
    });
});

describe('per entrare', () => {
    test('il nome e l\'email di accesso; «Salva» nero, spento finché non cambia niente', async () => {
        const card = monta(profiloDelCaso('con_assemblea')).find('[data-riquadro="entrare"]');
        const nome = card.find('input[data-campo="nome"]');
        const email = card.find('input[data-campo="email"]');
        const salva = card.find('button[data-azione="salva"]');

        expect((nome.element as HTMLInputElement).value).toBe('Mario Rossi');
        expect(email.attributes('type')).toBe('email');
        expect((email.element as HTMLInputElement).value).toBe('mario.rossi@email.it');
        expect(card.find('input[data-campo="password"]').exists()).toBe(false);
        expect(card.find('[data-campo="nota"]').text()).toBe('portale.persona.entrare.nota');
        expect(salva.attributes('type')).toBe('submit');
        expect(nero(salva)).toBe(true);
        expect(salva.attributes('disabled')).toBeDefined();

        await scrivi(nome, 'Mario A. Rossi');
        expect(salva.attributes('disabled')).toBeUndefined();
        await scrivi(nome, '   ');
        expect(salva.attributes('disabled')).toBeDefined();
    });

    test('con l\'email nuova serve la password di adesso; poi «Salva» manda i campi di oggi', async () => {
        const props = profiloDelCaso('con_assemblea');
        const w = monta(props);
        const card = w.find('[data-riquadro="entrare"]');
        await scrivi(card.find('input[data-campo="email"]'), 'nuova@esempio.it');

        const password = card.find('input[data-campo="password"]');
        expect(password.attributes('type')).toBe('password');
        expect(password.attributes('autocomplete')).toBe('current-password');
        expect(card.find('button[data-azione="salva"]').attributes('disabled')).toBeDefined();
        await scrivi(password, 'segreta');
        await card.find('form[data-modulo="entrare"]').trigger('submit');

        expect(richieste.salva).toHaveBeenCalledTimes(1);
        const [url, dati] = richieste.salva.mock.calls[0];
        expect(url).toBe(props.per_entrare.salva_url);
        expect(dati).toEqual({ name: 'Mario Rossi', email: 'nuova@esempio.it', current_password: 'segreta' });
    });

    test('gli errori del server sotto i campi; dopo il salvataggio «Salvati.» e il campo della password vuoto', async () => {
        const w = monta(profiloDelCaso('con_assemblea'));
        const card = () => w.find('[data-riquadro="entrare"]');
        richieste.salva.mockImplementationOnce((_u: string, _d: unknown, o: { onError: (e: Record<string, string>) => void; onFinish?: () => void }) => {
            o.onError({ email: 'Questa email è già usata.' });
            o.onFinish?.();
        });
        await scrivi(card().find('input[data-campo="email"]'), 'usata@esempio.it');
        await scrivi(card().find('input[data-campo="password"]'), 'segreta');
        await card().find('form').trigger('submit');
        await flushPromises();
        expect(card().find('[data-errore="email"]').text()).toBe('Questa email è già usata.');
        expect(card().find('[data-errore="email"]').classes()).toContain('text-destructive');

        richieste.salva.mockImplementationOnce((_u: string, _d: unknown, o: { onSuccess?: () => void; onFinish?: () => void }) => {
            o.onSuccess?.();
            o.onFinish?.();
        });
        await card().find('form').trigger('submit');
        await flushPromises();
        expect(card().find('[data-errore="email"]').exists()).toBe(false);
        expect(card().find('[data-campo="nota"]').text()).toBe('portale.persona.entrare.salvati');
        expect((card().find('input[data-campo="password"]').element as HTMLInputElement).value).toBe('');
    });
});

describe('la sicurezza e i tuoi dati', () => {
    test('i due passaggi non attivi, ambra; l\'ultimo accesso di oggi; «Attiva i due passaggi»', () => {
        const props = profiloDelCaso('con_assemblea');
        const card = monta(props).find('[data-riquadro="sicurezza"]');

        expect(card.find('[data-kv]').classes()).toEqual(expect.arrayContaining(['grid', 'grid-cols-[auto_minmax(0,1fr)]']));
        expect(card.find('[data-campo="due-passaggi"]').text()).toBe('portale.persona.sicurezza.non_attiva');
        expect(conLeClassi(card.find('[data-campo="due-passaggi"]'), classiDelBadge('attenzione'))).toBe(true);
        expect(card.find('[data-campo="ultimo-accesso"]').text()).toBe(testoDellUltimoAccesso('2026-11-22 18:12', props.oggi));
        // Compito 8: «Password e accesso» con la finestra dei due passaggi già aperta.
        expect(card.find('[data-azione="attiva"]').attributes('href')).toBe('/user/profilo/accesso?attiva=1');
        expect(card.find('[data-azione="attiva"]').text()).toBe('portale.persona.sicurezza.attiva_i_due_passaggi');
        expect(card.text()).not.toContain('password_cambiata');
    });

    test('con i due passaggi attivi il badge è verde e il pulsante non c\'è; senza l\'ultimo accesso la riga non c\'è', () => {
        const attivi = monta(profiloDelCaso('in_regola')).find('[data-riquadro="sicurezza"]');
        expect(attivi.find('[data-campo="due-passaggi"]').text()).toBe('portale.persona.sicurezza.attiva');
        expect(conLeClassi(attivi.find('[data-campo="due-passaggi"]'), classiDelBadge('positivo'))).toBe(true);
        expect(attivi.find('[data-azione="attiva"]').exists()).toBe(false);

        const senza = monta(profiloDelCaso('scaduto')).find('[data-riquadro="sicurezza"]');
        expect(senza.find('[data-campo="ultimo-accesso"]').exists()).toBe(false);
        expect(senza.text()).not.toContain('portale.persona.sicurezza.ultimo_accesso');
    });

    test('con i due passaggi attivi il piede della sicurezza non c\'è', () => {
        const attivi = monta(profiloDelCaso('in_regola')).find('[data-riquadro="sicurezza"]');
        expect(attivi.find('.border-t').exists()).toBe(false);
        expect(attivi.findAll(':scope > div')).toHaveLength(2);

        const nonAttivi = monta(profiloDelCaso('con_assemblea')).find('[data-riquadro="sicurezza"]');
        expect(nonAttivi.find('.border-t').exists()).toBe(true);
        expect(nonAttivi.find('.border-t [data-azione="attiva"]').exists()).toBe(true);
    });

    test('«La sicurezza» tiene ogni valore accanto alla sua etichetta (decisione 724)', () => {
        const card = monta(profiloDelCaso('con_assemblea')).find('[data-riquadro="sicurezza"]');
        const kv = card.find('[data-kv]');
        expect(kv.classes()).toEqual(expect.arrayContaining(['grid', 'grid-cols-[auto_minmax(0,1fr)]']));
        expect(card.find('[data-campo="due-passaggi"]').element.parentElement?.className).not.toContain('justify-end');
        expect(card.find('[data-campo="ultimo-accesso"]').classes()).not.toContain('text-right');
    });

    test('«I tuoi dati»: chi li vede e «Elimina l\'account», rosso, che apre la sua finestra; «Scarica i tuoi dati» non c\'è', async () => {
        const w = monta(profiloDelCaso('con_assemblea'));
        const card = w.find('[data-riquadro="dati"]');

        expect(card.text()).toContain('portale.persona.dati.chi');
        expect(card.findAll('button')).toHaveLength(1);
        const elimina = card.find('button[data-azione="elimina-account"]');
        expect(elimina.attributes('type')).toBe('button');
        expect(elimina.text()).toBe('portale.persona.dati.elimina');
        // Il rosso dei testi dello studio: `#dc2626` sul bianco è 4,83:1, il rosso del tema (`text-destructive`) era 3,76:1 (decisione 1547, punto 28).
        expect(elimina.classes()).toEqual(expect.arrayContaining(['text-red-600', 'dark:text-red-400']));
        expect(elimina.classes()).not.toContain('text-destructive');
        expect(w.find('[data-finestra-finta]').attributes('data-aperta')).toBe('false');
        expect(w.find('[data-finestra-finta]').attributes('data-url')).toBe('/user/profilo/eliminazione');
        expect(card.find('[data-campo="richiesta"]').exists()).toBe(false);
        await elimina.trigger('click');
        expect(w.find('[data-finestra-finta]').attributes('data-aperta')).toBe('true');
    });

    test('con una richiesta in attesa: il riquadro ambra con il giorno, e «Annulla la richiesta» al posto di «Elimina l\'account»', async () => {
        const props = profiloDelCaso('senza_conto');
        const w = monta(props);
        const card = w.find('[data-riquadro="dati"]');

        const richiesta = card.find('[data-campo="richiesta"]');
        expect(richiesta.text()).toBe('portale.persona.dati.richiesta {"giorno":"20/11"}');
        expect(conLeClassi(richiesta, classiDelBadge('attenzione'))).toBe(true);
        expect(card.find('[data-azione="elimina-account"]').exists()).toBe(false);
        expect(card.findAll('button')).toHaveLength(1);
        const annulla = card.find('button[data-azione="annulla-richiesta"]');
        expect(annulla.attributes('type')).toBe('button');
        expect(annulla.text()).toBe('portale.persona.dati.annulla');
        expect(annulla.classes()).not.toContain('text-destructive');

        await annulla.trigger('click');
        expect(richieste.annulla).toHaveBeenCalledTimes(1);
        expect(richieste.annulla.mock.calls[0][0]).toBe(props.eliminazione.annulla_url);
        expect(card.find('button[data-azione="annulla-richiesta"]').attributes('disabled')).toBeDefined();
        richieste.annulla.mock.calls[0][1].onFinish();
        await w.vm.$nextTick();
        expect(card.find('button[data-azione="annulla-richiesta"]').attributes('disabled')).toBeUndefined();
    });
});
