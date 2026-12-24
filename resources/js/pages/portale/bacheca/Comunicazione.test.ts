// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * La scheda di una comunicazione (compito 4, fase 6; bozza, scene 2, 3, 4 e 5):
 * `resources/js/pages/portale/bacheca/Comunicazione.vue`.
 *
 * Props di `PaginaComunicazione`. Layout `PortaleLayout` con `conteggi` (`conteggi_menu`) e `nomePalazzo` (`comunicazione.palazzo`).
 * Nella forma della pagina dello studio (decisione 1533):
 * - `[data-riga="intestazione"]`: `Link[data-azione="bacheca"]` verso `bacheca_href` e «Guida», che apre `GuidaDellaBacheca`.
 * - `[data-riquadro="testo"]`: il titolo, chi e quando (`portale.bacheca.scheda.inviata_da` col mittente della bacheca, 1490; senza,
 *   `portale.bacheca.scheda.dallo_studio`), il palazzo, i badge dell'elenco
 *   (`badgeDellaScheda`); paragrafi `[data-testo] p` senza `v-html`, lunghi si fermano con «Leggi tutto»; in fondo la conferma.
 * - `[data-riga="commenti-allegati"]`: le linguette «I commenti» e «Allegati» col numero; allegati `[data-allegato="<id>"]` con
 *   `<a data-azione="scarica">` (MAI `Link` di Inertia!).
 * - `[data-riquadro="conferma"]`: solo con `chiedi_presa_visione`; con `puo_confermare` pulsante `button[data-azione="ho-letto"]` -> `confermaLettura`;
 *   con `presa_visione` badge `[data-stato-conferma]` (`classiDelBadge('positivo')`) e `confermata_il`.
 * - `[data-riquadro="destinatari"]`: griglia etichetta/valore senza `text-right` né `justify-between` (regola 22): `[data-campo="a-chi"]`
 *   («tutto il …», più palazzi, o «solo a te»), `[data-campo="per-email"]` solo con `email_il`, e `[data-campo="aperture"]` solo con `registra_aperture`.
 */

import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { comunicazioneDelCaso } from '@/lib/portale/casiDiProva';
import { classiDelBadge } from '@/lib/portale/casa';
import type { PaginaComunicazione } from '@/types/portale';

