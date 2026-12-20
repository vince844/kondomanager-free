// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Backup e ripristino» nella grafica nuova, come le altre impostazioni. Le risposte di Vincenzo:
 *
 * - il nome «Backup e ripristino», al posto di «Gestione backups»;
 * - i requisiti del server in una riga accanto a «Crea backup», con i dettagli nella «i»; in rosso solo ciò che manca;
 * - «Crea backup» in fondo al riquadro del backup nuovo, sotto le scelte, non più sotto l'elenco;
 * - l'impronta SHA-256 nel menu «Altro», non più nella riga;
 * - (decisione 1044) «Imposta password» a destra della sua riga, e i campi in una finestra che si salva da sola: «Salva impostazioni» resta per il numero;
 * - (decisione 1072) nella protezione solo l'interruttore, «Cifra questo backup con la password dei backup»: il pulsante sotto non c'è più, la password
 *   si imposta solo da «Imposta password» della riga «La password dei backup»;
 * - (decisione 1073) nell'elenco lo stato è un pallino con la parola, accanto il tipo con la dimensione; niente colonna «Dimensione».
 *
 * E come nelle altre pagine: «‹ Impostazioni», «Storia» e «Guida» nera in alto; tre card; le righe con il titolo e la spiegazione; «Salva impostazioni»
 * spento finché non si cambia qualcosa. Il server è quello di prima: le rotte non cambiano.
 * Che cosa non copre: il ripristino, lo scarico e la descrizione (`impostazioniBackups.test.ts`, `impostazioniBackupsDescrizione.test.ts`,
 * `impostazioniBackupsAvvio.test.ts`); l'aspetto a video, guardato nel Chrome in chiaro, in scuro e a 390 pixel.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { nextTick, reactive } from 'vue';
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const post = vi.fn();
const get = vi.fn();
/** Ciò che i moduli della pagina mandano al server: la rotta e i dati dopo `transform`. */
const invii: { url: string; dati: Record<string, unknown> }[] = [];

vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { visit: vi.fn(), delete: vi.fn(), post: vi.fn(), reload: vi.fn() },
    usePage: () => ({ props: { flash: {} } }),
    useForm: (dati: Record<string, unknown>) => {
        const chiavi = Object.keys(dati);
        const modulo: Record<string, any> = reactive({
            ...dati, errors: {}, processing: false, trasforma: null,
            post: vi.fn((url: string) => {
                const valori = Object.fromEntries(chiavi.map((k) => [k, modulo[k]]));
                invii.push({ url, dati: modulo.trasforma ? modulo.trasforma(valori) : valori });
            }),
            patch: vi.fn(), reset: vi.fn(), clearErrors: vi.fn(),
            transform(fn: (d: Record<string, unknown>) => Record<string, unknown>) { modulo.trasforma = fn; return modulo; },
        });

        return modulo;
    },
}));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, quanti: number) => `${chiave} ${quanti}`,
}));
vi.mock('axios', () => ({ default: { post, get } }));
vi.mock('@/components/ui/dialog', () => {
    const passa = (nome: string) => ({ name: nome, template: '<div><slot /></div>' });

    return {
        Dialog: { name: 'Dialog', props: ['open'], emits: ['update:open'], template: '<div v-if="open"><slot /></div>' },
        DialogContent: passa('DialogContent'),
        DialogDescription: passa('DialogDescription'),
        DialogTitle: passa('DialogTitle'),
    };
});
vi.mock('@/components/ui/dropdown-menu', () => ({
    DropdownMenu: { template: '<div><slot /></div>' },
    DropdownMenuTrigger: { template: '<div><slot /></div>' },
    DropdownMenuContent: { template: '<div data-menu><slot /></div>' },
    DropdownMenuItem: { emits: ['select'], template: '<button type="button" data-voce @click="$emit(\'select\')"><slot /></button>' },
}));
const rotta = (nome: string, parametro?: string) => (parametro ? `/${nome}/${parametro}` : `/${nome}`);
(globalThis as Record<string, unknown>).route = rotta;

