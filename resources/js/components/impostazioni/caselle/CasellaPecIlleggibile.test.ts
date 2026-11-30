// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La password della casella PEC che non si legge più, perché la chiave dell'installazione è cambiata (Coda 881): la card lo dice come quella della posta,
 * il pulsante della riga porta a riscriverla, il badge dice «Da riscrivere» e la casella si può ancora togliere.
 *
 * Che cosa non copre: il server (`tests/Feature/Impostazioni/CasellaPecIlleggibileTest.php`); l'aspetto a video.
 */
import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { reload: vi.fn(), delete: vi.fn() },
}));
vi.mock('axios', () => ({ default: { post: vi.fn() } }));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const Casella = (await import('./CasellaPecDelloStudio.vue')).default;

const FRASE = 'La password salvata non si legge più: la chiave di questa installazione è cambiata. Scrivila di nuovo e salva.';
const casella = (piu: Record<string, unknown> = {}) => ({
    stato: 'da_impostare', parola: 'Da riscrivere', riga: 'studio@pec.example.it · smtps.pec.example.it, porta 465, SSL',
    adesso: 'Adesso: la password salvata non si legge più.', card: { valore: 'Da riscrivere', sotto: '' }, ultima_prova: null,
    valori: { indirizzo: 'studio@pec.example.it', server: 'smtps.pec.example.it', porta: 465, cifratura: 'ssl', utente: 'studio@pec.example.it' },
    password_impostata: false, password_illeggibile: true, dalla_carta: null, ...piu,
});
const monta = (piu: Record<string, unknown> = {}) => mount(Casella, { props: { casella: casella(piu) as never } });

describe('Coda 881 — la password illeggibile nella card della PEC', () => {
    test('l\'avviso in testa alla scheda porta a riscriverla; il badge dice «Da riscrivere» e «Togli la casella PEC» resta', () => {
        const w = monta();

        expect(w.get('[data-testid="password-illeggibile"]').text()).toBe(FRASE);
        expect(w.get('[data-testid="riscrivi-password-pec"]').text()).toBe('Riscrivi la password');
        expect(w.get('[data-testid="stato-password-pec"]').text()).toContain('Da riscrivere');
        expect(w.get('[data-testid="stato-password-pec"]').text()).not.toContain('Da impostare');
        expect(w.find('[data-testid="togli-pec"]').exists()).toBe(true);
    });

    test('una casella mai impostata resta com\'era', () => {
        const w = monta({ password_illeggibile: false, parola: 'Da impostare' });

        expect(w.find('[data-testid="password-illeggibile"]').exists()).toBe(false);
        expect(w.get('[data-testid="stato-password-pec"]').text()).toContain('Da impostare');
        expect(w.find('[data-testid="togli-pec"]').exists()).toBe(false);
    });
});
