// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La forma delle cinque pagine dell'importazione nella grafica nuova: la strada dei cinque passi in cima, le card che dicono solo il fatto, le domande
 * prima di ciò che si legge e basta, le card della verifica che filtrano l'elenco. Che cosa mandano al server è in `importazioneAzioni.test.ts`.
 */
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { reactive } from 'vue';
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type DOMWrapper, type VueWrapper } from '@vue/test-utils';
import {
    aMeta, collisione, conferma, controllo, DESTINAZIONE, esito, hub, legami, livelloVerifica, riconoscimento, rigaEsito, rilievo, rotta, SALDO, STUBS, unFile, verifica,
} from './datiDiProva';

const replace = vi.fn();
/** L'indirizzo della pagina: la verifica ci tiene il filtro. */
let indirizzo = '/importa-dati/u-1/verifica';
let moduli: Record<string, any>[] = [];
function moduloFinto(dati: Record<string, unknown>) {
    const m: Record<string, any> = reactive({
        ...dati, errors: {}, processing: false, progress: null, post: vi.fn(), delete: vi.fn(),
        clearErrors: (...quali: string[]) => { m.errors = quali.length ? Object.fromEntries(Object.entries(m.errors).filter(([k]) => !quali.includes(k))) : {}; return m; },
        setError: (k: string | Record<string, string>, v?: string) => { m.errors = { ...m.errors, ...(typeof k === 'string' ? { [k]: v } : k) }; return m; },
        reset: () => m, transform: () => m,
    });
    moduli.push(m);

    return m;
}
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ url: indirizzo, props: { flash: {} } }),
    useForm: (dati: Record<string, unknown>) => moduloFinto(dati),
    router: { post: vi.fn(), put: vi.fn(), delete: vi.fn(), replace: (...a: unknown[]) => replace(...a) },
}));
vi.mock('@/components/MenuFiltroSelect.vue', async () => ({ default: (await import('./datiDiProva')).MenuFinto }));
(globalThis as Record<string, unknown>).route = rotta;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Hub = (await import('./ImportHub.vue')).default;
const Riconoscimento = (await import('./ImportRiconoscimento.vue')).default;
const Verifica = (await import('./ImportVerifica.vue')).default;
const Anteprima = (await import('./ImportAnteprima.vue')).default;
const Esito = (await import('./ImportEsito.vue')).default;

let pagina: VueWrapper | null = null;
const monta = (componente: unknown, props: unknown) => {
    pagina = mount(componente as never, { props: props as never, global: { stubs: STUBS, mocks: { route: rotta } } });

    return pagina;
};
beforeEach(() => { moduli = []; indirizzo = '/importa-dati/u-1/verifica'; replace.mockReset(); });
afterEach(() => {
    pagina?.unmount();
    pagina = null;
});

const parola = (e: DOMWrapper<Element> | VueWrapper) => e.text().replace(/\s+/g, ' ').trim();
/** Il testo come si legge, con uno spazio fra un pezzo e l'altro: `text()` li attacca. */
const letta = (e: DOMWrapper<Element>) => {
    const pezzi: string[] = [];
    const giro = document.createTreeWalker(e.element, NodeFilter.SHOW_TEXT);
    while (giro.nextNode()) if (giro.currentNode.textContent?.trim()) pezzi.push(giro.currentNode.textContent.trim());

    return pezzi.join(' ').replace(/\s+/g, ' ').replace(/ ([.,])/g, '$1');
};
const parte = (w: VueWrapper | DOMWrapper<Element>, nome: string) => w.find(`[data-testid="${nome}"]`);
const pulsante = (w: VueWrapper | DOMWrapper<Element>, testo: string) => w.findAll('button').find((b) => parola(b).startsWith(testo));
/** Nella pagina `a` viene prima di `b`. */
const prima = (a: DOMWrapper<Element>, b: DOMWrapper<Element>) =>
    Boolean(a.element.compareDocumentPosition(b.element) & Node.DOCUMENT_POSITION_FOLLOWING);
const avvisi = (n: number) => Array.from({ length: n }, (_, i) => rilievo(`Avviso numero ${i + 1}.`, { riga: i + 1 }));

const PAGINE = [
    { nome: 'I file', componente: Hub, props: hub(), titolo: 'Importa dati', passo: 'I file', indietro: false, dietro: [] as string[] },
    { nome: 'Riconoscimento', componente: Riconoscimento, props: riconoscimento(), titolo: 'Riconoscimento dei file', passo: 'Riconoscimento', indietro: true, dietro: [] },
    { nome: 'Verifica', componente: Verifica, props: verifica(), titolo: 'Verifica dei file', passo: 'Verifica', indietro: true, dietro: ['/import.riconoscimento/u-1'] },
    { nome: 'Conferma', componente: Anteprima, props: conferma(), titolo: 'Cosa sto per scrivere', passo: 'Conferma', indietro: true, dietro: ['/import.riconoscimento/u-1', '/import.verifica/u-1'] },
    { nome: 'Esito', componente: Esito, props: esito(), titolo: 'Esito dell\'importazione', passo: 'Esito', indietro: true, dietro: [] },
];

describe.each(PAGINE)('il telaio: $nome', ({ componente, props, titolo, passo, indietro, dietro }) => {
    test('il fondo grigio, niente testata vecchia, il titolo per chi legge lo schermo', () => {
        const w = monta(componente, props);
        expect(w.find('.telaio').attributes('data-sfondo')).toBe('grigio');
        expect(w.find('.testata-vecchia').exists()).toBe(false);
        expect(w.findAll('h1')).toHaveLength(1);
        expect(parola(w.find('h1'))).toBe(titolo);
        expect(w.find('h1').classes()).toContain('sr-only');
    });

    test('in alto «Guida» è l\'ultimo comando, nero, e apre la guida; «Importa dati» riporta all\'inizio', async () => {
        const w = monta(componente, props);
        const guida = w.find('[data-azione="guida"]');
        expect(parola(guida)).toBe('Guida');
        expect(guida.classes()).toContain('bg-neutral-950');
        expect(w.find('.guida-finta').attributes('data-aperta')).toBe('no');
        await guida.trigger('click');
        expect(w.find('.guida-finta').attributes('data-aperta')).toBe('si');

        const inizio = w.find('[data-azione="importa-dati"]');
        expect(inizio.exists()).toBe(indietro);
        if (indietro) {
            expect(inizio.attributes('href')).toBe('/import.index');
            expect(prima(inizio, guida)).toBe(true);
        }
    });

    test('la strada dei cinque passi: il passo di adesso, e i collegamenti solo dove si può tornare', () => {
        const strada = parte(monta(componente, props), 'strada');
        expect(strada.findAll('li').map((li) => parola(li).replace(/^\d/, '').trim())).toEqual(['I file', 'Riconoscimento', 'Verifica', 'Conferma', 'Esito']);
        expect(strada.findAll('[aria-current="step"]')).toHaveLength(1);
        expect(parola(strada.find('[aria-current="step"]'))).toContain(passo);
        expect(strada.findAll('a').map((a) => a.attributes('href'))).toEqual(dietro);
    });

    test('al telefono la strada è una riga con la barra, e si apre', async () => {
        const telefono = parte(monta(componente, props), 'strada-telefono');
        expect(parola(telefono)).toMatch(new RegExp(`^Passo \\d di 5\\s?${passo}`));
        const apri = telefono.find('button');
        expect(apri.attributes('aria-expanded')).toBe('false');
        await apri.trigger('click');
        expect(apri.attributes('aria-expanded')).toBe('true');
        expect(telefono.findAll('li')).toHaveLength(5);
    });

    test('ogni pulsante ha il suo tipo e il suo nome', () => {
        for (const b of monta(componente, props).findAll('button')) {
            expect(b.attributes('type'), b.html().slice(0, 120)).toBe('button');
            expect(parola(b) || b.attributes('aria-label'), b.html().slice(0, 120)).toBeTruthy();
        }
    });
});

