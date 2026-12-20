// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le pagine dell'aggiornamento nella grafica nuova.
 *
 * - Le due che si aprono dalla scheda «Aggiornamenti sistema» (`Index.vue`, `Disabled.vue`) stanno nella cornice delle impostazioni: «‹ Impostazioni»
 *   e «Guida», le card con il solo dato (versione installata, nuova quando si conosce, come si aggiorna) e sotto un riquadro con il da farsi.
 *   «Scarica e installa» chiede conferma in una finestra del programma, non con quella del browser.
 * - La conferma del database (`Confirm.vue`) resta a sé, nella forma della pagina «Esito del ripristino»: il logo sopra, la card stretta, la copia
 *   del database con l'interruttore a destra, i riquadri grigi da leggere, il pulsante nero da 30 px; la nota di licenza sotto.
 * - L'avvio (`Launch.vue`) nella stessa forma, senza la nota.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { nextTick } from 'vue';
import fs from 'node:fs';

const inviati = vi.hoisted(() => [] as string[]);
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ props: { version: '1.12.0' } }),
    useForm: () => ({ processing: false, post: (url: string) => inviati.push(url) }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave }));
const route = (nome: string) => `/${nome}`;
(globalThis as Record<string, unknown>).route = route;

const Index = (await import('./Index.vue')).default;
const Disabled = (await import('./Disabled.vue')).default;
const Confirm = (await import('./Confirm.vue')).default;

const stub = {
    NotaDiLicenza: { template: '<p data-testid="licenza" />' },
    AggiornamentoGuide: true,
    AppLayout: { template: '<div data-testid="cornice"><slot /></div>' },
};

const conAggiornamento = { currentVersion: '1.12.0', availableRelease: { version: '1.13.0' }, inProgress: false, requisiti: null, errors: {} };
const montaIndex = (props: Record<string, unknown> = {}) =>
    mount(Index, { props: { ...conAggiornamento, ...props } as never, global: { stubs: stub, mocks: { route } }, attachTo: document.body });

const card = (w: ReturnType<typeof montaIndex>, nome: string) => w.find(`[data-card="${nome}"] [data-valore]`);

afterEach(() => {
    document.body.innerHTML = '';
    inviati.length = 0;
});

