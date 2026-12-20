// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La card «Assemblee» delle impostazioni dello studio, solo all'amministratore: i giorni di posta per una raccomandata, «La delega oltre il quinto si
 * rifiuta» e «Il voto discorde dei comproprietari conta astenuto», interruttori accesi di serie, ognuno con la «i», la spiegazione di acceso e spento e la
 * riga «Adesso: …» che cambia appena lo si muove. Nella grafica nuova: in alto «‹ Impostazioni», «Storia» e «Guida»; tre card con le scelte salvate; le
 * due note in fondo al riquadro; «Salva impostazioni» spento finché non si cambia qualcosa, e l'esito nella barra in basso. Nell'elenco delle
 * impostazioni la card c'è solo per l'amministratore.
 *
 * Che cosa non copre: il salvataggio e il registro (`ImpostazioniDellaSalaTest`, `PagineDellaSalaTest`).
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { reactive } from 'vue';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

type Opzioni = { onSuccess?: (pagina: unknown) => void; onFinish?: () => void; preserveScroll?: boolean };
const inertia = vi.hoisted(() => ({ patch: vi.fn() }));
// La pagina di Inertia: reattiva, come quella vera; le prove ci mettono il messaggio del server e gli errori.
const pagina = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));
vi.mock('@inertiajs/vue3', () => ({
    router: inertia,
    Head: { render: () => null },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => pagina,
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const passa = { template: '<div><slot /></div>' };
const stubs = {
    AppLayout: { props: ['breadcrumbs', 'sfondo'], template: '<div :data-sfondo="sfondo" :data-barra="JSON.stringify(breadcrumbs)"><slot /></div>' },
    Switch: { props: ['modelValue', 'disabled'], emits: ['update:modelValue'],
        template: '<button type="button" role="switch" :aria-checked="String(modelValue)" v-bind="$attrs" @click="$emit(\'update:modelValue\', !modelValue)" />' },
    StoriaDellaScheda: { props: ['tipo'], template: '<button type="button" data-testid="pulsante-storia" :data-tipo="tipo">Storia</button>' },
    ImpostazioniAssembleeGuide: { props: ['open'], template: '<div data-testid="guida-finta" :data-aperta="String(open)" />' },
    TooltipProvider: passa, Tooltip: passa, TooltipTrigger: passa, TooltipContent: passa,
};

const Pagina = (await import('./ImpostazioniAssemblee.vue')).default;
const DI_SERIE = { delega_oltre_il_quinto: 'rifiuta', voto_discorde_comproprietari: 'astenuti', giorni_di_posta: 3 };
let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; inertia.patch.mockReset(); pagina.props = {}; });

async function monta(impostazioni: Record<string, unknown> = DI_SERIE) {
    pagina.props = reactive({ flash: {}, errors: {} });
    w = mount(Pagina as never, { attachTo: document.body, props: { impostazioni } as never, global: { stubs } });
    await flushPromises();

    return w;
}
const testo = (sel: string) => (document.body.querySelector(sel)?.textContent ?? '').replace(/\s+/g, ' ').trim();
const clic = async (sel: string) => { (document.body.querySelector(sel) as HTMLElement).click(); await flushPromises(); };
/** Sceglie i giorni di posta nel menu dell'elenco delle segnalazioni (decisione 1050 (5)): apre il menu e preme la voce. */
const scegliGiorni = async (n: number) => { await clic('[data-testid="giorni-di-posta"] [data-menu-filtro]'); await clic(`[data-menu-filtro-opzione][data-valore="${n}"]`); };
/** Le tre righe di una card, separate: la scritta piccola, il valore, la nota. */
const card = (chiave: string) => [...document.body.querySelectorAll(`[data-card="${chiave}"] p`)].map((p) => (p.textContent ?? '').trim()).join(' | ');
const salva = () => document.body.querySelector('[data-testid="salva"]') as HTMLButtonElement;

describe('le impostazioni delle assemblee', () => {
    test('le tre righe, di serie: «Adesso: …» con «Di serie.», e la «i» con l\'esempio', async () => {
        await monta();
        expect(testo('h1')).toBe('Le assemblee');
        expect(testo('[data-riga="posta"] [data-testid="adesso"]')).toContain('3 giorni lavorativi');
        expect(testo('[data-riga="quinto"] [data-testid="adesso"]')).toContain('si registra rifiutata, con l\'art. 67 c. 1 disp. att. Di serie.');
        expect(testo('[data-riga="discorde"] [data-testid="adesso"]')).toContain('l\'unità conta astenuta');
        expect(document.body.querySelectorAll('[data-testid^="info-"]')).toHaveLength(3);
        expect(salva().disabled).toBe(true);
    });

    test('muovere un interruttore cambia «Adesso» prima di salvare; «Salva impostazioni» manda le tre scelte', async () => {
        await monta();
        await clic('[data-testid="interruttore-quinto"]');
        expect(testo('[data-riga="quinto"] [data-testid="adesso"]')).toContain('decide il presidente');
        expect(testo('[data-riga="quinto"] [data-testid="adesso"]')).not.toContain('Di serie.');
        await scegliGiorni(5);
        await clic('[data-testid="salva"]');
        expect(inertia.patch).toHaveBeenCalledWith('/impostazioni.assemblee.update', { delega_oltre_il_quinto: 'decide_il_presidente',
            voto_discorde_comproprietari: 'astenuti', giorni_di_posta: 5 }, expect.objectContaining({ preserveScroll: true }));
    });

    test('il menu dei giorni di posta: ogni voce dice il numero che salva, da 1 a 10 (decisione 1050 (5))', async () => {
        await monta();
        await clic('[data-testid="giorni-di-posta"] [data-menu-filtro]');
        const voci = [...document.body.querySelectorAll<HTMLElement>('[data-menu-filtro-opzione]')]
            .map((v) => [v.getAttribute('data-valore'), (v.textContent ?? '').replace(/\s+/g, ' ').trim()]);
        expect(voci).toEqual(Array.from({ length: 10 }, (_, i) => [String(i + 1), i === 0 ? '1 giorno lavorativo' : `${i + 1} giorni lavorativi`]));
    });

    test('dice che le scelte valgono da quando salvi, che una sala già aperta tiene quelle della sua apertura, e che la scelta delle teste è di ogni condominio', async () => {
        await monta();
        expect(document.body.textContent).toContain('Valgono da quando salvi');
        expect(document.body.textContent).toContain('Una sala già aperta tiene le scelte della sua apertura, fino alla chiusura.');
        expect(document.body.textContent).not.toContain('anche per le deleghe e i voti che si segnano dopo in una sala già aperta');
        expect(document.body.textContent).toContain('una testa o due teste si sceglie in ogni condominio');
    });

    test('nell\'elenco delle impostazioni la card «Assemblee» c\'è solo per l\'amministratore', () => {
        const s = readFileSync(resolve(process.cwd(), 'resources/js/pages/impostazioni/impostazioni.vue'), 'utf8');
        // La card c'è per chi apre la sua rotta (il ruolo amministratore): lo decide il server, nell'elenco delle schede della pagina.
        expect(s).toMatch(/mostra\('assemblee'\)[\s\S]*?assemblee_title[\s\S]*?\/impostazioni\/assemblee/);
        const schede = readFileSync(resolve(process.cwd(), 'app/Http/Controllers/Impostazioni/ImpostazioniController.php'), 'utf8');
        expect(schede).toContain("'assemblee'     => Role::AMMINISTRATORE");
        const lingua = readFileSync(resolve(process.cwd(), 'lang/it/impostazioni.php'), 'utf8');
        expect(lingua).toContain('\'assemblee_title\' => \'Assemblee\'');
    });

    test('le tre «i» si aprono anche al tocco: usano il suggerimento del modulo, non il solo passaggio del mouse', () => {
        const s = readFileSync(resolve(process.cwd(), 'resources/js/pages/impostazioni/ImpostazioniAssemblee.vue'), 'utf8');
        for (const chiave of ['posta', 'quinto', 'discorde']) {
            expect(s).toMatch(new RegExp(`<SuggerimentoDellaI[^>]*RIGHE\\.${chiave}\\.esempio[^>]*testid="info-${chiave}"`));
        }
        expect(s).not.toContain('<TooltipTrigger');
    });
});

describe('nella grafica nuova', () => {
    test('in alto «‹ Impostazioni», «Storia» delle assemblee e «Guida» per ultima; il titolo solo per chi legge con lo schermo; lo sfondo grigio, la barra senza percorso', async () => {
        await monta();
        const layout = document.body.querySelector('[data-sfondo]') as HTMLElement;
        expect(layout.dataset.sfondo).toBe('grigio');
        expect(layout.dataset.barra).toBe('[]');
        expect(document.body.querySelector('h1')!.classList.contains('sr-only')).toBe(true);
        const ritorno = document.body.querySelector('[data-azione="impostazioni"]') as HTMLAnchorElement;
        expect(ritorno.getAttribute('href')).toBe('/impostazioni');
        expect(ritorno.textContent!.trim()).toBe('Impostazioni');
        expect((document.body.querySelector('[data-testid="pulsante-storia"]') as HTMLElement).dataset.tipo).toBe('impostazioni_assemblee');
        const guida = document.body.querySelector('[data-azione="guida"]') as HTMLElement;
        expect(guida.parentElement!.lastElementChild).toBe(guida);
        expect(testo('[data-azione="guida"]')).toBe('Guida');
        expect((document.body.querySelector('[data-testid="guida-finta"]') as HTMLElement).dataset.aperta).toBe('false');
        await clic('[data-azione="guida"]');
        expect((document.body.querySelector('[data-testid="guida-finta"]') as HTMLElement).dataset.aperta).toBe('true');
    });

    test('le tre card dicono le scelte salvate, con «Di serie»; cambiare un interruttore non le cambia finché non si salva', async () => {
        await monta();
        expect(card('posta')).toBe('Giorni di posta | 3 giorni lavorativi | Di serie, per proporre entro quando spedire');
        expect(card('quinto')).toBe('La delega oltre il quinto | Si rifiuta | Di serie, con l\'art. 67 c. 1 disp. att.');
        expect(card('discorde')).toBe('Il voto discorde | Conta astenuto | Di serie, con i millesimi dell\'unità');
        await clic('[data-testid="interruttore-quinto"]');
        await clic('[data-testid="interruttore-discorde"]');
        await scegliGiorni(5);
        expect(card('quinto')).toContain('| Si rifiuta |');
        expect(card('discorde')).toContain('| Conta astenuto |');
        expect(card('posta')).toContain('| 3 giorni lavorativi |');
    });

    test('con le scelte cambiate, le card dicono quella salvata e qual è quella di serie', async () => {
        await monta({ delega_oltre_il_quinto: 'decide_il_presidente', voto_discorde_comproprietari: 'decide_il_presidente', giorni_di_posta: 1 });
        expect(card('posta')).toBe('Giorni di posta | 1 giorno lavorativo | Di serie sono 3');
        expect(card('quinto')).toBe('La delega oltre il quinto | Decide il presidente | Di serie si rifiuta');
        expect(card('discorde')).toBe('Il voto discorde | Decide il presidente | Di serie conta astenuto');
    });

    test('le note sono in fondo al riquadro delle scelte; «Adesso: …» è largo quanto la riga, fuori dalla colonna del titolo, in tutte e tre', async () => {
        await monta();
        const riquadro = document.body.querySelector('[data-testid="sezione-assemblee"]')!;
        expect(riquadro.lastElementChild!.getAttribute('data-testid')).toBe('quando-valgono');
        expect(riquadro.querySelectorAll('[data-testid="quando-valgono"] li')).toHaveLength(2);
        for (const chiave of ['posta', 'quinto', 'discorde']) {
            const adesso = riquadro.querySelector(`[data-riga="${chiave}"] [data-testid="adesso"]`)!;
            expect(adesso.parentElement!.getAttribute('data-riga')).toBe(chiave);
        }
    });

    test('«Salva impostazioni» è nella barra in basso con «Annulla»: spento finché non si cambia, si rispegne tornando com\'era', async () => {
        await monta();
        const barra = document.body.querySelector('[data-testid="barra-salva"]')!;
        expect(barra.classList.contains('sticky')).toBe(true);
        expect(barra.contains(salva())).toBe(true);
        expect(salva().textContent!.trim()).toBe('Salva impostazioni');
        expect((barra.querySelector('[data-azione="annulla-basso"]') as HTMLAnchorElement).getAttribute('href')).toBe('/impostazioni');
        expect(salva().disabled).toBe(true);
        await clic('[data-testid="interruttore-discorde"]');
        expect(salva().disabled).toBe(false);
        await clic('[data-testid="interruttore-discorde"]');
        expect(salva().disabled).toBe(true);
    });

    test('dopo il salvataggio la barra dice l\'ora, e il messaggio in cima non si ripete; cambiando di nuovo, l\'esito sparisce', async () => {
        await monta();
        inertia.patch.mockImplementation((_url: string, dati: Record<string, unknown>, opzioni: Opzioni) => {
            const flash = { message: { message: 'Impostazioni delle assemblee salvate.', type: 'success' } };
            pagina.props.flash = flash;
            void w!.setProps({ impostazioni: { ...dati } });
            opzioni.onSuccess?.({ props: { flash } });
            opzioni.onFinish?.();
        });
        await scegliGiorni(2);
        await clic('[data-testid="salva"]');
        expect(testo('[data-esito-salvataggio]')).toMatch(/^Impostazioni salvate alle \d{2}:\d{2}$/);
        expect(document.body.textContent).not.toContain('Impostazioni delle assemblee salvate.');
        expect(card('posta')).toContain('| 2 giorni lavorativi |');
        expect(salva().disabled).toBe(true);
        await clic('[data-testid="interruttore-quinto"]');
        expect(document.body.querySelector('[data-esito-salvataggio]')).toBeNull();
    });

    test('se il server rifiuta, l\'errore si legge nella barra, in rosso', async () => {
        await monta();
        pagina.props.errors = { giorni_di_posta: 'I giorni di posta vanno da 1 a 10.' };
        await flushPromises();
        expect(testo('[data-testid="barra-salva"] [data-testid="errori"]')).toBe('I giorni di posta vanno da 1 a 10.');
        expect(document.body.querySelector('[data-testid="errori"]')!.getAttribute('role')).toBe('alert');
    });
});

describe('la guida delle assemblee', () => {
    test('le tre scelte con il loro «di serie», da quando valgono, il conto delle teste e come si usa la pagina', async () => {
        vi.doMock('@/components/ui/sheet', () => {
            const dentro = (nome: string) => ({ name: nome, template: '<div><slot /></div>' });
            return { Sheet: { props: ['open'], template: '<div v-if="open"><slot /></div>' }, SheetContent: dentro('SheetContent'), SheetDescription: dentro('SheetDescription'),
                SheetHeader: dentro('SheetHeader'), SheetTitle: dentro('SheetTitle') };
        });
        const Guida = (await import('@/components/guides/ImpostazioniAssembleeGuide.vue')).default;
        w = mount(Guida as never, { attachTo: document.body, props: { open: true } as never });
        await flushPromises();
        const t = (document.body.textContent ?? '').replace(/\s+/g, ' ');
        expect(t).toContain('Guida: le assemblee');
        expect(t).toContain('da 1 a 10 giorni lavorativi, di serie 3');
        expect(t).toContain('La delega oltre il quinto: di serie si rifiuta');
        expect(t).toContain('con l\'art. 67 c. 1 disp. att.');
        expect(t).toContain('Il voto discorde dei comproprietari: di serie conta astenuto');
        expect(t).toContain('Una sala già aperta tiene le scelte della sua apertura, fino alla chiusura.');
        expect(t).toContain('si sceglie in ogni condominio, nelle sue impostazioni');
        expect(t).toContain('«Salva impostazioni», in basso, si accende quando cambi qualcosa');
        expect(t).toContain('«Annulla» torna all\'elenco delle impostazioni senza salvare');
        vi.doUnmock('@/components/ui/sheet');
    });
});