describe('I file', () => {
    const scegli = async (w: VueWrapper, file: File[]) => {
        const campo = w.find('input[type="file"]');
        Object.defineProperty(campo.element, 'files', { value: file, configurable: true });
        await campo.trigger('change');
    };
    const righe = (w: VueWrapper) => parte(w, 'file-scelti').findAll('li');

    test('il lavoro a metà viene per primo, una riga per importazione; senza, la parte non c\'è', () => {
        const w = monta(Hub, hub({ interrotte: [aMeta(), aMeta({ uuid: 'u-b', condominio: 'Residenza Le Querce' })] }));
        expect(w.findAll('[data-importazione]').map((r) => r.attributes('data-importazione'))).toEqual(['u-a', 'u-b']);
        expect(parola(w.find('[data-importazione="u-a"]'))).toContain('«Unità immobiliari», 4 livelli su 8');
        expect(prima(parte(w, 'importazioni-a-meta'), parte(w, 'i-file'))).toBe(true);
        w.unmount();
        expect(parte(monta(Hub, hub()), 'importazioni-a-meta').exists()).toBe(false);
    });

    test('due importazioni con gli stessi primi file si distinguono: il file dei saldi e le scelte già fatte, e «Riprendi» va dove dice il server', () => {
        const stessi = { condominio: null, file_nomi: ['elenco_unita.xls', 'anagrafica_millesimi.xls', 'riparto.xls'], file: 3, livello_corrente: null, posizione: null, ha_scritto: false };
        const w = monta(Hub, hub({ interrotte: [
            aMeta({ ...stessi, uuid: 'u-a', file_dei_saldi: 'riparto_ritoccato.xls' }),
            aMeta({ ...stessi, uuid: 'u-b', file_dei_saldi: 'riparto.xls', con_scelte: true, riprendi: '/import/u-b/anteprima' }),
            aMeta({ ...stessi, uuid: 'u-c', con_scelte: true, riprendi: '/import/u-c/anteprima' }),
        ] }));
        const riga = (u: string) => w.find(`[data-importazione="${u}"]`);
        expect(parola(riga('u-a'))).toContain('3 file, saldi da «riparto_ritoccato.xls»');
        expect(parola(riga('u-a'))).not.toContain('scelt');
        expect(parola(riga('u-b'))).toContain('3 file, saldi da «riparto.xls» · con delle scelte già fatte');
        expect(parola(riga('u-c'))).toContain('3 file · con delle scelte già fatte');
        expect(['u-a', 'u-b', 'u-c'].map((u) => riga(u).find('a').attributes('href'))).toEqual(['/import/u-a/riconoscimento', '/import/u-b/anteprima', '/import/u-c/anteprima']);
    });

    test('senza file il pulsante si vede ed è spento, con un file si accende e lo conta', async () => {
        const w = monta(Hub, hub());
        expect(parte(w, 'file-scelti').exists()).toBe(false);
        expect(pulsante(w, 'Carica i file')!.attributes('disabled')).toBeDefined();
        await scegli(w, [new File(['a'], 'a.xls')]);
        expect(pulsante(w, 'Carica 1 file')!.attributes('disabled')).toBeUndefined();
    });

    test('ogni file ha il nome, il peso e la sua ×', async () => {
        const w = monta(Hub, hub());
        await scegli(w, [new File(['a'.repeat(2048)], 'a.xls'), new File(['b'], 'b.xls')]);
        expect(parola(righe(w)[0])).toMatch(/^a\.xls · 2([,.]0+)? KB/);
        await righe(w)[0].find('button[aria-label="Togli a.xls"]').trigger('click');
        expect(righe(w).map((r) => parola(r).split(' ')[0])).toEqual(['b.xls']);
    });

    test('un file tolto si può riscegliere: dopo la scelta il campo si svuota', async () => {
        const w = monta(Hub, hub());
        const svuota = vi.fn();
        Object.defineProperty(w.find('input[type="file"]').element, 'value', { configurable: true, get: () => 'C:\\fakepath\\a.xls', set: svuota });
        await scegli(w, [new File(['a'], 'a.xls')]);
        expect(svuota).toHaveBeenCalledWith('');
        expect(righe(w)).toHaveLength(1);
    });

    test('l\'errore di un file sta sulla riga di quel file, e ci resta se se ne toglie un altro', async () => {
        const w = monta(Hub, hub());
        await scegli(w, ['a.xls', 'b.pdf', 'c.xls', 'd.doc'].map((n) => new File(['x'], n)));
        moduli.find((m) => 'file' in m)!.errors = { 'file.1': 'Accetto solo file xls, xlsx, csv.', 'file.3': 'Il file supera il limite.' };
        await flushPromises();
        const conErrore = () => righe(w).map((r) => [parola(r).split(' ')[0], /Accetto solo/.test(r.text()) ? 'formato' : /supera/.test(r.text()) ? 'peso' : '']);
        expect(conErrore()).toEqual([['a.xls', ''], ['b.pdf', 'formato'], ['c.xls', ''], ['d.doc', 'peso']]);

        await righe(w)[0].find('button').trigger('click');
        expect(conErrore()).toEqual([['b.pdf', 'formato'], ['c.xls', ''], ['d.doc', 'peso']]);
        await righe(w)[0].find('button').trigger('click');
        expect(conErrore()).toEqual([['c.xls', ''], ['d.doc', 'peso']]);
    });

    test('un errore che non è di un file solo si vede lo stesso', async () => {
        const w = monta(Hub, hub());
        await scegli(w, [new File(['a'], 'a.xls')]);
        moduli.find((m) => 'file' in m)!.errors = { file: 'Al massimo 20 file per volta.' };
        await flushPromises();
        expect(w.text()).toContain('Al massimo 20 file per volta.');
    });

    test('mentre carica il pulsante è spento e dice a che punto è', async () => {
        const w = monta(Hub, hub());
        await scegli(w, [new File(['a'], 'a.xls')]);
        Object.assign(moduli.find((m) => 'file' in m)!, { processing: true, progress: { percentage: 42 } });
        await flushPromises();
        const b = pulsante(w, 'Carico i file… 42%');
        expect(b).toBeDefined();
        expect(b!.attributes('disabled')).toBeDefined();
    });

    // Decisione 1467: niente pulsante «Scegli i file», né nella zona vuota né in quella stretta con i file già scelti; la zona intera apre la scelta.
    test('la zona intera apre la scelta dei file: con un clic, con Invio e con Spazio; il pulsante «Scegli i file» non c\'è più', async () => {
        const w = monta(Hub, hub());
        const zona = parte(w, 'zona-dei-file');
        const campo = parte(w, 'campo-dei-file');
        const apre = vi.spyOn(campo.element as HTMLInputElement, 'click').mockImplementation(() => undefined);

        expect(pulsante(w, 'Scegli i file')).toBeUndefined();
        expect(zona.findAll('button')).toHaveLength(0);
        // Un pulsante per la tastiera e per chi non vede: si raggiunge con Tab, dice che apre la scelta, e la riga dei formati è la descrizione.
        expect(zona.attributes('role')).toBe('button');
        expect(zona.attributes('tabindex')).toBe('0');
        expect(zona.attributes('aria-label')).toBe('Scegli i file da caricare');
        expect(w.get(`#${zona.attributes('aria-describedby')}`).text()).toContain('XLS, XLSX, CSV · massimo 25 MB per file');
        // Il contorno al focus della tastiera.
        expect(zona.classes()).toEqual(expect.arrayContaining(['focus-visible:ring-[3px]', 'focus-visible:border-neutral-950']));
        // Il campo file sta fuori dalla zona: il suo clic non torna alla zona.
        expect(zona.element.contains(campo.element)).toBe(false);

        await zona.trigger('click');
        expect(apre).toHaveBeenCalledTimes(1);
        await zona.trigger('keydown', { key: 'Enter' });
        expect(apre).toHaveBeenCalledTimes(2);
        await zona.trigger('keydown', { key: ' ' });
        expect(apre).toHaveBeenCalledTimes(3);
        await zona.trigger('keydown', { key: 'a' });
        expect(apre).toHaveBeenCalledTimes(3);
    });

    test('con i file già scelti la zona stretta apre anche lei la scelta, senza il pulsante; il trascinamento e l\'elenco restano', async () => {
        const w = monta(Hub, hub());
        const campo = parte(w, 'campo-dei-file');
        Object.defineProperty(campo.element, 'files', { value: [new File(['a'], 'a.xls')], configurable: true });
        await campo.trigger('change');
        const zona = parte(w, 'zona-dei-file');
        expect(parola(zona)).toContain('Trascina qui altri file');
        expect(zona.findAll('button')).toHaveLength(0);
        expect(zona.attributes('aria-label')).toBe('Scegli altri file da caricare');
        const apre = vi.spyOn(campo.element as HTMLInputElement, 'click').mockImplementation(() => undefined);
        await zona.trigger('click');
        expect(apre).toHaveBeenCalledTimes(1);

        await zona.trigger('drop', { dataTransfer: { files: [new File(['b'], 'b.xls')] } });
        expect(parte(w, 'file-scelti').findAll('li')).toHaveLength(2);
    });

    test('le quattro stampe di Danea, i formati e il peso massimo del server', () => {
        const w = monta(Hub, hub({ dimensione_massima: '8 MB' }));
        expect(parte(w, 'le-stampe-di-danea').findAll('li').map((l) => parola(l))).toEqual([
            expect.stringContaining('Elenco unità'), expect.stringContaining('Anagrafica + millesimi'),
            expect.stringContaining('Consuntivo ripartizioni per unità'), expect.stringContaining('Bilancio consuntivo per conto'),
        ]);
        expect(parola(parte(w, 'zona-dei-file'))).toContain('XLS, XLSX, CSV · massimo 8 MB per file');
    });

    test('sotto la strada dei passi si va dritti ai file, senza un titolo in mezzo', () => {
        const w = monta(Hub, hub());
        expect(parola(parte(w, 'i-file'))).not.toContain('Carica i file del vecchio gestionale');
        expect(parola(parte(w, 'zona-dei-file'))).toContain('Trascina qui i file del vecchio gestionale');
        expect(parola(parte(w, 'zona-dei-file'))).toContain('Tutti insieme, in qualsiasi ordine: che cosa c\'è in ognuno lo capisco io.');
    });

    test('dove entrano i dati: due blocchi che si spiegano da soli, senza la domanda sopra', () => {
        const quale = parte(monta(Hub, hub()), 'quale-condominio');
        expect(parola(quale)).not.toContain('In quale condominio entrano i dati?');
        expect(quale.findAll('h2').map(parola)).toEqual(['Un condominio nuovo', 'Un condominio che hai già']);
        expect(parola(quale)).toContain('Con le stampe di Danea in Excel o il modello compilato a mano');
        // Il modello compilato a mano entra anche in un condominio che c'è già (lo trova dal codice fiscale o dal nome): il blocco diceva solo l'export di Danea.
        expect(parola(quale)).toContain('Con il modello compilato a mano: lo riconosco dal codice fiscale o dal nome.');
        expect(parola(quale)).toContain('O con l\'export «Import/Export tramite Excel» di Danea: lì il nome non c\'è, quindi lo scegli tu nella verifica, e deve avere un esercizio aperto.');
    });

    test('le due rassicurazioni stanno insieme nella barra, con una sola icona', () => {
        const w = monta(Hub, hub());
        const frasi = parte(w, 'barra').find('[data-rassicurazioni]');
        expect(parola(frasi)).toContain('Caricarli non scrive niente: in archivio entra solo ciò che confermi alla fine.');
        expect(parola(frasi)).toContain('I file restano su questo server, in una cartella privata');
        expect(frasi.findAll('svg')).toHaveLength(1);
        expect(w.text().match(/I file restano su questo server/g)).toHaveLength(1);
    });
});

