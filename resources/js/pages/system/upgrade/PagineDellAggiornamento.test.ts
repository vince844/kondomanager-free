// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le due pagine dell'aggiornamento senza layout.
 *
 * - La pagina delle novità con i passi saltati: il riquadro ambra, «Riprova i passi saltati» che rilancia solo quelli, «Apri il registro
 *   degli errori»; senza passi saltati niente riquadro. Il server: `tests/Feature/System/AggiornamentoCheSaltaUnPassoTest.php`.
 * - La pagina con l'aggiornamento dal pannello spento, nei cinque casi: la procedura manuale a passi, il contenitore con la versione nuova,
 *   il contenitore senza novità (mai «sei aggiornato»), l'installazione aggiornata da chi la gestisce, la copia dei sorgenti presa con git
 *   (il comando è quello del README: sono due copie, e devono dire lo stesso). Il server:
 *   `AvvisoDellaVersioneNuovaTest.php` e `AggiornamentiDellInstallazioneTest.php`.
 */
import { describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import fs from 'node:fs';

const inviati = vi.hoisted(() => [] as { url: string; dati: unknown }[]);
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ props: { version: '1.12.0' } }),
    router: { post: (url: string, dati: unknown) => inviati.push({ url, dati }) },
}));
const route = (nome: string, parametri?: Record<string, string>) => `/${nome}${parametri ? '?' + new URLSearchParams(parametri).toString() : ''}`;
(globalThis as Record<string, unknown>).route = route;

const Changelog = (await import('./Changelog.vue')).default;
const Disabled = (await import('./Disabled.vue')).default;

const stub = { NotaDiLicenza: { template: '<p data-testid="licenza" />' }, AggiornamentoGuide: true };
const log = { version: '1.12.0', date: '06/12/2026', features: ['Una novità'] };