const Pagina = (await import('./impostazioniBackups.vue')).default;
const leggi = (file: string) => readFileSync(resolve(process.cwd(), file), 'utf8');
const sorgente = leggi('resources/js/pages/impostazioni/impostazioniBackups.vue');

const riga = (altro: Record<string, unknown> = {}) => ({
    uuid: 'b-1', filename: 'uno.zip', status: 'completed', type: 'full', encrypted: false, description: null, progress: null, size: 10_708_600,
    checksum: 'd4906de9010b5e3f', error: null, created_at: '2026-07-20T05:17:00+00:00', completed_at: null, created_by: 'Vincenzo Rossi', ...altro,
});
const PRONTO = {
    encryption_supported: true, ok: true, ok_db_only: true, estimated_bytes: 40_265_318, estimated_db_bytes: 70_000, free_bytes: 66_035_122_176,
    checks: [
        { key: 'zip_extension', ok: true, detail: {} },
        { key: 'db_driver', ok: true, detail: { driver: 'mysql' } },
        { key: 'dir_writable', ok: true, detail: { path: 'storage/app/backups' } },
        { key: 'disk_space', ok: true, detail: {} },
    ],
};

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; post.mockReset(); invii.length = 0; });

function monta(opzioni: { righe?: Record<string, unknown>[]; totale?: number; password?: boolean; preflight?: Record<string, unknown>; inCorso?: Record<string, unknown> } = {}) {
    post.mockImplementation(() => new Promise(() => {}));
    w = mount(Pagina, {
        attachTo: document.body,
        props: {
            backups: { data: opzioni.righe ?? [riga({ uuid: 'b-2', type: 'db_only', size: 68_024, created_at: '2026-07-20T05:18:00+00:00' }), riga()], total: opzioni.totale },
            runningBackup: opzioni.inCorso ?? null,
            preflight: { ...PRONTO, ...(opzioni.preflight ?? {}) },
            retention_keep_last: 2,
            backup_has_password: opzioni.password ?? false,
        } as never,
        global: {
            mocks: { route: rotta },
            stubs: {
                AppLayout: { template: '<div><slot /></div>' },
                BackupGuide: { props: ['open'], template: '<div data-testid="guida" :data-open="String(open)" />' },
                StoriaDellaScheda: { props: ['tipo'], template: '<button type="button" data-testid="pulsante-storia" :data-tipo="tipo">Storia</button>' },
                SuggerimentoDellaI: { props: ['testo', 'testid'], template: '<span :data-testid="testid" :data-testo="testo" />' },
                Alert: { template: '<div />' },
                ConfirmDialog: { template: '<div />' },
                Switch: { name: 'Switch', props: ['modelValue', 'size', 'disabled'], emits: ['update:modelValue'],
                    template: '<button type="button" role="switch" :data-size="size" :disabled="disabled" :aria-checked="String(modelValue)" @click="$emit(\'update:modelValue\', !modelValue)" />' },
            },
        },
    });

    return w;
}

const testo = (el: { text: () => string }) => el.text().replace(/\s+/g, ' ').trim();
const stato = () => (w!.vm as unknown as { $: { setupState: Record<string, any> } }).$.setupState;