describe('Riconoscimento', () => {
    test('una riga per file, con il menu del tipo, ciò che ne ricavo e l\'affidabilità', () => {
        const w = monta(Riconoscimento, riconoscimento([
            unFile(), unFile({ id: 8, nome: 'b.xls', forzato: true, confidenza: 71, fiducia: 'media' }),
            unFile({ id: 9, nome: 'c.xls', tipo: null, produce: null, importabile: false, confidenza: null, fiducia: 'nessuna' }),
        ]));
        expect(parola(parte(w, 'riconoscimento'))).not.toContain('Ho riconosciuto');
        expect(parola(w.find('[data-esito]'))).toBe('Ho riconosciuto 2 file su 3: per l\'altro scegli tu il tipo, oppure escludilo.');
        const riga = (id: number) => parola(w.find(`[data-file="${id}"]`));
        expect(riga(7)).toContain('Ne ricavo: Persone · Unità');
        expect(riga(7)).toContain('sicuro al 98%');
        expect(riga(8)).toContain('scelto da te');
        expect(riga(8)).not.toContain('71%');
        expect(riga(9)).toContain('da scegliere');
        expect(riga(9)).toContain('Non so cosa sia: scegli tu il tipo, oppure escludilo.');
        expect(w.findAll('.menu-finto').map((m) => m.attributes('data-valore'))).toEqual(['elenco_unita', 'elenco_unita', '']);
        expect(w.find('.menu-finto').text()).toContain('Elenco unità | Riparto consuntivo | Elenco attività');
        expect(w.find('.menu-finto').attributes('aria-label')).toContain('Elenco unità.xls');
    });

    test('l\'elenco non ha l\'intestazione da foglio di calcolo, ma chi usa un lettore di schermo sente i nomi delle colonne', () => {
        const w = monta(Riconoscimento, riconoscimento([unFile()]));
        const testa = w.find('[role="table"] > [role="row"]');
        expect(testa.classes()).toEqual(['sr-only']);
        expect(testa.findAll('[role="columnheader"]').map(parola)).toEqual(['File', 'Che cos\'è', 'Affidabilità', 'Azione']);
        expect(parte(w, 'riconoscimento').html()).not.toContain('bg-muted/50');
    });

    test('la barra dice il conto, che cosa resta da fare e che niente è ancora scritto; il pulsante dice quanti file passano', () => {
        const ignoto = { tipo: null, produce: null, importabile: false, confidenza: null, fiducia: 'nessuna' as const };
        const pratiche = { tipo: 'elenco_attivita', produce: 'Niente', importabile: false };
        const casi: [ReturnType<typeof unFile>[], string, string][] = [
            [[unFile(), unFile({ id: 8 })], 'Ho riconosciuto 2 file su 2 e li uso tutti.', 'Verifica 2 file'],
            [[unFile()], 'Ho riconosciuto il file e lo uso.', 'Verifica 1 file'],
            [[unFile(), unFile({ id: 8, ...ignoto }), unFile({ id: 9, ...ignoto })], 'Ho riconosciuto 1 file su 3: per gli altri scegli tu il tipo, oppure escludili.', 'Verifica 1 file'],
            [[unFile({ ...ignoto })], 'Non ho riconosciuto il file: scegli tu il tipo, oppure escludilo.', 'Verifica i file'],
            [[unFile(), unFile({ id: 8, ...pratiche })], 'Ho riconosciuto 2 file su 2, ma ne uso 1: nell\'elenco c\'è scritto perché.', 'Verifica 1 file'],
        ];
        for (const [file, frase, pulsanteAvanti] of casi) {
            const barra = parte(monta(Riconoscimento, riconoscimento(file)), 'barra');
            expect(parola(barra.find('[data-esito]'))).toBe(frase);
            expect(parola(barra)).toContain('Se ho sbagliato un tipo, cambialo tu nell\'elenco. Niente è ancora entrato in archivio.');
            expect(parola(barra.find('a'))).toBe(pulsanteAvanti);
        }
    });

    test('esclusi tutti i file, la barra dice che non ne resta nessuno e non offre la verifica', () => {
        const barra = parte(monta(Riconoscimento, riconoscimento([])), 'barra');
        expect(barra.findAll('p').map(parola)).toEqual(['Non resta nessun file: torna a «Importa dati» e caricane altri.', 'Niente è ancora entrato in archivio.']);
        expect(barra.find('a').exists()).toBe(false);
    });

    test('un tipo che non entra lo dice al posto di «Ne ricavo», e l\'errore di lettura si vede', () => {
        const w = monta(Riconoscimento, riconoscimento([
            unFile({ tipo: 'elenco_attivita', produce: 'Niente: Kondomanager non importa le pratiche', importabile: false }), unFile({ id: 8, errore: 'Il file è protetto da password.' }),
        ]));
        expect(parola(w.find('[data-file="7"]'))).toContain('Niente: Kondomanager non importa le pratiche');
        expect(parola(w.find('[data-file="7"]'))).not.toContain('Ne ricavo');
        expect(parola(w.find('[data-file="8"]'))).toContain('Il file è protetto da password.');
    });

    test('le colonne si aprono dentro la riga del file, e all\'inizio sono chiuse', async () => {
        const w = monta(Riconoscimento, riconoscimento([unFile(), unFile({ id: 8, nome: 'b.xls', colonne_riconosciute: ['Nome'], colonne_ignorate: [] })]));
        const riga = w.find('[data-file="7"]');
        expect(parte(w, 'colonne-del-file').exists()).toBe(false);
        const apri = pulsante(riga, '2 colonne lette, 1 ignorata')!;
        expect(apri.attributes('aria-expanded')).toBe('false');
        await apri.trigger('click');
        expect(apri.attributes('aria-expanded')).toBe('true');
        expect(parte(w.find('[data-file="8"]'), 'colonne-del-file').exists()).toBe(false);

        // Lette e ignorate stanno in due righe separate, ognuna con il suo conto.
        const lette = riga.find('[data-colonne="lette"]');
        const ignorate = riga.find('[data-colonne="ignorate"]');
        expect(parola(lette)).toMatch(/^2 lette/);
        expect(parola(lette)).not.toContain('Colore etichetta');
        expect(parola(ignorate)).toMatch(/^1 ignorata/);
        expect(parola(ignorate)).toContain('Colore etichetta');
        expect(parola(ignorate)).toContain('Se ti servono, scrivici.');

        const altra = pulsante(w.find('[data-file="8"]'), '1 colonna letta, 0 ignorate')!;
        await altra.trigger('click');
        expect(parola(w.find('[data-file="8"] [data-colonne="lette"]'))).toMatch(/^1 letta/);
        expect(w.findAll('[data-file="8"] [data-colonne="ignorate"] p').map(parola)).toEqual(['0 ignorate', 'Di questo file ho letto tutto.']);
    });

    test('il conto delle colonne sta sulla riga di peso e foglio, non su una terza riga', () => {
        const riga = monta(Riconoscimento, riconoscimento([unFile()])).find('[data-file="7"]');
        expect(parola(riga.find('[data-nome]'))).not.toContain('colonne');
        const dati = riga.find('[data-dati]');
        expect(parola(dati)).toContain('KB');
        expect(pulsante(dati, '2 colonne lette, 1 ignorata')).toBeTruthy();
    });

    test('un file in cui non ho letto nessuna colonna lo dice', async () => {
        const w = monta(Riconoscimento, riconoscimento([unFile({ colonne_riconosciute: [], colonne_ignorate: ['Boh'] })]));
        await pulsante(w, '0 colonne lette, 1 ignorata')!.trigger('click');
        expect(w.findAll('[data-colonne="lette"] p').map(parola)).toEqual(['0 lette', 'Di questo file non ho letto niente.']);
    });
});

