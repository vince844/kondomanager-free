// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Automazione cloud»: in testa tre card di stato (pianificatore, lavori in attesa, email ferme) con la misura unica del server
 * (`StatoDelPianificatore::perLaPagina()`), come le impostazioni generali; nessuna card che descrive, le spiegazioni sono nella guida che si apre di lato.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    useForm: (dati: Record<string, unknown>) => ({ ...dati, post: () => {} }),
    router: { reload: () => {} },
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave }));
(globalThis as Record<string, unknown>).route = (n: string) => `/${n}`;

const Pagina = (await import('./impostazioniCron.vue')).default;

const stato = (s: Record<string, unknown>) => ({
    vivo: false, fermo: true, battito: null, ultimo_battito: null, sorgente: null, arretrato: false, lavori_in_attesa: 0, lavoro_piu_vecchio: null,
    email_ferme: 0, email_ferme_dal: null, pianificatore_interno: false, minuti_per_vivo: 10, minuti_per_arretrato: 15, ...s,
});

const Intestazione = {
    props: { guides: Array, hasTextGuide: Boolean, textGuideTitle: String },
    emits: ['open-text-guide'],
    template: '<div data-testid="intestazione" :data-card="guides?.length"><button v-if="hasTextGuide" data-testid="apri-guida" @click="$emit(\'open-text-guide\')">{{ textGuideTitle }}</button></div>',
};

function monta(s: Record<string, unknown> = {}) {
    return mount(Pagina, {
        props: { enabled: false, webhookUrl: null, allowedIps: [], lastHeartbeat: null, lastHeartbeatSource: null, stato: stato(s) } as never,
        global: {
            stubs: {
                AppLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: Intestazione, ConfirmDialog: true, Switch: true,
                CronSetupGuide: { props: ['open'], template: '<div data-testid="guida" :data-open="String(open)" />' },
            },
        },
    });
}

const card = (w: ReturnType<typeof monta>, nome: string) => w.find(`[data-testid="stato-del-pianificatore"] [data-card="${nome}"]`);
const testo = (w: ReturnType<typeof monta>, nome: string) => card(w, nome).text().replace(/\s+/g, ' ');
const numero = (w: ReturnType<typeof monta>, nome: string) => card(w, nome).find('[data-valore]');

const oraE = (iso: string) => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date(iso));
};

afterEach(() => vi.useRealTimers());

describe('la testa della pagina', () => {
    test('tre card di stato, nessuna card che descrive, «Guida» apre il cassetto', async () => {
        const w = monta();
        expect(w.findAll('[data-testid="stato-del-pianificatore"] [data-card]').map((c) => c.attributes('data-card'))).toEqual(['pianificatore', 'lavori', 'email']);
        expect(w.find('[data-testid="intestazione"]').attributes('data-card')).toBe('0');
        expect(w.find('[data-testid="apri-guida"]').text()).toBe('Guida');
        expect(w.find('[data-testid="guida"]').attributes('data-open')).toBe('false');
        await w.find('[data-testid="apri-guida"]').trigger('click');
        expect(w.find('[data-testid="guida"]').attributes('data-open')).toBe('true');
        w.unmount();
    });
});

describe('la card del pianificatore', () => {
    test.each([
        ['system', 'con il cron del server'],
        ['webhook', 'con cron-job.org'],
        ['richiesta', 'con il pianificatore interno'],
    ])('gira (%s): «Attivo», l\'ultimo giro e %s', (sorgente, conChe) => {
        oraE('2026-12-02T09:30:00Z');
        const w = monta({ vivo: true, fermo: false, battito: '2026-12-02T09:29:20Z', sorgente });
        expect(numero(w, 'pianificatore').text()).toBe('Attivo');
        expect(testo(w, 'pianificatore')).toContain(`ultimo giro 40 secondi fa, ${conChe}`);
        w.unmount();
    });

    test('un battito di 5 minuti fa è ancora vivo: decide il server', () => {
        oraE('2026-12-02T09:30:00Z');
        const w = monta({ vivo: true, fermo: false, battito: '2026-12-02T09:25:00Z', sorgente: 'system' });
        expect(numero(w, 'pianificatore').text()).toBe('Attivo');
        w.unmount();
    });

    test('fermo, con l\'ultimo giro di tre giorni fa; mai girato', () => {
        oraE('2026-12-02T09:30:00Z');
        const prima = monta({ ultimo_battito: '2026-11-29T09:30:00Z' });
        expect(numero(prima, 'pianificatore').text()).toBe('Fermo');
        expect(testo(prima, 'pianificatore')).toContain('ultimo giro 3 giorni fa');
        prima.unmount();

        const mai = monta();
        expect(numero(mai, 'pianificatore').text()).toBe('Fermo');
        expect(testo(mai, 'pianificatore')).toContain('non ha mai girato');
        mai.unmount();
    });

    test('con il pianificatore interno acceso e nessun giro recente non è fermo', () => {
        const w = monta({ fermo: false, pianificatore_interno: true });
        expect(numero(w, 'pianificatore').text()).toBe('Attivo');
        expect(testo(w, 'pianificatore')).toContain('parte alla prossima pagina che apri (pianificatore interno)');
        w.unmount();
    });
});

