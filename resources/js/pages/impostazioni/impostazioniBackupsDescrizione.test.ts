// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La pagina dei backup: la descrizione (Coda 836), le azioni della riga con la scritta (Coda 760), la finestra del
 * ripristino che parla dell'archivio scelto, la stima dello spazio senza il segno che sembrava un meno (Coda 412), e
 * «Riprendi» e «Sblocca» che dicono perché non sono riusciti (Coda 400).
 */

import { describe, expect, test, vi } from 'vitest';
import { reactive } from 'vue';
import { flushPromises, shallowMount } from '@vue/test-utils';

const post = vi.fn();
const get = vi.fn();
const patch = vi.fn();

vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<div />' },
    Link: { template: '<a><slot /></a>' },
    router: { visit: vi.fn(), delete: vi.fn(), post: vi.fn(), reload: vi.fn() },
    usePage: () => ({ props: { flash: {} } }),
    useForm: (dati: Record<string, unknown>) =>
        reactive({ ...dati, errors: {}, processing: false, post: vi.fn(), patch, reset: vi.fn(), clearErrors: vi.fn(), data: () => ({ ...dati }) }),
}));

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, quanti: number) => `${chiave} ${quanti}`,
}));
vi.mock('axios', () => ({ default: { post, get } }));

const rotta = (nome: string, parametro?: string) => (parametro ? `/${nome}/${parametro}` : `/${nome}`);
(globalThis as Record<string, unknown>).route = rotta;

const PaginaBackup = (await import('./impostazioniBackups.vue')).default;

const riga = (altro: Record<string, unknown> = {}) => ({
    uuid: 'b-1', filename: 'uno.zip', status: 'completed', type: 'full', encrypted: false, description: null, progress: null, size: 2048,
    checksum: null, error: null, created_at: '2025-12-28T17:04:00+00:00', completed_at: null, created_by: 'Sandro', ...altro,
});

function monta(righe: Record<string, unknown>[] = [riga()], inCorso: Record<string, unknown> | null = null) {
    post.mockReset();
    patch.mockReset();
    // Il passo del backup in corso non risponde mai: la pagina resta com'è.
    post.mockImplementation(() => new Promise(() => {}));
    const pagina = shallowMount(PaginaBackup, {
        props: {
            backups: { data: righe },
            runningBackup: inCorso,
            preflight: {
                encryption_supported: true, ok: true, ok_db_only: true, estimated_bytes: 99_195_904, free_bytes: null,
                checks: [{ key: 'disk_space', ok: true, detail: {} }],
            },
            retention_keep_last: 5,
            backup_has_password: false,
        },
        global: { renderStubDefaultSlot: true, mocks: { route: rotta } },
    });

    return { pagina, stato: (pagina.vm as unknown as { $: { setupState: Record<string, any> } }).$.setupState };
}

describe('impostazioniBackups — la descrizione', () => {
    test('«Crea backup» manda la descrizione e svuota il campo', async () => {
        const { stato } = monta();
        post.mockReset();
        post.mockResolvedValueOnce({ data: { backup: riga({ status: 'completed' }) } });
        stato.descrizione = 'Prima della chiusura del 2025';

        await stato.createBackup();
        await flushPromises();

        expect(post).toHaveBeenCalledWith('/impostazioni.backups.store', { type: 'full', protect: false, description: 'Prima della chiusura del 2025' });
        expect(stato.descrizione).toBe('');
    });

    test('il rifiuto del server sta sotto il campo, e il testo scritto resta', async () => {
        const { pagina, stato } = monta();
        post.mockReset();
        post.mockRejectedValueOnce({ response: { status: 422, data: { errors: { description: ['La descrizione può avere al massimo 200 caratteri.'] } } } });
        stato.descrizione = 'troppo lunga';

        await stato.createBackup();
        await flushPromises();

        expect(pagina.find('[data-testid="errore-della-descrizione"]').text()).toBe('La descrizione può avere al massimo 200 caratteri.');
        expect(stato.descrizione).toBe('troppo lunga');
    });

    test('nell\'elenco la descrizione è la prima riga, in grassetto; senza, la prima riga è la data', () => {
        const { pagina } = monta([riga({ description: 'Prima della chiusura del 2025' }), riga({ uuid: 'b-2' })]);
        const titoli = pagina.findAll('[data-testid="titolo-del-backup"]');

        expect(titoli[0].text()).toBe('Prima della chiusura del 2025');
        expect(titoli[0].classes()).toContain('font-semibold');
        expect(titoli[1].text()).toContain('28/12/2025');
    });

    test('«Cambia la descrizione» apre con il testo di adesso e manda la modifica alla rotta del backup', () => {
        const { stato } = monta([riga({ description: 'prima della chiusura' })]);

        stato.askDescrizione(riga({ description: 'prima della chiusura' }));
        expect(stato.descrizioneForm.description).toBe('prima della chiusura');
        stato.descrizioneForm.description = 'Prima della chiusura del 2025';
        stato.salvaDescrizione();

        expect(patch).toHaveBeenCalledWith('/impostazioni.backups.update/b-1', expect.objectContaining({ preserveScroll: true, only: ['backups', 'flash'] }));
    });
});