describe('Verifica', () => {
    const numero = (w: VueWrapper, card: string) => parola(w.find(`[data-card-filtro="${card}"] span.tabular-nums`));
    const cassetto = (w: VueWrapper, livello: string) => w.find(`[data-livello="${livello}"] [data-cassetto]`);
    const livelli = (w: VueWrapper) => w.findAll('[data-livello]').map((l) => l.attributes('data-livello'));
    const riga = (w: VueWrapper, livello: string) => w.find(`[data-livello="${livello}"]`);
    const piede = (w: VueWrapper) => w.findAll('[data-piede] p').map(parola);
    const daDecidere = (n: number) => Array.from({ length: n }, (_, i) => rilievo(`Persona ${i + 1} c'è già.`, { severita: 'da_decidere', rimedio: 'Decidi.', chiave_decisione: `soggetti:${i + 1}` }));
    const errore = rilievo('L\'unità non ha una sigla.', { severita: 'errore', rimedio: 'Scrivi una sigla.', riga: 12, colonna: 'Sigla', foglio: '1 unità' });
    /** Cinque livelli come arrivano dai file, con due cose da decidere e un errore. */
    const misti = () => verifica({
        senza_errori: false, confermabile: false,
        livelli: [
            livelloVerifica('tabelle', 'Tabelle millesimali', { contatori: { totali: 8, valide: 8, da_decidere: 0, errori: 0 }, avvisi: avvisi(3) }),
            livelloVerifica('condominio', 'Condominio ed esercizio', { contatori: { totali: 1, valide: 1, da_decidere: 2, errori: 0 }, da_decidere: daDecidere(2) }),
            livelloVerifica('capitoli', 'Capitoli di spesa', { contatori: { totali: 22, valide: 22, da_decidere: 0, errori: 0 } }),
            livelloVerifica('unita', 'Unità immobiliari', { contatori: { totali: 24, valide: 23, da_decidere: 0, errori: 1 }, errori: [errore], avvisi: avvisi(2) }),
            livelloVerifica('saldi', 'Saldi di apertura', { contatori: { totali: 6, valide: 0, da_decidere: 1, errori: 0 }, da_decidere: daDecidere(1) }),
        ],
    });

    test('quattro card: uno zero è grigio, il colore c\'è solo se c\'è qualcosa, e senza filtro è accesa «Righe lette»', () => {
        const w = monta(Verifica, verifica({ livelli: [livelloVerifica('soggetti', 'Persone', { contatori: { totali: 33, valide: 31, da_decidere: 2, errori: 0 } })] }));
        expect(w.findAll('[data-card-filtro]').map((c) => [c.attributes('data-card-filtro'), numero(w, c.attributes('data-card-filtro')!), c.attributes('aria-pressed')]))
            .toEqual([['tutte', '33', 'true'], ['valide', '31', 'false'], ['da-decidere', '2', 'false'], ['errori', '0', 'false']]);
        expect(w.find('[data-card-filtro="da-decidere"] span.tabular-nums').classes().join(' ')).toMatch(/text-amber/);
        expect(w.find('[data-card-filtro="errori"] span.tabular-nums').classes().join(' ')).toMatch(/text-muted-foreground/);
        expect(w.find('[data-card-filtro="errori"] span.tabular-nums').classes().join(' ')).not.toMatch(/text-rose/);
        // Non c'è niente da togliere: la croce è solo sui filtri veri.
        expect(w.find('[data-card-filtro="tutte"]').findAll('svg')).toHaveLength(1);
    });

    test('l\'elenco mette prima ciò che è da correggere, poi ciò che è da decidere, poi il resto', () => {
        expect(livelli(monta(Verifica, misti()))).toEqual(['unita', 'condominio', 'saldi', 'capitoli', 'tabelle']);
    });

    test('una card filtra senza chiamare il server: restano i livelli giusti, aperti, e solo ciò che la card conta', async () => {
        const w = monta(Verifica, misti());
        await w.find('[data-card-filtro="da-decidere"]').trigger('click');
        expect(livelli(w)).toEqual(['condominio', 'saldi']);
        expect(cassetto(w, 'condominio').findAll('li')).toHaveLength(2);
        expect(replace).toHaveBeenLastCalledWith({ url: '/importa-dati/u-1/verifica?mostra=da-decidere', preserveScroll: true, preserveState: true });
        // Il numero della card è quello che si trova nell'elenco.
        expect(Number(numero(w, 'da-decidere'))).toBe(w.findAll('[data-riquadro="decidere"] li').length);

        await w.find('[data-card-filtro="errori"]').trigger('click');
        expect(livelli(w)).toEqual(['unita']);
        expect(riga(w, 'unita').findAll('[data-riquadro]').map((r) => r.attributes('data-riquadro'))).toEqual(['errori']);

        // Gli avvisi stanno con le righe valide; un livello senza righe valide non c'è.
        await w.find('[data-card-filtro="valide"]').trigger('click');
        expect(livelli(w)).toEqual(['unita', 'condominio', 'capitoli', 'tabelle']);
        expect(new Set(w.findAll('[data-riquadro]').map((r) => r.attributes('data-riquadro')))).toEqual(new Set(['avvisi']));

        // Un altro clic, o «Righe lette», e torna tutto.
        await w.find('[data-card-filtro="valide"]').trigger('click');
        expect(livelli(w)).toHaveLength(5);
        expect(replace).toHaveBeenLastCalledWith(expect.objectContaining({ url: '/importa-dati/u-1/verifica' }));
        await w.find('[data-card-filtro="errori"]').trigger('click');
        await w.find('[data-card-filtro="tutte"]').trigger('click');
        expect(livelli(w)).toHaveLength(5);
    });

    test('il filtro si ritrova nell\'indirizzo; una parola che non conosco non filtra', () => {
        indirizzo = '/importa-dati/u-1/verifica?mostra=errori';
        const w = monta(Verifica, misti());
        expect(livelli(w)).toEqual(['unita']);
        expect(w.find('[data-card-filtro="errori"]').attributes('aria-pressed')).toBe('true');
        w.unmount();
        indirizzo = '/importa-dati/u-1/verifica?mostra=boh';
        expect(livelli(monta(Verifica, misti()))).toHaveLength(5);
    });

    test('un filtro che non trova niente lo dice', async () => {
        const w = monta(Verifica, verifica());
        await w.find('[data-card-filtro="errori"]').trigger('click');
        expect(livelli(w)).toEqual([]);
        expect(parola(parte(w, 'livelli'))).toContain('Nessun errore.');
        expect(parte(w, 'non-nei-file').exists()).toBe(false);
    });

    test('ciò che non è nei file sta in una riga sola in fondo, e se c\'è tutto la riga non c\'è', () => {
        const w = monta(Verifica, verifica());
        expect(parte(w, 'non-nei-file').findAll('h3, p').map(parola)).toEqual(['Non nei file', 'Capitoli di spesa']);
        expect(prima(riga(w, 'condominio'), parte(w, 'non-nei-file'))).toBe(true);
        w.unmount();
        expect(parte(monta(Verifica, verifica({ passi: [] })), 'non-nei-file').exists()).toBe(false);
    });

    test('la scelta del condominio viene prima dei numeri', () => {
        const w = monta(Verifica, verifica({ destinazione: DESTINAZIONE, senza_errori: false }));
        expect(prima(parte(w, 'destinazione'), w.find('[data-card-riepilogo="verifica"]'))).toBe(true);
    });

    test('l\'errore è già aperto e dice il foglio, la riga, la colonna e il rimedio', () => {
        const w = monta(Verifica, misti());
        const livello = parola(riga(w, 'unita'));
        expect(livello).toContain('23 valide su 24');
        expect(livello).toContain('da sistemare');
        expect(livello).toContain('Foglio «1 unità», riga 12, colonna «Sigla»');
        expect(livello).toContain('Scrivi una sigla.');
        expect(piede(w)).toEqual(['Ci sono errori da correggere nei file.', 'Sistemali e ricarica. Niente è ancora entrato in archivio.']);
        expect(w.find('[data-piede] svg').classes().join(' ')).toMatch(/text-rose/);
    });

    test('decisioni e avvisi stanno chiusi nello stesso cassetto; aperto si legge tutto, senza «Mostrane altri»', async () => {
        const w = monta(Verifica, verifica({ livelli: [livelloVerifica('soggetti', 'Persone', { contatori: { totali: 40, valide: 40, da_decidere: 9, errori: 0 }, da_decidere: daDecidere(9), avvisi: avvisi(30) })] }));
        const apri = pulsante(riga(w, 'soggetti'), '9 da decidere, 30 avvisi')!;
        expect(apri.attributes('aria-expanded')).toBe('false');
        expect(cassetto(w, 'soggetti').exists()).toBe(false);
        await apri.trigger('click');
        expect(apri.attributes('aria-expanded')).toBe('true');
        expect(cassetto(w, 'soggetti').attributes('id')).toBe(apri.attributes('aria-controls'));
        expect(cassetto(w, 'soggetti').findAll('li')).toHaveLength(39);
        expect(riga(w, 'soggetti').findAll('button')).toHaveLength(1);
        await apri.trigger('click');
        expect(cassetto(w, 'soggetti').exists()).toBe(false);
    });

    test('un livello senza niente da leggere non ha il cassetto', () => {
        expect(riga(monta(Verifica, misti()), 'capitoli').findAll('button')).toHaveLength(0);
    });

    test('le cose con lo stesso rimedio stanno in un riquadro solo, con il rimedio scritto una volta', async () => {
        const w = monta(Verifica, verifica({ livelli: [livelloVerifica('soggetti', 'Persone', {
            da_decidere: [...daDecidere(6), rilievo('Due nomi.', { severita: 'da_decidere', rimedio: 'Dividi.', riga: 7, chiave_decisione: 'k7' })], avvisi: avvisi(2),
        })] }));
        await pulsante(riga(w, 'soggetti'), '7 da decidere, 2 avvisi')!.trigger('click');
        const riquadri = cassetto(w, 'soggetti').findAll('[data-riquadro]');
        expect(riquadri.map((r) => r.findAll('li').length)).toEqual([6, 1, 1, 1]);
        expect(riquadri.map((r) => r.findAll('[data-rimedio]').map(parola))).toEqual([['Decidi.'], ['Dividi.'], [], []]);
    });

    test('la stessa decisione su più righe del file si legge una volta, con tutte le sue righe', async () => {
        const doppio = (n: number) => rilievo('«RUSSO / COSTA» sembra contenere due persone.', { severita: 'da_decidere', riga: n, chiave_decisione: 'soggetto:russo / costa' });
        const w = monta(Verifica, verifica({ confermabile: false, livelli: [livelloVerifica('soggetti', 'Persone', { contatori: { totali: 12, valide: 9, da_decidere: 1, errori: 0 }, da_decidere: [doppio(7), doppio(9), doppio(12)] })] }));
        await pulsante(riga(w, 'soggetti'), '1 da decidere')!.trigger('click');
        expect(cassetto(w, 'soggetti').findAll('li').map(parola)).toEqual(['Righe 7, 9 e 12 · «RUSSO / COSTA» sembra contenere due persone.']);
        expect(piede(w)[1]).toContain('Resta 1 decisione da prendere nella schermata di conferma');
    });

    test('la barra in fondo dice quante decisioni restano e dove si prendono', () => {
        const con = (n: number) => verifica({
            confermabile: false, senza_errori: true,
            livelli: [livelloVerifica('soggetti', 'Persone', { contatori: { totali: 33, valide: 33 - n, da_decidere: n, errori: 0 }, da_decidere: avvisi(n) })],
        });
        const una = monta(Verifica, con(1));
        expect(piede(una)).toEqual([
            'Nessun errore, ma restano delle cose da decidere.',
            'Resta 1 decisione da prendere nella schermata di conferma, dove vedi anche cosa cambia. Niente è ancora entrato in archivio.',
        ]);
        expect(una.find('[data-piede] svg').classes().join(' ')).toMatch(/text-amber/);
        una.unmount();
        expect(piede(monta(Verifica, con(3)))[1]).toContain('Restano 3 decisioni da prendere nella schermata di conferma');
    });

    test('la barra quando è tutto pronto, e quando manca solo il condominio', () => {
        const pronta = monta(Verifica, verifica({ livelli: [livelloVerifica('soggetti', 'Persone', { avvisi: avvisi(4) })] }));
        expect(piede(pronta)).toEqual(['Tutto pronto: niente da sistemare e niente da decidere.', '4 avvisi da leggere. Niente è ancora entrato in archivio.']);
        pronta.unmount();
        const manca = monta(Verifica, verifica({
            destinazione: DESTINAZIONE, senza_errori: false, confermabile: false,
            livelli: [livelloVerifica('condominio', 'Condominio ed esercizio', { errori: [rilievo('Nessun file dice il condominio.', { severita: 'errore', codice: 'condominio.nessun_file_lo_dichiara' })] })],
        }));
        expect(piede(manca)).toEqual(['Manca solo il condominio di destinazione.', 'Sceglilo qui sopra. Niente è ancora entrato in archivio.']);
    });

    test('a destra i file letti, uno per riga, con le loro righe', () => {
        const w = monta(Verifica, verifica());
        expect(parte(w, 'cosa-ho-letto').findAll('h2, li > span:last-child, li > span > span').map(parola)).toEqual(['Cosa ho letto', 'Elenco unità.xls', 'Elenco unità', '33 righe']);
        expect(w.text()).not.toContain('Ho controllato');
    });
});

