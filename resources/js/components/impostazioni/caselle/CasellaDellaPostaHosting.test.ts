// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 720 (decisioni 578 e 832) — «La posta dell'hosting» nella card della posta, come la bozza `bozze_tappa6/02`: la terza voce fra SMTP e Sendmail,
 * con i soli campi del mittente, l'avviso sull'IP, la riga corta sotto il mittente, l'avviso del mittente di un altro dominio, la prova «presa
 * dall'hosting». La guida a cassetto ha la sua scheda; il registro delle email dice «Presa dall'hosting».
 *
 * Che cosa non copre: il trasporto e il server (`tests/Feature/Impostazioni/PostaDellHostingTest.php`); l'aspetto a video, nel tema scuro e a 375 pixel.
 */
import { readFileSync } from 'node:fs';
import { describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

const post = vi.fn();
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { reload: vi.fn() },
}));
vi.mock('axios', () => ({ default: { post } }));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const Casella = (await import('./CasellaDellaPosta.vue')).default;
const { mittenteFuoriDalSito } = await import('./aiuti');

const casella = (piu: Record<string, unknown> = {}) => ({
    stato: 'da_provare', parola: 'Da provare', riga: 'nomedeltuosito@altervista.org · la posta dell\'hosting',
    adesso: 'Adesso: le email partono con la posta dell\'hosting, non ancora provata.', card: { valore: 'Da provare', sotto: '' }, ultima_prova: null,
    sola_lettura: false, risposte_allo_studio: true, ...piu,
});
const monta = (driver = 'phpmail', piu: Record<string, unknown> = {}) => mount(Casella, {
    props: { settings: { mail_enabled: true, mail_driver: driver, mail_from_address: 'nomedeltuosito@altervista.org', mail_from_name: 'Studio' },
        casella: casella(piu), destinatarioDiSerie: 'admin@esempio.it' },
});

describe('Coda 720 — la posta dell\'hosting nella card della posta', () => {
    test('tre voci, quella dell\'hosting fra SMTP e Sendmail, con il testo corto della bozza', () => {
        const w = monta('smtp');
        const voci = w.findAll('[data-testid^="modo-"]').map((b) => b.attributes('data-testid'));
        expect(voci).toEqual(['modo-smtp', 'modo-phpmail', 'modo-sendmail']);
        expect(w.get('[data-testid="modo-phpmail"]').text()).toBe('La posta dell\'hostingPer Altervista e simili, che bloccano i server esterni.');
    });

    test('scelta, mostra solo mittente e nome, l\'avviso sull\'IP e la riga corta; niente server né password', async () => {
        const w = monta('smtp');
        await w.get('[data-testid="modo-phpmail"]').trigger('click');
        expect(w.find('#posta-server').exists()).toBe(false);
        expect(w.find('#posta-password').exists()).toBe(false);
        expect(w.find('#posta-mittente').exists()).toBe(true);
        expect(w.find('#posta-nome').exists()).toBe(true);
        expect(w.get('[data-testid="avviso-hosting"]').text())
            .toBe('L\'hosting dice se ha preso l\'email, non se è arrivata. Altervista vi aggiunge l\'indirizzo IP di chi l\'ha fatta partire.');
        expect(w.get('[data-testid="riga-mittente-hosting"]').text().replace(/\s+/g, ' '))
            .toBe('Quello del tuo sito, per esempio nomedeltuosito@altervista.org. Le risposte vanno allo studio.');
        expect(w.text()).toContain('Le modifiche valgono da quando salvi.');
        expect(w.text()).not.toContain('la password salvata parte solo verso questo server');
    });

    test('senza l\'email dello studio la riga dice dove scriverla', () => {
        const w = monta('phpmail', { risposte_allo_studio: false });
        expect(w.get('[data-testid="riga-mittente-hosting"]').text()).toContain('Per le risposte allo studio, scrivi la sua email in Impostazioni › Stampe.');
    });

    test('la prova andata dice che l\'hosting l\'ha presa e di guardare anche nello spam', async () => {
        post.mockResolvedValueOnce({ data: { success: true } });
        const w = monta();
        await w.get('[data-testid="prova-posta"]').trigger('click');
        await flushPromises();
        expect(post).toHaveBeenCalledWith('/admin.settings.mail.test', expect.objectContaining({ mail_driver: 'phpmail' }));
        expect(w.get('[data-testid="prova-presa-dall-hosting"]').text().replace(/\s+/g, ' '))
            .toMatch(/^L'hosting ha preso la prova il \d\d\/\d\d alle \d\d:\d\d\. Guarda in admin@esempio\.it, anche nello spam: se fra 10 minuti non c'è, è stata scartata\.$/);
    });
});

describe('Coda 720 — il mittente di un altro dominio', () => {
    test('avvisa solo se il dominio del mittente non è quello del sito', () => {
        expect(mittenteFuoriDalSito('karibusana@altervista.org', 'karibusana.altervista.org')).toBe(false);
        expect(mittenteFuoriDalSito('info@studio.it', 'studio.it')).toBe(false);
        expect(mittenteFuoriDalSito('segreteria@gmail.com', 'karibusana.altervista.org')).toBe(true);
        expect(mittenteFuoriDalSito('segreteria@studiocosta.it', 'karibusana.altervista.org')).toBe(true);
        expect(mittenteFuoriDalSito('', 'karibusana.altervista.org')).toBe(false);
        expect(mittenteFuoriDalSito('a@gmail.com', '127.0.0.1')).toBe(false);
        expect(mittenteFuoriDalSito('a@gmail.com', 'localhost')).toBe(false);
    });

    test('la frase dell\'avviso è nella card', () => {
        const sorgente = readFileSync('resources/js/components/impostazioni/caselle/CasellaDellaPosta.vue', 'utf8');
        expect(sorgente).toContain('Con un indirizzo che non è del sito le email rischiano lo spam o di essere scartate.');
    });
});

describe('Coda 720 — la guida e il registro delle email', () => {
    test('la guida a cassetto ha la scheda della posta dell\'hosting, a schema', () => {
        const guida = readFileSync('resources/js/components/guides/MailSetupGuide.vue', 'utf8');
        expect(guida).toContain('data-testid="guida-posta-hosting"');
        expect(guida).toContain('La posta dell\'hosting, su Altervista e simili');
    });

    test('il registro delle email dice «Presa dall\'hosting» e filtra il modo', () => {
        const registro = readFileSync('resources/js/pages/impostazioni/impostazioniLogs.vue', 'utf8');
        // Nella grafica nuova (decisione 1046) lo stato è un badge e il modo si sceglie in «Invio con».
        expect(registro).toContain("if (log.status === 'sent' && log.mailer === 'phpmail') return { testo: 'Presa dall\\'hosting'");
        expect(registro).toContain("phpmail: 'Posta dell\\'hosting'");
    });
});
