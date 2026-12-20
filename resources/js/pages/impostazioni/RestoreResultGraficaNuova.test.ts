// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'esito del ripristino nella grafica nuova (decisione 1050), nella veste delle pagine d'errore e d'accesso:
 * - il fondo grigio, il quadrato «Km» sopra, la card; l'icona dell'esito nel suo colore, con il titolo accanto e la frase sotto;
 * - i dettagli tecnici di un ripristino non riuscito in una tabellina aperta, senza il carattere a spaziatura fissa: la fase con il suo nome,
 *   il momento nel fuso di Roma; «Copia il log» copia lo stesso testo di prima per l'assistenza;
 * - «Vai all'accesso» piccolo come gli altri pulsanti (30 pixel), in fondo a destra; niente testo sotto i 12 pixel.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { PULSANTE_CHIARO, PULSANTE_NERO } from '@/components/impostazioni/caselle/classi';

const NOMI_DELLE_FASI: Record<string, string> = {
    'impostazioni.restore_phase.importing_database': 'Ripristino del database…',
    'impostazioni.restore_phase.finalizing': 'Finalizzazione…',
};
vi.mock('@inertiajs/vue3', () => ({ Head: { template: '<div />' } }));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => NOMI_DELLE_FASI[chiave] ?? (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, quante: number, valori?: Record<string, unknown>) => `${chiave} #${quante} ${JSON.stringify(valori ?? {})}`,
}));

const PaginaEsito = (await import('./RestoreResult.vue')).default;
const SORGENTE = readFileSync(resolve(process.cwd(), 'resources/js/pages/impostazioni/RestoreResult.vue'), 'utf8');

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; vi.useRealTimers(); });

type Restore = Record<string, unknown>;
const monta = (restore: Restore | null, dettaglio = true) => {
    w = mount(PaginaEsito, { props: { restore: restore as never, dettaglio }, global: { stubs: { NotaDiLicenza: true } } });

    return w;
};
const NON_RIUSCITO: Restore = {
    phase: 'failed', aborted: false, outcome: {}, uuid: 'r-7f3a', app_version: '1.12.0', failed_phase: 'importing_database',
    failed_at: 1796500000, error: 'SQLSTATE[42S01]: la tabella condomini esiste già',
};
const dati = () => w!.findAll('[data-testid="dettagli-tecnici"] dt').map((d) => d.text());
const dato = (nome: string) => w!.find(`[data-dato="${nome}"]`).text();

