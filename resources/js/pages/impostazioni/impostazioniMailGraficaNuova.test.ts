// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Configurazione email» nella grafica nuova (decisione 1041), come le impostazioni generali, le stampe e le assemblee: cambia solo l'aspetto.
 *
 * - In alto «‹ Impostazioni», «Storia» e «Guida» nera per ultima; il titolo solo per chi legge lo schermo.
 * - Le card in alto con lo stato nel suo colore, come prima (risposta di Vincenzo).
 * - In fondo a ogni scheda la barra con «Prova l'invio», «Salva …» nero con la spunta e «Annulla», che torna all'elenco senza salvare. «Salva» e
 *   «Annulla» stanno solo lì.
 * - La riga «Adesso: …» sotto il titolo e l'interruttore, a tutta larghezza; gli interruttori piccoli.
 * - «Come si manda» con tre caselle a scelta; «Togli la casella PEC» in una riga sua, in fondo ai campi.
 * - Il consiglio della posta mai provata in grigio, non azzurro (risposta di Vincenzo); il colore resta per ciò che va fatto.
 * - La guida: «Usare la pagina» con «Annulla» e «Storia»; niente carattere a spaziatura fissa nei sorgenti.
 *
 * Che cosa non copre: ciò che le schede fanno (le prove delle caselle, della prova dell'invio e del promemoria restano quelle di prima); l'aspetto a
 * video, guardato nel Chrome in chiaro, in scuro e a 390 pixel.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { reload: vi.fn(), delete: vi.fn(), post: vi.fn() },
    usePage: () => ({ props: { flash: {}, auth: { user: { email: 'andrea.costa@studiocosta.it' } } } }),
}));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => ({ 'impostazioni.header.mail_settings_title': 'Configurazione email', 'impostazioni.label.settings': 'Impostazioni' } as Record<string, string>)[chiave] ?? chiave,
}));
vi.mock('axios', () => ({ default: { post: vi.fn() } }));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Pagina = (await import('./impostazioniMail.vue')).default;

const posta = (piu: Record<string, unknown> = {}) => ({
    stato: 'provata', parola: 'Provata', riga: 'segreteria@studiocosta.it · smtp.studiocosta.it, porta 587, TLS',
    adesso: 'Adesso: impostata, provata il 12/11 alle 09:30.', card: { valore: 'Provata', sotto: 'segreteria@studiocosta.it · il 12/11 alle 09:30' },
    ultima_prova: null, sola_lettura: false, ...piu,
});
const pec = (piu: Record<string, unknown> = {}) => ({
    stato: 'da_impostare', parola: 'Da impostare', riga: null, adesso: 'Adesso: da impostare.',
    card: { valore: 'Da impostare', sotto: 'le convocazioni e le lettere per PEC partono da qui' }, ultima_prova: null,
    valori: { indirizzo: null, server: null, porta: 465, cifratura: 'ssl', utente: null }, password_impostata: false, dalla_carta: null, ...piu,
});
const pecProvata = () => pec({
    stato: 'provata', parola: 'Provata', adesso: 'Adesso: impostata, provata il 19/11 alle 10:14.', password_impostata: true,
    card: { valore: 'Provata', sotto: 'andrea.costa@pec.studiocosta.it' },
    valori: { indirizzo: 'andrea.costa@pec.studiocosta.it', server: 'smtps.pec.ilgestore.it', porta: 465, cifratura: 'ssl', utente: 'andrea.costa@pec.studiocosta.it' },
});
const SETTINGS = { mail_enabled: true, mail_driver: 'smtp', mail_host: 'smtp.studiocosta.it', mail_port: 587, mail_username: 'segreteria@studiocosta.it',
    mail_encryption: 'tls', mail_from_address: 'segreteria@studiocosta.it', mail_from_name: 'Studio Costa, amministrazioni' };
const PROMEMORIA = { acceso: true, adesso: 'Adesso: acceso.' };

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; });

async function monta(caselle: { posta?: unknown; pec?: unknown } = {}) {
    w = mount(Pagina, {
        attachTo: document.body,
        props: { settings: SETTINGS, password_set: true, caselle: { posta: caselle.posta ?? posta(), pec: caselle.pec ?? pec() },
            invii: { titolo: 'Gli invii di novembre', valore: '214 email', sotto: '2 non partite · nessuna PEC', url: '/logs' }, promemoria: PROMEMORIA },
        global: { stubs: {
            AppLayout: { template: '<div><slot /></div>' },
            MailSetupGuide: true,
            StoriaDellaScheda: { props: ['tipo'], template: '<button type="button" data-testid="pulsante-storia" :data-tipo="tipo">Storia</button>' },
        } },
    });
    await flushPromises();

    return w;
}
const qui = (sel: string) => document.body.querySelector(sel) as HTMLElement | null;
const testo = (el: Element | null) => (el?.textContent ?? '').replace(/\s+/g, ' ').trim();