describe('in alto', () => {
    test('«‹ Impostazioni» a sinistra, «Storia» delle impostazioni dei backup, «Guida» nera per ultima; il titolo solo per chi legge lo schermo', async () => {
        const p = monta();
        expect(p.get('h1').classes()).toContain('sr-only');
        expect(p.get('h1').text()).toBe('impostazioni.dialogs.backups_settings_title');
        expect(p.get('[data-azione="impostazioni"]').attributes('href')).toBe('/impostazioni');
        expect(p.get('[data-testid="pulsante-storia"]').attributes('data-tipo')).toBe('impostazioni_backup');
        const guida = p.get('[data-azione="guida"]');
        expect(guida.classes()).toContain('bg-neutral-950');
        expect(guida.element.parentElement!.lastElementChild).toBe(guida.element);
        await guida.trigger('click');
        expect(p.get('[data-testid="guida"]').attributes('data-open')).toBe('true');
        expect(sorgente).not.toContain('PageHeaderGuide');
    });

    test('le tre card: l\'ultimo backup riuscito, quanti sul server e quanti ne tiene, la password', () => {
        const p = monta({ totale: 7 });
        expect(testo(p.get('[data-card="ultimo"]'))).toContain('20/07/2026');
        expect(testo(p.get('[data-card="ultimo"]'))).toContain('impostazioni.label.backup_type_db · 66,4 KB');
        expect(p.get('[data-card="sul-server"] [data-valore]').text()).toBe('7');
        expect(testo(p.get('[data-card="sul-server"]'))).toContain('ne tiene 2: i più vecchi si cancellano da soli');
        expect(p.get('[data-card="password"] [data-valore]').text()).toBe('Non impostata');
    });

    test('l\'ultimo è il primo riuscito; nessuno riuscito: «Nessuno»; senza il totale contano le righe; la password impostata', () => {
        const p = monta({ righe: [riga({ uuid: 'f', status: 'failed' }), riga({ type: 'full', encrypted: true })], password: true });
        expect(testo(p.get('[data-card="ultimo"]'))).toContain('impostazioni.label.backup_type_full · 10,2 MB · impostazioni.label.backup_encrypted_badge');
        expect(p.get('[data-card="sul-server"] [data-valore]').text()).toBe('2');
        expect(p.get('[data-card="password"] [data-valore]').text()).toBe('Impostata');
        w!.unmount();
        const q = monta({ righe: [riga({ status: 'failed' })], preflight: { encryption_supported: false } });
        expect(q.get('[data-card="ultimo"] [data-valore]').text()).toBe('Nessuno');
        expect(q.get('[data-card="password"] [data-valore]').text()).toBe('Non disponibile');
    });
});

describe('il backup nuovo', () => {
    test('i due tipi in due caselle; quella scelta ha il bordo nero; «Crea backup» manda il tipo scelto alla rotta di sempre', async () => {
        const p = monta();
        expect(p.get('[data-testid="tipo-full"]').attributes('aria-checked')).toBe('true');
        expect(p.get('[data-testid="tipo-full"]').classes()).toContain('border-foreground');
        await p.get('[data-testid="tipo-db_only"]').trigger('click');
        expect(p.get('[data-testid="tipo-db_only"]').attributes('aria-checked')).toBe('true');
        expect(p.get('[data-testid="tipo-full"]').classes()).not.toContain('border-foreground');
        await p.get('[data-azione="crea-backup"]').trigger('click');
        expect(post).toHaveBeenCalledWith('/impostazioni.backups.store', expect.objectContaining({ type: 'db_only', protect: false }));
    });

    test('«Crea backup» sta in fondo al riquadro del backup nuovo, nero, non sotto l\'elenco', () => {
        const p = monta();
        const crea = p.get('[data-azione="crea-backup"]');
        expect(crea.element.closest('[data-testid="crea-backup"]')).not.toBeNull();
        expect(crea.element.closest('[data-testid="elenco-dei-backup"]')).toBeNull();
        expect(crea.classes()).toContain('bg-neutral-950');
        expect(p.get('[data-testid="barra-crea"]').element.parentElement!.lastElementChild).toBe(p.get('[data-testid="barra-crea"]').element);
    });

    test('senza password nella protezione c\'è solo l\'interruttore piccolo, spento e fermo, con la frase che dice dove si imposta; la password si imposta dalla riga in fondo', async () => {
        const p = monta();
        const riga = p.get('[data-riga="protezione"]');
        const interruttore = riga.get('[role="switch"]');
        expect(interruttore.attributes('data-size')).toBe('sm');
        expect(interruttore.attributes('disabled')).toBeDefined();
        expect(riga.text()).toContain('impostazioni.label.backup_protect_toggle');
        expect(riga.text()).toContain('impostazioni.label.backup_protect_no_password_hint');
        // Niente pulsante sotto l'interruttore: uno solo, «Imposta password» della riga «La password dei backup».
        expect(riga.find('button:not([role="switch"])').exists()).toBe(false);
        expect(p.find('[data-azione="vai-alla-password"]').exists()).toBe(false);
        expect(p.findAll('[data-azione="imposta-password"]')).toHaveLength(1);
        expect(p.get('[data-riga="password"]').text()).toContain('impostazioni.label.backup_password_setting_title');
        expect(p.find('[data-testid="finestra-della-password"]').exists()).toBe(false);
        await p.get('[data-azione="imposta-password"]').trigger('click');
        await flushPromises();
        expect(p.get('[data-testid="finestra-della-password"]').find('#password-backup').exists()).toBe(true);
        // La finestra si apre dove si è: la pagina non scende fino alle impostazioni.
        expect(sorgente).not.toContain('scrollIntoView');
    });

    test('con la password l\'interruttore parte acceso e manda la protezione; niente «Imposta password»', async () => {
        const p = monta({ password: true });
        const interruttore = p.get('[data-riga="protezione"] [role="switch"]');
        expect(interruttore.attributes('aria-checked')).toBe('true');
        expect(p.get('[data-riga="protezione"]').text()).toContain('impostazioni.label.backup_protect_card_desc');
        expect(p.get('[data-riga="protezione"]').text()).not.toContain('impostazioni.label.backup_protect_no_password_hint');
        await p.get('[data-azione="crea-backup"]').trigger('click');
        expect(post).toHaveBeenCalledWith('/impostazioni.backups.store', expect.objectContaining({ protect: true }));
    });
});