describe('la veste', () => {
    test('il fondo grigio, il quadrato «Km» che porta all\'accesso, la card con il bordo; niente più fondo nero', () => {
        monta({ phase: 'completed', outcome: {} });
        const pagina = w!.find('[data-pagina-esito]');
        expect(pagina.classes()).toEqual(expect.arrayContaining(['bg-slate-50', 'dark:bg-zinc-950', 'min-h-svh']));
        expect(w!.find('a[aria-label="KondoManager"]').attributes('href')).toBe('/login');
        expect(w!.find('[data-card-esito]').classes()).toEqual(expect.arrayContaining(['rounded-xl', 'border', 'border-border', 'bg-card']));
        expect(SORGENTE).not.toMatch(/bg-slate-950|rounded-2xl|shadow-xl/);
    });

    test.each([
        ['completed', false, 'completato', 'bg-emerald-50', 'circle-check', 'impostazioni.restore_result.title_completed'],
        ['failed', false, 'non-riuscito', 'bg-rose-50', 'circle-x', 'impostazioni.restore_result.title_failed'],
        ['failed', true, 'annullato', 'bg-amber-50', 'lock-open', 'impostazioni.restore_result.title_aborted'],
        [null, false, 'nessuno', 'bg-muted/50', 'history', 'impostazioni.restore_result.title_none'],
    ])('fase %s, annullato %s: l\'icona «%s» nel suo colore, con il titolo accanto', (fase, annullato, esito, fondo, disegno, titolo) => {
        monta(fase === null ? null : { phase: fase, aborted: annullato, outcome: {} });
        const testa = w!.find('[data-testa-esito]');
        const icona = testa.find('[data-icona-esito]');
        expect(icona.attributes('data-esito')).toBe(esito);
        // Un colore solo: il fondo dell'esito, e nessun altro fra verde, rosso e ambra.
        const classi = icona.classes();
        expect(classi).toContain(fondo);
        expect(classi.filter((c) => /^(?:bg|border|text)-(?:emerald|rose|amber)-/.test(c)).every((c) => c.includes(fondo.split('-')[1]))).toBe(true);
        // Il disegno di lucide (che scrive `lucide-circle-xicon`, senza il trattino, per la «x»).
        expect(icona.find('svg').classes().filter((c) => c.startsWith('lucide-'))).toEqual([expect.stringMatching(new RegExp(`^lucide-${disegno}-?icon$`))]);
        expect(testa.find('h1').text()).toBe(titolo);
        expect(testa.classes()).toEqual(expect.arrayContaining(['flex', 'items-center']));
        // La frase sta sotto la riga dell'icona e del titolo, non dentro.
        expect(testa.find('[data-testid="frase-esito"]').exists()).toBe(false);
        expect(w!.find('[data-testid="frase-esito"]').exists()).toBe(true);
    });

    test('la frase segue l\'esito: la versione del backup, il ripristino interrotto, quello annullato, nessun ripristino', () => {
        expect(monta({ phase: 'completed', outcome: {}, manifest: { app: { version: '1.11.0' } } }).find('[data-testid="frase-esito"]').text())
            .toBe('impostazioni.restore_result.subtitle_completed_versioned {"version":"1.11.0"}');
        w!.unmount();
        expect(monta(NON_RIUSCITO).find('[data-testid="frase-esito"]').text()).toBe('impostazioni.restore_recovery.failed_body');
        w!.unmount();
        expect(monta({ phase: 'failed', aborted: true, outcome: {}, database_toccato: false }).find('[data-testid="frase-esito"]').text())
            .toBe('impostazioni.restore_result.aborted_guidance_untouched');
        w!.unmount();
        // Nessun ripristino: niente da vedere dopo l'accesso, neanche per chi non ha il dettaglio.
        expect(monta(null, false).find('[data-testid="frase-esito"]').text()).toBe('impostazioni.restore_result.subtitle_none');
        expect(w!.find('[data-testid="dettagli-dopo-accesso"]').exists()).toBe(false);
    });

    test('«Vai all\'accesso», piccolo come gli altri pulsanti, in fondo a destra; non più «Vai al login»', () => {
        monta({ phase: 'completed', outcome: {} });
        const vai = w!.find('[data-testid="vai-all-accesso"]');
        expect(vai.attributes('href')).toBe('/login');
        expect(vai.text()).toBe('Vai all\'accesso');
        expect(vai.attributes('class')).toBe(PULSANTE_NERO);
        expect(PULSANTE_NERO).toContain('h-[30px]');
        expect(vai.element.parentElement!.className).toContain('justify-end');
        expect(SORGENTE).not.toContain('go_to_login');
    });
});

describe('i riquadri', () => {
    test('completato: «Cosa verificare» e i passi saltati in ambra, il registro delle modifiche in grigio; nessun dettaglio tecnico', () => {
        monta({ phase: 'completed', outcome: { cleanup: { smtp_password_cleared: true }, passi_saltati: [{ chiave: 'ateco', nome: 'Codici ATECO', conseguenza: 'x' }],
            registro_modifiche: { righe_rimesse: 3 } } });
        expect(w!.find('[data-testid="da-verificare"]').classes()).toContain('bg-amber-50');
        expect(w!.find('[data-testid="passi-saltati"]').classes()).toContain('bg-amber-50');
        expect(w!.find('[data-testid="registro-modifiche"]').classes()).toContain('bg-muted/40');
        expect(w!.find('[data-testid="dettagli-tecnici"]').exists()).toBe(false);
        expect(w!.find('[data-testid="dove-si-riprende"]').exists()).toBe(false);
    });

    test('non riuscito: dove si riprende; annullato no, perché l\'applicazione è già sbloccata', () => {
        monta(NON_RIUSCITO);
        expect(w!.find('[data-testid="dove-si-riprende"]').text()).toBe('impostazioni.restore_result.failed_guidance');
        w!.unmount();
        monta({ ...NON_RIUSCITO, aborted: true });
        expect(w!.find('[data-testid="dove-si-riprende"]').exists()).toBe(false);
    });
});