describe('«Aggiornamenti» con l\'aggiornamento dal pannello', () => {
    test('la cornice delle impostazioni: «‹ Impostazioni» a sinistra, «Guida» nera per ultima, un titolo solo per chi legge con la voce', () => {
        const w = montaIndex();
        expect(w.find('[data-testid="cornice"]').exists()).toBe(true);
        expect(w.findAll('[data-azione]').map((a) => a.attributes('data-azione')).slice(0, 2)).toEqual(['impostazioni', 'guida']);
        expect(w.find('[data-azione="impostazioni"]').attributes('href')).toBe('/impostazioni');
        expect(w.find('[data-azione="guida"]').classes()).toContain('bg-neutral-950');
        expect(w.find('h1').classes()).toContain('sr-only');
        expect(w.find('[data-testid="licenza"]').exists()).toBe(false);
        w.unmount();
    });

    test('con una versione nuova: tre card con il solo dato e «Scarica e installa» nero, da 30 px, nel riquadro', () => {
        const w = montaIndex();
        expect(w.find('[data-testid="card-aggiornamenti"]').classes()).toContain('md:grid-cols-3');
        expect(card(w, 'installata').text()).toBe('1.12.0');
        expect(card(w, 'nuova').text()).toBe('1.13.0');
        expect(card(w, 'come').text()).toBe('Dal pannello');

        const riquadro = w.find('[data-testid="riquadro-aggiornamento"]');
        expect(riquadro.text()).toContain('È disponibile un aggiornamento ufficiale');
        const pulsante = riquadro.find('[data-azione="scarica-e-installa"]');
        expect(pulsante.text()).toBe('Scarica e installa');
        expect(pulsante.classes()).toEqual(expect.arrayContaining(['h-[30px]', 'bg-neutral-950']));
        expect(pulsante.attributes('disabled')).toBeUndefined();
        w.unmount();
    });

    test('senza versione nuova: «Nessuna» in grigio e «Il sistema è aggiornato», nessun pulsante', () => {
        const w = montaIndex({ availableRelease: null });
        expect(card(w, 'nuova').text()).toBe('Nessuna');
        expect(card(w, 'nuova').classes()).toContain('text-muted-foreground');
        expect(w.find('[data-testid="aggiornato"]').text()).toContain('Il sistema è aggiornato');
        expect(w.find('[data-azione="scarica-e-installa"]').exists()).toBe(false);
        w.unmount();
    });

    test('al server manca qualcosa: il riquadro giallo nel riquadro dell\'aggiornamento e il pulsante spento', () => {
        const w = montaIndex({ requisiti: { php: { richiesto: '8.4', attuale: '8.2' }, estensioni: ['gd'] } });
        const giallo = w.find('[data-testid="riquadro-aggiornamento"] [data-testid="requisiti"]');
        expect(giallo.text()).toContain('Il tuo server non è ancora pronto');
        expect(giallo.text()).toContain('PHP 8.4');
        expect(giallo.text()).toContain('gd');
        expect(giallo.classes()).toContain('bg-amber-50');
        expect(w.find('[data-azione="scarica-e-installa"]').attributes('disabled')).toBeDefined();
        w.unmount();
    });

    test('«Scarica e installa» apre la finestra del programma (mai quella del browser); «Annulla» non manda niente, la conferma sì', async () => {
        const delBrowser = vi.spyOn(window, 'confirm');
        const w = montaIndex();

        await w.find('[data-azione="scarica-e-installa"]').trigger('click');
        await flushPromises();
        const finestra = document.querySelector('[data-testid="finestra-conferma"]') as HTMLElement;
        expect(finestra).not.toBeNull();
        expect(finestra.textContent).toContain('Confermi di voler scaricare e installare l\'aggiornamento?');
        expect(finestra.textContent).toContain('Il sito andrà momentaneamente offline.');
        expect(finestra.textContent).toContain('Dalla 1.12.0 alla 1.13.0');
        // «Che cosa succede»: i tre passi di «Scarica e installa», numerati, il titolo e una riga sotto
        const succede = finestra.querySelector('[data-testid="che-cosa-succede"]') as HTMLElement;
        expect(succede.querySelector('p')?.textContent).toBe('Che cosa succede');
        expect([...succede.querySelectorAll('[data-testid="passo"]')].map((p) => p.querySelector('div p')?.textContent)).toEqual([
            'Scarica il pacchetto', 'Aggiorna i file del programma', 'Ti porta alla conferma del database',
        ]);
        expect([...succede.querySelectorAll('[data-testid="passo"] > span')].map((s) => [s.textContent, s.className.includes('rounded-md')]))
            .toEqual([['1', true], ['2', true], ['3', true]]);
        expect(succede.textContent).toContain('Tiene da parte una copia del file .env.');
        // i pulsanti del piede; la crocetta in alto («Chiudi», solo per chi legge con la voce) è quella di tutte le finestre
        const pulsanti = [...finestra.querySelectorAll('button')].filter((b) => !b.className.includes('absolute'));
        expect(pulsanti.map((b) => b.textContent?.trim())).toEqual(['Scarica e installa', 'Annulla']);
        for (const b of pulsanti) expect(b.className, b.textContent ?? '').toContain('h-[30px]');

        ([...finestra.querySelectorAll('button')].find((b) => b.textContent?.trim() === 'Annulla') as HTMLElement).click();
        await flushPromises();
        expect(inviati).toEqual([]);

        await w.find('[data-azione="scarica-e-installa"]').trigger('click');
        await flushPromises();
        (document.querySelector('[data-azione="conferma-scarica"]') as HTMLElement).click();
        await flushPromises();
        expect(inviati).toEqual(['/system.upgrade.launch']);
        expect(delBrowser).not.toHaveBeenCalled();
        delBrowser.mockRestore();
        w.unmount();
    });

    test('nel sorgente non c\'è più la conferma del browser', () => {
        expect(fs.readFileSync('resources/js/pages/system/upgrade/Index.vue', 'utf8')).not.toMatch(/\bconfirm\(/);
    });
});

describe('«Aggiornamenti» con l\'aggiornamento dal pannello spento', () => {
    const monta = (props: Record<string, unknown>) => mount(Disabled, { props: props as never, global: { stubs: stub, mocks: { route } } });
    const valori = (w: ReturnType<typeof monta>) => w.findAll('[data-card] [data-valore]').map((v) => v.text());

    test('come si aggiorna, in ogni caso; la versione nuova ha la card solo dove il programma la conosce', () => {
        expect(valori(monta({ reason: 'sorgenti', versione_nuova: null }))).toEqual(['1.12.0', 'Dal terminale']);
        expect(valori(monta({ reason: 'manual_installation', versione_nuova: null }))).toEqual(['1.12.0', 'A mano']);
        expect(valori(monta({ reason: 'immagine', versione_nuova: null }))).toEqual(['1.12.0', "Cambiando l'immagine"]);
        expect(valori(monta({ reason: 'immagine', versione_nuova: '1.12.1' }))).toEqual(['1.12.0', '1.12.1', "Cambiando l'immagine"]);
        expect(valori(monta({ reason: 'gestita', versione_nuova: null }))).toEqual(['1.12.0', 'Da chi la gestisce']);

        expect(monta({ reason: 'sorgenti', versione_nuova: null }).find('[data-testid="card-aggiornamenti"]').classes()).toContain('md:grid-cols-2');
        expect(monta({ reason: 'immagine', versione_nuova: '1.12.1' }).find('[data-testid="card-aggiornamenti"]').classes()).toContain('md:grid-cols-3');
    });

    test('il riquadro: il titolo e la riga sotto in testa; i passi e il comando sotto una riga; solo la testa dove non c\'è niente da fare', () => {
        const sorgenti = monta({ reason: 'sorgenti', versione_nuova: null });
        const riquadro = sorgenti.find('[data-testid="riquadro-aggiornamento"]');
        expect(riquadro.find('[data-testid="titolo"]').element.tagName).toBe('H2');
        expect(riquadro.find('[data-testid="passi"]').exists()).toBe(true);
        expect(riquadro.find('[data-testid="comando"]').exists()).toBe(true);
        expect(riquadro.find('[data-testid="copia-comando"]').classes()).toContain('h-[30px]');

        const gestita = monta({ reason: 'gestita', versione_nuova: null }).find('[data-testid="riquadro-aggiornamento"]');
        expect(gestita.findAll(':scope > div')).toHaveLength(1);
    });

    test('il rimando alla guida Docker è un avviso grigio, non più azzurro', () => {
        const w = monta({ reason: 'immagine', versione_nuova: '1.12.1' });
        expect(w.text()).toContain('I comandi sono nella guida Docker del tuo sistema.');
        expect(w.html()).not.toContain('sky-');
    });
});

describe('la conferma del database, a metà aggiornamento', () => {
    const props = { currentVersion: '1.12.0', newVersion: '1.13.0', needsUpgrade: true, canBackup: true, paginaDiAttesa: true, errors: {} };
    const monta = (altre: Record<string, unknown> = {}) => mount(Confirm, { props: { ...props, ...altre }, global: { stubs: stub, mocks: { route } } });

    test('a sé, senza la cornice del programma: il logo sopra, la card stretta, la nota di licenza sotto', () => {
        const w = monta();
        expect(w.find('[data-testid="cornice"]').exists()).toBe(false);
        expect(w.find('[data-pagina-conferma]').classes()).toContain('bg-slate-50');
        expect(w.find('[data-card-conferma]').classes()).toEqual(expect.arrayContaining(['rounded-xl', 'shadow-2xs']));
        expect(w.find('[data-testid="licenza"]').exists()).toBe(true);
        expect(w.find('h1').text()).toBe('I file sono nuovi: resta il database');
        expect(w.find('[data-testid="versioni"]').text().replace(/\s+/g, ' ')).toBe('Si aggiornano le tabelle e le impostazioni, dalla 1.12.0 alla 1.13.0.');
    });

    test('la copia del database: una riga con l\'interruttore a destra, acceso; «Aggiorna il database» nero da 30 px', () => {
        const w = monta();
        const riga = w.find('[data-testid="copia-del-database"]');
        expect(riga.text()).toContain('Copia del database prima di aggiornare');
        expect(riga.find('[role="switch"]').attributes('data-state')).toBe('checked');
        const pulsante = w.find('[data-azione="aggiorna-il-database"]');
        expect(pulsante.text()).toBe('Aggiorna il database');
        expect(pulsante.classes()).toEqual(expect.arrayContaining(['h-[30px]', 'bg-neutral-950']));
    });

    test('«Pronto per l\'aggiornamento?» in un riquadro grigio, non più azzurro; la pagina di attesa quando c\'è', () => {
        const w = monta();
        expect(w.find('[data-testid="pronto"]').classes()).toContain('bg-muted/40');
        expect(w.find('[data-testid="pronto"]').text()).toContain('condòmini e collaboratori vedono una pagina di attesa');
        expect(w.html()).not.toContain('sky-');
    });

    test('senza la copia automatica: il riquadro che chiede la copia dal pannello dell\'hosting, e il pulsante acceso', () => {
        const w = monta({ canBackup: false });
        expect(w.find('[data-testid="copia-del-database"]').exists()).toBe(false);
        expect(w.find('[data-testid="copia-a-mano"]').text()).toContain('Prima di procedere, fai una copia del database');
        expect(w.find('[data-azione="aggiorna-il-database"]').attributes('disabled')).toBeUndefined();
    });

    test('spenta la copia, il pulsante resta spento finché non si conferma di aggiornare senza', async () => {
        const w = monta();
        await w.find('[role="switch"]').trigger('click');
        await nextTick();
        expect(w.find('[data-azione="aggiorna-il-database"]').attributes('disabled')).toBeDefined();
        expect(w.text()).toContain('Confermo di voler aggiornare senza una copia del database.');
    });

    test('niente da fare: «Sistema aggiornato» e «Torna alla dashboard» nero da 30 px', () => {
        const w = monta({ needsUpgrade: false });
        expect(w.find('h1').text()).toBe('Sistema aggiornato');
        expect(w.find('[data-testid="nulla-da-fare"]').text()).toContain('Non ci sono aggiornamenti del database pendenti.');
        const torna = w.find('a[href="/admin.dashboard"]');
        expect(torna.text()).toBe('Torna alla dashboard');
        expect(torna.classes()).toContain('h-[30px]');
    });
});

describe('l\'avvio', () => {
    test('nella forma della conferma: il logo e la card stretta, senza la nota di licenza', () => {
        const sorgente = fs.readFileSync('resources/js/pages/system/upgrade/Launch.vue', 'utf8');
        expect(sorgente).toContain('<AppLogoIcon');
        expect(sorgente).toContain('rounded-xl border border-border bg-card');
        expect(sorgente).not.toContain('<NotaDiLicenza');
        expect(sorgente).not.toContain('shadow-xl');
    });
});