describe('il server', () => {
    test('tutto a posto: una riga accanto a «Crea backup», con la stima e lo spazio; i dettagli nella «i»', () => {
        const p = monta();
        const requisiti = testo(p.get('[data-testid="requisiti"]'));
        expect(requisiti).toContain('Il server è pronto.');
        expect(requisiti).toContain('impostazioni.label.backup_estimated_about {"size":"38,4 MB"}');
        expect(requisiti).toContain('61,5 GB');
        expect(p.find('[data-testid="requisiti-mancanti"]').exists()).toBe(false);
        const dettagli = p.get('[data-testid="info-requisiti"]').attributes('data-testo');
        expect(dettagli).toContain('MySQL');
        expect(dettagli).toContain('storage/app/backups');
        expect(p.get('[data-azione="crea-backup"]').attributes('disabled')).toBeUndefined();
    });

    test('manca lo spazio: solo quello, in rosso, e «Crea backup» spento; il solo database, se ci sta, si può fare', async () => {
        const p = monta({ preflight: { ok: false, ok_db_only: true, free_bytes: 10_000_000,
            checks: [...PRONTO.checks.slice(0, 3), { key: 'disk_space', ok: false, detail: {} }] } });
        const mancanti = p.get('[data-testid="requisiti-mancanti"]');
        expect(mancanti.findAll('li')).toHaveLength(1);
        expect(mancanti.classes().join(' ') + mancanti.get('li').classes().join(' ')).toContain('text-red-700');
        expect(testo(mancanti)).toContain('disk_space:');
        expect(testo(mancanti)).toContain('impostazioni.label.backup_free_space');
        expect(p.text()).not.toContain('Il server è pronto.');
        expect(p.get('[data-azione="crea-backup"]').attributes('disabled')).toBeDefined();
        await p.get('[data-testid="tipo-db_only"]').trigger('click');
        expect(p.get('[data-azione="crea-backup"]').attributes('disabled')).toBeUndefined();
    });

    test('le quattro caselle dei requisiti non ci sono più', () => {
        expect(sorgente).not.toContain('backup_preflight_title');
        expect(sorgente).not.toMatch(/v-for="check in preflight\.checks"/);
    });
});