describe('la pagina delle novità', () => {
    test('con un passo saltato: il riquadro, «Riprova» rilancia i passi saltati, il registro degli errori', async () => {
        const w = mount(Changelog, {
            props: {
                log,
                esito_aggiornamento: {
                    saltati: [{ chiave: 'ruoli_e_permessi', nome: 'Ruoli e permessi', conseguenza: 'chi lavora con te può non avere ancora i permessi nuovi di questa versione' }],
                    migrazioni_applicate: 2, fatto_il: null,
                },
            },
            global: { stubs: stub, mocks: { route } },
        });
        const riquadro = w.find('[data-testid="passi-saltati"]');

        expect(riquadro.text()).toContain('Un passo non è riuscito: ruoli e permessi');
        expect(riquadro.text()).toContain('Il programma funziona, ma chi lavora con te può non avere ancora i permessi nuovi di questa versione.');
        expect(w.find('[data-testid="passo-ruoli_e_permessi"]').text()).toContain('Saltato');
        expect(w.find('[data-testid="passo-database"]').text()).toContain('2 modifiche applicate');
        expect(w.find('[data-testid="barra-esito"]').text()).toContain('1 passo saltato');
        expect(w.find('[data-testid="registro-errori"]').attributes('href')).toBe('/logs.index?scheda=errori');

        await w.find('[data-testid="riprova-saltati"]').trigger('click');
        expect(inviati.at(-1)).toEqual({ url: '/system.upgrade.run', dati: { riprova_saltati: true } });
    });

    test('due passi saltati, con ATECO in maiuscolo', () => {
        const w = mount(Changelog, {
            props: {
                log,
                esito_aggiornamento: {
                    saltati: [
                        { chiave: 'comuni', nome: 'Elenco dei comuni', conseguenza: 'a' },
                        { chiave: 'ateco', nome: 'Classificazione ATECO', conseguenza: 'b' },
                    ],
                    migrazioni_applicate: null, fatto_il: null,
                },
            },
            global: { stubs: stub, mocks: { route } },
        });
        expect(w.find('[data-testid="passi-saltati"]').text()).toContain('Due passi non sono riusciti: elenco dei comuni, classificazione ATECO');
    });

    test('senza passi saltati niente riquadro, e la nota di licenza sotto', () => {
        const w = mount(Changelog, { props: { log, esito_aggiornamento: null }, global: { stubs: stub, mocks: { route } } });
        expect(w.find('[data-testid="passi-saltati"]').exists()).toBe(false);
        expect(w.find('[data-testid="licenza"]').exists()).toBe(true);
    });

    const tante = [
        'TOCCA IL DATABASE: Due tabelle nuove — Esegue da solo le migrazioni.',
        ...Array.from({ length: 10 }, (_, i) => `CORRETTO: Correzione numero ${i + 1} — Testo della correzione ${i + 1}.`),
        'NUOVO: La posta dell\'hosting — Per Altervista e simili.',
        'CAMBIA: Le email vecchie si fermano — Non partono più da sole.',
    ];
    const conTante = () => mount(Changelog, {
        props: { log: { version: '1.12.0-beta.16', date: '30/11/2026', features: tante }, esito_aggiornamento: null },
        global: { stubs: stub, mocks: { route } },
    });
    const titoli = (w: ReturnType<typeof conTante>) => w.findAll('[data-testid="voce-titolo"]').map((t) => t.text());

    test('senza il titolo grande: la barra dice versione, esito e passi; il collegamento alla dashboard sopra', () => {
        const w = conTante();
        expect(w.find('h1').exists()).toBe(false);
        expect(w.find('[data-testid="barra-esito"]').text()).toContain('Aggiornato alla 1.12.0-beta.16');
        expect(w.find('[data-testid="barra-esito"]').text()).toContain('Nessun errore');
        expect(w.find('a').attributes('href')).toBe('/admin.dashboard');
    });

    test('la voce del database sta a parte, con «Dettagli» che apre il testo', async () => {
        const w = conTante();
        const avviso = w.find('[data-testid="avviso-database"]');
        expect(avviso.text()).toContain('Questa versione cambia il database');
        expect(avviso.text()).toContain('Due tabelle nuove');
        expect(avviso.text()).not.toContain('Esegue da solo le migrazioni.');
        await w.find('[data-testid="database-dettagli"]').trigger('click');
        expect(w.find('[data-testid="avviso-database"]').text()).toContain('Esegue da solo le migrazioni.');
        expect(titoli(w)).not.toContain('Due tabelle nuove');
    });

    test('prima ciò che cambia, poi le cose nuove, poi le correzioni; ne mostra otto e «Mostra tutte» le altre', async () => {
        const w = conTante();
        expect(titoli(w).slice(0, 3)).toEqual(['Le email vecchie si fermano', 'La posta dell\'hosting', 'Correzione numero 1']);
        expect(titoli(w)).toHaveLength(8);
        await w.find('[data-testid="mostra-tutte"]').trigger('click');
        expect(titoli(w)).toHaveLength(12);
    });

    test('un filtro mostra tutte le voci di quel tipo; la ricerca trova anche nel testo, senza accenti', async () => {
        const w = conTante();
        await w.find('[data-testid="filtro-corretto"]').trigger('click');
        expect(titoli(w)).toHaveLength(10);
        await w.find('[data-testid="filtro-tutte"]').trigger('click');
        await w.find('[data-testid="cerca-novita"]').setValue('piu da sole');
        expect(titoli(w)).toEqual(['Le email vecchie si fermano']);
    });

    test('una riga si apre sul suo testo e si richiude', async () => {
        const w = conTante();
        const riga = w.find('[data-testid="voce"]');
        expect(riga.text()).not.toContain('Non partono più da sole.');
        await riga.find('button').trigger('click');
        expect(w.find('[data-testid="voce"]').text()).toContain('Non partono più da sole.');
        await w.find('[data-testid="voce"] button').trigger('click');
        expect(w.find('[data-testid="voce"]').text()).not.toContain('Non partono più da sole.');
    });
});