describe('Conferma', () => {
    const DOPPIO = { chiave: 'k1', nome: 'UGO / ELSA', pezzi: ['UGO', 'ELSA'] };
    /** Una cosa per ogni domanda: il condominio già deciso, una persona, un nome doppio e un saldo ancora da decidere. */
    const domande = (altro: Record<string, unknown> = {}) => conferma({
        collisioni: { totale: 2, voci: [collisione(), collisione({ chiave_decisione: 'condominio:1', cosa: 'condominio', nome: 'CONDOMINIO ESEMPIO', motivo: 'codice_fiscale' })] },
        persone: { totale: 2, senza_codice_fiscale: 0, da_dividere: [DOPPIO] },
    }, { saldi_da_assegnare: [SALDO], decisioni: { 'condominio:1': 'unisci' }, ...altro });
    /** Il testo come si legge: fra un pezzo e l'altro c'è uno spazio, anche quando nella pagina stanno uno sotto l'altro. */
    const leggi = (e: DOMWrapper<Element>) => {
        const giro = document.createTreeWalker(e.element, NodeFilter.SHOW_TEXT);
        const pezzi: string[] = [];
        while (giro.nextNode()) pezzi.push(giro.currentNode.textContent!);

        return pezzi.join(' ').replace(/\s+/g, ' ').trim();
    };
    const numeroCard = (w: VueWrapper, nome: string) => leggi(w.find(`[data-card-filtro="${nome}"] .items-baseline`));
    const gruppo = (w: VueWrapper, nome: string) => w.find(`[data-gruppo="${nome}"]`);
    const sezione = (w: VueWrapper, nome: string) => w.find(`[data-sezione="${nome}"]`);
    const apri = (dove: DOMWrapper<Element>) => dove.find('button[aria-controls]').trigger('click');
    const aperti = (w: VueWrapper) => w.findAll('[data-cassetto]').map((c) => c.attributes('id'));
    const parti = (w: VueWrapper) => w.findAll('[data-gruppo], [data-sezione]').map((c) => c.attributes('data-gruppo') ?? c.attributes('data-sezione'));
    const card = (w: VueWrapper, nome: string) => w.find(`[data-card-filtro="${nome}"]`);

    test('cinque card, con «Da decidere»; a destra il condominio e l\'esercizio', () => {
        const w = monta(Anteprima, domande());
        expect(w.findAll('[data-card-filtro]').map((c) => c.attributes('data-card-filtro'))).toEqual(['da-decidere', 'unita', 'persone', 'tabelle', 'saldi']);
        expect(numeroCard(w, 'da-decidere')).toBe('3');
        w.unmount();

        const piana = monta(Anteprima, conferma());
        expect(numeroCard(piana, 'da-decidere')).toBe('0');
        expect(numeroCard(piana, 'persone')).toBe('33 3 senza codice fiscale');
        expect(numeroCard(piana, 'saldi')).toBe('28 quadrano');
        expect(leggi(parte(piana, 'dove-entra'))).toBe('Dove entra Condominio Esempio Via Roma 12 Esercizio 2025/2026 dal 01/10/2025 al 30/09/2026, non solare');
        expect(parte(piana, 'da-decidere').exists(), 'senza domande quella card non c\'è').toBe(false);
    });

    test('le domande stanno insieme, prima di ciò che entra, e all\'apertura i cassetti sono chiusi', () => {
        const w = monta(Anteprima, domande());
        expect(parti(w)).toEqual(['esistenti', 'doppi', 'saldi-da-assegnare', 'titolarita', 'tabelle']);
        expect(prima(parte(w, 'da-decidere'), parte(w, 'cosa-entra'))).toBe(true);
        expect(aperti(w)).toEqual([]);
        expect(leggi(gruppo(w, 'esistenti'))).toBe('2 cose esistono già in archivio Condominio, 1 persona · 1 da decidere da decidere');
        expect(parola(gruppo(w, 'doppi'))).toContain('Un nome doppio');
        expect(parola(gruppo(w, 'saldi-da-assegnare'))).toContain('1 saldo: scegli l\'unità');
        expect(parola(w.find('[data-titolo-barra]'))).toBe('Restano 3 cose da decidere.');
        expect(parola(w.find('[data-decise-su]'))).toBe('1 decisa su 4');
    });

    test('la freccia apre e chiude il suo cassetto, e lo dice a chi non la vede', async () => {
        const w = monta(Anteprima, domande());
        const freccia = () => gruppo(w, 'doppi').find('button[aria-controls]');
        expect(freccia().attributes('aria-expanded')).toBe('false');
        await freccia().trigger('click');
        expect(aperti(w)).toEqual(['dentro-doppi']);
        expect(freccia().attributes()).toMatchObject({ 'aria-expanded': 'true', 'aria-controls': 'dentro-doppi' });
        await freccia().trigger('click');
        expect(aperti(w)).toEqual([]);
    });

    test('ogni cosa ha la sua icona, e «sul solo nome ci si sbaglia» sta su ogni persona trovata solo per nome', async () => {
        const w = monta(Anteprima, conferma({
            collisioni: {
                totale: 4, voci: [
                    collisione({ chiave_decisione: 'condominio:1', cosa: 'condominio', motivo: 'codice_fiscale' }), collisione({ chiave_decisione: 'esercizi:1', cosa: 'esercizio', motivo: 'periodo', scelte: ['salta'] }),
                    collisione(), collisione({ chiave_decisione: 'soggetti:verdi anna', nome: 'VERDI ANNA' }),
                ],
            },
        }));
        await apri(gruppo(w, 'esistenti'));
        const righe = w.findAll('[data-decisione]');
        expect(righe.map((r) => r.find('[role="img"]').attributes('aria-label'))).toEqual(['condominio', 'esercizio', 'persona', 'persona']);
        expect(righe.map((r) => r.find('[data-sul-solo-nome]').exists())).toEqual([false, false, true, true]);
    });

    test('le cose decise vanno in fondo, sotto «Già decise»: chiuse finché c\'è altro da decidere, aperte quando non resta niente', async () => {
        const w = monta(Anteprima, domande());
        await apri(gruppo(w, 'esistenti'));
        const g = gruppo(w, 'esistenti');
        expect(g.findAll('[data-decisione]').map((r) => r.attributes('data-decisa'))).toEqual(['']);
        expect(parola(g.find('[data-gia-decise]'))).toBe('Già decise: 1');
        expect(g.find('[data-decise]').exists()).toBe(false);
        await g.find('[data-gia-decise]').trigger('click');
        expect(g.find('[data-decise] [data-decisa="unisci"]').exists()).toBe(true);
        expect(prima(g.find('[data-decisa=""]'), g.find('[data-decise]'))).toBe(true);
        w.unmount();

        const fatta = monta(Anteprima, domande({ decisioni: { 'condominio:1': 'unisci', 'soggetti:rossi mario': 'salta' } }));
        expect(parola(gruppo(fatta, 'esistenti'))).toContain('vedi le scelte deciso');
        await apri(gruppo(fatta, 'esistenti'));
        expect(gruppo(fatta, 'esistenti').findAll('[data-decise] [data-decisione]')).toHaveLength(2);
    });

    test('tutto deciso: la card si chiama «Deciso» e la barra dice che si può importare', () => {
        const w = monta(Anteprima, conferma({ collisioni: { totale: 1, voci: [collisione()] } }, { decisioni: { 'soggetti:rossi mario': 'unisci' } }));
        expect(parola(parte(w, 'da-decidere').find('h2'))).toBe('Deciso');
        expect(parola(w.find('[data-titolo-barra]'))).toBe('Tutto deciso: puoi importare.');
        expect(w.find('[data-decise-su]').exists()).toBe(false);
        expect(w.find('[data-azione="importa"]').attributes('disabled')).toBeUndefined();
        expect(parola(w.find('[data-azione="importa"]'))).toBe('Importa');
    });

    test.each([
        ['da-decidere', ['esistenti', 'doppi', 'saldi-da-assegnare']],
        ['unita', ['titolarita']],
        ['persone', ['esistenti', 'doppi', 'titolarita']],
        ['tabelle', ['tabelle']],
        ['saldi', ['saldi-da-assegnare', 'saldi']],
    ])('la card «%s» mostra solo quello, aperto, e lo scrive nell\'indirizzo senza chiamare il server', async (nome, atteso) => {
        indirizzo = '/importa-dati/u-1/anteprima';
        const w = monta(Anteprima, domande());
        await card(w, nome).trigger('click');
        expect(parti(w)).toEqual(atteso);
        expect(aperti(w)).toEqual(atteso.map((a) => `dentro-${a}`));
        expect(replace).toHaveBeenLastCalledWith({ url: `/importa-dati/u-1/anteprima?mostra=${nome}`, preserveScroll: true, preserveState: true });
        expect(parte(w, 'saldi').exists(), 'i saldi a destra solo senza filtro').toBe(false);
        expect(parte(w, 'dove-entra').exists()).toBe(true);

        await card(w, nome).trigger('click');
        expect(replace).toHaveBeenLastCalledWith(expect.objectContaining({ url: '/importa-dati/u-1/anteprima' }));
        expect(aperti(w)).toEqual([]);
        expect(parte(w, 'saldi').exists()).toBe(true);
    });

    test('la pagina si riapre con il filtro dell\'indirizzo; una parola che non è un filtro non conta', () => {
        indirizzo = '/importa-dati/u-1/anteprima?mostra=tabelle';
        const w = monta(Anteprima, domande());
        expect(parti(w)).toEqual(['tabelle']);
        w.unmount();
        ['niente', 'toString'].forEach((parolaStrana) => {
            indirizzo = `/importa-dati/u-1/anteprima?mostra=${parolaStrana}`;
            const x = monta(Anteprima, domande());
            expect(parti(x)).toHaveLength(5);
            x.unmount();
        });
    });

    test('«Persone» toglie il condominio dalle cose che esistono già', async () => {
        const w = monta(Anteprima, domande());
        await card(w, 'persone').trigger('click');
        expect(parola(gruppo(w, 'esistenti').find('h3'))).toBe('Una cosa esiste già in archivio');
        expect(gruppo(w, 'esistenti').text()).not.toContain('CONDOMINIO ESEMPIO');
    });

    test('un filtro che non trova niente lo dice', () => {
        indirizzo = '/importa-dati/u-1/anteprima?mostra=da-decidere';
        const w = monta(Anteprima, conferma());
        expect(parola(parte(w, 'niente'))).toBe('Niente da decidere.');
        w.unmount();
        indirizzo = '/importa-dati/u-1/anteprima?mostra=tabelle';
        expect(parola(parte(monta(Anteprima, conferma({ tabelle: [] })), 'niente'))).toBe('Nei tuoi file non c\'è.');
    });

    test('chi possiede cosa: una riga per unità, tutte; quelle senza nessuno per prime, con il perché', async () => {
        const doppia = [...legami(12), { unita: 'int. 1', persona: 'INQUILINO UNO', ruolo: 'inquilino', nota: null }];
        const w = monta(Anteprima, conferma({ titolarita: { totale: 13, unita_coinvolte: 12, unita_senza_titolare: ['1-A-5', '1-A-6'], elenco: doppia }, unita: { totale: 14, elenco: [{ chiave: '1-A-5', nome: 'Box 5' }] } }));
        const s = sezione(w, 'titolarita');
        expect(leggi(s)).toBe('Chi possiede cosa 13 titolarità su 12 unità 2 senza nessuno');
        await apri(s);
        const righe = s.findAll('[data-unita]');
        expect(righe).toHaveLength(14);
        expect(righe.slice(0, 2).map(leggi)).toEqual(['Box 5 1-A-5 nessuno', '1-A-6 nessuno']);
        expect(leggi(righe[2])).toBe('int. 1 PERSONA 1 50 % proprietario INQUILINO UNO inquilino');
        expect(leggi(s.find('[data-senza-nessuno]'))).toContain('2 unità resterebbero senza nessuno. Senza titolare un\'unità non riceve rate');
        expect(pulsante(s, 'Mostrane')).toBeUndefined();
    });

    test('i millesimi restano come li manda il server, con il punto', async () => {
        const w = monta(Anteprima, conferma({ tabelle: [{ nome: 'Tabella A', partecipanti: 24, somma: 999.98, parziale: true, parti_uguali: false }] }));
        await apri(sezione(w, 'tabelle'));
        expect(leggi(sezione(w, 'tabelle'))).toContain('Tabella A 24 unità · 999.98 parziale');
    });

    test('i saldi stanno a destra, con tutte le righe dei conti', () => {
        const t = leggi(parte(monta(Anteprima, conferma({ saldi: { ...conferma().anteprima.saldi, da_titolari_cessati: 2, importo_cessati: '€ -30,53' } })), 'saldi'));
        ['Saldi di apertura quadrano', 'Saldo finale scritto nel tuo riparto € 3.024,30', 'Somma delle 28 righe che sto importando € 3.024,30', 'Arrotondamenti del riparto, assorbiti € 0,00',
            'Di cui su titolari cessati, portati sull\'unità (art. 63) € -30,53', 'Scarto € 0,00'].forEach((riga) => expect(t).toContain(riga));
    });

    test('senza un totale da confrontare non è né verde né rosso: «niente da quadrare», e la card lo dice', () => {
        const w = monta(Anteprima, conferma({ saldi: { ...conferma().anteprima.saldi, totale_riferimento: null, scarto: null, quadra: false, verificabile: false, fonte: 'foglio dei saldi' } }));
        expect(numeroCard(w, 'saldi')).toBe('28 niente da quadrare');
        expect(card(w, 'saldi').html()).not.toMatch(/text-(rose|emerald)/);
        expect(parola(parte(w, 'saldi'))).toContain('Questo file non porta un totale di controllo');
        expect(parola(parte(w, 'saldi'))).not.toContain('Scarto');
    });

    test('se i saldi non quadrano lo dice anche la card, in rosso', () => {
        const w = monta(Anteprima, conferma({ saldi: { ...conferma().anteprima.saldi, scarto: '€ -10,00', quadra: false } }, { confermabile: false }));
        expect(numeroCard(w, 'saldi')).toBe('28 non quadrano');
        expect(card(w, 'saldi').html()).toContain('text-rose-700');
    });
});