describe('«Configurazione email» nella grafica nuova (decisione 1041)', () => {
    test('in alto «‹ Impostazioni» a sinistra, poi «Storia» e «Guida» nera per ultima; il titolo solo per chi legge lo schermo', async () => {
        await monta();
        const indietro = qui('[data-azione="impostazioni"]')!;
        expect(indietro.getAttribute('href')).toBe('/impostazioni');
        expect(testo(indietro)).toBe('Impostazioni');
        const destra = qui('[data-azione="guida"]')!.parentElement!;
        expect([...destra.children].map((b) => b.getAttribute('data-testid') ?? b.getAttribute('data-azione'))).toEqual(['pulsante-storia', 'guida']);
        expect(qui('[data-testid="pulsante-storia"]')!.getAttribute('data-tipo')).toBe('impostazioni_posta');
        expect(qui('[data-azione="guida"]')!.className).toContain('bg-neutral-950');
        const h1 = qui('h1')!;
        expect(h1.className).toContain('sr-only');
        expect(testo(h1)).toBe('Configurazione email');
    });

    test('le card della posta e della PEC con lo stato nel suo colore, come prima', async () => {
        await monta();
        expect(qui('[data-testid="card-posta"] span.text-lg')!.className).toContain('text-emerald-700');
        expect(qui('[data-testid="card-pec"] span.text-lg')!.className).toContain('text-amber-700');
        expect(qui('[data-testid="card-invii"] p.text-lg')!.className).toContain('text-foreground');
    });

    test('la barra della posta: «Prova l\'invio», «Salva la posta» nero con la spunta, «Annulla» che torna all\'elenco', async () => {
        await monta();
        const barra = qui('[data-testid="barra-posta"]')!;
        expect(barra.querySelector('[data-testid="prova-posta"]')).not.toBeNull();
        const salva = barra.querySelector('[data-testid="salva-posta"]')!;
        expect(testo(salva)).toBe('Salva la posta');
        expect(salva.className).toContain('bg-neutral-950');
        expect(salva.querySelector('svg')!.getAttribute('class')).toMatch(/lucide-check/);
        const annulla = barra.querySelector('[data-azione="annulla-posta"]')!;
        expect(testo(annulla)).toBe('Annulla');
        expect(annulla.getAttribute('href')).toBe('/impostazioni');
        // «Annulla» viene dopo «Salva».
        expect(salva.compareDocumentPosition(annulla) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    });

    test('la barra della PEC: lo stesso, con «Salva la casella PEC»', async () => {
        await monta();
        const barra = qui('[data-testid="barra-pec"]')!;
        expect(barra.querySelector('[data-testid="prova-pec"]')).not.toBeNull();
        const salva = barra.querySelector('[data-testid="salva-pec"]')!;
        expect(testo(salva)).toBe('Salva la casella PEC');
        expect(salva.querySelector('svg')!.getAttribute('class')).toMatch(/lucide-check/);
        expect(barra.querySelector('[data-azione="annulla-pec"]')!.getAttribute('href')).toBe('/impostazioni');
    });

    test('«Salva» e «Annulla» stanno solo nelle barre in fondo', async () => {
        await monta();
        const pulsanti = [...document.body.querySelectorAll('button, a')].filter((b) => /^(Salva|Annulla)/.test(testo(b)));
        expect(pulsanti).toHaveLength(4);
        expect(pulsanti.every((b) => b.closest('[data-testid="barra-posta"], [data-testid="barra-pec"]'))).toBe(true);
    });

    test('la riga «Adesso: …» sta sotto il titolo e l\'interruttore, a tutta larghezza; gli interruttori sono piccoli', async () => {
        await monta();
        const adesso = qui('[data-testid="adesso-interruttore"]')!;
        expect(adesso.parentElement!.getAttribute('data-riga')).toBe('posta-accesa');
        expect(adesso.previousElementSibling!.querySelector('#posta-accesa')).not.toBeNull();
        const promemoria = qui('[data-testid="adesso-promemoria"]')!;
        expect(promemoria.previousElementSibling!.querySelector('[data-testid="interruttore-promemoria"]')).not.toBeNull();
        expect(promemoria.parentElement!.querySelector(':scope > [data-testid="interruttore-promemoria"]')).toBeNull();
    });

    test('«Come si manda»: tre caselle a scelta, e quella scelta ha il bordo nero', async () => {
        await monta();
        const caselle = [...document.body.querySelectorAll('[data-riga="come-si-manda"] [role="radio"]')] as HTMLElement[];
        expect(caselle.map((c) => c.getAttribute('data-testid'))).toEqual(['modo-smtp', 'modo-phpmail', 'modo-sendmail']);
        expect(caselle.map((c) => c.getAttribute('aria-checked'))).toEqual(['true', 'false', 'false']);
        expect(caselle[0].className).toContain('border-foreground');
        caselle[1].click();
        await flushPromises();
        expect(caselle.map((c) => c.getAttribute('aria-checked'))).toEqual(['false', 'true', 'false']);
        expect(caselle[1].className).toContain('border-foreground');
        expect(caselle[0].className).not.toContain('border-foreground');
    });

    test('«Togli la casella PEC» in una riga sua, in fondo ai campi e prima della barra; da impostare la riga non c\'è', async () => {
        await monta({ pec: pecProvata() });
        const riga = qui('[data-riga="togli-pec"]')!;
        expect(testo(riga)).toContain('Togli la casella PEC');
        expect(riga.querySelector('[data-testid="togli-pec"]')).not.toBeNull();
        expect(riga.nextElementSibling!.getAttribute('data-testid')).toBe('barra-pec');
        w!.unmount(); w = null; document.body.innerHTML = '';
        await monta();
        expect(qui('[data-riga="togli-pec"]')).toBeNull();
    });

    test('il consiglio della posta mai provata è grigio, non azzurro', async () => {
        await monta({ posta: posta({ stato: 'da_provare', consiglio: 'Fai una prova quando puoi: gli invii continuano.' }) });
        const consiglio = qui('[data-testid="consiglio-casella"]')!;
        expect(testo(consiglio)).toBe('Fai una prova quando puoi: gli invii continuano.');
        expect(consiglio.className).toContain('bg-muted/50');
        expect(consiglio.className).not.toMatch(/sky|blue/);
    });
});

describe('i sorgenti della grafica nuova della posta', () => {
    const FILE = ['resources/js/pages/impostazioni/impostazioniMail.vue', 'resources/js/components/impostazioni/caselle/CasellaDellaPosta.vue',
        'resources/js/components/impostazioni/caselle/CasellaPecDelloStudio.vue', 'resources/js/components/impostazioni/caselle/EsitoDellaProva.vue',
        'resources/js/components/impostazioni/caselle/EtichettaConEsempio.vue', 'resources/js/components/impostazioni/caselle/PromemoriaDelleConvocazioni.vue',
        'resources/js/components/impostazioni/caselle/classi.ts', 'resources/js/components/guides/MailSetupGuide.vue'];
    const leggi = (f: string) => readFileSync(resolve(process.cwd(), f), 'utf8');

    test('niente carattere a spaziatura fissa, niente scritte sotto i 12 pixel, niente intestazione vecchia', () => {
        for (const f of FILE) {
            const s = leggi(f);
            expect(s, f).not.toMatch(/font-mono|<code>/);
            expect(s, f).not.toMatch(/text-\[(9|10|11)px\]/);
            expect(s, f).not.toContain('PageHeaderGuide');
        }
    });

    test('gli interruttori sono piccoli, e la «i» è quella di tutte le pagine dello studio', () => {
        for (const f of FILE.filter((x) => x.endsWith('.vue'))) {
            const s = leggi(f);
            for (const interruttore of s.match(/<Switch\b[^>]*>/g) ?? []) expect(interruttore, f).toContain('size="sm"');
            expect(s, f).not.toMatch(/<(Tooltip|HoverCard)\b/);
        }
    });

    test('la guida ha «Usare la pagina», con «Annulla» e «Storia», a voci', () => {
        const guida = leggi('resources/js/components/guides/MailSetupGuide.vue');
        const da = guida.indexOf('data-testid="guida-usare-la-pagina"');
        expect(da).toBeGreaterThan(-1);
        const parte = guida.slice(da, guida.indexOf('</section>', da)).replace(/\s+/g, ' ');
        expect(parte.match(/<li class="flex gap-2">/g)?.length).toBe(7);
        expect(parte).toContain('«Annulla», accanto a «Salva», torna all\'elenco delle impostazioni senza salvare.');
        expect(parte).toContain('<strong>«Storia»</strong>, in alto, dice chi ha cambiato che cosa e quando.');
    });
});