const richieste = vi.hoisted(() => ({ conferma: vi.fn() }));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) =>
        `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { name: 'Head', props: ['title'], template: '<div data-head :data-titolo="title" />' },
    Link: { name: 'Link', props: ['href'], template: '<a data-link :href="href"><slot /></a>' },
    usePage: () => ({ props: { auth: { user: { id: 1, name: 'Mario Rossi', email: 'mario.rossi@example.it', roles: ['utente'], permissions: [] } }, errors: {} }, url: '/user/comunicazioni/991001' }),
}));
vi.mock('@/layouts/PortaleLayout.vue', () => ({
    default: { name: 'PortaleLayout', props: ['conteggi', 'nomePalazzo'], template: '<div data-layout><slot /></div>' },
}));
vi.mock('@/components/portale/bacheca/GuidaDellaBacheca.vue', () => ({
    default: { name: 'GuidaDellaBacheca', props: ['open'], emits: ['update:open'], template: '<div data-guida-finta />' },
}));
vi.mock('@/components/portale/bacheca/CommentiDellaComunicazione.vue', () => ({
    default: { name: 'CommentiDellaComunicazione', props: ['discussione', 'oggi'], template: '<div data-commenti-finti />' },
}));
vi.mock('@/lib/portale/bacheca', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/portale/bacheca')>()),
    confermaLettura: richieste.conferma,
}));

const Comunicazione = (await import('./Comunicazione.vue')).default;
const monta = (props: PaginaComunicazione) => mount(Comunicazione, { props: props as never });
const conLeClassi = (e: { classes: () => string[] }, classi: string) => classi.split(/\s+/).every((c) => e.classes().includes(c));
const precede = (a: Element, b: Element) => Boolean(a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING);

beforeEach(() => {
    richieste.conferma.mockReset();
});

describe('la forma della pagina dello studio (decisione 1533)', () => {
    test('in alto «Bacheca» come Link e «Guida»; il titolo dentro la scheda del testo, chi e quando, il palazzo, i badge dell\'elenco', async () => {
        const w = monta(comunicazioneDelCaso('con_assemblea', 991001));
        const barra = w.find('[data-riga="intestazione"]');
        const scheda = w.find('[data-riquadro="testo"]');

        expect(w.find('[data-head]').attributes('data-titolo')).toBe('Lavori al tetto: il ponteggio dal 1° dicembre');
        const torna = barra.find('[data-azione="bacheca"]');
        expect(torna.attributes('data-link')).toBeDefined();
        expect(torna.attributes('href')).toBe('/user/comunicazioni?condominio=6');
        expect(torna.text()).toContain('portale.bacheca.azioni.torna');
        await barra.find('[data-azione="guida"]').trigger('click');
        expect(w.findComponent({ name: 'GuidaDellaBacheca' }).props('open')).toBe(true);

        expect(barra.find('[data-campo="titolo"]').exists()).toBe(false);
        expect(scheda.find('h1[data-campo="titolo"]').text()).toBe('Lavori al tetto: il ponteggio dal 1° dicembre');
        expect(scheda.find('[data-campo="quando"]').text()).toBe('portale.bacheca.scheda.dallo_studio {"giorno":"20/11/2026","ora":"10:15"}');
        expect(scheda.find('[data-campo="palazzo"]').text()).toBe('Condominio Via Roma 12');
        expect(scheda.find('[data-badge="stato"]').text()).toBe('portale.bacheca.stato.da_confermare');
        expect(scheda.find('[data-badge="importante"]').text()).toBe('portale.bacheca.badge.importante');
    });

    test('chi l\'ha mandata è il mittente della bacheca e della Casa (1490, tappa 16): il nome dello studio o di chi l\'ha scritta; senza nome, lo studio', () => {
        const caso = comunicazioneDelCaso('con_assemblea', 991001);
        const quando = (mittente: string | null) =>
            monta({ ...caso, comunicazione: { ...caso.comunicazione, mittente } }).find('[data-riquadro="testo"] [data-campo="quando"]').text();

        expect(quando('Giulia Ferrari')).toBe('portale.bacheca.scheda.inviata_da {"nome":"Giulia Ferrari","giorno":"20/11/2026","ora":"10:15"}');
        expect(quando('Studio Bianchi Amministrazioni')).toBe(
            'portale.bacheca.scheda.inviata_da {"nome":"Studio Bianchi Amministrazioni","giorno":"20/11/2026","ora":"10:15"}',
        );
        expect(quando(null)).toBe('portale.bacheca.scheda.dallo_studio {"giorno":"20/11/2026","ora":"10:15"}');
        expect(quando('  ')).toBe('portale.bacheca.scheda.dallo_studio {"giorno":"20/11/2026","ora":"10:15"}');
    });

    test('il testo a paragrafi, senza v-html; lungo si ferma e «Leggi tutto» lo apre, poi «Leggi meno»; la conferma in fondo alla scheda', async () => {
        const w = monta(comunicazioneDelCaso('con_assemblea', 991001));
        const scheda = w.find('[data-riquadro="testo"]');

        expect(scheda.findAll('[data-testo] p')).toHaveLength(3);
        const leggi = scheda.find('button[data-azione="leggi-tutto"]');
        expect(leggi.text()).toBe('portale.dettaglio.leggi_tutto');
        expect(scheda.find('[data-sfumatura]').exists()).toBe(true);
        await leggi.trigger('click');
        expect(scheda.find('button[data-azione="leggi-tutto"]').text()).toBe('portale.dettaglio.leggi_meno');
        expect(scheda.find('[data-sfumatura]').exists()).toBe(false);

        expect(precede(scheda.find('[data-testo]').element, scheda.find('[data-riquadro="conferma"]').element)).toBe(true);
    });

    test('sotto, le linguette: «I commenti» col numero, «Allegati» col numero; gli allegati si scaricano con un <a>, mai un Link', async () => {
        const w = monta(comunicazioneDelCaso('con_assemblea', 991001));
        const parte = w.find('[data-riga="commenti-allegati"]');
        const linguette = parte.findAll('[role="tab"]');

        expect(linguette.map((l) => l.attributes('data-linguetta'))).toEqual(['commenti', 'allegati']);
        expect(linguette[0].attributes('aria-selected')).toBe('true');
        expect(linguette[1].find('[data-numero]').text()).toBe('2');
        expect((parte.find('[data-pannello="allegati"]').element as HTMLElement).style.display).toBe('none');

        await linguette[1].trigger('click');
        expect(parte.find('[data-linguetta="allegati"]').attributes('aria-selected')).toBe('true');
        expect((parte.find('[data-pannello="commenti"]').element as HTMLElement).style.display).toBe('none');
        const allegati = parte.findAll('[data-allegato]');
        expect(allegati.map((a) => a.attributes('data-allegato'))).toEqual(['991301', '991302']);
        expect(allegati[0].find('[data-campo="nome"]').text()).toBe('Calendario dei lavori.pdf');
        expect(allegati[0].find('[data-campo="peso"]').text()).toContain('240 KB');
        expect(allegati[1].find('[data-campo="peso"]').text()).toContain('1,1 MB');
        for (const a of allegati) {
            const scarica = a.find('a[data-azione="scarica"]');
            expect(scarica.attributes('data-link')).toBeUndefined();
            expect(scarica.attributes('href')).toMatch(/^\/user\/allegati\/\d+\/scarica$/);
            expect(scarica.text()).toBe('portale.bacheca.azioni.scarica');
        }
    });

    test('una tua che aspetta lo studio: il segno in alto, chi la vedrà e «Inviata» al posto di «Pubblicata»; niente riga delle aperture', () => {
        const caso = comunicazioneDelCaso('con_assemblea', 991001);
        const w = monta({ ...caso, comunicazione: { ...caso.comunicazione, non_uscita: 'da_approvare' } });
        expect(w.find('[data-riquadro="testo"] [data-badge="stato"]').text()).toBe('portale.elenco.da_approvare');
        const destinatari = w.find('[data-riquadro="destinatari"]');
        expect(destinatari.find('[data-campo="non-uscita"]').text()).toBe('portale.bacheca.destinatari.da_approvare');
        expect(destinatari.find('[data-campo="aperture"]').exists()).toBe(false);
        expect(w.find('[data-riquadro="dettagli"]').text()).toContain('portale.bacheca.dettagli.inviata');
    });

    test('a destra «Dettagli»: quando è uscita, i commenti, gli allegati solo se ci sono', () => {
        const dettagli = monta(comunicazioneDelCaso('con_assemblea', 991001)).find('[data-riquadro="dettagli"]');

        expect(dettagli.find('h2').text()).toBe('portale.bacheca.dettagli.titolo');
        expect(dettagli.find('[data-campo="pubblicata"]').text()).toBe('portale.bacheca.conferma.confermata_il {"giorno":"20/11/2026","ora":"10:15"}');
        expect(dettagli.find('[data-campo="allegati"]').text()).toBe('2');
    });
});

describe('tappa 16: «Modifica»', () => {
    test('in alto, chiaro come «Modifica» della segnalazione, prima di «Guida», solo con modifica_href', () => {
        expect(monta(comunicazioneDelCaso('con_assemblea', 991001)).find('[data-azione="modifica"]').exists()).toBe(false);

        const w = monta({ ...comunicazioneDelCaso('con_assemblea', 991001), modifica_href: '/user/comunicazioni/991001/edit' });
        const modifica = w.find('[data-riga="intestazione"] [data-azione="modifica"]');
        expect(modifica.attributes('data-link')).toBeDefined();
        expect(modifica.attributes('href')).toBe('/user/comunicazioni/991001/edit');
        expect(modifica.text()).toBe('portale.bacheca.azioni.modifica');
        expect(conLeClassi(modifica, 'border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800')).toBe(true);
        expect(precede(modifica.element, w.find('[data-riga="intestazione"] [data-azione="guida"]').element)).toBe(true);
    });
});

describe('«Leggi e conferma»', () => {
    test('con puo_confermare «Ho letto» chiama confermaLettura verso presa_visione_url', async () => {
        const w = monta(comunicazioneDelCaso('con_assemblea', 991001));
        const card = w.find('[data-riquadro="conferma"]');

        expect(card.text()).toContain('portale.bacheca.conferma.titolo');
        expect(card.text()).toContain('portale.bacheca.conferma.avviso');
        await card.find('button[data-azione="ho-letto"]').trigger('click');
        expect(richieste.conferma).toHaveBeenCalledWith('/user/comunicazioni/991001/presa-visione', expect.any(Object));
    });

    test('con presa_visione mostra il badge «Confermata» e giorno e ora', () => {
        const w = monta(comunicazioneDelCaso('niente_da_fare', 991001));
        const card = w.find('[data-riquadro="conferma"]');

        expect(card.find('button[data-azione="ho-letto"]').exists()).toBe(false);
        const badge = card.find('[data-stato-conferma]');
        expect(badge.text()).toBe('portale.bacheca.badge.confermata');
        expect(conLeClassi(badge, classiDelBadge('positivo'))).toBe(true);
        expect(card.text()).toContain('portale.bacheca.conferma.confermata_il {"giorno":"22/11/2026","ora":"18:40"}');
    });

    test('senza chiedi_presa_visione la card della conferma non c\'è', () => {
        const w = monta(comunicazioneDelCaso('con_assemblea', 991002));

        expect(w.find('[data-riquadro="conferma"]').exists()).toBe(false);
    });
});

describe('«Chi la riceve» e la riga delle aperture', () => {
    test('valore accanto all\'etichetta, «Per email» solo con email_il, [data-campo="aperture"] solo con registra_aperture', () => {
        // Con aperture accese ed email_il presente (Mario, 991001).
        const conAperture = monta(comunicazioneDelCaso('con_assemblea', 991001)).find('[data-riquadro="destinatari"]');
        expect(conAperture.find('[data-campo="a-chi"]').text()).toBe('portale.bacheca.destinatari.tutto_il_palazzo {"palazzo":"Condominio Via Roma 12"}');
        expect(conAperture.find('[data-campo="per-email"]').text()).toBe('portale.bacheca.destinatari.mandata_il {"giorno":"20/11"}');
        expect(conAperture.find('[data-campo="aperture"]').text()).toContain('portale.bacheca.destinatari.aperture');

        // Senza email_il (Mario, 991005).
        const senzaEmail = monta(comunicazioneDelCaso('con_assemblea', 991005)).find('[data-riquadro="destinatari"]');
        expect(senzaEmail.find('[data-campo="per-email"]').exists()).toBe(false);
        expect(senzaEmail.find('[data-campo="aperture"]').exists()).toBe(true);

        // Solo a te (Mario, 991006).
        const soloATe = monta(comunicazioneDelCaso('con_assemblea', 991006)).find('[data-riquadro="destinatari"]');
        expect(soloATe.find('[data-campo="a-chi"]').text()).toBe('portale.bacheca.destinatari.solo_a_te');

        // Aperture spente e due palazzi (Anna, due_palazzi, 991011): mostrati come badge dei singoli condomìni.
        const spente = monta(comunicazioneDelCaso('due_palazzi', 991011)).find('[data-riquadro="destinatari"]');
        expect(spente.findAll('[data-campo="a-chi"] > span').map((s) => s.text())).toEqual([
            'Condominio dei Tigli',
            'Condominio delle Magnolie',
        ]);
        expect(spente.find('[data-campo="aperture"]').exists()).toBe(false);
    });

    test('nessun v-html, nessun text-right né justify-between fra etichetta e valore in Comunicazione.vue', () => {
        const sorgente = readFileSync(join(__dirname, 'Comunicazione.vue'), 'utf8');

        expect(sorgente).not.toContain('v-html');
        expect(sorgente).not.toContain('text-right');
    });
});