describe('Esito', () => {
    const righe = (w: VueWrapper) => w.findAll('[data-riga]').map((r) => r.attributes('data-riga'));
    const riga = (w: VueWrapper, k: string) => w.find(`[data-riga="${k}"]`);
    const card = (w: VueWrapper) => w.findAll('[data-card-filtro]').map((c) => letta(c));
    const SENZA_CF = controllo('soggetto.cf_mancante', ['«ROSSI MARIA» non ha il codice fiscale.', '«VERDI  ANNA» non ha il codice fiscale.'], { rimaste: 2, rimedio: 'Lo riconosco per nome e cognome.' });
    const PARZIALE = controllo('tabella.parziale', ['«Scala A» riguarda 4 unità su 8.', '«Scala B» riguarda 4 unità su 8.'], { livello: 'tabelle', stato: 'nota' });

    test('completata: lo dice la barra in fondo, con il pulsante nero; condominio, data e lotto a destra', () => {
        const w = monta(Esito, esito());
        const barra = parte(w, 'barra');
        expect(letta(barra.find('h2'))).toBe('Importazione completata');
        expect(letta(parte(w, 'esito'))).toContain('Niente da controllare');
        expect(letta(parte(w, 'questa-importazione'))).toBe('Questa importazione Condominio Condominio Esempio Finita il 09/12/2026 alle 15:42 Lotto B4DDCE13');
        expect(barra.findAll('button, a').map(letta)).toEqual(['Annulla l\'importazione', 'Rapporto (PDF)', 'Importa un altro condominio', 'Vai al condominio']);
        expect(barra.findAll('.bg-neutral-950').map(letta)).toEqual(['Vai al condominio']);
        expect(parte(w, 'dove-si-e-fermata').exists()).toBe(false);
    });

    test('otto righe, i conti in parole senza gli zeri, e all\'inizio è tutto chiuso', () => {
        const w = monta(Esito, esito([
            rigaEsito('condominio', 'Condominio', { creati: 1 }), rigaEsito('esercizi', 'Esercizi', { creati: 1 }), rigaEsito('capitoli', 'Capitoli di spesa', { creati: 21 }),
            rigaEsito('soggetti', 'Persone', { creati: 11 }), rigaEsito('unita', 'Unità', { creati: 12, saltati: 3 }), rigaEsito('titolarita', 'Titolarità', { creati: 1 }),
            rigaEsito('tabelle', 'Tabelle', { creati: 4 }), rigaEsito('saldi', 'Saldi', { creati: 5 }),
        ], { saltati: { unita: { gia: 0, ripetuti: 3, fuori: 0 } }, controlli: [SENZA_CF, PARZIALE] }));
        expect(righe(w)).toEqual(['condominio', 'esercizi', 'capitoli', 'soggetti', 'unita', 'titolarita', 'tabelle', 'saldi']);
        expect(w.findAll('[data-riga]').map(letta)).toEqual([
            'Condominio nuovo completo', 'Esercizi nuovo completo', 'Capitoli di spesa 21 voci nuove completo', 'Persone 11 nuove · 1 da controllare completo',
            'Unità immobiliari 12 nuove, 3 ripetute nei file completo', 'Chi possiede cosa 1 legame nuovo completo', 'Tabelle millesimali 4 nuove · 1 nota completo',
            'Saldi di apertura 5 entrati · scarto € 0,00 completo',
        ]);
        expect(w.findAll('[data-cassetto]')).toHaveLength(0);
        expect(card(w)).toEqual(['Nuovi in archivio 56', 'Ripetuti nei file 3', 'Da controllare 1']);
    });

    test('in un condominio che c\'era già: quante erano uguali, quante aggiornate, quante non sono entrate', () => {
        const w = monta(Esito, esito([
            rigaEsito('condominio', 'Condominio', { creati: 0, uniti: 1 }), rigaEsito('soggetti', 'Persone', { creati: 0, uniti: 11 }),
            rigaEsito('unita', 'Unità', { creati: 0, saltati: 15 }), rigaEsito('titolarita', 'Titolarità', { creati: 2, saltati: 3 }),
        ], { saltati: { unita: { gia: 12, ripetuti: 3, fuori: 0 }, titolarita: { gia: 1, ripetuti: 0, fuori: 2 } } }));
        expect(w.findAll('[data-riga]').map(letta)).toEqual([
            'Condominio c\'era già, aggiornato già in archivio', 'Persone 11 aggiornate già in archivio', 'Unità immobiliari 12 c\'erano già, 3 ripetute nei file già in archivio',
            'Chi possiede cosa 2 legami nuovi, 1 c\'era già, 2 non entrati in parte',
        ]);
        expect(card(w)).toEqual(['Nuovi in archivio 2', 'C\'erano già 25 12 aggiornati', 'Da controllare 0']);
    });

    test('i saldi con una cifra diversa da quella in archivio: «cifre diverse, da controllare», e non fra quelli che c\'erano già', () => {
        // Gli stessi file caricati di nuovo: un saldo rientra, uno ha in archivio un'altra cifra, tre hanno la stessa (Coda 1040; i conti come li dà `SaltatiDelLotto`).
        const cifre = controllo('saldi.posto_gia_occupato', ['1 posizione ha già un saldo con una cifra diversa nella gestione «Gestione ordinaria» dell\'esercizio 2025, e il saldo del file non è entrato: ROSSI MARIO su int. 1: € 69,47 già in archivio, € 30,53 di credito nel file. Le altre 3 hanno la stessa cifra.']);
        const w = monta(Esito, esito([
            rigaEsito('condominio', 'Condominio', { creati: 0, uniti: 1 }),
            rigaEsito('saldi', 'Saldi', { creati: 1, saltati: 4, avvisi: [{ codice: 'saldi.posto_gia_occupato', messaggio: cifre.titolo, rimedio: null, riga: null }] }),
        ], { saltati: { saldi: { gia: 3, ripetuti: 0, fuori: 1 } }, controlli: [cifre] }));
        expect(letta(riga(w, 'saldi'))).toBe('Saldi di apertura 1 entrato, 3 c\'erano già, 1 non entrato · 1 da controllare cifre diverse, da controllare');
        expect(riga(w, 'saldi').findAll('span').find((s) => letta(s) === 'cifre diverse, da controllare')?.classes()).toContain('bg-amber-50');
        expect(card(w)).toEqual(['Nuovi in archivio 1', 'C\'erano già 4 1 aggiornato', 'Da controllare 1']);
    });

    test('un clic su una card scende alla prima riga di cui parla e la apre; non resta premuta, e a zero non porta da nessuna parte', async () => {
        const scende = vi.fn();
        (HTMLElement.prototype as unknown as { scrollIntoView: unknown }).scrollIntoView = function (this: HTMLElement) { scende(this.dataset.riga); };
        const w = monta(Esito, esito([rigaEsito('condominio', 'Condominio'), rigaEsito('soggetti', 'Persone'), rigaEsito('tabelle', 'Tabelle')], { controlli: [SENZA_CF, PARZIALE] }));
        const daControllare = w.find('[data-card-filtro="controllare"]');
        expect(daControllare.attributes('aria-pressed')).toBeUndefined();
        await daControllare.trigger('click');
        await flushPromises();
        expect(scende).toHaveBeenCalledWith('soggetti');
        expect(riga(w, 'soggetti').find('[data-cassetto]').exists()).toBe(true);
        expect(w.findAll('[data-cassetto]')).toHaveLength(1);
        expect(righe(w)).toHaveLength(3);
        expect(w.find('[data-card-filtro="gia"]').attributes('disabled')).toBeDefined();
    });

    test('le cose da controllare stanno nella riga a cui si riferiscono, una volta sola con i nomi sotto; le note a parte, senza triangolo', async () => {
        const quota = controllo('titolarita.quota_solo_nelle_note', ['Le note di questa riga parlano di quote.'], { livello: 'soggetti' });
        const w = monta(Esito, esito([rigaEsito('soggetti', 'Persone'), rigaEsito('titolarita', 'Titolarità'), rigaEsito('tabelle', 'Tabelle')], { controlli: [SENZA_CF, quota, PARZIALE] }));
        await riga(w, 'soggetti').find('button').trigger('click');
        expect(riga(w, 'soggetti').findAll('[data-voce]').map(letta)).toEqual(['2 persone non hanno il codice fiscale. ROSSI MARIA · VERDI ANNA Lo riconosco per nome e cognome.']);
        // Letta nell'elenco delle persone, ma parla di chi possiede cosa.
        await riga(w, 'titolarita').find('button').trigger('click');
        expect(riga(w, 'titolarita').findAll('[data-voce]')).toHaveLength(1);
        await riga(w, 'tabelle').find('button').trigger('click');
        expect(riga(w, 'tabelle').findAll('[data-voce]')).toHaveLength(0);
        expect(letta(riga(w, 'tabelle').find('[data-note]'))).toBe('2 tabelle riguardano solo una parte delle unità. Scala A · Scala B.');
        expect(letta(parte(w, 'esito'))).toContain('2 cose da controllare prima del primo piano rate');
    });

    test('ciò che nel frattempo è stato sistemato non c\'è più; se ne resta una parte, si legge quante ne restano oggi', async () => {
        const w = monta(Esito, esito([rigaEsito('soggetti', 'Persone'), rigaEsito('tabelle', 'Tabelle')], {
            controlli: [
                { ...SENZA_CF, rimaste: 1, titolo: '1 persona su 11 ancora senza codice fiscale. E un\'altra frase.' },
                controllo('tabelle.non_collegate_ai_capitoli', ['4 tabelle sono entrate senza collegamento.'], { stato: 'risolto', rimaste: 0 }),
            ],
        }));
        expect(letta(riga(w, 'tabelle'))).not.toContain('da controllare');
        await riga(w, 'soggetti').find('button').trigger('click');
        const testo = letta(riga(w, 'soggetti').find('[data-voce]'));
        expect(testo).toContain('1 persona su 11 ancora senza codice fiscale.');
        expect(testo).not.toContain('un\'altra frase');
        expect(testo).not.toContain('ROSSI');
    });

    test('lo scarto sta dentro i saldi: uguale al file, oppure rosso con i saldi non entrati', async () => {
        const bene = monta(Esito, esito([rigaEsito('saldi', 'Saldi', { creati: 5 })]));
        await riga(bene, 'saldi').find('button').trigger('click');
        expect(letta(bene.find('[data-totale]'))).toBe('La somma delle righe è uguale al totale scritto nel file: scarto € 0,00.');
        bene.unmount();

        const male = monta(Esito, esito(undefined, { rapporto: { livelli: [rigaEsito('saldi', 'Saldi', { creati: 0, riuscito: false })], saldi: { scarto: '€ 10,00', quadra: false } } }));
        expect(letta(riga(male, 'saldi'))).toBe('Saldi di apertura scarto € 10,00 fermato');
        await riga(male, 'saldi').find('button').trigger('click');
        expect(letta(male.find('[data-totale]'))).toContain('scarto € 10,00. I saldi non sono entrati');
        expect(male.find('[data-totale] svg').classes()).toContain('text-rose-600');
    });

    test('ciò che i file non avevano sta in una riga sola, con il rimedio e la strada per il piano dei conti', () => {
        const w = monta(Esito, esito([
            rigaEsito('condominio', 'Condominio'), rigaEsito('capitoli', 'Capitoli di spesa', { creati: 0, gia_a_posto: true }),
            rigaEsito('tabelle', 'Tabelle', { creati: 0, riuscito: false, saltato: true, prerequisiti_mancanti: [{ codice: 't', cosa_manca: 'Nessun file ha le tabelle.', rimedio: 'Serve l\'export «Anagrafica + millesimi» di Danea.' }] }),
        ]));
        expect(righe(w)).toEqual(['condominio']);
        const non = parte(w, 'non-nei-file');
        expect(letta(non)).toContain('Capitoli di spesa, Tabelle millesimali');
        expect(letta(non)).toContain('non è un errore tuo');
        expect(letta(non)).toContain('Serve l\'export «Anagrafica + millesimi» di Danea.');
        expect(non.find('a').attributes('href')).toBe('/c/1/conti');
        expect(parte(w, 'non-arrivate').exists()).toBe(false);
    });

    test('ogni cosa contata si trova: se la sua riga non c\'è, sta dov\'è stata letta', async () => {
        // Ci si è fermati alle unità: «Chi possiede cosa» nel rapporto non c'è, e l'avviso sulle quote era nel file delle persone.
        const quota = controllo('titolarita.quota_solo_nelle_note', ['Le note di questa riga parlano di quote.'], { livello: 'soggetti' });
        const w = monta(Esito, esito([rigaEsito('soggetti', 'Persone', { creati: 9 }), rigaEsito('unita', 'Unità immobiliari', { creati: 0, riuscito: false })], { controlli: [quota] }, { stato: 'parziale', completato_at: null }));
        expect(letta(riga(w, 'soggetti'))).toContain('1 da controllare');
        await w.find('[data-card-filtro="controllare"]').trigger('click');
        expect(letta(riga(w, 'soggetti'))).toContain('Le note di questa riga parlano di quote.');

        // Il foglio delle tabelle c'era, ma senza i nomi: non è entrato niente, e la riga resta per dirlo.
        const nomi = controllo('modello.tabelle_senza_nome', ['Il foglio delle tabelle non ha nessuna colonna con un nome di tabella.'], { livello: 'tabelle' });
        const m = monta(Esito, esito([rigaEsito('condominio', 'Condominio', { creati: 1 }), rigaEsito('tabelle', 'Tabelle millesimali', { creati: 0, saltato: true, riuscito: false })], { controlli: [nomi] }));
        expect(letta(riga(m, 'tabelle'))).toBe('Tabelle millesimali 1 da controllare non entrate');
        expect(parte(m, 'non-nei-file').exists()).toBe(false);
    });

    test('interrotta e poi annullata: non dice che qualcosa resta, e la strada non è rossa', () => {
        const w = monta(Esito, esito([
            rigaEsito('condominio', 'Condominio', { creati: 1 }),
            rigaEsito('unita', 'Unità immobiliari', { creati: 0, riuscito: false, rilievi: [{ messaggio: 'Un errore.', rimedio: null, riga: null }] }),
        ], {}, { stato: 'annullato', completato_at: null, condominio: null, condominio_id: null, url_condominio: null }));
        expect(letta(parte(w, 'esito'))).toBe('Importazione annullata Il condominio non è più in archivio');
        expect(letta(parte(w, 'dove-si-e-fermata'))).toBe('Si è fermata a «Unità immobiliari» Un errore.');
        expect(parte(w, 'strada').html()).not.toMatch(/rose/);
        expect(parte(w, 'strada').findAll('a')).toHaveLength(0);
    });

    test('interrotta: la strada è rossa in fondo, il perché viene prima dei numeri, e si dice dove non è arrivata', () => {
        const w = monta(Esito, esito([
            rigaEsito('condominio', 'Condominio', { creati: 1 }),
            rigaEsito('unita', 'Unità immobiliari', { creati: 0, riuscito: false, rilievi: [{ messaggio: 'L\'unità «B/12» è già di un altro edificio.', rimedio: 'Cambia la sigla nel file.', riga: 12 }] }),
        ], {}, { stato: 'parziale', completato_at: null }));
        expect(letta(parte(w, 'esito'))).toBe('Importazione interrotta Si è fermata a «Unità immobiliari»');
        const dove = letta(parte(w, 'dove-si-e-fermata'));
        expect(dove).toContain('Riga 12: L\'unità «B/12» è già di un altro edificio.');
        expect(dove).toContain('Cambia la sigla nel file.');
        expect(dove).toContain('Quello che era già entrato resta');
        expect(parte(w, 'strada').find('[aria-current="step"]').html()).toMatch(/rose/);
        expect(prima(parte(w, 'dove-si-e-fermata'), w.find('[data-card-riepilogo]'))).toBe(true);
        expect(letta(riga(w, 'unita'))).toBe('Unità immobiliari fermato');
        expect(letta(parte(w, 'non-arrivate'))).toContain('Esercizi, Capitoli di spesa, Persone, Chi possiede cosa, Tabelle millesimali, Saldi di apertura');
        expect(parte(w, 'barra').findAll('.bg-neutral-950').map(letta)).toEqual(['Riprendi']);
        expect(letta(parte(w, 'questa-importazione'))).not.toContain('Finita il');
    });

    describe('su telefono e tablet: le icone in fondo allo schermo', () => {
        const barra = (w: VueWrapper) => w.find('[data-barra-icone]');
        const icone = (w: VueWrapper) => barra(w).findAll('[data-icona]').map((i) => letta(i));
        const sulTelefono = (w: VueWrapper) => barra(w).findAll('[data-icona]').filter((i) => !i.classes('max-sm:hidden')).map((i) => letta(i));
        const daControllare = { controlli: [SENZA_CF] };

        test('il nome corto sotto l\'icona, quello intero per chi usa un lettore di schermo, e porta dove porta il pulsante', () => {
            const w = monta(Esito, esito(undefined, daControllare));
            expect(icone(w)).toEqual(['Altro', 'Annulla', 'Rapporto', 'Importa', '1 Controlla', 'Condominio']);
            const pulsanti = parte(w, 'prossimi-passi').findAll('button, a');
            const intere = barra(w).findAll('[data-icona]').slice(1);
            expect(intere.map((i) => i.attributes('aria-label'))).toEqual(pulsanti.map(letta));
            expect(intere.map((i) => [i.element.tagName, i.attributes('href'), i.attributes('target')])).toEqual(pulsanti.map((p) => [p.element.tagName, p.attributes('href'), p.attributes('target')]));
            expect(barra(w).findAll('.bg-neutral-950').map(letta)).toEqual(['Condominio']);
        });

        test('sul telefono quattro, con le altre due sotto «Altro»; sul tablet tutte, senza «Altro»', () => {
            const w = monta(Esito, esito(undefined, daControllare));
            expect(sulTelefono(w)).toEqual(['Altro', 'Rapporto', '1 Controlla', 'Condominio']);
            expect(barra(w).find('[data-icona="altro"]').classes()).toContain('sm:hidden');
        });

        test('se in quattro ci stanno, o sotto «Altro» ne andrebbe una sola, «Altro» non c\'è', () => {
            expect(sulTelefono(monta(Esito, esito()))).toEqual(['Annulla', 'Rapporto', 'Importa', 'Condominio']);
            pagina?.unmount();
            const no = { possibile: false, motivo: 'No.', aiuto: null, impedimenti: {}, conteggi: {}, condominio: 'C' };
            expect(sulTelefono(monta(Esito, esito(undefined, { ...daControllare, annullamento: no }, { stato: 'parziale' })))).toEqual(['Rapporto', 'Importa', '1 Controlla', 'Condominio', 'Riprendi']);
        });

        test('«Annulla» apre la domanda, non annulla', async () => {
            const w = monta(Esito, esito());
            expect(document.body.querySelector('[role="alertdialog"]')).toBeNull();
            await barra(w).find('[data-icona="annulla"]').trigger('click');
            await flushPromises();
            expect(document.body.querySelector('[role="alertdialog"]')?.textContent).toContain('Sparisce «Condominio Esempio»');
            expect(moduli.every((m) => !m.delete.mock.calls.length)).toBe(true);
        });

        test('com\'è andata si legge in alto; se si è fermata lo dice già il riquadro rosso, e non si ripete', () => {
            const w = monta(Esito, esito());
            expect(letta(parte(w, 'esito-in-alto'))).toBe(letta(parte(w, 'esito')));
            expect(prima(parte(w, 'i-passi'), parte(w, 'esito-in-alto'))).toBe(true);
            expect(prima(parte(w, 'esito-in-alto'), w.find('[data-card-riepilogo]'))).toBe(true);
            pagina?.unmount();
            const ferma = [rigaEsito('unita', 'Unità immobiliari', { creati: 0, riuscito: false })];
            expect(parte(monta(Esito, esito(ferma, {}, { stato: 'parziale' })), 'esito-in-alto').exists()).toBe(false);
            pagina?.unmount();
            expect(letta(parte(monta(Esito, esito(ferma, {}, { stato: 'annullato' })), 'esito-in-alto'))).toContain('Importazione annullata');
        });

        test('una barra sola per volta: le icone sotto i 1024 px, i pulsanti da lì in su', () => {
            const w = monta(Esito, esito());
            expect(barra(w).classes()).toEqual(expect.arrayContaining(['fixed', 'bottom-0', 'lg:hidden']));
            expect(parte(w, 'esito-in-alto').classes()).toContain('lg:hidden');
            expect(parte(w, 'barra').classes()).toContain('max-lg:hidden');
        });
    });

    test('con tanti pulsanti il testo della barra tiene la sua larghezza, e i pulsanti vanno a capo sotto', () => {
        const dentro = parte(monta(Esito, esito()), 'barra').element.children[0];
        expect([...dentro.classList]).toEqual(expect.arrayContaining(['flex-col', 'sm:flex-wrap', 'sm:[&>:first-child]:basis-64']));
        expect(dentro.children[0].getAttribute('data-testid')).toBe('esito');
    });
});