describe('l\'elenco', () => {
    test('l\'impronta SHA-256 non è nella riga: si copia da «Altro», e la riga dice «Impronta copiata»', async () => {
        const scritto = vi.fn().mockResolvedValue(undefined);
        Object.defineProperty(navigator, 'clipboard', { configurable: true, value: { writeText: scritto } });
        const p = monta({ righe: [riga()] });
        const primaRiga = p.get('[data-testid="titolo-del-backup"]').element.closest('[role="row"]')!;
        expect(primaRiga.querySelector('[data-menu]')!.textContent).toContain('Copia l\'impronta SHA-256');
        const fuoriDalMenu = [...primaRiga.querySelectorAll('[role="cell"]')].map((c) => {
            const copia = c.cloneNode(true) as HTMLElement;
            copia.querySelectorAll('[data-menu]').forEach((m) => m.remove());

            return copia.textContent ?? '';
        }).join(' ');
        expect(fuoriDalMenu).not.toMatch(/SHA-256|d4906de9010b/);
        await p.get('[data-testid="copia-impronta"]').trigger('click');
        await flushPromises();
        expect(scritto).toHaveBeenCalledWith('d4906de9010b5e3f');
        expect(p.get('[data-testid="impronta-copiata"]').text()).toBe('Impronta copiata');
    });

    test('senza impronta, in «Altro» la voce non c\'è', () => {
        const p = monta({ righe: [riga({ checksum: null })] });
        expect(p.find('[data-testid="copia-impronta"]').exists()).toBe(false);
    });

    test('le azioni della riga sono pulsanti chiari di 30 px; le intestazioni senza maiuscole', () => {
        const p = monta({ righe: [riga()] });
        for (const azione of p.get('[data-testid="azioni-del-backup"]').findAll('[data-testid="ripristina"], a')) {
            expect(azione.classes()).toContain('h-[30px]');
        }
        expect(p.get('[role="row"]').classes()).not.toContain('uppercase');
    });

    test('(decisione 1073) lo stato è un pallino con la parola, non un badge: verde riuscito, rosso fallito', () => {
        const p = monta({ righe: [riga(), riga({ uuid: 'b-3', status: 'failed', size: null, error: 'Spazio finito' })] });
        const [riuscito, fallito] = p.findAll('[data-testid="stato-del-backup"]');
        // `phaseLabel` senza la traduzione (qui `trans` dà la chiave) mostra lo stato com'è.
        expect(testo(riuscito)).toBe('completed');
        expect(riuscito.classes()).not.toContain('rounded-md');
        expect(riuscito.attributes('class')).not.toMatch(/\bbg-/);
        expect(riuscito.get('span.rounded-full').classes()).toEqual(expect.arrayContaining(['size-1.5', 'bg-emerald-500']));
        expect(fallito.get('span.rounded-full').classes()).toContain('bg-red-500');
    });

    test('(decisione 1073) accanto allo stato il tipo con la dimensione: «Solo database · 66,4 KB», «Backup completo · 10,2 MB»; senza dimensione il solo tipo', () => {
        const p = monta({ righe: [riga({ uuid: 'b-2', type: 'db_only', size: 68_024 }), riga(), riga({ uuid: 'b-3', status: 'failed', size: null })] });
        expect(p.findAll('[data-testid="tipo-del-backup"]').map(testo)).toEqual([
            'impostazioni.label.backup_db_only_label · 66,4 KB', 'Backup completo · 10,2 MB', 'Backup completo',
        ]);
        expect(p.findAll('[data-testid="tipo-del-backup"]')[0].find('.lucide-database-icon, .lucide-database').exists()).toBe(true);
        expect(p.findAll('[data-testid="tipo-del-backup"]')[1].find('.lucide-file-archive-icon, .lucide-file-archive').exists()).toBe(true);
    });

    test('(decisione 1073) il backup in corso: la rotella blu con la fase al posto del badge, e il tipo senza dimensione', () => {
        const p = monta({ righe: [riga()], inCorso: riga({ uuid: 'b-9', status: 'dumping_database', size: null, progress: 10 }) });
        const stato = p.findAll('[data-testid="stato-del-backup"]')[0];
        expect(stato.attributes('class')).not.toMatch(/\bbg-|rounded-md/);
        expect(stato.get('.animate-spin').classes()).toContain('text-blue-500');
        expect(testo(p.findAll('[data-testid="tipo-del-backup"]')[0])).toBe('Backup completo');
    });

    test('(decisione 1073) niente colonna «Dimensione»: due colonne, il backup e le azioni; la dimensione non si ripete sotto il nome', () => {
        const p = monta({ righe: [riga()] });
        expect(p.findAll('[role="columnheader"]').map(testo)).toEqual(['impostazioni.label.backup_column', 'impostazioni.label.backup_actions']);
        expect(sorgente).not.toContain('@2xl:');
        const riga1 = p.findAll('[role="row"]')[1];
        expect(riga1.findAll('[role="cell"]')).toHaveLength(2);
        expect(testo(riga1.get('[data-testid="titolo-del-backup"] + p'))).toBe('Vincenzo Rossi');
        expect(testo(riga1).match(/10,2 MB/g)).toHaveLength(1);
    });
});

