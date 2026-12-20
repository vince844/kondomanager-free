// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 343 — la pagina dell'esito del ripristino senza il dettaglio.
 *
 * La pagina si apre senza accesso. A chi non vede il dettaglio (un ospite, o chi non gestisce i backup)
 * il server manda solo la fase, se è stato annullato e che cosa riconfigurare: la pagina mostra l'esito e
 * le voci da riconfigurare, non il log tecnico (che sarebbe fatto di trattini), e dice che i dettagli si
 * vedono qui dopo l'accesso. Con il dettaglio tutto resta com'era.
 */

import { describe, expect, test, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', () => ({ Head: { template: '<div />' } }));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, quante: number, valori?: Record<string, unknown>) => `${chiave} #${quante} ${JSON.stringify(valori ?? {})}`,
}));

const PaginaEsito = (await import('./RestoreResult.vue')).default;

describe('RestoreResult', () => {
    test('Coda 343 — senza il dettaglio un ripristino completato mostra che cosa riconfigurare, e dove sono i dettagli', () => {
        const pagina = shallowMount(PaginaEsito, {
            props: {
                restore: {
                    phase: 'completed',
                    outcome: { cleanup: { two_factor_reset_users: 3, smtp_password_cleared: true }, app_key_adopted: true },
                    aborted: false,
                },
                dettaglio: false,
            },
        });
        const testo = pagina.text();

        expect(testo).toContain('impostazioni.restore_result.title_completed');
        expect(testo).toContain('impostazioni.restore_result.subtitle_completed');
        expect(testo).not.toContain('subtitle_completed_versioned');
        expect(testo).toContain('impostazioni.restore_result.reconfigure_2fa {"count":3}');
        expect(testo).toContain('impostazioni.restore_result.reconfigure_smtp');
        expect(testo).toContain('impostazioni.restore_result.reconfigure_backup_password');
        expect(pagina.find('[data-testid="dettagli-dopo-accesso"]').exists()).toBe(true);
    });

    test('Coda 343 — senza il dettaglio un ripristino fallito non mostra il log tecnico', () => {
        const pagina = shallowMount(PaginaEsito, {
            props: { restore: { phase: 'failed', outcome: {}, aborted: false }, dettaglio: false },
        });

        expect(pagina.text()).toContain('impostazioni.restore_result.title_failed');
        expect(pagina.find('[data-testid="dettagli-tecnici"]').exists()).toBe(false);
        expect(pagina.find('[data-testid="copia-il-log"]').exists()).toBe(false);
        expect(pagina.find('[data-testid="dettagli-dopo-accesso"]').exists()).toBe(true);
    });

    test('Coda 343 — con il dettaglio i dettagli tecnici ci sono, con versione ed errore (nella grafica nuova una tabellina, decisione 1050)', () => {
        const pagina = shallowMount(PaginaEsito, {
            props: {
                restore: {
                    phase: 'failed',
                    outcome: {},
                    aborted: false,
                    uuid: 'r1',
                    manifest: { app: { version: '1.10.0' } },
                    error: 'Errore di prova',
                    failed_phase: 'finalizing',
                    failed_at: null,
                    app_version: '1.11.0',
                },
                dettaglio: true,
            },
        });
        const dato = (nome: string) => pagina.find(`[data-dato="${nome}"]`).text();

        expect(dato('Identificativo')).toBe('r1');
        expect(dato('Versione')).toBe('1.11.0');
        expect(dato('Errore')).toBe('Errore di prova');
        expect(pagina.find('[data-testid="dettagli-dopo-accesso"]').exists()).toBe(false);
    });

    test('1.12.0-beta.13 (risposta 7) — con il dettaglio, quante righe del registro delle modifiche sono state rimesse, e gli oscuramenti', () => {
        const pagina = shallowMount(PaginaEsito, {
            props: { restore: { phase: 'completed', outcome: { registro_modifiche: { righe_rimesse: 1250, oscuramenti_riapplicati: 2 } } }, dettaglio: true },
        });
        const riga = pagina.find('[data-testid="registro-modifiche"]').text();

        expect(riga).toContain('impostazioni.restore_result.registry_heading');
        expect(riga).toContain('impostazioni.restore_result.registry_kept #1250 {"righe":"1.250"}');
        expect(riga).toContain('impostazioni.restore_result.registry_obscured #2 {"righe":"2"}');
    });

    test('1.12.0-beta.13 (risposta 7) — le righe nel PDF con il suo nome, la copia senza registro, l\'errore con il file rimasto', () => {
        const monta = (esito: Record<string, unknown>) => shallowMount(PaginaEsito, {
            props: { restore: { phase: 'completed', outcome: { registro_modifiche: esito } }, dettaglio: true },
        }).find('[data-testid="registro-modifiche"]').text();

        expect(monta({ righe_nel_pdf: 812, nome_pdf: 'Registro delle modifiche prima del ripristino del 15/12/2026' }))
            .toContain('impostazioni.restore_result.registry_pdf {"righe":"812","nome":"Registro delle modifiche prima del ripristino del 15/12/2026"}');
        expect(monta({ righe_rimesse: 4812, oscuramenti_riapplicati: 0, tutte: true })).toContain('impostazioni.restore_result.registry_all_back #4812 {"righe":"4.812"}');
        expect(monta({ righe_rimesse: 0, oscuramenti_riapplicati: 0 })).toContain('impostazioni.restore_result.registry_none_after');
        expect(monta({ errore: 'disco pieno', righe_rimesse: 3, file_rimasto: '.registro-modifiche-r1.ndjson' }))
            .toContain('impostazioni.restore_result.registry_error {"errore":"disco pieno"}');
        expect(monta({ errore: 'disco pieno', righe_rimesse: 3, file_rimasto: '.registro-modifiche-r1.ndjson' }))
            .toContain('impostazioni.restore_result.registry_error_file {"file":".registro-modifiche-r1.ndjson"}');
    });

    test('1.12.0-beta.13 — senza l\'esito del registro (un ripristino di prima, o senza il dettaglio), nessuna riga', () => {
        const pagina = shallowMount(PaginaEsito, { props: { restore: { phase: 'completed', outcome: {} }, dettaglio: true } });

        expect(pagina.find('[data-testid="registro-modifiche"]').exists()).toBe(false);
    });

    test('Coda 343 — con il dettaglio un ripristino completato dice la versione del backup', () => {
        const pagina = shallowMount(PaginaEsito, {
            props: {
                restore: { phase: 'completed', outcome: {}, uuid: 'r1', manifest: { app: { version: '1.10.0' } } },
                dettaglio: true,
            },
        });

        expect(pagina.text()).toContain('impostazioni.restore_result.subtitle_completed_versioned {"version":"1.10.0"}');
        expect(pagina.find('[data-testid="dettagli-dopo-accesso"]').exists()).toBe(false);
    });
});