describe('i dettagli visti con i dati veri del server', () => {
    test('la barra della verifica non ripete due volte «nella schermata di conferma»', () => {
        const w = monta(Verifica, verifica({
            confermabile: false, senza_errori: true,
            livelli: [livelloVerifica('soggetti', 'Persone', {
                contatori: { totali: 9, valide: 5, da_decidere: 4, errori: 0 },
                da_decidere: [rilievo('C\'è già.', { codice: 'soggetto.duplicato' }), rilievo('C\'è già.', { codice: 'soggetto.duplicato' }), ...avvisi(2)],
            })],
        }));
        expect(parola(w.findAll('[data-piede] p')[1]))
            .toBe('2 cose esistono già in archivio: le decidi nella schermata di conferma. Lì restano anche 2 decisioni da prendere. Niente è ancora entrato in archivio.');
    });

    test.each([
        ['I file', () => monta(Hub, hub())],
        ['Riconoscimento', () => monta(Riconoscimento, riconoscimento([unFile()]))],
        ['Verifica', () => monta(Verifica, verifica())],
        ['Esito', () => monta(Esito, esito())],
    ])('la barra è una card staccata, e sotto non si vede passare il testo: %s', (_pagina, pagina) => {
        const w = pagina();
        const barra = parte(w, 'barra');
        // La striscia arriva al fondo e ha il colore della pagina.
        expect(barra.classes()).toEqual(expect.arrayContaining(['sm:sticky', 'sm:bottom-0', 'sm:pb-3', 'bg-slate-50', 'dark:bg-zinc-950']));
        expect(barra.element.closest('section')).toBeNull();
        const card = barra.element.children;
        expect(card).toHaveLength(1);
        expect([...card[0].classList]).toEqual(expect.arrayContaining(['rounded-xl', 'border', 'bg-card']));
        expect(barra.html()).not.toContain('shadow-[');
    });

    test('nella prima pagina anche i due condomìni sono una card a sé', () => {
        const w = monta(Hub, hub());
        expect(parte(w, 'i-file').find('[data-testid="quale-condominio"]').exists()).toBe(false);
        expect(parte(w, 'quale-condominio').classes()).toEqual(expect.arrayContaining(['rounded-xl', 'border', 'bg-card']));
    });

    test('nella conferma, ciò che i file non hanno sta in una riga sola: niente tabella vuota, niente «tutte assegnate»', () => {
        const w = monta(Anteprima, conferma({ titolarita: { totale: 0, unita_coinvolte: 0, unita_senza_titolare: [], elenco: [] }, unita: { totale: 0, elenco: [] }, tabelle: [], saldi: null }));
        expect(w.findAll('[data-sezione]')).toHaveLength(0);
        expect(parola(parte(w, 'non-nei-file'))).toContain('Unità immobiliari, Chi possiede cosa, Tabelle millesimali, Saldi di apertura');
        expect(w.text()).not.toContain('tutte assegnate');
        expect(parte(w, 'saldi').exists()).toBe(false);
    });

    test('nei saldi da assegnare l\'euro non si stacca dalla cifra', async () => {
        const w = monta(Anteprima, conferma({}, { saldi_da_assegnare: [SALDO] }));
        await w.find('[data-gruppo="saldi-da-assegnare"] button[aria-controls]').trigger('click');
        const importo = w.find('[data-saldo] [data-importo]');
        expect(parola(importo)).toBe('€ 120,00 a debito');
        expect(importo.classes()).toContain('whitespace-nowrap');
    });
});