describe('gli aggiornamenti dal pannello spenti', () => {
    const monta = (props: Record<string, unknown>) => mount(Disabled, { props: props as never, global: { stubs: stub, mocks: { route } } });

    test('installazione manuale: la procedura, a cinque passi, fino alla conferma del database', () => {
        const w = monta({ reason: 'manual_installation', message: 'x', versione_nuova: null });
        expect(w.find('[data-testid="titolo"]').text()).toBe('Aggiornamenti automatici non disponibili');
        const passi = w.findAll('[data-testid="passi"] li').map((li) => li.text().replace(/\s+/g, ' '));
        expect(passi).toHaveLength(5);
        expect(w.text()).toContain('index.php');
        // Il file di setup mette i file nuovi, poi manda alla pagina di conferma: il database si aggiorna solo con il pulsante, non da solo.
        expect(passi[3]).toContain('Premi «Aggiorna ora» e non chiudere la pagina');
        expect(passi[4]).toContain('Si apre la pagina di conferma (se serve, accedi come amministratore): premi Aggiorna il database.');
        expect(w.text()).not.toContain('si completa da solo');
    });

    test('contenitore con la versione nuova: «È uscita la 1.12.1», due passi, niente procedura manuale', () => {
        const w = monta({ reason: 'immagine', versione_nuova: '1.12.1', message: 'x' });
        expect(w.find('[data-testid="titolo"]').text()).toBe('È uscita la 1.12.1');
        expect(w.findAll('[data-testid="passi"] li')).toHaveLength(2);
        expect(w.text()).not.toContain('index.php');
    });

    test('contenitore senza novità: come si aggiorna, mai «sei aggiornato»', () => {
        const w = monta({ reason: 'immagine', versione_nuova: null, message: 'x' });
        expect(w.find('[data-testid="titolo"]').text()).toBe("Si aggiorna cambiando l'immagine");
        expect(w.text().toLowerCase()).not.toContain('aggiornat');
        expect(w.find('[data-testid="passi"]').exists()).toBe(false);
    });

    test('aggiornata da chi la gestisce: non c\'è niente da fare, niente procedura', () => {
        const w = monta({ reason: 'gestita', versione_nuova: null, message: 'x' });
        expect(w.find('[data-testid="titolo"]').text()).toBe("Gli aggiornamenti li fa chi gestisce l'installazione");
        expect(w.text()).toContain('Non devi fare niente');
        expect(w.text()).not.toContain('index.php');
    });

    test('copia dei sorgenti presa con git: il terminale e il comando del README, mai il file `index.php`', () => {
        const w = monta({ reason: 'sorgenti', versione_nuova: null, message: 'x' });
        expect(w.find('[data-testid="titolo"]').text()).toBe('Questa installazione si aggiorna dal terminale');
        expect(w.text()).toContain('È una copia dei sorgenti presa con git');
        expect(w.findAll('[data-testid="passi"] li')).toHaveLength(2);
        expect(w.text()).not.toContain('index.php');

        const readme = fs.readFileSync('README.md', 'utf8');
        const inizio = readme.indexOf('git pull origin main');
        const delReadme = readme.slice(inizio, readme.indexOf('\n```', inizio));
        expect(delReadme).toContain('kondomanager:aggiorna');
        expect(w.find('[data-testid="comando"]').element.textContent).toBe(delReadme);
    });

    test('«Copia il comando» mette negli appunti proprio quel comando', async () => {
        const scrivi = vi.fn().mockResolvedValue(undefined);
        Object.defineProperty(navigator, 'clipboard', { value: { writeText: scrivi }, configurable: true });
        Object.defineProperty(window, 'isSecureContext', { value: true, configurable: true });
        const w = monta({ reason: 'sorgenti', versione_nuova: null, message: 'x' });

        await w.find('[data-testid="copia-comando"]').trigger('click');
        await flushPromises();

        expect(scrivi).toHaveBeenCalledWith(w.find('[data-testid="comando"]').element.textContent);
        expect(w.find('[data-testid="copia-comando"]').text()).toBe('Copiato');
    });

    test('in ogni caso «Torna alla dashboard» e la nota di licenza sotto il riquadro', () => {
        for (const reason of ['manual_installation', 'immagine', 'gestita', 'sorgenti']) {
            const w = monta({ reason, versione_nuova: null, message: 'x' });
            expect(w.find('a').attributes('href')).toBe('/admin.dashboard');
            expect(w.find('[data-testid="licenza"]').exists()).toBe(true);
        }
    });
});