describe('impostazioniBackups — le azioni della riga hanno la scritta', () => {
    test('un backup completato ha «Ripristina», «Scarica» e «Altro» con «Cambia la descrizione» ed «Elimina»; ogni azione ha anche la sua etichetta', () => {
        const { pagina } = monta();
        const azioni = pagina.find('[data-testid="azioni-del-backup"]');
        const testo = azioni.text();

        for (const chiave of ['restore_backup', 'download', 'more', 'edit_description', 'delete']) {
            expect(testo).toContain(`impostazioni.actions.${chiave}`);
        }
        for (const azione of azioni.findAll('button, a')) {
            expect(azione.text()).not.toBe('');
            expect(azione.attributes('aria-label')).toBeTruthy();
        }
    });

    test('un backup fallito ha solo «Altro»', () => {
        const { pagina } = monta([riga({ status: 'failed', error: 'Spazio finito' })]);
        const testo = pagina.find('[data-testid="azioni-del-backup"]').text();

        expect(testo).toContain('impostazioni.actions.more');
        expect(testo).not.toContain('impostazioni.actions.restore_backup');
        expect(testo).not.toContain('impostazioni.actions.download');
    });

    test('con un backup in corso la sua riga ha «Annulla» scritto, «Ripristina» è spento e la pagina dice perché', () => {
        const inCorso = riga({ uuid: 'b-9', status: 'dumping_database', progress: { percent: 10, phase: 'dumping_database', detail: null } });
        const { pagina } = monta([riga()], inCorso);

        expect(pagina.find('[data-testid="annulla-dalla-riga"]').text()).toBe('impostazioni.actions.cancel_backup');
        expect(pagina.find('[data-testid="ripristina"]').attributes('disabled')).toBeDefined();
        expect(pagina.find('[data-testid="backup-in-corso"]').text()).toBe('impostazioni.restore_engine.backup_running');
    });

    test('senza backup in corso «Ripristina» è acceso e non c\'è l\'avviso', () => {
        const { pagina } = monta();

        expect(pagina.find('[data-testid="ripristina"]').attributes('disabled')).toBeUndefined();
        expect(pagina.find('[data-testid="backup-in-corso"]').exists()).toBe(false);
    });
});

describe('impostazioniBackups — la finestra del ripristino parla dell\'archivio scelto', () => {
    test('un archivio completo: la copia di sicurezza è completa, il ripristino sostituisce dati e documenti, la descrizione si legge', async () => {
        const { pagina, stato } = monta();
        stato.askRestore(riga({ description: 'Prima della chiusura' }));
        await flushPromises();

        expect(pagina.find('[data-testid="ripristina-descrizione"]').text()).toBe('Prima della chiusura');
        expect(pagina.find('[data-testid="ripristina-avviso"]').text()).toBe('impostazioni.label.restore_warning');
        expect(pagina.text()).toContain('impostazioni.label.restore_safety_backup_hint_full');
    });

    test('un archivio del solo database: i documenti restano, e la copia di sicurezza è del solo database', async () => {
        const { pagina, stato } = monta();
        stato.askRestore(riga({ type: 'db_only' }));
        await flushPromises();

        expect(pagina.find('[data-testid="ripristina-avviso"]').text()).toBe('impostazioni.label.restore_warning_db_only');
        expect(pagina.find('[data-testid="ripristina-sicurezza"]').text()).toBe('impostazioni.label.restore_safety_backup_hint');
        expect(pagina.find('[data-testid="ripristina-descrizione"]').exists()).toBe(false);
    });
});