/**
 * Un clic del mouse su «−» o «+» del campo numerico comune (decisione 1462 (1)): reka-ui li fa scattare alla pressione (`pointerdown`), non al clic.
 */
async function premi(el: Element) {
    await nextTick();
    const Evento = (window as unknown as { PointerEvent?: typeof MouseEvent }).PointerEvent ?? MouseEvent;
    const giu = new Evento('pointerdown', { button: 0, bubbles: true, cancelable: true });
    Object.defineProperty(giu, 'pointerType', { value: 'mouse' });
    Object.defineProperty(giu, 'pointerId', { value: 1 });
    el.dispatchEvent(giu);
    const su = new Evento('pointerup', { button: 0, bubbles: true });
    Object.defineProperty(su, 'pointerId', { value: 1 });
    window.dispatchEvent(su);
    await nextTick();
}

describe('le impostazioni dei backup', () => {
    test('«Salva impostazioni» è spento finché non si cambia il numero, e manda solo il numero', async () => {
        const p = monta();
        const salva = () => p.get('[data-azione="salva-impostazioni"]');
        expect(salva().attributes('disabled')).toBeDefined();
        expect(testo(p.get('[data-testid="barra-impostazioni"]'))).toContain('Niente da salvare.');
        await premi(p.get('[data-riga="da-conservare"] button[aria-label="Uno in più"]').element);
        expect(salva().attributes('disabled')).toBeUndefined();
        await premi(p.get('[data-riga="da-conservare"] button[aria-label="Uno in meno"]').element);
        expect(salva().attributes('disabled')).toBeDefined();
        // Aprire la finestra della password non accende «Salva impostazioni».
        await p.get('[data-azione="imposta-password"]').trigger('click');
        expect(salva().attributes('disabled')).toBeDefined();
        await p.get('[data-azione="annulla-password"]').trigger('click');
        await premi(p.get('[data-riga="da-conservare"] button[aria-label="Uno in più"]').element);
        await p.get('[data-testid="impostazioni-dei-backup"]').element.closest('form')!.dispatchEvent(new Event('submit'));
        expect(invii).toEqual([{ url: '/impostazioni.backups.settings', dati: { retention_keep_last: 3 } }]);
    });

    test('la riga della password: i pulsanti a destra, come − e + della riga sopra; i campi non sono nella riga', async () => {
        const p = monta({ password: true });
        const riga = p.get('[data-riga="password"]');
        const pulsanti = riga.get('[data-testid="pulsanti-della-password"]');
        expect(pulsanti.element.parentElement!.className).toContain('sm:justify-between');
        expect(pulsanti.element.parentElement!.lastElementChild).toBe(pulsanti.element);
        expect(pulsanti.findAll('button').map((b) => b.attributes('data-azione'))).toEqual(['imposta-password', 'rimuovi-password']);
        await pulsanti.get('[data-azione="imposta-password"]').trigger('click');
        expect(riga.find('#password-backup').exists()).toBe(false);
        expect(p.find('#password-backup').exists()).toBe(true);
    });

    test('la finestra della password: titolo, avviso arancio, la frase in fondo; «Annulla» chiude e svuota', async () => {
        const p = monta();
        await p.get('[data-azione="imposta-password"]').trigger('click');
        const finestra = () => p.get('[data-testid="finestra-della-password"]');
        expect(testo(finestra())).toContain('Imposta la password dei backup');
        expect(testo(finestra())).toContain('Vale per i backup protetti che crei da adesso.');
        expect(testo(finestra())).not.toContain('quelli già fatti');
        expect(finestra().get('[data-testid="avviso-password"]').classes()).toContain('bg-amber-50');
        await finestra().get('#password-backup').setValue('una-password');
        await finestra().get('[data-azione="annulla-password"]').trigger('click');
        expect(p.find('[data-testid="finestra-della-password"]').exists()).toBe(false);
        await p.get('[data-azione="imposta-password"]').trigger('click');
        expect((finestra().get('#password-backup').element as HTMLInputElement).value).toBe('');
        expect(invii).toEqual([]);
        // La X e Esc: la finestra chiede di chiudersi, e si chiude.
        p.findAllComponents({ name: 'Dialog' }).find((d) => d.props('open') === true)!.vm.$emit('update:open', false);
        await flushPromises();
        expect(p.find('[data-testid="finestra-della-password"]').exists()).toBe(false);
        p.unmount();

        const q = monta({ password: true });
        await q.get('[data-azione="imposta-password"]').trigger('click');
        const altra = testo(q.get('[data-testid="finestra-della-password"]'));
        expect(altra).toContain('Cambia la password dei backup');
        expect(altra).toContain('quelli già fatti si aprono con la password di quando sono nati');
    });

    test('«Salva la password» controlla prima di mandare, poi manda la password con il numero già salvato', async () => {
        const p = monta();
        await premi(p.get('[data-riga="da-conservare"] button[aria-label="Uno in più"]').element);
        await p.get('[data-azione="imposta-password"]').trigger('click');
        const finestra = () => p.get('[data-testid="finestra-della-password"]');
        await finestra().get('#password-backup').setValue('corta');
        await finestra().get('#password-backup-conferma').setValue('corta');
        await finestra().get('form').trigger('submit');
        expect(invii).toEqual([]);
        expect(testo(finestra())).toContain('impostazioni.label.backup_password_error_min');
        await finestra().get('#password-backup').setValue('una-password-lunga');
        await finestra().get('#password-backup-conferma').setValue('un-altra-password');
        await finestra().get('form').trigger('submit');
        expect(invii).toEqual([]);
        expect(testo(finestra())).toContain('impostazioni.label.backup_password_error_mismatch');
        await finestra().get('#password-backup-conferma').setValue('una-password-lunga');
        await finestra().get('form').trigger('submit');
        // Il numero cambiato e non salvato (3) resta in attesa del suo «Salva impostazioni»: con la password va il 2 di prima.
        expect(invii).toEqual([{ url: '/impostazioni.backups.settings', dati: { retention_keep_last: 2, password: 'una-password-lunga', password_confirmation: 'una-password-lunga' } }]);
    });

    test('lo stato della password è un\'etichetta squadrata, non una pillola', () => {
        const p = monta();
        expect(p.get('[data-testid="stato-della-password"]').classes()).toContain('rounded-md');
    });
});