describe('RestoreResult — i passi saltati', () => {
    test('un ripristino completato con un passo saltato lo dice, con il rimedio, anche senza il dettaglio', () => {
        const pagina = shallowMount(PaginaEsito, {
            props: {
                restore: {
                    phase: 'completed',
                    outcome: { passi_saltati: [{ chiave: 'ruoli_e_permessi', nome: 'Ruoli e permessi', conseguenza: 'chi lavora con te può non avere i permessi nuovi' }] },
                },
                dettaglio: false,
            },
        });
        const blocco = pagina.find('[data-testid="passi-saltati"]');

        expect(blocco.exists()).toBe(true);
        expect(blocco.text()).toContain('impostazioni.restore_result_saltati.item {"nome":"Ruoli e permessi","conseguenza":"chi lavora con te può non avere i permessi nuovi"}');
        expect(blocco.text()).toContain('impostazioni.restore_result_saltati.hint');
    });

    test('senza passi saltati il riquadro non c\'è', () => {
        const pagina = shallowMount(PaginaEsito, { props: { restore: { phase: 'completed', outcome: {} }, dettaglio: true } });
        expect(pagina.find('[data-testid="passi-saltati"]').exists()).toBe(false);
    });

    test('dopo «Sblocca» la frase segue ciò che è successo: database intatto, a metà con la copia, a metà senza copia', () => {
        const casi = [
            { stato: { database_toccato: false, con_backup_di_sicurezza: true }, frase: /aborted_guidance_untouched/ },
            { stato: { database_toccato: true, con_backup_di_sicurezza: true }, frase: /aborted_guidance(?!_)/ },
            { stato: { database_toccato: true, con_backup_di_sicurezza: false }, frase: /aborted_guidance_no_copy/ },
        ];
        for (const { stato, frase } of casi) {
            const pagina = shallowMount(PaginaEsito, { props: { restore: { phase: 'failed', outcome: {}, aborted: true, ...stato }, dettaglio: false } });
            expect(pagina.text()).toMatch(frase);
            pagina.unmount();
        }
    });

    test('Coda 400 — un ripristino annullato dice che l\'applicazione è sbloccata, non che resta in modalità ripristino', () => {
        const pagina = shallowMount(PaginaEsito, { props: { restore: { phase: 'failed', outcome: {}, aborted: true, database_toccato: true, con_backup_di_sicurezza: true }, dettaglio: false } });
        const testo = pagina.text();

        expect(pagina.find('h1').text()).toBe('impostazioni.restore_result.title_aborted');
        expect(testo).toContain('impostazioni.restore_result.aborted_guidance');
        expect(testo).not.toContain('impostazioni.restore_result.failed_guidance');
        expect(testo).not.toContain('impostazioni.restore_recovery.failed_body');
    });

    test('Coda 400 — un ripristino fermo e non annullato resta com\'era', () => {
        const pagina = shallowMount(PaginaEsito, { props: { restore: { phase: 'failed', outcome: {}, aborted: false }, dettaglio: false } });
        const testo = pagina.text();

        expect(pagina.find('h1').text()).toBe('impostazioni.restore_result.title_failed');
        expect(testo).toContain('impostazioni.restore_result.failed_guidance');
        expect(testo).not.toContain('impostazioni.restore_result.aborted_guidance');
    });
});