describe('i dettagli tecnici', () => {
    test('una tabellina aperta: identificativo, versione, la fase con il suo nome, il momento nel fuso di Roma, l\'errore', () => {
        monta(NON_RIUSCITO);
        expect(dati()).toEqual(['Identificativo', 'Versione', 'Fermo nella fase', 'Quando', 'Errore']);
        expect(dato('Identificativo')).toBe('r-7f3a');
        expect(dato('Versione')).toBe('1.12.0');
        expect(dato('Fermo nella fase')).toBe('Ripristino del database');
        // 1796500000 è il 05/12/2026 alle 19:46 di Greenwich: a Roma, in inverno, le 20:46.
        expect(dato('Quando')).toBe('05/12/2026 alle 20:46');
        expect(dato('Errore')).toBe('SQLSTATE[42S01]: la tabella condomini esiste già');
        expect(w!.find('details').exists()).toBe(false);
    });

    test('d\'estate l\'ora di Roma è avanti di due; una fase senza nome resta com\'è; i dati che mancano non hanno la riga', () => {
        monta({ phase: 'failed', aborted: false, outcome: {}, failed_phase: 'una_fase_nuova', failed_at: 1783670700, uuid: 'r2' });
        expect(dati()).toEqual(['Identificativo', 'Fermo nella fase', 'Quando']);
        expect(dato('Fermo nella fase')).toBe('una_fase_nuova');
        expect(dato('Quando')).toBe('10/07/2026 alle 10:05');
    });

    test('anche dopo «Sblocca», a chi vede il dettaglio; senza il dettaglio no', () => {
        monta({ ...NON_RIUSCITO, aborted: true });
        expect(w!.find('[data-testid="dettagli-tecnici"]').exists()).toBe(true);
        w!.unmount();
        monta(NON_RIUSCITO, false);
        expect(w!.find('[data-testid="dettagli-tecnici"]').exists()).toBe(false);
        expect(w!.find('[data-testid="dettagli-dopo-accesso"]').exists()).toBe(true);
    });

    test('«Copia il log» copia il testo di sempre per l\'assistenza, e per due secondi dice «Copiato»', async () => {
        vi.useFakeTimers();
        const scrivi = vi.fn().mockResolvedValue(undefined);
        Object.defineProperty(navigator, 'clipboard', { value: { writeText: scrivi }, configurable: true });
        monta(NON_RIUSCITO);
        const copia = w!.find('[data-testid="copia-il-log"]');
        expect(copia.attributes('class')).toBe(PULSANTE_CHIARO);
        expect(copia.text()).toBe('Copia il log');
        await copia.trigger('click');
        await flushPromises();
        expect(scrivi).toHaveBeenCalledWith([
            'KondoManager restore log', 'uuid: r-7f3a', 'version: 1.12.0', 'failed_phase: importing_database', 'failed_at: 2026-12-05 19:46:40',
            'error: SQLSTATE[42S01]: la tabella condomini esiste già',
        ].join('\n'));
        expect(copia.text()).toBe('Copiato');
        vi.advanceTimersByTime(2000);
        await flushPromises();
        expect(copia.text()).toBe('Copia il log');
    });
});

describe('lo standard delle pagine', () => {
    test('niente carattere a spaziatura fissa, niente testo sotto i 12 pixel, niente maiuscole; i pulsanti sono quelli da 30 pixel', () => {
        const visibile = SORGENTE.replace(/<!--[\s\S]*?-->/g, '').replace(/<script[\s\S]*?<\/script>/, '');
        expect(visibile).not.toMatch(/font-mono|<pre\b|<code\b/);
        expect(visibile).not.toMatch(/text-\[(?:[0-9]|1[01])px\]/);
        expect(visibile).not.toMatch(/\buppercase\b/);
        const pulsanti = [...visibile.matchAll(/<(?:button|a)\b[^>]*>/g)].map((m) => m[0]).filter((t) => !t.includes('aria-label="KondoManager"'));
        expect(pulsanti.length).toBe(2);
        expect(pulsanti.every((t) => /:class="PULSANTE_(?:NERO|CHIARO)"/.test(t))).toBe(true);
    });
});
