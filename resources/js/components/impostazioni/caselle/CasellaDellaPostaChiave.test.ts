// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 760 (1) — la password salvata che non si legge più (la chiave dell'installazione è cambiata): la card della posta lo dice sotto il campo, il
 * pulsante della riga porta a riscriverla, e la guida a cassetto ha la sua voce.
 *
 * Che cosa non copre: il server (`tests/Feature/Auth/ChiaveCambiataTest.php`); l'aspetto a video.
 */
import { readFileSync } from 'node:fs';
import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { reload: vi.fn() },
}));
vi.mock('axios', () => ({ default: { post: vi.fn() } }));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const Casella = (await import('./CasellaDellaPosta.vue')).default;

const FRASE = 'La password salvata non si legge più: la chiave di questa installazione è cambiata. Scrivila di nuovo e salva.';

const casella = (piu: Record<string, unknown> = {}) => ({
    stato: 'da_provare', parola: 'Da provare', riga: 'studio@esempio.it · smtp.esempio.it, porta 587, TLS',
    adesso: 'Adesso: la password salvata non si legge più.', card: { valore: 'Da provare', sotto: '' }, ultima_prova: null, sola_lettura: false, ...piu,
});
const monta = (props: Record<string, unknown> = {}, stato: Record<string, unknown> = {}) => mount(Casella, {
    props: {
        settings: { mail_enabled: true, mail_driver: 'smtp', mail_host: 'smtp.esempio.it', mail_port: 587, mail_from_address: 'studio@esempio.it' },
        casella: casella(stato), destinatarioDiSerie: 'admin@esempio.it', ...props,
    },
});

describe('Coda 760 (1) — la password illeggibile nella card della posta', () => {
    test('l\'avviso in testa alla scheda, il badge «Da riscrivere», e niente «Non si rilegge mai»', () => {
        const w = monta({ passwordSet: false, passwordIlleggibile: true });
        expect(w.get('[data-testid="password-illeggibile"]').text()).toBe(FRASE);
        expect(w.get('[data-testid="stato-password-posta"]').text()).toContain('Da riscrivere');
        expect(w.text()).not.toContain('Non si rilegge mai');
        expect(w.get('#posta-password').attributes('placeholder')).toBe('Scrivi la password della casella');
        expect(w.get('[data-testid="riscrivi-password-posta"]').text()).toBe('Riscrivi la password');
    });

    test('spenta: nessun avviso finché la casella è spenta', () => {
        const w = monta({ passwordSet: false, passwordIlleggibile: true, settings: { mail_enabled: false, mail_driver: 'smtp' } }, { stato: 'spenta', parola: 'Spenta' });
        expect(w.find('[data-testid="password-illeggibile"]').exists()).toBe(false);
        expect(w.find('[data-testid="riscrivi-password-posta"]').exists()).toBe(false);
        // Spenta, in fondo resta solo «Salva»: la prova si fa da accesa.
        expect(w.find('[data-testid="prova-posta"]').exists()).toBe(false);
        expect(w.find('[data-testid="salva-posta"]').exists()).toBe(true);
    });

    test('controprova: con la password che si legge niente avviso', () => {
        const w = monta({ passwordSet: true, passwordIlleggibile: false });
        expect(w.find('[data-testid="password-illeggibile"]').exists()).toBe(false);
        expect(w.get('[data-testid="stato-password-posta"]').text()).toContain('Impostata');
    });
});

describe('Coda 760 (1) — la guida a cassetto e la pagina', () => {
    test('la guida ha la voce della password che non si legge più: che cosa vuol dire e che cosa fare', () => {
        const sorgente = readFileSync('resources/js/components/guides/MailSetupGuide.vue', 'utf8');
        const voce = sorgente.slice(sorgente.indexOf('data-testid="guida-password-illeggibile"'));
        expect(sorgente).toContain('data-testid="guida-password-illeggibile"');
        expect(voce).toContain('La password non si legge più');
        expect(voce).toContain('«Salva la posta»');
        expect(voce).toContain('verifica in due passaggi');
    });

    test('la pagina passa alla card la password illeggibile', () => {
        const pagina = readFileSync('resources/js/pages/impostazioni/impostazioniMail.vue', 'utf8');
        expect(pagina).toContain(':password-illeggibile="password_illeggibile"');
    });
});