describe('i sorgenti', () => {
    const leggi = (f: string) => readFileSync(resolve(process.cwd(), f), 'utf8');
    const pagine = ['ImportHub', 'ImportRiconoscimento', 'ImportVerifica', 'ImportAnteprima', 'ImportEsito'].map((n) => `resources/js/pages/import/${n}.vue`);
    const parti = readdirSync(resolve(process.cwd(), 'resources/js/components/import')).filter((f) => f.endsWith('.vue')).map((f) => `resources/js/components/import/${f}`);
    const senzaCommenti = (s: string) => s.replace(/<!--[\s\S]*?-->/g, '').replace(/\/\*[\s\S]*?\*\//g, '').replace(/(^|\s)\/\/.*$/gm, '$1');

    test.each([...pagine, ...parti])('%s usa i pezzi della grafica nuova', (f) => {
        const s = senzaCommenti(leggi(f));
        expect(s).not.toMatch(/PageHeaderGuide|components\/ui\/(card|table|badge|select|button)['/]|vue-select|<v-select/);
        expect(s).not.toMatch(/font-mono|\buppercase\b|text-\[1[01]px\]|text-\[10px\]|border-[lr]-[2-9]|overflow-x-(auto|scroll)/);
        // Rosso, ambra e verde solo per uno stato, con i toni delle altre pagine; nessun altro colore.
        expect(s).not.toMatch(/\b(?:bg|text|border)-(?:indigo|blue|violet|purple|orange|yellow|red|green|teal|destructive)\b/);
    });

    test('i pezzi vecchi non restano in giro', () => {
        expect(existsSync(resolve(process.cwd(), 'resources/js/components/import/StepperImport.vue'))).toBe(false);
        expect(existsSync(resolve(process.cwd(), 'resources/js/components/import/BadgeStato.vue'))).toBe(false);
    });
});