describe('impostazioniBackups — la stima dello spazio', () => {
    test('«circa 94,6 MB», con la virgola, senza la tilde che sembrava un meno', () => {
        const { pagina } = monta();

        expect(pagina.text()).toContain('impostazioni.label.backup_estimated_about {"size":"94,6 MB"}');
        expect(pagina.text()).not.toContain('~');
    });
});

describe('impostazioniBackups — «Riprendi» e «Sblocca» che non riescono lo dicono', () => {
    async function fermo() {
        const montata = monta();
        montata.stato.restoreRunning = true;
        montata.stato.restorePhase = 'failed';
        await flushPromises();

        return montata;
    }

    const errore = (pagina: Awaited<ReturnType<typeof fermo>>['pagina']) => pagina.find('[data-testid="errore-del-recupero"]');

    test('i pulsanti del ripristino fermo sono piccoli, alti 30 pixel: «Riprendi» nero, «Sblocca» chiaro con la scritta rossa (decisione 1050 (6))', async () => {
        const { pagina } = await fermo();
        const pulsante = (chiave: string) => pagina.findAll('button').find((b) => b.text().includes(chiave))!;
        const riprendi = pulsante('impostazioni.restore_recovery.resume');
        const sblocca = pulsante('impostazioni.restore_recovery.unlock');
        for (const b of [riprendi, sblocca, pulsante('impostazioni.restore_recovery.copy_log')]) {
            expect(b.classes()).toContain('h-[30px]');
            expect(b.attributes('class')).not.toMatch(/(^|\s)h-(9|10)(\s|$)/);
        }
        expect(riprendi.classes()).toEqual(expect.arrayContaining(['bg-neutral-950', 'text-white']));
        expect(sblocca.classes()).toEqual(expect.arrayContaining(['bg-card', 'text-red-700']));
    });

    test('«Sblocca» senza risposta', async () => {
        const { pagina, stato } = await fermo();
        post.mockReset();
        post.mockRejectedValueOnce({ message: 'Network Error' });

        await stato.abortRestore();
        await flushPromises();

        expect(errore(pagina).text()).toBe('impostazioni.restore_recovery.no_response');
    });

    test('«Sblocca» rifiutato dal server dice la frase del server', async () => {
        const { pagina, stato } = await fermo();
        post.mockReset();
        post.mockRejectedValueOnce({ response: { status: 403, data: { message: 'Token di ripristino mancante, errato o scaduto.' } } });

        await stato.abortRestore();
        await flushPromises();

        expect(errore(pagina).text()).toBe('Token di ripristino mancante, errato o scaduto.');
    });

    test('«Riprendi» senza risposta o con un errore del server', async () => {
        const { pagina, stato } = await fermo();
        post.mockReset();
        post.mockRejectedValueOnce({ response: { status: 500, data: { message: 'Server Error' } } });

        await stato.resumeRestore();
        await flushPromises();

        expect(errore(pagina).text()).toBe('impostazioni.restore_recovery.no_response');
    });

    test('riprovando e riuscendo, la frase se ne va', async () => {
        const { pagina, stato } = await fermo();
        post.mockReset();
        post.mockRejectedValueOnce({ message: 'Network Error' });
        await stato.resumeRestore();
        await flushPromises();
        post.mockResolvedValueOnce({ data: { restore: { uuid: 'r-1', phase: 'failed', failed_phase: 'extracting', error: 'x' } } });

        await stato.resumeRestore();
        await flushPromises();

        expect(errore(pagina).exists()).toBe(false);
    });
});