describe('le regole della pagina', () => {
    test('niente carattere a spaziatura fissa, testo sotto i 12 px, maiuscole forzate, pillole; l\'interruttore della finestra di ripristino è piccolo', () => {
        expect(sorgente).not.toMatch(/font-mono|<pre\b/);
        expect(sorgente).not.toMatch(/text-\[(?:[0-9]|1[01])px\]/);
        expect(sorgente).not.toMatch(/\buppercase\b/);
        expect(sorgente).not.toMatch(/rounded-full[^"]*(?:px-|text-xs)/);
        expect(sorgente).toMatch(/<Switch v-model="restoreSafetyBackup" :aria-label="[^"]+" size="sm"/);
    });

    test('il nome: «Backup e ripristino» nel file di lingua, nella pagina dell\'aggiornamento e nelle guide di Synology', () => {
        expect(leggi('lang/it/impostazioni.php')).toContain('\'backups_settings_title\' => \'Backup e ripristino\',');
        expect(leggi('resources/js/pages/system/upgrade/Confirm.vue')).toContain('dalla pagina «Backup e ripristino»');
        for (const lingua of ['it', 'en', 'es', 'pt']) {
            const guida = leggi(`docs/synology_nas_install.${lingua}.md`);
            expect(guida, lingua).not.toContain('Gestione backups');
            expect(guida, lingua).toContain('**Impostazioni → Backup e ripristino**');
        }
    });
});