describe('la card dei lavori in attesa', () => {
    test('zero in grigio, anche a pianificatore fermo', () => {
        const w = monta();
        expect(numero(w, 'lavori').text()).toBe('0');
        expect(numero(w, 'lavori').classes()).toContain('text-slate-400');
        expect(testo(w, 'lavori')).toContain('niente è rimasto indietro');
        w.unmount();
    });

    test('a pianificatore fermo non «partono»: aspettano il pianificatore', () => {
        const tre = monta({ lavori_in_attesa: 3 });
        expect(numero(tre, 'lavori').text()).toBe('3');
        expect(numero(tre, 'lavori').classes()).not.toContain('text-slate-400');
        expect(testo(tre, 'lavori')).toContain('aspettano il pianificatore, che non gira');
        expect(testo(tre, 'lavori')).not.toContain('partono');
        tre.unmount();

        const uno = monta({ lavori_in_attesa: 1 });
        expect(testo(uno, 'lavori')).toContain('aspetta il pianificatore, che non gira');
        uno.unmount();
    });

    test('a pianificatore attivo: partono fra poco, o da tempo non partono (con il più vecchio)', () => {
        oraE('2026-12-02T09:30:00Z');
        const poco = monta({ vivo: true, fermo: false, battito: '2026-12-02T09:29:20Z', lavori_in_attesa: 2 });
        expect(testo(poco, 'lavori')).toContain('partono fra poco');
        poco.unmount();

        const indietro = monta({ vivo: true, fermo: false, battito: '2026-12-02T09:29:20Z', lavori_in_attesa: 2, arretrato: true, lavoro_piu_vecchio: '2026-11-30T12:00:00Z' });
        expect(testo(indietro, 'lavori')).toContain('aspettano da tempo: non partono; il più vecchio dal 30/11');
        indietro.unmount();
    });
});

describe('la card delle email ferme', () => {
    test('zero in grigio', () => {
        const w = monta();
        expect(numero(w, 'email').text()).toBe('0');
        expect(numero(w, 'email').classes()).toContain('text-slate-400');
        expect(testo(w, 'email')).toContain('nessuna email ferma');
        w.unmount();
    });

    test('quattro, da decidere nell\'Action inbox', () => {
        // Senza l'orologio fermo il 30/11 la pagina scrive «da oggi» e la prova diventa rossa per la data.
        oraE('2026-12-02T09:30:00Z');
        const w = monta({ email_ferme: 4, email_ferme_dal: '2026-11-30T12:00:00Z' });
        expect(numero(w, 'email').text()).toBe('4');
        expect(testo(w, 'email')).toContain('da decidere nell\'Action inbox, dal 30/11');
        w.unmount();
    });
});

test('nella pagina nessuna pillola e nessun testo sotto i 12 px', () => {
    const sorgente = readFileSync(resolve(__dirname, 'impostazioniCron.vue'), 'utf8');
    expect(sorgente).not.toContain('rounded-full');
    expect(sorgente).not.toMatch(/text-\[(?:[0-9]|1[01])px\]/);
});

test('il sottotitolo e le card tolte, nelle quattro lingue', () => {
    for (const lingua of ['it', 'en', 'pt', 'es']) {
        const file = readFileSync(resolve(process.cwd(), `lang/${lingua}/impostazioni.php`), 'utf8');
        const sottotitoli = [...file.matchAll(/'cron_settings_description' => '((?:[^'\\]|\\.)*)'/g)].map((m) => m[1]);
        // Il primo è il sottotitolo della pagina (`header`), l'altro la riga dell'elenco delle impostazioni.
        expect(sottotitoli[0], lingua).not.toMatch(/cron jobs?\b|webhook|scheduler|daemon|background/i);
        expect(sottotitoli[0], lingua).toContain('cron-job.org');
        expect(file, lingua).not.toMatch(/'cron_guide_[23]_/);
    }
});
